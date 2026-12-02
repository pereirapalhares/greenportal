<?php
declare(strict_types=1);
// Migração 436 — Ajuda das telas novas da migração 435 (02/12/2026):
//   home_plano                — Home › Meu plano da semana (tela nova: a ajuda é incluída);
//   ADMINISTRACAO_CONSUMO_IA  — aba Configuração (IA da empresa, modelo e plano da semana): trecho <!-- ml436 --> acrescentado
//                               à ajuda que já existe (431), ou trocado ao rodar de novo.
// Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.

$telas = [];

$telas['home_plano'] = [
    'titulo' => ['pt' => 'Meu plano da semana', 'en' => 'My week plan', 'es' => 'Mi plan de la semana'],
    'pt' => '<p>O <strong>Meu plano da semana</strong> junta as suas pendências (as mesmas de <em>Minhas pendências</em>, inclusive as recebidas por transferência) e mostra por onde começar. A IA só sugere a ordem e explica o porquê: nada é alterado sem você.</p><ul>'
        . '<li><strong>Quando é montado</strong>: na segunda-feira de manhã o sistema monta o plano de quem entrou no portal nos últimos 30 dias. De segunda a sexta ele é refeito sozinho quando as suas pendências mudam. Quando o plano da semana fica pronto, chega o alerta <em>Seu plano da semana está pronto</em> no sino.</li>'
        . '<li><strong>Números do topo</strong>: pendências atrasadas, que vencem em 7 dias e que vencem em 30 dias.</li>'
        . '<li><strong>Grupos</strong>: <em>Fazer primeiro</em> (atrasadas e as que vencem em até 2 dias — uma pendência atrasada sempre fica aqui), <em>Ao longo da semana</em> (até 7 dias), <em>Esperando outra pessoa</em> (quando o próximo passo é de outra pessoa) e, no fim, quantas ficam para depois (prazo mais longo ou sem prazo).</li>'
        . '<li><strong>Resumo da IA</strong>: um texto curto sobre a semana e o porquê de cada item. Sem a IA (desligada na empresa ou limite do mês esgotado) o plano sai igual, só sem esse texto.</li>'
        . '<li><strong>Abrir</strong> leva à tela da pendência numa aba do portal; <strong>Ver todas as pendências</strong> abre <em>Minhas pendências</em>.</li>'
        . '<li><strong>Atualizar</strong>: monta o plano de novo com as pendências de agora (até 3 vezes por dia).</li>'
        . '<li><strong>Este plano foi útil?</strong> Responda Sim ou Não: o administrador acompanha as respostas para melhorar o plano.</li>'
        . '<li><strong>A semana por dia</strong> (ao lado): o que vence em cada dia, de segunda a sexta, e quantas já estão vencidas.</li>'
        . '<li><strong>Por e-mail</strong>: quando o administrador liga o envio, você escolhe em <em>Minha conta › Alertas por e-mail</em> se quer receber o plano às segundas.</li></ul>'
        . '<p>A aba aparece na Home para os usuários do plano, definidos pelo administrador em <em>Administração › Consumo de IA › Configuração</em>.</p>',
    'en' => '<p><strong>My week plan</strong> gathers your pending items (the same as <em>My pending items</em>, including the ones received by transfer) and shows where to start. The AI only suggests the order and explains why: nothing is changed without you.</p><ul>'
        . '<li><strong>When it is built</strong>: on Monday morning the system builds the plan for those who logged into the portal in the last 30 days. From Monday to Friday it is rebuilt automatically when your pending items change. When the week plan is ready, an alert arrives in the bell.</li>'
        . '<li><strong>Top numbers</strong>: overdue items, items due in 7 days and items due in 30 days.</li>'
        . '<li><strong>Groups</strong>: <em>Do first</em> (overdue and due within 2 days — an overdue item always stays here), <em>During the week</em> (up to 7 days), <em>Waiting on someone else</em> (when the next step belongs to someone else) and, at the end, how many are left for later (longer deadline or no deadline).</li>'
        . '<li><strong>AI summary</strong>: a short text about the week and why each item matters. Without the AI (turned off in the company or monthly limit reached) the plan is the same, only without this text.</li>'
        . '<li><strong>Open</strong> takes you to the screen of the item in a portal tab; <strong>See all pending items</strong> opens <em>My pending items</em>.</li>'
        . '<li><strong>Update</strong>: builds the plan again with the current pending items (up to 3 times a day).</li>'
        . '<li><strong>Was this plan useful?</strong> Answer Yes or No: the administrator follows the answers to improve the plan.</li>'
        . '<li><strong>The week by day</strong> (on the side): what is due on each day, Monday to Friday, and how many are already overdue.</li>'
        . '<li><strong>By e-mail</strong>: when the administrator turns sending on, you choose in <em>My account › E-mail alerts</em> whether to receive the plan on Mondays.</li></ul>'
        . '<p>The tab appears on the Home for the plan users, defined by the administrator in <em>Administration › AI usage › Settings</em>.</p>',
    'es' => '<p><strong>Mi plan de la semana</strong> reúne sus pendientes (los mismos de <em>Mis pendientes</em>, incluidos los recibidos por transferencia) y muestra por dónde empezar. La IA solo sugiere el orden y explica el porqué: nada se cambia sin usted.</p><ul>'
        . '<li><strong>Cuándo se arma</strong>: el lunes por la mañana el sistema arma el plan de quienes entraron al portal en los últimos 30 días. De lunes a viernes se rehace solo cuando sus pendientes cambian. Cuando el plan de la semana está listo, llega una alerta a la campana.</li>'
        . '<li><strong>Números de arriba</strong>: pendientes atrasados, que vencen en 7 días y que vencen en 30 días.</li>'
        . '<li><strong>Grupos</strong>: <em>Hacer primero</em> (atrasados y los que vencen en hasta 2 días — un pendiente atrasado siempre queda aquí), <em>Durante la semana</em> (hasta 7 días), <em>Esperando a otra persona</em> (cuando el próximo paso es de otra persona) y, al final, cuántos quedan para después (plazo más largo o sin plazo).</li>'
        . '<li><strong>Resumen de la IA</strong>: un texto corto sobre la semana y el porqué de cada ítem. Sin la IA (apagada en la empresa o límite del mes agotado) el plan sale igual, solo sin ese texto.</li>'
        . '<li><strong>Abrir</strong> lleva a la pantalla del pendiente en una pestaña del portal; <strong>Ver todos los pendientes</strong> abre <em>Mis pendientes</em>.</li>'
        . '<li><strong>Actualizar</strong>: arma el plan de nuevo con los pendientes de ahora (hasta 3 veces por día).</li>'
        . '<li><strong>¿Este plan fue útil?</strong> Responda Sí o No: el administrador sigue las respuestas para mejorar el plan.</li>'
        . '<li><strong>La semana por día</strong> (al lado): lo que vence cada día, de lunes a viernes, y cuántos ya están vencidos.</li>'
        . '<li><strong>Por correo</strong>: cuando el administrador activa el envío, usted elige en <em>Mi cuenta › Alertas por correo</em> si quiere recibir el plan los lunes.</li></ul>'
        . '<p>La pestaña aparece en la Home para los usuarios del plan, definidos por el administrador en <em>Administración › Consumo de IA › Configuración</em>.</p>',
];

