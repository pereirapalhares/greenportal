/*
 * 06/12/2026: apoio comum das listas Comentários, Confirmações de leitura e Assinaturas de documentos (abas da Pesquisa), que
 * passaram para o grid padrão do portal (grid-local.js v10). Cada tela busca a lista na sua API e monta as linhas com
 * GPDocPainel.linha(); o grid faz busca, filtros e ordenação por coluna, paginação e Colunas. Abrir (barra / duplo clique) abre o
 * documento no visualizador, na janela de 90% do portal. CSV exporta as linhas filtradas no grid.
 */
(function () {
    'use strict';
    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function ctxTexto(c) { var x = c && c.contexto; return x ? [x.rotulo, x.texto, x.detalhe].filter(Boolean).join(' — ') : ''; }
    function ctxHtml(c) {
        var x = c && c.contexto; if (!x) return '';
        return '<div class="cd-ctx' + (x.alerta ? ' cd-ctx-alerta' : '') + '"><span class="cd-ctx-rot">' + (x.alerta ? '<i class="bi bi-exclamation-triangle" aria-hidden="true"></i> ' : '') + esc(x.rotulo) + ':</span> ' + esc(x.texto)
            + (x.detalhe ? '<br><small>' + esc(x.detalhe) + '</small>' : '') + '</div>';
    }
    function data(idioma, s, hora) {
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(s || ''));
        if (!m) return '';
        var d = idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1];
        return hora && m[4] ? d + ' ' + m[4] + ':' + m[5] : d;
    }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    /** Célula: html (já escapado), sort (chave de ordenação) e title (dica). */
    function td(col, html, sort, title) {
        return '<td data-column="' + col + '"' + (sort != null && sort !== '' ? ' data-sort-value="' + esc(sort) + '"' : '') + (title ? ' title="' + esc(title) + '"' : '') + '>' + html + '</td>';
    }
    /** Linha do grid: i = índice na lista da tela; celulas = td(...) concatenados. O botão escondido "abrir" é o que a barra aciona. */
    function linha(i, celulas) {
        return '<tr data-row data-i="' + i + '">' + celulas.replace('</td>', '<span class="d-none" data-linha-acoes><button type="button" data-linha-acao="abrir" data-i="' + i + '"></button></span></td>') + '</tr>';
    }
    function abrir(url, titulo) {
        if (!url) return;
        var host = window.top || window, u = new URL(url, window.location.href).toString();
        var area = null; try { var wq = window; while (wq.parent && wq.parent !== wq.top && wq.parent !== wq) wq = wq.parent; area = wq.frameElement ? wq.frameElement.getBoundingClientRect() : null; } catch (e) { /* */ }  /* dentro da aba da Pesquisa: o quadro do portal */
        if (host.GreenPortalPopups && typeof host.GreenPortalPopups.transacao90 === 'function') { host.GreenPortalPopups.transacao90({ titulo: titulo, url: u, area: area }); return; }
        window.location.href = u;
    }
    /** Troca as linhas do grid (section) e o texto de lista vazia (carregando, erro ou vazio). */
    function pintar(sec, html, vazio) {
        var span = sec.querySelector('[data-vazio-texto]'); if (span && vazio != null) span.setAttribute('data-sem-filtro', vazio);
        if (typeof sec.gridLocalLinhas === 'function') sec.gridLocalLinhas(html || '');
    }
    /** Índices (data-i) das linhas filtradas no grid, na ordem da tela. */
    function filtradas(sec) { return typeof sec.gridLocalFiltradas === 'function' ? sec.gridLocalFiltradas().map(function (tr) { return Number(tr.getAttribute('data-i')); }) : []; }
    function csv(nome, cab, corpo) {
        var txt = '﻿' + [cab].concat(corpo).map(function (l) { return l.map(function (v) { v = String(v == null ? '' : v); return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(';'); }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([txt], { type: 'text/csv;charset=utf-8' }));
        a.download = nome;
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    }
    /** Botões de filtro da barra (data-<prefixo>-filtro): marca o ativo em todos os grids da tela e chama fn(valor). */
    function filtros(attr, fn) {
        document.addEventListener('click', function (ev) {
            var b = ev.target.closest('[' + attr + ']'); if (!b) return;
            var v = b.getAttribute(attr);
            document.querySelectorAll('[' + attr + ']').forEach(function (x) { x.classList.toggle('active', x.getAttribute(attr) === v); });
            fn(v);
        });
    }
    window.GPDocPainel = { esc: esc, ctxTexto: ctxTexto, ctxHtml: ctxHtml, data: data, hoje: hoje, td: td, linha: linha, abrir: abrir, pintar: pintar, filtradas: filtradas, csv: csv, filtros: filtros };
}());
