<?php
declare(strict_types=1);
// Migração 433 — Ajuda das telas, onda 3 (parte 2) da revisão de 30/11/2026: "Sobre esta tela" do Guia do usuário para as telas
// principais que não tinham (Módulo Legal: Licenças, Controles, Treinamentos, InfraEstrutura, Medição e monitoramento, Legislação,
// Homes, Responsáveis e avisos; Auditoria e Home de NC; Administração e Segurança). Texto simples (sem HTML); **negrito** é aceito.
// Limites do Guia: oque/antes/depois 400, pode 200 (até 15), dúvida 200/600.
// 'assunto' = id do assunto do Guia onde a tela entra. 'substituir_se' = texto em português que a migração pode trocar (o original),
// para não perder o que foi editado no Guia do usuário.
// 30/11 (lg341): alvos do "Mostre-me" conferidos no portal (Adicionar regra, Enviar e-mail de teste, Relatório do mês em PDF;
// sem Histórico em Licenças, sem Nova auditoria em Minhas Auditorias, Reenviar sem alvo).

$T = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$P = static fn(string $pt, string $en, string $es, string $alvo = ''): array => ['texto' => ['pt' => $pt, 'en' => $en, 'es' => $es], 'alvo' => $alvo];
$D = static fn(array $p, array $r): array => ['p' => $p, 'r' => $r];

$hist = $P('Ver quem alterou o registro e o que mudou (Histórico de alterações)', 'See who changed the record and what changed (Change history)', 'Ver quién cambió el registro y qué cambió (Historial de cambios)', 'texto:Histórico de alterações');
$resp = $P('Ver quem responde pelo registro (Responsáveis)', 'See who answers for the record (Owners)', 'Ver quién responde por el registro (Responsables)', 'texto:Responsáveis');
$dup = $P('Duplicar uma linha para criar outra parecida', 'Duplicate a row to create a similar one', 'Duplicar una fila para crear otra parecida', 'acao:duplicate');
$novo = static fn(string $pt, string $en, string $es) => ['texto' => ['pt' => $pt, 'en' => $en, 'es' => $es], 'alvo' => 'acao:new'];
$dRisco = $D($T('Para que servem Severidade e Probabilidade?', 'What are Severity and Probability for?', '¿Para qué sirven Severidad y Probabilidad?'),
    $T('Dão o risco do item (Baixo, Moderado, Alto ou Crítico). O risco entra no risco e nas pendências críticas dos requisitos legais ligados ao item. A IA pode sugerir os valores em Sugestões de risco (IA).',
       'They give the item risk (Low, Moderate, High or Critical). The risk enters the risk and critical pending items of the legal requirements linked to the item. The AI can suggest the values in Risk suggestions (AI).',
       'Dan el riesgo del ítem (Bajo, Moderado, Alto o Crítico). El riesgo entra en el riesgo y en los pendientes críticos de los requisitos legales vinculados al ítem. La IA puede sugerir los valores en Sugerencias de riesgo (IA).'));
$dMinhas = $D($T('Por que um registro aparece para mim?', 'Why does a record appear for me?', '¿Por qué un registro aparece para mí?'),
    $T('Porque você é o Responsável, recebeu uma atribuição (você ou um grupo seu) ou se encaixa numa regra de Responsáveis e avisos do módulo. O botão Responsáveis mostra o motivo.',
       'Because you are the Owner, received an assignment (you or one of your groups) or fit a rule of the module Owners and notices. The Owners button shows the reason.',
       'Porque usted es el Responsable, recibió una atribución (usted o un grupo suyo) o encaja en una regla de Responsables y avisos del módulo. El botón Responsables muestra el motivo.'));
$dHome = $D($T('Por que vejo menos itens do que a empresa tem?', 'Why do I see fewer items than the company has?', '¿Por qué veo menos ítems de los que tiene la empresa?'),
    $T('A Home mostra a empresa toda para quem tem acesso total ao cadastro do módulo; os demais veem só os itens de que são responsáveis. Confira também os filtros do topo.',
       'The Home shows the whole company to users with full access to the module register; the others see only the items they own. Also check the top filters.',
       'El Inicio muestra toda la empresa a quien tiene acceso total al registro del módulo; los demás ven solo los ítems de los que son responsables. Revise también los filtros de arriba.'));
$homePode = static fn() => [
    ['texto' => ['pt' => 'Filtrar a página toda (unidade, responsável, período)', 'en' => 'Filter the whole page (unit, owner, period)', 'es' => 'Filtrar toda la página (unidad, responsable, período)'], 'alvo' => 'texto:Filtrar'],
    ['texto' => ['pt' => 'Clicar num cartão ou numa barra para listar os itens', 'en' => 'Click a card or a bar to list the items', 'es' => 'Hacer clic en una tarjeta o en una barra para listar los ítems'], 'alvo' => ''],
    ['texto' => ['pt' => 'Abrir o registro com duplo clique na lista', 'en' => 'Open the record by double-clicking in the list', 'es' => 'Abrir el registro con doble clic en la lista'], 'alvo' => ''],
];

$telas = [];

