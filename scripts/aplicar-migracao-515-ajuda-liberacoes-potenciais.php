<?php
declare(strict_types=1);

/*
 * Migração 515 (15/12/2026): ajudas (universal, ajuda_transacoes), pt/en/es.
 * 1. SEGURANCA_LIBERACOES: texto refeito com as três ações já ligadas às telas (lg782/lg784): Baixar original (GED e documento
 *    assinado), Mudar permissões (Segurança › Permissões, ADM DA EMPRESA) e Excluir em massa (remover 5 ou mais vínculos).
 * 2. MODULOLEGAL_POTENCIAIS (análise de IA do requisito): trecho "ajuda-515" com o que cada aba sugere, o que acontece ao aprovar e
 *    quem aprova (pedido do usuário: as explicações das abas também na ajuda). Acrescentado uma vez.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-515-ajuda-liberacoes-potenciais.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '515', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$lib = [
    '<p>Ações críticas para as quais a empresa pode exigir <strong>liberação de um aprovador</strong>:</p><ul>'
    . '<li><strong>Baixar arquivo original</strong>: botão Baixar do visualizador e da lista de arquivos do GED (licenças, documentos, evidências e documentos de fornecedores) e o PDF do documento assinado. A cópia controlada continua livre.</li>'
    . '<li><strong>Mudar permissões</strong>: gravar alterações em Segurança › Permissões (feitas pelo ADM DA EMPRESA; a tela Perfil já é só do ADMINISTRADOR). A liberação vale para exatamente aquelas alterações.</li>'
    . '<li><strong>Excluir em massa</strong>: remover <strong>5 ou mais vínculos de uma vez</strong> — palavras-chave, unidades e atributos de treinamentos e infraestrutura; unidades, atividades, aspectos e demais relacionamentos dos documentos de controle. Até 4 continua direto.</li></ul>'
    . '<ul><li><strong>Configuração</strong>: ligue cada ação e escolha o aprovador (um por ação). Tudo começa desligado. Quem tem Editar nesta tela (ou o ADMINISTRADOR) configura.</li>'
    . '<li>Com a ação ligada, quem tenta fazê-la vê a janela <strong>Liberação necessária</strong>, escreve o motivo e envia o pedido. O aprovador recebe um alerta.</li>'
    . '<li><strong>Pedidos pendentes</strong>: o aprovador (ou o ADMINISTRADOR) abre o pedido (duplo clique ou botão da barra) e aprova ou recusa (a recusa pede uma observação). Quem pediu recebe um alerta e, aprovado, repete a ação.</li>'
    . '<li>A liberação vale <strong>uma vez</strong>, para aquela pessoa e aquele item, por <strong>24 horas</strong>; usada, vai para o <strong>Histórico</strong> como Usado.</li>'
    . '<li>O perfil ADMINISTRADOR e o próprio aprovador da ação não precisam pedir. O aprovador abre esta tela mesmo sem o menu no perfil.</li>'
    . '<li>Pedidos, decisões e configurações ficam na auditoria.</li></ul>',
    '<p>Critical actions for which the company may require an <strong>approver release</strong>:</p><ul>'
    . '<li><strong>Download original file</strong>: Download button in the viewer and in the document manager file list (licenses, documents, evidence and supplier documents) and the signed document PDF. The controlled copy stays free.</li>'
    . '<li><strong>Change permissions</strong>: saving changes in Security › Permissions (made by the company admin; the Profile screen is already ADMINISTRADOR-only). The release covers exactly those changes.</li>'
    . '<li><strong>Bulk delete</strong>: removing <strong>5 or more links at once</strong> — keywords, units and attributes of trainings and infrastructure; units, activities, aspects and other links of control documents. Up to 4 stays direct.</li></ul>'
    . '<ul><li><strong>Configuration</strong>: turn each action on and choose the approver (one per action). Everything starts off.</li>'
    . '<li>With the action on, whoever tries it sees the <strong>Release required</strong> window, writes the reason and sends the request. The approver gets an alert.</li>'
    . '<li><strong>Pending requests</strong>: the approver (or the ADMINISTRADOR) opens the request and approves or rejects it (rejecting requires a note). The requester gets an alert and, if approved, repeats the action.</li>'
    . '<li>The release is valid <strong>once</strong>, for that person and item, for <strong>24 hours</strong>; once used it goes to the <strong>History</strong> as Used.</li>'
    . '<li>The ADMINISTRADOR profile and the approver do not need to request. The approver opens this screen even without the menu in the profile.</li>'
    . '<li>Requests, decisions and settings are audited.</li></ul>',
    '<p>Acciones críticas para las que la empresa puede exigir <strong>liberación de un aprobador</strong>:</p><ul>'
    . '<li><strong>Descargar archivo original</strong>: botón Descargar del visor y de la lista de archivos del GED (licencias, documentos, evidencias y documentos de proveedores) y el PDF del documento firmado. La copia controlada sigue libre.</li>'
    . '<li><strong>Cambiar permisos</strong>: guardar cambios en Seguridad › Permisos (hechos por el ADM de la empresa; la pantalla Perfil ya es solo del ADMINISTRADOR). La liberación vale para exactamente esos cambios.</li>'
    . '<li><strong>Eliminar en masa</strong>: quitar <strong>5 o más vínculos a la vez</strong> — palabras clave, unidades y atributos de capacitaciones e infraestructura; unidades, actividades, aspectos y demás vínculos de los documentos de control. Hasta 4 sigue directo.</li></ul>'
    . '<ul><li><strong>Configuración</strong>: active cada acción y elija el aprobador (uno por acción). Todo empieza desactivado.</li>'
    . '<li>Con la acción activada, quien intenta hacerla ve la ventana <strong>Liberación necesaria</strong>, escribe el motivo y envía el pedido. El aprobador recibe una alerta.</li>'
    . '<li><strong>Pedidos pendientes</strong>: el aprobador (o el ADMINISTRADOR) abre el pedido y aprueba o rechaza (el rechazo pide una observación). Quien pidió recibe una alerta y, aprobado, repite la acción.</li>'
    . '<li>La liberación vale <strong>una vez</strong>, para esa persona y ese ítem, por <strong>24 horas</strong>; usada, queda en el <strong>Historial</strong> como Usado.</li>'
    . '<li>El perfil ADMINISTRADOR y el propio aprobador no necesitan pedir. El aprobador abre esta pantalla aunque no tenga el menú en el perfil.</li>'
    . '<li>Pedidos, decisiones y configuraciones quedan en la auditoría.</li></ul>',
];
$pot = [
    '<div data-ajuda="ajuda-515"><h6>O que cada aba sugere e o que acontece ao aprovar</h6><ul>'
    . '<li><strong>Licenças</strong> — licenças, autorizações, outorgas e alvarás exigidos da unidade. Aprovar abre a janela para criar uma licença nova ou vincular a licenças existentes; a licença fica ligada ao requisito e conta como evidência. Aprova quem aprova o pilar Licenças no perfil de atribuições.</li>'
    . '<li><strong>Medição e monitoramento</strong> — análises e medições periódicas (efluentes, emissões, ruído...). Aprovar cria o monitoramento e o liga à lei; depois defina periodicidade, responsável e medições. Aprova o pilar Medição e monitoramento.</li>'
    . '<li><strong>Treinamentos</strong> — capacitações exigidas dos trabalhadores. Aprovar cria o treinamento e o liga ao requisito; depois defina carga horária, validade e participantes. Aprova o pilar Treinamentos.</li>'
    . '<li><strong>Infraestrutura</strong> — instalações e equipamentos exigidos (bacia de contenção, sistema de incêndio...). Aprovar cria o item e o liga ao requisito; depois defina manutenções e responsáveis. Aprova o pilar Infraestrutura.</li>'
    . '<li><strong>Documentos</strong> — procedimentos, planos e programas exigidos (PGR, PGRS, plano de emergência...). Aprovar abre a janela para criar um documento novo ou vincular a um existente (dá para juntar outras sugestões no mesmo documento); entra como rascunho e conta como evidência. Aprova o pilar Controles.</li>'
    . '<li><strong>Influências</strong> — exigências a fornecedores ou terceiros e ações da empresa. Aprovar abre a janela para exigir um documento dos tipos de fornecedor na Homologação, criar uma tarefa ou só registrar. Aprova quem cuida da Homologação de fornecedores.</li>'
    . '<li>Quem aprova recebe um alerta quando a análise termina. O aviso no topo de cada aba e o botão de ajuda (?) da aba repetem essas regras.</li></ul></div>',
    '<div data-ajuda="ajuda-515"><h6>What each tab suggests and what happens on approval</h6><ul>'
    . '<li><strong>Licenses</strong> — licenses, permits, grants and authorizations required from the unit. Approving opens a window to create a new license or link existing ones; the license is linked to the requirement and counts as evidence. Approved by whoever approves the Licenses pillar in the assignment profile.</li>'
    . '<li><strong>Measurement and monitoring</strong> — periodic analyses and measurements (effluents, emissions, noise...). Approving creates the monitoring and links it to the law; then set frequency, owner and measurements. Approved by the Measurement and monitoring pillar.</li>'
    . '<li><strong>Trainings</strong> — trainings required from workers. Approving creates the training and links it to the requirement; then set workload, validity and participants. Approved by the Trainings pillar.</li>'
    . '<li><strong>Infrastructure</strong> — facilities and equipment required (containment basin, fire system...). Approving creates the item and links it to the requirement; then set maintenance and owners. Approved by the Infrastructure pillar.</li>'
    . '<li><strong>Documents</strong> — procedures, plans and programs required. Approving opens a window to create a new document or link an existing one (other suggestions can join the same document); it enters as a draft and counts as evidence. Approved by the Controls pillar.</li>'
    . '<li><strong>Influences</strong> — requirements on suppliers or third parties and company actions. Approving opens a window to require a document from supplier types in Supplier approval, create a task or only record it. Approved by whoever handles Supplier approval.</li>'
    . '<li>The approver gets an alert when the analysis finishes. The note at the top of each tab and the tab help button (?) repeat these rules.</li></ul></div>',
    '<div data-ajuda="ajuda-515"><h6>Qué sugiere cada pestaña y qué pasa al aprobar</h6><ul>'
    . '<li><strong>Licencias</strong> — licencias, autorizaciones, otorgamientos y permisos exigidos a la unidad. Aprobar abre la ventana para crear una licencia nueva o vincular existentes; la licencia queda vinculada al requisito y cuenta como evidencia. Aprueba quien aprueba el pilar Licencias en el perfil de atribuciones.</li>'
    . '<li><strong>Medición y monitoreo</strong> — análisis y mediciones periódicas (efluentes, emisiones, ruido...). Aprobar crea el monitoreo y lo vincula a la ley; luego defina periodicidad, responsable y mediciones. Aprueba el pilar Medición y monitoreo.</li>'
    . '<li><strong>Capacitaciones</strong> — capacitaciones exigidas a los trabajadores. Aprobar crea la capacitación y la vincula al requisito; luego defina carga horaria, validez y participantes. Aprueba el pilar Capacitaciones.</li>'
    . '<li><strong>Infraestructura</strong> — instalaciones y equipos exigidos (cubeto de contención, sistema contra incendio...). Aprobar crea el ítem y lo vincula al requisito; luego defina mantenimientos y responsables. Aprueba el pilar Infraestructura.</li>'
    . '<li><strong>Documentos</strong> — procedimientos, planes y programas exigidos. Aprobar abre la ventana para crear un documento nuevo o vincular uno existente (otras sugerencias pueden unirse al mismo documento); entra como borrador y cuenta como evidencia. Aprueba el pilar Controles.</li>'
    . '<li><strong>Influencias</strong> — exigencias a proveedores o terceros y acciones de la empresa. Aprobar abre la ventana para exigir un documento a los tipos de proveedor en Homologación, crear una tarea o solo registrar. Aprueba quien cuida la Homologación de proveedores.</li>'
    . '<li>Quien aprueba recibe una alerta cuando termina el análisis. El aviso en la parte superior de cada pestaña y el botón de ayuda (?) repiten estas reglas.</li></ul></div>',
];
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('tabela ajuda_transacoes não existe');
    $achar = static function (string $tr) use ($u): ?array { foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === $tr) return $r; } return null; };
    $chave = static function (array $a, string $tr): array { foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') return [$pk => $a[$pk]]; return ['transacao' => $tr]; };
    // 1
    $a = $achar('SEGURANCA_LIBERACOES');
    if (!$a) $rel['SEGURANCA_LIBERACOES'] = 'ajuda não existe (rode a 514)';
    elseif ($simular) $rel['SEGURANCA_LIBERACOES'] = 'texto será refeito';
    else { MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave($a, 'SEGURANCA_LIBERACOES'), ['texto_pt' => $lib[0], 'texto_en' => $lib[1], 'texto_es' => $lib[2]]); $rel['SEGURANCA_LIBERACOES'] = 'texto refeito'; }
    // 2
    $a = $achar('MODULOLEGAL_POTENCIAIS');
    if ($a && str_contains((string)($a['texto_pt'] ?? ''), 'ajuda-515')) $rel['MODULOLEGAL_POTENCIAIS'] = 'trecho já presente';
    elseif ($simular) $rel['MODULOLEGAL_POTENCIAIS'] = $a ? 'trecho será acrescentado' : 'ajuda será criada com o trecho';
    elseif ($a) { $d = []; foreach (['pt', 'en', 'es'] as $i => $lg) $d['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . $pot[$i]; MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave($a, 'MODULOLEGAL_POTENCIAIS'), $d); $rel['MODULOLEGAL_POTENCIAIS'] = 'trecho acrescentado'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'MODULOLEGAL_POTENCIAIS', 'titulo_pt' => 'Potenciais de gestão por IA', 'titulo_en' => 'AI management potentials', 'titulo_es' => 'Potenciales de gestión por IA', 'texto_pt' => $pot[0], 'texto_en' => $pot[1], 'texto_es' => $pot[2], 'ativo' => 1]); $rel['MODULOLEGAL_POTENCIAIS'] = 'ajuda criada com o trecho'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
