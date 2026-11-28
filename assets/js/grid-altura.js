/*
 * grid-altura.js (v2, 28/11/2026) — o grid rola sozinho, não a página.
 * A caixa de rolagem do grid padrão (.menu-grid-scroll, cabeçalho e filtros fixos pelo main.css) recebe a altura que sobra
 * na janela abaixo dela; recalcula ao redimensionar, ao trocar de aba/sub-aba e quando algo acima muda de altura
 * (avisos, resumo, linhas que aparecem). Uso: <section ... data-grid-altura> no grid, ou greenPortalGridAltura('.seletor').
 * Mínimo de 180px: em janelas muito baixas a página volta a rolar, para o grid não sumir.
 */
(function (window, document) {
    'use strict';
    var MIN = 180, FOLGA = 8;
    var seletores = ['[data-grid-altura] .menu-grid-scroll'];

    function ajustar() {
        var caixas = document.querySelectorAll(seletores.join(','));
        for (var i = 0; i < caixas.length; i++) {
            var c = caixas[i];
            if (!c.offsetParent) continue;                       // aba escondida: ajusta quando aparecer
            var topo = c.getBoundingClientRect().top + (window.scrollY || 0);
            var h = Math.max(MIN, Math.floor(window.innerHeight - topo - FOLGA));
            c.style.maxHeight = h + 'px';
            c.style.overflow = 'auto';
            // o que ainda sobra abaixo do grid (margens, rodapé da section) sai da altura, para a página não rolar
            var sobra = document.documentElement.scrollHeight - window.innerHeight;
            if (sobra > 0 && h - sobra >= MIN) c.style.maxHeight = (h - sobra) + 'px';
        }
    }

    var pendente = false;
    function agendar() { if (pendente) return; pendente = true; window.requestAnimationFrame(function () { pendente = false; ajustar(); }); }

    window.greenPortalGridAltura = function (seletor) { if (seletor) seletores.push(seletor + ' .menu-grid-scroll'); agendar(); };
    window.addEventListener('resize', agendar);
    window.addEventListener('load', agendar);
    document.addEventListener('DOMContentLoaded', agendar);
    document.addEventListener('click', function () { window.setTimeout(agendar, 0); });   // abas, sub-abas, fechar avisos
    if (window.ResizeObserver) { try { new ResizeObserver(agendar).observe(document.body); } catch (e) {} }
    agendar();
}(window, document));
