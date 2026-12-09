<?php
declare(strict_types=1);

/*
 * Segurança › Perfis padrão (migração 470, 09/12/2026; reunião com o Ricardo de 07/12). Ver classes/PerfisPadrao.php.
 * Só o ADMINISTRADOR (PermissaoTransacao::MENUS_SO_ADMIN). Ajusta o catálogo universal das permissões dos 3 níveis e aplica
 * numa empresa (simular antes). Leitura e gravação por MigracaoCrud (sp_crud_*).
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/PerfisPadrao.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
use PaginaSimples as P;

$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || isset($_GET['acao']);
P::abrir('SEGURANCA_PERFIS_PADRAO', $ajax);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), $ajax);
$env = GreenPortalDatabase::env();
$cat = new MenuCatalogoService($env);
$u = $cat->universal();
if (!MigracaoCrud::existe($u, 'perfil_padrao_permissao')) P::sair(503, P::L('Os perfis padrão ainda não foram instalados (migração 470).', 'Standard profiles are not installed yet (migration 470).', 'Los perfiles estándar aún no fueron instalados (migración 470).'), $ajax);
$csrf = P::csrf('perfis_padrao_csrf');
$nome = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['login'] ?? ('#' . P::$uid));
$json = static function (array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$bancos = EmpresasBancos::lista($env);
$nivel = max(1, min(3, (int)($_POST['nivel'] ?? $_GET['nivel'] ?? 1)));
$codigoPerfil = PerfisPadrao::NIVEIS[$nivel][0];

if ($ajax) {
    P::conferirCsrf('perfis_padrao_csrf', true);
    $acao = (string)($_POST['acao'] ?? '');
    try {
        if ($acao === 'salvar') {
            $atual = PerfisPadrao::catalogo($u)[$nivel];
            $menus = PerfisPadrao::menus($u);
            $mud = 0;
            foreach ((array)json_decode((string)($_POST['linhas'] ?? '{}'), true) as $cm => $f) {
                $cm = (string)$cm;
                if (!isset($menus[$cm])) continue;
                $novo = []; foreach (PerfisPadrao::FLAGS as $x) $novo[$x] = !empty($f[$x]) ? 1 : 0;
                if ($novo['pode_visualizar'] === 0) $novo = array_fill_keys(PerfisPadrao::FLAGS, 0);   // sem ver, nada
                $a = $atual[$cm] ?? null;
                if (array_sum($novo) === 0) {
                    if ($a) { $s = $u->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['perfil_padrao_permissao', json_encode(['codpadraopermissao' => $a['_id']])]); $s->fetchAll(); $s->closeCursor(); $mud++; }
                    continue;
                }
                if (!$a) { MigracaoCrud::inserir($u, 'perfil_padrao_permissao', ['codigo_perfil' => $codigoPerfil, 'codigo_menu' => $cm] + $novo); $mud++; continue; }
                $muda = false; foreach (PerfisPadrao::FLAGS as $x) if ((int)$a[$x] !== $novo[$x]) $muda = true;
                if ($muda) { MigracaoCrud::atualizar($u, 'perfil_padrao_permissao', ['codpadraopermissao' => $a['_id']], $novo); $mud++; }
            }
            if ($mud) MigracaoCrud::atualizar($u, 'perfil_padrao', ['codigo' => $codigoPerfil], ['alterado_em' => date('Y-m-d H:i:s'), 'alterado_por' => mb_substr($nome, 0, 150)]);
            AuditService::record(P::$pdo, 'seguranca_perfis_padrao', 'SALVAR', 'SUCESSO', 'perfil_padrao_permissao', $codigoPerfil, ['alteradas' => $mud]);
            $json(['ok' => true, 'message' => P::L("$mud transação(ões) alterada(s) no catálogo.", "$mud transaction(s) changed in the catalog.", "$mud transacción(es) cambiada(s) en el catálogo.")]);
        }
        if ($acao === 'aplicar' || $acao === 'simular') {
            $banco = (string)($_POST['banco'] ?? '');
            if (!in_array($banco, $bancos, true)) $json(['ok' => false, 'message' => P::L('Escolha a empresa.', 'Choose the company.', 'Elija la empresa.')], 422);
            $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
            $catalogo = PerfisPadrao::catalogo($u);
            $niveis = (string)($_POST['niveis'] ?? 'todos') === 'todos' ? [1, 2, 3] : [$nivel];
            $res = [];
            foreach ($niveis as $n) $res[$n] = PerfisPadrao::aplicar($p, $catalogo[$n], $n, $acao === 'simular');
            $uso = PerfisPadrao::usuarios($p);
            if ($acao === 'aplicar') AuditService::record(P::$pdo, 'seguranca_perfis_padrao', 'APLICAR', 'SUCESSO', 'perfis', $banco, ['niveis' => $niveis, 'resultado' => array_map(static fn($r) => array_diff_key($r, ['menus_ausentes' => 1]), $res)]);
            $json(['ok' => true, 'banco' => $banco, 'resultado' => $res, 'usuarios' => $uso]);
        }
        $json(['ok' => false, 'message' => 'Ação inválida.'], 400);
    } catch (Throwable $e) { $json(['ok' => false, 'message' => $e->getMessage()], 500); }
}

// ---------------------------------------------------------------- tela
$menus = PerfisPadrao::menus($u);
$catalogo = PerfisPadrao::catalogo($u);
$perfis = [];
foreach (MigracaoCrud::selecionar($u, 'vw_perfil_padrao') as $r) $perfis[(int)$r['nivel']] = $r;
$lg = P::$idioma;
$rot = ['pode_visualizar' => P::L('Ver', 'View', 'Ver'), 'pode_visualizar_total' => P::L('Ver tudo', 'View all', 'Ver todo'), 'pode_incluir' => P::L('Incluir', 'Add', 'Incluir'),
    'pode_editar' => P::L('Editar', 'Edit', 'Editar'), 'pode_excluir' => P::L('Excluir', 'Delete', 'Eliminar'), 'pode_exportar_excel' => 'Excel', 'pode_gerar_pdf' => 'PDF',
    'pode_importar_arquivos' => P::L('Enviar arq.', 'Upload', 'Subir arch.'), 'pode_visualizar_arquivos' => P::L('Ver arq.', 'View files', 'Ver arch.'), 'pode_baixar_arquivos' => P::L('Baixar arq.', 'Download', 'Bajar arch.')];
$titulo = P::L('Perfis padrão', 'Standard profiles', 'Perfiles estándar');
P::cabecalho($titulo, 'bi-layers', 'seguranca_perfis_padrao', '.pp-lista{max-height:58vh;overflow:auto}.pp-lista th,.pp-lista td{white-space:nowrap;font-size:12px}.pp-lista td:first-child{white-space:normal;min-width:320px}.pp-lista tr.pp-on td:first-child{font-weight:600}.pp-lista thead th{position:sticky;top:0;z-index:1}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Três perfis-modelo para todas as empresas. Perfil = o que a pessoa pode fazer (permissões, um por usuário); grupo = a equipe dela (responsabilidades, vários por usuário). Ajuste o catálogo e aplique na empresa; os outros perfis e os usuários da empresa não mudam.', 'Three template profiles for all companies. Profile = what the person can do (permissions, one per user); group = their team (responsibilities, several per user). Adjust the catalog and apply it to a company; other profiles and users do not change.', 'Tres perfiles modelo para todas las empresas. Perfil = lo que la persona puede hacer (permisos, uno por usuario); grupo = su equipo (responsabilidades, varios por usuario). Ajuste el catálogo y aplíquelo en la empresa; los demás perfiles y usuarios no cambian.')) ?></p>
<div id="pp" data-csrf="<?= P::e($csrf) ?>" data-nivel="<?= $nivel ?>">
<ul class="nav nav-tabs mb-2"><?php foreach (PerfisPadrao::NIVEIS as $n => [$c, $nomes]): ?><li class="nav-item"><a class="nav-link<?= $n === $nivel ? ' active' : '' ?>" href="?nivel=<?= $n ?>"><?= $n ?>. <?= P::e($nomes[['pt' => 0, 'en' => 1, 'es' => 2][$lg] ?? 0]) ?> <span class="badge text-bg-secondary"><?= count($catalogo[$n]) ?></span></a></li><?php endforeach; ?></ul>
<div class="small text-muted mb-2"><?= P::e((string)($perfis[$nivel]['descricao_' . $lg] ?? $perfis[$nivel]['descricao_pt'] ?? '')) ?> <span class="ms-2"><?= P::e(P::L('Código na empresa', 'Code in the company', 'Código en la empresa')) ?>: <code><?= P::e($codigoPerfil) ?></code><?= !empty($perfis[$nivel]['alterado_por']) ? ' · ' . P::e(P::L('alterado por ', 'changed by ', 'cambiado por ') . $perfis[$nivel]['alterado_por'] . ' ' . P::celData((string)$perfis[$nivel]['alterado_em'])['text']) : '' ?></span></div>
<?php P::barraEdicao(['transaction' => 'SEGURANCA_PERFIS_PADRAO']); ?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-2">
<input class="form-control form-control-sm" style="max-width:280px" placeholder="<?= P::e(P::L('Buscar transação…', 'Search transaction…', 'Buscar transacción…')) ?>" data-pp-busca data-sem-memoria>
<select class="form-select form-select-sm" style="max-width:200px" data-pp-mostrar data-sem-memoria><option value=""><?= P::e(P::L('Todas as transações', 'All transactions', 'Todas las transacciones')) ?> (<?= count($menus) ?>)</option><option value="on"><?= P::e(P::L('Só as liberadas', 'Only granted', 'Solo las liberadas')) ?></option><option value="off"><?= P::e(P::L('Só as bloqueadas', 'Only blocked', 'Solo las bloqueadas')) ?></option></select>
<button type="button" class="btn btn-sm btn-success ms-auto" data-pp-salvar><i class="bi bi-save me-1"></i><?= P::e(P::L('Salvar catálogo', 'Save catalog', 'Guardar catálogo')) ?></button></div>
<div class="alert d-none py-1 px-2 small" data-pp-msg></div>
<div class="pp-lista border rounded bg-white mb-3"><table class="table table-sm table-hover mb-0"><thead class="table-light"><tr><th><?= P::e(P::L('Transação', 'Transaction', 'Transacción')) ?></th><?php foreach ($rot as $f => $r): ?><th class="text-center"><?= P::e($r) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($menus as $cm => $m): $f = $catalogo[$nivel][$cm] ?? []; $on = !empty($f['pode_visualizar']); ?>
<tr data-pp-menu="<?= P::e($cm) ?>" data-busca="<?= P::e(mb_strtolower($m['caminho'] . ' ' . $cm)) ?>"<?= $on ? ' class="pp-on"' : '' ?>><td><?= P::e($m['caminho']) ?> <span class="text-muted small">· <?= P::e($cm) ?></span></td>
<?php foreach ($rot as $x => $r): ?><td class="text-center"><input type="checkbox" class="form-check-input" data-f="<?= P::e($x) ?>"<?= !empty($f[$x]) ? ' checked' : '' ?>></td><?php endforeach; ?></tr>
<?php endforeach; ?></tbody></table></div>

<div class="card"><div class="card-body py-2">
<div class="fw-semibold mb-1"><i class="bi bi-building me-1"></i><?= P::e(P::L('Aplicar na empresa', 'Apply to company', 'Aplicar en la empresa')) ?></div>
<div class="d-flex flex-wrap gap-2 align-items-center">
<select class="form-select form-select-sm" style="max-width:240px" data-pp-banco data-sem-memoria><option value=""><?= P::e(P::L('Escolha a empresa…', 'Choose the company…', 'Elija la empresa…')) ?></option><?php foreach ($bancos as $b): ?><option value="<?= P::e($b) ?>"><?= P::e($b) ?></option><?php endforeach; ?></select>
<select class="form-select form-select-sm" style="max-width:220px" data-pp-niveis data-sem-memoria><option value="todos"><?= P::e(P::L('Os 3 perfis', 'The 3 profiles', 'Los 3 perfiles')) ?></option><option value="este"><?= P::e(P::L('Só este nível', 'Only this level', 'Solo este nivel')) ?></option></select>
<button type="button" class="btn btn-sm btn-outline-primary" data-pp-acao="simular"><i class="bi bi-eye me-1"></i><?= P::e(P::L('Simular', 'Simulate', 'Simular')) ?></button>
<button type="button" class="btn btn-sm btn-primary" data-pp-acao="aplicar" disabled><i class="bi bi-check2-all me-1"></i><?= P::e(P::L('Aplicar', 'Apply', 'Aplicar')) ?></button></div>
<div class="small mt-2" data-pp-res></div></div></div>
</div>
<?php
$TX = ['salvo' => P::L('Catálogo gravado.', 'Catalog saved.', 'Catálogo guardado.'), 'pend' => P::L('Há alterações não gravadas: salve o catálogo antes de simular ou aplicar.', 'There are unsaved changes: save the catalog before simulating or applying.', 'Hay cambios sin guardar: guarde el catálogo antes de simular o aplicar.'),
    'linha' => P::L('{p}: perfil {e} · incluir {i} · alterar {a} · tirar {t} · usuários com o perfil: {u}{m}', '{p}: profile {e} · add {i} · change {a} · remove {t} · users with the profile: {u}{m}', '{p}: perfil {e} · incluir {i} · cambiar {a} · quitar {t} · usuarios con el perfil: {u}{m}'),
    'existe' => P::L('existe', 'exists', 'existe'), 'novo' => P::L('será criado', 'will be created', 'será creado'), 'criado' => P::L('pronto', 'done', 'listo'),
    'ausentes' => P::L(' · {n} transação(ões) não cadastrada(s) na empresa', ' · {n} transaction(s) not registered in the company', ' · {n} transacción(es) no registrada(s) en la empresa'),
    'aplicado' => P::L('Aplicado. Quem usa estes perfis precisa sair e entrar de novo.', 'Applied. Users of these profiles must log out and in again.', 'Aplicado. Quien usa estos perfiles debe salir y entrar de nuevo.')];
ob_start(); ?>
<script>
(function () {
  var raiz = document.getElementById('pp'), csrf = raiz.dataset.csrf, nivel = raiz.dataset.nivel, TX = <?= json_encode($TX, JSON_UNESCAPED_UNICODE) ?>, mudou = {};
  function f(t, o) { return String(t).replace(/\{(\w+)\}/g, function (_, k) { return o[k] == null ? '' : o[k]; }); }
  function msg(t, tipo) { var m = raiz.querySelector('[data-pp-msg]'); m.className = 'alert py-1 px-2 small alert-' + (tipo || 'info') + (t ? '' : ' d-none'); m.textContent = t || ''; }
  function post(d) { var b = new URLSearchParams(d); b.set('csrf', csrf); b.set('nivel', nivel); return fetch(location.pathname, { method: 'POST', credentials: 'same-origin', body: b }).then(function (r) { return r.json(); }); }
  function filtrar() { var t = raiz.querySelector('[data-pp-busca]').value.toLowerCase().trim(), s = raiz.querySelector('[data-pp-mostrar]').value;
    raiz.querySelectorAll('[data-pp-menu]').forEach(function (tr) { var on = tr.querySelector('[data-f="pode_visualizar"]').checked; tr.classList.toggle('d-none', (t && tr.dataset.busca.indexOf(t) < 0) || (s === 'on' && !on) || (s === 'off' && on)); }); }
  raiz.querySelector('[data-pp-busca]').addEventListener('input', filtrar); raiz.querySelector('[data-pp-mostrar]').addEventListener('change', filtrar);
  raiz.addEventListener('change', function (ev) {
    var c = ev.target.closest('[data-f]'); if (!c) return; var tr = c.closest('tr');
    if (c.dataset.f === 'pode_visualizar' && !c.checked) tr.querySelectorAll('[data-f]').forEach(function (x) { x.checked = false; });
    if (c.dataset.f !== 'pode_visualizar' && c.checked) tr.querySelector('[data-f="pode_visualizar"]').checked = true;
    tr.classList.toggle('pp-on', tr.querySelector('[data-f="pode_visualizar"]').checked);
    var l = {}; tr.querySelectorAll('[data-f]').forEach(function (x) { l[x.dataset.f] = x.checked ? 1 : 0; }); mudou[tr.dataset.ppMenu] = l;
  });
  raiz.querySelector('[data-pp-salvar]').addEventListener('click', function () {
    var b = this; b.disabled = true;
    post({ acao: 'salvar', linhas: JSON.stringify(mudou) }).then(function (r) { b.disabled = false; if (!r.ok) { msg(r.message, 'danger'); return; } mudou = {}; msg(r.message || TX.salvo, 'success'); }).catch(function () { b.disabled = false; });
  });
  var res = raiz.querySelector('[data-pp-res]'), btAplicar = raiz.querySelector('[data-pp-acao="aplicar"]');
  raiz.querySelector('[data-pp-banco]').addEventListener('change', function () { btAplicar.disabled = true; res.textContent = ''; });
  raiz.querySelectorAll('[data-pp-acao]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (Object.keys(mudou).length) { msg(TX.pend, 'warning'); return; }
      var banco = raiz.querySelector('[data-pp-banco]').value, acao = b.dataset.ppAcao; b.disabled = true;
      post({ acao: acao, banco: banco, niveis: raiz.querySelector('[data-pp-niveis]').value === 'todos' ? 'todos' : 'este' }).then(function (r) {
        b.disabled = false;
        if (!r.ok) { res.className = 'small mt-2 text-danger'; res.textContent = r.message; return; }
        res.className = 'small mt-2';
        res.innerHTML = Object.keys(r.resultado).map(function (n) { var x = r.resultado[n];
          var t = f(TX.linha, { p: x.perfil, e: acao === 'aplicar' ? TX.criado : (x.perfil_existe ? TX.existe : TX.novo), i: x.incluir, a: x.alterar, t: x.tirar, u: r.usuarios[n] == null ? 0 : r.usuarios[n], m: x.menus_ausentes.length ? f(TX.ausentes, { n: x.menus_ausentes.length }) : '' });
          var d = document.createElement('div'); d.textContent = t; return d.outerHTML; }).join('') + (acao === 'aplicar' ? '<div class="text-success">' + TX.aplicado + '</div>' : '');
        btAplicar.disabled = acao !== 'simular';
      }).catch(function () { b.disabled = false; });
    });
  });
})();
</script>
<?php P::rodape((string)ob_get_clean());
