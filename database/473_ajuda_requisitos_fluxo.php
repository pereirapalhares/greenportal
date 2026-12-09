<?php
declare(strict_types=1);

/*
 * Migração 473 (09/12/2026) — Ajuda detalhada de como montar e manter os requisitos legais de cada unidade
 * (pedido do usuário: "uma ajuda detalhada de como o usuário irá operar toda a criação dos requisitos, ou manutenção dos
 * requisitos existentes"). Conteúdo usado por scripts/aplicar-migracao-473-ajuda-requisitos.php:
 *   'guia'   — entra no módulo "legal" do Guia do usuário (Administração › Guia do usuário): uma fase do fluxo, tarefas
 *              "Como fazer", itens de menu, termos, guias passo a passo (Mostre-me) e textos "Sobre esta tela";
 *   'ajudas' — Ajuda das transações (botão ? de cada tela): texto completo do Levantamento por planilha e um trecho
 *              "Como os requisitos são montados" nas telas ligadas ao fluxo.
 * Regras de escrita do guia (docs/help.txt): uma ação por passo, nome do botão em **negrito**, "Você deve ver" quando a tela muda.
 */

$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$P = static fn(array $texto, array $ver = [], string $alvo = '', string $tela = '', string $quem = 'adm', bool $auto = true): array
    => ['texto' => $texto, 'ver' => $ver ?: $L('', '', ''), 'alvo' => $alvo, 'tela' => $tela, 'quem' => $quem, 'auto' => $auto];

$tLev = ['LEGISLACAO_LEVANTAMENTO_PLANILHA', 'manutencaolegal_levantamento_planilha', 'arquivo:manutencaolegal_levantamento_planilha.php'];
$tPerg = ['LEGISLACAO_PERGUNTAS_APLICAB', 'manutencaolegal_perguntas_aplicabilidade', 'arquivo:manutencaolegal_perguntas_aplicabilidade.php'];
$tQuest = ['QUESTIONARIO_APLICABILIDADE_LEGAL', 'modulolegal_questionario_aplicabilidade', 'arquivo:modulolegal_questionario_aplicabilidade.php'];
$tReq = ['REQUISITOS_LEGAIS', 'modulolegal_requisitoslegais', 'arquivo:modulolegal_requisitoslegais.php'];

$fase = [
    'nome' => $L('Definir e manter os requisitos de cada unidade', 'Define and maintain each unit\'s requirements', 'Definir y mantener los requisitos de cada unidad'),
    'passos' => [
        ['tipo' => 'M', 'perfil' => 'adm', 'transacao' => 'LEGISLACAO_PERGUNTAS_APLICAB',
            'titulo' => $L('Aprovar as perguntas-chave', 'Approve the key questions', 'Aprobar las preguntas clave'),
            'texto' => $L('Cada norma (NR 12, NR 13, Decreto 8.468…) tem uma pergunta-chave e, para cada versão da norma no catálogo, a dica de quando escolhê-la. Só as perguntas aprovadas entram no questionário e na planilha. Feito pelo administrador do Green; revise quando entrar uma norma nova.',
                'Each standard (NR 12, NR 13, Decree 8,468…) has a key question and, for each version of the standard in the catalog, a hint on when to choose it. Only approved questions go into the questionnaire and the spreadsheet. Done by the Green administrator; review when a new standard comes in.',
                'Cada norma (NR 12, NR 13, Decreto 8.468…) tiene una pregunta clave y, para cada versión de la norma en el catálogo, la sugerencia de cuándo elegirla. Solo las preguntas aprobadas entran en el cuestionario y en la planilla. Lo hace el administrador de Green; revise cuando entre una norma nueva.'),
            'onde' => $L('Manutenção Legal › Perguntas de aplicabilidade', 'Legal Maintenance › Applicability questions', 'Mantenimiento Legal › Preguntas de aplicabilidad')],
        ['tipo' => 'M', 'perfil' => 'adm', 'transacao' => 'QUESTIONARIO_APLICABILIDADE_LEGAL',
            'titulo' => $L('Uma unidade: responder na tela', 'One unit: answer on screen', 'Una unidad: responder en pantalla'),
            'texto' => $L('Escolha a unidade, responda Sim ou Não às perguntas-chave (a IA pode sugerir as respostas a partir de uma descrição da unidade) e clique em Salvar respostas. Em Leis sugeridas, marque as versões que valem e inclua; recuse as que não valem.',
                'Choose the unit, answer Yes or No to the key questions (the AI can suggest the answers from a description of the unit) and click Save answers. In Suggested laws, check the versions that apply and add them; reject those that do not.',
                'Elija la unidad, responda Sí o No a las preguntas clave (la IA puede sugerir las respuestas a partir de una descripción de la unidad) y haga clic en Guardar respuestas. En Leyes sugeridas, marque las versiones que aplican e inclúyalas; rechace las que no.'),
            'onde' => $L('Módulo Legal › Requisitos › Questionário de aplicabilidade legal', 'Legal Module › Requirements › Legal applicability questionnaire', 'Módulo Legal › Requisitos › Cuestionario de aplicabilidad legal')],
        ['tipo' => 'M', 'perfil' => 'adm', 'transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA',
            'titulo' => $L('Várias unidades: levantamento por planilha', 'Several units: spreadsheet survey', 'Varias unidades: levantamiento por planilla'),
            'texto' => $L('Escolha a empresa, baixe o modelo (uma linha por unidade e pergunta, já com as respostas que existirem), preencha Sim, Não ou Não sei e a observação, e envie. Serve para cliente novo e para revisar unidades que já têm requisitos.',
                'Choose the company, download the template (one row per unit and question, with any existing answers), fill in Yes, No or Don\'t know and the note, and upload it. It works for a new client and to review units that already have requirements.',
                'Elija la empresa, baje el modelo (una fila por unidad y pregunta, con las respuestas que existan), complete Sí, No o No sé y la observación, y envíelo. Sirve para cliente nuevo y para revisar unidades que ya tienen requisitos.'),
            'onde' => $L('Manutenção Legal › Levantamento por planilha', 'Legal Maintenance › Spreadsheet survey', 'Mantenimiento Legal › Levantamiento por planilla')],
        ['tipo' => 'A', 'perfil' => 'sistema', 'transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA',
            'titulo' => $L('O sistema e a IA propõem os ajustes', 'The system and the AI propose the adjustments', 'El sistema y la IA proponen los ajustes'),
            'texto' => $L('Não: propõe inativar os requisitos da norma na unidade. Sim: mantém os que estão em vigor e propõe incluir a versão que falta (a IA escolhe quando há mais de uma, pela observação e pelas dicas). Versão revogada: propõe trocar pela vigente. Não sei: mantém tudo. Nada é gravado nesta etapa.',
                'No: proposes deactivating the unit\'s requirements of that standard. Yes: keeps those in force and proposes adding the missing version (the AI chooses when there is more than one, using the note and the hints). Revoked version: proposes replacing it with the current one. Don\'t know: keeps everything. Nothing is saved at this stage.',
                'No: propone inactivar los requisitos de la norma en la unidad. Sí: mantiene los vigentes y propone incluir la versión que falta (la IA elige cuando hay más de una, por la observación y las sugerencias). Versión revocada: propone cambiarla por la vigente. No sé: mantiene todo. Nada se guarda en esta etapa.'),
            'onde' => $L('Levantamento por planilha › Analisar com IA', 'Spreadsheet survey › Analyze with AI', 'Levantamiento por planilla › Analizar con IA')],
        ['tipo' => 'M', 'perfil' => 'adm', 'transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA',
            'titulo' => $L('Revisar e aplicar as propostas', 'Review and apply the proposals', 'Revisar y aplicar las propuestas'),
            'texto' => $L('Marque as propostas com que concorda e clique em Aplicar marcadas; recuse as outras. Inativar preserva o histórico e as evidências. Se aplicou algo errado, Desfazer marcadas volta a proposta para pendente e desfaz nos requisitos.',
                'Check the proposals you agree with and click Apply checked; reject the others. Deactivating keeps history and evidence. If you applied something by mistake, Undo checked returns the proposal to pending and undoes it in the requirements.',
                'Marque las propuestas con las que está de acuerdo y haga clic en Aplicar marcadas; rechace las demás. Inactivar preserva el historial y las evidencias. Si aplicó algo por error, Deshacer marcadas vuelve la propuesta a pendiente y lo deshace en los requisitos.'),
            'onde' => $L('Levantamento por planilha › Propostas', 'Spreadsheet survey › Proposals', 'Levantamiento por planilla › Propuestas')],
        ['tipo' => 'M', 'perfil' => 'adm', 'transacao' => 'REQUISITOS_LEGAIS',
            'titulo' => $L('Ajustes avulsos', 'One-off adjustments', 'Ajustes puntuales'),
            'texto' => $L('Para incluir uma lei fora das perguntas-chave: Manutenção Legal › Legislação x Empresas (ou Importar planilha). Para retirar um requisito: em Requisitos legais selecione a linha e use Inativar requisito nesta unidade (com justificativa). Para devolver: Requisitos inativados › Reativar.',
                'To add a law outside the key questions: Legal Maintenance › Legislation x Companies (or Import spreadsheet). To remove a requirement: in Legal requirements select the row and use Deactivate requirement for this unit (with a justification). To bring it back: Deactivated requirements › Reactivate.',
                'Para incluir una ley fuera de las preguntas clave: Mantenimiento Legal › Legislación x Empresas (o Importar planilla). Para retirar un requisito: en Requisitos legales seleccione la fila y use Inactivar requisito en esta unidad (con justificación). Para devolverlo: Requisitos inactivados › Reactivar.'),
            'onde' => $L('Legislação x Empresas  ·  Requisitos legais  ·  Requisitos inativados', 'Legislation x Companies  ·  Legal requirements  ·  Deactivated requirements', 'Legislación x Empresas  ·  Requisitos legales  ·  Requisitos inactivados')],
        ['tipo' => 'A', 'perfil' => 'sistema', 'transacao' => 'MODULOLEGAL_REAVALIACAO_LEIS',
            'titulo' => $L('Quando a lei muda', 'When the law changes', 'Cuando la ley cambia'),
            'texto' => $L('Uma alteração ou revogação recebida da base de legislação gera a tarefa Revisar para o responsável do requisito. Se a norma ganhou uma versão nova, rode de novo o levantamento da unidade (Analisar de novo): o sistema propõe a troca da versão revogada.',
                'A change or revocation received from the legislation base creates a Review task for the requirement owner. If the standard got a new version, run the unit\'s survey again (Analyze again): the system proposes replacing the revoked version.',
                'Una alteración o revocación recibida de la base de legislación genera la tarea Revisar para el responsable del requisito. Si la norma tiene una versión nueva, ejecute de nuevo el levantamiento de la unidad (Analizar de nuevo): el sistema propone el cambio de la versión revocada.'),
            'onde' => $L('Módulo Legal › Reavaliação por mudança de lei', 'Legal Module › Reassessment due to law change', 'Módulo Legal › Reevaluación por cambio de ley')],
    ],
];

