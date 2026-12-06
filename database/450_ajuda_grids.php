<?php
declare(strict_types=1);
// Migração 450 — Ajuda das telas convertidas para o grid padrão nos lotes 4 e 5 (06/12/2026).
// Trecho <!-- ml450 --> acrescentado (ou trocado, ao rodar de novo) à ajuda da tela em ajuda_transacoes (universal).
// 'substituir' => true: a tela foi refeita e o texto antigo descreve a tela anterior (vai para o log e a ajuda fica só com o trecho).
// Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.

// Parágrafo comum: como usar o grid padrão
$grid = [
    'pt' => '<p><strong>Na lista</strong> (grid padrão do portal): <em>Buscar no grid</em> procura em todas as colunas; cada coluna tem o seu filtro (as de lista mostram os valores existentes); clique no título para ordenar; a paginação fica na barra; <em>Colunas</em> mostra ou esconde colunas (fica gravado neste navegador); <em>Recarregar</em> busca de novo.</p>',
    'en' => '<p><strong>In the list</strong> (the portal standard grid): <em>Search the grid</em> looks in every column; each column has its own filter (list columns show the existing values); click the title to sort; paging is on the toolbar; <em>Columns</em> shows or hides columns (saved in this browser); <em>Reload</em> fetches again.</p>',
    'es' => '<p><strong>En la lista</strong> (cuadrícula estándar del portal): <em>Buscar en la cuadrícula</em> busca en todas las columnas; cada columna tiene su filtro (las de lista muestran los valores existentes); haga clic en el título para ordenar; la paginación está en la barra; <em>Columnas</em> muestra u oculta columnas (queda guardado en este navegador); <em>Recargar</em> busca de nuevo.</p>',
];
// Parágrafo comum: tabelas de edição (linhas com campos)
$edicao = [
    'pt' => '<p><strong>Barra</strong>: <em>Novo</em> acrescenta uma linha; marque a caixa à esquerda das linhas (a do cabeçalho marca todas) e use <em>Excluir</em> para retirá-las; nada é gravado até clicar em <em>Salvar</em> (aparece "Alterações não salvas"). <em>Recarregar</em> descarta o que não foi salvo (pede confirmação).</p>',
    'en' => '<p><strong>Toolbar</strong>: <em>New</em> adds a row; check the box on the left of the rows (the header box checks all) and use <em>Delete</em> to remove them; nothing is saved until you click <em>Save</em> ("Unsaved changes" shows). <em>Reload</em> discards what was not saved (asks first).</p>',
    'es' => '<p><strong>Barra</strong>: <em>Nuevo</em> agrega una fila; marque la casilla a la izquierda de las filas (la del encabezado marca todas) y use <em>Eliminar</em> para quitarlas; nada se guarda hasta hacer clic en <em>Guardar</em> (aparece "Cambios sin guardar"). <em>Recargar</em> descarta lo no guardado (pide confirmación).</p>',
];
// Parágrafo comum: abrir o documento nas listas da Pesquisa
$abrirDoc = [
    'pt' => '<p><strong>Abrir o documento</strong>: um clique seleciona a linha; use <em>Abrir</em> na barra ou dê duplo clique. Os botões de filtro da lista também ficam na barra.</p>',
    'en' => '<p><strong>Opening the document</strong>: one click selects the row; use <em>Open</em> on the toolbar or double-click. The list filter buttons are on the toolbar too.</p>',
    'es' => '<p><strong>Abrir el documento</strong>: un clic selecciona la fila; use <em>Abrir</em> en la barra o haga doble clic. Los botones de filtro de la lista también están en la barra.</p>',
];

$telas = [];

