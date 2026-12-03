<?php
declare(strict_types=1);

/*
 * Histórico de alterações de um registro (migração 359; GER-16 — MM-77, CON-93, TRE-108, INF-123, HOM-141).
 * Aberto pelo botão "Histórico" da grade (assets/js/historico-registro.js) com ?tabela=&id=&menu=&rotulos=.
 * Quem vê a tela do módulo (permissão de visualizar no menu de origem) vê o histórico; o fornecedor externo não vê.
 * Os registros vêm de historico_alteracoes (gatilhos trg_hist_*): inclusão e exclusão com todos os campos; alteração campo a campo.
 */
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$sair = static function (int $c, string $m): never { http_response_code($c); exit(htmlspecialchars($m, ENT_QUOTES, 'UTF-8')); };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $sair(401, IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.']));
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/HomologacaoFornecedorAcesso.php';
require_once dirname(__DIR__) . '/classes/HistoricoAlteracoes.php';
require_once dirname(__DIR__) . '/classes/HistoricoRegistroExportacao.php';
$pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), (string)$_SESSION['tenant']['banco_dados'], 'GPT');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) $sair(401, 'Sessão expirada.');
$idioma = IdiomaService::idioma();
$t = static fn(string $c, array $p): string => IdiomaService::t('historico.' . $c, $p);
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$tabela = strtolower(trim((string)($_GET['tabela'] ?? '')));
$id = trim((string)($_GET['id'] ?? ''));
$menu = strtoupper(trim((string)($_GET['menu'] ?? '')));
$negado = $t('negado', ['pt' => 'Perfil sem permissão para ver este histórico.', 'en' => 'Your profile cannot see this history.', 'es' => 'Su perfil no puede ver este historial.']);
if (!HistoricoAlteracoes::monitorada($tabela) || $id === '' || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $id)) $sair(404, $t('invalido', ['pt' => 'Registro inválido.', 'en' => 'Invalid record.', 'es' => 'Registro inválido.']));
if (!in_array($menu, HistoricoAlteracoes::TABELAS[$tabela], true)) $menu = HistoricoAlteracoes::TABELAS[$tabela][0];
$podeVer = false;
foreach (array_unique(array_merge([$menu], HistoricoAlteracoes::TABELAS[$tabela])) as $m) if (!empty(PermissaoTransacao::obter($m)['pode_visualizar'])) $podeVer = true;
if (!$podeVer || (str_starts_with($tabela, 'fo_') && HomologacaoFornecedorAcesso::externo())) $sair(403, $negado);
if (!HistoricoAlteracoes::disponivel($pdo)) $sair(503, $t('sem_migracao', ['pt' => 'O histórico ainda não foi ativado nesta empresa (migração 359).', 'en' => 'History is not active for this company yet (migration 359).', 'es' => 'El historial aún no fue activado en esta empresa (migración 359).']));

$rotulos = json_decode((string)($_GET['rotulos'] ?? '{}'), true);
$rotulos = is_array($rotulos) ? array_change_key_case(array_map('strval', $rotulos)) : [];
$rotulo = static fn(?string $c): string => $c === null ? '' : ($rotulos[strtolower($c)] ?? $c);

