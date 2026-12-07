<?php
declare(strict_types=1);

/*
 * Histórico de alterações de um registro (migração 359; GER-16 — MM-77, CON-93, TRE-108, INF-123, HOM-141).
 * Aberto pelo botão "Histórico" da grade (assets/js/historico-registro.js) com ?tabela=&id=&menu=&rotulos=.
 * Quem vê a tela do módulo (permissão de visualizar no menu de origem) vê o histórico; o fornecedor externo não vê.
 * Os registros vêm de historico_alteracoes (gatilhos trg_hist_*): inclusão e exclusão com todos os campos; alteração campo a campo.
 * 06/12/2026: grid padrão do portal (uma linha por campo alterado; barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por
 * coluna, Colunas, paginação); período De/Até e Exportar (Excel pelo serviço) na barra.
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
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) $sair(401, IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.']));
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
$theme = in_array((string)($_SESSION['layout_tema'] ?? ''), ['kinea', 'azul', 'verde', 'cinza'], true) ? (string)$_SESSION['layout_tema'] : 'kinea';
session_write_close();
require_once dirname(__DIR__) . '/components/grid_local.php';
$podeExportar = false;
foreach (array_unique(array_merge([$menu], HistoricoAlteracoes::TABELAS[$tabela])) as $m) if (!empty(PermissaoTransacao::obter($m)['pode_exportar_excel'])) $podeExportar = true;
$fmtData = $idioma === 'en' ? 'm/d/Y H:i:s' : 'd/m/Y H:i:s';
$rows = []; $n = 0;
foreach ($eventos as $ev) {
    $n++;
    $ts = strtotime($ev['data']) ?: time();
    $op = $ops[$ev['op']] ?? $ev['op'];
    $usuario = $ev['usuario'] !== '' ? $ev['usuario'] : $semUsuario;
    foreach ($ev['itens'] as $i) {
        $de = mb_strimwidth($i['de'], 0, 2000, '…'); $para = mb_strimwidth($i['para'], 0, 2000, '…');
        $rows[] = ['attrs' => 'data-dia="' . $e(substr($ev['data'], 0, 10)) . '" data-campo="' . $e($i['campo']) . '" data-evento="' . $n . '"', 'cells' => [
            'DATA' => ['text' => date($fmtData, $ts), 'sort' => date('Y-m-d H:i:s', $ts) . sprintf('%06d', $n)],
            'OPERACAO' => ['text' => $op, 'html' => '<span class="hr-op ' . $e($ev['op']) . '">' . $e($op) . '</span>'],
            'USUARIO' => ['text' => $usuario],
            'ORIGEM' => ['text' => (string)$ev['origem'], 'title' => (string)$ev['origem']],
            'CAMPO' => ['text' => $rotulo($i['campo']), 'title' => $i['campo']],
            'ANTES' => ['text' => $de, 'html' => '<span class="hr-de">' . $e($de) . '</span>', 'title' => $de],
            'DEPOIS' => ['text' => $para, 'html' => '<span class="hr-para">' . $e($para) . '</span>', 'title' => $para],
        ]];
    }
}
$txtDe = $t('filtro.de', ['pt' => 'De', 'en' => 'From', 'es' => 'Desde']); $txtAte = $t('filtro.ate', ['pt' => 'Até', 'en' => 'To', 'es' => 'Hasta']);
$txtExp = $t('exportar', ['pt' => 'Exportar', 'en' => 'Export', 'es' => 'Exportar']);
$extras = '<span class="hr-periodo"><input type="date" class="form-control form-control-sm" id="hrDe" title="' . $e($txtDe) . '" aria-label="' . $e($txtDe) . '"><span class="text-muted">–</span><input type="date" class="form-control form-control-sm" id="hrAte" title="' . $e($txtAte) . '" aria-label="' . $e($txtAte) . '"></span>'
    . '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" id="hrExportar"' . ($podeExportar ? '' : ' disabled data-permission-locked="1"') . ' title="' . $e($podeExportar ? $txtExp : $t('exportar_negado', ['pt' => 'Perfil sem permissão para exportar.', 'en' => 'Your profile cannot export.', 'es' => 'Su perfil no puede exportar.'])) . '" aria-label="' . $e($txtExp) . '"><i class="bi bi-file-earmark-excel"></i></button>';
$titulo = $t('titulo', ['pt' => 'Histórico de alterações', 'en' => 'Change history', 'es' => 'Historial de cambios']);
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($titulo) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>
.hr{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.hr .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}
.hr-periodo{display:inline-flex;align-items:center;gap:4px}.hr-periodo .form-control{width:135px;height:30px;padding:2px 6px;font-size:12px}
.hr-op{border-radius:10px;padding:1px 8px;font-size:11px;background:var(--gp-border, #e1e1d8);white-space:nowrap}.hr-op.INCLUIR{background:#dff2e7;color:#226b40}.hr-op.EXCLUIR{background:#fde4e1;color:#a5281b}.hr-op.ALTERAR{background:#e6eefc;color:#2a4f9a}
.hr-de{color:#a5281b;text-decoration:line-through;text-decoration-color:rgba(165,40,27,.35)}.hr-para{color:#226b40}
.hr-grid td[data-column="ANTES"],.hr-grid td[data-column="DEPOIS"]{white-space:pre-line}
</style></head>
<body data-transacao="historico_registro"><main class="hr">
<div class="mb-2 text-muted small"><?= $e($t('aviso', ['pt' => 'Registro automático de inclusões, alterações e exclusões, de qualquer origem. Começa na ativação do histórico (migração 359).', 'en' => 'Automatic record of creations, changes and deletions from any source. It starts when history was activated (migration 359).', 'es' => 'Registro automático de inclusiones, cambios y exclusiones de cualquier origen. Comienza con la activación del historial (migración 359).'])) ?> · <?= $e($t('registro', ['pt' => 'Registro', 'en' => 'Record', 'es' => 'Registro'])) ?> <?= $e($id) ?> · <span id="hrTotal"></span> <small id="hrExpMsg" role="status"></small></div>
<?php greenPortalGridLocal([
    'transaction' => 'historico_registro', 'fragment_class' => 'hr-grid', 'id' => 'historicoRegistroGrid',
    'columns' => [
        'DATA' => ['label' => $t('col.data', ['pt' => 'Data/hora', 'en' => 'Date/time', 'es' => 'Fecha/hora']), 'width' => '150px'],
        'OPERACAO' => ['label' => $t('col.operacao', ['pt' => 'Operação', 'en' => 'Operation', 'es' => 'Operación']), 'filter' => 'select', 'width' => '115px'],
        'USUARIO' => ['label' => $t('col.usuario', ['pt' => 'Usuário', 'en' => 'User', 'es' => 'Usuario']), 'filter' => 'select', 'width' => '170px'],
        'ORIGEM' => ['label' => $t('col.origem', ['pt' => 'Origem', 'en' => 'Source', 'es' => 'Origen']), 'filter' => 'select', 'width' => '150px'],
        'CAMPO' => ['label' => $t('col.campo', ['pt' => 'Campo', 'en' => 'Field', 'es' => 'Campo']), 'filter' => 'select', 'width' => '170px'],
        'ANTES' => ['label' => $t('col.de', ['pt' => 'Antes', 'en' => 'Before', 'es' => 'Antes'])],
        'DEPOIS' => ['label' => $t('col.para', ['pt' => 'Depois', 'en' => 'After', 'es' => 'Después'])],
    ],
    'rows' => $rows, 'default_sort' => ['DATA', 'desc'], 'buttons' => ['columns' => true], 'extras' => $extras, 'page_size' => 50,
    'empty' => $t('vazio', ['pt' => 'Nenhuma alteração registrada para este registro desde a ativação do histórico.', 'en' => 'No changes recorded for this record since history was activated.', 'es' => 'Ningún cambio registrado para este registro desde la activación del historial.']),
]); ?>
</main><?php greenPortalGridLocalScripts(); ?>
<script>
(function () {
  var sec = document.querySelector('.hr-grid'), de = document.getElementById('hrDe'), ate = document.getElementById('hrAte'), total = document.getElementById('hrTotal'),
      rot = <?= json_encode($t('total', ['pt' => '{n} evento(s)', 'en' => '{n} event(s)', 'es' => '{n} evento(s)']), JSON_UNESCAPED_UNICODE) ?>,
      campos = <?= json_encode(array_flip($camposUsados), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  // Período De/Até: filtro a mais do grid (grid-local.js v10); o total conta os eventos (data/usuário) das linhas filtradas
  function aplicar() {
    if (sec.gridLocalFiltroExtra) sec.gridLocalFiltroExtra(function (tr) { var d = tr.getAttribute('data-dia'); return (!de.value || d >= de.value) && (!ate.value || d <= ate.value); });
    contar();
  }
  function contar() {
    if (!sec.gridLocalFiltradas) return;
    var vistos = {}; sec.gridLocalFiltradas().forEach(function (tr) { vistos[tr.getAttribute('data-evento')] = 1; });
    total.textContent = rot.replace('{n}', Object.keys(vistos).length);
  }
  [de, ate].forEach(function (el) { el.addEventListener('change', aplicar); });
  sec.addEventListener('input', function () { setTimeout(contar, 0); }); sec.addEventListener('change', function () { setTimeout(contar, 0); });
  window.addEventListener('load', contar);
  // Excel pelo serviço com os filtros da tela (período e campo); o aviso sai aqui, sem janela do navegador
  var btnExp = document.getElementById('hrExportar'), msgExp = document.getElementById('hrExpMsg');
  btnExp.addEventListener('click', function () {
    var filtroCampo = sec.querySelector('[data-column-filter="CAMPO"]'), campo = filtroCampo && filtroCampo.value ? (campos[filtroCampo.value] || '') : '';
    var corpo = new URLSearchParams({ acao: 'exportar', de: de.value, ate: ate.value, campo: campo });
    btnExp.disabled = true; msgExp.className = 'text-muted'; msgExp.textContent = '…';
    fetch(window.location.href, { method: 'POST', body: corpo, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { msgExp.className = j.ok ? 'text-success' : 'text-danger'; msgExp.textContent = j.mensagem || ''; })
      .catch(function () { msgExp.className = 'text-danger'; msgExp.textContent = <?= json_encode($t('exportar_erro', ['pt' => 'Não foi possível solicitar a exportação.', 'en' => 'The export could not be requested.', 'es' => 'No fue posible solicitar la exportación.']), JSON_UNESCAPED_UNICODE) ?>; })
      .then(function () { btnExp.disabled = false; });
  });
}());
</script></body></html>
