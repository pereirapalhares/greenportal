<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/AdministracaoTextos.php';
session_start();
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/AssistenteAplicacaoService.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
/*
 * Integridade da migração: vínculos órfãos (condicionante sem licença, responsável inexistente) a corrigir ou justificar.
 * 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação); o Tipo
 * filtra no grid (antes, botões que recarregavam a página); a decisão é registrada pelo botão da barra (linha selecionada) ou
 * duplo clique, numa janela; textos PT/EN/ES. Gravação: sp_migracao_orfao_decidir (como antes).
 */
$t = static fn(string $c, string $pt, string $en, string $es): string => IdiomaService::t('migracao_orfaos.' . $c, ['pt' => $pt, 'en' => $en, 'es' => $es]);
if (empty($_SESSION['autenticado'])) { http_response_code(401); exit(IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
if (strtoupper((string)($_SESSION['usuario']['codigo_perfil'] ?? '')) !== 'ADMINISTRADOR') { http_response_code(403); exit($t('restrito', 'Acesso restrito ao perfil ADMINISTRADOR.', 'Access restricted to the ADMINISTRATOR profile.', 'Acceso restringido al perfil ADMINISTRADOR.')); }
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$env = GreenPortalDatabase::env();
$banco = strtolower((string)($_SESSION['tenant']['banco_dados'] ?? ''));
if (!preg_match('/^g[a-z0-9_]+_dbp$/', $banco)) { http_response_code(400); exit($t('banco_invalido', 'Banco da empresa inválido.', 'Invalid company database.', 'Base de datos de la empresa inválida.')); }
$pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
$idioma = IdiomaService::idioma();
$empresa = trim((string)($_SESSION['tenant']['nome'] ?? $_SESSION['tenant']['codigo'] ?? '')) ?: strtoupper($banco);
$titulo = $t('titulo', 'Integridade da migração', 'Migration integrity', 'Integridad de la migración') . ' — ' . $empresa;
$msg = ''; $erro = ''; $usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        $dados = []; $acao = strtoupper(trim((string)($_POST['acao'] ?? 'JUSTIFICAR')));
        if ($acao === 'VINCULAR_LICENCA') $dados = ['CODLICENCA' => (int)($_POST['valor'] ?? 0)];
        if ($acao === 'ATRIBUIR_RESPONSAVEL') $dados = ['CODUSUARIO' => (int)($_POST['valor'] ?? 0)];
        if (trim((string)($_POST['justificativa'] ?? '')) === '') throw new RuntimeException($t('falta_justificativa', 'Informe a justificativa.', 'Enter the justification.', 'Informe la justificación.'));
        AssistenteAplicacaoService::chamarProcedure($pdo, 'sp_migracao_orfao_decidir', [
            (string)$_POST['tipo'], (int)$_POST['registro_id'], $acao,
            json_encode($dados, JSON_UNESCAPED_UNICODE), trim((string)$_POST['justificativa']), $usuario,
        ]);
        $msg = $t('ok', 'Decisão registrada e vínculo atualizado quando aplicável.', 'Decision saved and link updated when applicable.', 'Decisión registrada y vínculo actualizado cuando corresponde.');
    } catch (Throwable $x) { $erro = $x->getMessage(); }
}
$rows = [];
try { $rows = AssistenteAplicacaoService::chamarProcedure($pdo, 'sp_crud_select', ['vw_migracao_orfaos_integridade', '{}', null, 1000, 0]); } catch (Throwable $x) { $erro = $erro ?: $x->getMessage(); }
$licencas = []; $users = [];
try {
    $licencas = AssistenteAplicacaoService::chamarProcedure($pdo, 'sp_crud_select', ['li_licencas', '{}', null, 1000, 0]);
    $users = AssistenteAplicacaoService::chamarProcedure($pdo, 'sp_crud_select', ['vw_usuarios_grid', json_encode(['ativo' => 1], JSON_UNESCAPED_UNICODE), null, 1000, 0]);
} catch (Throwable $x) { $erro = $erro ?: $x->getMessage(); }
require_once dirname(__DIR__) . '/components/grid_local.php';
$tipos = [
    'CONDICIONANTE_SEM_LICENCA' => $t('tipo.sem_licenca', 'Condicionante sem licença', 'Condition without license', 'Condicionante sin licencia'),
    'RESPONSAVEL_INEXISTENTE' => $t('tipo.responsavel', 'Responsável inexistente', 'Missing person responsible', 'Responsable inexistente'),
];
$decisoes = ['PENDENTE' => $t('dec.pendente', 'Pendente', 'Pending', 'Pendiente'), 'JUSTIFICAR' => $t('acao.justificar', 'Justificar', 'Justify', 'Justificar'),
    'INATIVAR' => $t('acao.inativar', 'Inativar/encerrar', 'Deactivate/close', 'Inactivar/cerrar'), 'VINCULAR_LICENCA' => $t('acao.vincular', 'Vincular licença válida', 'Link a valid license', 'Vincular licencia válida'),
    'ATRIBUIR_RESPONSAVEL' => $t('acao.atribuir', 'Atribuir responsável ativo', 'Assign an active person', 'Asignar responsable activo'), 'REMOVER_RESPONSAVEL' => $t('acao.remover', 'Remover responsável', 'Remove person responsible', 'Quitar responsable')];
