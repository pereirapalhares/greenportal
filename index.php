<?php
declare(strict_types=1);

require_once __DIR__ . '/classes/GreenPortalDatabase.php';
require_once __DIR__ . '/classes/ApplicationIdentity.php';
require_once __DIR__ . '/classes/IdiomaService.php';

/*
 * Tela de login (04/12/2026): acesso à esquerda e, à direita, a vitrine com o mapa de integração dos módulos.
 * Todos os textos estão em PT/EN/ES no grupo LOGIN (Administração › Textos e idiomas); o ADMINISTRADOR altera em
 * Segurança › Login (principal/setup_login.php). Padrões do código: components/textos_login.php.
 * ?previa=1 (só ADMINISTRADOR com sessão aberta): mostra o rascunho ainda não publicado, dentro da tela de edição.
 */

// Idioma da tela de login: escolha na própria tela, última escolha neste navegador ou idioma do navegador.
$idiomaEscolhido = isset($_GET['idioma']) ? (string)$_GET['idioma'] : null;
$idioma = IdiomaService::idiomaPreferido($idiomaEscolhido);
$modoPrevia = (string)($_GET['previa'] ?? '');
if ($idiomaEscolhido !== null && $modoPrevia === '') IdiomaService::lembrarIdioma($idioma);
IdiomaService::usarIdioma($idioma);

$catalogo = require __DIR__ . '/components/textos_login.php';

/*
 * Prévia para o ADMINISTRADOR (Segurança › Login), sempre com a sessão aberta:
 *   previa=tela      → os textos que estão na tela de edição agora (POST textos + csrf), salvos ou não: é exatamente como vai ficar;
 *   previa=1         → o rascunho salvo;
 *   previa=publicado → o que está publicado (o mesmo que todos veem).
 */
$previa = false;
$sobrepor = [];
if (in_array($modoPrevia, ['1', 'tela', 'publicado'], true)) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $previa = !empty($_SESSION['autenticado']) && strtoupper((string)($_SESSION['usuario']['codigo_perfil'] ?? '')) === 'ADMINISTRADOR';
    if ($previa && $modoPrevia === 'tela') {
        $csrf = (string)($_SESSION['setup_login_csrf'] ?? '');
        $recebidos = ($csrf !== '' && hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) ? json_decode((string)($_POST['textos'] ?? ''), true) : null;
        if (is_array($recebidos)) {
            foreach ($recebidos as $chave => $porIdioma) {
                if (!isset($catalogo[$chave]) || !is_array($porIdioma)) continue;
                foreach (IdiomaService::IDIOMAS as $lg) {
                    $v = trim((string)preg_replace('/\s+/u', ' ', (string)($porIdioma[$lg] ?? '')));
                    $sobrepor[$chave][$lg] = mb_substr($v, 0, 1000);
                }
            }
        } else {
            $modoPrevia = '1';
        }
    }
    if ($previa && $modoPrevia === '1') IdiomaService::forcarRascunho();
    session_write_close();
}

