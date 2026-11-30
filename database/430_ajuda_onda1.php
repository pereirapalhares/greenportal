<?php
declare(strict_types=1);
// Migração 430 — Ajuda das telas (onda 1 da revisão de 30/11/2026): Licenças, Minhas Licenças, Controle, Treinamentos, InfraEstrutura,
// Plano de Medição e Monitoramento, Requisitos legais, Legislação e Regras de e-mail.
// Trecho <!-- ml430 --> acrescentado (ou trocado, ao rodar de novo) à ajuda da tela em ajuda_transacoes (universal).
// 'trocas': correções no texto antigo, fora das marcas (regex => texto), aplicadas só quando o trecho antigo ainda existe.
// Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.

$grid = [
    'pt' => '<p><strong>Recursos da barra (todos os cadastros)</strong></p><ul>'
        . '<li><strong>Duplicar</strong>: copia a linha selecionada para uma linha nova; ajuste o que precisar e clique em Salvar (nada é gravado antes).</li>'
        . '<li><strong>Histórico de alterações</strong>: mostra cada inclusão, alteração e exclusão do registro selecionado — quem fez, quando, por qual tela, o valor anterior e o novo.</li>'
        . '<li><strong>Responsáveis do registro</strong>: quem responde pela linha selecionada — o responsável gravado, as responsabilidades atribuídas e as regras de <em>Responsáveis e avisos</em> do módulo.</li>'
        . '<li><strong>Números nos botões</strong> de associação: verde = quantos itens já estão ligados; cinza = nenhum. Na barra de etapas, "Associações: x de y" resume o que falta (passe o mouse).</li>'
        . '<li><strong>Filtros</strong>: o grid lembra o último filtro de cada tela neste navegador, também depois do F5. <em>Filtros favoritos</em> (estrela) guarda combinações para usar de novo.</li>'
        . '<li><strong>Exportar Excel</strong>: leva as colunas visíveis com os filtros e a busca. A planilha traz só os dados da empresa em que você entrou, com o nome dela no cabeçalho e no nome do arquivo, e chega pelo sino de alertas.</li></ul>',
    'en' => '<p><strong>Toolbar features (all registers)</strong></p><ul>'
        . '<li><strong>Duplicate</strong>: copies the selected row to a new row; adjust what you need and click Save (nothing is saved before that).</li>'
        . '<li><strong>Change history</strong>: every insert, change and deletion of the selected record — who, when, from which screen, the old and the new value.</li>'
        . '<li><strong>Record owners</strong>: who answers for the selected row — the saved owner, the assigned responsibilities and the module rules in <em>Owners and notices</em>.</li>'
        . '<li><strong>Numbers on the buttons</strong> of the associations: green = how many items are linked; grey = none. In the steps bar, "Associations: x of y" summarizes what is missing (hover over it).</li>'
        . '<li><strong>Filters</strong>: the grid remembers the last filter of each screen in this browser, also after F5. <em>Favorite filters</em> (star) saves combinations to use again.</li>'
        . '<li><strong>Export to Excel</strong>: the visible columns with the filters and search. The spreadsheet only has data of the company you are logged into, with its name in the header and in the file name, and arrives through the alerts bell.</li></ul>',
    'es' => '<p><strong>Recursos de la barra (todos los registros)</strong></p><ul>'
        . '<li><strong>Duplicar</strong>: copia la fila seleccionada a una fila nueva; ajuste lo necesario y haga clic en Guardar (nada se graba antes).</li>'
        . '<li><strong>Historial de cambios</strong>: cada inclusión, cambio y eliminación del registro seleccionado — quién, cuándo, desde qué pantalla, el valor anterior y el nuevo.</li>'
        . '<li><strong>Responsables del registro</strong>: quién responde por la fila seleccionada — el responsable grabado, las responsabilidades asignadas y las reglas de <em>Responsables y avisos</em> del módulo.</li>'
        . '<li><strong>Números en los botones</strong> de asociación: verde = cuántos ítems ya están vinculados; gris = ninguno. En la barra de etapas, "Asociaciones: x de y" resume lo que falta (pase el mouse).</li>'
        . '<li><strong>Filtros</strong>: la grilla recuerda el último filtro de cada pantalla en este navegador, también después de F5. <em>Filtros favoritos</em> (estrella) guarda combinaciones para usar de nuevo.</li>'
        . '<li><strong>Exportar a Excel</strong>: las columnas visibles con los filtros y la búsqueda. La planilla solo trae datos de la empresa en la que usted entró, con su nombre en el encabezado y en el nombre del archivo, y llega por la campana de alertas.</li></ul>',
];

