/*
 * Migração 435 (02/12/2026): IA desligada para a empresa (Administração › Consumo de IA › Configuração).
 * Carregado pelo main.php só quando a IA está desligada. Deixa inativos os botões de IA da tela principal e das telas abertas
 * nas abas e popups (iframes do mesmo endereço): botão cujo texto, title ou aria-label tem a palavra "IA" (ou "AI").
 * Um elemento (ou o que estiver dentro dele) com data-ia-livre fica de fora (ex.: Atualizar do plano da semana, que funciona sem IA).
 * O bloqueio de verdade é no servidor (IaTaximetro::exigirDisponivel recusa o pedido com a mesma mensagem); aqui é só para o
 * usuário não clicar à toa. Não mexe na tela de Consumo de IA nem no cadastro de prompts (lá "IA" é assunto, não ação).
 */
(function () {
    'use strict';
    var MSG = window.GP_IA_DESLIGADA_MSG || 'A IA está desligada para esta empresa. Procure o administrador do sistema.';
    var PALAVRA = /(^|[^0-9A-Za-zÀ-ÿ])(IA|AI)([^0-9A-Za-zÀ-ÿ]|$)/;
    var EXCLUIR = /Consumo de IA|AI usage|Consumo de IA|prompts? de IA|AI prompts|Modelo do documento|Document template|Modelo del documento/i;
    var SELETOR = 'button, a.btn, .btn, [role="button"]';
    var TELAS_LIVRES = /consumo_ia|prompt/i;

    function textoDe(el) {
        return [el.textContent || '', el.getAttribute('title') || '', el.getAttribute('aria-label') || '', el.getAttribute('data-bs-original-title') || ''].join(' ');
    }

    function telaLivre(doc) {
        // pelo código da transação ou pelo endereço da tela (a aba pode ter sido aberta com outro código)
        try {
            var t = doc.body && doc.body.getAttribute('data-transacao');
            var p = (doc.location && doc.location.pathname) || '';
            return !!((t && TELAS_LIVRES.test(t)) || /administracao_consumo_ia|setup_iaprompt/i.test(p));
        } catch (e) { return true; }
    }

    function ehBotaoIa(el) {
        if (!el || el.nodeType !== 1 || !el.matches || !el.matches(SELETOR)) return false;
        if (el.closest('nav, .nav-tabs, .nav-pills, .menu-lateral, .sidebar, [data-ia-livre]')) return false;
        var t = textoDe(el);
        return PALAVRA.test(t) && !EXCLUIR.test(t);
    }

    function marcar(doc) {
        if (!doc || !doc.body || telaLivre(doc)) return;
        var lista = doc.querySelectorAll(SELETOR);
        for (var i = 0; i < lista.length; i++) {
            var el = lista[i];
            if (el.getAttribute('data-gp-ia-desligada') === '1') { if (!el.disabled && 'disabled' in el) el.disabled = true; continue; }
            if (!ehBotaoIa(el)) continue;
            el.setAttribute('data-gp-ia-desligada', '1');
            if ('disabled' in el) el.disabled = true;
            el.classList.add('disabled');
            el.setAttribute('aria-disabled', 'true');
            el.setAttribute('title', MSG);
        }
    }

    function observar(doc) {
        if (!doc || doc.__gpIaDesligada) return;
        doc.__gpIaDesligada = true;
        // o clique fica bloqueado mesmo que a tela reabilite o botão
        doc.addEventListener('click', function (ev) {
            var el = ev.target && ev.target.closest ? ev.target.closest('[data-gp-ia-desligada="1"]') : null;
            if (!el) return;
            ev.preventDefault(); ev.stopImmediatePropagation();
        }, true);
        var pendente = false;
        var rodar = function () {
            if (pendente) return;
            pendente = true;
            (doc.defaultView || window).setTimeout(function () { pendente = false; marcar(doc); ligarFrames(doc); }, 150);
        };
        rodar();
        try { new (doc.defaultView || window).MutationObserver(rodar).observe(doc.documentElement, { childList: true, subtree: true }); } catch (e) { /* sem observador: só a marcação inicial */ }
    }

    function ligarFrames(doc) {
        var frames = doc.querySelectorAll('iframe');
        for (var i = 0; i < frames.length; i++) {
            var f = frames[i];
            if (!f.__gpIaLigado) {
                f.__gpIaLigado = true;
                f.addEventListener('load', function () { try { observar(this.contentDocument); } catch (e) { /* outro endereço */ } });
            }
            try { if (f.contentDocument && f.contentDocument.readyState !== 'loading') observar(f.contentDocument); } catch (e) { /* outro endereço */ }
        }
    }

    observar(document);
}());
