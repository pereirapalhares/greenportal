/*
 * GreenSolutions — telas confortáveis em monitores pequenos (14") — 03/12/2026.
 * Carregado pela tela principal (main.php). Põe assets/css/tela-compacta.css na tela principal e em todas as telas abertas
 * nas abas, na barra direita e nos popups (iframes do mesmo endereço, inclusive os de dentro de outras telas).
 * O CSS só age em janela pequena (está todo dentro de @media); num monitor de 17" nada muda.
 */
(function () {
    'use strict';
    var script = document.currentScript;
    var href = (script && script.getAttribute('data-css')) || '/greenportal/assets/css/tela-compacta.css?v=1';
    var MARCA = 'data-gp-tela-compacta';

    function aplicar(doc) {
        try {
            if (!doc || !doc.head || doc.head.querySelector('link[' + MARCA + ']')) return;
            var l = doc.createElement('link');
            l.rel = 'stylesheet';
            l.href = href;
            l.setAttribute(MARCA, '1');
            doc.head.appendChild(l);
        } catch (e) { /* outro endereço */ }
    }

    function observar(doc) {
        if (!doc || doc.__gpTelaCompacta) return;
        try { doc.__gpTelaCompacta = true; } catch (e) { return; }
        aplicar(doc);
        var ligar = function (f) {
            if (!f || f.__gpTelaCompacta) return;
            f.__gpTelaCompacta = true;
            f.addEventListener('load', function () { try { observar(this.contentDocument); } catch (e) { /* outro endereço */ } });
            try { if (f.contentDocument && f.contentDocument.readyState !== 'loading') observar(f.contentDocument); } catch (e) { /* outro endereço */ }
        };
        var varrer = function () { Array.prototype.forEach.call(doc.querySelectorAll('iframe'), ligar); };
        varrer();
        try { new (doc.defaultView || window).MutationObserver(varrer).observe(doc.documentElement, { childList: true, subtree: true }); } catch (e) { /* sem observador */ }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { observar(document); });
    else observar(document);
}());
