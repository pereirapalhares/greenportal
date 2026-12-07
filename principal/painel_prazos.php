<?php
declare(strict_types=1);

/*
 * Próximos prazos (ícone da barra lateral): o que está sob a responsabilidade do usuário e vence nos próximos 30 dias
 * ou já venceu (até 1 ano), de todos os módulos — requisitos, licenças, medições, planos de ação de NC, tarefas,
 * responsabilidades e avaliações de fornecedor. Dados: vw_painel_prazos (migração 290) via classes/PainelLateralService.php.
 * Cada item abre o registro em popup (90% da tela, sempre na frente).
 * 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação); os cartões
 * Atrasados / Vencem hoje / Próximos filtram o grid; Abrir na barra (linha selecionada) ou duplo clique.
 */

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PainelLateralService.php';

try { $pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION); } catch (Throwable) { http_response_code(503); exit('Banco de dados indisponível.'); }
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
$idioma = in_array((string)($_SESSION['idioma'] ?? 'pt'), ['pt', 'en', 'es'], true) ? (string)$_SESSION['idioma'] : 'pt';
$L = static fn(string $pt, string $en, string $es): string => ['pt' => $pt, 'en' => $en, 'es' => $es][$idioma];
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$itens = (new PainelLateralService($pdo, (int)$_SESSION['usuario']['codusuario']))->prazos();
session_write_close();

$grupos = ['ATRASADO' => [], 'HOJE' => [], 'PROXIMO' => []];
foreach ($itens as $i) $grupos[$i['SITUACAO']][] = $i;
$titulos = [
    'ATRASADO' => [$L('Atrasados', 'Overdue', 'Atrasados'), 'bi-exclamation-triangle', 'atrasado'],
    'HOJE' => [$L('Vencem hoje', 'Due today', 'Vencen hoy'), 'bi-alarm', 'hoje'],
    'PROXIMO' => [$L('Próximos 30 dias', 'Next 30 days', 'Próximos 30 días'), 'bi-calendar-week', 'proximo'],
];
$data = static function (?string $d) use ($idioma): string { if (!$d) return ''; $t = strtotime($d); return $t ? date($idioma === 'en' ? 'm/d/Y' : 'd/m/Y', $t) : ''; };
$dias = static function (?string $d) use ($L): string {
    if (!$d) return ''; $n = (int)floor((strtotime(substr($d, 0, 10)) - strtotime(date('Y-m-d'))) / 86400);
    if ($n === 0) return $L('hoje', 'today', 'hoy');
    return $n < 0 ? sprintf($L('há %d dia(s)', '%d day(s) ago', 'hace %d día(s)'), -$n) : sprintf($L('em %d dia(s)', 'in %d day(s)', 'en %d día(s)'), $n);
};
require_once dirname(__DIR__) . '/components/grid_local.php';
$sinais = ['ATRASADO' => 'vencido', 'HOJE' => 'a-vencer', 'PROXIMO' => 'no-prazo'];
$abrirTxt = $L('Abrir', 'Open', 'Abrir');
$rows = [];
foreach ($itens as $i) {
    $tp = PainelLateralService::TIPOS_PRAZO[$i['TIPO']] ?? [[$idioma => $i['TIPO']], 'bi-dot'];
    $nomeTipo = (string)($tp[0][$idioma] ?? $tp[0]['pt'] ?? $i['TIPO']);
    $sit = (string)$i['SITUACAO'];
    $prazo = $data($i['PRAZO']);
    $acao = $i['LINK'] !== '' ? greenPortalGridLocalLinha('<button type="button" data-linha-acao="abrir" data-abrir="' . $e($i['LINK']) . '" data-titulo="' . $e($nomeTipo . ' - ' . $i['TITULO']) . '"></button>') : '';
    $rows[] = ['attrs' => 'data-grupo="' . $e($sit) . '"', 'cells' => [
        'SITUACAO' => ['text' => $titulos[$sit][0] ?? $sit, 'html' => '<span class="pz-sit pz-' . $e($titulos[$sit][2] ?? '') . '"><i class="bi ' . $e($titulos[$sit][1] ?? '') . ' me-1"></i>' . $e($titulos[$sit][0] ?? $sit) . '</span>', 'sort' => (string)array_search($sit, array_keys($titulos), true)],
        'PRAZO' => ['text' => $prazo . ' ' . $dias($i['PRAZO']), 'html' => greenPortalGridLocalPrazo($prazo, $sinais[$sit] ?? '') . ' <small class="text-muted">' . $e($dias($i['PRAZO'])) . '</small>', 'sort' => substr((string)$i['PRAZO'], 0, 19)],
        'TIPO' => ['text' => $nomeTipo, 'html' => '<i class="bi ' . $e($tp[1]) . ' me-1"></i>' . $e($nomeTipo)],
        'ITEM' => ['text' => $i['TITULO'], 'html' => $e($i['TITULO']) . $acao, 'title' => $i['TITULO']],
        'DETALHE' => ['text' => $i['DETALHE'], 'title' => $i['DETALHE']],
    ]];
}
$extras = '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="abrir" disabled title="' . $e($abrirTxt) . '" aria-label="' . $e($abrirTxt) . '"><i class="bi bi-box-arrow-up-right"></i></button>'
    . '<a class="btn btn-sm btn-outline-secondary grid-crud-button" href="painel_calendario.php" title="' . $e($L('Calendário', 'Calendar', 'Calendario')) . '" aria-label="' . $e($L('Calendário', 'Calendar', 'Calendario')) . '"><i class="bi bi-calendar3"></i></a>';