// Licenças (situação, protocolo, validade, versões) — comum a Licenças e Minhas Licenças
$lic = [
    'pt' => '<p><strong>Situação da licença</strong></p><ul>'
        . '<li>As colunas <em>Situação da licença</em> e <em>Motivo da situação</em> são calculadas: Válida, Vencida, Válida (em protocolo), Em protocolo (prazo não informado), Sem validade (não vence), Sem data de vencimento, Entrega periódica e Arquivada. O ícone no início da linha resume a situação; passe o mouse para ver o motivo.</li>'
        . '<li><strong>Validade inexistente?</strong> = Sim: a licença não vence (diferente de deixar a Data de Vencimento em branco).</li>'
        . '<li><strong>Validade recorrente?</strong> = Sim e <strong>Recorrência (meses)</strong>: a validade se renova sozinha a partir da Data de Vencimento; o <em>Próximo vencimento</em> mostra o ciclo em vigor (ex.: 30/06/2025 + 12 meses → 30/06/2027).</li>'
        . '<li><strong>Arquivada?</strong> = Sim: a licença sai dos indicadores, da Home e dos avisos de prazo (ícone de inativa). Volte para Não para reativar.</li>'
        . '<li><strong>Protocolo de renovação</strong>: marque <em>Em protocolo?</em> e informe <em>Protocolado em</em> (não pode ser depois de hoje), o <em>Número do protocolo</em> e <em>Protocolado no prazo?</em>. Protocolada no prazo, a licença vencida fica <em>Válida (em protocolo)</em> até a resposta do órgão; sem essas datas, fica <em>Em protocolo (prazo não informado)</em>.</li></ul>'
        . '<p><strong>Versões da licença (renovação)</strong></p><ul>'
        . '<li>Em <strong>Arquivos</strong>, enviar o documento novo cria uma <strong>versão</strong> da licença (1.1, 1.2…) com situação <em>Processando</em>; a versão nova já leva unidade, responsável, risco, recorrência e protocolo da atual.</li>'
        . '<li><strong>Analisar com IA</strong> lê o documento (a análise leva alguns minutos) e abre a <em>Revisão dos dados</em>: confira validade, descrição, atividade, órgão emissor, número da licença e observação. Campo que a IA não encontrou fica com o valor atual da licença.</li>'
        . '<li><strong>Confirmar e gravar</strong>: a versão nova passa a <em>Ativa</em>, a anterior fica <em>Substituída</em> e os vínculos (requisitos, responsabilidades, arquivos de conteúdo) passam para a nova. O grid mostra só a versão ativa; as anteriores ficam na aba <em>Histórico de versões</em> da janela Arquivos.</li>'
        . '<li><strong>Atividade</strong>, <strong>Órgão emissor</strong> e <strong>Número da licença</strong> aparecem no grid e podem ser digitados ou vir da análise da IA.</li></ul>',
    'en' => '<p><strong>License status</strong></p><ul>'
        . '<li>The <em>License status</em> and <em>Status reason</em> columns are calculated: Valid, Expired, Valid (renewal filed), Filed (deadline not informed), No expiry, No due date, Periodic delivery and Archived. The icon at the start of the row summarizes the status; hover over it to see why.</li>'
        . '<li><strong>No expiry?</strong> = Yes: the license does not expire (different from leaving the due date blank).</li>'
        . '<li><strong>Recurring validity?</strong> = Yes and <strong>Recurrence (months)</strong>: the validity renews itself from the due date; <em>Next due date</em> shows the current cycle (e.g. 06/30/2025 + 12 months → 06/30/2027).</li>'
        . '<li><strong>Archived?</strong> = Yes: the license leaves the indicators, the Home and the deadline notices (inactive icon). Set it back to No to reactivate.</li>'
        . '<li><strong>Renewal filing</strong>: check <em>Filed?</em> and enter <em>Filed on</em> (not after today), the <em>Filing number</em> and <em>Filed on time?</em>. Filed on time, an expired license stays <em>Valid (renewal filed)</em> until the agency answers; without these dates it shows <em>Filed (deadline not informed)</em>.</li></ul>'
        . '<p><strong>License versions (renewal)</strong></p><ul>'
        . '<li>In <strong>Files</strong>, uploading the new document creates a <strong>version</strong> of the license (1.1, 1.2…) in <em>Processing</em>; it already takes the unit, owner, risk, recurrence and filing of the current one.</li>'
        . '<li><strong>Analyze with AI</strong> reads the document (it takes a few minutes) and opens the <em>Data review</em>: check validity, description, activity, issuing agency, license number and note. A field the AI did not find keeps the current value.</li>'
        . '<li><strong>Confirm and save</strong>: the new version becomes <em>Active</em>, the previous one <em>Replaced</em>, and the links (requirements, responsibilities, content files) move to the new one. The grid shows only the active version; older ones stay in the <em>Version history</em> tab of the Files window.</li>'
        . '<li><strong>Activity</strong>, <strong>Issuing agency</strong> and <strong>License number</strong> are shown in the grid and can be typed or come from the AI analysis.</li></ul>',
    'es' => '<p><strong>Situación de la licencia</strong></p><ul>'
        . '<li>Las columnas <em>Situación de la licencia</em> y <em>Motivo de la situación</em> son calculadas: Válida, Vencida, Válida (en trámite), En trámite (plazo no informado), Sin validez (no vence), Sin fecha de vencimiento, Entrega periódica y Archivada. El ícono al inicio de la fila resume la situación; pase el mouse para ver el motivo.</li>'
        . '<li><strong>¿Sin validez?</strong> = Sí: la licencia no vence (distinto de dejar en blanco la fecha de vencimiento).</li>'
        . '<li><strong>¿Validez recurrente?</strong> = Sí y <strong>Recurrencia (meses)</strong>: la validez se renueva sola desde la fecha de vencimiento; <em>Próximo vencimiento</em> muestra el ciclo vigente (ej.: 30/06/2025 + 12 meses → 30/06/2027).</li>'
        . '<li><strong>¿Archivada?</strong> = Sí: la licencia sale de los indicadores, del Inicio y de los avisos de plazo (ícono de inactiva). Vuelva a No para reactivarla.</li>'
        . '<li><strong>Trámite de renovación</strong>: marque <em>¿En trámite?</em> e informe <em>Tramitada el</em> (no puede ser posterior a hoy), el <em>Número de trámite</em> y <em>¿Tramitada en plazo?</em>. Tramitada en plazo, la licencia vencida queda <em>Válida (en trámite)</em> hasta la respuesta del órgano; sin esas fechas queda <em>En trámite (plazo no informado)</em>.</li></ul>'
        . '<p><strong>Versiones de la licencia (renovación)</strong></p><ul>'
        . '<li>En <strong>Archivos</strong>, enviar el documento nuevo crea una <strong>versión</strong> de la licencia (1.1, 1.2…) en <em>Procesando</em>; ya lleva unidad, responsable, riesgo, recurrencia y trámite de la actual.</li>'
        . '<li><strong>Analizar con IA</strong> lee el documento (tarda algunos minutos) y abre la <em>Revisión de los datos</em>: verifique validez, descripción, actividad, órgano emisor, número de licencia y observación. El campo que la IA no encontró mantiene el valor actual.</li>'
        . '<li><strong>Confirmar y grabar</strong>: la versión nueva pasa a <em>Activa</em>, la anterior queda <em>Sustituida</em> y los vínculos (requisitos, responsabilidades, archivos de contenido) pasan a la nueva. La grilla muestra solo la versión activa; las anteriores quedan en la pestaña <em>Historial de versiones</em> de la ventana Archivos.</li>'
        . '<li><strong>Actividad</strong>, <strong>Órgano emisor</strong> y <strong>Número de licencia</strong> aparecen en la grilla y pueden escribirse o venir del análisis de la IA.</li></ul>',
];

