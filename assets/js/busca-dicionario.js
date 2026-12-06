/* Dicionário da pesquisa (principal/busca_dicionario.php) — grid local no padrão do projeto (06/12/2026).
   As linhas vêm prontas do servidor (tr[data-dic] com o termo em JSON); busca, filtros, ordenação, paginação, Colunas e Ajuda são do
   grid-local.js. Aqui: Novo / Editar (modal), Aprovar / Rejeitar / Voltar para sugestão / Excluir nas linhas marcadas ou, sem
   marcação, na linha selecionada; confirmação pela mensagem do portal (GPNcAdmin.confirmar, sem diálogo nativo).
   API: principal/api/busca_dicionario.php (POST com csrf). Termos da base comum (UNIVERSAL) só o ADMINISTRADOR altera; a API confere. */
(function (window, document) {
    'use strict';
    var T = window.DIC_TEXTOS || {}, P = window.DIC_PODE || {};
    var api = document.body.getAttribute('data-api') || 'api/busca_dicionario.php';
    var csrf = document.body.getAttribute('data-csrf') || '';
    var CHAVE_AVISO = 'buscaDicionarioAviso';
    function fmt(texto, v) { return String(texto || '').replace(/\{(\w+)\}/g, function (m, k) { return v[k] != null ? v[k] : m; }); }
    function aviso(texto, tipo) { if (window.GPNcAdmin) window.GPNcAdmin.aviso(texto, tipo); }
    function dados(tr) { try { return JSON.parse(tr.getAttribute('data-dic') || '{}'); } catch (e) { return {}; } }

    // Linhas alvo: as marcadas; sem marcação, a linha selecionada (se puder ser alterada)
    function alvos() {
        var marcadas = Array.prototype.filter.call(document.querySelectorAll('[data-dic-marcar]'), function (c) { return c.checked; })
            .map(function (c) { return c.closest('tr'); });
        if (marcadas.length) return marcadas;
        var sel = document.querySelector('tr[data-row][data-dic].selected');
        return sel && sel.getAttribute('data-dic-alteravel') === '1' ? [sel] : [];
    }
    function atualizarBarra() {
        var lista = alvos(), n = lista.length;
        var status = lista.map(function (tr) { return dados(tr).status; });
        document.querySelectorAll('[data-dic-lote]').forEach(function (b) {
            var alvo = b.getAttribute('data-dic-lote');
            // habilita se ao menos uma linha muda de situação
            b.disabled = !n || !status.some(function (s) { return s !== alvo; });
        });
        document.querySelectorAll('[data-dic-excluir]').forEach(function (b) { if (b.getAttribute('data-permission-locked') !== '1') b.disabled = !n; });
    }

    function postar(campos) {
        var corpo = new URLSearchParams();
        corpo.append('csrf', csrf);
        Object.keys(campos).forEach(function (k) {
            var v = campos[k];
            if (Array.isArray(v)) v.forEach(function (x) { corpo.append(k, x); }); else corpo.append(k, v == null ? '' : String(v));
        });
        return fetch(api, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo.toString() })
            .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
            .then(function (j) { if (!j || !j.ok) throw new Error((j && j.message) || T.erro); return j; });
    }
    function recarregar(texto, tipo) {
        try { window.sessionStorage.setItem(CHAVE_AVISO, JSON.stringify({ texto: texto, tipo: tipo || 'success' })); } catch (e) { /* sem storage */ }
        try { var host = window.top || window; if (host.greenPortalFooterStatus) host.greenPortalFooterStatus('saved'); } catch (e) { /* outro endereço */ }
        window.location.reload();
    }
    function itensDe(lista) { return JSON.stringify(lista.map(function (tr) { var d = dados(tr); return { base: d.base, id: d.id }; })); }

    function mudarStatus(status) {
        var lista = alvos().filter(function (tr) { return dados(tr).status !== status; });
        if (!lista.length) return;
        var rotulo = T['s_' + status] || status;
        window.GPNcAdmin.confirmar(T.titulo, fmt(T.confirmar_status, { n: lista.length, s: rotulo }), function () {
            postar({ action: 'status', status: status, itens: itensDe(lista) })
                .then(function (r) { recarregar(r.message || fmt(T.feito, { n: r.alterados || 0 }), r.message ? 'warning' : 'success'); })
                .catch(function (e) { aviso(e.message, 'danger'); });
        });
    }
    function excluir() {
        var lista = alvos(); if (!lista.length) return;
        window.GPNcAdmin.confirmar(T.excluir, fmt(T.confirmar_excluir, { n: lista.length }), function () {
            postar({ action: 'excluir', itens: itensDe(lista) })
                .then(function (r) { recarregar(r.message || fmt(T.excluidos, { n: r.alterados || 0 }), r.message ? 'warning' : 'success'); })
                .catch(function (e) { aviso(e.message, 'danger'); });
        });
    }

    // Formulário (modal Bootstrap)
    var form = document.querySelector('[data-dic-form]'), modalEl = document.getElementById('dicModal');
    function modal() { return window.bootstrap && modalEl ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : null; }
    function abrirForm(d) {
        if (!form) return;
        form.reset();
        form.querySelector('[data-dic-form-erro]').hidden = true;
        form.elements.base.value = d ? d.base : ''; form.elements.id.value = d ? d.id : '';
        form.querySelector('[data-dic-form-titulo]').textContent = d ? T.titulo_editar : T.titulo_novo;
        if (d) {
            form.elements.termo.value = d.termo || ''; form.elements.significado.value = d.significado || ''; form.elements.sinonimos.value = d.sinonimos || '';
            form.elements.sigla.checked = !!Number(d.sigla);
            var ctx = String(d.contexto || '').split(',');
            form.querySelectorAll('[name="contexto"]').forEach(function (c) { c.checked = ctx.indexOf(c.value) >= 0; });
        } else form.elements.sigla.checked = true;
        var bn = form.querySelector('[data-dic-base-nova]'); if (bn) bn.hidden = !!d;
        var m = modal(); if (m) m.show();
        window.setTimeout(function () { form.elements.termo.focus(); }, 300);
    }
    if (form) form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var erro = form.querySelector('[data-dic-form-erro]');
        if (!form.elements.termo.value.trim() || !form.elements.significado.value.trim()) { erro.textContent = T.obrigatorio; erro.hidden = false; return; }
        var botao = form.querySelector('[type="submit"]'); botao.disabled = true;
        postar({
            action: 'gravar', base: form.elements.base.value, id: form.elements.id.value, termo: form.elements.termo.value, significado: form.elements.significado.value,
            sinonimos: form.elements.sinonimos.value, sigla: form.elements.sigla.checked ? 1 : 0,
            base_nova: form.elements.base_nova ? form.elements.base_nova.value : 'EMPRESA',
            'contexto[]': Array.prototype.filter.call(form.querySelectorAll('[name="contexto"]'), function (c) { return c.checked; }).map(function (c) { return c.value; })
        }).then(function () { var m = modal(); if (m) m.hide(); recarregar(T.gravado, 'success'); })
            .catch(function (e) { erro.textContent = e.message; erro.hidden = false; botao.disabled = false; });
    });

    document.addEventListener('click', function (ev) {
        var t = ev.target;
        if (t.closest('[data-dic-novo]') && !t.closest('[data-dic-novo]').disabled) { abrirForm(null); return; }
        var ed = t.closest('[data-linha-acao="editar"]');
        if (ed) { var tr = ed.closest('tr[data-dic]'); if (tr) abrirForm(dados(tr)); return; }
        var lote = t.closest('[data-dic-lote]');
        if (lote && !lote.disabled) { mudarStatus(lote.getAttribute('data-dic-lote')); return; }
        var ex = t.closest('[data-dic-excluir]');
        if (ex && !ex.disabled) { excluir(); return; }
        if (t.closest('tr[data-row]') || t.closest('[data-grid-marcar-pagina]')) window.setTimeout(atualizarBarra, 0);
    });
    document.addEventListener('change', function (ev) { if (ev.target.closest('[data-grid-marcar], [data-grid-marcar-pagina]')) window.setTimeout(atualizarBarra, 0); });

    // Aviso que ficou da gravação (a tela recarrega para mostrar o grid atualizado)
    try {
        var guardado = window.sessionStorage.getItem(CHAVE_AVISO);
        if (guardado) { window.sessionStorage.removeItem(CHAVE_AVISO); var a = JSON.parse(guardado); aviso(a.texto, a.tipo); }
    } catch (e) { /* sem storage */ }
    atualizarBarra();

    // Dentro da aba do portal o iframe tem altura mínima (main.css) e pode passar da área visível (atrás do rodapé do main.php):
    // a tela usa a altura visível da aba.
    (function () {
        var aba = null;
        try { aba = window.frameElement ? window.frameElement.parentElement : null; } catch (e) { aba = null; }
        if (!aba) return;
        var ajustar = function () { var h = aba.clientHeight; if (h > 0) document.body.style.height = Math.min(h, window.innerHeight) + 'px'; };
        ajustar();
        window.addEventListener('resize', ajustar);
        try { window.parent.addEventListener('resize', ajustar); } catch (e) { /* outro endereço */ }
        if (window.ResizeObserver) new ResizeObserver(ajustar).observe(aba);
    }());
}(window, document));
