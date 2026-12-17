<?php
declare(strict_types=1);

/*
 * Serviço LEI_MONITOR (migração 481, Fase 7 do plano de requisitos, 10/12/2026) — acompanhamento diário das leis pelo Diário Oficial da União.
 * Roda pelo orquestrador (trilha 3 = tarefa do Agendador do Windows), 1 vez ao dia às 07:35. Também pode ser rodado à mão.
 *
 * 1. Índice das leis FEDERAIS vigentes do catálogo (vw_lei_monitor_indice; revogadas ficam fora; normas ABNT não saem no DOU),
 *    com quantas empresas/unidades usam cada uma (só contagens; nenhum dado de cliente sai do servidor).
 * 2. Baixa do INLABS (Imprensa Nacional) as seções da fonte DOU_INLABS (lei_monitor_fonte: usuário, senha cifrada, seções, dias;
 *    tela Manutenção Legal › Fontes de acompanhamento das leis). Fonte inativa ou sem credenciais: registra e sai.
 * 3. Em cada ato, procura citações das leis do índice:
 *      - em trecho que revoga ("revoga", "ficam revogados"...) → REVOGACAO;
 *      - em frase que altera ("altera", "nova redação", "acrescenta", "passa a vigorar", "prorroga", "suspende") → ALTERACAO;
 *      - em frase que regulamenta → REGULAMENTACAO;
 *      - só citada na ementa → CITACAO.  (Citações soltas no corpo — "considerando", "nos termos" — são ignoradas.)
 *    Resolução, portaria, instrução normativa etc. só casam se o órgão da lei (CONAMA, IBAMA, ANVISA...) aparecer perto da citação
 *    ou no órgão do ato; sem órgão identificável a confiança fica MEDIA.
 *    Atos normativos novos de órgãos acompanhados, com ementa de algum tema de aplicabilidade (database/480_temas_rascunho.json) → NOVA_NORMA.
 * 4. Grava em lei_monitor_achado (PENDENTE) e lei_monitor_execucao. O ADMINISTRADOR confirma ou descarta na tela; nada muda no catálogo aqui.
 * 5. (13/12/2026) Depois do DOU, as fontes ESTADUAIS ativas (leitores ALESP = SP e PR_CASACIVIL = PR; classes/LeiMonitorEstadual.php).
 *    Falha num estado fica no relatório e na execução daquela fonte, sem derrubar o DOU. --sem-estaduais pula esta etapa.
 *
 * Uso: php scripts\lei-monitor-worker.php [--simular] [--data=AAAA-MM-DD] [--dias=N] [--secoes=DO1,DO1E] [--forcar] [--zip=arquivo.zip]
 *   --simular  lê e mostra o que acharia, sem gravar      --dias=N  N dias até a data (máx. 120; o INLABS guarda ~4 meses)
 *   --forcar   relê edições já lidas                       --zip     lê um zip já baixado (teste), no lugar do INLABS
 *   --completar-texto  (migração 484) grava o texto do ato nos achados já existentes que ainda não têm (use com --forcar --dias=N)
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/LeiMonitor.php';
require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';

date_default_timezone_set('America/Sao_Paulo');
@set_time_limit(0);
$op = ['simular' => false, 'forcar' => false, 'completar' => false, 'data' => date('Y-m-d'), 'dias' => 0, 'secoes' => [], 'zip' => ''];
foreach (array_slice($argv ?? [], 1) as $a) {
    if ($a === '--simular') $op['simular'] = true;
    elseif ($a === '--forcar') $op['forcar'] = true;
    elseif ($a === '--completar-texto') $op['completar'] = true;
    elseif ($a === '--sem-estaduais') $op['sem_estaduais'] = true;
    elseif (preg_match('/^--data=(\d{4}-\d{2}-\d{2})$/', $a, $m)) $op['data'] = $m[1];
    elseif (preg_match('/^--dias=(\d+)$/', $a, $m)) $op['dias'] = max(1, min(120, (int)$m[1]));
    elseif (preg_match('/^--secoes=([A-Z0-9,]+)$/', $a, $m)) $op['secoes'] = array_values(array_intersect(explode(',', $m[1]), ['DO1', 'DO1E', 'DO2', 'DO2E', 'DO3', 'DO3E']));
    elseif (preg_match('/^--zip=(.+)$/', $a, $m)) $op['zip'] = $m[1];
}
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'modo' => $op['simular'] ? 'SIMULACAO' : 'GRAVAR', 'edicoes' => [], 'achados' => ['novos' => 0, 'ja_existiam' => 0, 'por_tipo' => []]];
$t0 = microtime(true);
$env = GreenPortalDatabase::env();

try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_achado')) throw new RuntimeException('Rode antes a migração 481 (lei_monitor_achado não existe).');
    $temTexto = in_array('texto_html', MigracaoCrud::colunas($leg, 'lei_monitor_achado'), true); // migração 484
    $rel['achados']['textos_completados'] = 0;

    // 1. índice
    $uso = [];
    foreach (EmpresasBancos::lista($env) as $banco) {
        try {
            $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if (!MigracaoCrud::existe($p, 'legislacaoxempresa')) continue;
            foreach (MigracaoCrud::selecionar($p, 'legislacaoxempresa') as $r) {
                $r = array_change_key_case($r, CASE_UPPER); $c = (int)($r['CODLEGISLACAO'] ?? 0); if ($c < 1) continue;
                $uso[$c]['e'][$banco] = true; $uso[$c]['u'][$banco . ':' . (int)($r['CODUNIDADE'] ?? 0)] = true;
            }
        } catch (Throwable $e) { $rel['avisos'][] = $banco . ': ' . $e->getMessage(); }
    }
    $idx = new LeiMonitorIndice();
    foreach (MigracaoCrud::selecionar($leg, 'vw_lei_monitor_indice') as $l) {
        $l = array_change_key_case($l, CASE_UPPER);
        if (stripos((string)($l['DSCAMBITO'] ?? ''), 'federal') !== 0) continue;
        if (stripos((string)($l['SITUACAO_LEI'] ?? ''), 'revog') !== false) continue;
        $c = (int)$l['CODLEGISLACAO'];
        $idx->adicionar($c, (string)$l['CODIGO'], (string)($l['DSCTIPO'] ?? ''), (string)($l['NR'] ?? ''), (string)($l['ANO'] ?? ''), count($uso[$c]['e'] ?? []), count($uso[$c]['u'] ?? []));
    }
    $rel['indice'] = $idx->resumo();
    $temas = json_decode((string)@file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) ?: [];
    $det = new LeiMonitorDetector($idx, $temas);

    // 2. edições
    $lidas = [];
    foreach (MigracaoCrud::selecionar($leg, 'vw_lei_monitor_execucao', ['SITUACAO' => 'OK']) as $x) { $x = array_change_key_case($x, CASE_UPPER); $lidas[substr((string)$x['DATA_EDICAO'], 0, 10) . '|' . $x['SECAO']] = true; }
    $inlabs = null; $fonte = null;
    if ($op['zip'] === '') {
        $fonte = null; if (MigracaoCrud::existe($leg, 'lei_monitor_fonte')) foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_fonte', ['CODIGO' => 'DOU_INLABS']) as $fx) if (strtoupper((string)(array_change_key_case($fx, CASE_UPPER)['CODIGO'] ?? '')) === 'DOU_INLABS') $fonte = $fx;
        $fonte = $fonte ? array_change_key_case($fonte, CASE_UPPER) : null;
        $email = trim((string)($fonte['USUARIO'] ?? '')); $senha = LeiMonitorFontes::decifrar((string)($fonte['SENHA_CIFRADA'] ?? ''), $env);
        $motivo = !$fonte ? 'fonte DOU_INLABS não cadastrada (migração 481)' : ((int)$fonte['ATIVA'] !== 1 ? 'fonte DOU_INLABS desativada na tela de fontes' : ($email === '' || $senha === '' ? 'faltam usuário e senha do INLABS na tela Fontes de acompanhamento das leis' : ''));
        if ($motivo !== '') {
            $sit = $fonte && (int)$fonte['ATIVA'] !== 1 ? 'DESATIVADA' : 'SEM_CREDENCIAL';
            $rel['edicoes'][] = "$sit: $motivo";
            if (!$op['simular']) {
                MigracaoCrud::inserir($leg, 'lei_monitor_execucao', ['DATA_EDICAO' => $op['data'], 'FONTE' => 'DOU', 'SITUACAO' => $sit, 'MENSAGEM' => $motivo]);
                if ($fonte) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$fonte['CODFONTE']], ['ULTIMA_LEITURA_EM' => date('Y-m-d H:i:s'), 'ULTIMO_RESULTADO' => mb_substr("$sit: $motivo", 0, 1000), 'ULTIMOS_ACHADOS' => 0]);
            }
            $datas = [];
        } else {
            $inlabs = new LeiMonitorInlabs($email, $senha, dirname(__DIR__) . '/storage/runtime/lei-monitor');
            if (!$op['secoes']) $op['secoes'] = array_values(array_intersect(array_map('trim', explode(',', strtoupper((string)($fonte['SECOES'] ?: 'DO1,DO1E')))), ['DO1', 'DO1E', 'DO2', 'DO2E', 'DO3', 'DO3E'])) ?: ['DO1', 'DO1E'];
        }
    }
    if ($op['dias'] < 1) $op['dias'] = max(1, min(120, (int)($fonte['DIAS_LEITURA'] ?? 2)));
    if (!isset($datas)) { $datas = []; for ($i = $op['dias'] - 1; $i >= 0; $i--) $datas[] = date('Y-m-d', strtotime($op['data'] . " -$i day")); }
    $exemplos = [];
    $lotes = $op['zip'] !== '' ? [['zip', 'ZIP', $op['zip']]] : [];
    foreach ($datas as $d) foreach ($op['secoes'] as $s) $lotes[] = [$d, $s, null];
    foreach ($lotes as [$d, $s, $arq]) {
        $rot = $d . ' ' . $s;
        if ($arq === null && isset($lidas[$d . '|' . $s]) && !$op['forcar']) { $rel['edicoes'][] = "$rot: já lida"; continue; }
        $sit = 'OK'; $msg = ''; $nArt = 0; $nAch = 0;
        try {
            if ($arq === null) { $arq = $inlabs->baixar($d, $s); if ($arq === null) { $sit = 'SEM_EDICAO'; $msg = 'sem edição (404)'; } }
            if ($arq !== null) {
                foreach (LeiMonitorDou::artigos($arq) as $art) {
                    $nArt++;
                    foreach ($det->analisar($art) as $a) {
                        $rel['achados']['por_tipo'][$a['TIPO']] = ($rel['achados']['por_tipo'][$a['TIPO']] ?? 0) + 1;
                        if (count($exemplos[$a['TIPO']] ?? []) < 25) $exemplos[$a['TIPO']][] = $a['CONFIANCA'] . ' · ' . ($a['LEI_CITADA'] ?? '') . ' · ' . mb_substr((string)$a['ATO'], 0, 90) . ' · ' . mb_substr((string)$a['TRECHO'], 0, 160);
                        if (!$temTexto) unset($a['TEXTO_HTML']);
                        $exist = array_values(array_filter(MigracaoCrud::selecionar($leg, 'lei_monitor_achado', ['CHAVE' => $a['CHAVE']]), static fn($r) => (string)(array_change_key_case($r, CASE_UPPER)['CHAVE'] ?? '') === $a['CHAVE'])); // texto compara com LIKE no glegislacao: confere igual
                        if ($exist) {
                            $rel['achados']['ja_existiam']++;
                            $ex = array_change_key_case($exist[0], CASE_UPPER);
                            $velho = trim((string)($ex['TEXTO_HTML'] ?? '')); $novo = (string)($a['TEXTO_HTML'] ?? '');
                            // lg834: também troca o texto de achado ainda aberto quando o novo é bem maior (ato longo agora juntado em um só)
                            $maior = $velho !== '' && in_array((string)($ex['SITUACAO'] ?? ''), ['PENDENTE', 'ACOMPANHAMENTO'], true) && mb_strlen(strip_tags($novo)) > 1.2 * mb_strlen(strip_tags($velho));
                            if ($op['completar'] && $temTexto && $novo !== '' && ($velho === '' || $maior)) {
                                $rel['achados']['textos_completados']++;
                                if (!$op['simular']) MigracaoCrud::atualizar($leg, 'lei_monitor_achado', ['CODACHADO' => (int)$ex['CODACHADO']], ['TEXTO_HTML' => $a['TEXTO_HTML']]);
                            }
                            continue;
                        }
                        $nAch++; $rel['achados']['novos']++;
                        if (!$op['simular']) MigracaoCrud::inserir($leg, 'lei_monitor_achado', array_filter($a, static fn($v) => $v !== null));
                    }
                }
                if ($op['zip'] === '') @unlink($arq);
            }
        } catch (Throwable $e) { $sit = 'ERRO'; $msg = $e->getMessage(); $rel['ok'] = $rel['ok'] && $e instanceof LeiMonitorAviso; }
        $rel['edicoes'][] = "$rot: $sit · $nArt atos · $nAch achados novos" . ($msg !== '' ? " · $msg" : '');
        if (!$op['simular'] && $op['zip'] === '') MigracaoCrud::inserir($leg, 'lei_monitor_execucao', ['DATA_EDICAO' => $d, 'FONTE' => 'DOU', 'SECAO' => $s, 'SITUACAO' => $sit, 'ARTIGOS' => $nArt, 'ACHADOS' => $nAch, 'MENSAGEM' => mb_substr($msg, 0, 1000)]);
    }
    $rel['exemplos'] = $exemplos;
    if (!$op['simular'] && $inlabs && $fonte) {
        $resumo = implode(' | ', array_slice($rel['edicoes'], -4));
        MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$fonte['CODFONTE']], ['ULTIMA_LEITURA_EM' => date('Y-m-d H:i:s'), 'ULTIMO_RESULTADO' => mb_substr($resumo, 0, 1000), 'ULTIMOS_ACHADOS' => (int)$rel['achados']['novos']]);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
// 5. fontes estaduais ativas (13/12/2026)
if (empty($op['sem_estaduais']) && $op['zip'] === '' && isset($leg)) {
    try {
        $temasEst = json_decode((string)@file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) ?: [];
        $rel['estaduais'] = (new LeiMonitorEstadual($leg, $env, dirname(__DIR__) . '/storage/lei_monitor/estadual', $op['simular'], $temasEst))->executar();
    } catch (Throwable $e) { $rel['estaduais'] = ['erro' => $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()]; }
}
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
