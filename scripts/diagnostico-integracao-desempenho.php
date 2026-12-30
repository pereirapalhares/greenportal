<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, lg1109) — só leitura: por que a tela Integração de funcionários leva ~15 s para abrir na Crown.
 * Mede o tempo de cada view usada pela tela (vw_fo_integracao_funcionarios e as que ela junta), a leitura de 25 linhas
 * (como seria com a página vinda do servidor) e mostra o EXPLAIN da view. Não grava nada.
 * Uso: php scripts\diagnostico-integracao-desempenho.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'integracao-desempenho', 'banco' => 'gcrown_dbp', 'tempos_ms' => [], 'explain' => [], 'views' => []];
$medir = static function (PDO $p, string $nome, string $sql) use (&$rel): void {
    $t = microtime(true);
    try {
        $s = $p->query($sql); $n = 0; while ($s->fetch(PDO::FETCH_NUM)) $n++; while ($s->nextRowset()) {} $s->closeCursor();
        $rel['tempos_ms'][$nome] = ['ms' => (int)round((microtime(true) - $t) * 1000), 'linhas' => $n];
    } catch (Throwable $x) { $rel['tempos_ms'][$nome] = ['falha' => mb_substr($x->getMessage(), 0, 200)]; }
};
try {
    $empresas = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $empresas['gcrown_dbp'] ?? null;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $medir($p, 'vw_homologacao_funcionarios_grid (todas)', 'SELECT * FROM vw_homologacao_funcionarios_grid');
    $medir($p, 'vw_fo_funcionario_desligado (todas)', 'SELECT * FROM vw_fo_funcionario_desligado');
    $medir($p, 'vw_fo_integracao_validade (todas)', 'SELECT * FROM vw_fo_integracao_validade');
    $medir($p, 'vw_fo_integracao_config (todas)', 'SELECT * FROM vw_fo_integracao_config');
    $medir($p, 'fo_integracoes MAX por funcionário', "SELECT CODFUNCIONARIO, MAX(CODINTEGRACAO) FROM fo_integracoes WHERE STATUS <> 'CANCELADA' GROUP BY CODFUNCIONARIO");
    $medir($p, 'vw_fo_integracao_funcionarios LIMIT 25', 'SELECT * FROM vw_fo_integracao_funcionarios LIMIT 25');
    $medir($p, 'vw_fo_integracao_funcionarios (todas)', 'SELECT * FROM vw_fo_integracao_funcionarios');
    $medir($p, 'sp_crud_select 25 linhas', "CALL sp_crud_select('vw_fo_integracao_funcionarios', '{}', NULL, 25, 0)");
    $medir($p, 'distintos fornecedor/tipo/unidade (grid de funcionários)', 'SELECT DISTINCT RAZAOSOCIAL, DSCTIPO, DSCUNIDADE FROM vw_homologacao_funcionarios_grid');
    foreach ($p->query('EXPLAIN SELECT * FROM vw_fo_integracao_funcionarios')->fetchAll(PDO::FETCH_ASSOC) as $l)
        $rel['explain'][] = implode(' | ', array_map(static fn($k) => $k . '=' . ($l[$k] ?? ''), ['id', 'select_type', 'table', 'type', 'key', 'rows', 'Extra']));
    foreach (['vw_fo_integracao_validade', 'vw_fo_funcionario_desligado', 'vw_homologacao_funcionarios_grid'] as $v) {
        $d = $p->query("SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$v'")->fetchColumn();
        $rel['views'][$v] = mb_substr(preg_replace('/`gcrown_dbp`\./', '', (string)$d), 0, 3000);
    }
    foreach (['fo_integracoes', 'fo_funcionarioxtiposxcriterios', 'fo_funcionarioxtreinamentos', 'fo_funcionarios'] as $tb) {
        try { $rel['indices'][$tb] = array_values(array_unique(array_map(static fn($l) => $l['Key_name'] . '(' . $l['Column_name'] . ')', $p->query("SHOW INDEX FROM `$tb`")->fetchAll(PDO::FETCH_ASSOC)))); }
        catch (Throwable $x) { $rel['indices'][$tb] = 'falha: ' . mb_substr($x->getMessage(), 0, 120); }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