// troca: "Cores das linhas" (as linhas não são mais pintadas desde a onda 1 — ícones de status)
$semCores = [
    'pt' => ['~<li><strong>Cores das linhas</strong>:.*?</li>~s' => '<li><strong>Situação</strong>: o ícone no início de cada linha mostra a situação da licença (veja "Situação da licença" abaixo).</li>'],
    'en' => ['~<li><strong>Row colors</strong>:.*?</li>~s' => '<li><strong>Status</strong>: the icon at the start of each row shows the license status (see "License status" below).</li>'],
    'es' => ['~<li><strong>Colores de las filas</strong>:.*?</li>~s' => '<li><strong>Situación</strong>: el ícono al inicio de cada fila muestra la situación de la licencia (vea "Situación de la licencia" abajo).</li>'],
];

$telas = [];

$telas['manutencaolegal_licencas'] = [
    'titulo' => ['pt' => 'Licenças', 'en' => 'Licenses', 'es' => 'Licencias'],
    'trocas' => $semCores,
    'pt' => '<p><strong>Atualização de 30/11/2026</strong></p><ul>'
        . '<li><strong>Unidade</strong>: escolhida na própria linha (lista das unidades da empresa). Licença sem unidade fica fora das regras de Responsáveis e avisos por unidade.</li>'
        . '<li><strong>Campos personalizados</strong> (botão): os campos extras que o ADMINISTRADOR cria em Módulo Legal › Campos personalizados (Licenças) — texto, número, data, lista ou Sim/Não, alguns obrigatórios. Os valores valem para todas as versões da licença.</li>'
        . '<li><strong>Requisitos e documentos</strong> (botão): os requisitos legais ligados à licença selecionada, na mesma tela de Requisitos legais, já filtrada pela licença.</li>'
        . '<li><strong>Responsáveis e avisos (Licenças)</strong>: regras por Tipo documental × Unidade dizem quem responde pelas licenças e quem recebe os avisos de prazo, sem gravar nada em cada licença.</li></ul>'
        . $lic['pt'] . $grid['pt'],
    'en' => '<p><strong>Update of 11/30/2026</strong></p><ul>'
        . '<li><strong>Unit</strong>: chosen in the row itself (list of the company units). A license without a unit is left out of the unit rules of Owners and notices.</li>'
        . '<li><strong>Custom fields</strong> (button): extra fields the ADMINISTRATOR creates in Legal Module › Custom fields (Licenses) — text, number, date, list or Yes/No, some required. The values apply to all versions of the license.</li>'
        . '<li><strong>Requirements and documents</strong> (button): the legal requirements linked to the selected license, in the Legal requirements screen already filtered by the license.</li>'
        . '<li><strong>Owners and notices (Licenses)</strong>: rules by Document type × Unit define who answers for the licenses and who receives the deadline notices, without saving anything in each license.</li></ul>'
        . $lic['en'] . $grid['en'],
    'es' => '<p><strong>Actualización del 30/11/2026</strong></p><ul>'
        . '<li><strong>Unidad</strong>: se elige en la propia fila (lista de las unidades de la empresa). La licencia sin unidad queda fuera de las reglas de Responsables y avisos por unidad.</li>'
        . '<li><strong>Campos personalizados</strong> (botón): los campos extra que el ADMINISTRADOR crea en Módulo Legal › Campos personalizados (Licencias) — texto, número, fecha, lista o Sí/No, algunos obligatorios. Los valores valen para todas las versiones de la licencia.</li>'
        . '<li><strong>Requisitos y documentos</strong> (botón): los requisitos legales vinculados a la licencia seleccionada, en la pantalla de Requisitos legales ya filtrada por la licencia.</li>'
        . '<li><strong>Responsables y avisos (Licencias)</strong>: reglas por Tipo documental × Unidad definen quién responde por las licencias y quién recibe los avisos de plazo, sin grabar nada en cada licencia.</li></ul>'
        . $lic['es'] . $grid['es'],
];

