<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (08/12/2026): compara as TABELAS e COLUNAS de cada banco de empresa com o gmodelo_dbp.
 * Mostra, por banco: tabelas que faltam, colunas que faltam (com tipo, nulo e padrão da MODELO), colunas com tipo diferente
 * e quantas tabelas existem só no banco. Para cada coluna que falta, lista os arquivos de migração que citam tabela e coluna.
 * Nada é gravado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-colunas-bancos.php [--banco=gmodelo2_dbp] > C:\Temp\colunas.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

const DCB_MODELO = 'gmodelo_dbp';
$soBanco = null;
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8);
$raiz = dirname(__DIR__);
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$g = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bancos = $g->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE '%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY TABLE_SCHEMA")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && $b !== DCB_MODELO
    && preg_match('/^g[a-z0-9_]+_dbp$/', (string)$b) && ($soBanco === null || $b === $soBanco)));

$estrutura = static function (string $banco) use ($g): array {
    $st = $g->prepare("SELECT LOWER(c.TABLE_NAME), LOWER(c.COLUMN_NAME), c.COLUMN_TYPE, c.IS_NULLABLE, c.COLUMN_DEFAULT, c.COLLATION_NAME
        FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = ? AND t.TABLE_TYPE = 'BASE TABLE'");
    $st->execute([$banco]);
    $r = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c, $tipo, $nulo, $padrao, $coll]) $r[$t][$c] = [$tipo, $nulo, $padrao, $coll];
    return $r;
};
$arquivos = [];
foreach (array_merge(glob($raiz . '/database/*.{sql,php}', GLOB_BRACE) ?: [], glob($raiz . '/scripts/aplicar-*.php') ?: []) as $f) $arquivos[basename($f)] = strtolower((string)@file_get_contents($f));
uksort($arquivos, 'strnatcasecmp');
$migracoes = static function (string $t, string $c) use ($arquivos): array {
    $r = [];
    foreach ($arquivos as $n => $txt) if (str_contains($txt, $t) && preg_match('/(?<![a-z0-9_])' . preg_quote($c, '/') . '(?![a-z0-9_])/', $txt)
        && preg_match('/add\s+(column\s+)?`?' . preg_quote($c, '/') . '`?|alter\s+table|create\s+table/', $txt)) $r[] = $n;
    return array_slice($r, -3);
};

$mod = $estrutura(DCB_MODELO);
$rel = ['ok' => true, 'modo' => 'SO_LEITURA', 'referencia' => DCB_MODELO, 'tabelas_modelo' => count($mod), 'bancos' => []];
foreach ($bancos as $b) {
    $est = $estrutura($b);
    $info = ['tabelas' => count($est), 'tabelas_faltando' => [], 'colunas_faltando' => [], 'tipo_diferente' => [], 'tabelas_so_no_banco' => 0];
    foreach ($mod as $t => $cols) {
        if (!isset($est[$t])) { $info['tabelas_faltando'][] = $t; continue; }
        foreach ($cols as $c => [$tipo, $nulo, $padrao, $coll]) {
            if (!isset($est[$t][$c])) {
                $info['colunas_faltando']["$t.$c"] = ['tipo' => $tipo, 'nulo' => $nulo, 'padrao' => $padrao, 'migracoes' => $migracoes($t, $c)];
                continue;
            }
            [$tipoB, $nuloB, , $collB] = $est[$t][$c];
            if (strtolower($tipoB) !== strtolower($tipo) || $nuloB !== $nulo || (string)$collB !== (string)$coll)
                $info['tipo_diferente']["$t.$c"] = ['banco' => trim("$tipoB $nuloB $collB"), 'modelo' => trim("$tipo $nulo $coll")];
        }
    }
    foreach ($est as $t => $x) if (!isset($mod[$t])) $info['tabelas_so_no_banco']++;
    $info['resumo'] = ['tabelas_faltando' => count($info['tabelas_faltando']), 'colunas_faltando' => count($info['colunas_faltando']), 'tipo_diferente' => count($info['tipo_diferente'])];
    $rel['bancos'][$b] = array_filter($info, static fn($x) => $x !== []);
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
