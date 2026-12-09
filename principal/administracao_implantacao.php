<?php
declare(strict_types=1);

/*
 * Administração › Implantação de clientes (migração 471, 09/12/2026; reunião com o Ricardo de 07/12: "checklist de
 * implantação de cliente novo"). Só o ADMINISTRADOR (PermissaoTransacao::MENUS_SO_ADMIN).
 * Visão geral: todas as empresas × passos (OK / PARCIAL / PENDENTE). Detalhe de uma empresa: cada passo com o número que
 * comprova e a tela que resolve. Somente leitura (classes/ImplantacaoChecklist.php).
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/ImplantacaoChecklist.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
use PaginaSimples as P;

P::abrir('ADMINISTRACAO_IMPLANTACAO', false);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), false);
$env = GreenPortalDatabase::env();
$cat = new MenuCatalogoService($env);
$u = $cat->universal();
$bancos = EmpresasBancos::lista($env);
$empresas = ImplantacaoChecklist::empresas($u, $bancos);
$sel = (string)($_GET['banco'] ?? '');
if ($sel !== '' && !isset($empresas[$sel])) $sel = '';
$L = static fn(string $pt, string $en, string $es): string => P::L($pt, $en, $es);
$res = [];
foreach (($sel !== '' ? [$sel] : array_keys($empresas)) as $b) {
    try {
        $p = GreenPortalDatabase::connect($env, $b, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
        $res[$b] = ImplantacaoChecklist::passos($u, $p, $empresas[$b], $L);
    } catch (Throwable $e) { $res[$b] = ['erro' => $e->getMessage()]; }
}
$cor = ['OK' => 'success', 'PARCIAL' => 'warning', 'PENDENTE' => 'danger'];
$rot = ['OK' => 'OK', 'PARCIAL' => P::L('Parcial', 'Partial', 'Parcial'), 'PENDENTE' => P::L('Pendente', 'Pending', 'Pendiente')];
$titulo = P::L('Implantação de clientes', 'Customer onboarding', 'Implantación de clientes');
P::cabecalho($titulo, 'bi-list-check', 'administracao_implantacao', '.im-mat th,.im-mat td{font-size:12px;white-space:nowrap;text-align:center}.im-mat td:first-child,.im-mat th:first-child{text-align:left}.im-mat .badge{min-width:22px}.im-det td{vertical-align:middle}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Conferência automática dos passos de implantação de cada empresa: o sistema olha os cadastros e diz o que está pronto, parcial ou pendente. Nada é gravado. Os links abrem a tela na empresa em que você está logado.', 'Automatic check of each company\'s onboarding steps: the system looks at the records and says what is done, partial or pending. Nothing is saved. Links open the screen in the company you are logged into.', 'Verificación automática de los pasos de implantación de cada empresa: el sistema mira los registros y dice qué está listo, parcial o pendiente. Nada se guarda. Los enlaces abren la pantalla en la empresa en la que usted está conectado.')) ?></p>
<?php P::barraEdicao(['transaction' => 'ADMINISTRACAO_IMPLANTACAO']); ?>
<form method="get" class="d-flex gap-2 align-items-center mb-2"><label class="small fw-semibold"><?= P::e(P::L('Empresa', 'Company', 'Empresa')) ?></label>
<select name="banco" class="form-select form-select-sm" style="max-width:300px" onchange="this.form.submit()"><option value=""><?= P::e(P::L('Todas (visão geral)', 'All (overview)', 'Todas (vista general)')) ?></option><?php foreach ($empresas as $b => $e): ?><option value="<?= P::e($b) ?>"<?= $b === $sel ? ' selected' : '' ?>><?= P::e($e['nome'] . ' · ' . $b) ?></option><?php endforeach; ?></select></form>
<?php if ($sel === ''): $primeiro = null; foreach ($res as $r) if (!isset($r['erro'])) { $primeiro = $r; break; } ?>
<div class="border rounded bg-white" style="overflow:auto"><table class="table table-sm table-hover mb-0 im-mat"><thead class="table-light"><tr><th><?= P::e(P::L('Empresa', 'Company', 'Empresa')) ?></th>
<?php foreach ((array)$primeiro as $i => $ps): ?><th title="<?= P::e($ps['titulo']) ?>"><?= $i + 1 ?></th><?php endforeach; ?><th><?= P::e(P::L('Pronto', 'Done', 'Listo')) ?></th></tr></thead><tbody>
<?php foreach ($res as $b => $r): ?><tr><td><a href="?banco=<?= P::e(urlencode($b)) ?>"><?= P::e($empresas[$b]['nome']) ?></a> <span class="text-muted">· <?= P::e($b) ?></span></td>
<?php if (isset($r['erro'])): ?><td colspan="<?= count((array)$primeiro) + 1 ?>" class="text-danger text-start"><?= P::e($r['erro']) ?></td>
<?php else: $ok = 0; foreach ($r as $ps): if ($ps['situacao'] === 'OK') $ok++; ?><td><span class="badge text-bg-<?= $cor[$ps['situacao']] ?>" title="<?= P::e($ps['titulo'] . ': ' . $ps['detalhe']) ?>"><?= $ps['situacao'] === 'OK' ? '✓' : ($ps['situacao'] === 'PARCIAL' ? '½' : '✗') ?></span></td><?php endforeach; ?>
<td class="fw-semibold"><?= (int)round(100 * $ok / max(1, count($r))) ?>%</td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div>
<ol class="small text-muted mt-2 mb-0" style="columns:2"><?php foreach ((array)$primeiro as $ps): ?><li><?= P::e($ps['titulo']) ?></li><?php endforeach; ?></ol>
<?php else: $r = $res[$sel]; ?>
<?php if (isset($r['erro'])): ?><div class="alert alert-danger py-1 px-2 small"><?= P::e($r['erro']) ?></div>
<?php else: $ok = count(array_filter($r, static fn($x) => $x['situacao'] === 'OK')); $pc = (int)round(100 * $ok / max(1, count($r))); ?>
<div class="d-flex align-items-center gap-2 mb-2"><div class="progress flex-grow-1" style="height:14px;max-width:420px"><div class="progress-bar bg-success" style="width:<?= $pc ?>%"><?= $pc ?>%</div></div><span class="small text-muted"><?= $ok ?> <?= P::e(P::L('de', 'of', 'de')) ?> <?= count($r) ?> <?= P::e(P::L('passos prontos', 'steps done', 'pasos listos')) ?></span></div>
<div class="border rounded bg-white"><table class="table table-sm mb-0 im-det"><thead class="table-light"><tr><th style="width:36px">#</th><th><?= P::e(P::L('Passo', 'Step', 'Paso')) ?></th><th style="width:110px"><?= P::e(P::L('Situação', 'Status', 'Estado')) ?></th><th><?= P::e(P::L('O que o sistema achou', 'What the system found', 'Lo que el sistema encontró')) ?></th><th style="width:90px"></th></tr></thead><tbody>
<?php foreach ($r as $i => $ps): ?><tr><td class="text-muted"><?= $i + 1 ?></td><td class="fw-semibold small"><?= P::e($ps['titulo']) ?></td><td><span class="badge text-bg-<?= $cor[$ps['situacao']] ?>"><?= P::e($rot[$ps['situacao']]) ?></span></td><td class="small"><?= P::e($ps['detalhe']) ?></td>
<td><?php if ($ps['tela']): ?><a class="btn btn-sm btn-outline-secondary py-0" href="<?= P::e($ps['tela']) ?>" title="<?= P::e(P::L('Abrir a tela', 'Open the screen', 'Abrir la pantalla')) ?>"><i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; endif; ?>
<?php P::rodape(); ?>