$tarefas = [
    ['transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA',
        'titulo' => $L('Fazer o levantamento de requisitos por planilha', 'Run the requirements survey by spreadsheet', 'Hacer el levantamiento de requisitos por planilla'),
        'passos' => [
            $L('Confira se as perguntas-chave estão aprovadas em Manutenção Legal › Perguntas de aplicabilidade: só as aprovadas vão para o modelo.', 'Check that the key questions are approved in Legal Maintenance › Applicability questions: only approved ones go into the template.', 'Verifique que las preguntas clave estén aprobadas en Mantenimiento Legal › Preguntas de aplicabilidad: solo las aprobadas van al modelo.'),
            $L('Abra Manutenção Legal › Levantamento por planilha e escolha a Empresa.', 'Open Legal Maintenance › Spreadsheet survey and choose the Company.', 'Abra Mantenimiento Legal › Levantamiento por planilla y elija la Empresa.'),
            $L('Clique em Baixar modelo. O Excel traz uma linha por unidade e pergunta, já com as respostas gravadas no Questionário de aplicabilidade.', 'Click Download template. The Excel has one row per unit and question, with the answers already saved in the Applicability questionnaire.', 'Haga clic en Bajar modelo. El Excel trae una fila por unidad y pregunta, con las respuestas ya guardadas en el Cuestionario de aplicabilidad.'),
            $L('Na coluna Resposta escreva Sim, Não ou Não sei. Linha sem resposta é ignorada.', 'In the Answer column write Sim (Yes), Não (No) or Não sei (Don\'t know). Rows without an answer are ignored.', 'En la columna Respuesta escriba Sim (Sí), Não (No) o Não sei (No sé). Las filas sin respuesta se ignoran.'),
            $L('Use a Observação para dizer o que a unidade tem (ex.: "2 prensas e 1 caldeira"; "refeitório terceirizado"). Ela ajuda a IA a escolher a versão certa da norma.', 'Use the Note to say what the unit has (e.g. "2 presses and 1 boiler"; "outsourced cafeteria"). It helps the AI choose the right version of the standard.', 'Use la Observación para decir lo que la unidad tiene (ej.: "2 prensas y 1 caldera"; "comedor tercerizado"). Ayuda a la IA a elegir la versión correcta de la norma.'),
            $L('Não mude os títulos das colunas nem os códigos da unidade e da pergunta. Pode apagar as linhas das unidades que não quer levantar agora.', 'Do not change the column titles or the unit and question codes. You can delete the rows of units you do not want to survey now.', 'No cambie los títulos de las columnas ni los códigos de la unidad y de la pregunta. Puede borrar las filas de las unidades que no quiere levantar ahora.'),
            $L('Escolha o arquivo e clique em Enviar planilha. Se aparecer a lista de erros, corrija as linhas indicadas e envie de novo: nada foi gravado.', 'Choose the file and click Upload spreadsheet. If the error list appears, fix the rows shown and upload again: nothing was saved.', 'Elija el archivo y haga clic en Enviar planilla. Si aparece la lista de errores, corrija las filas indicadas y envíe de nuevo: nada se guardó.'),
            $L('Clique em Analisar com IA as que aguardam (ou em Analisar numa unidade) e espere o progresso terminar. O custo aparece no botão e no Consumo de IA.', 'Click Analyze waiting ones with AI (or Analyze on one unit) and wait for the progress to finish. The cost shows on the button and in AI Consumption.', 'Haga clic en Analizar con IA las que esperan (o en Analizar en una unidad) y espere a que termine el progreso. El costo aparece en el botón y en Consumo de IA.'),
            $L('Leia o Resumo de cada unidade e, em Propostas, a ação, a lei, a norma e o motivo. O filtro começa em Pendente.', 'Read each unit\'s Summary and, in Proposals, the action, law, standard and reason. The filter starts on Pending.', 'Lea el Resumen de cada unidad y, en Propuestas, la acción, la ley, la norma y el motivo. El filtro empieza en Pendiente.'),
            $L('Marque as propostas com que concorda (Marcar visíveis marca as filtradas) e clique em Aplicar marcadas. A janela mostra quantas inclusões, trocas e inativações serão gravadas; confirme.', 'Check the proposals you agree with (Check visible checks the filtered ones) and click Apply checked. The window shows how many additions, replacements and deactivations will be saved; confirm.', 'Marque las propuestas con las que está de acuerdo (Marcar visibles marca las filtradas) y haga clic en Aplicar marcadas. La ventana muestra cuántas inclusiones, cambios e inactivaciones se guardarán; confirme.'),
            $L('Marque as que não concorda e clique em Recusar marcadas. A recusa fica guardada e a IA a recebe na próxima análise.', 'Check the ones you disagree with and click Reject checked. The rejection is kept and the AI receives it in the next analysis.', 'Marque las que no está de acuerdo y haga clic en Rechazar marcadas. El rechazo queda guardado y la IA lo recibe en el próximo análisis.'),
            $L('Quando não sobra proposta pendente, a unidade fica Concluída e as respostas Sim e Não vão para o Questionário de aplicabilidade da unidade.', 'When no proposal is pending, the unit becomes Done and the Yes and No answers go to the unit\'s Applicability questionnaire.', 'Cuando no queda propuesta pendiente, la unidad queda Concluida y las respuestas Sí y No van al Cuestionario de aplicabilidad de la unidad.'),
        ]],
    ['transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA',
        'titulo' => $L('Revisar os requisitos de uma unidade que mudou', 'Review the requirements of a unit that changed', 'Revisar los requisitos de una unidad que cambió'),
        'passos' => [
            $L('Baixe o modelo de novo: ele já vem com as respostas atuais da unidade.', 'Download the template again: it comes with the unit\'s current answers.', 'Baje el modelo de nuevo: ya trae las respuestas actuales de la unidad.'),
            $L('Mude só o que mudou (ex.: a unidade passou a ter caldeira → NR 13 = Sim; deixou de ter refeitório → RDC 216 = Não) e apague as linhas das outras unidades.', 'Change only what changed (e.g. the unit now has a boiler → NR 13 = Yes; no longer has a cafeteria → RDC 216 = No) and delete the rows of the other units.', 'Cambie solo lo que cambió (ej.: la unidad pasó a tener caldera → NR 13 = Sí; dejó de tener comedor → RDC 216 = No) y borre las filas de las otras unidades.'),
            $L('Envie e analise. O sistema mantém o que continua valendo e propõe só as diferenças: incluir, trocar versão ou inativar.', 'Upload and analyze. The system keeps what still applies and proposes only the differences: add, replace version or deactivate.', 'Envíe y analice. El sistema mantiene lo que sigue valiendo y propone solo las diferencias: incluir, cambiar versión o inactivar.'),
            $L('Aplique as propostas. Requisitos inativados continuam com as avaliações e evidências e podem ser reativados.', 'Apply the proposals. Deactivated requirements keep their assessments and evidence and can be reactivated.', 'Aplique las propuestas. Los requisitos inactivados conservan las evaluaciones y evidencias y pueden reactivarse.'),
        ]],
    ['transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA',
        'titulo' => $L('Desfazer um ajuste aplicado pelo levantamento', 'Undo an adjustment applied by the survey', 'Deshacer un ajuste aplicado por el levantamiento'),
        'passos' => [
            $L('Abra o levantamento e, no filtro das propostas, escolha Aplicada.', 'Open the survey and, in the proposals filter, choose Applied.', 'Abra el levantamiento y, en el filtro de las propuestas, elija Aplicada.'),
            $L('Marque as propostas e clique em Desfazer marcadas; confirme.', 'Check the proposals and click Undo checked; confirm.', 'Marque las propuestas y haga clic en Deshacer marcadas; confirme.'),
            $L('Inativação desfeita: o requisito é reativado. Inclusão desfeita: o requisito é inativado e fica em Requisitos inativados. Troca desfeita: a versão nova é inativada e a antiga reativada. A proposta volta para Pendente.', 'Undone deactivation: the requirement is reactivated. Undone addition: the requirement is deactivated and stays in Deactivated requirements. Undone replacement: the new version is deactivated and the old one reactivated. The proposal goes back to Pending.', 'Inactivación deshecha: el requisito se reactiva. Inclusión deshecha: el requisito se inactiva y queda en Requisitos inactivados. Cambio deshecho: la versión nueva se inactiva y la antigua se reactiva. La propuesta vuelve a Pendiente.'),
        ]],
    ['transacao' => 'REQUISITOS_LEGAIS',
        'titulo' => $L('Retirar ou devolver um requisito de uma unidade', 'Remove or bring back a requirement of a unit', 'Retirar o devolver un requisito de una unidad'),
        'passos' => [
            $L('Abra Módulo Legal › Requisitos legais e clique na linha do requisito (lei e unidade).', 'Open Legal Module › Legal requirements and click the requirement row (law and unit).', 'Abra Módulo Legal › Requisitos legales y haga clic en la fila del requisito (ley y unidad).'),
            $L('No grupo Operações, clique em Inativar requisito nesta unidade, escreva a justificativa (pelo menos 10 caracteres) e confirme.', 'In the Operations group, click Deactivate requirement for this unit, write the justification (at least 10 characters) and confirm.', 'En el grupo Operaciones, haga clic en Inactivar requisito en esta unidad, escriba la justificación (al menos 10 caracteres) y confirme.'),
            $L('O requisito sai do grid, dos painéis e do relatório, mas as avaliações e evidências ficam guardadas.', 'The requirement leaves the grid, dashboards and report, but assessments and evidence are kept.', 'El requisito sale del grid, de los paneles y del informe, pero las evaluaciones y evidencias quedan guardadas.'),
            $L('Para devolver, clique em Requisitos inativados, ache a linha e clique em Reativar.', 'To bring it back, click Deactivated requirements, find the row and click Reactivate.', 'Para devolverlo, haga clic en Requisitos inactivados, busque la fila y haga clic en Reactivar.'),
        ]],
];

