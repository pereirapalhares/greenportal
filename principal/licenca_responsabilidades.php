<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
// Textos em Administração › Textos e idiomas (cadastro automático ao abrir como ADMINISTRADOR).
$tt = static fn(string $chave, array $padrao): string => htmlspecialchars(IdiomaService::t($chave, $padrao), ENT_QUOTES, 'UTF-8');
$sessaoExpirada = IdiomaService::t('licenca_responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.']);
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) {
    http_response_code(401);
    exit($sessaoExpirada);
}

$env = GreenPortalDatabase::env();
$pdo = TransactionSecurity::connect('LICENCAS');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) {
    http_response_code(401);
    exit($sessaoExpirada);
}
if (!PermissaoTransacao::obter('LICENCAS')['pode_visualizar']) {
    http_response_code(403);
    exit(IdiomaService::t('licenca_responsabilidades.erro.sem_permissao', ['pt' => 'Sem permissão para consultar responsabilidades.', 'en' => 'Not allowed to view responsibilities.', 'es' => 'Sin permiso para consultar responsabilidades.']));
}

$licenseId = filter_input(INPUT_GET, 'CODLICENCA', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$licenseId) {
    http_response_code(400);
    exit(IdiomaService::t('licenca_responsabilidades.erro.licenca_invalida', ['pt' => 'Licença inválida.', 'en' => 'Invalid license.', 'es' => 'Licencia inválida.']));
}

$call = static function (PDO $connection, string $procedure, array $params): array {
    return GreenPortalDatabase::call($connection, $procedure, $params);
};
$json = static fn(array $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$license = $call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', [
    'tabela' => 'vw_licencas_grid', 'filtros' => $json(['CODLICENCA' => $licenseId]),
])[0] ?? [];
$rows = $call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', [
    'tabela' => 'vw_responsabilidade_licencas', 'filtros' => $json(['CODLICENCA' => $licenseId]),
]);
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $RT('titulo_licenca', 'Responsabilidades da licença', 'License responsibilities', 'Responsabilidades de la licencia'),
    'contexto' => $RT('licenca', 'Licença', 'License', 'Licencia') . ' ' . $licenseId . ' — ' . ($license['DSCLICENCA'] ?? $RT('nao_localizada', 'Não localizada', 'Not found', 'No encontrada')),
    'linhas' => $rows, 'padrao' => $RT('direta', 'Responsabilidade direta', 'Direct responsibility', 'Responsabilidad directa'), 'manter_url' => 'licenca_responsabilidades_edicao.php?CODLICENCA=' . (int)$licenseId,
    'aviso' => $license ? '' : $RT('msg.licenca_nao_localizada', 'A licença não foi localizada no cadastro atual.', 'The license was not found in the current records.', 'La licencia no fue encontrada en el registro actual.'),
    'vazio' => $RT('vazio_licenca', 'Não há responsabilidades cadastradas para esta licença.', 'There are no responsibilities registered for this license.', 'No hay responsabilidades registradas para esta licencia.'),
    'nota' => $RT('historico', 'Responsabilidades históricas são mantidas para rastreabilidade e não representam atribuições ativas.', 'Past responsibilities are kept for traceability and are not active assignments.', 'Las responsabilidades históricas se mantienen para trazabilidad y no son atribuciones activas.'),
    'transaction' => 'LICENCAS']);
