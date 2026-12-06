/* Visualizador único — confirmação de leitura (requisito VIS-12, migração 443, entrega 7).
   - Quem tem um pedido de leitura pendente vê a faixa "Leitura solicitada" com o botão "Li e entendi". Com LEITURA_EXIGE_FIM
     (padrão), o botão só libera depois de chegar à última página; as páginas percorridas vão junto com a confirmação.
   - Quem pode pedir ou acompanhar vê o botão "Leitura" na barra: quadro com quem leu e quem falta, pedir a leitura a pessoas
     (uma a uma, por perfil ou por grupo, com prazo opcional), cancelar pedido pendente (com motivo) e exportar a lista (CSV).
   API: api/visualizador_leitura.php (estado, usuarios, pedir, confirmar, cancelar). Ponte: window.VZApi. */
(function () {
    'use strict';
    var VZ = window.VZ || {}, T = VZ.textos || {}, L = VZ.leitura || null, A = window.VZApi;
    if (!L || !A) return;
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var botao = $('[data-vz="leitura"]'), contador = $('[data-vz-leitura-contador]'), painel = $('[data-vz-leitura]');
    var faixa = $('[data-vz-leitura-faixa]'), corpo = $('[data-vz-leitura-corpo]');
    var estado = null, vistas = {}, chegouAoFim = false, usuarios = null, escolhidos = [], filtroQuadro = 'TODOS';

    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function fmt(txt, v) { return String(txt || '').replace(/\{(\w+)\}/g, function (m, k) { return v && v[k] != null ? v[k] : m; }); }
    function data(s, hora) {
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(s || ''));
        if (!m) return '';
        var d = VZ.idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1];
        return hora && m[4] ? d + ' ' + m[4] + ':' + m[5] : d;
    }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function api(acao, corpoReq, params) {
        var url = L.api + '?action=' + encodeURIComponent(acao), op = { credentials: 'same-origin', cache: 'no-store' };
        if (corpoReq) { op.method = 'POST'; op.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': L.csrf }; op.body = JSON.stringify(Object.assign({ action: acao }, corpoReq)); }
        else if (params) url += '&' + new URLSearchParams(params).toString();
        return fetch(url, op).then(function (r) {
            return r.json().catch(function () { return { ok: false }; }).then(function (j) { if (!r.ok || j.ok === false) throw new Error(j.message || T.l_erro); return j; });
        });
    }
    var doc = { tipo: L.tipo, valor: L.valor, arquivo: L.arquivo };

    // ------------------------------------------------------------------ páginas percorridas (para "chegar ao fim")
    function registrarVista() {
        var total = A.total();
        if (!total) return;
        vistas[A.paginaAtual()] = true;
        var ar = A.area;
        if (ar.scrollTop + ar.clientHeight >= ar.scrollHeight - 4) { vistas[total] = true; }
        if (vistas[total] && !chegouAoFim) { chegouAoFim = true; pintarFaixa(); }
        else if (estado && estado.minha && estado.minha.situacao === 'PENDENTE') atualizarProgresso();
    }
    var amostra = false;
    A.area.addEventListener('scroll', function () { if (amostra) return; amostra = true; setTimeout(function () { amostra = false; registrarVista(); }, 250); }, { passive: true });
    document.addEventListener('vz:pagina', function () { setTimeout(registrarVista, 50); });
    function quantasVistas() { return Object.keys(vistas).length; }
    function liberado() { return !estado.exige_fim || chegouAoFim || A.total() === 1; }

    // ------------------------------------------------------------------ faixa de quem deve ler
    function atualizarProgresso() {
        var p = faixa.querySelector('[data-l-progresso]'), b = faixa.querySelector('[data-l-confirmar]');
        if (p) p.textContent = liberado() ? T.l_pode_confirmar : fmt(T.l_progresso, { n: quantasVistas(), t: A.total() || '…' });
        if (b) b.disabled = !liberado();
    }
    function pintarFaixa() {
        var m = estado && estado.minha;
        if (!m || m.situacao === 'CANCELADO') { faixa.hidden = true; return; }
        if (m.situacao === 'LIDO') {
            if (!faixa.hidden && faixa.classList.contains('vz-leitura-ok')) return;
            faixa.hidden = true; return;
        }
        var vencido = m.prazo && m.prazo < hoje();
        faixa.className = 'vz-leitura-faixa' + (vencido ? ' vz-leitura-vencida' : '');
        faixa.innerHTML = '<i class="bi bi-eyeglasses" aria-hidden="true"></i> <span>' + esc(fmt(T.l_solicitada, { n: m.nome_pedido_por || '—', d: data(m.pedido_em) }))
            + (m.prazo ? ' <b>' + esc(fmt(vencido ? T.l_prazo_vencido : T.l_prazo, { d: data(m.prazo) })) + '</b>' : '') + '</span>'
            + '<span class="vz-leitura-prog" data-l-progresso></span>'
            + '<button type="button" class="vz-btn vz-primario" data-l-confirmar><i class="bi bi-check2-circle" aria-hidden="true"></i> ' + esc(T.l_confirmar) + '</button>';
        faixa.hidden = false;
        atualizarProgresso();
        faixa.querySelector('[data-l-confirmar]').addEventListener('click', confirmar);
    }
    function confirmar() {
        var b = faixa.querySelector('[data-l-confirmar]');
        if (!liberado()) { A.aviso(T.l_ir_fim); return; }
        b.disabled = true;
        api('confirmar', Object.assign({ paginas: quantasVistas(), total: A.total(), fim: chegouAoFim || A.total() === 1 }, doc))
            .then(function (r) {
                estado.minha = r.minha; carregar.avisou = true;
                faixa.className = 'vz-leitura-faixa vz-leitura-ok';
                faixa.innerHTML = '<i class="bi bi-check2-circle" aria-hidden="true"></i> ' + esc(fmt(T.l_confirmada, { d: data(r.minha && r.minha.lido_em, true) }));
                faixa.hidden = false;
                setTimeout(function () { faixa.hidden = true; }, 8000);
                if (estado.quadro) carregar();
            })
            .catch(function (e) { b.disabled = false; A.aviso(e.message); });
    }

    // ------------------------------------------------------------------ quadro (quem leu e quem falta)
    function pintarContador() {
        var r = estado && estado.resumo;
        if (!botao) return;
        botao.hidden = !(estado && (estado.quadro || estado.minha));
        if (r && r.total) { contador.textContent = r.lidos + '/' + r.total; contador.hidden = false; contador.classList.toggle('vz-contador-ok', r.pendentes === 0); }
        else if (estado && estado.minha && estado.minha.situacao === 'PENDENTE') { contador.textContent = '!'; contador.hidden = false; contador.classList.remove('vz-contador-ok'); }
        else contador.hidden = true;
    }
    function linhaPedido(p) {
        var vencido = p.situacao === 'PENDENTE' && p.prazo && p.prazo < hoje();
        var det = p.situacao === 'LIDO' ? fmt(T.l_lido_em, { d: data(p.lido_em, true) }) + (p.paginas_vistas != null && p.total_paginas ? ' · ' + fmt(T.l_paginas, { n: p.paginas_vistas, t: p.total_paginas }) : '')
            : p.situacao === 'CANCELADO' ? fmt(T.l_cancelado_por, { n: p.cancelado_por, d: data(p.cancelado_em) }) + (p.motivo ? ' — ' + p.motivo : '')
            : (p.prazo ? fmt(vencido ? T.l_prazo_vencido : T.l_prazo, { d: data(p.prazo) }) : T.l_sem_prazo);
        return '<li class="vz-l-item" data-cod="' + p.codleitura + '"><div class="vz-l-topo"><b>' + esc(p.nome) + '</b><span class="vz-com-sit vz-l-sit-' + esc(p.situacao.toLowerCase()) + (vencido ? ' vz-l-atrasado' : '') + '">' + esc(vencido ? T.l_atrasado : T['l_sit_' + p.situacao]) + '</span></div>'
            + '<div class="vz-com-meta' + (vencido ? ' vz-vencido' : '') + '">' + esc(det) + '</div>'
            + '<div class="vz-com-meta">' + esc(fmt(p.origem === 'NOVA_VERSAO' ? T.l_pedido_versao : T.l_pedido_por, { n: p.nome_pedido_por || '—', d: data(p.pedido_em) })) + '</div>'
            + (p.pode_cancelar ? '<div class="vz-com-acoes"><button type="button" class="vz-link vz-link-perigo" data-l="cancelar">' + esc(T.l_cancelar) + '</button></div><div class="vz-com-extra" data-l-extra hidden></div>' : '')
            + '</li>';
    }
    function pintarQuadro() {
        if (!estado) return;
        var r = estado.resumo || { total: 0, lidos: 0, pendentes: 0, vencidos: 0 }, pct = r.total ? Math.round(r.lidos * 100 / r.total) : 0;
        var vis = (estado.pedidos || []).filter(function (p) { return filtroQuadro === 'TODOS' || p.situacao === filtroQuadro; });
        var perm = estado.permissoes || {};
        corpo.innerHTML = (r.total ? '<div class="vz-l-resumo"><b>' + esc(fmt(T.l_resumo, { l: r.lidos, t: r.total, p: pct })) + '</b>' + (r.vencidos ? ' · <span class="vz-vencido">' + esc(fmt(T.l_vencidos, { n: r.vencidos })) + '</span>' : '')
                + '<div class="vz-l-barra"><span style="width:' + pct + '%"></span></div></div>' : '<div class="vz-resultados-info">' + esc(perm.pedir ? T.l_vazio_pode : T.l_vazio) + '</div>')
            + '<div class="vz-l-botoes">' + (perm.pedir ? '<button type="button" class="vz-btn vz-primario vz-btn-sm" data-l="pedir"><i class="bi bi-send" aria-hidden="true"></i> ' + esc(T.l_pedir) + '</button>' : '')
            + (r.total ? '<select class="vz-filtro" data-l-filtro aria-label="' + esc(T.l_titulo) + '"><option value="TODOS">' + esc(T.c_todos) + '</option><option value="PENDENTE">' + esc(T.l_sit_PENDENTE) + '</option><option value="LIDO">' + esc(T.l_sit_LIDO) + '</option></select>'
                + '<button type="button" class="vz-btn vz-btn-sm" data-l="csv" title="' + esc(T.l_csv) + '"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</button>' : '') + '</div>'
            + '<div data-l-form hidden></div>'
            + '<ol class="vz-com-lista vz-l-lista">' + vis.map(linhaPedido).join('') + '</ol>';
        var f = corpo.querySelector('[data-l-filtro]'); if (f) f.value = filtroQuadro;
    }
    function carregar() {
        return api('estado', null, doc).then(function (r) {
            if (!r.disponivel) { estado = null; if (botao) botao.hidden = true; return; }
            estado = r; pintarContador(); pintarFaixa(); if (!painel.hidden) pintarQuadro();
            if (r.minha && r.minha.situacao === 'LIDO' && !carregar.avisou) { carregar.avisou = true; A.aviso(fmt(T.l_ja_lido, { d: data(r.minha.lido_em, true) })); }
        }).catch(function () { /* sem a migração 443 ou sem permissão: o visualizador segue sem a leitura */ });
    }

    // ------------------------------------------------------------------ pedir a leitura
    function carregarUsuarios() {
        if (usuarios) return Promise.resolve(usuarios);
        return api('usuarios', null, {}).then(function (r) { usuarios = r.usuarios || []; return usuarios; });
    }
    function rotulo(u) { return u.nome + ' · #' + u.codusuario; }
    function pintarEscolhidos(box) {
        var el = box.querySelector('[data-l-escolhidos]');
        el.innerHTML = escolhidos.length ? escolhidos.map(function (u) { return '<span class="vz-l-chip">' + esc(u.nome) + ' <button type="button" data-l-tirar="' + u.codusuario + '" aria-label="' + esc(T.l_tirar) + '"><i class="bi bi-x" aria-hidden="true"></i></button></span>'; }).join('')
            : '<span class="vz-com-meta">' + esc(T.l_ninguem) + '</span>';
        box.querySelector('[data-l-qtd]').textContent = escolhidos.length ? fmt(T.l_qtd, { n: escolhidos.length }) : '';
    }
    function adicionar(lista, box) {
        var ja = {}; escolhidos.forEach(function (u) { ja[u.codusuario] = true; });
        lista.forEach(function (u) { if (!ja[u.codusuario]) { escolhidos.push(u); ja[u.codusuario] = true; } });
        pintarEscolhidos(box);
    }
    function abrirPedido() {
        var box = corpo.querySelector('[data-l-form]');
        if (!box.hidden) { box.hidden = true; return; }
        box.hidden = false; box.innerHTML = '<span class="vz-girando"></span>';
        carregarUsuarios().then(function (us) {
            var perfis = {}, grupos = {};
            us.forEach(function (u) { if (u.perfil) perfis[u.perfil] = (perfis[u.perfil] || 0) + 1; if (u.grupo) grupos[u.grupo] = (grupos[u.grupo] || 0) + 1; });
            var opcoes = function (o) { return Object.keys(o).sort(function (a, b) { return a.localeCompare(b); }).map(function (k) { return '<option value="' + esc(k) + '">' + esc(k) + ' (' + o[k] + ')</option>'; }).join(''); };
            escolhidos = [];
            box.className = 'vz-l-form';
            box.innerHTML = '<label class="vz-bloco">' + esc(T.l_pessoa) + ' <span class="vz-l-linha"><input type="text" data-l-busca list="vzLeituraUsuarios" placeholder="' + esc(T.c_digite_nome) + '" autocomplete="off"><button type="button" class="vz-btn vz-btn-sm" data-l="incluir">' + esc(T.l_incluir) + '</button></span></label>'
                + '<datalist id="vzLeituraUsuarios">' + us.map(function (u) { return '<option value="' + esc(rotulo(u)) + '"></option>'; }).join('') + '</datalist>'
                + (Object.keys(perfis).length ? '<label class="vz-bloco">' + esc(T.l_por_perfil) + ' <span class="vz-l-linha"><select data-l-perfil><option value=""></option>' + opcoes(perfis) + '</select><button type="button" class="vz-btn vz-btn-sm" data-l="perfil">' + esc(T.l_incluir) + '</button></span></label>' : '')
                + (Object.keys(grupos).length ? '<label class="vz-bloco">' + esc(T.l_por_grupo) + ' <span class="vz-l-linha"><select data-l-grupo><option value=""></option>' + opcoes(grupos) + '</select><button type="button" class="vz-btn vz-btn-sm" data-l="grupo">' + esc(T.l_incluir) + '</button></span></label>' : '')
                + '<div class="vz-l-escolhidos" data-l-escolhidos></div><div class="vz-com-meta" data-l-qtd></div>'
                + '<label class="vz-bloco">' + esc(T.l_prazo_campo) + ' <input type="date" data-l-prazo min="' + hoje() + '"></label>'
                + '<div class="vz-com-meta">' + esc(T.l_explica) + '</div>'
                + '<div class="vz-form-msg" data-l-msg hidden></div>'
                + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-l="enviar">' + esc(T.l_enviar) + '</button><button type="button" class="vz-btn" data-l="fechar-form">' + esc(T.c_cancelar) + '</button></div>';
            pintarEscolhidos(box);
            var campo = box.querySelector('[data-l-busca]');
            campo.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); box.querySelector('[data-l="incluir"]').click(); } });
            campo.focus();
        }).catch(function (e) { box.innerHTML = '<div class="vz-form-msg">' + esc(e.message) + '</div>'; });
    }
    function msgForm(box, texto) { var m = box.querySelector('[data-l-msg]'); m.hidden = !texto; m.textContent = texto || ''; }
    function enviarPedido(box) {
        if (!escolhidos.length) { msgForm(box, T.l_ninguem); return; }
        var b = box.querySelector('[data-l="enviar"]'); b.disabled = true;
        api('pedir', Object.assign({ usuarios: escolhidos.map(function (u) { return u.codusuario; }), prazo: box.querySelector('[data-l-prazo]').value || '' }, doc)).then(function (r) {
            estado.pedidos = r.pedidos; estado.resumo = r.resumo; estado.quadro = true;
            var x = r.resultado || {};
            A.aviso(fmt(T.l_pedidos_ok, { n: x.pedidos || 0 }) + (x.ja_lidos ? ' ' + fmt(T.l_ja_lidos, { n: x.ja_lidos }) : '') + (x.pendentes ? ' ' + fmt(T.l_ja_pendentes, { n: x.pendentes }) : ''));
            escolhidos = []; pintarContador(); pintarQuadro(); carregar();
        }).catch(function (e) { b.disabled = false; msgForm(box, e.message); });
    }
    function exportarCsv() {
        var linhas = [[T.l_col_pessoa, T.l_col_situacao, T.l_col_pedido_por, T.l_col_pedido_em, T.l_col_prazo, T.l_col_lido_em, T.l_col_paginas, 'SHA-1']];
        (estado.pedidos || []).forEach(function (p) {
            linhas.push([p.nome, T['l_sit_' + p.situacao] || p.situacao, p.nome_pedido_por, data(p.pedido_em, true), data(p.prazo), data(p.lido_em, true),
                p.paginas_vistas != null && p.total_paginas ? p.paginas_vistas + '/' + p.total_paginas : '', p.hash || '']);
        });
        var csv = '﻿' + linhas.map(function (l) { return l.map(function (c) { c = String(c == null ? '' : c); return /[";\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(';'); }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'leitura_' + String(L.arquivo || 'documento').replace(/\.[^.]+$/, '').replace(/[^\w.-]+/g, '_') + '.csv';
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    }

    // ------------------------------------------------------------------ eventos
    if (botao) botao.addEventListener('click', function () {
        if (!painel.hidden) { A.esconderPainel(painel); botao.setAttribute('aria-pressed', 'false'); return; }
        A.mostrarPainel(painel); botao.setAttribute('aria-pressed', 'true');
        if (estado && (estado.quadro || (estado.permissoes || {}).pedir)) pintarQuadro();
        else corpo.innerHTML = '<div class="vz-resultados-info">' + esc(estado && estado.minha ? (estado.minha.situacao === 'LIDO' ? fmt(T.l_ja_lido, { d: data(estado.minha.lido_em, true) }) : T.l_so_minha) : T.l_vazio) + '</div>';
    });
    // o visualizador mostra um painel lateral por vez: quando outro abre, este botão deixa de ficar marcado
    if (botao) new MutationObserver(function () { botao.setAttribute('aria-pressed', String(!painel.hidden)); }).observe(painel, { attributes: true, attributeFilter: ['hidden'] });
    painel.addEventListener('change', function (e) { if (e.target.matches('[data-l-filtro]')) { filtroQuadro = e.target.value; pintarQuadro(); } });
    painel.addEventListener('click', function (e) {
        var b = e.target.closest('[data-l],[data-l-tirar]'); if (!b) return;
        var box = corpo.querySelector('[data-l-form]');
        if (b.hasAttribute('data-l-tirar')) { var cod = Number(b.getAttribute('data-l-tirar')); escolhidos = escolhidos.filter(function (u) { return u.codusuario !== cod; }); pintarEscolhidos(box); return; }
        var acao = b.getAttribute('data-l');
        if (acao === 'fechar') { A.esconderPainel(painel); if (botao) botao.setAttribute('aria-pressed', 'false'); return; }
        if (acao === 'pedir') { abrirPedido(); return; }
        if (acao === 'fechar-form') { box.hidden = true; escolhidos = []; return; }
        if (acao === 'csv') { exportarCsv(); return; }
        if (acao === 'enviar') { enviarPedido(box); return; }
        if (acao === 'incluir') {
            var txt = box.querySelector('[data-l-busca]').value.trim(), m = /#(\d+)\s*$/.exec(txt);
            var u = m ? usuarios.find(function (x) { return String(x.codusuario) === m[1]; }) : null;
            if (!u && txt) { var ach = usuarios.filter(function (x) { return x.nome.toLowerCase() === txt.toLowerCase(); }); if (ach.length === 1) u = ach[0]; }
            if (!u) { msgForm(box, T.l_escolha_lista); return; }
            msgForm(box, ''); adicionar([u], box); box.querySelector('[data-l-busca]').value = ''; box.querySelector('[data-l-busca]').focus(); return;
        }
        if (acao === 'perfil' || acao === 'grupo') {
            var v = box.querySelector(acao === 'perfil' ? '[data-l-perfil]' : '[data-l-grupo]').value;
            if (!v) return;
            adicionar(usuarios.filter(function (x) { return x[acao] === v; }), box); return;
        }
        if (acao === 'cancelar') {
            var li = b.closest('[data-cod]'), extra = li.querySelector('[data-l-extra]'), codL = Number(li.getAttribute('data-cod'));
            extra.hidden = false;
            extra.innerHTML = '<label class="vz-bloco">' + esc(T.c_motivo) + ' <input type="text" data-l-motivo maxlength="500"></label><div class="vz-form-msg" data-l-msg hidden></div>'
                + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-perigo" data-l-ok>' + esc(T.l_cancelar) + '</button><button type="button" class="vz-btn" data-l-nao>' + esc(T.c_voltar) + '</button></div>';
            extra.querySelector('[data-l-motivo]').focus();
            extra.querySelector('[data-l-nao]').onclick = function () { extra.hidden = true; extra.innerHTML = ''; };
            extra.querySelector('[data-l-ok]').onclick = function () {
                api('cancelar', { cod: codL, motivo: extra.querySelector('[data-l-motivo]').value }).then(function () { A.aviso(T.l_cancelado); carregar(); })
                    .catch(function (er) { msgForm(extra, er.message); });
            };
        }
    });
    carregar();
})();
