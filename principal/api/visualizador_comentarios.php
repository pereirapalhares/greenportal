<?php
declare(strict_types=1);

/*
 * API dos comentários e marcações do visualizador único (migração 439, entrega 2). Transação isolada (diretriz de isolamento):
 * confere sessão, empresa, a permissão "ver arquivos" do tipo do GED, a unidade do registro e a transação COMENTARIOS_DOCUMENTOS.
 * GET  action=listar     tipo, valor, arquivo [, cancelados=1]   → comentários do arquivo que o usuário pode ver
 * GET  action=respostas  cod                                    → respostas de um comentário
 * GET  action=usuarios                                          → usuários ativos (responsável)
 * GET  action=painel     filtro (PARA_MIM | MEUS | EQUIPE | RESOLVIDOS) → tela Comentários dos documentos
 * POST action=salvar     (JSON) cod?, tipo, valor, arquivo, pagina, ferramenta, geometria, cor, texto, categoria, visibilidade, responsavel, prazo
 * POST action=situacao   (JSON) cod, situacao (RESOLVIDO | ABERTO | CANCELADO), motivo
 * POST action=responder  (JSON) cod, texto
 * POST exige o token csrf do visualizador. Nada é apagado: cancelar guarda o motivo e o histórico.
 */

require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__, 2) . '/classes/GedPermissaoTipo.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorComentarios.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorConfig.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorCarimbos.php';
require_once dirname(__DIR__, 2) . '/classes/GedTipos.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('api.visualizador.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => $t('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired. Please sign in again.', 'Su sesión expiró. Vuelva a entrar al portal.')], 401);

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$corpo = $metodo === 'POST' ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
$acao = strtolower((string)($corpo['action'] ?? $_GET['action'] ?? 'listar'));
$escrita = in_array($acao, ['salvar', 'situacao', 'responder'], true);
if ($escrita && ($metodo !== 'POST' || !hash_equals((string)($_SESSION['visualizador_csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')))) {
    $json(['ok' => false, 'message' => $t('token', 'Token de segurança inválido. Feche e abra o documento de novo.', 'Invalid security token. Close and open the document again.', 'Token de seguridad inválido. Cierre y abra el documento de nuevo.')], 419);
}
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$nome = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['userid'] ?? '');
$login = (string)($_SESSION['usuario']['login'] ?? $_SESSION['usuario']['userid'] ?? '');
$perfilCodigo = (string)($_SESSION['usuario']['codigo_perfil'] ?? '');
$empresaNome = (string)($_SESSION['tenant']['nome'] ?? $_SESSION['tenant']['empresa_nome'] ?? '');
$idiomaSessao = IdiomaService::idioma();
session_write_close();

try {
    $env = GreenPortalDatabase::env();
    $tenant = TenantContext::connect($env, $_SESSION);
} catch (Throwable $e) { error_log('visualizador_comentarios: ' . $e->getMessage()); $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500); }
$perm = VisualizadorComentarios::permissoes();
$svc = new VisualizadorComentarios($tenant, $usuario, $nome);
$sem = static fn() => $json(['ok' => false, 'message' => $t('sem_permissao', 'Sem permissão para esta ação.', 'Not allowed to do this.', 'Sin permiso para esta acción.')], 403);

/** Confere o registro do GED: tipo válido, "ver arquivos" no tipo e unidade do registro permitida ao usuário. */
$registro = static function (string $tipo, int $valor) use ($tenant, $json, $sem, $t): void {
    if (!preg_match('/^[a-z]{3,40}$/', $tipo) || $valor < 1) $json(['ok' => false, 'message' => $t('invalido', 'Documento inválido.', 'Invalid document.', 'Documento inválido.')], 400);
    $p = GedPermissaoTipo::obter($tipo);
    if (empty($p['pode_visualizar'])) $sem();
    if (!GedPermissaoTipo::registroPermitido($tenant, $tipo, $valor)) $sem();
};
$arquivoValido = static fn(string $a): bool => $a !== '' && $a === basename($a) && mb_strlen($a) <= 255 && !preg_match('/[\x00-\x1f]/', $a);
$auditar = static function (string $acaoAud, array $c) use ($tenant, $usuario): void {
    try {
        $q = $tenant->prepare('CALL sp_auditoria_registrar(:u,:t,:a,:e,:r,:s,:d)');
        $q->execute(['u' => $usuario, 't' => VisualizadorComentarios::TRANSACAO, 'a' => $acaoAud, 'e' => 'GED', 'r' => (string)($c['valor'] ?? ''), 's' => 'SUCESSO',
            'd' => json_encode(['tipo' => $c['tipo'] ?? '', 'arquivo' => $c['arquivo'] ?? '', 'pagina' => $c['pagina'] ?? null, 'comentario' => $c['codcomentario'] ?? null], JSON_UNESCAPED_UNICODE)]);
        $q->closeCursor();
    } catch (Throwable $e) { error_log('auditoria comentario: ' . $e->getMessage()); }
};
/** Alerta no sino para o responsável — só se a empresa ligar (visualizador_config ALERTA_COMENTARIO = 1; desligado por padrão). */
$alertar = static function (int $para, array $c) use ($tenant, $nome): void {
    if ($para < 1 || VisualizadorConfig::valor($tenant, 'ALERTA_COMENTARIO') !== '1') return;
    try {
        $q = $tenant->prepare('CALL sp_alerta_criar(?, ?, ?, ?, ?)');
        $q->execute([$para, mb_substr('Comentário para você no documento ' . $c['arquivo'], 0, 180),
            mb_substr($nome . ' (página ' . $c['pagina'] . '): ' . $c['texto'], 0, 1000),
            'principal/' . VisualizadorComentarios::url($c['tipo'], (int)$c['valor'], $c['arquivo'], (int)$c['pagina'], (int)$c['codcomentario']), 'NAO']);
        $q->closeCursor();
    } catch (Throwable $e) { error_log('alerta comentario: ' . $e->getMessage()); }
};

