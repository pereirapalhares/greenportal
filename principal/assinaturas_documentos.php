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
<link rel="stylesheet" href="../assets/css/design-system.css?v=3">
<link rel="stylesheet" href="../assets/css/comentarios-documentos.css?v=3">
<style>.cd-sit-concluido{background:#d1e7dd;color:#0f5132}.cd-sit-em_andamento,.cd-sit-preparando,.cd-sit-finalizando{background:#e0ecff;color:#1a3d7c}.cd-sit-recusado,.cd-sit-erro,.cd-sit-atrasado{background:#f8d7da;color:#842029}.cd-sit-cancelado{background:#e9ecef;color:#6c757d}.ad-cod{font-family:Consolas,monospace;white-space:nowrap}.ld-barra{display:inline-block;width:60px;height:6px;background:#eef2f0;border-radius:3px;vertical-align:middle;margin-right:5px;overflow:hidden}.ld-barra span{display:block;height:100%;background:#2f7d5b}</style>
</head>
<body>
<div class="cd">
    <header class="cd-topo"<?= $embutida ? ' hidden' : '' ?>>
        <div class="cd-titulo"><span class="cd-icone" aria-hidden="true"><i class="bi bi-pen"></i></span><div><h1><?= $h($T['titulo']) ?></h1><p><?= $h($T['subtitulo']) ?></p></div></div>
        <button type="button" class="btn btn-sm btn-outline-info" data-open-transacao-ajuda data-help-transaction="ASSINATURAS_DOCUMENTOS" title="<?= $h($T['ajuda']) ?>" aria-label="<?= $h($T['ajuda']) ?>"><i class="bi bi-question-circle" aria-hidden="true"></i></button>
    </header>
    <div class="cd-barra">
        <div class="btn-group btn-group-sm" role="group">
            <?php foreach ($filtros as $i => $f): ?><button type="button" class="btn btn-outline-success<?= $i === 0 ? ' active' : '' ?>" data-ad-filtro="<?= $f ?>"><?= $h($T[$f]) ?></button><?php endforeach; ?>
        </div>
        <input type="search" class="form-control form-control-sm cd-busca" data-ad-busca placeholder="<?= $h($T['buscar']) ?>" aria-label="<?= $h($T['buscar']) ?>">
        <span class="cd-total" data-ad-total></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-ad-csv><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i><?= $h($T['csv']) ?></button>
    </div>
    <div class="cd-tabela-caixa">
        <table class="cd-tabela">
            <thead><tr><th><?= $h($T['codigo']) ?></th><th><?= $h($T['documento']) ?></th><th><?= $h($T['situacao']) ?></th><th><?= $h($T['assinaturas']) ?></th><th><?= $h($T['meu_papel']) ?></th><th><?= $h($T['pedido_por']) ?></th><th><?= $h($T['pedido_em']) ?></th><th><?= $h($T['prazo']) ?></th><th><?= $h($T['concluido_em']) ?></th></tr></thead>
            <tbody data-ad-linhas><tr><td colspan="9" class="cd-msg"><?= $h($T['carregando']) ?></td></tr></tbody>
        </table>
    </div>
</div>
<script>window.AD = <?= json_encode(['api' => 'api/visualizador_assinatura.php', 'idioma' => $idioma, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/js/ajuda-transacao.js?v=2"></script>
<script src="../assets/js/assinaturas-documentos.js?v=3"></script>
</body>
</html>
