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
if (!PermissaoTransacao::obter('HOMOLOGACAO_FORNECEDOR_FUNCIONARIO')['pode_visualizar']) { http_response_code(403); exit(IdiomaService::t('responsabilidades.erro.sem_permissao', ['pt' => 'Sem permissão para consultar responsabilidades.', 'en' => 'Not allowed to view responsibilities.', 'es' => 'Sin permiso para consultar responsabilidades.'])); }
$contextFilters = json_decode((string)($_GET['filtros'] ?? '{}'), true);
if (!is_array($contextFilters)) $contextFilters = [];
$id = filter_input(INPUT_GET, 'CODFUNCIONARIO', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id && isset($contextFilters['CODFUNCIONARIO'])) $id = filter_var($contextFilters['CODFUNCIONARIO'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit(IdiomaService::t('responsabilidades.erro.funcionario', ['pt' => 'Funcionário inválido.', 'en' => 'Invalid employee.', 'es' => 'Empleado no válido.'])); }
$json = static fn(array $v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
// Migração 297: o fornecedor externo só consulta funcionários dos fornecedores ligados a ele.
HomologacaoFornecedorAcesso::exigirFuncionario($pdo, (int)$id);
$rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', ['tabela' => 'vw_responsabilidade_funcionarios', 'filtros' => $json(['CODFUNCIONARIO' => $id])]);
$employee = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', ['tabela' => 'vw_homologacao_funcionarios_grid', 'filtros' => $json(['CODFUNCIONARIO' => $id])])[0] ?? [];
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $RT('titulo_funcionario', 'Responsabilidades do funcionário', 'Employee responsibilities', 'Responsabilidades del empleado'),
    'contexto' => $RT('funcionario', 'Funcionário', 'Employee', 'Empleado') . ' ' . $id . ' — ' . ($employee['NOME'] ?? $RT('nao_localizado', 'Não localizado', 'Not found', 'No encontrado')),
    'linhas' => $rows, 'padrao' => $RT('padrao_funcionario', 'Responsabilidade do funcionário', 'Employee responsibility', 'Responsabilidad del empleado'), 'entidade' => true,
    'manter_url' => 'funcionario_responsabilidades_edicao.php?CODFUNCIONARIO=' . (int)$id,
    'aviso' => $employee ? '' : $RT('msg.funcionario_nao_localizado', 'O funcionário não foi localizado.', 'The employee was not found.', 'El empleado no fue encontrado.'),
    'vazio' => $RT('vazio_funcionario', 'Não há responsabilidades cadastradas para este funcionário.', 'There are no responsibilities registered for this employee.', 'No hay responsabilidades registradas para este empleado.'),
    'transaction' => 'HOMOLOGACAO_FORNECEDOR_FUNCIONARIO']);
