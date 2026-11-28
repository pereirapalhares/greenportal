<?php
declare(strict_types=1);

/*
 * Migração 427 — Pesquisa dos e-mails enviados (28/11/2026). Roda DEPOIS da 426, em cada banco de empresa (g*_dbp); não relê os
 * e-mails nem apaga nada do que foi carregado.
 *
 *  1. Estrutura (classes/EmailsLegadoSincronismo.php, estrutura 427):
 *     - emails_enviados_destinatarios: um endereço por linha, com o domínio (pesquisa exata, pelo começo do endereço ou por @domínio);
 *     - emails_enviados_envios: remetente, transação e repetição de cada envio (só quando diferentes do e-mail consolidado: nada se perde);
 *       índice pelo código do legado;
 *     - índices de texto completo: assunto, e assunto + texto do e-mail (palavras, com ou sem acento, e começo de palavra);
 *     - views vw_emails_envios (uma linha por envio: pesquisa por data) e vw_emails_distintos (uma por e-mail);
 *     - a procedure de importação passa a gravar os destinatários e os campos por envio (sincronismo diário).
 *  2. Destinatários dos e-mails já carregados (a partir de emails_enviados.para).
 *  2b. Caixa de e-mails (classes/EmailsCaixa.php): procedure de pesquisa sp_emails_pesquisar, views vw_emails_conteudo,
 *     vw_emails_saneamento_lista, vw_emails_saneamento_tipos, vw_emails_modulos e sp_email_cancelar_item (fila).
 *  3. Remetente, transação e repetição por envio: relê só essas colunas do legado (green_universal.emails_enviados), pelo índice
 *     (EMPRESA, CODEMAIL). --sem-detalhe pula esta etapa.
 * Não roda numa empresa cuja carga 426 esteja em andamento ou interrompida (use --forcar só se tiver certeza de que nada está rodando).
 * Os índices em tabelas grandes usam o tmpdir do MySQL (o C:\Windows\TEMP encheu em 27/11): --tmpdir=E:\caminho faz o MySQL usar
 * essa pasta nesta conexão (innodb_tmpdir), se o usuário do banco tiver permissão. Pode ser executada de novo: não duplica.
 *
 * --menu: renomeia o menu ADMINISTRACAO_EMAILS_ENVIADOS para "Caixa de e-mails" (catálogo universal + todas as empresas,
 *   pelo MenuCatalogoService; o código e as permissões não mudam).
 * --ajuda / --menu sem --banco: só o universal (não passa pelas empresas).
 * --ajuda: grava a ajuda da Caixa de e-mails (database/427_ajuda_emails.php) em ajuda_transacoes (universal), entre <!-- ml427 --> e
 *   <!-- /ml427 -->. Sozinha não mexe nos bancos das empresas.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-427-emails-pesquisa.php [--simular] [--banco=gcrown_dbp] [--tmpdir=E:\wamp\tmp] [--sem-detalhe] [--forcar] [--ajuda]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmailsLegadoSincronismo.php';
require_once dirname(__DIR__) . '/classes/EmailsCaixa.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
set_time_limit(0);
ini_set('memory_limit', '1024M');

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$forcar = in_array('--forcar', $args, true);
$semDetalhe = in_array('--sem-detalhe', $args, true);
$ajuda = in_array('--ajuda', $args, true);
$menu = in_array('--menu', $args, true);
$soAjuda = ($ajuda || $menu) && !array_filter($args, static fn($a) => str_starts_with((string)$a, '--banco='));
$soBanco = null; $tmpdir = null;
foreach ($args as $a) { if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8); if (str_starts_with($a, '--tmpdir=')) $tmpdir = substr($a, 9); }
$env = GreenPortalDatabase::env();
$pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
    $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$val = static function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
$t0 = microtime(true);
$rel = ['ok' => true, 'migracao' => '427', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$progresso = static fn(string $m) => fwrite(STDERR, '[' . date('H:i:s') . '] ' . $m . PHP_EOL);

if ($tmpdir !== null && !$simular) {
    $dir = str_replace('\\', '/', rtrim($tmpdir, '\\/'));
    try { $pdo->exec('SET SESSION innodb_tmpdir = ' . $pdo->quote($dir)); $rel['tmpdir'] = $dir; }
    catch (Throwable $e) { $rel['tmpdir'] = 'não aceito pelo MySQL (' . mb_substr($e->getMessage(), 0, 160) . '); usando o padrão'; }
}

$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$pares = [];
foreach ($pdo->query("SELECT e.banco_dados, c.banco_legado FROM `$uni`.empresa e LEFT JOIN `$uni`.empresa_migracao_config c ON c.codempresa = e.codempresa
                      WHERE e.banco_dados IS NOT NULL")->fetchAll() as $r) {
    $b = (string)$r['banco_dados'];
    if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $b) || !(int)$val('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$b])) continue;
    if ($soBanco !== null && strcasecmp($b, $soBanco) !== 0) continue;
    $pares[$b] = trim((string)$r['banco_legado']);
}
ksort($pares);
if ($soAjuda) $pares = [];
foreach ($pares as $banco => $legado) {
    $info = ['legado' => $legado ?: '(sem banco do legado)'];
    try {
        if (!(int)$val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'emails_enviados'", [$banco])) {
            $info['situacao'] = 'sem a 426 (rode a 426 antes)'; $rel['bancos'][$banco] = $info; continue;
        }
        $andamento = $pdo->query("SELECT empresa_legado, status, ultimo_codemail FROM `$banco`.emails_sinc_legado WHERE status <> 'CONCLUIDA'")->fetchAll();
        $info['estrutura_atual'] = EmailsLegadoSincronismo::estruturaVersao($pdo, $banco) ?: 'anterior à 427';
        $info['emails'] = (int)$val("SELECT COUNT(*) FROM `$banco`.emails_enviados");
        if ($andamento && !$forcar) {
            $info['situacao'] = 'IGNORADA: carga 426 em andamento ou interrompida (' . implode(', ', array_map(fn($a) => $a['empresa_legado'] . ' ' . $a['status'], $andamento))
                . '). Deixe terminar ou rode a 426 de novo para concluir; depois rode a 427.';
            $rel['bancos'][$banco] = $info; continue;
        }
        if ($simular) {
            $info['fara'] = ['estrutura 427 (destinatários, campos por envio, índices de texto, views)', 'destinatários de ' . $info['emails'] . ' e-mails'];
            if ($legado !== '' && !$semDetalhe) $info['fara'][] = 'detalhe por envio relendo ' . (int)$val('SELECT COUNT(*) FROM green_universal.emails_enviados WHERE EMPRESA = ?', [$legado]) . ' linhas do legado';
            $rel['bancos'][$banco] = $info; continue;
        }
        $t = microtime(true);
        $progresso("$banco: estrutura e índices de pesquisa (" . $info['emails'] . ' e-mails; os índices de texto podem levar alguns minutos)');
        $pend = EmailsLegadoSincronismo::estrutura($pdo, $banco, true);
        EmailsCaixa::estrutura($pdo, $banco);
        // e-mails "sem dados": o legado gravava o aviso no lugar da transação, e ele virava o módulo
        $info['modulo_sem_dados'] = $pdo->exec("UPDATE `$banco`.emails_enviados SET modulo = NULL WHERE modulo LIKE '%Email sem dados%'");
        $info['destinatario_parcial'] = EmailsLegadoSincronismo::reclassificarDestinatarios($pdo, $banco);
        $info['estrutura'] = ['versao' => EmailsLegadoSincronismo::estruturaVersao($pdo, $banco), 'pendente' => $pend, 'caixa' => 'pesquisa e views criadas', 'tempo_seg' => round(microtime(true) - $t, 1)];
        $progresso("$banco: destinatários");
        $info['destinatarios'] = EmailsLegadoSincronismo::preencherDestinatarios($pdo, $banco, $progresso);
        if ($legado !== '' && preg_match('/^[A-Za-z0-9_]+$/', $legado) && !$semDetalhe) {
            $progresso("$legado → $banco: remetente, transação e repetição por envio");
            $info['detalhe_envios'] = EmailsLegadoSincronismo::preencherDetalheEnvios($pdo, $legado, $banco, $progresso);
            if (isset($info['detalhe_envios']['erro'])) $rel['ok'] = false;
        }
        $progresso("$banco: fim");
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = mb_substr($e->getMessage(), 0, 400); }
    $rel['bancos'][$banco] = $info;
}
// menu: "E-mails enviados" → "Caixa de e-mails"
if ($menu) {
    try {
        $cat = new MenuCatalogoService($env);
        $atual = MigracaoCrud::primeiro($cat->universal(), 'menus', ['codigo' => 'ADMINISTRACAO_EMAILS_ENVIADOS']);
        if (!$atual) throw new RuntimeException('menu ADMINISTRACAO_EMAILS_ENVIADOS não existe no universal');
        $rot = ['label' => 'Caixa de e-mails', 'label_pt' => 'Caixa de e-mails', 'label_en' => 'E-mail box', 'label_es' => 'Bandeja de correos'];
        if ($simular) $rel['menu'] = ['de' => $atual['label_pt'] ?? $atual['label'] ?? '', 'para' => $rot['label_pt']];
        else { $r = $cat->gravar(['codigo' => 'ADMINISTRACAO_EMAILS_ENVIADOS'] + $rot, (int)$atual['codmenu']); $rel['menu'] = ['de' => $atual['label_pt'] ?? $atual['label'] ?? '', 'para' => $rot['label_pt'], 'empresas' => $r['empresas']]; }
    } catch (Throwable $e) { $rel['ok'] = false; $rel['menu'] = ['erro' => mb_substr($e->getMessage(), 0, 300)]; }
}
// ajuda da Caixa de e-mails (universal)
if ($ajuda) {
    try {
        $u = (new MenuCatalogoService($env))->universal();
        $textos = require dirname(__DIR__) . '/database/427_ajuda_emails.php';
        if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem a tabela ajuda_transacoes no universal');
        foreach ($textos as $transacao => $d) {
            $atual = null;
            foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $transacao]) as $r) if (strcasecmp((string)($r['transacao'] ?? ''), $transacao) === 0) { $atual = $r; break; }
            $dados = [];
            foreach (['pt', 'en', 'es'] as $lg) {
                $velho = trim((string)preg_replace('/\s*<!-- ml427 -->.*?<!-- \/ml427 -->/s', '', (string)($atual['texto_' . $lg] ?? '')));
                $dados['texto_' . $lg] = ($velho === '' ? '' : $velho . "\n") . "<!-- ml427 -->\n" . $d['texto'][$lg] . "\n<!-- /ml427 -->";
                $dados['titulo_' . $lg] = $d['titulo'][$lg];
            }
            if ($simular) { $rel['ajuda'][$transacao] = $atual === null ? 'será incluída' : 'será atualizada'; continue; }
            if ($atual === null) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $transacao] + $dados + ['ativo' => 1]); $rel['ajuda'][$transacao] = 'incluída'; }
            else {
                $chave = ['transacao' => (string)$atual['transacao']];
                foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($atual[$pk]) && $atual[$pk] !== '') { $chave = [$pk => $atual[$pk]]; break; }
                MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados + ['ativo' => 1]);
                $rel['ajuda'][$transacao] = 'atualizada';
            }
        }
    } catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda']['erro'] = mb_substr($e->getMessage(), 0, 300); }
}
$rel['tempo_seg'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
