<?php
declare(strict_types=1);
// Migração 449 — Ajuda das telas: atualização da auditoria de 06/12/2026 (mudanças de 30/11 a 06/12).
// Trecho <!-- ml449 --> acrescentado (ou trocado, ao rodar de novo) à ajuda da tela em ajuda_transacoes (universal).
// 'substituir' => true: o texto da tela passa a ser só o trecho (a tela foi refeita e o texto antigo descreve a tela anterior).
// Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.

$politica = [
    'pt' => '<p><strong>Política de documentos (assinaturas)</strong>: quando o ADMINISTRADOR ou o ADM DA EMPRESA liga uma regra em Configurações › Visualizador › Política de documentos, o envio de arquivo pode gerar um pedido de assinatura. Os pedidos aparecem em <em>Minhas pendências</em> de quem assina e na aba <em>Assinaturas</em> da Pesquisa de documentos. Nenhum e-mail é enviado.</p>',
    'en' => '<p><strong>Document policy (signatures)</strong>: when the ADMINISTRATOR or the COMPANY ADMIN turns on a rule in Settings › Viewer › Document policy, uploading a file can create a signature request. Requests show in the signers\' <em>My pending items</em> and in the <em>Signatures</em> tab of Document search. No e-mail is sent.</p>',
    'es' => '<p><strong>Política de documentos (firmas)</strong>: cuando el ADMINISTRADOR o el ADM DE LA EMPRESA activa una regla en Configuraciones › Visualizador › Política de documentos, subir un archivo puede generar un pedido de firma. Los pedidos aparecen en <em>Mis pendientes</em> de quien firma y en la pestaña <em>Firmas</em> de la Búsqueda de documentos. No se envía ningún correo.</p>',
];

$telas = [];

$telas['BUSCA_DICIONARIO'] = [
    'titulo' => ['pt' => 'Dicionário da pesquisa', 'en' => 'Search dictionary', 'es' => 'Diccionario de la búsqueda'],
    'substituir' => true,
    'pt' => '<p>Termos do negócio que a <strong>Pesquisa de documentos</strong> entende: sigla ou termo, significado, sinônimos, se é sigla (só a palavra inteira) e o contexto (tipos de documento em que o termo é mais relevante; esses resultados aparecem primeiro). A pesquisa usa só os termos <em>Aprovados</em>.</p>'
        . '<ul><li>A tela abre mostrando as <strong>Sugestões</strong> (da carga inicial e do serviço de indexação). Para ver todos, clique no × do selo "Sugestões" na barra.</li>'
        . '<li><strong>Buscar no grid</strong>, filtro em cada coluna (Base, Origem e Situação em lista), ordenação pelo título e 25 linhas por página na barra.</li>'
        . '<li><strong>Aprovar</strong>, <strong>Rejeitar</strong>, <strong>Voltar para sugestão</strong> e <strong>Excluir</strong> valem para as linhas marcadas na caixa à direita (a caixa do cabeçalho marca a página). Sem marcação, valem para a linha selecionada.</li>'
        . '<li><strong>Novo</strong> e <strong>Editar</strong> (ou duplo clique) abrem o formulário. Sinônimos separados por ponto e vírgula.</li>'
        . '<li>Termos da base <em>Comum (todas as empresas)</em> aparecem com cadeado: só o ADMINISTRADOR altera. Os termos <em>Desta empresa</em> seguem as permissões da transação.</li></ul>',
    'en' => '<p>Business terms that <strong>Document search</strong> understands: acronym or term, meaning, synonyms, whether it is an acronym (whole word only) and the context (document types where the term matters most; those results come first). The search only uses <em>Approved</em> terms.</p>'
        . '<ul><li>The screen opens showing the <strong>Suggestions</strong> (from the initial load and the indexing service). To see all, click the × of the "Suggestions" tag on the toolbar.</li>'
        . '<li><strong>Search the grid</strong>, a filter on each column (Base, Source and Status as lists), sorting by the title and 25 rows per page on the toolbar.</li>'
        . '<li><strong>Approve</strong>, <strong>Reject</strong>, <strong>Back to suggestion</strong> and <strong>Delete</strong> apply to the rows marked in the box on the right (the header box marks the page). With nothing marked, they apply to the selected row.</li>'
        . '<li><strong>New</strong> and <strong>Edit</strong> (or double click) open the form. Synonyms separated by semicolons.</li>'
        . '<li>Terms of the <em>Common (all companies)</em> base show a lock: only the ADMINISTRATOR changes them. <em>This company</em> terms follow the transaction permissions.</li></ul>',
    'es' => '<p>Términos del negocio que entiende la <strong>Búsqueda de documentos</strong>: sigla o término, significado, sinónimos, si es sigla (solo la palabra entera) y el contexto (tipos de documento donde el término es más relevante; esos resultados aparecen primero). La búsqueda usa solo los términos <em>Aprobados</em>.</p>'
        . '<ul><li>La pantalla abre mostrando las <strong>Sugerencias</strong> (de la carga inicial y del servicio de indexación). Para ver todos, haga clic en la × de la etiqueta "Sugerencias" en la barra.</li>'
        . '<li><strong>Buscar en la cuadrícula</strong>, filtro en cada columna (Base, Origen y Situación en lista), orden por el título y 25 filas por página en la barra.</li>'
        . '<li><strong>Aprobar</strong>, <strong>Rechazar</strong>, <strong>Volver a sugerencia</strong> y <strong>Eliminar</strong> valen para las filas marcadas en la casilla de la derecha (la del encabezado marca la página). Sin marca, valen para la fila seleccionada.</li>'
        . '<li><strong>Nuevo</strong> y <strong>Editar</strong> (o doble clic) abren el formulario. Sinónimos separados por punto y coma.</li>'
        . '<li>Los términos de la base <em>Común (todas las empresas)</em> aparecen con candado: solo el ADMINISTRADOR los cambia. Los términos <em>De esta empresa</em> siguen los permisos de la transacción.</li></ul>',
];

