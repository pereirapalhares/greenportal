<?php
declare(strict_types=1);

/*
 * Diagnóstico (23/12/2026, só leitura) — Usuário superior na tela de Usuários (Crown).
 * Compara a coluna do superior no legado (green_crown_seguranca.usuarios) com a do greenportal (gcrown_dbp.usuarios):
 * nomes das colunas candidatas, quantos usuários têm superior em cada lado e exemplos (só códigos).
 * Uso: php scripts\diagnostico-usuario-superior.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'usuario-superior'];
try {
    $p = null;
    foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $cand = "(COLUMN_NAME LIKE '%super%' OR COLUMN_NAME LIKE '%gestor%' OR COLUMN_NAME LIKE '%chefe%' OR COLUMN_NAME LIKE '%lider%' OR COLUMN_NAME LIKE '%respons%' OR COLUMN_NAME LIKE '%imediato%' OR COLUMN_NAME LIKE '%aprovador%')";
    foreach (['legado' => 'green_crown_seguranca', 'greenportal' => 'gcrown_dbp'] as $lado => $db) {
        $todas = array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' ORDER BY ORDINAL_POSITION", [$db]), 'COLUMN_NAME');
        $rel[$lado]['todas_as_colunas'] = $todas;
        foreach (array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND $cand", [$db]), 'COLUMN_NAME') as $c) {
            $r = $q("SELECT COUNT(*) total, SUM(`$c` IS NOT NULL AND TRIM(`$c`) NOT IN ('', '0')) preenchidos FROM `$db`.usuarios")[0];
            $ex = $q("SELECT codusuario, `$c` v FROM `$db`.usuarios WHERE `$c` IS NOT NULL AND TRIM(`$c`) NOT IN ('', '0') ORDER BY codusuario LIMIT 5");
            $rel[$lado]['candidatas'][$c] = ['preenchidos' => (int)$r['preenchidos'], 'de' => (int)$r['total'], 'exemplos' => array_map(static fn($x) => $x['codusuario'] . ' -> ' . $x['v'], $ex)];
        }
    }
    // outras tabelas do legado com superior/gestor por usuário
    $rel['legado']['outras_tabelas'] = array_map(static fn($x) => $x['TABLE_NAME'] . '.' . $x['COLUMN_NAME'],
        $q("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA IN ('green_crown_seguranca','green_crown') AND TABLE_NAME <> 'usuarios' AND (COLUMN_NAME LIKE '%superior%' OR COLUMN_NAME LIKE '%imediato%') LIMIT 30"));
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
