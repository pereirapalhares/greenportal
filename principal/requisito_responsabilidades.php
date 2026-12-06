<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
// Textos em Administração › Textos e idiomas (grupo requisito_responsabilidades)
$R = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('requisito_responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit($R('erro.sessao', 'Sessão expirada.', 'Your session has expired.', 'Su sesión expiró.')); }
$env = GreenPortalDatabase::env(); $pdo = TransactionSecurity::connect('REQUISITOS_LEGAIS');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit($R('erro.sessao', 'Sessão expirada.', 'Your session has expired.', 'Su sesión expiró.')); }
if (!PermissaoTransacao::obter('REQUISITOS_LEGAIS')['pode_visualizar']) { http_response_code(403); exit($R('erro.sem_permissao', 'Sem permissão para consultar responsabilidades.', 'Not allowed to view responsibilities.', 'Sin permiso para consultar responsabilidades.')); }
$id = filter_input(INPUT_GET, 'CODSITUACAO', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]); if (!$id) { http_response_code(400); exit($R('erro.situacao', 'Situação inválida.', 'Invalid status record.', 'Situación no válida.')); }
$json = static fn(array $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', ['tabela' => 'vw_responsabilidade_requisitos', 'filtros' => $json(['CODSITUACAO' => $id])]); $situation = $rows[0] ?? [];
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $R('titulo', 'Responsabilidades do requisito', 'Requirement responsibilities', 'Responsabilidades del requisito'),
    'contexto' => $R('situacao', 'Situação', 'Status record', 'Situación') . ' ' . $id . ' — ' . ($situation['DESCRICAO_SITUACAO'] ?? $R('sem_descricao', 'Sem descrição', 'No description', 'Sin descripción')),
    'linhas' => $rows, 'padrao' => $R('responsavel_padrao', 'Responsável pelo requisito', 'Requirement owner', 'Responsable del requisito'),
    'vazio' => $R('vazio', 'Não há responsabilidades cadastradas para esta situação.', 'There are no responsibilities registered for this status record.', 'No hay responsabilidades registradas para esta situación.'),
    'transaction' => 'REQUISITOS_LEGAIS']);