$telas['minhas_licencas'] = [
    'titulo' => ['pt' => 'Minhas Licenças', 'en' => 'My Licenses', 'es' => 'Mis Licencias'],
    'trocas' => $semCores,
    'pt' => '<p><strong>Atualização de 30/11/2026</strong></p><ul><li>Aparecem as licenças em que você é o responsável, tem uma responsabilidade atribuída ou entra por uma regra de <em>Responsáveis e avisos (Licenças)</em>. Licenças arquivadas não geram pendência.</li>'
        . '<li><strong>Campos personalizados</strong> e <strong>Requisitos e documentos</strong> abrem pelos botões, como em Licenças.</li></ul>'
        . $lic['pt'] . $grid['pt'],
    'en' => '<p><strong>Update of 11/30/2026</strong></p><ul><li>Shows the licenses where you are the owner, have an assigned responsibility or enter through a rule of <em>Owners and notices (Licenses)</em>. Archived licenses do not create pending items.</li>'
        . '<li><strong>Custom fields</strong> and <strong>Requirements and documents</strong> open from the buttons, as in Licenses.</li></ul>'
        . $lic['en'] . $grid['en'],
    'es' => '<p><strong>Actualización del 30/11/2026</strong></p><ul><li>Aparecen las licencias en las que usted es el responsable, tiene una responsabilidad asignada o entra por una regla de <em>Responsables y avisos (Licencias)</em>. Las licencias archivadas no generan pendientes.</li>'
        . '<li><strong>Campos personalizados</strong> y <strong>Requisitos y documentos</strong> se abren por los botones, como en Licencias.</li></ul>'
        . $lic['es'] . $grid['es'],
];

$telas['modulolegal_controle'] = [
    'titulo' => ['pt' => 'Controle', 'en' => 'Control', 'es' => 'Control'],
    'pt' => '<p><strong>Campos do controle</strong></p><ul>'
        . '<li><strong>Tipo de controle</strong>: escolhido na lista mantida em Módulo Legal › Tipos de controle (só os ativos). Usado também nas regras de Responsáveis e avisos (Controles).</li>'
        . '<li><strong>Versão</strong> (00 na inclusão), <strong>Origem</strong> (Interno ou Externo) e <strong>Emitido por (externo)</strong>: para documento externo, a empresa ou pessoa que o emitiu (cliente, laboratório, órgão).</li>'
        . '<li><strong>Emitente</strong> e <strong>Data de criação</strong>: preenchidos pelo sistema (quem criou e quando). <strong>Revisor</strong>, <strong>Aprovador</strong> e <strong>Documento de nível superior</strong> (outro controle da empresa) completam a hierarquia.</li>'
        . '<li><strong>Data de vencimento</strong> e <strong>Dias de reação</strong>: a <em>Data de reação</em> é calculada (vencimento − dias de reação).</li>'
        . '<li><strong>Necessita treinamento?</strong>, <strong>Notificar alteração?</strong>, <strong>Prazo de guarda</strong>, <strong>Forma de descarte</strong>, <strong>Controle / influência</strong> e <strong>Observação</strong>.</li></ul>'
        . '<p><strong>Preenchimento pela IA</strong></p><p>Em Arquivos, <em>Analisar com IA</em> lê o documento e propõe código, título, versão, origem, emitente, revisor, aprovador, documento superior, datas, prazo de guarda, forma de descarte, treinamento, notificação e observação. Tudo passa pela revisão antes de gravar; campo vazio na sugestão não apaga o cadastro.</p>'
        . '<p><strong>Avisos de prazo</strong></p><p>Vencimento em até 30 dias e data de reação atingida avisam quem tem a responsabilidade atribuída e as regras de <em>Responsáveis e avisos (Controles)</em> com Prazos marcado (Alertas e e-mail, conforme Minha conta).</p>'
        . $grid['pt'],
    'en' => '<p><strong>Control fields</strong></p><ul>'
        . '<li><strong>Control type</strong>: chosen from the list kept in Legal Module › Control types (active ones only). Also used in the rules of Owners and notices (Controls).</li>'
        . '<li><strong>Version</strong> (00 when added), <strong>Origin</strong> (Internal or External) and <strong>Issued by (external)</strong>: for an external document, the company or person that issued it (customer, laboratory, agency).</li>'
        . '<li><strong>Issuer</strong> and <strong>Creation date</strong>: filled in by the system (who created it and when). <strong>Reviewer</strong>, <strong>Approver</strong> and <strong>Higher-level document</strong> (another control of the company) complete the hierarchy.</li>'
        . '<li><strong>Due date</strong> and <strong>Reaction days</strong>: the <em>Reaction date</em> is calculated (due date − reaction days).</li>'
        . '<li><strong>Requires training?</strong>, <strong>Notify change?</strong>, <strong>Retention period</strong>, <strong>Disposal method</strong>, <strong>Control / influence</strong> and <strong>Note</strong>.</li></ul>'
        . '<p><strong>AI filling</strong></p><p>In Files, <em>Analyze with AI</em> reads the document and suggests code, title, version, origin, issuer, reviewer, approver, higher-level document, dates, retention period, disposal method, training, notification and note. Everything goes through the review before saving; an empty field in the suggestion does not erase the record.</p>'
        . '<p><strong>Deadline notices</strong></p><p>Due date within 30 days and reaction date reached notify those with an assigned responsibility and the rules of <em>Owners and notices (Controls)</em> with Deadlines checked (Alerts and e-mail, as set in My account).</p>'
        . $grid['en'],
    'es' => '<p><strong>Campos del control</strong></p><ul>'
        . '<li><strong>Tipo de control</strong>: elegido de la lista mantenida en Módulo Legal › Tipos de control (solo los activos). También se usa en las reglas de Responsables y avisos (Controles).</li>'
        . '<li><strong>Versión</strong> (00 al incluir), <strong>Origen</strong> (Interno o Externo) y <strong>Emitido por (externo)</strong>: para documento externo, la empresa o persona que lo emitió (cliente, laboratorio, órgano).</li>'
        . '<li><strong>Emisor</strong> y <strong>Fecha de creación</strong>: los completa el sistema (quién lo creó y cuándo). <strong>Revisor</strong>, <strong>Aprobador</strong> y <strong>Documento de nivel superior</strong> (otro control de la empresa) completan la jerarquía.</li>'
        . '<li><strong>Fecha de vencimiento</strong> y <strong>Días de reacción</strong>: la <em>Fecha de reacción</em> es calculada (vencimiento − días de reacción).</li>'
        . '<li><strong>¿Necesita capacitación?</strong>, <strong>¿Notificar cambio?</strong>, <strong>Plazo de conservación</strong>, <strong>Forma de descarte</strong>, <strong>Control / influencia</strong> y <strong>Observación</strong>.</li></ul>'
        . '<p><strong>Completado por la IA</strong></p><p>En Archivos, <em>Analizar con IA</em> lee el documento y propone código, título, versión, origen, emisor, revisor, aprobador, documento superior, fechas, plazo de conservación, forma de descarte, capacitación, notificación y observación. Todo pasa por la revisión antes de grabar; un campo vacío en la sugerencia no borra el registro.</p>'
        . '<p><strong>Avisos de plazo</strong></p><p>Vencimiento en hasta 30 días y fecha de reacción alcanzada avisan a quien tiene la responsabilidad asignada y a las reglas de <em>Responsables y avisos (Controles)</em> con Plazos marcado (Alertas y correo, según Mi cuenta).</p>'
        . $grid['es'],
];

