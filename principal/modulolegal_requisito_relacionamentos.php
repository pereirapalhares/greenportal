<?php
declare(strict_types=1);
/*
 * Requisitos legais › Relacionamentos do requisito (08/12/2026; Ajuda: migração 453).
 * Popup (iframe, 90% de quem chamou) aberto pela seta (›) do grid de Requisitos legais — a seta só aparece quando o requisito
 * tem algo relacionado (api/requisito_associacoes.php?acao=qtd). Mostra num grid padrão (components/grid_local.php: barra com
 * Ajuda da transação modulolegal_requisito_relacionamentos, Buscar no grid, filtro e ordenação por coluna, paginação) tudo
 * o que está ligado ao requisito (lei × unidade): classes/RequisitoRelacionamentos.php. Resumo por tipo no topo (clique filtra).
 * Só consulta; cada item abre a sua tela (associação, texto da lei, arquivos, resultado da IA, grupos de leis...).
 */
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/RequisitoRelacionamentos.php';
require_once dirname(__DIR__) . '/components/grid_local.php';

const RR_TRANSACAO = 'modulolegal_requisito_relacionamentos';
$X = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('requisito.rel.tela.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit($h($X('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired.', 'Su sesión expiró.'))); }
$pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit($h($X('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired.', 'Su sesión expiró.'))); }
if (empty(PermissaoTransacao::obter('REQUISITOS_LEGAIS')['pode_visualizar'])) { http_response_code(403); exit($h($X('sem_permissao', 'Sem permissão em Requisitos legais.', 'No permission in Legal requirements.', 'Sin permiso en Requisitos legales.'))); }
$leg = max(0, (int)($_GET['leg'] ?? 0)); $unid = (int)($_GET['unid'] ?? -1);
$idioma = IdiomaService::idioma();
$d = ['codigo' => '', 'unidade' => '', 'assunto' => '', 'secoes' => [], 'encontrado' => false];
$erro = '';
if ($leg > 0 && $unid >= 0) { try { $d = RequisitoRelacionamentos::dados($pdo, $leg, $unid); } catch (Throwable $e) { error_log('[requisito_relacionamentos tela] ' . $e->getMessage()); $erro = $X('erro', 'Não foi possível carregar os relacionamentos.', 'Could not load the relationships.', 'No fue posible cargar las relaciones.'); } }
else $erro = $X('invalido', 'Requisito inválido.', 'Invalid requirement.', 'Requisito inválido.');

