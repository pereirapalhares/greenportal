<?php
/*
 * Administração › Regras de e-mail — construtor da regra personalizada (migração 428.6; só o ADMINISTRADOR).
 * Incluído dentro do formulário da regra. A definição (fonte, E/OU, condições, destinatários da fonte, prazo e campos do detalhe) vai
 * para a api/email_regras.php (salvar / testar / valores); a consulta é montada pela procedure, só com o catálogo de fontes.
 * Usa $e, $T e $fontes da tela.
 * 428.7: também abre as regras de evento pronto, já preenchido com as condições equivalentes ao evento (modelo); a faixa do topo
 * avisa isso e tem "Restaurar as condições do evento". Operador "não está na lista"; os valores marcados de uma lista valem mesmo
 * antes de a lista carregar (e mesmo que o valor não exista hoje nos dados).
 */
?>
<div class="rg-cons border rounded p-2" data-rg-cons>
  <div class="alert alert-success py-1 px-2 small mb-2 d-flex flex-wrap align-items-center gap-2" data-k-evento hidden><i class="bi bi-info-circle"></i><span data-k-evento-txt></span>
    <button type="button" class="btn btn-link btn-sm p-0" data-k-restaurar><i class="bi bi-arrow-counterclockwise me-1"></i><?= $e($T('k.restaurar', 'Restaurar as condições do evento', 'Restore the event conditions', 'Restaurar las condiciones del evento')) ?></button></div>
  <div class="row g-2 align-items-end">
    <div class="col-md-5"><label class="form-label fw-semibold mb-0"><?= $e($T('k.fonte', 'Fonte de dados', 'Data source', 'Fuente de datos')) ?></label>
      <select class="form-select form-select-sm" data-k-fonte><option value=""><?= $e($T('k.escolha', '— escolha —', '— choose —', '— elija —')) ?></option>
      <?php foreach ($fontes as $cod => $f): ?><option value="<?= $e($cod) ?>"><?= $e($f['rotulo']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-7 small"><span class="fw-semibold me-2"><?= $e($T('k.avisar', 'Avisar quando', 'Notify when', 'Avisar cuando')) ?></span>
      <label class="me-2"><input type="radio" name="k_logica" value="E" checked class="form-check-input me-1"><?= $e($T('k.todas', 'todas as condições valem (E)', 'all conditions match (AND)', 'todas las condiciones (Y)')) ?></label>
      <label><input type="radio" name="k_logica" value="OU" class="form-check-input me-1"><?= $e($T('k.qualquer', 'qualquer uma vale (OU)', 'any condition matches (OR)', 'cualquiera (O)')) ?></label></div>
  </div>
  <div class="mt-2" data-k-conds></div>
  <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-k-add disabled><i class="bi bi-plus-lg me-1"></i><?= $e($T('k.add', 'Condição', 'Condition', 'Condición')) ?></button>
  <div class="row g-2 mt-1">
    <div class="col-md-6"><label class="form-label fw-semibold mb-0"><?= $e($T('k.para', 'Quem recebe (campos da fonte)', 'Who receives (source fields)', 'Quién recibe (campos de la fuente)')) ?></label><div class="small" data-k-para></div>
      <div class="small text-muted"><?= $e($T('k.para_d', 'Mais destinatários fixos: "Destinatários extras" abaixo.', 'More fixed recipients: "Extra recipients" below.', 'Más destinatarios fijos: "Destinatarios extras" abajo.')) ?></div></div>
    <div class="col-md-6"><label class="form-label fw-semibold mb-0"><?= $e($T('k.prazo', 'Prazo do aviso (para o "Uma vez")', 'Due date (for "Once")', 'Plazo del aviso (para "Una vez")')) ?></label>
      <select class="form-select form-select-sm" data-k-prazo></select>
      <div class="small text-muted"><?= $e($T('k.prazo_d', 'Com "Uma vez", a pessoa recebe uma vez por registro e por esta data (se a data mudar, recebe de novo).', 'With "Once", one notice per record and per this date.', 'Con "Una vez", un aviso por registro y por esta fecha.')) ?></div></div>
    <div class="col-12"><label class="form-label fw-semibold mb-0"><?= $e($T('k.detalhe', 'Campos no detalhe de cada item do e-mail', 'Fields shown in each e-mail item', 'Campos en el detalle de cada ítem')) ?></label><div class="small d-flex flex-wrap gap-2" data-k-detalhe></div></div>
  </div>
  <div class="d-flex align-items-center gap-2 mt-2"><button type="button" class="btn btn-sm btn-outline-primary" data-k-testar><i class="bi bi-play-circle me-1"></i><?= $e($T('k.testar', 'Testar a regra', 'Test the rule', 'Probar la regla')) ?></button>
    <span class="small text-muted"><?= $e($T('k.testar_d', 'Mostra quantos registros a regra pega hoje e os primeiros (não grava nada).', 'Shows how many records the rule finds today (saves nothing).', 'Muestra cuántos registros encuentra hoy (no guarda nada).')) ?></span></div>
  <div class="mt-2" data-k-res></div>
</div>
<style>
.rg-cons{background:var(--gp-surface, #ffffff)}.rg-k-linha{display:flex;flex-wrap:wrap;gap:4px;align-items:center;margin-bottom:4px}.rg-k-linha .form-select,.rg-k-linha .form-control{width:auto;font-size:12px}
.rg-k-linha [data-k-campo]{min-width:200px}.rg-k-linha [data-k-dias]{width:80px}.rg-k-lista{max-height:120px;overflow:auto;border:1px solid var(--gp-border, #e1e1d8);border-radius:4px;padding:2px 6px;background:#fff;min-width:240px}
.rg-k-amostra td{white-space:pre-line;font-size:11px}
</style>
<script>
(function () {
  'use strict';
  var TXK = <?= json_encode([
      'campo' => $T('k.campo', 'campo', 'field', 'campo'), 'ops' => ['EQ' => 'igual a', 'NE' => 'diferente de', 'LT' => 'menor que', 'LE' => 'menor ou igual a', 'GT' => 'maior que', 'GE' => 'maior ou igual a',
          'CONTEM' => 'contém', 'COMECA' => 'começa com', 'LISTA' => 'está na lista', 'NAO_LISTA' => 'não está na lista', 'VAZIO' => 'está vazio', 'NAO_VAZIO' => 'não está vazio'],
      'fixo' => $T('k.fixo', 'valor fixo', 'fixed value', 'valor fijo'), 'hoje' => $T('k.hoje', 'hoje ± dias', 'today ± days', 'hoy ± días'), 'outro' => $T('k.outro', 'outro campo ± dias', 'another field ± days', 'otro campo ± días'),
      'dias' => $T('k.dias', 'dias (+/−)', 'days (+/−)', 'días (+/−)'), 'remover' => $T('m.remover', 'Remover', 'Remove', 'Quitar'), 'sem_prazo' => $T('k.sem_prazo', '(sem prazo: uma vez por registro)', '(no due date)', '(sin plazo)'),
      'carregando' => $T('m.calc', 'Calculando...', 'Calculating...', 'Calculando...'), 'escolha_fonte' => $T('k.err_fonte', 'Escolha a fonte de dados.', 'Choose the data source.', 'Elija la fuente de datos.'),
      'sem_cond' => $T('k.err_cond', 'Inclua pelo menos uma condição completa.', 'Add at least one complete condition.', 'Incluya al menos una condición completa.'),
      'sem_para' => $T('k.err_para', 'Marque quem recebe (ou inclua destinatários extras).', 'Choose who receives.', 'Marque quién recibe.'),
      'res' => $T('k.res', '%i registro(s) hoje, para %p pessoa(s)', '%i record(s) today, for %p people', '%i registro(s) hoy, para %p persona(s)'),
      'lista_info' => $T('k.lista_info', '%l com lista de distribuição, %g com grupo', '%l with list, %g with group', '%l con lista, %g con grupo'),
      'titulo' => $T('k.item', 'Item', 'Item', 'Ítem'), 'detalhe' => $T('k.det', 'Detalhe', 'Detail', 'Detalle'), 'para' => $T('c.para', 'Para', 'To', 'Para'), 'nenhum' => $T('k.nenhum', 'Nenhum registro atende às condições hoje.', 'No record matches today.', 'Ningún registro cumple hoy.'),
      'valores' => $T('k.valores', 'valores existentes…', 'existing values…', 'valores existentes…'),
      'tipoSuf' => ['U' => $T('k.suf_u', 'pessoa', 'person', 'persona'), 'G' => $T('k.suf_g', 'grupo', 'group', 'grupo'), 'P' => $T('k.suf_p', 'lista', 'list', 'lista')],
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var F = <?= json_encode($admin ? $fontes : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var box = document.querySelector('[data-rg-cons]'); if (!box) return;
  var selF = box.querySelector('[data-k-fonte]'), conds = box.querySelector('[data-k-conds]'), addB = box.querySelector('[data-k-add]');
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var OPS = { D: ['EQ', 'NE', 'LT', 'LE', 'GT', 'GE', 'VAZIO', 'NAO_VAZIO'], N: ['EQ', 'NE', 'LT', 'LE', 'GT', 'GE', 'VAZIO', 'NAO_VAZIO'],
              T: ['EQ', 'NE', 'CONTEM', 'COMECA', 'LISTA', 'NAO_LISTA', 'VAZIO', 'NAO_VAZIO'], L: ['EQ', 'NE', 'LISTA', 'NAO_LISTA', 'CONTEM', 'VAZIO', 'NAO_VAZIO'],
              U: ['NAO_VAZIO', 'VAZIO'], G: ['NAO_VAZIO', 'VAZIO'], P: ['NAO_VAZIO', 'VAZIO'] };   // pessoa / grupo / lista: só preenchido ou vazio
  var ehLista = function (op) { return op === 'LISTA' || op === 'NAO_LISTA'; };
  var cacheVal = {};
  function fonte() { return F[selF.value] || null; }
  function camposDe(tipos) { var f = fonte(), r = []; if (!f) return r; Object.keys(f.campos).forEach(function (c) { if (tipos.indexOf(f.campos[c].t) >= 0) r.push([c, f.campos[c].r, f.campos[c].t]); }); return r; }
  function opt(v, t, sel) { return '<option value="' + esc(v) + '"' + (sel ? ' selected' : '') + '>' + esc(t) + '</option>'; }
  function valores(campo) {
    var k = selF.value + '|' + campo;
    if (cacheVal[k]) return Promise.resolve(cacheVal[k]);
    return GPNcAdmin.gravar('valores', { fonte: selF.value, campo: campo }).then(function (l) { cacheVal[k] = Array.isArray(l) ? l : []; return cacheVal[k]; });
  }
  // uma linha de condição: campo · operador · tipo do valor · valor / dias / outro campo
  function linha(c) {
    c = c || {}; var v = c.valor || {};
    var d = document.createElement('div'); d.className = 'rg-k-linha'; d.setAttribute('data-k-linha', '');
    var h = '<select class="form-select form-select-sm" data-k-campo>' + opt('', TXK.campo + '…', false);
    camposDe(['T', 'N', 'D', 'L', 'U', 'G', 'P']).forEach(function (x) { h += opt(x[0], x[1] + (TXK.tipoSuf[x[2]] ? ' (' + TXK.tipoSuf[x[2]] + ')' : ''), x[0] === c.campo); });
    d.innerHTML = h + '</select><select class="form-select form-select-sm" data-k-op></select><select class="form-select form-select-sm" data-k-vt></select><span data-k-val></span>'
      + '<select class="form-select form-select-sm" data-k-campo2 hidden></select><input type="number" class="form-control form-control-sm" data-k-dias placeholder="' + esc(TXK.dias) + '" title="' + esc(TXK.dias) + '" hidden>'
      + '<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1" data-k-rem title="' + esc(TXK.remover) + '" aria-label="' + esc(TXK.remover) + '"><i class="bi bi-x-lg"></i></button>';
    conds.appendChild(d);
    montar(d, c.op, v);
    return d;
  }
  function tipoCampo(d) { var f = fonte(), c = d.querySelector('[data-k-campo]').value; return f && f.campos[c] ? f.campos[c].t : ''; }
  function montar(d, op, v) {
    v = v || {}; var t = tipoCampo(d), sOp = d.querySelector('[data-k-op]'), sVt = d.querySelector('[data-k-vt]');
    sOp.innerHTML = (OPS[t] || []).map(function (o) { return opt(o, TXK.ops[o], o === op); }).join(''); sOp.hidden = !t;
    var vts = t === 'D' ? [['FIXO', TXK.fixo], ['HOJE', TXK.hoje], ['CAMPO', TXK.outro]] : [['FIXO', TXK.fixo], ['CAMPO', TXK.outro]];
    sVt.innerHTML = vts.map(function (x) { return opt(x[0], x[1], x[0] === (v.tipo || 'FIXO')); }).join('');
    valorUI(d, v);
  }
  function valorUI(d, v) {
    v = v || {}; var t = tipoCampo(d), op = d.querySelector('[data-k-op]').value, sVt = d.querySelector('[data-k-vt]'), vt = sVt.value;
    var span = d.querySelector('[data-k-val]'), c2 = d.querySelector('[data-k-campo2]'), dias = d.querySelector('[data-k-dias]');
    var semValor = !t || op === 'VAZIO' || op === 'NAO_VAZIO';
    sVt.hidden = semValor || ehLista(op) || op === 'CONTEM' || op === 'COMECA';
    if (sVt.hidden) vt = 'FIXO';
    c2.hidden = semValor || vt !== 'CAMPO'; dias.hidden = semValor || !(vt === 'HOJE' || (vt === 'CAMPO' && t !== 'T' && t !== 'L'));
    if (!c2.hidden) { c2.innerHTML = camposDe(t === 'D' ? ['D'] : (t === 'N' ? ['N'] : ['T', 'L'])).filter(function (x) { return x[0] !== d.querySelector('[data-k-campo]').value; })
      .map(function (x) { return opt(x[0], x[1], x[0] === v.campo); }).join(''); }
    if (!dias.hidden) dias.value = v.dias != null ? v.dias : 0;
    span.innerHTML = '';
    if (semValor || vt !== 'FIXO') return;
    if (ehLista(op)) {
      var sel = v.lista || [];
      span.innerHTML = '<div class="rg-k-lista small" data-k-lista>' + esc(TXK.carregando) + '</div>';
      span.querySelector('[data-k-lista]').setAttribute('data-k-ini', JSON.stringify(sel));   // vale até a lista carregar
      valores(d.querySelector('[data-k-campo]').value).then(function (l) {
        var todos = l.concat(sel.filter(function (x) { return l.indexOf(x) < 0; }));   // o marcado aparece mesmo sem existir hoje nos dados
        var el = span.querySelector('[data-k-lista]'); if (!el) return;
        el.innerHTML = todos.map(function (x) { return '<label class="d-block"><input type="checkbox" class="form-check-input me-1" value="' + esc(x) + '"' + (sel.indexOf(x) >= 0 ? ' checked' : '') + '>' + esc(x) + '</label>'; }).join('') || '—';
        el.setAttribute('data-k-ok', '1');
      });
      return;
    }
    var tipoIn = t === 'D' ? 'date' : (t === 'N' ? 'number' : 'text');
    span.innerHTML = '<input class="form-control form-control-sm" data-k-v type="' + tipoIn + '"' + (t === 'L' || t === 'T' ? ' list="kl' + Math.random().toString(36).slice(2) + '"' : '') + ' value="' + esc(v.v || '') + '"' + (t === 'L' ? ' placeholder="' + esc(TXK.valores) + '"' : '') + '>';
    var inp = span.querySelector('input');
    if (t === 'L' || t === 'T') {
      var dl = document.createElement('datalist'); dl.id = inp.getAttribute('list'); span.appendChild(dl);
      if (t === 'L') valores(d.querySelector('[data-k-campo]').value).then(function (l) { dl.innerHTML = l.map(function (x) { return '<option value="' + esc(x) + '">'; }).join(''); });
    }
  }
  function lerLinha(d) {
    var r = { campo: d.querySelector('[data-k-campo]').value, op: d.querySelector('[data-k-op]').value, valor: {} };
    var vt = d.querySelector('[data-k-vt]'); r.valor.tipo = vt.hidden ? 'FIXO' : vt.value;
    var i = d.querySelector('[data-k-v]'); if (i) r.valor.v = i.value;
    var c2 = d.querySelector('[data-k-campo2]'); if (!c2.hidden) r.valor.campo = c2.value;
    var di = d.querySelector('[data-k-dias]'); if (!di.hidden) r.valor.dias = Number(di.value) || 0;
    if (ehLista(r.op)) {
      var el = d.querySelector('[data-k-lista]');
      r.valor.lista = el && el.getAttribute('data-k-ok') ? Array.prototype.map.call(el.querySelectorAll('input:checked'), function (x) { return x.value; })
        : (el ? JSON.parse(el.getAttribute('data-k-ini') || '[]') : []);
      r.valor.lista = r.valor.lista.slice().sort();   // a ordem não muda o sentido: lida sempre igual, antes e depois de a lista carregar
    }
    return r;
  }
  function laterais(def) {
    var para = (def && def.para) || [], det = (def && def.detalhe) || [];
    box.querySelector('[data-k-para]').innerHTML = camposDe(['U', 'G', 'P']).map(function (x) {
      return '<label class="d-block"><input type="checkbox" class="form-check-input me-1" data-k-para-c value="' + esc(x[0]) + '"' + (para.indexOf(x[0]) >= 0 ? ' checked' : '') + '>' + esc(x[1]) + (x[2] !== 'U' ? ' <span class="text-muted">(' + (x[2] === 'G' ? 'grupo' : 'lista') + ')</span>' : '') + '</label>';
    }).join('');
    box.querySelector('[data-k-prazo]').innerHTML = opt('', TXK.sem_prazo, false) + camposDe(['D']).map(function (x) { return opt(x[0], x[1], def && def.prazo === x[0]); }).join('');
    var f = fonte();
    box.querySelector('[data-k-detalhe]').innerHTML = camposDe(['T', 'N', 'D', 'L']).map(function (x) {
      var on = det.length ? det.indexOf(x[0]) >= 0 : !!(f && f.campos[x[0]].d);
      return '<label><input type="checkbox" class="form-check-input me-1" data-k-det value="' + esc(x[0]) + '"' + (on ? ' checked' : '') + '>' + esc(x[1]) + '</label>';
    }).join('');
  }
  function carregar(def) {
    selF.value = def && F[def.fonte] ? def.fonte : '';
    Array.prototype.forEach.call(box.querySelectorAll('[name="k_logica"]'), function (r) { r.checked = r.value === ((def && def.logica) || 'E'); });
    conds.innerHTML = ''; box.querySelector('[data-k-res]').innerHTML = '';
    addB.disabled = !selF.value; laterais(def);
    ((def && def.condicoes) || []).forEach(function (c) { linha(c); });
    if (selF.value && !conds.children.length) linha();
  }
  function definicao() {
    var lg = box.querySelector('[name="k_logica"]:checked');
    return { fonte: selF.value, logica: lg ? lg.value : 'E', condicoes: Array.prototype.map.call(conds.querySelectorAll('[data-k-linha]'), lerLinha).filter(function (c) { return c.campo && c.op; }),
      para: Array.prototype.map.call(box.querySelectorAll('[data-k-para-c]:checked'), function (x) { return x.value; }),
      prazo: box.querySelector('[data-k-prazo]').value, detalhe: Array.prototype.map.call(box.querySelectorAll('[data-k-det]:checked'), function (x) { return x.value; }) };
  }
  function validar() {
    var d = definicao();
    if (!d.fonte) return TXK.escolha_fonte;
    if (!d.condicoes.length) return TXK.sem_cond;
    if (!d.para.length && !document.querySelectorAll('[data-rg-chips] .rg-chip').length) return TXK.sem_para;
    return '';
  }
  selF.addEventListener('change', function () { cacheVal = {}; conds.innerHTML = ''; addB.disabled = !selF.value; laterais(null); if (selF.value) linha(); box.querySelector('[data-k-res]').innerHTML = ''; });
  addB.addEventListener('click', function () { linha(); });
  conds.addEventListener('change', function (ev) {
    var d = ev.target.closest('[data-k-linha]'); if (!d) return;
    if (ev.target.matches('[data-k-campo]')) montar(d, null, {});
    else if (ev.target.matches('[data-k-op], [data-k-vt]')) valorUI(d, lerLinha(d).valor);
  });
  conds.addEventListener('click', function (ev) { var b = ev.target.closest('[data-k-rem]'); if (b) b.closest('[data-k-linha]').remove(); });
  box.querySelector('[data-k-testar]').addEventListener('click', function () {
    var res = box.querySelector('[data-k-res]'), err = validar();
    if (err && err !== TXK.sem_para) { res.innerHTML = '<div class="alert alert-warning py-1 small mb-0">' + esc(err) + '</div>'; return; }
    res.innerHTML = '<div class="small text-muted"><span class="spinner-border spinner-border-sm me-1"></span>' + esc(TXK.carregando) + '</div>';
    GPNcAdmin.gravar('testar', { definicao: definicao() }).then(function (x) {
      if (!x.itens) { res.innerHTML = '<div class="alert alert-info py-1 small mb-0">' + esc(TXK.nenhum) + '</div>'; return; }
      var h = '<div class="small fw-semibold mb-1">' + esc(TXK.res.replace('%i', Number(x.itens).toLocaleString()).replace('%p', Number(x.pessoas).toLocaleString()))
        + (x.com_lista || x.com_grupo ? ' · ' + esc(TXK.lista_info.replace('%l', x.com_lista).replace('%g', x.com_grupo)) : '') + '</div>'
        + '<table class="table table-sm rg-k-amostra mb-0"><thead><tr><th>' + esc(TXK.titulo) + '</th><th>' + esc(TXK.detalhe) + '</th><th>' + esc(TXK.para) + '</th></tr></thead><tbody>';
      (x.amostra || []).forEach(function (a) { h += '<tr><td>' + esc(a.titulo) + '</td><td>' + esc(a.detalhe) + '</td><td>' + esc(a.para || '') + '</td></tr>'; });
      res.innerHTML = h + '</tbody></table>';
    }).catch(function (e) { res.innerHTML = '<div class="alert alert-danger py-1 small mb-0">' + esc(e.message) + '</div>'; });
  });
  window.RGConstrutor = { carregar: carregar, definicao: definicao, validar: validar, mostrar: function () { if (!selF.value && !conds.children.length) laterais(null); } };
}());
</script>
