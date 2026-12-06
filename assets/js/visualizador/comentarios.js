/* Comentários e marcações do visualizador único (migração 439, entrega 2 — requisitos do visualizador v1.5, capítulo 6).
   As marcações ficam numa camada SVG por cima de cada página (o arquivo nunca muda). Coordenadas guardadas relativas à página
   (0 a 1, página sem girar), por isso valem em qualquer zoom; o "girar" da tela só muda o desenho.
   API: api/visualizador_comentarios.php (listar, respostas, usuarios, salvar, situacao, responder). */
(function () {
    'use strict';
    var VZ = window.VZ || {}, T = VZ.textos || {}, C = VZ.comentarios || {}, A = window.VZApi;
    if (!A || !C.api) return;
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var SVGNS = 'http://www.w3.org/2000/svg';
    var lista = [], porCod = {}, perm = C.permissoes || {}, usuarios = null, filtro = 'ABERTO';
    var ferramenta = '', cor = C.cores ? C.cores[0] : '#e53935', desenho = null, selecionado = 0;
    var painel = $('[data-vz-comentarios]'), listaEl = $('[data-vz-com-lista]'), contador = $('[data-vz-com-contador]');
    var barraFerr = $('[data-vz-ferramentas]');

    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function fmt(txt, v) { return String(txt || '').replace(/\{(\w+)\}/g, function (m, k) { return v && v[k] != null ? v[k] : m; }); }
    function data(s, hora) {
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(s || ''));
        if (!m) return '';
        var d = VZ.idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1];
        return hora && m[4] ? d + ' ' + m[4] + ':' + m[5] : d;
    }
    function api(acao, corpo) {
        var opcoes = { credentials: 'same-origin', cache: 'no-store' };
        var url = C.api + '?action=' + acao;
        if (corpo) { opcoes.method = 'POST'; opcoes.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': C.csrf }; opcoes.body = JSON.stringify(Object.assign({ action: acao }, corpo)); }
        return fetch(url + (corpo ? '' : '&' + new URLSearchParams(arguments[2] || {}).toString()), opcoes).then(function (r) {
            return r.json().catch(function () { return { ok: false }; }).then(function (j) { if (!r.ok || j.ok === false) throw new Error(j.message || T.c_erro); return j; });
        });
    }

    // ------------------------------------------------------------------ geometria (página sem girar ↔ página na tela)
    function paraTela(x, y) {
        switch (A.giro()) { case 90: return [1 - y, x]; case 180: return [1 - x, 1 - y]; case 270: return [y, 1 - x]; default: return [x, y]; }
    }
    function daTela(x, y) {
        switch (A.giro()) { case 90: return [y, 1 - x]; case 180: return [1 - x, 1 - y]; case 270: return [1 - y, x]; default: return [x, y]; }
    }
    function caixaTela(g) { // retângulo (x,y,w,h) sem girar → retângulo na tela
        var a = paraTela(g.x, g.y), b = paraTela(g.x + g.w, g.y + g.h);
        return { x: Math.min(a[0], b[0]), y: Math.min(a[1], b[1]), w: Math.abs(b[0] - a[0]), h: Math.abs(b[1] - a[1]) };
    }

    // ------------------------------------------------------------------ camada SVG de cada página
    function camada(p, criar) {
        var f = A.folha(p);
        if (!f) return null;
        var s = f.querySelector('svg.vz-camada');
        if (!s && criar) {
            s = document.createElementNS(SVGNS, 'svg');
            s.setAttribute('class', 'vz-camada'); s.setAttribute('data-p', p);
            s.setAttribute('preserveAspectRatio', 'none');
            f.appendChild(s);
            s.addEventListener('pointerdown', inicioDesenho);
            s.addEventListener('dblclick', function (e) { if (ferramenta === 'POLIGONO' && desenho) { e.preventDefault(); terminarPoligono(e); } });
        }
        if (s) {
            var W = 1000, H = Math.max(1, Math.round(1000 * f.offsetHeight / Math.max(1, f.offsetWidth)));
            s.setAttribute('viewBox', '0 0 ' + W + ' ' + H); s._W = W; s._H = H;
            s.classList.toggle('vz-desenhando', !!ferramenta);
        }
        return s;
    }
    function el(nome, attrs, pai) { var e = document.createElementNS(SVGNS, nome); for (var k in attrs) e.setAttribute(k, attrs[k]); if (pai) pai.appendChild(e); return e; }
    function nuvem(x, y, w, h) { // contorno de nuvem de revisão: arcos ao longo do retângulo
        var r = Math.max(6, Math.min(18, Math.min(w, h) / 4)), d = 'M' + x + ',' + y, i, n;
        n = Math.max(1, Math.round(w / (2 * r))); for (i = 1; i <= n; i++) d += ' A' + (w / n / 2) + ',' + r + ' 0 0,1 ' + (x + w * i / n) + ',' + y;
        n = Math.max(1, Math.round(h / (2 * r))); for (i = 1; i <= n; i++) d += ' A' + r + ',' + (h / n / 2) + ' 0 0,1 ' + (x + w) + ',' + (y + h * i / n);
        n = Math.max(1, Math.round(w / (2 * r))); for (i = 1; i <= n; i++) d += ' A' + (w / n / 2) + ',' + r + ' 0 0,1 ' + (x + w - w * i / n) + ',' + (y + h);
        n = Math.max(1, Math.round(h / (2 * r))); for (i = 1; i <= n; i++) d += ' A' + r + ',' + (h / n / 2) + ' 0 0,1 ' + x + ',' + (y + h - h * i / n);
        return d + ' Z';
    }
    /* Desenha uma marcação no SVG. c: {ferramenta, geometria, cor, situacao, codcomentario}; provisoria: durante o desenho. */
    function forma(s, c, provisoria) {
        var W = s._W, H = s._H, g = c.geometria || {}, k = c.ferramenta, corC = c.cor || cor, grupo = el('g', { 'class': 'vz-forma' + (provisoria ? ' vz-provisoria' : '') + (c.situacao && c.situacao !== 'ABERTO' ? ' vz-fechada' : '') }, s);
        if (c.codcomentario) { grupo.setAttribute('data-cod', c.codcomentario); if (c.codcomentario === selecionado) grupo.classList.add('vz-selecionada'); }
        var base = { stroke: corC, 'stroke-width': 2.5, fill: 'none', 'vector-effect': 'non-scaling-stroke' };
        var pts = (g.pontos || []).map(function (p) { var t = paraTela(p[0], p[1]); return [t[0] * W, t[1] * H]; });
        if (k === 'NOTA') {
            var t = paraTela(g.x, g.y), px = t[0] * W, py = t[1] * H;
            el('path', { d: 'M' + px + ',' + py + ' l-11,-26 a13,13 0 1,1 22,0 z', fill: corC, stroke: '#fff', 'stroke-width': 1.5, 'vector-effect': 'non-scaling-stroke' }, grupo);
            el('circle', { cx: px, cy: py - 31, r: 4.5, fill: '#fff' }, grupo);
        } else if (k === 'LINHA' || k === 'SETA' || k === 'POLIGONO' || k === 'MAO_LIVRE') {
            var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ',' + p[1].toFixed(1); }).join(' ') + (k === 'POLIGONO' && !provisoria ? ' Z' : '');
            el('path', Object.assign({ d: d, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, base, k === 'POLIGONO' ? { fill: corC, 'fill-opacity': 0.08 } : {}), grupo);
            if (k === 'SETA' && pts.length >= 2) {
                var a = pts[pts.length - 2], b = pts[pts.length - 1], ang = Math.atan2(b[1] - a[1], b[0] - a[0]), L = 16;
                el('path', { d: 'M' + b[0] + ',' + b[1] + ' L' + (b[0] - L * Math.cos(ang - 0.45)) + ',' + (b[1] - L * Math.sin(ang - 0.45)) + ' L' + (b[0] - L * Math.cos(ang + 0.45)) + ',' + (b[1] - L * Math.sin(ang + 0.45)) + ' Z', fill: corC, stroke: corC, 'vector-effect': 'non-scaling-stroke' }, grupo);
            }
        } else if (k === 'CARIMBO') {
            desenharCarimbo(grupo, g, W, H);
        } else {
            var r = caixaTela({ x: g.x, y: g.y, w: g.w || 0, h: g.h || 0 }), x = r.x * W, y = r.y * H, w = r.w * W, h = r.h * H;
            if (k === 'DESTAQUE') el('rect', { x: x, y: y, width: w, height: h, fill: corC, 'fill-opacity': 0.32, stroke: 'none' }, grupo);
            else if (k === 'ELIPSE') el('ellipse', Object.assign({ cx: x + w / 2, cy: y + h / 2, rx: w / 2, ry: h / 2 }, base), grupo);
            else if (k === 'NUVEM') el('path', Object.assign({ d: nuvem(x, y, w, h) }, base), grupo);
            else el('rect', Object.assign({ x: x, y: y, width: w, height: h }, base), grupo);
        }
        if (!provisoria && c.codcomentario && mostrarTextos && c.texto && k !== 'CARIMBO') rotulo(grupo, c, W, H, pts);
        // área de clique mais larga (linhas finas)
        if (!provisoria && c.codcomentario) {
            grupo.querySelectorAll('path, rect, ellipse, circle').forEach(function (n) { n.style.pointerEvents = k === 'NOTA' || k === 'DESTAQUE' || k === 'POLIGONO' || k === 'CARIMBO' ? 'visiblePainted' : 'stroke'; });
            grupo.addEventListener('click', function (e) { if (ferramenta) return; e.stopPropagation(); selecionar(c.codcomentario, true); });
            var tit = el('title', {}, grupo); tit.textContent = (c.autor ? c.autor + ': ' : '') + (c.texto || '');
        }
        return grupo;
    }
    /* ------------------------------------------------------------------ carimbo (migração 440)
       O conteúdo vem congelado do servidor em geometria.carimbo: título, cor, formato e as linhas (campo + valor). */
    function linhasCarimbo(cb) {
        var ls = (cb.linhas || []).slice(), out = [], data = null, hora = null;
        ls.forEach(function (l) { if (l.campo === 'DATA') data = l; else if (l.campo === 'HORA') hora = l; });
        ls.forEach(function (l) {
            if (l.campo === 'HORA' && data) return;
            if (l.campo === 'DATA') { out.push((T.campo_DATA || 'Data') + ': ' + l.valor + (hora ? ' ' + hora.valor : '')); return; }
            out.push((l.campo === 'DIGITADO' ? l.rotulo : (T['campo_' + l.campo] || l.campo)) + ': ' + l.valor);
        });
        return out;
    }
    function desenharCarimbo(grupo, g, W, H) {
        var cb = g.carimbo || {}, r = caixaTela({ x: g.x, y: g.y, w: g.w || 0.3, h: g.h || 0.08 }), x = r.x * W, y = r.y * H, w = r.w * W, h = r.h * H, corC = cb.cor || '#1e88e5';
        var borda = { stroke: corC, 'stroke-width': 2.2, fill: '#ffffff', 'fill-opacity': 0.78, 'vector-effect': 'non-scaling-stroke' };
        if (cb.formato === 'CIRCULO') { el('ellipse', Object.assign({ cx: x + w / 2, cy: y + h / 2, rx: w / 2, ry: h / 2 }, borda), grupo); el('ellipse', { cx: x + w / 2, cy: y + h / 2, rx: w / 2 - 5, ry: h / 2 - 5, stroke: corC, 'stroke-width': 1, fill: 'none', 'vector-effect': 'non-scaling-stroke' }, grupo); }
        else {
            var rx = cb.formato === 'ARREDONDADO' ? 12 : 2;
            el('rect', Object.assign({ x: x, y: y, width: w, height: h, rx: rx }, borda), grupo);
            el('rect', { x: x + 4, y: y + 4, width: Math.max(1, w - 8), height: Math.max(1, h - 8), rx: Math.max(0, rx - 3), stroke: corC, 'stroke-width': 1, fill: 'none', 'vector-effect': 'non-scaling-stroke' }, grupo);
        }
        // o texto acompanha o giro da página: desenhado no tamanho sem girar e girado em volta do centro
        var gir = ((A.giro ? A.giro() : 0) % 360 + 360) % 360, cx = x + w / 2, cy = y + h / 2, fw = (gir % 180 ? h : w) - 12, fh = (gir % 180 ? w : h) - 10;
        var fo = el('foreignObject', { x: cx - fw / 2, y: cy - fh / 2, width: Math.max(10, fw), height: Math.max(10, fh), 'class': 'vz-texto-com-fo' }, grupo);
        if (gir) fo.setAttribute('transform', 'rotate(' + gir + ' ' + cx + ' ' + cy + ')');
        var div = document.createElement('div');
        div.className = 'vz-carimbo' + (cb.formato === 'CIRCULO' ? ' vz-carimbo-circulo' : '');
        div.style.setProperty('--cor', corC);
        var tt = document.createElement('b'); tt.textContent = cb.titulo || ''; div.appendChild(tt);
        linhasCarimbo(cb).forEach(function (l) { var sp = document.createElement('span'); sp.textContent = l; div.appendChild(sp); });
        fo.appendChild(div);
    }

    /* ------------------------------------------------------------------ texto do comentário na página
       Posição guardada em geometria.rotulo: AUTO (padrão de cada ferramenta), DENTRO, DIREITA, ESQUERDA, ACIMA, ABAIXO ou OCULTO.
       AUTO: retângulo, elipse, nuvem e destaque → dentro; seta → ao lado do início da seta (do lado oposto à ponta);
       nota, linha, polígono e mão livre → à direita. Sem espaço na página, troca de lado. O tamanho acompanha o zoom. */
    var LARG_ROTULO = 230, FONTE = 13;
    function posicaoAuto(k) { return k === 'RETANGULO' || k === 'ELIPSE' || k === 'NUVEM' || k === 'DESTAQUE' ? 'DENTRO' : 'DIREITA'; }
    function rotulo(grupo, c, W, H, pts) {
        var g = c.geometria || {}, k = c.ferramenta, pos = String(g.rotulo || 'AUTO').toUpperCase();
        if (pos === 'OCULTO') return;
        var caixa, ancora = null;
        if (k === 'NOTA') { var t = paraTela(g.x, g.y); caixa = { x: t[0] * W - 12, y: t[1] * H - 44, w: 24, h: 44 }; }
        else if (pts.length) {
            var xs = pts.map(function (p) { return p[0]; }), ys = pts.map(function (p) { return p[1]; });
            caixa = { x: Math.min.apply(null, xs), y: Math.min.apply(null, ys), w: Math.max.apply(null, xs) - Math.min.apply(null, xs), h: Math.max.apply(null, ys) - Math.min.apply(null, ys) };
            if (k === 'SETA') ancora = { inicio: pts[0], ponta: pts[pts.length - 1] };
        } else { var r = caixaTela({ x: g.x, y: g.y, w: g.w || 0, h: g.h || 0 }); caixa = { x: r.x * W, y: r.y * H, w: r.w * W, h: r.h * H }; }
        if (pos === 'AUTO') pos = posicaoAuto(k);
        if (pos === 'DENTRO' && (caixa.w < 70 || caixa.h < 22)) pos = 'DIREITA';
        var texto = c.texto.length > 280 ? c.texto.slice(0, 277) + '…' : c.texto, fo, x, y, w = LARG_ROTULO, h = 400, alinhar = 'flex-start';
        if (pos === 'DENTRO') {
            var folga = k === 'ELIPSE' ? 0.15 : 0;
            x = caixa.x + caixa.w * folga + 4; y = caixa.y + caixa.h * folga + 3; w = caixa.w * (1 - 2 * folga) - 8; h = caixa.h * (1 - 2 * folga) - 6;
        } else {
            // seta: o texto fica junto do início, do lado oposto à ponta
            var ref = ancora ? { x: ancora.inicio[0], y: ancora.inicio[1], w: 0, h: 0 } : caixa;
            var auto = String(g.rotulo || 'AUTO').toUpperCase() === 'AUTO';
            if (ancora && auto) {
                pos = ancora.ponta[0] >= ancora.inicio[0] ? 'ESQUERDA' : 'DIREITA';
                // sem espaço do lado oposto à ponta: acima ou abaixo do início, também do lado oposto à ponta (não cobre a seta)
                if ((pos === 'ESQUERDA' && ref.x - 8 - w < 0) || (pos === 'DIREITA' && ref.x + 8 + w > W)) pos = ancora.ponta[1] >= ancora.inicio[1] ? 'ACIMA' : 'ABAIXO';
            }
            if (pos === 'DIREITA' && ref.x + ref.w + 8 + w > W) pos = 'ESQUERDA';
            else if (pos === 'ESQUERDA' && ref.x - 8 - w < 0) pos = 'DIREITA';
            if (pos === 'DIREITA') { x = ref.x + ref.w + 8; y = ref.y + ref.h / 2 - 20; }
            else if (pos === 'ESQUERDA') { x = ref.x - 8 - w; y = ref.y + ref.h / 2 - 20; alinhar = 'flex-end'; }
            else if (pos === 'ACIMA') { x = ancora ? ref.x - w / 2 : ref.x; y = ref.y - 8 - h; }
            else { x = ancora ? ref.x - w / 2 : ref.x; y = ref.y + ref.h + 8; }
            if (!ancora && (pos === 'DIREITA' || pos === 'ESQUERDA')) y = ref.y;
            x = Math.max(0, Math.min(W - w, x));
        }
        fo = el('foreignObject', { x: x, y: y, width: Math.max(20, w), height: Math.max(14, h), 'class': 'vz-texto-com-fo' }, grupo);
        var div = document.createElement('div');
        div.className = 'vz-texto-com vz-texto-com-' + pos.toLowerCase();
        div.style.cssText = 'font-size:' + FONTE + 'px;--cor:' + (c.cor || '#e53935') + ';justify-content:' + (pos === 'ACIMA' ? 'flex-end' : 'flex-start') + ';align-items:' + alinhar;
        var bloco = document.createElement('span');
        bloco.textContent = texto;
        if (c.autor && pos !== 'DENTRO') { var au = document.createElement('small'); au.textContent = c.autor; bloco.appendChild(au); }
        div.appendChild(bloco);
        div.addEventListener('click', function (e) { if (ferramenta) return; e.stopPropagation(); selecionar(c.codcomentario, true); });
        fo.appendChild(div);
    }
    var mostrarTextos = true;
    try { mostrarTextos = localStorage.getItem('vz.textos') !== '0'; } catch (e) { /* */ }
    function visiveisNaPagina(p) { return lista.filter(function (c) { return c.pagina === p && (filtro === 'TODOS' || c.situacao === 'ABERTO') && (typeof casaBusca !== 'function' || casaBusca(c)); }); }
    function pintarPagina(p) {
        var tem = visiveisNaPagina(p);
        var s = camada(p, tem.length > 0 || !!ferramenta);
        if (!s) return;
        Array.prototype.slice.call(s.querySelectorAll('.vz-forma:not(.vz-provisoria)')).forEach(function (n) { n.remove(); });
        tem.forEach(function (c) { forma(s, c); });
    }
    function pintarTudo() {
        for (var p = 1; p <= A.total(); p++) {
            if (A.desenhada(p) || camada(p, false)) pintarPagina(p);
        }
        miniaturas();
    }
    document.addEventListener('vz:pagina', function (e) { pintarPagina(e.detail.p); });
    document.addEventListener('vz:layout', function () { setTimeout(pintarTudo, 0); });

    // ------------------------------------------------------------------ desenhar
    function pontoNa(s, e) {
        var r = s.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
        return daTela(Math.max(0, Math.min(1, x)), Math.max(0, Math.min(1, y)));
    }
    function inicioDesenho(e) {
        if (!ferramenta || e.button !== 0) return;
        var s = e.currentTarget, p = Number(s.getAttribute('data-p')), pt = pontoNa(s, e);
        e.preventDefault();
        fecharFormulario();
        if (ferramenta === 'NOTA') { abrirFormulario(p, { x: pt[0], y: pt[1] }, e); return; }
        if (ferramenta === 'CARIMBO') { abrirCarimbo(p, pt, e); return; }
        if (ferramenta === 'POLIGONO') {
            if (!desenho || desenho.p !== p) desenho = { p: p, s: s, pontos: [pt] };
            desenho.pontos.push(pt);
            redesenharProvisorio();
            return;
        }
        desenho = { p: p, s: s, ini: pt, pontos: [pt, pt] };
        s.setPointerCapture(e.pointerId);
        s.onpointermove = function (ev) {
            var q = pontoNa(s, ev);
            if (ferramenta === 'MAO_LIVRE') desenho.pontos.push(q); else desenho.pontos[1] = q;
            redesenharProvisorio();
        };
        s.onpointerup = function (ev) {
            s.onpointermove = s.onpointerup = null;
            try { s.releasePointerCapture(ev.pointerId); } catch (x) { /* */ }
            var g = geometriaDoDesenho();
            limparProvisorio();
            if (!g) { desenho = null; return; }
            abrirFormulario(p, g, ev);
            desenho = null;
        };
    }
    function geometriaDoDesenho() {
        var a = desenho.pontos[0], b = desenho.pontos[desenho.pontos.length - 1];
        if (ferramenta === 'LINHA' || ferramenta === 'SETA') return Math.hypot(b[0] - a[0], b[1] - a[1]) > 0.005 ? { pontos: [a, b] } : null;
        if (ferramenta === 'MAO_LIVRE') return desenho.pontos.length > 3 ? { pontos: desenho.pontos.filter(function (p, i) { return i % 2 === 0 || i === desenho.pontos.length - 1; }) } : null;
        var x = Math.min(a[0], b[0]), y = Math.min(a[1], b[1]), w = Math.abs(b[0] - a[0]), h = Math.abs(b[1] - a[1]);
        return w > 0.004 && h > 0.003 ? { x: x, y: y, w: w, h: h } : null;
    }
    function redesenharProvisorio() {
        if (!desenho) return;
        limparProvisorio();
        var g;
        if (ferramenta === 'POLIGONO' || ferramenta === 'MAO_LIVRE' || ferramenta === 'LINHA' || ferramenta === 'SETA') g = { pontos: ferramenta === 'LINHA' || ferramenta === 'SETA' ? [desenho.pontos[0], desenho.pontos[1]] : desenho.pontos };
        else { var a = desenho.pontos[0], b = desenho.pontos[1]; g = { x: Math.min(a[0], b[0]), y: Math.min(a[1], b[1]), w: Math.abs(b[0] - a[0]), h: Math.abs(b[1] - a[1]) }; }
        forma(desenho.s, { ferramenta: ferramenta, geometria: g, cor: cor }, true);
    }
    function limparProvisorio() { document.querySelectorAll('.vz-provisoria').forEach(function (n) { n.remove(); }); }
    function terminarPoligono(e) {
        if (!desenho) return;
        // o duplo clique gera pontos repetidos no fim: tira os muito próximos
        var pts = desenho.pontos.filter(function (q, i, a) { return i === 0 || Math.hypot(q[0] - a[i - 1][0], q[1] - a[i - 1][1]) > 0.003; });
        if (pts.length < 3) return;
        var g = { pontos: pts }, p = desenho.p;
        limparProvisorio(); desenho = null;
        abrirFormulario(p, g, e);
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { if (desenho) { limparProvisorio(); desenho = null; } else if ($('.vz-form-com')) fecharFormulario(); else if (ferramenta) escolherFerramenta(''); }
        if (e.key === 'Enter' && desenho && ferramenta === 'POLIGONO' && !e.target.closest('input,textarea,select')) { e.preventDefault(); terminarPoligono(e); }
    });

    // ------------------------------------------------------------------ formulário (novo / editar)
    /* Responsável: campo com busca (lista do navegador) — empresas têm centenas de usuários. O texto fica "Nome · #código". */
    function rotuloUsuario(u) { return u.nome + ' · #' + u.codusuario; }
    function listaUsuarios() {
        var dl = document.getElementById('vz-lista-usuarios');
        if (dl) return;
        dl = document.createElement('datalist'); dl.id = 'vz-lista-usuarios';
        dl.innerHTML = (usuarios || []).map(function (u) { return '<option value="' + esc(rotuloUsuario(u)) + '"></option>'; }).join('');
        document.body.appendChild(dl);
    }
    function campoUsuario(cod) {
        var u = (usuarios || []).find(function (x) { return String(x.codusuario) === String(cod); });
        return '<input type="text" data-f="responsavel" list="vz-lista-usuarios" autocomplete="off" placeholder="' + esc(T.c_digite_nome) + '" value="' + esc(u ? rotuloUsuario(u) : '') + '">';
    }
    function carregarUsuarios() {
        if (usuarios) return Promise.resolve(usuarios);
        return api('usuarios', null, {}).then(function (r) { usuarios = r.usuarios || []; listaUsuarios(); return usuarios; }).catch(function () { usuarios = []; return usuarios; });
    }
    function htmlFormulario(c) {
        c = c || {};
        var cats = ['GERAL', 'CORRECAO', 'DUVIDA', 'SUGESTAO', 'APROVACAO'].map(function (k) { return '<option value="' + k + '"' + (c.categoria === k ? ' selected' : '') + '>' + esc(T['c_cat_' + k]) + '</option>'; }).join('');
        return '<textarea data-f="texto" rows="3" maxlength="4000" placeholder="' + esc(T.c_placeholder) + '">' + esc(c.texto || '') + '</textarea>'
            + '<div class="vz-form-linha"><label>' + esc(T.c_categoria) + ' <select data-f="categoria">' + cats + '</select></label>'
            + '<label class="vz-check"><input type="checkbox" data-f="privado"' + (c.visibilidade === 'PRIVADO' ? ' checked' : '') + '> ' + esc(T.c_privado) + '</label></div>'
            + '<div class="vz-form-linha"><label>' + esc(T.c_rotulo) + ' <select data-f="rotulo">' + ['AUTO', 'DENTRO', 'DIREITA', 'ESQUERDA', 'ACIMA', 'ABAIXO', 'OCULTO'].map(function (k) { var atual = String((c.geometria || {}).rotulo || 'AUTO').toUpperCase(); return '<option value="' + k + '"' + (atual === k ? ' selected' : '') + '>' + esc(T['c_rot_' + k]) + '</option>'; }).join('') + '</select></label></div>'
            + '<div class="vz-form-linha" data-f-resp><label>' + esc(T.c_responsavel) + ' ' + campoUsuario(c.codusuario_responsavel || '') + '</label>'
            + '<label>' + esc(T.c_prazo) + ' <input type="date" data-f="prazo" value="' + esc(c.prazo || '') + '"></label></div>'
            + '<div class="vz-form-msg" data-f="msg" hidden></div>'
            + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-f="salvar">' + esc(T.c_salvar) + '</button><button type="button" class="vz-btn" data-f="cancelar">' + esc(T.c_cancelar) + '</button></div>';
    }
    function lerFormulario(box) {
        var privado = box.querySelector('[data-f="privado"]').checked, txt = box.querySelector('[data-f="responsavel"]').value.trim(), resp = 0;
        if (!privado && txt) {
            var m = /#(\d+)\s*$/.exec(txt), u = m ? (usuarios || []).find(function (x) { return String(x.codusuario) === m[1]; }) : null;
            if (!u) { var achados = (usuarios || []).filter(function (x) { return x.nome.toLowerCase() === txt.toLowerCase(); }); if (achados.length === 1) u = achados[0]; }
            if (!u) throw new Error(T.c_escolha_resp);
            resp = u.codusuario;
        }
        return { texto: box.querySelector('[data-f="texto"]').value, categoria: box.querySelector('[data-f="categoria"]').value, visibilidade: privado ? 'PRIVADO' : 'EQUIPE',
            responsavel: resp, prazo: privado ? '' : box.querySelector('[data-f="prazo"]').value, rotulo: box.querySelector('[data-f="rotulo"]').value };
    }
    function ligarPrivado(box) {
        var chk = box.querySelector('[data-f="privado"]'), resp = box.querySelector('[data-f-resp]');
        var aplicar = function () { resp.hidden = chk.checked; };
        chk.addEventListener('change', aplicar); aplicar();
    }
    function fecharFormulario() { var f = $('.vz-form-com'); if (f) f.remove(); limparProvisorio(); }
    function carimboEscolhido() {
        var sel = $('[data-vz-carimbo]'), cod = sel ? Number(sel.value) : 0;
        return (C.carimbos || []).find(function (x) { return x.codcarimbo === cod; }) || (C.carimbos || [])[0] || null;
    }
    function abrirCarimbo(p, pt, ev) {
        var cb = carimboEscolhido(); if (!cb) return;
        var s = camada(p, true), linhas = (cb.campos || []).filter(function (k) { return k !== 'HORA' || cb.campos.indexOf('DATA') < 0; }).length + (cb.campo_digitado ? 1 : 0);
        var w = 0.3, hU = 62 + 18 * Math.max(1, linhas), h = Math.min(0.5, hU / s._H);
        var g = { x: Math.max(0, Math.min(1 - w, pt[0])), y: Math.max(0, Math.min(1 - h, pt[1])), w: w, h: h };
        var amostra = { titulo: cb.titulo, cor: cb.cor, formato: cb.formato, linhas: (cb.campos || []).map(function (k) { return { campo: k, valor: '…' }; }).concat(cb.campo_digitado ? [{ campo: 'DIGITADO', rotulo: cb.campo_digitado, valor: '…' }] : []) };
        fecharFormulario();
        var prev = forma(s, { ferramenta: 'CARIMBO', geometria: Object.assign({ carimbo: amostra }, g) }, true);
        var box = document.createElement('div');
        box.className = 'vz-form-com'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', T.c_aplicar_carimbo);
        box.innerHTML = '<div class="vz-form-titulo"><b>' + esc(T.c_aplicar_carimbo) + ':</b> ' + esc(cb.titulo) + ' · ' + esc(T.pagina) + ' ' + p + '</div>'
            + (cb.campo_digitado ? '<label class="vz-bloco">' + esc(cb.campo_digitado) + (cb.obrigatorio ? ' *' : '') + ' <input type="text" data-f="digitado" maxlength="120"></label>' : '')
            + '<label class="vz-bloco" style="margin-top:6px">' + esc(T.c_obs_carimbo) + ' <textarea data-f="texto" rows="2" maxlength="4000"></textarea></label>'
            + '<div class="vz-com-meta" style="margin-top:6px"><i class="bi bi-info-circle"></i> ' + esc(T.c_carimbo_aviso) + '</div>'
            + '<div class="vz-form-msg" data-f="msg" hidden></div>'
            + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-f="salvar">' + esc(T.c_aplicar_carimbo) + '</button><button type="button" class="vz-btn" data-f="cancelar">' + esc(T.c_cancelar) + '</button></div>';
        document.body.appendChild(box);
        // o formulário fica ao lado da prévia do carimbo (à esquerda se couber, senão à direita, senão abaixo), sem cobri-la
        var rc = (prev && prev.getBoundingClientRect) ? prev.getBoundingClientRect() : { left: ev.clientX || 200, right: ev.clientX || 200, top: ev.clientY || 120, bottom: ev.clientY || 120 };
        var bw = box.offsetWidth || 330, bh = box.offsetHeight || 240, lx, ty = rc.top;
        if (rc.left - bw - 10 >= 8) lx = rc.left - bw - 10;
        else if (rc.right + bw + 10 <= window.innerWidth - 8) lx = rc.right + 10;
        else { lx = rc.left; ty = rc.bottom + 8; }
        box.style.left = Math.max(8, Math.min(window.innerWidth - bw - 8, lx)) + 'px';
        box.style.top = Math.max(50, Math.min(window.innerHeight - bh - 8, ty)) + 'px';
        var foco = box.querySelector('[data-f="digitado"]') || box.querySelector('[data-f="texto"]'); foco.focus();
        box.querySelector('[data-f="cancelar"]').onclick = fecharFormulario;
        box.querySelector('[data-f="salvar"]').onclick = function () {
            var dig = box.querySelector('[data-f="digitado"]'), msg = box.querySelector('[data-f="msg"]'), bt = this;
            if (dig && cb.obrigatorio && !dig.value.trim()) { msg.hidden = false; msg.textContent = cb.campo_digitado + ' *'; dig.focus(); return; }
            bt.disabled = true;
            api('salvar', { tipo: C.tipo, valor: C.valor, arquivo: C.arquivo, pagina: p, ferramenta: 'CARIMBO', geometria: g, cor: cb.cor, texto: box.querySelector('[data-f="texto"]').value,
                categoria: 'GERAL', visibilidade: 'EQUIPE', carimbo: cb.codcarimbo, digitado: dig ? dig.value : '' }).then(function (r) {
                fecharFormulario(); adicionar(r.comentario); selecionar(r.comentario.codcomentario, false); A.aviso(T.c_salvo);
            }).catch(function (e) { msg.hidden = false; msg.textContent = e.message; bt.disabled = false; });
        };
    }
    function abrirFormulario(p, g, ev) {
        fecharFormulario();
        var s = camada(p, true), frm = ferramenta, corF = cor;
        forma(s, { ferramenta: frm, geometria: g, cor: corF }, true);
        var box = document.createElement('div');
        box.className = 'vz-form-com'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', T.c_novo);
        box.innerHTML = '<div class="vz-form-titulo"><b>' + esc(T.c_novo) + '</b> · ' + esc(T.pagina) + ' ' + p + '</div><div data-f="corpo"><span class="vz-girando"></span></div>';
        document.body.appendChild(box);
        var x = Math.min(window.innerWidth - 340, Math.max(8, (ev && ev.clientX ? ev.clientX : 200) + 12)), y = Math.min(window.innerHeight - 290, Math.max(50, (ev && ev.clientY ? ev.clientY : 120) - 20));
        box.style.left = x + 'px'; box.style.top = y + 'px';
        carregarUsuarios().then(function () {
            if (!box.isConnected) return;
            box.querySelector('[data-f="corpo"]').innerHTML = htmlFormulario({});
            ligarPrivado(box);
            var ta = box.querySelector('[data-f="texto"]'); ta.focus();
            box.querySelector('[data-f="cancelar"]').onclick = fecharFormulario;
            box.querySelector('[data-f="salvar"]').onclick = function () {
                var d, msg = box.querySelector('[data-f="msg"]');
                try { d = lerFormulario(box); } catch (er) { msg.hidden = false; msg.textContent = er.message; return; }
                if (frm === 'NOTA' && !d.texto.trim()) { msg.hidden = false; msg.textContent = T.c_escreva; ta.focus(); return; }
                this.disabled = true;
                var geo = Object.assign({}, g, { rotulo: d.rotulo }); delete d.rotulo;
                api('salvar', Object.assign({ tipo: C.tipo, valor: C.valor, arquivo: C.arquivo, pagina: p, ferramenta: frm, geometria: geo, cor: corF }, d)).then(function (r) {
                    fecharFormulario();
                    adicionar(r.comentario);
                    selecionar(r.comentario.codcomentario, false);
                    A.aviso(T.c_salvo);
                }).catch(function (e) { msg.hidden = false; msg.textContent = e.message; box.querySelector('[data-f="salvar"]').disabled = false; });
            };
            ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) box.querySelector('[data-f="salvar"]').click(); });
        });
    }

    // ------------------------------------------------------------------ lista lateral
    var ICONES = { CARIMBO: 'bi-patch-check-fill', NOTA: 'bi-pin-angle-fill', DESTAQUE: 'bi-highlighter', RETANGULO: 'bi-square', ELIPSE: 'bi-circle', LINHA: 'bi-slash-lg', SETA: 'bi-arrow-up-right', POLIGONO: 'bi-pentagon', NUVEM: 'bi-cloud', MAO_LIVRE: 'bi-pencil' };
    function adicionar(c) {
        var i = lista.findIndex(function (x) { return x.codcomentario === c.codcomentario; });
        if (i >= 0) lista[i] = c; else lista.push(c);
        lista.sort(function (a, b) { return a.pagina - b.pagina || a.codcomentario - b.codcomentario; });
        porCod[c.codcomentario] = c;
        pintarPagina(c.pagina); montarLista(); miniaturas();
    }
    function cartao(c) {
        var a = c.acoes || {}, vencido = c.prazo && c.situacao === 'ABERTO' && c.prazo < new Date().toISOString().slice(0, 10);
        var h = '<div class="vz-com-topo"><i class="bi ' + (ICONES[c.ferramenta] || 'bi-chat') + '" style="color:' + esc(c.cor || '#666') + '" aria-hidden="true"></i> '
            + '<b>' + esc(c.autor) + '</b> <span class="vz-com-data">' + esc(data(c.criado_em, true)) + '</span>'
            + '<span class="vz-com-sit vz-sit-' + esc(c.situacao.toLowerCase()) + '">' + esc(T['c_sit_' + c.situacao]) + '</span></div>'
            + '<div class="vz-com-meta">' + esc(T.pagina) + ' ' + c.pagina + ' · ' + (c.ferramenta === 'CARIMBO' && c.geometria && c.geometria.carimbo ? '<b style="color:' + esc(c.geometria.carimbo.cor) + '">' + esc(c.geometria.carimbo.titulo) + '</b>' : esc(T['c_cat_' + c.categoria] || c.categoria)) + (c.visibilidade === 'PRIVADO' ? ' · <i class="bi bi-lock"></i> ' + esc(T.c_privado) : '') + '</div>'
            + (c.texto ? '<div class="vz-com-texto">' + esc(c.texto).replace(/\n/g, '<br>') + '</div>' : '')
            + (c.responsavel ? '<div class="vz-com-resp' + (vencido ? ' vz-vencido' : '') + '"><i class="bi bi-person-check"></i> ' + esc(c.responsavel) + (c.prazo ? ' · ' + esc(T.c_prazo) + ' ' + esc(data(c.prazo)) : '') + '</div>' : '')
            + (c.situacao === 'RESOLVIDO' && c.resolvido_por ? '<div class="vz-com-meta">' + esc(fmt(T.c_resolvido_por, { n: c.resolvido_por, d: data(c.resolvido_em, true) })) + '</div>' : '')
            + (c.situacao === 'CANCELADO' && c.motivo ? '<div class="vz-com-meta">' + esc(T.c_motivo) + ': ' + esc(c.motivo) + '</div>' : '')
            + '<div class="vz-com-acoes">'
            + '<button type="button" class="vz-link" data-c="respostas">' + esc(fmt(T.c_respostas, { n: c.respostas })) + '</button>'
            + (a.editar ? '<button type="button" class="vz-link" data-c="editar">' + esc(T.c_editar) + '</button>' : '')
            + (a.resolver ? '<button type="button" class="vz-link" data-c="resolver">' + esc(T.c_resolver) + '</button>' : '')
            + (a.reabrir ? '<button type="button" class="vz-link" data-c="reabrir">' + esc(T.c_reabrir) + '</button>' : '')
            + (a.cancelar ? '<button type="button" class="vz-link vz-link-perigo" data-c="cancelar">' + esc(T.c_cancelar_com) + '</button>' : '')
            + '</div><div class="vz-com-extra" data-c-extra hidden></div>';
        return h;
    }
    /* Busca nos comentários (requisito VIS-14, entrega 7): texto, autor, responsável, tipo, carimbo, página e respostas já abertas;
       sem acento e sem diferença de maiúsculas. Vale para a lista e para as marcações na página. */
    var campoBusca = $('[data-vz-com-busca]'), termoBusca = '';
    function semAcento(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
    function casaBusca(c) {
        if (!termoBusca) return true;
        var cb = c.ferramenta === 'CARIMBO' && c.geometria && c.geometria.carimbo ? c.geometria.carimbo.titulo : '';
        var alvo = semAcento([c.texto, c.autor, c.responsavel, T['c_cat_' + c.categoria] || c.categoria, cb, (T.pagina || '') + ' ' + c.pagina, c.motivo, c.textoRespostas].join(' '));
        return termoBusca.split(/\s+/).every(function (p) { return alvo.indexOf(p) >= 0; });
    }
    if (campoBusca) {
        var tBusca = 0;
        campoBusca.addEventListener('input', function () { clearTimeout(tBusca); tBusca = setTimeout(function () { termoBusca = semAcento(campoBusca.value.trim()); pintarTudo(); montarLista(); }, 200); });
        campoBusca.addEventListener('keydown', function (e) { if (e.key === 'Escape' && campoBusca.value) { e.stopPropagation(); campoBusca.value = ''; termoBusca = ''; pintarTudo(); montarLista(); } });
    }
    function montarLista() {
        var vis = lista.filter(function (c) { return (filtro === 'TODOS' || c.situacao === 'ABERTO') && casaBusca(c); });
        var abertos = lista.filter(function (c) { return c.situacao === 'ABERTO'; }).length;
        contador.textContent = abertos ? String(abertos) : '';
        contador.hidden = !abertos;
        $('[data-vz-com-info]').textContent = termoBusca ? (vis.length ? fmt(T.c_busca_total, { n: vis.length }) : T.c_busca_nada) : (vis.length ? fmt(T.c_total, { n: vis.length }) : (perm.comentar ? T.c_vazio_pode : T.c_vazio));
        listaEl.innerHTML = '';
        vis.forEach(function (c) {
            var li = document.createElement('li');
            li.className = 'vz-com' + (c.codcomentario === selecionado ? ' vz-ativa' : '');
            li.setAttribute('data-cod', c.codcomentario);
            li.innerHTML = cartao(c);
            listaEl.appendChild(li);
        });
    }
    function selecionar(cod, abrirPainel) {
        selecionado = cod;
        var c = porCod[cod];
        document.querySelectorAll('.vz-forma.vz-selecionada').forEach(function (n) { n.classList.remove('vz-selecionada'); });
        document.querySelectorAll('.vz-forma[data-cod="' + cod + '"]').forEach(function (n) { n.classList.add('vz-selecionada'); });
        if (abrirPainel) A.mostrarPainel(painel);
        if (c && filtro === 'ABERTO' && c.situacao !== 'ABERTO') { filtro = 'TODOS'; $('[data-vz-com-filtro]').value = 'TODOS'; pintarTudo(); }
        montarLista();
        var li = listaEl.querySelector('[data-cod="' + cod + '"]');
        if (li) li.scrollIntoView({ block: 'nearest' });
    }
    function irParaComentario(c) {
        A.irPara(c.pagina);
        var f = A.folha(c.pagina), g = c.geometria || {}, y = g.y != null ? g.y : (g.pontos && g.pontos[0] ? g.pontos[0][1] : 0);
        if (f && A.giro() === 0) { var area = A.area; area.scrollTop = Math.max(0, f.offsetTop + y * f.offsetHeight - area.clientHeight / 3); }
        selecionar(c.codcomentario, false);
    }
    listaEl.addEventListener('click', function (e) {
        var li = e.target.closest('.vz-com'); if (!li) return;
        var c = porCod[Number(li.getAttribute('data-cod'))]; if (!c) return;
        var b = e.target.closest('[data-c]'), extra = li.querySelector('[data-c-extra]');
        if (!b) { if (!e.target.closest('[data-c-extra]')) irParaComentario(c); return; }
        var acao = b.getAttribute('data-c');
        if (acao === 'respostas') { abrirRespostas(c, extra); return; }
        if (acao === 'editar') { editar(c, extra); return; }
        if (acao === 'resolver' || acao === 'reabrir') { mudar(c, acao === 'resolver' ? 'RESOLVIDO' : 'ABERTO', ''); return; }
        if (acao === 'cancelar') {
            extra.hidden = false;
            extra.innerHTML = '<label class="vz-bloco">' + esc(T.c_motivo) + ' <input type="text" data-f="motivo" maxlength="500"></label><div class="vz-form-msg" data-f="msg" hidden></div>'
                + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-perigo" data-f="ok">' + esc(T.c_cancelar_com) + '</button><button type="button" class="vz-btn" data-f="nao">' + esc(T.c_voltar) + '</button></div>';
            extra.querySelector('[data-f="motivo"]').focus();
            extra.querySelector('[data-f="nao"]').onclick = function () { extra.hidden = true; extra.innerHTML = ''; };
            extra.querySelector('[data-f="ok"]').onclick = function () { mudar(c, 'CANCELADO', extra.querySelector('[data-f="motivo"]').value, extra); };
        }
    });
    function mudar(c, situacao, motivo, extra) {
        api('situacao', { cod: c.codcomentario, situacao: situacao, motivo: motivo }).then(function (r) { adicionar(r.comentario); A.aviso(T['c_ok_' + situacao]); })
            .catch(function (e) { if (extra) { var m = extra.querySelector('[data-f="msg"]'); m.hidden = false; m.textContent = e.message; } else A.aviso(e.message); });
    }
    function editar(c, extra) {
        carregarUsuarios().then(function () {
            extra.hidden = false; extra.innerHTML = htmlFormulario(c); ligarPrivado(extra);
            extra.querySelector('[data-f="cancelar"]').onclick = function () { extra.hidden = true; extra.innerHTML = ''; };
            extra.querySelector('[data-f="salvar"]').onclick = function () {
                var d;
                try { d = lerFormulario(extra); } catch (er) { var mm = extra.querySelector('[data-f="msg"]'); mm.hidden = false; mm.textContent = er.message; return; }
                var geo = Object.assign({}, c.geometria || {}, { rotulo: d.rotulo }); delete d.rotulo;
                api('salvar', Object.assign({ cod: c.codcomentario, geometria: geo }, d)).then(function (r) { adicionar(r.comentario); A.aviso(T.c_salvo); })
                    .catch(function (e) { var m = extra.querySelector('[data-f="msg"]'); m.hidden = false; m.textContent = e.message; });
            };
        });
    }
    function abrirRespostas(c, extra) {
        if (!extra.hidden && extra.getAttribute('data-modo') === 'respostas') { extra.hidden = true; return; }
        extra.hidden = false; extra.setAttribute('data-modo', 'respostas'); extra.innerHTML = '<span class="vz-girando"></span>';
        api('respostas', null, { cod: c.codcomentario }).then(function (r) {
            c.textoRespostas = (r.respostas || []).map(function (x) { return x.nome + ' ' + x.texto; }).join(' ');
            var h = '<ul class="vz-respostas">' + (r.respostas || []).map(function (x) { return '<li><b>' + esc(x.nome) + '</b> <span class="vz-com-data">' + esc(data(x.criado_em, true)) + '</span><div>' + esc(x.texto).replace(/\n/g, '<br>') + '</div></li>'; }).join('') + '</ul>';
            if ((c.acoes || {}).responder) h += '<textarea data-f="resp" rows="2" maxlength="4000" placeholder="' + esc(T.c_responder_ph) + '"></textarea><div class="vz-form-msg" data-f="msg" hidden></div><div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-f="enviar">' + esc(T.c_responder) + '</button></div>';
            extra.innerHTML = h;
            var bt = extra.querySelector('[data-f="enviar"]');
            if (bt) bt.onclick = function () {
                var txt = extra.querySelector('[data-f="resp"]').value.trim(); if (!txt) return;
                bt.disabled = true;
                api('responder', { cod: c.codcomentario, texto: txt }).then(function () { c.respostas++; adicionar(c); var li = listaEl.querySelector('[data-cod="' + c.codcomentario + '"]'); if (li) abrirRespostas(c, li.querySelector('[data-c-extra]')); })
                    .catch(function (e) { var m = extra.querySelector('[data-f="msg"]'); m.hidden = false; m.textContent = e.message; bt.disabled = false; });
            };
        }).catch(function (e) { extra.textContent = e.message; });
    }

    // ------------------------------------------------------------------ miniaturas: páginas com comentários
    function miniaturas() {
        var com = {};
        lista.forEach(function (c) { if (c.situacao === 'ABERTO') com[c.pagina] = (com[c.pagina] || 0) + 1; });
        document.querySelectorAll('.vz-mini').forEach(function (b) {
            var n = com[Number(b.getAttribute('data-mini'))] || 0, badge = b.querySelector('.vz-mini-com');
            if (n && !badge) { badge = document.createElement('span'); badge.className = 'vz-mini-com'; b.appendChild(badge); }
            if (badge) { if (n) badge.textContent = n; else badge.remove(); }
        });
    }
    document.addEventListener('click', function (e) { if (e.target.closest('[data-vz="miniaturas"]')) setTimeout(miniaturas, 50); });
    var lat = $('[data-vz-lateral]');
    if (lat) lat.addEventListener('scroll', function () { clearTimeout(lat._t); lat._t = setTimeout(miniaturas, 150); }, { passive: true });

    // ------------------------------------------------------------------ barra de ferramentas
    function escolherFerramenta(f) {
        ferramenta = ferramenta === f ? '' : f;
        desenho = null; limparProvisorio();
        barraFerr.querySelectorAll('[data-ferr]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-ferr') === ferramenta)); });
        document.body.classList.toggle('vz-modo-marcar', !!ferramenta);
        for (var p = 1; p <= A.total(); p++) if (A.desenhada(p)) camada(p, !!ferramenta || visiveisNaPagina(p).length > 0);
        if (ferramenta) A.aviso(T['c_dica_' + ferramenta] || T.c_dica, true); else A.aviso('');
    }
    if (barraFerr) {
        barraFerr.addEventListener('click', function (e) {
            var b = e.target.closest('[data-ferr]'); if (b) { escolherFerramenta(b.getAttribute('data-ferr')); return; }
            var k = e.target.closest('[data-cor]'); if (k) { cor = k.getAttribute('data-cor'); barraFerr.querySelectorAll('[data-cor]').forEach(function (x) { x.setAttribute('aria-pressed', String(x === k)); }); }
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-vz]'); if (!b) return;
        var acao = b.getAttribute('data-vz');
        if (acao === 'comentarios') { if (painel.hidden) A.mostrarPainel(painel); else A.esconderPainel(painel); }
        if (acao === 'fechar-comentarios') A.esconderPainel(painel);
        if (acao === 'marcar') {
            var aberta = barraFerr.hidden;
            barraFerr.hidden = !aberta; b.setAttribute('aria-pressed', String(aberta));
            if (!aberta) escolherFerramenta('');
            else if (painel.hidden) A.mostrarPainel(painel);
        }
    });
    $('[data-vz-com-filtro]').addEventListener('change', function () { filtro = this.value; pintarTudo(); montarLista(); });
    var chkTextos = $('[data-vz-com-textos]');
    if (chkTextos) {
        chkTextos.checked = mostrarTextos;
        chkTextos.addEventListener('change', function () { mostrarTextos = this.checked; try { localStorage.setItem('vz.textos', mostrarTextos ? '1' : '0'); } catch (e) { /* */ } pintarTudo(); });
    }

    // ------------------------------------------------------------------ carga
    function carregar() {
        api('listar', null, { tipo: C.tipo, valor: C.valor, arquivo: C.arquivo }).then(function (r) {
            perm = r.permissoes || perm;
            lista = r.comentarios || []; porCod = {};
            lista.forEach(function (c) { porCod[c.codcomentario] = c; });
            pintarTudo(); montarLista();
            var alvo = Number(C.foco || 0);
            if (alvo && porCod[alvo]) { A.mostrarPainel(painel); setTimeout(function () { irParaComentario(porCod[alvo]); }, 400); }
        }).catch(function (e) { $('[data-vz-com-info]').textContent = e.message; });
    }
    carregar();
})();
