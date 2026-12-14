<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (14/12/2026): erro "Illegal mix of collations (utf8mb4_0900_ai_ci,COERCIBLE) and
 * (utf8mb4_general_ci,COERCIBLE) for operation '='" ao abrir Não conformidades › Correção de ocorrência na MODELO
 * (NaoConformidadeAdministracao::ler → sp_crud_select('vw_nc_opcoes', LISTA = UNIDADE exato)).
 * Para cada banco de empresa (g*_dbp com a view vw_nc_opcoes):
 *   1. collation padrão do banco; collation_connection e character_set_client com que a view e o sp_crud_select foram criados;
 *   2. colunas da view (tipo e collation);
 *   3. teste da mesma leitura da tela (sp_crud_select LISTA = UNIDADE exato) e de um SELECT direto, com o erro, se houver;
 *   4. a definição da view (SHOW CREATE VIEW) onde a leitura falha e na MODELO;
 *   5. as outras views vw_nc_* criadas com collation_connection diferente da do banco (candidatas ao mesmo erro).
 * Nada é gravado.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-nc-opcoes-collation.php > C:\Temp\ncopc.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(0);
$t0 = microtime(true);
$env = GreenPortalDatabase::env();
$g = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$rel = ['ok' => true, 'somente_leitura' => true, 'servidor' => [], 'bancos' => []];
foreach ($g->query("SELECT @@version AS versao, @@collation_server AS collation_server, @@collation_connection AS collation_conexao_script, @@default_collation_for_utf8mb4 AS padrao_utf8mb4")->fetchAll() as $l) $rel['servidor'] = $l;

$bancos = $g->query("SELECT TABLE_SCHEMA FROM information_schema.VIEWS WHERE TABLE_NAME = 'vw_nc_opcoes' AND TABLE_SCHEMA LIKE 'g%' ORDER BY TABLE_SCHEMA")->fetchAll(PDO::FETCH_COLUMN);
foreach ($bancos as $b) {
    $r = ['banco' => $b];
    try {
        $s = $g->prepare('SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'); $s->execute([$b]);
        $r['collation_banco'] = $s->fetchColumn();
        $s = $g->prepare("SELECT CHARACTER_SET_CLIENT, COLLATION_CONNECTION, LENGTH(VIEW_DEFINITION) AS TAM FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'vw_nc_opcoes'"); $s->execute([$b]);
        $r['view'] = $s->fetch();
        $s = $g->prepare("SELECT CHARACTER_SET_CLIENT, COLLATION_CONNECTION, DATABASE_COLLATION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_NAME = 'sp_crud_select'"); $s->execute([$b]);
        $r['sp_crud_select'] = $s->fetch() ?: null;
        $s = $g->prepare("SELECT COLUMN_NAME, COLUMN_TYPE, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'vw_nc_opcoes' ORDER BY ORDINAL_POSITION"); $s->execute([$b]);
        $r['colunas'] = $s->fetchAll();
        $s = $g->prepare("SELECT TABLE_NAME, COLLATION_CONNECTION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'vw\\_nc\\_%' AND COLLATION_CONNECTION <> ? ORDER BY TABLE_NAME"); $s->execute([$b, (string)$r['collation_banco']]);
        $r['views_nc_collation_diferente'] = $s->fetchAll();
        // testes da leitura da tela
        $pdo = GreenPortalDatabase::connect($env, $b, 'GPT');
        $r['collation_conexao_portal'] = $pdo->query('SELECT @@collation_connection')->fetchColumn();
        try {
            $q = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 5, 0)');
            $q->execute(['vw_nc_opcoes', json_encode(['LISTA' => ['value' => 'UNIDADE', 'exact' => true]])]);
            $r['teste_sp_crud_select'] = ['ok' => true, 'linhas' => count($q->fetchAll())]; $q->closeCursor();
        } catch (Throwable $e) { $r['teste_sp_crud_select'] = ['ok' => false, 'erro' => $e->getMessage()]; }
        try {
            $r['teste_select_direto'] = ['ok' => true, 'linhas' => (int)$pdo->query("SELECT COUNT(*) FROM vw_nc_opcoes WHERE LISTA = 'UNIDADE'")->fetchColumn()];
        } catch (Throwable $e) { $r['teste_select_direto'] = ['ok' => false, 'erro' => $e->getMessage()]; }
        if (!($r['teste_sp_crud_select']['ok'] ?? false) || $b === 'gmodelo_dbp') {
            try { $cv = $pdo->query('SHOW CREATE VIEW vw_nc_opcoes')->fetch(); $r['definicao'] = (string)($cv['Create View'] ?? ''); } catch (Throwable $e) { $r['definicao'] = 'erro: ' . $e->getMessage(); }
        }
        try {
            $r['listas'] = $pdo->query('SELECT LISTA, COUNT(*) AS N FROM vw_nc_opcoes GROUP BY LISTA ORDER BY LISTA')->fetchAll();
        } catch (Throwable $e) { $r['listas'] = ['erro' => $e->getMessage()]; }
    } catch (Throwable $e) { $r['erro'] = $e->getMessage(); }
    $rel['bancos'][] = $r;
}
$rel['com_erro'] = array_values(array_map(static fn($r) => $r['banco'], array_filter($rel['bancos'], static fn($r) => !($r['teste_sp_crud_select']['ok'] ?? false))));
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