$menu = [
    ['transacao' => 'LEGISLACAO_PERGUNTAS_APLICAB', 'caminho' => $L('Manutenção Legal › Perguntas de aplicabilidade', 'Legal Maintenance › Applicability questions', 'Mantenimiento Legal › Preguntas de aplicabilidad'),
        'texto' => $L('Uma pergunta-chave por norma e a dica de quando escolher cada versão. Gerar com IA, revisar e aprovar. Só o administrador do Green.', 'One key question per standard and the hint on when to choose each version. Generate with AI, review and approve. Green administrator only.', 'Una pregunta clave por norma y la sugerencia de cuándo elegir cada versión. Generar con IA, revisar y aprobar. Solo el administrador de Green.')],
    ['transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA', 'caminho' => $L('Manutenção Legal › Levantamento por planilha', 'Legal Maintenance › Spreadsheet survey', 'Mantenimiento Legal › Levantamiento por planilla'),
        'texto' => $L('Respostas das perguntas-chave por unidade, em Excel; o sistema e a IA propõem incluir, trocar versão ou inativar, e você aplica. Só o administrador do Green.', 'Key question answers per unit, in Excel; the system and the AI propose adding, replacing version or deactivating, and you apply. Green administrator only.', 'Respuestas de las preguntas clave por unidad, en Excel; el sistema y la IA proponen incluir, cambiar versión o inactivar, y usted aplica. Solo el administrador de Green.')],
    ['transacao' => 'QUESTIONARIO_APLICABILIDADE_LEGAL', 'caminho' => $L('Módulo Legal › Requisitos › Questionário de aplicabilidade legal', 'Legal Module › Requirements › Legal applicability questionnaire', 'Módulo Legal › Requisitos › Cuestionario de aplicabilidad legal'),
        'texto' => $L('Perguntas-chave e palavras-chave de uma unidade, na tela; as leis sugeridas são incluídas ou recusadas uma a uma.', 'Key questions and keywords of one unit, on screen; the suggested laws are added or rejected one by one.', 'Preguntas clave y palabras clave de una unidad, en pantalla; las leyes sugeridas se incluyen o rechazan una a una.')],
];

