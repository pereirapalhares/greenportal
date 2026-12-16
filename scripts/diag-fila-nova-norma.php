<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura) da fila de "norma nova" pendente do Acompanhamento das leis (lei_monitor_achado, TIPO NOVA_NORMA,
 * SITUACAO PENDENTE). Reaplica às pendências as regras ATUAIS (temas de database/480_temas_rascunho.json revistos em 15/12/2026 e os
 * filtros de "não é norma" do detector e dos leitores estaduais) e mostra quantas não seriam geradas hoje, por motivo, por fonte,
 * por tema e por mês, com exemplos. Não grava nada: a limpeza da fila, se houver, é decisão do ADMINISTRADOR e vem depois.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-fila-nova-norma.php > C:\Temp\diagfila.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';
ini_set('memory_limit', '1024M');

$c = static fn(string $classe, string $nome): string => (string)(new ReflectionClassConstant($classe, $nome))->getValue();
$sa = static fn(string $s): string => LeiMonitorTexto::semAcento($s);
$out = ['ok' => true, 'quando' => date('c')];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $temas = [];
    foreach (json_decode((string)file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) ?: [] as $t)
        if (($t['regex'] ?? '') !== '') $temas[(string)$t['codigo']] = '/' . str_replace('/', '\/', $sa((string)$t['regex'])) . '/u';
    $F = [
        'ato_nao_normativo' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_ATO'), 'ato'],
        'ementa_nao_normativa' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_EMENTA'), 'ementa'],
        'financeiro' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_FINANCEIRO'), 'ementa'],
        'pessoal' => [$c('LeiMonitorDetector', 'RE_PESSOAL'), 'ementa'],
        'orgao_fora' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_ORGAO'), 'orgao'],
        'estadual_nao_norma' => [$c('LeiMonitorEstadual', 'RE_NAO_NORMA_ESTADUAL'), 'ementa_estadual'],
    ];
    $R = ['pendentes' => 0, 'continuam' => 0, 'sairiam' => 0, 'motivo' => [], 'por_fonte' => [], 'por_mes' => [], 'temas_dos_que_continuam' => [], 'exemplos_sairiam' => [], 'exemplos_continuam' => []];
    $pdo = $leg; $pdo->exec('SET SESSION group_concat_max_len = 16777216');
    for ($off = 0; ; $off += 500) {
        $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 500, ?)'); $s->execute(['lei_monitor_achado', json_encode(['TIPO' => 'NOVA_NORMA', 'SITUACAO' => 'PENDENTE']), $off]);
        $n = 0;
        while ($a = $s->fetch(PDO::FETCH_ASSOC)) {
            $n++; $a = array_change_key_case($a, CASE_UPPER);
            if ((string)($a['TIPO'] ?? '') !== 'NOVA_NORMA' || (string)($a['SITUACAO'] ?? '') !== 'PENDENTE') continue;
            $R['pendentes']++;
            $fonte = (string)($a['FONTE'] ?? '?'); $mes = substr((string)($a['DATA_PUBLICACAO'] ?? ''), 0, 7);
            $ementa = $sa((string)($a['EMENTA'] ?? '')); $base = $ementa !== '' ? $ementa : $sa(mb_substr((string)($a['TRECHO'] ?? ''), 0, 600));
            $txt = ['ato' => $sa((string)($a['ATO'] ?? '')), 'ementa' => $ementa, 'orgao' => $sa((string)($a['ORGAO'] ?? '')), 'ementa_estadual' => $fonte !== 'DOU' && !str_starts_with($fonte, 'INLABS') ? $ementa : ''];
            $motivos = [];
            foreach ($F as $nome => [$re, $campo]) if ($txt[$campo] !== '' && @preg_match($re, $txt[$campo])) $motivos[] = $nome;
            $ts = []; foreach ($temas as $cod => $re) if (preg_match($re, $base)) $ts[] = $cod;
            if (!$ts) $motivos[] = 'sem_tema';
            $R['por_fonte'][$fonte]['pendentes'] = ($R['por_fonte'][$fonte]['pendentes'] ?? 0) + 1;
            $R['por_mes'][$mes]['pendentes'] = ($R['por_mes'][$mes]['pendentes'] ?? 0) + 1;
            $linha = $fonte . ' · ' . $mes . ' · ' . mb_substr((string)($a['ATO'] ?? ''), 0, 70) . ' · ' . mb_substr((string)($a['EMENTA'] ?? ''), 0, 150);
            if ($motivos) {
                $R['sairiam']++; $m1 = $motivos[0];
                $R['motivo'][$m1] = ($R['motivo'][$m1] ?? 0) + 1;
                $R['por_fonte'][$fonte]['sairiam'] = ($R['por_fonte'][$fonte]['sairiam'] ?? 0) + 1;
                $R['por_mes'][$mes]['sairiam'] = ($R['por_mes'][$mes]['sairiam'] ?? 0) + 1;
                if (count($R['exemplos_sairiam'][$m1] ?? []) < 8) $R['exemplos_sairiam'][$m1][] = $linha;
            } else {
                $R['continuam']++;
                foreach ($ts as $t) $R['temas_dos_que_continuam'][$t] = ($R['temas_dos_que_continuam'][$t] ?? 0) + 1;
                $t0 = $ts[0]; if (count($R['exemplos_continuam'][$t0] ?? []) < 4) $R['exemplos_continuam'][$t0][] = implode(',', $ts) . ' · ' . $linha;
            }
        }
        $s->closeCursor(); $s = null;
        if ($n < 500) break;
    }
    arsort($R['motivo']); arsort($R['temas_dos_que_continuam']); ksort($R['por_mes']);
    uasort($R['por_fonte'], static fn($x, $y) => ($y['pendentes'] ?? 0) <=> ($x['pendentes'] ?? 0));
    $out['fila'] = $R;
} catch (Throwable $e) { $out['ok'] = false; $out['erro'] = $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