$telas['modulolegal_controle'] = [
    'titulo' => ['pt' => 'Controle de documentos', 'en' => 'Document control', 'es' => 'Control de documentos'],
    'pt' => '<p><strong>Nova versão com aprovação</strong>: se o tipo de controle tem regra na Política de documentos com "Nova versão só vale depois de assinada", o arquivo enviado como nova versão fica <em>Em aprovação</em> e a versão atual continua vigente. Assinado por todos, a versão sobe e a distribuição de sempre acontece (obsoletos, avisos, leitura). Recusado ou cancelado, o arquivo fica marcado como reprovado.</p>'
        . '<p><strong>Classificação</strong> (LGPD), definida pela regra do tipo: <em>Pública</em> e <em>Interna</em> seguem as permissões de sempre; <em>Confidencial</em> exige leitura até o fim para assinar, mostra marca d\'água com o nome de quem abre e não deixa baixar o original; <em>Restrita</em> faz tudo isso e só deixa abrir o arquivo os responsáveis do documento, os signatários e ADMINISTRADOR / ADM DA EMPRESA.</p>'
        . '<p><strong>Revisão periódica</strong>: perto da Data de vencimento, o serviço pede aos signatários a assinatura de revisão da versão vigente; concluída, a Data de vencimento avança pela validade da regra.</p>' . $politica['pt'],
    'en' => '<p><strong>New version with approval</strong>: if the control type has a Document policy rule with "A new version only takes effect once signed", the file uploaded as a new version stays <em>Under approval</em> and the current version remains in force. Signed by everyone, the version goes up and the usual distribution happens (obsolete files, notices, reading). Declined or cancelled, the file is marked as rejected.</p>'
        . '<p><strong>Classification</strong> (LGPD), set by the type rule: <em>Public</em> and <em>Internal</em> follow the usual permissions; <em>Confidential</em> requires reading to the end to sign, shows a watermark with the viewer\'s name and does not allow downloading the original; <em>Restricted</em> does all that and only lets the document owners, the signers and ADMINISTRATOR / COMPANY ADMIN open the file.</p>'
        . '<p><strong>Periodic review</strong>: close to the Expiry date, the service asks the signers to sign the review of the current version; once done, the Expiry date moves forward by the rule validity.</p>' . $politica['en'],
    'es' => '<p><strong>Nueva versión con aprobación</strong>: si el tipo de control tiene regla en la Política de documentos con "La nueva versión solo vale después de firmada", el archivo subido como nueva versión queda <em>En aprobación</em> y la versión actual sigue vigente. Firmado por todos, la versión sube y ocurre la distribución de siempre (obsoletos, avisos, lectura). Rechazado o cancelado, el archivo queda marcado como reprobado.</p>'
        . '<p><strong>Clasificación</strong> (LGPD), definida por la regla del tipo: <em>Pública</em> e <em>Interna</em> siguen los permisos de siempre; <em>Confidencial</em> exige lectura hasta el final para firmar, muestra marca de agua con el nombre de quien abre y no permite bajar el original; <em>Restringida</em> hace todo eso y solo permite abrir el archivo a los responsables del documento, los firmantes y ADMINISTRADOR / ADM DE LA EMPRESA.</p>'
        . '<p><strong>Revisión periódica</strong>: cerca de la Fecha de vencimiento, el servicio pide a los firmantes la firma de revisión de la versión vigente; concluida, la Fecha de vencimiento avanza según la validez de la regla.</p>' . $politica['es'],
];

