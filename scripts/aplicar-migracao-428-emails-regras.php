<?php
declare(strict_types=1);

/*
 * Migração 428 — Regras de e-mail: catálogo único de eventos (28/11/2026). Em cada banco de empresa (g*_dbp):
 *  1. Estrutura (classes/EmailsRegras.php): email_eventos (catálogo), email_regras, email_regra_destinos, email_regra_envios,
 *     vw_email_candidatos (pendências de todos os eventos, conforme as colunas do banco), vw_email_regras, vw_email_eventos e
 *     sp_email_regra_previa (quem receberia hoje).
 *  2. Migração das regras, TODAS INATIVAS (o greenportal ainda não envia; ativar na virada, depois de conferir a prévia):
 *     - os lembretes de NC (nc_lembrete_regras, migração 339), com os mesmos dias, repetição e aviso ao superior;
 *     - as regras ATIVAS do legado (<banco_legado>_seguranca.politicaemails), com a frequência corrigida (a cada 100 min → semanal;
 *       "Uma vez" = uma vez por registro e prazo), os grupos especiais (listas de distribuição da NC e da licença) ligados à lista do
 *       próprio registro e os grupos citados pelo nome ligados ao grupo ou lista do portal; o original fica em legado_json.
 *     Regras desativadas no legado não entram. Rodar de novo não duplica.
 *  --menu: cria o menu ADMINISTRACAO_EMAILS_REGRAS ("Regras de e-mail", principal/administracao_emails_regras.php) ao lado da Caixa de
 *     e-mails, em todas as empresas, com as permissões da Configuração de e-mail (ADMINISTRACAO_EMAILS) de cada perfil. Rodar de novo
 *     não duplica (428.1).
 *  --servico: registra o serviço "Resumo diário de e-mails" (EMAILS_RESUMO) em Administração › Serviços (428.5); a tarefa do Windows é
 *     criada por scripts\criar-agendamento-emails-resumo.ps1 (PowerShell como Administrador).
 *  --previa: depois de aplicar, mostra para cada regra quantas pessoas e pendências receberiam hoje (sem e-mails nem nomes).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-428-emails-regras.php [--simular] [--banco=gcrown_dbp] [--previa] [--menu] [--servico]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmailsLegadoSincronismo.php';
require_once dirname(__DIR__) . '/classes/EmailsRegras.php';
require_once dirname(__DIR__) . '/classes/EmailsCaixa.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
set_time_limit(0);

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$previa = in_array('--previa', $args, true);
$menu = in_array('--menu', $args, true);
$servico = in_array('--servico', $args, true);
$soBanco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8);
$env = GreenPortalDatabase::env();
$pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
    $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$val = static function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
$t0 = microtime(true);
$rel = ['ok' => true, 'migracao' => '428', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];

$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$pares = [];
foreach ($pdo->query("SELECT e.banco_dados, c.banco_legado FROM `$uni`.empresa e LEFT JOIN `$uni`.empresa_migracao_config c ON c.codempresa = e.codempresa WHERE e.banco_dados IS NOT NULL")->fetchAll() as $r) {
    $b = (string)$r['banco_dados'];
    if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $b) || !(int)$val('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$b])) continue;
    if ($soBanco !== null && strcasecmp($b, $soBanco) !== 0) continue;
    $pares[$b] = trim((string)$r['banco_legado']);
}
ksort($pares);
foreach ($pares as $banco => $legado) {
    $info = ['legado' => $legado ?: '(sem banco do legado)'];
    try {
        if ($simular) {
            $partes = EmailsRegras::partes($pdo, $banco);
            $disp = []; foreach (EmailsRegras::EVENTOS as $c => $_) $disp[$c] = isset($partes[$c]);
        } else $disp = EmailsRegras::estrutura($pdo, $banco);
        if (!$simular) {
            // 428.7: a pesquisa da Caixa de e-mails passa a filtrar as situações do resumo diário (Simulado / Na fila)
            try { EmailsCaixa::estrutura($pdo, $banco); $info['caixa_pesquisa'] = 'atualizada (Simulado e Na fila no filtro Situação)'; }
            catch (Throwable $ex) { $info['caixa_pesquisa'] = 'não atualizada: ' . $ex->getMessage(); }
        }
        $info['eventos_disponiveis'] = count(array_filter($disp)) . ' de ' . count($disp);
        $info['eventos_indisponiveis'] = array_keys(array_filter($disp, static fn($d) => !$d));
        if (!$simular) {
            // quantas pendências cada evento tem hoje (antes das regras)
            foreach ($pdo->query("SELECT EVENTO, COUNT(*) n FROM `$banco`.vw_email_candidatos GROUP BY EVENTO ORDER BY EVENTO")->fetchAll() as $x) $info['pendencias_por_evento'][$x['EVENTO']] = (int)$x['n'];
        }
        $info['migracao'] = EmailsRegras::migrar($pdo, $banco, $legado, !$simular, $disp);
        if ($previa && !$simular) {
            foreach ($pdo->query("SELECT codregra, evento, nome, dias, repetir_dias FROM `$banco`.email_regras ORDER BY evento, codregra")->fetchAll() as $rg) {
                $l = EmailsRegras::previa($pdo, $banco, (int)$rg['codregra'], 5000);
                $pessoas = count(array_unique(array_column($l, 'CODUSUARIO')));
                $itens = count(array_unique(array_map(static fn($x) => $x['REGISTRO'] . '|' . $x['CHAVE'], $l)));
                $mais = count($l) >= 5000 ? '+' : '';
                // item = pendência distinta; aviso = item x pessoa (o que vai no resumo de cada um)
                $info['previa'][] = sprintf('%d %s (%s, dias %d, repetir %d): %d%s item(ns), %d%s aviso(s) para %d pessoa(s)%s%s', $rg['codregra'], $rg['evento'], mb_substr((string)$rg['nome'], 0, 60), $rg['dias'], $rg['repetir_dias'],
                    $itens, $mais, count($l), $mais, $pessoas, ($e = count(array_filter($l, static fn($x) => (int)$x['EXTERNO'] === 1))) ? " ($e para fornecedores)" : '',
                    ($s = count(array_filter($l, static fn($x) => trim((string)$x['EMAIL']) === ''))) ? " ($s sem e-mail)" : '');
            }
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = mb_substr($e->getMessage(), 0, 500); }
    $rel['bancos'][$banco] = $info;
}
// menu "Regras de e-mail" (ao lado da Caixa de e-mails) e permissões iguais às da Configuração de e-mail
if ($menu) {
    try {
        $cat = new MenuCatalogoService($env);
        $u = $cat->universal();
        $irmao = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'ADMINISTRACAO_EMAILS_ENVIADOS']);
        if (!$irmao) throw new RuntimeException('menu ADMINISTRACAO_EMAILS_ENVIADOS não existe no universal');
        $irmao = array_change_key_case($irmao);
        $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => EmailsRegras::MENU]);
        if ($existe) { if (!$simular) $cat->replicar(EmailsRegras::MENU, null, false); $rel['menu'] = 'já existia (codmenu ' . $existe['codmenu'] . ')'; }
        elseif ($simular) $rel['menu'] = 'será criado: Regras de e-mail (ao lado de ' . ($irmao['label_pt'] ?? $irmao['label'] ?? '') . ')';
        else {
            $g = $cat->gravar(['codmenu_pai' => !empty($irmao['codmenu_pai']) ? (int)$irmao['codmenu_pai'] : null, 'modulo' => $irmao['modulo'] ?? null, 'codigo' => EmailsRegras::MENU,
                'label' => 'Regras de e-mail', 'label_pt' => 'Regras de e-mail', 'label_en' => 'E-mail rules', 'label_es' => 'Reglas de correo', 'url' => '/principal/administracao_emails_regras.php',
                'nivel' => (int)($irmao['nivel'] ?? 1), 'ordem' => (int)($irmao['ordem'] ?? 0) + 1, 'icone' => 'bi-envelope-paper', 'ativo' => 1]);
            $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
            $rel['menu'] = 'criado (codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)' . ($erros ? ', erro em: ' . implode(', ', array_keys($erros)) : '') . ')';
            if ($erros) $rel['ok'] = false;
        }
        foreach ($cat->empresas() as $banco => $p2) {
            if ($soBanco !== null && strcasecmp($banco, $soBanco) !== 0) continue;
            $base = MigracaoCrud::primeiro($p2, 'menus', ['codigo' => 'ADMINISTRACAO_EMAILS']) ?: MigracaoCrud::primeiro($p2, 'menus', ['codigo' => 'ADMINISTRACAO_EMAILS_ENVIADOS']);
            $novo = MigracaoCrud::primeiro($p2, 'menus', ['codigo' => EmailsRegras::MENU]);
            if (!$base || !$novo) { $rel['permissoes'][$banco] = $simular ? 'menu será replicado' : 'menu ausente'; continue; }
            $base = array_change_key_case($base); $novo = array_change_key_case($novo); $cont = 0;
            foreach (['permissoes', 'perfil_menus'] as $t) {
                if (!MigracaoCrud::existe($p2, $t)) continue;
                $cols = MigracaoCrud::colunas($p2, $t);
                if (!in_array('codmenu', $cols, true) || !in_array('codperfil', $cols, true)) continue;
                foreach (MigracaoCrud::selecionar($p2, $t, ['codmenu' => (int)$base['codmenu']]) as $pp) {
                    $pp = array_change_key_case($pp);
                    $flags = array_filter($pp, static fn($k) => str_starts_with((string)$k, 'pode_'), ARRAY_FILTER_USE_KEY);
                    if ($flags && !array_filter($flags)) continue;
                    if (MigracaoCrud::primeiro($p2, $t, ['codperfil' => (int)$pp['codperfil'], 'codmenu' => (int)$novo['codmenu']])) continue;
                    if (!$simular) MigracaoCrud::inserir($p2, $t, ['codperfil' => (int)$pp['codperfil'], 'codmenu' => (int)$novo['codmenu']] + $flags);
                    $cont++;
                }
            }
            $rel['permissoes'][$banco] = $cont . ($simular ? ' a criar' : ' criada(s)') . ' (como ' . $base['codigo'] . ')';
        }
    } catch (Throwable $e) { $rel['ok'] = false; $rel['menu'] = 'erro: ' . mb_substr($e->getMessage(), 0, 300); }
    // ajuda da tela (universal), entre <!-- ml428 --> e <!-- /ml428 -->
    try {
        $u = (new MenuCatalogoService($env))->universal();
        $textos = require dirname(__DIR__) . '/database/428_ajuda_emails_regras.php';
        if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem a tabela ajuda_transacoes no universal');
        foreach ($textos as $transacao => $dd) {
            $atual = null;
            foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $transacao]) as $r) if (strcasecmp((string)($r['transacao'] ?? ''), $transacao) === 0) { $atual = $r; break; }
            $dados = [];
            foreach (['pt', 'en', 'es'] as $lg) {
                $velho = trim((string)preg_replace('/\s*<!-- ml428 -->.*?<!-- \/ml428 -->/s', '', (string)($atual['texto_' . $lg] ?? '')));
                $dados['texto_' . $lg] = ($velho === '' ? '' : $velho . "\n") . "<!-- ml428 -->\n" . $dd['texto'][$lg] . "\n<!-- /ml428 -->";
                $dados['titulo_' . $lg] = $dd['titulo'][$lg];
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
    } catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda'] = 'erro: ' . mb_substr($e->getMessage(), 0, 300); }
}
// serviço em Administração › Serviços (o monitor lê o estado da tarefa GreenPortal-EmailsResumo)
if ($servico) {
    try {
        $u = (new MenuCatalogoService($env))->universal();
        if (!MigracaoCrud::existe($u, 'servicos')) throw new RuntimeException('sem a tabela servicos no universal');
        $cols = array_map('strtolower', MigracaoCrud::colunas($u, 'servicos'));
        $dados = array_intersect_key(['nome_pt' => 'Resumo diário de e-mails', 'nome_en' => 'Daily e-mail digest', 'nome_es' => 'Resumen diario de correos',
            'descricao_pt' => 'Junta os avisos das regras de e-mail ligadas (Gestão de e-mail › Regras de e-mail) em um e-mail por pessoa, todo dia às 06:47. Sem o servidor de e-mail configurado, só simula (Caixa de e-mails, situação Simulado).',
            'descricao_en' => 'Joins the notices of the e-mail rules that are on into one e-mail per person, every day at 06:47 (simulation while SMTP is not configured).',
            'descricao_es' => 'Junta los avisos de las reglas de correo activas en un correo por persona, todos los días a las 06:47 (simulación sin SMTP).',
            'host' => 'TASK_SCHEDULER', 'script' => 'scripts/emails-resumo-worker.php', 'ativo' => 1], array_flip($cols));
        $existe = MigracaoCrud::primeiro($u, 'servicos', ['codigo' => 'EMAILS_RESUMO']);
        if ($simular) $rel['servico'] = $existe ? 'será atualizado' : 'será incluído';
        elseif ($existe) { MigracaoCrud::atualizar($u, 'servicos', ['codigo' => 'EMAILS_RESUMO'], $dados); $rel['servico'] = 'atualizado'; }
        else { MigracaoCrud::inserir($u, 'servicos', ['codigo' => 'EMAILS_RESUMO'] + $dados + array_intersect_key(['porta' => 0, 'ordem' => 17], array_flip($cols))); $rel['servico'] = 'incluído'; }
    } catch (Throwable $e) { $rel['ok'] = false; $rel['servico'] = 'erro: ' . mb_substr($e->getMessage(), 0, 300); }
}
$rel['tempo_seg'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