// Mesma ordem de IdiomaService::t(): texto no idioma → padrão no idioma → texto em PT → padrão em PT.
$T = static function (string $chave) use ($catalogo, $sobrepor, $idioma): string {
    if (isset($sobrepor[$chave])) {
        foreach ([$sobrepor[$chave][$idioma] ?? '', $catalogo[$chave][$idioma] ?? '', $sobrepor[$chave]['pt'] ?? '', $catalogo[$chave]['pt'] ?? ''] as $v) if (trim((string)$v) !== '') return trim((string)$v);
        return '';
    }
    return trim(IdiomaService::t($chave, $catalogo[$chave] ?? ''));
};
$H = static fn(string $chave): string => htmlspecialchars($T($chave), ENT_QUOTES, 'UTF-8');
$tem = static fn(string $chave): bool => !in_array($T($chave), ['', '-'], true);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$empresasAtivas = [];
// Migração 343: link "Abrir no portal" do e-mail de alerta (principal/abrir_alerta.php): empresa já escolhida e, depois do login, a tela do alerta
$empresaLink = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)($_GET['empresa'] ?? '')) ?? '';
$abrirAlerta = max(0, (int)($_GET['abrir_alerta'] ?? 0));
// 08/12/2026: QR da cópia controlada lido sem estar logado (ex.: no celular) → depois do login volta para a verificação da cópia
$verificarCopia = strtoupper(trim((string)($_GET['copia'] ?? '')));
if (!preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $verificarCopia)) $verificarCopia = '';
try {
    $env = GreenPortalDatabase::env();
    $pdo = GreenPortalDatabase::connect($env, $env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp', 'GUNIVERSAL');
    $empresasAtivas = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', ['tabela' => 'vw_empresas_login_migradas', 'filtros' => json_encode([], JSON_UNESCAPED_UNICODE)]);
    usort($empresasAtivas, static fn(array $a, array $b): int => strcasecmp((string)($a['nome'] ?? ''), (string)($b['nome'] ?? '')));
} catch (Throwable $exception) {
    error_log('Green Portal company list error: ' . $exception->getMessage());
}

$marca = $T('login.marca') ?: ApplicationIdentity::NAME;
$demoLink = $T('login.demo_link');
$demoOk = $tem('login.demo_texto') && preg_match('~^(https?://|mailto:)\S+$~i', $demoLink) === 1;
$legenda = (string)preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', $H('login.mapa_legenda'));
$itens = static fn(string $texto): array => array_values(array_filter(array_map('trim', explode('·', $texto)), static fn(string $v): bool => $v !== ''));

// Mapa: módulo => [classe da posição, lado do balão]
$nos = [
    'laia' => ['gl-tip-baixo gl-tip-esq', false], 'licencas' => ['gl-tip-baixo gl-tip-meio', false], 'lpro' => ['gl-tip-baixo gl-tip-dir', false],
    'monitoramento' => ['gl-tip-baixo gl-tip-esq', false], 'treinamentos' => ['gl-tip-baixo gl-tip-dir', false],
    'infraestrutura' => ['gl-tip-baixo gl-tip-esq', false], 'documentos' => ['gl-tip-baixo gl-tip-meio', false], 'fornecedores' => ['gl-tip-baixo gl-tip-dir', false],
    'auditorias' => ['gl-tip-cima gl-tip-esq', false], 'nc' => ['gl-tip-cima gl-tip-meio', false], 'esg' => ['gl-tip-cima gl-tip-meio', true],
    'gde' => ['gl-tip-cima gl-tip-meio', true],
];
$tagIa = static function (string $m) use ($H, $tem, $catalogo): string {
    if (!$tem('login.ia_tag') || !isset($catalogo["login.mod_{$m}_ia"]) || !$tem("login.mod_{$m}_ia")) return '';
    return '<span class="gl-ia-tag" tabindex="0" aria-describedby="gl-ia-tip-' . $m . '"><span aria-hidden="true">' . $H('login.ia_tag') . '</span>'
        . '<span class="gl-ia-tip" id="gl-ia-tip-' . $m . '" role="tooltip"><b>' . $H('login.ia_tag_dica') . '</b>' . $H("login.mod_{$m}_ia") . '</span></span>';
};
$no = static function (string $m, string $classes, string $tip) use ($H, $tagIa): string {
    return '<div class="gl-no ' . $classes . '" tabindex="0" aria-describedby="gl-tip-' . $m . '">' . $tagIa($m)
        . '<span class="gl-no-nome">' . $H("login.mod_{$m}_nome") . '</span>'
        . '<span class="gl-no-resumo">' . $H("login.mod_{$m}_resumo") . '</span>'
        . '<span class="gl-tip ' . $tip . '" id="gl-tip-' . $m . '" role="tooltip"><b>' . $H("login.mod_{$m}_nome") . '</b>' . $H("login.mod_{$m}_detalhe") . '</span></div>';
};
$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="<?php echo $idioma === 'pt' ? 'pt-BR' : $idioma; ?>">
<head>
    <meta charset="utf-8">
    <?php if (!$previa): ?><script>/* 19/11/2026: login aberto dentro de um iframe/popup (sessão expirada) vai para a janela principal */ if (window.top !== window.self) { try { window.top.location.replace(window.location.href); } catch (e) {} }</script><?php endif; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?php echo $H('login.manchete'); ?>">
    <meta name="application-name" content="<?php echo $e(ApplicationIdentity::LABEL); ?>">
    <title><?php echo $e(ApplicationIdentity::title($T('login.titulo_pagina'))); ?></title>
    <link rel="icon" type="image/x-icon" href="imagens/GreenIco.ico">
    <link href="assets/css/login-vitrine.css?v=6" rel="stylesheet">
    <link href="assets/css/login-kinea.css?v=1" rel="stylesheet">
</head>
<body class="gl-body"<?php echo $previa ? ' data-previa="' . $e($modoPrevia) . '"' : ''; ?>>
<?php if ($previa): ?><div class="gl-previa" role="status"><?php echo $e(IdiomaService::t('login.previa_' . ($modoPrevia === 'tela' ? 'tela' : ($modoPrevia === 'publicado' ? 'publicado' : 'aviso')), [
    'tela' => ['pt' => 'Prévia: como a tela de login vai ficar com os textos da tela de edição (salvos ou não). Só você vê.', 'en' => 'Preview: how the sign-in screen will look with the texts in the editing screen (saved or not). Only you see it.', 'es' => 'Vista previa: cómo quedará la pantalla de acceso con los textos de la pantalla de edición (guardados o no). Solo usted la ve.'],
    'publicado' => ['pt' => 'Prévia: o que está publicado agora (o que todos veem).', 'en' => 'Preview: what is published now (what everyone sees).', 'es' => 'Vista previa: lo que está publicado ahora (lo que todos ven).'],
    'aviso' => ['pt' => 'Prévia com o rascunho salvo dos textos (só você vê). Publique em Segurança › Login para valer para todos.', 'en' => 'Preview with the saved draft texts (only you see it). Publish in Security › Login to apply to everyone.', 'es' => 'Vista previa con el borrador guardado de los textos (solo usted lo ve). Publique en Seguridad › Login para que valga para todos.'],
][$modoPrevia === 'tela' ? 'tela' : ($modoPrevia === 'publicado' ? 'publicado' : 'aviso')])); ?></div><?php endif; ?>
<main class="gl">
    <section class="gl-acesso" aria-labelledby="gl-titulo">
        <a class="gl-marca" href="./">
            <img src="imagens/greenlogo.jpeg?v=2" alt="">
            <span class="gl-marca-nome"><?php echo $e($marca); ?></span>
            <span class="gl-versao">v<?php echo $e(ApplicationIdentity::VERSION); ?></span>
        </a>
        <div class="gl-empresa-logo" id="loginEmpresaLogo" hidden><img alt=""></div>

        <div class="gl-titulo">
            <h1 id="gl-titulo"><?php echo $H('login.boas_vindas'); ?></h1>
            <?php if ($tem('login.chamada')): ?><p><?php echo $H('login.chamada'); ?></p><?php endif; ?>
        </div>

        <?php if (isset($_GET['erro'])): ?>
            <?php $loginError = preg_replace('/[^a-z0-9_]/i', '', (string)($_GET['erro'] ?? '')); $chaveErro = $loginError === 'sessao_expirada' ? 'login.erro_sessao' : (array_key_exists('login.erro_' . $loginError, $catalogo) ? 'login.erro_' . $loginError : 'login.erro'); ?>
            <div class="gl-alerta gl-alerta-erro" role="alert"><?php echo $H($chaveErro); ?></div>
        <?php endif; ?>
        <?php if ($abrirAlerta > 0): ?><div class="gl-alerta gl-alerta-info" role="status"><?php echo $H(isset($_GET['outra_empresa']) ? 'login.alerta_outra_empresa' : 'login.alerta_entrar'); ?></div><?php endif; ?>

        <form class="gl-form" action="credenciais/logar.php" method="post">
            <?php if ($abrirAlerta > 0): ?><input type="hidden" name="abrir_alerta" value="<?php echo $abrirAlerta; ?>"><?php endif; ?>
            <?php if ($verificarCopia !== ''): ?><input type="hidden" name="verificar_copia" value="<?php echo htmlspecialchars($verificarCopia, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
            <div class="gl-campo">
                <label for="empresa"><?php echo $H('login.label_empresa'); ?></label>
                <select class="gl-select" id="empresa" name="empresa" autocomplete="organization" required<?php echo $empresaLink !== '' ? ' data-empresa-link' : ''; ?>>
                    <option value="" disabled <?php echo empty($empresasAtivas) ? 'selected' : ''; ?>><?php echo $H('login.selecione_empresa'); ?></option>
                    <?php foreach ($empresasAtivas as $empresa): ?>
                        <option value="<?php echo $e((string)$empresa['codigo']); ?>" <?php echo ($empresaLink !== '' ? strcasecmp((string)$empresa['codigo'], $empresaLink) === 0 : $empresa['codigo'] === 'MODELO') ? 'selected' : ''; ?>><?php echo $e((string)$empresa['nome']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="gl-campo">
                <label for="userid"><?php echo $H('login.label_usuario'); ?></label>
                <input class="gl-input" type="text" id="userid" name="userid" placeholder="<?php echo $H('login.placeholder_usuario'); ?>" autocomplete="username" required>
            </div>
            <div class="gl-campo">
                <label for="senha"><?php echo $H('login.label_senha'); ?></label>
                <div class="gl-senha">
                    <input type="password" id="senha" name="senha" placeholder="<?php echo $H('login.placeholder_senha'); ?>" autocomplete="current-password" required>
                    <button type="button" data-gl-senha aria-pressed="false" aria-label="<?php echo $H('login.mostrar_senha'); ?>" data-texto-mostrar="<?php echo $H('login.mostrar'); ?>" data-texto-ocultar="<?php echo $H('login.ocultar'); ?>" data-dica-mostrar="<?php echo $H('login.mostrar_senha'); ?>" data-dica-ocultar="<?php echo $H('login.ocultar_senha'); ?>"><?php echo $H('login.mostrar'); ?></button>
                </div>
            </div>
            <div class="gl-campo">
                <label for="idioma"><?php echo $H('login.label_idioma'); ?></label>
                <select class="gl-select" id="idioma" name="idioma" aria-describedby="gl-idioma-dica">
                    <?php foreach (IdiomaService::NOMES as $codigoIdioma => $nomeIdioma): ?>
                        <option value="<?php echo $codigoIdioma; ?>"<?php echo $codigoIdioma === $idioma ? ' selected' : ''; ?>><?php echo strtoupper($codigoIdioma); ?> – <?php echo $e($nomeIdioma); ?></option>
                    <?php endforeach; ?>
                </select>
                <span id="gl-idioma-dica" hidden><?php echo $H('login.dica_idioma'); ?></span>
            </div>
            <div class="gl-opcoes">
                <label class="gl-lembrar" for="lembrar"><input type="checkbox" id="lembrar" name="lembrar" value="1"> <?php echo $H('login.lembrar'); ?></label>
                <a href="#"><?php echo $H('login.esqueci'); ?></a>
            </div>
            <button class="gl-entrar" type="submit"><?php echo $H('login.botao_entrar'); ?></button>
        </form>

        <div class="gl-conhecer">
            <?php if ($tem('login.conhecer_pergunta')): ?><p><?php echo $H('login.conhecer_pergunta'); ?></p><?php endif; ?>
            <div class="gl-conhecer-botoes">
                <a class="gl-botao-sec gl-botao-borda" href="#modulos"><?php echo $H('login.conhecer_modulos'); ?></a>
                <?php if ($demoOk): ?><a class="gl-botao-sec gl-botao-claro" href="<?php echo $e($demoLink); ?>" target="_blank" rel="noopener"><?php echo $H('login.demo_texto'); ?></a><?php endif; ?>
            </div>
        </div>
        <p class="gl-rodape">© <?php echo date('Y'); ?> <?php echo $e($marca); ?> · <?php echo $H('login.direitos'); ?></p>
    </section>

    <section class="gl-vitrine" id="modulos" aria-label="<?php echo $H('login.mapa_titulo'); ?>">
        <?php if ($tem('login.novo_texto')): ?><div class="gl-novo"><?php if ($tem('login.novo_selo')): ?><span class="gl-novo-selo"><?php echo $H('login.novo_selo'); ?></span><?php endif; ?><span class="gl-novo-texto"><?php echo $H('login.novo_texto'); ?></span></div><?php endif; ?>
        <div class="gl-manchete">
            <h2><?php echo $H('login.manchete'); ?></h2>
            <?php if ($tem('login.manchete_sub')): ?><p><?php echo $H('login.manchete_sub'); ?></p><?php endif; ?>
        </div>
        <?php if ($tem('login.mapa_dica')): ?><p class="gl-mapa-dica"><?php echo $H('login.mapa_dica'); ?></p><?php endif; ?>

        <div class="gl-mapa">
            <div class="gl-palco">
                <svg class="gl-linhas" viewBox="0 0 868 560" aria-hidden="true" focusable="false">
                    <defs><marker id="gl-ponta" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" orient="auto"><path d="M0 0 L8 4 L0 8 Z" fill="#a9ddf2"></path></marker></defs>
                    <g fill="none" stroke="#39bae5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M434 96 V176"></path><path d="M434 264 V344"></path><path d="M176 220 H316"></path><path d="M552 220 H692"></path>
                        <path d="M176 68 H250 V205 H316"></path><path d="M176 372 H250 V235 H316"></path>
                        <path d="M692 68 H618 V205 H552"></path><path d="M692 372 H618 V235 H552"></path>
                    </g>
                    <g fill="none" stroke="#a9ddf2" stroke-width="2" stroke-dasharray="6 6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M176 498 H343" marker-end="url(#gl-ponta)"></path>
                        <path d="M780 400 V436 H463 V467" marker-end="url(#gl-ponta)"></path>
                    </g>
                </svg>
                <div class="gl-seta gl-seta-1" aria-hidden="true"><?php echo $H('login.seta_auditoria_nc'); ?></div>
                <div class="gl-seta gl-seta-2" aria-hidden="true"><?php echo $H('login.seta_fornecedor_nc'); ?></div>
                <?php echo $no('requisito', 'gl-no-centro', ''); ?>
                <?php foreach ($nos as $m => [$tip, $claro]) echo $no($m, 'gl-n-' . $m . ($claro ? ' gl-no-claro' : ''), $tip); ?>
                <div class="gl-servicos"><b><?php echo $H('login.servicos_titulo'); ?></b><span><?php echo $H('login.servicos_texto'); ?></span></div>
            </div>
        </div>

        <?php if ($tem('login.mapa_legenda')): ?><p class="gl-legenda"><?php echo $legenda; ?></p><?php endif; ?>

        <?php $agentes = array_filter(['requisitos', 'mudanca', 'documentos', 'fornecedores', 'risco', 'nc', 'plano', 'assistente'], static fn(string $a): bool => $tem("login.ag_{$a}_nome")); ?>
        <?php if ($agentes): ?>
        <section class="gl-ia" aria-labelledby="gl-ia-titulo">
            <div class="gl-ia-topo">
                <span class="gl-ia-selo"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" fill="currentColor"></path></svg><?php echo $H('login.ia_selo'); ?></span>
                <h3 id="gl-ia-titulo"><?php echo $H('login.ia_titulo'); ?></h3>
            </div>
            <?php if ($tem('login.ia_sub')): ?><p class="gl-ia-sub"><?php echo $H('login.ia_sub'); ?></p><?php endif; ?>
            <ul class="gl-agentes">
                <?php foreach ($agentes as $a): ?>
                <li class="gl-agente">
                    <span class="gl-agente-icone" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><rect x="5" y="8" width="14" height="11" rx="3"></rect><path d="M12 4v4M9 13h.01M15 13h.01M9.5 16.5h5M3 13v2M21 13v2"></path></svg></span>
                    <div>
                        <b class="gl-agente-nome"><?php echo $H("login.ag_{$a}_nome"); ?></b>
                        <?php if ($tem("login.ag_{$a}_onde")): ?><span class="gl-agente-onde"><?php echo $H("login.ag_{$a}_onde"); ?></span><?php endif; ?>
                        <span class="gl-agente-texto"><?php echo $H("login.ag_{$a}_texto"); ?></span>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($tem('login.ia_governanca')): ?><p class="gl-ia-gov"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"></path><path d="M9 12l2 2 4-4"></path></svg><?php echo $H('login.ia_governanca'); ?></p><?php endif; ?>
        </section>
        <?php endif; ?>

        <?php $numeros = array_filter([1, 2, 3, 4], static fn(int $i): bool => $tem("login.num_{$i}_valor")); ?>
        <?php if ($numeros): ?><div class="gl-numeros"><?php foreach ($numeros as $i): ?><div class="gl-numero"><div class="gl-numero-valor"><?php echo $H("login.num_{$i}_valor"); ?></div><div class="gl-numero-texto"><?php echo $H("login.num_{$i}_texto"); ?></div></div><?php endforeach; ?></div><?php endif; ?>

        <?php $selos = $tem('login.selos') ? $itens($T('login.selos')) : []; ?>
        <?php if ($selos): ?><div class="gl-selos"><span class="gl-selos-titulo"><?php echo $H('login.selos_titulo'); ?></span><?php foreach ($selos as $selo): ?><span><?php echo $e($selo); ?></span><?php endforeach; ?></div><?php endif; ?>
    </section>
</main>
<script src="assets/js/login-vitrine.js?v=3"></script>
</body>
</html>