$telas['modulolegal_treinamentos'] = [
    'titulo' => ['pt' => 'Treinamentos', 'en' => 'Trainings', 'es' => 'Capacitaciones'],
    'pt' => '<p><strong>Campos do treinamento</strong></p><ul>'
        . '<li><strong>Tipo de treinamento</strong> (lista de Módulo Legal › Tipos de treinamento), <strong>Carga horária (h)</strong>, <strong>Reciclagem (meses)</strong>, <strong>Controle / influência</strong> e <strong>Observação</strong>.</li>'
        . '<li><strong>Unidades</strong> (botão e coluna): as unidades em que o treinamento vale. Usadas nas regras Tipo × Unidade de Responsáveis e avisos (Treinamentos).</li></ul>'
        . '<p><strong>Treinados</strong></p><ul><li>O botão <strong>Treinados</strong> abre as pessoas treinadas: data de realização, validade (realização + reciclagem), dias de reação (vazio = 30) e situação — Em dia, A vencer ou Vencido. O certificado de cada pessoa vai para os arquivos (GED) do treinado.</li>'
        . '<li>As colunas <em>Treinados</em>, <em>Treinados a vencer</em> e <em>Treinados vencidos</em> resumem a lista.</li>'
        . '<li><strong>Avisos de prazo</strong>: treinados a vencer e vencidos nos últimos 7 dias avisam quem tem a responsabilidade atribuída e as regras com Prazos marcado.</li></ul>'
        . '<p><strong>Preenchimento pela IA</strong></p><p>Em Arquivos, <em>Analisar com IA</em> propõe descrição, carga horária, reciclagem e observação, revisados antes de gravar; campo vazio na sugestão não apaga o cadastro.</p>'
        . $grid['pt'],
    'en' => '<p><strong>Training fields</strong></p><ul>'
        . '<li><strong>Training type</strong> (list of Legal Module › Training types), <strong>Workload (h)</strong>, <strong>Refresher (months)</strong>, <strong>Control / influence</strong> and <strong>Note</strong>.</li>'
        . '<li><strong>Units</strong> (button and column): the units where the training applies. Used in the Type × Unit rules of Owners and notices (Trainings).</li></ul>'
        . '<p><strong>Trained people</strong></p><ul><li>The <strong>Trained</strong> button opens the trained people: completion date, validity (completion + refresher), reaction days (empty = 30) and status — Up to date, Expiring or Expired. Each person\'s certificate goes to the trainee files (GED).</li>'
        . '<li>The <em>Trained</em>, <em>Trained expiring</em> and <em>Trained expired</em> columns summarize the list.</li>'
        . '<li><strong>Deadline notices</strong>: trainees expiring and expired in the last 7 days notify those with an assigned responsibility and the rules with Deadlines checked.</li></ul>'
        . '<p><strong>AI filling</strong></p><p>In Files, <em>Analyze with AI</em> suggests description, workload, refresher and note, reviewed before saving; an empty field in the suggestion does not erase the record.</p>'
        . $grid['en'],
    'es' => '<p><strong>Campos de la capacitación</strong></p><ul>'
        . '<li><strong>Tipo de capacitación</strong> (lista de Módulo Legal › Tipos de capacitación), <strong>Carga horaria (h)</strong>, <strong>Reciclaje (meses)</strong>, <strong>Control / influencia</strong> y <strong>Observación</strong>.</li>'
        . '<li><strong>Unidades</strong> (botón y columna): las unidades en las que vale la capacitación. Se usan en las reglas Tipo × Unidad de Responsables y avisos (Capacitaciones).</li></ul>'
        . '<p><strong>Capacitados</strong></p><ul><li>El botón <strong>Capacitados</strong> abre las personas capacitadas: fecha de realización, validez (realización + reciclaje), días de reacción (vacío = 30) y situación — Al día, Por vencer o Vencido. El certificado de cada persona va a los archivos (GED) del capacitado.</li>'
        . '<li>Las columnas <em>Capacitados</em>, <em>Capacitados por vencer</em> y <em>Capacitados vencidos</em> resumen la lista.</li>'
        . '<li><strong>Avisos de plazo</strong>: capacitados por vencer y vencidos en los últimos 7 días avisan a quien tiene la responsabilidad asignada y a las reglas con Plazos marcado.</li></ul>'
        . '<p><strong>Completado por la IA</strong></p><p>En Archivos, <em>Analizar con IA</em> propone descripción, carga horaria, reciclaje y observación, revisados antes de grabar; un campo vacío en la sugerencia no borra el registro.</p>'
        . $grid['es'],
];

