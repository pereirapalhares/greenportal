<?php
// Migração 466 (09/12/2026) — Ajuda das funções da reunião com o Ricardo: análise de IA em lote (Requisitos legais) e
// tipos de documento que levam o QR da cópia (Configurações › Visualizador). Mesmo formato da 457/465.
return [
'requisitos' => ['urls' => ['modulolegal_requisitoslegais.php'], 'extra' => ['modulolegal_requisitoslegais'], 'titulo' => null, 'texto' => [
'pt' => '<h6>Análise de IA em lote (09/12/2026)</h6><ul>'
 . '<li>O botão <strong>Análise de IA em lote</strong> (estrelas com pilha, no grupo Avaliação) pede a análise de IA de vários requisitos de uma vez: filtre o grid (por unidade, responsável, lei, grupo ou atendimento) e clique no botão.</li>'
 . '<li>A janela lista os requisitos dos filtros atuais, já marcados (até 50 por vez), e mostra o <strong>custo estimado</strong> pela média das análises dos últimos 90 dias. Desmarque o que não quiser e clique em <em>Pedir as análises</em>.</li>'
 . '<li>Cada requisito vira um pedido na fila, igual ao botão de análise de um requisito. Os pedidos são feitos aos poucos (cerca de 1 por minuto) e cada um avisa em <em>Alertas</em> quando termina, com a lei e a unidade no título. Requisito que já tem pedido na fila é pulado. Acompanhe em <em>Administração › Serviços › Meus pedidos</em>.</li>'
 . '<li>Precisa do perfil com permissão de editar Requisitos legais, da IA ligada e do agente "Potenciais de gestão do requisito legal" ligado em Administração › Consumo de IA.</li></ul>',
'en' => '<h6>Batch AI analysis (12/09/2026)</h6><ul>'
 . '<li>The <strong>Batch AI analysis</strong> button (stars with a stack, in the Assessment group) requests the AI analysis of several requirements at once: filter the grid (by unit, owner, law, group or compliance) and click the button.</li>'
 . '<li>The window lists the requirements of the current filters, already checked (up to 50 at a time), and shows the <strong>estimated cost</strong> from the average of the analyses of the last 90 days. Uncheck what you do not want and click <em>Request the analyses</em>.</li>'
 . '<li>Each requirement becomes a queued request, the same as the single-requirement analysis button. Requests are processed gradually (about 1 per minute) and each one notifies you in <em>Alerts</em> when done, with the law and unit in the title. A requirement already in the queue is skipped. Follow them in <em>Administration › Services › My requests</em>.</li>'
 . '<li>Requires a profile allowed to edit Legal requirements, AI turned on and the agent "Legal requirement management potentials" turned on in Administration › AI usage.</li></ul>',
'es' => '<h6>Análisis de IA en lote (09/12/2026)</h6><ul>'
 . '<li>El botón <strong>Análisis de IA en lote</strong> (estrellas con pila, en el grupo Evaluación) pide el análisis de IA de varios requisitos a la vez: filtre la cuadrícula (por unidad, responsable, ley, grupo o cumplimiento) y haga clic en el botón.</li>'
 . '<li>La ventana lista los requisitos de los filtros actuales, ya marcados (hasta 50 por vez), y muestra el <strong>costo estimado</strong> por el promedio de los análisis de los últimos 90 días. Desmarque lo que no quiera y haga clic en <em>Pedir los análisis</em>.</li>'
 . '<li>Cada requisito se convierte en un pedido en la cola, igual al botón de análisis de un requisito. Se procesan de a poco (cerca de 1 por minuto) y cada uno avisa en <em>Alertas</em> al terminar, con la ley y la unidad en el título. El requisito que ya tiene pedido en la cola se omite. Siga en <em>Administración › Servicios › Mis pedidos</em>.</li>'
 . '<li>Requiere un perfil con permiso para editar Requisitos legales, la IA encendida y el agente "Potenciales de gestión del requisito legal" encendido en Administración › Consumo de IA.</li></ul>',
]],
'visualizador' => ['urls' => ['setup_visualizador.php'], 'extra' => ['SETUP_VISUALIZADOR'], 'titulo' => null, 'texto' => [
'pt' => '<h6>QR da cópia por tipo de documento (09/12/2026)</h6><ul>'
 . '<li>Na aba Geral, em <strong>Tipos de documento que levam o QR</strong>, marque os tipos do GED cujas cópias controladas saem com o QR de verificação (por exemplo, só licenças e controles) e clique em <em>Salvar tipos do QR</em>.</li>'
 . '<li>Nenhum tipo marcado = todos os tipos levam o QR (como antes). A chave <em>QR de verificação nas cópias</em> continua valendo: desligada, nenhuma cópia leva o QR.</li>'
 . '<li>O rodapé de controle (quem emitiu, data e código) sai sempre; pelo código, a cópia continua podendo ser conferida em Verificar cópia.</li></ul>',
'en' => '<h6>Copy QR by document type (12/09/2026)</h6><ul>'
 . '<li>In the General tab, under <strong>Document types that get the QR</strong>, check the GED types whose controlled copies get the verification QR (for example, only licenses and controls) and click <em>Save QR types</em>.</li>'
 . '<li>No type checked = all types get the QR (as before). The <em>Verification QR on copies</em> switch still applies: when off, no copy gets the QR.</li>'
 . '<li>The control footer (issuer, date and code) is always printed; with the code, the copy can still be checked in Verify copy.</li></ul>',
'es' => '<h6>QR de la copia por tipo de documento (09/12/2026)</h6><ul>'
 . '<li>En la pestaña General, en <strong>Tipos de documento que llevan el QR</strong>, marque los tipos del GED cuyas copias controladas salen con el QR de verificación (por ejemplo, solo licencias y controles) y haga clic en <em>Guardar tipos del QR</em>.</li>'
 . '<li>Ningún tipo marcado = todos los tipos llevan el QR (como antes). El interruptor <em>QR de verificación en las copias</em> sigue valiendo: apagado, ninguna copia lleva el QR.</li>'
 . '<li>El pie de control (quién emitió, fecha y código) sale siempre; con el código, la copia se puede verificar en Verificar copia.</li></ul>',
]],
];