/* ================================================== Módulo Legal (assunto legal) ================================================== */
$telas[] = ['assunto' => 'legal', 'chaves' => ['LICENCAS', 'arquivo:manutencaolegal_licencas.php'],
    'substituir_se' => 'Cadastro das licenças de cada unidade, com vencimento, prazo de reação, protocolo, responsável e arquivos. A cor da situação mostra se a licença está em dia, em atenção ou vencida.',
    'oque' => $T('Cadastro das licenças e entregas periódicas de cada unidade: validade (também inexistente ou recorrente), prazo de reação, protocolo de renovação, responsável, risco e arquivos. O ícone no início da linha resume a situação calculada; passe o mouse para ver o motivo.',
        'Register of each unit licenses and periodic deliveries: validity (also non-existent or recurring), reaction period, renewal filing, owner, risk and files. The icon at the start of the row summarizes the calculated status; hover to see the reason.',
        'Registro de las licencias y entregas periódicas de cada unidad: validez (también inexistente o recurrente), plazo de reacción, trámite de renovación, responsable, riesgo y archivos. El ícono al inicio de la fila resume la situación calculada; pase el mouse para ver el motivo.'),
    'antes' => $T('Selecione a linha da licença para liberar Condicionantes, Taxas, Campos personalizados, Requisitos e documentos, Responsáveis e Arquivos.',
        'Select the license row to enable Conditions, Fees, Custom fields, Requirements and documents, Owners and Files.',
        'Seleccione la fila de la licencia para habilitar Condicionantes, Tasas, Campos personalizados, Requisitos y documentos, Responsables y Archivos.'),
    'depois' => $T('Os responsáveis recebem os avisos de reação e de vencimento; a licença conta na Home de Licenças, no Dashboard e na situação dos requisitos legais ligados. Renovação: envie o documento novo em Arquivos para criar a nova versão.',
        'The owners receive the reaction and expiration notices; the license counts in the Licenses Home, the Dashboard and the status of the linked legal requirements. Renewal: upload the new document in Files to create the new version.',
        'Los responsables reciben los avisos de reacción y de vencimiento; la licencia cuenta en el Inicio de Licencias, en el Dashboard y en la situación de los requisitos legales vinculados. Renovación: envíe el documento nuevo en Archivos para crear la nueva versión.'),
    'pode' => [$novo('Incluir uma licença', 'Add a license', 'Incluir una licencia'),
        $P('Registrar as condicionantes', 'Record the conditions', 'Registrar las condicionantes', 'texto:Condicionantes'),
        $P('Enviar o documento novo e analisar com IA (nova versão)', 'Upload the new document and analyze with AI (new version)', 'Enviar el documento nuevo y analizar con IA (nueva versión)', 'texto:Arquivos'),
        $P('Cadastrar as taxas da licença', 'Register the license fees', 'Registrar las tasas de la licencia', 'texto:Taxas'),
        $resp],
    'duvidas' => [
        $D($T('O que é a Data de Reação?', 'What is the Reaction Date?', '¿Qué es la Fecha de Reacción?'),
           $T('É a data em que a renovação deve começar (vencimento menos os dias de reação). A partir dela os responsáveis são avisados.', 'It is the date the renewal must start (expiration minus the reaction days). From then on the owners are notified.', 'Es la fecha en que debe empezar la renovación (vencimiento menos los días de reacción). Desde ella se avisa a los responsables.')),
        $D($T('A licença venceu, mas pedi a renovação no prazo. E agora?', 'The license expired, but I requested renewal on time. What now?', 'La licencia venció, pero pedí la renovación en plazo. ¿Y ahora?'),
           $T('Marque Em protocolo?, informe Protocolado em, o número e Protocolado no prazo? = Sim. A licença fica Válida (em protocolo) até a resposta do órgão.', 'Check Filed?, enter Filed on, the number and Filed on time? = Yes. The license stays Valid (filed) until the agency answers.', 'Marque ¿En trámite?, informe Tramitado el, el número y ¿Tramitado en plazo? = Sí. La licencia queda Válida (en trámite) hasta la respuesta del órgano.')),
        $dRisco]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['MINHAS_LICENCAS', 'arquivo:minhas_licencas.php'],
    'oque' => $T('As licenças pelas quais você responde, na mesma tela de Licenças, já filtrada: Responsável, atribuições e regras de Responsáveis e avisos (Licenças).',
        'The licenses you answer for, in the same Licenses screen, already filtered: Owner, assignments and Owners and notices (Licenses) rules.',
        'Las licencias por las que usted responde, en la misma pantalla de Licencias, ya filtrada: Responsable, atribuciones y reglas de Responsables y avisos (Licencias).'),
    'depois' => $T('O que você salva aqui vale para a licença (é o mesmo registro da tela Licenças).', 'What you save here applies to the license (it is the same record as the Licenses screen).', 'Lo que guarda aquí vale para la licencia (es el mismo registro de la pantalla Licencias).'),
    'pode' => [$P('Atualizar validade, protocolo e risco das suas licenças', 'Update validity, filing and risk of your licenses', 'Actualizar validez, trámite y riesgo de sus licencias', 'acao:save'),
        $P('Enviar o documento da renovação (Arquivos)', 'Upload the renewal document (Files)', 'Enviar el documento de la renovación (Archivos)', 'texto:Arquivos'), $resp],
    'duvidas' => [$dMinhas]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['LICENCAS_TAXAS', 'manutencaolegal_licencas_taxas', 'arquivo:manutencaolegal_licencas_taxas.php'],
    'oque' => $T('As taxas de todas as licenças (emissão, renovação, análise, fiscalização anual, publicação): valor, vencimento, frequência, pagamento e comprovante.',
        'The fees of all licenses (issuance, renewal, analysis, annual inspection, publication): amount, due date, frequency, payment and receipt.',
        'Las tasas de todas las licencias (emisión, renovación, análisis, fiscalización anual, publicación): valor, vencimiento, frecuencia, pago y comprobante.'),
    'depois' => $T('Taxa recorrente paga gera a próxima sozinha. Os responsáveis da licença são avisados 30 dias antes e no vencimento; taxa vencida e não paga deixa a licença em Atenção nos requisitos legais.',
        'A paid recurring fee generates the next one on its own. License owners are notified 30 days before and on the due date; an overdue unpaid fee puts the license in Attention in the legal requirements.',
        'Una tasa recurrente pagada genera la próxima sola. Los responsables de la licencia reciben aviso 30 días antes y en el vencimiento; una tasa vencida y no pagada deja la licencia en Atención en los requisitos legales.'),
    'pode' => [$novo('Incluir uma taxa', 'Add a fee', 'Incluir una tasa'),
        $P('Registrar o pagamento (Pago em e Valor pago)', 'Record the payment (Paid on and Amount paid)', 'Registrar el pago (Pagado el y Valor pagado)', 'acao:save'),
        $P('Anexar o comprovante (clipe)', 'Attach the receipt (paperclip)', 'Adjuntar el comprobante (clip)', '')],
    'duvidas' => [$D($T('Como paro uma taxa recorrente?', 'How do I stop a recurring fee?', '¿Cómo detengo una tasa recurrente?'),
        $T('Exclua a próxima taxa criada pelo sistema ou mude a frequência para Única. A excluída não é criada de novo.', 'Delete the next fee created by the system or change the frequency to One-time. A deleted one is not created again.', 'Elimine la próxima tasa creada por el sistema o cambie la frecuencia a Única. La eliminada no se crea de nuevo.'))]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['HOME_LICENCAS', 'home_licencas', 'arquivo:home_licencas.php'],
    'oque' => $T('Painel das licenças e entregas periódicas: cartões por faixa de vencimento, gráficos, lista, calendário de prazos, condicionantes e planos e taxas.',
        'Licenses and periodic deliveries panel: cards by expiration range, charts, list, deadline calendar, conditions and plans, and fees.',
        'Panel de las licencias y entregas periódicas: tarjetas por franja de vencimiento, gráficos, lista, calendario de plazos, condicionantes y planes, y tasas.'),
    'pode' => $homePode(), 'duvidas' => [$dHome]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['HOME_LEGAL', 'home_legal', 'arquivo:home_legal.php'],
    'oque' => $T('Painel dos requisitos legais: atendimento, risco, pendências críticas, próximas avaliações e o que mudou na legislação no mês.',
        'Legal requirements panel: compliance, risk, critical pending items, upcoming evaluations and what changed in the legislation this month.',
        'Panel de los requisitos legales: cumplimiento, riesgo, pendientes críticos, próximas evaluaciones y lo que cambió en la legislación en el mes.'),
    'pode' => $homePode(), 'duvidas' => [$dHome,
        $D($T('O que é pendência crítica?', 'What is a critical pending item?', '¿Qué es un pendiente crítico?'),
           $T('Item ligado ao requisito, não atendido (Falha ou Vencido) e com risco Crítico. Pede ação imediata, mesmo com % de atendimento alto.', 'An item linked to the requirement, not met (Failure or Expired) and with Critical risk. It calls for immediate action, even with a high % compliance.', 'Ítem vinculado al requisito, no cumplido (Falla o Vencido) y con riesgo Crítico. Pide acción inmediata, aun con % de cumplimiento alto.'))]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['MODULOLEGAL_RISCO_SUGESTOES', 'modulolegal_risco_sugestoes', 'arquivo:modulolegal_risco_sugestoes.php'],
    'oque' => $T('A IA sugere Severidade e Probabilidade dos itens de gestão (licenças, medições, treinamentos, infraestrutura, controles, fornecedores) com justificativa. Nada é gravado sem a decisão de uma pessoa.',
        'The AI suggests Severity and Probability of the management items (licenses, measurements, trainings, infrastructure, controls, suppliers) with a justification. Nothing is saved without a person deciding.',
        'La IA sugiere Severidad y Probabilidad de los ítems de gestión (licencias, mediciones, capacitaciones, infraestructura, controles, proveedores) con justificación. Nada se graba sin la decisión de una persona.'),
    'antes' => $T('Peça o lote com Sugerir risco para os itens não avaliados (pode escolher uma área). O pedido roda em segundo plano; um alerta avisa quando estiver pronto.',
        'Request the batch with Suggest risk for items not assessed (you can choose one area). The request runs in the background; an alert says when it is ready.',
        'Pida el lote con Sugerir riesgo para los ítems no evaluados (puede elegir un área). El pedido corre en segundo plano; una alerta avisa cuando está listo.'),
    'depois' => $T('Aceito ou ajustado, o risco vai para o item com o selo IA e entra no risco dos requisitos legais. Tudo fica no histórico do risco.',
        'Once accepted or adjusted, the risk goes to the item with the AI badge and enters the legal requirements risk. Everything stays in the risk history.',
        'Aceptado o ajustado, el riesgo va al ítem con el sello IA y entra en el riesgo de los requisitos legales. Todo queda en el historial del riesgo.'),
    'pode' => [$P('Aceitar, ajustar ou recusar cada sugestão (aba A revisar)', 'Accept, adjust or refuse each suggestion (To review tab)', 'Aceptar, ajustar o rechazar cada sugerencia (pestaña A revisar)', 'aba:A revisar'),
        $P('Ver as decididas e os pedidos', 'See the decided ones and the requests', 'Ver las decididas y los pedidos', 'aba:Decididas')],
    'duvidas' => [$D($T('Quem pode decidir uma sugestão?', 'Who can decide a suggestion?', '¿Quién puede decidir una sugerencia?'),
        $T('Quem pode editar a tela do pilar do item (ex.: Licenças para uma licença). As linhas que você não pode decidir aparecem sem a caixa de marcação.', 'Users who can edit the screen of the item pillar (e.g. Licenses for a license). Rows you cannot decide appear without the checkbox.', 'Quien puede editar la pantalla del pilar del ítem (ej.: Licencias para una licencia). Las filas que usted no puede decidir aparecen sin la casilla.'))]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['RESP_REGRAS_LEGAL', 'RESP_REGRAS_LICENCAS', 'RESP_REGRAS_CONTROLES', 'RESP_REGRAS_TREINAMENTOS', 'RESP_REGRAS_INFRAESTRUTURA', 'RESP_REGRAS_MEDICAO', 'RESP_REGRAS_HOMOLOGACAO', 'responsaveis_regras'],
    'oque' => $T('Regras que dizem quem responde pelos registros do módulo e quem recebe os avisos, por tipo e unidade (Todos = sem filtro). Valem na hora para registros novos e antigos e não gravam nada no registro.',
        'Rules that say who answers for the module records and who receives the notices, by type and unit (All = no filter). They apply immediately to new and old records and save nothing in the record.',
        'Reglas que dicen quién responde por los registros del módulo y quién recibe los avisos, por tipo y unidad (Todos = sin filtro). Valen al instante para registros nuevos y antiguos y no graban nada en el registro.'),
    'depois' => $T('As pessoas da regra veem os registros nas telas Minhas e recebem os avisos de atribuição e, com Prazos marcado, os de prazo. A coluna Cobre hoje mostra o alcance.',
        'The rule people see the records in the My screens and receive the assignment notices and, with Deadlines checked, the deadline ones. The Covers today column shows the reach.',
        'Las personas de la regla ven los registros en las pantallas Mis y reciben los avisos de atribución y, con Plazos marcado, los de plazo. La columna Cubre hoy muestra el alcance.'),
    'pode' => [$P('Criar uma regra (tipo, unidade, usuário ou grupo)', 'Create a rule (type, unit, user or group)', 'Crear una regla (tipo, unidad, usuario o grupo)', 'texto:Adicionar regra'),
        $P('Desmarcar Ativa para suspender a regra', 'Uncheck Active to suspend the rule', 'Desmarcar Activa para suspender la regla', '')],
    'duvidas' => [$D($T('A regra tira a responsabilidade de quem já tinha?', 'Does the rule remove the responsibility from whoever already had it?', '¿La regla quita la responsabilidad de quien ya la tenía?'),
        $T('Não. Ela soma com o Responsável do registro e com as atribuições: ninguém perde o que já tinha.', 'No. It adds to the record Owner and the assignments: nobody loses what they already had.', 'No. Se suma al Responsable del registro y a las atribuciones: nadie pierde lo que ya tenía.'))]];

