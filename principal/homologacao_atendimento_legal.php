<?php
declare(strict_types=1);

/*
 * Homologação › Gestão de fornecedores › "Atendimento legal" (Revisão G item 131, 26/11/2026).
 * Relatório de atendimento legal do fornecedor: as leis (requisitos legais) vinculadas ao fornecedor em cada unidade
 * (legislacaoxfornecedores), com a avaliação do responsável, a situação consolidada, o % de atendimento e o risco do
 * requisito (Requisitos legais). Sem fornecedor no filtro, mostra todos os fornecedores com leis vinculadas.
 * Leitura por sp_crud_select. Exportação em CSV e impressão (PDF pelo navegador) na própria tela.
 * Permissão: Gestão de fornecedores (HOMOLOGACAO_FORNECEDOR_FORNECEDOR) — visualizar.
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
$pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
date_default_timezone_set('America/Sao_Paulo');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
$T = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('homologacao_atendimento_legal.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$perm = PermissaoTransacao::obter('HOMOLOGACAO_FORNECEDOR_FORNECEDOR');
if (empty($perm['pode_visualizar'])) { http_response_code(403); exit($e($T('sem_permissao', 'Seu perfil não tem acesso à Gestão de fornecedores.', 'No access to Supplier management.', 'Sin acceso a la Gestión de proveedores.'))); }

$sel = static function (string $t, array $f, int $n = 1000) use ($pdo): array {
    $s = $pdo->prepare('CALL sp_crud_select(:t,:f,NULL,:n,0)');
    $s->bindValue('t', $t); $s->bindValue('f', json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE)); $s->bindValue('n', $n, PDO::PARAM_INT);
    $s->execute(); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r;
};
$exato = static fn($v): array => ['value' => (string)$v, 'exact' => true];
$filtros = json_decode((string)($_GET['filtros'] ?? '{}'), true); $filtros = is_array($filtros) ? $filtros : [];
$fv = $filtros['CODFORNECEDOR'] ?? ($_GET['CODFORNECEDOR'] ?? ''); if (is_array($fv)) $fv = $fv['value'] ?? '';
$codForn = (int)$fv;

$erro = '';
$linhas = [];
try {
    $vinculos = $sel('legislacaoxfornecedores', $codForn > 0 ? ['CODFORNECEDOR' => $exato($codForn)] : [], 1000);
    $fornNome = []; $req = [];
    foreach ($vinculos as $v) { $v = array_change_key_case($v, CASE_UPPER);
        $f = (int)($v['CODFORNECEDOR'] ?? $v['codfornecedor'] ?? 0); $l = (int)($v['CODLEGISLACAO'] ?? 0); $u = (int)($v['CODUNIDADE'] ?? $v['codunidade'] ?? 0);
        if ($f <= 0 || $l <= 0) continue;
        if (!isset($fornNome[$f])) { $fr = array_change_key_case($sel('fo_fornecedores', ['CODFORNECEDOR' => $exato($f)], 1)[0] ?? [], CASE_UPPER); $fornNome[$f] = trim((string)($fr['RAZAOSOCIAL'] ?? $fr['NOMEFANTASIA'] ?? '')) ?: ('#' . $f); }
        if (!isset($req[$l])) { $req[$l] = []; foreach ($sel('vw_modulolegal_requisitos_situacao_grid', ['CODLEGISLACAO' => $exato($l)], 200) as $r) $req[$l][(int)$r['CODUNIDADE']] = $r; }
        $r = $req[$l][$u] ?? null;
        $linhas[] = ['forn' => $fornNome[$f], 'codforn' => $f, 'unidade' => $r ? (string)($r['UNIDADE'] ?? $r['DSCUNIDADE'] ?? '') : '#' . $u,
            'lei' => $r ? (string)($r['CODIGO'] ?? '') : 'Lei ' . $l, 'requisito' => $r ? mb_strimwidth(trim((string)($r['PADRAO'] ?? '')), 0, 220, '…') : '',
            'atendido' => $r ? ((string)($r['AVALIACAO_LEGAL'] ?? '') === 'Não avaliado' ? 'Não avaliado' : (string)($r['ATENDIDO'] ?? '')) : $T('sem_requisito', '(não é requisito nesta unidade)', '(not a requirement at this unit)', '(no es requisito en esta unidad)'),
            'situacao' => $r ? (string)($r['SITUACAO_CONSOLIDADA'] ?? '') : '', 'pct' => $r && ($r['PCT_ATENDIMENTO'] ?? '') !== '' && $r['PCT_ATENDIMENTO'] !== null ? (int)$r['PCT_ATENDIMENTO'] . '%' : '',
            'risco' => $r ? (string)($r['RISCO_REQUISITO'] ?? '') : ''];
    }
    usort($linhas, static fn($a, $b) => [$a['forn'], $a['unidade'], $a['lei']] <=> [$b['forn'], $b['unidade'], $b['lei']]);
} catch (Throwable $x) { $erro = $x->getMessage(); }
$cont = [];
foreach ($linhas as $l) { $k = $l['situacao'] !== '' ? $l['situacao'] : '—'; $cont[$k] = ($cont[$k] ?? 0) + 1; }
$tom = static fn(string $s): string => match (true) { str_starts_with($s, 'Atendido') => 'success', str_starts_with($s, 'Parcial') => 'warning', str_starts_with($s, 'Não') => 'danger', default => 'secondary' };
$titulo = $T('titulo', 'Atendimento legal do fornecedor', 'Supplier legal compliance', 'Atención legal del proveedor') . ($codForn > 0 && $linhas ? ' — ' . $linhas[0]['forn'] : '');
// 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação); CSV e
// impressão na barra; o CSV leva as linhas filtradas
require_once dirname(__DIR__) . '/components/grid_local.php';
$idiomaAl = IdiomaService::idioma();
$naoAval = $T('nao_avaliado', 'Não avaliado', 'Not assessed', 'No evaluado');
$colsAl = [];
if ($codForn <= 0) $colsAl['FORN'] = ['label' => $T('c.forn', 'Fornecedor', 'Supplier', 'Proveedor'), 'filter' => 'select'];
$colsAl += [
    'UNIDADE' => ['label' => $T('c.unidade', 'Unidade', 'Unit', 'Unidad'), 'filter' => 'select'], 'LEI' => ['label' => $T('c.lei', 'Lei', 'Law', 'Ley'), 'width' => '120px'],
    'REQUISITO' => ['label' => $T('c.requisito', 'Requisito', 'Requirement', 'Requisito')], 'ATENDIDO' => ['label' => $T('c.atendido', 'Avaliação', 'Assessment', 'Evaluación'), 'filter' => 'select'],
    'SITUACAO' => ['label' => $T('c.situacao', 'Situação consolidada', 'Consolidated status', 'Situación consolidada'), 'filter' => 'select'], 'PCT' => ['label' => '%', 'filter' => 'none', 'width' => '60px'],
    'RISCO' => ['label' => $T('c.risco', 'Risco', 'Risk', 'Riesgo'), 'filter' => 'select', 'width' => '100px'],
];
$rowsAl = [];
foreach ($linhas as $l) {
    $at = $l['atendido'] === 'Não avaliado' ? $naoAval : $l['atendido'];
    $cells = [
        'UNIDADE' => ['text' => $l['unidade']], 'LEI' => ['text' => $l['lei']], 'REQUISITO' => ['text' => $l['requisito'], 'title' => $l['requisito']], 'ATENDIDO' => ['text' => $at],
        'SITUACAO' => ['text' => $l['situacao'] ?: '—', 'html' => '<span class="badge text-bg-' . $tom($l['situacao']) . '">' . $e($l['situacao'] ?: '—') . '</span>'],
        'PCT' => ['text' => $l['pct'], 'sort' => str_pad((string)(int)$l['pct'], 3, '0', STR_PAD_LEFT)], 'RISCO' => ['text' => $l['risco']],
    ];
    if ($codForn <= 0) $cells = ['FORN' => ['text' => $l['forn']]] + $cells;
    $rowsAl[] = ['cells' => $cells];
}
$btnAl = '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" id="alCsv" title="CSV" aria-label="CSV"><i class="bi bi-filetype-csv"></i></button>'
    . '<button type="button" class="btn btn-sm btn-outline-secondary grid-crud-button" onclick="window.print()" title="' . $e($T('imprimir', 'Imprimir / PDF', 'Print / PDF', 'Imprimir / PDF')) . '" aria-label="' . $e($T('imprimir', 'Imprimir / PDF', 'Print / PDF', 'Imprimir / PDF')) . '"><i class="bi bi-printer"></i></button>';
?><!DOCTYPE html>
<html lang="<?= $idiomaAl === 'pt' ? 'pt-BR' : $e($idiomaAl) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $e($titulo) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>.al{display:flex;flex-direction:column;height:100vh;padding:8px 12px;box-sizing:border-box}.al .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}.al td[data-column="REQUISITO"]{white-space:normal}
@media print{.al{height:auto}.crud-toolbar,.grid-pagination,.column-filter{display:none!important}.al .grid-local-fragment .menu-grid-form{height:auto!important;overflow:visible!important}.menu-grid-scroll{overflow:visible!important}tr[data-row][hidden]{display:table-row!important}}</style></head>
<body data-transacao="HOMOLOGACAO_FORNECEDOR_FORNECEDOR"><main class="al">
<p class="text-muted small mb-1"><strong><?= $e($titulo) ?></strong> — <?= $e($T('explica', 'Leis vinculadas ao fornecedor (botão Fornecedores nos Requisitos legais) com a situação de cada requisito na unidade. Emitido em', 'Laws linked to the supplier with the status of each requirement at the unit. Issued on', 'Leyes vinculadas al proveedor con la situación de cada requisito en la unidad. Emitido el')) ?> <?= date($idiomaAl === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i') ?>.</p>
<?php if ($erro !== ''): ?><div class="alert alert-danger py-1"><?= $e($erro) ?></div><?php endif; ?>
<?php if ($linhas): ?><div class="d-flex flex-wrap gap-2 mb-1"><?php foreach ($cont as $k => $n): ?><span class="badge text-bg-<?= $tom($k) ?>"><?= $e($k) ?>: <?= $n ?></span><?php endforeach; ?><span class="badge text-bg-light border"><?= $e($T('total', 'Total', 'Total', 'Total')) ?>: <?= count($linhas) ?></span></div><?php endif; ?>
<?php greenPortalGridLocal([
    'transaction' => 'HOMOLOGACAO_FORNECEDOR_FORNECEDOR', 'fragment_class' => 'al-grid', 'id' => 'alTabela',
    'columns' => $colsAl, 'rows' => $rowsAl, 'buttons' => ['columns' => true], 'extras' => $linhas ? $btnAl : '',
    'empty' => $T('vazio', 'Nenhuma lei vinculada a este fornecedor. Vincule em Requisitos legais › Fornecedores.', 'No law linked to this supplier. Link it in Legal requirements › Suppliers.', 'Ninguna ley vinculada a este proveedor. Vincúlela en Requisitos legales › Proveedores.'),
]); ?>
</main>
<?php greenPortalGridLocalScripts(); ?>
<script>
document.addEventListener('click', function (ev) {
  if (!ev.target.closest('#alCsv')) return;
  var t = document.getElementById('alTabela'), sec = t.closest('[data-grid-local]');
  var linhas = sec && sec.gridLocalFiltradas ? sec.gridLocalFiltradas() : Array.prototype.slice.call(t.querySelectorAll('tbody tr[data-row]'));
  var cab = Array.prototype.map.call(t.querySelectorAll('thead th[data-column] .column-heading > span'), function (s) { return s.textContent.trim(); });
  var q = function (v) { return '"' + String(v).replace(/"/g, '""').trim() + '"'; };
  var csv = [cab.map(q).join(';')].concat(linhas.map(function (r) { return Array.prototype.map.call(r.querySelectorAll('td[data-column]'), function (c) { return q(c.innerText); }).join(';'); })).join('\r\n');
  var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' })); a.download = 'atendimento_legal_fornecedor.csv'; document.body.appendChild(a); a.click(); a.remove();
});
</script>
</body></html>
