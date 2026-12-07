<?php
declare(strict_types=1);

/*
 * Transação: Confirmações de leitura (LEITURA_DOCUMENTOS) — migração 443, visualizador único, entrega 7 (requisito VIS-12).
 * Lista as leituras de documentos: as que pediram a você (a ler e já lidas), as que você pediu e — com "Visualizar" nesta
 * transação — todas as da empresa, com a opção de agrupar por documento (quantos leram, quantos faltam, atrasados) e exportar
 * para CSV (evidência para auditoria). Clicar numa linha abre o documento no visualizador (janela do portal), onde se confirma a
 * leitura, se pede a leitura a mais pessoas e se cancela pedido. Dados: api/visualizador_leitura.php action=painel.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorLeitura.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
// Migração 446: a tela é uma aba da Pesquisa de documentos (?aba=1 = dentro da aba, sem o título). Aberta direto, vai para a aba
// (só quem tem a Pesquisa de documentos; os demais continuam vendo a tela sozinha).
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
$embutida = (string)($_GET['aba'] ?? '') === '1';
if (!$embutida && !empty(PermissaoTransacao::obter('BUSCA_DOCUMENTOS')['pode_visualizar'])) { header('Location: busca_documentos.php?aba=leituras'); exit; }
$perm = VisualizadorLeitura::permissoes();
$idioma = IdiomaService::idioma();
session_write_close();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('leituras_documentos.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$T = [
    'titulo' => $x('titulo', 'Confirmações de leitura', 'Read confirmations', 'Confirmaciones de lectura'),
    'subtitulo' => $x('subtitulo', 'Leituras de documentos pedidas pelo visualizador. Clique numa linha para abrir o documento: lá você confirma a leitura ou acompanha quem já leu.', 'Document readings requested through the viewer. Click a row to open the document: there you confirm the reading or follow who has read it.', 'Lecturas de documentos pedidas por el visualizador. Haga clic en una fila para abrir el documento: allí confirma la lectura o sigue quién ya leyó.'),
    'A_LER' => $x('a_ler', 'Para eu ler', 'For me to read', 'Para que yo lea'),
    'LIDAS' => $x('lidas', 'Já li', 'Already read', 'Ya leí'),
    'PEDIDAS' => $x('pedidas', 'Pedidas por mim', 'Requested by me', 'Pedidas por mí'),
    'TODAS' => $x('todas', 'Todas', 'All', 'Todas'),
    'agrupar' => $x('agrupar', 'Agrupar por documento', 'Group by document', 'Agrupar por documento'),
    'buscar' => $x('buscar', 'Filtrar por documento ou pessoa…', 'Filter by document or person…', 'Filtrar por documento o persona…'),
    'csv' => $x('csv', 'Exportar CSV', 'Export CSV', 'Exportar CSV'),
    'documento' => $x('documento', 'Documento', 'Document', 'Documento'),
    'contexto' => $x('contexto', 'Contexto', 'Context', 'Contexto'),
    'pessoa' => $x('pessoa', 'Pessoa', 'Person', 'Persona'),
    'situacao' => $x('situacao', 'Situação', 'Status', 'Situación'),
    'pedido_por' => $x('pedido_por', 'Pedido por', 'Requested by', 'Pedido por'),
    'pedido_em' => $x('pedido_em', 'Pedido em', 'Requested on', 'Pedido el'),
    'prazo' => $x('prazo', 'Prazo', 'Due', 'Plazo'),
    'lido_em' => $x('lido_em', 'Lido em', 'Read on', 'Leído el'),
    'paginas' => $x('paginas', 'Páginas percorridas', 'Pages viewed', 'Páginas recorridas'),
    'pedidos' => $x('pedidos', 'Pedidos', 'Requests', 'Pedidos'),
    'leram' => $x('leram', 'Leram', 'Read', 'Leyeron'),
    'faltam' => $x('faltam', 'Faltam', 'Missing', 'Faltan'),
    'atrasados' => $x('atrasados', 'Atrasados', 'Overdue', 'Atrasados'),
    'PENDENTE' => $x('sit_pendente', 'Falta ler', 'Not read yet', 'Falta leer'),
    'LIDO' => $x('sit_lido', 'Leu', 'Read', 'Leyó'),
    'CANCELADO' => $x('sit_cancelado', 'Cancelado', 'Cancelled', 'Cancelado'),
    'atrasado' => $x('atrasado', 'Atrasado', 'Overdue', 'Atrasado'),
    'vazio' => $x('vazio', 'Nenhuma leitura nesta lista.', 'No readings in this list.', 'Ninguna lectura en esta lista.'),
    'carregando' => $x('carregando', 'Carregando...', 'Loading...', 'Cargando...'),
    'erro' => $x('erro', 'Não foi possível carregar agora.', 'Could not load right now.', 'No fue posible cargar ahora.'),
    'sem_migracao' => $x('sem_migracao', 'A confirmação de leitura ainda não foi instalada nesta empresa (migração 443).', 'Read confirmation is not installed in this company yet (migration 443).', 'La confirmación de lectura aún no fue instalada en esta empresa (migración 443).'),
    'ajuda' => $x('ajuda', 'Ajuda', 'Help', 'Ayuda'),
    'total' => $x('total', '{n} leitura(s)', '{n} reading(s)', '{n} lectura(s)'),
    'total_doc' => $x('total_doc', '{n} documento(s)', '{n} document(s)', '{n} documento(s)'),
];
$filtros = ['A_LER', 'LIDAS', 'PEDIDAS'];
if ($perm['ver_todas']) $filtros[] = 'TODAS';
?><!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($T['titulo']) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<?php require_once dirname(__DIR__) . '/components/grid_local.php'; greenPortalGridLocalHead(); ?>
<link rel="stylesheet" href="../assets/css/comentarios-documentos.css?v=3">
<style>.dp{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.dp .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}.dp .grid-local-fragment[hidden]{display:none!important}
.dp .cd-topo{margin-bottom:6px}.dp-filtros .btn{white-space:nowrap}.dp td[data-column="DOCUMENTO"] .cd-ctx{margin-top:2px}
.cd-sit-lido,.cd-sit-concluido{background:#d1e7dd;color:#0f5132}.cd-sit-atrasado,.cd-sit-recusado,.cd-sit-erro{background:#f8d7da;color:#842029}.cd-sit-em_andamento,.cd-sit-preparando,.cd-sit-finalizando{background:#e0ecff;color:#1a3d7c}
.ld-agrupar{display:inline-flex;align-items:center;gap:5px;color:var(--gp-text, #062143);font-size:12px;white-space:nowrap}.ld-barra{display:inline-block;width:56px;height:6px;background:var(--gp-page, #f0f0e8);border-radius:3px;vertical-align:middle;margin-right:5px;overflow:hidden}.ld-barra span{display:block;height:100%;background:var(--gp-primary, #062143)}</style>
</head>
<body data-transacao="LEITURA_DOCUMENTOS">
<main class="dp cd">
    <header class="cd-topo"<?= $embutida ? ' hidden' : '' ?>>
        <div class="cd-titulo"><span class="cd-icone" aria-hidden="true"><i class="bi bi-person-check"></i></span><div><h1><?= $h($T['titulo']) ?></h1><p><?= $h($T['subtitulo']) ?></p></div></div>
    </header>
<?php
// 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, Colunas, paginação);
// os filtros da lista ficam na barra; Abrir na barra (linha selecionada) ou duplo clique
$txtAbrir = IdiomaService::t('home.abrir', ['pt' => 'Abrir', 'en' => 'Open', 'es' => 'Abrir']);
$botaoAbrir = '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="abrir" disabled title="' . $h($txtAbrir) . '" aria-label="' . $h($txtAbrir) . '"><i class="bi bi-box-arrow-up-right"></i></button>';
$grupoFiltros = '<span class="btn-group btn-group-sm dp-filtros" role="group">';
foreach ($filtros as $i => $f) $grupoFiltros .= '<button type="button" class="btn btn-outline-success' . ($i === 0 ? ' active' : '') . '" data-ld-filtro="' . $h($f) . '">' . $h($T[$f]) . '</button>';
$grupoFiltros .= '</span>';
$botaoCsv = '<button type="button" class="btn btn-sm btn-outline-secondary grid-crud-button" data-ld-csv title="' . $h($T['csv']) . '" aria-label="' . $h($T['csv']) . '"><i class="bi bi-filetype-csv"></i></button>';
$agrupar = '<label class="ld-agrupar" data-ld-agrupar-caixa hidden><input type="checkbox" class="form-check-input m-0" data-ld-agrupar> ' . $h($T['agrupar']) . '</label>';
greenPortalGridLocal([
    'transaction' => 'LEITURA_DOCUMENTOS', 'fragment_class' => 'ld-grid', 'id' => 'leiturasGrid', 'rows' => [],
    'columns' => [
        'DOCUMENTO' => ['label' => $T['documento']], 'PESSOA' => ['label' => $T['pessoa'], 'filter' => 'select', 'width' => '160px'],
        'SITUACAO' => ['label' => $T['situacao'], 'filter' => 'select', 'width' => '115px'], 'PEDIDO_POR' => ['label' => $T['pedido_por'], 'filter' => 'select', 'width' => '150px'],
        'PEDIDO_EM' => ['label' => $T['pedido_em'], 'width' => '100px'], 'PRAZO' => ['label' => $T['prazo'], 'width' => '100px'], 'LIDO_EM' => ['label' => $T['lido_em'], 'width' => '125px'],
    ],
    'buttons' => ['columns' => true], 'extras' => $botaoAbrir . $botaoCsv . $grupoFiltros . $agrupar, 'double_click_action' => 'abrir', 'empty' => $T['carregando'],
]);
// visão agrupada por documento (Pedidas por mim / Todas): segundo grid, mostrado quando "Agrupar por documento" está marcado
echo str_replace('<section ', '<section hidden ', (static function () use ($T, $botaoAbrir, $botaoCsv, $grupoFiltros, $agrupar): string { ob_start(); greenPortalGridLocal([
    'transaction' => 'LEITURA_DOCUMENTOS', 'fragment_class' => 'ld-grid-doc', 'id' => 'leiturasDocGrid', 'rows' => [],
    'columns' => [
        'DOCUMENTO' => ['label' => $T['documento']], 'PEDIDOS' => ['label' => $T['pedidos'], 'filter' => 'none', 'width' => '90px'],
        'LERAM' => ['label' => $T['leram'], 'filter' => 'none', 'width' => '90px'], 'FALTAM' => ['label' => $T['faltam'], 'filter' => 'none', 'width' => '90px'],
        'ATRASADOS' => ['label' => $T['atrasados'], 'filter' => 'none', 'width' => '90px'], 'PROGRESSO' => ['label' => '%', 'filter' => 'none', 'width' => '120px'],
    ],
    'extras' => $botaoAbrir . $botaoCsv . $grupoFiltros . $agrupar, 'double_click_action' => 'abrir', 'empty' => $T['carregando'],
]); return (string)ob_get_clean(); })());
?>
</main>
<?php greenPortalGridLocalScripts(); ?>
<script>window.LD = <?= json_encode(['api' => 'api/visualizador_leitura.php', 'idioma' => $idioma, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/js/documentos-painel.js?v=1"></script>
<script src="../assets/js/leituras-documentos.js?v=4"></script>
</body>
</html>