$telas['painel_prazos'] = [
    'titulo' => ['pt' => 'Próximos prazos', 'en' => 'Upcoming deadlines', 'es' => 'Próximos plazos'],
    'pt' => '<p>O que está sob a sua responsabilidade e vence nos próximos 30 dias ou já venceu (até 1 ano), de todos os módulos: requisitos, licenças, medições, planos de ação de NC, tarefas, responsabilidades e avaliações de fornecedor.</p>'
        . '<ul><li>Os cartões <strong>Atrasados</strong>, <strong>Vencem hoje</strong> e <strong>Próximos 30 dias</strong> mostram a quantidade e filtram a lista (clique de novo, ou no × da barra, para ver tudo).</li>'
        . '<li>Selecione a linha e use <strong>Abrir</strong> (ou dê duplo clique): o registro abre na janela de 90% do portal.</li>'
        . '<li><strong>Calendário</strong> (na barra) mostra os mesmos prazos por mês.</li></ul>' . $grid['pt'],
    'en' => '<p>What is under your responsibility and is due in the next 30 days or is already overdue (up to 1 year), from every module: requirements, licenses, measurements, NC action plans, tasks, responsibilities and supplier evaluations.</p>'
        . '<ul><li>The <strong>Overdue</strong>, <strong>Due today</strong> and <strong>Next 30 days</strong> cards show the count and filter the list (click again, or the × on the toolbar, to see everything).</li>'
        . '<li>Select the row and use <strong>Open</strong> (or double-click): the record opens in the portal 90% window.</li>'
        . '<li><strong>Calendar</strong> (on the toolbar) shows the same deadlines by month.</li></ul>' . $grid['en'],
    'es' => '<p>Lo que está bajo su responsabilidad y vence en los próximos 30 días o ya venció (hasta 1 año), de todos los módulos: requisitos, licencias, mediciones, planes de acción de NC, tareas, responsabilidades y evaluaciones de proveedor.</p>'
        . '<ul><li>Las tarjetas <strong>Atrasados</strong>, <strong>Vencen hoy</strong> y <strong>Próximos 30 días</strong> muestran la cantidad y filtran la lista (haga clic de nuevo, o en la × de la barra, para ver todo).</li>'
        . '<li>Seleccione la fila y use <strong>Abrir</strong> (o doble clic): el registro se abre en la ventana del 90% del portal.</li>'
        . '<li><strong>Calendario</strong> (en la barra) muestra los mismos plazos por mes.</li></ul>' . $grid['es'],
];

$telas['painel_bordo'] = [
    'titulo' => ['pt' => 'Painel de bordo', 'en' => 'Management dashboard', 'es' => 'Panel de control'],
    'pt' => '<p>Quem fez e quem não fez: para cada pessoa, as pendências por módulo, as ações gravadas nos últimos 30 dias e o último acesso. O ADMINISTRADOR e o ADM DA EMPRESA veem todos; o gestor vê a própria equipe.</p>'
        . '<ul><li><strong>Situação</strong> (bandeira): <em>Crítica</em> (vermelha) = tem pendência vencida e 3 ou mais vencidas, ou nenhuma ação em 30 dias; <em>Em atenção</em> (amarela) = tem vencida ou mais de 5 a vencer; <em>Em dia</em> (verde). Filtre pela coluna para ver só as críticas.</li>'
        . '<li>Em cada módulo: total de pendências, <strong>(vencidas)</strong> em vermelho e <strong>+a vencer</strong> em 30 dias. Ordenar pela coluna põe primeiro quem tem mais vencidas.</li>'
        . '<li>A lista de cada pendência fica em Gestão de pendências.</li></ul>' . $grid['pt'],
    'en' => '<p>Who did and who did not: for each person, the pending items per module, the actions saved in the last 30 days and the last access. The ADMINISTRATOR and the COMPANY ADMIN see everyone; a manager sees their own team.</p>'
        . '<ul><li><strong>Status</strong> (flag): <em>Critical</em> (red) = has overdue items and 3 or more overdue, or no action in 30 days; <em>Attention</em> (yellow) = has overdue or more than 5 due; <em>Up to date</em> (green). Filter the column to see only the critical ones.</li>'
        . '<li>In each module: total pending, <strong>(overdue)</strong> in red and <strong>+due</strong> within 30 days. Sorting by the column puts those with more overdue items first.</li>'
        . '<li>The list of each pending item is in Pending items management.</li></ul>' . $grid['en'],
    'es' => '<p>Quién hizo y quién no: para cada persona, los pendientes por módulo, las acciones grabadas en los últimos 30 días y el último acceso. El ADMINISTRADOR y el ADM DE LA EMPRESA ven a todos; el gestor ve a su equipo.</p>'
        . '<ul><li><strong>Situación</strong> (bandera): <em>Crítica</em> (roja) = tiene pendiente vencido y 3 o más vencidos, o ninguna acción en 30 días; <em>En atención</em> (amarilla) = tiene vencido o más de 5 por vencer; <em>Al día</em> (verde). Filtre por la columna para ver solo las críticas.</li>'
        . '<li>En cada módulo: total de pendientes, <strong>(vencidos)</strong> en rojo y <strong>+por vencer</strong> en 30 días. Ordenar por la columna pone primero a quien tiene más vencidos.</li>'
        . '<li>La lista de cada pendiente está en Gestión de pendientes.</li></ul>' . $grid['es'],
];

