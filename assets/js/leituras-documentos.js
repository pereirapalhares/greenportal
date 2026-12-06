/* Confirmações de leitura (principal/leituras_documentos.php) — migração 443, requisito VIS-12. Lista vinda de
   api/visualizador_leitura.php action=painel; "Agrupar por documento" (Pedidas por mim / Todas) mostra o segundo grid, com quantos
   leram e quantos faltam; CSV exporta as linhas filtradas do grid que está na tela; Abrir (barra) ou duplo clique abre o documento
   no visualizador (janela de 90% do portal).
   v4 (06/12/2026): grid padrão do portal (documentos-painel.js + grid-local.js). */
(function ($) {
    'use strict';
    var LD = window.LD || {}, T = LD.textos || {}, P = window.GPDocPainel;
    var secP = document.querySelector('.ld-grid'), secG = document.querySelector('.ld-grid-doc');
    var filtro = 'A_LER', dados = [], grupos = [], agrupar = false;
    function atrasado(c) { return c.situacao === 'PENDENTE' && c.prazo && c.prazo < P.hoje(); }
    function podeAgrupar() { return filtro === 'PEDIDAS' || filtro === 'TODAS'; }
    function agrupado() { return agrupar && podeAgrupar(); }
    function montarGrupos() {
        var g = {}, ordem = [];
        dados.forEach(function (c) {
            var k = c.tipo + '|' + c.valor + '|' + c.arquivo;
            if (!g[k]) { g[k] = { documento: c.documento, contexto: c.contexto, url: c.url, pedidos: 0, leram: 0, faltam: 0, atrasados: 0 }; ordem.push(k); }
            g[k].pedidos++;
            if (c.situacao === 'LIDO') g[k].leram++; else { g[k].faltam++; if (atrasado(c)) g[k].atrasados++; }
        });
        grupos = ordem.map(function (k) { return g[k]; });
    }
    function n6(v) { return ('000000' + (v || 0)).slice(-6); }
    function pintar() {
        document.querySelectorAll('[data-ld-agrupar-caixa]').forEach(function (x) { x.hidden = !podeAgrupar(); });
        document.querySelectorAll('[data-ld-agrupar]').forEach(function (x) { x.checked = agrupar; });
        secP.hidden = agrupado(); secG.hidden = !agrupado();
        P.pintar(secP, dados.map(function (c, i) {
            var at = atrasado(c);
            return P.linha(i, P.td('DOCUMENTO', '<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + P.esc(c.documento) + P.ctxHtml(c), c.documento, c.documento)
                + P.td('PESSOA', P.esc(c.nome))
                + P.td('SITUACAO', '<span class="cd-sit cd-sit-' + P.esc(at ? 'atrasado' : String(c.situacao || '').toLowerCase()) + '">' + P.esc(at ? T.atrasado : (T[c.situacao] || c.situacao)) + '</span>')
                + P.td('PEDIDO_POR', P.esc(c.nome_pedido_por))
                + P.td('PEDIDO_EM', P.esc(P.data(LD.idioma, c.pedido_em)), c.pedido_em)
                + P.td('PRAZO', '<span class="' + (at ? 'cd-vencido' : '') + '">' + P.esc(P.data(LD.idioma, c.prazo)) + '</span>', c.prazo || '9999-12-31')
                + P.td('LIDO_EM', P.esc(P.data(LD.idioma, c.lido_em, true)), c.lido_em));
        }).join(''), T.vazio);
        montarGrupos();
        P.pintar(secG, grupos.map(function (g, i) {
            var pct = g.pedidos ? Math.round(g.leram * 100 / g.pedidos) : 0;
            return P.linha(i, P.td('DOCUMENTO', '<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + P.esc(g.documento) + P.ctxHtml(g), g.documento, g.documento)
                + P.td('PEDIDOS', String(g.pedidos), n6(g.pedidos)) + P.td('LERAM', String(g.leram), n6(g.leram)) + P.td('FALTAM', String(g.faltam), n6(g.faltam))
                + P.td('ATRASADOS', '<span class="' + (g.atrasados ? 'cd-vencido' : '') + '">' + g.atrasados + '</span>', n6(g.atrasados))
                + P.td('PROGRESSO', '<span class="ld-barra"><span style="width:' + pct + '%"></span></span>' + pct + '%', n6(pct)));
        }).join(''), T.vazio);
    }
    function carregar() {
        P.pintar(secP, '', T.carregando); P.pintar(secG, '', T.carregando);
        fetch(LD.api + '?action=painel&filtro=' + encodeURIComponent(filtro), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (r.disponivel === false) throw new Error(T.sem_migracao);
                if (!r.ok) throw new Error(r.message || T.erro);
                dados = r.leituras || []; pintar();
            })
            .catch(function (e) { dados = []; grupos = []; P.pintar(secP, '', e.message || T.erro); P.pintar(secG, '', e.message || T.erro); });
    }
    function exportar() {
        var cab, corpo;
        if (agrupado()) {
            cab = [T.documento, T.contexto || 'Contexto', T.pedidos, T.leram, T.faltam, T.atrasados];
            corpo = P.filtradas(secG).map(function (i) { var g = grupos[i]; return [g.documento, P.ctxTexto(g), g.pedidos, g.leram, g.faltam, g.atrasados]; });
        } else {
            cab = [T.documento, T.contexto || 'Contexto', T.pessoa, T.situacao, T.pedido_por, T.pedido_em, T.prazo, T.lido_em, T.paginas, 'SHA-1'];
            corpo = P.filtradas(secP).map(function (i) {
                var c = dados[i];
                return [c.documento, P.ctxTexto(c), c.nome, atrasado(c) ? T.atrasado : (T[c.situacao] || c.situacao), c.nome_pedido_por, P.data(LD.idioma, c.pedido_em, true), P.data(LD.idioma, c.prazo), P.data(LD.idioma, c.lido_em, true),
                    c.paginas_vistas != null && c.total_paginas ? c.paginas_vistas + '/' + c.total_paginas : '', c.hash || ''];
            });
        }
        P.csv('confirmacoes_leitura_' + filtro.toLowerCase() + '_' + P.hoje() + '.csv', cab, corpo);
    }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-linha-acao="abrir"]'); if (!b) return;
        var lista = b.closest('.ld-grid-doc') ? grupos : dados, item = lista[Number(b.getAttribute('data-i'))];
        if (item) P.abrir(item.url, item.documento);
    });
    document.addEventListener('click', function (ev) { if (ev.target.closest('[data-ld-csv]')) exportar(); });
    document.addEventListener('change', function (ev) { if (ev.target.matches('[data-ld-agrupar]')) { agrupar = ev.target.checked; pintar(); } });
    P.filtros('data-ld-filtro', function (v) { filtro = v; carregar(); });
    [secP, secG].forEach(function (s) { s.addEventListener('grid-local-recarregar', function (ev) { ev.preventDefault(); carregar(); }); });
    window.addEventListener('focus', function () { clearTimeout(carregar.t); carregar.t = setTimeout(carregar, 300); });
    $(carregar);
}(jQuery));
