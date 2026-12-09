/* GreenPortal – Configurações › Visualizador (SETUP_VISUALIZADOR, migração 440). Geral, carimbos e marcas d'água. */
(function () {
    'use strict';
    var S = window.SV || {}, T = S.textos || {}, D = null, aba = 'geral', atual = null, $ = function (s, r) { return (r || document).querySelector(s); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function msg(texto, erro) {
        var m = $('[data-sv-msg]'); m.hidden = !texto; m.textContent = texto || ''; m.className = 'sv-msg ' + (erro ? 'sv-erro' : 'sv-ok');
        clearTimeout(msg._t); if (texto && !erro) msg._t = setTimeout(function () { m.hidden = true; }, 3000);
    }
    function api(acao, corpo, qs) {
        var op = corpo ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': S.csrf }, body: JSON.stringify(Object.assign({ action: acao }, corpo)) } : {};
        return fetch(S.api + '?action=' + acao + (qs || ''), Object.assign({ credentials: 'same-origin' }, op)).then(function (r) {
            return r.json().catch(function () { return { ok: false, message: T.erro }; }).then(function (j) { if (!j.ok) { var e = new Error(j.message || T.erro); e.campo = j.campo; throw e; } return j; });
        });
    }
    function chave(ent) { return ent === 'MARCA' ? 'codmarca' : 'codcarimbo'; }
    function nivel(r) { var u = Number(r.codunidade || 0); return u ? (D.unidades[u] || ('#' + u)) : T.empresa; }

    // ------------------------------------------------------------------ geral
    function geral() {
        var pode = D.permissoes.editar, g = D.geral;
        $('[data-sv-geral]').innerHTML = [['NOVO_VISUALIZADOR', T.g_novo, T.g_novo_d], ['ALERTA_COMENTARIO', T.g_alerta, T.g_alerta_d], ['COPIA_CONTROLADA', T.g_copia, T.g_copia_d], ['COPIA_QR', T.g_qr, T.g_qr_d], ['LEITURA_EXIGE_FIM', T.g_leitura_fim, T.g_leitura_fim_d], ['LEITURA_NOVA_VERSAO', T.g_leitura_versao, T.g_leitura_versao_d], ['ASSINATURA_EXIGE_LEITURA', T.g_assin_leitura, T.g_assin_leitura_d]].map(function (x) {
            return '<label class="sv-chave"><span class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" data-sv-chave="' + x[0] + '"' + (g[x[0]] === '1' ? ' checked' : '') + (pode ? '' : ' disabled') + '></span>'
                + '<span><b>' + esc(x[1]) + '</b><small>' + esc(x[2]) + '</small></span></label>';
        }).join('')
            + '<div class="sv-chave sv-qrtipos"><span class="sv-icone-mini"><i class="bi bi-qr-code"></i></span><span style="flex:1"><b>' + esc(T.g_qr_tipos) + '</b><small>' + esc(T.g_qr_tipos_d) + '</small>'
            + grupo('qrtipos', D.tipos.map(function (t) { return [t, t]; }), marcados(g.COPIA_QR_TIPOS))
            + (pode ? '<button type="button" class="btn btn-sm btn-outline-success mt-2" data-sv-qrtipos>' + esc(T.g_qr_tipos_salvar) + '</button>' : '') + '</span></div>'
            + '<div class="sv-chave sv-original"><span class="sv-icone-mini"><i class="bi bi-file-earmark-lock"></i></span><span style="flex:1"><b>' + esc(T.g_original) + '</b><small>' + esc(T.g_original_d) + '</small>'
            + grupo('original', Object.keys(D.perfis).map(function (p) { return [p, D.perfis[p] + ' (' + p + ')']; }), marcados(g.ORIGINAL_PERFIS))
            + (pode ? '<button type="button" class="btn btn-sm btn-outline-success mt-2" data-sv-original>' + esc(T.g_original_salvar) + '</button>' : '') + '</span></div>'
            + (pode ? '' : '<p class="sv-aviso"><i class="bi bi-lock"></i> ' + esc(T.sem_editar) + '</p>');
        if (!pode) $('[data-sv-geral]').querySelectorAll('.sv-original input, .sv-qrtipos input').forEach(function (i) { i.disabled = true; });
    }
    // 09/12/2026: tipos de documento que levam o QR na cópia (vazio = todos)
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-sv-qrtipos]'); if (!b) return;
        var v = Array.prototype.map.call(document.querySelectorAll('.sv-qrtipos [data-grupo="qrtipos"] input:checked'), function (i) { return i.value; });
        b.disabled = true;
        api('geral', { chave: 'COPIA_QR_TIPOS', valor: v }).then(function (j) { D.geral.COPIA_QR_TIPOS = j.valor; msg(T.salvo); }).catch(function (er) { msg(er.message, true); }).then(function () { b.disabled = false; });
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-sv-original]'); if (!b) return;
        var v = Array.prototype.map.call(document.querySelectorAll('.sv-original [data-grupo="original"] input:checked'), function (i) { return i.value; });
        b.disabled = true;
        api('geral', { chave: 'ORIGINAL_PERFIS', valor: v }).then(function (j) { D.geral.ORIGINAL_PERFIS = j.valor; msg(T.salvo); }).catch(function (er) { msg(er.message, true); }).then(function () { b.disabled = false; });
    });
    document.addEventListener('change', function (e) {
        var c = e.target.closest('[data-sv-chave]'); if (!c) return;
        c.disabled = true;
        api('geral', { chave: c.getAttribute('data-sv-chave'), valor: c.checked ? 1 : 0 }).then(function () { D.geral[c.getAttribute('data-sv-chave')] = c.checked ? '1' : '0'; msg(T.salvo); })
            .catch(function (er) { c.checked = !c.checked; msg(er.message, true); }).then(function () { c.disabled = false; });
    });

    // ------------------------------------------------------------------ lista
    function itens() { return aba === 'MARCA' ? D.marcas : D.carimbos; }
    function lista() {
        var f = ($('[data-sv-busca]').value || '').toLowerCase(), k = chave(aba);
        var rows = itens().filter(function (r) { return !f || (r.codigo + ' ' + r.nome + ' ' + nivel(r)).toLowerCase().indexOf(f) >= 0; });
        rows.sort(function (a, b) { return (Number(a.codunidade || 0) - Number(b.codunidade || 0)) || (Number(a.ordem) - Number(b.ordem)) || String(a.nome).localeCompare(b.nome); });
        $('[data-sv-linhas]').innerHTML = rows.length ? rows.map(function (r) {
            return '<tr data-sv-item="' + r[k] + '" class="' + (atual && Number(atual[k]) === Number(r[k]) ? 'sv-sel ' : '') + (Number(r.ativo) ? '' : 'sv-inativo') + '" tabindex="0">'
                + '<td><span class="sv-cor" style="background:' + esc(r.cor) + '"></span>' + esc(r.codigo) + '</td><td>' + esc(r.nome) + (Number(r.ativo) ? '' : ' <small>(' + esc(T.inativo) + ')</small>') + '</td><td>' + esc(nivel(r)) + '</td><td class="sv-num">' + esc(r.versao) + '</td></tr>';
        }).join('') : '<tr><td colspan="4" class="sv-vazio">' + esc(T.vazio) + '</td></tr>';
        $('[data-sv-novo]').disabled = !D.permissoes.incluir;
    }
    $('[data-sv-busca]').addEventListener('input', lista);
    $('[data-sv-linhas]').addEventListener('click', function (e) { var tr = e.target.closest('[data-sv-item]'); if (tr) abrir(Number(tr.getAttribute('data-sv-item'))); });
    $('[data-sv-linhas]').addEventListener('keydown', function (e) { var tr = e.target.closest('[data-sv-item]'); if (tr && e.key === 'Enter') abrir(Number(tr.getAttribute('data-sv-item'))); });
    $('[data-sv-novo]').addEventListener('click', function () {
        atual = aba === 'MARCA'
            ? { codmarca: 0, codunidade: 0, codigo: '', nome: '', texto_pt: '{usuario} · {data} {hora}', texto_en: '', texto_es: '', cor: '#c62828', opacidade: 0.15, tamanho: 36, rotacao: -35, posicao: 'CENTRO', aplicar_tela: 1, aplicar_copias: 1, tipos: '', ordem: 100, ativo: 1, versao: 0 }
            : { codcarimbo: 0, codunidade: 0, codigo: '', nome: '', titulo_pt: '', titulo_en: '', titulo_es: '', formato: 'RETANGULO', cor: '#1e88e5', campos: 'USUARIO,DATA,HORA', campo_digitado: '', digitado_obrigatorio: 0, tipos: '', perfis: '', ordem: 100, ativo: 1, versao: 0 };
        editor(); lista();
    });
    function abrir(cod) { var k = chave(aba); atual = itens().find(function (r) { return Number(r[k]) === cod; }) || null; editor(); lista(); }

    // ------------------------------------------------------------------ editor
    function marcados(csv) { var o = {}; String(csv || '').split(',').forEach(function (x) { x = x.trim(); if (x) o[x.toUpperCase()] = 1; }); return o; }
    function grupo(nome, lista, sel, rotulo) {
        return '<div class="sv-checks" data-grupo="' + nome + '">' + lista.map(function (x) {
            return '<label><input type="checkbox" value="' + esc(x[0]) + '"' + (sel[String(x[0]).toUpperCase()] ? ' checked' : '') + '> ' + esc(rotulo ? rotulo(x) : x[1]) + '</label>';
        }).join('') + '</div>';
    }
    function campo(nome, rot, html, dica) { return '<label class="sv-campo" data-campo="' + nome + '"><span>' + esc(rot) + '</span>' + html + (dica ? '<small>' + esc(dica) + '</small>' : '') + '</label>'; }
    function inp(nome, v, extra) { return '<input class="form-control form-control-sm" name="' + nome + '" value="' + esc(v) + '"' + (extra || '') + '>'; }
    function editor() {
        var box = $('[data-sv-editor]'), a = atual, ent = aba, k = chave(ent);
        if (!a) { box.innerHTML = '<p class="sv-vazio">' + esc(T.escolha) + '</p>'; return; }
        var pode = Number(a[k]) ? D.permissoes.editar : D.permissoes.incluir;
        var unidades = '<option value="0">' + esc(T.empresa) + '</option>' + Object.keys(D.unidades).map(function (u) { return '<option value="' + u + '"' + (Number(a.codunidade || 0) === Number(u) ? ' selected' : '') + '>' + esc(D.unidades[u]) + '</option>'; }).join('');
        var h = '<form class="sv-form" data-sv-form novalidate><fieldset' + (pode ? '' : ' disabled') + '>'
            + '<div class="sv-linha">' + campo('codigo', T.codigo, inp('codigo', a.codigo, ' maxlength="40" pattern="[A-Za-z0-9_]{2,40}" required' + (Number(a[k]) ? ' readonly' : '')))
            + campo('nome', T.nome, inp('nome', a.nome, ' maxlength="120" required'))
            + campo('codunidade', T.nivel, '<select class="form-select form-select-sm" name="codunidade">' + unidades + '</select>') + '</div>';
        if (ent === 'CARIMBO') {
            h += '<div class="sv-linha">' + ['pt', 'en', 'es'].map(function (l) { return campo('titulo_' + l, T.titulo_c + ' ' + l.toUpperCase(), inp('titulo_' + l, a['titulo_' + l], ' maxlength="80"' + (l === 'pt' ? ' required' : ''))); }).join('') + '</div>'
                + '<div class="sv-linha">' + campo('formato', T.formato, '<select class="form-select form-select-sm" name="formato">' + D.formatos.map(function (f) { return '<option value="' + f + '"' + (a.formato === f ? ' selected' : '') + '>' + esc(T['f_' + f] || f) + '</option>'; }).join('') + '</select>')
                + campo('cor', T.cor, '<input type="color" class="form-control form-control-sm form-control-color" name="cor" value="' + esc(a.cor) + '">')
                + campo('ordem', T.ordem, inp('ordem', a.ordem, ' type="number" min="0" max="9999"'))
                + '<label class="sv-campo sv-ativo"><span>&nbsp;</span><span><input type="checkbox" name="ativo"' + (Number(a.ativo) ? ' checked' : '') + '> ' + esc(T.ativo) + '</span></label></div>'
                + '<div class="sv-campo"><span>' + esc(T.campos) + '</span>' + grupo('campos', D.campos.map(function (c) { return [c, T['campo_' + c] || c]; }), marcados(a.campos)) + '</div>'
                + '<div class="sv-linha">' + campo('campo_digitado', T.campo_digitado, inp('campo_digitado', a.campo_digitado, ' maxlength="80"'), T.campo_digitado_d)
                + '<label class="sv-campo sv-ativo"><span>&nbsp;</span><span><input type="checkbox" name="digitado_obrigatorio"' + (Number(a.digitado_obrigatorio) ? ' checked' : '') + '> ' + esc(T.obrigatorio) + '</span></label></div>'
                + '<div class="sv-campo"><span>' + esc(T.perfis) + ' <small>' + esc(T.perfis_d) + '</small></span>' + grupo('perfis', Object.keys(D.perfis).map(function (p) { return [p, D.perfis[p] + ' (' + p + ')']; }), marcados(a.perfis)) + '</div>';
        } else {
            h += '<div class="sv-linha">' + ['pt', 'en', 'es'].map(function (l) { return campo('texto_' + l, T.texto_m + ' ' + l.toUpperCase(), inp('texto_' + l, a['texto_' + l], ' maxlength="300"' + (l === 'pt' ? ' required' : ''))); }).join('') + '</div>'
                + '<small class="sv-dica">' + esc(T.texto_m_d) + '</small>'
                + '<div class="sv-linha">' + campo('posicao', T.posicao, '<select class="form-select form-select-sm" name="posicao">' + D.posicoes.map(function (p) { return '<option value="' + p + '"' + (a.posicao === p ? ' selected' : '') + '>' + esc(T['p_' + p] || p) + '</option>'; }).join('') + '</select>')
                + campo('cor', T.cor, '<input type="color" class="form-control form-control-sm form-control-color" name="cor" value="' + esc(a.cor) + '">')
                + campo('opacidade', T.opacidade + ' (' + Math.round(Number(a.opacidade) * 100) + '%)', '<input type="range" class="form-range" name="opacidade" min="0.03" max="0.8" step="0.01" value="' + esc(a.opacidade) + '">')
                + campo('tamanho', T.tamanho, inp('tamanho', a.tamanho, ' type="number" min="10" max="160"'))
                + campo('rotacao', T.rotacao, inp('rotacao', a.rotacao, ' type="number" min="-90" max="90"')) + '</div>'
                + '<div class="sv-linha">' + campo('ordem', T.ordem, inp('ordem', a.ordem, ' type="number" min="0" max="9999"'))
                + '<label class="sv-campo sv-ativo"><span>&nbsp;</span><span><input type="checkbox" name="ativo"' + (Number(a.ativo) ? ' checked' : '') + '> ' + esc(T.ativo) + '</span></label>'
                + '<label class="sv-campo sv-ativo"><span>&nbsp;</span><span><input type="checkbox" name="aplicar_tela"' + (Number(a.aplicar_tela) ? ' checked' : '') + '> ' + esc(T.aplicar_tela) + '</span></label>'
                + '<label class="sv-campo sv-ativo"><span>&nbsp;</span><span><input type="checkbox" name="aplicar_copias"' + (Number(a.aplicar_copias) ? ' checked' : '') + '> ' + esc(T.aplicar_copias) + '</span></label></div>';
        }
        h += '<div class="sv-campo"><span>' + esc(T.tipos) + ' <small>' + esc(T.tipos_d) + '</small></span>' + grupo('tipos', D.tipos.map(function (t) { return [t, t]; }), marcados(a.tipos)) + '</div>'
            + '</fieldset><div class="sv-botoes">' + (pode ? '<button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2"></i> ' + esc(T.salvar) + '</button>' : '<span class="sv-aviso"><i class="bi bi-lock"></i> ' + esc(T.sem_editar) + '</span>')
            + '<button type="button" class="btn btn-sm btn-outline-secondary" data-sv-fechar>' + esc(T.cancelar) + '</button></div></form>'
            + '<div class="sv-previa-caixa"><h2>' + esc(T.previa) + '</h2><div data-sv-previa></div><p class="sv-dica">' + esc(ent === 'CARIMBO' ? T.imutavel : T.unidade_prevalece) + '</p></div>'
            + (Number(a[k]) ? '<div class="sv-hist"><h2>' + esc(T.historico) + '</h2><div data-sv-hist>' + esc(T.carregando) + '</div></div>' : '');
        box.innerHTML = h;
        previa();
        if (Number(a[k])) api('versoes', null, '&entidade=' + ent + '&cod=' + a[k]).then(function (j) {
            $('[data-sv-hist]').innerHTML = j.versoes.length ? '<ul>' + j.versoes.map(function (v) {
                var d = {}; try { d = JSON.parse(v.dados) || {}; } catch (e) { /* */ }
                return '<li><b>' + esc(T.versao) + ' ' + esc(v.versao) + '</b> · ' + esc(d.nome || '') + ' · <span class="sv-cor" style="background:' + esc(d.cor || '#fff') + '"></span> ' + esc(d.titulo_pt || d.texto_pt || '') + ' <small>' + esc(T.alterado) + ' ' + esc(v.criado_em) + '</small></li>';
            }).join('') + '</ul>' : '<p class="sv-vazio">' + esc(T.sem_historico) + '</p>';
        }).catch(function () { $('[data-sv-hist]').textContent = T.erro; });
    }
    function lerForm() {
        var f = $('[data-sv-form]'), d = {};
        f.querySelectorAll('input[name], select[name]').forEach(function (i) { d[i.name] = i.type === 'checkbox' ? (i.checked ? 1 : 0) : i.value; });
        f.querySelectorAll('[data-grupo]').forEach(function (g) { d[g.getAttribute('data-grupo')] = Array.prototype.map.call(g.querySelectorAll('input:checked'), function (i) { return i.value; }).join(','); });
        return d;
    }
    var EX = { USUARIO: 'Maria Souza', LOGIN: 'maria.souza', PERFIL: 'ENG_QUALIDADE', DATA: new Date().toLocaleDateString('pt-BR'), HORA: new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }), EMPRESA: 'Empresa', UNIDADE: 'Unidade', DOCUMENTO: 'DOC-0001 Rev 2.pdf', PAGINA: '3' };
    function previa() {
        var p = $('[data-sv-previa]'); if (!p) return;
        var d = lerForm();
        if (aba === 'CARIMBO') {
            var cs = String(d.campos || '').split(',').filter(Boolean), ls = [];
            cs.forEach(function (c) { if (c === 'HORA' && cs.indexOf('DATA') >= 0) return; ls.push((T['campo_' + c] || c) + ': ' + EX[c] + (c === 'DATA' && cs.indexOf('HORA') >= 0 ? ' ' + EX.HORA : '')); });
            if (d.campo_digitado) ls.push(d.campo_digitado + ': ____');
            p.innerHTML = '<div class="sv-carimbo sv-f-' + esc(String(d.formato).toLowerCase()) + '" style="--cor:' + esc(d.cor) + '"><b>' + esc(d.titulo_pt || '—') + '</b>' + ls.map(function (l) { return '<span>' + esc(l) + '</span>'; }).join('') + '</div>';
        } else {
            var txt = String(d.texto_pt || '').replace(/\{(\w+)\}/g, function (m, k) { return EX[k.toUpperCase()] || m; }), pos = d.posicao, n = pos === 'MOSAICO' ? 12 : 1, html = '';
            var rot = pos === 'CABECALHO' || pos === 'RODAPE' ? 0 : Number(d.rotacao);
            for (var i = 0; i < n; i++) {
                var st = 'color:' + esc(d.cor) + ';opacity:' + Number(d.opacidade) + ';font-size:' + Math.max(6, Number(d.tamanho) * 0.4 * (pos === 'MOSAICO' ? 0.45 : 1)) + 'px;transform:' + (pos === 'CABECALHO' || pos === 'RODAPE' ? 'translateX(-50%)' : 'translate(-50%,-50%)') + ' rotate(' + (-rot) + 'deg);';
                if (pos === 'MOSAICO') st += 'left:' + ((i % 3) * 33.3 + 16.6) + '%;top:' + (Math.floor(i / 3) * 25 + 12.5) + '%;';
                html += '<div class="sv-marca sv-m-' + esc(String(pos).toLowerCase()) + '" style="' + st + '">' + esc(txt) + '</div>';
            }
            p.innerHTML = '<div class="sv-folha"><div class="sv-folha-linhas"></div>' + html + '</div>';
            var op = $('[data-campo="opacidade"] > span'); if (op) op.textContent = T.opacidade + ' (' + Math.round(Number(d.opacidade) * 100) + '%)';
        }
    }
    $('[data-sv-editor]').addEventListener('input', previa);
    $('[data-sv-editor]').addEventListener('change', previa);
    $('[data-sv-editor]').addEventListener('click', function (e) { if (e.target.closest('[data-sv-fechar]')) { atual = null; editor(); lista(); } });
    $('[data-sv-editor]').addEventListener('submit', function (e) {
        e.preventDefault();
        var f = e.target, k = chave(aba), bt = f.querySelector('[type="submit"]');
        f.querySelectorAll('.sv-invalido').forEach(function (x) { x.classList.remove('sv-invalido'); });
        bt.disabled = true;
        api('salvar', { entidade: aba, cod: Number(atual[k]) || 0, dados: lerForm() }).then(function (j) {
            var lst = itens(), i = lst.findIndex(function (r) { return Number(r[k]) === Number(j.registro[k]); });
            if (i >= 0) lst[i] = j.registro; else lst.push(j.registro);
            atual = j.registro; editor(); lista(); msg(T.salvo);
        }).catch(function (er) {
            msg(er.message, true); bt.disabled = false;
            if (er.campo) { var c = f.querySelector('[data-campo="' + er.campo + '"]'); if (c) { c.classList.add('sv-invalido'); var i = c.querySelector('input,select'); if (i) i.focus(); } }
        });
    });

    // ------------------------------------------------------------------ cópias emitidas (migração 441)
    function copias() {
        var tb = $('[data-sv-cp-linhas]'); tb.innerHTML = '<tr><td colspan="7" class="sv-vazio">' + esc(T.carregando) + '</td></tr>';
        api('copias', null, '&busca=' + encodeURIComponent($('[data-sv-cp-busca]').value.trim())).then(function (j) {
            tb.innerHTML = j.copias.length ? j.copias.map(function (c) {
                return '<tr><td><b>' + esc(c.codigo) + '</b></td><td>' + esc(c.criado_em) + '</td><td>' + esc(c.usuario) + '</td><td>' + esc(T['cp_' + c.acao] || c.acao) + '</td>'
                    + '<td>' + esc(c.documento) + ' <small>(' + esc(c.tipo) + ' #' + c.valor + ')</small></td><td><small>' + c.paginas + ' p. · ' + esc(T.aba_carimbos) + ': ' + c.carimbos + ' · ' + esc(T.aba_marcas) + ': ' + c.marcas + (c.com_marcacoes ? ' · ' + esc(T.cp_marcacoes) : '') + '</small></td>'
                    + '<td><a href="verificar_copia.php?c=' + encodeURIComponent(c.codigo) + '" target="_blank" rel="noopener">' + esc(T.cp_verificar) + '</a></td></tr>';
            }).join('') : '<tr><td colspan="7" class="sv-vazio">' + esc(T.cp_vazio) + '</td></tr>';
        }).catch(function (er) { tb.innerHTML = '<tr><td colspan="7" class="sv-vazio">' + esc(er.message) + '</td></tr>'; });
    }
    $('[data-sv-cp-busca]').addEventListener('input', function () { clearTimeout(copias._t); copias._t = setTimeout(copias, 350); });

    // ------------------------------------------------------------------ manutenção (migração 451)
    function manutencao() {
        var box = $('[data-sv-mt]'); box.textContent = T.carregando;
        api('manutencao').then(function (j) {
            var g = j.geral, e = j.empresa, h = '';
            if (!g) { box.innerHTML = '<p class="sv-vazio">' + esc(T.mt_nunca) + '</p>'; return; }
            var num = function (v) { return Number(v || 0).toLocaleString(undefined, { maximumFractionDigits: 1 }); };
            var tabela = function (cab, linhas, vazio) { return linhas.length ? '<div class="sv-tabela-caixa" style="max-height:none"><table class="sv-tabela"><thead><tr>' + cab.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>' + linhas.join('') + '</tbody></table></div>' : '<p class="sv-vazio">' + esc(vazio || T.mt_nada) + '</p>'; };
            h += '<p><small>' + esc(T.mt_ultima) + ': <b>' + esc(g.em) + '</b> (' + num(g.segundos) + ' s)</small></p>';
            var c = g.cache || {}, pct = Math.min(100, Number(c.uso_pct || 0));
            h += '<h6 class="mt-2">' + esc(T.mt_cache) + '</h6><p><small>' + esc(T.mt_cache_d) + '</small></p>'
                + '<div class="d-flex align-items-center gap-2 mb-2"><div class="progress flex-grow-1" style="height:8px;max-width:420px"><div class="progress-bar" style="width:' + pct + '%;background:' + (pct > 85 ? '#c62828' : 'var(--gp-accent, #39bae5)') + '"></div></div><small>' + esc(T.mt_uso) + ': <b>' + num(c.total_mb) + ' MB</b> · ' + esc(T.mt_limite) + ' ' + num(c.limite_gb) + ' GB (' + num(c.uso_pct) + '%)</small></div>';
            h += tabela([T.mt_area, T.mt_itens, 'MB', T.mt_apagados], Object.keys(c.areas || {}).map(function (k) { var a = c.areas[k];
                return '<tr><td>' + esc(T['mt_' + k] || k) + '</td><td>' + num(a.itens) + '</td><td>' + num(a.mb) + '</td><td>' + (a.apagados ? num(a.apagados) + ' (' + num(a.mb_liberados) + ' MB)' : '-') + '</td></tr>'; }));
            if (e) {
                var s = e.assinaturas;
                if (s) {
                    h += '<h6 class="mt-3">' + esc(T.mt_assin) + '</h6><p>' + num(s.verificadas) + ' ' + esc(s.falhas.length ? '' : T.mt_assin_ok) + '</p>';
                    if (s.falhas.length) h += '<p class="text-danger mb-1"><i class="bi bi-exclamation-octagon"></i> ' + esc(T.mt_assin_falha) + '</p>' + tabela([T.codigo, T.cp_documento, ''], s.falhas.map(function (f) { return '<tr><td><a href="verificar_assinatura.php?c=' + encodeURIComponent(f.codigo) + '" target="_blank" rel="noopener"><b>' + esc(f.codigo) + '</b></a></td><td>' + esc(f.documento) + '</td><td><small>' + esc(f.motivo) + '</small></td></tr>'; }));
                    h += '<p class="mb-1 mt-2"><b>' + esc(T.mt_parados) + '</b></p>' + tabela([T.codigo, T.cp_documento, '', T.cp_quando], s.parados.map(function (p) { return '<tr><td><b>' + esc(p.codigo) + '</b></td><td>' + esc(p.documento) + '</td><td>' + esc(p.situacao) + '</td><td>' + esc(p.desde) + '</td></tr>'; }));
                }
                if (e.copias) {
                    h += '<h6 class="mt-3">' + esc(T.mt_copias) + ' <span class="badge ' + (e.copias.recolher ? 'text-bg-warning' : 'text-bg-light') + '">' + num(e.copias.recolher) + '</span></h6><p><small>' + esc(T.mt_copias_d) + '</small></p>'
                        + tabela([T.codigo, T.cp_quando, T.cp_usuario, T.cp_acao, T.cp_documento, T.mt_versao, ''], e.copias.lista.map(function (x) { return '<tr><td><b>' + esc(x.codigo) + '</b></td><td>' + esc(x.emitida_em) + '</td><td>' + esc(x.usuario) + '</td><td>' + esc(T['cp_' + x.acao] || x.acao) + '</td><td>' + esc(x.arquivo) + ' <small>(#' + x.documento + ')</small></td><td>' + esc(x.versao_obsoleta) + '</td><td><a href="verificar_copia.php?c=' + encodeURIComponent(x.codigo) + '" target="_blank" rel="noopener">' + esc(T.cp_verificar) + '</a></td></tr>'; }));
                }
                if (e.leituras) h += '<h6 class="mt-3">' + esc(T.mt_leituras) + '</h6><p>' + num(e.leituras.pendentes) + ' ' + esc(T.mt_pendentes) + ' · <b' + (e.leituras.atrasadas ? ' class="text-danger"' : '') + '>' + num(e.leituras.atrasadas) + ' ' + esc(T.mt_atrasadas) + '</b></p>';
                if (e.erros && e.erros.length) h += '<h6 class="mt-3 text-danger">' + esc(T.mt_erros) + '</h6><ul>' + e.erros.map(function (x) { return '<li><small>' + esc(x) + '</small></li>'; }).join('') + '</ul>';
            }
            box.innerHTML = h;
        }).catch(function (er) { box.textContent = er.message; });
    }

    // ------------------------------------------------------------------ abas
    document.querySelectorAll('[data-sv-aba]').forEach(function (b) {
        b.addEventListener('click', function () {
            aba = b.getAttribute('data-sv-aba'); atual = null; msg('');
            document.querySelectorAll('[data-sv-aba]').forEach(function (x) { x.classList.toggle('active', x === b); x.setAttribute('aria-selected', String(x === b)); });
            $('[data-sv-painel="geral"]').hidden = aba !== 'geral'; $('[data-sv-painel="itens"]').hidden = aba === 'geral' || aba === 'COPIAS' || aba === 'POLITICA' || aba === 'MANUTENCAO';
            $('[data-sv-painel="manutencao"]').hidden = aba !== 'MANUTENCAO';
            $('[data-sv-painel="copias"]').hidden = aba !== 'COPIAS';
            var pol = $('[data-sv-painel="politica"]');   // migração 447: Política de documentos (só administradores; a tela abre no quadro)
            if (pol) { pol.hidden = aba !== 'POLITICA'; var fr = pol.querySelector('iframe'); if (aba === 'POLITICA' && fr && !fr.getAttribute('src')) fr.setAttribute('src', 'politica_documentos.php?aba=1'); }
            $('[data-sv-busca]').value = '';
            if (aba === 'COPIAS') copias();
            else if (aba === 'MANUTENCAO') manutencao();
            else if (D && aba !== 'geral' && aba !== 'POLITICA') { lista(); editor(); }
        });
    });
    api('dados').then(function (j) {
        D = j; if (Array.isArray(D.unidades)) D.unidades = {}; if (Array.isArray(D.perfis)) D.perfis = {};
        geral();
    }).catch(function (er) { $('[data-sv-geral]').textContent = er.message; });
})();