$lic = [
    'pt' => '<p><strong>Ciência da licença</strong>: com regra ligada para o tipo documental na aba <em>Licenças</em> da Política de documentos, enviar uma licença nova ou renovada pede aos responsáveis da licença a assinatura como <em>Ciente</em>. A mensagem do envio informa o código do pedido.</p>' . $politica['pt'],
    'en' => '<p><strong>License acknowledgment</strong>: with a rule on for the document type in the <em>Licenses</em> tab of the Document policy, uploading a new or renewed license asks the license owners to sign as <em>Acknowledged</em>. The upload message shows the request code.</p>' . $politica['en'],
    'es' => '<p><strong>Enterado de la licencia</strong>: con regla activa para el tipo documental en la pestaña <em>Licencias</em> de la Política de documentos, subir una licencia nueva o renovada pide a los responsables de la licencia la firma como <em>Enterado</em>. El mensaje de la subida informa el código del pedido.</p>' . $politica['es'],
];
$telas['manutencaolegal_licencas'] = ['titulo' => ['pt' => 'Licenças', 'en' => 'Licenses', 'es' => 'Licencias']] + $lic;
$telas['MINHAS_LICENCAS'] = ['titulo' => ['pt' => 'Minhas licenças', 'en' => 'My licenses', 'es' => 'Mis licencias']] + $lic;

$tr = [
    'pt' => '<p><strong>Assinatura da lista de presença</strong>: com regra ligada para o tipo de treinamento na aba <em>Treinamentos</em> da Política de documentos, o arquivo enviado no treinamento (lista de presença, material) gera um pedido de assinatura: quem enviou assina como <em>Elaborou</em>; os responsáveis do treinamento e os responsáveis dos participantes que são usuários do portal assinam como <em>Ciente</em>. Participantes sem usuário não assinam.</p>' . $politica['pt'],
    'en' => '<p><strong>Attendance list signature</strong>: with a rule on for the training type in the <em>Trainings</em> tab of the Document policy, the file uploaded to the training (attendance list, material) creates a signature request: the uploader signs as <em>Prepared</em>; the training owners and the participants\' responsible users sign as <em>Acknowledged</em>. Participants without a user do not sign.</p>' . $politica['en'],
    'es' => '<p><strong>Firma de la lista de asistencia</strong>: con regla activa para el tipo de capacitación en la pestaña <em>Capacitaciones</em> de la Política de documentos, el archivo subido a la capacitación (lista de asistencia, material) genera un pedido de firma: quien subió firma como <em>Elaboró</em>; los responsables de la capacitación y los responsables de los participantes que son usuarios del portal firman como <em>Enterado</em>. Los participantes sin usuario no firman.</p>' . $politica['es'],
];
$telas['MODULOLEGAL_TREINAMENTOS'] = ['titulo' => ['pt' => 'Treinamentos', 'en' => 'Trainings', 'es' => 'Capacitaciones']] + $tr;
$telas['MEUS_TREINAMENTOS'] = ['titulo' => ['pt' => 'Meus treinamentos', 'en' => 'My trainings', 'es' => 'Mis capacitaciones']] + $tr;

