<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/ResponsibilityService.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';

$transaction = 'RESPONSABILIDADE_SUBSTITUICAO';
$pdo = TransactionSecurity::connect($transaction);
$service = new ResponsibilityService($pdo, new TaskService($pdo));
$permission = PermissaoTransacao::obter($transaction);
$userId = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$message = '';
$error = '';
// 06/12/2026: textos em PT/EN/ES (antes só português) e grid padrão do portal
$idiomaRs = IdiomaService::idioma();
$L = static fn(string $pt, string $en, string $es): string => ['pt' => $pt, 'en' => $en, 'es' => $es][$idiomaRs] ?? $pt;

try {
    $action = (string)($_POST['action'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($action === 'request') {
            if (empty($permission['pode_incluir'])) throw new RuntimeException($L('Sem permissão para solicitar substituição.', 'Not allowed to request a substitution.', 'Sin permiso para solicitar sustitución.'));
            $id = $service->createSubstitution([
                'CODATRIBUICAO' => (int)($_POST['CODATRIBUICAO'] ?? 0),
                'CODMODULO' => (int)($_POST['CODMODULO'] ?? 0),
                'TIPO_DESTINO' => (string)($_POST['TIPO_DESTINO'] ?? 'USUARIO'),
                'CODUSUARIO' => $_POST['CODUSUARIO'] ?? null,
                'CODGRUPO' => $_POST['CODGRUPO'] ?? null,
                'VALIDO_DE' => $_POST['VALIDO_DE'] ?? date('Y-m-d'),
                'VALIDO_ATE' => $_POST['VALIDO_ATE'] ?? null,
                'MOTIVO' => $_POST['MOTIVO'] ?? '',
            ], $userId);
            $message = $L('Substituição solicitada com sucesso. Código: ', 'Substitution requested. Code: ', 'Sustitución solicitada. Código: ') . $id . '.';
        } elseif ($action === 'approve') {
            if (empty($permission['pode_editar'])) throw new RuntimeException($L('Sem permissão para aprovar substituição.', 'Not allowed to approve a substitution.', 'Sin permiso para aprobar sustitución.'));
            $service->approveSubstitution((int)($_POST['CODSUBSTITUICAO'] ?? 0), $userId);
            $message = $L('Substituição aprovada.', 'Substitution approved.', 'Sustitución aprobada.');
        } elseif ($action === 'revoke') {
            if (empty($permission['pode_editar'])) throw new RuntimeException($L('Sem permissão para revogar substituição.', 'Not allowed to revoke a substitution.', 'Sin permiso para revocar sustitución.'));
            $service->revokeSubstitution((int)($_POST['CODSUBSTITUICAO'] ?? 0), $userId);
            $message = $L('Substituição revogada.', 'Substitution revoked.', 'Sustitución revocada.');
        }
    }
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

$attributions = $pdo->query(
    "SELECT CODATRIBUICAO,CODMODULO,MODULO_NOME,MODULO_CODIGO,ENTIDADE,REGISTRO_ID,TIPO_DESTINO,
            CODUSUARIO,CODGRUPO,PRIORIDADE,PRINCIPAL,VALIDO_DE,VALIDO_ATE,
            COALESCE(TIPO_NOME, CATEGORIA_NOME, ORIGEM) AS REFERENCIA
       FROM vw_responsabilidade_atribuicoes_atuais
      ORDER BY MODULO_NOME, ENTIDADE, REGISTRO_ID, CODATRIBUICAO
      LIMIT 1000"
)->fetchAll(PDO::FETCH_ASSOC);
$users = $pdo->query("SELECT codusuario,userid,nome FROM usuarios WHERE ativo=1 ORDER BY nome,userid LIMIT 10000")->fetchAll(PDO::FETCH_ASSOC);
$groups = $pdo->query("SELECT codgrupo,nome FROM grupos WHERE ativo=1 ORDER BY nome LIMIT 10000")->fetchAll(PDO::FETCH_ASSOC);
$substitutions = $pdo->query(
    "SELECT s.*,m.NOME AS MODULO_NOME,a.ENTIDADE,a.REGISTRO_ID,
            COALESCE(u.nome,u.userid,g.nome,CONCAT(s.TIPO_DESTINO,' ',s.CODUSUARIO,s.CODGRUPO)) AS SUBSTITUTO,
            sol.nome AS SOLICITANTE, apr.nome AS APROVADOR
       FROM responsabilidade_substituicoes s
       JOIN responsabilidade_modulos m ON m.CODMODULO=s.CODMODULO
       JOIN responsabilidade_atribuicoes a ON a.CODATRIBUICAO=s.CODATRIBUICAO
       LEFT JOIN usuarios u ON u.codusuario=s.CODUSUARIO
       LEFT JOIN grupos g ON g.codgrupo=s.CODGRUPO
       JOIN usuarios sol ON sol.codusuario=s.CODUSUARIOSOLICITANTE
       LEFT JOIN usuarios apr ON apr.codusuario=s.CODUSUARIOAPROVADOR
      ORDER BY s.CRIADO_EM DESC, s.CODSUBSTITUICAO DESC
      LIMIT 1000"
)->fetchAll(PDO::FETCH_ASSOC);
require_once dirname(__DIR__) . '/components/grid_local.php';
$stTx = ['ATIVA' => $L('Ativa', 'Active', 'Activa'), 'PENDENTE' => $L('Pendente', 'Pending', 'Pendiente'), 'REVOGADA' => $L('Revogada', 'Revoked', 'Revocada'), 'EXPIRADA' => $L('Expirada', 'Expired', 'Expirada'), 'RECUSADA' => $L('Recusada', 'Declined', 'Rechazada')];
$dt = static fn(?string $d): string => $d ? (($t = strtotime($d)) ? date($idiomaRs === 'en' ? 'm/d/Y' : 'd/m/Y', $t) : $d) : '';
$rowsRs = [];
foreach ($substitutions as $row) {
    $st = (string)$row['STATUS'];
    $acoes = '';
    if (!empty($permission['pode_editar']) && $st === 'PENDENTE') $acoes .= '<button type="button" data-linha-acao="aprovar" data-rs-id="' . (int)$row['CODSUBSTITUICAO'] . '"></button>';
    if (!empty($permission['pode_editar']) && $st === 'ATIVA') $acoes .= '<button type="button" data-linha-acao="revogar" data-rs-id="' . (int)$row['CODSUBSTITUICAO'] . '"></button>';
    $vig = $dt($row['VALIDO_DE']) . ' ' . $L('a', 'to', 'a') . ' ' . ($row['VALIDO_ATE'] ? $dt($row['VALIDO_ATE']) : $L('indefinida', 'open-ended', 'indefinida'));
    $rowsRs[] = ['cells' => [
        'CODIGO' => ['text' => (string)$row['CODSUBSTITUICAO'], 'sort' => str_pad((string)(int)$row['CODSUBSTITUICAO'], 9, '0', STR_PAD_LEFT), 'html' => $e($row['CODSUBSTITUICAO']) . greenPortalGridLocalLinha($acoes)],
        'MODULO' => ['text' => (string)$row['MODULO_NOME']],
        'REGISTRO' => ['text' => $row['ENTIDADE'] . ' / ' . $row['REGISTRO_ID']],
        'SUBSTITUTO' => ['text' => (string)$row['SUBSTITUTO']],
        'VIGENCIA' => ['text' => $vig, 'sort' => (string)$row['VALIDO_DE']],
        'STATUS' => ['text' => $stTx[$st] ?? $st, 'html' => '<span class="badge text-bg-' . ($st === 'ATIVA' ? 'success' : ($st === 'PENDENTE' ? 'warning' : 'secondary')) . '">' . $e($stTx[$st] ?? $st) . '</span>'],
        'MOTIVO' => ['text' => (string)$row['MOTIVO'], 'title' => (string)$row['MOTIVO']],
        'SOLICITANTE' => ['text' => (string)($row['SOLICITANTE'] ?? '')],
    ]];
}
$bRs = static fn(string $acao, string $icone, string $cor, string $tit) => '<button type="button" class="btn btn-sm btn-outline-' . $cor . ' grid-crud-button" data-grid-acao-linha="' . $acao . '" disabled title="' . $e($tit) . '" aria-label="' . $e($tit) . '"><i class="bi ' . $icone . '"></i></button>';
$extrasRs = !empty($permission['pode_editar']) ? $bRs('aprovar', 'bi-check2', 'success', $L('Aprovar a substituição selecionada', 'Approve the selected substitution', 'Aprobar la sustitución seleccionada')) . $bRs('revogar', 'bi-x-lg', 'danger', $L('Revogar a substituição selecionada', 'Revoke the selected substitution', 'Revocar la sustitución seleccionada')) : '';
$sel = $L('Selecione', 'Select', 'Seleccione');
?><!doctype html>
<html lang="<?= $idiomaRs === 'pt' ? 'pt-BR' : $e($idiomaRs) ?>">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($L('Substituições de responsabilidades', 'Responsibility substitutions', 'Sustituciones de responsabilidades')) ?></title>
    <link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
    <link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
    <?php greenPortalGridLocalHead(); ?>
    <style>.rs{display:flex;flex-direction:column;height:100vh;padding:8px 12px;box-sizing:border-box}.rs .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}</style>
</head>
<body data-transacao="RESPONSABILIDADE_SUBSTITUICAO"><main class="rs">
    <div class="text-muted small mb-2"><?= $e($L('Solicitação, aprovação e revogação de substituições de responsabilidade, com vigência e auditoria.', 'Request, approval and revocation of responsibility substitutions, with validity and audit.', 'Solicitud, aprobación y revocación de sustituciones de responsabilidad, con vigencia y auditoría.')) ?></div>
    <?php if ($message !== ''): ?><div class="alert alert-success py-1 mb-2"><?= $e($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger py-1 mb-2"><?= $e($error) ?></div><?php endif; ?>
    <?php greenPortalGridLocal([
        'transaction' => 'RESPONSABILIDADE_SUBSTITUICAO', 'fragment_class' => 'rs-grid', 'id' => 'substituicoesGrid',
        'columns' => [
            'CODIGO' => ['label' => $L('Código', 'Code', 'Código'), 'filter' => 'none', 'width' => '80px'], 'MODULO' => ['label' => $L('Módulo', 'Module', 'Módulo'), 'filter' => 'select'],
            'REGISTRO' => ['label' => $L('Registro', 'Record', 'Registro')], 'SUBSTITUTO' => ['label' => $L('Substituto', 'Substitute', 'Sustituto'), 'filter' => 'select'],
            'VIGENCIA' => ['label' => $L('Vigência', 'Validity', 'Vigencia'), 'filter' => 'none'], 'STATUS' => ['label' => $L('Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '110px'],
            'MOTIVO' => ['label' => $L('Motivo', 'Reason', 'Motivo')], 'SOLICITANTE' => ['label' => $L('Solicitante', 'Requester', 'Solicitante'), 'filter' => 'select'],
        ],
        'rows' => $rowsRs, 'default_sort' => ['CODIGO', 'desc'], 'extras' => $extrasRs,
        'buttons' => ['new' => true, 'new_attribute' => 'data-rs-novo', 'columns' => true, 'permission' => ['pode_incluir' => !empty($permission['pode_incluir'])]],
        'empty' => $L('Nenhuma solicitação encontrada.', 'No request found.', 'Ninguna solicitud encontrada.'),
    ]); ?>
    <form method="post" id="rsAcaoForm" hidden><input type="hidden" name="action"><input type="hidden" name="CODSUBSTITUICAO"></form>
    <?php if (!empty($permission['pode_incluir'])): ?>
    <div class="modal fade" id="rsModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="post" class="modal-content">
        <div class="modal-header py-2"><h5 class="modal-title fs-6"><?= $e($L('Solicitar substituição', 'Request substitution', 'Solicitar sustitución')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $e($L('Fechar', 'Close', 'Cerrar')) ?>"></button></div>
        <div class="modal-body"><div class="row g-2">
            <input type="hidden" name="action" value="request"><input type="hidden" name="CODMODULO" id="substitutionModule" value="">
            <div class="col-12"><label class="form-label small"><?= $e($L('Responsabilidade', 'Responsibility', 'Responsabilidad')) ?></label><select class="form-select form-select-sm" name="CODATRIBUICAO" required><option value=""><?= $e($sel) ?></option><?php foreach ($attributions as $row): ?><option value="<?= $e($row['CODATRIBUICAO']) ?>" data-module="<?= $e($row['CODMODULO']) ?>"><?= $e($row['MODULO_NOME'] . ' — ' . $row['ENTIDADE'] . ' / ' . $row['REGISTRO_ID'] . ' — ' . $row['REFERENCIA']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label class="form-label small"><?= $e($L('Destino', 'Target', 'Destino')) ?></label><select class="form-select form-select-sm" name="TIPO_DESTINO" id="substitutionDestination"><option value="USUARIO"><?= $e($L('Usuário', 'User', 'Usuario')) ?></option><option value="GRUPO"><?= $e($L('Grupo', 'Group', 'Grupo')) ?></option></select></div>
            <div class="col-md-8"><label class="form-label small"><?= $e($L('Substituto', 'Substitute', 'Sustituto')) ?></label><select class="form-select form-select-sm" name="CODUSUARIO" id="substitutionUser"><option value=""><?= $e($sel) ?></option><?php foreach ($users as $row): ?><option value="<?= $e($row['codusuario']) ?>"><?= $e(($row['nome'] ?: $row['userid']) . ' — ' . $row['userid']) ?></option><?php endforeach; ?></select><select class="form-select form-select-sm d-none" name="CODGRUPO" id="substitutionGroup"><option value=""><?= $e($sel) ?></option><?php foreach ($groups as $row): ?><option value="<?= $e($row['codgrupo']) ?>"><?= $e($row['nome']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label small"><?= $e($L('Início', 'Start', 'Inicio')) ?></label><input class="form-control form-control-sm" type="date" name="VALIDO_DE" value="<?= date('Y-m-d') ?>" required></div>
            <div class="col-md-3"><label class="form-label small"><?= $e($L('Fim', 'End', 'Fin')) ?></label><input class="form-control form-control-sm" type="date" name="VALIDO_ATE"></div>
            <div class="col-md-6"><label class="form-label small"><?= $e($L('Motivo', 'Reason', 'Motivo')) ?></label><input class="form-control form-control-sm" name="MOTIVO" maxlength="1000" required></div>
        </div></div>
        <div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $e($L('Cancelar', 'Cancel', 'Cancelar')) ?></button><button class="btn btn-sm btn-success"><i class="bi bi-send me-1"></i><?= $e($L('Solicitar', 'Request', 'Solicitar')) ?></button></div>
    </form></div></div>
    <?php endif; ?>
</main>
<?php greenPortalGridLocalScripts(); ?>
<script>document.addEventListener('DOMContentLoaded',function(){var d=document.getElementById('substitutionDestination'),u=document.getElementById('substitutionUser'),g=document.getElementById('substitutionGroup'),a=document.querySelector('[name="CODATRIBUICAO"]'),m=document.getElementById('substitutionModule');function toggle(){if(!d)return;var group=d.value==='GRUPO';u.classList.toggle('d-none',group);g.classList.toggle('d-none',!group);u.disabled=group;g.disabled=!group;}function module(){if(!a)return;var option=a.options[a.selectedIndex];m.value=option?option.dataset.module||'':'';}d?.addEventListener('change',toggle);a?.addEventListener('change',module);toggle();module();
document.addEventListener('click',function(ev){
  if(ev.target.closest('[data-rs-novo]')&&!ev.target.closest('[data-rs-novo]').disabled){bootstrap.Modal.getOrCreateInstance(document.getElementById('rsModal')).show();return;}
  var b=ev.target.closest('[data-linha-acao][data-rs-id]');if(!b)return;var acao=b.getAttribute('data-linha-acao'),f=document.getElementById('rsAcaoForm');
  var msg=acao==='aprovar'?<?= json_encode($L('Aprovar esta substituição?', 'Approve this substitution?', '¿Aprobar esta sustitución?'), JSON_UNESCAPED_UNICODE) ?>:<?= json_encode($L('Revogar esta substituição?', 'Revoke this substitution?', '¿Revocar esta sustitución?'), JSON_UNESCAPED_UNICODE) ?>;
  window.GPDialogo.confirmar(msg,function(){f.elements['action'].value=acao==='aprovar'?'approve':'revoke';f.elements['CODSUBSTITUICAO'].value=b.getAttribute('data-rs-id');f.submit();});
});});</script></body></html>