$termos = [
    ['termo' => $L('Pergunta-chave', 'Key question', 'Pregunta clave'), 'texto' => $L('Pergunta única por norma ("A unidade possui caldeiras ou vasos de pressão?") que decide se a norma vale para a unidade.', 'A single question per standard ("Does the unit have boilers or pressure vessels?") that decides whether the standard applies to the unit.', 'Pregunta única por norma ("¿La unidad tiene calderas o recipientes a presión?") que decide si la norma aplica a la unidad.')],
    ['termo' => $L('Versão da norma', 'Standard version', 'Versión de la norma'), 'texto' => $L('A mesma norma pode ter várias leis no catálogo (anexos, revisões, partes). A dica de cada versão diz quando escolhê-la; a revogada é trocada pela vigente.', 'The same standard can have several laws in the catalog (annexes, revisions, parts). Each version\'s hint says when to choose it; a revoked one is replaced by the current one.', 'La misma norma puede tener varias leyes en el catálogo (anexos, revisiones, partes). La sugerencia de cada versión dice cuándo elegirla; la revocada se cambia por la vigente.')],
    ['termo' => $L('Requisito inativado', 'Deactivated requirement', 'Requisito inactivado'), 'texto' => $L('Requisito retirado da base ativa da unidade, com justificativa. Avaliações e evidências ficam guardadas e ele pode ser reativado.', 'Requirement removed from the unit\'s active base, with a justification. Assessments and evidence are kept and it can be reactivated.', 'Requisito retirado de la base activa de la unidad, con justificación. Las evaluaciones y evidencias quedan guardadas y puede reactivarse.')],
];

