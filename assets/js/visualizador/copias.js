/* GreenPortal – Visualizador: cópia controlada (migração 441).
   Com a cópia ligada na empresa, Baixar e Imprimir pedem ao servidor o PDF com marca d'água, carimbos, rodapé de controle
   e QR (e, se o usuário marcar, as marcações e a lista dos comentários). Sem a cópia ligada, nada muda. */
(function () {
    'use strict';
    var V = window.VZ || {}, A = window.VZApi, T = V.textos || {};
    if (!A || !V.copia || !V.urls || !V.urls.copia) return;
    var ocupado = false;
    function fmt(t, v) { return String(t || '').replace(/\{(\w+)\}/g, function (m, k) { return v && v[k] != null ? v[k] : m; }); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fechar() { var b = document.querySelector('.vz-copia'); if (b) b.remove(); }

    function abrir(modo) {
        if (ocupado) return;
        fechar();
        var box = document.createElement('div');
        box.className = 'vz-form-com vz-copia'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', T['cp_titulo_' + modo]);
        box.innerHTML = '<div class="vz-form-titulo"><i class="bi ' + (modo === 'IMPRIMIR' ? 'bi-printer' : 'bi-download') + '"></i> <b>' + esc(T['cp_titulo_' + modo]) + '</b></div>'
            + '<div class="vz-com-meta" style="margin:6px 0">' + esc(T.cp_explica) + '</div>'
            + '<label class="vz-bloco" style="display:flex;gap:6px;align-items:flex-start"><input type="checkbox" data-f="marcacoes"> <span>' + esc(T.cp_marcacoes) + '</span></label>'
            + (modo === 'BAIXAR' && V.urls.original ? '<div class="vz-com-meta" style="margin-top:8px;padding-top:6px;border-top:1px solid var(--gp-border, #e1e1d8)"><a href="' + esc(V.urls.original) + '" download data-f="original"><i class="bi bi-file-earmark-arrow-down"></i> ' + esc(T.cp_original) + '</a><br>' + esc(T.cp_original_aviso) + '</div>' : '')
            + '<div class="vz-form-msg" data-f="msg" hidden></div>'
            + '<div class="vz-form-botoes"><button type="button" class="vz-btn vz-primario" data-f="gerar">' + esc(T['cp_gerar_' + modo]) + '</button><button type="button" class="vz-btn" data-f="cancelar">' + esc(T.c_cancelar || 'Cancelar') + '</button></div>';
        document.body.appendChild(box);
        var bt = document.querySelector(modo === 'IMPRIMIR' ? '[data-vz="imprimir"]' : '[data-vz-baixar]'), r = bt ? bt.getBoundingClientRect() : { right: window.innerWidth - 10, bottom: 50 };
        box.style.left = Math.max(8, Math.min(window.innerWidth - box.offsetWidth - 8, r.right - box.offsetWidth)) + 'px';
        box.style.top = (r.bottom + 6) + 'px';
        try { box.querySelector('[data-f="marcacoes"]').checked = localStorage.getItem('vz.copia.marcacoes') === '1'; } catch (e) { /* */ }
        box.querySelector('[data-f="cancelar"]').onclick = fechar;
        var orig = box.querySelector('[data-f="original"]'); if (orig) orig.addEventListener('click', function () { setTimeout(fechar, 300); });
        box.querySelector('[data-f="gerar"]').focus();
        box.querySelector('[data-f="gerar"]').onclick = function () {
            var marc = box.querySelector('[data-f="marcacoes"]').checked, msg = box.querySelector('[data-f="msg"]'), g = this;
            try { localStorage.setItem('vz.copia.marcacoes', marc ? '1' : '0'); } catch (e) { /* */ }
            g.disabled = true; ocupado = true; msg.hidden = false; msg.className = 'vz-form-msg vz-ok'; msg.innerHTML = '<span class="vz-girando" aria-hidden="true"></span> ' + esc(T.cp_gerando);
            // 05/12/2026: a cópia é gerada pelo serviço do servidor (trilha 1); o pedido volta com 202 e é acompanhado até ficar pronta
            var pedir = function (u) { return fetch(u, { credentials: 'same-origin', headers: { 'X-Fila': '1' } }); };
            var aguardar = function (res) {
                if (res.status !== 202) return res;
                return res.json().then(function (j) {
                    var ini = Date.now();
                    return new Promise(function (ok, erro) {
                        (function ver() {
                            fetch(j.estado, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (e) {
                                if (!e || e.ok === false || e.status === 'ERRO') return erro(new Error((e && (e.erro || e.message)) || T.cp_erro));
                                if (e.pronto) return pedir(j.pronto).then(ok, erro);
                                msg.innerHTML = '<span class="vz-girando" aria-hidden="true"></span> ' + esc(T.cp_gerando) + (e.na_frente ? ' · ' + esc(fmt(T.cp_fila, { n: e.na_frente })) : '')
                                    + (Date.now() - ini > 60000 && e.status === 'PENDENTE' ? ' ' + esc(T.cp_parado) : '');
                                setTimeout(ver, Date.now() - ini < 20000 ? 800 : 2500);
                            }).catch(function () { setTimeout(ver, 3000); });
                        })();
                    });
                });
            };
            pedir(V.urls.copia + '&modo=' + modo + (marc ? '&marcacoes=1' : '')).then(aguardar).then(function (res) {
                var ct = res.headers.get('Content-Type') || '';
                if (!res.ok || ct.indexOf('application/pdf') < 0) return res.json().catch(function () { return {}; }).then(function (j) { throw new Error(j.message || T.cp_erro); });
                var codigo = res.headers.get('X-Copia-Codigo') || '';
                return res.blob().then(function (b) { return { blob: b, codigo: codigo }; });
            }).then(function (r) {
                var url = URL.createObjectURL(r.blob);
                if (modo === 'IMPRIMIR') A.imprimir(url);
                else {
                    var a = document.createElement('a');
                    a.href = url; a.download = (V.arquivo || 'documento').replace(/^\d{8}_\d{6}_[0-9a-f]{8}_/, '').replace(/\.[^.]+$/, '') + ' - ' + r.codigo + '.pdf';
                    document.body.appendChild(a); a.click(); a.remove();
                }
                setTimeout(function () { URL.revokeObjectURL(url); }, 120000);
                fechar(); A.aviso(T.cp_pronta + ' ' + r.codigo);
            }).catch(function (e) {
                msg.className = 'vz-form-msg'; msg.textContent = e.message || T.cp_erro; g.disabled = false;
            }).then(function () { ocupado = false; });
        };
    }
    // Baixar: troca o link do arquivo original pela cópia controlada
    var lk = document.querySelector('[data-vz-baixar]');
    if (lk) lk.addEventListener('click', function (e) { e.preventDefault(); abrir('BAIXAR'); });
    window.VZCopia = { imprimir: function () { abrir('IMPRIMIR'); return true; } };
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') fechar(); });
})();