$telas['modulolegal_infraestrutura'] = [
    'titulo' => ['pt' => 'InfraEstrutura', 'en' => 'Infrastructure', 'es' => 'Infraestructura'],
    'pt' => '<p><strong>Campos do item</strong></p><ul>'
        . '<li><strong>Tipo de infraestrutura</strong> (lista de Módulo Legal › Tipos de infraestrutura), <strong>Setor</strong>, <strong>Condições</strong>, <strong>Classe</strong> (A, B ou C), <strong>Propriedade</strong>, <strong>Situação</strong>, <strong>Controle / influência</strong> e <strong>Observação</strong>.</li>'
        . '<li><strong>Unidades</strong> (botão e coluna): as unidades em que o item existe. Usadas nas regras Tipo × Unidade de Responsáveis e avisos (Infraestrutura).</li></ul>'
        . '<p><strong>Plano de manutenção</strong></p><ul><li>O botão <strong>Plano de manutenção</strong> abre as manutenções do item: atividade, periodicidade (meses), responsável, data prevista, data realizada, observação e evidências (arquivos no GED).</li>'
        . '<li>A próxima manutenção é a data realizada + a periodicidade. Situação: Realizada, Atrasada, Próxima (até 7 dias), Programada ou Sem data.</li>'
        . '<li>As colunas <em>Manutenções</em>, <em>Manutenções atrasadas</em> e <em>Próxima manutenção</em> resumem o plano.</li>'
        . '<li><strong>Avisos de prazo</strong>: manutenção não realizada com data prevista de 7 dias antes a 7 dias depois avisa quem tem a responsabilidade atribuída e as regras com Prazos marcado.</li></ul>'
        . '<p><strong>Preenchimento pela IA</strong></p><p>Em Arquivos, <em>Analisar com IA</em> propõe descrição, setor, condições, classe, propriedade, situação e observação, revisados antes de gravar; campo vazio na sugestão não apaga o cadastro.</p>'
        . $grid['pt'],
    'en' => '<p><strong>Item fields</strong></p><ul>'
        . '<li><strong>Infrastructure type</strong> (list of Legal Module › Infrastructure types), <strong>Sector</strong>, <strong>Conditions</strong>, <strong>Class</strong> (A, B or C), <strong>Ownership</strong>, <strong>Status</strong>, <strong>Control / influence</strong> and <strong>Note</strong>.</li>'
        . '<li><strong>Units</strong> (button and column): the units where the item exists. Used in the Type × Unit rules of Owners and notices (Infrastructure).</li></ul>'
        . '<p><strong>Maintenance plan</strong></p><ul><li>The <strong>Maintenance plan</strong> button opens the item maintenance: activity, frequency (months), owner, planned date, done date, note and evidence (files in GED).</li>'
        . '<li>The next maintenance is the done date + the frequency. Status: Done, Late, Next (within 7 days), Scheduled or No date.</li>'
        . '<li>The <em>Maintenance</em>, <em>Late maintenance</em> and <em>Next maintenance</em> columns summarize the plan.</li>'
        . '<li><strong>Deadline notices</strong>: maintenance not done with a planned date from 7 days before to 7 days after notifies those with an assigned responsibility and the rules with Deadlines checked.</li></ul>'
        . '<p><strong>AI filling</strong></p><p>In Files, <em>Analyze with AI</em> suggests description, sector, conditions, class, ownership, status and note, reviewed before saving; an empty field in the suggestion does not erase the record.</p>'
        . $grid['en'],
    'es' => '<p><strong>Campos del ítem</strong></p><ul>'
        . '<li><strong>Tipo de infraestructura</strong> (lista de Módulo Legal › Tipos de infraestructura), <strong>Sector</strong>, <strong>Condiciones</strong>, <strong>Clase</strong> (A, B o C), <strong>Propiedad</strong>, <strong>Situación</strong>, <strong>Control / influencia</strong> y <strong>Observación</strong>.</li>'
        . '<li><strong>Unidades</strong> (botón y columna): las unidades en las que existe el ítem. Se usan en las reglas Tipo × Unidad de Responsables y avisos (Infraestructura).</li></ul>'
        . '<p><strong>Plan de mantenimiento</strong></p><ul><li>El botón <strong>Plan de mantenimiento</strong> abre los mantenimientos del ítem: actividad, periodicidad (meses), responsable, fecha prevista, fecha realizada, observación y evidencias (archivos en el GED).</li>'
        . '<li>El próximo mantenimiento es la fecha realizada + la periodicidad. Situación: Realizado, Atrasado, Próximo (hasta 7 días), Programado o Sin fecha.</li>'
        . '<li>Las columnas <em>Mantenimientos</em>, <em>Mantenimientos atrasados</em> y <em>Próximo mantenimiento</em> resumen el plan.</li>'
        . '<li><strong>Avisos de plazo</strong>: el mantenimiento no realizado con fecha prevista de 7 días antes a 7 días después avisa a quien tiene la responsabilidad asignada y a las reglas con Plazos marcado.</li></ul>'
        . '<p><strong>Completado por la IA</strong></p><p>En Archivos, <em>Analizar con IA</em> propone descripción, sector, condiciones, clase, propiedad, situación y observación, revisados antes de grabar; un campo vacío en la sugerencia no borra el registro.</p>'
        . $grid['es'],
];