$guias = [
    ['id' => 'ml-levantamento-planilha',
        'titulo' => $L('Levantar os requisitos de uma empresa por planilha', 'Survey a company\'s requirements by spreadsheet', 'Levantar los requisitos de una empresa por planilla'),
        'resumo' => $L('Do modelo em Excel até os requisitos aplicados em cada unidade.', 'From the Excel template to the requirements applied in each unit.', 'Del modelo en Excel hasta los requisitos aplicados en cada unidad.'),
        'antes' => $L('As perguntas-chave precisam estar aprovadas (Manutenção Legal › Perguntas de aplicabilidade). Só o administrador do Green usa esta tela.', 'The key questions must be approved (Legal Maintenance › Applicability questions). Only the Green administrator uses this screen.', 'Las preguntas clave deben estar aprobadas (Mantenimiento Legal › Preguntas de aplicabilidad). Solo el administrador de Green usa esta pantalla.'),
        'depois' => $L('Os requisitos aparecem em Requisitos legais; os inativados ficam em Requisitos inativados; as respostas vão para o Questionário de aplicabilidade.', 'The requirements appear in Legal requirements; deactivated ones go to Deactivated requirements; the answers go to the Applicability questionnaire.', 'Los requisitos aparecen en Requisitos legales; los inactivados quedan en Requisitos inactivados; las respuestas van al Cuestionario de aplicabilidad.'),
        'perfis' => ['adm'], 'telas' => $tLev,
        'passos' => [
            $P($L('No menu à esquerda, abra **Manutenção Legal** e clique em **Levantamento por planilha**.', 'In the left menu, open **Legal Maintenance** and click **Spreadsheet survey**.', 'En el menú de la izquierda, abra **Mantenimiento Legal** y haga clic en **Levantamiento por planilla**.'),
                $L('A tela Levantamento por planilha abre.', 'The Spreadsheet survey screen opens.', 'Se abre la pantalla Levantamiento por planilla.'), 'menu:LEGISLACAO_LEVANTAMENTO_PLANILHA', 'LEGISLACAO_LEVANTAMENTO_PLANILHA'),
            $P($L('Em **Empresa**, escolha a empresa.', 'In **Company**, choose the company.', 'En **Empresa**, elija la empresa.'),
                $L('Aparecem Baixar modelo, Enviar planilha e os levantamentos anteriores.', 'Download template, Upload spreadsheet and the previous surveys appear.', 'Aparecen Bajar modelo, Enviar planilla y los levantamientos anteriores.'), 'css:select[name=empresa]', '', 'adm', false),
            $P($L('Clique em **Baixar modelo** e, no Excel, preencha a Resposta (Sim, Não ou Não sei) e a Observação de cada unidade.', 'Click **Download template** and, in Excel, fill in each unit\'s Answer (Sim, Não or Não sei) and Note.', 'Haga clic en **Bajar modelo** y, en el Excel, complete la Respuesta (Sim, Não o Não sei) y la Observación de cada unidad.'),
                [], 'texto:Baixar modelo', '', 'adm', false),
            $P($L('Escolha o arquivo preenchido e clique em **Enviar planilha**.', 'Choose the filled file and click **Upload spreadsheet**.', 'Elija el archivo completado y haga clic en **Enviar planilla**.'),
                $L('Aparece "Planilha aceita" e a lista de unidades, ou a lista de erros (nada é gravado enquanto houver erro).', '"Spreadsheet accepted" and the list of units appear, or the error list (nothing is saved while there are errors).', 'Aparece "Planilla aceptada" y la lista de unidades, o la lista de errores (nada se guarda mientras haya errores).'), 'texto:Enviar planilha', '', 'adm', false),
            $P($L('Clique em **Analisar com IA as que aguardam**.', 'Click **Analyze waiting ones with AI**.', 'Haga clic en **Analizar con IA las que esperan**.'),
                $L('O progresso mostra a unidade em análise; no fim, cada unidade fica Em revisão, com o resumo.', 'The progress shows the unit being analyzed; at the end, each unit is In review, with the summary.', 'El progreso muestra la unidad en análisis; al final, cada unidad queda En revisión, con el resumen.'), 'css:[data-lp-analisar-todas]', '', 'adm', false),
            $P($L('Leia as **Propostas** e marque as que concorda.', 'Read the **Proposals** and check the ones you agree with.', 'Lea las **Propuestas** y marque las que está de acuerdo.'),
                [], 'css:.lp-props', '', 'adm', false),
            $P($L('Clique em **Aplicar marcadas** e confirme.', 'Click **Apply checked** and confirm.', 'Haga clic en **Aplicar marcadas** y confirme.'),
                $L('As propostas ficam Aplicadas e os requisitos da unidade mudam. Recusar marcadas e Desfazer marcadas ficam ao lado.', 'The proposals become Applied and the unit\'s requirements change. Reject checked and Undo checked are next to it.', 'Las propuestas quedan Aplicadas y los requisitos de la unidad cambian. Rechazar marcadas y Deshacer marcadas están al lado.'), 'texto:Aplicar marcadas', '', 'adm', false),
        ]],
    ['id' => 'ml-perguntas-chave-unidade',
        'titulo' => $L('Responder as perguntas-chave de uma unidade', 'Answer a unit\'s key questions', 'Responder las preguntas clave de una unidad'),
        'resumo' => $L('Dizer na tela quais normas valem para a unidade e incluir as leis sugeridas.', 'Say on screen which standards apply to the unit and add the suggested laws.', 'Indicar en pantalla qué normas aplican a la unidad e incluir las leyes sugeridas.'),
        'antes' => $L('As perguntas-chave precisam estar aprovadas. Para muitas unidades, prefira Manutenção Legal › Levantamento por planilha.', 'The key questions must be approved. For many units, prefer Legal Maintenance › Spreadsheet survey.', 'Las preguntas clave deben estar aprobadas. Para muchas unidades, prefiera Mantenimiento Legal › Levantamiento por planilla.'),
        'depois' => $L('As leis incluídas viram requisitos da unidade em Requisitos legais.', 'The added laws become the unit\'s requirements in Legal requirements.', 'Las leyes incluidas se vuelven requisitos de la unidad en Requisitos legales.'),
        'perfis' => ['adm'], 'telas' => $tQuest,
        'passos' => [
            $P($L('Abra **Requisitos** e clique em **Questionário de aplicabilidade legal**.', 'Open **Requirements** and click **Legal applicability questionnaire**.', 'Abra **Requisitos** y haga clic en **Cuestionario de aplicabilidad legal**.'),
                $L('A tela do questionário abre.', 'The questionnaire screen opens.', 'Se abre la pantalla del cuestionario.'), 'menu:QUESTIONARIO_APLICABILIDADE_LEGAL', 'QUESTIONARIO_APLICABILIDADE_LEGAL'),
            $P($L('Escolha a **Unidade**.', 'Choose the **Unit**.', 'Elija la **Unidad**.'), [], 'texto:Unidade', '', 'adm', false),
            $P($L('Em **Perguntas-chave (uma por norma)**, responda Sim ou Não. Se quiser, use **Sugerir respostas com IA** e confira.', 'In **Key questions (one per standard)**, answer Yes or No. If you want, use **Suggest answers with AI** and check them.', 'En **Preguntas clave (una por norma)**, responda Sí o No. Si quiere, use **Sugerir respuestas con IA** y verifíquelas.'),
                [], 'texto:Perguntas-chave', '', 'adm', false),
            $P($L('Clique em **Salvar respostas**.', 'Click **Save answers**.', 'Haga clic en **Guardar respuestas**.'),
                $L('Aparece "Respostas gravadas."', '"Answers saved." appears.', 'Aparece "Respuestas guardadas."'), 'texto:Salvar respostas', '', 'adm', false),
            $P($L('Abra **Leis sugeridas**: as versões das normas com Sim vêm primeiro, com "Quando escolher".', 'Open **Suggested laws**: versions of the standards answered Yes come first, with "When to choose".', 'Abra **Leyes sugeridas**: las versiones de las normas con Sí vienen primero, con "Cuándo elegir".'),
                [], 'texto:Leis sugeridas', '', 'adm', false),
            $P($L('Marque as que valem e clique em **Incluir marcadas nos requisitos da unidade** (ou **Recusar marcadas**).', 'Check those that apply and click **Add checked to the unit\'s requirements** (or **Reject checked**).', 'Marque las que aplican y haga clic en **Incluir marcadas en los requisitos de la unidad** (o **Rechazar marcadas**).'),
                $L('As leis incluídas saem da lista e passam a aparecer em Requisitos legais.', 'The added laws leave the list and appear in Legal requirements.', 'Las leyes incluidas salen de la lista y aparecen en Requisitos legales.'), 'texto:Incluir marcadas', '', 'adm', false),
        ]],
    ['id' => 'ml-perguntas-aprovar',
        'titulo' => $L('Gerar e aprovar as perguntas-chave', 'Generate and approve the key questions', 'Generar y aprobar las preguntas clave'),
        'resumo' => $L('Montar a pergunta-chave de uma norma e as dicas de cada versão.', 'Build a standard\'s key question and the hints for each version.', 'Armar la pregunta clave de una norma y las sugerencias de cada versión.'),
        'antes' => $L('Só o administrador do Green. Normas novas entram com Nova pergunta; as leis da norma entram pelo código.', 'Green administrator only. New standards come in with New question; the standard\'s laws are added by code.', 'Solo el administrador de Green. Las normas nuevas entran con Nueva pregunta; las leyes de la norma se incluyen por el código.'),
        'depois' => $L('A pergunta aprovada passa a aparecer no questionário e no modelo da planilha de todas as empresas.', 'The approved question appears in the questionnaire and in the spreadsheet template of every company.', 'La pregunta aprobada aparece en el cuestionario y en el modelo de planilla de todas las empresas.'),
        'perfis' => ['adm'], 'telas' => $tPerg,
        'passos' => [
            $P($L('No menu à esquerda, abra **Manutenção Legal** e clique em **Perguntas de aplicabilidade**.', 'In the left menu, open **Legal Maintenance** and click **Applicability questions**.', 'En el menú de la izquierda, abra **Mantenimiento Legal** y haga clic en **Preguntas de aplicabilidad**.'),
                [], 'menu:LEGISLACAO_PERGUNTAS_APLICAB', 'LEGISLACAO_PERGUNTAS_APLICAB'),
            $P($L('Clique na norma na lista.', 'Click the standard in the list.', 'Haga clic en la norma en la lista.'), $L('Abrem a pergunta, a ajuda e as leis da norma com a dica de cada uma.', 'The question, the help and the standard\'s laws with each hint open.', 'Se abren la pregunta, la ayuda y las leyes de la norma con la sugerencia de cada una.'), 'linha', '', 'adm', false),
            $P($L('Se a pergunta estiver sem texto, clique em **Gerar com IA**.', 'If the question has no text, click **Generate with AI**.', 'Si la pregunta no tiene texto, haga clic en **Generar con IA**.'), $L('A IA escreve a pergunta, a ajuda e as dicas; fica como rascunho.', 'The AI writes the question, the help and the hints; it stays as a draft.', 'La IA escribe la pregunta, la ayuda y las sugerencias; queda como borrador.'), 'texto:Gerar com IA', '', 'adm', false),
            $P($L('Revise o texto e as dicas de **Quando escolher esta variante** e corrija o que precisar.', 'Review the text and the **When to choose this variant** hints and fix what is needed.', 'Revise el texto y las sugerencias de **Cuándo elegir esta variante** y corrija lo necesario.'), [], 'texto:Quando escolher esta variante', '', 'adm', false),
            $P($L('Clique em **Salvar e aprovar**.', 'Click **Save and approve**.', 'Haga clic en **Guardar y aprobar**.'), $L('Aparece "Pergunta aprovada."', '"Question approved." appears.', 'Aparece "Pregunta aprobada."'), 'texto:Salvar e aprovar', '', 'adm', false),
        ]],
    ['id' => 'ml-inativar-requisito',
        'titulo' => $L('Retirar um requisito de uma unidade (inativar)', 'Remove a requirement from a unit (deactivate)', 'Retirar un requisito de una unidad (inactivar)'),
        'resumo' => $L('Tirar a lei da base ativa da unidade sem perder avaliações e evidências.', 'Take the law out of the unit\'s active base without losing assessments and evidence.', 'Sacar la ley de la base activa de la unidad sin perder evaluaciones y evidencias.'),
        'antes' => $L('Perfil ADMINISTRADOR, ADM DA EMPRESA ou quem pode excluir em Requisitos legais.', 'ADMINISTRADOR or ADM DA EMPRESA profile, or whoever can delete in Legal requirements.', 'Perfil ADMINISTRADOR, ADM DA EMPRESA o quien puede eliminar en Requisitos legales.'),
        'depois' => $L('O requisito fica em Requisitos inativados, de onde pode ser reativado.', 'The requirement stays in Deactivated requirements, where it can be reactivated.', 'El requisito queda en Requisitos inactivados, desde donde puede reactivarse.'),
        'perfis' => ['adm'], 'telas' => $tReq,
        'passos' => [
            $P($L('No menu à esquerda, abra **Requisitos** e clique em **Requisitos legais**.', 'In the left menu, open **Requirements** and click **Legal requirements**.', 'En el menú de la izquierda, abra **Requisitos** y haga clic en **Requisitos legales**.'), [], 'menu:REQUISITOS_LEGAIS', 'REQUISITOS_LEGAIS'),
            $P($L('Clique na linha do requisito (lei e unidade).', 'Click the requirement row (law and unit).', 'Haga clic en la fila del requisito (ley y unidad).'), [], 'linha', '', 'adm', false),
            $P($L('No grupo **Operações**, clique em **Inativar requisito nesta unidade**.', 'In the **Operations** group, click **Deactivate requirement for this unit**.', 'En el grupo **Operaciones**, haga clic en **Inactivar requisito en esta unidad**.'),
                $L('Abre a janela pedindo a justificativa.', 'A window asking for the justification opens.', 'Se abre la ventana que pide la justificación.'), 'css:[data-inativar-requisito]', '', 'adm', false),
            $P($L('Escreva a justificativa (pelo menos 10 caracteres) e confirme.', 'Write the justification (at least 10 characters) and confirm.', 'Escriba la justificación (al menos 10 caracteres) y confirme.'),
                $L('O requisito sai do grid. Para devolver, use **Requisitos inativados** › Reativar.', 'The requirement leaves the grid. To bring it back, use **Deactivated requirements** › Reactivate.', 'El requisito sale del grid. Para devolverlo, use **Requisitos inactivados** › Reactivar.'), '', '', 'adm', false),
        ]],
];

