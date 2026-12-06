/* Confirmações de leitura (principal/leituras_documentos.php) — migração 443, requisito VIS-12. Lista vinda de
   api/visualizador_leitura.php action=painel; "Agrupar por documento" (Pedidas por mim / Todas) resume quantos leram e quantos
   faltam; CSV exporta o que está na tela; clicar numa linha abre o documento no visualizador (janela de 90% do portal). */
(function () {
    'use strict';
    var LD = window.LD || {}, T = LD.textos || {};
    var $ = function (s) { return document.querySelector(s); };
    var linhas = $('[data-ld-linhas]'), cab = $('[data-ld-cabecalho]'), busca = $('[data-ld-busca]'), total = $('[data-ld-total]'), agrupar = $('[data-ld-agrupar]');
    var filtro = 'A_LER', dados = [], visiveis = [];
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
        var d = LD.idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1];
        return hora && m[4] ? d + ' ' + m[4] + ':' + m[5] : d;
    }
    function dobrar(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function atrasado(c) { return c.situacao === 'PENDENTE' && c.prazo && c.prazo < hoje(); }
    function agrupado() { return agrupar.checked && (filtro === 'PEDIDAS' || filtro === 'TODAS'); }
    function grupos(lista) {
        var g = {}, ordem = [];
        lista.forEach(function (c) {
            var k = c.tipo + '|' + c.valor + '|' + c.arquivo;
            if (!g[k]) { g[k] = { documento: c.documento, contexto: c.contexto, url: c.url, tipo: c.tipo, valor: c.valor, arquivo: c.arquivo, pedidos: 0, leram: 0, faltam: 0, atrasados: 0 }; ordem.push(k); }
            g[k].pedidos++;
            if (c.situacao === 'LIDO') g[k].leram++; else { g[k].faltam++; if (atrasado(c)) g[k].atrasados++; }
        });
        return ordem.map(function (k) { return g[k]; });
    }
    function pintar() {
        var q = dobrar(busca.value.trim());
        var lista = dados.filter(function (c) { return !q || dobrar([c.documento, ctxTexto(c), c.nome, c.nome_pedido_por].join(' ')).indexOf(q) >= 0; });
        $('[data-ld-agrupar-caixa]').hidden = !(filtro === 'PEDIDAS' || filtro === 'TODAS');
        if (agrupado()) {
            visiveis = grupos(lista);
            cab.innerHTML = '<tr><th>' + esc(T.documento) + '</th><th class="cd-num">' + esc(T.pedidos) + '</th><th class="cd-num">' + esc(T.leram) + '</th><th class="cd-num">' + esc(T.faltam) + '</th><th class="cd-num">' + esc(T.atrasados) + '</th><th></th></tr>';
            total.textContent = String(T.total_doc || '').replace('{n}', visiveis.length);
            if (!visiveis.length) { linhas.innerHTML = '<tr><td colspan="6" class="cd-msg">' + esc(T.vazio) + '</td></tr>'; return; }
            linhas.innerHTML = visiveis.map(function (g, i) {
                var pct = g.pedidos ? Math.round(g.leram * 100 / g.pedidos) : 0;
                return '<tr tabindex="0" data-i="' + i + '"><td class="cd-doc"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + esc(g.documento) + ctxHtml(g) + '</td><td class="cd-num">' + g.pedidos + '</td><td class="cd-num">' + g.leram + '</td><td class="cd-num">' + g.faltam + '</td>'
                    + '<td class="cd-num' + (g.atrasados ? ' cd-vencido' : '') + '">' + g.atrasados + '</td><td><span class="ld-barra"><span style="width:' + pct + '%"></span></span>' + pct + '%</td></tr>';
            }).join('');
            return;
        }
        visiveis = lista;
        cab.innerHTML = '<tr><th>' + esc(T.documento) + '</th><th>' + esc(T.pessoa) + '</th><th>' + esc(T.situacao) + '</th><th>' + esc(T.pedido_por) + '</th><th>' + esc(T.pedido_em) + '</th><th>' + esc(T.prazo) + '</th><th>' + esc(T.lido_em) + '</th></tr>';
        total.textContent = String(T.total || '').replace('{n}', lista.length);
        if (!lista.length) { linhas.innerHTML = '<tr><td colspan="7" class="cd-msg">' + esc(T.vazio) + '</td></tr>'; return; }
        linhas.innerHTML = lista.map(function (c, i) {
            var at = atrasado(c);
            return '<tr tabindex="0" data-i="' + i + '"><td class="cd-doc"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + esc(c.documento) + ctxHtml(c) + '</td>'
                + '<td>' + esc(c.nome) + '</td>'
                + '<td><span class="cd-sit cd-sit-' + esc(at ? 'atrasado' : c.situacao.toLowerCase()) + '">' + esc(at ? T.atrasado : (T[c.situacao] || c.situacao)) + '</span></td>'
                + '<td>' + esc(c.nome_pedido_por) + '</td><td>' + esc(data(c.pedido_em)) + '</td>'
                + '<td class="' + (at ? 'cd-vencido' : '') + '">' + esc(data(c.prazo)) + '</td><td>' + esc(data(c.lido_em, true)) + '</td></tr>';
        }).join('');
    }
    function carregar() {
        linhas.innerHTML = '<tr><td class="cd-msg">' + esc(T.carregando) + '</td></tr>';
        fetch(LD.api + '?action=painel&filtro=' + encodeURIComponent(filtro), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (r.disponivel === false) throw new Error(T.sem_migracao);
                if (!r.ok) throw new Error(r.message || T.erro);
                dados = r.leituras || []; pintar();
            })
            .catch(function (e) { linhas.innerHTML = '<tr><td class="cd-msg">' + esc(e.message || T.erro) + '</td></tr>'; });
    }
    function abrir(item) {
        var host = window.top || window, url = new URL(item.url, window.location.href).toString();
        var area = null; try { var wq = window; while (wq.parent && wq.parent !== wq.top && wq.parent !== wq) wq = wq.parent; area = wq.frameElement ? wq.frameElement.getBoundingClientRect() : null; } catch (e) { /* */ }  /* dentro da aba da Pesquisa: o quadro do portal */
        if (host.GreenPortalPopups && typeof host.GreenPortalPopups.transacao90 === 'function') { host.GreenPortalPopups.transacao90({ titulo: item.documento, url: url, area: area }); return; }
        window.location.href = url;
    }
    function exportar() {
        var cab, corpo;
        if (agrupado()) {
            cab = [T.documento, T.contexto || 'Contexto', T.pedidos, T.leram, T.faltam, T.atrasados];
            corpo = visiveis.map(function (g) { return [g.documento, ctxTexto(g), g.pedidos, g.leram, g.faltam, g.atrasados]; });
        } else {
            cab = [T.documento, T.contexto || 'Contexto', T.pessoa, T.situacao, T.pedido_por, T.pedido_em, T.prazo, T.lido_em, T.paginas, 'SHA-1'];
            corpo = visiveis.map(function (c) {
                return [c.documento, ctxTexto(c), c.nome, atrasado(c) ? T.atrasado : (T[c.situacao] || c.situacao), c.nome_pedido_por, data(c.pedido_em, true), data(c.prazo), data(c.lido_em, true),
                    c.paginas_vistas != null && c.total_paginas ? c.paginas_vistas + '/' + c.total_paginas : '', c.hash || ''];
            });
        }
        var csv = '﻿' + [cab].concat(corpo).map(function (l) { return l.map(function (v) { v = String(v == null ? '' : v); return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(';'); }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'confirmacoes_leitura_' + filtro.toLowerCase() + '_' + hoje() + '.csv';
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    }
    linhas.addEventListener('click', function (e) { var tr = e.target.closest('tr[data-i]'); if (tr) abrir(visiveis[Number(tr.getAttribute('data-i'))]); });
    linhas.addEventListener('keydown', function (e) { if (e.key === 'Enter') { var tr = e.target.closest('tr[data-i]'); if (tr) abrir(visiveis[Number(tr.getAttribute('data-i'))]); } });
    document.querySelectorAll('[data-ld-filtro]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-ld-filtro]').forEach(function (x) { x.classList.toggle('active', x === b); });
            filtro = b.getAttribute('data-ld-filtro'); carregar();
        });
    });
    busca.addEventListener('input', pintar);
    agrupar.addEventListener('change', pintar);
    $('[data-ld-csv]').addEventListener('click', exportar);
    window.addEventListener('focus', function () { clearTimeout(carregar.t); carregar.t = setTimeout(carregar, 300); });
    carregar();
})();
