<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, só leitura) — achados do 2º teste visual da Homologação (Crown):
 *  1. Integração de funcionários mostra só 1.000 linhas: sp_crud_select tem teto? (trecho da procedure com LIMIT) e quantas
 *     linhas as views/listas têm de fato (funcionários da integração, usuários ativos).
 *  2. Plano de ação do fornecedor: ação nova recebeu o código 31 e "herdou" o arquivo do GED legado (green_crown\fo_planodeacao\31).
 *     Códigos aqui × legado, AUTO_INCREMENT, se o 31 existe no legado.
 *  3. STATUS do plano: tipo da coluna e valores gravados (a tela é texto livre; "Aberto" gravou 0).
 *  4. Avaliação do nível de serviço: valores gravados (a lista só oferece "Satisfatório").
 * Uso: php scripts\diagnostico-homologacao-teste-2.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'homologacao-teste-2'];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $um = static function (string $sql, array $a = []) use ($q) { $r = $q($sql, $a); return $r ? reset($r[0]) : null; };

    // 1. teto do sp_crud_select
    try {
        $def = (string)($q("SELECT ROUTINE_DEFINITION d FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'gcrown_dbp' AND ROUTINE_NAME = 'sp_crud_select'")[0]['d'] ?? '');
        preg_match_all('/[^\n;]*(1000|LEAST|GREATEST|LIMIT)[^\n;]*/i', $def, $m);
        $rel['sp_crud_select_trechos'] = array_slice(array_values(array_unique(array_map('trim', $m[0]))), 0, 12);
    } catch (Throwable $e) { $rel['sp_crud_select_trechos'] = 'falha: ' . $e->getMessage(); }
    foreach (['vw_fo_integracao_funcionarios', 'vw_usuarios_grid', 'vw_homologacao_fornecedores_grid', 'vw_homologacao_fornecedor_funcionarios_grid'] as $v) {
        try { $rel['linhas_views'][$v] = (int)$um("SELECT COUNT(*) FROM `$v`"); } catch (Throwable $e) { $rel['linhas_views'][$v] = 'falha: ' . $e->getMessage(); }
    }
    try { $rel['linhas_views']['vw_usuarios_grid_ativos'] = (int)$um("SELECT COUNT(*) FROM vw_usuarios_grid WHERE ativo = 1"); } catch (Throwable $e) { }
    // quantas telas pedem mais de 1000 ao sp_crud_select: só informativo (lista as procedures/views não dá; o código PHP é que pede)

    // 2. plano de ação
    foreach (['gcrown_dbp', 'green_crown'] as $b) {
        try {
            $rel['plano'][$b] = [
                'linhas' => (int)$um("SELECT COUNT(*) FROM `$b`.fo_planodeacao"),
                'codigos' => array_map('intval', array_column($q("SELECT CODPLANOACAO c FROM `$b`.fo_planodeacao ORDER BY 1 LIMIT 60"), 'c')),
                'max' => (int)$um("SELECT MAX(CODPLANOACAO) FROM `$b`.fo_planodeacao"),
                'auto_increment' => $um("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'fo_planodeacao'", [$b]),
                'linha_31' => $q("SELECT * FROM `$b`.fo_planodeacao WHERE CODPLANOACAO = 31"),
                'status_coluna' => $q("SELECT COLUMN_TYPE t, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'fo_planodeacao' AND LOWER(COLUMN_NAME) = 'status'", [$b]),
                'status_valores' => $q("SELECT STATUS v, COUNT(*) n FROM `$b`.fo_planodeacao GROUP BY STATUS ORDER BY 2 DESC LIMIT 10"),
            ];
        } catch (Throwable $e) { $rel['plano'][$b] = 'falha: ' . $e->getMessage(); }
    }
    // outras tabelas com anexo no GED legado: o código novo aqui pode cair numa pasta antiga do legado?
    foreach (['fo_certificados' => 'CODCERTIFICADO', 'fo_produtoquimico' => 'CODPRODUTO', 'fo_equipamentos' => 'CODEQUIPAMENTO', 'fo_funcionarios' => 'CODFUNCIONARIO'] as $t => $pk) {
        try {
            $rel['codigos_aqui_x_legado'][$t] = [
                'max_aqui' => (int)$um("SELECT MAX(`$pk`) FROM gcrown_dbp.`$t`"), 'max_legado' => (int)$um("SELECT MAX(`$pk`) FROM green_crown.`$t`"),
                'auto_increment_aqui' => $um("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'gcrown_dbp' AND TABLE_NAME = ?", [$t]),
                'so_no_legado' => (int)$um("SELECT COUNT(*) FROM green_crown.`$t` l LEFT JOIN gcrown_dbp.`$t` g ON g.`$pk` = l.`$pk` WHERE g.`$pk` IS NULL"),
            ];
        } catch (Throwable $e) { $rel['codigos_aqui_x_legado'][$t] = 'falha: ' . $e->getMessage(); }
    }

    // 4. nível de serviço
    foreach (['gcrown_dbp', 'green_crown'] as $b) {
        try { $rel['nivel_de_servico'][$b] = $q("SELECT COALESCE(nivel_de_servicao, '(NULL)') v, COUNT(*) n FROM `$b`.fo_fornecedores GROUP BY 1 ORDER BY 2 DESC LIMIT 10"); }
        catch (Throwable $e) { $rel['nivel_de_servico'][$b] = 'falha: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
