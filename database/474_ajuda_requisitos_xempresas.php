<?php
declare(strict_types=1);

/*
 * Migração 474 (09/12/2026) — Ajuda das transações (botão ? da tela) de Requisitos legais e de Legislação x Empresas, que
 * não tinham texto cadastrado (a 473 só acrescentou o trecho do fluxo onde já havia ajuda). Cada uma ganha um texto curto
 * sobre a tela e, no fim, o mesmo trecho "Como os requisitos legais de uma unidade são montados e mantidos" da 473
 * (marca ajuda-473-fluxo; rodar a 473 de novo troca só esse trecho). Usado por scripts/aplicar-migracao-474-ajuda-requisitos-xempresas.php.
 */

$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];

return [
'REQUISITOS_LEGAIS' => [
    'titulo' => $L('Requisitos legais', 'Legal requirements', 'Requisitos legales'),
    'texto' => [
        'pt' => '<p>O centro do Módulo Legal: cada linha é uma <strong>lei que vale para uma unidade</strong> (requisito), com o nível de controle, a situação de atendimento, o responsável e as ligações com licenças, medições, treinamentos, infraestrutura e controles.</p>'
            . '<h6>No dia a dia</h6><ul>'
            . '<li><strong>Clique na linha</strong> para liberar os botões. No código da lei, o ícone de <strong>PDF</strong> abre o texto da lei e o <strong>olho</strong> abre o Padrão.</li>'
            . '<li><strong>Nível de controle</strong> (Conhecimento, Influência, Controle): mude na coluna e clique em <strong>Confirmar alteração</strong>; a justificativa fica no histórico do nível.</li>'
            . '<li><strong>Situação</strong>: diz se o requisito está atendido, quem responde e as datas de avaliação e de vencimento. <strong>Avaliação em lote</strong> aplica a mesma avaliação aos requisitos filtrados.</li>'
            . '<li><strong>Associações</strong> (Licenças, Medição e Monitoramento, Treinamentos, Infraestrutura, Controles, CheckList): ligam as evidências do atendimento.</li>'
            . '<li><strong>Solicitar análise de IA</strong> (ou <strong>Análise de IA em lote</strong>, até 50 requisitos filtrados): a IA sugere licenças, medições, treinamentos, infraestrutura e documentos; nada é criado sem aprovação.</li>'
            . '<li><strong>Relatório de Atendimento Legal</strong> e <strong>Exportar Excel</strong> usam os filtros do grid.</li></ul>'
            . '<h6>Tirar ou devolver um requisito</h6><ul>'
            . '<li><strong>Inativar requisito nesta unidade</strong> (grupo Operações), com justificativa de pelo menos 10 caracteres: o requisito sai do grid, dos painéis e do relatório, mas as avaliações e evidências ficam guardadas.</li>'
            . '<li><strong>Requisitos inativados</strong> mostra os retirados e o histórico; <strong>Reativar</strong> devolve o requisito como estava.</li>'
            . '<li>Uma lei não aparece aqui? Ela não está ligada à unidade: veja o resumo abaixo para incluí-la.</li></ul>',
        'en' => '<p>The heart of the Legal Module: each row is a <strong>law that applies to a unit</strong> (requirement), with the control level, compliance status, owner and links to licenses, measurements, training, infrastructure and controls.</p>'
            . '<h6>Day to day</h6><ul>'
            . '<li><strong>Click the row</strong> to enable the buttons. In the law code, the <strong>PDF</strong> icon opens the law text and the <strong>eye</strong> opens the Standard.</li>'
            . '<li><strong>Control level</strong> (Knowledge, Influence, Control): change it in the column and click <strong>Confirm change</strong>; the justification stays in the level history.</li>'
            . '<li><strong>Status</strong>: whether the requirement is met, who is responsible and the assessment and due dates. <strong>Batch assessment</strong> applies the same assessment to the filtered requirements.</li>'
            . '<li><strong>Associations</strong> (Licenses, Measurement and Monitoring, Training, Infrastructure, Controls, CheckList): link the compliance evidence.</li>'
            . '<li><strong>Request AI analysis</strong> (or <strong>Batch AI analysis</strong>, up to 50 filtered requirements): the AI suggests licenses, measurements, training, infrastructure and documents; nothing is created without approval.</li>'
            . '<li><strong>Legal Compliance Report</strong> and <strong>Export Excel</strong> use the grid filters.</li></ul>'
            . '<h6>Remove or bring back a requirement</h6><ul>'
            . '<li><strong>Deactivate requirement for this unit</strong> (Operations group), with a justification of at least 10 characters: the requirement leaves the grid, dashboards and report, but assessments and evidence are kept.</li>'
            . '<li><strong>Deactivated requirements</strong> shows the removed ones and the history; <strong>Reactivate</strong> brings the requirement back as it was.</li>'
            . '<li>A law does not show here? It is not linked to the unit: see the summary below to add it.</li></ul>',
        'es' => '<p>El centro del Módulo Legal: cada fila es una <strong>ley que aplica a una unidad</strong> (requisito), con el nivel de control, la situación de cumplimiento, el responsable y los vínculos con licencias, mediciones, capacitaciones, infraestructura y controles.</p>'
            . '<h6>En el día a día</h6><ul>'
            . '<li><strong>Haga clic en la fila</strong> para habilitar los botones. En el código de la ley, el ícono de <strong>PDF</strong> abre el texto de la ley y el <strong>ojo</strong> abre el Patrón.</li>'
            . '<li><strong>Nivel de control</strong> (Conocimiento, Influencia, Control): cámbielo en la columna y haga clic en <strong>Confirmar cambio</strong>; la justificación queda en el historial del nivel.</li>'
            . '<li><strong>Situación</strong>: si el requisito está cumplido, quién responde y las fechas de evaluación y vencimiento. <strong>Evaluación en lote</strong> aplica la misma evaluación a los requisitos filtrados.</li>'
            . '<li><strong>Asociaciones</strong> (Licencias, Medición y Monitoreo, Capacitaciones, Infraestructura, Controles, CheckList): vinculan las evidencias del cumplimiento.</li>'
            . '<li><strong>Solicitar análisis de IA</strong> (o <strong>Análisis de IA en lote</strong>, hasta 50 requisitos filtrados): la IA sugiere licencias, mediciones, capacitaciones, infraestructura y documentos; nada se crea sin aprobación.</li>'
            . '<li><strong>Informe de Cumplimiento Legal</strong> y <strong>Exportar Excel</strong> usan los filtros del grid.</li></ul>'
            . '<h6>Retirar o devolver un requisito</h6><ul>'
            . '<li><strong>Inactivar requisito en esta unidad</strong> (grupo Operaciones), con justificación de al menos 10 caracteres: el requisito sale del grid, de los paneles y del informe, pero las evaluaciones y evidencias quedan guardadas.</li>'
            . '<li><strong>Requisitos inactivados</strong> muestra los retirados y el historial; <strong>Reactivar</strong> devuelve el requisito como estaba.</li>'
            . '<li>¿Una ley no aparece aquí? No está vinculada a la unidad: vea el resumen abajo para incluirla.</li></ul>',
    ],
],
'LEGISLACAO_X_EMPRESAS' => [
    'titulo' => $L('Legislação x Empresas', 'Legislation x Companies', 'Legislación x Empresas'),
    'texto' => [
        'pt' => '<p>Diz <strong>quais leis valem para cada unidade</strong> da empresa. Só a lei ligada à unidade aparece em Requisitos legais. Use esta tela para ajustes avulsos; para levantar ou revisar muitas normas de uma vez, prefira o Questionário de aplicabilidade (uma unidade) ou o Levantamento por planilha (várias unidades).</p>'
            . '<h6>Como usar</h6><ul>'
            . '<li>Cada linha é uma lei e cada coluna é uma unidade. Busque a lei pelo <strong>código</strong>.</li>'
            . '<li>Na célula da unidade escolha <strong>MATRIZ</strong> para ligar a própria lei, ou uma <strong>letra</strong> para criar e ligar uma versão própria da lei (o código ganha a letra no fim, ex.: LB0003A) com os relacionamentos da original.</li>'
            . '<li>Clique em <strong>Salvar</strong>. A lei passa a aparecer em Requisitos legais para aquela unidade.</li>'
            . '<li><strong>Importar planilha</strong> traz a planilha do mês em duas etapas: enviar e conferir (inclusões, trocas, retiradas e problemas) e depois autorizar; o serviço aplica e avisa pelo alerta.</li></ul>'
            . '<h6>Atenção ao retirar</h6><ul><li>Deixar a célula em <strong>-</strong> e salvar <strong>apaga o vínculo</strong> da lei com a unidade. Para tirar um requisito que já tem avaliações ou evidências, prefira <strong>Requisitos legais › Inativar requisito nesta unidade</strong>: o histórico fica guardado e dá para reativar.</li></ul>',
        'en' => '<p>Sets <strong>which laws apply to each unit</strong> of the company. Only a law linked to the unit shows in Legal requirements. Use this screen for one-off adjustments; to survey or review many standards at once, prefer the Applicability questionnaire (one unit) or the Spreadsheet survey (several units).</p>'
            . '<h6>How to use</h6><ul>'
            . '<li>Each row is a law and each column is a unit. Find the law by its <strong>code</strong>.</li>'
            . '<li>In the unit cell choose <strong>MATRIZ</strong> to link the law itself, or a <strong>letter</strong> to create and link the company\'s own version of the law (the code gets the letter at the end, e.g. LB0003A) with the original\'s relationships.</li>'
            . '<li>Click <strong>Save</strong>. The law starts showing in Legal requirements for that unit.</li>'
            . '<li><strong>Import spreadsheet</strong> brings the month\'s spreadsheet in two steps: upload and check (additions, type changes, removals and problems), then authorize; the service applies it and sends an alert.</li></ul>'
            . '<h6>Careful when removing</h6><ul><li>Leaving the cell as <strong>-</strong> and saving <strong>deletes the link</strong> between the law and the unit. To remove a requirement that already has assessments or evidence, prefer <strong>Legal requirements › Deactivate requirement for this unit</strong>: history is kept and it can be reactivated.</li></ul>',
        'es' => '<p>Indica <strong>qué leyes aplican a cada unidad</strong> de la empresa. Solo la ley vinculada a la unidad aparece en Requisitos legales. Use esta pantalla para ajustes puntuales; para levantar o revisar muchas normas a la vez, prefiera el Cuestionario de aplicabilidad (una unidad) o el Levantamiento por planilla (varias unidades).</p>'
            . '<h6>Cómo usar</h6><ul>'
            . '<li>Cada fila es una ley y cada columna es una unidad. Busque la ley por el <strong>código</strong>.</li>'
            . '<li>En la celda de la unidad elija <strong>MATRIZ</strong> para vincular la propia ley, o una <strong>letra</strong> para crear y vincular una versión propia de la ley (el código recibe la letra al final, ej.: LB0003A) con los relacionamientos de la original.</li>'
            . '<li>Haga clic en <strong>Guardar</strong>. La ley pasa a aparecer en Requisitos legales para esa unidad.</li>'
            . '<li><strong>Importar planilla</strong> trae la planilla del mes en dos etapas: enviar y verificar (inclusiones, cambios, retiradas y problemas) y luego autorizar; el servicio aplica y avisa por la alerta.</li></ul>'
            . '<h6>Atención al retirar</h6><ul><li>Dejar la celda en <strong>-</strong> y guardar <strong>borra el vínculo</strong> de la ley con la unidad. Para retirar un requisito que ya tiene evaluaciones o evidencias, prefiera <strong>Requisitos legales › Inactivar requisito en esta unidad</strong>: el historial queda guardado y se puede reactivar.</li></ul>',
    ],
],
];
