<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (12/12/2026): empresas criadas pela Gestão das Empresas › Nova empresa (scripts/criar-empresa-nova.php).
 * Compara cada banco criado (empresa_nova SITUACAO = CRIADA, ou --banco=) com o gmodelo_dbp e com as empresas reais migradas:
 *   1. objetos que faltam ou sobram (tabelas, views, procedures/funções, gatilhos) e colunas que faltam;
 *   2. views, rotinas e gatilhos com definição diferente da MODELO (nomes de banco trocados por <BANCO> antes de comparar);
 *   3. objetos que citam outro banco de empresa (ex.: gmodelo_dbp fixo dentro de uma view);
 *   4. tabelas vazias no banco novo que têm linhas na MODELO e em pelo menos 3 empresas reais (catálogo que a criação não copiou);
 *   5. menus: do catálogo universal que faltam; permissões que o ADMINISTRADOR tem na MODELO e não tem no banco novo;
 *      perfis padrão e quantas permissões cada um tem; menus com pai inexistente;
 *   6. universal: empresa, empresa_migracao_config, empresa_modulos (comparado com a MODELO) e setup.
 * Nada é gravado.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-empresas-novas.php [--banco=garno_dbp,gatlassim_dbp] > C:\Temp\novas.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(0);
const DEN_MODELO = 'gmodelo_dbp';
const DEN_REAIS = ['gatlas_dbp', 'gcrown_dbp', 'gganchieta_dbp', 'ggdamericana_dbp', 'gluxottica_dbp', 'gluxotticasumare_dbp'];
$t0 = microtime(true);
$filtro = [];
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $filtro = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
$env = GreenPortalDatabase::env();
$univ = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$g = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$u = GreenPortalDatabase::connect($env, $univ, 'GUNIVERSAL');
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$rel = ['ok' => true, 'somente_leitura' => true, 'referencia' => DEN_MODELO, 'bancos' => []];

