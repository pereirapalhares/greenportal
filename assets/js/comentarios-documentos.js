/* Comentários dos documentos (principal/comentarios_documentos.php) — migração 439. Lista vinda de api/visualizador_comentarios.php
   action=painel; Abrir (barra) ou duplo clique abre o documento no visualizador (janela de 90% do portal), na página e no comentário.
   v4 (06/12/2026): grid padrão do portal (documentos-painel.js + grid-local.js). */
(function ($) {
    'use strict';
    var CD = window.CD || {}, T = CD.textos || {}, P = window.GPDocPainel, sec = document.querySelector('.cd-grid');
    var filtro = 'PARA_MIM', dados = [];
    function pintar() {
        var hoje = P.hoje();
        P.pintar(sec, dados.map(function (c, i) {
            var vencido = c.prazo && c.situacao === 'ABERTO' && c.prazo < hoje, cat = T[c.categoria] || c.categoria;
            return P.linha(i, P.td('DOCUMENTO', '<i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ' + P.esc(c.documento) + P.ctxHtml(c), c.documento, c.documento)
                + P.td('PAGINA', String(c.pagina || ''), ('000000' + (c.pagina || 0)).slice(-6))
                + P.td('CATEGORIA', '<span class="cd-cat">' + P.esc(cat) + '</span>')
                + P.td('COMENTARIO', P.esc(c.texto) + (c.respostas ? ' <span class="cd-resp"><i class="bi bi-chat"></i> ' + c.respostas + '</span>' : ''), null, c.texto)
                + P.td('AUTOR', P.esc(c.autor)) + P.td('RESPONSAVEL', P.esc(c.responsavel))
                + P.td('PRAZO', '<span class="' + (vencido ? 'cd-vencido' : '') + '">' + P.esc(P.data(CD.idioma, c.prazo)) + '</span>', c.prazo || '9999-12-31')
                + P.td('SITUACAO', '<span class="cd-sit cd-sit-' + P.esc(String(c.situacao || '').toLowerCase()) + '">' + P.esc(T[c.situacao] || c.situacao) + '</span>'));
        }).join(''), T.vazio);
    }
    function carregar() {
        P.pintar(sec, '', T.carregando);
        fetch(CD.api + '?action=painel&filtro=' + encodeURIComponent(filtro), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (r) { if (!r.ok) throw new Error(r.message || T.erro); dados = r.comentarios || []; pintar(); })
            .catch(function (e) { dados = []; P.pintar(sec, '', e.message || T.erro); });
    }
    document.addEventListener('click', function (ev) { var b = ev.target.closest('[data-linha-acao="abrir"]'); if (!b) return; var c = dados[Number(b.getAttribute('data-i'))]; if (c) P.abrir(c.url, c.documento); });
    P.filtros('data-cd-filtro', function (v) { filtro = v; carregar(); });
    // Recarregar da barra: busca de novo só a lista (sem recarregar a página)
    sec.addEventListener('grid-local-recarregar', function (ev) { ev.preventDefault(); carregar(); });
    // ao voltar do visualizador (janela fechada), atualiza
    window.addEventListener('focus', function () { clearTimeout(carregar.t); carregar.t = setTimeout(carregar, 300); });
    $(carregar);
}(jQuery));
