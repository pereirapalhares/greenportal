<?php
declare(strict_types=1);

/*
 * Transação: Segurança › Login (SETUP_LOGIN) — 04/12/2026: todos os textos da tela de login em PT/EN/ES.
 * Só o perfil ADMINISTRADOR. Os textos ficam no grupo LOGIN de Administração › Textos e idiomas (guniversal_dbp) e valem
 * para todas as empresas: "Salvar rascunho" grava sem mudar o login; "Prévia" mostra o rascunho só para quem edita;
 * "Publicar" leva o rascunho para a tela de login de todos. Padrões do código: components/textos_login.php.
 * Gravação pelas procedures sp_idioma_* (IdiomaAdminService); leitura pela view vw_idioma_textos_admin.
 */

require_once dirname(__DIR__) . '/classes/AdministracaoTextos.php';
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/AuditService.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/IdiomaAdminService.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }

const SETUP_LOGIN_TRANSACAO = 'SETUP_LOGIN';
$idioma = IdiomaService::idioma();
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$tx = [
    'titulo' => $L('Textos da tela de login', 'Sign-in screen texts', 'Textos de la pantalla de acceso'),
    'subtitulo' => $L('Tudo o que aparece no login, em português, inglês e espanhol. Vale para todas as empresas depois de publicado.', 'Everything shown on the sign-in screen, in Portuguese, English and Spanish. Applies to all companies once published.', 'Todo lo que aparece en el acceso, en portugués, inglés y español. Vale para todas las empresas después de publicado.'),
    'negado' => $L('Somente o perfil ADMINISTRADOR altera os textos do login.', 'Only the ADMINISTRADOR profile can change the sign-in texts.', 'Solo el perfil ADMINISTRADOR cambia los textos del acceso.'),
    'salvar' => $L('Salvar rascunho', 'Save draft', 'Guardar borrador'),
    'publicar' => $L('Publicar', 'Publish', 'Publicar'),
    'previa' => $L('Prévia', 'Preview', 'Vista previa'),
    'descartar' => $L('Descartar rascunho', 'Discard draft', 'Descartar borrador'),
    'ajuda' => $L('Ajuda', 'Help', 'Ayuda'),
    'buscar' => $L('Buscar texto ou local…', 'Search text or place…', 'Buscar texto o lugar…'),
    'so_alterados' => $L('Só não publicados', 'Unpublished only', 'Solo no publicados'),
    'padrao' => $L('Padrão', 'Default', 'Predeterminado'),
    'padrao_dica' => $L('Volta os três idiomas para o texto original (salve para gravar)', 'Restores the three languages to the original text (save to keep)', 'Vuelve los tres idiomas al texto original (guarde para grabar)'),
    'outros' => $L('Outros textos', 'Other texts', 'Otros textos'),
    'nao_publicado' => $L('não publicado', 'unpublished', 'no publicado'),
    'nao_salvo' => $L('não salvo', 'unsaved', 'sin guardar'),
    'st_ok' => $L('Tudo publicado', 'Everything published', 'Todo publicado'),
    'st_pendentes' => $L('{n} texto(s) salvos, falta publicar', '{n} saved text(s) waiting to be published', '{n} texto(s) guardados, falta publicar'),
    'st_sujos' => $L('{n} alteração(ões) não salvas', '{n} unsaved change(s)', '{n} cambio(s) sin guardar'),
    'salvo' => $L('Rascunho salvo. Veja na Prévia e clique em Publicar para valer no login.', 'Draft saved. Check it in Preview and click Publish to apply it to the sign-in screen.', 'Borrador guardado. Véalo en la Vista previa y haga clic en Publicar para que valga en el acceso.'),
    'publicado' => $L('Publicado: a tela de login já mostra os textos novos.', 'Published: the sign-in screen already shows the new texts.', 'Publicado: la pantalla de acceso ya muestra los textos nuevos.'),
    'descartado' => $L('Rascunho descartado: voltaram os textos publicados.', 'Draft discarded: the published texts are back.', 'Borrador descartado: volvieron los textos publicados.'),
    'nada' => $L('Nenhuma alteração para salvar.', 'No changes to save.', 'Ningún cambio para guardar.'),
    'nada_publicar' => $L('Nada para publicar: salve o rascunho antes.', 'Nothing to publish: save the draft first.', 'Nada para publicar: guarde el borrador antes.'),
    'pt_obrigatorio' => $L('O texto em português é obrigatório (use - para esconder o item).', 'The Portuguese text is required (use - to hide the item).', 'El texto en portugués es obligatorio (use - para ocultar el ítem).'),
    'salve_antes' => $L('Há alterações não salvas: salve o rascunho antes de publicar.', 'There are unsaved changes: save the draft before publishing.', 'Hay cambios sin guardar: guarde el borrador antes de publicar.'),
    'previa_sujo' => $L('A prévia mostra o rascunho salvo: as alterações não salvas não aparecem.', 'The preview shows the saved draft: unsaved changes do not appear.', 'La vista previa muestra el borrador guardado: los cambios sin guardar no aparecen.'),
    'outros_pendentes' => $L('Há {n} texto(s) de outras telas salvos em Administração › Textos e idiomas e ainda não publicados. Publicar agora publica esses textos também.', 'There are {n} text(s) from other screens saved in Administration › Texts and languages and not yet published. Publishing now publishes them too.', 'Hay {n} texto(s) de otras pantallas guardados en Administración › Textos e idiomas y aún no publicados. Publicar ahora también los publica.'),
    'publicar_tudo' => $L('Publicar tudo', 'Publish all', 'Publicar todo'),
    'cancelar' => $L('Cancelar', 'Cancel', 'Cancelar'),
    'descartar_confirma' => $L('Descartar o rascunho dos textos do login? Voltam os textos publicados.', 'Discard the sign-in text draft? The published texts come back.', '¿Descartar el borrador de los textos del acceso? Vuelven los textos publicados.'),
    'sim_descartar' => $L('Descartar', 'Discard', 'Descartar'),
    'erro' => $L('Não foi possível concluir. Tente de novo.', 'It could not be completed. Try again.', 'No fue posible concluir. Intente de nuevo.'),
    'previa_titulo' => $L('Prévia da tela de login', 'Sign-in screen preview', 'Vista previa de la pantalla de acceso'),
    'previa_tela' => $L('Como vai ficar', 'How it will look', 'Cómo quedará'),
    'previa_tela_dica' => $L('Os textos desta tela agora, salvos ou não', 'The texts on this screen now, saved or not', 'Los textos de esta pantalla ahora, guardados o no'),
    'previa_publicado' => $L('Publicado agora', 'Published now', 'Publicado ahora'),
    'previa_publicado_dica' => $L('O que todos veem hoje no login', 'What everyone sees on the sign-in screen today', 'Lo que todos ven hoy en el acceso'),
    'fechar' => $L('Fechar', 'Close', 'Cerrar'),
    'dica_traco' => $L('Dica: um traço (-) esconde o item na tela de login.', 'Tip: a dash (-) hides the item on the sign-in screen.', 'Consejo: un guion (-) oculta el ítem en la pantalla de acceso.'),
];
$t = static fn(string $k): string => $tx[$k][$idioma] ?? $tx[$k]['pt'];
$h = static fn(string $k): string => htmlspecialchars($t($k), ENT_QUOTES, 'UTF-8');

