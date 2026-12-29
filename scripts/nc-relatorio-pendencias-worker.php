<?php
declare(strict_types=1);

/*
 * Relatório de pendencias (NC) — geração diária (migração 564), chamada pelo orquestrador (serviço NC_RELATORIO_PENDENCIAS,
 * trilha 3, todo dia às 01:30). Em cada empresa com a procedure sp_nc_relatorio_pendencias_atualizar, refaz a tabela
 * nc_relatorio_pendencias. Não altera dados das NCs. Também pode ser rodado à mão:
 *   E:\wamp\bin\php\php8.4.15\php.exe scripts\nc-relatorio-pendencias-worker.php [--empresa=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$so = null;
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--empresa=')) $so = substr($a, 10);
$rel = ['ok' => true, 'servico' => 'NC_RELATORIO_PENDENCIAS', 'inicio' => date('Y-m-d H:i:s'), 'empresas' => []];
foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $p) {
    if ($so !== null && $so !== $banco) continue;
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $s = $p->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_nc_relatorio_pendencias_atualizar'");
        $tem = (int)$s->fetchColumn() > 0; $s->closeCursor();
        if (!$tem) { $rel['empresas'][$banco] = 'sem o relatório: ignorada'; continue; }
        $s = $p->prepare('CALL sp_nc_relatorio_pendencias_atualizar(?)'); $s->execute(['orquestrador']);
        $r = $s->fetch(PDO::FETCH_ASSOC) ?: []; $s->closeCursor();
        $rel['empresas'][$banco] = (int)($r['linhas'] ?? 0) . ' linha(s) em ' . (int)($r['segundos'] ?? 0) . ' s';
    } catch (Throwable $e) { $rel['ok'] = false; $rel['empresas'][$banco] = 'falha: ' . mb_substr($e->getMessage(), 0, 300); }
}
$rel['fim'] = date('Y-m-d H:i:s');
echo json_encode($rel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