$nc = [
    'pt' => '<p><strong>Seta &gt; à esquerda da linha</strong>: abre, abaixo da linha, as associações da NC (documentos anexados, com o contexto de cada um) e seleciona a linha, atualizando a barra de etapas. Clique de novo para fechar.</p>'
        . '<p><strong>Anexar arquivos</strong>: só na etapa em que a NC aceita anexos e para quem tem a permissão de incluir arquivos; fora disso, o botão de anexar explica o motivo.</p>'
        . '<p><strong>Relatório final assinado</strong>: com regra ligada para o tipo de NC na aba <em>Não conformidades</em> da Política de documentos, ao finalizar a NC o relatório final em PDF vai para os anexos da ocorrência e o gestor recebe o pedido para assinar como <em>Aprovou</em>.</p>',
    'en' => '<p><strong>Arrow &gt; on the left of the row</strong>: opens, below the row, the NC associations (attached documents, with the context of each one) and selects the row, updating the steps bar. Click again to close.</p>'
        . '<p><strong>Attaching files</strong>: only in the step where the NC accepts attachments and for those with permission to add files; otherwise the attach button explains why.</p>'
        . '<p><strong>Signed final report</strong>: with a rule on for the NC type in the <em>Nonconformities</em> tab of the Document policy, when the NC is finalized the final PDF report goes to the occurrence attachments and the manager gets a request to sign as <em>Approved</em>.</p>',
    'es' => '<p><strong>Flecha &gt; a la izquierda de la fila</strong>: abre, debajo de la fila, las asociaciones de la NC (documentos adjuntos, con el contexto de cada uno) y selecciona la fila, actualizando la barra de etapas. Haga clic de nuevo para cerrar.</p>'
        . '<p><strong>Adjuntar archivos</strong>: solo en la etapa en que la NC acepta adjuntos y para quien tiene permiso de incluir archivos; fuera de eso, el botón de adjuntar explica el motivo.</p>'
        . '<p><strong>Informe final firmado</strong>: con regla activa para el tipo de NC en la pestaña <em>No conformidades</em> de la Política de documentos, al finalizar la NC el informe final en PDF va a los adjuntos de la ocurrencia y el gestor recibe el pedido para firmar como <em>Aprobó</em>.</p>',
];
$telas['naoconformidades_minhasocorrencias'] = ['titulo' => ['pt' => 'Minhas ocorrências', 'en' => 'My occurrences', 'es' => 'Mis ocurrencias']] + $nc;
$telas['naoconformidades_listageralocorrencias'] = ['titulo' => ['pt' => 'Lista geral de ocorrências', 'en' => 'Occurrences list', 'es' => 'Lista general de ocurrencias']] + $nc;