$telas = [
    ['chaves' => $tLev,
        'oque' => $L('Levantamento dos requisitos legais de uma empresa a partir das perguntas-chave respondidas por unidade, em Excel. O sistema e a IA propõem incluir, trocar versão, inativar ou manter; nada muda nos requisitos até você aplicar.', 'Survey of a company\'s legal requirements from the key questions answered per unit, in Excel. The system and the AI propose adding, replacing version, deactivating or keeping; nothing changes in the requirements until you apply.', 'Levantamiento de los requisitos legales de una empresa a partir de las preguntas clave respondidas por unidad, en Excel. El sistema y la IA proponen incluir, cambiar versión, inactivar o mantener; nada cambia en los requisitos hasta que usted aplique.'),
        'pode' => [
            ['texto' => $L('Baixar o modelo da empresa', 'Download the company template', 'Bajar el modelo de la empresa'), 'alvo' => 'texto:Baixar modelo'],
            ['texto' => $L('Enviar a planilha preenchida', 'Upload the filled spreadsheet', 'Enviar la planilla completada'), 'alvo' => 'texto:Enviar planilha'],
            ['texto' => $L('Analisar as unidades com IA', 'Analyze the units with AI', 'Analizar las unidades con IA'), 'alvo' => 'css:[data-lp-analisar-todas]'],
            ['texto' => $L('Aplicar, recusar ou desfazer propostas', 'Apply, reject or undo proposals', 'Aplicar, rechazar o deshacer propuestas'), 'alvo' => 'texto:Aplicar marcadas'],
        ],
        'antes' => $L('Perguntas-chave aprovadas em Manutenção Legal › Perguntas de aplicabilidade. Só o administrador do Green acessa.', 'Key questions approved in Legal Maintenance › Applicability questions. Only the Green administrator has access.', 'Preguntas clave aprobadas en Mantenimiento Legal › Preguntas de aplicabilidad. Solo el administrador de Green accede.'),
        'depois' => $L('Requisitos incluídos aparecem em Requisitos legais; inativados vão para Requisitos inativados; as respostas vão para o Questionário de aplicabilidade.', 'Added requirements appear in Legal requirements; deactivated ones go to Deactivated requirements; answers go to the Applicability questionnaire.', 'Los requisitos incluidos aparecen en Requisitos legales; los inactivados van a Requisitos inactivados; las respuestas van al Cuestionario de aplicabilidad.'),
        'duvidas' => [
            ['p' => $L('A IA pode inativar um requisito sozinha?', 'Can the AI deactivate a requirement on its own?', '¿La IA puede inactivar un requisito sola?'), 'r' => $L('Não. Inativar só é proposto quando a resposta é Não (ou a versão foi revogada e há outra em vigor), e só acontece quando você aplica. A IA apenas escolhe a versão da norma quando há mais de uma.', 'No. Deactivation is proposed only when the answer is No (or the version was revoked and another is in force), and it only happens when you apply. The AI only chooses the standard version when there is more than one.', 'No. Inactivar solo se propone cuando la respuesta es No (o la versión fue revocada y hay otra vigente), y solo ocurre cuando usted aplica. La IA solo elige la versión de la norma cuando hay más de una.')],
            ['p' => $L('O que faço com "Não sei"?', 'What do I do with "Don\'t know"?', '¿Qué hago con "No sé"?'), 'r' => $L('Nada muda na norma. Confirme com a unidade, mude a resposta no modelo e envie de novo. Com observação, a IA pode sugerir a inclusão, marcada como "confirmar".', 'Nothing changes for the standard. Check with the unit, change the answer in the template and upload again. With a note, the AI may suggest adding it, marked "confirm".', 'Nada cambia en la norma. Confirme con la unidad, cambie la respuesta en el modelo y envíe de nuevo. Con observación, la IA puede sugerir la inclusión, marcada "confirmar".')],
            ['p' => $L('Apareceram todas as versões de uma norma. Por quê?', 'All versions of a standard appeared. Why?', 'Aparecieron todas las versiones de una norma. ¿Por qué?'), 'r' => $L('A IA não escolheu a versão. Marque só a(s) que se aplicam à unidade (veja a dica em Perguntas de aplicabilidade) e recuse as outras, ou escreva uma observação mais clara e clique em Analisar de novo.', 'The AI did not choose the version. Check only those that apply to the unit (see the hint in Applicability questions) and reject the others, or write a clearer note and click Analyze again.', 'La IA no eligió la versión. Marque solo la(s) que aplican a la unidad (vea la sugerencia en Preguntas de aplicabilidad) y rechace las demás, o escriba una observación más clara y haga clic en Analizar de nuevo.')],
            ['p' => $L('Analisar de novo apaga o que já apliquei?', 'Does Analyze again erase what I already applied?', '¿Analizar de nuevo borra lo que ya apliqué?'), 'r' => $L('Não. Só as propostas pendentes são refeitas; as aplicadas e as recusadas ficam.', 'No. Only pending proposals are redone; applied and rejected ones stay.', 'No. Solo se rehacen las propuestas pendientes; las aplicadas y rechazadas quedan.')],
        ]],
    ['chaves' => $tPerg,
        'oque' => $L('Catálogo das perguntas-chave: uma por norma, com a ajuda do que conta como "Sim" e, para cada versão da norma, a dica de quando escolhê-la. Vale para todas as empresas.', 'Key question catalog: one per standard, with help on what counts as "Yes" and, for each version of the standard, the hint on when to choose it. Applies to every company.', 'Catálogo de preguntas clave: una por norma, con la ayuda de lo que cuenta como "Sí" y, para cada versión de la norma, la sugerencia de cuándo elegirla. Vale para todas las empresas.'),
        'pode' => [
            ['texto' => $L('Gerar a pergunta e as dicas com IA', 'Generate the question and hints with AI', 'Generar la pregunta y las sugerencias con IA'), 'alvo' => 'texto:Gerar com IA'],
            ['texto' => $L('Aprovar a pergunta', 'Approve the question', 'Aprobar la pregunta'), 'alvo' => 'texto:Salvar e aprovar'],
            ['texto' => $L('Criar a pergunta de uma norma nova', 'Create the question of a new standard', 'Crear la pregunta de una norma nueva'), 'alvo' => 'texto:Nova pergunta'],
        ],
        'antes' => $L('Só o administrador do Green.', 'Green administrator only.', 'Solo el administrador de Green.'),
        'depois' => $L('Só as aprovadas aparecem no Questionário de aplicabilidade e no Levantamento por planilha. Editar uma aprovada volta para rascunho.', 'Only approved ones appear in the Applicability questionnaire and in the Spreadsheet survey. Editing an approved one returns it to draft.', 'Solo las aprobadas aparecen en el Cuestionario de aplicabilidad y en el Levantamiento por planilla. Editar una aprobada la vuelve a borrador.'),
        'duvidas' => [
            ['p' => $L('Por que a dica é importante?', 'Why does the hint matter?', '¿Por qué importa la sugerencia?'), 'r' => $L('É por ela que a IA e o administrador escolhem a versão certa da norma para a unidade (ex.: anexo de prensas da NR 12). Dica vaga leva a escolha errada.', 'It is how the AI and the administrator choose the right version of the standard for the unit (e.g. the NR 12 presses annex). A vague hint leads to a wrong choice.', 'Con ella la IA y el administrador eligen la versión correcta de la norma para la unidad (ej.: anexo de prensas de la NR 12). Una sugerencia vaga lleva a una elección equivocada.')],
        ]],
];

