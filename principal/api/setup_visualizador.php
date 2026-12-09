<?php
declare(strict_types=1);

/*
 * API de Configurações › Visualizador (SETUP_VISUALIZADOR, migração 440 — entrega 3 do visualizador único).
 * GET  action=dados                          → configurações gerais, carimbos, marcas d'água, unidades, perfis e tipos do GED
 * GET  action=versoes   entidade, cod        → versões anteriores de um carimbo/marca
 * GET  action=copias    busca                → cópias controladas emitidas (migração 441), as 500 mais recentes
 * GET  action=manutencao                     → indicadores do serviço noturno VISUALIZADOR_MANUTENCAO (migração 451): cache (geral) e esta empresa
 * POST action=geral     (JSON) chave, valor  → NOVO_VISUALIZADOR | ALERTA_COMENTARIO | COPIA_CONTROLADA | COPIA_QR | LEITURA_EXIGE_FIM |
 *                       LEITURA_NOVA_VERSAO (0/1, migração 443) | ASSINATURA_EXIGE_LEITURA (migração 444), com histórico (sp_visualizador_config_salvar)
 * POST action=salvar    (JSON) entidade (CARIMBO | MARCA), cod (0 = novo), dados
 * POST exige o token csrf da tela. Gravações só por procedures; leituras por views (sp_crud_select). Tudo vai para a auditoria.
 * Permissões da transação: Visualizar = ver; Incluir = novo item; Editar = alterar itens e as configurações gerais.
 */

require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorConfig.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorCarimbos.php';
require_once dirname(__DIR__, 2) . '/classes/GedTipos.php';
require_once dirname(__DIR__, 2) . '/classes/AuditService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

