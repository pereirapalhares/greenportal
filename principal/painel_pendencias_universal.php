<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/PendenciasService.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
// c577 (16/11/2026): só as pendências do próprio usuário — basta estar logado (antes exigia a permissão do menu e dava 403 pelo card de Pendências)
// 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação) e textos PT/EN/ES
$pdo = TransactionSecurity::connectAuthenticated('PAINEL_PENDENCIAS_UNIVERSAL');
$uid = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$items = (new PendenciasService($pdo))->listar($uid);
$idioma = IdiomaService::idioma();
$t = static fn(string $c, string $pt, string $en, string $es): string => IdiomaService::t('pendencias_universal.' . $c, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
require_once dirname(__DIR__) . '/components/grid_local.php';
$tipos = [
    'TAREFA' => $t('tipo.tarefa', 'Tarefa', 'Task', 'Tarea'), 'AGENDA' => $t('tipo.agenda', 'Agenda', 'Agenda', 'Agenda'),
    'RESPONSABILIDADE' => $t('tipo.responsabilidade', 'Responsabilidade', 'Responsibility', 'Responsabilidad'), 'ALERTA' => $t('tipo.alerta', 'Alerta', 'Alert', 'Alerta'),
];
$status = [
    'PENDENTE' => $t('status.pendente', 'Pendente', 'Pending', 'Pendiente'), 'PROCESSANDO' => $t('status.processando', 'Em andamento', 'In progress', 'En curso'),
    'ATIVO' => $t('status.ativo', 'Ativo', 'Active', 'Activo'), 'ATIVA' => $t('status.ativa', 'Ativa', 'Active', 'Activa'), 'NOVO' => $t('status.novo', 'Novo', 'New', 'Nuevo'),
];
$hoje = date('Y-m-d');
$rows = [];
foreach ($items as $item) {
    $v = trim((string)$item['vencimento']); $ts = $v !== '' ? strtotime($v) : false;
    $texto = $ts ? date($idioma === 'en' ? 'm/d/Y' : 'd/m/Y', $ts) . (date('H:i', $ts) !== '00:00' ? ' ' . date('H:i', $ts) : '') : '';
    $dia = $ts ? date('Y-m-d', $ts) : '';
    $sinal = $item['tipo'] === 'ALERTA' || $dia === '' ? '' : ($dia < $hoje ? 'vencido' : ($dia <= date('Y-m-d', strtotime('+30 days')) ? 'a-vencer' : 'no-prazo'));
    $tipo = $tipos[$item['tipo']] ?? $item['tipo'];
    $rows[] = ['cells' => [
        'TIPO' => ['text' => $tipo, 'html' => '<span class="badge text-bg-secondary">' . $e($tipo) . '</span>'],
        'TITULO' => ['text' => $item['titulo'], 'title' => $item['titulo']],
        'DESCRICAO' => ['text' => $item['descricao'], 'title' => $item['descricao']],
        'VENCIMENTO' => ['text' => $texto, 'html' => greenPortalGridLocalPrazo($texto, $sinal), 'sort' => $ts ? date('Y-m-d H:i:s', $ts) : '9999-12-31'],
        'STATUS' => ['text' => $status[strtoupper($item['status'])] ?? $item['status']],
    ]];
}
$titulo = $t('titulo', 'Pendências universais', 'All pending items', 'Pendientes universales');
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $e($titulo) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2"><link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2"><?php greenPortalGridLocalHead(); ?>
<style>.page{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.page .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}.hint{color:var(--gp-muted)}</style></head>
<body data-transacao="PAINEL_PENDENCIAS_UNIVERSAL"><main class="page">
<h5 class="mb-1"><i class="bi bi-inboxes me-2"></i><?= $e($titulo) ?></h5>
<div class="hint small mb-2"><?= $e($t('ajuda', 'Tarefas, agenda, responsabilidades a vencer em 30 dias e alertas não lidos que estão com você.', 'Tasks, agenda, responsibilities due within 30 days and unread alerts assigned to you.', 'Tareas, agenda, responsabilidades que vencen en 30 días y alertas no leídas asignadas a usted.')) ?></div>
<?php greenPortalGridLocal([
    'transaction' => 'PAINEL_PENDENCIAS_UNIVERSAL', 'fragment_class' => 'pu-grid', 'id' => 'pendenciasUniversalGrid',
    'columns' => [
        'TIPO' => ['label' => $t('col.tipo', 'Tipo', 'Type', 'Tipo'), 'filter' => 'select', 'width' => '150px'],
        'TITULO' => ['label' => $t('col.titulo', 'Título', 'Title', 'Título')],
        'DESCRICAO' => ['label' => $t('col.descricao', 'Descrição', 'Description', 'Descripción')],
        'VENCIMENTO' => ['label' => $t('col.vencimento', 'Vencimento', 'Due date', 'Vencimiento'), 'width' => '150px'],
        'STATUS' => ['label' => $t('col.status', 'Status', 'Status', 'Estado'), 'filter' => 'select', 'width' => '140px'],
    ],
    'rows' => $rows, 'default_sort' => ['VENCIMENTO', 'asc'], 'buttons' => ['columns' => true],
    'empty' => $t('vazio', 'Nenhuma pendência encontrada.', 'No pending items found.', 'Ningún pendiente encontrado.'),
]); ?>
</main><?php greenPortalGridLocalScripts(); ?></body></html>
