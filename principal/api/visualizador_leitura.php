<?php
declare(strict_types=1);

/*
 * API da confirmação de leitura (requisito VIS-12 do visualizador, migração 443, entrega 7). Transação isolada: confere sessão,
 * empresa, a permissão "ver arquivos" do tipo do GED, a unidade do registro e a transação LEITURA_DOCUMENTOS.
 * GET  action=estado     tipo, valor, arquivo        → o meu pedido; com permissão, quem leu e quem falta (quadro)
 * GET  action=usuarios                              → pessoas que podem receber o pedido (com perfil e grupo)
 * GET  action=painel     filtro (A_LER | LIDAS | PEDIDAS | TODAS) → tela Confirmações de leitura
 * POST action=pedir      (JSON) tipo, valor, arquivo, usuarios[], prazo
 * POST action=confirmar  (JSON) tipo, valor, arquivo, paginas, total, fim → "Li e entendi" (só quem tem o pedido pendente; com
 *                         LEITURA_EXIGE_FIM, só depois de chegar à última página — fim)
 * POST action=cancelar   (JSON) cod, motivo
 * POST exige o token csrf do visualizador (X-CSRF-Token). Nada é apagado: o cancelado fica com quem cancelou e o motivo.
 */

require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__, 2) . '/classes/GedPermissaoTipo.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorConfig.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorLeitura.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('api.leitura.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => $t('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired. Please sign in again.', 'Su sesión expiró. Vuelva a entrar al portal.')], 401);

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$corpo = $metodo === 'POST' ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
$acao = strtolower((string)($corpo['action'] ?? $_GET['action'] ?? 'estado'));
if (in_array($acao, ['pedir', 'confirmar', 'cancelar'], true) && ($metodo !== 'POST' || !hash_equals((string)($_SESSION['visualizador_csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')))) {
    $json(['ok' => false, 'message' => $t('token', 'Token de segurança inválido. Feche e abra o documento de novo.', 'Invalid security token. Close and open the document again.', 'Token de seguridad inválido. Cierre y abra el documento de nuevo.')], 419);
}
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$nome = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['userid'] ?? '');
$sessao = ['tenant' => $_SESSION['tenant'] ?? [], 'usuario' => $_SESSION['usuario'] ?? []];
session_write_close();

try {
    $env = GreenPortalDatabase::env();
    $tenant = TenantContext::connect($env, $_SESSION);
} catch (Throwable $e) { error_log('visualizador_leitura: ' . $e->getMessage()); $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500); }
$perm = VisualizadorLeitura::permissoes();
$svc = new VisualizadorLeitura($tenant, $usuario, $nome);
$sem = static fn() => $json(['ok' => false, 'message' => $t('sem_permissao', 'Sem permissão para esta ação.', 'Not allowed to do this.', 'Sin permiso para esta acción.')], 403);
$registro = static function (string $tipo, int $valor) use ($tenant, $json, $sem, $t): void {
    if (!preg_match('/^[a-z]{3,40}$/', $tipo) || $valor < 1) $json(['ok' => false, 'message' => $t('invalido', 'Documento inválido.', 'Invalid document.', 'Documento inválido.')], 400);
    if (empty(GedPermissaoTipo::obter($tipo)['pode_visualizar'])) $sem();
    if (!GedPermissaoTipo::registroPermitido($tenant, $tipo, $valor)) $sem();
};
$arquivoValido = static fn(string $a): bool => $a !== '' && $a === basename($a) && mb_strlen($a) <= 255 && !preg_match('/[\x00-\x1f]/', $a);
$auditar = static function (string $acaoAud, string $tipo, int $valor, array $det) use ($tenant, $usuario): void {
    try {
        $q = $tenant->prepare('CALL sp_auditoria_registrar(:u,:t,:a,:e,:r,:s,:d)');
        $q->execute(['u' => $usuario, 't' => VisualizadorLeitura::TRANSACAO, 'a' => $acaoAud, 'e' => 'GED', 'r' => (string)$valor, 's' => 'SUCESSO',
            'd' => json_encode(['tipo' => $tipo] + $det, JSON_UNESCAPED_UNICODE)]);
        $q->closeCursor();
    } catch (Throwable $e) { error_log('auditoria leitura: ' . $e->getMessage()); }
};
$exigeFim = static fn(): bool => VisualizadorConfig::valor($tenant, 'LEITURA_EXIGE_FIM') !== '0';
$resumo = static function (array $pedidos): array {
    $r = ['total' => 0, 'lidos' => 0, 'pendentes' => 0, 'vencidos' => 0];
    $hoje = date('Y-m-d');
    foreach ($pedidos as $p) {
        if ($p['situacao'] === 'CANCELADO') continue;
        $r['total']++;
        if ($p['situacao'] === 'LIDO') $r['lidos']++;
        else { $r['pendentes']++; if ($p['prazo'] !== '' && $p['prazo'] < $hoje) $r['vencidos']++; }
    }
    return $r;
};

