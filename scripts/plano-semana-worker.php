<?php
declare(strict_types=1);

/*
 * Serviço PLANO_SEMANA (migração 435) — trilha 3 do orquestrador, a cada 10 min, de segunda a sexta, das 05:30 às 20:00.
 * Para cada empresa com o plano ligado (Administração › Consumo de IA › Configuração) e cada usuário do plano (ativo, que entrou no
 * portal nos últimos 30 dias e, no piloto, que está na lista):
 *   - segunda (ou o primeiro dia da semana em que o usuário aparece): monta o plano da semana (SEMANAL);
 *   - terça a sexta: refaz (DIARIO) só se as pendências mudaram desde o último plano;
 *   - um usuário por vez, com as permissões dele (UsuarioSessao), as mesmas de Home › Minhas pendências.
 * A IA entra só com a IA da empresa ligada e o limite do mês disponível; senão o plano sai sem o texto da IA.
 * Alerta no portal ("Seu plano da semana está pronto", link /principal/home_plano.php — o portal prefixa o endereço base) quando o plano SEMANAL sai com pendências;
 * esse alerta nunca vira e-mail (sp_alertas_email_novos devolve IGNORAR — decisão de 02/12 para o ambiente de teste).
 * E-mail de segunda: só com PLANO_EMAIL ligado na empresa (começa desligado), SMTP no .env, e-mail válido, o usuário sem recusar
 * (Minha conta › Alertas por e-mail) e os alertas por e-mail diferentes de "não receber".
 * Cada rodada trabalha até 10 minutos e continua na próxima; o que já foi feito no dia fica em storage/runtime/plano-semana-<banco>.json.
 *
 * Uso: php scripts\plano-semana-worker.php [--banco=gcrown_dbp] [--usuario=admin] [--forcar] [--simular]
 *   --forcar   ignora o dia da semana, o horário e o "já feito hoje" (gera de novo como MANUAL para quem já tem plano hoje)
 *   --simular  lista quem entrou no portal nos últimos 30 dias (inclusive fora do piloto) e as pendências por grupo (não chama a IA, não grava)
 */

date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/PlanoSemana.php';
require_once dirname(__DIR__) . '/classes/UsuarioImagem.php';
require_once dirname(__DIR__) . '/classes/SmtpCliente.php';
require_once dirname(__DIR__) . '/classes/SmtpConfiguracao.php';

$args = $argv ?? [];
$forcar = in_array('--forcar', $args, true);
$simular = in_array('--simular', $args, true);
$soBanco = null; $soUsuario = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--banco=')) $soBanco = strtolower(substr($a, 8));
    if (str_starts_with($a, '--usuario=')) $soUsuario = substr($a, 10);
}
const ORCAMENTO_SEG = 600;
$inicio = time();
$runtime = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime';
if (!is_dir($runtime)) @mkdir($runtime, 0770, true);
$trava = fopen($runtime . DIRECTORY_SEPARATOR . 'green-plano-semana.lock', 'c');
if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) exit(0);

$saida = ['servico' => 'plano-semana', 'inicio' => date('c'), 'modo' => $simular ? 'SIMULAR' : 'EXECUTAR', 'empresas' => []];
$hoje = date('Y-m-d');
$dow = (int)date('N');
if (!$forcar && ($dow > 5 || date('H:i') < '05:30' || date('H:i') > '20:00')) {
    $saida['aviso'] = 'fora do horário do plano (segunda a sexta, 05:30 às 20:00)';
    echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

$env = GreenPortalDatabase::env();
try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $empresas = [];
    foreach ($u->query("SELECT codempresa, codigo, nome, banco_dados FROM empresa WHERE banco_dados IS NOT NULL AND banco_dados <> '' ORDER BY codempresa")->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $b = strtolower(trim((string)$e['banco_dados']));
        if ($soBanco !== null && $b !== $soBanco) continue;
        $empresas[$b] ??= $e;
    }
} catch (Throwable $e) {
    $saida['erro'] = 'universal: ' . $e->getMessage();
    echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(1);
}
$smtp = SmtpCliente::configurado($env);
$base = rtrim(trim((string)(SmtpConfiguracao::aplicar($env)['GREENPORTAL_URL'] ?? '')), '/');
$link = preg_match('#^https?://#i', $base) ? $base . '/' : '';
$resetPermissoes = static function (): void {
    // PermissaoTransacao guarda os módulos da empresa por requisição: aqui o processo passa por várias empresas
    try { $p = new ReflectionProperty(PermissaoTransacao::class, 'modulosPermitidos'); $p->setValue(null, []); } catch (Throwable) {}
};
$esgotou = false;

