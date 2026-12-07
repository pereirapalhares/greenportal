<?php
declare(strict_types=1);

/*
 * Verificar assinatura (migração 444 — visualizador único, entrega 8: assinatura eletrônica interna). Aberta pelo QR do rodapé do
 * PDF assinado ou digitando o código (ex.: K7Q2-9XPA). Exige estar logado na empresa que emitiu o documento.
 * Mostra a situação do pedido, quem assinou, quando, com qual papel e o hash de cada assinatura, e confere a integridade:
 * a cadeia de hashes das assinaturas e os PDFs guardados (emissão e assinado) contra os SHA-256 gravados.
 * Enviar um PDF (até 60 MB) confere se ele é exatamente o PDF assinado (ou o de emissão) de algum pedido desta empresa:
 * qualquer byte alterado muda o SHA-256 e o arquivo não é reconhecido. O arquivo enviado não é guardado.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/VisualizadorAssinatura.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Frame-Options: SAMEORIGIN');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('verificar_assinatura.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(?string $s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$idioma = IdiomaService::idioma();
$codigo = strtoupper(trim((string)($_GET['c'] ?? $_POST['c'] ?? '')));
$codigo = preg_match('/^[A-Z0-9]{4}-?[A-Z0-9]{4}$/', $codigo) ? substr(str_replace('-', '', $codigo), 0, 4) . '-' . substr(str_replace('-', '', $codigo), 4) : '';
$logado = !empty($_SESSION['autenticado']) && !empty($_SESSION['tenant']['banco_dados']);
if ($logado && empty($_SESSION['verificar_assinatura_csrf'])) $_SESSION['verificar_assinatura_csrf'] = bin2hex(random_bytes(24));
$csrf = (string)($_SESSION['verificar_assinatura_csrf'] ?? '');
$sessao = $_SESSION;
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$nomeUsuario = (string)($_SESSION['usuario']['nome'] ?? '');
$veIp = $logado && VisualizadorAssinatura::veIp();   // LGPD: IP só para ADMINISTRADOR, ADM DA EMPRESA ou Visualizar em Assinaturas
session_write_close();

$env = null; $sigs = []; $integ = null; $erro = ''; $arquivoEnviado = null;
if ($logado) {
    try {
        $pdo = TenantContext::connect(GreenPortalDatabase::env(), $sessao);
        $svc = new VisualizadorAssinatura($pdo, (string)$sessao['tenant']['banco_dados'], $usuario, $nomeUsuario);
        if (!VisualizadorAssinatura::disponivel($pdo)) $erro = $x('sem_migracao', 'A assinatura interna ainda não foi instalada nesta empresa.', 'Internal signature is not installed in this company yet.', 'La firma interna aún no fue instalada en esta empresa.');
        // arquivo enviado para conferir
        if ($erro === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_FILES['pdf'])) {
            if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) $erro = $x('token', 'Token de segurança inválido. Recarregue a página.', 'Invalid security token. Reload the page.', 'Token de seguridad inválido. Recargue la página.');
            elseif ((int)($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int)$_FILES['pdf']['size'] > 60 * 1024 * 1024) $erro = $x('upload', 'Envie um PDF de até 60 MB.', 'Upload a PDF of up to 60 MB.', 'Envíe un PDF de hasta 60 MB.');
            else {
                $sha = (string)hash_file('sha256', (string)$_FILES['pdf']['tmp_name']);
                $achado = $svc->porHash($sha);
                $arquivoEnviado = ['nome' => basename((string)$_FILES['pdf']['name']), 'sha' => $sha, 'qual' => $achado['_qual'] ?? null];
                if ($achado) { $env = $achado; $codigo = (string)$achado['codigo']; }
                @unlink((string)$_FILES['pdf']['tmp_name']);
            }
        }
        if ($erro === '' && $env === null && $codigo !== '') $env = $svc->porCodigo($codigo);
        if ($env) {
            $env = $svc->sincronizar($env);
            $sigs = $svc->signatarios((int)$env['codenvelope']);
            $integ = $svc->integridade($env, $sigs);
            $svc->evento((int)$env['codenvelope'], 'VERIFICADO', ['arquivo_enviado' => $arquivoEnviado !== null], (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        }
    } catch (Throwable $e) { error_log('verificar_assinatura: ' . $e->getMessage()); $erro = $x('erro', 'Não foi possível verificar agora.', 'Could not verify right now.', 'No fue posible verificar ahora.'); }
}
$papeis = ['ELABOROU' => $x('elaborou', 'Elaborou', 'Prepared', 'Elaboró'), 'REVISOU' => $x('revisou', 'Revisou', 'Reviewed', 'Revisó'), 'APROVOU' => $x('aprovou', 'Aprovou', 'Approved', 'Aprobó'), 'CIENTE' => $x('ciente', 'Ciente', 'Acknowledged', 'Enterado')];
$sitSig = ['AGUARDANDO' => $x('s_aguardando', 'Aguardando a vez', 'Waiting', 'Esperando'), 'PENDENTE' => $x('s_pendente', 'Falta assinar', 'To sign', 'Falta firmar'), 'ASSINADO' => $x('s_assinado', 'Assinou', 'Signed', 'Firmó'),
    'RECUSADO' => $x('s_recusado', 'Recusou', 'Declined', 'Rechazó'), 'CANCELADO' => $x('s_cancelado', 'Cancelado', 'Cancelled', 'Cancelado')];
$data = static fn(?string $s): string => $s ? date('d/m/Y H:i:s', (int)strtotime($s)) : '';
// situação principal
$sit = null;
if ($env) {
    $s = (string)$env['situacao'];
    if ($integ && !$integ['ok']) $sit = ['erro', 'bi-x-octagon-fill', $x('violado', 'Atenção: a verificação encontrou diferença nos registros ou nos arquivos deste documento. Não o considere válido e avise o administrador do sistema.', 'Warning: the check found a difference in the records or files of this document. Do not consider it valid and tell the system administrator.', 'Atención: la verificación encontró diferencias en los registros o archivos de este documento. No lo considere válido y avise al administrador del sistema.')];
    elseif ($s === 'CONCLUIDO') $sit = ['ok', 'bi-patch-check-fill', $x('valido', 'Documento assinado e íntegro: todas as assinaturas e o PDF conferem com o que foi registrado.', 'Signed and intact document: all signatures and the PDF match what was recorded.', 'Documento firmado e íntegro: todas las firmas y el PDF coinciden con lo registrado.')];
    elseif (in_array($s, ['EM_ANDAMENTO', 'PREPARANDO', 'FINALIZANDO'], true)) $sit = ['alerta', 'bi-hourglass-split', $x('andamento', 'Pedido de assinatura ainda em andamento: o documento só vale como assinado quando todos assinarem.', 'Signature request still in progress: the document only counts as signed once everyone signs.', 'Pedido de firma aún en curso: el documento solo vale como firmado cuando todos firmen.')];
    elseif ($s === 'RECUSADO') $sit = ['erro', 'bi-x-octagon-fill', $x('recusado', 'Assinatura recusada: este documento não foi assinado.', 'Signature declined: this document was not signed.', 'Firma rechazada: este documento no fue firmado.')];
    else $sit = ['erro', 'bi-x-octagon-fill', $x('cancelado', 'Pedido cancelado: este documento não foi assinado.', 'Request cancelled: this document was not signed.', 'Pedido cancelado: este documento no fue firmado.')];
}
?><!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($x('titulo', 'Verificar assinatura', 'Verify signature', 'Verificar firma')) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<style>
body { background: var(--gp-page, #f0f0e8); font-size: 15px; }
.vc { max-width: 720px; margin: 28px auto; padding: 0 14px; }
.vc-caixa { background: #fff; border: 1px solid var(--gp-border, #e1e1d8); border-radius: 12px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(0,0,0,.05); margin-bottom: 14px; }
.vc h1 { font-size: 1.25rem; margin: 0 0 4px; } .vc h2 { font-size: 1rem; margin: 16px 0 8px; } .vc p.sub { color: var(--gp-muted, #5f6878); margin: 0 0 14px; font-size: .9rem; }
.vc-sit { display: flex; gap: 10px; align-items: flex-start; border-radius: 10px; padding: 12px 14px; margin: 14px 0; font-weight: 600; }
.vc-sit i { font-size: 1.4rem; line-height: 1; } .vc-ok { background: #e7f5ec; color: #1b5e20; } .vc-alerta { background: #fff4e0; color: #8a5300; } .vc-erro { background: #fdecea; color: #b71c1c; }
.vc dl { display: grid; grid-template-columns: 170px 1fr; gap: 6px 12px; margin: 0; font-size: .92rem; } .vc dt { color: var(--gp-muted, #5f6878); font-weight: 500; } .vc dd { margin: 0; word-break: break-word; }
.vc-hash { font-family: Consolas, monospace; font-size: .78rem; color: var(--gp-text, #062143); word-break: break-all; }
.vc-sigs { list-style: none; padding: 0; margin: 0; } .vc-sigs li { border-top: 1px solid var(--gp-page, #f0f0e8); padding: 8px 0; font-size: .9rem; display: flex; gap: 10px; }
.vc-n { flex: 0 0 24px; height: 24px; border-radius: 50%; background: var(--gp-page, #f0f0e8); display: inline-flex; align-items: center; justify-content: center; font-size: .8rem; }
.vc-n.ok { background: #2f7d5b; color: #fff; } .vc-n.no { background: #b02a37; color: #fff; }
.vc-chk { font-size: .85rem; } .vc-chk i.ok { color: #1b5e20; } .vc-chk i.no { color: #b71c1c; }
@media (max-width: 560px) { .vc dl { grid-template-columns: 1fr; } .vc dt { margin-top: 6px; } }
</style>
</head>
<body>
<main class="vc">
    <div class="vc-caixa">
        <h1><i class="bi bi-patch-check" aria-hidden="true"></i> <?= $h($x('titulo', 'Verificar assinatura', 'Verify signature', 'Verificar firma')) ?></h1>
        <p class="sub"><?= $h($x('sub', 'Confira um documento assinado eletronicamente no GreenPortal pelo código (no rodapé e no manifesto) ou enviando o PDF.', 'Check a document electronically signed in GreenPortal by its code (in the footer and the manifest) or by uploading the PDF.', 'Verifique un documento firmado electrónicamente en GreenPortal por el código (en el pie y el manifiesto) o enviando el PDF.')) ?></p>
        <form method="get" class="d-flex gap-2 flex-wrap" role="search">
            <input class="form-control" name="c" value="<?= $h($codigo) ?>" placeholder="K7Q2-9XPA" maxlength="9" aria-label="<?= $h($x('codigo', 'Código', 'Code', 'Código')) ?>" autocomplete="off" style="text-transform:uppercase;max-width:200px">
            <button class="btn btn-success" type="submit"><?= $h($x('verificar', 'Verificar', 'Verify', 'Verificar')) ?></button>
        </form>
        <?php if ($logado): ?>
        <form method="post" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap mt-2 align-items-center">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <input class="form-control form-control-sm" type="file" name="pdf" accept="application/pdf,.pdf" required style="max-width:360px" aria-label="<?= $h($x('enviar_pdf', 'PDF para conferir', 'PDF to check', 'PDF para verificar')) ?>">
            <button class="btn btn-sm btn-outline-success" type="submit"><?= $h($x('conferir_pdf', 'Conferir o PDF', 'Check the PDF', 'Verificar el PDF')) ?></button>
        </form>
        <?php endif; ?>
        <?php if (!$logado): ?>
            <div class="vc-sit vc-alerta"><i class="bi bi-box-arrow-in-right"></i><div><?= $h($x('login', 'Entre no portal com o seu usuário da empresa que emitiu o documento e abra este link (ou leia o QR) de novo.', 'Sign in to the portal with your user of the company that issued the document and open this link (or scan the QR) again.', 'Entre al portal con su usuario de la empresa que emitió el documento y abra este enlace (o lea el QR) de nuevo.')) ?>
                <div class="mt-2"><a class="btn btn-sm btn-outline-success" href="../index.php"><?= $h($x('entrar', 'Entrar no portal', 'Sign in', 'Entrar al portal')) ?></a></div></div></div>
        <?php elseif ($erro !== ''): ?>
            <div class="vc-sit vc-erro"><i class="bi bi-x-octagon-fill"></i><div><?= $h($erro) ?></div></div>
        <?php elseif ($arquivoEnviado !== null && !$env): ?>
            <div class="vc-sit vc-erro"><i class="bi bi-x-octagon-fill"></i><div><?= $h($x('pdf_nao', 'Este PDF não corresponde a nenhum documento assinado nesta empresa. Ele pode ter sido alterado (qualquer mudança altera o arquivo) ou ser de outra empresa.', 'This PDF does not match any document signed in this company. It may have been changed (any change alters the file) or belong to another company.', 'Este PDF no corresponde a ningún documento firmado en esta empresa. Puede haber sido alterado (cualquier cambio altera el archivo) o ser de otra empresa.')) ?>
                <div class="vc-hash mt-1">SHA-256: <?= $h($arquivoEnviado['sha']) ?></div></div></div>
        <?php elseif ($codigo !== '' && !$env): ?>
            <div class="vc-sit vc-erro"><i class="bi bi-x-octagon-fill"></i><div><?= $h($x('nao', 'Código não encontrado nesta empresa. O documento pode não ser autêntico, ou foi emitido por outra empresa.', 'Code not found in this company. The document may not be authentic, or it was issued by another company.', 'Código no encontrado en esta empresa. El documento puede no ser auténtico, o fue emitido por otra empresa.')) ?></div></div>
        <?php endif; ?>
        <?php if ($env && $sit): ?>
            <?php if ($arquivoEnviado !== null): ?>
                <div class="vc-sit vc-ok"><i class="bi bi-file-earmark-check-fill"></i><div><?= $h($arquivoEnviado['qual'] === 'ASSINADO'
                    ? $x('pdf_assinado', 'O PDF enviado é exatamente o PDF assinado deste pedido (mesmo SHA-256).', 'The uploaded PDF is exactly the signed PDF of this request (same SHA-256).', 'El PDF enviado es exactamente el PDF firmado de este pedido (mismo SHA-256).')
                    : $x('pdf_emissao', 'O PDF enviado é o PDF de emissão deste pedido (o conteúdo que foi assinado, sem o manifesto).', 'The uploaded PDF is the issue PDF of this request (the signed content, without the manifest).', 'El PDF enviado es el PDF de emisión de este pedido (el contenido firmado, sin el manifiesto).')) ?></div></div>
            <?php endif; ?>
            <div class="vc-sit vc-<?= $sit[0] ?>"><i class="bi <?= $sit[1] ?>"></i><div><?= $h($sit[2]) ?></div></div>
            <dl>
                <dt><?= $h($x('codigo', 'Código', 'Code', 'Código')) ?></dt><dd><b><?= $h($env['codigo']) ?></b></dd>
                <dt><?= $h($x('documento', 'Documento', 'Document', 'Documento')) ?></dt><dd><?= $h($env['titulo'] ?: preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$env['arquivo'])) ?></dd>
                <dt><?= $h($x('arquivo', 'Arquivo', 'File', 'Archivo')) ?></dt><dd><?= $h((string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$env['arquivo'])) ?> · <?= $h($env['tipo']) ?> #<?= (int)$env['valor'] ?></dd>
                <dt><?= $h($x('solicitado', 'Solicitado por', 'Requested by', 'Solicitado por')) ?></dt><dd><?= $h($env['nome_criado_por']) ?> · <?= $h($data($env['criado_em'])) ?></dd>
                <dt><?= $h($x('fluxo', 'Fluxo', 'Flow', 'Flujo')) ?></dt><dd><?= $h($env['modo'] === 'PARALELO' ? $x('paralelo', 'Paralelo', 'Parallel', 'Paralelo') : $x('sequencial', 'Sequencial', 'Sequential', 'Secuencial')) ?> · <?= (int)$env['assinados'] ?>/<?= (int)$env['total_signatarios'] ?> <?= $h($x('assinaturas', 'assinatura(s)', 'signature(s)', 'firma(s)')) ?></dd>
                <?php if ($env['concluido_em']): ?><dt><?= $h($x('concluido', 'Concluído em', 'Completed on', 'Concluido el')) ?></dt><dd><?= $h($data($env['concluido_em'])) ?></dd><?php endif; ?>
                <?php if ($env['motivo']): ?><dt><?= $h($x('motivo', 'Motivo', 'Reason', 'Motivo')) ?></dt><dd><?= $h($env['motivo']) ?></dd><?php endif; ?>
                <?php if ($env['emissao_sha256']): ?><dt><?= $h($x('sha_emissao', 'SHA-256 da emissão', 'Issue SHA-256', 'SHA-256 de la emisión')) ?></dt><dd class="vc-hash"><?= $h($env['emissao_sha256']) ?></dd><?php endif; ?>
                <?php if ($env['final_sha256']): ?><dt><?= $h($x('sha_final', 'SHA-256 do PDF assinado', 'Signed PDF SHA-256', 'SHA-256 del PDF firmado')) ?></dt><dd class="vc-hash"><?= $h($env['final_sha256']) ?></dd><?php endif; ?>
            </dl>
            <h2><?= $h($x('signatarios', 'Signatários', 'Signers', 'Firmantes')) ?></h2>
            <ul class="vc-sigs">
                <?php foreach ($sigs as $s): $okSig = $integ['assinaturas'][(int)$s['codsignatario']] ?? null; ?>
                <li><span class="vc-n <?= $s['situacao'] === 'ASSINADO' ? 'ok' : ($s['situacao'] === 'RECUSADO' ? 'no' : '') ?>"><?= (int)$s['ordem'] ?></span>
                    <div><b><?= $h($s['nome']) ?></b> · <?= $h($papeis[$s['papel']] ?? $s['papel']) ?> · <?= $h($sitSig[$s['situacao']] ?? $s['situacao']) ?><?= $s['assinado_em'] ? ' · ' . $h($data($s['assinado_em'])) : '' ?>
                    <?php if ($s['situacao'] === 'ASSINADO'): ?><div class="vc-hash"><?php if ($veIp): ?>IP <?= $h($s['ip'] ?: '-') ?> · <?php endif; ?><?= $h($s['hash_assinatura']) ?></div>
                        <div class="vc-chk"><?= $okSig ? '<i class="bi bi-check-circle-fill ok"></i> ' . $h($x('sig_ok', 'Assinatura confere com o registro', 'Signature matches the record', 'La firma coincide con el registro')) : '<i class="bi bi-x-circle-fill no"></i> ' . $h($x('sig_no', 'Assinatura NÃO confere com o registro', 'Signature does NOT match the record', 'La firma NO coincide con el registro')) ?></div><?php endif; ?>
                    <?php if ($s['situacao'] === 'RECUSADO' && $s['motivo']): ?><div><?= $h($x('motivo', 'Motivo', 'Reason', 'Motivo')) ?>: <?= $h($s['motivo']) ?></div><?php endif; ?></div></li>
                <?php endforeach; ?>
            </ul>
            <h2><?= $h($x('integridade', 'Integridade', 'Integrity', 'Integridad')) ?></h2>
            <div class="vc-chk">
                <?php foreach (['emissao' => $x('int_emissao', 'PDF de emissão guardado confere com o SHA-256 registrado', 'Stored issue PDF matches the recorded SHA-256', 'El PDF de emisión guardado coincide con el SHA-256 registrado'), 'assinado' => $x('int_assinado', 'PDF assinado guardado confere com o SHA-256 registrado', 'Stored signed PDF matches the recorded SHA-256', 'El PDF firmado guardado coincide con el SHA-256 registrado')] as $k => $rot): if ($integ[$k] === null) continue; ?>
                    <div><?= $integ[$k] ? '<i class="bi bi-check-circle-fill ok"></i>' : '<i class="bi bi-x-circle-fill no"></i>' ?> <?= $h($rot) ?></div>
                <?php endforeach; ?>
                <div><?= $integ['ok'] ? '<i class="bi bi-check-circle-fill ok"></i> ' . $h($x('int_cadeia', 'Cadeia de hashes das assinaturas íntegra', 'Signature hash chain intact', 'Cadena de hashes de las firmas íntegra')) : '<i class="bi bi-x-circle-fill no"></i> ' . $h($x('int_cadeia_no', 'Cadeia de hashes com diferença', 'Hash chain has a difference', 'Cadena de hashes con diferencias')) ?></div>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
