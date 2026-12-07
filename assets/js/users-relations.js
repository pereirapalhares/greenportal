(function ($) {
    'use strict';
    var $table = $('#userBatchGrid');
    if (!$table.length) return;

    function convert($row) {
        ['codperfil', 'codgrupo'].forEach(function (column) {
            var $cell = $row.find('[data-column="' + column + '"]'), $input = $cell.find('input').first(), $template = $('#userRelationTemplates select[data-user-relation="' + column + '"]');
            if (!$input.length || !$template.length) return;
            var value = $input.val() === '0' ? '' : $input.val(), $select = $template.clone().removeAttr('data-user-relation').addClass('grid-input').attr('name', $input.attr('name'));
            $select.val(value);
            $input.replaceWith($select);
        });
    }

    function convertRows() { $table.find('tbody tr').each(function () { convert($(this)); }); }

    // 07/12/2026: "Todos" e "Filtrar" no idioma da tela (antes só português)
    function txFiltro() {
        if (window.gpFiltroTxt) return window.gpFiltroTxt;
        var l = 'pt', c = [document.documentElement.lang, window.greenPortalIdioma];
        try { if (window.parent !== window) c.push(window.parent.greenPortalIdioma, window.parent.document.documentElement.lang); } catch (e) { /* */ }
        for (var i = 0; i < c.length; i++) { var x = String(c[i] || '').toLowerCase(); if (x) { l = x.slice(0, 2); break; } }
        return { en: { todos: 'All', filtrar: 'Filter' }, es: { todos: 'Todos', filtrar: 'Filtrar' } }[l] || { todos: 'Todos', filtrar: 'Filtrar' };
    }
    function convertFilter(column) {
        var $filter = $table.find('[data-column-filter="' + column + '"]'), $template = $('#userRelationTemplates select[data-user-relation="' + column + '"]');
        if (!$filter.length || !$template.length || $filter.is('select')) return;
        var $select = $template.clone().removeAttr('data-user-relation').removeClass('grid-input').addClass('column-filter form-select form-select-sm').attr('data-column-filter', column).attr('aria-label', txFiltro().filtrar + ' ' + column);
        $select.find('option').first().text(txFiltro().todos);
        $filter.replaceWith($select);
    }

    convertRows();
    convertFilter('codperfil');
    convertFilter('codgrupo');
    $table.closest('.menu-grid-fragment').on('gridPageLoaded', function () { convertRows(); });
    if (window.MutationObserver) new MutationObserver(function (mutations) { mutations.forEach(function (mutation) { $(mutation.addedNodes).filter('tr').each(function () { convert($(this)); }); }); }).observe($table.find('tbody')[0], { childList: true });
}(jQuery));
