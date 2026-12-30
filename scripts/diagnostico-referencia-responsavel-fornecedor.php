<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, só leitura) — Gestão de Fornecedores (Crown): a inclusão de fornecedor é recusada com
 * "Referência inválida: Responsável pela Integração não foi encontrada no cadastro de origem" mesmo com um usuário
 * escolhido na lista (ex.: 291). Repete as consultas que ManutencaoLegalCadastroGrid faz na gravação.
 * Uso: php scripts\diagnostico-referencia-responsavel-fornecedor.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'referencia-responsavel-fornecedor'];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $sp = static function (string $tabela, array $filtros, int $limite = 2) use ($p): array {
        try { $r = GreenPortalDatabase::call($p, 'CALL sp_crud_select(:tabela,:filtros,NULL,' . $limite . ',0)', ['tabela' => $tabela, 'filtros' => json_encode($filtros, JSON_UNESCAPED_UNICODE)]);
              return ['linhas' => count($r), 'colunas' => $r ? array_keys($r[0]) : []]; }
        catch (Throwable $e) { return ['falha' => $e->getMessage()]; }
    };
    $rel['colunas_vw_usuarios_grid'] = array_column($q("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_usuarios_grid' ORDER BY ORDINAL_POSITION"), 'c');
    $rel['usuario_291_na_view'] = $q("SELECT COUNT(*) n FROM vw_usuarios_grid WHERE codusuario = 291")[0]['n'] ?? null;
    $rel['sp_view_codusuario_texto'] = $sp('vw_usuarios_grid', ['codusuario' => '291']);
    $rel['sp_view_codusuario_numero'] = $sp('vw_usuarios_grid', ['codusuario' => 291]);
    $rel['sp_view_ativo'] = $sp('vw_usuarios_grid', ['ativo' => 1], 5000);
    $rel['sp_tabela_exact'] = $sp('fo_fornecedores', ['CODUSUARIO_RESPONSAVEL_INTEGRACAO' => ['value' => '291', 'exact' => true]], 1);
    $rel['sp_tabela_texto'] = $sp('fo_fornecedores', ['CODUSUARIO_RESPONSAVEL_INTEGRACAO' => '291'], 1);
    $rel['colunas_fo_fornecedores_responsavel'] = $q("SELECT COLUMN_NAME c, COLUMN_TYPE t, IS_NULLABLE n, COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fo_fornecedores' AND COLUMN_NAME LIKE 'CODUSUARIO%'");
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
