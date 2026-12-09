<?php
// Migração 465 (09/12/2026) — Ajuda do quadro "Agentes de IA" (migração 464) em Administração › Consumo de IA › Configuração.
// Mesmo formato da 457: o texto entra no fim da ajuda da tela, entre <!-- ajuda-465-alvo --> e <!-- /ajuda-465-alvo -->.
return [
'consumo_ia' => ['urls' => ['administracao_consumo_ia.php'], 'extra' => ['ADMINISTRACAO_CONSUMO_IA'], 'titulo' => null, 'texto' => [
'pt' => '<h6>Agentes de IA (aba Configuração)</h6><ul>'
 . '<li>Cada uso da IA na empresa é um <strong>agente</strong> (por exemplo: Pergunta ao assistente, Leitura de documento de funcionário, Análise da causa de NC, Potenciais de gestão do requisito legal, Meu plano da semana, Busca pelo sentido). O quadro lista todos, agrupados por módulo, com as chamadas e o custo de cada um no mês escolhido.</li>'
 . '<li>Para desligar ou ligar: mude a chave do agente, escreva o <strong>motivo</strong> (obrigatório) e clique em <em>Salvar os agentes</em>. Só o perfil ADMINISTRADOR altera; os demais só consultam. A mudança fica no <em>Histórico da configuração</em>.</li>'
 . '<li>Agente desligado: os pedidos <strong>novos</strong> são recusados com a mensagem "Este uso da IA está desligado para esta empresa"; os pedidos que <strong>já estavam na fila terminam</strong>. O assistente some da tela; a busca pelo sentido volta a ser só por palavras; o plano da semana sai sem o texto da IA.</li>'
 . '<li>A chave geral <em>IA ligada para esta empresa</em> continua valendo para todos os agentes: com ela desligada, os agentes ficam parados e as chaves do quadro ficam travadas.</li>'
 . '<li>Em <em>Todas as empresas</em>, a coluna IA mostra quantos agentes estão desligados em cada empresa.</li></ul>',
'en' => '<h6>AI agents (Settings tab)</h6><ul>'
 . '<li>Each use of AI in the company is an <strong>agent</strong> (for example: Assistant question, Employee document reading, NC root cause analysis, Legal requirement management potentials, My week plan, Semantic search). The panel lists all of them, grouped by module, with the calls and cost of each one in the selected month.</li>'
 . '<li>To turn one off or on: change the agent switch, write the <strong>reason</strong> (required) and click <em>Save the agents</em>. Only the ADMINISTRATOR profile can change it; the others can only view. The change is kept in the <em>Settings history</em>.</li>'
 . '<li>Agent turned off: <strong>new</strong> requests are refused with the message "This use of AI is turned off for this company"; requests <strong>already in the queue finish</strong>. The assistant disappears; semantic search falls back to words only; the week plan comes without the AI text.</li>'
 . '<li>The general switch <em>AI on for this company</em> still applies to all agents: when it is off, the agents stop and the panel switches are locked.</li>'
 . '<li>In <em>All companies</em>, the AI column shows how many agents are turned off in each company.</li></ul>',
'es' => '<h6>Agentes de IA (pestaña Configuración)</h6><ul>'
 . '<li>Cada uso de la IA en la empresa es un <strong>agente</strong> (por ejemplo: Pregunta al asistente, Lectura de documento de empleado, Análisis de causa de NC, Potenciales de gestión del requisito legal, Mi plan de la semana, Búsqueda por sentido). El cuadro los lista todos, agrupados por módulo, con las llamadas y el costo de cada uno en el mes elegido.</li>'
 . '<li>Para apagar o encender: cambie el interruptor del agente, escriba el <strong>motivo</strong> (obligatorio) y haga clic en <em>Guardar los agentes</em>. Solo el perfil ADMINISTRADOR modifica; los demás solo consultan. El cambio queda en el <em>Historial de la configuración</em>.</li>'
 . '<li>Agente apagado: los pedidos <strong>nuevos</strong> se rechazan con el mensaje "Este uso de la IA está apagado para esta empresa"; los pedidos que <strong>ya estaban en la cola terminan</strong>. El asistente desaparece; la búsqueda por sentido vuelve a ser solo por palabras; el plan de la semana sale sin el texto de la IA.</li>'
 . '<li>El interruptor general <em>IA encendida para esta empresa</em> sigue valiendo para todos los agentes: apagado, los agentes quedan detenidos y los interruptores del cuadro quedan bloqueados.</li>'
 . '<li>En <em>Todas las empresas</em>, la columna IA muestra cuántos agentes están apagados en cada empresa.</li></ul>',
]],
];
