<?php
declare(strict_types=1);

/*
 * Administração › Caixa de e-mails (antes "E-mails enviados"; migração 427, 28/11/2026). Menu ADMINISTRACAO_EMAILS_ENVIADOS.
 *  - Aba Enviados: histórico da empresa (emails_enviados: legado carregado pela 426 + greenportal), com pesquisa no servidor
 *    (classes/EmailsCaixa.php, sp_emails_pesquisar): período, destinatário (endereço, começo do endereço ou @domínio), palavras do
 *    assunto ou também do texto (índice de texto completo), módulo, situação, tipo de saneamento e válidos. Duas formas de ver:
 *    uma linha por envio (padrão) ou uma por e-mail distinto, com o nº de envios. 500 linhas por página do servidor; no grid,
 *    filtro por coluna, "Buscar no grid", ordenação e Colunas. Duplo clique (ou Abrir) mostra o e-mail (administracao_emails_detalhe.php).
 *  - Abas Pendentes, Erro e Cancelados: fila de envio do greenportal (vw_email_fila). Reenviar (Erro/Cancelados) e Cancelar
 *    (Pendentes) pela api/nc_administracao.php (sp_email_reenviar / sp_email_cancelar_item), com a permissão Editar.
 */

require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/NaoConformidadeAdministracao.php';
require_once dirname(__DIR__) . '/classes/EmailsCaixa.php';
require_once dirname(__DIR__) . '/classes/SmtpCliente.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
require_once dirname(__DIR__) . '/components/toolbar_grupos.php';

$pdo = TransactionSecurity::connect(EmailsCaixa::MENU);
$perm = PermissaoTransacao::obter(EmailsCaixa::MENU);
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$T = [EmailsCaixa::class, 't'];
$A = NaoConformidadeAdministracao::class;
$idioma = IdiomaService::idioma();
$aba = in_array($_GET['aba'] ?? '', ['enviados', 'pendentes', 'erro', 'cancelados'], true) ? (string)$_GET['aba'] : 'enviados';
$avisos = [];
if (!SmtpCliente::configurado(GreenPortalDatabase::env())) $avisos[] = $T('smtp', 'Servidor de e-mail (SMTP) ainda não configurado: os e-mails do greenportal ficam pendentes até a configuração.',
    'E-mail server (SMTP) not configured yet: greenportal e-mails stay pending until it is set up.', 'Servidor de correo (SMTP) aún no configurado: los correos del greenportal quedan pendientes hasta la configuración.');

// ---- fila do greenportal (contagens das abas) ----
$fila = []; $qtdFila = ['pendentes' => 0, 'erro' => 0, 'cancelados' => 0];
$abaDaFila = static fn(string $st): string => match ($st) { 'PENDENTE', 'PROCESSANDO' => 'pendentes', 'ERRO' => 'erro', 'CANCELADA' => 'cancelados', default => '' };
try {
    $fila = $A::ler($pdo, 'vw_email_fila', [], 20000);
    foreach ($fila as $m) { $k = $abaDaFila((string)$m['status']); if ($k !== '') $qtdFila[$k]++; }
} catch (Throwable $ex) { error_log('[caixa de e-mails] fila: ' . $ex->getMessage()); }

$situacoes = EmailsCaixa::situacoes();
$sitBadge = ['ENVIADO' => 'text-bg-success', 'NAO_ENVIADO' => 'text-bg-secondary', 'ERRO' => 'text-bg-danger', 'SIMULADO' => 'text-bg-warning', 'NA_FILA' => 'text-bg-info'];
$rows = []; $columns = []; $paginacao = ''; $form = '';