// Tela da ocorrência (naoconformidades_ocorrencia.php; os 6 menus "Nova ocorrência" abrem esta tela): não tinha ajuda própria,
// só a das sub-grades (plano, causas, histórico). A página passa a ter <body data-transacao="naoconformidades_ocorrencia">.
$telas['naoconformidades_ocorrencia'] = [
    'titulo' => ['pt' => 'Ocorrência de não conformidade', 'en' => 'Nonconformity occurrence', 'es' => 'Ocurrencia de no conformidad'],
    'pt' => '<p>Tela única da não conformidade (abre pelos menus <em>Nova ocorrência</em> e pelas listas). Na <strong>Nova ocorrência</strong>, preencha a aba <em>Ocorrência</em> (data — não pode ser no futuro —, unidade, descrição, gestor e os campos do tipo) e clique em <em>Enviar</em>: a NC vai para o gestor, que aprova ou recusa. Depois seguem análise das causas, plano de ação, verificação da eficácia e encerramento, mostrados na barra de etapas; cada pessoa só edita a aba da etapa em que age.</p>'
        . '<ul><li>O <strong>gestor</strong> não pode ser usuário de fornecedor (exceto na Assistência Técnica, em que o fornecedor age como gestor).</li>'
        . '<li><strong>Anexos</strong>: o botão de arquivos só anexa nas etapas em que a NC aceita anexos e para quem tem a permissão de incluir arquivos.</li>'
        . '<li><strong>PDF</strong>: gera o relatório completo da ocorrência.</li>'
        . '<li><strong>Relatório final assinado</strong>: com regra ligada para o tipo de NC na aba <em>Não conformidades</em> da Política de documentos, ao finalizar a NC o relatório final em PDF vai para os anexos e o gestor recebe o pedido para assinar como <em>Aprovou</em> (Minhas pendências).</li></ul>',
    'en' => '<p>The single nonconformity screen (opened by the <em>New occurrence</em> menus and by the lists). In a <strong>New occurrence</strong>, fill in the <em>Occurrence</em> tab (date — not in the future —, unit, description, manager and the type fields) and click <em>Send</em>: the NC goes to the manager, who approves or declines it. Then come cause analysis, action plan, effectiveness check and closing, shown in the steps bar; each person only edits the tab of the step where they act.</p>'
        . '<ul><li>The <strong>manager</strong> cannot be a supplier user (except in Technical assistance, where the supplier acts as manager).</li>'
        . '<li><strong>Attachments</strong>: the files button only attaches in the steps where the NC accepts attachments and for those with permission to add files.</li>'
        . '<li><strong>PDF</strong>: creates the full occurrence report.</li>'
        . '<li><strong>Signed final report</strong>: with a rule on for the NC type in the <em>Nonconformities</em> tab of the Document policy, when the NC is finalized the final PDF report goes to the attachments and the manager gets a request to sign as <em>Approved</em> (My pending items).</li></ul>',
    'es' => '<p>Pantalla única de la no conformidad (se abre por los menús <em>Nueva ocurrencia</em> y por las listas). En una <strong>Nueva ocurrencia</strong>, complete la pestaña <em>Ocurrencia</em> (fecha — no puede ser futura —, unidad, descripción, gestor y los campos del tipo) y haga clic en <em>Enviar</em>: la NC va al gestor, que la aprueba o rechaza. Después siguen análisis de causas, plan de acción, verificación de la eficacia y cierre, mostrados en la barra de etapas; cada persona solo edita la pestaña de la etapa en que actúa.</p>'
        . '<ul><li>El <strong>gestor</strong> no puede ser usuario de proveedor (excepto en la Asistencia técnica, donde el proveedor actúa como gestor).</li>'
        . '<li><strong>Adjuntos</strong>: el botón de archivos solo adjunta en las etapas en que la NC acepta adjuntos y para quien tiene permiso de incluir archivos.</li>'
        . '<li><strong>PDF</strong>: genera el informe completo de la ocurrencia.</li>'
        . '<li><strong>Informe final firmado</strong>: con regla activa para el tipo de NC en la pestaña <em>No conformidades</em> de la Política de documentos, al finalizar la NC el informe final en PDF va a los adjuntos y el gestor recibe el pedido para firmar como <em>Aprobó</em> (Mis pendientes).</li></ul>',
];

return ['marca' => 'ml449', 'telas' => $telas];