$ctrlOque = $T('Cadastro dos controles (documentos, procedimentos, registros) da empresa: tipo, versão, origem, emitente, revisor, aprovador, documento superior, vencimento e dias de reação, guarda e descarte, risco e arquivos.',
    'Register of the company controls (documents, procedures, records): type, version, origin, issuer, reviewer, approver, parent document, expiration and reaction days, retention and disposal, risk and files.',
    'Registro de los controles (documentos, procedimientos, registros) de la empresa: tipo, versión, origen, emisor, revisor, aprobador, documento superior, vencimiento y días de reacción, guarda y descarte, riesgo y archivos.');
$iaPode = $P('Enviar o documento e preencher com IA (Arquivos › Analisar com IA)', 'Upload the document and fill in with AI (Files › Analyze with AI)', 'Enviar el documento y completar con IA (Archivos › Analizar con IA)', 'texto:Arquivos');
$telas[] = ['assunto' => 'legal', 'chaves' => ['CONTROLE_DOCUMENTOS', 'modulolegal_controle', 'arquivo:modulolegal_controle.php'],
    'oque' => $ctrlOque,
    'antes' => $T('Os tipos vêm de Módulo Legal › Tipos de controle. Selecione a linha para liberar Arquivos, Requisitos, Responsáveis e Histórico.', 'Types come from Legal Module › Control types. Select the row to enable Files, Requirements, Owners and History.', 'Los tipos vienen de Módulo Legal › Tipos de control. Seleccione la fila para habilitar Archivos, Requisitos, Responsables e Historial.'),
    'depois' => $T('Vencimento em até 30 dias e data de reação atingida avisam os responsáveis; o controle conta na Home de Controles e na situação dos requisitos ligados.', 'Expiration within 30 days and reaction date reached notify the owners; the control counts in the Controls Home and the status of the linked requirements.', 'Vencimiento en hasta 30 días y fecha de reacción alcanzada avisan a los responsables; el control cuenta en el Inicio de Controles y en la situación de los requisitos vinculados.'),
    'pode' => [$novo('Incluir um controle', 'Add a control', 'Incluir un control'), $iaPode, $dup, $hist, $resp],
    'duvidas' => [$D($T('Como a Data de reação é calculada?', 'How is the Reaction date calculated?', '¿Cómo se calcula la Fecha de reacción?'),
        $T('Data de vencimento menos os Dias de reação. Ela é preenchida pelo sistema.', 'Expiration date minus the Reaction days. The system fills it in.', 'Fecha de vencimiento menos los Días de reacción. La completa el sistema.')), $dRisco]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['MEUS_CONTROLES', 'arquivo:meus_controles.php'],
    'oque' => $T('Os controles pelos quais você responde, na mesma tela de Controle, já filtrada.', 'The controls you answer for, in the same Control screen, already filtered.', 'Los controles por los que usted responde, en la misma pantalla de Control, ya filtrada.'),
    'pode' => [$P('Atualizar versão, vencimento e risco dos seus controles', 'Update version, expiration and risk of your controls', 'Actualizar versión, vencimiento y riesgo de sus controles', 'acao:save'), $iaPode, $resp], 'duvidas' => [$dMinhas]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['HOME_CONTROLES', 'home_controles', 'arquivo:home_controles.php'],
    'oque' => $T('Painel dos controles: situação legal (a pior entre os requisitos ligados), risco, responsáveis e requisitos ligados.', 'Controls panel: legal status (the worst among the linked requirements), risk, owners and linked requirements.', 'Panel de los controles: situación legal (la peor entre los requisitos vinculados), riesgo, responsables y requisitos vinculados.'),
    'pode' => $homePode(), 'duvidas' => [$dHome]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['MODULOLEGAL_TREINAMENTOS', 'modulolegal_treinamentos', 'arquivo:modulolegal_treinamentos.php'],
    'oque' => $T('Cadastro dos treinamentos: tipo, carga horária, reciclagem (meses), unidades em que vale, risco e as pessoas treinadas com validade.',
        'Trainings register: type, workload, refresher (months), units where it applies, risk and the trained people with validity.',
        'Registro de las capacitaciones: tipo, carga horaria, reciclaje (meses), unidades en que vale, riesgo y las personas capacitadas con validez.'),
    'antes' => $T('Os tipos vêm de Módulo Legal › Tipos de treinamento. Informe as Unidades: elas valem nas regras de Responsáveis e avisos.', 'Types come from Legal Module › Training types. Fill in the Units: they count in the Owners and notices rules.', 'Los tipos vienen de Módulo Legal › Tipos de capacitación. Informe las Unidades: valen en las reglas de Responsables y avisos.'),
    'depois' => $T('Treinados a vencer e vencidos avisam os responsáveis; as colunas Treinados, a vencer e vencidos resumem a lista.', 'Trained people about to expire and expired notify the owners; the Trained, expiring and expired columns summarize the list.', 'Los capacitados por vencer y vencidos avisan a los responsables; las columnas Capacitados, por vencer y vencidos resumen la lista.'),
    'pode' => [$novo('Incluir um treinamento', 'Add a training', 'Incluir una capacitación'),
        $P('Registrar as pessoas treinadas e os certificados', 'Record the trained people and certificates', 'Registrar las personas capacitadas y los certificados', 'texto:Treinados'),
        $P('Escolher as unidades do treinamento', 'Choose the training units', 'Elegir las unidades de la capacitación', 'texto:Unidades'), $iaPode, $hist],
    'duvidas' => [$D($T('Como a validade do treinado é calculada?', 'How is the trained person validity calculated?', '¿Cómo se calcula la validez del capacitado?'),
        $T('Data de realização + Reciclagem (meses). A situação fica Em dia, A vencer (dentro dos dias de reação, padrão 30) ou Vencido.', 'Completion date + Refresher (months). The status is Up to date, Expiring (within the reaction days, default 30) or Expired.', 'Fecha de realización + Reciclaje (meses). La situación queda Al día, Por vencer (dentro de los días de reacción, estándar 30) o Vencido.')), $dRisco]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['MEUS_TREINAMENTOS', 'arquivo:meus_treinamentos.php'],
    'oque' => $T('Os treinamentos pelos quais você responde, na mesma tela de Treinamentos, já filtrada.', 'The trainings you answer for, in the same Trainings screen, already filtered.', 'Las capacitaciones por las que usted responde, en la misma pantalla de Capacitaciones, ya filtrada.'),
    'pode' => [$P('Registrar treinados e certificados', 'Record trained people and certificates', 'Registrar capacitados y certificados', 'texto:Treinados'), $resp], 'duvidas' => [$dMinhas]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['HOME_TREINAMENTOS', 'home_treinamentos', 'arquivo:home_treinamentos.php'],
    'oque' => $T('Painel dos treinamentos: situação legal (a pior entre os requisitos ligados), risco, responsáveis e requisitos ligados.', 'Trainings panel: legal status (the worst among the linked requirements), risk, owners and linked requirements.', 'Panel de las capacitaciones: situación legal (la peor entre los requisitos vinculados), riesgo, responsables y requisitos vinculados.'),
    'pode' => $homePode(), 'duvidas' => [$dHome]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['MODULOLEGAL_INFRAESTRUTURA', 'modulolegal_infraestrutura', 'arquivo:modulolegal_InfraEstrutura.php'],
    'oque' => $T('Cadastro dos itens de infraestrutura: tipo, setor, condições, classe, propriedade, situação, unidades, risco e o plano de manutenção.',
        'Infrastructure items register: type, sector, conditions, class, ownership, status, units, risk and the maintenance plan.',
        'Registro de los ítems de infraestructura: tipo, sector, condiciones, clase, propiedad, situación, unidades, riesgo y el plan de mantenimiento.'),
    'antes' => $T('Os tipos vêm de Módulo Legal › Tipos de infraestrutura. Informe as Unidades do item.', 'Types come from Legal Module › Infrastructure types. Fill in the item Units.', 'Los tipos vienen de Módulo Legal › Tipos de infraestructura. Informe las Unidades del ítem.'),
    'depois' => $T('Manutenção não realizada perto da data prevista (7 dias antes a 7 dias depois) avisa os responsáveis; as colunas de manutenção resumem o plano.', 'Maintenance not done near the planned date (7 days before to 7 days after) notifies the owners; the maintenance columns summarize the plan.', 'Un mantenimiento no realizado cerca de la fecha prevista (7 días antes a 7 días después) avisa a los responsables; las columnas de mantenimiento resumen el plan.'),
    'pode' => [$novo('Incluir um item', 'Add an item', 'Incluir un ítem'),
        $P('Montar o plano de manutenção (atividade, periodicidade, datas, evidências)', 'Build the maintenance plan (activity, frequency, dates, evidence)', 'Armar el plan de mantenimiento (actividad, periodicidad, fechas, evidencias)', 'texto:Plano de manutenção'),
        $P('Escolher as unidades do item', 'Choose the item units', 'Elegir las unidades del ítem', 'texto:Unidades'), $iaPode, $hist],
    'duvidas' => [$D($T('Como a próxima manutenção é calculada?', 'How is the next maintenance calculated?', '¿Cómo se calcula el próximo mantenimiento?'),
        $T('Data realizada + periodicidade (meses). Sem data realizada, vale a data prevista.', 'Done date + frequency (months). Without a done date, the planned date counts.', 'Fecha realizada + periodicidad (meses). Sin fecha realizada, vale la fecha prevista.')), $dRisco]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['MINHAS_INFRAESTRUTURAS', 'arquivo:minhas_infraestruturas.php'],
    'oque' => $T('Os itens de infraestrutura pelos quais você responde, na mesma tela de InfraEstrutura, já filtrada.', 'The infrastructure items you answer for, in the same Infrastructure screen, already filtered.', 'Los ítems de infraestructura por los que usted responde, en la misma pantalla de Infraestructura, ya filtrada.'),
    'pode' => [$P('Registrar as manutenções realizadas', 'Record the maintenance done', 'Registrar los mantenimientos realizados', 'texto:Plano de manutenção'), $resp], 'duvidas' => [$dMinhas]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['HOME_INFRAESTRUTURA', 'home_infraestrutura', 'arquivo:home_infraestrutura.php'],
    'oque' => $T('Painel da infraestrutura: situação legal (a pior entre os requisitos ligados), risco, responsáveis e requisitos ligados.', 'Infrastructure panel: legal status (the worst among the linked requirements), risk, owners and linked requirements.', 'Panel de la infraestructura: situación legal (la peor entre los requisitos vinculados), riesgo, responsables y requisitos vinculados.'),
    'pode' => $homePode(), 'duvidas' => [$dHome]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['MM_PLANO_MEDICAO_MONITORAMENTO', 'medicaoemonitoramento_mm_monitoramento', 'arquivo:medicaoemonitoramento_mm_monitoramento.php'],
    'oque' => $T('O plano de medição e monitoramento: o que medir em cada unidade (tipo de medição, parâmetro, equipamento), o cronograma dos meses, a data de reação, o risco e as evidências das medições.',
        'The measurement and monitoring plan: what to measure in each unit (measurement type, parameter, equipment), the month schedule, the reaction date, the risk and the measurement evidence.',
        'El plan de medición y monitoreo: qué medir en cada unidad (tipo de medición, parámetro, equipo), el cronograma de los meses, la fecha de reacción, el riesgo y las evidencias de las mediciones.'),
    'antes' => $T('Os tipos de medição vêm de Medição e Monitoramento › Medição e os equipamentos de Equipamentos.', 'Measurement types come from Measurement and Monitoring › Measurement and the equipment from Equipment.', 'Los tipos de medición vienen de Medición y Monitoreo › Medición y los equipos de Equipos.'),
    'depois' => $T('Medição prevista em até 7 dias e data de reação atingida avisam os responsáveis; a situação aparece na Home de Medição e nos requisitos legais ligados.', 'Measurement due within 7 days and reaction date reached notify the owners; the status shows in the Measurement Home and the linked legal requirements.', 'Medición prevista en hasta 7 días y fecha de reacción alcanzada avisan a los responsables; la situación aparece en el Inicio de Medición y en los requisitos legales vinculados.'),
    'pode' => [$novo('Incluir um item do plano', 'Add a plan item', 'Incluir un ítem del plan'),
        $P('Anexar laudos e relatórios (Evidência da medição)', 'Attach reports (Measurement evidence)', 'Adjuntar laudos e informes (Evidencia de la medición)', ''), $dup, $hist, $resp],
    'duvidas' => [$D($T('Quando a medição fica Atrasada?', 'When is a measurement Late?', '¿Cuándo una medición queda Atrasada?'),
        $T('Quando há um mês previsto no cronograma, anterior ao atual, sem medição registrada depois dele.', 'When there is a planned month in the schedule, before the current one, with no measurement recorded after it.', 'Cuando hay un mes previsto en el cronograma, anterior al actual, sin medición registrada después de él.')), $dRisco]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['MM_CONTROLE_CALIBRACAO', 'arquivo:medicaoemonitoramento_mm_controle_calibracao.php'],
    'oque' => $T('As calibrações dos equipamentos de medição: faixas, critério de aceitação, tolerância, responsável, datas de calibração e de reação, validade e situação.',
        'The calibrations of the measuring equipment: ranges, acceptance criterion, tolerance, owner, calibration and reaction dates, validity and status.',
        'Las calibraciones de los equipos de medición: rangos, criterio de aceptación, tolerancia, responsable, fechas de calibración y de reacción, validez y situación.'),
    'pode' => [$novo('Registrar uma calibração', 'Record a calibration', 'Registrar una calibración')],
    'duvidas' => [$D($T('Para que serve a data de reação?', 'What is the reaction date for?', '¿Para qué sirve la fecha de reacción?'),
        $T('Para programar a próxima calibração antes de a validade vencer.', 'To schedule the next calibration before the validity expires.', 'Para programar la próxima calibración antes de que venza la validez.'))]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['MM_EQUIPAMENTOS', 'arquivo:medicaoemonitoramento_equipamentos.php'],
    'oque' => $T('Os equipamentos de medição da empresa: unidade, marca, série, modelo, identificação e localização. São escolhidos no plano de medição e na calibração.',
        'The company measuring equipment: unit, brand, serial, model, identification and location. They are chosen in the measurement plan and in calibration.',
        'Los equipos de medición de la empresa: unidad, marca, serie, modelo, identificación y ubicación. Se eligen en el plan de medición y en la calibración.'),
    'pode' => [$novo('Incluir um equipamento', 'Add equipment', 'Incluir un equipo')], 'duvidas' => []];