$fluxo = [
    'pt' => '<h6>Como os requisitos legais de uma unidade são montados e mantidos</h6><ol>'
        . '<li><strong>Perguntas-chave</strong> (Manutenção Legal › Perguntas de aplicabilidade, administrador do Green): uma pergunta por norma, com a dica de quando escolher cada versão. Só as aprovadas valem.</li>'
        . '<li><strong>Respostas da unidade</strong>: uma unidade, na tela (Requisitos › Questionário de aplicabilidade legal); várias unidades, em Excel (Manutenção Legal › Levantamento por planilha).</li>'
        . '<li><strong>Propostas</strong>: Não → inativar os requisitos da norma; Sim → manter os vigentes e incluir a versão que falta; versão revogada → trocar; Não sei → manter. A IA só escolhe a versão quando há mais de uma.</li>'
        . '<li><strong>Aplicar</strong>: nada muda até você aplicar. Inativar guarda avaliações e evidências (Requisitos inativados › Reativar); o levantamento também tem Desfazer.</li>'
        . '<li><strong>Ajustes avulsos</strong>: incluir uma lei em Legislação x Empresas (ou Importar planilha); retirar em Requisitos legais › Inativar requisito nesta unidade.</li>'
        . '<li><strong>Lei mudou</strong>: a Reavaliação por mudança de lei cria a tarefa Revisar; para trocar a versão, rode de novo o levantamento da unidade.</li></ol>'
        . '<p>Passo a passo completo: botão <strong>?</strong> › Guia do usuário › Módulo Legal › "Definir e manter os requisitos de cada unidade".</p>',
    'en' => '<h6>How a unit\'s legal requirements are built and maintained</h6><ol>'
        . '<li><strong>Key questions</strong> (Legal Maintenance › Applicability questions, Green administrator): one question per standard, with the hint on when to choose each version. Only approved ones count.</li>'
        . '<li><strong>Unit answers</strong>: one unit, on screen (Requirements › Legal applicability questionnaire); several units, in Excel (Legal Maintenance › Spreadsheet survey).</li>'
        . '<li><strong>Proposals</strong>: No → deactivate the standard\'s requirements; Yes → keep those in force and add the missing version; revoked version → replace; Don\'t know → keep. The AI only chooses the version when there is more than one.</li>'
        . '<li><strong>Apply</strong>: nothing changes until you apply. Deactivating keeps assessments and evidence (Deactivated requirements › Reactivate); the survey also has Undo.</li>'
        . '<li><strong>One-off adjustments</strong>: add a law in Legislation x Companies (or Import spreadsheet); remove it in Legal requirements › Deactivate requirement for this unit.</li>'
        . '<li><strong>Law changed</strong>: Reassessment due to law change creates the Review task; to replace the version, run the unit\'s survey again.</li></ol>'
        . '<p>Full step by step: <strong>?</strong> button › User guide › Legal Module › "Define and maintain each unit\'s requirements".</p>',
    'es' => '<h6>Cómo se arman y mantienen los requisitos legales de una unidad</h6><ol>'
        . '<li><strong>Preguntas clave</strong> (Mantenimiento Legal › Preguntas de aplicabilidad, administrador de Green): una pregunta por norma, con la sugerencia de cuándo elegir cada versión. Solo valen las aprobadas.</li>'
        . '<li><strong>Respuestas de la unidad</strong>: una unidad, en pantalla (Requisitos › Cuestionario de aplicabilidad legal); varias unidades, en Excel (Mantenimiento Legal › Levantamiento por planilla).</li>'
        . '<li><strong>Propuestas</strong>: No → inactivar los requisitos de la norma; Sí → mantener los vigentes e incluir la versión que falta; versión revocada → cambiar; No sé → mantener. La IA solo elige la versión cuando hay más de una.</li>'
        . '<li><strong>Aplicar</strong>: nada cambia hasta que usted aplique. Inactivar guarda evaluaciones y evidencias (Requisitos inactivados › Reactivar); el levantamiento también tiene Deshacer.</li>'
        . '<li><strong>Ajustes puntuales</strong>: incluir una ley en Legislación x Empresas (o Importar planilla); retirarla en Requisitos legales › Inactivar requisito en esta unidad.</li>'
        . '<li><strong>La ley cambió</strong>: la Reevaluación por cambio de ley crea la tarea Revisar; para cambiar la versión, ejecute de nuevo el levantamiento de la unidad.</li></ol>'
        . '<p>Paso a paso completo: botón <strong>?</strong> › Guía del usuario › Módulo Legal › "Definir y mantener los requisitos de cada unidad".</p>',
];

