<?php
declare(strict_types=1);

/*
 * API da assinatura eletrônica interna (migração 444, visualizador único, entrega 8). Transação isolada: confere sessão, empresa,
 * a permissão "ver arquivos" do tipo do GED, a unidade do registro e a transação ASSINATURAS_DOCUMENTOS.
 * GET  action=estado     tipo, valor, arquivo → envelopes do arquivo (com signatários) e a minha assinatura liberada
 * GET  action=usuarios                     → pessoas que podem assinar (com perfil e grupo)
 * GET  action=painel     filtro (A_ASSINAR | ASSINADOS | SOLICITADOS | TODOS) → tela Assinaturas de documentos
 * GET  action=envelope   cod                → um envelope (signatários, eventos e integridade)
 * GET  action=baixar     cod, qual (assinado | emissao) → o PDF (quem vê o envelope e pode baixar arquivos do tipo, ou é signatário/criador)
 * POST action=criar      (JSON) tipo, valor, arquivo, signatarios[{codusuario, papel}], modo, exige_leitura, prazo, titulo, mensagem
 * POST action=assinar    (JSON) cod, senha, paginas, fim → assina com a senha do portal (5 tentativas erradas bloqueiam por 15 minutos)
 * POST action=recusar    (JSON) cod, motivo
 * POST action=cancelar   (JSON) cod, motivo
 * POST exige o token csrf do visualizador (X-CSRF-Token). Tudo fica na auditoria (ASSINATURA_*) e nos eventos do envelope.
 */

require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/GedPermissaoTipo.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorAssinatura.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorLeitura.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('api.assinatura.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => $t('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired. Please sign in again.', 'Su sesión expiró. Vuelva a entrar al portal.')], 401);

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$corpo = $metodo === 'POST' ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
$acao = strtolower((string)($corpo['action'] ?? $_GET['action'] ?? 'estado'));
$escrita = in_array($acao, ['criar', 'assinar', 'recusar', 'cancelar'], true);
if ($escrita && ($metodo !== 'POST' || !hash_equals((string)($_SESSION['visualizador_csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')))) {
    $json(['ok' => false, 'message' => $t('token', 'Token de segurança inválido. Feche e abra o documento de novo.', 'Invalid security token. Close and open the document again.', 'Token de seguridad inválido. Cierre y abra el documento de nuevo.')], 419);
}
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$nome = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['userid'] ?? '');
$banco = (string)$_SESSION['tenant']['banco_dados'];
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$navegador = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$sessao = ['tenant' => $_SESSION['tenant'] ?? [], 'usuario' => $_SESSION['usuario'] ?? []];
// tentativas de senha erradas (por sessão): 5 bloqueiam a assinatura por 15 minutos
$tentativas = (array)($_SESSION['assinatura_tentativas'] ?? []);
if ($acao !== 'assinar') session_write_close();

try {
    $env = GreenPortalDatabase::env();
    $tenant = TenantContext::connect($env, $_SESSION);
} catch (Throwable $e) { error_log('visualizador_assinatura: ' . $e->getMessage()); $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500); }
$perm = VisualizadorAssinatura::permissoes();
$svc = new VisualizadorAssinatura($tenant, $banco, $usuario, $nome);
$sem = static fn() => $json(['ok' => false, 'message' => $t('sem_permissao', 'Sem permissão para esta ação.', 'Not allowed to do this.', 'Sin permiso para esta acción.')], 403);
$registro = static function (string $tipo, int $valor) use ($tenant, $json, $sem, $t): void {
    if (!preg_match('/^[a-z]{3,40}$/', $tipo) || $valor < 1) $json(['ok' => false, 'message' => $t('invalido', 'Documento inválido.', 'Invalid document.', 'Documento inválido.')], 400);
    if (empty(GedPermissaoTipo::obter($tipo)['pode_visualizar'])) $sem();
    if (!GedPermissaoTipo::registroPermitido($tenant, $tipo, $valor)) $sem();
};
$arquivoValido = static fn(string $a): bool => $a !== '' && $a === basename($a) && mb_strlen($a) <= 255 && !preg_match('/[\x00-\x1f]/', $a);
$auditar = static function (string $acaoAud, array $e, array $det = []) use ($tenant, $usuario): void {
    try {
        $q = $tenant->prepare('CALL sp_auditoria_registrar(:u,:t,:a,:e,:r,:s,:d)');
        $q->execute(['u' => $usuario, 't' => VisualizadorAssinatura::TRANSACAO, 'a' => $acaoAud, 'e' => 'GED', 'r' => (string)($e['valor'] ?? ''), 's' => 'SUCESSO',
            'd' => json_encode(['tipo' => $e['tipo'] ?? '', 'arquivo' => $e['arquivo'] ?? '', 'envelope' => $e['codigo'] ?? null] + $det, JSON_UNESCAPED_UNICODE)]);
        $q->closeCursor();
    } catch (Throwable $x) { error_log('auditoria assinatura: ' . $x->getMessage()); }
};
/** Envelope pelo código interno, sincronizado com o serviço e conferido (registro do GED e quem pode ver). */
$carregar = static function (int $cod) use ($svc, $perm, $registro, $json, $sem): array {
    $e = $svc->envelope($cod);
    if (!$e) $json(['ok' => false], 404);
    $registro((string)$e['tipo'], (int)$e['valor']);
    $e = $svc->sincronizar($e);
    if (!$svc->podeVer($e, $perm)) $sem();
    return $e;
};