$telas['ADMINISTRACAO_CONSUMO_IA'] = [
    'titulo' => ['pt' => 'Consumo de IA', 'en' => 'AI usage', 'es' => 'Consumo de IA'],
    'pt' => '<p><strong>Aba Configuração (IA da empresa e Meu plano da semana)</strong></p><ul>'
        . '<li>Só o perfil <strong>ADMINISTRADOR</strong> altera; os outros perfis veem a aba só para consulta. Vale só para a empresa em que você entrou.</li>'
        . '<li><strong>IA ligada para esta empresa</strong>: desligada, nenhum pedido novo de IA é aceito (assistente, leitura de documentos e licenças, Não Conformidades, legislação, sugestões de risco e o plano da semana). Os botões de IA ficam inativos, o assistente some e a busca pelo sentido para. Os pedidos que já estavam na fila terminam. A aba mostra o selo <em>IA desligada</em>.</li>'
        . '<li><strong>Modelo da OpenAI</strong>: <em>Padrão do sistema</em> ou um modelo mais barato da lista, com o preço por 1 milhão de tokens ao lado (modelos menores custam menos e podem ser menos precisos na leitura de documentos). Vale para os próximos pedidos; em <em>Chamadas</em> aparece o modelo usado em cada chamada.</li>'
        . '<li><strong>Motivo</strong>: fica no <strong>histórico</strong> da aba, com quem alterou, quando, o valor anterior e o novo.</li>'
        . '<li><strong>Meu plano da semana</strong>: <em>Mostrar o plano na Home</em>; <em>Enviar o plano por e-mail às segundas</em> (começa desligado); <em>Piloto</em> = códigos dos usuários separados por vírgula (vazio = todos os usuários). Embaixo, o uso nas últimas semanas: usuários, planos, quantos com IA, útil sim/não e e-mails.</li>'
        . '<li>A aba <strong>Todas as empresas</strong> mostra, para cada empresa, se a IA está ligada e o modelo em uso.</li></ul>',
    'en' => '<p><strong>Settings tab (company AI and My week plan)</strong></p><ul>'
        . '<li>Only the <strong>ADMINISTRATOR</strong> profile can change it; the other profiles see the tab read-only. It applies only to the company you are logged into.</li>'
        . '<li><strong>AI on for this company</strong>: turned off, no new AI request is accepted (assistant, reading of documents and licenses, Nonconformities, legislation, risk suggestions and the week plan). The AI buttons become inactive, the assistant disappears and the meaning search stops. Requests already in the queue finish. The tab shows the <em>AI off</em> badge.</li>'
        . '<li><strong>OpenAI model</strong>: <em>System default</em> or a cheaper model from the list, with the price per 1 million tokens beside it (smaller models cost less and can be less precise when reading documents). It applies to the next requests; <em>Calls</em> shows the model used in each call.</li>'
        . '<li><strong>Reason</strong>: kept in the tab <strong>history</strong>, with who changed it, when, the old and the new value.</li>'
        . '<li><strong>My week plan</strong>: <em>Show the plan on the Home</em>; <em>Send the plan by e-mail on Mondays</em> (starts off); <em>Pilot</em> = user codes separated by commas (empty = all users). Below, the use in the last weeks: users, plans, how many with AI, useful yes/no and e-mails.</li>'
        . '<li>The <strong>All companies</strong> tab shows, for each company, whether the AI is on and the model in use.</li></ul>',
    'es' => '<p><strong>Pestaña Configuración (IA de la empresa y Mi plan de la semana)</strong></p><ul>'
        . '<li>Solo el perfil <strong>ADMINISTRADOR</strong> la cambia; los demás perfiles ven la pestaña solo para consulta. Vale solo para la empresa en la que usted entró.</li>'
        . '<li><strong>IA activada para esta empresa</strong>: apagada, no se acepta ningún pedido nuevo de IA (asistente, lectura de documentos y licencias, No Conformidades, legislación, sugerencias de riesgo y el plan de la semana). Los botones de IA quedan inactivos, el asistente desaparece y la búsqueda por el sentido se detiene. Los pedidos que ya estaban en la cola terminan. La pestaña muestra el sello <em>IA apagada</em>.</li>'
        . '<li><strong>Modelo de OpenAI</strong>: <em>Estándar del sistema</em> o un modelo más barato de la lista, con el precio por 1 millón de tokens al lado (los modelos menores cuestan menos y pueden ser menos precisos en la lectura de documentos). Vale para los próximos pedidos; en <em>Llamadas</em> aparece el modelo usado en cada llamada.</li>'
        . '<li><strong>Motivo</strong>: queda en el <strong>historial</strong> de la pestaña, con quién cambió, cuándo, el valor anterior y el nuevo.</li>'
        . '<li><strong>Mi plan de la semana</strong>: <em>Mostrar el plan en la Home</em>; <em>Enviar el plan por correo los lunes</em> (empieza apagado); <em>Piloto</em> = códigos de los usuarios separados por coma (vacío = todos los usuarios). Abajo, el uso en las últimas semanas: usuarios, planes, cuántos con IA, útil sí/no y correos.</li>'
        . '<li>La pestaña <strong>Todas las empresas</strong> muestra, para cada empresa, si la IA está activada y el modelo en uso.</li></ul>',
];

return ['marca' => 'ml436', 'telas' => $telas];
