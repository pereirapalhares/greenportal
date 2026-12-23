<?php
declare(strict_types=1);

/*
 * Migração 553 (21/12/2026) — pendências de NC iguais às do legado (Home › Dashboard › aba "Não Conformidade/Plano de Ação",
 * configuracoes/pendencias_nc_indicacao_ocorrencia.php; pedido do usuário: comparar as NCs da Luisa no legado e no greenportal).
 * Regra do legado (chamado 20682017: "somente as RNCs em que o usuário tenha alguma pendência"):
 *   ANALISE          responsável, etapa "Em Analise da Causa Raiz" (prazo: prazo da análise);
 *   GESTOR/EFICACIA  gestor, etapa "Com o Gestor…" ou "Avalia…";
 *   GESTOR_PLANO     gestor, etapa "Plano de…" — NÃO na Crown (o legado tira essa parte só da Crown);
 *   ACAO             ação do plano de ação dele com status < 100 (na causa ou direto na NC), etapa "Plano de A…" (prazo: a data
 *                    final mais próxima das ações abertas dele);
 *   PLANO            responsável, etapa "Plano de A…", com causa ainda sem ação no plano;
 *   RECUSADO_GESTOR  emitente, etapa "Recusado pelo G…";  RECUSADO_EFICACIA  responsável, etapa "Recusado pela Avaliacao da Eficacia…".
 * Cria vw_nc_pendencias_usuario (uma linha por NC e pessoa: MOTIVOS, PRAZO) — lida por classes/MinhasPendencias.php no lugar de
 * vw_dash_nc_abertas + vw_nc_acoes_vencidas. Sem corte de 1 ano (o legado também não corta).
 * --simular mostra, na Crown, a lista da usuária de --comparar=codusuario (padrão 12456, Luisa) ao lado da lista atual.
 * Uso: php scripts\aplicar-migracao-553-nc-pendencias-legado.php [--simular] [--comparar=12456]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$cmp = 12456;
foreach ($argv ?? [] as $a) if (preg_match('/^--comparar=(\d+)$/', $a, $m)) $cmp = (int)$m[1];
$rel = ['ok' => true, 'migracao' => '553', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

$montar = static function (bool $gestorPlano, bool $fnEtapa): string {
    $dt = static fn(string $c): string => "IF($c IS NULL OR YEAR($c) = 0, NULL, DATE($c))";
    $p = [
        "SELECT o.CODOCORRENCIA, o.CODUSUARIO_RESPONSAVEL AS CODUSUARIO, 'ANALISE' AS MOTIVO, " . $dt('o.PRAZO_ANALIZE') . " AS PRAZO FROM nc_indicacao_ocorrencia o WHERE o.ETAPA = 'Em Analise da Causa Raiz' AND o.CODUSUARIO_RESPONSAVEL IS NOT NULL",
        "SELECT o.CODOCORRENCIA, o.CODUSUARIO_GESTOR, IF(o.ETAPA LIKE 'Avalia%', 'EFICACIA', 'GESTOR'), NULL FROM nc_indicacao_ocorrencia o WHERE (o.ETAPA LIKE 'Avalia%' OR o.ETAPA LIKE 'Com o Gestor%') AND o.CODUSUARIO_GESTOR IS NOT NULL",
        "SELECT o.CODOCORRENCIA, p.CODUSUARIO, 'ACAO', " . $dt('p.DATAFINAL') . " FROM nc_planodeacao p JOIN nc_causas c ON c.CODCAUSA = p.CODCAUSA JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = c.CODOCORRENCIA WHERE p.CODUSUARIO IS NOT NULL AND p.STATUS < 100 AND o.ETAPA LIKE 'Plano de A%'",
        "SELECT o.CODOCORRENCIA, p.CODUSUARIO, 'ACAO', " . $dt('p.DATAFINAL') . " FROM nc_planodeacao p JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = p.CODOCORRENCIA WHERE p.CODUSUARIO IS NOT NULL AND p.STATUS < 100 AND o.ETAPA LIKE 'Plano de A%'",
        "SELECT o.CODOCORRENCIA, o.CODUSUARIO_RESPONSAVEL, 'PLANO', NULL FROM nc_indicacao_ocorrencia o WHERE o.ETAPA LIKE 'Plano de A%' AND o.CODUSUARIO_RESPONSAVEL IS NOT NULL AND EXISTS (SELECT 1 FROM nc_causas c WHERE c.CODOCORRENCIA = o.CODOCORRENCIA AND NOT EXISTS (SELECT 1 FROM nc_planodeacao q WHERE q.CODCAUSA = c.CODCAUSA))",
        "SELECT o.CODOCORRENCIA, o.CODUSUARIO_EMISSOR, 'RECUSADO_GESTOR', NULL FROM nc_indicacao_ocorrencia o WHERE o.ETAPA LIKE 'Recusado pelo G%' AND o.CODUSUARIO_EMISSOR IS NOT NULL",
        "SELECT o.CODOCORRENCIA, o.CODUSUARIO_RESPONSAVEL, 'RECUSADO_EFICACIA', NULL FROM nc_indicacao_ocorrencia o WHERE o.ETAPA LIKE 'Recusado pela Avaliacao da Eficacia%' AND o.CODUSUARIO_RESPONSAVEL IS NOT NULL",
    ];
    if ($gestorPlano) $p[] = "SELECT o.CODOCORRENCIA, o.CODUSUARIO_GESTOR, 'GESTOR_PLANO', NULL FROM nc_indicacao_ocorrencia o WHERE o.ETAPA LIKE 'Plano de%' AND o.CODUSUARIO_GESTOR IS NOT NULL";
    return 'CREATE OR REPLACE VIEW `vw_nc_pendencias_usuario` AS SELECT x.CODOCORRENCIA AS CODOCORRENCIA, x.CODUSUARIO AS CODUSUARIO, '
        . "CONVERT(GROUP_CONCAT(DISTINCT x.MOTIVO ORDER BY x.MOTIVO SEPARATOR ',') USING utf8mb4) COLLATE utf8mb4_0900_ai_ci AS MOTIVOS, MIN(x.PRAZO) AS PRAZO, "
        . 'MAX(o.NRANO) AS NRANO, CONVERT(MAX(o.IDENTIFICACAO) USING utf8mb4) COLLATE utf8mb4_0900_ai_ci AS IDENTIFICACAO, '
        . 'CONVERT(MAX(' . ($fnEtapa ? '`fn_nc_etapa`(o.ETAPA)' : 'o.ETAPA') . ') USING utf8mb4) COLLATE utf8mb4_0900_ai_ci AS ETAPA, MAX(o.CODUNIDADE) AS CODUNIDADE '
        . 'FROM (' . implode(' UNION ALL ', $p) . ') x JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = x.CODOCORRENCIA '
        . 'GROUP BY x.CODOCORRENCIA, x.CODUSUARIO';
};

foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $pdo) {
    $e = [];
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t): bool => (int)($q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t])[0]['n'] ?? 0) > 0;
        if (!$existe('nc_indicacao_ocorrencia') || !$existe('nc_planodeacao') || !$existe('nc_causas')) { $rel['empresas'][$banco] = 'sem Não Conformidades: ignorada'; continue; }
        $crown = in_array($banco, ['gcrown_dbp', 'gcrownsim_dbp'], true);
        $fn = (int)($q("SELECT COUNT(*) n FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'fn_nc_etapa'")[0]['n'] ?? 0) > 0;
        $sql = $montar(!$crown, $fn);
        $e['gestor_em_plano_de_acao'] = $crown ? 'não (igual ao legado da Crown)' : 'sim';
        // simulação: a mesma consulta como subconsulta, sem criar a view
        $sel = preg_replace('/^CREATE OR REPLACE VIEW `vw_nc_pendencias_usuario` AS /', '', $sql);
        $e['pessoas_com_pendencia'] = (int)($q("SELECT COUNT(DISTINCT CODUSUARIO) n FROM ($sel) v")[0]['n'] ?? 0);
        $e['pendencias'] = (int)($q("SELECT COUNT(*) n FROM ($sel) v")[0]['n'] ?? 0);
        if ($crown && $banco === 'gcrown_dbp') {
            $novo = $q("SELECT NRANO, ETAPA, MOTIVOS, PRAZO FROM ($sel) v WHERE CODUSUARIO = ? ORDER BY PRAZO IS NULL, PRAZO, NRANO", [$cmp]);
            $e['comparacao_usuario'] = $cmp;
            $e['nova_lista'] = array_map(static fn($r) => $r['NRANO'] . ' | ' . $r['ETAPA'] . ' | ' . $r['MOTIVOS'] . ' | ' . ($r['PRAZO'] ?? '-'), $novo);
            if ($existe('vw_dash_nc_abertas')) $e['lista_atual_greenportal'] = array_map(static fn($r) => (string)($r['NUMERO'] ?? $r['CODOCORRENCIA']), $q('SELECT * FROM vw_dash_nc_abertas WHERE CODUSUARIO_ACAO = ?', [$cmp]));
        }
        if ($simular) { $e['view'] = 'será criada'; $rel['empresas'][$banco] = $e; continue; }
        $pdo->exec($sql);
        $e['view'] = 'criada';
        $e['conferencia'] = (int)($q('SELECT COUNT(*) n FROM vw_nc_pendencias_usuario')[0]['n'] ?? -1) === $e['pendencias'] ? 'OK' : 'falha: contagem diferente';
        if ($e['conferencia'] !== 'OK') $rel['ok'] = false;
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
