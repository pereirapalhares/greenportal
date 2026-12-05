<?php
declare(strict_types=1);
/**
 * Arquiva os pedidos antigos da Exportação Excel que ficaram com erro (05/12/2026).
 * Os 16 pedidos analisados em 05/12 (claude/auditoria-servicos-agendador-05-12-2026.md) são de antes do orquestrador:
 *   gatlas_dbp  93, 94, 97, 98, 99, 100  (16/10/2026 — "Teste controlado: launcher anterior nao iniciou o worker web")
 *   gmodelo_dbp 3, 4, 5, 6, 9, 11, 12, 14, 15, 18 (13 a 24/08/2026 — "A solicitação expirou por falta de conclusão")
 * Passam para a situação ARQUIVADA (saem da contagem de erros da tela Serviços). O pedido, a data e a mensagem de erro
 * continuam na tabela (nada é apagado). Grava por procedure (sp_crud_update). Só altera pedidos que ainda estão em ERRO/FALHA
 * e foram pedidos antes de 01/11/2026.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\arquivar-exportacoes-antigas.php [--simular]
 */
if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
$simular = in_array('--simular', $argv ?? [], true);
$alvos = ['gatlas_dbp' => [93, 94, 97, 98, 99, 100], 'gmodelo_dbp' => [3, 4, 5, 6, 9, 11, 12, 14, 15, 18]];
$env = GreenPortalDatabase::env();
$rel = ['modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
foreach ($alvos as $banco => $ids) {
    $r = ['arquivados' => [], 'ignorados' => []];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        foreach ($ids as $id) {
            $q = $pdo->prepare('CALL sp_crud_select(?,?,NULL,1,0)'); $q->execute(['exportacoes_grid', json_encode(['codexportacaogrid' => $id])]);
            $l = $q->fetch(PDO::FETCH_ASSOC) ?: null; $q->closeCursor();
            if (!$l) { $r['ignorados'][] = [$id, 'não encontrado']; continue; }
            if (!in_array((string)$l['status'], ['ERRO', 'FALHA'], true) || (string)$l['solicitado_em'] >= '2026-11-01') { $r['ignorados'][] = [$id, 'situação ' . $l['status'] . ', pedido em ' . $l['solicitado_em']]; continue; }
            if (!$simular) {
                $u = $pdo->prepare('CALL sp_crud_update(?,?,?)');
                $u->execute(['exportacoes_grid', json_encode(['codexportacaogrid' => $id]), json_encode(['status' => 'ARQUIVADA'])]);
                $u->closeCursor();
            }
            $r['arquivados'][] = [$id, (string)$l['transacao'], (string)$l['solicitado_em']];
        }
    } catch (Throwable $e) { $r['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $r;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
