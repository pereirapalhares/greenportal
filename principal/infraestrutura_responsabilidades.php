<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
$env = GreenPortalDatabase::env();
$pdo = TransactionSecurity::connect('LPRO_INFRAESTRUTURA');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
$permission = PermissaoTransacao::obter('LPRO_INFRAESTRUTURA');
if (!$permission['pode_visualizar']) { http_response_code(403); exit(IdiomaService::t('responsabilidades.erro.sem_permissao', ['pt' => 'Sem permissão para consultar responsabilidades.', 'en' => 'Not allowed to view responsibilities.', 'es' => 'Sin permiso para consultar responsabilidades.'])); }
$id = filter_input(INPUT_GET, 'CODINFRAESTRUTURA', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit(IdiomaService::t('responsabilidades.erro.infraestrutura_invalida', ['pt' => 'Infraestrutura inválida.', 'en' => 'Invalid infrastructure.', 'es' => 'Infraestructura inválida.'])); }
$json = static fn(array $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', ['tabela' => 'vw_responsabilidade_infraestruturas', 'filtros' => $json(['CODINFRAESTRUTURA' => $id])]);
$context = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', ['tabela' => 'infraestrutura', 'filtros' => $json(['CODINFRAESTRUTURA' => $id])])[0] ?? [];
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $RT('titulo_infraestrutura', 'Responsabilidades da infraestrutura', 'Infrastructure responsibilities', 'Responsabilidades de la infraestructura'),
    'contexto' => $RT('infraestrutura', 'Infraestrutura', 'Infrastructure', 'Infraestructura') . ' ' . $id . ' — ' . ($context['DSCINFRAESTRUTURA'] ?? $RT('nao_localizada', 'Não localizada', 'Not found', 'No encontrada')),
    'linhas' => $rows, 'padrao' => $RT('infraestrutura', 'Infraestrutura', 'Infrastructure', 'Infraestructura'), 'manter_url' => 'infraestrutura_responsabilidades_edicao.php?CODINFRAESTRUTURA=' . (int)$id,
    'aviso' => $context ? '' : $RT('msg.infraestrutura_nao_localizada', 'A infraestrutura não foi localizada.', 'The infrastructure was not found.', 'La infraestructura no fue encontrada.'),
    'vazio' => $RT('vazio_infraestrutura', 'Não há responsabilidades cadastradas para esta infraestrutura.', 'There are no responsibilities registered for this infrastructure.', 'No hay responsabilidades registradas para esta infraestructura.'),
    'transaction' => 'REQUISITOS_LEGAIS']);