$telas[] = ['assunto' => 'legal', 'chaves' => ['HOME_MEDICAO', 'home_medicao', 'arquivo:home_medicao.php'],
    'oque' => $T('Painel da medição e monitoramento: situação pelo cronograma (Atrasada, Prevista neste mês, Sem cronograma, Em dia), datas de reação, risco e requisitos ligados.',
        'Measurement and monitoring panel: status by schedule (Late, Due this month, No schedule, Up to date), reaction dates, risk and linked requirements.',
        'Panel de la medición y monitoreo: situación por el cronograma (Atrasada, Prevista este mes, Sin cronograma, Al día), fechas de reacción, riesgo y requisitos vinculados.'),
    'pode' => $homePode(), 'duvidas' => [$dHome]];

$telas[] = ['assunto' => 'legal', 'chaves' => ['LEGISLACAO', 'manutencaolegal_legislacao', 'arquivo:manutencaolegal_legislacao.php'],
    'oque' => $T('A base central de legislação, comum a todas as empresas: tipo, número, ano, âmbito, assunto, situação, texto, URLs de pesquisa, leis filhas, alterações, checklist e palavras-chave.',
        'The central legislation base, shared by all companies: type, number, year, scope, subject, status, text, search URLs, child laws, changes, checklist and keywords.',
        'La base central de legislación, común a todas las empresas: tipo, número, año, ámbito, asunto, situación, texto, URL de búsqueda, leyes hijas, cambios, checklist y palabras clave.'),
    'antes' => $T('Incluir, alterar e excluir exigem Editar em Legislação. Selecione a linha para liberar os botões de associação.', 'Adding, changing and deleting require Edit on Legislation. Select the row to enable the association buttons.', 'Incluir, cambiar y eliminar exigen Editar en Legislación. Seleccione la fila para habilitar los botones de asociación.'),
    'depois' => $T('Alteração registrada com "Atualizar também a situação e a data da lei" leva a lei para a RCL do mês e para a reavaliação dos requisitos das empresas.', 'A change recorded with "Also update the law status and date" takes the law to the month RCL and to the re-evaluation of the companies requirements.', 'Un cambio registrado con "Actualizar también la situación y la fecha de la ley" lleva la ley a la RCL del mes y a la reevaluación de los requisitos de las empresas.'),
    'pode' => [$P('Registrar uma alteração ou revogação da lei', 'Record a law amendment or revocation', 'Registrar un cambio o revocación de la ley', 'texto:Alterações na legislação'),
        $P('Ligar leis filhas', 'Link child laws', 'Vincular leyes hijas', 'texto:Legislações filhas'),
        $P('Sugerir URLs e palavras-chave com IA', 'Suggest URLs and keywords with AI', 'Sugerir URL y palabras clave con IA', 'texto:URL de pesquisa'),
        $P('Importar a planilha mensal de alterações', 'Import the monthly changes spreadsheet', 'Importar la planilla mensual de cambios', 'texto:Importar')],
    'duvidas' => [$D($T('Alterar o texto de uma palavra-chave muda outras leis?', 'Does changing a keyword text change other laws?', '¿Cambiar el texto de una palabra clave cambia otras leyes?'),
        $T('Sim: o catálogo é único. O lápis vale para todas as leis que usam o item (a tela mostra quantas) e também para as licenças.', 'Yes: the catalog is single. The pencil applies to all laws using the item (the screen shows how many) and also to licenses.', 'Sí: el catálogo es único. El lápiz vale para todas las leyes que usan el ítem (la pantalla muestra cuántas) y también para las licencias.'))]];
