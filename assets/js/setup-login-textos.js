/* Segurança › Login: textos da tela de login em PT/EN/ES (04/12/2026). Dados em window.SETUP_LOGIN (setup_login.php). */
(function () {
    'use strict';
    var C = window.SETUP_LOGIN || {};
    var tx = C.tx || {};
    var linhas = C.linhas || {};
    var padroes = C.padroes || {};
    var LGS = ['pt', 'en', 'es'];
    var NOMES = { pt: 'Português', en: 'English', es: 'Español' };
    var ocupado = false;

    var msg = document.getElementById('slMensagem');
    var confirmar = document.getElementById('slConfirmar');
    var status = document.getElementById('slStatus');
    var busca = document.getElementById('slBusca');
    var soPendentes = document.getElementById('slSoPendentes');
    var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-chave]'));

    var norm = function (v) { return String(v || '').replace(/\s+/g, ' ').trim(); };
    var campo = function (tr, lg) { return tr.querySelector('textarea[data-lg="' + lg + '"]'); };

    function mostrar(texto, erro) {
        msg.textContent = texto || '';
        msg.classList.toggle('is-erro', !!erro);
        msg.hidden = !texto;
    }

    function preencher() {
        rows.forEach(function (tr) {
            var chave = tr.dataset.chave, l = linhas[chave], p = padroes[chave] || {};
            LGS.forEach(function (lg) {
                var t = campo(tr, lg);
                t.value = l ? (l.texto[lg] || '') : (p[lg] || '');
                t.placeholder = p[lg] || '';
                t.parentNode.dataset.lgNome = NOMES[lg];
            });
        });
        atualizar();
    }

    function sujo(tr) {
        var l = linhas[tr.dataset.chave];
        if (!l) return false;
        return LGS.some(function (lg) { return norm(campo(tr, lg).value) !== norm(l.texto[lg]); });
    }

    function atualizar() {
        var nSujo = 0, nPend = 0;
        rows.forEach(function (tr) {
            var l = linhas[tr.dataset.chave];
            var s = sujo(tr), p = !!(l && l.pendente);
            LGS.forEach(function (lg) { var t = campo(tr, lg); t.classList.toggle('is-alterado', !!l && norm(t.value) !== norm(l.texto[lg])); });
            tr.classList.toggle('is-sujo', s);
            tr.classList.toggle('is-pendente', p && !s);
            tr.querySelector('.sl-marca').textContent = s ? tx.nao_salvo : (p ? tx.nao_publicado : '');
            if (s) nSujo++;
            if (p) nPend++;
        });
        status.className = 'sl-pill ' + (nSujo ? 'is-sujo' : (nPend ? 'is-pendente' : 'is-ok'));
        status.textContent = nSujo ? tx.st_sujos.replace('{n}', nSujo) : (nPend ? tx.st_pendentes.replace('{n}', nPend) : tx.st_ok);
        filtrar();
        return { sujos: nSujo, pendentes: nPend };
    }

    function filtrar() {
        var q = norm(busca.value).toLowerCase();
        var so = soPendentes.checked;
        document.querySelectorAll('.sl-secao').forEach(function (secao) {
            var visiveis = 0, marcadas = 0;
            secao.querySelectorAll('tr[data-chave]').forEach(function (tr) {
                var texto = (tr.querySelector('th').textContent + ' ' + LGS.map(function (lg) { return campo(tr, lg).value; }).join(' ')).toLowerCase();
                var marcada = tr.classList.contains('is-sujo') || tr.classList.contains('is-pendente');
                var ver = (!q || texto.indexOf(q) >= 0) && (!so || marcada);
                tr.hidden = !ver;
                if (ver) visiveis++;
                if (marcada) marcadas++;
            });
            secao.hidden = visiveis === 0;
            secao.querySelector('.sl-secao-qtd').textContent = marcadas ? '(' + marcadas + ')' : '';
            if ((q || so) && visiveis) secao.open = true;
        });
    }

    function enviar(dados) {
        var fd = new FormData();
        fd.append('csrf', C.csrf);
        Object.keys(dados).forEach(function (k) { fd.append(k, dados[k]); });
        return fetch(window.location.pathname, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, message: tx.erro }; }); });
    }

    function executar(acao, extra) {
        if (ocupado) return;
        ocupado = true;
        confirmar.hidden = true;
        document.body.style.cursor = 'progress';
        return enviar(Object.assign({ acao: acao }, extra || {})).then(function (r) {
            if (r && r.confirmar) { pedirConfirmacao(r.message, tx.publicar_tudo, function () { executar('publicar', { confirmar: '1' }); }); return; }
            if (r && r.linhas) { linhas = r.linhas; preencher(); }
            mostrar(r && r.message ? r.message : tx.erro, !(r && r.ok));
            if (r && !r.ok && r.chave) {
                var tr = document.querySelector('tr[data-chave="' + r.chave + '"]');
                if (tr) { tr.closest('details').open = true; campo(tr, 'pt').focus(); }
            }
        }).catch(function () { mostrar(tx.erro, true); }).then(function () { ocupado = false; document.body.style.cursor = ''; });
    }

    function pedirConfirmacao(texto, botao, acao) {
        confirmar.querySelector('span').textContent = texto;
        var sim = confirmar.querySelector('[data-sl-sim]');
        sim.textContent = botao;
        sim.onclick = function () { confirmar.hidden = true; acao(); };
        confirmar.hidden = false;
        sim.focus();
    }
    confirmar.querySelector('[data-sl-nao]').addEventListener('click', function () { confirmar.hidden = true; });

    document.querySelector('[data-sl="salvar"]').addEventListener('click', function () {
        var itens = {};
        rows.forEach(function (tr) {
            if (!sujo(tr)) return;
            var porIdioma = {};
            LGS.forEach(function (lg) { porIdioma[lg] = campo(tr, lg).value; });
            itens[tr.dataset.chave] = porIdioma;
        });
        if (!Object.keys(itens).length) { mostrar(tx.nada, true); return; }
        executar('salvar', { itens: JSON.stringify(itens) });
    });
    document.querySelector('[data-sl="publicar"]').addEventListener('click', function () {
        if (atualizar().sujos) { mostrar(tx.salve_antes, true); return; }
        executar('publicar');
    });
    document.querySelector('[data-sl="descartar"]').addEventListener('click', function () {
        pedirConfirmacao(tx.descartar_confirma, tx.sim_descartar, function () { executar('descartar'); });
    });

    document.querySelectorAll('[data-sl-padrao]').forEach(function (b) {
        b.addEventListener('click', function () {
            var tr = b.closest('tr'), p = padroes[tr.dataset.chave] || {};
            LGS.forEach(function (lg) { campo(tr, lg).value = p[lg] || ''; });
            atualizar();
        });
    });

    // Prévia: "Como vai ficar" manda os textos da tela agora (salvos ou não); "Publicado agora" mostra o que todos veem.
    var modal = document.getElementById('slPrevia');
    var frame = document.getElementById('slPreviaFrame');
    var formPrevia = document.getElementById('slPreviaForm');
    var previa = { modo: 'tela', lg: 'pt' };
    function textosDaTela() {
        var t = {};
        rows.forEach(function (tr) { var v = {}; LGS.forEach(function (lg) { v[lg] = campo(tr, lg).value; }); t[tr.dataset.chave] = v; });
        return JSON.stringify(t);
    }
    // A prévia abre no tamanho real da janela do navegador (as regras de tela pequena do login dependem dele) e é reduzida para caber.
    var corpoPrevia = frame.parentNode;
    function ajustarPrevia() {
        var topo = window;
        try { if (window.top && window.top.innerWidth) topo = window.top; } catch (e) { /* outra origem */ }
        var w = Math.max(1024, topo.innerWidth), h = Math.max(640, topo.innerHeight);
        var escala = Math.min(1, corpoPrevia.clientWidth / w, corpoPrevia.clientHeight / h);
        frame.style.width = w + 'px';
        frame.style.height = h + 'px';
        frame.style.transform = escala < 1 ? 'scale(' + escala + ')' : '';
        frame.style.transformOrigin = '0 0';
        frame.style.marginLeft = Math.max(0, (corpoPrevia.clientWidth - w * escala) / 2) + 'px';
    }
    window.addEventListener('resize', function () { if (modal.classList.contains('show')) ajustarPrevia(); });
    modal.addEventListener('shown.bs.modal', ajustarPrevia);
    function carregarPrevia() {
        ajustarPrevia();
        document.querySelectorAll('[data-sl-modo]').forEach(function (b) { var on = b.dataset.slModo === previa.modo; b.classList.toggle('active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        document.querySelectorAll('[data-sl-lg]').forEach(function (b) { var on = b.dataset.slLg === previa.lg; b.classList.toggle('active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        var url = C.previaUrl + '?previa=' + previa.modo + '&idioma=' + encodeURIComponent(previa.lg) + '&t=' + Date.now();
        if (previa.modo === 'tela') {
            formPrevia.action = url;
            formPrevia.elements.textos.value = textosDaTela();
            formPrevia.submit();
        } else {
            frame.src = url;
        }
    }
    document.querySelectorAll('[data-sl-previa]').forEach(function (b) {
        b.addEventListener('click', function () {
            previa = { modo: 'tela', lg: b.dataset.slPrevia };
            if (window.bootstrap && window.bootstrap.Modal) window.bootstrap.Modal.getOrCreateInstance(modal).show();
            carregarPrevia();
        });
    });
    document.querySelectorAll('[data-sl-modo]').forEach(function (b) { b.addEventListener('click', function () { previa.modo = b.dataset.slModo; carregarPrevia(); }); });
    document.querySelectorAll('[data-sl-lg]').forEach(function (b) { b.addEventListener('click', function () { previa.lg = b.dataset.slLg; carregarPrevia(); }); });
    window.addEventListener('message', function (ev) {
        if (ev.origin !== window.location.origin || !ev.data || !ev.data.glPreviaIdioma) return;
        if (LGS.indexOf(ev.data.glPreviaIdioma) < 0) return;
        previa.lg = ev.data.glPreviaIdioma;
        carregarPrevia();
    });
    modal.addEventListener('hidden.bs.modal', function () { frame.src = 'about:blank'; });

    document.addEventListener('input', function (ev) { if (ev.target.matches && ev.target.matches('textarea[data-lg]')) atualizar(); });
    busca.addEventListener('input', filtrar);
    soPendentes.addEventListener('change', filtrar);

    preencher();
}());
