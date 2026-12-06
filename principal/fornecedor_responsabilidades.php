<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/HomologacaoFornecedorAcesso.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
$env = GreenPortalDatabase::env(); $pdo = GreenPortalDatabase::connect($env, (string)$_SESSION['tenant']['banco_dados'], 'GPT');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
if (!PermissaoTransacao::obter('HOMOLOGACAO_FORNECEDOR_FORNECEDOR')['pode_visualizar']) { http_response_code(403); exit(IdiomaService::t('responsabilidades.erro.sem_permissao', ['pt' => 'Sem permissão para consultar responsabilidades.', 'en' => 'Not allowed to view responsibilities.', 'es' => 'Sin permiso para consultar responsabilidades.'])); }
$contextFilters = json_decode((string)($_GET['filtros'] ?? '{}'), true);
if (!is_array($contextFilters)) {
    $contextFilters = [];
}
$id = filter_input(INPUT_GET, 'CODFORNECEDOR', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id && isset($contextFilters['CODFORNECEDOR'])) {
    $id = filter_var($contextFilters['CODFORNECEDOR'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}
if (!$id) { http_response_code(400); exit(IdiomaService::t('responsabilidades.erro.fornecedor', ['pt' => 'Fornecedor inválido.', 'en' => 'Invalid supplier.', 'es' => 'Proveedor no válido.'])); }
// Migração 296: o fornecedor externo só consulta os fornecedores ligados a ele.
HomologacaoFornecedorAcesso::exigirFornecedor($pdo, (int)$id);
$json = static fn(array $v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', ['tabela' => 'vw_responsabilidade_fornecedores', 'filtros' => $json(['CODFORNECEDOR' => $id])]);
$supplier = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', ['tabela' => 'vw_homologacao_fornecedores_grid', 'filtros' => $json(['CODFORNECEDOR' => $id])])[0] ?? [];
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $RT('titulo_fornecedor', 'Responsabilidades do fornecedor', 'Supplier responsibilities', 'Responsabilidades del proveedor'),
    'contexto' => $RT('fornecedor', 'Fornecedor', 'Supplier', 'Proveedor') . ' ' . $id . ' — ' . ($supplier['RAZAOSOCIAL'] ?? $RT('nao_localizado', 'Não localizado', 'Not found', 'No encontrado')),
    'linhas' => $rows, 'padrao' => $RT('padrao_fornecedor', 'Responsabilidade do fornecedor', 'Supplier responsibility', 'Responsabilidad del proveedor'), 'entidade' => true,
    'manter_url' => 'fornecedor_responsabilidades_edicao.php?CODFORNECEDOR=' . (int)$id,
    'aviso' => $supplier ? '' : $RT('msg.fornecedor_nao_localizado', 'O fornecedor não foi localizado.', 'The supplier was not found.', 'El proveedor no fue encontrado.'),
    'vazio' => $RT('vazio_fornecedor', 'Não há responsabilidades cadastradas para este fornecedor.', 'There are no responsibilities registered for this supplier.', 'No hay responsabilidades registradas para este proveedor.'),
    'transaction' => 'HOMOLOGACAO_FORNECEDOR_FORNECEDOR']);
