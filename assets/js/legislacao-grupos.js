/*
 * Grupos de leis — Requisitos legais (migração 419; Revisão G itens 33 e 34 — 26/11/2026).
 * Botão "Grupos de leis" (grupo Associações), sempre a partir da linha selecionada (lei × unidade).
 * 07/12/2026: a tela passou para o padrão do projeto — popup do portal (iframe, 90% de quem chamou) com
 * principal/modulolegal_legislacao_grupos.php (título, grid padrão, barra de ícones e Ajuda da transação
 * modulolegal_legislacao_grupos). Dados e gravações continuam em principal/api/legislacao_grupos.php.
 */
(function ($) {
    'use strict';
    function T(k, p) { return typeof window.greenT === 'function' ? window.greenT('legislacao_grupos.js.' + k, p) : p; }

    $('.modulo-legal-requisitos-fragment').each(function () {
        var $f = $(this), $t = $f.find('table').first();
        var grupo = $f.find('[data-req-grupo="correlacionamentos"] .req-grupo-botoes');
        var $btn = $('<button type="button" class="btn btn-sm btn-outline-secondary grid-crud-button" data-req-slot="correlacionamentos-09" data-legislacao-grupos disabled><i class="bi bi-diagram-2"></i></button>')
            .attr('title', T('botao2', 'Grupos de leis: agrupar leis parecidas (palavras-chave pela IA) e consultá-las juntas'));
        if (grupo.length) grupo.append($btn); else $f.find('.crud-actions').first().append($btn);
        function sel() { var $r = $t.find('tbody tr.selected'); return $r.length ? { leg: $.trim($r.find('[data-column="CODLEGISLACAO"]').text()), unid: $.trim($r.find('[data-column="CODUNIDADE"]').text()), codigo: $.trim($r.find('[data-column="CODIGO"]').text()), unidade: $.trim($r.find('[data-column="UNIDADE"]').text()) } : null; }
        // 08/12/2026: número no botão = grupos de que a lei selecionada faz parte (mesmo estilo das outras associações)
        var ultimo = '', pedido = 0;
        function badge(n) {
            var $b = $f.find('[data-legislacao-grupos]').addClass('gp-assoc-host').css('position', 'relative'), $s = $b.children('.gp-assoc-n');
            if (n === null) { $s.remove(); return; }
            if (!$s.length) $s = $('<span class="gp-assoc-n" aria-hidden="true"></span>').appendTo($b);
            $s.text(n > 99 ? '99+' : String(n)).toggleClass('tem', n > 0);
        }
        function contar(forcar) {
            var s = sel(); if (!s || !/^\d+$/.test(s.leg)) { ultimo = ''; badge(null); return; }
            if (!forcar && s.leg === ultimo) return;
            ultimo = s.leg; var meu = ++pedido;
            $.ajax({ url: new URL('api/legislacao_grupos.php', window.location.href).toString(), data: { acao: 'qtd', leg: s.leg }, dataType: 'json', cache: false })
                .done(function (r) { if (meu === pedido && r && r.ok) badge(Number(r.qtd) || 0); });
        }
        function atualizar() { $f.find('[data-legislacao-grupos]').prop('disabled', !sel()); contar(false); }
        // ao fechar o popup dos grupos, recontar (o usuário pode ter criado ou excluído grupos)
        try { var hd = (window.parent && window.parent.jQuery) ? window.parent.jQuery(window.parent.document) : $(document); hd.on('hidden.bs.modal', function () { if (sel()) contar(true); }); } catch (e) {}
        $t.on('click', 'tbody tr', function () { window.setTimeout(atualizar, 0); });
        $f.on('gridPageLoaded', atualizar);
        $f.on('click', '[data-legislacao-grupos]', function () {
            var s = sel(); if (!s) return;
            var url = new URL('modulolegal_legislacao_grupos.php?' + $.param(s), window.location.href).toString();
            var host = window.parent && window.parent.GreenPortalPopups ? window.parent : window, popup = host.GreenPortalPopups;
            var titulo = T('titulo', 'Grupos de leis') + (s.codigo ? ' — ' + s.codigo : '');
            if (!popup || !host.jQuery) { window.open(url, '_blank'); return; }
            popup.transacao({ titulo: titulo, conteudo: host.jQuery('<iframe>', { title: titulo, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url) });
        });
        atualizar();
    });
}(jQuery));