$telas[] = ['assunto' => 'legal', 'chaves' => ['LEGISLACAO_X_EMPRESAS', 'manutencaolegal_legislacaoxempresa', 'arquivo:manutencaolegal_legislacaoxempresa.php'],
    'oque' => $T('Matriz lei × unidade: em cada célula, MATRIZ (a lei vale para a unidade), a letra do padrão (A–Z) ou - (não vale). A lei atribuída vira requisito legal da unidade.',
        'Law × unit matrix: in each cell, MATRIZ (the law applies to the unit), the pattern letter (A–Z) or - (does not apply). An assigned law becomes a legal requirement of the unit.',
        'Matriz ley × unidad: en cada celda, MATRIZ (la ley vale para la unidad), la letra del patrón (A–Z) o - (no vale). La ley asignada se convierte en requisito legal de la unidad.'),
    'pode' => [$P('Filtrar por Empresa e Mês/Ano de atualização', 'Filter by Company and Update month/year', 'Filtrar por Empresa y Mes/Año de actualización', ''),
        $P('Salvar as células alteradas (pede confirmação)', 'Save the changed cells (asks for confirmation)', 'Guardar las celdas cambiadas (pide confirmación)', 'acao:save'),
        $P('Importar a planilha mensal (ADMINISTRADOR)', 'Import the monthly spreadsheet (ADMINISTRATOR)', 'Importar la planilla mensual (ADMINISTRADOR)', 'texto:Importar planilha')],
    'duvidas' => []];
