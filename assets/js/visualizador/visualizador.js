/* Visualizador único do GreenPortal (principal/visualizador.php) — migração 438, entrega 1 (documentos grandes).
   - PDF.js lê o PDF por faixas (disableAutoFetch/disableStream): abrir a página 850 não baixa as 849 anteriores.
   - Paginação virtual: todas as folhas existem como espaços do tamanho certo; só as que estão perto da área visível
     (IntersectionObserver) recebem o desenho, e as que se afastam são apagadas da memória.
   - Tamanho das páginas, miniaturas e texto de cada página vêm do preparo feito no servidor (api/gestao_arquivos.php
     action=indice_estado / miniatura / buscar). Enquanto o preparo não termina, a busca corre aqui, página a página, e pode
     ser cancelada; as miniaturas são desenhadas aqui, só as visíveis.
   - Sem a permissão "Baixar/imprimir arquivos": sem Baixar/Imprimir, Ctrl+S/Ctrl+P bloqueados, sem menu de contexto e a
     impressão da página sai em branco (CSS). */
(function () {
    'use strict';
    var VZ = window.VZ || {}, T = VZ.textos || {}, U = VZ.urls || {};
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var area = $('[data-vz-area]'), folhasEl = $('[data-vz-folhas]');
    var lib = window.pdfjsLib;
    var CSS_POR_PT = 96 / 72, MARGEM = 32, PIXELS_MAX = 16e6;
    var NIVEIS = [10, 25, 50, 75, 100, 125, 150, 200, 300, 400];

    var doc = null, total = 0, tamanhos = [], folhas = [], meta = null;
    var modo = VZ.zoom > 0 ? 'pct' : 'largura', pct = VZ.zoom > 0 ? VZ.zoom : 100, escala = 1, giro = 0;
    var desenhadas = {}, tarefas = {}, visiveis = {}, paginaAtual = 1;
    var observador = null, observadorMini = null, miniMontadas = false;
    var textos = {}, textosOrdem = [];
    var busca = { termo: '', dobrado: '', paginas: [], pos: -1, servidor: false, inicio: 0, mais: false, cancelar: null, ocorrencias: {} };

    function fmt(txt, v) { return String(txt || '').replace(/\{(\w+)\}/g, function (m, k) { return v && v[k] != null ? v[k] : m; }); }
    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function aviso(texto, fixo) {
        var a = $('[data-vz-aviso]');
        a.textContent = texto || ''; a.hidden = !texto;
        clearTimeout(aviso.t);
        if (texto && !fixo) aviso.t = setTimeout(function () { a.hidden = true; }, 4500);
    }
    function mensagem(html, erro) {
        var m = $('[data-vz-mensagem]');
        if (html === null) { m.hidden = true; return; }
        m.hidden = false; m.classList.toggle('vz-mensagem-erro', !!erro); m.innerHTML = html;
    }
    function json(url) {
        return fetch(url, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); });
    }
    /* Minúsculo e sem acento, caractere por caractere (o mesmo do servidor: VisualizadorIndice::dobrar e visualizador_indice.py) */
    function dobrar(s) {
        var o = '', i, c, d, l;
        s = String(s || '');
        for (i = 0; i < s.length; i++) {
            c = s.charAt(i);
            if (c.charCodeAt(0) < 128) { o += c.toLowerCase(); continue; }
            d = c.normalize ? c.normalize('NFKD') : c;
            l = (d.charAt(0) || c).toLowerCase();
            o += l.charAt(0) || c;
        }
        return o;
    }

    // ------------------------------------------------------------------ proteção (sem permissão)
    if (!VZ.baixar) {
        document.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        document.addEventListener('dragstart', function (e) { e.preventDefault(); });
        document.addEventListener('copy', function (e) { e.preventDefault(); });
        window.addEventListener('beforeprint', function () { aviso(T.bloqueado); });
    }
    document.addEventListener('keydown', function (e) {
        var k = String(e.key || '').toLowerCase();
        if ((e.ctrlKey || e.metaKey) && k === 'f') { e.preventDefault(); $('[data-vz-busca]').focus(); $('[data-vz-busca]').select(); return; }
        if ((e.ctrlKey || e.metaKey) && (k === 's' || k === 'p' || k === 'u')) {
            e.preventDefault(); e.stopPropagation();
            if (VZ.baixar && k === 'p') imprimir(); else if (!VZ.baixar) aviso(T.bloqueado);
        }
    }, true);

    // ------------------------------------------------------------------ medidas
    function base(n) { var t = tamanhos[n - 1] || tamanhos[0] || [595, 842]; return giro % 180 ? [t[1], t[0]] : [t[0], t[1]]; }
    function calcularEscala() {
        var b = base(Math.max(1, paginaAtual)), larg = Math.max(200, area.clientWidth - MARGEM), alt = Math.max(200, area.clientHeight - 24);
        if (modo === 'largura') escala = Math.min(larg, 1400) / (b[0] * CSS_POR_PT);
        else if (modo === 'inteira') escala = Math.min(larg / (b[0] * CSS_POR_PT), alt / (b[1] * CSS_POR_PT));
        else escala = pct / 100;
        escala = Math.max(0.05, Math.min(8, escala));
        pct = Math.round(escala * 100);
        $('[data-vz-zoom]').textContent = pct + '%';
    }
    function medidaCss(n) { var b = base(n); return [Math.round(b[0] * CSS_POR_PT * escala), Math.round(b[1] * CSS_POR_PT * escala)]; }

    // ------------------------------------------------------------------ folhas (paginação virtual)
    function montarFolhas() {
        var frag = document.createDocumentFragment(), n, f;
        folhasEl.innerHTML = ''; folhas = [];
        for (n = 1; n <= total; n++) {
            f = document.createElement('div');
            f.className = 'vz-folha'; f.setAttribute('data-p', n);
            f.setAttribute('aria-label', (T.pagina || 'Página') + ' ' + n);
            frag.appendChild(f); folhas.push(f);
        }
        folhasEl.appendChild(frag);
        dimensionar();
        if (observador) observador.disconnect();
        observador = new IntersectionObserver(function (itens) {
            itens.forEach(function (it) {
                var p = Number(it.target.getAttribute('data-p'));
                if (it.isIntersecting) { visiveis[p] = true; desenhar(p); }
                else { delete visiveis[p]; apagar(p); }
            });
        }, { root: area, rootMargin: '150% 0px 150% 0px' });
        folhas.forEach(function (f) { observador.observe(f); });
    }
    function dimensionar() {
        calcularEscala();
        folhas.forEach(function (f, i) { var m = medidaCss(i + 1); f.style.width = m[0] + 'px'; f.style.height = m[1] + 'px'; });
        centralizar();
        document.dispatchEvent(new CustomEvent('vz:layout', { detail: { giro: giro, escala: escala } }));
    }
    /* Centraliza cada folha na largura visível. Folhas mais largas (ex.: A3 deitada no meio de um documento A4) passam da
       largura e ganham rolagem horizontal sem empurrar as outras para o lado. */
    function centralizar() {
        var util = Math.max(0, area.clientWidth - MARGEM);
        folhas.forEach(function (f) { f.style.marginLeft = Math.max(0, Math.floor((util - f.offsetWidth) / 2)) + 'px'; });
    }
    function apagar(p) {
        if (tarefas[p]) { try { tarefas[p].cancel(); } catch (e) { /* */ } delete tarefas[p]; }
        if (!desenhadas[p]) return;
        var f = folhas[p - 1];
        if (f) { f.querySelectorAll('canvas, .vz-marcas, .vz-achados, .vz-links').forEach(function (c) { if (c.width) { c.width = 0; c.height = 0; } c.remove(); }); f.classList.remove('vz-desenhada'); }
        if (desenhadas[p] && desenhadas[p].cleanup) { try { desenhadas[p].cleanup(); } catch (e) { /* */ } }
        delete desenhadas[p];
    }
    function apagarTudo() { Object.keys(desenhadas).concat(Object.keys(tarefas)).forEach(function (p) { apagar(Number(p)); }); }
    function desenhar(p) {
        if (!doc || desenhadas[p] || tarefas[p]) return;
        var f = folhas[p - 1], vez = escala + '|' + giro;
        tarefas[p] = { cancel: function () { this.cancelado = true; if (this.render) this.render.cancel(); } };
        var tarefa = tarefas[p];
        doc.getPage(p).then(function (pg) {
            if (tarefa.cancelado || !visiveis[p]) { delete tarefas[p]; return; }
            // Tamanho real da página (o preparo ainda não tinha chegado, ou a página é diferente da primeira)
            var v1 = pg.getViewport({ scale: 1 }), real = [Math.round(v1.width * 100) / 100, Math.round(v1.height * 100) / 100], t = tamanhos[p - 1];
            if (!t || Math.abs(t[0] - real[0]) > 1 || Math.abs(t[1] - real[1]) > 1) {
                var antes = f.offsetHeight;
                tamanhos[p - 1] = real;
                var m = medidaCss(p); f.style.width = m[0] + 'px'; f.style.height = m[1] + 'px';
                f.style.marginLeft = Math.max(0, Math.floor((area.clientWidth - MARGEM - m[0]) / 2)) + 'px';
                if (f.offsetTop + antes < area.scrollTop) area.scrollTop += f.offsetHeight - antes; // mantém o que está na tela
            }
            var dpr = Math.min(2, window.devicePixelRatio || 1), vp = pg.getViewport({ scale: escala * CSS_POR_PT * dpr, rotation: (pg.rotate + giro) % 360 });
            if (vp.width * vp.height > PIXELS_MAX) { var red = Math.sqrt(PIXELS_MAX / (vp.width * vp.height)); vp = pg.getViewport({ scale: escala * CSS_POR_PT * dpr * red, rotation: (pg.rotate + giro) % 360 }); }
            var c = document.createElement('canvas');
            c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
            tarefa.render = pg.render({ canvasContext: c.getContext('2d', { alpha: false }), viewport: vp });
            return tarefa.render.promise.then(function () {
                if (tarefa.cancelado || vez !== escala + '|' + giro) { c.width = 0; return; }
                f.querySelectorAll('canvas').forEach(function (x) { x.width = 0; x.remove(); });
                f.appendChild(c); f.classList.add('vz-desenhada');
                desenhadas[p] = pg; delete tarefas[p];
                if (busca.dobrado) marcar(p);
                document.dispatchEvent(new CustomEvent('vz:pagina', { detail: { p: p } }));
            });
        }).catch(function (e) {
            delete tarefas[p];
            if (!(e && e.name === 'RenderingCancelledException')) console.warn('página', p, e);
        });
    }
    function redesenhar() {
        var p = paginaAtual, f = folhas[p - 1], frac = f && f.offsetHeight ? (area.scrollTop - f.offsetTop) / f.offsetHeight : 0;
        apagarTudo();
        dimensionar();
        if (folhas[p - 1]) area.scrollTop = folhas[p - 1].offsetTop + frac * folhas[p - 1].offsetHeight;
        Object.keys(visiveis).forEach(function (k) { desenhar(Number(k)); });
        setTimeout(function () { Object.keys(visiveis).forEach(function (k) { desenhar(Number(k)); }); }, 60);
    }

    // ------------------------------------------------------------------ navegação
    function paginaNoTopo() {
        if (!folhas.length) return 1;
        var alvo = area.scrollTop + area.clientHeight * 0.3, ini = 0, fim = folhas.length - 1, meio;
        while (ini < fim) { meio = (ini + fim + 1) >> 1; if (folhas[meio].offsetTop <= alvo) ini = meio; else fim = meio - 1; }
        return ini + 1;
    }
    function atualizarPagina() {
        var p = paginaNoTopo();
        if (p === paginaAtual && atualizarPagina.ok) return;
        atualizarPagina.ok = true;
        paginaAtual = p;
        var inp = $('[data-vz-pagina]');
        if (document.activeElement !== inp) inp.value = p;
        $('[data-vz="anterior"]').disabled = p <= 1;
        $('[data-vz="proxima"]').disabled = p >= total;
        marcarMiniAtiva();
    }
    var rolando = false;
    area.addEventListener('scroll', function () {
        if (rolando) return; rolando = true;
        requestAnimationFrame(function () { rolando = false; atualizarPagina(); });
    }, { passive: true });
    function irPara(p, semAtualizar) {
        p = Math.max(1, Math.min(total, Number(p) || 1));
        var f = folhas[p - 1];
        if (!f) return;
        area.scrollTop = f.offsetTop - 8;
        paginaAtual = p;
        if (!semAtualizar) atualizarPagina();
        $('[data-vz-pagina]').value = p;
    }

    // ------------------------------------------------------------------ miniaturas
    function montarMiniaturas() {
        if (miniMontadas || !total) return;
        miniMontadas = true;
        var caixa = $('[data-vz-miniaturas]'), frag = document.createDocumentFragment(), n, b, im, rot;
        for (n = 1; n <= total; n++) {
            b = document.createElement('button');
            b.type = 'button'; b.className = 'vz-mini'; b.setAttribute('data-mini', n);
            var t = tamanhos[n - 1] || tamanhos[0] || [595, 842];
            im = document.createElement('div'); im.className = 'vz-mini-img'; im.style.height = Math.round(120 * t[1] / t[0]) + 'px';
            rot = document.createElement('span'); rot.textContent = n;
            b.appendChild(im); b.appendChild(rot); frag.appendChild(b);
        }
        caixa.appendChild(frag);
        caixa.addEventListener('click', function (e) { var b = e.target.closest('[data-mini]'); if (b) irPara(b.getAttribute('data-mini')); });
        observadorMini = new IntersectionObserver(function (itens) {
            itens.forEach(function (it) { if (it.isIntersecting) { carregarMini(it.target); observadorMini.unobserve(it.target); } });
        }, { root: $('[data-vz-lateral]'), rootMargin: '300px 0px' });
        caixa.querySelectorAll('[data-mini]').forEach(function (x) { observadorMini.observe(x); });
        marcarMiniAtiva();
        pintarMiniResultados();
    }
    function carregarMini(b) {
        var n = Number(b.getAttribute('data-mini')), alvo = b.querySelector('.vz-mini-img');
        if (meta && meta.miniaturas) {
            var img = new Image();
            img.className = 'vz-mini-img'; img.alt = ''; img.draggable = false; img.loading = 'lazy';
            img.style.height = alvo.style.height;
            img.onload = function () { img.style.height = ''; };
            img.src = U.miniatura + '&pagina=' + n;
            alvo.replaceWith(img);
            return;
        }
        if (!doc) return;
        doc.getPage(n).then(function (pg) {
            var v = pg.getViewport({ scale: 1 }), vp = pg.getViewport({ scale: 120 / v.width });
            var c = document.createElement('canvas'); c.className = 'vz-mini-img';
            c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
            return pg.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise.then(function () { alvo.replaceWith(c); });
        }).catch(function () { /* */ });
    }
    function marcarMiniAtiva() {
        if (!miniMontadas) return;
        var ant = $('.vz-mini.vz-ativa'); if (ant) ant.classList.remove('vz-ativa');
        var b = $('[data-mini="' + paginaAtual + '"]');
        if (b) {
            b.classList.add('vz-ativa');
            var lat = $('[data-vz-lateral]');
            if (!lat.hidden && (b.offsetTop < lat.scrollTop || b.offsetTop > lat.scrollTop + lat.clientHeight - 60)) lat.scrollTop = b.offsetTop - 40;
        }
    }
    function pintarMiniResultados() {
        if (!miniMontadas) return;
        document.querySelectorAll('.vz-mini.vz-com-resultado').forEach(function (x) { x.classList.remove('vz-com-resultado'); });
        busca.paginas.forEach(function (p) { var b = $('[data-mini="' + p + '"]'); if (b) b.classList.add('vz-com-resultado'); });
    }

    // ------------------------------------------------------------------ texto das páginas (para destacar e para a busca local)
    function textoDaPagina(p) {
        if (textos[p]) return Promise.resolve(textos[p]);
        return doc.getPage(p).then(function (pg) { return pg.getTextContent(); }).then(function (tc) {
            textos[p] = tc; textosOrdem.push(p);
            if (textosOrdem.length > 60) delete textos[textosOrdem.shift()];
            return tc;
        });
    }
    function marcar(p) {
        var f = folhas[p - 1];
        if (!f || !doc) return;
        var antiga = f.querySelector('.vz-achados'); if (antiga) antiga.remove();
        if (!busca.dobrado || busca.ocorrencias[p] === 0 || (busca.servidor && busca.paginas.indexOf(p) < 0)) return;
        if (paginaOcr(p)) { marcarOcr(p); return; }
        textoDaPagina(p).then(function (tc) {
            if (!busca.dobrado || !desenhadas[p]) return;
            var pg = desenhadas[p], vp = pg.getViewport({ scale: escala * CSS_POR_PT, rotation: (pg.rotate + giro) % 360 }), camada = document.createElement('div'), achou = 0, termo = busca.dobrado;
            camada.className = 'vz-achados'; // destaques da busca (a marca d'água é .vz-marcas, de marcas.js)
            tc.items.forEach(function (it) {
                var s = dobrar(it.str || ''), pos = 0, i;
                if (!s || s.indexOf(termo) < 0) return;
                var tx = lib.Util.transform(vp.transform, it.transform), alt = Math.hypot(tx[2], tx[3]), larg = (it.width || 0) * vp.scale;
                var ang = Math.atan2(tx[1], tx[0]);
                if (Math.abs(ang) > 0.01) return; // texto inclinado/girado: sem destaque nesta versão
                // posição dentro do item pela largura das letras (fonte aproximada), não só pelo número de caracteres
                var med = medidor(alt, tc.styles && tc.styles[it.fontName] ? tc.styles[it.fontName].fontFamily : 'sans-serif'), cheio = med(it.str) || 1;
                while ((i = s.indexOf(termo, pos)) >= 0) {
                    var sp = document.createElement('span'), x0 = med(it.str.slice(0, i)) / cheio, x1 = med(it.str.slice(0, i + termo.length)) / cheio;
                    sp.style.left = (tx[4] + larg * x0) + 'px';
                    sp.style.top = (tx[5] - alt) + 'px';
                    sp.style.width = Math.max(4, larg * (x1 - x0)) + 'px';
                    sp.style.height = (alt * 1.15) + 'px';
                    if (p === busca.paginas[busca.pos] && achou === 0) sp.className = 'vz-atual';
                    camada.appendChild(sp); achou++; pos = i + termo.length;
                }
            });
            if (!busca.servidor) busca.ocorrencias[p] = achou;
            f.appendChild(camada);
            var atual = camada.querySelector('.vz-atual');
            if (atual && marcar.rolar === p) {
                marcar.rolar = 0;
                var y = f.offsetTop + atual.offsetTop - area.clientHeight / 3;
                if (y > area.scrollTop + 10 || y < area.scrollTop - 10) area.scrollTop = Math.max(0, y);
            }
        }).catch(function () { /* */ });
    }
    // ------------------------------------------------------------------ páginas escaneadas lidas por OCR (entrega 6)
    // As palavras vêm do serviço (ocr/pNNNN.json) com a posição em frações da página como ela aparece (rotação do PDF já
    // aplicada); aqui só entra o giro da tela.
    var palavrasOcr = {}, palavrasOcrOrdem = [];
    function paginaOcr(p) { return !!(meta && meta.ocr && meta.ocr.paginas && meta.ocr.paginas.indexOf(p) >= 0 && U.ocr); }
    function lerPalavrasOcr(p) {
        if (!palavrasOcr[p]) {
            palavrasOcr[p] = json(U.ocr + '&pagina=' + p).then(function (r) { return (r && r.palavras) || []; }).catch(function () { delete palavrasOcr[p]; return []; });
            palavrasOcrOrdem.push(p);
            if (palavrasOcrOrdem.length > 60) delete palavrasOcr[palavrasOcrOrdem.shift()];
        }
        return palavrasOcr[p];
    }
    function girarFracao(r) {
        var x = r[0], y = r[1], w = r[2], h = r[3];
        if (giro === 90) return [1 - y - h, x, h, w];
        if (giro === 180) return [1 - x - w, 1 - y - h, w, h];
        if (giro === 270) return [y, 1 - x - w, h, w];
        return [x, y, w, h];
    }
    function marcarOcr(p) {
        lerPalavrasOcr(p).then(function (pal) {
            var f = folhas[p - 1];
            if (!busca.dobrado || !desenhadas[p] || !f || !pal.length) return;
            var antiga = f.querySelector('.vz-achados'); if (antiga) antiga.remove();
            // texto da página = palavras separadas por espaço; cada ocorrência destaca as palavras que ela cobre
            var inicios = [], txt = '', i, j, termo = busca.dobrado, pos = 0, achou = 0, L = f.offsetWidth, A = f.offsetHeight;
            pal.forEach(function (w, k) { if (k) txt += ' '; inicios.push(txt.length); txt += dobrar(w[4]); });
            var camada = document.createElement('div'); camada.className = 'vz-achados'; // destaques da busca (a marca d'água é .vz-marcas, de marcas.js)
            while ((i = txt.indexOf(termo, pos)) >= 0) {
                var fim = i + termo.length;
                for (j = 0; j < pal.length; j++) {
                    var ini = inicios[j], fimP = ini + String(pal[j][4]).length;
                    if (fimP <= i || ini >= fim) continue;
                    var g = girarFracao(pal[j]), sp = document.createElement('span');
                    sp.style.left = (g[0] * L) + 'px'; sp.style.top = (g[1] * A) + 'px';
                    sp.style.width = Math.max(4, g[2] * L) + 'px'; sp.style.height = Math.max(4, g[3] * A) + 'px';
                    if (p === busca.paginas[busca.pos] && achou === 0) sp.className = 'vz-atual';
                    camada.appendChild(sp);
                }
                achou++; pos = fim;
            }
            f.appendChild(camada);
            var atual = camada.querySelector('.vz-atual');
            if (atual && marcar.rolar === p) {
                marcar.rolar = 0;
                var y = f.offsetTop + atual.offsetTop - area.clientHeight / 3;
                if (y > area.scrollTop + 10 || y < area.scrollTop - 10) area.scrollTop = Math.max(0, y);
            }
        });
    }
    var ctxMedida = null;
    function medidor(alt, familia) {
        if (!ctxMedida) ctxMedida = document.createElement('canvas').getContext('2d');
        ctxMedida.font = Math.max(4, Math.round(alt)) + 'px ' + (familia || 'sans-serif');
        return function (txt) { return ctxMedida.measureText(String(txt || '')).width; };
    }
    function remarcarVisiveis() { Object.keys(desenhadas).forEach(function (k) { marcar(Number(k)); }); }

    // ------------------------------------------------------------------ busca
    var formBusca = $('[data-vz-busca-form]'), campoBusca = $('[data-vz-busca]'), infoBusca = $('[data-vz-busca-info]');
    var painelRes = $('[data-vz-resultados]'), listaRes = $('[data-vz-resultados-lista]'), infoRes = $('[data-vz-resultados-info]'), maisRes = $('[data-vz="mais-resultados"]');
    function limparBusca() {
        if (busca.cancelar) busca.cancelar();
        busca = { termo: '', dobrado: '', paginas: [], pos: -1, servidor: false, inicio: 0, mais: false, cancelar: null, ocorrencias: {} };
        infoBusca.textContent = ''; listaRes.innerHTML = ''; infoRes.textContent = ''; maisRes.hidden = true;
        botoesOcorrencia(); remarcarVisiveis(); pintarMiniResultados();
    }
    function botoesOcorrencia() {
        $('[data-vz="ocorrencia-anterior"]').disabled = busca.paginas.length < 2 && busca.pos <= 0;
        $('[data-vz="ocorrencia-proxima"]').disabled = !busca.paginas.length;
    }
    function trecho(txt) {
        return esc(txt).replace(/\[\[/g, '<mark>').replace(/\]\]/g, '</mark>');
    }
    /* Abre um painel lateral; em "ajustar à largura/página" a folha é recalculada para caber ao lado dele */
    function mostrarPainel(el) {
        if (!el.hidden) return;
        // um painel lateral por vez à direita (resultados, comentários, ajuda; entrega 7: sumário e leitura, classe .vz-painel)
        document.querySelectorAll('.vz-resultados, .vz-ajuda, .vz-comentarios, .vz-painel').forEach(function (x) { if (x !== el) x.hidden = true; });
        el.hidden = false;
        if (modo !== 'pct' && doc) redesenhar();
    }
    function esconderPainel(el) {
        if (el.hidden) return;
        el.hidden = true;
        if (modo !== 'pct' && doc) redesenhar();
    }
    function itemResultado(r) {
        var li = document.createElement('li'), b = document.createElement('button');
        b.type = 'button'; b.setAttribute('data-res', r.pagina);
        b.innerHTML = '<span class="vz-res-pag">' + esc((T.pagina || 'Página') + ' ' + r.pagina) + ' · ' + esc(fmt(T.ocorrencias, { n: r.ocorrencias })) + '</span>' + trecho(r.trecho);
        li.appendChild(b); return li;
    }
    function infoTotal(totalOc, paginas) {
        return totalOc === 0 ? T.nenhum : (totalOc === 1 ? T.total1 : fmt(T.total, { n: totalOc.toLocaleString(), p: paginas.toLocaleString() }));
    }
    function buscarServidor(termo, inicio) {
        var url = U.buscar + '&q=' + encodeURIComponent(termo) + '&inicio=' + inicio + '&limite=50';
        return json(url).then(function (r) {
            if (!r || !r.pronto) return false;
            if (termo !== busca.termo) return true;
            busca.servidor = true;
            if (inicio === 0) { busca.paginas = r.todas || []; listaRes.innerHTML = ''; busca.ocorrencias = {}; }
            (r.resultados || []).forEach(function (x) { busca.ocorrencias[x.pagina] = x.ocorrencias; listaRes.appendChild(itemResultado(x)); });
            busca.inicio = inicio + (r.resultados || []).length; busca.mais = !!r.mais; maisRes.hidden = !busca.mais;
            infoRes.textContent = infoTotal(r.total || 0, r.paginas || 0);
            infoBusca.textContent = infoRes.textContent;
            mostrarPainel(painelRes);
            pintarMiniResultados();
            if (inicio === 0) { botoesOcorrencia(); if (busca.paginas.length && !buscar.silencioso) irOcorrencia(0); else remarcarVisiveis(); buscar.silencioso = false; }
            return true;
        }).catch(function () { return false; });
    }
    function buscarLocal(termo) {
        var cancelado = false, p = 1, totalOc = 0;
        busca.servidor = false; busca.paginas = []; busca.ocorrencias = {}; listaRes.innerHTML = '';
        busca.cancelar = function () { cancelado = true; };
        mostrarPainel(painelRes);
        infoRes.innerHTML = esc(T.busca_local) + ' <button type="button" class="vz-btn vz-btn-sm" data-vz="cancelar-busca">' + esc(T.cancelar) + '</button>';
        function passo() {
            if (cancelado || termo !== busca.termo) return;
            infoBusca.textContent = fmt(T.procurando, { i: p, n: total });
            textoDaPagina(p).then(function (tc) {
                if (cancelado || termo !== busca.termo) return;
                var original = tc.items.map(function (i) { return i.str || ''; }).join(' ').replace(/\s+/g, ' '), s = dobrar(original), n = 0, i = 0, primeira = -1;
                while ((i = s.indexOf(busca.dobrado, i)) >= 0) { if (primeira < 0) primeira = i; n++; i += busca.dobrado.length; }
                if (n) {
                    totalOc += n; busca.paginas.push(p); busca.ocorrencias[p] = n;
                    var ini = Math.max(0, primeira - 70), tam = busca.dobrado.length;
                    listaRes.appendChild(itemResultado({ pagina: p, ocorrencias: n, trecho: (ini > 0 ? '…' : '') + original.slice(ini, primeira) + '[[' + original.substr(primeira, tam) + ']]' + original.substr(primeira + tam, 90) }));
                    if (busca.paginas.length === 1) { irOcorrencia(0); }
                    botoesOcorrencia();
                } else busca.ocorrencias[p] = 0;
                p++;
                if (p <= total) { (p % 5 ? passo : function () { setTimeout(passo, 0); })(); }
                else { busca.cancelar = null; infoRes.textContent = infoTotal(totalOc, busca.paginas.length); infoBusca.textContent = infoRes.textContent; pintarMiniResultados(); }
            }).catch(function () { p++; if (p <= total) setTimeout(passo, 0); });
        }
        passo();
    }
    function buscar() {
        var termo = String(campoBusca.value || '').trim().replace(/\s+/g, ' ');
        if (termo.length < 2) { limparBusca(); painelRes.hidden = true; return; }
        if (termo === busca.termo && busca.paginas.length) { irOcorrencia(busca.pos + 1); return; }
        if (busca.cancelar) busca.cancelar();
        busca = { termo: termo, dobrado: dobrar(termo), paginas: [], pos: -1, servidor: false, inicio: 0, mais: false, cancelar: null, ocorrencias: {} };
        infoBusca.textContent = '…';
        (meta ? buscarServidor(termo, 0) : Promise.resolve(false)).then(function (feito) {
            if (!feito && termo === busca.termo && doc) buscarLocal(termo);
        });
    }
    function irOcorrencia(i) {
        if (!busca.paginas.length) return;
        busca.pos = (i + busca.paginas.length) % busca.paginas.length;
        var p = busca.paginas[busca.pos];
        marcar.rolar = p;
        irPara(p);
        listaRes.querySelectorAll('button.vz-ativa').forEach(function (b) { b.classList.remove('vz-ativa'); });
        var b = listaRes.querySelector('[data-res="' + p + '"]');
        if (b) { b.classList.add('vz-ativa'); if (b.offsetTop < painelRes.scrollTop + 60 || b.offsetTop > painelRes.scrollTop + painelRes.clientHeight - 40) painelRes.scrollTop = b.offsetTop - 80; }
        $('[data-vz="ocorrencia-anterior"]').disabled = busca.paginas.length < 2;
        remarcarVisiveis();
    }
    formBusca.addEventListener('submit', function (e) { e.preventDefault(); buscar(); });
    campoBusca.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); if (e.shiftKey) irOcorrencia(busca.pos - 1); else buscar(); }
        if (e.key === 'Escape') { campoBusca.value = ''; limparBusca(); painelRes.hidden = true; }
    });
    campoBusca.addEventListener('search', function () { if (!campoBusca.value) { limparBusca(); painelRes.hidden = true; } });
    listaRes.addEventListener('click', function (e) {
        var b = e.target.closest('[data-res]'); if (!b) return;
        var i = busca.paginas.indexOf(Number(b.getAttribute('data-res')));
        if (i >= 0) irOcorrencia(i);
    });

    // ------------------------------------------------------------------ impressão, link, tela cheia, ajuda
    var urlPdf = '';
    function imprimir(src) {
        // cópia controlada (migração 441): o módulo copias.js gera o PDF no servidor e chama de volta com o endereço dele
        if (typeof src !== 'string' && window.VZCopia && window.VZCopia.imprimir()) return;
        var alvo = typeof src === 'string' ? src : urlPdf;
        if (!VZ.baixar || !alvo) return;
        var fr = $('#vz-imprimir');
        if (fr) fr.remove();
        fr = document.createElement('iframe');
        fr.id = 'vz-imprimir'; fr.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';
        fr.src = alvo;
        fr.onload = function () {
            setTimeout(function () {
                try { fr.contentWindow.focus(); fr.contentWindow.print(); }
                catch (e) { window.open(alvo, '_blank', 'noopener'); }
            }, 400);
        };
        document.body.appendChild(fr);
    }
    function copiar(texto) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(texto);
        var t = document.createElement('textarea'); t.value = texto; t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); } catch (e) { /* */ }
        t.remove(); return Promise.resolve();
    }
    function abrirAjuda() {
        var painel = $('[data-vz-ajuda]');
        if (!painel.hidden) { painel.hidden = true; if (modo !== 'pct' && doc) redesenhar(); return; }
        mostrarPainel(painel);
        var texto = $('[data-vz-ajuda-texto]');
        if (texto.getAttribute('data-ok')) return;
        texto.innerHTML = '<span class="vz-girando"></span>';
        json(U.ajuda).then(function (r) {
            texto.setAttribute('data-ok', '1');
            if (r && r.html) { texto.innerHTML = r.html; if (r.titulo) $('[data-vz-ajuda-titulo]').textContent = r.titulo; }
            else texto.textContent = T.sem_ajuda;
        }).catch(function () { texto.textContent = T.sem_ajuda; });
    }

    // ------------------------------------------------------------------ botões
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-vz]');
        if (!b || b.tagName === 'A') return;
        var acao = b.getAttribute('data-vz'), i;
        switch (acao) {
            case 'anterior': irPara(paginaAtual - 1); break;
            case 'proxima': irPara(paginaAtual + 1); break;
            case 'mais':
                for (i = 0; i < NIVEIS.length && NIVEIS[i] <= pct; i++);
                modo = 'pct'; pct = NIVEIS[Math.min(i, NIVEIS.length - 1)]; redesenhar(); break;
            case 'menos':
                for (i = NIVEIS.length - 1; i >= 0 && NIVEIS[i] >= pct; i--);
                modo = 'pct'; pct = NIVEIS[Math.max(i, 0)]; redesenhar(); break;
            case 'largura': modo = 'largura'; redesenhar(); break;
            case 'inteira': modo = 'inteira'; redesenhar(); break;
            case 'girar': giro = (giro + 90) % 360; redesenhar(); break;
            case 'miniaturas': {
                var lat = $('[data-vz-lateral]');
                lat.hidden = !lat.hidden; b.setAttribute('aria-pressed', String(!lat.hidden));
                if (!lat.hidden) { montarMiniaturas(); marcarMiniAtiva(); }
                if (modo !== 'pct') redesenhar();
                break;
            }
            case 'ocorrencia-proxima': irOcorrencia(busca.pos + 1); break;
            case 'ocorrencia-anterior': irOcorrencia(busca.pos - 1); break;
            case 'mais-resultados': if (busca.servidor && busca.mais) buscarServidor(busca.termo, busca.inicio); break;
            case 'cancelar-busca': if (busca.cancelar) { busca.cancelar(); busca.cancelar = null; infoRes.textContent = T.cancelada; infoBusca.textContent = ''; } break;
            case 'fechar-resultados': painelRes.hidden = true; if (modo !== 'pct') redesenhar(); break;
            case 'fechar-ajuda': $('[data-vz-ajuda]').hidden = true; if (modo !== 'pct') redesenhar(); break;
            case 'ajuda': abrirAjuda(); break;
            case 'imprimir': imprimir(); break;
            case 'link': {
                var url = new URL(U.proprio, location.href); url.searchParams.set('p', paginaAtual);
                copiar(url.href).then(function () { aviso(fmt(T.link_copiado, { n: paginaAtual })); });
                break;
            }
            case 'tela-cheia':
                try {
                    if (document.fullscreenElement) document.exitFullscreen();
                    else document.documentElement.requestFullscreen().catch(function () { /* iframe sem permissão */ });
                } catch (er) { /* */ }
                break;
        }
    });
    var campoPagina = $('[data-vz-pagina]');
    campoPagina.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); irPara(campoPagina.value); campoPagina.blur(); } });
    campoPagina.addEventListener('focus', function () { campoPagina.select(); });
    campoPagina.addEventListener('blur', function () { campoPagina.value = paginaAtual; });
    var redimensionando = 0;
    window.addEventListener('resize', function () {
        clearTimeout(redimensionando);
        redimensionando = setTimeout(function () { if (modo !== 'pct' && doc) redesenhar(); else centralizar(); }, 200);
    });

    // ------------------------------------------------------------------ preparo no servidor (tamanhos, miniaturas, índice)
    var tentativasIndice = 0;
    function acompanharIndice() {
        json(U.indice).then(function (r) {
            if (r && r.pronto) {
                meta = r;
                if (Array.isArray(r.tamanhos) && r.tamanhos.length) {
                    r.tamanhos.forEach(function (t, i) { if (!desenhadas[i + 1]) tamanhos[i] = t; });
                    if (doc && folhas.length) { var p = paginaAtual; dimensionar(); irPara(p, true); }
                }
                var ocr = r.ocr || null, lidasAntes = acompanharIndice.lidas || 0;
                if (ocr && ocr.pendente) {
                    // entrega 6: o serviço está lendo as páginas escaneadas (OCR); acompanha e refaz a busca com o que já foi lido
                    aviso(fmt(T.ocr_lendo, { f: ocr.feitas, t: ocr.total }), true); acompanharIndice.mostrando = true;
                    setTimeout(acompanharIndice, 15000);
                } else if (ocr && ocr.paginas && ocr.paginas.length && !acompanharIndice.avisouOcr) {
                    acompanharIndice.avisouOcr = true; aviso(fmt(T.ocr_pronto, { n: ocr.paginas.length }));
                } else if (r.sem_texto > 0 && !acompanharIndice.avisouOcr) aviso(fmt(T.sem_texto, { n: r.sem_texto }));
                else if (!$('[data-vz-aviso]').hidden && acompanharIndice.mostrando) aviso('');
                if (!(ocr && ocr.pendente)) acompanharIndice.mostrando = false;
                acompanharIndice.lidas = ocr ? (ocr.paginas || []).length : 0;
                // busca local em andamento: troca pela do servidor (mais rápida e completa); com páginas novas lidas por OCR, refaz
                if (busca.termo && (!busca.servidor || acompanharIndice.lidas > lidasAntes)) { var t = busca.termo; buscar.silencioso = busca.servidor; busca.termo = ''; campoBusca.value = t; buscar(); }
                else if (acompanharIndice.lidas > lidasAntes) remarcarVisiveis();
                return;
            }
            if (r && (r.status === 'ERRO' || r.status === 'INDISPONIVEL')) return; // sem preparo: tudo continua funcionando aqui
            if (r && r.progresso && r.progresso.total > 150) { aviso(fmt(T.preparando_indice, { f: r.progresso.feitas, t: r.progresso.total }), true); acompanharIndice.mostrando = true; }
            if (++tentativasIndice < 400) setTimeout(acompanharIndice, tentativasIndice < 10 ? 2000 : 5000);
        }).catch(function () { if (++tentativasIndice < 400) setTimeout(acompanharIndice, 8000); });
    }

    // ------------------------------------------------------------------ abertura
    function urlDoPdf() {
        if (VZ.formato === 'pdf') return Promise.resolve(U.ver);
        var inicio = Date.now();
        return new Promise(function (ok, erro) {
            (function consultar() {
                json(U.estado_previa).then(function (r) {
                    if (!r || r.ok === false) return erro(new Error((r && r.message) || T.erro_conversao));
                    if (r.pronto) { if (r.alvo !== 'pdf') return erro(new Error(T.erro)); if (!r.original) { $('[data-vz-faixa]').hidden = false; $('[data-vz-faixa]').textContent = ($('[data-vz-faixa]').textContent ? $('[data-vz-faixa]').textContent + ' ' : '') + T.previa_office; } return ok(r.url); }
                    if (r.status === 'ERRO') return erro(new Error(T.erro_conversao + (r.erro ? ' ' + r.erro : '')));
                    var txt = esc(T.convertendo) + (r.na_frente > 0 ? '<br>' + esc(fmt(T.fila, { n: r.na_frente })) : '');
                    if (Date.now() - inicio > 120000) txt += '<br>' + esc(T.parado);
                    mensagem('<span><span class="vz-girando"></span> ' + txt + '</span>');
                    setTimeout(consultar, 3000);
                }).catch(function () { setTimeout(consultar, 5000); });
            })();
        });
    }
    /* Lê o PDF só por faixas (Range): o primeiro pedido traz os primeiros 256 KB e o tamanho do arquivo; daí em diante o
       PDF.js pede só os pedaços de que precisa (PDFDataRangeTransport). Evita o pedido "inteiro" que o PDF.js faz por padrão
       antes de passar para as faixas (nos testes, baixava o arquivo quase todo antes de cancelar). */
    var BLOCO = 262144;
    function faixa(url, ini, fim) {
        return fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Range: 'bytes=' + ini + '-' + (fim - 1) } });
    }
    function abrirPorFaixas(url) {
        var opcoes = { disableAutoFetch: true, rangeChunkSize: BLOCO, isEvalSupported: false };
        return faixa(url, 0, BLOCO).then(function (r) {
            if (!r.ok) throw new Error(T.erro);
            var cr = r.headers.get('Content-Range') || '', m = /\/(\d+)\s*$/.exec(cr);
            return r.arrayBuffer().then(function (buf) {
                var dados = new Uint8Array(buf);
                // Servidor sem faixas (200) ou arquivo menor que um bloco: já veio inteiro
                if (r.status !== 206 || !m || Number(m[1]) <= dados.length) return lib.getDocument(Object.assign({ data: dados }, opcoes)).promise;
                var tamanho = Number(m[1]);
                var transporte = new lib.PDFDataRangeTransport(tamanho, dados);
                transporte.requestDataRange = function (ini, fim) {
                    faixa(url, ini, fim).then(function (x) { return x.arrayBuffer(); })
                        .then(function (b) { transporte.onDataRange(ini, new Uint8Array(b)); })
                        .catch(function (e) { console.warn('faixa', ini, fim, e); });
                };
                return lib.getDocument(Object.assign({ range: transporte, length: tamanho }, opcoes)).promise;
            });
        });
    }
    function abrir() {
        if (!lib) { mensagem(esc(T.erro), true); return; }
        lib.GlobalWorkerOptions.workerSrc = '../assets/vendor/pdfjs/pdf.worker.min.js?v=2';
        acompanharIndice();
        urlDoPdf().then(function (url) {
            urlPdf = new URL(url, location.href).href;
            return abrirPorFaixas(urlPdf);
        }).then(function (d) {
            doc = d; total = d.numPages;
            $('[data-vz-total]').textContent = total.toLocaleString();
            return d.getPage(Math.min(total, Math.max(1, VZ.pagina || 1))).then(function (pg) {
                var v = pg.getViewport({ scale: 1 });
                var padrao = [v.width, v.height];
                for (var i = 0; i < total; i++) if (!tamanhos[i]) tamanhos[i] = padrao;
                paginaAtual = Math.min(total, Math.max(1, VZ.pagina || 1));
                mensagem(null);
                montarFolhas();
                irPara(paginaAtual);
                area.focus({ preventScroll: true });
            });
        }).catch(function (e) {
            mensagem(esc((e && e.message && e.message.indexOf(T.erro_conversao) === 0) ? e.message : T.erro), true);
        });
    }
    // Ponte para os módulos do visualizador (comentários e marcações: assets/js/visualizador/comentarios.js)
    window.VZApi = {
        folha: function (p) { return folhas[p - 1] || null; },
        total: function () { return total; },
        paginaAtual: function () { return paginaAtual; },
        giro: function () { return giro; },
        desenhada: function (p) { return !!desenhadas[p]; },
        irPara: irPara,
        mostrarPainel: mostrarPainel,
        esconderPainel: esconderPainel,
        imprimir: imprimir,
        aviso: aviso,
        abrirMiniaturas: function () { montarMiniaturas(); },
        area: area,
        // comparação de revisões (entrega 6, comparar.js): o documento aberto e a leitura por faixas para o outro
        doc: function () { return doc; },
        abrirPdf: function (url) { return abrirPorFaixas(new URL(url, location.href).href); },
        meta: function () { return meta; },
        dobrar: dobrar
    };
    abrir();
})();