$linhas = []; $resumo = [];
foreach ($d['secoes'] as $s) {
    $resumo[] = ['chave' => $s['chave'], 'rotulo' => $s['rotulo'], 'icone' => $s['icone'], 'n' => count($s['itens'])];
    foreach ($s['itens'] as $i) {
        $acoes = '';
        foreach ([['abrir', 'bi-box-arrow-up-right', $X('abrir', 'Abrir', 'Open', 'Abrir')], ['ver', 'bi-eye', $X('ver', 'Visualizar', 'View', 'Ver')], ['arquivos', 'bi-folder2-open', $X('arquivos', 'Arquivos', 'Files', 'Archivos')]] as [$k, $ic, $dica])
            if (($i[$k] ?? '') !== '') $acoes .= '<button type="button" class="btn btn-sm btn-link rr-acao" data-rr-url="' . $h($i[$k]) . '" data-rr-titulo="' . $h(($i['titulo'] ?? '') !== '' ? $i['titulo'] : $s['rotulo'] . ' — ' . $i['nome']) . '" title="' . $h($dica) . '" aria-label="' . $h($dica) . '"><i class="bi ' . $ic . '"></i></button>';
        $linhas[] = ['cells' => [
            'SECAO' => ['text' => $s['rotulo'], 'html' => '<i class="bi ' . $h($s['icone']) . ' me-1"></i>' . $h($s['rotulo'])],
            'ITEM' => ['text' => $i['nome']],
            'DETALHE' => ['text' => $i['detalhe']],
            'SITUACAO' => ['text' => $i['situacao']],
            'DATA' => ['text' => $i['data'] !== '' ? (preg_match('/^(\d{4})-(\d{2})-(\d{2})(.*)$/', $i['data'], $m) ? ($idioma === 'en' ? $m[2] . '/' . $m[3] . '/' . $m[1] : $m[3] . '/' . $m[2] . '/' . $m[1]) . $m[4] : $i['data']) : '', 'sort' => $i['data']],
            'RESP' => ['text' => $i['responsavel']],
        ], 'actions' => $acoes];
    }
}
$titulo = $X('titulo', 'Relacionamentos do requisito', 'Requirement relationships', 'Relaciones del requisito');
$tituloPop = $titulo . ($d['codigo'] !== '' ? ' — ' . $d['codigo'] : '') . ($d['assunto'] !== '' ? ' · ' . mb_strimwidth($d['assunto'], 0, 110, '…', 'UTF-8') : '') . ($d['unidade'] !== '' ? ' · ' . $d['unidade'] : '');
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>" data-popup-cheio><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($tituloPop) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>
body{display:flex;flex-direction:column;padding:10px 12px;gap:8px;background:#fff}html,body{height:100%!important;overflow:hidden!important}
.rr-sub{flex:0 0 auto;font-size:11px;color:var(--gp-muted,#5f6878)}
.rr-resumo{flex:0 0 auto;display:flex;flex-wrap:wrap;gap:6px}
.rr-chip{display:inline-flex;align-items:center;gap:5px;border:1px solid var(--gp-border,#e1e1d8);background:#fff;border-radius:999px;padding:2px 10px;font-size:11px;color:var(--gp-primary,#062143);cursor:pointer}
.rr-chip b{min-width:18px;height:18px;line-height:18px;border-radius:9px;background:#2e7d4f;color:#fff;font-size:10px;text-align:center;padding:0 5px}
.rr-chip.zero{color:#8a8f98;background:#f4f5f7;cursor:default}.rr-chip.zero b{background:#adb5bd}
.rr-chip.ativo{background:var(--gp-soft,#e2f3fa);border-color:var(--gp-accent,#39bae5)}
.rr-nota{flex:0 0 auto;font-size:10.5px;color:var(--gp-muted,#5f6878)}
.setup-fragment.grid-local-fragment{height:auto!important;flex:1 1 0!important;min-height:0!important;display:flex;flex-direction:column;margin:0;overflow:hidden!important;padding:0!important;background:transparent}
.grid-local-fragment>.crud-toolbar,.grid-local-fragment>.grid-pagination,.grid-local-fragment>.alert{flex:0 0 auto}
.grid-local-fragment .menu-grid-form{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}.grid-local-fragment .menu-grid-scroll{flex:1 1 auto;min-height:0;max-height:none!important;overflow:auto!important}
.grid-local-fragment .menu-batch-grid thead th{position:sticky;top:0;z-index:1}
#rrGrid{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
#rrGrid td{white-space:normal}.rr-acao{padding:0 4px;color:var(--gp-primary,#062143)}.rr-acao:hover{color:var(--gp-accent,#39bae5)}
.crud-toolbar button:disabled{pointer-events:auto!important;cursor:default!important}
</style></head><body class="gp-pagina" data-transacao="<?= RR_TRANSACAO ?>">
<div class="rr-sub"><?= $h($X('explica', 'Tudo o que está ligado a este requisito (a lei nesta unidade). Clique num tipo para filtrar; os botões da linha abrem cada item.', 'Everything linked to this requirement (the law at this unit). Click a type to filter; the row buttons open each item.', 'Todo lo vinculado a este requisito (la ley en esta unidad). Haga clic en un tipo para filtrar; los botones de la fila abren cada ítem.')) ?></div>
<?php if ($erro !== ''): ?><div class="alert alert-warning py-1 px-2 mb-0" style="font-size:12px"><?= $h($erro) ?></div><?php endif; ?>
<div class="rr-resumo" data-rr-resumo>
  <span class="rr-chip ativo" data-rr-filtro=""><i class="bi bi-collection"></i><?= $h($X('todos', 'Todos', 'All', 'Todos')) ?> <b><?= count($linhas) ?></b></span>
  <?php foreach ($resumo as $r): ?><span class="rr-chip<?= $r['n'] ? '' : ' zero' ?>" data-rr-filtro="<?= $h($r['rotulo']) ?>"<?= $r['n'] ? '' : ' title="' . $h($X('nada_tipo', 'Nada deste tipo ligado ao requisito.', 'Nothing of this type linked.', 'Nada de este tipo vinculado.')) . '"' ?>><i class="bi <?= $h($r['icone']) ?>"></i><?= $h($r['rotulo']) ?> <b><?= (int)$r['n'] ?></b></span><?php endforeach; ?>
</div>
<?php greenPortalGridLocal([
    'transaction' => RR_TRANSACAO, 'id' => 'rrGrid', 'fragment_class' => 'rr-grid',
    'columns' => [
        'SECAO' => ['label' => $X('col_tipo', 'Tipo', 'Type', 'Tipo'), 'filter' => 'select', 'width' => '190px'],
        'ITEM' => ['label' => $X('col_item', 'Item', 'Item', 'Ítem'), 'filter' => 'text', 'width' => '24%'],
        'DETALHE' => ['label' => $X('col_detalhe', 'Detalhe', 'Detail', 'Detalle'), 'filter' => 'text'],
        'SITUACAO' => ['label' => $X('col_situacao', 'Situação', 'Status', 'Situación'), 'filter' => 'text', 'width' => '160px'],
        'DATA' => ['label' => $X('col_data', 'Data', 'Date', 'Fecha'), 'filter' => 'none', 'width' => '110px'],
        'RESP' => ['label' => $X('col_resp', 'Responsável / origem', 'Responsible / source', 'Responsable / origen'), 'filter' => 'text', 'width' => '170px'],
    ],
    'actions_label' => $X('col_acoes', 'Abrir', 'Open', 'Abrir'),
    'rows' => $linhas,
    'empty' => $X('vazio', 'Nada relacionado a este requisito.', 'Nothing related to this requirement.', 'Nada relacionado con este requisito.'),
    'default_sort' => [],
    'buttons' => ['reload' => true, 'columns' => true],
    'cell_boxes' => false,
]); ?>
<div class="rr-nota"><i class="bi bi-info-circle me-1"></i><?= $h($X('nota_nc', 'Não conformidades e auditorias ainda não têm ligação com a lei no sistema, por isso não aparecem aqui.', 'Nonconformities and audits are not yet linked to laws in the system, so they do not appear here.', 'No conformidades y auditorías aún no están vinculadas a leyes en el sistema, por eso no aparecen aquí.')) ?></div>
<?php greenPortalGridLocalScripts(); ?>
<script src="../assets/js/ajuda-transacao.js?v=1"></script>
<script>
(function () {
    'use strict';
    var titulo = <?= json_encode($tituloPop, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    // título do popup que contém esta tela (lei, assunto e unidade)
    try { var fe = window.frameElement, mod = fe && fe.closest('.modal'), tit = mod && mod.querySelector('[data-popup-transacao-title], .modal-title'); if (tit) tit.textContent = titulo; } catch (e) {}
    function host() { try { return window.top && window.top.GreenPortalPopups ? window.top : (window.parent && window.parent.GreenPortalPopups ? window.parent : null); } catch (e) { return null; } }
    var base = (function () { try { return String((window.top || window).greenPortalBaseUrl || ''); } catch (e) { return ''; } })();
    function abs(u) { u = String(u || ''); if (u.charAt(0) === '/' && base && u.indexOf(base + '/') !== 0) u = base + u; try { return new URL(u, window.location.href).toString(); } catch (e) { return u; } }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-rr-url]');
        if (b) {
            ev.preventDefault(); ev.stopPropagation();
            var url = abs(b.getAttribute('data-rr-url')), t = b.getAttribute('data-rr-titulo') || '', h = host();
            if (h && h.jQuery) { var op = { titulo: t, conteudo: h.jQuery('<iframe>', { title: t, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url), redimensionavel: true };
                if (typeof h.GreenPortalPopups.transacaoIndependente === 'function') h.GreenPortalPopups.transacaoIndependente(op); else h.GreenPortalPopups.transacao(op); }
            else window.open(url, '_blank');
            return;
        }
        var c = ev.target.closest('[data-rr-filtro]');
        if (c && !c.classList.contains('zero')) {
            var sel = document.querySelector('#rrGrid [data-column-filter="SECAO"]') || document.querySelector('[data-column-filter="SECAO"]');
            if (sel) { sel.value = c.getAttribute('data-rr-filtro'); sel.dispatchEvent(new Event('change', { bubbles: true })); sel.dispatchEvent(new Event('input', { bubbles: true })); }
            document.querySelectorAll('[data-rr-filtro]').forEach(function (x) { x.classList.toggle('ativo', x === c); });
        }
    }, true);
    // filtro de Tipo mudado à mão: acompanha o destaque do resumo
    document.addEventListener('change', function (ev) { if (ev.target && ev.target.matches('[data-column-filter="SECAO"]')) { var v = ev.target.value; document.querySelectorAll('[data-rr-filtro]').forEach(function (x) { x.classList.toggle('ativo', x.getAttribute('data-rr-filtro') === v); }); } });
    // duplo clique na linha abre o primeiro item da linha
    document.addEventListener('dblclick', function (ev) { var tr = ev.target.closest('#rrGrid tbody tr'); var b = tr && tr.querySelector('[data-rr-url]'); if (b) b.click(); });
}());
</script>
</body></html>