$telas[] = ['assunto' => 'legal', 'chaves' => ['LEGISLACAO_X_PODER', 'manutencaolegal_legislacaoxpoder', 'arquivo:manutencaolegal_legislacaoxpoder.php'],
    'oque' => $T('Matriz lei × unidade com o nível de controle da empresa sobre cada lei: Conhecimento, Controle ou Influência. Vai para o Access da unidade na Atualização do Access.',
        'Law × unit matrix with the company control level over each law: Knowledge, Control or Influence. It goes to the unit Access file in the Access update.',
        'Matriz ley × unidad con el nivel de control de la empresa sobre cada ley: Conocimiento, Control o Influencia. Va al Access de la unidad en la Actualización del Access.'),
    'pode' => [$P('Salvar as células alteradas (pede confirmação)', 'Save the changed cells (asks for confirmation)', 'Guardar las celdas cambiadas (pide confirmación)', 'acao:save'),
        $P('Importar a planilha mensal (ADMINISTRADOR)', 'Import the monthly spreadsheet (ADMINISTRATOR)', 'Importar la planilla mensual (ADMINISTRADOR)', 'texto:Importar planilha')],
    'duvidas' => []];

/* ================================================== Não Conformidades e Auditoria (assunto nc) ================================================== */
$telas[] = ['assunto' => 'nc', 'chaves' => ['HOME_NAO_CONFORMIDADES', 'home_nao_conformidades', 'arquivo:home_nao_conformidades.php'],
    'oque' => $T('Painel das ocorrências abertas: em que etapa estão, com quem, há quanto tempo, prazos vencidos, paradas há mais de 90 dias e ações de plano vencidas.',
        'Panel of open occurrences: which stage they are in, with whom, for how long, overdue deadlines, stopped for more than 90 days and overdue plan actions.',
        'Panel de las ocurrencias abiertas: en qué etapa están, con quién, desde hace cuánto, plazos vencidos, detenidas hace más de 90 días y acciones de plan vencidas.'),
    'pode' => $homePode(),
    'duvidas' => [$D($T('Por que vejo só algumas ocorrências?', 'Why do I see only some occurrences?', '¿Por qué veo solo algunas ocurrencias?'),
        $T('Quem tem a Lista geral de ocorrências vê todas; quem só tem Minhas ocorrências vê as que emitiu, gerencia, responde ou em que tem a ação da etapa.', 'Users with the General occurrences list see all of them; users with only My occurrences see those they issued, manage, answer or have the stage action on.', 'Quien tiene la Lista general de ocurrencias ve todas; quien solo tiene Mis ocurrencias ve las que emitió, gestiona, responde o en las que tiene la acción de la etapa.'))]];
$audOque = $T('As auditorias (interna, externa, de fornecedor ou de cliente) pelo fluxo Planejamento → Aprovação do plano → Execução → Constatações e RNC → Encerramento, com checklist, constatações, RNCs, arquivos e histórico.',
    'Audits (internal, external, supplier or customer) through the flow Planning → Plan approval → Execution → Findings and NCR → Closing, with checklist, findings, NCRs, files and history.',
    'Las auditorías (interna, externa, de proveedor o de cliente) por el flujo Planificación → Aprobación del plan → Ejecución → Hallazgos y RNC → Cierre, con checklist, hallazgos, RNC, archivos e historial.');
$audPode = [$P('Criar uma auditoria', 'Create an audit', 'Crear una auditoría', 'texto:Nova auditoria'),
    $P('Abrir a auditoria (duplo clique na linha)', 'Open the audit (double-click the row)', 'Abrir la auditoría (doble clic en la fila)', 'texto:Abrir'),
    $P('Gerar perguntas do checklist com IA', 'Generate checklist questions with AI', 'Generar preguntas del checklist con IA', 'texto:Checklist'),
    $P('Abrir RNC a partir de uma constatação', 'Open an NCR from a finding', 'Abrir RNC a partir de un hallazgo', 'texto:Constatações'),
    $P('Imprimir o relatório em PDF', 'Print the PDF report', 'Imprimir el informe en PDF', 'texto:Relatório')];
$audDuv = [$D($T('Por que não consigo encerrar a auditoria?', 'Why can I not close the audit?', '¿Por qué no puedo cerrar la auditoría?'),
    $T('O encerramento exige a execução registrada, toda não conformidade com RNC e as RNCs finalizadas. O que falta aparece no próximo passo.', 'Closing requires the execution recorded, every non-conformity with an NCR and the NCRs finished. What is missing appears in the next step.', 'El cierre exige la ejecución registrada, toda no conformidad con RNC y las RNC finalizadas. Lo que falta aparece en el próximo paso.'))];
$telas[] = ['assunto' => 'nc', 'chaves' => ['AUDITORIA_GESTAO', 'auditoria_gestao', 'arquivo:auditoria_gestao.php'], 'oque' => $audOque,
    'depois' => $T('Cada etapa avisa (sino) quem deve agir em seguida; as auditorias aparecem na agenda do auditor e do avaliador.', 'Each stage notifies (bell) whoever must act next; audits appear in the auditor and evaluator agenda.', 'Cada etapa avisa (campanita) a quien debe actuar después; las auditorías aparecen en la agenda del auditor y del evaluador.'),
    'pode' => $audPode, 'duvidas' => $audDuv];
$telas[] = ['assunto' => 'nc', 'chaves' => ['MINHAS_AUDITORIAS', 'minhas_auditorias', 'arquivo:minhas_auditorias.php'],
    'oque' => $T('As auditorias de que você participa (criou, avalia ou audita, direto ou por grupo), com o mesmo fluxo da Gestão de Auditorias.', 'The audits you take part in (created, evaluate or audit, directly or by group), with the same flow as Audit Management.', 'Las auditorías en que usted participa (creó, evalúa o audita, directamente o por grupo), con el mismo flujo de la Gestión de Auditorías.'),
    'pode' => array_slice($audPode, 1), 'duvidas' => $audDuv];
$telas[] = ['assunto' => 'nc', 'chaves' => ['HOME_AUDITORIA', 'home_auditoria', 'arquivo:home_auditoria.php'],
    'oque' => $T('Painel das auditorias: situação, novas no mês, período vencido, RNCs de auditoria por etapa, gráficos e calendário.', 'Audits panel: status, new in the month, overdue period, audit NCRs by stage, charts and calendar.', 'Panel de las auditorías: situación, nuevas del mes, período vencido, RNC de auditoría por etapa, gráficos y calendario.'),
    'pode' => $homePode(), 'duvidas' => []];

