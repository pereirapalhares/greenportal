<?php
// Migração 467 (09/12/2026) — Ajuda do encaminhamento dos potenciais da IA a quem aprova o pilar no perfil de atribuições.
// Mesmo formato da 466 (urls do menu, chaves extras, título para criar quando não há ajuda, textos PT/EN/ES).
return [
'resultado' => ['urls' => ['ia_potenciais_resultado.php'], 'extra' => ['ia_potenciais_resultado'],
 'titulo' => ['Resultado da análise de IA', 'AI analysis result', 'Resultado del análisis de IA'], 'texto' => [
'pt' => '<h6>Encaminhamento para quem aprova (09/12/2026)</h6><ul>'
 . '<li>Quando a análise termina, cada tipo de potencial sugerido vai para quem <strong>aprova</strong> o pilar na unidade do requisito, conforme o <em>perfil de atribuições</em> aprovado: Licenças, Medição e monitoramento, Treinamentos, Infraestrutura, Controles e Homologação de fornecedores (influências).</li>'
 . '<li>Quem aprova recebe um alerta "Potenciais da IA para sua aprovação", abre o resultado já na aba do seu pilar e aprova ou rejeita cada sugestão, mesmo sem acesso à tela Potenciais IA. As outras abas ficam só para consulta.</li>'
 . '<li>A faixa "Encaminhado para aprovação" no alto da tela mostra quem recebeu cada pilar. Quem pediu a análise recebe um alerta dizendo para quem foi e continua podendo decidir.</li>'
 . '<li>Se ninguém aprova o pilar no perfil de atribuições, nada muda: as sugestões ficam com quem pediu a análise. Depois de aprovada, a sugestão vira tarefa para quem <strong>executa</strong> o pilar, como antes.</li></ul>',
'en' => '<h6>Routing to approvers (12/09/2026)</h6><ul>'
 . '<li>When the analysis finishes, each suggested potential type goes to whoever <strong>approves</strong> that pillar in the requirement unit, according to the approved <em>responsibilities profile</em>: Licenses, Measurement and monitoring, Training, Infrastructure, Controls and Supplier approval (influences).</li>'
 . '<li>The approver receives an alert "AI potentials for your approval", opens the result on the tab of their pillar and approves or rejects each suggestion, even without access to the AI Potentials screen. The other tabs are read-only.</li>'
 . '<li>The "Sent for approval" bar at the top shows who received each pillar. The requester receives an alert saying who it went to and can still decide.</li>'
 . '<li>If nobody approves the pillar in the responsibilities profile, nothing changes: the suggestions stay with the requester. Once approved, the suggestion becomes a task for whoever <strong>executes</strong> the pillar, as before.</li></ul>',
'es' => '<h6>Envío a quien aprueba (09/12/2026)</h6><ul>'
 . '<li>Cuando el análisis termina, cada tipo de potencial sugerido va a quien <strong>aprueba</strong> el pilar en la unidad del requisito, según el <em>perfil de atribuciones</em> aprobado: Licencias, Medición y monitoreo, Capacitaciones, Infraestructura, Controles y Homologación de proveedores (influencias).</li>'
 . '<li>Quien aprueba recibe la alerta "Potenciales de IA para su aprobación", abre el resultado en la pestaña de su pilar y aprueba o rechaza cada sugerencia, aun sin acceso a la pantalla Potenciales IA. Las demás pestañas son solo de consulta.</li>'
 . '<li>La franja "Enviado para aprobación" arriba muestra quién recibió cada pilar. Quien pidió el análisis recibe una alerta indicando a quién fue y sigue pudiendo decidir.</li>'
 . '<li>Si nadie aprueba el pilar en el perfil de atribuciones, nada cambia: las sugerencias quedan con quien pidió el análisis. Una vez aprobada, la sugerencia se convierte en tarea para quien <strong>ejecuta</strong> el pilar, como antes.</li></ul>',
]],
'perfis' => ['urls' => ['perfil_atribuicoes_gestao.php'], 'extra' => ['PERFIL_ATRIBUICOES_GESTAO'], 'titulo' => null, 'texto' => [
'pt' => '<h6>Quem aprova recebe os potenciais da IA (09/12/2026)</h6><ul><li>Marcar <strong>Aprova</strong> num pilar do Módulo Legal (ou em Homologação de fornecedores) faz a pessoa receber, para decidir, as sugestões da análise de IA desse pilar nas unidades marcadas no perfil (sem unidade marcada = todas). Quem <strong>executa</strong> continua recebendo a tarefa depois da aprovação.</li></ul>',
'en' => '<h6>Approvers receive the AI potentials (12/09/2026)</h6><ul><li>Checking <strong>Approves</strong> on a Legal Module pillar (or Supplier approval) makes the person receive, to decide, the AI analysis suggestions of that pillar in the units checked in the profile (no unit checked = all). Whoever <strong>executes</strong> still receives the task after approval.</li></ul>',
'es' => '<h6>Quien aprueba recibe los potenciales de IA (09/12/2026)</h6><ul><li>Marcar <strong>Aprueba</strong> en un pilar del Módulo Legal (o en Homologación de proveedores) hace que la persona reciba, para decidir, las sugerencias del análisis de IA de ese pilar en las unidades marcadas en el perfil (sin unidad marcada = todas). Quien <strong>ejecuta</strong> sigue recibiendo la tarea después de la aprobación.</li></ul>',
]],
];