$telas['PAINEL_PENDENCIAS_UNIVERSAL'] = [
    'titulo' => ['pt' => 'Pendências universais', 'en' => 'All pending items', 'es' => 'Pendientes universales'],
    'substituir' => true,
    'pt' => '<p>Lista simples das suas pendências na empresa em que você entrou: tarefas, agenda, responsabilidades que vencem em até 30 dias e alertas não lidos. Basta estar logado.</p>'
        . '<p>O <strong>Vencimento</strong> tem o sinal de prazo: vermelho vencido, amarelo em até 30 dias, verde no prazo. Filtre por <strong>Tipo</strong> ou <strong>Status</strong> na coluna.</p>' . $grid['pt']
        . '<p>Para trabalhar as pendências com prazos e abertura do registro, prefira Home › Minhas pendências e a Agenda.</p>',
    'en' => '<p>A simple list of your pending items in the company you logged into: tasks, agenda, responsibilities due within 30 days and unread alerts. Being logged in is enough.</p>'
        . '<p>The <strong>Due date</strong> shows the deadline sign: red overdue, yellow within 30 days, green on time. Filter by <strong>Type</strong> or <strong>Status</strong> in the column.</p>' . $grid['en']
        . '<p>To work on the pending items with deadlines and opening the record, use Home › My pending items and the Agenda.</p>',
    'es' => '<p>Lista simple de sus pendientes en la empresa en que entró: tareas, agenda, responsabilidades que vencen en hasta 30 días y alertas no leídas. Basta estar conectado.</p>'
        . '<p>El <strong>Vencimiento</strong> tiene la señal de plazo: rojo vencido, amarillo en hasta 30 días, verde en plazo. Filtre por <strong>Tipo</strong> o <strong>Estado</strong> en la columna.</p>' . $grid['es']
        . '<p>Para trabajar los pendientes con plazos y apertura del registro, prefiera Inicio › Mis pendientes y la Agenda.</p>',
];