/* ================================================== Administração e Segurança (assunto geral) ================================================== */
$telas[] = ['assunto' => 'geral', 'chaves' => ['DASHBOARD', 'dashboard', 'arquivo:dashboard.php'],
    'oque' => $T('Indicadores da empresa em abas: visão geral, atendimento legal (% de atendimento, risco, pendências críticas), licenças, não conformidades e fornecedores. Cartões e linhas abrem o registro.',
        'Company indicators in tabs: overview, legal compliance (% compliance, risk, critical pending items), licenses, non-conformities and suppliers. Cards and rows open the record.',
        'Indicadores de la empresa en pestañas: visión general, cumplimiento legal (% de cumplimiento, riesgo, pendientes críticos), licencias, no conformidades y proveedores. Tarjetas y filas abren el registro.'),
    'pode' => [$P('Gerar o Relatório de Atendimento Legal (PDF ou Excel)', 'Generate the Legal Compliance Report (PDF or Excel)', 'Generar el Informe de Cumplimiento Legal (PDF o Excel)', ''),
        $P('Pedir à IA o risco dos itens não avaliados', 'Ask the AI for the risk of items not assessed', 'Pedir a la IA el riesgo de los ítems no evaluados', '')], 'duvidas' => []];
$telas[] = ['assunto' => 'geral', 'chaves' => ['BUSCA_DOCUMENTOS', 'busca_documentos', 'arquivo:busca_documentos.php'],
    'oque' => $T('Pesquisa nos cadastros e no texto dos arquivos (OCR) de todos os módulos que você pode ver. Com Também pelo sentido, mostra itens parecidos mesmo sem as palavras digitadas.',
        'Search in the registers and in the file text (OCR) of all modules you can see. With Also by meaning, it shows similar items even without the typed words.',
        'Búsqueda en los registros y en el texto de los archivos (OCR) de todos los módulos que usted puede ver. Con También por el sentido, muestra ítems parecidos aun sin las palabras escritas.'),
    'pode' => [$P('Pesquisar por palavras', 'Search by words', 'Buscar por palabras', 'texto:Pesquisar'),
        $P('Ligar a busca pelo sentido', 'Turn on the search by meaning', 'Activar la búsqueda por el sentido', 'texto:Também pelo sentido')],
    'duvidas' => [$D($T('Por que um arquivo não aparece?', 'Why does a file not appear?', '¿Por qué no aparece un archivo?'),
        $T('O texto do arquivo ainda não foi lido pelo OCR, ou você não tem permissão no módulo dele.', 'The file text has not been read by OCR yet, or you have no permission in its module.', 'El texto del archivo aún no fue leído por el OCR, o usted no tiene permiso en su módulo.'))]];
$telas[] = ['assunto' => 'geral', 'chaves' => ['ADMINISTRACAO_EMAILS_REGRAS', 'administracao_emails_regras', 'arquivo:administracao_emails_regras.php'],
    'oque' => $T('As regras dos avisos por e-mail de todos os módulos: quando avisar, repetir, avisar o superior, quem recebe e as condições. Cada pessoa recebe um resumo por dia.',
        'The e-mail notice rules of all modules: when to notify, repeat, notify the manager, who receives and the conditions. Each person receives one digest per day.',
        'Las reglas de los avisos por correo de todos los módulos: cuándo avisar, repetir, avisar al superior, quién recibe y las condiciones. Cada persona recibe un resumen por día.'),
    'pode' => [$P('Ver quem receberia hoje (Prévia), sem enviar', 'See who would receive it today (Preview), without sending', 'Ver quién recibiría hoy (Vista previa), sin enviar', 'texto:Prévia'),
        $P('Ligar ou desligar uma regra', 'Turn a rule on or off', 'Activar o desactivar una regla', 'texto:Ligar / desligar'),
        $P('Criar uma regra personalizada (ADMINISTRADOR)', 'Create a custom rule (ADMINISTRATOR)', 'Crear una regla personalizada (ADMINISTRADOR)', 'texto:Nova regra personalizada')],
    'duvidas' => [$D($T('Por que não posso excluir uma regra?', 'Why can I not delete a rule?', '¿Por qué no puedo eliminar una regla?'),
        $T('As regras do sistema anterior e os lembretes de NC só se desligam, para não perder a origem. Só as regras novas podem ser excluídas.', 'Rules from the previous system and NC reminders can only be turned off, to keep their origin. Only new rules can be deleted.', 'Las reglas del sistema anterior y los recordatorios de NC solo se desactivan, para no perder el origen. Solo las reglas nuevas pueden eliminarse.'))]];
$telas[] = ['assunto' => 'geral', 'chaves' => ['ADMINISTRACAO_EMAILS_ENVIADOS', 'administracao_emailsenviados', 'arquivo:administracao_emailsenviados.php'],
    'oque' => $T('Caixa de e-mails: o histórico de tudo o que a empresa enviou (inclusive do sistema anterior), os pendentes, os com erro e os cancelados, com o saneamento de cada e-mail.',
        'E-mail box: the history of everything the company sent (including the previous system), pending, failed and cancelled ones, with the cleanup of each e-mail.',
        'Bandeja de correos: el historial de todo lo que la empresa envió (incluso del sistema anterior), los pendientes, con error y cancelados, con el saneamiento de cada correo.'),
    'pode' => [$P('Pesquisar por período, destinatário e assunto', 'Search by period, recipient and subject', 'Buscar por período, destinatario y asunto', 'texto:Pesquisar'),
        $P('Reenviar um e-mail com erro ou cancelado', 'Resend a failed or cancelled e-mail', 'Reenviar un correo con error o cancelado', ''),
        $P('Cancelar um e-mail pendente', 'Cancel a pending e-mail', 'Cancelar un correo pendiente', 'texto:Cancelar')], 'duvidas' => []];
$telas[] = ['assunto' => 'geral', 'chaves' => ['ADMINISTRACAO_SMTP', 'arquivo:administracao_emails.php'],
    'oque' => $T('O servidor que envia os e-mails do portal (só o ADMINISTRADOR; vale para todas as empresas), o teste de envio e a chave para ligar ou desligar o envio.',
        'The server that sends the portal e-mails (ADMINISTRATOR only; applies to all companies), the sending test and the switch to turn sending on or off.',
        'El servidor que envía los correos del portal (solo el ADMINISTRADOR; vale para todas las empresas), la prueba de envío y la llave para activar o desactivar el envío.'),
    'pode' => [$P('Enviar um e-mail de teste', 'Send a test e-mail', 'Enviar un correo de prueba', 'texto:Enviar e-mail de teste'), $P('Salvar a configuração', 'Save the settings', 'Guardar la configuración', 'acao:save')],
    'duvidas' => [$D($T('O que acontece ao desligar o envio?', 'What happens when sending is turned off?', '¿Qué pasa al desactivar el envío?'),
        $T('Os alertas não viram e-mail e os pendentes são cancelados; ao religar, nada do período desligado é enviado.', 'Alerts do not become e-mails and pending ones are cancelled; when turned on again, nothing from the off period is sent.', 'Las alertas no se convierten en correo y los pendientes se cancelan; al reactivar, nada del período apagado se envía.'))]];