$processos = [];
try {
    foreach ($u->query("SELECT * FROM `empresa_nova`")->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $l = array_change_key_case($l, CASE_UPPER);
        $processos[] = ['codnova' => (int)$l['CODNOVA'], 'situacao' => (string)$l['SITUACAO'], 'codempresa' => $l['CODEMPRESA'] ?? null, 'banco' => strtolower((string)($l['BANCO'] ?? ''))];
    }
} catch (Throwable $e) { $rel['aviso_processos'] = $e->getMessage(); }
$rel['processos'] = $processos;
$bancos = $filtro ?: array_values(array_unique(array_filter(array_map(static fn($p) => $p['situacao'] === 'CRIADA' ? $p['banco'] : '', $processos))));
$existe = array_flip(array_map('strtolower', $g->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA')->fetchAll(PDO::FETCH_COLUMN)));
$reais = array_values(array_filter(DEN_REAIS, static fn($b) => isset($existe[$b])));

$objetos = static function (string $b) use ($g): array {
    $o = ['TABELA' => [], 'VIEW' => [], 'ROTINA' => [], 'GATILHO' => []];
    $st = $g->prepare('SELECT LOWER(TABLE_NAME), TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?'); $st->execute([$b]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$n, $t]) if ($t === 'BASE TABLE') $o['TABELA'][$n] = true;
    $st = $g->prepare('SELECT LOWER(TABLE_NAME), VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?'); $st->execute([$b]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$n, $d]) $o['VIEW'][$n] = (string)$d;
    $st = $g->prepare('SELECT LOWER(CONCAT(ROUTINE_TYPE, " ", ROUTINE_NAME)), ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?'); $st->execute([$b]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$n, $d]) $o['ROTINA'][$n] = (string)$d;
    $st = $g->prepare('SELECT LOWER(TRIGGER_NAME), ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?'); $st->execute([$b]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$n, $d]) $o['GATILHO'][$n] = (string)$d;
    return $o;
};
$colunas = static function (string $b) use ($g): array {
    $st = $g->prepare("SELECT LOWER(c.TABLE_NAME), LOWER(c.COLUMN_NAME) FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
        ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME WHERE c.TABLE_SCHEMA = ? AND t.TABLE_TYPE = 'BASE TABLE'");
    $st->execute([$b]); $r = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c]) $r[$t][$c] = true;
    return $r;
};
$norm = static fn(string $d): string => (string)preg_replace(['/`?\bg[a-z0-9_]+_dbp\b`?\./i', '/\bg[a-z0-9_]+_dbp\b/i', '/\s+/'], ['', '<BANCO>', ' '], strtolower(trim($d)));
$linhas = static function (string $b, string $t) use ($g): ?int {
    try { return (int)$g->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $b) . '`.`' . str_replace('`', '', $t) . '`')->fetchColumn(); } catch (Throwable) { return null; }
};
$estimativa = static function (string $b) use ($g): array {
    $st = $g->prepare("SELECT LOWER(TABLE_NAME), TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"); $st->execute([$b]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
};

$M = $objetos(DEN_MODELO); $MC = $colunas(DEN_MODELO); $estM = $estimativa(DEN_MODELO);
// linhas exatas na MODELO e nas reais, só das tabelas que a MODELO tem com linhas (ou estimativa > 0)
$cheiaModelo = [];
foreach (array_keys($M['TABELA']) as $t) { $n = ($estM[$t] ?? 0) > 0 ? $linhas(DEN_MODELO, $t) : $linhas(DEN_MODELO, $t); if ($n) $cheiaModelo[$t] = $n; }
$cheiaReais = [];
foreach ($reais as $r) foreach (array_keys($cheiaModelo) as $t) { $n = $linhas($r, $t); if ($n) $cheiaReais[$t][$r] = $n; }

// menus do universal e permissões do ADMINISTRADOR na MODELO
$menusU = [];
try { foreach ($u->query('SELECT codmenu, codigo FROM `menus`')->fetchAll(PDO::FETCH_NUM) as [$cm, $cod]) $menusU[(int)$cm] = (string)$cod; } catch (Throwable $e) { $rel['aviso_menus_universal'] = $e->getMessage(); }
$permAdm = static function (string $b) use ($g): array {
    try {
        $st = $g->query("SELECT DISTINCT pe.codmenu FROM `$b`.`permissoes` pe JOIN `$b`.`perfis` pf ON pf.codperfil = pe.codperfil WHERE UPPER(pf.codigo) = 'ADMINISTRADOR'");
        return array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    } catch (Throwable) { return []; }
};
$menusB = static function (string $b) use ($g): array {
    try { $r = []; foreach ($g->query("SELECT codmenu, codmenu_pai, codigo, ativo FROM `$b`.`menus`")->fetchAll(PDO::FETCH_NUM) as [$cm, $pai, $cod, $at]) $r[(int)$cm] = [(int)$pai, (string)$cod, (int)$at]; return $r; }
    catch (Throwable) { return []; }
};
$admM = $permAdm(DEN_MODELO); $menM = $menusB(DEN_MODELO);
$modU = static function (int $cod) use ($u): array {
    $st = $u->prepare('SELECT codigo_modulo, ativo FROM `empresa_modulos` WHERE codempresa = ?'); $st->execute([$cod]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
};
$codModelo = (int)($u->query("SELECT codempresa FROM `empresa` WHERE LOWER(banco_dados) = '" . DEN_MODELO . "' LIMIT 1")->fetchColumn() ?: 0);
$modModelo = $codModelo ? $modU($codModelo) : [];

foreach ($bancos as $b) {
    if (!isset($existe[$b])) { $rel['bancos'][$b] = ['erro' => 'banco não existe']; continue; }
    $r = [];
    $O = $objetos($b); $C = $colunas($b);
    // 1. objetos e colunas
    foreach (['TABELA', 'VIEW', 'ROTINA', 'GATILHO'] as $k) {
        $falta = array_values(array_diff(array_keys($M[$k]), array_keys($O[$k]))); sort($falta);
        $sobra = array_values(array_diff(array_keys($O[$k]), array_keys($M[$k]))); sort($sobra);
        $r['objetos'][$k] = ['banco' => count($O[$k]), 'modelo' => count($M[$k]), 'faltam' => $falta, 'sobram' => $sobra];
    }
    $fc = [];
    foreach ($MC as $t => $cs) if (isset($C[$t])) foreach ($cs as $c => $_) if (!isset($C[$t][$c])) $fc[] = "$t.$c";
    $r['colunas_que_faltam'] = $fc;
    // 2. definições diferentes
    foreach (['VIEW', 'ROTINA', 'GATILHO'] as $k) {
        $dif = [];
        foreach ($O[$k] as $n => $d) if (isset($M[$k][$n]) && $norm($d) !== $norm($M[$k][$n])) $dif[] = $n;
        sort($dif); $r['definicao_diferente_da_modelo'][$k] = $dif;
    }
    // 3. citações de outro banco de empresa
    $cita = [];
    foreach (['VIEW', 'ROTINA', 'GATILHO'] as $k) foreach ($O[$k] as $n => $d) {
        preg_match_all('/\b(g[a-z0-9_]+_dbp)\b/i', $d, $mm);
        $outros = array_values(array_unique(array_filter(array_map('strtolower', $mm[1]), static fn($x) => $x !== $b && !in_array($x, ['glegislacao_dbp', 'guniversal_dbp'], true))));
        if ($outros) $cita[] = "$k $n → " . implode(', ', $outros);
    }
    $r['citam_outro_banco_de_empresa'] = $cita;
    // 4. catálogos vazios
    $vazias = [];
    foreach ($cheiaModelo as $t => $nM) {
        if (!isset($O['TABELA'][$t])) continue;
        $nR = $cheiaReais[$t] ?? [];
        if (count($nR) < 3) continue;
        $n = $linhas($b, $t);
        if ($n === 0) $vazias[$t] = ['modelo' => $nM, 'reais' => count($nR) . '/' . count($reais), 'ex' => array_slice($nR, 0, 3, true)];
    }
    ksort($vazias); $r['tabelas_vazias_que_as_outras_tem'] = $vazias;
    // 5. menus e permissões
    $mB = $menusB($b); $admB = $permAdm($b);
    $r['menus'] = ['banco' => count($mB), 'universal' => count($menusU),
        'faltam_do_universal' => array_values(array_map(static fn($cm) => "$cm " . $menusU[$cm], array_diff(array_keys($menusU), array_keys($mB)))),
        'pai_inexistente' => array_values(array_map(static fn($cm) => "$cm " . $mB[$cm][1] . ' (pai ' . $mB[$cm][0] . ')', array_filter(array_keys($mB), static fn($cm) => $mB[$cm][0] && !isset($mB[$mB[$cm][0]])))),
        'ativos_na_modelo_inativos_aqui' => array_values(array_map(static fn($cm) => "$cm " . $mB[$cm][1], array_filter(array_keys($mB), static fn($cm) => isset($menM[$cm]) && $menM[$cm][2] === 1 && $mB[$cm][2] === 0)))];
    $r['administrador'] = ['permissoes' => count($admB), 'modelo' => count($admM),
        'faltam' => array_values(array_map(static fn($cm) => "$cm " . ($menM[$cm][1] ?? $menusU[$cm] ?? '?') . (isset($mB[$cm]) ? '' : ' (menu nem existe no banco)'), array_keys(array_diff_key($admM, $admB))))];
    try {
        $r['perfis'] = $g->query("SELECT pf.codperfil, pf.codigo, pf.nome, (SELECT COUNT(*) FROM `$b`.`permissoes` pe WHERE pe.codperfil = pf.codperfil) AS permissoes,
            (SELECT COUNT(*) FROM `$b`.`usuarios` us WHERE us.codperfil = pf.codperfil) AS usuarios FROM `$b`.`perfis` pf ORDER BY pf.codperfil")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $r['perfis'] = 'erro: ' . $e->getMessage(); }
    // 6. universal
    try {
        $st = $u->prepare('SELECT codempresa, codigo, nome, status, ged, multempresa, bloqueada FROM `empresa` WHERE LOWER(banco_dados) = ?'); $st->execute([$b]);
        $e = $st->fetch(PDO::FETCH_ASSOC) ?: null; $r['universal']['empresa'] = $e;
        if ($e) {
            $st = $u->prepare('SELECT status_migracao, sincronismo_ativo, banco_novo FROM `empresa_migracao_config` WHERE codempresa = ?'); $st->execute([(int)$e['codempresa']]);
            $r['universal']['migracao_config'] = $st->fetch(PDO::FETCH_ASSOC) ?: 'NÃO TEM';
            $mods = $modU((int)$e['codempresa']);
            $r['universal']['modulos'] = $mods;
            $r['universal']['modulos_da_modelo_que_faltam'] = array_keys(array_diff_key($modModelo, $mods));
        }
    } catch (Throwable $ex) { $r['universal']['erro'] = $ex->getMessage(); }
    $rel['bancos'][$b] = $r;
}
$rel['reais_comparadas'] = $reais;
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