try {
    if ($acao === 'usuarios') {
        if (!$perm['comentar']) $sem();
        $json(['ok' => true, 'usuarios' => $svc->usuarios()]);
    }
    if ($acao === 'painel') {
        $filtro = strtoupper((string)($_GET['filtro'] ?? 'PARA_MIM'));
        $ok = static function (string $tipo, int $valor) use ($tenant): bool {
            if (empty(GedPermissaoTipo::obter($tipo)['pode_visualizar'])) return false;
            try { return GedPermissaoTipo::registroPermitido($tenant, $tipo, $valor); } catch (Throwable) { return false; }
        };
        // contexto do documento (cadastro da empresa; lei: os requisitos legais da empresa em que está) — 06/12/2026
        $contexto = static function (array $itens) use ($tenant): array { if (!is_file(dirname(__DIR__, 2) . '/classes/DocumentoContexto.php')) return $itens; require_once dirname(__DIR__, 2) . '/classes/DocumentoContexto.php'; return DocumentoContexto::anexar($tenant, $itens); };
        $json(['ok' => true, 'permissoes' => $perm, 'comentarios' => $contexto($svc->painel($filtro, $perm, $ok))]);
    }
    if ($acao === 'listar') {
        $tipo = strtolower((string)($_GET['tipo'] ?? '')); $valor = (int)($_GET['valor'] ?? 0); $arquivo = (string)($_GET['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo)) $json(['ok' => false], 400);
        $json(['ok' => true, 'permissoes' => $perm, 'comentarios' => $svc->listar($tipo, $valor, $arquivo, $perm, !empty($_GET['cancelados']))]);
    }
    if ($acao === 'respostas') {
        $c = $svc->obter((int)($_GET['cod'] ?? 0));
        if (!$c) $json(['ok' => false], 404);
        $registro((string)$c['tipo'], (int)$c['valor']);
        if (!$svc->podeVer($c, $perm)) $sem();
        $json(['ok' => true, 'respostas' => $svc->respostas((int)$c['codcomentario'])]);
    }
    if ($acao === 'salvar') {
        $cod = (int)($corpo['cod'] ?? 0);
        $atual = $cod > 0 ? $svc->obter($cod) : null;
        if ($cod > 0 && !$atual) $json(['ok' => false], 404);
        $tipo = $atual ? (string)$atual['tipo'] : strtolower((string)($corpo['tipo'] ?? ''));
        $valor = $atual ? (int)$atual['valor'] : (int)($corpo['valor'] ?? 0);
        $arquivo = $atual ? (string)$atual['arquivo'] : (string)($corpo['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo)) $json(['ok' => false], 400);
        if ($atual ? !$svc->acoes($atual, $perm)['editar'] : !$perm['comentar']) $sem();
        $dados = ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo] + array_intersect_key($corpo, array_flip(['pagina', 'ferramenta', 'geometria', 'cor', 'texto', 'trecho', 'categoria', 'visibilidade', 'responsavel', 'prazo']));
        if ($atual) { $dados['pagina'] = (int)$atual['pagina']; $dados['ferramenta'] = (string)$atual['ferramenta']; }
        $extra = [];
        // migração 444: com pedido de assinatura em andamento ou concluído, os carimbos do arquivo estão congelados (estão no PDF de emissão)
        if (!$atual && strtoupper((string)($dados['ferramenta'] ?? '')) === 'CARIMBO' && is_file(dirname(__DIR__, 2) . '/classes/VisualizadorAssinatura.php')) {
            require_once dirname(__DIR__, 2) . '/classes/VisualizadorAssinatura.php';
            if (VisualizadorAssinatura::congelado($tenant, $tipo, $valor, $arquivo)) $json(['ok' => false, 'message' => $t('congelado', 'Os carimbos deste arquivo estão congelados: há pedido de assinatura em andamento ou concluído.', 'This file\'s stamps are frozen: there is a signature request in progress or completed.', 'Los sellos de este archivo están congelados: hay un pedido de firma en curso o concluido.')], 409);
        }
        if (!$atual && strtoupper((string)($dados['ferramenta'] ?? '')) === 'CARIMBO') {
            // carimbo (migração 440): o servidor confere se o carimbo vale para o registro (unidade, tipo e perfil) e monta o conteúdo
            $unidade = GedTipos::unidade($tenant, $tipo, $valor);
            $ctx = ['usuario' => $nome, 'login' => $login, 'perfil' => $perfilCodigo, 'empresa' => $empresaNome, 'idioma' => $idiomaSessao,
                'unidade' => $unidade > 0 ? (VisualizadorCarimbos::unidades($tenant)[$unidade] ?? '') : '',
                'documento' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', $arquivo), 'pagina' => (string)max(1, (int)($dados['pagina'] ?? 1))];
            try { $congelado = VisualizadorCarimbos::congelar($tenant, (int)($corpo['carimbo'] ?? 0), $tipo, $unidade, $perfilCodigo, $ctx, (string)($corpo['digitado'] ?? '')); }
            catch (InvalidArgumentException) { $json(['ok' => false, 'message' => $t('digitado', 'Preencha o campo do carimbo.', 'Fill in the stamp field.', 'Complete el campo del sello.')], 422); }
            if ($congelado === null) $sem();
            $extra = ['carimbo' => $congelado];
        }
        try { [$c, $novoResp] = $svc->salvar($dados, $perm, $atual, $extra); }
        catch (InvalidArgumentException $e) {
            $msg = match ($e->getMessage()) {
                'texto' => $t('texto', 'Escreva o comentário.', 'Write the comment.', 'Escriba el comentario.'),
                'responsavel' => $t('responsavel', 'Responsável inválido ou inativo.', 'Invalid or inactive person.', 'Responsable inválido o inactivo.'),
                default => $t('marcacao', 'Marcação inválida.', 'Invalid markup.', 'Marcación inválida.'),
            };
            $json(['ok' => false, 'message' => $msg], 422);
        }
        $auditar($atual ? 'COMENTARIO_ALTERAR' : 'COMENTARIO_INCLUIR', $c + ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo]);
        $alertar($novoResp, $c + ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo]);
        $json(['ok' => true, 'comentario' => $c]);
    }
    if ($acao === 'situacao' || $acao === 'responder') {
        $c = $svc->obter((int)($corpo['cod'] ?? 0));
        if (!$c) $json(['ok' => false], 404);
        $registro((string)$c['tipo'], (int)$c['valor']);
        if (!$svc->podeVer($c, $perm)) $sem();
        $pode = $svc->acoes($c, $perm);
        if ($acao === 'responder') {
            $texto = trim((string)($corpo['texto'] ?? ''));
            if ($texto === '') $json(['ok' => false, 'message' => $t('texto', 'Escreva o comentário.', 'Write the comment.', 'Escriba el comentario.')], 422);
            if (!$pode['responder']) $sem();
            $r = $svc->responder((int)$c['codcomentario'], $texto);
            $auditar('COMENTARIO_RESPONDER', $c);
            $json(['ok' => true, 'resposta' => $r]);
        }
        $nova = strtoupper((string)($corpo['situacao'] ?? ''));
        $motivo = trim((string)($corpo['motivo'] ?? ''));
        $permitido = match ($nova) { 'RESOLVIDO' => $pode['resolver'], 'ABERTO' => $pode['reabrir'], 'CANCELADO' => $pode['cancelar'], default => false };
        if (!$permitido) $sem();
        if ($nova === 'CANCELADO' && (string)$c['ferramenta'] === 'CARIMBO' && is_file(dirname(__DIR__, 2) . '/classes/VisualizadorAssinatura.php')) {
            require_once dirname(__DIR__, 2) . '/classes/VisualizadorAssinatura.php';
            if (VisualizadorAssinatura::congelado($tenant, (string)$c['tipo'], (int)$c['valor'], (string)$c['arquivo'])) $json(['ok' => false, 'message' => $t('congelado', 'Os carimbos deste arquivo estão congelados: há pedido de assinatura em andamento ou concluído.', 'This file\'s stamps are frozen: there is a signature request in progress or completed.', 'Los sellos de este archivo están congelados: hay un pedido de firma en curso o concluido.')], 409);
        }
        if ($nova === 'CANCELADO' && (int)$c['codusuario_autor'] !== $usuario && $motivo === '') $json(['ok' => false, 'message' => $t('motivo', 'Informe o motivo do cancelamento.', 'Enter the reason for cancelling.', 'Informe el motivo de la cancelación.')], 422);
        $novo = $svc->situacao((int)$c['codcomentario'], $nova, $motivo !== '' ? $motivo : null, $perm);
        $auditar('COMENTARIO_' . $nova, $c);
        $json(['ok' => true, 'comentario' => $novo]);
    }
    $json(['ok' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('visualizador_comentarios: ' . $e->getMessage());
    $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.') . (str_contains($e->getMessage(), "doesn't exist") ? ' (migração 439)' : '')], 500);
}