try {
    if (!VisualizadorAssinatura::disponivel($tenant)) $json(['ok' => true, 'disponivel' => false]);
    if ($acao === 'usuarios') {
        if (!$perm['solicitar']) $sem();
        $json(['ok' => true, 'usuarios' => array_values($svc->usuarios())]);
    }
    if ($acao === 'painel') {
        $filtro = strtoupper((string)($_GET['filtro'] ?? 'A_ASSINAR'));
        $ok = static function (string $tipo, int $valor) use ($tenant): bool {
            if (empty(GedPermissaoTipo::obter($tipo)['pode_visualizar'])) return false;
            try { return GedPermissaoTipo::registroPermitido($tenant, $tipo, $valor); } catch (Throwable) { return false; }
        };
        // contexto do documento (cadastro da empresa; lei: os requisitos legais da empresa em que está) — 06/12/2026
        $contexto = static function (array $itens) use ($tenant): array { if (!is_file(dirname(__DIR__, 2) . '/classes/DocumentoContexto.php')) return $itens; require_once dirname(__DIR__, 2) . '/classes/DocumentoContexto.php'; return DocumentoContexto::anexar($tenant, $itens); };
        $json(['ok' => true, 'permissoes' => $perm, 'envelopes' => $contexto($svc->painel($filtro, $perm, $ok))]);
    }
    if ($acao === 'estado') {
        $tipo = strtolower((string)($_GET['tipo'] ?? '')); $valor = (int)($_GET['valor'] ?? 0); $arquivo = (string)($_GET['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo)) $json(['ok' => false], 400);
        $lista = []; $minha = null;
        foreach ($svc->doArquivo($tipo, $valor, $arquivo) as $e) {
            $e = $svc->politica($svc->sincronizar($e));
            $sigs = $svc->signatarios((int)$e['codenvelope']);
            if (!$svc->podeVer($e, $perm, $sigs)) continue;
            $p = $svc->publico($e, $sigs, $perm);
            $vez = null;
            foreach ($sigs as $s) if ((int)$s['codusuario'] === $usuario && $s['situacao'] === 'PENDENTE' && $e['situacao'] === 'EM_ANDAMENTO') $vez = $s;
            if ($vez && $minha === null) $minha = ['codenvelope' => (int)$e['codenvelope'], 'codigo' => (string)$e['codigo'], 'papel' => (string)$vez['papel'], 'ordem' => (int)$vez['ordem'],
                'nome_criado_por' => (string)$e['nome_criado_por'], 'criado_em' => (string)$e['criado_em'], 'prazo' => (string)($e['prazo'] ?? ''),
                'mensagem' => (string)($e['mensagem'] ?? ''), 'exige_leitura' => (int)$e['exige_leitura'] === 1, 'emissao_sha256' => (string)$e['emissao_sha256'], 'total' => (int)$e['total_signatarios']];
            $lista[] = $p;
        }
        // migração 447: documento CONFIDENCIAL ou RESTRITO — leitura até o fim obrigatória
        $classe = 'INTERNA';
        if (is_file(dirname(__DIR__, 2) . '/classes/DocumentoPolitica.php')) { require_once dirname(__DIR__, 2) . '/classes/DocumentoPolitica.php'; $classe = DocumentoPolitica::classificacao($tenant, $tipo, $valor); }
        $json(['ok' => true, 'disponivel' => true, 'permissoes' => $perm, 'classificacao' => $classe, 'exige_leitura_fixa' => in_array($classe, ['CONFIDENCIAL', 'RESTRITA'], true),
            'exige_leitura_padrao' => in_array($classe, ['CONFIDENCIAL', 'RESTRITA'], true) || VisualizadorAssinatura::exigeLeituraPadrao($tenant),
            'congelado' => VisualizadorAssinatura::congelado($tenant, $tipo, $valor, $arquivo), 'envelopes' => $lista, 'minha' => $minha]);
    }
    if ($acao === 'envelope') {
        $e = $carregar((int)($_GET['cod'] ?? 0));
        $sigs = $svc->signatarios((int)$e['codenvelope']);
        $json(['ok' => true, 'envelope' => $svc->publico($e, $sigs, $perm), 'eventos' => $svc->eventos((int)$e['codenvelope']), 'integridade' => $svc->integridade($e, $sigs)]);
    }
    if ($acao === 'baixar') {
        $e = $carregar((int)($_GET['cod'] ?? 0));
        $qual = (string)($_GET['qual'] ?? 'assinado') === 'emissao' ? 'emissao' : 'assinado';
        $sigs = $svc->signatarios((int)$e['codenvelope']);
        $participa = (int)$e['criado_por'] === $usuario || (bool)array_filter($sigs, static fn($s) => (int)$s['codusuario'] === $usuario);
        if (!$participa && empty(GedPermissaoTipo::obter((string)$e['tipo'])['pode_baixar_arquivos'])) $sem();
        $arq = $svc->arquivo((string)($qual === 'emissao' ? $e['emissao_arquivo'] : $e['final_arquivo']));
        if ($arq === null) $json(['ok' => false, 'message' => $t('sem_pdf', 'O PDF ainda não está pronto.', 'The PDF is not ready yet.', 'El PDF aún no está listo.')], 404);
        $svc->evento((int)$e['codenvelope'], $qual === 'emissao' ? 'BAIXOU_EMISSAO' : 'BAIXOU_ASSINADO', [], $ip);
        $auditar($qual === 'emissao' ? 'ASSINATURA_BAIXAR_EMISSAO' : 'ASSINATURA_BAIXAR', $e);
        $nomeArq = pathinfo((string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$e['arquivo']), PATHINFO_FILENAME) . ($qual === 'emissao' ? ' - emissão ' : ' - assinado ') . $e['codigo'] . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Length: ' . (string)filesize($arq));
        header("Content-Disposition: attachment; filename=\"" . str_replace('"', '', (string)iconv('UTF-8', 'ASCII//TRANSLIT', $nomeArq)) . "\"; filename*=UTF-8''" . rawurlencode($nomeArq));
        header('X-Content-Type-Options: nosniff');
        readfile($arq);
        exit;
    }
    if ($acao === 'criar') {
        if (!$perm['solicitar']) $sem();
        $tipo = strtolower((string)($corpo['tipo'] ?? '')); $valor = (int)($corpo['valor'] ?? 0); $arquivo = (string)($corpo['arquivo'] ?? '');
        $registro($tipo, $valor);
        if (!$arquivoValido($arquivo)) $json(['ok' => false], 400);
        $caminho = VisualizadorLeitura::caminho($tenant, $env, $sessao, $tipo, $valor, $arquivo);
        if ($caminho === null) $json(['ok' => false, 'message' => $t('arquivo', 'Arquivo não encontrado.', 'File not found.', 'Archivo no encontrado.')], 404);
        foreach ($svc->doArquivo($tipo, $valor, $arquivo) as $x) if (in_array($x['situacao'], ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO'], true))
            $json(['ok' => false, 'message' => $t('ja_existe', 'Este arquivo já tem um pedido de assinatura em andamento. Conclua ou cancele o atual antes de criar outro.', 'This file already has a signature request in progress. Finish or cancel it before creating another.', 'Este archivo ya tiene un pedido de firma en curso. Concluya o cancele el actual antes de crear otro.')], 409);
        $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        $raiz = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/principal/api/x.php'), 3)), '/');
        $rotulos = [];
        foreach (['USUARIO' => 'Por', 'LOGIN' => 'Login', 'PERFIL' => 'Perfil', 'DATA' => 'Data', 'HORA' => 'Hora', 'EMPRESA' => 'Empresa', 'UNIDADE' => 'Unidade', 'DOCUMENTO' => 'Documento', 'PAGINA' => 'Página'] as $k => $v) $rotulos[$k] = $v;
        if (is_file(dirname(__DIR__, 2) . '/classes/DocumentoPolitica.php')) {   // migração 447: CONFIDENCIAL / RESTRITA exigem leitura até o fim
            require_once dirname(__DIR__, 2) . '/classes/DocumentoPolitica.php';
            if (DocumentoPolitica::sigilosa(DocumentoPolitica::classificacao($tenant, $tipo, $valor))) $corpo['exige_leitura'] = 1;
        }
        try {
            $e = $svc->criar($tipo, $valor, $arquivo, $caminho, $corpo, ['ip' => $ip, 'base_url' => ($https ? 'https' : 'http') . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost') . $raiz, 'rotulos' => $rotulos]);
        } catch (InvalidArgumentException $x) {
            $msg = match ($x->getMessage()) {
                'papel' => $t('papel', 'Papel de assinatura inválido.', 'Invalid signing role.', 'Rol de firma inválido.'),
                'prazo' => $t('prazo', 'O prazo não pode ser uma data passada.', 'The due date cannot be in the past.', 'El plazo no puede ser una fecha pasada.'),
                'formato' => $t('formato', 'Este arquivo ainda não tem PDF para assinar (formato sem conversão ou conversão em andamento).', 'This file has no PDF to sign yet (format without conversion or conversion in progress).', 'Este archivo aún no tiene PDF para firmar (formato sin conversión o conversión en curso).'),
                default => $t('signatarios', 'Escolha de 1 a 30 pessoas, sem repetir.', 'Pick 1 to 30 people, without repeats.', 'Elija de 1 a 30 personas, sin repetir.'),
            };
            $json(['ok' => false, 'message' => $msg], 422);
        }
        $auditar('ASSINATURA_CRIAR', $e, ['signatarios' => count((array)($corpo['signatarios'] ?? [])), 'modo' => $e['modo']]);
        $json(['ok' => true, 'envelope' => $svc->publico($e, $svc->signatarios((int)$e['codenvelope']), $perm)]);
    }
    if ($acao === 'assinar' || $acao === 'recusar' || $acao === 'cancelar') {
        $e = $carregar((int)($corpo['cod'] ?? 0));
        if ($acao === 'cancelar') {
            session_write_close();
            if (!$svc->podeCancelar($e, $perm)) $sem();
            $motivo = trim((string)($corpo['motivo'] ?? ''));
            if ($motivo === '') $json(['ok' => false, 'message' => $t('motivo', 'Informe o motivo.', 'Enter the reason.', 'Informe el motivo.')], 422);
            $novo = $svc->cancelar($e, $motivo, $ip);
            $auditar('ASSINATURA_CANCELAR', $e, ['motivo' => $motivo]);
            $json(['ok' => true, 'envelope' => $svc->publico($novo, $svc->signatarios((int)$e['codenvelope']), $perm)]);
        }
        if ($acao === 'recusar') {
            session_write_close();
            $motivo = trim((string)($corpo['motivo'] ?? ''));
            if ($motivo === '') $json(['ok' => false, 'message' => $t('motivo', 'Informe o motivo.', 'Enter the reason.', 'Informe el motivo.')], 422);
            try { $novo = $svc->recusar($e, $motivo, $ip); }
            catch (InvalidArgumentException) { $json(['ok' => false, 'message' => $t('vez', 'Não há assinatura sua liberada neste pedido.', 'There is no signature of yours released in this request.', 'No hay firma suya liberada en este pedido.')], 409); }
            $auditar('ASSINATURA_RECUSAR', $e, ['motivo' => $motivo]);
            $json(['ok' => true, 'envelope' => $svc->publico($novo, $svc->signatarios((int)$e['codenvelope']), $perm)]);
        }
        // assinar: bloqueio por tentativas erradas (na sessão)
        $chave = (string)$e['codenvelope'];
        $tent = (array)($tentativas[$chave] ?? []);
        $tent = array_values(array_filter($tent, static fn($ts) => (int)$ts > time() - 900));
        if (count($tent) >= 5) { session_write_close(); $json(['ok' => false, 'message' => $t('bloqueado', 'Senha incorreta 5 vezes. Tente de novo em 15 minutos.', 'Wrong password 5 times. Try again in 15 minutes.', 'Contraseña incorrecta 5 veces. Intente de nuevo en 15 minutos.')], 429); }
        if ((int)$e['exige_leitura'] === 1 && empty($corpo['fim'])) { session_write_close(); $json(['ok' => false, 'message' => $t('fim', 'Percorra o documento até a última página antes de assinar.', 'Go through the document to the last page before signing.', 'Recorra el documento hasta la última página antes de firmar.')], 422); }
        try { $r = $svc->assinar($e, (string)($corpo['senha'] ?? ''), (int)($corpo['paginas'] ?? 0), ['ip' => $ip, 'navegador' => $navegador]); }
        catch (InvalidArgumentException $x) {
            if ($x->getMessage() === 'senha') {
                $tent[] = time(); $_SESSION['assinatura_tentativas'][$chave] = $tent; session_write_close();
                $auditar('ASSINATURA_SENHA_ERRADA', $e, ['tentativas' => count($tent)]);
                $svc->evento((int)$e['codenvelope'], 'SENHA_ERRADA', ['tentativas' => count($tent)], $ip);
                $json(['ok' => false, 'message' => $t('senha', 'Senha incorreta.', 'Wrong password.', 'Contraseña incorrecta.') . ' ' . sprintf($t('restam', 'Restam %d tentativa(s).', '%d attempt(s) left.', 'Quedan %d intento(s).'), max(0, 5 - count($tent)))], 422);
            }
            session_write_close();
            $json(['ok' => false, 'message' => $t('vez', 'Não há assinatura sua liberada neste pedido.', 'There is no signature of yours released in this request.', 'No hay firma suya liberada en este pedido.')], 409);
        }
        unset($_SESSION['assinatura_tentativas'][$chave]); session_write_close();
        $auditar('ASSINATURA_ASSINAR', $e, ['hash' => $r['hash'], 'paginas' => (int)($corpo['paginas'] ?? 0)]);
        $json(['ok' => true, 'hash' => $r['hash'], 'assinado_em' => $r['assinado_em'], 'envelope' => $svc->publico($r['envelope'], $svc->signatarios((int)$e['codenvelope']), $perm)]);
    }
    $json(['ok' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('visualizador_assinatura: ' . $e->getMessage());
    $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.') . (str_contains($e->getMessage(), "doesn't exist") ? ' (migração 444)' : '')], 500);
}
