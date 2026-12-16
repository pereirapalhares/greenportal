<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura) da fila de "norma nova" da Argentina (lei_monitor_achado, FONTE AR_INFOLEG / AR_INFOLEG_MERCOSUL,
 * PENDENTE). Essas pendências vieram do funil em espanhol (storage/lei_monitor/intl/filtros.json: temas com termos fortes/fracos,
 * faixas ALTA/MÉDIA por pontos) — o mapa de temas em português não vale para elas. Mostra a fila por faixa, tema, década, pontos e
 * termos fortes que a fizeram entrar, com exemplos, para decidir o ajuste do funil e a limpeza. Não grava nada.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-fila-argentina.php > C:\Temp\diagar.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';
ini_set('memory_limit', '1024M');
date_default_timezone_set('America/Sao_Paulo');
$out = ['ok' => true, 'quando' => date('Y-m-d H:i:s')];
$inc = static function (array &$a, string $k, int $n = 1): void { $a[$k] = ($a[$k] ?? 0) + $n; };
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $leg->exec('SET SESSION group_concat_max_len = 16777216');
    $R = ['pendentes' => 0, 'por_faixa' => [], 'por_tema' => [], 'por_faixa_tema' => [], 'por_decada' => [], 'por_pontos' => [], 'so_um_termo_forte' => [], 'termos_fortes' => [], 'por_tipo_ato' => [], 'exemplos' => []];
    for ($off = 0; ; $off += 500) {
        $s = $leg->prepare('CALL sp_crud_select(?, ?, NULL, 500, ?)'); $s->execute(['lei_monitor_achado', json_encode(['TIPO' => 'NOVA_NORMA', 'SITUACAO' => 'PENDENTE']), $off]);
        $n = 0;
        while ($a = $s->fetch(PDO::FETCH_ASSOC)) {
            $n++; $a = array_change_key_case($a, CASE_UPPER);
            $fonte = (string)($a['FONTE'] ?? '');
            if (!str_starts_with($fonte, 'AR_') || (string)($a['SITUACAO'] ?? '') !== 'PENDENTE' || (string)($a['TIPO'] ?? '') !== 'NOVA_NORMA') continue;
            $R['pendentes']++;
            $faixa = (string)($a['CONFIANCA'] ?? '?'); $tema = (string)($a['TEMAS'] ?? '?');
            $tr = (string)($a['TRECHO'] ?? '');
            $pontos = preg_match('/pontos (-?\d+)/u', $tr, $m) ? (int)$m[1] : -99;
            $termos = preg_match('/termos: ([^·]*)/u', $tr, $m) ? array_values(array_filter(array_map('trim', explode(',', $m[1])))) : [];
            $ano = (int)substr((string)($a['DATA_PUBLICACAO'] ?? ''), 0, 4);
            $tipo = strtok((string)($a['ATO'] ?? ''), ' ') ?: '?';
            $inc($R['por_faixa'], $faixa); $inc($R['por_tema'], $tema); $inc($R['por_faixa_tema'], "$faixa · $tema");
            $inc($R['por_decada'], $ano ? (string)(intdiv($ano, 10) * 10) . 's' : '?'); $inc($R['por_pontos'], (string)$pontos); $inc($R['por_tipo_ato'], $tipo);
            foreach ($termos as $t) $inc($R['termos_fortes'], $t);
            if (count($termos) <= 1) { $inc($R['so_um_termo_forte'], "$faixa · " . ($termos[0] ?? '(nenhum)')); }
            $k = "$faixa · $tema";
            if (count($R['exemplos'][$k] ?? []) < 10) $R['exemplos'][$k][] = "p$pontos · " . mb_substr((string)($a['ATO'] ?? ''), 0, 40) . ' · ' . implode(',', $termos) . ' · ' . mb_substr((string)($a['EMENTA'] ?? ''), 0, 150);
        }
        $s->closeCursor(); $s = null;
        if ($n < 500) break;
    }
    foreach (['por_faixa', 'por_tema', 'por_faixa_tema', 'termos_fortes', 'por_tipo_ato', 'so_um_termo_forte'] as $k) arsort($R[$k]);
    ksort($R['por_decada']); krsort($R['por_pontos'], SORT_NUMERIC);
    $R['termos_fortes'] = array_slice($R['termos_fortes'], 0, 60, true);
    $R['so_um_termo_forte'] = array_slice($R['so_um_termo_forte'], 0, 40, true);
    $out['fila_argentina'] = $R;
} catch (Throwable $e) { $out['ok'] = false; $out['erro'] = $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