$telas['minhas_acoes'] = [
    'titulo' => ['pt' => 'Minhas ações', 'en' => 'My actions', 'es' => 'Mis acciones'],
    'substituir' => true,
    'pt' => '<p>Junta, numa lista só, as ações dos planos de ação de <strong>Condicionantes de licenças</strong>, <strong>Fornecedores</strong> e <strong>Não Conformidades</strong> em que você é o responsável, e as ações concluídas que esperam a sua avaliação da eficácia. Só aparecem os módulos que o seu perfil pode ver.</p>'
        . '<ul><li><strong>Cartões</strong> no alto, com a quantidade: Em aberto, Avaliar eficácia, Atrasada, Vence em até 7 dias, No prazo, Sem prazo e Concluída. A tela abre em <em>Em aberto</em>; clique num cartão para ver só aquela situação (clique de novo para voltar às em aberto; o × da barra mostra todas).</li>'
        . '<li>Selecione a linha e use <strong>Abrir</strong> (ou dê duplo clique): o plano de ação abre numa aba do portal, já filtrado na condicionante, no fornecedor ou na ocorrência. Lá, atualize o Status (percentual), as datas e a evidência e salve.</li>'
        . '<li><strong>Avaliar eficácia</strong>: abra a ação e, nas últimas colunas do plano, escolha Eficácia (Eficaz ou Não eficaz), a Data da avaliação e a Observação, e salve.</li>'
        . '<li>Depois de atualizar o plano em outra aba, use <strong>Recarregar</strong>.</li></ul>' . $grid['pt'],
    'en' => '<p>Puts in a single list the actions of the <strong>License conditions</strong>, <strong>Suppliers</strong> and <strong>Nonconformities</strong> action plans for which you are responsible, and the done actions waiting for your effectiveness review. Only the modules your profile can see appear.</p>'
        . '<ul><li><strong>Cards</strong> at the top, with the count: Open, Review effectiveness, Overdue, Due within 7 days, On time, No deadline and Done. The screen opens on <em>Open</em>; click a card to see only that status (click again to go back to open ones; the × on the toolbar shows all).</li>'
        . '<li>Select the row and use <strong>Open</strong> (or double-click): the action plan opens in a portal tab, already filtered on the condition, supplier or occurrence. There, update the Status (percentage), the dates and the evidence and save.</li>'
        . '<li><strong>Review effectiveness</strong>: open the action and, in the last columns of the plan, choose Effectiveness (Effective or Not effective), the review date and the note, and save.</li>'
        . '<li>After updating the plan in another tab, use <strong>Reload</strong>.</li></ul>' . $grid['en'],
    'es' => '<p>Reúne, en una sola lista, las acciones de los planes de acción de <strong>Condicionantes de licencias</strong>, <strong>Proveedores</strong> y <strong>No Conformidades</strong> en que usted es el responsable, y las acciones concluidas que esperan su evaluación de eficacia. Solo aparecen los módulos que su perfil puede ver.</p>'
        . '<ul><li><strong>Tarjetas</strong> arriba, con la cantidad: Abiertas, Evaluar eficacia, Atrasada, Vence en hasta 7 días, En plazo, Sin plazo y Concluida. La pantalla abre en <em>Abiertas</em>; haga clic en una tarjeta para ver solo esa situación (clic de nuevo para volver a las abiertas; la × de la barra muestra todas).</li>'
        . '<li>Seleccione la fila y use <strong>Abrir</strong> (o doble clic): el plan de acción se abre en una pestaña del portal, ya filtrado en la condicionante, el proveedor o la ocurrencia. Allí, actualice el Estado (porcentaje), las fechas y la evidencia y guarde.</li>'
        . '<li><strong>Evaluar eficacia</strong>: abra la acción y, en las últimas columnas del plan, elija Eficacia (Eficaz o No eficaz), la fecha de la evaluación y la observación, y guarde.</li>'
        . '<li>Después de actualizar el plan en otra pestaña, use <strong>Recargar</strong>.</li></ul>' . $grid['es'],
];