$foco = ($_GET['foco'] ?? '') === 'hoje' ? ['HOJE', $titulos['HOJE'][0]] : ['', ''];
?>
<!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $e($L('Próximos prazos', 'Upcoming deadlines', 'Próximos plazos')) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>.page{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.page .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}
.hint{color:var(--gp-muted)}.pz-chips{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0 8px}.pz-chip{border:1px solid var(--gp-border,#e1e1d8);border-radius:16px;background:#fff;padding:3px 12px;font-size:12px;display:inline-flex;align-items:center;gap:6px}
.pz-chip.ativo{outline:2px solid var(--gp-primary,#062143)}.pz-chip strong{font-size:13px}.pz-atrasado{color:#b42318}.pz-hoje{color:#a86b00}.pz-proximo{color:#226b40}.pz-sit{white-space:nowrap;font-weight:600}</style></head>
<body data-transacao="painel_prazos"><main class="page">
<h5 class="mb-1"><i class="bi bi-alarm me-2"></i><?= $e($L('Próximos prazos', 'Upcoming deadlines', 'Próximos plazos')) ?></h5>
<div class="hint small"><?= $e($L('O que está sob a sua responsabilidade e vence nos próximos 30 dias ou já venceu.', 'What is under your responsibility and is due in the next 30 days or is already overdue.', 'Lo que está bajo su responsabilidad y vence en los próximos 30 días o ya venció.')) ?></div>
<div class="pz-chips"><?php foreach ($titulos as $sit => [$tt, $ic, $cls]): ?><button type="button" class="pz-chip pz-<?= $cls ?>" data-pz-grupo="<?= $e($sit) ?>" data-pz-rotulo="<?= $e($tt) ?>"><i class="bi <?= $ic ?>"></i><?= $e($tt) ?> <strong><?= count($grupos[$sit]) ?></strong></button><?php endforeach; ?></div>
<?php greenPortalGridLocal([
    'transaction' => 'painel_prazos', 'fragment_class' => 'pz-grid', 'id' => 'prazosGrid',
    'columns' => [
        'SITUACAO' => ['label' => $L('Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '150px'],
        'PRAZO' => ['label' => $L('Prazo', 'Due', 'Plazo'), 'width' => '170px'],
        'TIPO' => ['label' => $L('Tipo', 'Type', 'Tipo'), 'filter' => 'select', 'width' => '190px'],
        'ITEM' => ['label' => $L('Item', 'Item', 'Ítem')],
        'DETALHE' => ['label' => $L('Detalhe', 'Detail', 'Detalle')],
    ],
    'rows' => $rows, 'default_sort' => ['PRAZO', 'asc'], 'buttons' => ['columns' => true], 'extras' => $extras, 'double_click_action' => 'abrir',
    'initial_group' => $foco,
    'empty' => $L('Nenhum prazo próximo. Quando um item sob sua responsabilidade estiver perto de vencer, ele aparece aqui.', 'No upcoming deadlines. When an item under your responsibility is close to its due date, it shows here.', 'Ningún plazo próximo. Cuando un ítem bajo su responsabilidad esté por vencer, aparecerá aquí.'),
]); ?>
</main><?php greenPortalGridLocalScripts(); ?>
<script src="../assets/js/painel-lateral.js?v=2"></script>
<script>
(function () {
  // Cartões: filtram o grid pela situação (clicar de novo limpa); o "×" da barra também limpa
  var sec = document.querySelector('.pz-grid'), chips = [].slice.call(document.querySelectorAll('[data-pz-grupo]'));
  function marcar(v) { chips.forEach(function (c) { c.classList.toggle('ativo', c.getAttribute('data-pz-grupo') === v); }); }
  chips.forEach(function (c) {
    c.addEventListener('click', function () {
      var v = c.classList.contains('ativo') ? '' : c.getAttribute('data-pz-grupo');
      sec.dispatchEvent(new CustomEvent('grid-local-grupo', { detail: { valor: v, rotulo: c.getAttribute('data-pz-rotulo') } })); marcar(v);
    });
  });
  sec.addEventListener('click', function (ev) { if (ev.target.closest('.grid-local-grupo-aviso')) marcar(''); });
  marcar(<?= json_encode($foco[0]) ?>);
}());
</script></body></html>