$levantamento = [
    'pt' => '<p>Levantamento dos requisitos legais de uma empresa a partir das <strong>perguntas-chave respondidas por unidade</strong>, em Excel. Serve para cliente novo e para revisar unidades que já têm requisitos. Só o administrador do Green usa.</p>'
        . '<h6>1. Baixar e preencher o modelo</h6><ul><li>Escolha a <strong>Empresa</strong> e clique em <strong>Baixar modelo</strong>: uma linha por unidade e pergunta-chave aprovada, já com as respostas do Questionário de aplicabilidade.</li>'
        . '<li>Na <em>Resposta</em> escreva <strong>Sim</strong>, <strong>Não</strong> ou <strong>Não sei</strong> (linha em branco é ignorada). Na <em>Observação</em> diga o que a unidade tem ("2 prensas e 1 caldeira"): ela ajuda a escolher a versão certa da norma.</li>'
        . '<li>Não mude as colunas nem os códigos. Pode apagar as linhas das unidades que não quer levantar agora.</li></ul>'
        . '<h6>2. Enviar</h6><ul><li><strong>Enviar planilha</strong> confere linha a linha (unidade da empresa, pergunta aprovada, resposta válida, sem repetição). Com qualquer erro, aparece a lista e <strong>nada é gravado</strong>; corrija e envie de novo. Esta etapa não usa IA.</li></ul>'
        . '<h6>3. Analisar</h6><ul><li><strong>Analisar com IA as que aguardam</strong> (ou <strong>Analisar</strong> numa unidade) monta as propostas, uma unidade por vez, com o limite de IA da empresa:</li>'
        . '<li><strong>Não</strong> → inativar os requisitos daquela norma na unidade;</li>'
        . '<li><strong>Sim</strong> → manter os requisitos em vigor; se falta a versão vigente, incluir (com uma só versão no catálogo, direto; com várias, a IA escolhe pela observação e pelas dicas; se a IA não escolher, todas aparecem para você marcar a certa);</li>'
        . '<li>versão <strong>revogada</strong> → <em>Trocar versão</em> quando entra a vigente, ou <em>Inativar</em> quando a vigente já existe;</li>'
        . '<li><strong>Não sei</strong> → manter tudo (com observação, a IA pode sugerir incluir, marcado como "confirmar").</li>'
        . '<li>Os prompts ficam em Configurações › Prompts de IA (<em>Levantamento por planilha</em>). <strong>Analisar de novo</strong> refaz só as propostas pendentes.</li></ul>'
        . '<h6>4. Revisar e aplicar</h6><ul><li>Cada proposta mostra a ação (<em>Incluir</em>, <em>Trocar versão</em>, <em>Inativar</em>, <em>Manter</em>), a lei, a norma e o motivo. O filtro começa em <em>Pendente</em>.</li>'
        . '<li>Marque e clique em <strong>Aplicar marcadas</strong>: a janela mostra quantas inclusões, trocas e inativações serão gravadas. Inativar usa os Requisitos inativados (histórico e evidências guardados); uma lei que estava inativada é reativada.</li>'
        . '<li><strong>Recusar marcadas</strong> guarda a recusa (a IA a recebe na próxima análise). <strong>Desfazer marcadas</strong> (filtro <em>Aplicada</em>) volta a proposta para pendente: inativação → reativa; inclusão → inativa; troca → inativa a nova e reativa a antiga.</li>'
        . '<li>Sem proposta pendente, a unidade fica <em>Concluída</em> e as respostas Sim/Não vão para o Questionário de aplicabilidade.</li></ul>',
    'en' => '<p>Survey of a company\'s legal requirements from the <strong>key questions answered per unit</strong>, in Excel. Works for a new client and to review units that already have requirements. Only the Green administrator uses it.</p>'
        . '<h6>1. Download and fill in the template</h6><ul><li>Choose the <strong>Company</strong> and click <strong>Download template</strong>: one row per unit and approved key question, with the answers from the Applicability questionnaire.</li>'
        . '<li>In <em>Answer</em> write <strong>Sim</strong> (Yes), <strong>Não</strong> (No) or <strong>Não sei</strong> (Don\'t know) (blank rows are ignored). In <em>Note</em> say what the unit has ("2 presses and 1 boiler"): it helps choose the right version of the standard.</li>'
        . '<li>Do not change the columns or the codes. You can delete the rows of units you do not want to survey now.</li></ul>'
        . '<h6>2. Upload</h6><ul><li><strong>Upload spreadsheet</strong> checks each row (company unit, approved question, valid answer, no duplicates). With any error, the list appears and <strong>nothing is saved</strong>; fix and upload again. This step does not use AI.</li></ul>'
        . '<h6>3. Analyze</h6><ul><li><strong>Analyze waiting ones with AI</strong> (or <strong>Analyze</strong> on one unit) builds the proposals, one unit at a time, within the company\'s AI limit:</li>'
        . '<li><strong>No</strong> → deactivate the unit\'s requirements of that standard;</li>'
        . '<li><strong>Yes</strong> → keep the requirements in force; if the current version is missing, add it (one version in the catalog: directly; several: the AI chooses by the note and the hints; if the AI does not choose, all appear for you to check the right one);</li>'
        . '<li><strong>revoked</strong> version → <em>Replace version</em> when the current one comes in, or <em>Deactivate</em> when the current one already exists;</li>'
        . '<li><strong>Don\'t know</strong> → keep everything (with a note, the AI may suggest adding, marked "confirm").</li>'
        . '<li>The prompts are in Settings › AI prompts (<em>Spreadsheet survey</em>). <strong>Analyze again</strong> redoes only pending proposals.</li></ul>'
        . '<h6>4. Review and apply</h6><ul><li>Each proposal shows the action (<em>Add</em>, <em>Replace version</em>, <em>Deactivate</em>, <em>Keep</em>), the law, the standard and the reason. The filter starts on <em>Pending</em>.</li>'
        . '<li>Check and click <strong>Apply checked</strong>: the window shows how many additions, replacements and deactivations will be saved. Deactivating uses Deactivated requirements (history and evidence kept); a law that was deactivated is reactivated.</li>'
        . '<li><strong>Reject checked</strong> keeps the rejection (the AI receives it in the next analysis). <strong>Undo checked</strong> (filter <em>Applied</em>) returns the proposal to pending: deactivation → reactivates; addition → deactivates; replacement → deactivates the new one and reactivates the old one.</li>'
        . '<li>With no pending proposal, the unit becomes <em>Done</em> and the Yes/No answers go to the Applicability questionnaire.</li></ul>',
    'es' => '<p>Levantamiento de los requisitos legales de una empresa a partir de las <strong>preguntas clave respondidas por unidad</strong>, en Excel. Sirve para cliente nuevo y para revisar unidades que ya tienen requisitos. Solo el administrador de Green lo usa.</p>'
        . '<h6>1. Bajar y completar el modelo</h6><ul><li>Elija la <strong>Empresa</strong> y haga clic en <strong>Bajar modelo</strong>: una fila por unidad y pregunta clave aprobada, con las respuestas del Cuestionario de aplicabilidad.</li>'
        . '<li>En <em>Respuesta</em> escriba <strong>Sim</strong> (Sí), <strong>Não</strong> (No) o <strong>Não sei</strong> (No sé) (las filas en blanco se ignoran). En <em>Observación</em> diga lo que la unidad tiene ("2 prensas y 1 caldera"): ayuda a elegir la versión correcta de la norma.</li>'
        . '<li>No cambie las columnas ni los códigos. Puede borrar las filas de las unidades que no quiere levantar ahora.</li></ul>'
        . '<h6>2. Enviar</h6><ul><li><strong>Enviar planilla</strong> verifica fila por fila (unidad de la empresa, pregunta aprobada, respuesta válida, sin repetición). Con cualquier error aparece la lista y <strong>nada se guarda</strong>; corrija y envíe de nuevo. Esta etapa no usa IA.</li></ul>'
        . '<h6>3. Analizar</h6><ul><li><strong>Analizar con IA las que esperan</strong> (o <strong>Analizar</strong> en una unidad) arma las propuestas, una unidad por vez, con el límite de IA de la empresa:</li>'
        . '<li><strong>No</strong> → inactivar los requisitos de esa norma en la unidad;</li>'
        . '<li><strong>Sí</strong> → mantener los requisitos vigentes; si falta la versión vigente, incluirla (una sola versión en el catálogo: directo; varias: la IA elige por la observación y las sugerencias; si la IA no elige, aparecen todas para que usted marque la correcta);</li>'
        . '<li>versión <strong>revocada</strong> → <em>Cambiar versión</em> cuando entra la vigente, o <em>Inactivar</em> cuando la vigente ya existe;</li>'
        . '<li><strong>No sé</strong> → mantener todo (con observación, la IA puede sugerir incluir, marcado "confirmar").</li>'
        . '<li>Los prompts están en Configuraciones › Prompts de IA (<em>Levantamiento por planilla</em>). <strong>Analizar de nuevo</strong> rehace solo las propuestas pendientes.</li></ul>'
        . '<h6>4. Revisar y aplicar</h6><ul><li>Cada propuesta muestra la acción (<em>Incluir</em>, <em>Cambiar versión</em>, <em>Inactivar</em>, <em>Mantener</em>), la ley, la norma y el motivo. El filtro empieza en <em>Pendiente</em>.</li>'
        . '<li>Marque y haga clic en <strong>Aplicar marcadas</strong>: la ventana muestra cuántas inclusiones, cambios e inactivaciones se guardarán. Inactivar usa los Requisitos inactivados (historial y evidencias guardados); una ley que estaba inactivada se reactiva.</li>'
        . '<li><strong>Rechazar marcadas</strong> guarda el rechazo (la IA lo recibe en el próximo análisis). <strong>Deshacer marcadas</strong> (filtro <em>Aplicada</em>) vuelve la propuesta a pendiente: inactivación → reactiva; inclusión → inactiva; cambio → inactiva la nueva y reactiva la antigua.</li>'
        . '<li>Sin propuesta pendiente, la unidad queda <em>Concluida</em> y las respuestas Sí/No van al Cuestionario de aplicabilidad.</li></ul>',
];

return [
    'guia' => ['modulo' => 'legal', 'fase' => $fase, 'fase_depois_de' => 'Montar a base legal', 'tarefas' => $tarefas, 'menu' => $menu, 'termos' => $termos, 'guias' => $guias, 'telas' => $telas],
    'ajudas' => [
        // texto inteiro (tela nova, a ajuda é só desta migração)
        'substituir' => ['LEGISLACAO_LEVANTAMENTO_PLANILHA' => ['titulo' => $L('Levantamento por planilha', 'Spreadsheet survey', 'Levantamiento por planilla'), 'texto' => $levantamento, 'fluxo' => true]],
        // trecho "Como os requisitos são montados" no fim da ajuda (entre marcas; rodar de novo troca o trecho)
        'trecho' => ['urls' => ['manutencaolegal_perguntas_aplicabilidade.php', 'modulolegal_questionario_aplicabilidade.php', 'modulolegal_requisitoslegais.php', 'manutencaolegal_legislacaoxempresa.php', 'modulolegal_requisitos_inativados.php'],
            'extra' => ['LEGISLACAO_PERGUNTAS_APLICAB', 'QUESTIONARIO_APLICABILIDADE_LEGAL', 'REQUISITOS_LEGAIS', 'LEGISLACAO_X_EMPRESAS'], 'texto' => $fluxo],
    ],
];
