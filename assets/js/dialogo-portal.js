/*
 * Diálogos no padrão do portal, no lugar dos nativos do navegador (window.alert / confirm / prompt), que travam a tela e
 * ficam fora do visual (diretriz do projeto; 06/12/2026).
 *   GPDialogo.aviso(texto, tipo?)                     mensagem (tipo: 'info' | 'sucesso' | 'erro' | 'aviso')
 *   GPDialogo.confirmar(texto, fnSim, titulo?)        confirmação; fnSim só roda no "Confirmar"
 *   GPDialogo.perguntar(texto, padrao, fnOk, titulo?) campo de texto; fnOk(valor) no "OK" (Cancelar não chama)
 *   GPDialogo.copiar(texto, titulo?)                  mostra o texto selecionado num campo, para copiar (quando a área de
 *                                                     transferência não está disponível)
 * aviso e confirmar usam a mensagem do portal (GreenPortalPopups.mensagem da janela principal) quando a tela está dentro do
 * portal; fora dele, e sempre em perguntar/copiar, uma caixa própria nesta página (sem depender do Bootstrap).
 */
(function (window, document) {
    'use strict';
    if (window.GPDialogo) return;
    function T(k, p) { return typeof window.greenT === 'function' ? window.greenT('comum.dialogo.' + k, p) : p; }
    function host() { try { var h = window.top; return h && h.GreenPortalPopups && typeof h.GreenPortalPopups.mensagem === 'function' && h.document.getElementById('greenPortalMensagemModal') ? h : null; } catch (e) { return null; } }
    var ICONE = { info: 'bi-info-circle', sucesso: 'bi-check-circle', erro: 'bi-exclamation-octagon', aviso: 'bi-exclamation-triangle' };

    function caixa(o) {
        var fundo = document.createElement('div');
        fundo.setAttribute('role', 'dialog'); fundo.setAttribute('aria-modal', 'true');
        fundo.style.cssText = 'position:fixed;inset:0;z-index:20000;background:rgba(20,40,30,.35);display:flex;align-items:center;justify-content:center;padding:16px';
        var box = document.createElement('div');
        box.style.cssText = 'background:#fff;border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.25);max-width:520px;width:100%;padding:16px 18px;font:13px/1.45 "Albert Sans","DM Sans",Arial,sans-serif;color:var(--gp-text, #062143)';
        var tit = document.createElement('div'); tit.style.cssText = 'font-weight:700;margin-bottom:8px;color:var(--gp-primary-dark, #0a152e)'; tit.textContent = o.titulo || document.title || '';
        var msg = document.createElement('div'); msg.style.cssText = 'white-space:pre-wrap;margin-bottom:12px'; msg.textContent = o.texto || '';
        box.appendChild(tit); box.appendChild(msg);
        var campo = null;
        if (o.campo) {
            campo = document.createElement(o.campo === 'area' ? 'textarea' : 'input');
            campo.className = 'form-control form-control-sm'; campo.style.cssText = 'width:100%;margin-bottom:12px' + (o.campo === 'area' ? ';min-height:70px' : '');
            campo.value = o.valor || ''; if (o.somenteLeitura) campo.readOnly = true;
            box.appendChild(campo);
        }
        var bar = document.createElement('div'); bar.style.cssText = 'display:flex;justify-content:flex-end;gap:6px';
        function botao(rotulo, classe, fn) {
            var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm ' + classe; b.textContent = rotulo;
            b.style.cssText = 'border-radius:6px;padding:3px 12px;cursor:pointer'; b.addEventListener('click', function () { fechar(); if (fn) fn(campo ? campo.value : undefined); });
            bar.appendChild(b); return b;
        }
        function fechar() { document.removeEventListener('keydown', tecla, true); if (fundo.parentNode) fundo.parentNode.removeChild(fundo); }
        function tecla(ev) { if (ev.key === 'Escape') { ev.preventDefault(); fechar(); } else if (ev.key === 'Enter' && campo && o.campo !== 'area' && !o.somenteLeitura) { ev.preventDefault(); fechar(); if (o.ok) o.ok(campo.value); } }
        if (o.cancelar !== false) botao(o.rotuloCancelar || T('cancelar', 'Cancelar'), 'btn-outline-secondary', null);
        var principal = botao(o.rotuloOk || 'OK', 'btn-success', o.ok || null);
        principal.style.background = 'var(--gp-primary, #062143)'; principal.style.color = '#fff'; principal.style.border = '0';
        box.appendChild(bar); fundo.appendChild(box);
        fundo.addEventListener('click', function (ev) { if (ev.target === fundo && o.cancelar !== false) fechar(); });
        document.body.appendChild(fundo); document.addEventListener('keydown', tecla, true);
        window.setTimeout(function () { if (campo) { campo.focus(); campo.select(); } else principal.focus(); }, 30);
    }

    window.GPDialogo = {
        aviso: function (texto, tipo) {
            var h = host();
            if (h) { h.GreenPortalPopups.mensagem({ titulo: document.title || T('mensagem', 'Mensagem'), mensagem: String(texto || ''), icone: ICONE[tipo] || ICONE.info }); return; }
            caixa({ texto: String(texto || ''), cancelar: false });
        },
        confirmar: function (texto, fnSim, titulo) {
            var h = host();
            if (h) { h.GreenPortalPopups.mensagem({ titulo: titulo || document.title || '', mensagem: String(texto || ''), icone: 'bi-question-circle', confirmar: fnSim }); return; }
            caixa({ titulo: titulo, texto: String(texto || ''), rotuloOk: T('confirmar', 'Confirmar'), ok: function () { if (fnSim) fnSim(); } });
        },
        perguntar: function (texto, padrao, fnOk, titulo) {
            caixa({ titulo: titulo, texto: String(texto || ''), campo: 'linha', valor: padrao || '', ok: function (v) { if (fnOk) fnOk(String(v == null ? '' : v)); } });
        },
        copiar: function (texto, titulo) {
            caixa({ titulo: titulo || T('copiar', 'Copie o texto'), texto: T('copiar_dica', 'Selecione e copie (Ctrl+C).'), campo: 'area', valor: String(texto || ''), somenteLeitura: true, cancelar: false });
        }
    };
}(window, document));
