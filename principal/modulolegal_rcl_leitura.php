<?php
declare(strict_types=1);

/*
 * Módulo Legal › RCL — revisões e leitura (Revisão G item 42; migração 421, 26/11/2026).
 * A RCL (Relação de Leis) gerada pela consultoria grava o resumo do dia em legislacaoxrevisoes (migração 385). Aqui o usuário
 * da empresa vê as revisões, da mais nova para a mais antiga, e registra que leu ("Marcar como lida"): rcl_leitura.
 * Quem pode editar a tela (ou o ADM da empresa) vê também quem já leu cada revisão e quem ainda não leu.
 * Leitura por sp_crud_select; gravação por sp_crud_insert.
 * 06/12/2026: grid padrão do portal (P::grid: barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação);
 * coluna de marcação (a do cabeçalho marca as não lidas da página) e "Marcar como lidas" na barra.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
use PaginaSimples as P;

P::abrir('RCL_LEITURA');
if (!P::existe('rcl_leitura')) P::sair(503, P::L('A leitura da RCL ainda não foi instalada nesta empresa (migração 421).', 'RCL reading is not installed yet (migration 421).', 'La lectura de la RCL aún no fue instalada (migración 421).'));
$csrf = P::csrf('rcl_leitura_csrf');
$perfil = strtoupper((string)preg_replace('/[\s_-]+/', ' ', (string)($_SESSION['usuario']['codigo_perfil'] ?? '')));
$gestor = P::pode('editar') || in_array($perfil, ['ADMINISTRADOR', 'ADM DA EMPRESA', 'ADM EMPRESA'], true);

$revisoes = P::existe('legislacaoxrevisoes') ? P::sel('legislacaoxrevisoes', [], 2000) : [];
$pk = '';
foreach (array_keys($revisoes[0] ?? []) as $k) if (str_starts_with($k, 'COD')) { $pk = $k; break; }
if ($pk === '') foreach (['CHAVE', 'ID'] as $k) if (array_key_exists($k, $revisoes[0] ?? [])) { $pk = $k; break; }   // legado: chave
$data = static fn(array $r): string => (string)($r['DATA'] ?? $r['DATA_REVISAO'] ?? '');
usort($revisoes, static fn($a, $b) => [$data($b), (int)($b[$pk] ?? 0)] <=> [$data($a), (int)($a[$pk] ?? 0)]);
$revisoes = array_slice($revisoes, 0, 300);

$msg = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $pk !== '') {
    P::conferirCsrf('rcl_leitura_csrf');
    $ids = array_filter(array_map('intval', (array)($_POST['lidas'] ?? [])));
    $minhas = [];
    foreach (P::sel('rcl_leitura', ['CODUSUARIO' => P::$uid], 5000) as $l) $minhas[(int)$l['CODREVISAO']] = true;
    $validas = array_flip(array_map(static fn($r) => (int)$r[$pk], $revisoes));
    $n = 0;
    foreach ($ids as $id) if (isset($validas[$id]) && !isset($minhas[$id])) { P::ins('rcl_leitura', ['CODREVISAO' => $id, 'CODUSUARIO' => P::$uid]); $n++; }
    AuditService::record(P::$pdo, 'modulolegal_rcl_leitura', 'MARCAR_LIDA', 'SUCESSO', 'rcl_leitura', null, ['qtd' => $n]);
    $msg = sprintf(P::L('%d revisão(ões) marcada(s) como lida(s).', '%d revision(s) marked as read.', '%d revisión(es) marcada(s) como leída(s).'), $n);
}
$leituras = [];
foreach (P::sel('vw_rcl_leitura', [], 50000) as $l) $leituras[(int)$l['CODREVISAO']][(int)$l['CODUSUARIO']] = ['nome' => (string)$l['USUARIO'], 'em' => (string)$l['LIDA_EM']];
$pessoas = $gestor ? P::usuarios() : [];
$fmt = static fn(string $d): string => $d !== '' && ($t = strtotime($d)) ? date(P::$idioma === 'en' ? 'm/d/Y' : 'd/m/Y', $t) : $d;
$fmtH = static fn(string $d): string => $d !== '' && ($t = strtotime($d)) ? date(P::$idioma === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i', $t) : $d;
$naoLidas = 0;
foreach ($revisoes as $r) if (!isset($leituras[(int)$r[$pk]][P::$uid])) $naoLidas++;
session_write_close();

$titulo = P::L('RCL — revisões e leitura', 'RCL — revisions and reading', 'RCL — revisiones y lectura');
$txtNaoLida = P::L('Não lida', 'Unread', 'No leída'); $txtLida = P::L('Lida', 'Read', 'Leída');
$rows = [];
foreach ($revisoes as $r) {
    $id = (int)$r[$pk]; $lidos = $leituras[$id] ?? []; $eu = $lidos[P::$uid] ?? null;
    $txt = trim((string)($r['DSCREVISAO'] ?? $r['REVISAO'] ?? ''));
    $c = [
        'DATA' => P::celData($data($r), false),
        'REVISAO' => ['text' => $txt, 'html' => '<div class="rcl-txt">' . P::e($txt) . '</div>', 'title' => mb_strimwidth($txt, 0, 400, '…')],
        'VOCE' => $eu ? ['text' => $txtLida, 'html' => '<span class="text-success"><i class="bi bi-check2-all"></i> ' . P::e($fmtH($eu['em'])) . '</span>', 'sort' => '1' . $eu['em']]
            : ['text' => $txtNaoLida, 'html' => '<span class="badge text-bg-warning">' . P::e($txtNaoLida) . '</span>', 'sort' => '0'],
    ];
    if ($gestor) {
        $faltam = array_diff_key($pessoas, $lidos);
        $quem = count($lidos) . ' ' . P::L('leram', 'read', 'leyeron') . ($lidos ? ': ' . implode(', ', array_map(static fn($l) => $l['nome'] . ' (' . $fmt($l['em']) . ')', $lidos)) : '');
        $falta = !$faltam ? '' : (count($faltam) <= 40 ? P::L('Ainda não leram', 'Not read yet', 'Aún no leyeron') . ': ' . implode(', ', $faltam) : count($faltam) . ' ' . P::L('pessoas ainda não leram', 'people have not read it', 'personas aún no leyeron'));
        $c['LERAM'] = ['text' => $quem . ' ' . $falta, 'html' => P::e($quem) . ($falta !== '' ? '<div class="text-muted">' . P::e($falta) . '</div>' : ''), 'sort' => sprintf('%06d', count($lidos)), 'title' => $quem];
    }
    $rows[] = ['cells' => $c, 'attrs' => $eu ? '' : 'class="rcl-nao-lida"',
        'actions' => '<input class="form-check-input" type="checkbox" form="rclForm" name="lidas[]" value="' . $id . '" data-grid-marcar' . ($eu ? ' checked disabled' : '') . ' aria-label="' . P::e(P::L('Marcar como lida', 'Mark as read', 'Marcar como leída')) . '">'];
}
$cols = ['DATA' => ['label' => P::L('Data', 'Date', 'Fecha'), 'width' => '100px'], 'REVISAO' => ['label' => P::L('Revisão', 'Revision', 'Revisión')],
    'VOCE' => ['label' => P::L('Você', 'You', 'Usted'), 'filter' => 'select', 'width' => '140px']];
if ($gestor) $cols['LERAM'] = ['label' => P::L('Quem leu', 'Read by', 'Quién leyó'), 'width' => '30%'];
$txtMarcar = P::L('Marcar as escolhidas como lidas', 'Mark selected as read', 'Marcar las elegidas como leídas');
P::cabecalho($titulo, 'bi-journal-check', 'RCL_LEITURA', '.ps{--ps-grid-altura:calc(100vh - 150px)}.rcl-txt{white-space:pre-wrap;max-height:9em;overflow:auto}.rcl-grid tr.rcl-nao-lida td[data-column="DATA"],.rcl-grid tr.rcl-nao-lida td[data-column="VOCE"]{font-weight:600}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Cada revisão da RCL (Relação de Leis) traz as leis novas, alteradas ou revogadas para a empresa. Leia, marque na última coluna e use "Marcar como lidas" na barra: fica registrado quem leu e quando.', 'Each RCL revision lists the laws added, changed or revoked for the company. Read it, check it in the last column and use "Mark as read" in the toolbar: who read it and when is recorded.', 'Cada revisión de la RCL trae las leyes nuevas, modificadas o revocadas. Léala, márquela en la última columna y use "Marcar como leídas" en la barra: queda registrado quién la leyó y cuándo.')) ?>
<b><?= P::e(sprintf(P::L('%d não lida(s) por você.', '%d unread by you.', '%d no leída(s) por usted.'), $naoLidas)) ?></b></p>
<?php if ($msg !== ''): ?><div class="alert alert-success py-2"><?= P::e($msg) ?></div><?php endif; ?>
<form method="post" id="rclForm"><input type="hidden" name="csrf" value="<?= P::e($csrf) ?>"></form>
<?php P::grid([
    'transaction' => 'RCL_LEITURA', 'fragment_class' => 'rcl-grid', 'id' => 'rclGrid', 'columns' => $cols, 'rows' => $rows,
    'actions_label' => P::L('Lida', 'Read', 'Leída'), 'select_all' => true, 'page_size' => 25,
    'extras' => '<button type="submit" form="rclForm" class="btn btn-sm btn-success grid-crud-button" id="rclMarcar" disabled title="' . P::e($txtMarcar) . '" aria-label="' . P::e($txtMarcar) . '"><i class="bi bi-check2-all"></i></button>',
    'empty' => P::L('Nenhuma revisão da RCL registrada para esta empresa ainda.', 'No RCL revision recorded for this company yet.', 'Ninguna revisión de la RCL registrada aún.'),
]); ?>
<script>
(function () {
  var b = document.getElementById('rclMarcar');
  function contar() { b.disabled = !document.querySelector('[name="lidas[]"]:checked:not(:disabled)'); }
  document.addEventListener('change', function (ev) { if (ev.target.matches('[name="lidas[]"], [data-grid-marcar-pagina]')) setTimeout(contar, 0); });
  contar();
}());
</script>
<?php P::rodape(); ?>
