<?php
declare(strict_types=1);

/*
 * Transação: Assinaturas de documentos (ASSINATURAS_DOCUMENTOS) — migração 444, visualizador único, entrega 8 (assinatura eletrônica
 * interna). Lista os pedidos de assinatura: os que estão esperando a sua assinatura, os que você assinou, os que você pediu e — com
 * "Visualizar" nesta transação — todos da empresa, com CSV. Clicar numa linha abre o documento no visualizador (janela do portal),
 * onde se assina, recusa, acompanha, baixa o PDF assinado e verifica. Dados: api/visualizador_assinatura.php action=painel.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorAssinatura.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
// Migração 446: a tela é uma aba da Pesquisa de documentos (?aba=1 = dentro da aba, sem o título). Aberta direto, vai para a aba
// (só quem tem a Pesquisa de documentos; os demais continuam vendo a tela sozinha).
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
$embutida = (string)($_GET['aba'] ?? '') === '1';
if (!$embutida && !empty(PermissaoTransacao::obter('BUSCA_DOCUMENTOS')['pode_visualizar'])) { header('Location: busca_documentos.php?aba=assinaturas'); exit; }
$perm = VisualizadorAssinatura::permissoes();
$idioma = IdiomaService::idioma();
session_write_close();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('assinaturas_documentos.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$T = [
    'titulo' => $x('titulo', 'Assinaturas de documentos', 'Document signatures', 'Firmas de documentos'),
    'subtitulo' => $x('subtitulo', 'Pedidos de assinatura eletrônica interna. Clique numa linha para abrir o documento: lá você assina, acompanha, baixa o PDF assinado e verifica.', 'Internal electronic signature requests. Click a row to open the document: there you sign, follow, download the signed PDF and verify.', 'Pedidos de firma electrónica interna. Haga clic en una fila para abrir el documento: allí firma, sigue, descarga el PDF firmado y verifica.'),
    'A_ASSINAR' => $x('a_assinar', 'Para eu assinar', 'For me to sign', 'Para que yo firme'),
    'ASSINADOS' => $x('assinados', 'Já assinei', 'Already signed', 'Ya firmé'),
    'SOLICITADOS' => $x('solicitados', 'Pedidos por mim', 'Requested by me', 'Pedidos por mí'),
    'TODOS' => $x('todos', 'Todos', 'All', 'Todos'),
    'buscar' => $x('buscar', 'Filtrar por documento, código ou pessoa…', 'Filter by document, code or person…', 'Filtrar por documento, código o persona…'),
    'csv' => $x('csv', 'Exportar CSV', 'Export CSV', 'Exportar CSV'),
    'codigo' => $x('codigo', 'Código', 'Code', 'Código'),
    'documento' => $x('documento', 'Documento', 'Document', 'Documento'),
    'contexto' => $x('contexto', 'Contexto', 'Context', 'Contexto'),
    'situacao' => $x('situacao', 'Situação', 'Status', 'Situación'),
    'assinaturas' => $x('assinaturas', 'Assinaturas', 'Signatures', 'Firmas'),
    'pedido_por' => $x('pedido_por', 'Pedido por', 'Requested by', 'Pedido por'),
    'pedido_em' => $x('pedido_em', 'Pedido em', 'Requested on', 'Pedido el'),
    'prazo' => $x('prazo', 'Prazo', 'Due', 'Plazo'),
    'concluido_em' => $x('concluido_em', 'Concluído em', 'Completed on', 'Concluido el'),
    'meu_papel' => $x('meu_papel', 'Meu papel', 'My role', 'Mi rol'),
    'atrasado' => $x('atrasado', 'Atrasado', 'Overdue', 'Atrasado'),
    'PREPARANDO' => $x('sit_preparando', 'Preparando', 'Preparing', 'Preparando'),
    'EM_ANDAMENTO' => $x('sit_em_andamento', 'Em andamento', 'In progress', 'En curso'),
    'FINALIZANDO' => $x('sit_finalizando', 'Finalizando', 'Finishing', 'Finalizando'),
    'CONCLUIDO' => $x('sit_concluido', 'Assinado', 'Signed', 'Firmado'),
    'RECUSADO' => $x('sit_recusado', 'Recusado', 'Declined', 'Rechazado'),
    'CANCELADO' => $x('sit_cancelado', 'Cancelado', 'Cancelled', 'Cancelado'),
    'ERRO' => $x('sit_erro', 'Erro', 'Error', 'Error'),
    'ELABOROU' => $x('papel_elaborou', 'Elaborou', 'Prepared', 'Elaboró'),
    'REVISOU' => $x('papel_revisou', 'Revisou', 'Reviewed', 'Revisó'),
    'APROVOU' => $x('papel_aprovou', 'Aprovou', 'Approved', 'Aprobó'),
    'CIENTE' => $x('papel_ciente', 'Ciente', 'Acknowledged', 'Enterado'),
    'vazio' => $x('vazio', 'Nenhum pedido nesta lista.', 'No requests in this list.', 'Ningún pedido en esta lista.'),
    'carregando' => $x('carregando', 'Carregando...', 'Loading...', 'Cargando...'),
    'erro' => $x('erro', 'Não foi possível carregar agora.', 'Could not load right now.', 'No fue posible cargar ahora.'),
    'sem_migracao' => $x('sem_migracao', 'A assinatura interna ainda não foi instalada nesta empresa (migração 444).', 'Internal signature is not installed in this company yet (migration 444).', 'La firma interna aún no fue instalada en esta empresa (migración 444).'),
    'ajuda' => $x('ajuda', 'Ajuda', 'Help', 'Ayuda'),
    'total' => $x('total', '{n} pedido(s)', '{n} request(s)', '{n} pedido(s)'),
];
$filtros = ['A_ASSINAR', 'ASSINADOS', 'SOLICITADOS'];
if ($perm['ver_todas']) $filtros[] = 'TODOS';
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
<body data-transacao="ASSINATURAS_DOCUMENTOS">
<main class="dp cd">
    <header class="cd-topo"<?= $embutida ? ' hidden' : '' ?>>
        <div class="cd-titulo"><span class="cd-icone" aria-hidden="true"><i class="bi bi-pen"></i></span><div><h1><?= $h($T['titulo']) ?></h1><p><?= $h($T['subtitulo']) ?></p></div></div>
    </header>
<?php
// 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, Colunas, paginação);
// os filtros da lista ficam na barra; Abrir na barra (linha selecionada) ou duplo clique
$txtAbrir = IdiomaService::t('home.abrir', ['pt' => 'Abrir', 'en' => 'Open', 'es' => 'Abrir']);
$botaoAbrir = '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="abrir" disabled title="' . $h($txtAbrir) . '" aria-label="' . $h($txtAbrir) . '"><i class="bi bi-box-arrow-up-right"></i></button>';
$grupoFiltros = '<span class="btn-group btn-group-sm dp-filtros" role="group">';
foreach ($filtros as $i => $f) $grupoFiltros .= '<button type="button" class="btn btn-outline-success' . ($i === 0 ? ' active' : '') . '" data-ad-filtro="' . $h($f) . '">' . $h($T[$f]) . '</button>';
$grupoFiltros .= '</span>';
$botaoCsv = '<button type="button" class="btn btn-sm btn-outline-secondary grid-crud-button" data-ad-csv title="' . $h($T['csv']) . '" aria-label="' . $h($T['csv']) . '"><i class="bi bi-filetype-csv"></i></button>';
greenPortalGridLocal([
    'transaction' => 'ASSINATURAS_DOCUMENTOS', 'fragment_class' => 'ad-grid', 'id' => 'assinaturasGrid', 'rows' => [],
    'columns' => [
        'CODIGO' => ['label' => $T['codigo'], 'width' => '110px'], 'DOCUMENTO' => ['label' => $T['documento']],
        'SITUACAO' => ['label' => $T['situacao'], 'filter' => 'select', 'width' => '120px'], 'ASSINATURAS' => ['label' => $T['assinaturas'], 'filter' => 'none', 'width' => '110px'],
        'PAPEL' => ['label' => $T['meu_papel'], 'filter' => 'select', 'width' => '110px'], 'PEDIDO_POR' => ['label' => $T['pedido_por'], 'filter' => 'select', 'width' => '140px'],
        'PEDIDO_EM' => ['label' => $T['pedido_em'], 'width' => '100px'], 'PRAZO' => ['label' => $T['prazo'], 'width' => '100px'], 'CONCLUIDO_EM' => ['label' => $T['concluido_em'], 'width' => '125px'],
    ],
    'buttons' => ['columns' => true], 'extras' => $botaoAbrir . $botaoCsv . $grupoFiltros, 'double_click_action' => 'abrir', 'empty' => $T['carregando'],
]);
?>
</main>
<?php greenPortalGridLocalScripts(); ?>
<script>window.AD = <?= json_encode(['api' => 'api/visualizador_assinatura.php', 'idioma' => $idioma, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/js/documentos-painel.js?v=1"></script>
<script src="../assets/js/assinaturas-documentos.js?v=4"></script>
</body>
</html>
