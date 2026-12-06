/* Assinaturas de documentos (principal/assinaturas_documentos.php) — migração 444. Lista vinda de api/visualizador_assinatura.php
   action=painel; CSV das linhas filtradas no grid; Abrir (barra) ou duplo clique abre o documento no visualizador (janela de 90%).
   v4 (06/12/2026): grid padrão do portal (documentos-painel.js + grid-local.js). */
(function ($) {
    'use strict';
    var AD = window.AD || {}, T = AD.textos || {}, P = window.GPDocPainel, sec = document.querySelector('.ad-grid');
    var filtro = 'A_ASSINAR', dados = [];
    function atrasado(e) { return (e.situacao === 'EM_ANDAMENTO' || e.situacao === 'PREPARANDO') && e.prazo && e.prazo < P.hoje(); }
    function sit(e) { return atrasado(e) ? T.atrasado : (T[e.situacao] || e.situacao); }
    function pintar() {
        P.pintar(sec, dados.map(function (e, i) {
            var at = atrasado(e), pct = e.total ? Math.round(e.assinados * 100 / e.total) : 0;
            return P.linha(i, P.td('CODIGO', '<span class="ad-cod">' + P.esc(e.codigo) + '</span>')
                + P.td('DOCUMENTO', '<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + P.esc(e.titulo || e.documento) + P.ctxHtml(e), e.titulo || e.documento, e.titulo || e.documento)
                + P.td('SITUACAO', '<span class="cd-sit cd-sit-' + P.esc(at ? 'atrasado' : String(e.situacao || '').toLowerCase()) + '">' + P.esc(sit(e)) + '</span>')
                + P.td('ASSINATURAS', '<span class="ld-barra"><span style="width:' + pct + '%"></span></span>' + e.assinados + '/' + e.total, ('000' + pct).slice(-3))
                + P.td('PAPEL', P.esc(e.meu_papel ? (T[e.meu_papel] || e.meu_papel) : ''))
                + P.td('PEDIDO_POR', P.esc(e.nome_criado_por))
                + P.td('PEDIDO_EM', P.esc(P.data(AD.idioma, e.criado_em)), e.criado_em)
                + P.td('PRAZO', '<span class="' + (at ? 'cd-vencido' : '') + '">' + P.esc(P.data(AD.idioma, e.prazo)) + '</span>', e.prazo || '9999-12-31')
                + P.td('CONCLUIDO_EM', P.esc(P.data(AD.idioma, e.concluido_em, true)), e.concluido_em));
        }).join(''), T.vazio);
    }
    function carregar() {
        P.pintar(sec, '', T.carregando);
        fetch(AD.api + '?action=painel&filtro=' + encodeURIComponent(filtro), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (r.disponivel === false) throw new Error(T.sem_migracao);
                if (!r.ok) throw new Error(r.message || T.erro);
                dados = r.envelopes || []; pintar();
            })
            .catch(function (e) { dados = []; P.pintar(sec, '', e.message || T.erro); });
    }
    function exportar() {
        var cab = [T.codigo, T.documento, T.contexto || 'Contexto', T.situacao, T.assinaturas, T.meu_papel, T.pedido_por, T.pedido_em, T.prazo, T.concluido_em, 'SHA-256'];
        var corpo = P.filtradas(sec).map(function (i) {
            var e = dados[i];
            return [e.codigo, e.titulo || e.documento, P.ctxTexto(e), sit(e), e.assinados + '/' + e.total, e.meu_papel ? (T[e.meu_papel] || e.meu_papel) : '',
                e.nome_criado_por, P.data(AD.idioma, e.criado_em, true), P.data(AD.idioma, e.prazo), P.data(AD.idioma, e.concluido_em, true), e.final_sha256 || ''];
        });
        P.csv('assinaturas_' + filtro.toLowerCase() + '_' + P.hoje() + '.csv', cab, corpo);
    }
    document.addEventListener('click', function (ev) { var b = ev.target.closest('[data-linha-acao="abrir"]'); if (!b) return; var e = dados[Number(b.getAttribute('data-i'))]; if (e) P.abrir(e.url, e.titulo || e.documento); });
    document.addEventListener('click', function (ev) { if (ev.target.closest('[data-ad-csv]')) exportar(); });
    P.filtros('data-ad-filtro', function (v) { filtro = v; carregar(); });
    sec.addEventListener('grid-local-recarregar', function (ev) { ev.preventDefault(); carregar(); });
    window.addEventListener('focus', function () { clearTimeout(carregar.t); carregar.t = setTimeout(carregar, 300); });
    $(carregar);
}(jQuery));
