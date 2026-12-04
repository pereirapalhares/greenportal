/* Comentários dos documentos (principal/comentarios_documentos.php) — migração 439. Lista vinda de api/visualizador_comentarios.php
   action=painel; clicar numa linha abre o documento no visualizador (janela de 90% do portal), na página e no comentário. */
(function () {
    'use strict';
    var CD = window.CD || {}, T = CD.textos || {};
    var $ = function (s) { return document.querySelector(s); };
    var linhas = $('[data-cd-linhas]'), busca = $('[data-cd-busca]'), total = $('[data-cd-total]');
    var filtro = 'PARA_MIM', dados = [];
    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function data(s) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || '')); return m ? (CD.idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1]) : ''; }
    function dobrar(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function pintar() {
        var q = dobrar(busca.value.trim()), hoje = new Date().toISOString().slice(0, 10);
        var vis = dados.filter(function (c) { return !q || dobrar([c.documento, c.texto, c.autor, c.responsavel].join(' ')).indexOf(q) >= 0; });
        total.textContent = String(T.total || '').replace('{n}', vis.length);
        if (!vis.length) { linhas.innerHTML = '<tr><td colspan="7" class="cd-msg">' + esc(T.vazio) + '</td></tr>'; return; }
        linhas.innerHTML = vis.map(function (c, i) {
            var vencido = c.prazo && c.situacao === 'ABERTO' && c.prazo < hoje;
            return '<tr tabindex="0" data-i="' + dados.indexOf(c) + '"><td class="cd-doc"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + esc(c.documento) + '</td>'
                + '<td class="cd-num">' + c.pagina + '</td>'
                + '<td><span class="cd-cat">' + esc(T[c.categoria] || c.categoria) + '</span> ' + esc(c.texto) + (c.respostas ? ' <span class="cd-resp"><i class="bi bi-chat"></i> ' + c.respostas + '</span>' : '') + '</td>'
                + '<td>' + esc(c.autor) + '</td><td>' + esc(c.responsavel) + '</td>'
                + '<td class="' + (vencido ? 'cd-vencido' : '') + '">' + esc(data(c.prazo)) + '</td>'
                + '<td><span class="cd-sit cd-sit-' + esc(c.situacao.toLowerCase()) + '">' + esc(T[c.situacao] || c.situacao) + '</span></td></tr>';
        }).join('');
    }
    function carregar() {
        linhas.innerHTML = '<tr><td colspan="7" class="cd-msg">' + esc(T.carregando) + '</td></tr>';
        fetch(CD.api + '?action=painel&filtro=' + encodeURIComponent(filtro), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (r) { if (!r.ok) throw new Error(r.message || T.erro); dados = r.comentarios || []; pintar(); })
            .catch(function (e) { linhas.innerHTML = '<tr><td colspan="7" class="cd-msg">' + esc(e.message || T.erro) + '</td></tr>'; });
    }
    function abrir(c) {
        var host = window.top || window, url = new URL(c.url, window.location.href).toString();
        var area = null; try { area = window.frameElement ? window.frameElement.getBoundingClientRect() : null; } catch (e) { /* */ }
        if (host.GreenPortalPopups && typeof host.GreenPortalPopups.transacao90 === 'function') { host.GreenPortalPopups.transacao90({ titulo: c.documento, url: url, area: area }); return; }
        window.location.href = url;
    }
    linhas.addEventListener('click', function (e) { var tr = e.target.closest('tr[data-i]'); if (tr) abrir(dados[Number(tr.getAttribute('data-i'))]); });
    linhas.addEventListener('keydown', function (e) { if (e.key === 'Enter') { var tr = e.target.closest('tr[data-i]'); if (tr) abrir(dados[Number(tr.getAttribute('data-i'))]); } });
    document.querySelectorAll('[data-cd-filtro]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-cd-filtro]').forEach(function (x) { x.classList.toggle('active', x === b); });
            filtro = b.getAttribute('data-cd-filtro'); carregar();
        });
    });
    busca.addEventListener('input', pintar);
    // ao voltar do visualizador (janela fechada), atualiza
    window.addEventListener('focus', function () { clearTimeout(carregar.t); carregar.t = setTimeout(carregar, 300); });
    carregar();
})();
