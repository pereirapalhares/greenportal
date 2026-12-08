<?php
declare(strict_types=1);

/*
 * Verificar cópia (migração 441 — visualizador único, entrega 4). Aberta pelo QR do rodapé da cópia controlada ou digitando o
 * código (ex.: K7Q2-9XPA). Exige estar logado na empresa que emitiu a cópia. Mostra quem emitiu, quando, o documento, e se o
 * arquivo de origem continua o mesmo no GED (mesmo conteúdo) e, no Controle de documentos, se a revisão ficou obsoleta.
 * Não entrega o arquivo: só a situação. Leitura pela view vw_doc_copias.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/GedStorageService.php';
require_once dirname(__DIR__) . '/classes/GedTipos.php';
require_once dirname(__DIR__) . '/classes/VisualizadorCopia.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('verificar_copia.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(?string $s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$idioma = IdiomaService::idioma();
$codigo = strtoupper(trim((string)($_GET['c'] ?? '')));
$codigo = preg_match('/^[A-Z0-9]{4}-?[A-Z0-9]{4}$/', $codigo) ? substr(str_replace('-', '', $codigo), 0, 4) . '-' . substr(str_replace('-', '', $codigo), 4) : '';
$logado = !empty($_SESSION['autenticado']) && !empty($_SESSION['tenant']['banco_dados']);
$sessao = $_SESSION;
session_write_close();

$copia = null; $origem = null; $erro = '';
if ($logado && $codigo !== '') {
    try {
        $pdo = TenantContext::connect(GreenPortalDatabase::env(), $sessao);
        $copia = VisualizadorCopia::buscar($pdo, $codigo);
        if ($copia) {
            // o arquivo de origem continua no GED com o mesmo conteúdo?
            $cfg = GedTipos::config((string)$copia['tipo']);
            $origem = 'REMOVIDO';
            if ($cfg) {
                $pasta = (int)$copia['valor'];
                if ($copia['tipo'] === 'licencas') {
                    $r = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => $cfg['table'], 'f' => json_encode([$cfg['field'] => (int)$copia['valor']])]);
                    $pasta = max(1, (int)($r[0]['CODLICENCA_BASE'] ?? 0) ?: (int)$copia['valor']);
                }
                $arq = (new GedStorageService($pdo, GreenPortalDatabase::env(), $sessao))->resolve($cfg['folder'], $pasta, (string)$copia['arquivo']);
                if ($arq !== null) {
                    // o código guarda o SHA-1 do arquivo do GED (cópias de PDF antigas: o do próprio PDF, que é o mesmo)
                    $igual = sha1_file($arq) === (string)$copia['hash_origem'];
                    if (!$igual && strtolower(pathinfo($arq, PATHINFO_EXTENSION)) !== 'pdf') { $pdf = VisualizadorCopia::pdfDe($arq); $igual = $pdf !== null && sha1_file($pdf) === (string)$copia['hash_origem']; }
                    $origem = $igual ? 'IGUAL' : 'ALTERADO';
                    if ($copia['tipo'] === 'controles' && is_file(dirname(__DIR__) . '/classes/ControleVersaoDistribuicao.php')) {
                        require_once dirname(__DIR__) . '/classes/ControleVersaoDistribuicao.php';
                        if (isset(ControleVersaoDistribuicao::obsoletos($pdo, (int)$copia['valor'])[(string)$copia['arquivo']])) $origem = 'OBSOLETO';
                    }
                }
            }
        }
    } catch (Throwable $e) { error_log('verificar_copia: ' . $e->getMessage()); $erro = $x('erro', 'Não foi possível verificar agora.', 'Could not verify right now.', 'No fue posible verificar ahora.'); }
}
$situacoes = [
    'IGUAL' => ['ok', 'bi-patch-check-fill', $x('igual', 'Cópia válida: o arquivo de origem continua o mesmo no sistema.', 'Valid copy: the source file is unchanged in the system.', 'Copia válida: el archivo de origen sigue igual en el sistema.')],
    'ALTERADO' => ['alerta', 'bi-exclamation-triangle-fill', $x('alterado', 'Atenção: o arquivo de origem mudou depois desta cópia. Consulte a versão atual no sistema.', 'Warning: the source file changed after this copy. Check the current version in the system.', 'Atención: el archivo de origen cambió después de esta copia. Consulte la versión actual en el sistema.')],
    'OBSOLETO' => ['alerta', 'bi-exclamation-triangle-fill', $x('obsoleto', 'Atenção: esta revisão do documento está obsoleta. Consulte a revisão vigente no sistema.', 'Warning: this document revision is obsolete. Check the current revision in the system.', 'Atención: esta revisión del documento está obsoleta. Consulte la revisión vigente en el sistema.')],
    'REMOVIDO' => ['erro', 'bi-x-octagon-fill', $x('removido', 'O arquivo de origem não está mais no sistema.', 'The source file is no longer in the system.', 'El archivo de origen ya no está en el sistema.')],
];
$acoes = ['BAIXAR' => $x('baixada', 'Baixada', 'Downloaded', 'Descargada'), 'IMPRIMIR' => $x('impressa', 'Impressa', 'Printed', 'Impresa')];
?><!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($x('titulo', 'Verificar cópia', 'Verify copy', 'Verificar copia')) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<style>
body { background: var(--gp-page, #f0f0e8); font-size: 15px; }
.vc { max-width: 620px; margin: 28px auto; padding: 0 14px; }
.vc-caixa { background: #fff; border: 1px solid var(--gp-border, #e1e1d8); border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
.vc h1 { font-size: 1.25rem; margin: 0 0 4px; } .vc p.sub { color: var(--gp-muted, #5f6878); margin: 0 0 14px; font-size: .9rem; }
.vc-sit { display: flex; gap: 10px; align-items: flex-start; border-radius: 10px; padding: 12px 14px; margin: 14px 0; font-weight: 600; }
.vc-sit i { font-size: 1.4rem; line-height: 1; } .vc-ok { background: #e7f5ec; color: #1b5e20; } .vc-alerta { background: #fff4e0; color: #8a5300; } .vc-erro { background: #fdecea; color: #b71c1c; }
.vc dl { display: grid; grid-template-columns: 150px 1fr; gap: 6px 12px; margin: 0; font-size: .92rem; } .vc dt { color: var(--gp-muted, #5f6878); font-weight: 500; } .vc dd { margin: 0; word-break: break-word; }
@media (max-width: 520px) { .vc dl { grid-template-columns: 1fr; } .vc dt { margin-top: 6px; } }
</style>
</head>
<body>
<main class="vc">
    <div class="vc-caixa">
        <h1><i class="bi bi-qr-code-scan" aria-hidden="true"></i> <?= $h($x('titulo', 'Verificar cópia', 'Verify copy', 'Verificar copia')) ?></h1>
        <p class="sub"><?= $h($x('sub', 'Confira se uma cópia controlada (baixada ou impressa) é válida.', 'Check whether a controlled copy (downloaded or printed) is valid.', 'Verifique si una copia controlada (descargada o impresa) es válida.')) ?></p>
        <form method="get" class="d-flex gap-2" role="search">
            <input class="form-control" name="c" value="<?= $h($codigo) ?>" placeholder="K7Q2-9XPA" maxlength="9" aria-label="<?= $h($x('codigo', 'Código da cópia', 'Copy code', 'Código de la copia')) ?>" autocomplete="off" style="text-transform:uppercase;max-width:200px">
            <button class="btn btn-success" type="submit"><?= $h($x('verificar', 'Verificar', 'Verify', 'Verificar')) ?></button>
        </form>
        <?php if (!$logado): ?>
            <div class="vc-sit vc-alerta"><i class="bi bi-box-arrow-in-right"></i><div><?= $h($x('login_volta', 'Para conferir a cópia, entre no portal com o seu usuário da empresa que emitiu a cópia. Depois de entrar, você volta direto para esta verificação, com quem emitiu, quando e se o documento continua válido.', 'To check the copy, sign in to the portal with your user of the company that issued it. After signing in you come straight back to this check, with who issued it, when, and whether the document is still valid.', 'Para verificar la copia, entre al portal con su usuario de la empresa que la emitió. Después de entrar, vuelve directo a esta verificación, con quién la emitió, cuándo y si el documento sigue válido.')) ?>
                <div class="mt-2"><a class="btn btn-sm btn-outline-success" href="../index.php<?= $codigo !== '' ? '?copia=' . $h($codigo) : '' ?>"><?= $h($x('entrar', 'Entrar no portal', 'Sign in', 'Entrar al portal')) ?></a></div></div></div>
        <?php elseif ($erro !== ''): ?>
            <div class="vc-sit vc-erro"><i class="bi bi-x-octagon-fill"></i><div><?= $h($erro) ?></div></div>
        <?php elseif ($codigo !== '' && !$copia): ?>
            <div class="vc-sit vc-erro"><i class="bi bi-x-octagon-fill"></i><div><?= $h($x('nao', 'Código não encontrado nesta empresa. A cópia pode não ser autêntica, ou foi emitida por outra empresa.', 'Code not found in this company. The copy may not be authentic, or it was issued by another company.', 'Código no encontrado en esta empresa. La copia puede no ser auténtica, o fue emitida por otra empresa.')) ?></div></div>
        <?php elseif ($copia): $s = $situacoes[$origem] ?? $situacoes['REMOVIDO']; ?>
            <div class="vc-sit vc-<?= $s[0] ?>"><i class="bi <?= $s[1] ?>"></i><div><?= $h($s[2]) ?></div></div>
            <dl>
                <dt><?= $h($x('codigo', 'Código da cópia', 'Copy code', 'Código de la copia')) ?></dt><dd><b><?= $h($copia['codigo']) ?></b></dd>
                <dt><?= $h($x('documento', 'Documento', 'Document', 'Documento')) ?></dt><dd><?= $h((string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$copia['arquivo'])) ?></dd>
                <dt><?= $h($x('registro', 'Registro', 'Record', 'Registro')) ?></dt><dd><?= $h($copia['tipo']) ?> #<?= (int)$copia['valor'] ?></dd>
                <dt><?= $h($x('emitida', 'Emitida por', 'Issued by', 'Emitida por')) ?></dt><dd><?= $h($copia['usuario_nome']) ?></dd>
                <dt><?= $h($x('quando', 'Em', 'On', 'El')) ?></dt><dd><?= $h(date('d/m/Y H:i', (int)strtotime((string)$copia['criado_em']))) ?> · <?= $h($acoes[$copia['acao']] ?? $copia['acao']) ?></dd>
                <dt><?= $h($x('paginas', 'Páginas', 'Pages', 'Páginas')) ?></dt><dd><?= (int)$copia['paginas'] ?><?= (int)$copia['com_marcacoes'] ? ' · ' . $h($x('com_marcacoes', 'com marcações e comentários', 'with markups and comments', 'con marcaciones y comentarios')) : '' ?></dd>
                <dt><?= $h($x('carimbos', 'Carimbos', 'Stamps', 'Sellos')) ?></dt><dd><?= (int)$copia['carimbos'] ?></dd>
            </dl>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