$telas['historico_registro'] = [
    'titulo' => ['pt' => 'Histórico de alterações', 'en' => 'Change history', 'es' => 'Historial de cambios'],
    'substituir' => true,
    'pt' => '<p>Mostra tudo o que aconteceu com o registro selecionado: cada <strong>inclusão</strong>, <strong>alteração</strong> e <strong>exclusão</strong>, de qualquer origem, com data e hora, quem fez e de onde veio. A gravação é automática, feita pelo banco de dados, e começa na ativação do histórico (migração 359).</p>'
        . '<p>Onde fica: botão <em>Histórico</em> na barra das telas de Medição e monitoramento, Controles, Treinamentos, Infraestrutura, Fornecedores (e desativados) e Funcionários de fornecedores, inclusive nas telas Minhas. Quem vê a tela do módulo vê o histórico.</p>'
        . '<ul><li>Cada linha é um <strong>campo</strong> de um evento: Data/hora, Operação (Inclusão, Alteração ou Exclusão), Usuário, Origem, Campo, <em>Antes</em> (riscado) e <em>Depois</em>. Abre do mais recente para o mais antigo; o total de eventos aparece no alto.</li>'
        . '<li><strong>De / Até</strong> (na barra) filtra pelo período; o filtro da coluna <em>Campo</em> mostra só um campo.</li>'
        . '<li><strong>Exportar</strong> (na barra) pede a planilha Excel ao serviço, com o período e o campo filtrados; ela chega nos Alertas.</li></ul>' . $grid['pt'],
    'en' => '<p>Shows everything that happened to the selected record: each <strong>creation</strong>, <strong>change</strong> and <strong>deletion</strong>, from any source, with date and time, who did it and where it came from. Recording is automatic, done by the database, and starts when history was activated (migration 359).</p>'
        . '<p>Where: <em>History</em> button on the toolbar of Measurement and monitoring, Controls, Trainings, Infrastructure, Suppliers (and deactivated) and Supplier employees, including the My screens. Whoever sees the module screen sees the history.</p>'
        . '<ul><li>Each row is one <strong>field</strong> of an event: Date/time, Operation (Created, Changed or Deleted), User, Source, Field, <em>Before</em> (struck through) and <em>After</em>. It opens from newest to oldest; the number of events shows at the top.</li>'
        . '<li><strong>From / To</strong> (on the toolbar) filters the period; the <em>Field</em> column filter shows a single field.</li>'
        . '<li><strong>Export</strong> (on the toolbar) asks the service for the Excel file, with the filtered period and field; it arrives in Alerts.</li></ul>' . $grid['en'],
    'es' => '<p>Muestra todo lo que ocurrió con el registro seleccionado: cada <strong>inclusión</strong>, <strong>cambio</strong> y <strong>exclusión</strong>, de cualquier origen, con fecha y hora, quién lo hizo y de dónde vino. La grabación es automática, hecha por la base de datos, y comienza con la activación del historial (migración 359).</p>'
        . '<p>Dónde está: botón <em>Historial</em> en la barra de Medición y monitoreo, Controles, Capacitaciones, Infraestructura, Proveedores (y desactivados) y Empleados de proveedores, incluso en las pantallas Mis. Quien ve la pantalla del módulo ve el historial.</p>'
        . '<ul><li>Cada fila es un <strong>campo</strong> de un evento: Fecha/hora, Operación (Inclusión, Cambio o Exclusión), Usuario, Origen, Campo, <em>Antes</em> (tachado) y <em>Después</em>. Abre del más reciente al más antiguo; el total de eventos aparece arriba.</li>'
        . '<li><strong>Desde / Hasta</strong> (en la barra) filtra el período; el filtro de la columna <em>Campo</em> muestra un solo campo.</li>'
        . '<li><strong>Exportar</strong> (en la barra) pide la planilla Excel al servicio, con el período y el campo filtrados; llega en Alertas.</li></ul>' . $grid['es'],
];

$telas['responsaveis_regras'] = [
    'titulo' => ['pt' => 'Responsáveis e avisos', 'en' => 'People responsible and alerts', 'es' => 'Responsables y avisos'],
    'pt' => '<p><strong>Editar as regras (06/12/2026)</strong>: a barra de ícones fica no alto da tabela.</p>' . $edicao['pt'],
    'en' => '<p><strong>Editing the rules (12/06/2026)</strong>: the icon toolbar is at the top of the table.</p>' . $edicao['en'],
    'es' => '<p><strong>Editar las reglas (06/12/2026)</strong>: la barra de íconos está arriba de la tabla.</p>' . $edicao['es'],
];