$ehAdmin = strtoupper((string)($_SESSION['usuario']['codigo_perfil'] ?? '')) === 'ADMINISTRADOR';
$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$json = static function (array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

try {
    $env = GreenPortalDatabase::env();
    $tenant = TenantContext::connect($env, $_SESSION);
    if (!UsuarioSessao::atualizar($tenant, $_SESSION)) { if ($ajax) $json(['ok' => false, 'message' => 'Sessão expirada.'], 401); header('Location: ../index.php?erro=sessao_expirada'); exit; }
    $ehAdmin = strtoupper((string)($_SESSION['usuario']['codigo_perfil'] ?? '')) === 'ADMINISTRADOR';
    if (!$ehAdmin) { if ($ajax) $json(['ok' => false, 'message' => $t('negado')], 403); http_response_code(403); exit($h('negado')); }
    $universal = GreenPortalDatabase::connect($env, $env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp', 'GUNIVERSAL');
} catch (Throwable $e) {
    error_log('setup_login: ' . $e->getMessage());
    if ($ajax) $json(['ok' => false, 'message' => $t('erro')], 503);
    http_response_code(503); exit($h('erro'));
}
$service = new IdiomaAdminService($universal);
$autor = ['nome' => (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['userid'] ?? ''), 'codusuario' => (int)($_SESSION['usuario']['codusuario'] ?? 0), 'banco' => (string)($_SESSION['tenant']['banco_dados'] ?? '')];

$catalogo = require dirname(__DIR__) . '/components/textos_login.php';
$secoes = require dirname(__DIR__) . '/components/textos_login_secoes.php';
$listadas = [];
foreach ($secoes as $s) foreach (array_keys($s['chaves']) as $c) $listadas[$c] = true;
$sobras = array_diff_key($catalogo, $listadas);
if ($sobras) $secoes['outros'] = ['titulo' => $tx['outros'], 'chaves' => array_map(static fn(string $c): array => ['pt' => $c, 'en' => $c, 'es' => $c], array_combine(array_keys($sobras), array_keys($sobras)))];

// Textos que ainda não estão no cadastro entram agora, com o padrão do código (nunca sobrescreve o que existe).
foreach ($catalogo as $chave => $padrao) IdiomaService::textos($chave, $padrao);
IdiomaService::gravarPendentes();

$ler = static function () use ($universal, $catalogo): array {
    $stmt = $universal->prepare('SELECT codtexto, chave, pt, en, es, pt_revisao, en_revisao, es_revisao, pendente FROM vw_idioma_textos_admin WHERE codgrupo = ?');
    $stmt->execute(['LOGIN']);
    $linhas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (!isset($catalogo[(string)$r['chave']])) continue;
        $linhas[(string)$r['chave']] = ['codtexto' => (int)$r['codtexto'], 'pendente' => (bool)$r['pendente'],
            'texto' => ['pt' => (string)($r['pt'] ?? ''), 'en' => (string)($r['en'] ?? ''), 'es' => (string)($r['es'] ?? '')],
            'revisao' => ['pt' => (int)($r['pt_revisao'] ?? 0), 'en' => (int)($r['en_revisao'] ?? 0), 'es' => (int)($r['es_revisao'] ?? 0)]];
    }
    return $linhas;
};
$outrosPendentes = static function () use ($universal): int {
    $stmt = $universal->prepare('SELECT COUNT(*) FROM vw_idioma_textos_admin WHERE pendente = 1 AND codgrupo <> ?');
    $stmt->execute(['LOGIN']);
    return (int)$stmt->fetchColumn();
};

if (empty($_SESSION['setup_login_csrf'])) $_SESSION['setup_login_csrf'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['setup_login_csrf'];

if ($ajax) {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) $json(['ok' => false, 'message' => 'Token de segurança inválido. Recarregue a tela.'], 419);
    $acao = (string)($_POST['acao'] ?? '');
    try {
        $linhas = $ler();
        if ($acao === 'salvar') {
            $recebidos = json_decode((string)($_POST['itens'] ?? ''), true);
            if (!is_array($recebidos)) $json(['ok' => false, 'message' => $t('erro')], 422);
            $itens = [];
            foreach ($recebidos as $chave => $porIdioma) {
                $linha = $linhas[(string)$chave] ?? null;
                if (!$linha || !is_array($porIdioma)) continue;
                foreach (IdiomaService::IDIOMAS as $lg) {
                    if (!array_key_exists($lg, $porIdioma)) continue;
                    $novo = IdiomaAdminService::normalizarTexto((string)$porIdioma[$lg]);
                    if ($lg === 'pt' && $novo === '') $json(['ok' => false, 'message' => $t('pt_obrigatorio'), 'chave' => $chave], 422);
                    if ($novo === $linha['texto'][$lg]) continue;
                    $itens[] = ['codtexto' => $linha['codtexto'], 'idioma' => $lg, 'texto' => $novo, 'revisao' => $linha['revisao'][$lg]];
                }
            }
            if (!$itens) $json(['ok' => false, 'message' => $t('nada')], 422);
            $service->salvar($itens, $autor);
            AuditService::record($tenant, SETUP_LOGIN_TRANSACAO, 'SALVAR', 'SUCESSO', 'idioma_traducoes_rascunho', null, ['qtd' => count($itens)]);
            $json(['ok' => true, 'message' => $t('salvo'), 'linhas' => $ler()]);
        }
        if ($acao === 'publicar') {
            if (!array_filter($linhas, static fn(array $l): bool => $l['pendente'])) $json(['ok' => false, 'message' => $t('nada_publicar')], 422);
            $outros = $outrosPendentes();
            if ($outros > 0 && (string)($_POST['confirmar'] ?? '') !== '1') $json(['ok' => true, 'confirmar' => true, 'message' => str_replace('{n}', (string)$outros, $t('outros_pendentes'))]);
            $pub = $service->publicar('Segurança › Login: textos da tela de login', $autor);
            AuditService::record($tenant, SETUP_LOGIN_TRANSACAO, 'PUBLICAR', 'SUCESSO', 'idioma_publicacoes', (string)$pub['codpublicacao'], ['numero' => $pub['numero'], 'qtd' => $pub['qtd'], 'outras_telas' => $outros]);
            $json(['ok' => true, 'message' => $t('publicado'), 'linhas' => $ler()]);
        }
        if ($acao === 'descartar') {
            $cods = array_values(array_map(static fn(array $l): int => $l['codtexto'], array_filter($linhas, static fn(array $l): bool => $l['pendente'])));
            if ($cods) $service->descartar($cods, $autor);
            AuditService::record($tenant, SETUP_LOGIN_TRANSACAO, 'DESCARTAR', 'SUCESSO', 'idioma_traducoes_rascunho', null, ['qtd' => count($cods)]);
            $json(['ok' => true, 'message' => $t('descartado'), 'linhas' => $ler()]);
        }
        $json(['ok' => false, 'message' => $t('erro')], 400);
    } catch (Throwable $e) {
        error_log('setup_login ' . $acao . ': ' . $e->getMessage());
        [$status, $mensagem] = IdiomaAdminService::mensagemErro($e);
        $json(['ok' => false, 'message' => (string)$mensagem], (int)$status);
    }
}

$linhas = $ler();
$config = [
    'csrf' => $csrf, 'idioma' => $idioma, 'linhas' => $linhas,
    'padroes' => $catalogo,
    'previaUrl' => '../index.php',
    'tx' => array_map(static fn(array $v): string => $v[$idioma] ?? $v['pt'], $tx),
];
$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="<?php echo $idioma === 'pt' ? 'pt-BR' : $idioma; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $h('titulo'); ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<link rel="stylesheet" href="../assets/css/design-system.css?v=3">
<link rel="stylesheet" href="../assets/css/setup-login-textos.css?v=3">
</head>
<body>
<div class="sl">
    <header class="sl-top">
        <div class="sl-titulo"><span class="sl-titulo-icone" aria-hidden="true"><i class="bi bi-box-arrow-in-right"></i></span><div><h1><?php echo $h('titulo'); ?></h1><p><?php echo $h('subtitulo'); ?></p></div></div>
        <div class="sl-acoes">
            <button type="button" class="btn btn-sm btn-success" data-sl="salvar"><i class="bi bi-check2" aria-hidden="true"></i> <?php echo $h('salvar'); ?></button>
            <button type="button" class="btn btn-sm btn-primary" data-sl="publicar"><i class="bi bi-cloud-upload" aria-hidden="true"></i> <?php echo $h('publicar'); ?></button>
            <div class="btn-group btn-group-sm" role="group" aria-label="<?php echo $h('previa'); ?>">
                <button type="button" class="btn btn-outline-secondary" data-sl-previa="pt"><i class="bi bi-eye" aria-hidden="true"></i> <?php echo $h('previa'); ?> PT</button>
                <button type="button" class="btn btn-outline-secondary" data-sl-previa="en">EN</button>
                <button type="button" class="btn btn-outline-secondary" data-sl-previa="es">ES</button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger" data-sl="descartar"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> <?php echo $h('descartar'); ?></button>
            <button type="button" class="btn btn-sm btn-outline-info" data-open-transacao-ajuda data-help-transaction="setup_login" title="<?php echo $h('ajuda'); ?>" aria-label="<?php echo $h('ajuda'); ?>"><i class="bi bi-question-circle" aria-hidden="true"></i></button>
        </div>
    </header>
    <div class="sl-status">
        <span class="sl-pill" id="slStatus"></span>
        <input type="search" class="form-control form-control-sm sl-busca" id="slBusca" placeholder="<?php echo $h('buscar'); ?>" aria-label="<?php echo $h('buscar'); ?>">
        <label class="sl-filtro"><input type="checkbox" id="slSoPendentes"> <?php echo $h('so_alterados'); ?></label>
        <span class="sl-dica"><?php echo $h('dica_traco'); ?></span>
    </div>
    <div id="slMensagem" class="sl-msg" role="status" aria-live="polite" hidden></div>
    <div id="slConfirmar" class="sl-msg sl-msg-aviso" hidden><span></span> <button type="button" class="btn btn-sm btn-warning" data-sl-sim></button> <button type="button" class="btn btn-sm btn-outline-secondary" data-sl-nao><?php echo $h('cancelar'); ?></button></div>

    <main class="sl-corpo">
        <?php foreach ($secoes as $idSecao => $secao): ?>
        <details class="sl-secao" open data-secao="<?php echo $e((string)$idSecao); ?>">
            <summary><?php echo $e($secao['titulo'][$idioma] ?? $secao['titulo']['pt']); ?> <span class="sl-secao-qtd"></span></summary>
            <table class="sl-tabela">
                <thead><tr><th scope="col" class="sl-col-campo"></th><th scope="col">Português</th><th scope="col">English</th><th scope="col">Español</th><th scope="col" class="sl-col-acao"></th></tr></thead>
                <tbody>
                <?php foreach ($secao['chaves'] as $chave => $rotulo): if (!isset($catalogo[$chave])) continue; $longo = mb_strlen((string)$catalogo[$chave]['pt']) > 70; ?>
                    <tr data-chave="<?php echo $e($chave); ?>">
                        <th scope="row" class="sl-col-campo"><span class="sl-rotulo"><?php echo $e($rotulo[$idioma] ?? $rotulo['pt']); ?></span><code><?php echo $e($chave); ?></code><span class="sl-marca"></span></th>
                        <?php foreach (IdiomaService::IDIOMAS as $lg): ?>
                        <td><textarea class="form-control form-control-sm" rows="<?php echo $longo ? 3 : 1; ?>" data-lg="<?php echo $lg; ?>" lang="<?php echo $lg; ?>" aria-label="<?php echo $e(($rotulo[$idioma] ?? $rotulo['pt']) . ' — ' . IdiomaService::NOMES[$lg]); ?>" maxlength="1000"></textarea></td>
                        <?php endforeach; ?>
                        <td class="sl-col-acao"><button type="button" class="btn btn-sm btn-link" data-sl-padrao title="<?php echo $h('padrao_dica'); ?>"><?php echo $h('padrao'); ?></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </details>
        <?php endforeach; ?>
    </main>
</div>

<div class="modal fade" id="slPrevia" tabindex="-1" aria-labelledby="slPreviaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-lg-down sl-previa-dialogo"><div class="modal-content">
        <div class="modal-header sl-previa-cab">
            <h5 class="modal-title" id="slPreviaTitulo"><?php echo $h('previa_titulo'); ?></h5>
            <div class="btn-group btn-group-sm" role="group" aria-label="<?php echo $h('previa_titulo'); ?>">
                <button type="button" class="btn btn-outline-success" data-sl-modo="tela" title="<?php echo $h('previa_tela_dica'); ?>"><?php echo $h('previa_tela'); ?></button>
                <button type="button" class="btn btn-outline-success" data-sl-modo="publicado" title="<?php echo $h('previa_publicado_dica'); ?>"><?php echo $h('previa_publicado'); ?></button>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="<?php echo $e(IdiomaService::t('login.label_idioma', ['pt' => 'Idioma', 'en' => 'Language', 'es' => 'Idioma'])); ?>">
                <button type="button" class="btn btn-outline-secondary" data-sl-lg="pt">PT</button>
                <button type="button" class="btn btn-outline-secondary" data-sl-lg="en">EN</button>
                <button type="button" class="btn btn-outline-secondary" data-sl-lg="es">ES</button>
            </div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="<?php echo $h('fechar'); ?>"></button>
        </div>
        <div class="modal-body p-0"><iframe id="slPreviaFrame" name="slPreviaFrame" title="<?php echo $h('previa_titulo'); ?>" src="about:blank"></iframe></div>
        <form id="slPreviaForm" method="post" target="slPreviaFrame" hidden><input type="hidden" name="csrf" value="<?php echo $e($csrf); ?>"><input type="hidden" name="textos" value=""></form>
    </div></div>
</div>

<script>window.SETUP_LOGIN = <?php echo json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v=2"></script>
<script src="../assets/js/ajuda-transacao.js?v=1"></script>
<script src="../assets/js/setup-login-textos.js?v=3"></script>
</body>
</html>
