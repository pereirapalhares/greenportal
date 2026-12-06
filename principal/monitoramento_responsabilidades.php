<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
$env = GreenPortalDatabase::env(); $pdo = TransactionSecurity::connect('REQUISITOS_LEGAIS');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
if (!PermissaoTransacao::obter('REQUISITOS_LEGAIS')['pode_visualizar']) { http_response_code(403); exit(IdiomaService::t('responsabilidades.erro.sem_permissao', ['pt' => 'Sem permissão para consultar responsabilidades.', 'en' => 'Not allowed to view responsibilities.', 'es' => 'Sin permiso para consultar responsabilidades.'])); }
$id = filter_input(INPUT_GET, 'CODMONITORAMENTO', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]); if (!$id) { http_response_code(400); exit(IdiomaService::t('responsabilidades.erro.monitoramento', ['pt' => 'Monitoramento inválido.', 'en' => 'Invalid monitoring.', 'es' => 'Monitoreo no válido.'])); }
$json = static fn(array $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', ['tabela' => 'vw_responsabilidade_monitoramentos', 'filtros' => $json(['CODMONITORAMENTO' => $id])]);
$context = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', ['tabela' => 'mm_monitoramento', 'filtros' => $json(['CODMONITORAMENTO' => $id])])[0] ?? [];
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $RT('titulo_monitoramento', 'Responsabilidades do monitoramento', 'Monitoring responsibilities', 'Responsabilidades del monitoreo'),
    'contexto' => $RT('monitoramento', 'Monitoramento', 'Monitoring', 'Monitoreo') . ' ' . $id . ' — ' . ($context['PARAMETROS'] ?? $RT('nao_localizado', 'Não localizado', 'Not found', 'No encontrado')),
    'linhas' => $rows, 'padrao' => $RT('monitoramento', 'Monitoramento', 'Monitoring', 'Monitoreo'), 'manter_url' => 'monitoramento_responsabilidades_edicao.php?CODMONITORAMENTO=' . (int)$id,
    'aviso' => $context ? '' : $RT('msg.monitoramento_nao_localizado', 'O monitoramento não foi localizado.', 'The monitoring was not found.', 'El monitoreo no fue encontrado.'),
    'vazio' => $RT('vazio_monitoramento', 'Não há responsabilidades cadastradas para este monitoramento.', 'There are no responsibilities registered for this monitoring.', 'No hay responsabilidades registradas para este monitoreo.'),
    'transaction' => 'REQUISITOS_LEGAIS']);