$campos = [
    'titulo' => ['pt' => 'Campos personalizados das licenças', 'en' => 'License custom fields', 'es' => 'Campos personalizados de las licencias'],
    'substituir' => true,
    'pt' => '<p>Crie campos próprios da empresa para as licenças (ex.: "Nº do processo", "Área responsável"). Eles aparecem no botão <em>Campos personalizados</em> do grid de Licenças.</p>'
        . '<p>Para cada campo: nome, tipo (Texto, Número, Data, Lista de opções ou Sim/Não), opções da lista (separadas por ponto e vírgula), obrigatório, ordem e ativo. A coluna <strong>Em uso</strong> mostra em quantas licenças o campo já foi preenchido: campo em uso não é excluído (desative). Os valores ficam na licença original e valem para todas as versões dela.</p>'
        . $edicao['pt'] . '<p>Na janela de uma licença, preencha os campos e use <em>Salvar</em> na barra.</p>',
    'en' => '<p>Create company-specific fields for licenses (e.g. "Process no.", "Responsible area"). They appear in the <em>Custom fields</em> button of the Licenses grid.</p>'
        . '<p>For each field: name, type (Text, Number, Date, Option list or Yes/No), list options (separated by semicolons), required, order and active. The <strong>In use</strong> column shows in how many licenses the field was filled: a field in use is not deleted (deactivate it). Values stay in the original license and apply to all its versions.</p>'
        . $edicao['en'] . '<p>In the window of a license, fill in the fields and use <em>Save</em> on the toolbar.</p>',
    'es' => '<p>Cree campos propios de la empresa para las licencias (ej.: "Nº de proceso", "Área responsable"). Aparecen en el botón <em>Campos personalizados</em> de la cuadrícula de Licencias.</p>'
        . '<p>Para cada campo: nombre, tipo (Texto, Número, Fecha, Lista de opciones o Sí/No), opciones de la lista (separadas por punto y coma), obligatorio, orden y activo. La columna <strong>En uso</strong> muestra en cuántas licencias el campo ya fue completado: un campo en uso no se elimina (desactívelo). Los valores quedan en la licencia original y valen para todas sus versiones.</p>'
        . $edicao['es'] . '<p>En la ventana de una licencia, complete los campos y use <em>Guardar</em> en la barra.</p>',
];
$telas['LICENCAS_CAMPOS'] = $campos;
$telas['licencas_campos'] = $campos;

$telas['RCL_LEITURA'] = [
    'titulo' => ['pt' => 'RCL — revisões e leitura', 'en' => 'RCL — revisions and reading', 'es' => 'RCL — revisiones y lectura'],
    'substituir' => true,
    'pt' => '<p>Cada revisão da RCL (Relação de Leis) traz as leis novas, alteradas ou revogadas para a empresa. Leia e registre a leitura: fica gravado quem leu e quando. As revisões aparecem da mais nova para a mais antiga; o alto mostra quantas você ainda não leu.</p>'
        . '<ul><li>Marque as revisões na última coluna (a caixa do cabeçalho marca as não lidas da página) e use <strong>Marcar como lidas</strong> (✓✓) na barra.</li>'
        . '<li>A coluna <strong>Você</strong> mostra Lida (com data e hora) ou Não lida; filtre por ela para ver só as não lidas.</li>'
        . '<li>Quem pode editar a tela (e o ADM DA EMPRESA) vê também a coluna <strong>Quem leu</strong>, com quem ainda não leu.</li></ul>' . $grid['pt'],
    'en' => '<p>Each RCL (List of laws) revision lists the laws added, changed or revoked for the company. Read it and record the reading: who read it and when is saved. Revisions show from newest to oldest; the top shows how many you have not read.</p>'
        . '<ul><li>Check the revisions in the last column (the header box checks the unread ones on the page) and use <strong>Mark as read</strong> (✓✓) on the toolbar.</li>'
        . '<li>The <strong>You</strong> column shows Read (with date and time) or Unread; filter it to see only the unread ones.</li>'
        . '<li>Those who can edit the screen (and the COMPANY ADMIN) also see the <strong>Read by</strong> column, with who has not read it yet.</li></ul>' . $grid['en'],
    'es' => '<p>Cada revisión de la RCL (Relación de leyes) trae las leyes nuevas, modificadas o revocadas para la empresa. Léala y registre la lectura: queda grabado quién la leyó y cuándo. Las revisiones aparecen de la más nueva a la más antigua; arriba se muestra cuántas aún no leyó.</p>'
        . '<ul><li>Marque las revisiones en la última columna (la casilla del encabezado marca las no leídas de la página) y use <strong>Marcar como leídas</strong> (✓✓) en la barra.</li>'
        . '<li>La columna <strong>Usted</strong> muestra Leída (con fecha y hora) o No leída; filtre por ella para ver solo las no leídas.</li>'
        . '<li>Quien puede editar la pantalla (y el ADM DE LA EMPRESA) ve también la columna <strong>Quién leyó</strong>, con quién aún no leyó.</li></ul>' . $grid['es'],
];

