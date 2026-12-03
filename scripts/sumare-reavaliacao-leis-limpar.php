<?php
declare(strict_types=1);

/*
 * Luxottica Sumaré (03/12/2026): o serviço de Reavaliação por mudança de lei (LeiReavaliacao, migração 346) começa na marca
 * lei_reav_controle.ULTIMA_ALTERACAO, que a migração 346 grava com a última alteração existente ("o histórico não gera tarefas").
 * O banco novo veio só com a estrutura do gmodelo, sem essa marca (0): o serviço passou a ler TODO o histórico de alterações
 * da base de legislação, 30 por rodada, e criou tarefas "Revisar: ..." e alertas para os responsáveis
 * (19.463 tarefas LEI_REAVALIACAO até 03/12 09h, e subindo).
 *
 * Este script: (1) grava a marca na última alteração existente (o serviço para de ler o histórico na hora);
 * (2) apaga o que o histórico gerou: tarefas LEI_REAVALIACAO, alertas com link da tela de reavaliação, itens e registros de
 * lei_reavaliacao. Tudo numa transação. Sem --aplicar só mostra os números.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\sumare-reavaliacao-leis-limpar.php [--aplicar] [--banco=gluxotticasumare_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$banco = 'gluxotticasumare_dbp';
$aplicar = in_array('--aplicar', $argv ?? [], true);
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $banco = strtolower(substr($a, 8));
$env = GreenPortalDatabase::env();
$rel = ['banco' => $banco, 'modo' => $aplicar ? 'APLICAR' : 'SIMULAR (nada é gravado)'];
try {
    $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $um = static function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
    $LINK = '%modulolegal_reavaliacao_leis.php%';
    $conta = static fn() => [
        'marca_atual' => (string)($um("SELECT VALOR FROM vw_lei_reav_controle WHERE CHAVE = 'ULTIMA_ALTERACAO'") ?: 'nenhuma (0)'),
        'ultima_alteracao_da_base' => (int)$um('SELECT COALESCE(MAX(CODALTERACAO), 0) FROM vw_lei_alteracoes'),
        'reavaliacoes' => (int)$um('SELECT COUNT(*) FROM lei_reavaliacao'),
        'reavaliacoes_itens' => (int)$um('SELECT COUNT(*) FROM lei_reavaliacao_itens'),
        'tarefas_lei_reavaliacao' => (int)$um("SELECT COUNT(*) FROM green_tasks WHERE tipo = 'LEI_REAVALIACAO'"),
        'alertas_da_reavaliacao' => (int)$um('SELECT COUNT(*) FROM alertas WHERE link LIKE ?', [$LINK]),
        'alertas_da_reavaliacao_nao_lidos' => (int)$um('SELECT COUNT(*) FROM alertas WHERE link LIKE ? AND COALESCE(lido, 0) = 0', [$LINK]),
        'usuarios_com_alerta' => (int)$um('SELECT COUNT(DISTINCT codusuario) FROM alertas WHERE link LIKE ?', [$LINK]),
    ];
    $rel['antes'] = $conta();
    if ($aplicar) {
        // 1) a marca primeiro (fora da transação de limpeza: vale mesmo se a limpeza falhar)
        $s = $pdo->prepare('CALL sp_lei_reav_marca(?)'); $s->execute([(string)$rel['antes']['ultima_alteracao_da_base']]); while ($s->nextRowset()) {} $s->closeCursor();
        // 2) limpeza
        $pdo->beginTransaction();
        $apagados = [];
        $apagados['tarefas'] = $pdo->exec("DELETE FROM green_tasks WHERE tipo = 'LEI_REAVALIACAO'");
        $st = $pdo->prepare('DELETE FROM alertas WHERE link LIKE ?'); $st->execute([$LINK]); $apagados['alertas'] = $st->rowCount();
        $apagados['reavaliacoes_itens'] = $pdo->exec('DELETE FROM lei_reavaliacao_itens');
        $apagados['reavaliacoes'] = $pdo->exec('DELETE FROM lei_reavaliacao');
        $pdo->commit();
        $rel['apagados'] = $apagados;
        $rel['depois'] = $conta();
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $rel['erro'] = $e->getMessage();
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
