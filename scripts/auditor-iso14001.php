<?php
declare(strict_types=1);

/*
 * Agente Auditor ISO 14001 — serviço diário AUDITOR_ISO14001 (orquestrador, trilha 3 = Agendador do Windows, 06:40).
 * Para cada empresa com o agente ligado (Consumo de IA › Agentes de IA; sem ia_config = desligado):
 *   1. roda as verificações (classes/AuditorIso14001.php, só leitura);
 *   2. grava os achados em iso_auditor_achado (sp_crud): novo entra ABERTO; o que sumiu vira RESOLVIDO; aceito com prazo vencido
 *      que continua volta a ABERTO; resolvido que reaparece volta a ABERTO;
 *   3. manda UM alerta-resumo ao ADMINISTRADOR e aos ADM DA EMPRESA (vw_resp_auto_adm) com os abertos ainda não alertados e os de
 *      severidade alta abertos há mais de 30 dias desde o último alerta — só se existir storage/auditor_iso14001/alertas.ok;
 *   4. registra a execução em iso_auditor_execucao.
 * Uso: php scripts\auditor-iso14001.php [--simular] [--banco=gmodelo_dbp] [--dominios] [--amostras=3] [--todas]
 *   --simular  só mostra (não grava, não alerta)   --todas  inclui as empresas com o agente desligado (só com --simular)
 *   --agente=HOM  agente de Homologação de Fornecedores (classes/AuditorHomologacao.php); padrão ISO (Agente ISO 14001).
 *     Migração 528: cada agente tem os seus achados (coluna AGENTE = ISO14001 | HOMOLOGACAO) e sua execução; o HOM é o serviço AUDITOR_HOMOLOGACAO.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/AuditorIso14001.php';
require_once dirname(__DIR__) . '/classes/AuditorHomologacao.php';

date_default_timezone_set('America/Sao_Paulo');
@set_time_limit(0);
ini_set('memory_limit', '1024M');
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$dominios = in_array('--dominios', $args, true);
$todas = $simular && in_array('--todas', $args, true);
$amostras = 3; $filtro = []; $agente = 'ISO';
foreach ($args as $a) {
    if (preg_match('/^--amostras=(\d+)$/', $a, $m)) $amostras = (int)$m[1];
    if (preg_match('/^--agente=(ISO|HOM)$/i', $a, $m)) $agente = strtoupper($m[1]);
    if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
}
$raiz = dirname(__DIR__);
$t0 = microtime(true);
$alertasLigados = is_file($raiz . '/storage/auditor_iso14001/alertas.ok');
// lg851: alerta por empresa (storage/auditor_iso14001/alertas_bancos.json, gravado por scripts/auditor-agentes-ligar.php):
// {"gcrown_dbp": {"alertas": false, "excluir": [1]}} — empresa sem entrada segue o arquivo geral alertas.ok.
$alertasBancos = [];
if (is_file($raiz . '/storage/auditor_iso14001/alertas_bancos.json')) { $j = json_decode((string)file_get_contents($raiz . '/storage/auditor_iso14001/alertas_bancos.json'), true); if (is_array($j)) $alertasBancos = $j; }
$AGS = [
    'ISO' => ['cls' => AuditorIso14001::class, 'cod' => 'ISO14001', 'nome' => 'Agente ISO 14001', 'link' => '/principal/agente_iso14001.php', 'menu' => 'IA e agentes › Agente ISO 14001'],
    'HOM' => ['cls' => AuditorHomologacao::class, 'cod' => 'HOMOLOGACAO', 'nome' => 'Agente de Homologação', 'link' => '/principal/agente_iso14001.php?agente=HOM', 'menu' => 'IA e agentes › Agente de Homologação'],
];
$AG = $AGS[$agente]; $CLS = $AG['cls'];
$rel = ['ok' => true, 'agente' => $agente, 'quando' => date('Y-m-d H:i:s'), 'modo' => $simular ? 'SIMULACAO' : 'GRAVAR', 'alertas' => $alertasLigados ? 'ligados' : 'desligados (falta storage/auditor_iso14001/alertas.ok)', 'empresas' => []];

@mkdir($raiz . '/storage/runtime', 0775, true);
$trava = fopen($raiz . '/storage/runtime/auditor-' . strtolower($agente) . '.lock', 'c');
if (!$simular && (!$trava || !flock($trava, LOCK_EX | LOCK_NB))) { echo json_encode($rel + ['mensagem' => 'outra execução está rodando'], JSON_UNESCAPED_UNICODE), PHP_EOL; exit(0); }

$SEV = ['ALTA' => 'alta', 'MEDIA' => 'média', 'BAIXA' => 'baixa'];
$agora = date('Y-m-d H:i:s'); $hoje = date('Y-m-d');
$env = GreenPortalDatabase::env();
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $e = ['banco' => $banco];
    $t1 = microtime(true); $codexec = 0; $pdo = null;
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $cfg = IaConfiguracao::ler($pdo);
        $ligado = $cfg['INSTALADA'] && !in_array($CLS::TIPO, $cfg['AGENTES_DESLIGADOS'], true);
        $temTabela = MigracaoCrud::existe($pdo, 'iso_auditor_achado');
        $temAgente = $temTabela && in_array('agente', MigracaoCrud::colunas($pdo, 'iso_auditor_achado'), true);
        $doAgente = static fn(array $x): bool => strtoupper((string)($x['AGENTE'] ?? 'ISO14001')) === $AG['cod'];
        if (!$ligado && !$todas) { $rel['empresas'][$banco] = ['agente' => 'desligado']; continue; }
        if (!$simular && !$temTabela) { $rel['empresas'][$banco] = ['agente' => 'ligado', 'aviso' => 'sem a migração 527 (iso_auditor_achado)']; continue; }
        if (!$simular && $agente !== 'ISO' && !$temAgente) { $rel['empresas'][$banco] = ['agente' => 'ligado', 'aviso' => 'sem a migração 528 (coluna AGENTE)']; continue; }
        $comAg = $temAgente ? ['AGENTE' => $AG['cod']] : [];
        if (!$simular) $codexec = MigracaoCrud::inserir($pdo, 'iso_auditor_execucao', ['INICIO_EM' => $agora, 'SITUACAO' => 'RODANDO'] + $comAg);

        $ag = new $CLS($pdo);
        $ach = $ag->verificar();
        $porSev = ['ALTA' => 0, 'MEDIA' => 0, 'BAIXA' => 0]; $porRegra = [];
        foreach ($ach as $a) {
            $porSev[$a['severidade']]++;
            $r = &$porRegra[$a['regra']];
            $r ??= ['clausula' => $a['clausula'], 'titulo' => $CLS::titulo($a['regra']), 'achados' => 0, 'itens' => 0, 'amostras' => []];
            $r['achados']++; $r['itens'] += (int)$a['qtd'];
            if (count($r['amostras']) < $amostras) $r['amostras'][] = '[' . $a['severidade'] . '] ' . $a['item'] . ' | ' . mb_substr($a['evidencia'], 0, 300) . ' | ' . $a['link'];
            unset($r);
        }
        $e += ['agente' => $ligado ? 'ligado' : 'desligado (simulado com --todas)', 'achados' => count($ach), 'por_severidade' => $porSev, 'por_regra' => $porRegra, 'avisos' => $ag->avisos];
        if ($dominios) { foreach ($ag->dominios as &$d) { arsort($d); $d = array_slice($d, 0, 15, true); } unset($d); $e['dominios'] = $ag->dominios; }

        // ------------------------------------------------ comparação com o que já está gravado
        $atuais = [];
        if ($temTabela) foreach (MigracaoCrud::selecionar($pdo, 'vw_iso_auditor_achado') as $x) { $x = array_change_key_case($x, CASE_UPPER); if ($doAgente($x)) $atuais[(string)$x['CHAVE']] = $x; }
        $novos = 0; $reabertos = 0; $resolvidos = 0; $vistos = [];
        foreach ($ach as $a) {
            $vistos[$a['chave']] = true;
            $campos = ['REGRA' => $a['regra'], 'AREA' => $a['area'], 'CLAUSULA' => $a['clausula'], 'SEVERIDADE' => $a['severidade'], 'CODUNIDADE' => $a['codunidade'], 'UNIDADE' => mb_substr($a['unidade'], 0, 150),
                'ITEM' => $a['item'], 'EVIDENCIA' => $a['evidencia'], 'LINK' => mb_substr($a['link'], 0, 1000), 'REFERENCIA' => $a['referencia'], 'QTD' => (int)$a['qtd'], 'ULTIMO_EM' => $agora];
            $x = $atuais[$a['chave']] ?? null;
            if (!$x) { $novos++; if (!$simular) MigracaoCrud::inserir($pdo, 'iso_auditor_achado', ['CHAVE' => $a['chave'], 'SITUACAO' => 'ABERTO', 'PRIMEIRO_EM' => $agora] + $comAg + $campos); continue; }
            $sit = (string)$x['SITUACAO'];
            if ($sit === 'RESOLVIDO' || ($sit === 'ACEITO' && (string)($x['ACEITO_ATE'] ?? '') !== '' && substr((string)$x['ACEITO_ATE'], 0, 10) < $hoje)) {
                $reabertos++; $campos += ['SITUACAO' => 'ABERTO', 'RESOLVIDO_EM' => null, 'ALERTADO_EM' => null];
            }
            if (!$simular) MigracaoCrud::atualizar($pdo, 'iso_auditor_achado', ['CODACHADO' => (int)$x['CODACHADO']], $campos);
        }
        foreach ($atuais as $k => $x) {
            if (isset($vistos[$k]) || (string)$x['SITUACAO'] === 'RESOLVIDO') continue;
            $resolvidos++;
            if (!$simular) MigracaoCrud::atualizar($pdo, 'iso_auditor_achado', ['CODACHADO' => (int)$x['CODACHADO']], ['SITUACAO' => 'RESOLVIDO', 'RESOLVIDO_EM' => $agora]);
        }
        $e += ['novos' => $novos, 'reabertos' => $reabertos, 'resolvidos' => $resolvidos];

        // ------------------------------------------------ alerta-resumo
        $nAlertas = 0;
        if (!$simular) {
            $abertos = array_map(static fn($x) => array_change_key_case($x, CASE_UPPER), MigracaoCrud::selecionar($pdo, 'vw_iso_auditor_achado', ['SITUACAO' => 'ABERTO']));
            $abertos = array_values(array_filter($abertos, static fn($x) => (string)$x['SITUACAO'] === 'ABERTO' && $doAgente($x)));
            $limite = date('Y-m-d H:i:s', strtotime('-30 days'));
            $paraAvisar = array_values(array_filter($abertos, static fn($x) => trim((string)($x['ALERTADO_EM'] ?? '')) === ''));
            $lembrar = array_values(array_filter($abertos, static fn($x) => trim((string)($x['ALERTADO_EM'] ?? '')) !== '' && (string)$x['SEVERIDADE'] === 'ALTA' && (string)$x['ALERTADO_EM'] < $limite));
            $e['para_alertar'] = count($paraAvisar); $e['lembretes'] = count($lembrar);
            $cfgAl = is_array($alertasBancos[$banco] ?? null) ? $alertasBancos[$banco] : [];
            // migração 529: a configuração da tela (IA e agentes › Agentes auditores) manda; sem linha para o agente = sem alerta
            if (MigracaoCrud::existe($pdo, 'iso_auditor_config')) {
                $lin = null; foreach (MigracaoCrud::selecionar($pdo, 'vw_iso_auditor_config', ['AGENTE' => $AG['cod']]) as $x) { $x = array_change_key_case($x, CASE_UPPER); if (strtoupper((string)$x['AGENTE']) === $AG['cod']) $lin = $x; }
                $cfgAl = ['alertas' => $lin !== null && (int)$lin['ALERTAS'] === 1, 'excluir' => $lin ? array_values(array_filter(array_map('intval', explode(',', (string)($lin['EXCLUIR'] ?? ''))))) : []];
            }
            $alertaAqui = $alertasLigados && ($cfgAl['alertas'] ?? true) !== false;
            if (!$alertaAqui) $e['alertas'] = 'desligados nesta empresa (IA e agentes › Agentes auditores)';
            if (($paraAvisar || $lembrar) && $alertaAqui) {
                $destinos = [];
                try { foreach ($pdo->query('SELECT CODUSUARIO FROM vw_resp_auto_adm')->fetchAll(PDO::FETCH_COLUMN) as $c) if ((int)$c > 0 && !in_array((int)$c, array_map('intval', (array)($cfgAl['excluir'] ?? [])), true)) $destinos[(int)$c] = true; } catch (Throwable $x) { $e['avisos'][] = 'vw_resp_auto_adm: ' . $x->getMessage(); }
                if (!$destinos) $e['avisos'][] = 'nenhum ADMINISTRADOR / ADM DA EMPRESA em vw_resp_auto_adm: alerta não enviado';
                else {
                    $cont = ['ALTA' => 0, 'MEDIA' => 0, 'BAIXA' => 0]; foreach ($paraAvisar as $x) $cont[(string)$x['SEVERIDADE']] = ($cont[(string)$x['SEVERIDADE']] ?? 0) + 1;
                    usort($paraAvisar, static fn($a, $b) => [$CLS::SEVERIDADES[$b['SEVERIDADE']] ?? 0, $a['REGRA']] <=> [$CLS::SEVERIDADES[$a['SEVERIDADE']] ?? 0, $b['REGRA']]);
                    $titulo = $paraAvisar ? $AG['nome'] . ': ' . count($paraAvisar) . ' possível(is) problema(s) de auditoria' : $AG['nome'] . ': ' . count($lembrar) . ' problema(s) de severidade alta continuam abertos';
                    $l = [];
                    if ($paraAvisar) {
                        $l[] = 'Verificação de ' . date('d/m/Y') . ': ' . count($paraAvisar) . ' achado(s) novo(s) — ' . $cont['ALTA'] . ' de severidade alta, ' . $cont['MEDIA'] . ' média e ' . $cont['BAIXA'] . ' baixa.';
                        // 17/12 (lg846): um resumo por verificação (regra), não os 8 primeiros itens — antes vinham 8 fornecedores da mesma regra
                        $porRegra = [];
                        foreach ($paraAvisar as $x) { $k = (string)$x['REGRA']; $porRegra[$k] ??= ['sev' => (string)$x['SEVERIDADE'], 'cl' => (string)$x['CLAUSULA'], 'n' => 0]; $porRegra[$k]['n'] += max(1, (int)($x['QTD'] ?? 1)); }
                        uasort($porRegra, static fn($a, $b) => [$CLS::SEVERIDADES[$b['sev']] ?? 0, $b['n']] <=> [$CLS::SEVERIDADES[$a['sev']] ?? 0, $a['n']]);
                        foreach (array_slice($porRegra, 0, 10, true) as $k => $x) $l[] = '• [' . $SEV[$x['sev']] . ' · ' . $x['cl'] . '] ' . $CLS::titulo($k) . ': ' . $x['n'];
                        if (count($porRegra) > 10) $l[] = '… e mais ' . (count($porRegra) - 10) . ' tipo(s) de achado.';
                    }
                    if ($lembrar) $l[] = 'Continuam abertos há mais de 30 dias (severidade alta): ' . count($lembrar) . '.';
                    if ($resolvidos) $l[] = 'Resolvidos desde a última verificação: ' . $resolvidos . '.';
                    $l[] = 'Abra ' . $AG['menu'] . ' para ver a evidência de cada achado, abrir o item ou aceitar com justificativa.';
                    foreach (array_keys($destinos) as $cu) {
                        try {
                            GreenPortalDatabase::call($pdo, 'CALL sp_crud_insert(:tabela, :dados)', ['tabela' => 'alertas', 'dados' => json_encode(['codusuario' => $cu, 'titulo' => mb_substr($titulo, 0, 200),
                                'mensagem' => implode("\n", $l), 'link' => $AG['link'], 'lido' => 0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                            $nAlertas++;
                        } catch (Throwable $x) { $e['avisos'][] = 'alerta para ' . $cu . ' não enviado: ' . $x->getMessage(); }
                    }
                    if ($nAlertas) foreach (array_merge($paraAvisar, $lembrar) as $x) MigracaoCrud::atualizar($pdo, 'iso_auditor_achado', ['CODACHADO' => (int)$x['CODACHADO']], ['ALERTADO_EM' => $agora]);
                }
            }
            $e['alertas_enviados'] = $nAlertas;
            MigracaoCrud::atualizar($pdo, 'iso_auditor_execucao', ['CODEXEC' => $codexec], ['FIM_EM' => date('Y-m-d H:i:s'), 'SITUACAO' => 'CONCLUIDO', 'ACHADOS' => count($ach), 'NOVOS' => $novos + $reabertos,
                'RESOLVIDOS' => $resolvidos, 'ALTA' => $porSev['ALTA'], 'MEDIA' => $porSev['MEDIA'], 'BAIXA' => $porSev['BAIXA'], 'ALERTAS' => $nAlertas,
                'MENSAGEM' => mb_substr($ag->avisos ? 'Avisos: ' . implode(' | ', $ag->avisos) : 'OK', 0, 1000)]);
        }
    } catch (Throwable $ex) {
        $rel['ok'] = false; $e['erro'] = 'ERRO: ' . $ex->getMessage();
        if ($codexec && $pdo) { try { MigracaoCrud::atualizar($pdo, 'iso_auditor_execucao', ['CODEXEC' => $codexec], ['FIM_EM' => date('Y-m-d H:i:s'), 'SITUACAO' => 'ERRO', 'MENSAGEM' => mb_substr($ex->getMessage(), 0, 1000)]); } catch (Throwable) {} }
    }
    $e['segundos'] = round(microtime(true) - $t1, 1);
    $rel['empresas'][$banco] = $e;
}
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
