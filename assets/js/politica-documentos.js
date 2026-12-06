/* Política de documentos (principal/politica_documentos.php) — migração 447. Regras por tipo de controle: classificação (LGPD),
   assinatura obrigatória na nova versão e na revisão periódica, signatários. Dados: api/politica_documentos.php. Sem diálogos do
   navegador: a confirmação de exclusão aparece na própria tela. */
(function () {
    'use strict';
    var P = window.PD || {}, T = P.textos || {};
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var dados = { regras: [], tipos: [], usuarios: [], aplicacoes: [] }, atual = null, area = 'CONTROLES';
    // Migração 448: áreas (Controle de documentos, Licenças, Treinamentos, Não conformidades)
    var PADRAO_SIGS = {
        CONTROLES: [{ origem: 'QUEM_ENVIOU', papel: 'ELABOROU' }, { origem: 'REVISOR', papel: 'REVISOU' }, { origem: 'APROVADOR', papel: 'APROVOU' }],
        LICENCAS: [{ origem: 'RESPONSAVEIS', papel: 'CIENTE' }],
        TREINAMENTOS: [{ origem: 'QUEM_ENVIOU', papel: 'ELABOROU' }, { origem: 'RESPONSAVEIS', papel: 'CIENTE' }, { origem: 'RESP_PARTICIPANTES', papel: 'CIENTE' }],
        NC: [{ origem: 'GESTOR', papel: 'APROVOU' }]
    };
    function eControles() { return area === 'CONTROLES'; }
    function areaDe(r) { return String((r && r.area) || 'CONTROLES').toUpperCase(); }
    function regrasArea() { return dados.regras.filter(function (r) { return areaDe(r) === area; }); }
    function tiposArea() { return (dados.tipos_area && dados.tipos_area[area]) || (eControles() ? dados.tipos : []); }
    function origensArea() { return (dados.origens && dados.origens[area]) || ['QUEM_ENVIOU', 'EMITENTE', 'REVISOR', 'APROVADOR', 'RESPONSAVEIS', 'USUARIO']; }
    function rotuloOrigem(o) {
        if (!eControles()) {
            if (o === 'RESPONSAVEIS' && T['o_RESPONSAVEIS_' + area]) return T['o_RESPONSAVEIS_' + area];
            if (o === 'EMITENTE' && area === 'NC') return T.o_EMITENTE_NC;
            if (o === 'QUEM_ENVIOU') return T.o_QUEM_ENVIOU_AREA;
        }
        return T['o_' + o] || o;
    }
    function pintarAreas() {
        var box = $('[data-pd-areas]'), areas = dados.areas || ['CONTROLES'];
        if (areas.indexOf(area) < 0) area = 'CONTROLES';
        box.hidden = areas.length < 2;
        box.innerHTML = areas.map(function (a) { return '<button type="button" role="tab" data-pd-area="' + esc(a) + '" aria-selected="' + (a === area) + '"' + (a === area ? ' class="ativa"' : '') + '>' + esc(T['area_' + a] || a) + '</button>'; }).join('');
        $('[data-pd-intro]').textContent = eControles() ? T.intro : (T['intro_' + area] || '');
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function msg(texto, tipo) { var m = $('[data-pd-msg]'); m.hidden = !texto; m.className = 'alert py-1 px-2 pd-msg alert-' + (tipo || 'info'); m.textContent = texto || ''; }
    function api(acao, corpo) {
        var op = { credentials: 'same-origin', cache: 'no-store' };
        if (corpo) { op.method = 'POST'; op.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': P.csrf }; op.body = JSON.stringify(Object.assign({ action: acao }, corpo)); }
        return fetch(P.api + '?action=' + encodeURIComponent(acao), op).then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
            .then(function (j) { if (!j.ok) throw new Error(j.message || T.erro); return j; });
    }
    function nomeTipo(cod) {
        if (!Number(cod)) return T.padrao;
        var t = tiposArea().find(function (x) { return x.cod === Number(cod); });
        return t ? t.nome : '#' + cod;
    }
    function carregar(manter) {
        return api('dados').then(function (j) {
            dados = j; pintarAreas(); pintarLista(); pintarHist();
            if (manter != null) { var r = regrasArea().find(function (x) { return Number(x.codtipocontrole) === Number(manter); }); if (r) editar(r); }
        }).catch(function (e) { $('[data-pd-regras]').innerHTML = '<div class="pd-regra">' + esc(e.message) + '</div>'; });
    }
    function pintarLista() {
        var box = $('[data-pd-regras]');
        var lista = regrasArea();
        if (!lista.length) { box.innerHTML = '<div class="pd-regra text-muted">' + esc(eControles() ? T.vazio : T.nada) + '</div>'; return; }
        var regras = lista.slice().sort(function (a, b) { return (Number(a.codtipocontrole) === 0 ? -1 : 0) - (Number(b.codtipocontrole) === 0 ? -1 : 0) || nomeTipo(a.codtipocontrole).localeCompare(nomeTipo(b.codtipocontrole)); });
        box.innerHTML = regras.map(function (r) {
            var g = [];
            if (Number(r.nova_versao)) g.push(eControles() ? T.resumo_nova : (T['g_' + area] || ''));
            if (Number(r.revisao)) g.push(T.resumo_rev);
            return '<div class="pd-regra' + (atual && Number(atual.codtipocontrole) === Number(r.codtipocontrole) ? ' ativa' : '') + '" data-tipo="' + Number(r.codtipocontrole) + '" tabindex="0">'
                + '<b>' + esc(nomeTipo(r.codtipocontrole)) + (Number(r.ativo) ? '' : ' <small>(' + esc(T.desligada) + ')</small>') + '</b>'
                + (eControles() ? '<span class="pd-tag pd-tag-' + esc(r.classificacao) + '">' + esc((T[r.classificacao] || r.classificacao).split(' (')[0]) + '</span>' : '')
                + (g.length ? '<small><i class="bi bi-pen"></i> ' + esc(g.join(' · ')) + ' · ' + (r.signatarios || []).length + '</small>' : '') + '</div>';
        }).join('');
    }
    function pintarHist() {
        var tb = $('[data-pd-hist]');
        if (!dados.aplicacoes.length) { tb.innerHTML = '<tr><td colspan="4" class="text-muted">' + esc(T.nada) + '</td></tr>'; return; }
        tb.innerHTML = dados.aplicacoes.map(function (a) {
            var r = a.resultado || {}, res = [];
            if (r.codigo) res.push(r.codigo);
            if (r.versao) res.push('v. ' + r.versao);
            if (r.nova_data_vencimento) res.push('→ ' + r.nova_data_vencimento.split('-').reverse().join('/'));
            if (r.distribuicao && r.distribuicao.avisados != null) res.push(r.distribuicao.avisados + ' aviso(s)');
            if (r.signatarios) res.push(r.signatarios + ' signatário(s)');
            if (r.faltando && r.faltando.length) res.push('sem: ' + r.faltando.map(function (o) { return (T['o_' + o] || o).split(' (')[0]; }).join(', '));
            if (r.erro) res.push(r.erro);
            return '<tr><td>' + esc(String(a.quando || '').replace(/^(\d{4})-(\d{2})-(\d{2})/, '$3/$2/$1')) + '</td><td>' + esc(T['a_' + a.acao] || a.acao) + '</td><td>' + esc(a.documento) + '</td><td>' + esc(res.join(' · ')) + '</td></tr>';
        }).join('');
    }
    function sel(nome, opcoes, valor) {
        return '<select class="form-select form-select-sm" data-f="' + nome + '">' + opcoes.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(valor) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>';
    }
    function sigilosa(c) { return c === 'CONFIDENCIAL' || c === 'RESTRITA'; }
    function editar(r) {
        var nova = !r;
        atual = r ? JSON.parse(JSON.stringify(r)) : { codtipocontrole: '', ativo: 1, classificacao: 'INTERNA', nova_versao: 1, revisao: 0, dias_antes: '', meses_validade: '', signatarios: JSON.parse(JSON.stringify(PADRAO_SIGS[area] || PADRAO_SIGS.CONTROLES)), modo: area === 'LICENCAS' ? 'PARALELO' : 'SEQUENCIAL', prazo_dias: 5, exige_leitura: 1 };
        atual._nova = nova;
        pintarLista();
        var usados = regrasArea().map(function (x) { return Number(x.codtipocontrole); });
        var opTipos = [];
        if (nova) {
            if (usados.indexOf(0) < 0) opTipos.push(['0', T.padrao]);
            tiposArea().forEach(function (t) { if (t.ativo && usados.indexOf(t.cod) < 0) opTipos.push([String(t.cod), t.nome]); });
            if (atual.codtipocontrole === '' && opTipos.length) atual.codtipocontrole = opTipos[0][0];
        }
        var classes = ['PUBLICA', 'INTERNA', 'CONFIDENCIAL', 'RESTRITA'];
        var h = '<h3>' + esc(nova ? T.nova : nomeTipo(atual.codtipocontrole)) + '</h3>'
            + (nova ? '<div class="pd-campo"><label>' + esc(eControles() ? T.tipo : (T['tipo_' + area] || T.tipo)) + '</label>' + sel('codtipocontrole', opTipos, atual.codtipocontrole) + '</div>' : '')
            + '<div class="pd-campo"><label class="form-check"><input class="form-check-input" type="checkbox" data-f="ativo"' + (Number(atual.ativo) ? ' checked' : '') + '> ' + esc(T.ativo) + '</label></div>'
            + (eControles() ? '<div class="pd-campo"><label>' + esc(T.classe) + '</label>' + sel('classificacao', classes.map(function (c) { return [c, T[c]]; }), atual.classificacao)
            + '<div class="pd-dica" data-pd-classe-d>' + esc(T['classe_d_' + atual.classificacao]) + '</div></div>' : '')
            + '<div class="pd-gatilho"><label class="form-check"><input class="form-check-input" type="checkbox" data-f="nova_versao"' + (Number(atual.nova_versao) ? ' checked' : '') + '> <b>' + esc(eControles() ? T.g_nova : T['g_' + area]) + '</b></label><div class="pd-dica">' + esc(eControles() ? T.g_nova_d : T['intro_' + area]) + '</div></div>'
            + (!eControles() ? '' : '<div class="pd-gatilho"><label class="form-check"><input class="form-check-input" type="checkbox" data-f="revisao"' + (Number(atual.revisao) ? ' checked' : '') + '> <b>' + esc(T.g_rev) + '</b></label><div class="pd-dica">' + esc(T.g_rev_d) + '</div>'
            + '<div class="pd-linha mt-1"><div><label>' + esc(T.dias_antes) + '</label><input type="number" min="0" max="365" class="form-control form-control-sm" data-f="dias_antes" value="' + esc(atual.dias_antes == null ? '' : atual.dias_antes) + '"><div class="pd-dica">' + esc(T.dias_antes_d) + '</div></div>'
            + '<div><label>' + esc(T.meses) + '</label><input type="number" min="1" max="120" class="form-control form-control-sm" data-f="meses_validade" value="' + esc(atual.meses_validade == null ? '' : atual.meses_validade) + '"><div class="pd-dica">' + esc(T.meses_d) + '</div></div></div></div>')
            + '<div class="pd-campo"><label>' + esc(T.sigs) + '</label><div data-pd-sigs></div><button type="button" class="btn btn-sm btn-outline-success mt-1" data-pd-add-sig><i class="bi bi-plus"></i> ' + esc(T.add_sig) + '</button><div class="pd-dica">' + esc(eControles() ? T.sigs_d : T.sigs_d_area) + '</div></div>'
            + '<div class="pd-linha"><div><label>' + esc(T.modo) + '</label>' + sel('modo', [['SEQUENCIAL', T.SEQUENCIAL], ['PARALELO', T.PARALELO]], atual.modo) + '</div>'
            + '<div><label>' + esc(T.prazo) + '</label><input type="number" min="1" max="365" class="form-control form-control-sm" data-f="prazo_dias" value="' + esc(atual.prazo_dias == null ? '' : atual.prazo_dias) + '"></div></div>'
            + '<div class="pd-campo mt-2"><label class="form-check"><input class="form-check-input" type="checkbox" data-f="exige_leitura"' + (Number(atual.exige_leitura) || sigilosa(atual.classificacao) ? ' checked' : '') + (sigilosa(atual.classificacao) ? ' disabled' : '') + '> ' + esc(T.leitura) + ' <small class="text-muted" data-pd-leitura-fixa' + (sigilosa(atual.classificacao) ? '' : ' hidden') + '>(' + esc(T.leitura_fixa) + ')</small></label></div>'
            + '<div class="d-flex gap-2 align-items-center flex-wrap"><button type="button" class="btn btn-sm btn-success" data-pd-salvar><i class="bi bi-check2"></i> ' + esc(T.salvar) + '</button>'
            + (nova ? '' : '<button type="button" class="btn btn-sm btn-outline-danger" data-pd-excluir><i class="bi bi-trash"></i> ' + esc(T.excluir) + '</button>') + '<span data-pd-conf></span></div>';
        var ed = $('[data-pd-editor]'); ed.innerHTML = h;
        pintarSigs();
        var selClasse = ed.querySelector('[data-f="classificacao"]');
        if (selClasse) selClasse.addEventListener('change', function () {
            var c = this.value, x = ed.querySelector('[data-f="exige_leitura"]');
            $('[data-pd-classe-d]').textContent = T['classe_d_' + c] || '';
            if (sigilosa(c)) { x.checked = true; x.disabled = true; } else x.disabled = false;
            ed.querySelector('[data-pd-leitura-fixa]').hidden = !sigilosa(c);
        });
    }
    function lerSigs() {
        return Array.prototype.map.call(document.querySelectorAll('[data-pd-sig]'), function (l) {
            var s = { origem: l.querySelector('[data-s="origem"]').value, papel: l.querySelector('[data-s="papel"]').value };
            if (s.origem === 'USUARIO') s.codusuario = Number(l.querySelector('[data-s="codusuario"]').value || 0);
            return s;
        });
    }
    function pintarSigs() {
        var box = $('[data-pd-sigs]'); if (!box) return;
        var origens = origensArea(), papeis = ['ELABOROU', 'REVISOU', 'APROVOU', 'CIENTE'];
        box.innerHTML = (atual.signatarios || []).map(function (s, i) {
            var pessoas = '<select class="form-select form-select-sm" data-s="codusuario"' + (s.origem === 'USUARIO' ? '' : ' hidden') + '><option value="">' + esc(T.pessoa) + '</option>'
                + dados.usuarios.map(function (u) { return '<option value="' + u.codusuario + '"' + (Number(s.codusuario) === u.codusuario ? ' selected' : '') + '>' + esc(u.nome) + ' · #' + u.codusuario + '</option>'; }).join('') + '</select>';
            return '<div class="pd-sig" data-pd-sig data-i="' + i + '"><span class="pd-ordem">' + (i + 1) + '</span>'
                + '<select class="form-select form-select-sm" data-s="origem">' + origens.map(function (o) { return '<option value="' + o + '"' + (o === s.origem ? ' selected' : '') + '>' + esc(rotuloOrigem(o)) + '</option>'; }).join('') + '</select>'
                + '<span>' + pessoas + '</span>'
                + '<select class="form-select form-select-sm" data-s="papel" aria-label="' + esc(T.papel) + '">' + papeis.map(function (p) { return '<option value="' + p + '"' + (p === s.papel ? ' selected' : '') + '>' + esc(T[p]) + '</option>'; }).join('') + '</select>'
                + '<span class="text-nowrap"><button type="button" class="btn btn-sm btn-link p-0 me-1" data-sig-mover="-1" title="' + esc(T.subir) + '" aria-label="' + esc(T.subir) + '"><i class="bi bi-arrow-up"></i></button>'
                + '<button type="button" class="btn btn-sm btn-link p-0 me-1" data-sig-mover="1" title="' + esc(T.descer) + '" aria-label="' + esc(T.descer) + '"><i class="bi bi-arrow-down"></i></button>'
                + '<button type="button" class="btn btn-sm btn-link p-0 text-danger" data-sig-remover title="' + esc(T.remover) + '" aria-label="' + esc(T.remover) + '"><i class="bi bi-x-lg"></i></button></span></div>';
        }).join('');
    }
    function coletar() {
        var ed = $('[data-pd-editor]'), v = function (n) { var e = ed.querySelector('[data-f="' + n + '"]'); return e ? (e.type === 'checkbox' ? (e.checked ? 1 : 0) : e.value) : null; };
        return { area: area, codtipocontrole: atual._nova ? Number(v('codtipocontrole') || 0) : Number(atual.codtipocontrole), ativo: v('ativo'), classificacao: v('classificacao') || 'INTERNA',
            nova_versao: v('nova_versao'), revisao: v('revisao') || 0, dias_antes: v('dias_antes'), meses_validade: v('meses_validade'), signatarios: lerSigs(),
            modo: v('modo'), prazo_dias: v('prazo_dias'), exige_leitura: v('exige_leitura') };
    }
    document.addEventListener('click', function (ev) {
        var ab = ev.target.closest('[data-pd-area]');
        if (ab) { area = ab.getAttribute('data-pd-area'); atual = null; msg(''); pintarAreas(); pintarLista(); $('[data-pd-editor]').innerHTML = '<p class="text-muted m-0">' + esc(T.escolha) + '</p>'; return; }
        var r = ev.target.closest('.pd-regra[data-tipo]');
        if (r) { var x = regrasArea().find(function (g) { return Number(g.codtipocontrole) === Number(r.getAttribute('data-tipo')); }); if (x) { msg(''); editar(x); } return; }
        if (ev.target.closest('[data-pd-nova]')) { msg(''); editar(null); return; }
        if (ev.target.closest('[data-pd-add-sig]')) { atual.signatarios = lerSigs(); atual.signatarios.push({ origem: 'USUARIO', papel: 'APROVOU' }); pintarSigs(); return; }
        var m = ev.target.closest('[data-sig-mover]');
        if (m) { atual.signatarios = lerSigs(); var i = Number(m.closest('[data-pd-sig]').getAttribute('data-i')), j = i + Number(m.getAttribute('data-sig-mover'));
            if (j >= 0 && j < atual.signatarios.length) { var t = atual.signatarios[i]; atual.signatarios[i] = atual.signatarios[j]; atual.signatarios[j] = t; } pintarSigs(); return; }
        if (ev.target.closest('[data-sig-remover]')) { atual.signatarios = lerSigs(); atual.signatarios.splice(Number(ev.target.closest('[data-pd-sig]').getAttribute('data-i')), 1); pintarSigs(); return; }
        var sv = ev.target.closest('[data-pd-salvar]');
        if (sv) {
            var regra = coletar(); sv.disabled = true;
            api('salvar', { regra: regra }).then(function (j) { msg(j.message, 'success'); return carregar(regra.codtipocontrole); })
                .catch(function (e) { msg(e.message, 'danger'); }).then(function () { sv.disabled = false; });
            return;
        }
        if (ev.target.closest('[data-pd-excluir]')) {
            var c = $('[data-pd-conf]');
            c.innerHTML = '<span class="text-danger ms-2">' + esc(T.confirmar_excluir) + '</span> <button type="button" class="btn btn-sm btn-danger" data-pd-excluir-sim>' + esc(T.sim) + '</button> <button type="button" class="btn btn-sm btn-outline-secondary" data-pd-excluir-nao>' + esc(T.nao) + '</button>';
            return;
        }
        if (ev.target.closest('[data-pd-excluir-nao]')) { $('[data-pd-conf]').innerHTML = ''; return; }
        if (ev.target.closest('[data-pd-excluir-sim]')) {
            api('excluir', { area: area, codtipocontrole: Number(atual.codtipocontrole) }).then(function (j) { msg(j.message, 'success'); atual = null; $('[data-pd-editor]').innerHTML = '<p class="text-muted m-0">' + esc(T.escolha) + '</p>'; return carregar(); })
                .catch(function (e) { msg(e.message, 'danger'); });
        }
    });
    document.addEventListener('change', function (ev) {
        var o = ev.target.closest('[data-s="origem"]');
        if (o) { var p = o.closest('[data-pd-sig]').querySelector('[data-s="codusuario"]'); p.hidden = o.value !== 'USUARIO'; }
    });
    carregar();
})();