$telas['medicaoemonitoramento_mm_monitoramento'] = [
    'titulo' => ['pt' => 'Plano de Medição e Monitoramento', 'en' => 'Measurement and Monitoring Plan', 'es' => 'Plan de Medición y Monitoreo'],
    'trocas' => [
        'pt' => ['~Área, Aspecto ou Perigo, ~' => 'Área, '],
        'en' => ['~Area, Aspect or Hazard, ~' => 'Area, '],
        'es' => ['~Área, Aspecto o Peligro, ~' => 'Área, '],
    ],
    'pt' => '<p><strong>Atualização de 30/11/2026</strong></p><ul>'
        . '<li><strong>Evidência da medição</strong> (coluna): abre os arquivos da medição no GED (laudos, relatórios) e mostra quantos já existem.</li>'
        . '<li>Os campos Aspecto e Perigo saíram da tela e da exportação (a pedido do cliente); os dados gravados continuam no banco.</li>'
        . '<li><strong>Responsáveis e avisos (Medição e monitoramento)</strong>: regras por Tipo de medição × Unidade dizem quem responde pelas medições e quem recebe os avisos.</li></ul>'
        . $grid['pt'],
    'en' => '<p><strong>Update of 11/30/2026</strong></p><ul>'
        . '<li><strong>Measurement evidence</strong> (column): opens the measurement files in GED (reports, lab results) and shows how many there are.</li>'
        . '<li>The Aspect and Hazard fields were removed from the screen and the export (customer request); the saved data stays in the database.</li>'
        . '<li><strong>Owners and notices (Measurement and monitoring)</strong>: rules by Measurement type × Unit define who answers for the measurements and who receives the notices.</li></ul>'
        . $grid['en'],
    'es' => '<p><strong>Actualización del 30/11/2026</strong></p><ul>'
        . '<li><strong>Evidencia de la medición</strong> (columna): abre los archivos de la medición en el GED (informes, laudos) y muestra cuántos hay.</li>'
        . '<li>Los campos Aspecto y Peligro salieron de la pantalla y de la exportación (a pedido del cliente); los datos grabados siguen en la base.</li>'
        . '<li><strong>Responsables y avisos (Medición y monitoreo)</strong>: reglas por Tipo de medición × Unidad definen quién responde por las mediciones y quién recibe los avisos.</li></ul>'
        . $grid['es'],
];

