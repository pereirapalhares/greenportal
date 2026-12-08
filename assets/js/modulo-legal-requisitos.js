// Popups do grid de Requisitos legais (Padrão e Texto da Lei): 90% da largura e da altura da área do grid, com o conteúdo ocupando o popup
(function () { if (document.getElementById('requisitos-modal-90-css')) return; var st = document.createElement('style'); st.id = 'requisitos-modal-90-css';
    st.textContent = '.requisitos-modal-90 .modal-dialog{width:90vw;max-width:90vw;height:90vh;margin:5vh auto}.requisitos-modal-90 .modal-content{height:100%;display:flex;flex-direction:column}'
        + '.requisitos-modal-90 .modal-body{flex:1 1 auto;min-height:0;display:flex;padding:10px}.requisitos-modal-90 .modal-body.p-0{padding:0}.requisitos-modal-90 .modal-body>textarea{flex:1 1 auto;height:auto!important;resize:none;padding:10px 12px!important;font-size:13px;line-height:1.5}'
        + '.requisitos-modal-90 .modal-body>iframe{flex:1 1 auto;width:100%;height:100%}';
    (document.head || document.documentElement).appendChild(st); }());
(function ($) {
    'use strict';
    if (!window.greenPortalBaseUrl) { var portalPath = String(window.location.pathname || ''), portalPrincipal = portalPath.indexOf('/principal/'); if (portalPrincipal >= 0) window.greenPortalBaseUrl = portalPath.substring(0, portalPrincipal); }
    // Textos de Administração › Textos e idiomas (window.greenT); os daqui são o padrão.
    function T(chave, padrao) { return typeof window.greenT === 'function' ? window.greenT(chave, padrao) : padrao; }
    $('.modulo-legal-requisitos-fragment').each(function () {
        var $fragment = $(this), $table = $fragment.find('.menu-batch-grid'), prefs = $fragment.data('preferences') || {}, cols = $table.find('thead th[data-column]').map(function () { return String($(this).data('column')); }).get();
        if (!$table.length) return;
        var technicalColumns = ['CODLEGISLACAO', 'CODLEGISLACAXEMPRESA', 'CODUNIDADE', 'CODTIPO', 'CODAMBITO', 'CODEMPRESA', 'RESPONSAVEL_IDS'], functionalColumns = ['CODIGO', 'UNIDADE'];
        function apply() {
            cols.sort(function (a, b) { return Number((prefs[a] || {}).ordem || 0) - Number((prefs[b] || {}).ordem || 0); });
            if (cols.indexOf('UNIDADE') >= 0) cols = ['UNIDADE'].concat(cols.filter(function (column) { return column !== 'UNIDADE'; }));
            cols.forEach(function (column) { $table.find('thead tr').append($table.find('th[data-column="' + column + '"]')); $table.find('tbody tr').each(function () { $(this).append($(this).find('td[data-column="' + column + '"]').detach()); }); });
            cols.forEach(function (column) { var preference = prefs[column] || {}, isFunctional = functionalColumns.indexOf(column) >= 0, visible = technicalColumns.indexOf(column) < 0 && (preference.visivel === undefined ? true : !!Number(preference.visivel)); if (isFunctional && preference.visivel === undefined) visible = true; $table.find('[data-column="' + column + '"]').toggle(visible).css('width', Math.max(60, Number(preference.largura || 150)) + 'px'); });
            installLegislationIcons();
            installPatternIcons();
        }
        function installPatternIcons() {
            $table.find('tbody tr').each(function () {
                var $cell = $(this).find('td[data-column="PADRAO"]').first();
                if (!$cell.length || $cell.find('[data-open-padrao]').length) return;
                var texto = $.trim($cell.text());
                if (!texto) return;
                $cell.css('white-space', 'nowrap').prepend($('<button>', { type: 'button', class: 'btn btn-link btn-sm p-0 me-1 requisitos-padrao-button', 'data-open-padrao': '', title: T('modulolegal_requisitoslegais.dica.ler_padrao', 'Ler Padrão'), 'aria-label': T('modulolegal_requisitoslegais.dica.ler_padrao', 'Ler Padrão') }).append($('<i>', { class: 'bi bi-eye' }))).data('padrao-texto', texto);
            });
            if (window.bootstrap && bootstrap.Tooltip) $table.find('[data-open-padrao]').each(function () { if (!bootstrap.Tooltip.getInstance(this)) bootstrap.Tooltip.getOrCreateInstance(this); });
        }
        function installLegislationIcons() {
            $table.find('tbody tr').each(function () {
                var $cell = $(this).find('td[data-column="CODIGO"]').first();
                if (!$cell.length || $cell.find('[data-open-legislacao-pdf]').length) return;
                var code = $.trim($cell.text());
                if (!code) return;
                $cell.prepend($('<button>', { type: 'button', class: 'btn btn-link btn-sm p-0 me-1 legislation-code-icon', 'data-open-legislacao-pdf': '', title: T('modulolegal_requisitoslegais.dica.texto_norma', 'Texto da Norma'), 'aria-label': T('modulolegal_requisitoslegais.dica.abrir_texto_norma', 'Abrir Texto da Norma') }).append($('<i>', { class: 'bi bi-file-earmark-pdf' })));
                // 08/12/2026: segundo link na coluna da lei — abre o Padrão (o mesmo do olho da coluna Padrão)
                $cell.find('[data-open-legislacao-pdf]').first().after($('<button>', { type: 'button', class: 'btn btn-link btn-sm p-0 me-1 legislation-code-icon', 'data-open-padrao-linha': '', title: T('modulolegal_requisitoslegais.dica.ler_padrao', 'Ler Padrão'), 'aria-label': T('modulolegal_requisitoslegais.dica.ler_padrao', 'Ler Padrão') }).append($('<i>', { class: 'bi bi-eye' })));
            });
        }
        function savePreferences() {
            var values = cols.map(function (column, index) { prefs[column] = prefs[column] || {}; return { coluna: column, ordem: index, visivel: $table.find('[data-column="' + column + '"]:first').is(':visible') ? 1 : 0, largura: Math.round($table.find('th[data-column="' + column + '"]').outerWidth() || 150) }; });
            $.post(window.location.href, { action: 'save_preferences', preferences: JSON.stringify(values), ajax: 1 });
        }
        $fragment.on('click', '[data-export-requisitos]', function (event) {
            event.preventDefault();
            var $button = $(this), filters = {}, columns = [];
            // 03/12/2026: colunas da tela com o título da janela (Excel igual à tela)
            if (window.gpGridExportColunas) columns = window.gpGridExportColunas($table); else $table.find('thead th[data-column]:visible').each(function () { columns.push(String($(this).data('column'))); });
            $fragment.find('[data-grid-filter], [data-column-filter]').each(function () { var value = String($(this).val() || '').trim(); if (value !== '') filters[String($(this).data('grid-filter') || $(this).data('column-filter'))] = value; });
            $button.prop('disabled', true).attr('data-export-active', '1');
            $.post(window.location.href, { action: 'export_request', filtros: JSON.stringify(filters), busca: String($fragment.find('.crud-search input').val() || '').trim(), colunas: JSON.stringify(columns), ajax: 1 }, function (response) { window.GPDialogo.aviso(response && response.ok ? (response.message || T('comum.msg.exportacao_solicitada', 'Exportação solicitada; acompanhe os alertas.')) : T('modulolegal_requisitoslegais.erro.exportacao', 'Não foi possível solicitar a exportação.')); }, 'json').fail(function () { window.GPDialogo.aviso(T('modulolegal_requisitoslegais.erro.exportacao', 'Não foi possível solicitar a exportação.')); }).always(function () { $button.prop('disabled', false).removeAttr('data-export-active'); });
        });
        $fragment.on('click', '[data-columns]', function () {
            var id = 'requisitosColumnsModal', body = '<div class="row g-2">';
            cols.forEach(function (column) { var label = $table.find('th[data-column="' + column + '"] span').text(); body += '<div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" data-requisitos-column="' + column + '"' + ($table.find('[data-column="' + column + '"]:first').is(':visible') ? ' checked' : '') + '> ' + $('<div>').text(label).html() + '</label></div>'; });
            body += '</div>'; $('#' + id).remove(); $('body').append('<div class="modal fade" id="' + id + '" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Colunas do grid</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">' + body + '</div><div class="modal-footer"><button type="button" class="btn btn-sm btn-success" data-save-requisitos-columns>Salvar</button></div></div></div></div>'); bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
        });
        $fragment.on('click', '[data-save-requisitos-columns]', function () { $('#' + 'requisitosColumnsModal [data-requisitos-column]').each(function () { prefs[$(this).data('requisitos-column')] = prefs[$(this).data('requisitos-column')] || {}; prefs[$(this).data('requisitos-column')].visivel = this.checked ? 1 : 0; }); apply(); savePreferences(); bootstrap.Modal.getInstance(document.getElementById('requisitosColumnsModal')).hide(); });
        function updateButtons() { var $row = $table.find('tbody tr.selected'), hasRow = $row.length > 0; $fragment.find('[data-open-requisito-popup]').prop('disabled', !hasRow); $fragment.find('[data-request-ia-analysis], [data-open-questionnaire]').prop('disabled', !hasRow); }
        function updateControlButton() { var dirty = false; $table.find('[data-control-field]').each(function () { if (String($(this).val() || '') !== String($(this).attr('data-original-value') || '')) dirty = true; }); $fragment.find('[data-confirm-requisitos]').prop('disabled', !dirty || $fragment.find('[data-confirm-requisitos]').attr('data-permission-locked') === '1'); }
        $table.on('change', '[data-control-field]', function () { var $row = $(this).closest('tr'), dirty = String($(this).val() || '') !== String($(this).attr('data-original-value') || ''); $row.toggleClass('row-pending-edit', dirty); updateControlButton(); });
        $table.on('click', 'tbody tr', function () { $table.find('tbody tr').removeClass('selected'); $(this).addClass('selected'); updateButtons(); });
        $fragment.on('click', '[data-open-requisito-popup]', function () { var $row = $table.find('tbody tr.selected'), leg = $.trim($row.find('[data-column="CODLEGISLACAO"]').text()), unit = $.trim($row.find('[data-column="CODUNIDADE"]').text()), code = $.trim($row.find('[data-column="CODIGO"]').text()) || leg, unitName = $.trim($row.find('[data-column="UNIDADE"]').text()), pages = { situacao: 'manutencaolegalrequisitoslegais_situacao.php', licencas: 'manutencaolegalrequisitoslegais_licencas.php', controles: 'manutencaolegalrequisitoslegais_controles.php', medicaomonitoramento: 'manutencaolegalrequisitoslegais_medicaomonitoramento.php', checklist: 'manutencaolegalrequisitoslegais_checklist.php', alteracoes: 'manutencaolegalrequisitoslegais_alteracoes.php', homologacao: 'manutencaolegalrequisitoslegais_homologacao.php' }, page = pages[String($(this).data('open-requisito-popup') || '')]; if (!$row.length || !leg || !page) return; var host = window.parent && window.parent.GreenPortalPopups ? window.parent : window, frame = host.jQuery('<iframe>', { style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', new URL(page + '?CODLEGISLACAO=' + encodeURIComponent(leg) + '&CODUNIDADE=' + encodeURIComponent(unit), window.location.href).toString()); if (host.GreenPortalPopups) host.GreenPortalPopups.transacao({ titulo: String($(this).attr('title') || '') + ' — ' + code + (unitName ? ' · ' + unitName : ''), conteudo: frame }); });
        $fragment.on('click', '[data-confirm-requisitos]', function () {
            var $button = $(this), rows = [];
            $table.find('tbody tr').each(function () { var $row = $(this), $field = $row.find('[data-control-field]'), value = String($field.val() || ''), oldValue = String($field.attr('data-original-value') || ''); if (!$field.length || value === oldValue) return; rows.push({ CODLEGISLACAO: $row.find('[data-column="CODLEGISLACAO"]').text().trim(), CODUNIDADE: $row.find('[data-column="CODUNIDADE"]').text().trim(), PODER: value, PODER_ANTERIOR: oldValue }); });
            if (!rows.length) return;
            var idioma = String(window.greenPortalIdioma || 'pt').toLowerCase(), host = window.parent && window.parent.GreenPortalPopups ? window.parent : window, popup = host.GreenPortalPopups;
            var confirmar = function (justificativa) {
                $button.prop('disabled', true);
                $.post(window.location.href, { action: 'save_control', rows: rows, justificativa: justificativa || '', ajax: 1 }, function (response) { if (!response || !response.ok) { if (popup) popup.mensagem({ titulo: T('comum.popup.mensagem', idioma === 'en' ? 'Message' : (idioma === 'es' ? 'Mensaje' : 'Mensagem')), mensagem: response && response.message ? response.message : T('modulolegal_requisitoslegais.erro.confirmar_alteracao', 'Não foi possível confirmar a alteração.'), icone: 'bi-exclamation-triangle' }); updateControlButton(); return; } $table.find('[data-control-field]').each(function () { $(this).attr('data-original-value', String($(this).val() || '')); }); $table.find('tbody tr').removeClass('row-pending-edit'); if (popup) popup.mensagem({ titulo: T('comum.popup.sucesso', idioma === 'en' ? 'Success' : (idioma === 'es' ? 'Éxito' : 'Sucesso')), mensagem: response.message || T('modulolegal_requisitoslegais.msg.alteracao_confirmada', 'Alteração confirmada.'), icone: 'bi-check-circle' }); updateControlButton(); }, 'json').fail(function (xhr) { if (popup) popup.mensagem({ titulo: T('comum.popup.mensagem', idioma === 'en' ? 'Message' : (idioma === 'es' ? 'Mensaje' : 'Mensagem')), mensagem: (xhr.responseJSON && xhr.responseJSON.message) || T('modulolegal_requisitoslegais.erro.confirmar_alteracao', 'Não foi possível confirmar a alteração.'), icone: 'bi-exclamation-triangle' }); updateControlButton(); });
            };
            // Revisão G item 39 (migração 416): justificativa obrigatória, registrada com o usuário e a data
            if (window.gpPedirJustificativa) { window.gpPedirJustificativa(T('modulolegal_requisitoslegais.confirmacao.nivel', idioma === 'en' ? 'Confirm the control level changes?' : (idioma === 'es' ? '¿Confirmar los cambios del nivel de control?' : 'Confirmar as alterações do nível de controle?')), confirmar); return; }
            if (popup) popup.mensagem({ titulo: T('comum.confirmacao.titulo', idioma === 'en' ? 'Confirmation' : (idioma === 'es' ? 'Confirmación' : 'Confirmação')), mensagem: T('modulolegal_requisitoslegais.confirmacao.nivel', idioma === 'en' ? 'Confirm the control level changes?' : (idioma === 'es' ? '¿Confirmar los cambios del nivel de control?' : 'Confirmar as alterações do nível de controle?')), icone: 'bi-question-circle', confirmar: confirmar }); else confirmar();
        });
        $fragment.on('click', '[data-open-padrao-linha]', function (event) { event.preventDefault(); event.stopPropagation(); installPatternIcons(); var $b = $(this).closest('tr').find('td[data-column="PADRAO"] [data-open-padrao]').first(); if ($b.length) $b.trigger('click'); });
        $fragment.on('click', '[data-open-padrao]', function (event) { event.stopPropagation(); var $cell = $(this).closest('td'), text = String($cell.data('padrao-texto') || $cell.text()).trim(), code = $.trim($cell.closest('tr').find('[data-column="CODIGO"]').text()), $modal = $('#requisitosPadraoModal'); if (!$modal.length) $modal = $('<div class="modal fade requisitos-modal-90" id="requisitosPadraoModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header py-2"><h5 class="modal-title" data-requisitos-padrao-titulo></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><textarea class="form-control" readonly data-requisitos-padrao-texto></textarea></div></div></div></div>').appendTo('body'); $modal.find('[data-requisitos-padrao-titulo]').text(T('modulolegal_requisitoslegais.coluna.PADRAO', 'Padrão') + (code ? ' - ' + code : '')); $modal.find('[data-requisitos-padrao-texto]').val(text); bootstrap.Modal.getOrCreateInstance($modal[0]).show(); });
        $fragment.on('click', '[data-open-legislacao-pdf]', function (event) { event.stopPropagation(); var code = $.trim($(this).closest('tr').find('[data-column="CODIGO"]').text()); if (!code) return; var url = 'legislacao_pdf.php?codigo=' + encodeURIComponent(code), $modal = $('#requisitosPdfModal'); if (!$modal.length) $modal = $('<div class="modal fade requisitos-modal-90" id="requisitosPdfModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Texto da Lei: ' + $('<div>').text(code).html() + '</h5><a class="btn btn-sm btn-outline-primary" data-requisitos-pdf-download download title="Baixar PDF"><i class="bi bi-download"></i></a><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-0"><iframe data-requisitos-pdf-frame style="width:100%;height:100%;border:0"></iframe></div></div></div></div>').appendTo('body'); $modal.find('[data-requisitos-pdf-download]').attr('href', url).end().find('[data-requisitos-pdf-frame]').attr('src', url); bootstrap.Modal.getOrCreateInstance($modal[0]).show(); });
        $fragment.on('click', '[data-open-questionnaire]', function () { var $row = $table.find('tbody tr.selected'), leg = $.trim($row.find('[data-column="CODLEGISLACAO"]').text()), unit = $.trim($row.find('[data-column="CODUNIDADE"]').text()); if (!$row.length || !leg) return; var host = window.parent && window.parent.GreenPortalPopups ? window.parent : window, title = String($(this).attr('title') || T('modulolegal_requisitoslegais.botao.questionario', 'Questionário Legal')), url = (host.greenPortalBaseUrl || '') + '/principal/questionario_execucao.php?contexto=LEGAL&filtros=' + encodeURIComponent(JSON.stringify({ CODLEGISLACAO: leg, CODUNIDADE: unit })); if (host.GreenPortalPopups && host.jQuery) { var frame = host.jQuery('<iframe>', { title: title, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url); host.GreenPortalPopups.transacao({ titulo: title, conteudo: frame }); } else window.open(url, '_blank'); });
        // 08/12/2026: cada coluna de situação diz de onde vem (dica no título) e % / Risco vazios dizem por quê
        var lgReq = String(document.documentElement.lang || 'pt').slice(0, 2).toLowerCase(), L3 = function (pt, en, es) { return lgReq === 'en' ? en : (lgReq === 'es' ? es : pt); };
        var dicasCol = {
            CODIGO: T('modulolegal_requisitoslegais.dica.CODIGO', L3('Código da lei. O ícone do olho no Padrão abre o texto da lei.', 'Law code. The eye icon in Standard opens the law text.', 'Código de la ley. El ícono del ojo en Patrón abre el texto de la ley.')),
            ATENDIDO: T('modulolegal_requisitoslegais.dica.ATENDIDO', L3('Atendimento DECLARADO pelo responsável na avaliação (Situação). É a opinião de quem avaliou.', 'Compliance DECLARED by the person responsible in the review (Status).', 'Cumplimiento DECLARADO por el responsable en la evaluación (Situación).')),
            SITUACAO_CALCULADA: T('modulolegal_requisitoslegais.dica.SITUACAO_CALCULADA', L3('Situação CALCULADA pelo sistema a partir das evidências vinculadas (licenças, medições, treinamentos, infraestrutura, controles, fornecedores). "Sem evidências vinculadas" = nada foi associado ao requisito ainda.', 'Status CALCULATED by the system from the linked evidence (licenses, measurements, training, infrastructure, controls, suppliers). "No linked evidence" = nothing associated yet.', 'Situación CALCULADA por el sistema a partir de las evidencias vinculadas. "Sin evidencias vinculadas" = aún no se asoció nada.')),
            DIVERGENCIA: T('modulolegal_requisitoslegais.dica.DIVERGENCIA', L3('"Sim" quando o atendimento declarado é diferente do calculado pelas evidências. Confira as evidências ou revise a avaliação.', '"Yes" when declared compliance differs from the calculated one. Check the evidence or review the assessment.', '"Sí" cuando el cumplimiento declarado difiere del calculado. Revise las evidencias o la evaluación.')),
            SITUACAO_CONSOLIDADA: T('modulolegal_requisitoslegais.dica.SITUACAO_CONSOLIDADA', L3('Situação final usada nos relatórios e painéis, juntando o declarado e o calculado.', 'Final status used in reports and dashboards, combining declared and calculated.', 'Situación final usada en informes y paneles, combinando lo declarado y lo calculado.')),
            PCT_ATENDIMENTO: T('modulolegal_requisitoslegais.dica.PCT_ATENDIMENTO', L3('Percentual dos itens de evidência atendidos. Vazio = ainda não há evidência vinculada para calcular.', 'Share of evidence items met. Empty = no linked evidence to calculate yet.', 'Porcentaje de ítems de evidencia atendidos. Vacío = aún no hay evidencia vinculada.')),
            RISCO_REQUISITO: T('modulolegal_requisitoslegais.dica.RISCO_REQUISITO', L3('Risco do requisito (severidade × probabilidade dos itens). Vazio = os itens ainda não têm risco avaliado (botão Situação).', 'Requirement risk (severity × probability of the items). Empty = items not risk-assessed yet (Status button).', 'Riesgo del requisito (severidad × probabilidad). Vacío = ítems aún sin riesgo evaluado (botón Situación).'))
        };
        var vazioTxt = { PCT_ATENDIMENTO: L3('sem evidência', 'no evidence', 'sin evidencia'), RISCO_REQUISITO: L3('não avaliado', 'not assessed', 'no evaluado') };
        function explicarColunas() {
            Object.keys(dicasCol).forEach(function (c) { $table.find('thead th[data-column="' + c + '"]').attr('title', dicasCol[c]); });
            Object.keys(vazioTxt).forEach(function (c) { $table.find('tbody td[data-column="' + c + '"]').each(function () { var $td = $(this); if ($.trim($td.text()) === '' && !$td.find('input, select').length) $td.html('<span class="text-muted fst-italic" style="font-size:11px">' + vazioTxt[c] + '</span>').attr('title', dicasCol[c]); }); });
        }
        // 08/12/2026 (fase 3 da análise de usabilidade): "Próximo passo" em cada linha, atalhos de foco e aviso de seleção
        var TXP = {
            col: L3('Próximo passo', 'Next step', 'Próximo paso'),
            col_d: L3('O que falta fazer neste requisito. Clique para ir direto à tela certa.', 'What is missing for this requirement. Click to go to the right screen.', 'Lo que falta en este requisito. Haga clic para ir a la pantalla correcta.'),
            resp: L3('Definir o responsável', 'Assign the person responsible', 'Definir el responsable'),
            avaliar: L3('Avaliar o atendimento', 'Assess compliance', 'Evaluar el cumplimiento'),
            evid: L3('Vincular evidência', 'Link evidence', 'Vincular evidencia'),
            div: L3('Revisar a divergência', 'Review the divergence', 'Revisar la divergencia'),
            crit: L3('Tratar pendências críticas', 'Handle critical issues', 'Tratar pendientes críticos'),
            risco: L3('Avaliar o risco dos itens', 'Assess item risk', 'Evaluar el riesgo de los ítems'),
            ok: L3('Em dia', 'Up to date', 'Al día'),
            ev_msg: L3('Escolha em ASSOCIAÇÕES (botões destacados) o tipo de evidência deste requisito: Licenças, Medição, Treinamentos, Infraestrutura, Controles ou Fornecedores.', 'Choose in ASSOCIATIONS (highlighted buttons) the evidence type: Licenses, Measurement, Training, Infrastructure, Controls or Suppliers.', 'Elija en ASOCIACIONES (botones destacados) el tipo de evidencia: Licencias, Medición, Capacitaciones, Infraestructura, Controles o Proveedores.'),
            escolhido: L3('Requisito escolhido:', 'Selected requirement:', 'Requisito elegido:'),
            sem_meus: L3('Você não é responsável por nenhum requisito nesta empresa.', 'You are not responsible for any requirement in this company.', 'Usted no es responsable de ningún requisito en esta empresa.')
        };
        TXP.dica = { resp: L3('Ninguém responde por este requisito. Abra Situação e escolha o responsável.', 'Nobody is responsible. Open Status and choose the person.', 'Nadie responde. Abra Situación y elija el responsable.'),
            avaliar: L3('O atendimento ainda não foi avaliado. Abra Situação e informe se atende.', 'Compliance not assessed yet. Open Status and inform it.', 'Cumplimiento aún no evaluado. Abra Situación e indíquelo.'),
            evid: L3('Nada comprova o atendimento. Vincule uma licença, medição, treinamento, infraestrutura, controle ou fornecedor.', 'Nothing proves compliance. Link a license, measurement, training, infrastructure, control or supplier.', 'Nada demuestra el cumplimiento. Vincule una licencia, medición, capacitación, infraestructura, control o proveedor.'),
            div: L3('O declarado é diferente do calculado pelas evidências. Abra Situação e revise.', 'Declared differs from calculated. Open Status and review.', 'Lo declarado difiere de lo calculado. Abra Situación y revise.'),
            crit: L3('Há itens críticos. Abra Situação para ver e tratar.', 'There are critical items. Open Status to handle them.', 'Hay ítems críticos. Abra Situación para tratarlos.'),
            risco: L3('Há itens sem risco avaliado. Abra Situação e avalie severidade × probabilidade.', 'Items without risk assessment. Open Status and assess severity × probability.', 'Ítems sin riesgo evaluado. Abra Situación y evalúe severidad × probabilidad.'),
            ok: L3('Avaliado, com evidência e sem pendências.', 'Assessed, with evidence and no issues.', 'Evaluado, con evidencia y sin pendientes.') };
        function cel(tr, c) { return $.trim($(tr).find('td[data-column="' + c + '"]').first().text()); }
        function semAc(v) { return String(v || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase(); }
        function passo(tr) {
            var resp = cel(tr, 'RESPONSAVEL_IDS').replace(/[,\s]/g, ''), at = semAc(cel(tr, 'ATENDIDO')), calc = semAc(cel(tr, 'SITUACAO_CALCULADA')), div = semAc(cel(tr, 'DIVERGENCIA'));
            var crit = parseInt(cel(tr, 'PENDENCIAS_CRITICAS'), 10) || 0, semRisco = parseInt(cel(tr, 'ITENS_SEM_RISCO'), 10) || 0;
            if ($(tr).find('td[data-column="RESPONSAVEL_IDS"]').length && !resp) return 'resp';
            if (at === '' || at.indexOf('NAO AVALIADO') === 0 || at.indexOf('INDEFINIDO') >= 0) return 'avaliar';
            if (calc.indexOf('SEM EVID') === 0) return 'evid';
            if (div === 'SIM') return 'div';
            if (crit > 0) return 'crit';
            if (semRisco > 0) return 'risco';
            return 'ok';
        }
        // 08/12/2026: coluna "Próximo passo" retirada a pedido do usuário (a barra Etapas do processo já indica o que falta)
        function proximosPassos() { $table.find('.req-prox-col').remove(); }
        $table.on('click', '[data-req-prox]', function (ev) {
            ev.preventDefault(); ev.stopPropagation();
            var k = $(this).data('req-prox'), $tr = $(this).closest('tr');
            $tr.trigger('click');
            window.setTimeout(function () {
                if (k === 'evid') {
                    var $g = $fragment.find('[data-req-grupo="correlacionamentos"]').first();
                    $g.removeClass('req-grupo-destaque'); void ($g[0] && $g[0].offsetWidth); $g.addClass('req-grupo-destaque');
                    $fragment.find('[data-req-aviso-selecao]').removeClass('ok').html('<i class="bi bi-arrow-up-circle me-1"></i>' + TXP.ev_msg);
                } else $fragment.find('[data-open-requisito-popup="situacao"]').first().trigger('click');
            }, 60);
        });
        // aviso de seleção: diz qual requisito está escolhido
        function avisoSelecao() {
            var $sel = $table.find('tbody tr.selected').first(), $av = $fragment.find('[data-req-aviso-selecao]');
            if ($sel.length) $av.addClass('ok').html('<i class="bi bi-hand-index-thumb me-1"></i>' + TXP.escolhido + ' <b>' + $('<i>').text(cel($sel[0], 'CODIGO')).html() + '</b> · ' + $('<i>').text(cel($sel[0], 'UNIDADE')).html());
        }
        $table.on('click', 'tbody tr', function () { window.setTimeout(avisoSelecao, 0); });
        // atalhos de foco (usam os mesmos filtros da tela)
        var focoCampos = { meus: '#requisitosResponsavel', sem_evidencia: '#requisitosSemEvidencia', nao_avaliado: '[data-column-filter="ATENDIDO"]', divergencia: '[data-column-filter="DIVERGENCIA"]' };
        function focoValor(k) {
            if (k === 'meus') return ',' + String($fragment.data('usuario-atual') || '') + ',';
            if (k === 'sem_evidencia') return '1';
            var $s = $fragment.find(focoCampos[k]).first(), alvo = k === 'divergencia' ? 'SIM' : 'NAO AVALIADO', v = '';
            $s.find('option').each(function () { if (semAc($(this).val()).indexOf(alvo) === 0 || semAc($(this).text()).indexOf(alvo) === 0) { v = $(this).val(); return false; } });
            return v;
        }
        function focoAtivo() { $fragment.find('[data-req-foco]').each(function () { var k = $(this).data('req-foco'); if (k === 'limpar') return; var $c = $fragment.find(focoCampos[k]).first(); $(this).toggleClass('ativo', !!$c.length && String($c.val() || '') !== '' && String($c.val()) === focoValor(k)); }); }
        $fragment.on('click', '[data-req-foco]', function () {
            var k = $(this).data('req-foco'), $ult = null;
            if (k !== 'limpar') { var v = focoValor(k), $c = $fragment.find(focoCampos[k]).first(); if (!$c.length || !v || !$c.find('option').filter(function () { return String($(this).val()) === v; }).length) { if (k === 'meus') $fragment.find('[data-req-aviso-selecao]').removeClass('ok').text(TXP.sem_meus); return; } }
            Object.keys(focoCampos).forEach(function (f) { var $c = $fragment.find(focoCampos[f]).first(); if (!$c.length) return; var novo = f === k ? focoValor(f) : ''; if (String($c.val() || '') !== novo) { $c.val(novo); $ult = $c; } });
            if ($ult) $ult.trigger('change');
            focoAtivo();
        });
        // 08/12/2026 (fase 4): estrelas na coluna Lei quando há análise de IA com sugestões esperando decisão
        var iaTxt = L3('Análise de IA com {n} sugestão(ões) esperando sua decisão. Clique para ver e aprovar ou rejeitar.', 'AI analysis with {n} suggestion(s) waiting for your decision. Click to review.', 'Análisis de IA con {n} sugerencia(s) esperando su decisión. Haga clic para revisar.');
        function iaPendentes() {
            var legs = [];
            $table.find('tbody > tr[data-key]').each(function () { var l = cel(this, 'CODLEGISLACAO'); if (/^\d+$/.test(l) && legs.indexOf(l) < 0) legs.push(l); });
            if (!legs.length) return;
            fetch(new URL('api/requisito_associacoes.php?acao=ia&legs=' + legs.join(','), window.location.href).toString(), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
                if (!j || !j.ok) return;
                $table.find('tbody > tr[data-key]').each(function () {
                    var x = (j.ia || {})[cel(this, 'CODLEGISLACAO')], $c = $(this).find('td[data-column="CODIGO"]').first();
                    $c.find('.req-ia').remove();
                    if (x && x.pend > 0) $c.append($('<button type="button" class="req-ia" style="border:0;background:transparent;padding:0 0 0 4px;color:#d4a017" data-req-ia-sol="' + x.sol + '"><i class="bi bi-stars"></i></button>').attr('title', iaTxt.replace('{n}', x.pend)));
                });
            }).catch(function () { /* sem ícone */ });
        }
        $table.on('click', '[data-req-ia-sol]', function (ev) {
            ev.preventDefault(); ev.stopPropagation();
            var sol = $(this).data('req-ia-sol'), url = new URL('ia_potenciais_resultado.php?codsolicitacao=' + encodeURIComponent(sol), window.location.href).toString(), host = window.parent && window.parent.GreenPortalPopups ? window.parent : window;
            if (host.GreenPortalPopups && host.jQuery) host.GreenPortalPopups.transacao({ titulo: L3('Análises de IA (potenciais)', 'AI analyses (potentials)', 'Análisis de IA (potenciales)') + ' — ' + cel($(this).closest('tr')[0], 'CODIGO'), conteudo: host.jQuery('<iframe>', { style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url) });
            else window.open(url, '_blank');
        });
        $fragment.on('gridPageLoaded', function () { apply(); updateButtons(); updateControlButton(); explicarColunas(); proximosPassos(); focoAtivo(); avisoSelecao(); iaPendentes(); });
        apply(); updateButtons(); updateControlButton(); explicarColunas(); proximosPassos(); focoAtivo(); iaPendentes();
        window.setTimeout(proximosPassos, 600);
    });
}(jQuery));
(function($){
    function T(chave, padrao) { return typeof window.greenT === 'function' ? window.greenT(chave, padrao) : padrao; }
    $(function(){
        function openIaResult(requestId, code, resultUrl) {
            var host = window.parent && window.parent.GreenPortalPopups ? window.parent : window, popup = host.GreenPortalPopups, title = T('modulolegal_requisitoslegais.titulo.requisito', 'Requisito legal') + ' - ' + (code || '');
            if (!requestId || !popup || !host.jQuery) return;
            var url = resultUrl || new URL('ia_potenciais_resultado.php?codsolicitacao=' + encodeURIComponent(requestId), window.location.href).toString();
            if (url.charAt(0) === '/') url = new URL(url, window.location.origin).toString();
            var frame = host.jQuery('<iframe>', { title: title, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url);
            popup.transacao({ titulo: title, conteudo: frame });
        }
        $(document).on('click', '[data-request-ia-analysis]', function(){
            var $button=$(this), $fragment=$button.closest('[data-grid-config]'), $row=$fragment.find('tbody tr.selected').first();
            if(!$row.length){ window.GPDialogo.aviso(T('modulolegal_requisitoslegais.msg.selecione_requisito', 'Selecione um requisito legal.')); return; }
            var context={};
            $row.find('[data-column]').each(function(){ context[$(this).data('column')]=$.trim($(this).text()); });
            $button.prop('disabled',true);
            // 07/12/2026: pedir a análise só registra o pedido na fila (serviço Inteligência Artificial) e avisa; o resultado chega pelos Alertas
            var data=new FormData(); data.append('action','request_ia_analysis'); data.append('contexto',JSON.stringify(context));
            fetch(window.location.href,{method:'POST',body:data,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}})
                .then(function(response){return response.json().then(function(body){return {ok:response.ok,body:body};});})
                .then(function(requestResult){
                    if(!requestResult.body.ok) throw new Error(requestResult.body.message || T('modulolegal_requisitoslegais.erro.solicitar_analise', 'Não foi possível solicitar a análise.'));
                    window.GPDialogo.aviso(requestResult.body.message || T('modulolegal_requisitoslegais.msg.analise_registrada', 'Análise registrada. Aguarde alguns instantes e consulte em Alertas se a análise terminou.'), 'sucesso');
                    $button.prop('disabled',false);
                })
                .catch(function(error){ window.GPDialogo.aviso(error.message || T('modulolegal_requisitoslegais.erro.solicitar_analise_ia', 'Não foi possível solicitar a análise de IA.')); $button.prop('disabled',false); });
        });
    });
}(jQuery));
