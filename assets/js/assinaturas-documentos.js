/* Assinaturas de documentos (principal/assinaturas_documentos.php) — migração 444. Lista vinda de api/visualizador_assinatura.php
   action=painel; CSV do que está na tela; clicar numa linha abre o documento no visualizador (janela de 90% do portal). */
(function () {
    'use strict';
    var AD = window.AD || {}, T = AD.textos || {};
    var $ = function (s) { return document.querySelector(s); };
    var linhas = $('[data-ad-linhas]'), busca = $('[data-ad-busca]'), total = $('[data-ad-total]');
    var filtro = 'A_ASSINAR', dados = [], visiveis = [];
    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    // Contexto do documento (06/12/2026): o cadastro da empresa em que ele está; lei: os requisitos legais da empresa
    function ctxTexto(c) { var x = c && c.contexto; return x ? [x.rotulo, x.texto, x.detalhe].filter(Boolean).join(' — ') : ''; }
    function ctxHtml(c) {
        var x = c && c.contexto; if (!x) return '';
        return '<div class="cd-ctx' + (x.alerta ? ' cd-ctx-alerta' : '') + '"><span class="cd-ctx-rot">' + (x.alerta ? '<i class="bi bi-exclamation-triangle" aria-hidden="true"></i> ' : '') + esc(x.rotulo) + ':</span> ' + esc(x.texto)
            + (x.detalhe ? '<br><small>' + esc(x.detalhe) + '</small>' : '') + '</div>';
    }
    function data(s, hora) {
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(s || ''));
        if (!m) return '';
        var d = AD.idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1];
        return hora && m[4] ? d + ' ' + m[4] + ':' + m[5] : d;
    }
    function dobrar(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function atrasado(e) { return (e.situacao === 'EM_ANDAMENTO' || e.situacao === 'PREPARANDO') && e.prazo && e.prazo < hoje(); }
    function pintar() {
        var q = dobrar(busca.value.trim());
        visiveis = dados.filter(function (e) { return !q || dobrar([e.codigo, e.titulo, e.documento, ctxTexto(e), e.nome_criado_por].join(' ')).indexOf(q) >= 0; });
        total.textContent = String(T.total || '').replace('{n}', visiveis.length);
        if (!visiveis.length) { linhas.innerHTML = '<tr><td colspan="9" class="cd-msg">' + esc(T.vazio) + '</td></tr>'; return; }
        linhas.innerHTML = visiveis.map(function (e, i) {
            var at = atrasado(e), pct = e.total ? Math.round(e.assinados * 100 / e.total) : 0;
            return '<tr tabindex="0" data-i="' + i + '"><td class="ad-cod">' + esc(e.codigo) + '</td><td class="cd-doc"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + esc(e.titulo || e.documento) + ctxHtml(e) + '</td>'
                + '<td><span class="cd-sit cd-sit-' + esc(at ? 'atrasado' : e.situacao.toLowerCase()) + '">' + esc(at ? T.atrasado : (T[e.situacao] || e.situacao)) + '</span></td>'
                + '<td><span class="ld-barra"><span style="width:' + pct + '%"></span></span>' + e.assinados + '/' + e.total + '</td>'
                + '<td>' + esc(e.meu_papel ? (T[e.meu_papel] || e.meu_papel) : '') + '</td>'
                + '<td>' + esc(e.nome_criado_por) + '</td><td>' + esc(data(e.criado_em)) + '</td>'
                + '<td class="' + (at ? 'cd-vencido' : '') + '">' + esc(data(e.prazo)) + '</td><td>' + esc(data(e.concluido_em, true)) + '</td></tr>';
        }).join('');
    }
    function carregar() {
        linhas.innerHTML = '<tr><td colspan="9" class="cd-msg">' + esc(T.carregando) + '</td></tr>';
        fetch(AD.api + '?action=painel&filtro=' + encodeURIComponent(filtro), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (r.disponivel === false) throw new Error(T.sem_migracao);
                if (!r.ok) throw new Error(r.message || T.erro);
                dados = r.envelopes || []; pintar();
            })
            .catch(function (e) { linhas.innerHTML = '<tr><td colspan="9" class="cd-msg">' + esc(e.message || T.erro) + '</td></tr>'; });
    }
    function abrir(e) {
        var host = window.top || window, url = new URL(e.url, window.location.href).toString();
        var area = null; try { var wq = window; while (wq.parent && wq.parent !== wq.top && wq.parent !== wq) wq = wq.parent; area = wq.frameElement ? wq.frameElement.getBoundingClientRect() : null; } catch (x) { /* */ }  /* dentro da aba da Pesquisa: o quadro do portal */
        if (host.GreenPortalPopups && typeof host.GreenPortalPopups.transacao90 === 'function') { host.GreenPortalPopups.transacao90({ titulo: e.titulo || e.documento, url: url, area: area }); return; }
        window.location.href = url;
    }
    function exportar() {
        var cab = [T.codigo, T.documento, T.contexto || 'Contexto', T.situacao, T.assinaturas, T.meu_papel, T.pedido_por, T.pedido_em, T.prazo, T.concluido_em, 'SHA-256'];
        var corpo = visiveis.map(function (e) {
            return [e.codigo, e.titulo || e.documento, ctxTexto(e), atrasado(e) ? T.atrasado : (T[e.situacao] || e.situacao), e.assinados + '/' + e.total, e.meu_papel ? (T[e.meu_papel] || e.meu_papel) : '',
                e.nome_criado_por, data(e.criado_em, true), data(e.prazo), data(e.concluido_em, true), e.final_sha256 || ''];
        });
        var csv = '﻿' + [cab].concat(corpo).map(function (l) { return l.map(function (v) { v = String(v == null ? '' : v); return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(';'); }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'assinaturas_' + filtro.toLowerCase() + '_' + hoje() + '.csv';
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    }
    linhas.addEventListener('click', function (e) { var tr = e.target.closest('tr[data-i]'); if (tr) abrir(visiveis[Number(tr.getAttribute('data-i'))]); });
    linhas.addEventListener('keydown', function (e) { if (e.key === 'Enter') { var tr = e.target.closest('tr[data-i]'); if (tr) abrir(visiveis[Number(tr.getAttribute('data-i'))]); } });
    document.querySelectorAll('[data-ad-filtro]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-ad-filtro]').forEach(function (x) { x.classList.toggle('active', x === b); });
            filtro = b.getAttribute('data-ad-filtro'); carregar();
        });
    });
    busca.addEventListener('input', pintar);
    $('[data-ad-csv]').addEventListener('click', exportar);
    window.addEventListener('focus', function () { clearTimeout(carregar.t); carregar.t = setTimeout(carregar, 300); });
    carregar();
})();
