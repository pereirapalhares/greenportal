<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura) das fontes candidatas para os leitores do Rio de Janeiro, Ceará e Sergipe no Acompanhamento das
 * leis, e do Banco de Leis da UNALE (reúne leis de vários estados; pode servir também para Pernambuco). Não grava nada no banco.
 * Poucas páginas por site, 1 s de pausa; se a 1ª página de um site não responder, pula o resto daquele site.
 * Cópias em storage/lei_monitor/diag_rj_ce_se/.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-fontes-rj-ce-se.php > C:\Temp\diagrj.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';

$pasta = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'lei_monitor' . DIRECTORY_SEPARATOR . 'diag_rj_ce_se';
if (!is_dir($pasta)) mkdir($pasta, 0775, true);
$limpa = static fn(string $s): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $s)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
$utf8 = static fn(string $s): string => mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');

// [rótulo, url, arquivo]; o 1º de cada site decide se o site responde
$sites = [
    'RJ_ALERJ' => [
        ['robots', 'http://alerjln1.alerj.rj.gov.br/robots.txt', 'rj_robots.txt'],
        ['leis_ordinarias_view', 'http://alerjln1.alerj.rj.gov.br/contlei.nsf/c8aa0900025feef6032564ec0060dfff?OpenView', 'rj_view_leis.html'],
        ['leis_ordinarias_json', 'http://alerjln1.alerj.rj.gov.br/contlei.nsf/c8aa0900025feef6032564ec0060dfff?ReadViewEntries&OutputFormat=JSON&Count=15', 'rj_view_leis.json'],
        ['view_e9589b9a_json', 'http://alerjln1.alerj.rj.gov.br/contlei.nsf/e9589b9aabd9cac8032564fe0065abb4?ReadViewEntries&OutputFormat=JSON&Count=10', 'rj_view_e9589.json'],
        ['view_c1eb7d14_json', 'http://alerjln1.alerj.rj.gov.br/contlei.nsf/c1eb7d14b66cd425032565000049f541?ReadViewEntries&OutputFormat=JSON&Count=10', 'rj_view_c1eb7.json'],
        ['inicio', 'http://alerjln1.alerj.rj.gov.br/contlei.nsf', 'rj_inicio.html'],
    ],
    'SE_LEGISON' => [
        ['inicio', 'https://legislacao.se.gov.br/', 'se_inicio.html'],
        ['robots', 'https://legislacao.se.gov.br/robots.txt', 'se_robots.txt'],
    ],
    'CE_ALECE' => [
        ['inicio', 'https://www.al.ce.gov.br/', 'ce_inicio.html'],
        ['robots', 'https://www.al.ce.gov.br/robots.txt', 'ce_robots.txt'],
        ['belt', 'https://belt.al.ce.gov.br/', 'ce_belt.html'],
    ],
    'UNALE' => [
        ['inicio', 'https://bancodeleis.unale.org.br/', 'unale_inicio.html'],
        ['robots', 'https://bancodeleis.unale.org.br/robots.txt', 'unale_robots.txt'],
    ],
];
$rel = ['ok' => true, 'pasta' => $pasta];
try {
    foreach ($sites as $site => $paginas) {
        foreach ($paginas as $i => [$rot, $url, $arq]) {
            usleep(1000000);
            $h = LeiMonitorEstadual::http($url);
            $c = $utf8($h['corpo']);
            if ($c !== '') @file_put_contents($pasta . DIRECTORY_SEPARATOR . $arq, $c);
            preg_match_all('~href="([^"#]+)"~i', $c, $ls);
            $rel[$site][$rot] = ['url' => $url, 'codigo' => $h['codigo'], 'erro' => $h['erro'], 'bytes' => strlen($c),
                'inicio' => mb_substr(str_ends_with($arq, '.json') || str_ends_with($arq, '.txt') ? $c : $limpa($c), 0, 900),
                'links' => array_slice(array_values(array_unique($ls[1])), 0, 50)];
            if ($i === 0 && $h['codigo'] === 0) { $rel[$site]['pulado'] = 'o site não respondeu; o resto não foi consultado'; break; }
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
