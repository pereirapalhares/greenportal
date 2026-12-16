<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura) da lista de Leis Ordinárias da ALERJ: testa variações do endereço da página para descobrir qual
 * delas o servidor da ALERJ aceita (a leitura com &Start=1&Count=50 voltou "Empty reply from server" em 15/12/2026).
 * Uma tentativa por variação, 2 s de pausa. Não grava nada no banco.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-alerj-view.php > C:\Temp\diagalerj.json
 */

$base = 'http://alerjln1.alerj.rj.gov.br/contlei.nsf/c8aa0900025feef6032564ec0060dfff';
$variacoes = [
    'sem_parametros' => $base . '?OpenView',
    'start_1' => $base . '?OpenView&Start=1',
    'start_15' => $base . '?OpenView&Start=15',
    'count_15' => $base . '?OpenView&Start=1&Count=15',
    'count_30' => $base . '?OpenView&Start=1&Count=30',
    'count_50' => $base . '?OpenView&Start=1&Count=50',
    'minusculo' => $base . '?openview&start=1&count=30',
    'ua_leitor_count_50' => $base . '?OpenView&Start=1&Count=50',
];
$r = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'ip' => gethostbynamel('alerjln1.alerj.rj.gov.br') ?: [], 'testes' => []];
foreach ($variacoes as $rot => $url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36' . (str_starts_with($rot, 'ua_leitor') ? ' GreenPortal-LeiMonitor/1.0' : ''),
        CURLOPT_HTTPHEADER => ['Accept: text/html,*/*;q=0.8', 'Accept-Language: pt-BR,pt;q=0.9']]);
    $t = microtime(true); $corpo = curl_exec($ch);
    $corpo = is_string($corpo) ? $corpo : '';
    preg_match_all('#<tr valign="top"><td>#i', $corpo, $m);
    preg_match_all('#OpenDocument"[^>]*>\s*([\d.]+)\s*</a>#i', $corpo, $n);
    $r['testes'][$rot] = ['http' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'erro' => curl_error($ch), 'ip_usado' => (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP),
        'bytes' => strlen($corpo), 'linhas' => count($m[0]), 'primeira_lei' => $n[1][0] ?? '', 'ultima_lei' => $n[1] ? end($n[1]) : '', 'segundos' => round(microtime(true) - $t, 1)];
    curl_close($ch);
    sleep(2);
}
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