const SV_TRANSACAO = 'SETUP_VISUALIZADOR';
$t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('api.setup_visualizador.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => $t('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired. Please sign in again.', 'Su sesión expiró. Vuelva a entrar al portal.')], 401);

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$corpo = $metodo === 'POST' ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
$acao = strtolower((string)($corpo['action'] ?? $_GET['action'] ?? 'dados'));
if ($metodo === 'POST' && !hash_equals((string)($_SESSION['setup_visualizador_csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    $json(['ok' => false, 'message' => $t('token', 'Token de segurança inválido. Abra a tela de novo.', 'Invalid security token. Open the screen again.', 'Token de seguridad inválido. Abra la pantalla de nuevo.')], 419);
}
$perm = PermissaoTransacao::obter(SV_TRANSACAO);
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
session_write_close();
$sem = static fn() => $json(['ok' => false, 'message' => $t('sem_permissao', 'Perfil sem permissão para esta ação.', 'Profile not allowed to do this.', 'Perfil sin permiso para esta acción.')], 403);
if (empty($perm['pode_visualizar'])) $sem();

try { $pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION); }
catch (Throwable $e) { error_log('setup_visualizador: ' . $e->getMessage()); $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500); }
$audit = static function (string $acao, string $entidade, string $id, array $det = []) use ($pdo): void {
    try { AuditService::record($pdo, SV_TRANSACAO, $acao, 'SUCESSO', $entidade, $id, $det); } catch (Throwable) { /* auditoria não impede a gravação */ }
};

try {
    if ($acao === 'dados') {
        $tipos = array_keys(GedTipos::MAPA);
        sort($tipos);
        $json(['ok' => true, 'permissoes' => ['editar' => !empty($perm['pode_editar']), 'incluir' => !empty($perm['pode_incluir'])],
            'geral' => ['NOVO_VISUALIZADOR' => VisualizadorConfig::valor($pdo, 'NOVO_VISUALIZADOR') ?? '0', 'ALERTA_COMENTARIO' => VisualizadorConfig::valor($pdo, 'ALERTA_COMENTARIO') ?? '0',
                'COPIA_CONTROLADA' => VisualizadorConfig::valor($pdo, 'COPIA_CONTROLADA') ?? '1', 'COPIA_QR' => VisualizadorConfig::valor($pdo, 'COPIA_QR') ?? '1', 'COPIA_QR_TIPOS' => VisualizadorConfig::valor($pdo, 'COPIA_QR_TIPOS') ?? '', 'ORIGINAL_PERFIS' => VisualizadorConfig::valor($pdo, 'ORIGINAL_PERFIS') ?? '',
                'LEITURA_EXIGE_FIM' => VisualizadorConfig::valor($pdo, 'LEITURA_EXIGE_FIM') ?? '1', 'LEITURA_NOVA_VERSAO' => VisualizadorConfig::valor($pdo, 'LEITURA_NOVA_VERSAO') ?? '0',
                'ASSINATURA_EXIGE_LEITURA' => VisualizadorConfig::valor($pdo, 'ASSINATURA_EXIGE_LEITURA') ?? '1'],
            'carimbos' => VisualizadorCarimbos::listarCadastro($pdo, 'CARIMBO'), 'marcas' => VisualizadorCarimbos::listarCadastro($pdo, 'MARCA'),
            'unidades' => VisualizadorCarimbos::unidades($pdo), 'perfis' => VisualizadorCarimbos::perfis($pdo), 'tipos' => $tipos,
            'campos' => VisualizadorCarimbos::CAMPOS, 'formatos' => VisualizadorCarimbos::FORMATOS, 'posicoes' => VisualizadorCarimbos::POSICOES]);
    }
    if ($acao === 'versoes') {
        $ent = strtoupper((string)($_GET['entidade'] ?? '')) === 'MARCA' ? 'MARCA' : 'CARIMBO';
        $json(['ok' => true, 'versoes' => VisualizadorCarimbos::versoes($pdo, $ent, (int)($_GET['cod'] ?? 0))]);
    }
    if ($acao === 'copias') {
        // cópias controladas emitidas (migração 441): as mais recentes primeiro; busca por código, documento ou usuário
        $busca = trim((string)($_GET['busca'] ?? ''));
        try { $rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,NULL,:b,2000,0)', ['t' => 'vw_doc_copias', 'b' => $busca !== '' ? mb_substr($busca, 0, 100) : null]); }
        catch (Throwable) { $json(['ok' => true, 'copias' => [], 'sem_migracao' => true]); }
        usort($rows, static fn($a, $b) => (int)$b['codcopia'] <=> (int)$a['codcopia']);
        $json(['ok' => true, 'copias' => array_map(static fn($r) => ['codigo' => $r['codigo'], 'criado_em' => $r['criado_em'], 'usuario' => $r['usuario_nome'], 'acao' => $r['acao'],
            'documento' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$r['arquivo']), 'tipo' => $r['tipo'], 'valor' => (int)$r['valor'], 'paginas' => (int)$r['paginas'],
            'com_marcacoes' => (int)$r['com_marcacoes'], 'carimbos' => (int)$r['carimbos'], 'marcas' => (int)$r['marcas']], array_slice($rows, 0, 500))]);
    }
    if ($acao === 'manutencao') {
        // migração 451: arquivos gravados pelo serviço scripts/visualizador-manutencao-worker.php
        $pasta = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'visualizador' . DIRECTORY_SEPARATOR . 'manutencao';
        $ler = static fn(string $nome): ?array => is_file($pasta . DIRECTORY_SEPARATOR . $nome) ? (json_decode((string)@file_get_contents($pasta . DIRECTORY_SEPARATOR . $nome), true) ?: null) : null;
        $banco = preg_replace('/[^a-z0-9_]/i', '', (string)($_SESSION['tenant']['banco_dados'] ?? ''));
        $json(['ok' => true, 'geral' => $ler('geral.json'), 'empresa' => $banco !== '' ? $ler($banco . '.json') : null]);
    }
    if ($acao === 'geral') {
        if (empty($perm['pode_editar'])) $sem();
        $chave = strtoupper((string)($corpo['chave'] ?? ''));
        if ($chave === 'COPIA_QR_TIPOS') {
            // 09/12/2026: tipos de documento do GED que levam o QR na cópia (vazio = todos); só tipos que existem
            $lista = array_values(array_unique(array_filter(array_map(static fn($x) => strtolower(trim((string)$x)), is_array($corpo['valor'] ?? null) ? $corpo['valor'] : explode(',', (string)($corpo['valor'] ?? ''))), static fn($x) => isset(GedTipos::MAPA[$x]))));
            sort($lista);
            VisualizadorConfig::salvar($pdo, 'COPIA_QR_TIPOS', implode(',', $lista), $usuario, 'setup_visualizador');
            $audit('ALTERAR', 'visualizador_config', 'COPIA_QR_TIPOS', ['valor' => implode(',', $lista)]);
            $json(['ok' => true, 'valor' => implode(',', $lista), 'message' => $t('salvo', 'Salvo.', 'Saved.', 'Guardado.')]);
        }
        if ($chave === 'ORIGINAL_PERFIS') {
            // perfis que podem baixar o original sem marca d'água (migração 442): só códigos de perfis que existem
            $validos = VisualizadorCarimbos::perfis($pdo);
            $lista = array_values(array_unique(array_filter(array_map(static fn($x) => strtoupper(trim((string)$x)), is_array($corpo['valor'] ?? null) ? $corpo['valor'] : explode(',', (string)($corpo['valor'] ?? ''))), static fn($x) => isset($validos[$x]))));
            VisualizadorConfig::salvar($pdo, 'ORIGINAL_PERFIS', implode(',', $lista), $usuario, 'setup_visualizador');
            $audit('ALTERAR', 'visualizador_config', 'ORIGINAL_PERFIS', ['valor' => implode(',', $lista)]);
            $json(['ok' => true, 'valor' => implode(',', $lista), 'message' => $t('salvo', 'Salvo.', 'Saved.', 'Guardado.')]);
        }
        if (!in_array($chave, ['NOVO_VISUALIZADOR', 'ALERTA_COMENTARIO', 'COPIA_CONTROLADA', 'COPIA_QR', 'LEITURA_EXIGE_FIM', 'LEITURA_NOVA_VERSAO', 'ASSINATURA_EXIGE_LEITURA'], true)) $json(['ok' => false, 'message' => $t('invalido', 'Dados inválidos.', 'Invalid data.', 'Datos inválidos.')], 400);
        $valor = !empty($corpo['valor']) ? '1' : '0';
        VisualizadorConfig::salvar($pdo, $chave, $valor, $usuario, 'setup_visualizador');
        $audit('ALTERAR', 'visualizador_config', $chave, ['valor' => $valor]);
        $json(['ok' => true, 'message' => $t('salvo', 'Salvo.', 'Saved.', 'Guardado.')]);
    }
    if ($acao === 'salvar') {
        $ent = strtoupper((string)($corpo['entidade'] ?? '')) === 'MARCA' ? 'MARCA' : 'CARIMBO';
        $cod = max(0, (int)($corpo['cod'] ?? 0));
        if ($cod === 0 && empty($perm['pode_incluir'])) $sem();
        if ($cod > 0 && empty($perm['pode_editar'])) $sem();
        try { $dados = VisualizadorCarimbos::normalizar($ent, is_array($corpo['dados'] ?? null) ? $corpo['dados'] : []); }
        catch (InvalidArgumentException $e) { $json(['ok' => false, 'campo' => $e->getMessage(), 'message' => $t('campo', 'Confira o campo destacado.', 'Check the highlighted field.', 'Revise el campo destacado.')], 422); }
        if ($dados['codunidade'] > 0 && !isset(VisualizadorCarimbos::unidades($pdo)[$dados['codunidade']])) $json(['ok' => false, 'campo' => 'codunidade', 'message' => $t('unidade', 'Unidade inválida.', 'Invalid unit.', 'Unidad inválida.')], 422);
        // mesmo código no mesmo nível (empresa ou a mesma unidade) não pode repetir
        foreach (VisualizadorCarimbos::listarCadastro($pdo, $ent) as $x) {
            $idx = (int)($ent === 'MARCA' ? $x['codmarca'] : $x['codcarimbo']);
            if ($idx !== $cod && strtoupper((string)$x['codigo']) === $dados['codigo'] && (int)($x['codunidade'] ?? 0) === $dados['codunidade'])
                $json(['ok' => false, 'campo' => 'codigo', 'message' => $t('repetido', 'Já existe um item com este código neste nível.', 'An item with this code already exists at this level.', 'Ya existe un ítem con este código en este nivel.')], 422);
        }
        $r = VisualizadorCarimbos::salvar($pdo, $ent, $cod, $dados, $usuario);
        $id = (string)($r[$ent === 'MARCA' ? 'codmarca' : 'codcarimbo'] ?? $cod);
        $audit($cod ? 'ALTERAR' : 'INCLUIR', $ent === 'MARCA' ? 'doc_marcas_dagua' : 'doc_carimbos', $id, ['codigo' => $dados['codigo'], 'versao' => $r['versao'] ?? null]);
        $json(['ok' => true, 'registro' => $r, 'message' => $t('salvo', 'Salvo.', 'Saved.', 'Guardado.')]);
    }
    $json(['ok' => false, 'message' => $t('acao', 'Ação inválida.', 'Invalid action.', 'Acción inválida.')], 400);
} catch (Throwable $e) {
    error_log('setup_visualizador: ' . $e->getMessage());
    $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500);
}
