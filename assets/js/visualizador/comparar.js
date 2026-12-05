/* GreenPortal – Visualizador: comparar revisões (entrega 6, 05/12/2026).
   "Comparar" abre, sobre o visualizador, o documento aberto (A) e outro arquivo do mesmo registro (B — normalmente a
   revisão anterior):
   - Lado a lado: cada linha mostra a página de A e a página correspondente de B (as páginas são alinhadas pelo texto, pelo
     servidor; página incluída ou retirada fica com o outro lado vazio). Uma rolagem só: os dois andam juntos.
   - Sobrepor: as duas páginas na mesma folha — o que é igual fica cinza, o que só existe em A fica azul e o que só existe em
     B fica vermelho (bom para desenhos e documentos escaneados).
   - Diferenças: a lista do servidor (api/gestao_arquivos.php action=comparar), página a página, com o texto retirado,
     incluído e alterado; clicar leva à linha.
   Só as linhas perto da área visível são desenhadas (o resto sai da memória), como no visualizador. */
(function () {
    'use strict';
    var V = window.VZ || {}, A = window.VZApi, T = V.textos || {}, U = V.urls || {};
    var botao = document.querySelector('[data-vz="comparar"]');
    if (!A || !botao || !U.lista || !U.comparar) return;
    var lib = window.pdfjsLib, CSS_POR_PT = 96 / 72, PIXELS_MAX = 8e6;
    var COMPARAVEIS = (V.comparaveis || []).map(function (x) { return String(x).toLowerCase(); });

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fmt(t, v) { return String(t || '').replace(/\{(\w+)\}/g, function (m, k) { return v && v[k] != null ? v[k] : m; }); }
    function json(u) { return fetch(u, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }); }
    function nomeLimpo(n) { return String(n || '').replace(/^\d{8}_\d{6}_[0-9a-f]{8}_/, ''); }
    function data(v) { var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(v || '')); return m ? m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '') : ''; }

    var est = null; // estado da comparação aberta

    // ------------------------------------------------------------------ escolha do arquivo
    function escolher() {
        fecharEscolha();
        var box = document.createElement('div');
        box.className = 'vz-form-com vz-cmp-escolha'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', T.cmp_escolher);
        box.innerHTML = '<div class="vz-form-titulo"><i class="bi bi-layout-split"></i> <b>' + esc(T.cmp_escolher) + '</b></div>'
            + '<div class="vz-com-meta" style="margin:4px 0 6px">' + esc(T.cmp_explica) + '</div><div class="vz-cmp-lista" data-c="lista"><span class="vz-girando"></span></div>'
            + '<div class="vz-form-botoes"><button type="button" class="vz-btn" data-c="cancelar">' + esc(T.c_cancelar || 'Cancelar') + '</button></div>';
        document.body.appendChild(box);
        var r = botao.getBoundingClientRect();
        box.style.left = Math.max(8, Math.min(window.innerWidth - box.offsetWidth - 8, r.right - box.offsetWidth)) + 'px';
        box.style.top = (r.bottom + 6) + 'px';
        box.querySelector('[data-c="cancelar"]').onclick = fecharEscolha;
        json(U.lista).then(function (r) {
            var lista = box.querySelector('[data-c="lista"]');
            var obs = (r && r.obsoletos) || {}, arqs = ((r && r.files) || []).filter(function (f) {
                var ext = String(f.name || '').split('.').pop().toLowerCase();
                return f.name !== V.arquivo && COMPARAVEIS.indexOf(ext) >= 0;
            });
            arqs.sort(function (a, b) { return String(b.created_at || '').localeCompare(String(a.created_at || '')); });
            if (!arqs.length) { lista.innerHTML = '<div class="vz-com-meta">' + esc(T.cmp_nenhum) + '</div>'; return; }
            lista.innerHTML = arqs.map(function (f) {
                var rev = obs[f.name] != null ? '<span class="vz-cmp-tag">' + esc(fmt(T.cmp_revisao, { v: obs[f.name] })) + '</span>' : '';
                return '<button type="button" class="vz-cmp-item" data-arq="' + esc(f.name) + '"><b>' + esc(nomeLimpo(f.name)) + '</b>' + rev
                    + '<span class="vz-com-meta">' + esc(data(f.created_at)) + (f.size ? ' · ' + esc(Math.max(1, Math.round(f.size / 1024)).toLocaleString()) + ' KB' : '') + '</span></button>';
            }).join('');
            lista.addEventListener('click', function (e) { var b = e.target.closest('[data-arq]'); if (b) { fecharEscolha(); abrir(b.getAttribute('data-arq')); } });
        }).catch(function () { box.querySelector('[data-c="lista"]').textContent = T.cmp_erro; });
    }
    function fecharEscolha() { var b = document.querySelector('.vz-cmp-escolha'); if (b) b.remove(); }

    // ------------------------------------------------------------------ PDF do outro arquivo (PDF, foto ou prévia convertida)
    function urlDoOutro(nome) {
        var ext = String(nome).split('.').pop().toLowerCase(), base = U.api_base + '&arquivo=' + encodeURIComponent(nome);
        if (ext === 'pdf') return Promise.resolve(base + '&action=visualizar');
        var inicio = Date.now();
        return new Promise(function (ok, erro) {
            (function consultar() {
                if (!est) return;
                json(base + '&action=previa_estado').then(function (r) {
                    if (!r || r.ok === false) return erro(new Error((r && r.message) || T.cmp_erro));
                    if (r.pronto) return r.alvo === 'pdf' ? ok(r.url) : erro(new Error(T.cmp_erro));
                    if (r.status === 'ERRO') return erro(new Error(T.erro_conversao || T.cmp_erro));
                    est.msg(T.convertendo + (Date.now() - inicio > 120000 ? ' ' + T.parado : ''));
                    setTimeout(consultar, 3000);
                }).catch(function () { setTimeout(consultar, 5000); });
            })();
        });
    }

    // ------------------------------------------------------------------ tela da comparação
    function abrir(nome) {
        fechar();
        var docA = A.doc();
        if (!docA || !lib) { A.aviso(T.cmp_erro); return; }
        var el = document.createElement('div');
        el.className = 'vz-cmp'; el.setAttribute('role', 'region'); el.setAttribute('aria-label', T.cmp_titulo);
        el.innerHTML = '<div class="vz-cmp-barra">'
            + '<button type="button" class="vz-btn" data-c="fechar" title="' + esc(T.fechar) + '"><i class="bi bi-x-lg"></i></button>'
            + '<span class="vz-cmp-nomes"><span class="vz-cmp-a" title="' + esc(V.arquivo) + '"><i class="vz-cmp-cor vz-cmp-cor-a"></i>' + esc(T.cmp_aberto) + ': <b>' + esc(nomeLimpo(V.arquivo)) + '</b></span>'
            + '<span class="vz-cmp-b" title="' + esc(nome) + '"><i class="vz-cmp-cor vz-cmp-cor-b"></i>' + esc(T.cmp_outro) + ': <b>' + esc(nomeLimpo(nome)) + '</b> <button type="button" class="vz-btn vz-btn-sm" data-c="trocar" title="' + esc(T.cmp_trocar) + '"><i class="bi bi-arrow-left-right"></i></button></span></span>'
            + '<span class="vz-grupo"><button type="button" class="vz-btn" data-c="modo" data-m="lado" aria-pressed="true"><i class="bi bi-layout-split"></i> <span class="vz-rotulo">' + esc(T.cmp_lado) + '</span></button>'
            + '<button type="button" class="vz-btn" data-c="modo" data-m="sobrepor" aria-pressed="false"><i class="bi bi-intersect"></i> <span class="vz-rotulo">' + esc(T.cmp_sobrepor) + '</span></button></span>'
            + '<span class="vz-grupo"><button type="button" class="vz-btn" data-c="menos" title="' + esc(T.menos) + '"><i class="bi bi-zoom-out"></i></button><span class="vz-zoom" data-c="zoom">100%</span>'
            + '<button type="button" class="vz-btn" data-c="mais" title="' + esc(T.mais) + '"><i class="bi bi-zoom-in"></i></button>'
            + '<button type="button" class="vz-btn" data-c="largura" title="' + esc(T.largura) + '"><i class="bi bi-arrows-expand-vertical"></i></button></span>'
            + '<button type="button" class="vz-btn" data-c="difs" aria-pressed="true"><i class="bi bi-list-check"></i> <span class="vz-rotulo">' + esc(T.cmp_diferencas) + '</span> <span class="vz-contador" data-c="qtd" hidden></span></button>'
            + '</div><div class="vz-cmp-legenda" data-c="legenda" hidden><span><i class="vz-cmp-cor vz-cmp-cor-igual"></i>' + esc(T.cmp_igual) + '</span><span><i class="vz-cmp-cor vz-cmp-cor-a"></i>' + esc(T.cmp_so_a) + '</span><span><i class="vz-cmp-cor vz-cmp-cor-b"></i>' + esc(T.cmp_so_b) + '</span></div>'
            + '<div class="vz-cmp-corpo"><div class="vz-cmp-area" data-c="area" tabindex="0"><div class="vz-cmp-linhas" data-c="linhas"></div><div class="vz-mensagem" data-c="msg"><span class="vz-girando"></span> ' + esc(T.carregando) + '</div></div>'
            + '<aside class="vz-cmp-difs" data-c="painel"><div class="vz-resultados-info" data-c="info"><span class="vz-girando"></span> ' + esc(T.cmp_calculando) + '</div><ol class="vz-cmp-difs-lista" data-c="lista"></ol></aside></div>';
        document.body.appendChild(el);
        document.body.classList.add('vz-comparando');
        var $ = function (s) { return el.querySelector(s); };
        est = { el: el, nome: nome, docA: docA, docB: null, modo: 'lado', escala: 1, ajuste: 'largura', linhas: [], mapa: null, difs: {}, desenhadas: {}, vez: 0,
            msg: function (t, erro) { var m = $('[data-c="msg"]'); if (t === null) { m.hidden = true; return; } m.hidden = false; m.classList.toggle('vz-mensagem-erro', !!erro); m.innerHTML = '<span>' + (erro ? '' : '<span class="vz-girando"></span> ') + esc(t) + '</span>'; } };
        var meu = est;
        el.addEventListener('click', function (e) {
            var b = e.target.closest('[data-c]'); if (!b) return;
            switch (b.getAttribute('data-c')) {
                case 'fechar': fechar(); break;
                case 'trocar': escolher(); break;
                case 'modo': est.modo = b.getAttribute('data-m'); el.querySelectorAll('[data-c="modo"]').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); }); $('[data-c="legenda"]').hidden = est.modo !== 'sobrepor'; montar(); break;
                case 'mais': est.ajuste = 'pct'; est.escala = Math.min(4, est.escala * 1.25); montar(); break;
                case 'menos': est.ajuste = 'pct'; est.escala = Math.max(0.1, est.escala / 1.25); montar(); break;
                case 'largura': est.ajuste = 'largura'; montar(); break;
                case 'difs': { var p = $('[data-c="painel"]'); p.hidden = !p.hidden; b.setAttribute('aria-pressed', String(!p.hidden)); if (est.ajuste === 'largura') montar(); break; }
            }
        });
        $('[data-c="lista"]').addEventListener('click', function (e) {
            var b = e.target.closest('[data-pa]'); if (!b) return;
            irPara(Number(b.getAttribute('data-pa')), Number(b.getAttribute('data-pb')));
            el.querySelectorAll('.vz-cmp-dif.vz-ativa').forEach(function (x) { x.classList.remove('vz-ativa'); }); b.classList.add('vz-ativa');
        });
        // documento B
        urlDoOutro(nome).then(function (u) { return A.abrirPdf(u); }).then(function (d) {
            if (est !== meu) { try { d.destroy(); } catch (e) { /* */ } return; }
            est.docB = d; est.msg(null); montar();
        }).catch(function (e) { if (est === meu) est.msg((e && e.message) || T.cmp_erro, true); });
        diferencas(meu, 0);
    }
    function fechar() {
        if (!est) return;
        var e = est; est = null;
        if (e.obs) e.obs.disconnect();
        e.el.querySelectorAll('canvas').forEach(function (c) { c.width = 0; c.height = 0; });
        if (e.docB) { try { e.docB.destroy(); } catch (x) { /* */ } }
        e.el.remove();
        document.body.classList.remove('vz-comparando');
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && est && !document.querySelector('.vz-cmp-escolha')) fechar(); if (e.key === 'Escape') fecharEscolha(); });
    botao.addEventListener('click', function () { if (!A.doc()) { A.aviso(T.carregando); return; } escolher(); });

    // ------------------------------------------------------------------ diferenças (servidor)
    function diferencas(meu, tentativa) {
        if (est !== meu) return;
        var info = est.el.querySelector('[data-c="info"]');
        json(U.comparar + '&arquivo2=' + encodeURIComponent(meu.nome)).then(function (r) {
            if (est !== meu) return;
            if (!r || r.ok === false) { info.textContent = (r && r.message) || T.cmp_erro; return; }
            if (!r.pronto) {
                info.innerHTML = '<span class="vz-girando"></span> ' + esc(r.status === 'CONVERSAO' ? T.convertendo : T.cmp_preparando);
                if (tentativa < 200) setTimeout(function () { diferencas(meu, tentativa + 1); }, tentativa < 10 ? 3000 : 6000);
                return;
            }
            est.mapa = r.mapa || null;
            est.difs = {};
            (r.diferencas || []).forEach(function (d) { est.difs[d.pa + ':' + d.pb] = d; });
            var lista = est.el.querySelector('[data-c="lista"]'), difs = r.diferencas || [], qtd = est.el.querySelector('[data-c="qtd"]');
            qtd.hidden = !difs.length; qtd.textContent = difs.length;
            info.innerHTML = esc(difs.length ? fmt(T.cmp_resumo, { n: difs.length, i: r.iguais }) : T.cmp_sem_diferencas)
                + (r.ocr_pendente ? '<br><span class="vz-com-meta">' + esc(T.cmp_ocr_pendente) + '</span>' : '');
            lista.innerHTML = difs.map(function (d) {
                var tit = d.tipo === 'incluida' ? fmt(T.cmp_pag_incluida, { b: d.pb }) : (d.tipo === 'retirada' ? fmt(T.cmp_pag_retirada, { a: d.pa }) : fmt(T.cmp_pag_alterada, { a: d.pa, b: d.pb, n: d.qtd }));
                var tr = (d.trechos || []).map(function (x) {
                    // azul = só no aberto (A); vermelho = só no comparado (B); alteração: comparado → aberto
                    if (x.op === '-') return '<div class="vz-cmp-tr"><span class="vz-cmp-txt-a" title="' + esc(T.cmp_so_a) + '">' + esc(x.a) + '</span></div>';
                    if (x.op === '+') return '<div class="vz-cmp-tr"><span class="vz-cmp-txt-b" title="' + esc(T.cmp_so_b) + '">' + esc(x.b) + '</span></div>';
                    return '<div class="vz-cmp-tr"><span class="vz-cmp-txt-b" title="' + esc(T.cmp_so_b) + '">' + esc(x.b) + '</span> <i class="bi bi-arrow-right"></i> <span class="vz-cmp-txt-a" title="' + esc(T.cmp_so_a) + '">' + esc(x.a) + '</span></div>';
                }).join('');
                return '<li><button type="button" class="vz-cmp-dif vz-cmp-dif-' + d.tipo + '" data-pa="' + d.pa + '" data-pb="' + d.pb + '"><span class="vz-res-pag">' + esc(tit) + '</span>' + tr + '</button></li>';
            }).join('');
            if (r.ocr_pendente && tentativa < 200) setTimeout(function () { diferencas(meu, tentativa + 1); }, 30000);
            if (est.docB) montar();
        }).catch(function () { if (est === meu) info.textContent = T.cmp_erro; });
    }

    // ------------------------------------------------------------------ linhas (pares de páginas) e desenho sob demanda
    function pares() {
        if (est.mapa && est.mapa.length) return est.mapa;
        var n = Math.max(est.docA.numPages, est.docB.numPages), r = [], i;
        for (i = 1; i <= n; i++) r.push([i <= est.docA.numPages ? i : 0, i <= est.docB.numPages ? i : 0]);
        return r;
    }
    function tamanho(doc, p) { return doc.getPage(p).then(function (pg) { var v = pg.getViewport({ scale: 1 }); return [v.width, v.height]; }); }
    function montar() {
        if (!est || !est.docB) return;
        var meu = est, area = est.el.querySelector('[data-c="area"]'), linhasEl = est.el.querySelector('[data-c="linhas"]');
        var topo = area.scrollTop, fracao = area.scrollHeight ? topo / area.scrollHeight : 0;
        if (est.obs) est.obs.disconnect();
        linhasEl.querySelectorAll('canvas').forEach(function (c) { c.width = 0; c.height = 0; });
        est.desenhadas = {}; est.vez++;
        var lista = pares(), sob = est.modo === 'sobrepor';
        // escala pela 1ª página de A (ajustar à largura: as duas colunas, ou uma só no modo sobrepor)
        tamanho(est.docA, 1).then(function (t1) {
            if (est !== meu) return;
            var util = Math.max(200, area.clientWidth - 40), col = sob ? Math.min(util, 1400) : (util - 16) / 2;
            if (est.ajuste === 'largura') est.escala = col / (t1[0] * CSS_POR_PT);
            est.el.querySelector('[data-c="zoom"]').textContent = Math.round(est.escala * 100) + '%';
            var frag = document.createDocumentFragment();
            est.linhas = lista.map(function (par, i) {
                var dif = est.difs[par[0] + ':' + par[1]] || null;
                var row = document.createElement('div');
                row.className = 'vz-cmp-linha' + (dif ? ' vz-cmp-com-dif vz-cmp-' + dif.tipo : '') + (sob ? ' vz-cmp-sob' : '');
                row.setAttribute('data-i', i); row.setAttribute('data-pa', par[0]); row.setAttribute('data-pb', par[1]);
                var w = Math.round(t1[0] * CSS_POR_PT * est.escala), h = Math.round(t1[1] * CSS_POR_PT * est.escala);
                var rot = '<div class="vz-cmp-rotulo">' + (par[0] ? esc((T.pagina || 'Página') + ' ' + par[0]) : '—') + ' <i class="bi bi-arrow-left-right"></i> ' + (par[1] ? esc((T.pagina || 'Página') + ' ' + par[1]) : '—')
                    + (dif ? ' <span class="vz-cmp-tag">' + esc(dif.tipo === 'alterada' ? fmt(T.cmp_alteracoes, { n: dif.qtd }) : (dif.tipo === 'incluida' ? T.cmp_so_no_outro : T.cmp_so_no_aberto)) + '</span>' : '') + '</div>';
                if (sob) row.innerHTML = rot + '<div class="vz-cmp-celulas"><div class="vz-folha vz-cmp-folha" data-lado="s" style="width:' + w + 'px;height:' + h + 'px"></div></div>';
                else row.innerHTML = rot + '<div class="vz-cmp-celulas"><div class="vz-folha vz-cmp-folha' + (par[0] ? '' : ' vz-cmp-vazia') + '" data-lado="a" style="width:' + w + 'px;height:' + h + 'px">' + (par[0] ? '' : '<span>' + esc(T.cmp_so_no_outro) + '</span>') + '</div>'
                    + '<div class="vz-folha vz-cmp-folha' + (par[1] ? '' : ' vz-cmp-vazia') + '" data-lado="b" style="width:' + w + 'px;height:' + h + 'px">' + (par[1] ? '' : '<span>' + esc(T.cmp_so_no_aberto) + '</span>') + '</div></div>';
                frag.appendChild(row);
                return row;
            });
            linhasEl.innerHTML = ''; linhasEl.appendChild(frag);
            area.scrollTop = fracao * area.scrollHeight;
            est.obs = new IntersectionObserver(function (itens) {
                itens.forEach(function (it) {
                    var i = Number(it.target.getAttribute('data-i'));
                    if (it.isIntersecting) desenharLinha(i); else apagarLinha(i);
                });
            }, { root: area, rootMargin: '120% 0px 120% 0px' });
            est.linhas.forEach(function (r) { est.obs.observe(r); });
        });
    }
    function apagarLinha(i) {
        if (!est.desenhadas[i]) return;
        delete est.desenhadas[i];
        est.linhas[i].querySelectorAll('canvas, .vz-marcas').forEach(function (c) { if (c.width) { c.width = 0; c.height = 0; } c.remove(); });
        est.linhas[i].querySelectorAll('.vz-desenhada').forEach(function (x) { x.classList.remove('vz-desenhada'); });
    }
    /* Desenha a página p do documento num canvas com a largura w (CSS); devolve o canvas (já do tamanho da célula) */
    function render(doc, p, w, dpr) {
        return doc.getPage(p).then(function (pg) {
            var v1 = pg.getViewport({ scale: 1 }), esc1 = w / v1.width * dpr, vp = pg.getViewport({ scale: esc1 });
            if (vp.width * vp.height > PIXELS_MAX) vp = pg.getViewport({ scale: esc1 * Math.sqrt(PIXELS_MAX / (vp.width * vp.height)) });
            var c = document.createElement('canvas'); c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
            return pg.render({ canvasContext: c.getContext('2d', { alpha: false }), viewport: vp }).promise.then(function () { return c; });
        });
    }
    function desenharLinha(i) {
        if (est.desenhadas[i]) return;
        est.desenhadas[i] = true;
        var meu = est, vez = est.vez, row = est.linhas[i], pa = Number(row.getAttribute('data-pa')), pb = Number(row.getAttribute('data-pb'));
        var dpr = Math.min(2, window.devicePixelRatio || 1);
        var ok = function () { return est === meu && vez === est.vez && est.desenhadas[i]; };
        if (est.modo !== 'sobrepor') {
            [['a', est.docA, pa], ['b', est.docB, pb]].forEach(function (x) {
                if (!x[2]) return;
                var cel = row.querySelector('[data-lado="' + x[0] + '"]');
                render(x[1], x[2], cel.offsetWidth, dpr).then(function (c) {
                    if (!ok()) { c.width = 0; return; }
                    // altura real da página (pode ser diferente da 1ª página de A)
                    cel.style.height = Math.round(cel.offsetWidth * c.height / c.width) + 'px';
                    cel.appendChild(c); cel.classList.add('vz-desenhada'); marcaDagua(cel);
                }).catch(function () { /* */ });
            });
            return;
        }
        var cel = row.querySelector('[data-lado="s"]'), w = cel.offsetWidth;
        Promise.all([pa ? render(est.docA, pa, w, dpr) : null, pb ? render(est.docB, pb, w, dpr) : null]).then(function (cs) {
            if (!ok()) { cs.forEach(function (c) { if (c) c.width = 0; }); return; }
            var ca = cs[0], cb = cs[1], base = ca || cb, W = base.width, H = Math.max(ca ? ca.height : 0, cb ? Math.round(cb.height * W / cb.width) : 0);
            var out = document.createElement('canvas'); out.width = W; out.height = H;
            var ctx = out.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, W, H);
            var dados = function (c) { if (!c) return null; var t = document.createElement('canvas'); t.width = W; t.height = H; var x = t.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, W, H); x.drawImage(c, 0, 0, W, Math.round(c.height * W / c.width)); var d = x.getImageData(0, 0, W, H).data; t.width = 0; return d; };
            var da = dados(ca), db = dados(cb), img = ctx.getImageData(0, 0, W, H), o = img.data, k, la, lb, ta, tb;
            for (k = 0; k < o.length; k += 4) {
                la = da ? (da[k] * 299 + da[k + 1] * 587 + da[k + 2] * 114) / 1000 : 255;
                lb = db ? (db[k] * 299 + db[k + 1] * 587 + db[k + 2] * 114) / 1000 : 255;
                ta = la < 200; tb = lb < 200;
                if (ta && tb) { o[k] = o[k + 1] = o[k + 2] = 150; }
                else if (ta) { o[k] = 20; o[k + 1] = 100; o[k + 2] = 230; }
                else if (tb) { o[k] = 225; o[k + 1] = 40; o[k + 2] = 40; }
                o[k + 3] = 255;
            }
            ctx.putImageData(img, 0, 0);
            cs.forEach(function (c) { if (c) c.width = 0; });
            cel.style.height = Math.round(cel.offsetWidth * H / W) + 'px';
            cel.appendChild(out); cel.classList.add('vz-desenhada'); marcaDagua(cel);
        }).catch(function () { /* */ });
    }
    function irPara(pa, pb) {
        if (!est || !est.linhas.length) return;
        var row = est.linhas.filter(function (r) { return Number(r.getAttribute('data-pa')) === pa && Number(r.getAttribute('data-pb')) === pb; })[0];
        if (!row) return;
        var area = est.el.querySelector('[data-c="area"]');
        area.scrollTop = row.offsetTop - 8;
        est.el.querySelectorAll('.vz-cmp-linha.vz-ativa').forEach(function (x) { x.classList.remove('vz-ativa'); }); row.classList.add('vz-ativa');
    }
    /* Marca d'água da empresa também nas páginas da comparação (texto do servidor, centralizado) */
    function marcaDagua(cel) {
        var ms = V.marcas || [];
        if (!ms.length || cel.querySelector('.vz-marcas')) return;
        var c = document.createElement('div'); c.className = 'vz-marcas'; c.setAttribute('aria-hidden', 'true');
        ms.forEach(function (m) {
            var d = document.createElement('div');
            d.className = 'vz-marca vz-marca-' + (m.posicao === 'MOSAICO' ? 'centro' : String(m.posicao || 'centro').toLowerCase());
            d.textContent = m.texto; d.style.color = m.cor; d.style.opacity = String(Math.max(0.03, Math.min(1, m.opacidade)));
            var rot = m.posicao === 'CABECALHO' || m.posicao === 'RODAPE' ? 0 : m.rotacao;
            d.style.fontSize = Math.max(6, (m.tamanho || 40) * cel.offsetWidth / 595 * 0.7) + 'px';
            d.style.transform = (rot === 0 && (m.posicao === 'CABECALHO' || m.posicao === 'RODAPE') ? 'translateX(-50%)' : 'translate(-50%,-50%)') + ' rotate(' + (-rot) + 'deg)';
            c.appendChild(d);
        });
        cel.appendChild(c);
    }
    var t = null;
    window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { if (est && est.ajuste === 'largura') montar(); }, 200); });
})();
