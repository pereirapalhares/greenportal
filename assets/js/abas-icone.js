/*
 * 06/12/2026: abas só com o ícone (Home e Dashboards). O nome fica escondido em .aba-rotulo (lido pelo leitor de tela) e
 * aparece numa dica ao passar o mouse ou ao focar a aba pelo teclado. Uso: contêiner com a classe "abas-icone" e cada aba com
 * <i class="bi ..."></i><span class="aba-rotulo">Nome</span>. A dica fica no <body> (a barra de abas tem rolagem e cortaria).
 */
(function () {
    'use strict';
    if (window.__abasIcone) return; window.__abasIcone = true;
    var css = document.createElement('style');
    css.textContent = '.abas-icone .aba-rotulo{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0 0 0 0)!important;white-space:nowrap!important}'
        + '.abas-icone .bi{margin:0!important;font-size:15px;line-height:1}'
        + '.abas-icone-dica{position:fixed;z-index:2000;pointer-events:none;background:var(--gp-text, #062143);color:#fff;font-size:11.5px;line-height:1.3;padding:4px 8px;border-radius:5px;white-space:nowrap;box-shadow:0 2px 6px rgba(0,0,0,.18);opacity:0;transition:opacity .12s}'
        + '.abas-icone-dica.visivel{opacity:1}';
    document.head.appendChild(css);
    var dica = null, timer = 0;
    function rotulo(el) { var r = el.querySelector('.aba-rotulo'); return r ? r.textContent.trim() : ''; }
    function mostrar(el) {
        var txt = rotulo(el); if (!txt) return;
        if (!dica) { dica = document.createElement('div'); dica.className = 'abas-icone-dica'; dica.setAttribute('role', 'tooltip'); document.body.appendChild(dica); }
        dica.textContent = txt;
        var r = el.getBoundingClientRect(), w = dica.offsetWidth, x = Math.max(4, Math.min(window.innerWidth - w - 4, r.left + r.width / 2 - w / 2));
        dica.style.left = x + 'px'; dica.style.top = (r.bottom + 6) + 'px';
        dica.classList.add('visivel');
    }
    function esconder() { clearTimeout(timer); if (dica) dica.classList.remove('visivel'); }
    function aba(ev) { var t = ev.target; return t && t.closest ? t.closest('.abas-icone [role="tab"], .abas-icone .nav-link, .abas-icone button') : null; }
    function preparar() {
        document.querySelectorAll('.abas-icone [role="tab"], .abas-icone .nav-link').forEach(function (el) { var txt = rotulo(el); if (txt && !el.getAttribute('aria-label')) el.setAttribute('aria-label', txt); });
    }
    document.addEventListener('mouseover', function (ev) { var el = aba(ev); if (!el) return; clearTimeout(timer); timer = setTimeout(function () { mostrar(el); }, 120); });
    document.addEventListener('mouseout', function (ev) { var el = aba(ev); if (el && !el.contains(ev.relatedTarget)) esconder(); });
    document.addEventListener('focusin', function (ev) { var el = aba(ev); if (el && el.matches(':focus-visible')) mostrar(el); });
    document.addEventListener('focusout', esconder);
    document.addEventListener('click', esconder, true);
    window.addEventListener('scroll', esconder, true);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', preparar); else preparar();
}());
