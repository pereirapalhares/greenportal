<?php
declare(strict_types=1);

/*
 * Transação: Comentários dos documentos (COMENTARIOS_DOCUMENTOS) — migração 439, visualizador único, entrega 2.
 * Lista os comentários e marcações feitos nos documentos pelo visualizador: os que estão com você (responsável, em aberto),
 * os que você criou, os resolvidos e — com "Visualizar" nesta transação — todos os comentários de equipe em aberto.
 * Clicar num comentário abre o documento no visualizador, já na página e no comentário (janela do portal).
 * A permissão desta transação também vale dentro do visualizador: Visualizar = ver comentários da equipe; Incluir = comentar;
 * Editar = resolver/reabrir de outras pessoas; Excluir = cancelar de outras pessoas. Dados: api/visualizador_comentarios.php.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorComentarios.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
// Migração 446: a tela é uma aba da Pesquisa de documentos (?aba=1 = dentro da aba, sem o título). Aberta direto, vai para a aba
// (só quem tem a Pesquisa de documentos; os demais continuam vendo a tela sozinha).
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
$embutida = (string)($_GET['aba'] ?? '') === '1';
if (!$embutida && !empty(PermissaoTransacao::obter('BUSCA_DOCUMENTOS')['pode_visualizar'])) { header('Location: busca_documentos.php?aba=comentarios'); exit; }
$perm = VisualizadorComentarios::permissoes();
$idioma = IdiomaService::idioma();
session_write_close();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('comentarios_documentos.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$T = [
    'titulo' => $x('titulo', 'Comentários dos documentos', 'Document comments', 'Comentarios de los documentos'),
    'subtitulo' => $x('subtitulo', 'Comentários e marcações feitos no visualizador. Clique num comentário para abrir o documento na página dele.', 'Comments and markups made in the viewer. Click a comment to open the document on its page.', 'Comentarios y marcaciones hechos en el visualizador. Haga clic en un comentario para abrir el documento en su página.'),
    'PARA_MIM' => $x('para_mim', 'Comigo, em aberto', 'Assigned to me, open', 'Conmigo, abiertos'),
    'MEUS' => $x('meus', 'Criados por mim', 'Created by me', 'Creados por mí'),
    'EQUIPE' => $x('equipe', 'Todos em aberto', 'All open', 'Todos abiertos'),
    'RESOLVIDOS' => $x('resolvidos', 'Resolvidos', 'Resolved', 'Resueltos'),
    'buscar' => $x('buscar', 'Filtrar por documento, texto ou pessoa…', 'Filter by document, text or person…', 'Filtrar por documento, texto o persona…'),
    'documento' => $x('documento', 'Documento', 'Document', 'Documento'),
    'contexto' => $x('contexto', 'Contexto', 'Context', 'Contexto'),
    'pagina' => $x('pagina', 'Pág.', 'Page', 'Pág.'),
    'comentario' => $x('comentario', 'Comentário', 'Comment', 'Comentario'),
    'autor' => $x('autor', 'Autor', 'Author', 'Autor'),
    'responsavel' => $x('responsavel', 'Responsável', 'Assigned to', 'Responsable'),
    'prazo' => $x('prazo', 'Prazo', 'Due', 'Plazo'),
    'situacao' => $x('situacao', 'Situação', 'Status', 'Situación'),
    'vazio' => $x('vazio', 'Nenhum comentário nesta lista.', 'No comments in this list.', 'Ningún comentario en esta lista.'),
    'carregando' => $x('carregando', 'Carregando...', 'Loading...', 'Cargando...'),
    'erro' => $x('erro', 'Não foi possível carregar agora.', 'Could not load right now.', 'No fue posible cargar ahora.'),
    'ajuda' => $x('ajuda', 'Ajuda', 'Help', 'Ayuda'),
    'total' => $x('total', '{n} comentário(s)', '{n} comment(s)', '{n} comentario(s)'),
    'ABERTO' => $x('sit_aberto', 'Aberto', 'Open', 'Abierto'),
    'RESOLVIDO' => $x('sit_resolvido', 'Resolvido', 'Resolved', 'Resuelto'),
    'CANCELADO' => $x('sit_cancelado', 'Cancelado', 'Cancelled', 'Cancelado'),
    'GERAL' => $x('cat_geral', 'Comentário', 'Comment', 'Comentario'),
    'CORRECAO' => $x('cat_correcao', 'Correção', 'Correction', 'Corrección'),
    'DUVIDA' => $x('cat_duvida', 'Dúvida', 'Question', 'Duda'),
    'SUGESTAO' => $x('cat_sugestao', 'Sugestão', 'Suggestion', 'Sugerencia'),
    'APROVACAO' => $x('cat_aprovacao', 'De acordo', 'Agreed', 'De acuerdo'),
];
$filtros = ['PARA_MIM', 'MEUS', 'RESOLVIDOS'];
if ($perm['ver_equipe']) array_splice($filtros, 2, 0, ['EQUIPE']);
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
</head>
<body>
<div class="cd">
    <header class="cd-topo"<?= $embutida ? ' hidden' : '' ?>>
        <div class="cd-titulo"><span class="cd-icone" aria-hidden="true"><i class="bi bi-chat-square-text"></i></span><div><h1><?= $h($T['titulo']) ?></h1><p><?= $h($T['subtitulo']) ?></p></div></div>
        <button type="button" class="btn btn-sm btn-outline-info" data-open-transacao-ajuda data-help-transaction="COMENTARIOS_DOCUMENTOS" title="<?= $h($T['ajuda']) ?>" aria-label="<?= $h($T['ajuda']) ?>"><i class="bi bi-question-circle" aria-hidden="true"></i></button>
    </header>
    <div class="cd-barra">
        <div class="btn-group btn-group-sm" role="group">
            <?php foreach ($filtros as $i => $f): ?><button type="button" class="btn btn-outline-success<?= $i === 0 ? ' active' : '' ?>" data-cd-filtro="<?= $f ?>"><?= $h($T[$f]) ?></button><?php endforeach; ?>
        </div>
        <input type="search" class="form-control form-control-sm cd-busca" data-cd-busca placeholder="<?= $h($T['buscar']) ?>" aria-label="<?= $h($T['buscar']) ?>">
        <span class="cd-total" data-cd-total></span>
    </div>
    <div class="cd-tabela-caixa">
        <table class="cd-tabela">
            <thead><tr><th><?= $h($T['documento']) ?></th><th class="cd-num"><?= $h($T['pagina']) ?></th><th><?= $h($T['comentario']) ?></th><th><?= $h($T['autor']) ?></th><th><?= $h($T['responsavel']) ?></th><th><?= $h($T['prazo']) ?></th><th><?= $h($T['situacao']) ?></th></tr></thead>
            <tbody data-cd-linhas><tr><td colspan="7" class="cd-msg"><?= $h($T['carregando']) ?></td></tr></tbody>
        </table>
    </div>
</div>
<script>window.CD = <?= json_encode(['api' => 'api/visualizador_comentarios.php', 'idioma' => $idioma, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/js/ajuda-transacao.js?v=2"></script>
<script src="../assets/js/comentarios-documentos.js?v=3"></script>
</body>
</html>
