<?php
declare(strict_types=1);

/*
 * Administração › Logs do sistema (Revisão G item 16; migração 421, 26/11/2026).
 * Consulta e exportação (Excel pelo serviço) dos logs da empresa: Ações (auditoria: acessos, gravações, exportações, IA...) e Alterações de dados
 * (histórico obrigatório das tabelas de gestão: campo, valor anterior e novo). Filtros por período, usuário e texto.
 * Retenção contratável: LOG_RETENCAO_DIAS (portal_config; padrão 365) limita o período disponível para consulta e download.
 * Envio automático: LOG_EMAIL_DESTINO e LOG_EMAIL_FREQUENCIA (semanal / mensal) — o serviço scripts/logs-email-worker.php gera o
 * CSV do período e manda o link por e-mail (fila de e-mails do portal).
 * Permissão: menu LOGS_SISTEMA (visualizar; exportar Excel para baixar; editar para as configurações).
 * Leitura: SELECT nas views vw_logs_acoes e vw_logs_alteracoes (filtro de período); gravação da configuração por sp_crud_*.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/LogsSistemaExportacao.php';
use PaginaSimples as P;

P::abrir('LOGS_SISTEMA');
if (!P::existe('portal_config')) P::sair(503, P::L('Logs do sistema ainda não instalados nesta empresa (migração 421).', 'System logs are not installed yet (migration 421).', 'Registros del sistema aún no instalados (migración 421).'));
$csrf = P::csrf('logs_csrf');
$cfgPadrao = ['LOG_RETENCAO_DIAS' => '365', 'LOG_EMAIL_DESTINO' => '', 'LOG_EMAIL_FREQUENCIA' => 'NENHUM'];
$cfg = $cfgPadrao;
foreach (P::sel('vw_portal_config', [], 200) as $r) if (array_key_exists((string)$r['CHAVE'], $cfg)) $cfg[(string)$r['CHAVE']] = (string)$r['VALOR'];
$retencao = max(30, min(3650, (int)$cfg['LOG_RETENCAO_DIAS']));
$msg = ''; $erros = [];
$baixarArquivo = basename((string)($_GET['arquivo'] ?? ''));
if ($baixarArquivo !== '') {
    // CSV gerado pelo serviço de envio por e-mail (link do e-mail)
    if (!P::pode('exportar_excel') && !P::admin()) P::sair(403, P::L('Seu perfil não pode baixar os logs.', 'Your profile cannot download the logs.', 'Su perfil no puede descargar los registros.'));
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs_export' . DIRECTORY_SEPARATOR . preg_replace('/[^A-Za-z0-9_]/', '', (string)$_SESSION['tenant']['banco_dados']);
    $f = $dir . DIRECTORY_SEPARATOR . $baixarArquivo;
    if (!preg_match('/^logs_[0-9_\-]+\.csv$/', $baixarArquivo) || !is_file($f)) P::sair(404, P::L('Arquivo não encontrado (pode ter passado do prazo de retenção).', 'File not found (it may be past the retention period).', 'Archivo no encontrado.'));
    AuditService::record(P::$pdo, 'administracao_logs', 'DOWNLOAD', 'SUCESSO', 'logs', $baixarArquivo);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $baixarArquivo . '"'); readfile($f); exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['acao'] ?? '') !== 'exportar') {
    P::conferirCsrf('logs_csrf');
    if (!P::pode('editar')) P::sair(403, P::L('Seu perfil não altera as configurações.', 'Your profile cannot change the settings.', 'Su perfil no cambia la configuración.'));
    $novo = ['LOG_RETENCAO_DIAS' => (string)max(30, min(3650, (int)($_POST['LOG_RETENCAO_DIAS'] ?? 365))), 'LOG_EMAIL_DESTINO' => trim((string)($_POST['LOG_EMAIL_DESTINO'] ?? '')), 'LOG_EMAIL_FREQUENCIA' => in_array((string)($_POST['LOG_EMAIL_FREQUENCIA'] ?? ''), ['NENHUM', 'SEMANAL', 'MENSAL'], true) ? (string)$_POST['LOG_EMAIL_FREQUENCIA'] : 'NENHUM'];
    if ($novo['LOG_EMAIL_DESTINO'] !== '' && !filter_var($novo['LOG_EMAIL_DESTINO'], FILTER_VALIDATE_EMAIL)) $erros[] = P::L('E-mail inválido.', 'Invalid e-mail.', 'Correo inválido.');
    if ($novo['LOG_EMAIL_FREQUENCIA'] !== 'NENHUM' && $novo['LOG_EMAIL_DESTINO'] === '') $erros[] = P::L('Informe o e-mail para o envio automático.', 'Enter the e-mail for automatic sending.', 'Informe el correo para el envío automático.');
    if (!P::admin() && (int)$novo['LOG_RETENCAO_DIAS'] !== $retencao) { $novo['LOG_RETENCAO_DIAS'] = (string)$retencao; $erros[] = P::L('A retenção é contratada: só o ADMINISTRADOR (Green) altera.', 'Retention is contracted: only the ADMINISTRATOR changes it.', 'La retención es contratada: solo el ADMINISTRADOR la cambia.'); }
    if (!array_filter($erros, static fn($e) => !str_contains($e, 'ADMINISTRADOR'))) {
        foreach ($novo as $k => $v) {
            if (P::sel('portal_config', ['CHAVE' => $k], 1)) P::upd('portal_config', ['CHAVE' => $k], ['VALOR' => $v, 'CODUSUARIO' => P::$uid ?: null]);
            else P::ins('portal_config', ['CHAVE' => $k, 'VALOR' => $v, 'CODUSUARIO' => P::$uid ?: null]);
        }
        $cfg = $novo + $cfg; $retencao = (int)$cfg['LOG_RETENCAO_DIAS'];
        AuditService::record(P::$pdo, 'administracao_logs', 'CONFIGURAR', 'SUCESSO', 'portal_config', null, ['retencao' => $novo['LOG_RETENCAO_DIAS'], 'frequencia' => $novo['LOG_EMAIL_FREQUENCIA']]);
        $msg = P::L('Configuração gravada.', 'Settings saved.', 'Configuración guardada.');
    }
}

// filtros
$aba = (string)($_GET['aba'] ?? 'acoes') === 'alteracoes' ? 'alteracoes' : 'acoes';
$limite = (new DateTimeImmutable('today'))->modify('-' . $retencao . ' days')->format('Y-m-d');
$de = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['de'] ?? '')) ? (string)$_GET['de'] : (new DateTimeImmutable('today'))->modify('-7 days')->format('Y-m-d');
$ate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['ate'] ?? '')) ? (string)$_GET['ate'] : date('Y-m-d');
if ($de < $limite) $de = $limite;
$usuario = (int)($_GET['usuario'] ?? 0);
$texto = mb_substr(trim((string)($_GET['texto'] ?? '')), 0, 100);
$view = $aba === 'acoes' ? 'vw_logs_acoes' : 'vw_logs_alteracoes';
$colUsu = $aba === 'acoes' ? null : 'codusuario';
$linhas = []; $erroView = '';
// 03/12/2026: mesma consulta da tela e da planilha do serviço (classes/LogsSistemaExportacao.php)
if (P::existe($view)) {
    try { $linhas = LogsSistemaExportacao::consultar(P::$pdo, ['aba' => $aba, 'de' => $de, 'ate' => $ate, 'usuario' => $usuario, 'texto' => $texto], 1000); }
    catch (Throwable $e) { $erroView = $e->getMessage(); }
} else $erroView = P::L('View de logs ausente (rode a migração 421).', 'Log view missing (run migration 421).', 'Falta la vista de registros (migración 421).');
// Excel pelo serviço (fila exportacoes_grid → GreenPortal-ExportWorker), igual à tela: mesmas colunas, títulos e filtros (no lugar do CSV da tela)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['acao'] ?? '') === 'exportar') {
    P::conferirCsrf('logs_csrf');
    if (!P::pode('exportar_excel') && !P::admin()) P::sair(403, P::L('Seu perfil não pode baixar os logs.', 'Your profile cannot download the logs.', 'Su perfil no puede descargar los registros.'));
    if ($erroView === '') {
        require_once dirname(__DIR__) . '/classes/ExportacaoSolicitacao.php';
        $pedido = ExportacaoSolicitacao::solicitar(P::$pdo, P::$uid, 'administracao_logs', LogsSistemaExportacao::titulo(['filtros' => json_encode(['aba' => $aba])]), ['filtros' => ['aba' => $aba, 'de' => $de, 'ate' => $ate, 'usuario' => $usuario, 'texto' => $texto, 'idioma' => P::$idioma]]);
        AuditService::record(P::$pdo, 'administracao_logs', 'EXPORTAR', $pedido > 0 ? 'SUCESSO' : 'ERRO', $view, $pedido > 0 ? (string)$pedido : null, ['de' => $de, 'ate' => $ate]);
        if ($pedido > 0) $msg = P::L('A exportação foi solicitada e será disponibilizada nos alertas.', 'The export was requested and will be available in the alerts.', 'La exportación fue solicitada y estará disponible en las alertas.');
        else $erros[] = P::L('Não foi possível solicitar a exportação.', 'The export could not be requested.', 'No fue posible solicitar la exportación.');
    }
}
$pessoas = P::usuarios();
session_write_close();
$q = static fn(array $extra) => '?' . http_build_query(array_merge(['aba' => $aba, 'de' => $de, 'ate' => $ate, 'usuario' => $usuario ?: '', 'texto' => $texto], $extra));
$mostrar = LogsSistemaExportacao::colunas($aba, P::$idioma);
$val = static function (array $l, string $c): string { foreach ($l as $k => $v) if (strcasecmp((string)$k, $c) === 0) return (string)$v; return ''; };
P::cabecalho(P::L('Logs do sistema', 'System logs', 'Registros del sistema'), 'bi-journal-text', 'administracao_logs', '.lg-tab td{max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(sprintf(P::L('Ações de cada usuário e alterações de dados, para consulta e download. Disponível: últimos %d dias (retenção contratada).', 'Each user action and data changes, to view and download. Available: last %d days (contracted retention).', 'Acciones de cada usuario y cambios de datos, para consulta y descarga. Disponible: últimos %d días (retención contratada).'), $retencao)) ?></p>
<?php if ($msg !== ''): ?><div class="alert alert-success py-2"><?= P::e($msg) ?></div><?php endif; foreach ($erros as $er): ?><div class="alert alert-danger py-1 mb-1"><?= P::e($er) ?></div><?php endforeach; ?>
<ul class="nav nav-tabs mb-2"><li class="nav-item"><a class="nav-link<?= $aba === 'acoes' ? ' active' : '' ?>" href="<?= P::e($q(['aba' => 'acoes'])) ?>"><?= P::e(P::L('Ações', 'Actions', 'Acciones')) ?></a></li><li class="nav-item"><a class="nav-link<?= $aba === 'alteracoes' ? ' active' : '' ?>" href="<?= P::e($q(['aba' => 'alteracoes'])) ?>"><?= P::e(P::L('Alterações de dados', 'Data changes', 'Cambios de datos')) ?></a></li></ul>
<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-2"><input type="hidden" name="aba" value="<?= P::e($aba) ?>">
<label class="small"><?= P::e(P::L('De', 'From', 'Desde')) ?><input type="date" class="form-control form-control-sm" name="de" value="<?= P::e($de) ?>" min="<?= P::e($limite) ?>" data-sem-memoria></label>
<label class="small"><?= P::e(P::L('Até', 'To', 'Hasta')) ?><input type="date" class="form-control form-control-sm" name="ate" value="<?= P::e($ate) ?>" data-sem-memoria></label>
<label class="small"><?= P::e(P::L('Usuário', 'User', 'Usuario')) ?><select class="form-select form-select-sm" name="usuario" data-sem-memoria><?= P::opcoes($pessoas, $usuario ?: '', P::L('Todos', 'All', 'Todos')) ?></select></label>
<label class="small"><?= P::e(P::L('Texto', 'Text', 'Texto')) ?><input class="form-control form-control-sm" name="texto" value="<?= P::e($texto) ?>" data-sem-memoria></label>
<button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-search me-1"></i><?= P::e(P::L('Pesquisar', 'Search', 'Buscar')) ?></button>
</form>
<?php if (P::pode('exportar_excel') || P::admin()): ?><form method="post" id="lgExportar" action="<?= P::e($q([])) ?>" hidden><input type="hidden" name="csrf" value="<?= P::e($csrf) ?>"><input type="hidden" name="acao" value="exportar"></form><?php endif; ?>
<?php if ($erroView !== ''): ?><div class="alert alert-warning py-2"><?= P::e($erroView) ?></div><?php endif; ?>
<?php
// 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação, Colunas)
$selCols = ['NOME_USUARIO', 'TRANSACAO', 'ACAO', 'TABELA', 'OPERACAO', 'STATUS', 'RESULTADO'];
$colsGrid = [];
foreach ($mostrar as $c => $rot) $colsGrid[$c] = ['label' => $rot, 'filter' => in_array($c, $selCols, true) ? 'select' : 'text'] + ($c === 'DATA_EVENTO' ? ['width' => '135px'] : []);
$rowsGrid = [];
foreach ($linhas as $l) {
    $cells = [];
    foreach (array_keys($mostrar) as $c) {
        $v = $val($l, $c);
        $cells[$c] = $c === 'DATA_EVENTO' ? ['text' => LogsSistemaExportacao::quando($v, P::$idioma), 'sort' => $v, 'title' => LogsSistemaExportacao::quando($v, P::$idioma)] : ['text' => $v, 'title' => $v];
    }
    $rowsGrid[] = ['cells' => $cells];
}
$podeExp = P::pode('exportar_excel') || P::admin();
$rotExp = P::L('Exportar Excel', 'Export to Excel', 'Exportar Excel');
P::grid([
    'transaction' => 'LOGS_SISTEMA', 'fragment_class' => 'lg-grid', 'id' => 'logsSistemaGrid',
    'columns' => $colsGrid, 'rows' => $rowsGrid, 'default_sort' => ['DATA_EVENTO', 'desc'], 'buttons' => ['columns' => true],
    'extras' => $podeExp ? '<button type="submit" form="lgExportar" class="btn btn-sm btn-outline-success grid-crud-button" title="' . P::e($rotExp) . '" aria-label="' . P::e($rotExp) . '"><i class="bi bi-file-earmark-excel"></i></button>' : '',
    'notice' => count($linhas) >= 1000 ? P::L('Mostrando os 1.000 registros mais recentes do período; o Excel traz todos.', 'Showing the latest 1,000 records of the period; the Excel file has all.', 'Mostrando los 1.000 registros más recientes; el Excel trae todos.') : '',
    'empty' => P::L('Nenhum registro no período.', 'No records in the period.', 'Ningún registro en el período.'),
]);
?>
<?php if (P::pode('editar')): ?>
<form method="post" class="card mt-3"><div class="card-body py-2"><input type="hidden" name="csrf" value="<?= P::e($csrf) ?>">
<div class="fw-semibold small mb-1"><?= P::e(P::L('Retenção e envio automático por e-mail', 'Retention and automatic e-mail', 'Retención y envío automático por correo')) ?></div>
<div class="d-flex flex-wrap gap-3 align-items-end"><label class="small"><?= P::e(P::L('Retenção (dias)', 'Retention (days)', 'Retención (días)')) ?><input type="number" min="30" max="3650" class="form-control form-control-sm" name="LOG_RETENCAO_DIAS" value="<?= $retencao ?>"<?= P::admin() ? '' : ' readonly' ?> data-sem-memoria></label>
<label class="small"><?= P::e(P::L('Enviar o CSV para', 'Send the CSV to', 'Enviar el CSV a')) ?><input type="email" class="form-control form-control-sm" style="width:260px" name="LOG_EMAIL_DESTINO" value="<?= P::e($cfg['LOG_EMAIL_DESTINO']) ?>" data-sem-memoria></label>
<label class="small"><?= P::e(P::L('Frequência', 'Frequency', 'Frecuencia')) ?><select class="form-select form-select-sm" name="LOG_EMAIL_FREQUENCIA" data-sem-memoria><?= P::opcoes(['NENHUM' => P::L('Não enviar', 'Do not send', 'No enviar'), 'SEMANAL' => P::L('Semanal (segunda-feira)', 'Weekly (Monday)', 'Semanal (lunes)'), 'MENSAL' => P::L('Mensal (dia 1)', 'Monthly (1st)', 'Mensual (día 1)')], $cfg['LOG_EMAIL_FREQUENCIA']) ?></select></label>
<button class="btn btn-sm btn-outline-success" type="submit"><?= P::e(P::L('Gravar', 'Save', 'Guardar')) ?></button></div>
<div class="small text-muted mt-1"><?= P::e(P::L('O e-mail leva o link do CSV do período (ações e alterações), que fica disponível aqui enquanto estiver dentro da retenção. O envio depende do serviço agendado logs-email-worker.', 'The e-mail carries the link to the period CSV, available here within the retention. Sending depends on the scheduled logs-email-worker service.', 'El correo lleva el enlace del CSV del período. El envío depende del servicio programado logs-email-worker.')) ?></div></div></form><?php endif; ?>
<?php P::rodape(); ?>
