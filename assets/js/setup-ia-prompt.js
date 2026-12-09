/*
 * Configurações › Prompts de IA (principal/setup_iaprompt.php). v3 (09/12/2026): formulário padrão do portal — Novo, Editar
 * (linha selecionada) e duplo clique na linha abrem o modal com Código, Nomes, Ativo e os prompts em abas PT/EN/ES; Histórico
 * pela barra ou pelo formulário. Mensagens e confirmações pela mensagem do portal (GreenPortalPopups), sem diálogo nativo.
 */
(function ($) {
    'use strict';
    $('.ia-prompt-grid-fragment').each(function () {
        var $fragment = $(this), $table = $fragment.find('#iaPromptGrid');
        var cfg = JSON.parse(document.getElementById('iapDados').textContent || '{}'), TX = cfg.tx || {}, rows = cfg.rows || {};
        var host = window.parent && window.parent.GreenPortalPopups ? window.parent : window;
        var popup = host.GreenPortalPopups, csrf = String($fragment.data('csrf') || '');
        var modalEl = document.getElementById('iapForm'), modal = bootstrap.Modal.getOrCreateInstance(modalEl), $m = $(modalEl);
        var atual = null, sujo = false;
        function f(t, o) { return String(t || '').replace(/\{(\w+)\}/g, function (_, k) { return o[k] == null ? '' : o[k]; }); }
        function aviso(titulo, texto, icone, confirmar) {
            if (popup) popup.mensagem({ titulo: titulo, mensagem: texto, icone: icone || 'bi-info-circle', confirmar: confirmar });
            else if (confirmar) confirmar();
        }
        function selected() { return $table.find('tbody tr.selected').first(); }
        function atualizarBotoes() { var tem = selected().length > 0; $fragment.find('[data-iap-editar], [data-view-ia-history]').prop('disabled', !tem); }
        function msg(tipo, t) { var $a = $m.find('[data-iap-msg]'); $a.attr('class', 'alert py-1 px-2 small alert-' + tipo + (t ? '' : ' d-none')).text(t || ''); }
        function contar() { ['pt', 'en', 'es'].forEach(function (lg) { $m.find('[data-iap-cont="' + lg + '"]').text(f(TX.caracteres, { n: String($m.find('[data-iap-campo="prompt_' + lg + '"]').val() || '').length })); }); }
        function abrir(id) {
            var r = id ? rows[id] : null, edita = r ? cfg.pode_editar : cfg.pode_incluir;
            atual = r; sujo = false; msg('info', '');
            $m.find('[data-iap-titulo]').text(r ? (edita ? TX.editar : TX.consultar) + ': ' + r.codigo : TX.novo);
            $m.find('[data-iap-campo]').each(function () {
                var c = this.getAttribute('data-iap-campo');
                if (c === 'ativo') this.checked = r ? !!r.ativo : true; else $(this).val(r ? (r[c] == null ? '' : r[c]) : '');
                $(this).prop('disabled', !edita || (c === 'codigo' && !!r));
            });
            $m.find('[data-iap-versao]').text(r ? f(TX.versao, { v: r.versao, d: r.alterado_em }) : '');
            $m.find('[data-iap-salvar]').toggle(!!edita);
            $m.find('[data-view-ia-history-form]').toggle(!!r);
            $m.find('.nav-link').first().each(function () { bootstrap.Tab.getOrCreateInstance(this).show(); });
            contar(); modal.show();
            setTimeout(function () { $m.find(r ? '[data-iap-campo="nome_pt"]' : '[data-iap-campo="codigo"]').trigger('focus'); }, 250);
        }
        function fechar() { if (!sujo) { modal.hide(); return; } aviso(TX.confirmar, TX.sujo, 'bi-question-circle', function () { sujo = false; modal.hide(); }); }
        function historico(id) {
            $.post(window.location.href, { action: 'history', csrf: csrf, codprompt: id }, function (result) {
                var h = TX.h_cols || [], lista = result.rows || [];
                var html = '<div class="table-responsive"><table class="table table-sm"><thead><tr>' + h.map(function (c) { return '<th>' + $('<div>').text(c).html() + '</th>'; }).join('') + '</tr></thead><tbody>';
                lista.forEach(function (i) { html += '<tr><td>' + i.codhistorico + '</td><td>' + i.versao_anterior + '</td><td>' + i.versao_nova + '</td><td>' + $('<div>').text(i.alterado_por || '').html() + '</td><td>' + $('<div>').text(i.alterado_em || '').html() + '</td></tr>'; });
                if (!lista.length) html += '<tr><td colspan="5" class="text-muted">' + $('<div>').text(TX.h_vazio).html() + '</td></tr>';
                html += '</tbody></table></div>';
                if (popup && popup.transacao) popup.transacao({ titulo: TX.historico + ': ' + (rows[id] ? rows[id].codigo : id), conteudo: $(html) });
            }, 'json');
        }
        function salvar() {
            var d = { action: 'save_prompt', csrf: csrf, codprompt: atual ? atual.codprompt : 0 };
            $m.find('[data-iap-campo]').each(function () { var c = this.getAttribute('data-iap-campo'); d[c] = c === 'ativo' ? (this.checked ? 1 : 0) : String($(this).val() || ''); });
            var enviar = function () {
                var $b = $m.find('[data-iap-salvar]').prop('disabled', true);
                $.post(window.location.href, d, function (r) {
                    $b.prop('disabled', false);
                    if (!r || !r.ok) { msg('danger', (r && r.message) || TX.erro); return; }
                    sujo = false; modal.hide();
                    try { sessionStorage.setItem('iapAviso', r.message || ''); } catch (e) { /* sem storage: só recarrega */ }
                    window.location.reload();
                }, 'json').fail(function (x) { $b.prop('disabled', false); msg('danger', (x.responseJSON && x.responseJSON.message) || TX.erro); });
            };
            var ficaInativo = !d.ativo && (!atual || atual.ativo);
            if (ficaInativo) aviso(TX.confirmar, f(TX.conf_inativo, { c: d.codigo || (atual && atual.codigo) || '' }), 'bi-exclamation-triangle', enviar); else enviar();
        }
        $table.on('click', 'tbody tr', function () { $table.find('tbody tr').removeClass('selected'); $(this).addClass('selected'); atualizarBotoes(); });
        $table.on('dblclick', 'tbody tr', function () { $table.find('tbody tr').removeClass('selected'); $(this).addClass('selected'); atualizarBotoes(); abrir(String($(this).data('key'))); });
        $fragment.on('click', '[data-iap-editar]', function () { var $r = selected(); if (!$r.length) { aviso(TX.mensagem, TX.selecione); return; } abrir(String($r.data('key'))); });
        $fragment.on('click', '[data-iap-novo]', function (ev) { ev.preventDefault(); ev.stopImmediatePropagation(); if (!cfg.pode_incluir) return; $table.find('tbody tr').removeClass('selected'); atualizarBotoes(); abrir(null); });
        $fragment.on('click', '[data-view-ia-history]', function () { var $r = selected(); if (!$r.length) { aviso(TX.mensagem, TX.selecione); return; } historico(String($r.data('key'))); });
        $m.on('click', '[data-view-ia-history-form]', function () { if (atual) historico(String(atual.codprompt)); });
        $m.on('click', '[data-iap-fechar]', fechar);
        $m.on('click', '[data-iap-salvar]', salvar);
        $m.on('input change', '[data-iap-campo]', function () { sujo = true; contar(); });
        modalEl.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.preventDefault(); fechar(); } });
        try { var a = sessionStorage.getItem('iapAviso'); if (a) { sessionStorage.removeItem('iapAviso'); aviso(TX.sucesso, a, 'bi-check-circle'); } } catch (e) { /* sem storage */ }
        atualizarBotoes();
        $fragment.addClass('grid-ready');
    });
}(jQuery));
