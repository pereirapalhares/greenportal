<?php
declare(strict_types=1);

/*
 * Manutenção Legal › Levantamento por planilha (migração 472, 09/12/2026). Ver classes/LevantamentoPlanilha.php.
 * Só o ADMINISTRADOR (PermissaoTransacao::MENUS_SO_ADMIN): escolhe a empresa (empresas migradas), baixa o modelo, envia a
 * planilha, manda a IA analisar unidade por unidade e aplica ou recusa as propostas marcadas.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/LevantamentoPlanilha.php';
require_once dirname(__DIR__) . '/classes/RequisitoResponsaveis.php';
use PaginaSimples as P;
use LevantamentoPlanilha as LP;

$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || in_array((string)($_GET['acao'] ?? ''), ['analisar', 'padrao'], true);
P::abrir('LEGISLACAO_LEVANTAMENTO_PLANILHA', $ajax);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), $ajax);
$csrf = P::csrf('levant_csrf');
$nome = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['login'] ?? ('#' . P::$uid));
$json = static function (array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$empresas = LegislacaoEmpresas::migradas();
$empresa = (int)($_POST['empresa'] ?? $_GET['empresa'] ?? 0);
if (!isset($empresas[$empresa])) $empresa = 0;
$levant = (int)($_POST['levant'] ?? $_GET['levant'] ?? 0);
$audit = static function (string $acao, array $det) use ($empresa): void { try { AuditService::record(P::$pdo, 'manutencaolegal_levantamento_planilha', $acao, 'SUCESSO', 'ml_levant', (string)$empresa, $det); } catch (Throwable) {} };

// modelo (download)
if (($_GET['acao'] ?? '') === 'modelo' && $empresa) {
    $arq = tempnam(sys_get_temp_dir(), 'lev') . '.xlsx';
    LP::modelo($empresa, $arq, $nome);
    $audit('MODELO', ['empresa' => $empresas[$empresa]['nome']]);
    $nomeArq = 'levantamento_' . preg_replace('/[^A-Za-z0-9]+/', '_', $empresas[$empresa]['nome']) . '_' . date('Ymd') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nomeArq . '"');
    header('Content-Length: ' . filesize($arq));
    readfile($arq); @unlink($arq); exit;
}

if ($ajax) {
    if (($_GET['acao'] ?? '') === 'padrao') {
        // 09/12/2026: olho ao lado do código da lei — texto do Padrão do catálogo
        $l = AplicabilidadePerguntas::leiPorCodigo((string)($_GET['codigo'] ?? ''));
        if (!$l) $json(['ok' => false, 'message' => P::L('Lei não encontrada pelo código.', 'Law not found by code.', 'Ley no encontrada por el código.')], 404);
        $json(['ok' => true, 'codigo' => (string)$l['CODIGO'], 'padrao' => trim((string)($l['PADRAO'] ?? ''))]);
    }
    P::conferirCsrf('levant_csrf', true);
    $acao = (string)($_POST['acao'] ?? '');
    if (!$empresa) $json(['ok' => false, 'message' => P::L('Escolha a empresa.', 'Choose the company.', 'Elija la empresa.')], 422);
    try {
        $p = LP::pdo($empresa);
        if (!LP::instalada($p)) $json(['ok' => false, 'message' => P::L('Levantamento por planilha não instalado nesta empresa (migração 472).', 'Not installed in this company (migration 472).', 'No instalado en esta empresa (migración 472).')], 503);
        if ($acao === 'enviar') {
            $f = $_FILES['planilha'] ?? null;
            if (!$f || (int)$f['error'] !== UPLOAD_ERR_OK) $json(['ok' => false, 'message' => P::L('Escolha a planilha.', 'Choose the spreadsheet.', 'Elija la planilla.')], 422);
            $r = LP::importar($empresa, (string)$f['tmp_name'], (string)$f['name'], $nome);
            if ($r['ok']) $audit('ENVIAR', ['arquivo' => $f['name']] + $r);
            $json($r + ['ok' => $r['ok']], $r['ok'] ? 200 : 422);
        }
        if ($acao === 'analisar') {
            $r = LP::analisar($empresa, $levant, (int)($_POST['unidade'] ?? 0), P::$idioma, 0);
            $audit('ANALISAR_IA', ['levant' => $levant, 'unidade' => (int)($_POST['unidade'] ?? 0)] + $r);
            $json(['ok' => true] + $r);
        }
        $ids = array_map('intval', (array)json_decode((string)($_POST['ids'] ?? '[]'), true));
        // 10/12/2026: responsável dos requisitos incluídos ("U:<codusuario>" ou "G:<codgrupo>"; vazio = sem responsável)
        $respSel = preg_match('/^([UG]):(\d+)$/', (string)($_POST['responsavel'] ?? ''), $mr) ? ['tipo' => $mr[1] === 'G' ? 'GRUPO' : 'USUARIO', 'id' => (int)$mr[2]] : null;
        if ($acao === 'aplicar') { $r = LP::aplicar($empresa, $levant, $ids, $nome, 0, $respSel); $audit('APLICAR', ['levant' => $levant, 'ids' => $ids] + $r); $json(['ok' => true] + $r); }
        if ($acao === 'desfazer') { $r = LP::desfazer($empresa, $levant, $ids, $nome, 0); $audit('DESFAZER', ['levant' => $levant, 'ids' => $ids] + $r); $json(['ok' => true] + $r); }
        if ($acao === 'recusar') { $n = LP::recusar($empresa, $levant, $ids, $nome); $audit('RECUSAR', ['levant' => $levant, 'ids' => $ids]); $json(['ok' => true, 'recusadas' => $n]); }
        $json(['ok' => false, 'message' => 'Ação inválida.'], 400);
    } catch (Throwable $e) { $json(['ok' => false, 'message' => $e->getMessage()], 500); }
}

// ---------------------------------------------------------------- tela
$lev = []; $uns = []; $props = []; $instalada = false; $nPerg = count(LP::perguntas());
if ($empresa) {
    $p = LP::pdo($empresa);
    $instalada = LP::instalada($p);
    if ($instalada) {
        $lev = array_map(static fn($r) => array_change_key_case($r, CASE_UPPER), LegislacaoEmpresas::ler($p, 'vw_ml_levant', [], 200));
        usort($lev, static fn($a, $b) => (int)$b['CODLEVANT'] <=> (int)$a['CODLEVANT']);
        if (!$levant && $lev) $levant = (int)$lev[0]['CODLEVANT'];
        if ($levant) {
            $uns = array_map(static fn($r) => array_change_key_case($r, CASE_UPPER), LegislacaoEmpresas::ler($p, 'vw_ml_levant_unidade', ['CODLEVANT' => $levant], 2000));
            usort($uns, static fn($a, $b) => strnatcasecmp((string)$a['DSCUNIDADE'], (string)$b['DSCUNIDADE']));
            $props = array_map(static fn($r) => array_change_key_case($r, CASE_UPPER), LegislacaoEmpresas::ler($p, 'vw_ml_levant_proposta', ['CODLEVANT' => $levant], 5000));
        }
    }
}
$acaoRot = ['INCLUIR' => [P::L('Incluir', 'Add', 'Incluir'), 'success'], 'TROCAR' => [P::L('Trocar versão', 'Replace version', 'Cambiar versión'), 'primary'],
    'INATIVAR' => [P::L('Inativar', 'Deactivate', 'Inactivar'), 'danger'], 'MANTER' => [P::L('Manter', 'Keep', 'Mantener'), 'secondary']];
$decRot = ['PENDENTE' => P::L('Pendente', 'Pending', 'Pendiente'), 'APLICADA' => P::L('Aplicada', 'Applied', 'Aplicada'), 'RECUSADA' => P::L('Recusada', 'Rejected', 'Rechazada'), 'MANTIDA' => P::L('Mantida', 'Kept', 'Mantenida')];
$sitUn = ['PENDENTE' => [P::L('Aguardando IA', 'Waiting for AI', 'Esperando IA'), 'secondary'], 'ANALISADA' => [P::L('Em revisão', 'In review', 'En revisión'), 'warning'], 'APLICADA' => [P::L('Concluída', 'Done', 'Concluida'), 'success']];
$custo = 0.0;
try { $s = P::$pdo->query("SELECT COALESCE(AVG(CUSTO_BRL), 0) FROM vw_ia_consumo WHERE TIPO IN ('LEG_LEVANTAMENTO', 'LEG_APLICAB_PERGUNTA') AND SUCESSO = 1"); $custo = (float)$s->fetchColumn(); $s->closeCursor(); } catch (Throwable) {}
$titulo = P::L('Levantamento por planilha', 'Spreadsheet survey', 'Levantamiento por planilla');
P::cabecalho($titulo, 'bi-file-earmark-spreadsheet', 'manutencaolegal_levantamento_planilha', '.lp-pd{color:#6c757d;font-size:11px}.lp-lei{display:inline-flex;align-items:center;white-space:nowrap}.lp-lei .btn{line-height:1;color:var(--gp-primary,#062143)}.ps .grid-local-fragment.lp-grid-un{min-height:0}.ps .grid-local-fragment.lp-grid-un .menu-grid-form{height:auto;max-height:34vh;min-height:0}.ps .lp-grid-prop .menu-grid-form{height:58vh}#lpPadrao .lp-padrao-texto{white-space:pre-wrap;font-size:13px;line-height:1.5}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Baixe o modelo da empresa, preencha as respostas às perguntas-chave por unidade (com observação, se quiser) e envie. A IA propõe os requisitos ou, se a unidade já tem, só os ajustes; nada muda nos requisitos até você aplicar as propostas marcadas.', 'Download the company template, fill in the answers to the key questions per unit (with a note, if you want) and upload it. The AI proposes the requirements or, if the unit already has them, only the adjustments; nothing changes until you apply the checked proposals.', 'Baje el modelo de la empresa, complete las respuestas a las preguntas clave por unidad (con observación, si quiere) y envíelo. La IA propone los requisitos o, si la unidad ya los tiene, solo los ajustes; nada cambia hasta que aplique las propuestas marcadas.')) ?></p>
<div id="lp" data-csrf="<?= P::e($csrf) ?>" data-empresa="<?= $empresa ?>" data-levant="<?= $levant ?>">
<?php // barra própria num envoltório só dela: o agrupador de botões (toolbar-grupos.js) trata o pai da barra como o fragmento e puxaria os botões dos grids abaixo
?><div class="lp-barra-topo"><?php P::barraEdicao(['transaction' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA']); ?></div>
<form method="get" class="d-flex flex-wrap gap-2 align-items-center mb-2"><label class="small fw-semibold"><?= P::e(P::L('Empresa', 'Company', 'Empresa')) ?></label>
<select name="empresa" class="form-select form-select-sm" style="max-width:280px" onchange="this.form.submit()"><option value=""><?= P::e(P::L('Escolha…', 'Choose…', 'Elija…')) ?></option><?php foreach ($empresas as $c => $e): ?><option value="<?= $c ?>"<?= $c === $empresa ? ' selected' : '' ?>><?= P::e($e['nome']) ?></option><?php endforeach; ?></select>
<?php if ($lev): ?><label class="small fw-semibold ms-2"><?= P::e(P::L('Levantamento', 'Survey', 'Levantamiento')) ?></label><select name="levant" class="form-select form-select-sm" style="max-width:360px" onchange="this.form.submit()"><?php foreach ($lev as $l): ?><option value="<?= (int)$l['CODLEVANT'] ?>"<?= (int)$l['CODLEVANT'] === $levant ? ' selected' : '' ?>>#<?= (int)$l['CODLEVANT'] ?> · <?= P::e(P::celData((string)$l['CRIADO_EM'])['text'] . ' · ' . $l['ARQUIVO'] . ' · ' . ($l['SITUACAO'] === 'CONCLUIDO' ? P::L('concluído', 'done', 'concluido') : P::L('em análise', 'in analysis', 'en análisis'))) ?></option><?php endforeach; ?></select><?php endif; ?></form>
<?php if ($empresa && !$instalada): ?><div class="alert alert-warning py-1 px-2 small"><?= P::e(P::L('Levantamento por planilha não instalado nesta empresa (migração 472).', 'Not installed in this company (migration 472).', 'No instalado en esta empresa (migración 472).')) ?></div>
<?php elseif ($empresa): ?>
<div class="card mb-2"><div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
<a class="btn btn-sm btn-outline-primary" href="?acao=modelo&amp;empresa=<?= $empresa ?>"><i class="bi bi-download me-1"></i><?= P::e(P::L('Baixar modelo', 'Download template', 'Bajar modelo')) ?></a>
<span class="small text-muted"><?= count(LegislacaoEmpresas::unidades($empresa)) ?> <?= P::e(P::L('unidade(s) ×', 'unit(s) ×', 'unidad(es) ×')) ?> <?= $nPerg ?> <?= P::e(P::L('pergunta(s)-chave aprovada(s)', 'approved key question(s)', 'pregunta(s) clave aprobada(s)')) ?></span>
<input type="file" class="form-control form-control-sm ms-auto" style="max-width:280px" accept=".xlsx,.xls,.csv" data-lp-arquivo>
<button type="button" class="btn btn-sm btn-primary" data-lp-enviar><i class="bi bi-upload me-1"></i><?= P::e(P::L('Enviar planilha', 'Upload spreadsheet', 'Enviar planilla')) ?></button></div>
<div class="px-3 pb-2 small d-none" data-lp-erros></div></div>
<div class="alert d-none py-1 px-2 small" data-lp-msg></div>
<?php if ($levant && $uns):
$nomesUn = []; foreach ($uns as $u) $nomesUn[(int)$u['CODUNIDADE']] = (string)($u['DSCUNIDADE'] ?: $u['CODUNIDADE']);
$rotPadrao = P::L('Ler Padrão', 'Read Standard', 'Leer Patrón'); $rotPdf = P::L('Íntegra da norma', 'Full text of the standard', 'Texto íntegro de la norma');
// código da lei com os dois ícones à esquerda: olho = Padrão; PDF = texto da lei (mesmo padrão de Requisitos legais e Perguntas de aplicabilidade)
$lei = static fn(string $cod): string => $cod === '' ? '' : '<span class="lp-lei"><button type="button" class="btn btn-link btn-sm p-0 me-1" data-lp-padrao="' . P::e($cod) . '" title="' . P::e($rotPadrao) . '" aria-label="' . P::e($rotPadrao) . '"><i class="bi bi-eye"></i></button>'
    . '<button type="button" class="btn btn-link btn-sm p-0 me-1" data-lp-pdf="' . P::e($cod) . '" title="' . P::e($rotPdf) . '" aria-label="' . P::e($rotPdf) . '"><i class="bi bi-file-earmark-pdf"></i></button><strong>' . P::e($cod) . '</strong></span>';
$rowsUn = [];
foreach ($uns as $u) {
    $s = $sitUn[(string)$u['SITUACAO']] ?? [(string)$u['SITUACAO'], 'secondary'];
    $resumo = trim((string)$u['RESUMO'] . ((string)$u['ERRO'] !== '' ? ' ' . $u['ERRO'] : ''));
    $rowsUn[] = ['cells' => [
        'UNIDADE' => ['text' => $nomesUn[(int)$u['CODUNIDADE']], 'html' => '<span class="fw-semibold">' . P::e($nomesUn[(int)$u['CODUNIDADE']]) . '</span>'],
        'SITUACAO' => ['text' => $s[0], 'html' => '<span class="badge text-bg-' . $s[1] . '">' . P::e($s[0]) . '</span>'],
        'PENDENTES' => ['text' => (string)(int)$u['PENDENTES'], 'sort' => sprintf('%05d', (int)$u['PENDENTES'])],
        'RESUMO' => ['text' => $resumo, 'title' => $resumo, 'html' => P::e((string)$u['RESUMO']) . ((string)$u['ERRO'] !== '' ? '<div class="text-warning">' . P::e((string)$u['ERRO']) . '</div>' : '')],
        'ANALISAR' => ['text' => '', 'html' => $u['SITUACAO'] !== 'APLICADA' ? '<button type="button" class="btn btn-sm btn-outline-primary py-0" data-lp-analisar="' . (int)$u['CODUNIDADE'] . '"><i class="bi bi-stars me-1"></i>' . P::e($u['SITUACAO'] === 'PENDENTE' ? P::L('Analisar', 'Analyze', 'Analizar') : P::L('Analisar de novo', 'Analyze again', 'Analizar de nuevo')) . '</button>' : ''],
    ], 'attrs' => 'data-lp-un="' . (int)$u['CODUNIDADE'] . '" data-sit="' . P::e($u['SITUACAO']) . '"'];
}
$nAguardam = count(array_filter($uns, static fn($u) => $u['SITUACAO'] === 'PENDENTE'));
$rotAnalisar = P::L('Analisar com IA as que aguardam', 'Analyze waiting ones with AI', 'Analizar con IA las que esperan');
?>
<div class="d-flex align-items-center gap-2 mt-2 mb-1"><strong class="small"><?= P::e(P::L('Unidades', 'Units', 'Unidades')) ?></strong><span class="small text-muted" data-lp-prog></span></div>
<?php P::grid(['transaction' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA', 'fragment_class' => 'lp-grid-un', 'id' => 'lpUnidades', 'rows' => $rowsUn, 'default_sort' => ['UNIDADE', 'asc'], 'buttons' => ['columns' => true],
    'columns' => [
        'UNIDADE' => ['label' => P::L('Unidade', 'Unit', 'Unidad'), 'width' => '200px'],
        'SITUACAO' => ['label' => P::L('Situação', 'Status', 'Estado'), 'filter' => 'select', 'width' => '130px'],
        'PENDENTES' => ['label' => P::L('Pendentes', 'Pending', 'Pendientes'), 'filter' => 'none', 'width' => '90px'],
        'RESUMO' => ['label' => P::L('Resumo da análise', 'Analysis summary', 'Resumen del análisis'), 'width' => '560px'],
        'ANALISAR' => ['label' => '', 'filter' => 'none', 'width' => '150px'],
    ],
    'extras' => '<button type="button" class="btn btn-sm btn-outline-primary" data-lp-analisar-todas' . ($nAguardam ? '' : ' disabled') . ' title="' . P::e($rotAnalisar) . '"><i class="bi bi-stars me-1"></i>' . P::e($rotAnalisar) . ' (' . $nAguardam . ')'
        . ($custo > 0 ? ' <span class="small opacity-75">~R$ ' . number_format($custo, 2, ',', '.') . '/' . P::e(P::L('unidade', 'unit', 'unidad')) . '</span>' : '') . '</button>',
    'empty' => P::L('Nenhuma unidade neste levantamento.', 'No unit in this survey.', 'Ninguna unidad en este levantamiento.')]); ?>
<?php if ($props):
$rowsProp = [];
foreach ($props as $x) {
    $a = $acaoRot[(string)$x['ACAO']] ?? [(string)$x['ACAO'], 'secondary']; $dec = (string)$x['DECISAO'];
    $marcavel = in_array($dec, ['PENDENTE', 'APLICADA'], true);
    $cod = (string)$x['CODIGO']; $sub = (string)($x['SUBSTITUI_CODIGO'] ?? '');
    $padrao = trim((string)$x['PADRAO']);
    $quem = trim((string)$x['DECIDIDO_POR']);
    $rowsProp[] = ['cells' => [
        'UNIDADE' => ['text' => $nomesUn[(int)$x['CODUNIDADE']] ?? ''],
        'ACAO' => ['text' => $a[0], 'html' => '<span class="badge text-bg-' . $a[1] . '">' . P::e($a[0]) . '</span>'],
        'NORMA' => ['text' => (string)$x['NORMA']],
        'LEI' => ['text' => trim($cod . ' ' . $sub), 'html' => $lei($cod) . ($x['ACAO'] === 'TROCAR' && $sub !== '' ? '<div class="lp-pd">' . P::e(P::L('no lugar de', 'instead of', 'en lugar de')) . ' ' . $lei($sub) . '</div>' : '')],
        'MOTIVO' => ['text' => (string)$x['MOTIVO'] . ' ' . $padrao, 'title' => $padrao, 'html' => P::e((string)$x['MOTIVO']) . ($padrao !== '' ? '<div class="lp-pd">' . P::e(mb_strimwidth($padrao, 0, 160, '…')) . '</div>' : '')],
        'DECISAO' => ['text' => $decRot[$dec] ?? $dec, 'html' => P::e($decRot[$dec] ?? $dec) . ((string)$x['RESULTADO'] !== '' ? '<div class="lp-pd">' . P::e((string)$x['RESULTADO']) . '</div>' : '') . ($quem !== '' ? '<div class="lp-pd">' . P::e($quem) . '</div>' : '')],
    ], 'actions' => $marcavel ? '<input type="checkbox" class="form-check-input" data-lp-ck data-grid-marcar>' : '',
    'attrs' => 'data-lp-prop="' . (int)$x['CODLEVANTPROP'] . '" data-un="' . (int)$x['CODUNIDADE'] . '" data-dec="' . P::e($dec) . '" data-acao="' . P::e($x['ACAO']) . '" data-grupo="' . P::e($dec) . '"'];
}
$btn = static fn(string $tipo, string $cls, string $ico, string $rot, string $dica = ''): string => '<button type="button" class="btn btn-sm ' . $cls . '" data-lp-decidir="' . $tipo . '" title="' . P::e($dica ?: $rot) . '"><i class="bi ' . $ico . ' me-1"></i>' . P::e($rot) . '</button>';
?>
<div class="d-flex align-items-center gap-2 mt-3 mb-1"><strong class="small"><?= P::e(P::L('Propostas', 'Proposals', 'Propuestas')) ?></strong><span class="small text-muted"><?= P::e(P::L('Marque na última coluna e use os botões da barra. O filtro começa nas pendentes.', 'Check in the last column and use the toolbar buttons. The filter starts on pending.', 'Marque en la última columna y use los botones de la barra. El filtro empieza en las pendientes.')) ?></span></div>
<?php P::grid(['transaction' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA', 'fragment_class' => 'lp-grid-prop', 'id' => 'lpPropostas', 'rows' => $rowsProp, 'default_sort' => ['UNIDADE', 'asc'], 'buttons' => ['columns' => true],
    'columns' => [
        'UNIDADE' => ['label' => P::L('Unidade', 'Unit', 'Unidad'), 'filter' => 'select', 'width' => '150px'],
        'ACAO' => ['label' => P::L('Ação', 'Action', 'Acción'), 'filter' => 'select', 'width' => '120px'],
        'NORMA' => ['label' => P::L('Norma (tipo e número)', 'Standard (type and number)', 'Norma (tipo y número)'), 'filter' => 'select', 'width' => '170px'],
        'LEI' => ['label' => P::L('Lei (Padrão · texto)', 'Law (Standard · text)', 'Ley (Patrón · texto)'), 'width' => '190px'],
        'MOTIVO' => ['label' => P::L('Motivo', 'Reason', 'Motivo'), 'width' => '420px'],
        'DECISAO' => ['label' => P::L('Decisão', 'Decision', 'Decisión'), 'filter' => 'select', 'width' => '140px'],
    ],
    'actions_label' => P::L('Marcar', 'Check', 'Marcar'), 'select_all' => true,
    'initial_group' => ['PENDENTE', $decRot['PENDENTE']],
    'extras' => $btn('aplicar', 'btn-success', 'bi-check2-all', P::L('Aplicar marcadas', 'Apply checked', 'Aplicar marcadas'))
        . $btn('recusar', 'btn-outline-danger', 'bi-x-lg', P::L('Recusar marcadas', 'Reject checked', 'Rechazar marcadas'))
        . $btn('desfazer', 'btn-outline-secondary', 'bi-arrow-counterclockwise', P::L('Desfazer marcadas', 'Undo checked', 'Deshacer marcadas'), P::L('Volta propostas aplicadas para pendente, desfazendo nos requisitos', 'Returns applied proposals to pending, undoing them in the requirements', 'Vuelve propuestas aplicadas a pendiente, deshaciéndolas en los requisitos')),
    'empty' => P::L('Nenhuma proposta.', 'No proposals.', 'Ninguna propuesta.')]); ?>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
</div>
<div class="modal fade" id="lpNormaAjuda" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-question-circle me-1"></i><?= P::e(P::L('Norma (tipo e número)', 'Standard (type and number)', 'Norma (tipo y número)')) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body small"><?= P::e(P::L('A Norma é calculada a partir do tipo, do número e do ano de cada lei do catálogo: Norma Regulamentadora vira "NR" + número (NR 01, NR 12); a portaria que aprovou uma NR vai para essa NR (ex.: Portaria SEPRT 6.730/2020 → NR 01); as demais ficam tipo + número/ano (Decreto 8.468/1976, NBR 9.843-1/2019, RDC 216/2004). Uma norma junta as versões e partes da mesma lei no catálogo (ex.: NR 01 = LIC4836, SSO3237, SSO3237A) e tem uma pergunta-chave. Não é o Assunto: o Assunto é a classificação temática das leis (Manutenção Legal › Assuntos) e aparece na coluna Assunto.', 'The Standard is calculated from each catalog law\'s type, number and year: a Regulatory Standard becomes "NR" + number (NR 01, NR 12); the ordinance that approved an NR goes to that NR (e.g. Ordinance SEPRT 6,730/2020 → NR 01); the others become type + number/year (Decree 8,468/1976, NBR 9,843-1/2019, RDC 216/2004). A standard groups the versions and parts of the same law in the catalog (e.g. NR 01 = LIC4836, SSO3237, SSO3237A) and has one key question. It is not the Subject: the Subject is the thematic classification of laws (Legal Maintenance › Subjects) and shows in the Subject column.', 'La Norma se calcula a partir del tipo, el número y el año de cada ley del catálogo: Norma Reglamentadora se vuelve "NR" + número (NR 01, NR 12); la ordenanza que aprobó una NR va a esa NR (ej.: Portaria SEPRT 6.730/2020 → NR 01); las demás quedan tipo + número/año (Decreto 8.468/1976, NBR 9.843-1/2019, RDC 216/2004). Una norma reúne las versiones y partes de la misma ley en el catálogo (ej.: NR 01 = LIC4836, SSO3237, SSO3237A) y tiene una pregunta clave. No es el Asunto: el Asunto es la clasificación temática de las leyes (Mantenimiento Legal › Asuntos) y aparece en la columna Asunto.')) ?></div></div></div></div>
<div class="modal fade" id="lpPadrao" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-eye me-1"></i><span data-lp-padrao-titulo></span></h6>
<button type="button" class="btn btn-sm btn-outline-primary ms-auto me-2" data-lp-padrao-pdf><i class="bi bi-file-earmark-pdf me-1"></i><?= P::e(P::L('Íntegra da norma', 'Full text of the standard', 'Texto íntegro de la norma')) ?></button><button type="button" class="btn-close ms-0" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><div class="lp-padrao-texto" data-lp-padrao-texto></div></div></div></div></div>
<div class="modal fade" id="lpConfirma" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header py-2"><h6 class="modal-title" data-lp-c-titulo></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body small"><div data-lp-c-texto></div><?php
// 10/12/2026: responsável padrão = o Gestor da empresa; o administrador pode trocar por outro usuário ou por uma equipe
$lpResp = ['usuarios' => [], 'grupos' => [], 'padrao' => null];
if ($empresa) { try { $pr = LegislacaoEmpresas::pdo($empresa); if (RequisitoResponsaveis::disponivel($pr)) $lpResp = RequisitoResponsaveis::opcoes($pr); } catch (Throwable) {} }
$lpPadrao = $lpResp['padrao'] ? 'U:' . (int)$lpResp['padrao']['id'] : '';
if ($lpResp['usuarios'] || $lpResp['grupos']): ?>
<div class="mt-3 d-none" data-lp-c-resp><label class="form-label mb-1 fw-semibold" for="lpResp"><?= P::e(P::L('Responsável dos requisitos incluídos', 'Owner of the added requirements', 'Responsable de los requisitos incluidos')) ?></label>
<select class="form-select form-select-sm" id="lpResp" data-lp-resp><option value=""><?= P::e(P::L('(sem responsável agora)', '(no owner for now)', '(sin responsable por ahora)')) ?></option>
<?php if ($lpResp['usuarios']): ?><optgroup label="<?= P::e(P::L('Usuários', 'Users', 'Usuarios')) ?>"><?php foreach ($lpResp['usuarios'] as $id => $n): ?><option value="U:<?= (int)$id ?>"<?= 'U:' . (int)$id === $lpPadrao ? ' selected' : '' ?>><?= P::e($n . ('U:' . (int)$id === $lpPadrao ? ' — ' . P::L('Gestor', 'Manager', 'Gestor') : '')) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
<?php if ($lpResp['grupos']): ?><optgroup label="<?= P::e(P::L('Equipes', 'Teams', 'Equipos')) ?>"><?php foreach ($lpResp['grupos'] as $id => $n): ?><option value="G:<?= (int)$id ?>"><?= P::e($n) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
</select><div class="form-text"><?= P::e($lpPadrao !== '' ? P::L('Vem o Gestor da empresa; troque se for outra pessoa ou uma equipe. Ele recebe o aviso de atribuição em Alertas. Quem já respondia pelo requisito continua.', 'The company manager comes preselected; change it if needed. They get the assignment notice in Alerts. Existing owners stay.', 'Viene el Gestor de la empresa; cámbielo si es otra persona o un equipo. Recibe el aviso de asignación en Alertas. Quien ya respondía sigue.') : P::L('A empresa não tem usuário com o perfil Gestor: escolha o responsável.', 'The company has no user with the Manager profile: choose the owner.', 'La empresa no tiene usuario con el perfil Gestor: elija el responsable.')) ?></div></div>
<?php endif; ?></div><div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= P::e(P::L('Cancelar', 'Cancel', 'Cancelar')) ?></button><button type="button" class="btn btn-sm btn-primary" data-lp-c-ok><?= P::e(P::L('Confirmar', 'Confirm', 'Confirmar')) ?></button></div></div></div></div>
<?php
$TX = ['enviando' => P::L('Conferindo a planilha…', 'Checking the spreadsheet…', 'Verificando la planilla…'), 'erros' => P::L('A planilha tem {n} erro(s); nada foi gravado:', 'The spreadsheet has {n} error(s); nothing was saved:', 'La planilla tiene {n} error(es); nada se guardó:'),
    'enviado' => P::L('Planilha aceita: {u} unidade(s), {r} resposta(s). Agora clique em Analisar com IA.', 'Spreadsheet accepted: {u} unit(s), {r} answer(s). Now click Analyze with AI.', 'Planilla aceptada: {u} unidad(es), {r} respuesta(s). Ahora haga clic en Analizar con IA.'),
    'analisando' => P::L('IA analisando {i} de {n}…', 'AI analyzing {i} of {n}…', 'IA analizando {i} de {n}…'), 'escolha' => P::L('Escolha a planilha.', 'Choose the spreadsheet.', 'Elija la planilla.'),
    'marque' => P::L('Marque as propostas.', 'Check the proposals.', 'Marque las propuestas.'), 'aplicar_t' => P::L('Aplicar nos requisitos legais', 'Apply to legal requirements', 'Aplicar en los requisitos legales'),
    'recusar_t' => P::L('Recusar propostas', 'Reject proposals', 'Rechazar propuestas'), 'conta' => P::L('{inc} inclusão(ões), {tro} troca(s) de versão e {ina} inativação(ões) serão gravadas nos requisitos das unidades. Inativar preserva o histórico e as evidências e pode ser desfeito em Requisitos inativados.', '{inc} addition(s), {tro} version replacement(s) and {ina} deactivation(s) will be saved in the units\' requirements. Deactivating keeps history and evidence and can be undone in Deactivated requirements.', '{inc} inclusión(es), {tro} cambio(s) de versión y {ina} inactivación(es) se guardarán en los requisitos de las unidades. Inactivar preserva el historial y las evidencias y se puede deshacer en Requisitos inactivados.'),
    'desfazer_t' => P::L('Desfazer propostas aplicadas', 'Undo applied proposals', 'Deshacer propuestas aplicadas'),
    'conta_d' => P::L('{n} proposta(s) aplicada(s) voltam para pendente: inativações são reativadas e inclusões ficam inativadas (com histórico em Requisitos inativados).', '{n} applied proposal(s) go back to pending: deactivations are reactivated and additions are deactivated (with history in Deactivated requirements).', '{n} propuesta(s) aplicada(s) vuelven a pendiente: las inactivaciones se reactivan y las inclusiones quedan inactivadas (con historial en Requisitos inactivados).'),
    'so_aplicadas' => P::L('Marque só propostas aplicadas para desfazer.', 'Check only applied proposals to undo.', 'Marque solo propuestas aplicadas para deshacer.'),
    'so_pendentes' => P::L('Marque só propostas pendentes.', 'Check only pending proposals.', 'Marque solo propuestas pendientes.'),
    'norma_titulo' => P::L('Norma (tipo e número)', 'Standard (type and number)', 'Norma (tipo y número)'), 'norma_ajuda' => P::L('Como a Norma é montada (clique)', 'How the Standard is built (click)', 'Cómo se arma la Norma (clic)'),
    'padrao' => P::L('Padrão', 'Standard', 'Patrón'), 'pdf' => P::L('Íntegra da norma', 'Full text of the standard', 'Texto íntegro de la norma'), 'sem_padrao' => P::L('Esta lei não tem Padrão cadastrado.', 'This law has no Standard registered.', 'Esta ley no tiene Patrón registrado.'),
    'conta_r' => P::L('{n} proposta(s) ficarão recusadas; a IA recebe as recusas na próxima análise.', '{n} proposal(s) will be rejected; the AI receives the rejections in the next analysis.', '{n} propuesta(s) quedarán rechazadas; la IA recibe los rechazos en el próximo análisis.')];
ob_start(); ?>
<script>
(function () {
  var raiz = document.getElementById('lp'); if (!raiz) return;
  var csrf = raiz.dataset.csrf, empresa = raiz.dataset.empresa, levant = raiz.dataset.levant, TX = <?= json_encode($TX, JSON_UNESCAPED_UNICODE) ?>;
  function f(t, o) { return String(t).replace(/\{(\w+)\}/g, function (_, k) { return o[k] == null ? '' : o[k]; }); }
  function msg(t, tipo) { var m = raiz.querySelector('[data-lp-msg]'); if (!m) return; m.className = 'alert py-1 px-2 small alert-' + (tipo || 'info') + (t ? '' : ' d-none'); m.textContent = t || ''; }
  function post(d, arquivo) { var b = arquivo ? new FormData() : new URLSearchParams(); Object.keys(d).forEach(function (k) { b.append(k, d[k]); }); if (arquivo) b.append('planilha', arquivo); b.append('csrf', csrf); b.append('empresa', empresa); b.append('levant', levant);
    return fetch(location.pathname, { method: 'POST', credentials: 'same-origin', body: b }).then(function (r) { return r.json(); }); }
  function recarregar(lv) { var u = new URL(location.href); u.searchParams.set('empresa', empresa); if (lv) u.searchParams.set('levant', lv); location.replace(u.toString()); }
  var be = raiz.querySelector('[data-lp-enviar]');
  if (be) be.addEventListener('click', function () {
    var arq = raiz.querySelector('[data-lp-arquivo]').files[0], er = raiz.querySelector('[data-lp-erros]'); er.classList.add('d-none');
    if (!arq) { msg(TX.escolha, 'warning'); return; }
    be.disabled = true; msg(TX.enviando, 'info');
    post({ acao: 'enviar' }, arq).then(function (r) {
      be.disabled = false;
      if (!r.ok) { msg('', ''); er.classList.remove('d-none'); er.innerHTML = '<div class="text-danger fw-semibold">' + f(TX.erros, { n: r.total_erros || (r.erros || []).length || 1 }) + '</div><ul class="mb-0">' + (r.erros || [r.message]).map(function (x) { var li = document.createElement('li'); li.textContent = x; return li.outerHTML; }).join('') + '</ul>'; return; }
      msg(f(TX.enviado, { u: r.unidades, r: r.respostas }), 'success'); setTimeout(function () { recarregar(r.codlevant); }, 1200);
    }).catch(function () { be.disabled = false; });
  });
  function analisar(lista) {
    var i = 0, prog = raiz.querySelector('[data-lp-prog]'), erros = [];
    raiz.querySelectorAll('[data-lp-analisar],[data-lp-analisar-todas]').forEach(function (b) { b.disabled = true; });
    (function proximo() {
      if (i >= lista.length) { if (erros.length) msg(erros.join(' · '), 'danger'); setTimeout(function () { recarregar(levant); }, erros.length ? 4000 : 300); return; }
      var un = lista[i++]; prog.textContent = f(TX.analisando, { i: i, n: lista.length });
      post({ acao: 'analisar', unidade: un }).then(function (r) { if (!r.ok) erros.push(r.message); }).catch(function () { erros.push('erro'); }).then(proximo);
    })();
  }
  raiz.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-lp-analisar]'); if (b) { analisar([b.dataset.lpAnalisar]); return; }
    if (ev.target.closest('[data-lp-analisar-todas]')) { analisar(Array.prototype.map.call(raiz.querySelectorAll('[data-lp-un][data-sit="PENDENTE"]'), function (tr) { return tr.dataset.lpUn; })); return; }
    var d = ev.target.closest('[data-lp-decidir]'); if (d) decidir(d.dataset.lpDecidir);
  });
  // 09/12/2026: ? ao lado do rótulo da coluna Norma (o grid não aceita HTML no rótulo; o botão entra depois de montado)
  (function () {
    var th = document.querySelector('th[data-column="NORMA"] .column-heading span'); if (!th || th.querySelector('[data-norma-ajuda]')) return;
    var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-link btn-sm p-0 ms-1 align-baseline'; b.setAttribute('data-norma-ajuda', ''); b.title = TX.norma_ajuda; b.setAttribute('aria-label', TX.norma_titulo);
    b.innerHTML = '<i class="bi bi-question-circle"></i>'; th.insertBefore(b, th.firstChild ? th.firstChild.nextSibling : null);
    var el = document.getElementById('lpNormaAjuda'), m = bootstrap.Modal.getOrCreateInstance(el);
    b.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); m.show(); });
    b.addEventListener('mousedown', function (ev) { ev.stopPropagation(); });
  })();
  // 09/12/2026: olho = Padrão; PDF = texto da lei (popup padrão do portal com o visualizador de PDF)
  var padraoEl = document.getElementById('lpPadrao'), padraoModal = bootstrap.Modal.getOrCreateInstance(padraoEl);
  function abrirPadrao(cod) {
    padraoEl.querySelector('[data-lp-padrao-titulo]').textContent = TX.padrao + ': ' + cod; padraoEl.querySelector('[data-lp-padrao-pdf]').dataset.lpPdf = cod;
    var t = padraoEl.querySelector('[data-lp-padrao-texto]'); t.textContent = '…'; padraoModal.show();
    fetch(location.pathname + '?acao=padrao&codigo=' + encodeURIComponent(cod), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (r) { t.textContent = r.ok ? (r.padrao || TX.sem_padrao) : (r.message || 'Erro'); }).catch(function () { t.textContent = 'Erro'; });
  }
  function abrirPdf(cod) {
    if (!/^[A-Za-z0-9_-]+$/.test(cod)) return;
    var src = 'visualizadopdf.php?codigo=' + encodeURIComponent(cod) + '&transacao=LEGISLACAO', titulo = TX.pdf + ': ' + cod, url = new URL('visualizador_pdf.php?src=' + encodeURIComponent(src) + '&nome=' + encodeURIComponent(cod), location.href).toString(), host = null;
    try { host = window.top && window.top.GreenPortalPopups && window.top.jQuery ? window.top : null; } catch (e) { host = null; }
    if (host) host.GreenPortalPopups.transacaoIndependente({ titulo: titulo, conteudo: host.jQuery('<iframe>', { src: url, title: titulo, style: 'width:100%;height:100%;border:0;display:block;' }), redimensionavel: true });
    else window.open(url, '_blank', 'noopener');
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-lp-padrao],[data-lp-pdf]'); if (!b) return;
    ev.preventDefault(); ev.stopPropagation();
    if (b.hasAttribute('data-lp-padrao')) abrirPadrao(b.dataset.lpPadrao); else abrirPdf(b.dataset.lpPdf);
  }, true);
  var modalEl = document.getElementById('lpConfirma');
  function decidir(tipo) {
    var trs = Array.prototype.filter.call(raiz.querySelectorAll('[data-lp-prop]'), function (tr) { var c = tr.querySelector('[data-lp-ck]'); return c && c.checked; });
    if (!trs.length) { msg(TX.marque, 'warning'); return; }
    var aplicadas = trs.filter(function (tr) { return tr.dataset.dec === 'APLICADA'; }).length;
    if (tipo === 'desfazer' && aplicadas !== trs.length) { msg(TX.so_aplicadas, 'warning'); return; }
    if (tipo !== 'desfazer' && aplicadas) { msg(TX.so_pendentes, 'warning'); return; }
    var c = { INCLUIR: 0, TROCAR: 0, INATIVAR: 0 }; trs.forEach(function (tr) { c[tr.dataset.acao] = (c[tr.dataset.acao] || 0) + 1; });
    modalEl.querySelector('[data-lp-c-titulo]').textContent = tipo === 'aplicar' ? TX.aplicar_t : (tipo === 'desfazer' ? TX.desfazer_t : TX.recusar_t);
    var rb = modalEl.querySelector('[data-lp-c-resp]'); if (rb) rb.classList.toggle('d-none', !(tipo === 'aplicar' && (c.INCLUIR + c.TROCAR) > 0));
    modalEl.querySelector('[data-lp-c-texto]').textContent = tipo === 'aplicar' ? f(TX.conta, { inc: c.INCLUIR, tro: c.TROCAR, ina: c.INATIVAR }) : (tipo === 'desfazer' ? f(TX.conta_d, { n: trs.length }) : f(TX.conta_r, { n: trs.length }));
    var ok = modalEl.querySelector('[data-lp-c-ok]'), modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    ok.onclick = function () { ok.disabled = true; post({ acao: tipo, ids: JSON.stringify(trs.map(function (tr) { return Number(tr.dataset.lpProp); })), responsavel: (tipo === 'aplicar' && rb && !rb.classList.contains('d-none')) ? (rb.querySelector('select').value || '') : '' }).then(function (r) {
      ok.disabled = false; modal.hide(); if (!r.ok) { msg(r.message, 'danger'); return; }
      if (r.erros && r.erros.length) { msg(r.erros.join(' · '), 'warning'); setTimeout(function () { recarregar(levant); }, 4000); } else recarregar(levant); }).catch(function () { ok.disabled = false; }); };
    modal.show();
  }
})();
</script>
<?php P::rodape((string)ob_get_clean());
