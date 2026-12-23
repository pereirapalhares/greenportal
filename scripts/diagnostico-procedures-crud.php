<?php
declare(strict_types=1);

/*
 * Diagnóstico (23/12/2026, só leitura) — texto atual das procedures de leitura dos grids (sp_crud_select, sp_crud_count,
 * sp_crud_context_select, sp_crud_context_count) no gcrown_dbp, para incluir a ordenação pelo servidor.
 * Também o índice das tabelas nc_indicacao_ocorrencia e a definição da view vminhasocorrenciasnc.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'procedures-crud', 'banco' => 'gcrown_dbp'];
try {
    $p = null;
    foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach (['sp_crud_select', 'sp_crud_count', 'sp_crud_context_select', 'sp_crud_context_count'] as $sp) {
        try { $r = $p->query("SHOW CREATE PROCEDURE `$sp`")->fetch(PDO::FETCH_ASSOC); $rel['procedures'][$sp] = explode("\n", str_replace("\r", '', (string)($r['Create Procedure'] ?? ''))); }
        catch (Throwable $x) { $rel['procedures'][$sp] = 'não lida: ' . mb_substr($x->getMessage(), 0, 160); }
    }
    foreach (['vminhasocorrenciasnc', 'vlistadeocorrenciasnc'] as $v) {
        try { $r = $p->query("SHOW CREATE VIEW `$v`")->fetch(PDO::FETCH_ASSOC); $rel['views'][$v] = mb_substr((string)($r['Create View'] ?? ''), 0, 6000); }
        catch (Throwable $x) { $rel['views'][$v] = 'não lida: ' . mb_substr($x->getMessage(), 0, 160); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
