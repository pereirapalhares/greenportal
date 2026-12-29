<?php
declare(strict_types=1);

/*
 * Diagnóstico (29/12/2026, só leitura) — data de criação das ações do plano de NC: no greenportal (gcrown_dbp) ela aparece com
 * datas mais novas que no legado (green_crown), ex.: NC 19794 — legado 23/12, greenportal 29/12 (lg1044). Confere a definição
 * da coluna nos dois bancos (padrão e ON UPDATE), quantas ações divergem e, nas tabelas do greenportal, que colunas
 * de data se atualizam sozinhas (ON UPDATE CURRENT_TIMESTAMP) e não têm isso no legado.
 * Uso: php scripts\diagnostico-nc-data-criacao-plano.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'nc-data-criacao-plano'];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    foreach (['gcrown_dbp', 'green_crown'] as $b)
        $rel['coluna'][$b] = $q("SELECT COLUMN_TYPE t, COLUMN_DEFAULT d, EXTRA x, IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'nc_planodeacao' AND LOWER(COLUMN_NAME) = 'data_de_criacao'", [$b]);
    $rel['acoes'] = $q('SELECT COUNT(*) total, SUM(g.data_de_criacao <=> l.data_de_criacao) iguais, SUM(NOT (g.data_de_criacao <=> l.data_de_criacao)) diferentes,'
        . ' SUM(DATE(g.data_de_criacao) > DATE(l.data_de_criacao)) aqui_mais_nova, SUM(l.data_de_criacao IS NULL AND g.data_de_criacao IS NOT NULL) legado_vazio'
        . ' FROM gcrown_dbp.nc_planodeacao g JOIN green_crown.nc_planodeacao l ON l.CODPLANOACAO = g.CODPLANOACAO')[0];
    $rel['diferentes_por_data_aqui'] = $q('SELECT DATE(g.data_de_criacao) dia, COUNT(*) n FROM gcrown_dbp.nc_planodeacao g JOIN green_crown.nc_planodeacao l ON l.CODPLANOACAO = g.CODPLANOACAO'
        . ' WHERE NOT (g.data_de_criacao <=> l.data_de_criacao) GROUP BY 1 ORDER BY 2 DESC LIMIT 15');
    $rel['amostra'] = array_map(static fn($r) => implode(' | ', array_map(static fn($k, $v) => "$k=$v", array_keys($r), $r)), $q(
        'SELECT g.CODPLANOACAO, g.CODCAUSA, g.STATUS st_aqui, l.STATUS st_legado, g.data_de_criacao aqui, l.data_de_criacao legado FROM gcrown_dbp.nc_planodeacao g JOIN green_crown.nc_planodeacao l ON l.CODPLANOACAO = g.CODPLANOACAO'
        . ' WHERE NOT (g.data_de_criacao <=> l.data_de_criacao) ORDER BY g.CODPLANOACAO DESC LIMIT 15'));
    // colunas que se atualizam sozinhas no greenportal e não no legado
    $rel['on_update_so_no_greenportal'] = array_map(static fn($r) => $r['t'] . '.' . $r['c'] . ' (' . $r['x'] . ')', $q(
        "SELECT g.TABLE_NAME t, g.COLUMN_NAME c, g.EXTRA x FROM information_schema.COLUMNS g LEFT JOIN information_schema.COLUMNS l ON l.TABLE_SCHEMA = 'green_crown' AND l.TABLE_NAME = g.TABLE_NAME AND l.COLUMN_NAME = g.COLUMN_NAME"
        . " WHERE g.TABLE_SCHEMA = 'gcrown_dbp' AND g.EXTRA LIKE '%on update%' AND (l.EXTRA IS NULL OR l.EXTRA NOT LIKE '%on update%') AND l.COLUMN_NAME IS NOT NULL ORDER BY 1, 2"));
    $rel['gatilhos_nc_planodeacao'] = array_map(static fn($r) => $r['n'] . ' ' . $r['t'] . ' ' . $r['e'], $q("SELECT TRIGGER_NAME n, ACTION_TIMING t, EVENT_MANIPULATION e FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'gcrown_dbp' AND EVENT_OBJECT_TABLE = 'nc_planodeacao'"));
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
