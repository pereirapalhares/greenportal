<?php
declare(strict_types=1);

// Migração 428.1 (428.7: toda regra pelo construtor; menu Gestão de e-mail) — Ajuda da tela Gestão de e-mail › Regras de e-mail (transação administracao_emails_regras).
// Gravada em ajuda_transacoes entre <!-- ml428 --> e <!-- /ml428 -->. Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.
$pt = '<p><strong>Regras de e-mail</strong>: os avisos por e-mail de todos os módulos (Não Conformidades, Licenças, Homologação de Fornecedores, Requisitos Legais e Medição), num só lugar. '
    . 'Aqui estão os lembretes de NC, as regras trazidas do sistema anterior (com a frequência corrigida) e as regras novas.</p>'
    . '<ul><li><strong>Como o envio funciona</strong>: cada pessoa recebe <em>um resumo por dia</em> com os avisos de todas as regras ligadas, e não um e-mail por registro. '
    . 'O envio começa na virada, quando o e-mail do sistema anterior for desligado; até lá nada é enviado.</li>'
    . '<li><strong>Regras</strong> (grid): filtre por módulo, evento ou situação. Botões: <em>Novo</em>, <em>Editar</em> (ou duplo clique), <em>Ligar / desligar</em>, <em>Prévia</em> e <em>Excluir</em> (só regras novas: as do sistema anterior e os lembretes de NC só se desligam, para não perder a origem).</li>'
    . '<li><strong>Editar</strong>: <em>Quando</em> (nos prazos, quantos dias antes do vencimento; nas pendências, depois de quantos dias), <em>Repetir a cada</em> (0 = uma vez por registro e prazo), '
    . '<em>Avisar o superior</em> depois de N avisos sem solução, <em>Para</em> (o responsável do registro, o secundário, a lista ou o grupo gravados no registro) e <em>destinatários extras</em> (usuários ativos, grupos e listas de distribuição). '
    . 'Nas regras do sistema anterior aparece o <em>antes</em> (a regra original) e o <em>depois</em> (o que foi ajustado).</li>'
    . '<li><strong>Prévia</strong>: quem receberia hoje — número de itens, avisos e pessoas, quem não tem e-mail cadastrado, a lista por pessoa e os primeiros avisos. Não envia nada.</li>'
    . '<li><strong>Observação</strong>: mostra evento indisponível nesta empresa, regras iguais (mesmo evento, dias e destinatários: deixe só uma ligada) e os ajustes da migração.</li>'
    . '<li><strong>Condições (campo × condição × valor)</strong> — só o ADMINISTRADOR: as regras de Licenças, Homologação de Fornecedores e Requisitos Legais abrem no construtor, já com as condições equivalentes ao evento (ex.: Licença vencida = <em>Data de validade ≤ hoje − 1</em> E <em>Em protocolo = Não</em>). Enquanto as condições não forem alteradas, a regra roda como sempre; alteradas e salvas, ela passa a rodar por elas (a coluna Regras de envio mostra o resumo). <em>Restaurar as condições do evento</em> volta ao original. Quem não é ADMINISTRADOR vê as condições, mas não as altera. As regras de Não Conformidades ganham o construtor numa próxima etapa.</li>'
    . '<li><strong>Regra personalizada</strong> (só o ADMINISTRADOR; botão <em>Nova regra personalizada</em> na barra): escolha a <em>fonte de dados</em> (Licenças, Ações de condicionantes, Documentos do fornecedor e do funcionário, Fornecedores, Funcionários, Requisitos legais, Planos de ação legais, Não conformidades e suas ações, Equipamentos) e monte as condições linha a linha: <em>campo</em>, <em>condição</em> (igual, diferente, menor, maior, contém, começa com, está na lista, não está na lista, está vazio…; nos campos de pessoa, grupo ou lista: está vazio / não está vazio) e <em>valor</em>, que pode ser <em>fixo</em>, <em>hoje ± dias</em> (ex.: data de validade menor ou igual a hoje + 30) ou <em>outro campo ± dias</em> (ex.: data final maior que a data de validade). '
    . 'Escolha se valem <em>todas</em> (E) ou <em>qualquer uma</em> (OU), quem recebe (campos de usuário, grupo ou lista da própria fonte e destinatários extras), o <em>prazo</em> (a data que define o "Uma vez") e os campos que aparecem no detalhe do e-mail. <em>Testar a regra</em> mostra quantos registros ela pega hoje e os primeiros, sem gravar nada.</li>'
    . '<li><strong>Eventos</strong>: o catálogo, com quem recebe por padrão, os valores padrão e se o evento está disponível nesta empresa.</li>'
    . '<li><strong>Histórico</strong>: quem incluiu, alterou, ligou, desligou ou excluiu cada regra, com o antes e o depois.</li></ul>';
$en = '<p><strong>E-mail rules</strong>: the e-mail notices of all modules in one place (NC reminders, rules brought from the previous system and new rules).</p>'
    . '<ul><li>Each person receives <em>one daily digest</em> with the notices of all rules that are on. Sending starts at the switch-over; until then nothing is sent.</li>'
    . '<li><strong>Rules</strong>: New, Edit (double click), Turn on/off, Preview and Delete (new rules only).</li>'
    . '<li><strong>Conditions</strong> (ADMINISTRATOR only): rules of Licenses, Supplier Homologation and Legal Requirements open in the builder with the conditions equivalent to the event; once changed and saved, the rule runs by them. "Restore the event conditions" goes back.</li>'
    . '<li><strong>Preview</strong>: who would receive it today (items, notices, people, missing e-mails). Nothing is sent.</li>'
    . '<li><strong>Events</strong>: the catalog. <strong>History</strong>: every change, before and after.</li></ul>';
$es = '<p><strong>Reglas de correo</strong>: los avisos por correo de todos los módulos en un solo lugar (recordatorios de NC, reglas del sistema anterior y reglas nuevas).</p>'
    . '<ul><li>Cada persona recibe <em>un resumen diario</em> con los avisos de todas las reglas activas. El envío empieza en la migración; hasta entonces no se envía nada.</li>'
    . '<li><strong>Reglas</strong>: Nuevo, Editar (doble clic), Activar/desactivar, Vista previa y Eliminar (solo reglas nuevas).</li>'
    . '<li><strong>Condiciones</strong> (solo el ADMINISTRADOR): las reglas de Licencias, Homologación y Requisitos Legales se abren en el constructor con las condiciones equivalentes al evento; al cambiarlas y guardar, la regla pasa a usarlas.</li>'
    . '<li><strong>Vista previa</strong>: quién recibiría hoy. No se envía nada.</li>'
    . '<li><strong>Eventos</strong>: el catálogo. <strong>Historial</strong>: cada cambio, antes y después.</li></ul>';
return ['administracao_emails_regras' => ['titulo' => ['pt' => 'Regras de e-mail', 'en' => 'E-mail rules', 'es' => 'Reglas de correo'], 'texto' => ['pt' => $pt, 'en' => $en, 'es' => $es]]];