if ($aba === 'enviados') {
    // ---- filtros (1ª abertura: últimos 30 dias, só válidos) ----
    $g = $_GET;
    if (empty($g['f'])) { $g['de'] = date('Y-m-d', strtotime('-30 days')); $g['ate'] = date('Y-m-d'); $g['valido'] = '1'; }
    $modo = ($g['modo'] ?? '') === 'distintos' ? 'distintos' : 'envios';
    $pg = max(0, (int)($g['pg'] ?? 0));
    $tipos = []; $modulos = [];
    try { $tipos = EmailsCaixa::ler($pdo, 'vw_emails_saneamento_tipos'); usort($tipos, static fn($a, $b) => (int)$a['ordem'] <=> (int)$b['ordem']); } catch (Throwable) {}
    $qtdModulo = [];
    try { $qtdModulo = array_column(EmailsCaixa::ler($pdo, 'vw_emails_modulos'), 'emails', 'modulo'); $modulos = array_keys($qtdModulo); natcasesort($modulos); } catch (Throwable) {}
    $tipoDesc = []; foreach ($tipos as $t) $tipoDesc[(string)$t['codigo']] = EmailsCaixa::descricao($t);
    $cats = EmailsCaixa::categorias();

    $sel = static function (string $nome, array $opcoes, string $atual, string $rotulo) use ($e): string {
        $h = '<select class="form-select form-select-sm" name="' . $e($nome) . '" aria-label="' . $e($rotulo) . '">';
        foreach ($opcoes as $v => $l) {
            if (is_array($l)) { $h .= '<optgroup label="' . $e($v) . '">'; foreach ($l as $v2 => $l2) $h .= '<option value="' . $e($v2) . '"' . ((string)$v2 === $atual ? ' selected' : '') . '>' . $e($l2) . '</option>'; $h .= '</optgroup>'; }
            else $h .= '<option value="' . $e($v) . '"' . ((string)$v === $atual ? ' selected' : '') . '>' . $e($l) . '</option>';
        }
        return $h . '</select>';
    };
    $todos = $T('todos', 'Todos', 'All', 'Todos');
    $optTipos = ['' => $todos];
    foreach ($tipos as $t) $optTipos[$cats[(string)$t['categoria']][0] ?? (string)$t['categoria']][(string)$t['codigo']] = EmailsCaixa::descricao($t);
    $campo = static fn(string $rotulo, string $html, string $classe = 'caixa-f-sel'): string => '<div class="caixa-f ' . $classe . '"><label class="form-label small text-muted mb-0">' . $rotulo . '</label>' . $html . '</div>';
    $form = '<form method="get" class="caixa-filtros border rounded-3 p-2 mb-2" data-caixa-filtros><input type="hidden" name="aba" value="enviados"><input type="hidden" name="f" value="1">'
        . '<div class="caixa-linha">'
        . $campo($e($T('ver', 'Ver', 'View', 'Ver')), $sel('modo', ['envios' => $T('modo.envios', 'Uma linha por envio', 'One row per sending', 'Una fila por envío'), 'distintos' => $T('modo.distintos', 'E-mails distintos (nº de envios)', 'Distinct e-mails (no. of sendings)', 'Correos distintos (nº de envíos)')], $modo, 'Ver'), 'caixa-f-ver')
        . $campo($e($T('de', 'Enviado de', 'Sent from', 'Enviado desde')), '<input type="date" class="form-control form-control-sm" name="de" value="' . $e($g['de'] ?? '') . '">', 'caixa-f-data')
        . $campo($e($T('ate', 'até', 'to', 'hasta')), '<input type="date" class="form-control form-control-sm" name="ate" value="' . $e($g['ate'] ?? '') . '">', 'caixa-f-data')
        . $campo($e($T('destinatario', 'Destinatário', 'Recipient', 'Destinatario')), '<input type="search" class="form-control form-control-sm" name="dest" value="' . $e($g['dest'] ?? '') . '" placeholder="' . $e($T('dest.dica', 'e-mail, começo do e-mail ou @domínio', 'e-mail, start of the e-mail or @domain', 'correo, inicio del correo o @dominio')) . '">', 'caixa-f-dest')
        . $campo($e($T('palavras', 'Palavras do assunto', 'Subject words', 'Palabras del asunto')), '<div class="input-group input-group-sm"><input type="search" class="form-control" name="texto" value="' . $e($g['texto'] ?? '') . '" placeholder="' . $e($T('palavras.dica', 'ex.: plano venc', 'e.g.: plan due', 'ej.: plan venc')) . '" title="' . $e($T('palavras.title', 'Todas as palavras precisam aparecer; aceita o começo da palavra (venc encontra vencida). Palavras com menos de 3 letras são ignoradas.', 'All words must appear; the start of a word is accepted. Words shorter than 3 letters are ignored.', 'Todas las palabras deben aparecer; acepta el inicio de la palabra. Las palabras con menos de 3 letras se ignoran.')) . '">'
            . '<span class="input-group-text"><input class="form-check-input mt-0 me-1" type="checkbox" name="corpo" value="1" id="caixaCorpo"' . (!empty($g['corpo']) ? ' checked' : '') . '><label for="caixaCorpo" class="small">' . $e($T('corpo', 'e no texto', 'and text', 'y texto')) . '</label></span></div>', 'caixa-f-texto')
        . $campo($e($T('modulo', 'Módulo', 'Module', 'Módulo')), $sel('modulo', ['' => $todos] + array_combine($modulos, $modulos), (string)($g['modulo'] ?? ''), 'Módulo'))
        . $campo($e($T('situacao', 'Situação', 'Status', 'Situación')), $sel('situacao', ['' => $todos] + $situacoes, (string)($g['situacao'] ?? ''), 'Situação'))
        . $campo($e($T('saneamento', 'Saneamento', 'Clean-up', 'Saneamiento')), $sel('tipo', $optTipos, (string)($g['tipo'] ?? ''), 'Saneamento'))
        . $campo($e($T('validos', 'Válidos', 'Valid', 'Válidos')), $sel('valido', ['1' => $T('so_validos', 'Só válidos', 'Valid only', 'Solo válidos'), '0' => $T('so_invalidos', 'Só inválidos', 'Invalid only', 'Solo inválidos'), '' => $todos], (string)($g['valido'] ?? ''), 'Válidos'))
        . '<div class="caixa-f caixa-f-botoes d-flex gap-1"><button type="submit" class="btn btn-sm btn-success"><i class="bi bi-search me-1"></i>' . $e($T('pesquisar', 'Pesquisar', 'Search', 'Buscar')) . '</button>'
        . '<a class="btn btn-sm btn-outline-secondary" href="?aba=enviados" title="' . $e($T('limpar.t', 'Voltar aos filtros iniciais (últimos 30 dias, só válidos)', 'Back to the initial filters (last 30 days, valid only)', 'Volver a los filtros iniciales (últimos 30 días, solo válidos)')) . '"><i class="bi bi-eraser"></i></a></div>'
        . '</div></form>';

    $columns = [
        'ENVIADO_EM' => ['label' => $modo === 'distintos' ? $T('col.ultimo', 'Último envio', 'Last sending', 'Último envío') : $T('col.enviado', 'Enviado em', 'Sent on', 'Enviado el'), 'filter' => 'none', 'width' => '118px'],
        'PARA' => ['label' => $T('col.para', 'Para', 'To', 'Para'), 'width' => '20%'],
        'ASSUNTO' => ['label' => $T('col.assunto', 'Assunto', 'Subject', 'Asunto')],
        'MODULO' => ['label' => $T('modulo', 'Módulo', 'Module', 'Módulo'), 'filter' => 'select', 'width' => '120px'],
        'SITUACAO' => ['label' => $T('situacao', 'Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '100px'],
        'ENVIOS' => ['label' => $T('col.envios', 'Envios', 'Sendings', 'Envíos'), 'filter' => 'none', 'width' => '64px'],
        'DE' => ['label' => $T('col.de', 'Remetente', 'Sender', 'Remitente'), 'width' => '140px'],
        'SANEAMENTO' => ['label' => $T('saneamento', 'Saneamento', 'Clean-up', 'Saneamiento'), 'width' => '170px'],
        'VALIDO' => ['label' => $T('col.valido', 'Válido', 'Valid', 'Válido'), 'filter' => 'select', 'width' => '70px'],
    ];
    if ($modo === 'distintos') $columns = array_slice($columns, 0, 1, true) + ['PRIMEIRO' => ['label' => $T('col.primeiro', 'Primeiro envio', 'First sending', 'Primer envío'), 'filter' => 'none', 'width' => '118px']] + array_slice($columns, 1, null, true);

    $sim = $T('sim', 'Sim', 'Yes', 'Sí'); $nao = $T('nao', 'Não', 'No', 'No');
    $titulo = $T('titulo.email', 'E-mail', 'E-mail', 'Correo');
    try {
        $f = EmailsCaixa::filtros($g);
        if (isset($f['modulo']) && (int)($qtdModulo[$f['modulo']] ?? 0) < EmailsCaixa::MODULO_RARO) $f['modulo_raro'] = '1';
        $total = EmailsCaixa::contar($pdo, $f);
        $lin = $total > $pg * EmailsCaixa::POR_PAGINA ? EmailsCaixa::pesquisar($pdo, $f, $pg * EmailsCaixa::POR_PAGINA) : [];
        foreach ($lin as $m) {
            $st = (string)$m['situacao'];
            $para = trim((string)($m['para_nome'] ?? '')) !== '' && strcasecmp(trim((string)$m['para_nome']), (string)$m['para']) !== 0 ? $m['para_nome'] . ' <' . $m['para'] . '>' : (string)$m['para'];
            $de = trim((string)($m['de_nome'] ?? '')) !== '' ? $m['de_nome'] . ' <' . $m['de'] . '>' : (string)$m['de'];
            $san = array_filter(explode(',', (string)($m['saneamento'] ?? '')));
            $sanTxt = implode('; ', array_map(static fn($c) => $tipoDesc[$c] ?? $c, $san));
            $assunto = EmailsCaixa::assuntoTela($m['assunto'] ?? '');
            $rows[] = ['open' => ['url' => 'administracao_emails_detalhe.php?id=' . (int)$m['codemail'], 'title' => $titulo . ': ' . mb_substr($assunto, 0, 80)], 'cells' => [
                'ENVIADO_EM' => ['text' => $A::data($m['enviado_em'] ?? '', true), 'sort' => $A::ordenacao($m['enviado_em'] ?? '')],
                'PRIMEIRO' => ['text' => $A::data($m['primeiro_envio'] ?? '', true), 'sort' => $A::ordenacao($m['primeiro_envio'] ?? '')],
                'PARA' => ['text' => $para, 'title' => $para],
                'ASSUNTO' => ['text' => $assunto, 'title' => $assunto],
                'MODULO' => ['text' => (string)($m['modulo'] ?? '')],
                'SITUACAO' => ['text' => $situacoes[$st] ?? $st, 'html' => '<span class="badge ' . ($sitBadge[$st] ?? 'text-bg-light') . '">' . $e($situacoes[$st] ?? $st) . '</span>'],
                'ENVIOS' => ['text' => (string)(int)$m['qtd_envios'], 'sort' => str_pad((string)(int)$m['qtd_envios'], 8, '0', STR_PAD_LEFT)],
                'DE' => ['text' => $de, 'title' => $de],
                'SANEAMENTO' => ['text' => $sanTxt, 'title' => $sanTxt],
                'VALIDO' => ['text' => (int)$m['valido'] === 1 ? $sim : $nao],
            ]];
        }
        $ini = $total ? $pg * EmailsCaixa::POR_PAGINA + 1 : 0; $fim = $pg * EmailsCaixa::POR_PAGINA + count($lin);
        $q = static function (int $p) use ($g): string { $x = $g; $x['f'] = 1; $x['aba'] = 'enviados'; $x['pg'] = $p; unset($x['_']); return '?' . http_build_query($x); };
        $totTxt = $total >= EmailsCaixa::MAX_CONTAGEM ? $T('mais_de', 'mais de', 'more than', 'más de') . ' ' . number_format(EmailsCaixa::MAX_CONTAGEM, 0, ',', '.') : number_format($total, 0, ',', '.');
        $paginacao = '<div class="d-flex align-items-center gap-2 small text-muted mb-1 caixa-paginacao">'
            . ($pg > 0 ? '<a class="btn btn-sm btn-outline-secondary" href="' . $e($q($pg - 1)) . '" title="' . $e($T('anteriores', 'Resultados anteriores', 'Previous results', 'Resultados anteriores')) . '"><i class="bi bi-chevron-double-left"></i></a>' : '')
            . '<span>' . $e(sprintf($T('resultados', 'Resultados %s–%s de %s', 'Results %s–%s of %s', 'Resultados %s–%s de %s'), number_format($ini, 0, ',', '.'), number_format($fim, 0, ',', '.'), $totTxt))
            . ($total > EmailsCaixa::POR_PAGINA ? ' · ' . $e(sprintf($T('por_pagina', '%d por vez; o grid abaixo filtra e ordena estes resultados', '%d at a time; the grid below filters and sorts these results', '%d por vez; la cuadrícula filtra y ordena estos resultados'), EmailsCaixa::POR_PAGINA)) : '') . '</span>'
            . ($fim < $total ? '<a class="btn btn-sm btn-outline-secondary" href="' . $e($q($pg + 1)) . '" title="' . $e($T('proximos', 'Próximos resultados', 'Next results', 'Próximos resultados')) . '"><i class="bi bi-chevron-double-right"></i></a>' : '')
            . '</div>';
    } catch (Throwable $ex) {
        error_log('[caixa de e-mails] pesquisa: ' . $ex->getMessage());
        $avisos[] = $T('sem_427', 'A pesquisa dos e-mails enviados ainda não está disponível nesta empresa: aplique as migrações 426 e 427 (scripts\\aplicar-migracao-427-emails-pesquisa.php).',
            'The sent e-mail search is not available for this company yet: apply migrations 426 and 427.', 'La búsqueda de correos enviados aún no está disponible en esta empresa: aplique las migraciones 426 y 427.');
    }
} else {
    // ---- fila do greenportal ----
    $stFila = ['PENDENTE' => $T('fila.pendente', 'Pendente', 'Pending', 'Pendiente'), 'PROCESSANDO' => $T('fila.enviando', 'Enviando', 'Sending', 'Enviando'),
        'ERRO' => $T('sit.erro', 'Erro', 'Error', 'Error'), 'CANCELADA' => $T('fila.cancelado', 'Cancelado', 'Cancelled', 'Cancelado')];
    $badgeFila = ['PENDENTE' => 'text-bg-light', 'PROCESSANDO' => 'text-bg-info', 'ERRO' => 'text-bg-danger', 'CANCELADA' => 'text-bg-secondary'];
    $origem = ['NAO_CONFORMIDADE' => $T('origem.nc', 'Não conformidade', 'Nonconformity', 'No conformidad'), 'ALERTA' => $T('origem.alerta', 'Alerta', 'Alert', 'Alerta')];
    usort($fila, static fn($a, $b) => (int)$b['codemail'] <=> (int)$a['codemail']);
    $editar = !empty($perm['pode_editar']);
    foreach ($fila as $m) {
        $st = (string)$m['status'];
        if ($abaDaFila($st) !== $aba) continue;
        $para = trim((string)($m['nome_destinatario'] ?? '')) !== '' ? $m['nome_destinatario'] . ' <' . $m['destinatario'] . '>' : (string)$m['destinatario'];
        $acoes = '';
        if ($editar && in_array($st, ['ERRO', 'CANCELADA'], true)) $acoes = greenPortalGridLocalLinha('<button type="button" data-linha-acao="reenviar" data-fila-acao="email_reenviar" data-codigo="' . (int)$m['codemail'] . '"></button>');
        if ($editar && $st === 'PENDENTE') $acoes = greenPortalGridLocalLinha('<button type="button" data-linha-acao="cancelar" data-fila-acao="email_cancelar" data-codigo="' . (int)$m['codemail'] . '"></button>');
        $rows[] = ['cells' => [
            'CRIADO_EM' => ['text' => $A::data($m['criado_em'], true), 'sort' => $A::ordenacao($m['criado_em']), 'html' => $e($A::data($m['criado_em'], true)) . $acoes],
            'PARA' => ['text' => $para, 'title' => $para],
            'ASSUNTO' => ['text' => (string)$m['assunto'], 'title' => (string)$m['assunto']],
            'ORIGEM' => ['text' => $origem[(string)$m['origem']] ?? (string)$m['origem']],
            'STATUS' => ['text' => $stFila[$st] ?? $st, 'html' => '<span class="badge ' . ($badgeFila[$st] ?? 'text-bg-light') . '">' . $e($stFila[$st] ?? $st) . '</span>'],
            'TENTATIVAS' => ['text' => (string)(int)$m['tentativas']],
            'PROXIMA' => ['text' => $A::data($m['proxima_tentativa_em'] ?? '', true), 'sort' => $A::ordenacao($m['proxima_tentativa_em'] ?? '')],
            'ERRO' => ['text' => (string)($m['ultimo_erro'] ?? ''), 'title' => (string)($m['ultimo_erro'] ?? '')],
        ]];
    }
    $columns = [
        'CRIADO_EM' => ['label' => $T('col.criado', 'Criado em', 'Created on', 'Creado el'), 'filter' => 'none', 'width' => '118px'],
        'PARA' => ['label' => $T('col.para', 'Para', 'To', 'Para'), 'width' => '22%'],
        'ASSUNTO' => ['label' => $T('col.assunto', 'Assunto', 'Subject', 'Asunto')],
        'ORIGEM' => ['label' => $T('col.origem', 'Origem', 'Source', 'Origen'), 'filter' => 'select', 'width' => '130px'],
        'STATUS' => ['label' => $T('situacao', 'Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '100px'],
        'TENTATIVAS' => ['label' => $T('col.tentativas', 'Tentativas', 'Attempts', 'Intentos'), 'filter' => 'none', 'width' => '80px'],
        'PROXIMA' => ['label' => $T('col.proxima', 'Próxima tentativa', 'Next attempt', 'Próximo intento'), 'filter' => 'none', 'width' => '118px'],
        'ERRO' => ['label' => $aba === 'cancelados' ? $T('col.motivo', 'Motivo', 'Reason', 'Motivo') : $T('col.erro', 'Último erro', 'Last error', 'Último error')],
    ];
    if ($aba !== 'pendentes') unset($columns['PROXIMA']);
}

$abas = ['enviados' => [$T('aba.enviados', 'Enviados', 'Sent', 'Enviados'), 'bi-send-check', null],
    'pendentes' => [$T('aba.pendentes', 'Pendentes', 'Pending', 'Pendientes'), 'bi-hourglass-split', $qtdFila['pendentes']],
    'erro' => [$T('aba.erro', 'Erro', 'Error', 'Error'), 'bi-exclamation-triangle', $qtdFila['erro']],
    'cancelados' => [$T('aba.cancelados', 'Cancelados', 'Cancelled', 'Cancelados'), 'bi-x-circle', $qtdFila['cancelados']]];
$extras = '';
if (!empty($perm['pode_editar']) && in_array($aba, ['erro', 'cancelados'], true))
    $extras = '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="reenviar" disabled title="' . $e($T('reenviar', 'Reenviar o e-mail selecionado', 'Resend the selected e-mail', 'Reenviar el correo seleccionado')) . '" aria-label="' . $e($T('reenviar', 'Reenviar o e-mail selecionado', 'Resend the selected e-mail', 'Reenviar el correo seleccionado')) . '"><i class="bi bi-arrow-repeat"></i></button>';
if (!empty($perm['pode_editar']) && $aba === 'pendentes')
    $extras = '<button type="button" class="btn btn-sm btn-outline-danger grid-crud-button" data-grid-acao-linha="cancelar" disabled title="' . $e($T('cancelar', 'Cancelar o e-mail selecionado (pode ser reenviado depois, na aba Cancelados)', 'Cancel the selected e-mail (it can be resent later)', 'Cancelar el correo seleccionado (puede reenviarse después)')) . '" aria-label="' . $e($T('cancelar_a', 'Cancelar o e-mail selecionado', 'Cancel the selected e-mail', 'Cancelar el correo seleccionado')) . '"><i class="bi bi-x-circle"></i></button>';
$vazio = $aba === 'enviados' ? $T('vazio.enviados', 'Nenhum e-mail encontrado com estes filtros.', 'No e-mails match these filters.', 'Ningún correo con estos filtros.')
    : $T('vazio.fila', 'Nenhum e-mail nesta situação.', 'No e-mails in this status.', 'Ningún correo en esta situación.');
?>
<!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($T('titulo', 'Caixa de e-mails', 'E-mail box', 'Bandeja de correos')) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>
.caixa-abas{font-size:12px}.caixa-abas .nav-link{padding:.35rem .8rem;color:#294a3f}.caixa-abas .nav-link.active{font-weight:600}
.caixa-filtros{background:#fbfdfc;font-size:12px}.caixa-filtros .form-label{font-size:11px}.caixa-filtros .input-group-text{padding:0 .4rem;font-size:11px}
.caixa-linha{display:flex;flex-wrap:wrap;gap:6px;align-items:flex-end}.caixa-f{flex:0 0 auto;min-width:0}
.caixa-f-ver{width:170px}.caixa-f-data{width:118px}.caixa-f-sel{width:112px}.caixa-f-dest{flex:1 1 150px}.caixa-f-texto{flex:1 1 200px}
.caixa-f .form-select,.caixa-f .form-control{font-size:11px}
.emails-grid-fragment th[data-column="PARA"]{width:20%}
</style>
</head><body data-transacao="administracao_emailsenviados" data-csrf="<?= $e($A::csrf()) ?>" data-api="api/nc_administracao.php">
<div class="px-2 pt-2">
<ul class="nav nav-tabs caixa-abas mb-2">
<?php foreach ($abas as $k => [$rot, $ic, $n]): ?>
  <li class="nav-item"><a class="nav-link<?= $k === $aba ? ' active' : '' ?>" href="?aba=<?= $e($k) ?>"><i class="bi <?= $e($ic) ?> me-1"></i><?= $e($rot) ?><?php if ($n !== null): ?> <span class="badge rounded-pill <?= $n ? ($k === 'erro' ? 'text-bg-danger' : 'text-bg-secondary') : 'text-bg-light' ?>"><?= (int)$n ?></span><?php endif; ?></a></li>
<?php endforeach; ?>
</ul>
<div data-nc-aviso hidden></div>
<?= $form ?>
<?= $paginacao ?>
</div>
<?php greenPortalGridLocal([
    'transaction' => 'administracao_emailsenviados', 'fragment_class' => 'emails-grid-fragment', 'id' => 'emailsGrid',
    'columns' => $columns, 'cell_boxes' => true, 'buttons' => ['columns' => true], 'page_size' => 50,
    'open_button' => $aba === 'enviados', 'extras' => $extras,
    'rows' => $rows, 'default_sort' => [$aba === 'enviados' ? 'ENVIADO_EM' : 'CRIADO_EM', 'desc'],
    'empty' => $vazio, 'notice' => implode(' ', $avisos),
]); ?>
<?php greenPortalToolbarGrupos('.emails-grid-fragment', ['operacoes' => ['[data-grid-abrir-selecionado]']]); ?>
<?php greenPortalGridLocalScripts(); ?>
<script src="../assets/js/nc-administracao.js?v=1"></script>
<script>
// Reenviar (Erro / Cancelados) e Cancelar (Pendentes): botão da barra → botão escondido da linha selecionada (grid-local.js)
document.addEventListener('click', function (ev) {
  var b = ev.target.closest('[data-fila-acao]'); if (!b) return;
  b.disabled = true;
  GPNcAdmin.gravar(b.getAttribute('data-fila-acao'), { codigo: Number(b.getAttribute('data-codigo')) }).then(function () { window.location.reload(); })
    .catch(function (e) { b.disabled = false; GPNcAdmin.aviso(e.message, 'danger'); });
});
// Pesquisa: o período "até" não pode ser antes do "de"
(function () {
  var f = document.querySelector('[data-caixa-filtros]'); if (!f) return;
  f.addEventListener('submit', function (ev) {
    var de = f.elements.de.value, ate = f.elements.ate.value;
    if (de && ate && ate < de) { ev.preventDefault(); GPNcAdmin.aviso(<?= json_encode($T('periodo_invalido', 'A data final do período é anterior à inicial.', 'The end date is before the start date.', 'La fecha final es anterior a la inicial.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, 'warning'); }
  });
}());
</script>
</body></html>
