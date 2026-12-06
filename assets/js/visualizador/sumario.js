/* Visualizador único — sumário e links do PDF (requisito VIS-11, migração 443, entrega 7).
   - Sumário: os marcadores (outline) do próprio PDF, em árvore, num painel à direita. O botão só aparece quando o PDF tem
     marcadores. Clicar leva à página (e à altura) do marcador; marcador com endereço externo abre numa aba nova.
   - Links da página: os links do PDF (anotações do tipo Link) viram áreas clicáveis sobre a folha. Link interno vai para a
     página de destino; link externo (http/https/mailto) abre numa aba nova, sem dar acesso a esta janela (noopener).
     A camada fica por baixo das marcações e é ignorada enquanto uma ferramenta de marcação está em uso.
   Usa a ponte window.VZApi (assets/js/visualizador/visualizador.js). */
(function () {
    'use strict';
    var VZ = window.VZ || {}, T = VZ.textos || {}, A = window.VZApi;
    if (!A) return;
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var botao = $('[data-vz="sumario"]'), painel = $('[data-vz-sumario]'), arvore = $('[data-vz-sumario-lista]');
    var iniciado = false, doc = null, linksPorPagina = {};

    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function externoSeguro(url) { return /^(https?:|mailto:)/i.test(String(url || '')); }
    function abrirExterno(url) { if (!externoSeguro(url)) return; var w = window.open(url, '_blank', 'noopener,noreferrer'); if (w) w.opener = null; }

    /* Destino do PDF (nome ou matriz) → { pagina, frac } (frac = altura dentro da página, 0 = topo; null se não houver) */
    function resolver(dest) {
        var p = typeof dest === 'string' ? doc.getDestination(dest) : Promise.resolve(dest);
        return p.then(function (d) {
            if (!d || !d.length) return null;
            var ref = d[0];
            var idx = typeof ref === 'number' ? Promise.resolve(ref) : doc.getPageIndex(ref);
            return idx.then(function (i) {
                var pagina = i + 1, topo = null;
                if (d[1] && d[1].name === 'XYZ' && typeof d[3] === 'number') topo = d[3];
                else if (d[1] && (d[1].name === 'FitH' || d[1].name === 'FitBH') && typeof d[2] === 'number') topo = d[2];
                if (topo === null) return { pagina: pagina, frac: null };
                return doc.getPage(pagina).then(function (pg) {
                    var v = pg.view, alt = v[3] - v[1];
                    return { pagina: pagina, frac: alt > 0 && !pg.rotate ? Math.max(0, Math.min(1, (v[3] - topo) / alt)) : null };
                });
            });
        }).catch(function () { return null; });
    }
    function irDestino(dest) {
        resolver(dest).then(function (r) {
            if (!r) return;
            A.irPara(r.pagina);
            var f = A.folha(r.pagina);
            if (f && r.frac !== null && A.giro() === 0) A.area.scrollTop = Math.max(0, f.offsetTop + r.frac * f.offsetHeight - 12);
        });
    }

    // ------------------------------------------------------------------ sumário
    function montar(itens, nivel) {
        var ul = document.createElement('ul');
        ul.className = 'vz-sum-nivel';
        itens.forEach(function (it) {
            var li = document.createElement('li'), filhos = it.items && it.items.length;
            var linha = document.createElement('div');
            linha.className = 'vz-sum-linha';
            linha.style.paddingLeft = (4 + nivel * 12) + 'px';
            var seta = document.createElement('button');
            seta.type = 'button'; seta.className = 'vz-sum-seta';
            if (filhos) { seta.innerHTML = '<i class="bi bi-chevron-right" aria-hidden="true"></i>'; seta.setAttribute('aria-expanded', nivel < 1 ? 'true' : 'false'); seta.setAttribute('aria-label', it.title || ''); }
            else { seta.disabled = true; seta.tabIndex = -1; }
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'vz-sum-item';
            b.innerHTML = esc(it.title || '—') + (it.url ? ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' : '');
            if (it.bold) b.style.fontWeight = '600';
            if (it.italic) b.style.fontStyle = 'italic';
            b.addEventListener('click', function () {
                arvore.querySelectorAll('.vz-sum-item.vz-ativa').forEach(function (x) { x.classList.remove('vz-ativa'); });
                b.classList.add('vz-ativa');
                if (it.url) abrirExterno(it.url); else if (it.dest) irDestino(it.dest);
            });
            linha.appendChild(seta); linha.appendChild(b); li.appendChild(linha);
            if (filhos) {
                var sub = montar(it.items, nivel + 1);
                sub.hidden = nivel >= 1;
                if (nivel < 1) seta.classList.add('vz-aberta');
                seta.addEventListener('click', function () { sub.hidden = !sub.hidden; seta.classList.toggle('vz-aberta', !sub.hidden); seta.setAttribute('aria-expanded', String(!sub.hidden)); });
                li.appendChild(sub);
            }
            ul.appendChild(li);
        });
        return ul;
    }
    function contar(itens) { return (itens || []).reduce(function (n, it) { return n + 1 + contar(it.items); }, 0); }
    function iniciar() {
        if (iniciado || !A.doc()) return;
        iniciado = true; doc = A.doc();
        doc.getOutline().then(function (itens) {
            if (!itens || !itens.length || !botao) return;
            arvore.innerHTML = '';
            arvore.appendChild(montar(itens, 0));
            $('[data-vz-sumario-info]').textContent = String(T.sum_total || '{n}').replace('{n}', contar(itens));
            botao.hidden = false;
        }).catch(function () { /* PDF sem sumário legível */ });
    }
    if (botao) botao.addEventListener('click', function () {
        if (!painel.hidden) { A.esconderPainel(painel); botao.setAttribute('aria-pressed', 'false'); return; }
        A.mostrarPainel(painel); botao.setAttribute('aria-pressed', 'true');
    });
    if (botao && painel) new MutationObserver(function () { botao.setAttribute('aria-pressed', String(!painel.hidden)); }).observe(painel, { attributes: true, attributeFilter: ['hidden'] });
    var fechar = $('[data-vz="fechar-sumario"]');
    if (fechar) fechar.addEventListener('click', function () { A.esconderPainel(painel); if (botao) botao.setAttribute('aria-pressed', 'false'); });

    // ------------------------------------------------------------------ links das páginas
    function linksDa(p) {
        if (!linksPorPagina[p]) linksPorPagina[p] = doc.getPage(p).then(function (pg) {
            return pg.getAnnotations({ intent: 'display' }).then(function (an) {
                return { pg: pg, links: (an || []).filter(function (a) { return a.subtype === 'Link' && a.rect && (a.dest || a.url || a.unsafeUrl); }) };
            });
        }).catch(function () { delete linksPorPagina[p]; return { pg: null, links: [] }; });
        return linksPorPagina[p];
    }
    function pintarLinks(p) {
        if (!doc) return;
        linksDa(p).then(function (r) {
            var f = A.folha(p);
            if (!f || !r.pg || !A.desenhada(p)) return;
            var velha = f.querySelector('.vz-links'); if (velha) velha.remove();
            if (!r.links.length) return;
            var vp = r.pg.getViewport({ scale: 1, rotation: (r.pg.rotate + A.giro()) % 360 });
            var camada = document.createElement('div');
            camada.className = 'vz-links';
            r.links.forEach(function (a) {
                var q = vp.convertToViewportRectangle(a.rect), x = Math.min(q[0], q[2]), y = Math.min(q[1], q[3]), w = Math.abs(q[2] - q[0]), h = Math.abs(q[3] - q[1]);
                if (w < 1 || h < 1) return;
                var url = a.url || a.unsafeUrl || '';
                if (!a.dest && !externoSeguro(url)) return;
                var el = document.createElement('a');
                el.className = 'vz-link-pdf';
                el.style.left = (x / vp.width * 100) + '%'; el.style.top = (y / vp.height * 100) + '%';
                el.style.width = (w / vp.width * 100) + '%'; el.style.height = (h / vp.height * 100) + '%';
                if (a.dest) {
                    el.href = '#'; el.title = T.sum_link_interno || '';
                    el.addEventListener('click', function (e) { e.preventDefault(); irDestino(a.dest); });
                } else {
                    el.href = url; el.target = '_blank'; el.rel = 'noopener noreferrer'; el.title = url;
                }
                camada.appendChild(el);
            });
            f.appendChild(camada);
        });
    }
    document.addEventListener('vz:pagina', function (e) {
        iniciar();
        pintarLinks(e.detail.p);
    });
    document.addEventListener('vz:layout', function () { /* o giro muda as posições: as folhas são redesenhadas e voltam por vz:pagina */ });
})();
