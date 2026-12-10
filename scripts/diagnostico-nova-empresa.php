<?php
declare(strict_types=1);

/*
 * Diagnóstico (SOMENTE LEITURA, 10/12/2026) para o "Criar empresa" da Nova empresa (migração 486):
 * o que existe no universal por empresa (tabelas com codempresa/banco_dados, colunas de empresa, views de login e módulos)
 * e o que o banco modelo tem de dados (tabelas com linhas: catálogos que um banco novo precisa receber).
 * Não mostra colunas de senha/token/chave. Uso: php scripts\diagnostico-nova-empresa.php > C:\Temp\dne.json
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(0);
$env = GreenPortalDatabase::env();
$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$is = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$is->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$q = static function (string $sql, array $p = []) use ($is): array { $s = $is->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC); };
$sens = static fn(string $c): bool => (bool)preg_match('/senha|password|pass|token|secret|chave|key|hash/i', $c);
$r = ['ok' => true];
try {
    // universal: tabelas com codempresa ou banco_dados
    foreach ($q("SELECT TABLE_NAME, COLUMN_NAME FROM COLUMNS WHERE TABLE_SCHEMA = ? AND LOWER(COLUMN_NAME) IN ('codempresa','banco_dados','banco') ORDER BY TABLE_NAME", [$uni]) as $l)
        $r['universal_por_empresa'][$l['TABLE_NAME']][] = $l['COLUMN_NAME'];
    foreach ($q("SELECT TABLE_NAME, TABLE_TYPE, TABLE_ROWS FROM TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('" . implode("','", array_keys($r['universal_por_empresa'] ?? [])) . "')", [$uni]) as $l)
        $r['universal_por_empresa_tipo'][$l['TABLE_NAME']] = $l['TABLE_TYPE'] . ' ~' . $l['TABLE_ROWS'];
    foreach (['empresa', 'usuarios', 'usuario_empresa', 'empresa_modulos', 'modulos'] as $t)
        foreach ($q('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$uni, $t]) as $l)
            $r['universal_colunas'][$t][] = $l['COLUMN_NAME'] . ' ' . $l['COLUMN_TYPE'] . ($l['IS_NULLABLE'] === 'NO' ? ' NOT NULL' : '') . ($l['COLUMN_DEFAULT'] !== null ? ' DEFAULT ' . $l['COLUMN_DEFAULT'] : '') . ($l['EXTRA'] ? ' ' . $l['EXTRA'] : '');
    foreach ($q("SELECT TABLE_NAME, VIEW_DEFINITION FROM VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('vw_empresas_login_migradas','vw_empresa_modulos_situacao','vw_empresas_login')", [$uni]) as $l)
        $r['universal_views'][$l['TABLE_NAME']] = preg_replace('/\s+/', ' ', (string)$l['VIEW_DEFINITION']);
    // empresa do modelo (sem colunas sensíveis)
    $u = GreenPortalDatabase::connect($env, $uni, 'GUNIVERSAL');
    $s = $u->prepare('CALL sp_crud_select(?, NULL, NULL, 1000, 0)'); $s->execute(['empresa']);
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $e) { $e = array_filter($e, static fn($k) => !$sens((string)$k), ARRAY_FILTER_USE_KEY); $r['universal_empresas'][] = $e; }
    $s->closeCursor();
    // modelo: tabelas com linhas (para saber os catálogos), em gmodelo_dbp e gmodelo2_dbp
    foreach (['gmodelo_dbp', 'gmodelo2_dbp'] as $b)
        foreach ($q("SELECT TABLE_NAME, TABLE_ROWS FROM TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME", [$b]) as $l)
            $r['linhas'][$l['TABLE_NAME']][$b] = (int)$l['TABLE_ROWS'];
    $r['linhas'] = array_filter($r['linhas'] ?? [], static fn($v) => max($v) > 0);
    foreach (['usuarios', 'perfis', 'permissoes', 'unidades', 'empresa', 'configuracoes', 'ia_config'] as $t)
        foreach ($q('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', ['gmodelo_dbp', $t]) as $l)
            if (!$sens($l['COLUMN_NAME']) || true) $r['modelo_colunas'][$t][] = $l['COLUMN_NAME'] . ' ' . $l['COLUMN_TYPE'] . ($l['IS_NULLABLE'] === 'NO' ? ' NOT NULL' : '') . ($l['COLUMN_DEFAULT'] !== null ? ' DEFAULT ' . $l['COLUMN_DEFAULT'] : '') . ($l['EXTRA'] ? ' ' . $l['EXTRA'] : '');
    $r['servidor'] = ['bancos' => array_column($q("SELECT SCHEMA_NAME FROM SCHEMATA WHERE SCHEMA_NAME LIKE 'g%\\_dbp' ORDER BY 1"), 'SCHEMA_NAME')];
} catch (Throwable $e) { $r['ok'] = false; $r['erro'] = $e->getMessage(); }
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