try {
    if (!VisualizadorLeitura::disponivel($tenant)) $json(['ok' => true, 'disponivel' => false]);
    if ($acao === 'usuarios') {
        if (!$perm['pedir']) $sem();
        $json(['ok' => true, 'usuarios' => $svc->usuarios()]);
    }
    if ($acao === 'painel') {
        $filtro = strtoupper((string)($_GET['filtro'] ?? 'A_LER'));
        $ok = static function (string $tipo, int $valor) use ($tenant): bool {
            if (empty(GedPermissaoTipo::obter($tipo)['pode_visualizar'])) return false;
            try { return GedPermissaoTipo::registroPermitido($tenant, $tipo, $valor); } catch (Throwable) { return false; }
        };
        // contexto do documento (cadastro da empresa; lei: os requisitos legais da empresa em que está) — 06/12/2026
        $contexto = static function (array $itens) use ($tenant): array { if (!is_file(dirname(__DIR__, 2) . '/classes/DocumentoContexto.php')) return $itens; require_once dirname(__DIR__, 2) . '/classes/DocumentoContexto.php'; return DocumentoContexto::anexar($tenant, $itens); };
        $json(['ok' => true, 'permissoes' => $perm, 'leituras' => $contexto($svc->painel($filtro, $perm, $ok))]);
    }
    if ($acao === 'estado') {
        $tipo = strtolower((string)($_GET['tipo'] ?? '')); $valor = (int)($_GET['valor'] ?? 0); $arquivo = (string)($_GET['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo)) $json(['ok' => false], 400);
        $pedidos = $svc->doArquivo($tipo, $valor, $arquivo);
        $quadro = $svc->podeVerQuadro($perm, $pedidos);
        foreach ($pedidos as &$p) $p['pode_cancelar'] = $quadro && $svc->podeCancelar($p, $perm);
        unset($p);
        $json(['ok' => true, 'disponivel' => true, 'permissoes' => $perm, 'exige_fim' => $exigeFim(), 'minha' => $svc->minha($tipo, $valor, $arquivo),
            'quadro' => $quadro, 'pedidos' => $quadro ? $pedidos : [], 'resumo' => $quadro ? $resumo($pedidos) : null]);
    }
    if ($acao === 'pedir') {
        if (!$perm['pedir']) $sem();
        $tipo = strtolower((string)($corpo['tipo'] ?? '')); $valor = (int)($corpo['valor'] ?? 0); $arquivo = (string)($corpo['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo) || VisualizadorLeitura::caminho($tenant, $env, $sessao, $tipo, $valor, $arquivo) === null) $json(['ok' => false, 'message' => $t('arquivo', 'Arquivo não encontrado.', 'File not found.', 'Archivo no encontrado.')], 404);
        $lista = array_values(array_filter(array_map('intval', (array)($corpo['usuarios'] ?? [])), static fn($u) => $u > 0));
        if (!$lista) $json(['ok' => false, 'message' => $t('ninguem', 'Escolha ao menos uma pessoa.', 'Pick at least one person.', 'Elija al menos una persona.')], 422);
        if (count($lista) > 2000) $json(['ok' => false, 'message' => $t('muitos', 'No máximo 2.000 pessoas por pedido.', 'At most 2,000 people per request.', 'Como máximo 2.000 personas por pedido.')], 422);
        $prazo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($corpo['prazo'] ?? '')) ? (string)$corpo['prazo'] : null;
        if ($prazo !== null && $prazo < date('Y-m-d')) $json(['ok' => false, 'message' => $t('prazo', 'O prazo não pode ser uma data passada.', 'The due date cannot be in the past.', 'El plazo no puede ser una fecha pasada.')], 422);
        $res = $svc->pedir($tipo, $valor, $arquivo, $lista, $prazo);
        $auditar('LEITURA_PEDIR', $tipo, $valor, ['arquivo' => $arquivo, 'usuarios' => count($lista), 'prazo' => $prazo] + $res);
        $pedidos = $svc->doArquivo($tipo, $valor, $arquivo);
        foreach ($pedidos as &$p) $p['pode_cancelar'] = $svc->podeCancelar($p, $perm); unset($p);
        $json(['ok' => true, 'resultado' => $res, 'pedidos' => $pedidos, 'resumo' => $resumo($pedidos)]);
    }
    if ($acao === 'confirmar') {
        $tipo = strtolower((string)($corpo['tipo'] ?? '')); $valor = (int)($corpo['valor'] ?? 0); $arquivo = (string)($corpo['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo)) $json(['ok' => false], 400);
        $minha = $svc->minha($tipo, $valor, $arquivo);
        if (!$minha || $minha['situacao'] !== 'PENDENTE') $json(['ok' => false, 'message' => $t('sem_pedido', 'Não há leitura pendente sua para este documento.', 'There is no pending reading of yours for this document.', 'No hay lectura pendiente suya para este documento.')], 409);
        $paginas = max(0, (int)($corpo['paginas'] ?? 0)); $total = max(0, (int)($corpo['total'] ?? 0));
        $fim = !empty($corpo['fim']) || ($total > 0 && $paginas >= $total);
        if ($exigeFim() && !$fim) $json(['ok' => false, 'message' => $t('fim', 'Percorra o documento até a última página antes de confirmar.', 'Go through the document to the last page before confirming.', 'Recorra el documento hasta la última página antes de confirmar.')], 422);
        $caminho = VisualizadorLeitura::caminho($tenant, $env, $sessao, $tipo, $valor, $arquivo);
        $hash = $caminho !== null ? (sha1_file($caminho) ?: null) : null;
        $r = $svc->confirmar($tipo, $valor, $arquivo, $hash, $total > 0 ? min($paginas, $total) : $paginas, $total);
        $auditar('LEITURA_CONFIRMAR', $tipo, $valor, ['arquivo' => $arquivo, 'sha1' => $hash, 'paginas' => $paginas, 'total' => $total, 'fim' => $fim]);
        $json(['ok' => true, 'minha' => $r]);
    }
    if ($acao === 'cancelar') {
        $c = $svc->obter((int)($corpo['cod'] ?? 0));
        if (!$c) $json(['ok' => false], 404);
        $registro((string)$c['tipo'], (int)$c['valor']);
        if (!$svc->podeCancelar($c, $perm)) $sem();
        $motivo = trim((string)($corpo['motivo'] ?? ''));
        if ($motivo === '') $json(['ok' => false, 'message' => $t('motivo', 'Informe o motivo do cancelamento.', 'Enter the reason for cancelling.', 'Informe el motivo de la cancelación.')], 422);
        $r = $svc->cancelar((int)$c['codleitura'], $motivo);
        $auditar('LEITURA_CANCELAR', (string)$c['tipo'], (int)$c['valor'], ['arquivo' => $c['arquivo'], 'codleitura' => (int)$c['codleitura'], 'codusuario' => (int)$c['codusuario']]);
        $json(['ok' => true, 'leitura' => $r]);
    }
    $json(['ok' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('visualizador_leitura: ' . $e->getMessage());
    $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.') . (str_contains($e->getMessage(), "doesn't exist") ? ' (migração 443)' : '')], 500);
}