// 03/12/2026: eventos montados por classes/HistoricoRegistroExportacao.php (a mesma montagem da planilha do serviço)
$eventos = HistoricoRegistroExportacao::eventos($pdo, $tabela, $id, $t);
// Excel pelo serviço (fila exportacoes_grid → GreenPortal-ExportWorker), igual à tela: mesmas colunas, títulos e filtros (no lugar do CSV)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['acao'] ?? '') === 'exportar') {
    header('Content-Type: application/json; charset=utf-8');
    $podeExportar = false;
    foreach (array_unique(array_merge([$menu], HistoricoAlteracoes::TABELAS[$tabela])) as $m) if (!empty(PermissaoTransacao::obter($m)['pode_exportar_excel'])) $podeExportar = true;
    if (!$podeExportar) { http_response_code(403); exit(json_encode(['ok' => false, 'mensagem' => $t('exportar_negado', ['pt' => 'Perfil sem permissão para exportar.', 'en' => 'Your profile cannot export.', 'es' => 'Su perfil no puede exportar.'])], JSON_UNESCAPED_UNICODE)); }
    require_once dirname(__DIR__) . '/classes/ExportacaoSolicitacao.php';
    $data = static fn($v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
    $pedido = ExportacaoSolicitacao::solicitar($pdo, (int)($_SESSION['usuario']['codusuario'] ?? 0), HistoricoRegistroExportacao::TRANSACAO, $t('titulo', ['pt' => 'Histórico de alterações', 'en' => 'Change history', 'es' => 'Historial de cambios']), ['filtros' => [
        'tabela' => $tabela, 'id' => $id, 'menu' => $menu, 'rotulos' => $rotulos, 'idioma' => $idioma,
        'de' => $data($_POST['de'] ?? ''), 'ate' => $data($_POST['ate'] ?? ''), 'campo' => mb_substr(trim((string)($_POST['campo'] ?? '')), 0, 64)]]);
    exit(json_encode($pedido > 0
        ? ['ok' => true, 'mensagem' => $t('exportar_ok', ['pt' => 'A exportação foi solicitada e será disponibilizada nos alertas.', 'en' => 'The export was requested and will be available in the alerts.', 'es' => 'La exportación fue solicitada y estará disponible en las alertas.'])]
        : ['ok' => false, 'mensagem' => $t('exportar_erro', ['pt' => 'Não foi possível solicitar a exportação.', 'en' => 'The export could not be requested.', 'es' => 'No fue posible solicitar la exportación.'])], JSON_UNESCAPED_UNICODE));
}
$camposUsados = [];
foreach ($eventos as $ev) foreach ($ev['itens'] as $i) $camposUsados[$i['campo']] = $rotulo($i['campo']);
asort($camposUsados);
$ops = ['INCLUIR' => $t('op.incluir', ['pt' => 'Inclusão', 'en' => 'Created', 'es' => 'Inclusión']), 'ALTERAR' => $t('op.alterar', ['pt' => 'Alteração', 'en' => 'Changed', 'es' => 'Cambio']), 'EXCLUIR' => $t('op.excluir', ['pt' => 'Exclusão', 'en' => 'Deleted', 'es' => 'Exclusión'])];
$semUsuario = $t('sem_usuario', ['pt' => '(sem usuário do portal)', 'en' => '(no portal user)', 'es' => '(sin usuario del portal)']);
$theme = in_array((string)($_SESSION['layout_tema'] ?? ''), ['verde', 'azul', 'cinza'], true) ? (string)$_SESSION['layout_tema'] : 'verde';
session_write_close();
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($t('titulo', ['pt' => 'Histórico de alterações', 'en' => 'Change history', 'es' => 'Historial de cambios'])) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet"><link href="../assets/css/app.css?v=3" rel="stylesheet"><link href="../assets/css/main.css?v=15" rel="stylesheet">
<style>
body{background:#fff;font-size:13px;color:var(--gp-text)}.hr{padding:14px 16px}
.hr-filtros{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}.hr-filtros .form-control,.hr-filtros .form-select{width:auto}
.hr-ev{border:1px solid var(--gp-border);border-radius:8px;margin-bottom:10px;overflow:hidden}
.hr-cab{display:flex;gap:10px;flex-wrap:wrap;align-items:center;background:var(--gp-surface,#f6f8f7);padding:7px 10px;font-size:12px}
.hr-cab b{font-weight:600}.hr-op{border-radius:10px;padding:1px 8px;font-size:11px;background:#e7ecea}.hr-op.INCLUIR{background:#dff2e7;color:#226b40}.hr-op.EXCLUIR{background:#fde4e1;color:#a5281b}.hr-op.ALTERAR{background:#e6eefc;color:#2a4f9a}
.hr-origem{color:var(--gp-muted)}
.hr-tab{width:100%;border-collapse:collapse}.hr-tab td,.hr-tab th{padding:5px 10px;border-top:1px solid var(--gp-border);vertical-align:top}.hr-tab th{font-weight:600;font-size:11px;color:var(--gp-muted)}
.hr-tab td:first-child{width:220px;font-weight:600}.hr-de{color:#a5281b;text-decoration:line-through;text-decoration-color:rgba(165,40,27,.35);white-space:pre-line}.hr-para{color:#226b40;white-space:pre-line}
.hr-vazio{color:var(--gp-muted);padding:18px 2px}
</style></head>
<body class="theme-<?= $e($theme) ?>" data-transacao="historico_registro"><main class="hr">
<button type="button" class="btn btn-sm btn-link p-0 float-end ms-2" data-open-ajuda title="<?= $e($t('ajuda', ['pt' => 'Ajuda desta tela (F1)', 'en' => 'Help for this screen (F1)', 'es' => 'Ayuda de esta pantalla (F1)'])) ?>"><i class="bi bi-question-circle me-1"></i><?= $e($t('ajuda_curta', ['pt' => 'Ajuda', 'en' => 'Help', 'es' => 'Ayuda'])) ?></button>
<div class="mb-2 text-muted small"><?= $e($t('aviso', ['pt' => 'Registro automático de inclusões, alterações e exclusões, de qualquer origem. Começa na ativação do histórico (migração 359).', 'en' => 'Automatic record of creations, changes and deletions from any source. It starts when history was activated (migration 359).', 'es' => 'Registro automático de inclusiones, cambios y exclusiones de cualquier origen. Comienza con la activación del historial (migración 359).'])) ?> · <?= $e($t('registro', ['pt' => 'Registro', 'en' => 'Record', 'es' => 'Registro'])) ?> <?= $e($id) ?></div>
<?php if (!$eventos): ?>
<div class="hr-vazio"><?= $e($t('vazio', ['pt' => 'Nenhuma alteração registrada para este registro desde a ativação do histórico.', 'en' => 'No changes recorded for this record since history was activated.', 'es' => 'Ningún cambio registrado para este registro desde la activación del historial.'])) ?></div>
<?php else: ?>
<div class="hr-filtros">
  <input type="date" class="form-control form-control-sm" id="hrDe" aria-label="<?= $e($t('filtro.de', ['pt' => 'De', 'en' => 'From', 'es' => 'Desde'])) ?>">
  <input type="date" class="form-control form-control-sm" id="hrAte" aria-label="<?= $e($t('filtro.ate', ['pt' => 'Até', 'en' => 'To', 'es' => 'Hasta'])) ?>">
  <select class="form-select form-select-sm" id="hrCampo"><option value=""><?= $e($t('filtro.campos', ['pt' => 'Todos os campos', 'en' => 'All fields', 'es' => 'Todos los campos'])) ?></option><?php foreach ($camposUsados as $c => $r): ?><option value="<?= $e($c) ?>"><?= $e($r) ?></option><?php endforeach; ?></select>
  <button type="button" class="btn btn-sm btn-outline-success" id="hrExportar"><i class="bi bi-file-earmark-excel me-1"></i><?= $e($t('exportar', ['pt' => 'Exportar', 'en' => 'Export', 'es' => 'Exportar'])) ?></button>
  <small class="text-success" id="hrExpMsg" role="status"></small>
  <small class="text-muted" id="hrTotal"></small>
</div>
<?php foreach ($eventos as $ev): ?>
<section class="hr-ev" data-data="<?= $e(substr($ev['data'], 0, 10)) ?>">
  <div class="hr-cab"><span class="hr-op <?= $e($ev['op']) ?>"><?= $e($ops[$ev['op']] ?? $ev['op']) ?></span><b><?= $e(date('d/m/Y H:i:s', strtotime($ev['data']) ?: time())) ?></b><span><i class="bi bi-person me-1"></i><?= $e($ev['usuario'] !== '' ? $ev['usuario'] : $semUsuario) ?></span><span class="hr-origem"><?= $e($ev['origem']) ?></span></div>
  <table class="hr-tab"><thead><tr><th><?= $e($t('col.campo', ['pt' => 'Campo', 'en' => 'Field', 'es' => 'Campo'])) ?></th><th><?= $e($t('col.de', ['pt' => 'Antes', 'en' => 'Before', 'es' => 'Antes'])) ?></th><th><?= $e($t('col.para', ['pt' => 'Depois', 'en' => 'After', 'es' => 'Después'])) ?></th></tr></thead><tbody>
  <?php foreach ($ev['itens'] as $i): ?><tr data-campo="<?= $e($i['campo']) ?>"><td><?= $e($rotulo($i['campo'])) ?></td><td class="hr-de"><?= $e(mb_strimwidth($i['de'], 0, 2000, '…')) ?></td><td class="hr-para"><?= $e(mb_strimwidth($i['para'], 0, 2000, '…')) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php endforeach; ?>
<?php endif; ?>
</main>
<script>
(function () {
  var de = document.getElementById('hrDe'); if (!de) return;
  var ate = document.getElementById('hrAte'), campo = document.getElementById('hrCampo'), total = document.getElementById('hrTotal'),
      evs = [].slice.call(document.querySelectorAll('.hr-ev')), rot = <?= json_encode($t('total', ['pt' => '{n} evento(s)', 'en' => '{n} event(s)', 'es' => '{n} evento(s)']), JSON_UNESCAPED_UNICODE) ?>;
  function aplicar() {
    var n = 0;
    evs.forEach(function (ev) {
      var d = ev.getAttribute('data-data'), ok = (!de.value || d >= de.value) && (!ate.value || d <= ate.value), visiveis = 0;
      ev.querySelectorAll('tbody tr').forEach(function (tr) { var m = !campo.value || tr.getAttribute('data-campo') === campo.value; tr.hidden = !m; if (m) visiveis++; });
      ev.hidden = !ok || !visiveis; if (!ev.hidden) n++;
    });
    total.textContent = rot.replace('{n}', n);
  }
  [de, ate, campo].forEach(function (el) { el.addEventListener('change', aplicar); });
  // Excel pelo serviço com os filtros da tela (período e campo); o aviso sai aqui, sem janela do navegador
  var btnExp = document.getElementById('hrExportar'), msgExp = document.getElementById('hrExpMsg');
  btnExp.addEventListener('click', function () {
    var corpo = new URLSearchParams({ acao: 'exportar', de: de.value, ate: ate.value, campo: campo.value });
    btnExp.disabled = true; msgExp.className = 'text-muted'; msgExp.textContent = '…';
    fetch(window.location.href, { method: 'POST', body: corpo, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { msgExp.className = j.ok ? 'text-success' : 'text-danger'; msgExp.textContent = j.mensagem || ''; })
      .catch(function () { msgExp.className = 'text-danger'; msgExp.textContent = <?= json_encode($t('exportar_erro', ['pt' => 'Não foi possível solicitar a exportação.', 'en' => 'The export could not be requested.', 'es' => 'No fue posible solicitar la exportación.']), JSON_UNESCAPED_UNICODE) ?>; })
      .then(function () { btnExp.disabled = false; });
  });
  aplicar();
}());
</script></body></html>
