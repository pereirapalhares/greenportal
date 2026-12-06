/* Visualizador único — assinatura eletrônica interna (migração 444, entrega 8; requisitos v1.5, 10.2 nível 1).
   - Quem tem a assinatura liberada vê a faixa "Assinatura solicitada" com Assinar e Recusar. Se o pedido exigir, Assinar só libera
     na última página. Assinar abre o quadro de confirmação: papel, declaração e a senha do portal.
   - Botão "Assinaturas" na barra: os pedidos deste arquivo (situação, quem assinou e quando, hashes), baixar o PDF assinado ou o
     de emissão, verificar, cancelar (com motivo) e, para quem pode, "Solicitar assinaturas" (pessoas na ordem com o papel de cada
     uma, sequencial ou paralelo, exigir leitura até o fim, prazo, título e mensagem).
   API: api/visualizador_assinatura.php. Ponte: window.VZApi. */
(function () {
    'use strict';
    var VZ = window.VZ || {}, T = VZ.textos || {}, S = VZ.assinatura || null, A = window.VZApi;
    if (!S || !A) return;
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var botao = $('[data-vz="assinatura"]'), contador = $('[data-vz-assin-contador]'), painel = $('[data-vz-assinatura]'), corpo = $('[data-vz-assin-corpo]');
    var faixa = $('[data-vz-assin-faixa]');
    var estado = null, usuarios = null, escolhidos = [], vistas = {}, chegouAoFim = false, timer = 0;
    var doc = { tipo: S.tipo, valor: S.valor, arquivo: S.arquivo };
    var PAPEIS = ['ELABOROU', 'REVISOU', 'APROVOU', 'CIENTE'];

    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function fmt(txt, v) { return String(txt || '').replace(/\{(\w+)\}/g, function (m, k) { return v && v[k] != null ? v[k] : m; }); }
    function data(s, hora) {
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(s || ''));
        if (!m) return '';
        var d = VZ.idioma === 'en' ? m[2] + '/' + m[3] + '/' + m[1] : m[3] + '/' + m[2] + '/' + m[1];
        return hora && m[4] ? d + ' ' + m[4] + ':' + m[5] : d;
    }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function api(acao, corpoReq, params) {
        var url = S.api + '?action=' + encodeURIComponent(acao), op = { credentials: 'same-origin', cache: 'no-store' };
        if (corpoReq) { op.method = 'POST'; op.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': S.csrf }; op.body = JSON.stringify(Object.assign({ action: acao }, corpoReq)); }
        else if (params) url += '&' + new URLSearchParams(params).toString();
        return fetch(url, op).then(function (r) {
            return r.json().catch(function () { return { ok: false }; }).then(function (j) { if (!r.ok || j.ok === false) throw new Error(j.message || T.a_erro); return j; });
        });
    }
    function papel(p) { return T['a_papel_' + p] || p; }
    function situacao(s) { return T['a_sit_' + s] || s; }

    // ------------------------------------------------------------------ páginas percorridas
    function registrarVista() {
        var total = A.total(); if (!total) return;
        vistas[A.paginaAtual()] = true;
        var ar = A.area;
        if (ar.scrollTop + ar.clientHeight >= ar.scrollHeight - 4) vistas[total] = true;
        if (vistas[total] && !chegouAoFim) { chegouAoFim = true; pintarFaixa(); } else if (estado && estado.minha) atualizarProgresso();
    }
    var amostra = false;
    A.area.addEventListener('scroll', function () { if (amostra) return; amostra = true; setTimeout(function () { amostra = false; registrarVista(); }, 250); }, { passive: true });
    document.addEventListener('vz:pagina', function () { setTimeout(registrarVista, 50); });
    function quantasVistas() { return Object.keys(vistas).length; }
    function liberado() { return !estado || !estado.minha || !estado.minha.exige_leitura || chegouAoFim || A.total() === 1; }

    // ------------------------------------------------------------------ faixa de quem deve assinar
    function atualizarProgresso() {
        var p = faixa.querySelector('[data-a-progresso]'), b = faixa.querySelector('[data-a="assinar"]');
        if (p) p.textContent = liberado() ? (estado.minha.exige_leitura ? T.a_pode_assinar : '') : fmt(T.a_progresso, { n: quantasVistas(), t: A.total() || '…' });
        if (b) b.disabled = !liberado();
    }
    function pintarFaixa() {
        var m = estado && estado.minha;
        if (!m) { if (!faixa.classList.contains('vz-assin-ok')) faixa.hidden = true; return; }
        var vencido = m.prazo && m.prazo < hoje();
        faixa.className = 'vz-assin-faixa' + (vencido ? ' vz-leitura-vencida' : '');
        faixa.innerHTML = '<i class="bi bi-pen" aria-hidden="true"></i> <span>' + esc(fmt(T.a_solicitada, { n: m.nome_criado_por || '—', d: data(m.criado_em), p: papel(m.papel) }))
            + (m.prazo ? ' <b>' + esc(fmt(vencido ? T.l_prazo_vencido : T.l_prazo, { d: data(m.prazo) })) + '</b>' : '') + (m.mensagem ? '<br><i>' + esc(m.mensagem) + '</i>' : '') + '</span>'
            + '<span class="vz-leitura-prog" data-a-progresso></span>'
            + '<button type="button" class="vz-btn vz-primario" data-a="assinar"><i class="bi bi-pen" aria-hidden="true"></i> ' + esc(T.a_assinar) + '</button>'
            + '<button type="button" class="vz-btn" data-a="recusar">' + esc(T.a_recusar) + '</button>'
            + '<span class="vz-assin-recusa" data-a-recusa hidden><input type="text" maxlength="500" data-a-motivo placeholder="' + esc(T.a_motivo_recusa) + '"><button type="button" class="vz-btn vz-perigo" data-a="recusar-ok">' + esc(T.a_recusar) + '</button></span>';
        faixa.hidden = false;
        atualizarProgresso();
    }
    faixa.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]'); if (!b) return;
        var a = b.getAttribute('data-a');
        if (a === 'assinar') { if (!liberado()) { A.aviso(T.a_ir_fim); return; } abrirConfirmacao(); }
        if (a === 'recusar') { var r = faixa.querySelector('[data-a-recusa]'); r.hidden = !r.hidden; if (!r.hidden) r.querySelector('input').focus(); }
        if (a === 'recusar-ok') {
            var mot = faixa.querySelector('[data-a-motivo]').value.trim();
            if (!mot) { A.aviso(T.a_motivo_obrig); return; }
            b.disabled = true;
            api('recusar', { cod: estado.minha.codenvelope, motivo: mot }).then(function () { A.aviso(T.a_recusado_ok); faixa.hidden = true; carregar(); })
                .catch(function (er) { b.disabled = false; A.aviso(er.message); });
        }
    });

    // ------------------------------------------------------------------ confirmação com a senha
    function abrirConfirmacao() {
        var m = estado.minha, fundo = document.createElement('div');
        fundo.className = 'vz-assin-fundo';
        fundo.innerHTML = '<div class="vz-assin-modal" role="dialog" aria-modal="true" aria-labelledby="vzAssinTit">'
            + '<h3 id="vzAssinTit"><i class="bi bi-pen" aria-hidden="true"></i> ' + esc(T.a_confirmar_tit) + '</h3>'
            + '<dl><dt>' + esc(T.a_documento) + '</dt><dd>' + esc(VZ.arquivo) + '</dd><dt>' + esc(T.a_codigo) + '</dt><dd>' + esc(m.codigo) + '</dd>'
            + '<dt>' + esc(T.a_papel) + '</dt><dd><b>' + esc(papel(m.papel)) + '</b></dd><dt>SHA-256</dt><dd class="vz-assin-hash">' + esc(m.emissao_sha256) + '</dd></dl>'
            + '<label class="vz-assin-decl"><input type="checkbox" data-a-decl> ' + esc(fmt(T.a_declaracao, { p: papel(m.papel).toLowerCase() })) + '</label>'
            + '<label class="vz-bloco">' + esc(T.a_senha) + ' <input type="password" data-a-senha autocomplete="current-password" maxlength="200"></label>'
            + '<div class="vz-com-meta">' + esc(T.a_senha_dica) + '</div>'
            + '<div class="vz-form-msg" data-a-msg hidden></div>'
            + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-a-ok><i class="bi bi-pen" aria-hidden="true"></i> ' + esc(T.a_assinar) + '</button><button type="button" class="vz-btn" data-a-nao>' + esc(T.c_cancelar) + '</button></div></div>';
        document.body.appendChild(fundo);
        var senha = fundo.querySelector('[data-a-senha]'), msg = fundo.querySelector('[data-a-msg]'), ok = fundo.querySelector('[data-a-ok]');
        var fechar = function () { senha.value = ''; fundo.remove(); };
        fundo.querySelector('[data-a-nao]').onclick = fechar;
        fundo.addEventListener('keydown', function (e) { if (e.key === 'Escape') fechar(); if (e.key === 'Enter' && e.target === senha) ok.click(); });
        senha.focus();
        ok.onclick = function () {
            if (!fundo.querySelector('[data-a-decl]').checked) { msg.hidden = false; msg.textContent = T.a_marque_decl; return; }
            if (!senha.value) { msg.hidden = false; msg.textContent = T.a_informe_senha; senha.focus(); return; }
            ok.disabled = true; msg.hidden = true;
            api('assinar', { cod: m.codenvelope, senha: senha.value, paginas: quantasVistas(), fim: chegouAoFim || A.total() === 1 }).then(function (r) {
                fechar();
                faixa.className = 'vz-assin-faixa vz-assin-ok';
                faixa.innerHTML = '<i class="bi bi-patch-check" aria-hidden="true"></i> ' + esc(fmt(T.a_assinado_ok, { d: data(r.assinado_em, true), h: String(r.hash || '').slice(0, 16) + '…' }));
                faixa.hidden = false;
                setTimeout(function () { if (faixa.classList.contains('vz-assin-ok')) faixa.hidden = true; }, 10000);
                carregar();
            }).catch(function (er) { ok.disabled = false; senha.value = ''; senha.focus(); msg.hidden = false; msg.textContent = er.message; });
        };
    }

    // ------------------------------------------------------------------ painel
    function pintarContador() {
        if (!botao) return;
        var perm = (estado && estado.permissoes) || {}, envs = (estado && estado.envelopes) || [];
        botao.hidden = !estado || !(perm.solicitar || envs.length || estado.minha);
        var ativo = envs.find(function (e) { return ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO'].indexOf(e.situacao) >= 0; }) || null;
        var feito = envs.find(function (e) { return e.situacao === 'CONCLUIDO'; }) || null;
        contador.classList.remove('vz-contador-ok');
        if (estado && estado.minha) { contador.textContent = '!'; contador.hidden = false; }
        else if (ativo) { contador.textContent = ativo.assinados + '/' + ativo.total; contador.hidden = false; }
        else if (feito) { contador.innerHTML = '<i class="bi bi-check-lg"></i>'; contador.classList.add('vz-contador-ok'); contador.hidden = false; }
        else contador.hidden = true;
    }
    function cartao(e) {
        var pct = e.total ? Math.round(e.assinados * 100 / e.total) : 0, ativo = ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO'].indexOf(e.situacao) >= 0;
        var h = '<li class="vz-l-item vz-assin-env" data-env="' + e.codenvelope + '"><div class="vz-l-topo"><b>' + esc(e.titulo || e.documento) + '</b><span class="vz-com-sit vz-assin-sit-' + esc(e.situacao.toLowerCase()) + '">' + esc(situacao(e.situacao)) + '</span></div>'
            + '<div class="vz-com-meta">' + esc(T.a_codigo) + ' <b>' + esc(e.codigo) + '</b> · ' + esc(e.modo === 'PARALELO' ? T.a_paralelo : T.a_sequencial) + (e.prazo ? ' · ' + esc(fmt(T.l_prazo, { d: data(e.prazo) })) : '') + (e.exige_leitura ? ' · ' + esc(T.a_exige_leitura_curto) : '') + '</div>'
            + '<div class="vz-com-meta">' + esc(fmt(T.a_pedido_por, { n: e.nome_criado_por, d: data(e.criado_em, true) })) + (e.carimbos ? ' · ' + esc(fmt(T.a_carimbos, { n: e.carimbos })) : '') + '</div>'
            + (e.mensagem ? '<div class="vz-com-texto"><i>' + esc(e.mensagem) + '</i></div>' : '')
            + '<div class="vz-l-barra"><span style="width:' + pct + '%"></span></div><div class="vz-com-meta">' + esc(fmt(T.a_progresso_env, { a: e.assinados, t: e.total })) + '</div>'
            + '<ol class="vz-assin-sigs">' + (e.signatarios || []).map(function (s) {
                var det = s.situacao === 'ASSINADO' ? fmt(T.a_assinou_em, { d: data(s.assinado_em, true) }) : (s.situacao === 'RECUSADO' ? fmt(T.a_recusou, { m: s.motivo }) : situacao(s.situacao));
                return '<li class="vz-assin-sig-' + esc(s.situacao.toLowerCase()) + '"><span class="vz-assin-ordem">' + s.ordem + '</span><span><b>' + esc(s.nome) + '</b> · ' + esc(papel(s.papel)) + '<br><small>' + esc(det) + (s.hash ? ' · <span title="' + esc(s.hash) + '">#' + esc(s.hash.slice(0, 10)) + '</span>' : '') + '</small></span></li>';
            }).join('') + '</ol>'
            + (e.situacao === 'PREPARANDO' ? '<div class="vz-com-meta"><span class="vz-girando"></span> ' + esc(T.a_preparando) + '</div>' : '')
            + (e.situacao === 'FINALIZANDO' ? '<div class="vz-com-meta"><span class="vz-girando"></span> ' + esc(T.a_finalizando) + '</div>' : '')
            + (e.situacao === 'ERRO' ? '<div class="vz-form-msg">' + esc(T.a_erro_servico) + (e.erro ? ' (' + esc(e.erro.slice(0, 160)) + ')' : '') + '</div>' : '')
            + (e.situacao === 'CANCELADO' || e.situacao === 'RECUSADO' ? '<div class="vz-com-meta">' + esc(e.situacao === 'CANCELADO' ? fmt(T.a_cancelado_por, { n: e.cancelado_por, d: data(e.cancelado_em, true) }) : '') + (e.motivo ? ' — ' + esc(e.motivo) : '') + '</div>' : '')
            + '<div class="vz-com-acoes">'
            + (e.situacao === 'CONCLUIDO' ? '<a class="vz-link" href="' + esc(S.api + '?action=baixar&qual=assinado&cod=' + e.codenvelope) + '"><i class="bi bi-file-earmark-check"></i> ' + esc(T.a_baixar_assinado) + '</a>' : '')
            + (e.emissao_sha256 && e.situacao !== 'CONCLUIDO' ? '<a class="vz-link" href="' + esc(S.api + '?action=baixar&qual=emissao&cod=' + e.codenvelope) + '">' + esc(T.a_baixar_emissao) + '</a>' : '')
            + '<a class="vz-link" href="' + esc(S.verificar + '?c=' + encodeURIComponent(e.codigo)) + '" target="_blank" rel="noopener">' + esc(T.a_verificar) + '</a>'
            + (e.pode_cancelar && ativo || e.pode_cancelar && e.situacao === 'ERRO' ? '<button type="button" class="vz-link vz-link-perigo" data-a="cancelar">' + esc(T.a_cancelar) + '</button>' : '')
            + '</div><div class="vz-com-extra" data-a-extra hidden></div></li>';
        return h;
    }
    function pintarPainel() {
        if (!estado) return;
        var perm = estado.permissoes || {}, envs = estado.envelopes || [];
        var ativo = envs.some(function (e) { return ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO'].indexOf(e.situacao) >= 0; });
        corpo.innerHTML = (estado.congelado ? '<div class="vz-resultados-info"><i class="bi bi-lock"></i> ' + esc(T.a_congelado) + '</div>' : '')
            + '<div class="vz-l-botoes">' + (perm.solicitar && !ativo ? '<button type="button" class="vz-btn vz-primario vz-btn-sm" data-a="solicitar"><i class="bi bi-send" aria-hidden="true"></i> ' + esc(T.a_solicitar) + '</button>' : '') + '</div>'
            + '<div data-a-form hidden></div>'
            + (envs.length ? '<ol class="vz-com-lista vz-l-lista">' + envs.map(cartao).join('') + '</ol>' : '<div class="vz-resultados-info">' + esc(perm.solicitar ? T.a_vazio_pode : T.a_vazio) + '</div>');
    }
    function acompanhar() {
        clearTimeout(timer);
        var pend = estado && (estado.envelopes || []).some(function (e) { return e.situacao === 'PREPARANDO' || e.situacao === 'FINALIZANDO'; });
        if (pend) timer = setTimeout(carregar, 4000);
    }
    function carregar() {
        return api('estado', null, doc).then(function (r) {
            if (!r.disponivel) { estado = null; if (botao) botao.hidden = true; return; }
            estado = r; pintarContador(); pintarFaixa(); if (!painel.hidden) pintarPainel(); acompanhar();
        }).catch(function () { /* sem a migração 444 ou sem permissão */ });
    }

    // ------------------------------------------------------------------ solicitar
    function carregarUsuarios() {
        if (usuarios) return Promise.resolve(usuarios);
        return api('usuarios', null, {}).then(function (r) { usuarios = r.usuarios || []; return usuarios; });
    }
    function pintarEscolhidos(box) {
        var el = box.querySelector('[data-a-escolhidos]');
        el.innerHTML = escolhidos.length ? escolhidos.map(function (u, i) {
            return '<li><span class="vz-assin-ordem">' + (i + 1) + '</span><span class="vz-assin-nome">' + esc(u.nome) + '</span>'
                + '<select data-a-papel="' + i + '" aria-label="' + esc(T.a_papel) + '">' + PAPEIS.map(function (p) { return '<option value="' + p + '"' + (u.papel === p ? ' selected' : '') + '>' + esc(papel(p)) + '</option>'; }).join('') + '</select>'
                + '<button type="button" data-a-subir="' + i + '" aria-label="' + esc(T.a_subir) + '"' + (i ? '' : ' disabled') + '><i class="bi bi-arrow-up"></i></button>'
                + '<button type="button" data-a-tirar="' + i + '" aria-label="' + esc(T.l_tirar) + '"><i class="bi bi-x"></i></button></li>';
        }).join('') : '<li class="vz-com-meta">' + esc(T.a_ninguem) + '</li>';
    }
    function abrirSolicitar() {
        var box = corpo.querySelector('[data-a-form]');
        if (!box.hidden) { box.hidden = true; return; }
        box.hidden = false; box.innerHTML = '<span class="vz-girando"></span>';
        carregarUsuarios().then(function (us) {
            escolhidos = [];
            box.className = 'vz-l-form';
            box.innerHTML = '<label class="vz-bloco">' + esc(T.a_titulo_campo) + ' <input type="text" data-a-titulo maxlength="255" value="' + esc(VZ.arquivo.replace(/^\d{8}_\d{6}_[0-9a-f]{8}_/, '')) + '"></label>'
                + '<label class="vz-bloco">' + esc(T.l_pessoa) + ' <span class="vz-l-linha"><input type="text" data-a-busca list="vzAssinUsuarios" placeholder="' + esc(T.c_digite_nome) + '" autocomplete="off"><button type="button" class="vz-btn vz-btn-sm" data-a="incluir">' + esc(T.l_incluir) + '</button></span></label>'
                + '<datalist id="vzAssinUsuarios">' + us.map(function (u) { return '<option value="' + esc(u.nome + ' · #' + u.codusuario) + '"></option>'; }).join('') + '</datalist>'
                + '<div class="vz-com-meta">' + esc(T.a_ordem_dica) + '</div><ol class="vz-assin-escolhidos" data-a-escolhidos></ol>'
                + '<div class="vz-assin-modo"><label><input type="radio" name="vzAssinModo" value="SEQUENCIAL" checked> ' + esc(T.a_sequencial) + '</label><label><input type="radio" name="vzAssinModo" value="PARALELO"> ' + esc(T.a_paralelo) + '</label></div>'
                + '<label class="vz-com-opcoes"><input type="checkbox" data-a-exige' + (estado.exige_leitura_padrao ? ' checked' : '') + (estado.exige_leitura_fixa ? ' disabled' : '') + '> ' + esc(T.a_exige_leitura) + '</label>'
                + '<label class="vz-bloco">' + esc(T.l_prazo_campo) + ' <input type="date" data-a-prazo min="' + hoje() + '"></label>'
                + '<label class="vz-bloco">' + esc(T.a_mensagem) + ' <textarea data-a-mensagem rows="2" maxlength="2000"></textarea></label>'
                + '<div class="vz-com-meta">' + esc(T.a_explica) + '</div>'
                + '<div class="vz-form-msg" data-a-msg hidden></div>'
                + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-a="enviar">' + esc(T.a_enviar) + '</button><button type="button" class="vz-btn" data-a="fechar-form">' + esc(T.c_cancelar) + '</button></div>';
            pintarEscolhidos(box);
            var campo = box.querySelector('[data-a-busca]');
            campo.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); box.querySelector('[data-a="incluir"]').click(); } });
            campo.focus();
        }).catch(function (e) { box.innerHTML = '<div class="vz-form-msg">' + esc(e.message) + '</div>'; });
    }
    function msgForm(box, texto) { var m = box.querySelector('[data-a-msg]'); if (!m) return; m.hidden = !texto; m.textContent = texto || ''; }

    // ------------------------------------------------------------------ eventos do painel
    if (botao) {
        botao.addEventListener('click', function () {
            if (!painel.hidden) { A.esconderPainel(painel); return; }
            A.mostrarPainel(painel); pintarPainel();
        });
        new MutationObserver(function () { botao.setAttribute('aria-pressed', String(!painel.hidden)); }).observe(painel, { attributes: true, attributeFilter: ['hidden'] });
    }
    painel.addEventListener('change', function (e) {
        var s = e.target.closest('[data-a-papel]'); if (s) escolhidos[Number(s.getAttribute('data-a-papel'))].papel = s.value;
    });
    painel.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a],[data-a-tirar],[data-a-subir]'); if (!b) return;
        var box = corpo.querySelector('[data-a-form]'), i;
        if (b.hasAttribute('data-a-tirar')) { escolhidos.splice(Number(b.getAttribute('data-a-tirar')), 1); pintarEscolhidos(box); return; }
        if (b.hasAttribute('data-a-subir')) { i = Number(b.getAttribute('data-a-subir')); if (i > 0) { var x = escolhidos[i]; escolhidos[i] = escolhidos[i - 1]; escolhidos[i - 1] = x; } pintarEscolhidos(box); return; }
        var a = b.getAttribute('data-a');
        if (a === 'fechar') { A.esconderPainel(painel); return; }
        if (a === 'solicitar') { abrirSolicitar(); return; }
        if (a === 'fechar-form') { box.hidden = true; escolhidos = []; return; }
        if (a === 'incluir') {
            var txt = box.querySelector('[data-a-busca]').value.trim(), m = /#(\d+)\s*$/.exec(txt);
            var u = m ? usuarios.find(function (y) { return String(y.codusuario) === m[1]; }) : null;
            if (!u && txt) { var ach = usuarios.filter(function (y) { return y.nome.toLowerCase() === txt.toLowerCase(); }); if (ach.length === 1) u = ach[0]; }
            if (!u) { msgForm(box, T.l_escolha_lista); return; }
            if (escolhidos.some(function (y) { return y.codusuario === u.codusuario; })) { msgForm(box, T.a_ja_na_lista); return; }
            if (escolhidos.length >= 30) { msgForm(box, T.a_max); return; }
            msgForm(box, ''); escolhidos.push({ codusuario: u.codusuario, nome: u.nome, papel: 'APROVOU' }); pintarEscolhidos(box);
            box.querySelector('[data-a-busca]').value = ''; box.querySelector('[data-a-busca]').focus(); return;
        }
        if (a === 'enviar') {
            if (!escolhidos.length) { msgForm(box, T.a_ninguem); return; }
            b.disabled = true;
            api('criar', Object.assign({
                signatarios: escolhidos.map(function (y) { return { codusuario: y.codusuario, papel: y.papel }; }),
                modo: (box.querySelector('input[name="vzAssinModo"]:checked') || {}).value || 'SEQUENCIAL',
                exige_leitura: box.querySelector('[data-a-exige]').checked ? 1 : 0, prazo: box.querySelector('[data-a-prazo]').value || '',
                titulo: box.querySelector('[data-a-titulo]').value, mensagem: box.querySelector('[data-a-mensagem]').value
            }, doc)).then(function (r) {
                A.aviso(fmt(T.a_criado_ok, { c: r.envelope.codigo })); escolhidos = []; carregar();
            }).catch(function (er) { b.disabled = false; msgForm(box, er.message); });
            return;
        }
        if (a === 'cancelar') {
            var li = b.closest('[data-env]'), extra = li.querySelector('[data-a-extra]'), cod = Number(li.getAttribute('data-env'));
            extra.hidden = false;
            extra.innerHTML = '<label class="vz-bloco">' + esc(T.c_motivo) + ' <input type="text" data-a-mot maxlength="500"></label><div class="vz-form-msg" data-a-msg hidden></div>'
                + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-perigo" data-a-cok>' + esc(T.a_cancelar) + '</button><button type="button" class="vz-btn" data-a-cnao>' + esc(T.c_voltar) + '</button></div>';
            extra.querySelector('[data-a-mot]').focus();
            extra.querySelector('[data-a-cnao]').onclick = function () { extra.hidden = true; extra.innerHTML = ''; };
            extra.querySelector('[data-a-cok]').onclick = function () {
                api('cancelar', { cod: cod, motivo: extra.querySelector('[data-a-mot]').value }).then(function () { A.aviso(T.a_cancelado_ok); carregar(); })
                    .catch(function (er) { msgForm(extra, er.message); });
            };
        }
    });
    carregar();
})();
