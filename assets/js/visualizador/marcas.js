/* GreenPortal – Visualizador: marca d'água na tela (migração 440).
   As marcas vêm prontas do servidor (window.VZ.marcas: texto já com usuário, data etc.).
   Ficam por baixo da camada de comentários e não recebem clique. */
(function () {
    'use strict';
    var V = window.VZ || {}, A = window.VZApi, marcas = V.marcas || [];
    if (!A || !marcas.length) return;

    function camada(p) {
        var f = A.folha(p); if (!f) return;
        var c = f.querySelector('.vz-marcas');
        if (!c) {
            c = document.createElement('div'); c.className = 'vz-marcas'; c.setAttribute('aria-hidden', 'true');
            marcas.forEach(function (m) {
                var n = m.posicao === 'MOSAICO' ? 12 : 1;
                for (var i = 0; i < n; i++) {
                    var d = document.createElement('div');
                    d.className = 'vz-marca vz-marca-' + m.posicao.toLowerCase();
                    d.textContent = m.texto;
                    d.style.color = m.cor; d.style.opacity = String(Math.max(0.03, Math.min(1, m.opacidade)));
                    d._m = m;
                    if (m.posicao === 'MOSAICO') { d.style.left = ((i % 3) * 33.3 + 16.6) + '%'; d.style.top = (Math.floor(i / 3) * 25 + 12.5) + '%'; }
                    c.appendChild(d);
                }
            });
            var svg = f.querySelector('svg.vz-camada');
            if (svg) f.insertBefore(c, svg); else f.appendChild(c);
        }
        var esc = f.offsetWidth / 595; // tamanho em pontos de uma folha A4 em pé
        c.querySelectorAll('.vz-marca').forEach(function (d) {
            var m = d._m, rot = m.posicao === 'CABECALHO' || m.posicao === 'RODAPE' ? 0 : m.rotacao;
            var fs = Math.max(6, m.tamanho * esc * (m.posicao === 'MOSAICO' ? 0.45 : 1));
            d.style.fontSize = fs + 'px';
            // texto longo: diminui até caber na folha (centro: na diagonal girada; mosaico: na sua célula; cabeçalho/rodapé: na largura)
            var W = f.offsetWidth, H = f.offsetHeight, r = Math.abs(rot) * Math.PI / 180, cel = m.posicao === 'MOSAICO' ? 1 / 3 : 1;
            var lim = (m.posicao === 'CABECALHO' || m.posicao === 'RODAPE') ? W * 0.94 : 0.9 * cel * Math.min(Math.cos(r) > 0.01 ? W / Math.cos(r) : 1e9, Math.sin(r) > 0.01 ? H / Math.sin(r) : 1e9);
            if (m.posicao === 'MOSAICO') lim = Math.max(lim, W * 0.3);
            var larg = d.offsetWidth;
            if (larg > lim && larg > 0) d.style.fontSize = Math.max(6, fs * lim / larg) + 'px';
            d.style.transform = (m.posicao === 'CABECALHO' || m.posicao === 'RODAPE' ? 'translateX(-50%)' : 'translate(-50%,-50%)') + ' rotate(' + (-rot) + 'deg)';
        });
    }
    function todas() { for (var p = 1; p <= A.total(); p++) if (A.desenhada(p)) camada(p); }
    document.addEventListener('vz:pagina', function (e) { camada(e.detail.p); });
    document.addEventListener('vz:layout', function () { setTimeout(todas, 30); });
    window.addEventListener('resize', function () { clearTimeout(todas._t); todas._t = setTimeout(todas, 120); });
    todas();
})();