$telas['administracao_migracao_orfaos'] = [
    'titulo' => ['pt' => 'Integridade da migração', 'en' => 'Migration integrity', 'es' => 'Integridad de la migración'],
    'pt' => '<p>Vínculos históricos que ficaram órfãos na migração da empresa: <strong>Condicionante sem licença</strong> e <strong>Responsável inexistente</strong>. Corrija ou justifique cada um antes da homologação final. Só o ADMINISTRADOR acessa.</p>'
        . '<ul><li>Filtre pelo <strong>Tipo</strong> ou pela <strong>Decisão</strong> na coluna.</li>'
        . '<li>Selecione a linha e use <strong>Registrar decisão</strong> (ou dê duplo clique): escolha a ação — Justificar, Inativar/encerrar, Vincular licença válida (condicionante) ou Atribuir/Remover responsável — e escreva a justificativa (obrigatória).</li>'
        . '<li>A seta na barra volta para a Migração de empresas.</li></ul>' . $grid['pt'],
    'en' => '<p>Historical links left orphaned by the company migration: <strong>Condition without license</strong> and <strong>Missing person responsible</strong>. Fix or justify each one before the final approval. Only the ADMINISTRATOR has access.</p>'
        . '<ul><li>Filter by <strong>Type</strong> or <strong>Decision</strong> in the column.</li>'
        . '<li>Select the row and use <strong>Record decision</strong> (or double-click): choose the action — Justify, Deactivate/close, Link a valid license (condition) or Assign/Remove person — and write the justification (required).</li>'
        . '<li>The arrow on the toolbar goes back to Company migration.</li></ul>' . $grid['en'],
    'es' => '<p>Vínculos históricos que quedaron huérfanos en la migración de la empresa: <strong>Condicionante sin licencia</strong> y <strong>Responsable inexistente</strong>. Corrija o justifique cada uno antes de la homologación final. Solo el ADMINISTRADOR accede.</p>'
        . '<ul><li>Filtre por <strong>Tipo</strong> o por <strong>Decisión</strong> en la columna.</li>'
        . '<li>Seleccione la fila y use <strong>Registrar decisión</strong> (o doble clic): elija la acción — Justificar, Inactivar/cerrar, Vincular licencia válida (condicionante) o Asignar/Quitar responsable — y escriba la justificación (obligatoria).</li>'
        . '<li>La flecha de la barra vuelve a Migración de empresas.</li></ul>' . $grid['es'],
];

foreach (['COMENTARIOS_DOCUMENTOS' => ['Comentários dos documentos', 'Document comments', 'Comentarios de los documentos'],
          'LEITURA_DOCUMENTOS' => ['Confirmações de leitura', 'Read confirmations', 'Confirmaciones de lectura'],
          'ASSINATURAS_DOCUMENTOS' => ['Assinaturas de documentos', 'Document signatures', 'Firmas de documentos']] as $tr => $tt) {
    $extra = $tr === 'COMENTARIOS_DOCUMENTOS' ? ['pt' => '', 'en' => '', 'es' => ''] : [
        'pt' => '<p><strong>Exportar CSV</strong> (na barra) baixa as linhas filtradas no grid.</p>',
        'en' => '<p><strong>Export CSV</strong> (on the toolbar) downloads the rows filtered in the grid.</p>',
        'es' => '<p><strong>Exportar CSV</strong> (en la barra) descarga las filas filtradas en la cuadrícula.</p>'];
    $telas[$tr] = ['titulo' => ['pt' => $tt[0], 'en' => $tt[1], 'es' => $tt[2]]]
        + ['pt' => $abrirDoc['pt'] . $extra['pt'] . $grid['pt'], 'en' => $abrirDoc['en'] . $extra['en'] . $grid['en'], 'es' => $abrirDoc['es'] . $extra['es'] . $grid['es']];
}

return ['marca' => 'ml450', 'telas' => $telas];