$grid = [];
foreach ($rows as $row) {
    $row = array_change_key_case($row);
    $tipoRow = (string)($row['tipo'] ?? ''); $id = (int)($row['registro_id'] ?? 0); $dec = strtoupper((string)($row['decisao'] ?? '')) ?: 'PENDENTE';
    $botao = '<button type="button" data-linha-acao="decidir" data-tipo="' . $e($tipoRow) . '" data-registro="' . $id . '" data-descricao="' . $e($row['descricao'] ?? '') . '"></button>';
    $grid[] = ['cells' => [
        'TIPO' => ['text' => $tipos[$tipoRow] ?? $tipoRow],
        'REGISTRO' => ['text' => (string)$id, 'sort' => sprintf('%010d', $id)],
        'REFERENCIA' => ['text' => (string)($row['referencia_id'] ?? '')],
        'DESCRICAO' => ['text' => (string)($row['descricao'] ?? ''), 'html' => $e($row['descricao'] ?? '') . greenPortalGridLocalLinha($botao), 'title' => (string)($row['descricao'] ?? '')],
        'DECISAO' => ['text' => $decisoes[$dec] ?? $dec],
    ]];
}
$opLic = ''; foreach ($licencas as $l) { $l = array_change_key_case($l); $opLic .= '<option value="' . $e($l['codlicenca'] ?? '') . '">' . $e(trim((string)($l['dsclicenca'] ?? '')) ?: '#' . ($l['codlicenca'] ?? '')) . '</option>'; }
$opUsu = ''; foreach ($users as $u) { $u = array_change_key_case($u); $opUsu .= '<option value="' . $e($u['codusuario'] ?? '') . '">' . $e($u['nome'] ?? $u['userid'] ?? '') . '</option>'; }
$txtDecidir = $t('decidir', 'Registrar decisão', 'Record decision', 'Registrar decisión');
$txtVoltar = $t('voltar', 'Voltar para Migração de empresas', 'Back to Company migration', 'Volver a Migración de empresas');
$extras = '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="decidir" disabled title="' . $e($txtDecidir) . '" aria-label="' . $e($txtDecidir) . '"><i class="bi bi-check2-square"></i></button>'
    . '<a class="btn btn-sm btn-outline-secondary grid-crud-button" href="administracao_migracao_empresas.php" title="' . $e($txtVoltar) . '" aria-label="' . $e($txtVoltar) . '"><i class="bi bi-arrow-left"></i></a>';
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $e($titulo) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2"><link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2"><?php greenPortalGridLocalHead(); ?>
<style>.page{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.page .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}.hint{color:var(--gp-muted)}</style></head>
<body data-transacao="administracao_migracao_orfaos"><main class="page">
<h5 class="mb-1"><i class="bi bi-diagram-2 me-2"></i><?= $e($titulo) ?></h5>
<div class="hint small mb-2"><?= $e($t('ajuda', 'Corrija ou justifique vínculos históricos antes da homologação final. Selecione a linha e use Registrar decisão (ou dê duplo clique).', 'Fix or justify historical links before the final approval. Select the row and use Record decision (or double-click).', 'Corrija o justifique vínculos históricos antes de la homologación final. Seleccione la fila y use Registrar decisión (o doble clic).')) ?></div>
<?php if ($msg): ?><div class="alert alert-success py-1 mb-2"><?= $e($msg) ?></div><?php endif; ?>
<?php if ($erro): ?><div class="alert alert-danger py-1 mb-2"><?= $e($erro) ?></div><?php endif; ?>
<?php greenPortalGridLocal([
    'transaction' => 'administracao_migracao_orfaos', 'fragment_class' => 'mo-grid', 'id' => 'migracaoOrfaosGrid',
    'columns' => [
        'TIPO' => ['label' => $t('col.tipo', 'Tipo', 'Type', 'Tipo'), 'filter' => 'select', 'width' => '210px'],
        'REGISTRO' => ['label' => $t('col.registro', 'Registro', 'Record', 'Registro'), 'width' => '100px'],
        'REFERENCIA' => ['label' => $t('col.referencia', 'Referência', 'Reference', 'Referencia'), 'width' => '110px'],
        'DESCRICAO' => ['label' => $t('col.descricao', 'Descrição', 'Description', 'Descripción')],
        'DECISAO' => ['label' => $t('col.decisao', 'Decisão', 'Decision', 'Decisión'), 'filter' => 'select', 'width' => '190px'],
    ],
    'rows' => $grid, 'default_sort' => ['TIPO', 'asc'], 'buttons' => ['columns' => true], 'extras' => $extras, 'double_click_action' => 'decidir',
    'empty' => $t('vazio', 'Nenhum vínculo órfão.', 'No orphan links.', 'Ningún vínculo huérfano.'),
]); ?>
</main>
<div class="modal fade" id="moModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form method="post" class="modal-content">
<div class="modal-header py-2"><h6 class="modal-title"><?= $e($txtDecidir) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $e($t('fechar', 'Fechar', 'Close', 'Cerrar')) ?>"></button></div>
<div class="modal-body"><input type="hidden" name="tipo"><input type="hidden" name="registro_id"><p class="small text-muted mb-2" data-mo-desc></p>
<label class="form-label small mb-1"><?= $e($t('col.acao', 'Ação', 'Action', 'Acción')) ?></label>
<select name="acao" class="form-select form-select-sm mb-2"><option value="JUSTIFICAR"><?= $e($decisoes['JUSTIFICAR']) ?></option><option value="INATIVAR"><?= $e($decisoes['INATIVAR']) ?></option><option value="VINCULAR_LICENCA" data-so="CONDICIONANTE_SEM_LICENCA"><?= $e($decisoes['VINCULAR_LICENCA']) ?></option><option value="ATRIBUIR_RESPONSAVEL" data-so="RESPONSAVEL_INEXISTENTE"><?= $e($decisoes['ATRIBUIR_RESPONSAVEL']) ?></option><option value="REMOVER_RESPONSAVEL" data-so="RESPONSAVEL_INEXISTENTE"><?= $e($decisoes['REMOVER_RESPONSAVEL']) ?></option></select>
<div data-mo-valor="VINCULAR_LICENCA" hidden><label class="form-label small mb-1"><?= $e($t('licenca', 'Licença válida', 'Valid license', 'Licencia válida')) ?></label><select class="form-select form-select-sm mb-2" data-valor><option value=""></option><?= $opLic ?></select></div>
<div data-mo-valor="ATRIBUIR_RESPONSAVEL" hidden><label class="form-label small mb-1"><?= $e($t('usuario', 'Usuário ativo', 'Active user', 'Usuario activo')) ?></label><select class="form-select form-select-sm mb-2" data-valor><option value=""></option><?= $opUsu ?></select></div>
<input type="hidden" name="valor">
<label class="form-label small mb-1"><?= $e($t('justificativa', 'Justificativa', 'Justification', 'Justificación')) ?> *</label><textarea name="justificativa" required maxlength="1000" rows="3" class="form-control form-control-sm"></textarea></div>
<div class="modal-footer py-2"><button type="submit" class="btn btn-sm btn-success" title="<?= $e($txtDecidir) ?>"><i class="bi bi-check2 me-1"></i><?= $e($t('salvar', 'Salvar', 'Save', 'Guardar')) ?></button></div>
</form></div></div>
<?php greenPortalGridLocalScripts(); ?>
<script>
(function () {
  var modal = document.getElementById('moModal'), f = modal.querySelector('form'), acao = f.elements['acao'], tipoAtual = '';
  function ajustar() {
    modal.querySelectorAll('[data-mo-valor]').forEach(function (d) { d.hidden = d.getAttribute('data-mo-valor') !== acao.value; });
    var ativo = modal.querySelector('[data-mo-valor="' + acao.value + '"] [data-valor]');
    f.elements['valor'].value = ativo ? ativo.value : '';
  }
  acao.addEventListener('change', ajustar);
  modal.querySelectorAll('[data-valor]').forEach(function (s) { s.addEventListener('change', ajustar); });
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-linha-acao="decidir"]'); if (!b) return;
    tipoAtual = b.getAttribute('data-tipo');
    f.reset(); f.elements['tipo'].value = tipoAtual; f.elements['registro_id'].value = b.getAttribute('data-registro');
    modal.querySelector('[data-mo-desc]').textContent = '#' + b.getAttribute('data-registro') + ' — ' + b.getAttribute('data-descricao');
    [].forEach.call(acao.options, function (o) { var so = o.getAttribute('data-so'); o.hidden = o.disabled = !!so && so !== tipoAtual; });
    acao.value = 'JUSTIFICAR'; ajustar();
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });
  f.addEventListener('submit', function (ev) {
    ajustar();
    if ((acao.value === 'VINCULAR_LICENCA' || acao.value === 'ATRIBUIR_RESPONSAVEL') && !f.elements['valor'].value) { ev.preventDefault(); modal.querySelector('[data-mo-valor="' + acao.value + '"] [data-valor]').focus(); }
  });
}());
</script></body></html>
