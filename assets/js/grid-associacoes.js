/* GreenPortal – Associações nos grids (05/12/2026).
   A mesma visão da Pesquisa de documentos dentro de qualquer grid do ManutencaoLegalCadastroGrid: uma seta à esquerda de
   cada linha abre, logo abaixo dela, tudo o que está ligado ao registro — registros e arquivos do negócio (ex.: documentos e
   treinamentos do funcionário, com os arquivos de cada um), as seções de vínculos do catálogo e os "pais" (ex.: o
   fornecedor do funcionário, que abre do mesmo jeito). Os dados vêm da Pesquisa de documentos (api/busca_documentos.php com
   grupo_tipo + grupo_chave + grid_menu), só quando a seta é aberta, e respeitam as permissões de cada transação.
   Configuração na tabela: data-grid-assoc='{"tipo":"funcionario","campo":"CODFUNCIONARIO","menu":"...","extras":[{"tipo":"fornecedor","campo":"CODFORNECEDOR","rotulo":"Fornecedor"}],"textos":{...}}' */
(function () {
    'use strict';
    var host = (function () { try { return window.top || window; } catch (e) { return window; } })();
    var ICONE_TIPO = { licencas: 'bi-patch-check', controles: 'bi-file-earmark-text', requisitos: 'bi-journal-bookmark', treinamentos: 'bi-mortarboard',
        infraestrutura: 'bi-building', fornecedor: 'bi-truck', funcionario: 'bi-person-badge', fornecedorcriterios: 'bi-card-checklist',
        funcionariocriterios: 'bi-card-checklist', funcionariotreinamentos: 'bi-mortarboard',
        naoconformidade: 'bi-exclamation-octagon', ncocorrencia: 'bi-folder2-open', ncanalise: 'bi-folder2-open', ncplano: 'bi-list-check' };
    var ICONE_ARQ = { pdf: 'bi-file-earmark-pdf text-danger', jpg: 'bi-file-earmark-image', jpeg: 'bi-file-earmark-image', png: 'bi-file-earmark-image', gif: 'bi-file-earmark-image',
        doc: 'bi-file-earmark-word text-primary', docx: 'bi-file-earmark-word text-primary', xls: 'bi-file-earmark-excel text-success', xlsx: 'bi-file-earmark-excel text-success',
        csv: 'bi-filetype-csv', txt: 'bi-file-earmark-text', zip: 'bi-file-earmark-zip', rar: 'bi-file-earmark-zip', dwg: 'bi-rulers', tif: 'bi-file-earmark-image', tiff: 'bi-file-earmark-image' };

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function data(v) { if (!v) return ''; var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v)); return m ? m[3] + '/' + m[2] + '/' + m[1] : String(v); }
    // os links da Pesquisa vêm a partir da raiz da aplicação ("/principal/..."): prefixa a base do portal (ex.: /greenportal)
    var base = (function () { try { return String(host.greenPortalBaseUrl || ''); } catch (e) { return ''; } })();
    function abs(u) { u = String(u || ''); if (u.charAt(0) === '/' && u.charAt(1) !== '/' && base && u.indexOf(base + '/') !== 0) u = base + u; try { return new URL(u, window.location.href).toString(); } catch (e) { return u; } }

    function iniciar(tabela) {
        if (tabela.__gridAssoc) return;
        var cfg; try { cfg = JSON.parse(tabela.getAttribute('data-grid-assoc') || '{}'); } catch (e) { return; }
        cfg.extras = cfg.extras || [];
        if (!(cfg.tipo && cfg.campo) && !cfg.extras.length) return;
        tabela.__gridAssoc = 1;
        var T = cfg.textos || {}, cache = {};
        var tipoNome = function (t) { return T['tipo.' + t] || t; };

        // coluna da seta (sem data-column: não entra em filtros, ordenação, colunas nem exportação)
        var thr = tabela.querySelector('thead tr');
        if (thr && !thr.querySelector('.ga-col')) { var th = document.createElement('th'); th.className = 'ga-col'; thr.insertBefore(th, thr.firstChild); }
        var colunas = function () { return (thr ? thr.children.length : 1); };

        function valorCampo(tr, campo) {
            if (campo === cfg.primario) return tr.getAttribute('data-key') || '';
            var td = tr.querySelector('td[data-column="' + campo + '"]'); if (!td) return '';
            var c = td.querySelector('select, input:not([type="hidden"]), textarea') || td.querySelector('input');
            var v = c ? c.value : td.textContent;
            return String(v || '').trim();
        }
        var proprio = false; // mudanças feitas por este módulo não reprocessam a grade
        function preparar() {
            proprio = true;
            try { prepararLinhas(); } finally { setTimeout(function () { proprio = false; }, 0); }
        }
        function prepararLinhas() {
            Array.prototype.forEach.call(tabela.querySelectorAll('tbody > tr[data-row]'), function (tr) {
                if (tr.querySelector(':scope > td.ga-col')) return;
                var td = document.createElement('td'); td.className = 'ga-col';
                // seta quando a linha tem a chave do próprio negócio ou de algum negócio ligado (extras)
                var chave = cfg.tipo && cfg.campo ? valorCampo(tr, cfg.campo) : '';
                if (!chave) cfg.extras.some(function (x) { var v = valorCampo(tr, x.campo); if (v && v !== '0') { chave = v; return true; } return false; });
                if (chave && chave !== '0' && !/^novo_/.test(tr.getAttribute('data-key') || '')) td.innerHTML = '<button type="button" class="ga-seta" aria-expanded="false" title="' + esc(T.ver) + '" aria-label="' + esc(T.ver) + '"' + (cfg.popup ? ' style="visibility:hidden"' : '') + '><i class="bi bi-chevron-right"></i></button>';
                tr.insertBefore(td, tr.firstChild);
            });
            if (cfg.popup) contarPopup();
        }
        // 08/12/2026 (Requisitos legais): cfg.popup = a seta abre um popup com todos os relacionamentos do registro, e só aparece
        // quando há algo relacionado — cfg.contagem = {url, campos}: uma chamada para as linhas da página (pares chave:campo1:campo2)
        var qtdCache = {};
        function aplicarQtd(tr) {
            var bt = tr.querySelector('td.ga-col .ga-seta'), k = tr.getAttribute('data-key'); if (!bt || !(k in qtdCache)) return;
            var n = qtdCache[k];
            if (n > 0) { bt.style.visibility = ''; bt.title = (T.relacionados || T.ver || '') + ' (' + n + ')'; bt.setAttribute('aria-label', bt.title); }
            else bt.remove();
        }
        function contarPopup() {
            var faltam = [], pares = [];
            Array.prototype.forEach.call(tabela.querySelectorAll('tbody > tr[data-row]'), function (tr) {
                var k = tr.getAttribute('data-key'); if (!k || !tr.querySelector('td.ga-col .ga-seta')) return;
                if (k in qtdCache) { aplicarQtd(tr); return; }
                var vals = ((cfg.contagem && cfg.contagem.campos) || []).map(function (c) { return valorCampo(tr, c); });
                if (vals.some(function (v) { return !/^\d+$/.test(v); })) return;
                faltam.push(tr); pares.push([k].concat(vals).join(':'));
            });
            if (!pares.length || !cfg.contagem || !cfg.contagem.url) return;
            fetch(cfg.contagem.url + (cfg.contagem.url.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams({ acao: 'qtd', pares: pares.join(',') }).toString(), { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); }).then(function (j) {
                    if (!j || !j.ok) return;
                    Object.keys(j.qtd || {}).forEach(function (k) { qtdCache[k] = Number(j.qtd[k]) || 0; });
                    proprio = true; try { faltam.forEach(aplicarQtd); } finally { setTimeout(function () { proprio = false; }, 0); }
                }).catch(function () { faltam.forEach(function (tr) { var bt = tr.querySelector('td.ga-col .ga-seta'); if (bt) bt.style.visibility = ''; }); });
        }
        function abrirPopup(tr) {
            var p = {}; ((cfg.popup && cfg.popup.campos) || []).forEach(function (c) { p[c[0]] = valorCampo(tr, c[1]); });
            var cod = cfg.popup.titulo_campo ? valorCampo(tr, cfg.popup.titulo_campo) : '';
            var titulo = (T.relacionados || T.ver || '') + (cod ? ' — ' + cod : '');
            var url = abs(cfg.popup.url + (cfg.popup.url.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams(p).toString());
            try {
                var h = host;
                if (h.GreenPortalPopups && h.jQuery) { h.GreenPortalPopups.transacao({ titulo: titulo, conteudo: h.jQuery('<iframe>', { title: titulo, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url) }); return; }
            } catch (e) {}
            window.open(url, '_blank');
            // associações abertas seguem a linha do registro (ordenação, filtros, paginação); sem a linha, saem
            Array.prototype.forEach.call(tabela.querySelectorAll('tbody > tr.ga-linha'), function (l) {
                var pai = null, k = l.getAttribute('data-pai');
                Array.prototype.some.call(l.parentNode.children, function (r) { if (r.hasAttribute('data-row') && r.getAttribute('data-key') === k) { pai = r; return true; } return false; });
                if (!pai) { l.remove(); return; }
                if (pai.nextElementSibling !== l) pai.parentNode.insertBefore(l, pai.nextSibling);
                l.hidden = pai.hidden || pai.style.display === 'none';
                var bt = pai.querySelector('td.ga-col .ga-seta'); if (bt) bt.setAttribute('aria-expanded', 'true'); pai.classList.add('ga-aberta');
            });
        }

        function buscar(tipo, chave) {
            var k = tipo + ':' + chave;
            if (cache[k]) return cache[k];
            // 06/12/2026: cfg.endpoint = fonte própria do grid (ex.: não conformidades: api/nc_associacoes.php), no mesmo formato da Pesquisa
            var u = cfg.endpoint && tipo === cfg.tipo ? cfg.endpoint + (cfg.endpoint.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams({ tipo: tipo, chave: chave }).toString()
                : 'api/busca_documentos.php?' + new URLSearchParams({ grupo_tipo: tipo, grupo_chave: chave, grid_menu: cfg.menu || '', por_pagina: 10, sentido: 0 }).toString();
            cache[k] = fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
                if (!j || j.ok === false) throw new Error((j && j.message) || T.erro);
                return (j.grupos || [])[0] || null;
            });
            cache[k].catch(function () { delete cache[k]; });
            return cache[k];
        }

        var itens = [];
        function linhaItem(it, nivel) {
            var i = itens.push(it) - 1, ext = String(it.formato || it.arquivo.split('.').pop() || '').toLowerCase();
            var icone = it.item === 'ARQUIVO' ? (ICONE_ARQ[ext] || 'bi-file-earmark') : (it.icone || ICONE_TIPO[it.tipo] || 'bi-card-text');
            var titulo = it.item === 'ARQUIVO' ? (it.titulo || '') : (it.descricao || it.titulo || '');
            return '<tr class="ga-item ga-nivel-' + nivel + '" data-i="' + i + '" tabindex="0">'
                + '<td class="ga-nome" title="' + esc(it.nome) + '"><i class="bi ' + icone + ' ga-icone" aria-hidden="true"></i><a href="#" data-ga-acao="padrao" data-i="' + i + '">' + esc(it.nome) + '</a></td>'
                + '<td class="ga-titulo" title="' + esc(titulo) + '">' + esc(titulo) + '</td>'
                + '<td class="ga-tipo">' + esc(it.tipo_nome || tipoNome(it.tipo)) + (it.item === 'ARQUIVO' ? ' <span class="ga-formato">' + esc(ext.toUpperCase()) + '</span>' : '') + '</td>'
                + '<td>' + (it.situacao ? '<span class="ga-sit"><i class="ga-cor ga-cor-' + esc(it.cor || 'sem-situacao') + '"></i>' + esc(it.situacao) + '</span>' : '<span class="text-muted">—</span>') + '</td>'
                + '<td class="ga-unidade" title="' + esc(it.unidade || '') + '">' + esc(it.unidade || '') + '</td>'
                + '<td class="ga-resp" title="' + esc(it.responsavel || '') + '">' + esc(it.responsavel || '') + '</td>'
                + '<td>' + esc(data(it.validade)) + '</td><td>' + esc(data(it.modificado)) + '</td>'
                + '<td class="ga-acoes"><button type="button" class="btn btn-sm btn-link" data-ga-menu data-i="' + i + '" title="' + esc(T.acoes) + '" aria-label="' + esc(T.acoes) + '"><i class="bi bi-three-dots-vertical"></i></button></td></tr>';
        }
        function cabecalho() {
            return '<thead><tr><th>' + esc(T.c_nome) + '</th><th>' + esc(T.c_titulo) + '</th><th>' + esc(T.c_tipo) + '</th><th>' + esc(T.c_situacao) + '</th><th>' + esc(T.c_unidade) + '</th><th>'
                + esc(T.c_responsavel) + '</th><th>' + esc(T.c_validade) + '</th><th>' + esc(T.c_modificado) + '</th><th></th></tr></thead>';
        }
        function secao(icone, texto, n) { return '<tr class="ga-secao"><td colspan="9"><i class="bi ' + icone + '"></i> ' + esc(texto) + (n != null ? ' (' + n + ')' : '') + '</td></tr>'; }
        function montarGrupo(g) {
            if (!g) return '';
            var h = '', it = g.itens || [], total = it.length && it[0].total_grupo ? it[0].total_grupo : it.length;
            if (it.length) {
                h += secao(ICONE_TIPO[g.tipo] === 'bi-person-badge' || g.tipo === 'fornecedor' ? 'bi-card-checklist' : 'bi-collection', g.tipo === 'funcionario' || g.tipo === 'fornecedor' ? T.docs_treinamentos : T.itens, total);
                var temArquivo = it.some(function (x) { return x.item === 'ARQUIVO'; }) && it.some(function (x) { return x.item === 'REGISTRO'; });
                it.forEach(function (x) { h += linhaItem(x, temArquivo && x.item === 'ARQUIVO' ? 2 : 1); });
                if (total > it.length) h += '<tr class="ga-mais"><td colspan="9"><a href="#" data-ga-pesquisa="' + esc(g.tipo) + '|' + esc(g.chave) + '|' + esc(g.nome || '') + '">' + esc((T.mais || '').replace('{n}', total - it.length)) + '</a></td></tr>';
            }
            (g.secoes || []).forEach(function (s) {
                h += secao(s.icone || 'bi-link-45deg', s.rotulo, s.total);
                (s.itens || []).forEach(function (x) { h += linhaItem(x, 1); });
            });
            return h;
        }
        function montarExtras(tr) {
            var h = '';
            (cfg.extras || []).forEach(function (x, n) {
                var chave = valorCampo(tr, x.campo);
                if (!chave || chave === '0') return;
                // nome do negócio ligado: 1ª coluna da lista com texto (lista: o texto da opção escolhida; campo: o valor)
                var nomeTd = '';
                String(x.nome_campo || '').split(',').some(function (col) {
                    var tdN = col ? tr.querySelector('td[data-column="' + col + '"]') : null; if (!tdN) return false;
                    var sel = tdN.querySelector('select'), inp = tdN.querySelector('input:not([type="hidden"]), textarea');
                    var v = sel ? ((sel.options[sel.selectedIndex] || {}).text || '') : (col === x.campo ? '' : (inp ? inp.value : tdN.textContent));
                    nomeTd = String(v || '').trim(); return nomeTd !== '';
                });
                h += '<tr class="ga-extra" data-ga-extra="' + n + '" data-tipo="' + esc(x.tipo) + '" data-chave="' + esc(chave) + '"><td colspan="9">'
                    + '<button type="button" class="ga-seta ga-seta-extra" aria-expanded="false"><i class="bi bi-chevron-right"></i></button> <i class="bi ' + (ICONE_TIPO[x.tipo] || 'bi-link-45deg') + '"></i> '
                    + '<b>' + esc(x.rotulo || tipoNome(x.tipo)) + '</b><span class="ga-extra-nome">' + esc(String(nomeTd || '').trim()) + '</span></td></tr>';
            });
            return h;
        }

        function abrirLinha(tr, forcar) {
            var bt = tr.querySelector('td.ga-col .ga-seta'); if (!bt) return;
            var key = tr.getAttribute('data-key'), prox = tr.nextElementSibling, aberto = prox && prox.classList.contains('ga-linha');
            if (aberto && forcar !== true) { prox.remove(); bt.setAttribute('aria-expanded', 'false'); tr.classList.remove('ga-aberta'); return; }
            if (aberto) return;
            bt.setAttribute('aria-expanded', 'true'); tr.classList.add('ga-aberta');
            var l = document.createElement('tr'); l.className = 'ga-linha'; l.setAttribute('data-pai', key);
            l.innerHTML = '<td colspan="' + colunas() + '"><div class="ga-caixa"><div class="ga-carregando"><span class="spinner-border spinner-border-sm"></span> ' + esc(T.carregando) + '</div></div></td>';
            tr.parentNode.insertBefore(l, tr.nextSibling);
            var caixa = l.querySelector('.ga-caixa');
            var chavePropria = cfg.tipo && cfg.campo ? valorCampo(tr, cfg.campo) : '';
            (chavePropria && chavePropria !== '0' ? buscar(cfg.tipo, chavePropria) : Promise.resolve(null)).then(function (g) {
                var corpo = montarGrupo(g) + montarExtras(tr);
                caixa.innerHTML = corpo ? '<div class="ga-rolagem"><table class="ga-tab">' + cabecalho() + '<tbody>' + corpo + '</tbody></table></div>' : '<div class="ga-vazio">' + esc(T.vazio) + '</div>';
                // só os negócios ligados (sem itens do próprio registro): já abre o primeiro
                var extras = caixa.querySelectorAll('tr.ga-extra');
                if (extras.length && !caixa.querySelector('tr.ga-item')) abrirExtra(extras[0]);
            }).catch(function (e) { caixa.innerHTML = '<div class="ga-vazio text-danger">' + esc(e.message || T.erro) + '</div>'; });
        }
        // 06/12/2026: a seta também seleciona a linha (como o clique na linha): a barra de etapas do fluxo, o PDF e os demais
        // botões que dependem da linha selecionada acompanham
        function selecionar(tr) {
            if (!tr || tr.classList.contains('selected')) return;
            try { if (window.jQuery) { window.jQuery(tr).trigger('click'); return; } } catch (x) { /* */ }
            Array.prototype.forEach.call(tabela.querySelectorAll('tbody > tr.selected'), function (o) { o.classList.remove('selected'); });
            tr.classList.add('selected');
        }
        function abrirExtra(linha) {
            var bt = linha.querySelector('.ga-seta-extra'), aberto = bt.getAttribute('aria-expanded') === 'true';
            var filhos = []; var p = linha.nextElementSibling;
            while (p && p.getAttribute('data-ga-de') === linha.getAttribute('data-ga-extra')) { filhos.push(p); p = p.nextElementSibling; }
            if (aberto) { filhos.forEach(function (f) { f.remove(); }); bt.setAttribute('aria-expanded', 'false'); return; }
            bt.setAttribute('aria-expanded', 'true');
            var tmp = document.createElement('tbody'); tmp.innerHTML = '<tr class="ga-secao" data-ga-de="' + linha.getAttribute('data-ga-extra') + '"><td colspan="9"><span class="spinner-border spinner-border-sm"></span> ' + esc(T.carregando) + '</td></tr>';
            var carregando = tmp.firstChild; linha.parentNode.insertBefore(carregando, linha.nextSibling);
            buscar(linha.getAttribute('data-tipo'), linha.getAttribute('data-chave')).then(function (g) {
                var t = document.createElement('tbody'); t.innerHTML = montarGrupo(g) || '<tr class="ga-secao"><td colspan="9">' + esc(T.vazio) + '</td></tr>';
                var ref = carregando.nextSibling, de = linha.getAttribute('data-ga-extra');
                Array.prototype.slice.call(t.children).forEach(function (r) { r.setAttribute('data-ga-de', de); r.classList.add('ga-sub'); linha.parentNode.insertBefore(r, ref); });
                carregando.remove();
            }).catch(function (e) { carregando.querySelector('td').textContent = e.message || T.erro; });
        }

        // ---------------------------------------------------------------- ações dos itens
        function popup(titulo, url) {
            try {
                if (host.GreenPortalPopups && typeof host.GreenPortalPopups.transacao90 === 'function') { host.GreenPortalPopups.transacao90({ titulo: titulo, url: abs(url) }); return; }
            } catch (e) {}
            window.open(abs(url), '_blank');
        }
        function acao(nome, it) {
            if (!it) return;
            if (nome === 'padrao') nome = it.ver ? 'visualizar' : 'abrir';
            if (nome === 'abrir' && it.abrir) popup(tipoNome(it.tipo) + ' - ' + (it.item === 'ARQUIVO' ? (it.titulo || it.nome) : it.nome), it.abrir);
            else if (nome === 'visualizar' && it.ver) popup(it.nome, it.ver);
            else if (nome === 'arquivos' && it.arquivos) popup((T.arquivos || '') + ' - ' + (it.titulo || it.nome), it.arquivos);
            else if (nome === 'download' && it.baixar) { var a = document.createElement('a'); a.href = abs(it.baixar); a.setAttribute('download', it.arquivo || ''); document.body.appendChild(a); a.click(); a.remove(); }
            else if (nome === 'link') { var u = abs(it.ver || it.abrir || ''); try { navigator.clipboard.writeText(u); } catch (e) {} }
        }
        var menu = null;
        function fecharMenu() { if (menu) { menu.remove(); menu = null; } }
        function abrirMenu(it, x, y) {
            fecharMenu();
            var op = function (n, ic, txt, ok) { return ok ? '<button type="button" class="dropdown-item" data-ga-op="' + n + '"><i class="bi ' + ic + ' me-2"></i>' + esc(txt) + '</button>' : ''; };
            menu = document.createElement('div'); menu.className = 'dropdown-menu show ga-menu';
            menu.innerHTML = '<h6 class="dropdown-header">' + esc(it.item === 'ARQUIVO' ? it.nome : (it.nome || '')) + '</h6>'
                + op('abrir', 'bi-box-arrow-up-right', T.m_abrir, !!it.abrir) + op('visualizar', 'bi-eye', T.m_visualizar, !!it.ver) + op('arquivos', 'bi-folder2-open', T.m_arquivos, !!it.arquivos)
                + op('download', 'bi-download', T.m_download, !!it.baixar) + op('link', 'bi-link-45deg', T.m_link, !!(it.ver || it.abrir));
            document.body.appendChild(menu);
            menu.style.position = 'fixed'; menu.style.left = Math.min(x, window.innerWidth - menu.offsetWidth - 8) + 'px'; menu.style.top = Math.min(y, window.innerHeight - menu.offsetHeight - 8) + 'px';
            menu.addEventListener('click', function (e) { var b = e.target.closest('[data-ga-op]'); if (!b) return; var n = b.getAttribute('data-ga-op'); fecharMenu(); acao(n, it); });
        }
        document.addEventListener('click', function (e) { if (menu && !menu.contains(e.target)) fecharMenu(); }, true);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') fecharMenu(); });

        tabela.addEventListener('click', function (e) {
            var s = e.target.closest('td.ga-col .ga-seta'); if (s) { e.preventDefault(); e.stopPropagation(); var trS = s.closest('tr'); if (cfg.popup) { selecionar(trS); abrirPopup(trS); return; } abrirLinha(trS); selecionar(trS); return; }
            var t = e.target.closest('.ga-todos');
            if (t) {
                e.preventDefault(); e.stopPropagation();
                if (cfg.popup) return; // modo popup: não expande dentro do grid
                var abrir = !t.classList.contains('ga-todos-abertos'); t.classList.toggle('ga-todos-abertos', abrir);
                t.innerHTML = '<i class="bi ' + (abrir ? 'bi-chevron-double-up' : 'bi-chevron-double-down') + '"></i>';
                Array.prototype.forEach.call(tabela.querySelectorAll('tbody > tr[data-row]'), function (tr) {
                    if (tr.hidden || tr.style.display === 'none') return;
                    var aberto = tr.nextElementSibling && tr.nextElementSibling.classList.contains('ga-linha');
                    if (abrir && !aberto) abrirLinha(tr, true); else if (!abrir && aberto) abrirLinha(tr);
                });
                return;
            }
            var x = e.target.closest('.ga-extra'); if (x && e.target.closest('.ga-seta-extra, td')) { e.preventDefault(); e.stopPropagation(); abrirExtra(x); return; }
            var m = e.target.closest('[data-ga-menu]'); if (m) { e.preventDefault(); e.stopPropagation(); var r = m.getBoundingClientRect(); abrirMenu(itens[Number(m.getAttribute('data-i'))], r.left, r.bottom); return; }
            var a = e.target.closest('[data-ga-acao]'); if (a) { e.preventDefault(); e.stopPropagation(); acao(a.getAttribute('data-ga-acao'), itens[Number(a.getAttribute('data-i'))]); return; }
            var p = e.target.closest('[data-ga-pesquisa]');
            if (p) {
                e.preventDefault(); e.stopPropagation();
                var v = p.getAttribute('data-ga-pesquisa').split('|');
                var u = 'busca_documentos.php?' + new URLSearchParams({ grupo_tipo: v[0], grupo_chave: v[1], grupo_nome: v[2] || '' }).toString();
                try { if (typeof host.greenPortalOpenTab === 'function') { host.greenPortalOpenTab('menu-busca-' + v[0] + '-' + v[1], abs(u), T.pesquisa || 'Pesquisa'); return; } } catch (er) {}
                popup(T.pesquisa || '', u);
                return;
            }
            if (e.target.closest('tr.ga-linha')) e.stopPropagation(); // clique dentro das associações não seleciona a linha do grid
        }, true);
        tabela.addEventListener('dblclick', function (e) { var it = e.target.closest('tr.ga-item'); if (it) { e.preventDefault(); e.stopPropagation(); acao('padrao', itens[Number(it.getAttribute('data-i'))]); } }, true);
        tabela.addEventListener('contextmenu', function (e) { var it = e.target.closest('tr.ga-item'); if (it) { e.preventDefault(); e.stopPropagation(); abrirMenu(itens[Number(it.getAttribute('data-i'))], e.clientX, e.clientY); } }, true);

        preparar();
        // o tbody é trocado por AJAX ao filtrar / paginar (grid-pagination.js): sempre o tbody atual da tabela
        if (window.MutationObserver) {
            var t = null;
            new MutationObserver(function (lista) {
                if (proprio) return;
                // só interessam as linhas da própria grade (não o conteúdo das associações)
                var corpo = tabela.tBodies[0];
                if (!lista.some(function (m) { var a = m.target; return a === tabela || a === corpo || (a.parentNode === corpo && a.hasAttribute && a.hasAttribute('data-row')) || (a.closest && a.closest('tbody') === corpo && !a.closest('tr.ga-linha') && m.type === 'childList' && a.tagName === 'TR'); })) return;
                clearTimeout(t); t = setTimeout(preparar, 30);
            }).observe(tabela, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'hidden'] });
        }
    }

    function todos() { Array.prototype.forEach.call(document.querySelectorAll('table[data-grid-assoc]'), iniciar); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', todos); else todos();
})();
