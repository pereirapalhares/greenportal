<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura) do site Alepe Legis (legislação estadual de Pernambuco), para desenhar o leitor de PE do
 * Acompanhamento das leis. Não grava nada no banco. Baixa poucas páginas, com pausa de 1 s entre elas, e guarda cópias em
 * storage/lei_monitor/pe_diag/ para análise:
 *   - robots.txt (regras de acesso automatizado);
 *   - página inicial (formulário de pesquisa por tipo e período);
 *   - dadosReferenciais.aspx e texto.aspx de uma norma conhecida (id 4481, Lei 15.224/2013);
 *   - busca do maior id existente (no máximo ~20 consultas) e os dados da norma mais recente.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-alepe-pe.php > C:\Temp\diagpe.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';

$base = 'https://legis.alepe.pe.gov.br/';
$pasta = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'lei_monitor' . DIRECTORY_SEPARATOR . 'pe_diag';
if (!is_dir($pasta)) mkdir($pasta, 0775, true);
$rel = ['ok' => true, 'pasta' => $pasta];
$limpa = static fn(string $s): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $s)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
$utf8 = static fn(string $s): string => mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
$pega = static function (string $url, string $arq = '') use ($pasta, $utf8): array {
    usleep(1000000);
    $h = LeiMonitorEstadual::http($url);
    $c = $utf8($h['corpo']);
    if ($arq !== '') @file_put_contents($pasta . DIRECTORY_SEPARATOR . $arq, $c);
    return ['codigo' => $h['codigo'], 'erro' => $h['erro'], 'bytes' => strlen($c), 'corpo' => $c];
};
$existe = static function (array $h): bool { return $h['codigo'] === 200 && preg_match('/Ementa/i', $h['corpo']) && !preg_match('/n[ãa]o\s+(foi\s+)?encontrad/i', $h['corpo']); };

try {
    $r = $pega($base . 'robots.txt', 'robots.txt');
    $rel['robots'] = ['codigo' => $r['codigo'], 'erro' => $r['erro'], 'texto' => mb_substr($r['corpo'], 0, 1500)];

    $h = $pega($base, 'inicio.html');
    // 15/12/2026: na 1ª execução o site não respondeu (cada página esperou o tempo máximo e a busca do maior id levaria horas)
    if ($r['codigo'] === 0 && $h['codigo'] === 0) {
        $rel['ok'] = false; $rel['erro'] = 'O site não respondeu ao servidor (robots.txt e página inicial): ' . ($h['erro'] ?: 'sem resposta') . '. Nada mais foi consultado.';
        echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL; exit(1);
    }
    preg_match_all('#<form\b[^>]*>#i', $h['corpo'], $fs);
    preg_match_all('#<(input|select)\b[^>]*name="([^"]+)"#i', $h['corpo'], $ns);
    preg_match_all('#href="([^"]*\.aspx[^"]*)"#i', $h['corpo'], $ls);
    $rel['inicio'] = ['codigo' => $h['codigo'], 'erro' => $h['erro'], 'bytes' => $h['bytes'], 'forms' => $fs[0], 'campos' => array_values(array_unique($ns[2])),
        'links_aspx' => array_slice(array_values(array_unique($ls[1])), 0, 60), 'texto' => mb_substr($limpa($h['corpo']), 0, 1200)];

    $d = $pega($base . 'dadosReferenciais.aspx?id=4481', 'dados_4481.html');
    $rel['dados_4481'] = ['codigo' => $d['codigo'], 'bytes' => $d['bytes'], 'texto' => mb_substr($limpa($d['corpo']), 0, 1500)];
    $t = $pega($base . 'texto.aspx?id=4481', 'texto_4481.html');
    $rel['texto_4481'] = ['codigo' => $t['codigo'], 'bytes' => $t['bytes'], 'inicio' => mb_substr($limpa($t['corpo']), 0, 600)];

    // maior id: sobe em saltos até não existir, depois busca binária (ids podem ter buracos: confere 3 vizinhos)
    $tem = static function (int $id) use ($pega, $existe, $base): bool {
        foreach ([0, 1, 2] as $k) if ($existe($pega($base . 'dadosReferenciais.aspx?id=' . ($id + $k)))) return true;
        return false;
    };
    $lo = 4481; $hi = 0; $passo = 20000; $consultas = 0;
    for ($x = $lo + $passo; $x < 2000000 && $consultas < 8; $x += $passo, $consultas++) { if ($tem($x)) $lo = $x; else { $hi = $x; break; } }
    if ($hi === 0) $hi = $lo + $passo;
    while ($hi - $lo > 3 && $consultas < 24) { $m = intdiv($lo + $hi, 2); $consultas++; if ($tem($m)) $lo = $m; else $hi = $m; }
    $rel['maior_id_aproximado'] = $lo; $rel['consultas'] = $consultas;
    for ($id = $lo + 2; $id >= $lo - 2; $id--) {
        $u = $pega($base . 'dadosReferenciais.aspx?id=' . $id);
        if ($existe($u)) { @file_put_contents($pasta . DIRECTORY_SEPARATOR . 'dados_' . $id . '.html', $u['corpo']); $rel['mais_recente'] = ['id' => $id, 'texto' => mb_substr($limpa($u['corpo']), 0, 1500)]; break; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
