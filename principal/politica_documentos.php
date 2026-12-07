<?php
declare(strict_types=1);

/*
 * Política de documentos (migração 447) — aba de Configurações › Visualizador (setup_visualizador.php, quadro ?aba=1).
 * Uma regra por tipo de controle (e a regra padrão, para os tipos sem regra própria):
 *   classificação (Pública, Interna, Confidencial, Restrita — LGPD), assinatura obrigatória na NOVA VERSÃO e na REVISÃO PERIÓDICA,
 *   signatários (quem enviou, emitente, revisor, aprovador, responsáveis pelo documento ou uma pessoa), fluxo, prazo e leitura até o fim.
 * Só ADMINISTRADOR e ADM DA EMPRESA. Dados: api/politica_documentos.php. Também mostra o que a política fez por último.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorAssinatura.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
$admin = VisualizadorAssinatura::administrador();
$idioma = IdiomaService::idioma();
if (empty($_SESSION['politica_documentos_csrf'])) $_SESSION['politica_documentos_csrf'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['politica_documentos_csrf'];
session_write_close();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('politica_documentos.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
if (!$admin) { http_response_code(403); exit($h($x('so_admin', 'Só ADMINISTRADOR e ADM DA EMPRESA configuram a política de documentos.', 'Only ADMINISTRATOR and COMPANY ADMIN configure the document policy.', 'Solo ADMINISTRADOR y ADM DE LA EMPRESA configuran la política de documentos.'))); }
$T = [
    'intro' => $x('intro', 'Regras por tipo de controle do Controle de documentos. A regra Padrão vale para os tipos sem regra própria. Nenhum e-mail é enviado: os pedidos aparecem em Minhas pendências de quem assina.', 'Rules per control type of Document control. The Default rule applies to types without their own rule. No e-mail is sent: requests show up in the signers\' My pending items.', 'Reglas por tipo de control del Control de documentos. La regla Predeterminada vale para los tipos sin regla propia. No se envía ningún correo: los pedidos aparecen en Mis pendientes de quien firma.'),
    'nova' => $x('nova', 'Nova regra', 'New rule', 'Nueva regla'),
    'tipo' => $x('tipo', 'Tipo de controle', 'Control type', 'Tipo de control'),
    'padrao' => $x('padrao', 'Padrão (tipos sem regra própria)', 'Default (types without their own rule)', 'Predeterminada (tipos sin regla propia)'),
    'classe' => $x('classe', 'Classificação', 'Classification', 'Clasificación'),
    'PUBLICA' => $x('publica', 'Pública', 'Public', 'Pública'), 'INTERNA' => $x('interna', 'Interna', 'Internal', 'Interna'),
    'CONFIDENCIAL' => $x('confidencial', 'Confidencial', 'Confidential', 'Confidencial'), 'RESTRITA' => $x('restrita', 'Restrita (dados pessoais — LGPD)', 'Restricted (personal data — LGPD)', 'Restringida (datos personales — LGPD)'),
    'classe_d_PUBLICA' => $x('classe_d_publica', 'Sem restrição além das permissões de sempre.', 'No restriction beyond the usual permissions.', 'Sin restricción más allá de los permisos de siempre.'),
    'classe_d_INTERNA' => $x('classe_d_interna', 'Uso interno: as permissões de sempre (padrão).', 'Internal use: the usual permissions (default).', 'Uso interno: los permisos de siempre (predeterminado).'),
    'classe_d_CONFIDENCIAL' => $x('classe_d_confidencial', 'Leitura até o fim para assinar, marca d\'água com o nome de quem abre e o original só para ver (o PDF assinado sai pelo painel de assinaturas). ADMINISTRADOR, ADM DA EMPRESA e quem enviou ainda baixam.', 'Reading to the end to sign, watermark with the viewer\'s name and the original view-only (the signed PDF comes from the signatures panel). ADMINISTRATOR, COMPANY ADMIN and the uploader can still download.', 'Lectura hasta el final para firmar, marca de agua con el nombre de quien abre y el original solo para ver (el PDF firmado sale del panel de firmas). ADMINISTRADOR, ADM DE LA EMPRESA y quien subió aún descargan.'),
    'classe_d_RESTRITA' => $x('classe_d_restrita', 'Tudo da Confidencial e, além disso: só abrem o arquivo os responsáveis pelo documento, os signatários e ADMINISTRADOR / ADM DA EMPRESA; o conteúdo fica fora da pesquisa pelo sentido e o manifesto de assinaturas sai sem o IP.', 'Everything in Confidential plus: only the document owners, signers and ADMINISTRATOR / COMPANY ADMIN open the file; the content stays out of meaning search and the signature manifest has no IP.', 'Todo lo de Confidencial y además: solo abren el archivo los responsables del documento, los firmantes y ADMINISTRADOR / ADM DE LA EMPRESA; el contenido queda fuera de la búsqueda por sentido y el manifiesto de firmas sale sin IP.'),
    'ativo' => $x('ativo', 'Regra ligada', 'Rule on', 'Regla activa'),
    'g_nova' => $x('g_nova', 'Nova versão só vale depois de assinada', 'A new version only takes effect once signed', 'La nueva versión solo vale después de firmada'),
    'g_nova_d' => $x('g_nova_d', 'O arquivo enviado como NOVA VERSÃO fica "Em aprovação" e a versão atual continua vigente. Assinado por todos: a versão sobe e a distribuição de sempre acontece (obsoletos, avisos, leitura). Recusado ou cancelado: o arquivo fica marcado como reprovado.', 'A file uploaded as a NEW VERSION is "Awaiting approval" and the current version stays in force. Signed by all: the version goes up and the usual distribution happens (obsolete, notices, reading). Declined or cancelled: the file is marked as rejected.', 'El archivo enviado como NUEVA VERSIÓN queda "En aprobación" y la versión actual sigue vigente. Firmado por todos: la versión sube y ocurre la distribución de siempre (obsoletos, avisos, lectura). Rechazado o cancelado: el archivo queda marcado como reprobado.'),
    'g_rev' => $x('g_rev', 'Revisão periódica com assinatura', 'Periodic review with signature', 'Revisión periódica con firma'),
    'g_rev_d' => $x('g_rev_d', 'Perto da Data de vencimento do documento, o serviço pede aos signatários a assinatura de revisão da versão vigente (uma vez por vencimento). Concluída, a Data de vencimento passa para hoje + a validade.', 'Close to the document\'s Expiry date, the service asks the signers to sign the review of the current version (once per expiry). When completed, the Expiry date becomes today + the validity.', 'Cerca de la Fecha de vencimiento del documento, el servicio pide a los firmantes la firma de revisión de la versión vigente (una vez por vencimiento). Concluida, la Fecha de vencimiento pasa a hoy + la validez.'),
    'dias_antes' => $x('dias_antes', 'Pedir com quantos dias de antecedência', 'Request how many days before', 'Pedir con cuántos días de antelación'),
    'dias_antes_d' => $x('dias_antes_d', 'vazio = os Dias de reação do documento', 'empty = the document\'s Reaction days', 'vacío = los Días de reacción del documento'),
    'meses' => $x('meses', 'Nova validade (meses)', 'New validity (months)', 'Nueva validez (meses)'),
    'meses_d' => $x('meses_d', 'vazio = não muda a Data de vencimento', 'empty = Expiry date does not change', 'vacío = no cambia la Fecha de vencimiento'),
    'sigs' => $x('sigs', 'Signatários (na ordem)', 'Signers (in order)', 'Firmantes (en orden)'),
    'sigs_d' => $x('sigs_d', 'Emitente, Revisor e Aprovador são os campos do documento (pelo nome do usuário). Quem não for achado é pulado; sem nenhum signatário, a nova versão segue como antes e fica registrado.', 'Issuer, Reviewer and Approver are the document fields (by user name). Anyone not found is skipped; with no signer at all, the new version goes ahead as before and it is logged.', 'Emisor, Revisor y Aprobador son los campos del documento (por el nombre del usuario). Quien no se encuentre se omite; sin ningún firmante, la nueva versión sigue como antes y queda registrado.'),
    'add_sig' => $x('add_sig', 'Incluir signatário', 'Add signer', 'Incluir firmante'),
    'o_QUEM_ENVIOU' => $x('o_quem_enviou', 'Quem enviou o arquivo (na revisão: o Emitente)', 'Who uploaded the file (in reviews: the Issuer)', 'Quien subió el archivo (en la revisión: el Emisor)'),
    'o_EMITENTE' => $x('o_emitente', 'Emitente do documento', 'Document issuer', 'Emisor del documento'),
    'o_REVISOR' => $x('o_revisor', 'Revisor do documento', 'Document reviewer', 'Revisor del documento'),
    'o_APROVADOR' => $x('o_aprovador', 'Aprovador do documento', 'Document approver', 'Aprobador del documento'),
    'o_RESPONSAVEIS' => $x('o_responsaveis', 'Responsáveis pelo documento (todos)', 'Document owners (all)', 'Responsables del documento (todos)'),
    'o_USUARIO' => $x('o_usuario', 'Uma pessoa', 'A person', 'Una persona'),
    'ELABOROU' => $x('elaborou', 'Elaborou', 'Prepared', 'Elaboró'), 'REVISOU' => $x('revisou', 'Revisou', 'Reviewed', 'Revisó'),
    'APROVOU' => $x('aprovou', 'Aprovou', 'Approved', 'Aprobó'), 'CIENTE' => $x('ciente', 'Ciente', 'Acknowledged', 'Enterado'),
    'modo' => $x('modo', 'Fluxo', 'Flow', 'Flujo'), 'SEQUENCIAL' => $x('sequencial', 'Em sequência', 'In sequence', 'En secuencia'), 'PARALELO' => $x('paralelo', 'Em paralelo', 'In parallel', 'En paralelo'),
    'prazo' => $x('prazo', 'Prazo para assinar (dias)', 'Days to sign', 'Plazo para firmar (días)'),
    'leitura' => $x('leitura', 'Só assinar depois de chegar à última página', 'Sign only after reaching the last page', 'Firmar solo después de llegar a la última página'),
    'leitura_fixa' => $x('leitura_fixa', 'obrigatório em Confidencial e Restrita', 'mandatory for Confidential and Restricted', 'obligatorio en Confidencial y Restringida'),
    'salvar' => $x('salvar', 'Salvar regra', 'Save rule', 'Guardar regla'), 'excluir' => $x('excluir', 'Excluir regra', 'Delete rule', 'Eliminar regla'),
    'confirmar_excluir' => $x('confirmar_excluir', 'Excluir esta regra? Os pedidos já criados continuam.', 'Delete this rule? Requests already created stay.', '¿Eliminar esta regla? Los pedidos ya creados siguen.'),
    'sim' => $x('sim', 'Sim, excluir', 'Yes, delete', 'Sí, eliminar'), 'nao' => $x('nao', 'Não', 'No', 'No'),
    'sim_curto' => $x('sim_curto', 'Sim', 'Yes', 'Sí'), 'desligada' => $x('desligada', 'desligada', 'off', 'desactivada'),
    'escolha' => $x('escolha', 'Escolha uma regra à esquerda ou crie uma nova.', 'Choose a rule on the left or create a new one.', 'Elija una regla a la izquierda o cree una nueva.'),
    'vazio' => $x('vazio', 'Nenhuma regra: todos os documentos são Interna e sem assinatura obrigatória.', 'No rules: all documents are Internal with no mandatory signature.', 'Ninguna regla: todos los documentos son Interna y sin firma obligatoria.'),
    'historico' => $x('historico', 'O que a política fez por último', 'What the policy did lately', 'Lo que hizo la política últimamente'),
    'quando' => $x('quando', 'Quando', 'When', 'Cuándo'), 'acao' => $x('acao_col', 'Ação', 'Action', 'Acción'), 'documento' => $x('documento', 'Documento', 'Document', 'Documento'), 'resultado' => $x('resultado', 'Resultado', 'Result', 'Resultado'),
    'nada' => $x('nada', 'Nada ainda.', 'Nothing yet.', 'Nada aún.'), 'carregando' => $x('carregando', 'Carregando…', 'Loading…', 'Cargando…'),
    'erro' => $x('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.'),
    'pessoa' => $x('pessoa', 'Pessoa', 'Person', 'Persona'), 'papel' => $x('papel', 'Papel', 'Role', 'Rol'), 'remover' => $x('remover', 'Remover', 'Remove', 'Quitar'),
    'subir' => $x('subir', 'Subir', 'Move up', 'Subir'), 'descer' => $x('descer', 'Descer', 'Move down', 'Bajar'),
    'resumo_nova' => $x('resumo_nova', 'nova versão', 'new version', 'nueva versión'), 'resumo_rev' => $x('resumo_rev', 'revisão', 'review', 'revisión'),
    'a_NOVA_VERSAO_CONCLUIDO' => $x('a_nv_ok', 'Nova versão aprovada', 'New version approved', 'Nueva versión aprobada'),
    'a_NOVA_VERSAO_RECUSADO' => $x('a_nv_rec', 'Nova versão recusada', 'New version declined', 'Nueva versión rechazada'),
    'a_NOVA_VERSAO_CANCELADO' => $x('a_nv_can', 'Nova versão cancelada', 'New version cancelled', 'Nueva versión cancelada'),
    'a_REVISAO_CONCLUIDO' => $x('a_rev_ok', 'Revisão concluída', 'Review completed', 'Revisión concluida'),
    'a_REVISAO_RECUSADO' => $x('a_rev_rec', 'Revisão recusada', 'Review declined', 'Revisión rechazada'),
    'a_REVISAO_CANCELADO' => $x('a_rev_can', 'Revisão cancelada', 'Review cancelled', 'Revisión cancelada'),
    'a_REVISAO_PEDIDA' => $x('a_rev_ped', 'Revisão pedida', 'Review requested', 'Revisión pedida'),
    'a_REVISAO_SEM_ARQUIVO' => $x('a_rev_sa', 'Revisão sem arquivo vigente', 'Review with no current file', 'Revisión sin archivo vigente'),
    'a_REVISAO_SEM_SIGNATARIOS' => $x('a_rev_ss', 'Revisão sem signatários', 'Review with no signers', 'Revisión sin firmantes'),
    // Migração 448: áreas
    'area_CONTROLES' => $x('area_controles', 'Controle de documentos', 'Document control', 'Control de documentos'),
    'area_LICENCAS' => $x('area_licencas', 'Licenças', 'Licenses', 'Licencias'),
    'area_TREINAMENTOS' => $x('area_treinamentos', 'Treinamentos', 'Trainings', 'Capacitaciones'),
    'area_NC' => $x('area_nc', 'Não conformidades', 'Nonconformities', 'No conformidades'),
    'intro_LICENCAS' => $x('intro_licencas', 'Licença nova ou renovada (arquivo enviado na licença): os responsáveis da licença recebem o pedido para assinar como Ciente. Regra por tipo documental da licença; a Padrão vale para os tipos sem regra própria.', 'New or renewed license (file uploaded to the license): the license owners get a request to sign as Acknowledged. Rule per license document type; the Default applies to types without their own rule.', 'Licencia nueva o renovada (archivo subido a la licencia): los responsables de la licencia reciben el pedido para firmar como Enterado. Regla por tipo documental de la licencia; la Predeterminada vale para los tipos sin regla propia.'),
    'intro_TREINAMENTOS' => $x('intro_treinamentos', 'Arquivo enviado no treinamento (lista de presença, material): quem enviou assina como Elaborou; os responsáveis do treinamento e os responsáveis dos participantes (quando são usuários do portal) assinam como Ciente. Regra por tipo de treinamento.', 'File uploaded to a training (attendance list, material): the uploader signs as Prepared; the training owners and the participants\' responsible users sign as Acknowledged. Rule per training type.', 'Archivo subido a la capacitación (lista de asistencia, material): quien subió firma como Elaboró; los responsables de la capacitación y los responsables de los participantes (cuando son usuarios del portal) firman como Enterado. Regla por tipo de capacitación.'),
    'intro_NC' => $x('intro_nc', 'Não conformidade finalizada: o relatório final em PDF vai para os anexos da ocorrência e o gestor recebe o pedido para assinar como Aprovou. Regra por tipo de não conformidade.', 'Nonconformity finalized: the final PDF report goes to the occurrence attachments and the manager gets a request to sign as Approved. Rule per nonconformity type.', 'No conformidad finalizada: el informe final en PDF va a los adjuntos de la ocurrencia y el gestor recibe el pedido para firmar como Aprobó. Regla por tipo de no conformidad.'),
    'tipo_LICENCAS' => $x('tipo_licencas', 'Tipo documental da licença', 'License document type', 'Tipo documental de la licencia'),
    'tipo_TREINAMENTOS' => $x('tipo_treinamentos', 'Tipo de treinamento', 'Training type', 'Tipo de capacitación'),
    'tipo_NC' => $x('tipo_nc', 'Tipo de não conformidade', 'Nonconformity type', 'Tipo de no conformidad'),
    'g_LICENCAS' => $x('g_licencas', 'Pedir ciência na licença nova ou renovada', 'Ask for acknowledgment on new or renewed license', 'Pedir enterado en licencia nueva o renovada'),
    'g_TREINAMENTOS' => $x('g_treinamentos', 'Pedir assinatura do arquivo enviado no treinamento', 'Ask for signature of the file uploaded to the training', 'Pedir firma del archivo subido a la capacitación'),
    'g_NC' => $x('g_nc', 'Relatório final assinado ao finalizar a NC', 'Signed final report when the NC is finalized', 'Informe final firmado al finalizar la NC'),
    'sigs_d_area' => $x('sigs_d_area', 'Quem não for achado é pulado; sem nenhum signatário, nada é pedido e fica registrado no histórico abaixo.', 'Anyone not found is skipped; with no signer, nothing is requested and it is logged below.', 'Quien no se encuentre se omite; sin ningún firmante, no se pide nada y queda registrado abajo.'),
    'o_RESPONSAVEIS_LICENCAS' => $x('o_resp_lic', 'Responsáveis da licença (todos)', 'License owners (all)', 'Responsables de la licencia (todos)'),
    'o_RESPONSAVEIS_TREINAMENTOS' => $x('o_resp_tr', 'Responsáveis do treinamento (todos)', 'Training owners (all)', 'Responsables de la capacitación (todos)'),
    'o_RESP_PARTICIPANTES' => $x('o_resp_part', 'Responsáveis dos participantes (usuários)', 'Participants\' responsible users', 'Responsables de los participantes (usuarios)'),
    'o_GESTOR' => $x('o_gestor', 'Gestor da NC', 'NC manager', 'Gestor de la NC'),
    'o_RESPONSAVEL' => $x('o_responsavel', 'Responsável da NC', 'NC owner', 'Responsable de la NC'),
    'o_EMITENTE_NC' => $x('o_emitente_nc', 'Emitente da NC', 'NC issuer', 'Emisor de la NC'),
    'o_QUEM_ENVIOU_AREA' => $x('o_quem_enviou_area', 'Quem enviou o arquivo', 'Who uploaded the file', 'Quien subió el archivo'),
    'a_LICENCAS_PEDIDO' => $x('a_lic_ped', 'Licença: ciência pedida', 'License: acknowledgment requested', 'Licencia: enterado pedido'),
    'a_TREINAMENTOS_PEDIDO' => $x('a_tr_ped', 'Treinamento: assinatura pedida', 'Training: signature requested', 'Capacitación: firma pedida'),
    'a_NC_PEDIDO' => $x('a_nc_ped', 'NC: relatório final para assinar', 'NC: final report to sign', 'NC: informe final para firmar'),
    'a_LICENCAS_SEM_SIGNATARIOS' => $x('a_lic_ss', 'Licença sem signatários', 'License with no signers', 'Licencia sin firmantes'),
    'a_TREINAMENTOS_SEM_SIGNATARIOS' => $x('a_tr_ss', 'Treinamento sem signatários', 'Training with no signers', 'Capacitación sin firmantes'),
    'a_NC_SEM_SIGNATARIOS' => $x('a_nc_ss', 'NC sem signatários', 'NC with no signers', 'NC sin firmantes'),
    'a_SEM_SIGNATARIOS' => $x('a_sem_sig', 'Nova versão sem signatários (seguiu como antes)', 'New version with no signers (went ahead as before)', 'Nueva versión sin firmantes (siguió como antes)'),
];
?><!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Política de documentos</title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<link rel="stylesheet" href="../assets/css/design-system.css?v=3">
<style>
body { background: transparent; font-size: 12.5px; }
.pd { padding: 4px 2px 12px; }
.pd-intro { color: var(--gp-text, #062143); margin: 0 0 10px; }
.pd-dupla { display: grid; grid-template-columns: minmax(260px, 340px) 1fr; gap: 12px; align-items: start; }
.pd-lista { background: #fff; border: 1px solid var(--gp-border, #e1e1d8); border-radius: 8px; overflow: hidden; }
.pd-lista-barra { padding: 8px; border-bottom: 1px solid var(--gp-page, #f0f0e8); }
.pd-regra { padding: 8px 10px; border-bottom: 1px solid var(--gp-page, #f0f0e8); cursor: pointer; }
.pd-regra:hover, .pd-regra.ativa { background: var(--gp-page, #f0f0e8); }
.pd-regra b { display: block; color: var(--gp-text, #062143); }
.pd-regra small { color: var(--gp-muted, #5f6878); }
.pd-tag { display: inline-block; font-size: 10.5px; padding: 0 6px; border-radius: 8px; margin-right: 3px; background: var(--gp-page, #f0f0e8); color: var(--gp-primary, #062143); }
.pd-tag-CONFIDENCIAL { background: #fff3cd; color: #7a5300; } .pd-tag-RESTRITA { background: #fde2e1; color: #9a1c1c; } .pd-tag-PUBLICA { background: #e0ecff; color: #1a3d7c; }
.pd-editor { background: #fff; border: 1px solid var(--gp-border, #e1e1d8); border-radius: 8px; padding: 12px 14px; }
.pd-editor h3 { font-size: 14px; margin: 0 0 8px; color: var(--gp-text, #062143); }
.pd-campo { margin-bottom: 10px; }
.pd-campo > label { font-weight: 600; display: block; margin-bottom: 3px; }
.pd-dica { color: var(--gp-muted, #5f6878); font-size: 11.5px; margin-top: 2px; }
.pd-gatilho { border: 1px solid var(--gp-border, #e1e1d8); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; }
.pd-linha { display: flex; gap: 10px; flex-wrap: wrap; }
.pd-linha > div { flex: 1 1 160px; }
.pd-sig { display: grid; grid-template-columns: 26px 1fr 1fr 120px auto; gap: 6px; align-items: center; margin-bottom: 4px; }
.pd-sig .pd-ordem { text-align: center; font-weight: 600; color: var(--gp-primary, #062143); }
.pd-hist { margin-top: 14px; background: #fff; border: 1px solid var(--gp-border, #e1e1d8); border-radius: 8px; padding: 8px 10px; }
.pd-hist table { width: 100%; font-size: 11.5px; } .pd-hist th { color: var(--gp-text, #062143); } .pd-hist td, .pd-hist th { padding: 3px 6px; border-bottom: 1px solid var(--gp-page, #f0f0e8); vertical-align: top; }
.pd-msg { margin: 6px 0; }
.pd-areas { display: flex; gap: 4px; flex-wrap: wrap; margin-bottom: 8px; border-bottom: 1px solid var(--gp-border, #e1e1d8); }
.pd-areas button { border: 1px solid transparent; border-bottom: 0; background: none; padding: 5px 12px; border-radius: 6px 6px 0 0; color: var(--gp-text, #062143); font-size: 12.5px; }
.pd-areas button.ativa { background: #fff; border-color: var(--gp-border, #e1e1d8); color: var(--gp-text, #062143); font-weight: 600; margin-bottom: -1px; }
@media (max-width: 900px) { .pd-dupla { grid-template-columns: 1fr; } .pd-sig { grid-template-columns: 22px 1fr; } }
</style>
</head>
<body>
<div class="pd">
    <div class="pd-areas" data-pd-areas role="tablist" hidden></div>
    <p class="pd-intro" data-pd-intro><?= $h($T['intro']) ?></p>
    <div class="alert py-1 px-2 pd-msg" data-pd-msg hidden></div>
    <div class="pd-dupla">
        <div class="pd-lista">
            <div class="pd-lista-barra"><button type="button" class="btn btn-sm btn-success" data-pd-nova><i class="bi bi-plus-lg"></i> <?= $h($T['nova']) ?></button></div>
            <div data-pd-regras><div class="pd-regra"><?= $h($T['carregando']) ?></div></div>
        </div>
        <div class="pd-editor" data-pd-editor><p class="text-muted m-0"><?= $h($T['escolha']) ?></p></div>
    </div>
    <div class="pd-hist">
        <b><?= $h($T['historico']) ?></b>
        <table><thead><tr><th><?= $h($T['quando']) ?></th><th><?= $h($T['acao']) ?></th><th><?= $h($T['documento']) ?></th><th><?= $h($T['resultado']) ?></th></tr></thead><tbody data-pd-hist></tbody></table>
    </div>
</div>
<script>window.PD = <?= json_encode(['api' => 'api/politica_documentos.php', 'csrf' => $csrf, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/js/politica-documentos.js?v=2"></script>
</body>
</html>