$telas[] = ['assunto' => 'geral', 'chaves' => ['SEGURANCA_USUARIOS', 'seguranca_usuarios', 'arquivo:seguranca_usuarios.php'],
    'oque' => $T('Os usuários da empresa: login, nome, e-mail, perfil, grupo principal e grupos, usuário superior (gestor), ativo, último login e senha.',
        'The company users: login, name, e-mail, profile, main group and groups, manager, active, last login and password.',
        'Los usuarios de la empresa: login, nombre, correo, perfil, grupo principal y grupos, usuario superior (gestor), activo, último acceso y contraseña.'),
    'depois' => $T('O perfil dá as permissões (Perfis e Permissões); o usuário superior define a equipe do gestor.', 'The profile gives the permissions (Profiles and Permissions); the manager defines the manager team.', 'El perfil da los permisos (Perfiles y Permisos); el usuario superior define el equipo del gestor.'),
    'pode' => [$novo('Incluir um usuário', 'Add a user', 'Incluir un usuario'), $P('Definir idioma e foto do usuário', 'Set the user language and photo', 'Definir idioma y foto del usuario', 'texto:Idioma e foto')],
    'duvidas' => [$D($T('Não consigo excluir um usuário.', 'I cannot delete a user.', 'No puedo eliminar un usuario.'),
        $T('Usuário com histórico não é excluído: desmarque Ativo. O usuário inativo perde a sessão e deixa de responder pelas regras.', 'A user with history cannot be deleted: uncheck Active. An inactive user loses the session and no longer answers through the rules.', 'Un usuario con historial no se elimina: desmarque Activo. El usuario inactivo pierde la sesión y deja de responder por las reglas.'))]];
$telas[] = ['assunto' => 'geral', 'chaves' => ['SEGURANCA_PERFIS_PERMISSOES', 'arquivo:seguranca_perfis_permissoes.php'],
    'oque' => $T('Os perfis de acesso (só o ADMINISTRADOR cria e altera) e as permissões de cada perfil por transação: Visualizar, Editar, Incluir, Excluir e Exportar.',
        'The access profiles (only the ADMINISTRATOR creates and changes them) and each profile permissions by transaction: View, Edit, Add, Delete and Export.',
        'Los perfiles de acceso (solo el ADMINISTRADOR los crea y cambia) y los permisos de cada perfil por transacción: Ver, Editar, Incluir, Eliminar y Exportar.'),
    'pode' => [$P('Selecionar um perfil e ver as permissões dele', 'Select a profile and see its permissions', 'Seleccionar un perfil y ver sus permisos', 'aba:Permissões')], 'duvidas' => []];
$telas[] = ['assunto' => 'geral', 'chaves' => ['SEGURANCA_GRUPOS', 'seguranca_grupos', 'arquivo:seguranca_grupos.php'],
    'oque' => $T('Os grupos de usuários da empresa, usados como destino de responsabilidades, regras de avisos, avaliadores, listas e e-mails. Vale quem está ativo no grupo na hora.',
        'The company user groups, used as the destination of responsibilities, notice rules, evaluators, lists and e-mails. Whoever is active in the group at the time counts.',
        'Los grupos de usuarios de la empresa, usados como destino de responsabilidades, reglas de avisos, evaluadores, listas y correos. Vale quien está activo en el grupo en el momento.'),
    'pode' => [$novo('Incluir um grupo', 'Add a group', 'Incluir un grupo')], 'duvidas' => []];
$telas[] = ['assunto' => 'geral', 'chaves' => ['ADMINISTRACAO_SERVICOS', 'arquivo:servicos.php'],
    'oque' => $T('Acompanha os serviços automáticos do portal (IA, e-mails, exportações, sincronismo, avisos): trilhas, problemas, execuções e falhas. Só o ADMINISTRADOR altera.',
        'Monitors the portal automatic services (AI, e-mails, exports, synchronization, notices): tracks, problems, runs and failures. Only the ADMINISTRATOR changes them.',
        'Acompaña los servicios automáticos del portal (IA, correos, exportaciones, sincronización, avisos): pistas, problemas, ejecuciones y fallas. Solo el ADMINISTRADOR los cambia.'),
    'pode' => [$P('Ver as execuções de um serviço', 'See a service runs', 'Ver las ejecuciones de un servicio', '')], 'duvidas' => []];
$telas[] = ['assunto' => 'geral', 'chaves' => ['ADMINISTRACAO_CONSUMO_IA', 'arquivo:administracao_consumo_ia.php'],
    'oque' => $T('O custo das chamadas à IA da empresa por mês, usuário, módulo e chamada, o limite mensal com aviso e bloqueio, os preços e a cotação.',
        'The cost of the company AI calls by month, user, module and call, the monthly limit with warning and blocking, prices and exchange rate.',
        'El costo de las llamadas a la IA de la empresa por mes, usuario, módulo y llamada, el límite mensual con aviso y bloqueo, los precios y la cotización.'),
    'pode' => [$P('Trocar o mês', 'Change the month', 'Cambiar el mes', ''), $P('Baixar o PDF do mês', 'Download the month PDF', 'Descargar el PDF del mes', 'texto:Relatório do mês em PDF')],
    'duvidas' => [$D($T('O que acontece quando o limite é atingido?', 'What happens when the limit is reached?', '¿Qué pasa cuando se alcanza el límite?'),
        $T('Depois da folga, os pedidos de IA ficam bloqueados até o limite subir. Os administradores recebem alerta e e-mail.', 'After the margin, AI requests are blocked until the limit is raised. The administrators receive an alert and e-mail.', 'Tras el margen, los pedidos de IA quedan bloqueados hasta que suba el límite. Los administradores reciben alerta y correo.'))]];
$telas[] = ['assunto' => 'geral', 'chaves' => ['LOGS_SISTEMA', 'arquivo:administracao_logs.php'],
    'oque' => $T('Os logs da empresa: ações (acessos, gravações, exportações, IA) e alterações de dados, com filtro por período, usuário e texto, CSV do período e envio automático.',
        'The company logs: actions (logins, saves, exports, AI) and data changes, with filter by period, user and text, period CSV and automatic sending.',
        'Los registros de la empresa: acciones (accesos, grabaciones, exportaciones, IA) y cambios de datos, con filtro por período, usuario y texto, CSV del período y envío automático.'),
    'pode' => [$P('Pesquisar', 'Search', 'Buscar', 'texto:Pesquisar'), $P('Baixar o CSV do período', 'Download the period CSV', 'Descargar el CSV del período', 'texto:Baixar CSV do período')], 'duvidas' => []];
$telas[] = ['assunto' => 'geral', 'chaves' => ['ADMINISTRACAO_SINCRONISMO', 'arquivo:administracao_sincronismo.php'],
    'oque' => $T('Mantém o portal igual ao sistema anterior até a virada (inclui, altera e exclui). Agendamento diário, Simular, Validar e Aplicar. Só o ADMINISTRADOR.',
        'Keeps the portal equal to the previous system until the switch-over (adds, changes and deletes). Daily schedule, Simulate, Validate and Apply. ADMINISTRATOR only.',
        'Mantiene el portal igual al sistema anterior hasta la migración (incluye, cambia y elimina). Programación diaria, Simular, Validar y Aplicar. Solo el ADMINISTRADOR.'),
    'pode' => [$P('Simular para uma empresa', 'Simulate for a company', 'Simular para una empresa', 'texto:Simular'), $P('Aplicar uma simulação das últimas 24 horas', 'Apply a simulation from the last 24 hours', 'Aplicar una simulación de las últimas 24 horas', 'texto:Aplicar')],
    'duvidas' => [$D($T('Por que algo que criei no portal sumiu?', 'Why did something I created in the portal disappear?', '¿Por qué desapareció algo que creé en el portal?'),
        $T('Enquanto o módulo da empresa estiver em espelho, o sincronismo desfaz no portal o que não existe no sistema anterior (com cópia de segurança). Cadastre no sistema anterior até a virada.', 'While the company module is mirrored, synchronization undoes in the portal what does not exist in the previous system (with a backup copy). Register in the previous system until the switch-over.', 'Mientras el módulo de la empresa esté en espejo, la sincronización deshace en el portal lo que no existe en el sistema anterior (con copia de seguridad). Registre en el sistema anterior hasta la migración.'))]];

return ['telas' => $telas];