$telas['modulolegal_requisitoslegais'] = [
    'titulo' => ['pt' => 'Requisitos legais', 'en' => 'Legal requirements', 'es' => 'Requisitos legales'],
    'pt' => '<p><strong>Categorias da lei na empresa</strong></p><ul>'
        . '<li>O botão <strong>Categorias</strong> (etiquetas) mostra as categorias da lei selecionada. Sem escolha da empresa, valem as da base central de legislação.</li>'
        . '<li>Marque uma ou mais categorias do catálogo e grave: a escolha vale só para a sua empresa. <em>Usar as da base central</em> volta ao padrão.</li>'
        . '<li>As categorias são usadas em <strong>Responsáveis e avisos (Requisitos legais)</strong>: regras Categoria × Unidade dizem quem responde pelos requisitos (Meus requisitos, pendências) e quem recebe o aviso da próxima avaliação em até 30 dias.</li></ul>'
        . $grid['pt'],
    'en' => '<p><strong>Law categories in the company</strong></p><ul>'
        . '<li>The <strong>Categories</strong> button (tags) shows the categories of the selected law. If the company has not chosen any, those of the central legislation base apply.</li>'
        . '<li>Check one or more categories of the catalog and save: the choice applies only to your company. <em>Use the central base ones</em> goes back to the default.</li>'
        . '<li>Categories are used in <strong>Owners and notices (Legal requirements)</strong>: Category × Unit rules define who answers for the requirements (My requirements, pending items) and who receives the notice of the next evaluation within 30 days.</li></ul>'
        . $grid['en'],
    'es' => '<p><strong>Categorías de la ley en la empresa</strong></p><ul>'
        . '<li>El botón <strong>Categorías</strong> (etiquetas) muestra las categorías de la ley seleccionada. Si la empresa no eligió, valen las de la base central de legislación.</li>'
        . '<li>Marque una o más categorías del catálogo y grabe: la elección vale solo para su empresa. <em>Usar las de la base central</em> vuelve al estándar.</li>'
        . '<li>Las categorías se usan en <strong>Responsables y avisos (Requisitos legales)</strong>: reglas Categoría × Unidad definen quién responde por los requisitos (Mis requisitos, pendientes) y quién recibe el aviso de la próxima evaluación en hasta 30 días.</li></ul>'
        . $grid['es'],
];

$telas['manutencaolegal_legislacao'] = [
    'titulo' => ['pt' => 'Legislação', 'en' => 'Legislation', 'es' => 'Legislación'],
    'pt' => '<p><strong>Importações e Access</strong></p><ul>'
        . '<li><strong>Importar</strong> (barra): importa a planilha mensal de alterações (código, devido, descrição, tipo de alteração, situação e data). Primeiro a conferência, sem gravar nada; depois a autorização, e o serviço aplica e avisa pelo sino. O mesmo arquivo não pode ser enviado duas vezes.</li>'
        . '<li>As planilhas de Legislação × Empresas e Legislação × Controle são importadas pelo botão <em>Importar planilha</em> dessas telas (só o ADMINISTRADOR).</li>'
        . '<li>Depois das três importações do mês, <strong>Manutenção Legal › Atualização do Access</strong> grava as leis novas, os controles e as alterações no .mdb de cada unidade.</li>'
        . '<li>Enquanto o sistema anterior estiver valendo, prefira importar lá: o sincronismo noturno traz as alterações para o portal.</li></ul>'
        . $grid['pt'],
    'en' => '<p><strong>Imports and Access</strong></p><ul>'
        . '<li><strong>Import</strong> (toolbar): imports the monthly changes spreadsheet (code, due, description, change type, status and date). First the check, without saving anything; then the authorization, and the service applies it and notifies through the bell. The same file cannot be sent twice.</li>'
        . '<li>The Legislation × Companies and Legislation × Control spreadsheets are imported with the <em>Import spreadsheet</em> button of those screens (ADMINISTRATOR only).</li>'
        . '<li>After the three imports of the month, <strong>Legal Maintenance › Access update</strong> writes the new laws, controls and changes to the .mdb of each unit.</li>'
        . '<li>While the previous system is in use, prefer importing there: the nightly synchronization brings the changes to the portal.</li></ul>'
        . $grid['en'],
    'es' => '<p><strong>Importaciones y Access</strong></p><ul>'
        . '<li><strong>Importar</strong> (barra): importa la planilla mensual de cambios (código, debido, descripción, tipo de cambio, situación y fecha). Primero la verificación, sin grabar nada; después la autorización, y el servicio aplica y avisa por la campana. El mismo archivo no puede enviarse dos veces.</li>'
        . '<li>Las planillas de Legislación × Empresas y Legislación × Control se importan con el botón <em>Importar planilla</em> de esas pantallas (solo el ADMINISTRADOR).</li>'
        . '<li>Después de las tres importaciones del mes, <strong>Mantenimiento Legal › Actualización del Access</strong> graba las leyes nuevas, los controles y los cambios en el .mdb de cada unidad.</li>'
        . '<li>Mientras el sistema anterior siga vigente, prefiera importar allí: la sincronización nocturna trae los cambios al portal.</li></ul>'
        . $grid['es'],
];

$telas['administracao_emails_regras'] = [
    'titulo' => ['pt' => 'Regras de e-mail', 'en' => 'E-mail rules', 'es' => 'Reglas de correo'],
    'pt' => '<p><strong>Licenças com versões</strong>: os avisos e a fonte <em>Licenças</em> da regra personalizada consideram só a versão <em>Ativa</em> de cada licença. As versões substituídas, em processamento ou canceladas ficam no Histórico de versões e não geram aviso.</p>',
    'en' => '<p><strong>Licenses with versions</strong>: the notices and the <em>Licenses</em> source of the custom rule only consider the <em>Active</em> version of each license. Replaced, processing or cancelled versions stay in the Version history and do not create notices.</p>',
    'es' => '<p><strong>Licencias con versiones</strong>: los avisos y la fuente <em>Licencias</em> de la regla personalizada consideran solo la versión <em>Activa</em> de cada licencia. Las versiones sustituidas, en proceso o canceladas quedan en el Historial de versiones y no generan aviso.</p>',
];

return ['marca' => 'ml430', 'telas' => $telas];
