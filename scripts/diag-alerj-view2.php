<?php
declare(strict_types=1);

/*
 * Diagnóstico 2 (somente leitura) da ALERJ: em 15/12/2026 só o endereço sem "&" respondeu (o 1º da lista). Esta rodada troca a
 * ordem para separar "o servidor recusa endereço com &" de "o servidor recusa depois do 1º acesso", e testa a página de uma lei.
 * Pausa de 15 s entre os testes. Não grava nada no banco.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-alerj-view2.php > C:\Temp\diagalerj2.json
 */

$base = 'http://alerjln1.alerj.rj.gov.br/contlei.nsf/c8aa0900025feef6032564ec0060dfff';
$pega = static function (string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept: text/html,*/*;q=0.8', 'Accept-Language: pt-BR,pt;q=0.9']]);
    $t = microtime(true); $corpo = curl_exec($ch); $corpo = is_string($corpo) ? $corpo : '';
    preg_match_all('#href="(/contlei\.nsf/[0-9a-f]+/[0-9a-f]{32}\?OpenDocument)"[^>]*>\s*([\d.]+)\s*</a>#i', $corpo, $n);
    $txt = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($corpo), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $p = mb_stripos($txt, 'LEI N');
    $r = ['url' => str_replace('http://alerjln1.alerj.rj.gov.br', '', $url), 'http' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'erro' => curl_error($ch),
        'bytes' => strlen($corpo), 'leis' => count($n[2]), 'primeira_lei' => $n[2][0] ?? '', 'ultima_lei' => $n[2] ? end($n[2]) : '',
        'link_1a_lei' => $n[1][0] ?? '', 'trecho' => $p !== false ? mb_substr($txt, $p, 120) : '', 'segundos' => round(microtime(true) - $t, 1)];
    curl_close($ch);
    return $r;
};
$r = ['ok' => true, 'quando' => date('c'), 'testes' => []];
$seq = [
    '1_start_16_primeiro' => $base . '?OpenView&Start=16',
    '2_sem_parametros' => $base . '?OpenView',
    '3_pagina_da_lei' => '',
    '4_sem_parametros_de_novo' => $base . '?OpenView',
    '5_amp_codificado' => $base . '?OpenView%26Start=16',
    '6_exclamacao' => $base . '!OpenView&Start=16',
    '7_start_16_por_ultimo' => $base . '?OpenView&Start=16',
];
$link = '';
foreach ($seq as $rot => $url) {
    if ($rot === '3_pagina_da_lei') { if ($link === '') { $r['testes'][$rot] = 'sem link'; continue; } $url = 'http://alerjln1.alerj.rj.gov.br' . $link; }
    $r['testes'][$rot] = $pega($url);
    if ($link === '' && $r['testes'][$rot]['link_1a_lei'] !== '') $link = $r['testes'][$rot]['link_1a_lei'];
    sleep(15);
}
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