foreach ($empresas as $banco => $emp) {
    if ($esgotou) break;
    $r = ['gerados' => 0, 'sem_mudanca' => 0, 'ja_feitos' => 0, 'com_ia' => 0, 'emails' => 0, 'erros' => 0];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$emp['banco_dados'], 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $cfg = IaConfiguracao::ler($pdo);
        if (!$cfg['INSTALADA']) continue; // banco sem a migração 435
        if ($cfg['PLANO_LIGADO'] !== 1) { $saida['empresas'][$banco] = 'plano desligado'; continue; }
        $resetPermissoes();
        $arqEstado = $runtime . DIRECTORY_SEPARATOR . 'plano-semana-' . preg_replace('/[^a-z0-9_]/', '', $banco) . '.json';
        $estado = is_file($arqEstado) ? (json_decode((string)file_get_contents($arqEstado), true) ?: []) : [];
        if (($estado['dia'] ?? '') !== $hoje) $estado = ['dia' => $hoje, 'feitos' => []];

        $s = $pdo->query('SELECT codusuario, userid, nome, email, ultimo_acesso FROM usuarios WHERE ativo = 1 ORDER BY codusuario');
        $usuarios = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        $limiteAcesso = date('Y-m-d H:i:s', strtotime('-30 days'));
        foreach ($usuarios as $usr) {
            $uid = (int)$usr['codusuario'];
            if ($soUsuario !== null) { if (strcasecmp((string)$usr['userid'], $soUsuario) !== 0) continue; }
            elseif ((string)($usr['ultimo_acesso'] ?? '') < $limiteAcesso) continue;
            $noPiloto = IaConfiguracao::planoPara($pdo, $uid);
            if (!$noPiloto && !$simular) continue; // --simular lista também quem está fora do piloto (sem gerar nada)
            if (!$forcar && isset($estado['feitos'][$uid])) { $r['ja_feitos']++; continue; }
            if (time() - $inicio > ORCAMENTO_SEG) { $esgotou = true; $saida['aviso'] = 'tempo da rodada esgotado: continua na próxima'; break; }
            try {
                $idioma = UsuarioImagem::idioma($pdo, $uid) ?? 'pt';
                $_SESSION = ['autenticado' => true, 'idioma' => $idioma,
                    'tenant' => ['codempresa' => (int)$emp['codempresa'], 'codigo' => (string)$emp['codigo'], 'nome' => (string)$emp['nome'], 'banco_dados' => (string)$emp['banco_dados']],
                    'usuario' => ['codusuario' => $uid, 'userid' => (string)$usr['userid'], 'nome' => (string)$usr['nome'], 'email' => (string)($usr['email'] ?? '')]];
                if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { $estado['feitos'][$uid] = 'inativo'; continue; }
                if (PlanoSemana::externo()) { $estado['feitos'][$uid] = 'fornecedor externo'; continue; } // fornecedor externo não recebe o plano
                $itens = PlanoSemana::pendencias($pdo, $uid, false);
                $ultimo = PlanoSemana::ultimo($pdo, $uid);
                if ($simular) {
                    $g = array_count_values(array_column($itens, 'grupo'));
                    $r['usuarios'][] = $usr['userid'] . ' (' . $uid . ')' . ($noPiloto ? '' : ' [fora do piloto]') . ': ' . count($itens) . ' pendência(s)'
                        . ' — primeiro ' . ($g['primeiro'] ?? 0) . ', semana ' . ($g['semana'] ?? 0) . ', aguardando ' . ($g['aguardando'] ?? 0) . ', depois ' . ($g['depois'] ?? 0)
                        . ($ultimo ? '; já tem plano desta semana' : '');
                    continue;
                }
                $tipo = !$ultimo ? 'SEMANAL' : ($forcar ? 'MANUAL' : ((string)$ultimo['HASH'] === PlanoSemana::hash($itens) || (string)$ultimo['DIA'] === $hoje ? '' : 'DIARIO'));
                if ($tipo === '') { $r['sem_mudanca']++; $estado['feitos'][$uid] = 'sem mudança'; continue; }
                $plano = PlanoSemana::gerar($pdo, $uid, (string)$usr['nome'], $tipo, 'FILA', $itens);
                $r['gerados']++;
                if ((int)($plano['COM_IA'] ?? 0) === 1) $r['com_ia']++;
                $estado['feitos'][$uid] = $tipo;
                // aviso no portal quando o plano da semana fica pronto (02/12: só alertas; este alerta nunca vira e-mail — 343/435)
                if ($tipo === 'SEMANAL' && $plano && (int)$plano['QTD'] > 0) {
                    $g = array_count_values(array_column((array)json_decode((string)$plano['ITENS'], true), 'grupo'));
                    $msg = (int)$plano['QTD'] . ' pendência(s): ' . ($g['primeiro'] ?? 0) . ' para fazer primeiro, ' . ($g['semana'] ?? 0) . ' ao longo da semana, '
                        . ($g['aguardando'] ?? 0) . ' esperando outra pessoa. Veja em Home › Meu plano da semana.';
                    $s = $pdo->prepare("CALL sp_alerta_criar(?, ?, ?, ?, 'USUARIO_LINK')");
                    $s->execute([$uid, 'Seu plano da semana está pronto', $msg, '/principal/home_plano.php?semana=' . (string)$plano['SEMANA']]);
                    $novo = (int)(($s->fetch(PDO::FETCH_ASSOC) ?: [])['codalerta'] ?? 0); while ($s->nextRowset()) {} $s->closeCursor();
                    if ($novo > 0) $r['alertas'] = ($r['alertas'] ?? 0) + 1;
                }
                // e-mail de segunda (desligado por padrão)
                if ($tipo === 'SEMANAL' && $dow === 1 && $cfg['PLANO_EMAIL'] === 1 && $smtp && $plano && (int)$plano['QTD'] > 0) {
                    $endereco = trim((string)($usr['email'] ?? ''));
                    $s = $pdo->prepare('SELECT EMAIL FROM vw_plano_semana_pref WHERE CODUSUARIO = ?'); $s->execute([$uid]); $v = $s->fetchColumn(); $quer = $v === false || (int)$v !== 0; $s->closeCursor();
                    $modo = 'IMEDIATO';
                    try { $s = $pdo->prepare('SELECT MODO FROM vw_alertas_email_pref WHERE CODUSUARIO = ?'); $s->execute([$uid]); $modo = (string)($s->fetchColumn() ?: 'IMEDIATO'); $s->closeCursor(); } catch (Throwable) {}
                    if ($quer && $modo !== 'NAO' && filter_var($endereco, FILTER_VALIDATE_EMAIL) !== false) {
                        [$assunto, $texto] = PlanoSemana::textoEmail($plano, (string)$usr['nome'], $link, $idioma);
                        $s = $pdo->prepare('CALL sp_email_enfileirar(?, ?, ?, ?, ?, ?)');
                        $s->execute([$endereco, (string)$usr['nome'], mb_substr($assunto, 0, 255), $texto, 'PLANO_SEMANA', 'PLANO:' . (int)$plano['CODPLANO']]);
                        while ($s->nextRowset()) {} $s->closeCursor();
                        $s = $pdo->prepare('CALL sp_plano_semana_email_marcar(?)'); $s->execute([(int)$plano['CODPLANO']]); while ($s->nextRowset()) {} $s->closeCursor();
                        $r['emails']++;
                    }
                }
            } catch (Throwable $e) {
                $r['erros']++;
                $r['ultimo_erro'] = $usr['userid'] . ': ' . mb_substr($e->getMessage(), 0, 300);
                $estado['feitos'][$uid] = 'erro';
                error_log('[plano-semana] ' . $banco . ' ' . $usr['userid'] . ': ' . $e->getMessage());
            } finally {
                $_SESSION = [];
            }
            if (!$simular) @file_put_contents($arqEstado, json_encode($estado, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        $saida['empresas'][$banco] = $r;
    } catch (Throwable $e) {
        $saida['empresas'][$banco] = ['erro' => mb_substr($e->getMessage(), 0, 300)];
    }
}
$saida['fim'] = date('c');
echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit(0);
