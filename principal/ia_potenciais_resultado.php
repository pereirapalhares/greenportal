<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }

$env = [];
foreach (file(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
    [$key, $value] = explode('=', $line, 2);
    $env[trim($key)] = trim(trim($value), "\"'");
}
$dsn = static fn(string $database): string => 'mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';dbname=' . $database . ';charset=utf8mb4';
$database = (string)($_SESSION['tenant']['banco_dados'] ?? ($env['GPT_DB_DATABASE'] ?? 'gmodelo_dbp'));
$pdo = new PDO($dsn($database), $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { header('Location: ../index.php?erro=sessao_expirada'); exit; }

$permission = PermissaoTransacao::obter('MODULOLEGAL_POTENCIAIS');
// Migração 467 (09/12/2026): quem aprova o pilar no perfil de atribuições e recebeu o encaminhamento abre o resultado e decide
// os potenciais do seu pilar, mesmo sem a permissão da tela Potenciais IA
require_once dirname(__DIR__) . '/classes/IaPotencialEncaminhamento.php';
$encTipos = IaPotencialEncaminhamento::tipos($pdo, (int)($_GET['id'] ?? $_GET['codsolicitacao'] ?? $_POST['id'] ?? $_POST['codsolicitacao'] ?? 0), (int)($_SESSION['usuario']['codusuario'] ?? 0));
if (!$permission['pode_visualizar'] && !$encTipos) { http_response_code(403); exit('Acesso nao autorizado.'); }
$uid = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$idioma = in_array((string)($_SESSION['idioma'] ?? 'pt'), ['pt', 'en', 'es'], true) ? (string)$_SESSION['idioma'] : 'pt';
$id = (int)($_GET['id'] ?? $_GET['codsolicitacao'] ?? $_POST['id'] ?? $_POST['codsolicitacao'] ?? 0);
$json = static fn(mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$call = static function (PDO $connection, string $sql, array $params = []): array {
    $statement = $connection->prepare($sql);
    $statement->execute($params);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    $statement->closeCursor();
    return $rows;
};
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$date = static function (mixed $value) use ($idioma): string {
    if (!$value) return '—';
    try { return (new DateTime((string)$value))->format($idioma === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i'); }
    catch (Throwable) { return (string)$value; }
};
$statusLabel = static function (mixed $value) use ($idioma): string {
    $map = [
        'PENDENTE' => ['pt' => 'Pendente', 'en' => 'Pending', 'es' => 'Pendiente'],
        'PROCESSANDO' => ['pt' => 'Processando', 'en' => 'Processing', 'es' => 'Procesando'],
        'CONCLUIDA' => ['pt' => 'Concluída', 'en' => 'Completed', 'es' => 'Concluida'],
        'ERRO' => ['pt' => 'Erro', 'en' => 'Error', 'es' => 'Error'],
        'CANCELADA' => ['pt' => 'Cancelada', 'en' => 'Cancelled', 'es' => 'Cancelada'],
        'SUGERIDO' => ['pt' => 'Sugerido', 'en' => 'Suggested', 'es' => 'Sugerido'],
        'APROVADO' => ['pt' => 'Aprovado', 'en' => 'Approved', 'es' => 'Aprobado'],
        'REJEITADO' => ['pt' => 'Rejeitado', 'en' => 'Rejected', 'es' => 'Rechazado'],
    ];
    $key = strtoupper((string)$value);
    return $map[$key][$idioma] ?? ($key ?: '—');
};
$statusClass = static function (mixed $value): string {
    return match (strtoupper((string)$value)) {
        'CONCLUIDA', 'APROVADO' => 'text-bg-success',
        'ERRO', 'REJEITADO' => 'text-bg-danger',
        'PROCESSANDO' => 'text-bg-primary',
        'PENDENTE' => 'text-bg-warning',
        default => 'text-bg-secondary',
    };
};

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'validar') {
    try {
        $potentialId = (int)($_POST['codpotencial'] ?? 0);
        if (!$permission['pode_editar']) {
            $tp = $call($pdo, 'SELECT tipo_potencial FROM vw_ml_potenciais_grid WHERE codpotencial = :p AND codsolicitacao = :s LIMIT 1', ['p' => $potentialId, 's' => $id]);
            if (!$tp || !in_array(strtoupper((string)$tp[0]['tipo_potencial']), $encTipos, true)) throw new RuntimeException('Seu perfil não possui permissão para validar potenciais.');
        }
        $newStatus = strtoupper((string)($_POST['status'] ?? ''));
        if (!$potentialId || !in_array($newStatus, ['APROVADO', 'REJEITADO'], true)) throw new RuntimeException('Dados de validação inválidos.');
        $call($pdo, 'CALL sp_ia_potencial_validar(:potencial,:usuario,:status)', ['potencial' => $potentialId, 'usuario' => $uid, 'status' => $newStatus]);
        $message = 'Potencial atualizado com sucesso.';
    } catch (Throwable $exception) { $error = $exception->getMessage(); }
}

$requestRows = $call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', [
    'tabela' => 'vw_ml_potenciais_solicitacoes_grid',
    'filtros' => $json(['codsolicitacao' => ['value' => (string)$id, 'exact' => true]]),
]);
$req = $requestRows[0] ?? null;
// Quem pode abrir: quem pediu a análise e, como no calendário de pendências, quem tem o solicitante na equipe
// (ADM DA EMPRESA = todos os usuários; os demais = subordinados em todos os níveis) — PainelLateralService::equipe()
require_once dirname(__DIR__) . '/classes/PainelLateralService.php';
$requestOwner = (int)($req['codusuario'] ?? 0);
if ($req && !$encTipos && !PainelLateralService::podeVer($pdo, $uid, $requestOwner)) $req = null;
if (!$req) { http_response_code(404); exit('Solicitação não encontrada.'); }
$requestDetailRows = $call($pdo, 'SELECT codsolicitacao,codusuario,contexto_json,status,solicitada_em,iniciada_em,concluida_em,processador,erro FROM vw_ml_potenciais_solicitacoes WHERE codsolicitacao = :id AND codusuario = :usuario LIMIT 1', ['id' => $id, 'usuario' => $requestOwner]);
$requestDetail = $requestDetailRows[0] ?? $req;
$context = json_decode((string)($requestDetail['contexto_json'] ?? ''), true);
$context = is_array($context) ? $context : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_new_analysis') {
    try {
        $rowsRequest = $call($pdo, 'CALL sp_ia_potencial_solicitar_com_alerta(:usuario,:idioma,:contexto,:linkstatus)', ['usuario' => $uid, 'idioma' => $idioma, 'contexto' => $json($context), 'linkstatus' => '/principal/ia_potenciais_resultado.php?codsolicitacao={CODSOLICITACAO}']);
        $requestId = (int)($rowsRequest[0]['codsolicitacao'] ?? 0);
        if ($requestId <= 0) throw new RuntimeException('Não foi possível registrar a nova solicitação.');
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'codsolicitacao' => $requestId, 'message' => 'Nova análise solicitada.'], JSON_UNESCAPED_UNICODE); exit;
    } catch (Throwable $exception) { http_response_code(409); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'message' => $exception->getMessage()], JSON_UNESCAPED_UNICODE); exit; }
}
$companyRows = $call($pdo, 'SELECT dscempresa FROM vw_mm_empresa_nome WHERE codempresa = :id LIMIT 1', ['id' => (int)($context['CODEMPRESA'] ?? 0)]);
$companyName = (string)($companyRows[0]['dscempresa'] ?? '');
$rows = $call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)', [
    'tabela' => 'vw_ml_potenciais_grid',
    'filtros' => $json(['codsolicitacao' => $id]),
]);
// 07/12/2026: quantidade de potenciais em cada aba (0 quando não há); Documentos = CONTROLE (ia_potenciais_documentos.php)
// 08/12/2026: abas Influências (INFLUENCIA) e Outros (tipo que a tela não conhece; a aba só aparece quando há algum)
$tabCounts = ['license' => 0, 'monitoring' => 0, 'training' => 0, 'infrastructure' => 0, 'documents' => 0, 'influence' => 0, 'others' => 0];
$tabTipos = ['LICENCA' => 'license', 'MONITORAMENTO' => 'monitoring', 'TREINAMENTO' => 'training', 'INFRAESTRUTURA' => 'infrastructure', 'CONTROLE' => 'documents', 'INFLUENCIA' => 'influence'];
foreach ($rows as $tabRow) { if ((int)($tabRow['codsolicitacao'] ?? 0) !== (int)$id) continue; $tabKey = $tabTipos[strtoupper((string)($tabRow['tipo_potencial'] ?? ''))] ?? 'others'; $tabCounts[$tabKey]++; }
$tabTotal = array_sum($tabCounts);
$contextValue = static function (array $source, array $keys, string $fallback = '—'): string {
    foreach ($keys as $key) if (array_key_exists($key, $source) && trim((string)$source[$key]) !== '') return (string)$source[$key];
    return $fallback;
};
$requestUser = $contextValue($requestDetail, ['codusuario'], (string)$uid);
if ((int)$requestUser === $uid) $requestUser = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['login'] ?? $requestUser);
$legalCode = trim((string)($context['CODIGO'] ?? ''));
$analysisSubject = $legalCode !== ''
    ? ($idioma === 'en' ? 'Legal requirement - ' . $legalCode : ($idioma === 'es' ? 'Requisito legal - ' . $legalCode : 'Requisito legal - ' . $legalCode))
    : ($idioma === 'en' ? 'AI potential analysis result' : ($idioma === 'es' ? 'Resultado del análisis de potenciales por IA' : 'Resultado da análise de potenciais por IA'));
$title = $analysisSubject;
$title = $idioma === 'en' ? 'AI potential analysis result' : ($idioma === 'es' ? 'Resultado del análisis de potenciales por IA' : 'Resultado da análise de potenciais por IA');
$title = $analysisSubject;
$labels = [
    'origin' => $idioma === 'en' ? 'Analysis origin' : ($idioma === 'es' ? 'Origen del análisis' : 'Origem da análise'),
    'legal' => $idioma === 'en' ? 'Legal requirement' : ($idioma === 'es' ? 'Requisito legal' : 'Requisito legal'),
    'code' => $idioma === 'en' ? 'Legislation code' : ($idioma === 'es' ? 'Código de legislación' : 'Código da legislação'),
    'unit' => $idioma === 'en' ? 'Unit / company' : ($idioma === 'es' ? 'Unidad / empresa' : 'Unidade / empresa'),
    'context' => $idioma === 'en' ? 'Context sent to AI' : ($idioma === 'es' ? 'Contexto enviado a la IA' : 'Contexto enviado à IA'),
    'request' => $idioma === 'en' ? 'Request tracking' : ($idioma === 'es' ? 'Seguimiento de la solicitud' : 'Acompanhamento da solicitação'),
    'requestedBy' => $idioma === 'en' ? 'Requested by' : ($idioma === 'es' ? 'Solicitada por' : 'Solicitada por'),
    'requestedAt' => $idioma === 'en' ? 'Requested at' : ($idioma === 'es' ? 'Solicitada en' : 'Solicitada em'),
    'status' => $idioma === 'en' ? 'Status' : ($idioma === 'es' ? 'Estado' : 'Status'),
    'processor' => $idioma === 'en' ? 'Processor' : ($idioma === 'es' ? 'Procesador' : 'Processador'),
    'potentials' => $idioma === 'en' ? 'Generated potentials' : ($idioma === 'es' ? 'Potenciales generados' : 'Potenciais gerados'),
    'search' => $idioma === 'en' ? 'Search in potentials' : ($idioma === 'es' ? 'Buscar en potenciales' : 'Buscar nos potenciais'),
    'allStatuses' => $idioma === 'en' ? 'All statuses' : ($idioma === 'es' ? 'Todos los estados' : 'Todos os status'),
    'type' => $idioma === 'en' ? 'Type' : ($idioma === 'es' ? 'Tipo' : 'Tipo'),
    'potentialTitle' => $idioma === 'en' ? 'Title' : ($idioma === 'es' ? 'Título' : 'Título'),
    'description' => $idioma === 'en' ? 'Description' : ($idioma === 'es' ? 'Descripción' : 'Descrição'),
    'justification' => $idioma === 'en' ? 'Justification' : ($idioma === 'es' ? 'Justificación' : 'Justificativa'),
    'confidence' => $idioma === 'en' ? 'Confidence' : ($idioma === 'es' ? 'Confianza' : 'Confiança'),
    'actions' => $idioma === 'en' ? 'Actions' : ($idioma === 'es' ? 'Acciones' : 'Ações'),
    'approve' => $idioma === 'en' ? 'Approve' : ($idioma === 'es' ? 'Aprobar' : 'Aprovar'),
    'reject' => $idioma === 'en' ? 'Reject' : ($idioma === 'es' ? 'Rechazar' : 'Rejeitar'),
    'empty' => $idioma === 'en' ? 'No potentials found for this request.' : ($idioma === 'es' ? 'No se encontraron potenciales para esta solicitud.' : 'Nenhum potencial encontrado para esta solicitação.'),
    'filteredEmpty' => $idioma === 'en' ? 'No potential matches the current filters.' : ($idioma === 'es' ? 'Ningún potencial coincide con los filtros actuales.' : 'Nenhum potencial corresponde aos filtros atuais.'),
    'reload' => $idioma === 'en' ? 'Refresh' : ($idioma === 'es' ? 'Actualizar' : 'Recarregar'),
    'help' => $idioma === 'en' ? 'Help' : ($idioma === 'es' ? 'Ayuda' : 'Ajuda'),
    'contextUnavailable' => $idioma === 'en' ? 'Context unavailable.' : ($idioma === 'es' ? 'Contexto no disponible.' : 'Contexto indisponível.'),
    'confirmApprove' => $idioma === 'en' ? 'Approve this potential?' : ($idioma === 'es' ? '¿Aprobar este potencial?' : 'Aprovar este potencial?'),
    'requestNo' => $idioma === 'en' ? 'Request' : ($idioma === 'es' ? 'Solicitud' : 'Solicitação'),
    'newAnalysis' => $idioma === 'en' ? 'Request new analysis' : ($idioma === 'es' ? 'Solicitar nuevo análisis' : 'Solicitar nova análise'),
    'actionsAria' => $idioma === 'en' ? 'Potential actions' : ($idioma === 'es' ? 'Acciones de los potenciales' : 'Ações dos potenciais'),
    'selection' => $idioma === 'en' ? 'Selection' : ($idioma === 'es' ? 'Selección' : 'Seleção'),
    'selectPotential' => $idioma === 'en' ? 'Select potential' : ($idioma === 'es' ? 'Seleccionar potencial' : 'Selecionar potencial'),
    'loading' => $idioma === 'en' ? 'Loading...' : ($idioma === 'es' ? 'Cargando...' : 'Carregando...'),
    'selectRow' => $idioma === 'en' ? 'Select the row' : ($idioma === 'es' ? 'Seleccione la línea' : 'Selecione a linha'),
    'pageOf' => $idioma === 'en' ? 'Page {page} of {pages}' : ($idioma === 'es' ? 'Página {page} de {pages}' : 'Página {page} de {pages}'),
    'records' => $idioma === 'en' ? '{count} record(s)' : ($idioma === 'es' ? '{count} registro(s)' : '{count} registro(s)'),
    'confirmReject' => $idioma === 'en' ? 'Reject this potential?' : ($idioma === 'es' ? '¿Rechazar este potencial?' : 'Rejeitar este potencial?'),
];
$categoryLabels = $idioma === 'en' ? ['license' => 'Licenses', 'monitoring' => 'Measurement and Monitoring', 'training' => 'Training', 'infrastructure' => 'Infrastructure', 'documents' => 'Documents'] : ($idioma === 'es' ? ['license' => 'Licencias', 'monitoring' => 'Medición y Monitoreo', 'training' => 'Capacitaciones', 'infrastructure' => 'Infraestructura', 'documents' => 'Documentos'] : ['license' => 'Licenças', 'monitoring' => 'Medição e Monitoramento', 'training' => 'Treinamentos', 'infrastructure' => 'Infraestrutura', 'documents' => 'Documentos']);
$categoryLabels += $idioma === 'en' ? ['influence' => 'Influences', 'others' => 'Others'] : ($idioma === 'es' ? ['influence' => 'Influencias', 'others' => 'Otros'] : ['influence' => 'Influências', 'others' => 'Outros']);
// 08/12/2026: "?" em cada aba — o que a IA faz, o que aparece, o que acontece ao aprovar ou rejeitar e onde o item é tratado
// depois (conforme sp_ia_potencial_validar e sp_ia_potencial_aprovar_destino). PT/EN/ES.
$AJ = [
 'comum' => [
  'pt' => ['ia' => 'O que a IA faz nesta aba', 'mostra' => 'O que aparece', 'aprovar' => 'Ao aprovar', 'onde' => 'Onde o item é tratado depois', 'rejeitar' => 'Ao rejeitar', 'fechar' => 'Fechar', 'dica' => 'Como funciona esta aba',
    'rej' => 'O potencial fica com o status Rejeitado e nada é criado. Ele continua nesta lista (filtre por status) como histórico da decisão.',
    'base' => 'A IA lê o requisito legal desta solicitação (código, assunto, artigos, o texto do padrão e o nível de controle) e os dados da unidade, e sugere o que a empresa precisa ter para cumprir a lei. Cada sugestão é um <b>potencial</b>, com título, descrição, justificativa e a confiança da IA (0 a 100%). Nada é feito sozinho: tudo espera a sua aprovação.'],
  'en' => ['ia' => 'What the AI does in this tab', 'mostra' => 'What is shown', 'aprovar' => 'When you approve', 'onde' => 'Where the item is handled next', 'rejeitar' => 'When you reject', 'fechar' => 'Close', 'dica' => 'How this tab works',
    'rej' => 'The potential gets the status Rejected and nothing is created. It stays in this list (filter by status) as a record of the decision.',
    'base' => 'The AI reads the legal requirement of this request (code, subject, articles, standard text and control level) and the unit data, and suggests what the company needs to comply with the law. Each suggestion is a <b>potential</b>, with title, description, justification and the AI confidence (0 to 100%). Nothing happens automatically: everything waits for your approval.'],
  'es' => ['ia' => 'Qué hace la IA en esta pestaña', 'mostra' => 'Qué aparece', 'aprovar' => 'Al aprobar', 'onde' => 'Dónde se trata el ítem después', 'rejeitar' => 'Al rechazar', 'fechar' => 'Cerrar', 'dica' => 'Cómo funciona esta pestaña',
    'rej' => 'El potencial queda con el estado Rechazado y no se crea nada. Sigue en esta lista (filtre por estado) como historial de la decisión.',
    'base' => 'La IA lee el requisito legal de esta solicitud (código, asunto, artículos, texto del estándar y nivel de control) y los datos de la unidad, y sugiere lo que la empresa necesita para cumplir la ley. Cada sugerencia es un <b>potencial</b>, con título, descripción, justificación y la confianza de la IA (0 a 100%). Nada se hace solo: todo espera su aprobación.'],
 ],
 'license' => [
  'pt' => ['ia' => 'Procura no requisito obrigações de <b>licença, autorização, outorga, alvará ou registro</b> que a empresa precisa ter e manter válida (ex.: licença de operação, outorga de captação de água).',
    'mostra' => 'Cada licença sugerida, com a descrição e a justificativa (o trecho da obrigação que levou à sugestão).',
    'aprovar' => 'Abre a janela de destino. Você escolhe: <b>criar uma licença nova</b> (com o título da sugestão, a unidade do requisito, o tipo de documento que você escolher e a descrição/justificativa nas observações) ou <b>vincular a uma ou mais licenças que já existem</b> (a lista mostra as da unidade e marca as que já estão ligadas ao requisito). Nos dois casos o requisito passa a ter a licença associada, e ela conta como evidência na situação do requisito.',
    'onde' => 'Na tela <b>Licenças</b>: complete número, órgão, validade, data de reação, responsável, condicionantes e anexe o documento. No requisito, ela aparece no botão Licenças (grupo Associações) e na seta de Relacionamentos.'],
  'en' => ['ia' => 'Looks in the requirement for obligations of <b>license, permit, grant or registration</b> that the company must have and keep valid (e.g., operating license, water use grant).',
    'mostra' => 'Each suggested license, with description and justification (the obligation that led to the suggestion).',
    'aprovar' => 'Opens the destination window. You choose: <b>create a new license</b> (with the suggestion title, the requirement unit, the document type you choose and the description/justification in the notes) or <b>link to one or more existing licenses</b> (the list shows the unit licenses and marks those already linked). Either way the requirement gets the license associated, and it counts as evidence in the requirement status.',
    'onde' => 'In the <b>Licenses</b> screen: complete number, agency, expiry, reaction date, person responsible, conditions and attach the document. In the requirement it appears in the Licenses button (Associations) and in the Relationships arrow.'],
  'es' => ['ia' => 'Busca en el requisito obligaciones de <b>licencia, autorización, concesión, permiso o registro</b> que la empresa debe tener y mantener vigentes (ej.: licencia de operación, concesión de captación de agua).',
    'mostra' => 'Cada licencia sugerida, con la descripción y la justificación (la obligación que llevó a la sugerencia).',
    'aprovar' => 'Abre la ventana de destino. Usted elige: <b>crear una licencia nueva</b> (con el título de la sugerencia, la unidad del requisito, el tipo de documento elegido y la descripción/justificación en las observaciones) o <b>vincular a una o más licencias existentes</b> (la lista muestra las de la unidad y marca las ya vinculadas). En ambos casos el requisito queda con la licencia asociada, que cuenta como evidencia en la situación del requisito.',
    'onde' => 'En la pantalla <b>Licencias</b>: complete número, órgano, vigencia, fecha de reacción, responsable, condicionantes y adjunte el documento. En el requisito aparece en el botón Licencias (Asociaciones) y en la flecha de Relaciones.'],
 ],
 'monitoring' => [
  'pt' => ['ia' => 'Procura no requisito obrigações de <b>medir, monitorar, analisar ou amostrar</b> algo (ex.: efluentes, emissões atmosféricas, ruído, qualidade da água), com parâmetros e limites quando a lei informa.',
    'mostra' => 'Cada monitoramento sugerido: o título traz o que medir (parâmetros), e a descrição/justificativa explicam a frequência e o limite citados na lei.',
    'aprovar' => 'O sistema <b>cria um monitoramento novo</b> (Parâmetros = título da sugestão, unidade do requisito, observação = descrição e justificativa) e o <b>liga à lei</b> do requisito.',
    'onde' => 'Em <b>Medição e Monitoramento › Monitoramento</b>: complete área, equipamento, frequência, cronograma e responsável, e depois registre as medições. No requisito, aparece no botão Medição e monitoramento e na seta de Relacionamentos.'],
  'en' => ['ia' => 'Looks in the requirement for obligations to <b>measure, monitor, analyze or sample</b> something (e.g., effluents, air emissions, noise, water quality), with parameters and limits when the law states them.',
    'mostra' => 'Each suggested monitoring: the title says what to measure (parameters), and description/justification explain the frequency and limit cited in the law.',
    'aprovar' => 'The system <b>creates a new monitoring</b> (Parameters = suggestion title, requirement unit, notes = description and justification) and <b>links it to the law</b> of the requirement.',
    'onde' => 'In <b>Measurement and Monitoring › Monitoring</b>: complete area, equipment, frequency, schedule and person responsible, then record the measurements. In the requirement it appears in the Measurement and monitoring button and in the Relationships arrow.'],
  'es' => ['ia' => 'Busca en el requisito obligaciones de <b>medir, monitorear, analizar o muestrear</b> algo (ej.: efluentes, emisiones, ruido, calidad del agua), con parámetros y límites cuando la ley los indica.',
    'mostra' => 'Cada monitoreo sugerido: el título indica qué medir (parámetros), y la descripción/justificación explican la frecuencia y el límite citados en la ley.',
    'aprovar' => 'El sistema <b>crea un monitoreo nuevo</b> (Parámetros = título de la sugerencia, unidad del requisito, observación = descripción y justificación) y lo <b>vincula a la ley</b> del requisito.',
    'onde' => 'En <b>Medición y Monitoreo › Monitoreo</b>: complete área, equipo, frecuencia, cronograma y responsable, y luego registre las mediciones. En el requisito aparece en el botón Medición y monitoreo y en la flecha de Relaciones.'],
 ],
 'training' => [
  'pt' => ['ia' => 'Procura no requisito obrigações de <b>treinar, capacitar, habilitar ou conscientizar</b> pessoas (ex.: NR de segurança, operação de equipamentos, emergência).',
    'mostra' => 'Cada treinamento sugerido, com o público e o conteúdo na descrição e a obrigação na justificativa.',
    'aprovar' => 'O sistema <b>cria um treinamento novo</b> (nome = título da sugestão) e o <b>liga ao requisito</b> (lei e unidade).',
    'onde' => 'Na tela <b>Treinamentos</b> (Módulo Legal): complete tipo, carga horária, validade e participantes, e registre as turmas. No requisito, aparece no botão Treinamentos e na seta de Relacionamentos.'],
  'en' => ['ia' => 'Looks in the requirement for obligations to <b>train, qualify, certify or raise awareness</b> of people (e.g., safety standards, equipment operation, emergency).',
    'mostra' => 'Each suggested training, with audience and content in the description and the obligation in the justification.',
    'aprovar' => 'The system <b>creates a new training</b> (name = suggestion title) and <b>links it to the requirement</b> (law and unit).',
    'onde' => 'In the <b>Training</b> screen (Legal Module): complete type, hours, validity and participants, and record the classes. In the requirement it appears in the Training button and in the Relationships arrow.'],
  'es' => ['ia' => 'Busca en el requisito obligaciones de <b>capacitar, habilitar o concientizar</b> personas (ej.: normas de seguridad, operación de equipos, emergencia).',
    'mostra' => 'Cada capacitación sugerida, con el público y el contenido en la descripción y la obligación en la justificación.',
    'aprovar' => 'El sistema <b>crea una capacitación nueva</b> (nombre = título de la sugerencia) y la <b>vincula al requisito</b> (ley y unidad).',
    'onde' => 'En la pantalla <b>Capacitaciones</b> (Módulo Legal): complete tipo, carga horaria, vigencia y participantes, y registre los grupos. En el requisito aparece en el botón Capacitaciones y en la flecha de Relaciones.'],
 ],
 'infrastructure' => [
  'pt' => ['ia' => 'Procura no requisito obrigações de <b>instalação, equipamento ou estrutura física</b> (ex.: bacia de contenção, sistema de combate a incêndio, sinalização, tratamento de efluentes).',
    'mostra' => 'Cada item de infraestrutura sugerido, com a descrição do que é exigido e a justificativa.',
    'aprovar' => 'O sistema <b>cria uma infraestrutura nova</b> (nome = título da sugestão) e a <b>liga ao requisito</b> (lei e unidade).',
    'onde' => 'Na tela <b>Infraestrutura</b> (Módulo Legal): complete tipo, localização, responsável e o plano de manutenção, e registre as manutenções. No requisito, aparece no botão Infraestrutura e na seta de Relacionamentos.'],
  'en' => ['ia' => 'Looks in the requirement for obligations of <b>installation, equipment or physical structure</b> (e.g., containment basin, fire protection system, signage, effluent treatment).',
    'mostra' => 'Each suggested infrastructure item, with the description of what is required and the justification.',
    'aprovar' => 'The system <b>creates a new infrastructure</b> (name = suggestion title) and <b>links it to the requirement</b> (law and unit).',
    'onde' => 'In the <b>Infrastructure</b> screen (Legal Module): complete type, location, person responsible and maintenance plan, and record the maintenances. In the requirement it appears in the Infrastructure button and in the Relationships arrow.'],
  'es' => ['ia' => 'Busca en el requisito obligaciones de <b>instalación, equipo o estructura física</b> (ej.: dique de contención, sistema contra incendios, señalización, tratamiento de efluentes).',
    'mostra' => 'Cada ítem de infraestructura sugerido, con la descripción de lo exigido y la justificación.',
    'aprovar' => 'El sistema <b>crea una infraestructura nueva</b> (nombre = título de la sugerencia) y la <b>vincula al requisito</b> (ley y unidad).',
    'onde' => 'En la pantalla <b>Infraestructura</b> (Módulo Legal): complete tipo, ubicación, responsable y plan de mantenimiento, y registre los mantenimientos. En el requisito aparece en el botón Infraestructura y en la flecha de Relaciones.'],
 ],
 'documents' => [
  'pt' => ['ia' => 'Procura no requisito obrigações de <b>procedimento, plano, programa, registro ou relatório</b> que a empresa precisa ter escrito (ex.: PGR, plano de emergência, procedimento de descarte, relatório anual).',
    'mostra' => 'Cada documento de controle sugerido, com o conteúdo esperado na descrição e a obrigação na justificativa.',
    'aprovar' => 'Abre a janela de destino. Você escolhe: <b>criar um documento de controle novo</b> (código IA-nº, título da sugestão, ainda sem arquivo) ou <b>vincular a um documento que já existe</b>. Dá para aprovar junto outras sugestões desta aba para o mesmo documento. O documento é ligado ao requisito, entra como rascunho na gestão de documentos e conta como evidência do requisito.',
    'onde' => 'Em <b>Controle de documentos</b>: anexe o arquivo, defina revisão, responsáveis e aprovação. No requisito, aparece no botão Controles e na seta de Relacionamentos.'],
  'en' => ['ia' => 'Looks in the requirement for obligations of <b>procedure, plan, program, record or report</b> the company must have in writing (e.g., risk program, emergency plan, disposal procedure, annual report).',
    'mostra' => 'Each suggested control document, with the expected content in the description and the obligation in the justification.',
    'aprovar' => 'Opens the destination window. You choose: <b>create a new control document</b> (code IA-no., suggestion title, no file yet) or <b>link to an existing document</b>. You can approve other suggestions of this tab for the same document. The document is linked to the requirement, enters document management as a draft and counts as evidence.',
    'onde' => 'In <b>Document control</b>: attach the file, set revision, people responsible and approval. In the requirement it appears in the Controls button and in the Relationships arrow.'],
  'es' => ['ia' => 'Busca en el requisito obligaciones de <b>procedimiento, plan, programa, registro o informe</b> que la empresa debe tener por escrito (ej.: programa de riesgos, plan de emergencia, procedimiento de descarte, informe anual).',
    'mostra' => 'Cada documento de control sugerido, con el contenido esperado en la descripción y la obligación en la justificación.',
    'aprovar' => 'Abre la ventana de destino. Usted elige: <b>crear un documento de control nuevo</b> (código IA-n.º, título de la sugerencia, aún sin archivo) o <b>vincular a un documento existente</b>. Puede aprobar otras sugerencias de esta pestaña para el mismo documento. El documento queda vinculado al requisito, entra como borrador en la gestión documental y cuenta como evidencia.',
    'onde' => 'En <b>Control de documentos</b>: adjunte el archivo, defina revisión, responsables y aprobación. En el requisito aparece en el botón Controles y en la flecha de Relaciones.'],
 ],
 'influence' => [
  'pt' => ['ia' => 'Procura no requisito pontos em que a empresa <b>pode agir ou influenciar</b>, mas que não são um controle a cadastrar: contestar, recorrer, solicitar, negociar ou aproveitar um benefício previsto na lei (ex.: contestar o FAP no prazo, pedir revisão de uma taxa, aderir a um programa).',
    'mostra' => 'Cada influência sugerida: a descrição diz o que fazer e o prazo quando a lei informa; a justificativa diz o ganho para a empresa.',
    'aprovar' => 'O sistema <b>só registra que a empresa vai agir</b>: o status vira Aprovado, com a data e quem aprovou. <b>Nenhum cadastro é criado</b> (não vira licença, documento, treinamento nem tarefa).',
    'onde' => 'A influência aprovada fica registrada aqui (filtre o status Aprovado) e em <b>Requisitos legais › seta (›) › Relacionamentos › Análises de IA</b>, para consulta e acompanhamento. A ação em si (por exemplo, protocolar a contestação) é feita fora do sistema pelo responsável do requisito; se quiser registrar o que foi feito, use o Histórico/Situação do requisito.'],
  'en' => ['ia' => 'Looks in the requirement for points where the company <b>can act or influence</b>, but that are not a control to register: contest, appeal, request, negotiate or use a benefit provided by the law (e.g., contest the accident prevention factor on time, request a fee review, join a program).',
    'mostra' => 'Each suggested influence: the description says what to do and the deadline when the law states it; the justification says the gain for the company.',
    'aprovar' => 'The system <b>only records that the company will act</b>: the status becomes Approved, with the date and who approved. <b>Nothing is created</b> (no license, document, training or task).',
    'onde' => 'The approved influence stays recorded here (filter status Approved) and in <b>Legal requirements › arrow (›) › Relationships › AI analyses</b>, for reference and follow-up. The action itself (e.g., filing the contestation) is done outside the system by the person responsible for the requirement; to record what was done, use the requirement History/Status.'],
  'es' => ['ia' => 'Busca en el requisito puntos en los que la empresa <b>puede actuar o influir</b>, pero que no son un control a registrar: impugnar, recurrir, solicitar, negociar o aprovechar un beneficio de la ley (ej.: impugnar el factor de prevención de accidentes a tiempo, pedir revisión de una tasa, adherir a un programa).',
    'mostra' => 'Cada influencia sugerida: la descripción dice qué hacer y el plazo cuando la ley lo indica; la justificación dice la ganancia para la empresa.',
    'aprovar' => 'El sistema <b>solo registra que la empresa va a actuar</b>: el estado pasa a Aprobado, con la fecha y quién aprobó. <b>No se crea ningún registro</b> (ni licencia, documento, capacitación ni tarea).',
    'onde' => 'La influencia aprobada queda registrada aquí (filtre el estado Aprobado) y en <b>Requisitos legales › flecha (›) › Relaciones › Análisis de IA</b>, para consulta y seguimiento. La acción en sí (por ejemplo, presentar la impugnación) se hace fuera del sistema por el responsable del requisito; para registrar lo hecho, use el Historial/Situación del requisito.'],
 ],
 'others' => [
  'pt' => ['ia' => 'Mostra sugestões que a IA classificou com um <b>tipo que esta tela não conhece</b>. Elas aparecem aqui para nenhuma sugestão ficar escondida.',
    'mostra' => 'A sugestão com título, descrição, justificativa e confiança.',
    'aprovar' => 'O sistema <b>só registra a decisão</b> (status Aprovado, data e quem aprovou). Nenhum cadastro é criado.',
    'onde' => 'Fica registrada aqui e na seta de Relacionamentos do requisito. Se a sugestão for útil, crie o item à mão na tela adequada (licença, documento, treinamento...).'],
  'en' => ['ia' => 'Shows suggestions the AI classified with a <b>type this screen does not know</b>. They appear here so that no suggestion stays hidden.',
    'mostra' => 'The suggestion with title, description, justification and confidence.',
    'aprovar' => 'The system <b>only records the decision</b> (status Approved, date and who approved). Nothing is created.',
    'onde' => 'It stays recorded here and in the requirement Relationships arrow. If the suggestion is useful, create the item manually in the right screen (license, document, training...).'],
  'es' => ['ia' => 'Muestra sugerencias que la IA clasificó con un <b>tipo que esta pantalla no conoce</b>. Aparecen aquí para que ninguna sugerencia quede oculta.',
    'mostra' => 'La sugerencia con título, descripción, justificación y confianza.',
    'aprovar' => 'El sistema <b>solo registra la decisión</b> (estado Aprobado, fecha y quién aprobó). No se crea ningún registro.',
    'onde' => 'Queda registrada aquí y en la flecha de Relaciones del requisito. Si la sugerencia es útil, cree el ítem manualmente en la pantalla adecuada (licencia, documento, capacitación...).'],
 ],
];
$ajL = in_array($idioma, ['pt', 'en', 'es'], true) ? $idioma : 'pt';
$ajudaAba = static function (string $k) use ($AJ, $ajL, $categoryLabels): string {
    $c = $AJ['comum'][$ajL]; $a = $AJ[$k][$ajL] ?? null; if (!$a) return '';
    $sec = static fn(string $ico, string $tit, string $txt): string => '<h6 class="aj-tit"><i class="bi ' . $ico . ' me-1"></i>' . htmlspecialchars($tit, ENT_QUOTES, 'UTF-8') . '</h6><p>' . $txt . '</p>';
    return '<p class="aj-base">' . $c['base'] . '</p>' . $sec('bi-stars', $c['ia'], $a['ia']) . $sec('bi-list-ul', $c['mostra'], $a['mostra']) . $sec('bi-check2-circle', $c['aprovar'], $a['aprovar'])
        . $sec('bi-signpost-split', $c['onde'], $a['onde']) . $sec('bi-x-circle', $c['rejeitar'], $c['rej']);
};
$tabPaginas = ['license' => 'ia_potenciais_licencas.php', 'monitoring' => 'ia_potenciais_medicao.php', 'training' => 'ia_potenciais_treinamentos.php', 'infrastructure' => 'ia_potenciais_infraestrutura.php', 'documents' => 'ia_potenciais_documentos.php', 'influence' => 'ia_potenciais_influencias.php', 'others' => 'ia_potenciais_outros.php'];
if ($tabCounts['others'] === 0) unset($tabPaginas['others']);
$tabAtiva = 'license'; foreach ($tabPaginas as $k => $_p) if ($tabCounts[$k] > 0) { $tabAtiva = $k; break; } // abre na 1ª aba com sugestões
// 467: quem recebeu o encaminhamento abre na 1ª aba do seu pilar com sugestões; faixa "Encaminhado para aprovação"
$tabDoTipo = array_flip($tabTipos);
if ($encTipos && !$permission['pode_editar']) foreach ($tabPaginas as $k => $_p) if ($tabCounts[$k] > 0 && in_array($tabDoTipo[$k] ?? '', $encTipos, true)) { $tabAtiva = $k; break; }
$encPedido = IaPotencialEncaminhamento::doPedido($pdo, $id);
$encTexto = [];
foreach ($encPedido as $encTipo => $encNomes) $encTexto[] = IaPotencialEncaminhamento::rotuloTipo($encTipo, $idioma) . ': ' . implode(', ', array_unique($encNomes));
$encRotulo = $idioma === 'en' ? 'Sent for approval (responsibilities profile)' : ($idioma === 'es' ? 'Enviado para aprobación (perfil de atribuciones)' : 'Encaminhado para aprovação (perfil de atribuições)');
$encSeu = $encTipos ? ($idioma === 'en' ? 'You approve: ' : ($idioma === 'es' ? 'Usted aprueba: ' : 'Você aprova: ')) . implode(', ', array_map(static fn($t) => IaPotencialEncaminhamento::rotuloTipo($t, $idioma), $encTipos)) : '';
$situacaoPedido = strtoupper((string)($requestDetail['status'] ?? ''));
$avisoSemPotenciais = $situacaoPedido === 'CONCLUIDA'
    ? ($idioma === 'en' ? 'The AI did not find potentials for this requirement.' : ($idioma === 'es' ? 'La IA no encontró potenciales para este requisito.' : 'A IA não encontrou potenciais para este requisito.'))
    : ($situacaoPedido === 'ERRO'
        ? ($idioma === 'en' ? 'The analysis ended with an error. Request the analysis again from the legal requirement.' : ($idioma === 'es' ? 'El análisis terminó con error. Solicite el análisis de nuevo en el requisito legal.' : 'A análise terminou com erro. Peça a análise de novo no requisito legal.'))
        : ($idioma === 'en' ? 'The analysis is not finished yet. Check Alerts in a few moments.' : ($idioma === 'es' ? 'El análisis aún no terminó. Consulte las Alertas en unos instantes.' : 'A análise ainda não terminou. Consulte os Alertas em alguns instantes.')));
?><!doctype html>
<html lang="<?= $e($idioma) ?>">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $e($title) ?></title>
    <link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
    <link rel="stylesheet" href="../assets/vendor/bootstrap-icons/bootstrap-icons.css?v=2">
    <link rel="stylesheet" href="../assets/css/app.css?v=1">
    <style>
        .aba-ajuda{display:inline-flex;align-items:center;margin-left:.35rem;color:var(--gp-accent,#39bae5);font-size:.95em;line-height:1;cursor:help}.aba-ajuda:hover{color:var(--gp-primary,#062143)}.aj-corpo{font-size:13px}.aj-corpo .aj-base{background:var(--gp-soft,#e2f3fa);border-radius:6px;padding:8px 10px}.aj-corpo .aj-tit{font-size:13px;font-weight:700;color:var(--gp-primary,#062143);margin:12px 0 4px}.aj-corpo p{margin-bottom:6px}
        .aba-qtd{display:inline-block;min-width:1.5em;margin-left:.3rem;padding:0 .4em;border-radius:999px;background:var(--gp-soft,#e2f3fa);color:var(--gp-primary,#062143);font-size:.75em;font-weight:700;line-height:1.5;text-align:center}.nav-link.active .aba-qtd{background:var(--gp-primary,#062143);color:#fff}html{overflow:auto}body{min-width:320px;overflow:auto;overflow-x:auto;overflow-y:auto}.page-toolbar{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap}.toolbar-actions,.grid-filters{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}.grid-filters{justify-content:space-between}.origin-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.75rem}.origin-item{border:1px solid var(--gp-border);border-radius:.5rem;padding:.65rem;background:var(--gp-surface);min-width:0}.origin-item.legal-item{grid-column:1/-1}.origin-item .label{display:block;color:var(--gp-muted);font-size:.75rem;text-transform:uppercase;letter-spacing:.03em}.origin-item .value{display:block;margin-top:.2rem;overflow-wrap:anywhere}.legal-value{max-height:120px;overflow:auto;white-space:pre-wrap}.context-box{max-height:180px;overflow:auto;white-space:pre-wrap}.grid-scroll{max-height:55vh;overflow:auto}.grid-scroll table{min-width:1040px}.grid-scroll th{position:sticky;top:0;z-index:2;background:var(--gp-primary-soft)}.grid-scroll tbody tr[data-potential-id]{cursor:pointer}.grid-scroll tbody tr.selected{background:var(--gp-primary-soft);box-shadow:inset 3px 0 var(--gp-primary)}.cell-long{min-width:220px;max-width:360px;white-space:normal;vertical-align:top}.cell-scroll{max-height:118px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere}.cell-title{min-width:190px;max-width:280px;white-space:normal}.confidence{white-space:nowrap}.pagination-bar{display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap}.loading-state{display:none}.is-hidden{display:none!important}.category-iframe-tabs .tab-pane{height:calc(100vh - 160px);min-height:440px}.category-iframe-tabs iframe{width:100%;height:100%;min-height:440px;border:0;border-radius:.35rem;background:var(--gp-surface)}@media(max-width:576px){body{padding:.75rem!important}.card-body{padding:.75rem}.grid-scroll{max-height:60vh}.page-toolbar h4{font-size:1.1rem}}
    </style>
<?php require_once dirname(__DIR__) . '/components/pagina_padrao.php'; greenPortalEstiloPagina(); ?></head>
<body class="p-3 bg-light">
<main class="container-fluid">
    <div class="page-toolbar mb-3">
        <div><h4 class="mb-1"><i class="bi bi-stars me-2"></i><?= $e($title) ?></h4><div class="text-muted small"><?= $e($labels['requestNo']) ?> #<?= $e($id) ?></div></div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-sm btn-outline-warning" data-request-new-analysis title="<?= $e($labels['newAnalysis']) ?>" aria-label="<?= $e($labels['newAnalysis']) ?>"><i class="bi bi-stars"></i></button>
            <button type="button" class="btn btn-sm btn-outline-info" data-open-transacao-ajuda data-help-transaction="ia_potenciais_resultado" title="<?= $e($labels['help']) ?>" aria-label="<?= $e($labels['help']) ?>"><i class="bi bi-question-circle"></i></button>
        </div>
    </div>
    <?php if ($message): ?><div class="alert alert-success py-2" role="status"><?= $e($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= $e($error) ?></div><?php endif; ?>

    <?php if ($encTexto): ?><div class="alert alert-light border py-1 px-2 small mb-2" data-encaminhamento><i class="bi bi-person-check me-1"></i><strong><?= $e($encRotulo) ?>:</strong> <?= $e(implode(' · ', $encTexto)) ?><?php if ($encSeu !== ''): ?> <span class="badge text-bg-primary ms-1"><?= $e($encSeu) ?></span><?php endif; ?></div><?php endif; ?>
    <?php if ($tabTotal === 0): ?><div class="alert alert-info py-2" role="status"><i class="bi bi-info-circle me-1"></i><?= $e($avisoSemPotenciais) ?></div><?php else: ?>
    <ul class="nav nav-tabs mb-3" role="tablist"><?php foreach ($tabPaginas as $k => $pag): $ativa = $k === $tabAtiva; ?><li class="nav-item" role="presentation"><button class="nav-link<?= $ativa ? ' active' : '' ?>" id="<?= $e($k) ?>TabButton" data-bs-toggle="tab" data-bs-target="#<?= $e($k) ?>Tab" type="button" role="tab" aria-controls="<?= $e($k) ?>Tab" aria-selected="<?= $ativa ? 'true' : 'false' ?>"><?= $e($categoryLabels[$k]) ?> <span class="aba-qtd"><?= (int)($tabCounts[$k] ?? 0) ?></span><span class="aba-ajuda" role="button" tabindex="0" data-aba-ajuda="<?= $e($k) ?>" title="<?= $e($AJ['comum'][$ajL]['dica']) ?>" aria-label="<?= $e($AJ['comum'][$ajL]['dica'] . ': ' . $categoryLabels[$k]) ?>"><i class="bi bi-question-circle"></i></span></button></li><?php endforeach; ?></ul>
    <div class="tab-content category-iframe-tabs"><?php foreach ($tabPaginas as $k => $pag): $ativa = $k === $tabAtiva; ?><div class="tab-pane fade<?= $ativa ? ' show active' : '' ?>" id="<?= $e($k) ?>Tab" role="tabpanel" aria-labelledby="<?= $e($k) ?>TabButton"><iframe title="<?= $e($categoryLabels[$k]) ?>"<?= $ativa ? '' : ' loading="lazy"' ?> src="<?= $e($pag) ?>?codsolicitacao=<?= $e($id) ?>"></iframe></div><?php endforeach; ?></div>
    <?php endif; ?>
    <div class="legacy-result-content d-none">
    <div class="tab-content">
    <section class="tab-pane fade" id="originTab" role="tabpanel" aria-labelledby="originTabButton">
        <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><strong id="originHeading"><i class="bi bi-diagram-3 me-1"></i><?= $e($labels['origin']) ?></strong></div>
        <div class="card-body">
            <div class="origin-grid">
                <div class="origin-item legal-item"><span class="label"><?= $e($labels['legal']) ?></span><div class="value legal-value"><?= nl2br($e($contextValue($context, ['PADRAO']))) ?></div></div>
                <div class="origin-item"><span class="label"><?= $e($labels['code']) ?></span><span class="value"><?= $e($contextValue($context, ['CODIGO'])) ?></span></div>
                <div class="origin-item"><span class="label"><?= $e($labels['unit']) ?></span><span class="value"><?= $e($contextValue($context, ['UNIDADE'])) ?> / <?= $e($companyName ?: 'Empresa ' . $contextValue($context, ['CODEMPRESA'])) ?></span></div>
                <div class="origin-item"><span class="label"><?= $e($labels['requestedBy']) ?></span><span class="value"><?= $e($requestUser) ?></span></div>
                <div class="origin-item"><span class="label"><?= $e($labels['requestedAt']) ?></span><span class="value"><?= $e($date($requestDetail['solicitada_em'] ?? '')) ?></span></div>
                <div class="origin-item"><span class="label"><?= $e($labels['status']) ?></span><span class="value"><span class="badge <?= $e($statusClass($requestDetail['status'] ?? '')) ?>"><?= $e($statusLabel($requestDetail['status'] ?? '')) ?></span></span></div>
            </div>
            <div class="small text-muted mt-2"><?= $e($labels['request']) ?>: #<?= $e($id) ?> · <?= $e($labels['processor']) ?>: <?= $e($requestDetail['processador'] ?? '—') ?></div>
        </div>
        </div>
    </section>

    <section class="tab-pane fade show active" id="potentialsTab" role="tabpanel" aria-labelledby="potentialsTabButton">
    <div class="card shadow-sm" aria-labelledby="potentialsHeading">
        <div class="card-header bg-white page-toolbar"><strong id="potentialsHeading"><i class="bi bi-list-check me-1"></i><?= $e($labels['potentials']) ?></strong><div class="small text-muted" id="gridCount"></div></div>
        <div class="card-body">
            <div class="grid-filters mb-3 border rounded bg-light p-2" role="toolbar" aria-label="<?= $e($labels['actionsAria']) ?>">
                <div class="toolbar-actions"><button type="button" class="btn btn-sm btn-success" data-grid-action="APROVADO"<?= $permission['pode_editar'] ? '' : ' disabled' ?>><i class="bi bi-check2 me-1"></i><?= $e($labels['approve']) ?></button><button type="button" class="btn btn-sm btn-outline-danger" data-grid-action="REJEITADO"<?= $permission['pode_editar'] ? '' : ' disabled' ?>><i class="bi bi-x-lg me-1"></i><?= $e($labels['reject']) ?></button></div>
                <div class="toolbar-actions" role="search">
                <label class="visually-hidden" for="potentialSearch"><?= $e($labels['search']) ?></label><input id="potentialSearch" class="form-control form-control-sm" type="search" placeholder="<?= $e($labels['search']) ?>" style="min-width:240px">
                <label class="visually-hidden" for="potentialStatus"><?= $e($labels['status']) ?></label><select id="potentialStatus" class="form-select form-select-sm" style="width:auto"><option value=""><?= $e($labels['allStatuses']) ?></option><option value="SUGERIDO"><?= $e($statusLabel('SUGERIDO')) ?></option><option value="APROVADO"><?= $e($statusLabel('APROVADO')) ?></option><option value="REJEITADO"><?= $e($statusLabel('REJEITADO')) ?></option></select></div>
            </div>
            <div class="loading-state alert alert-info py-2" id="potentialLoading"><span class="spinner-border spinner-border-sm me-2"></span><?= $e($labels['loading']) ?></div>
            <?php if (!$rows): ?><div class="alert alert-info py-2" id="potentialEmpty"><i class="bi bi-info-circle me-1"></i><?= $e($labels['empty']) ?></div><?php else: ?>
            <div class="table-responsive grid-scroll" id="potentialGridWrap"><table class="table table-sm table-hover align-middle mb-0" data-testid="potentials-grid"><thead><tr><th aria-label="<?= $e($labels['selection']) ?>"></th><th><?= $e($labels['type']) ?></th><th><?= $e($labels['potentialTitle']) ?></th><th><?= $e($labels['description']) ?></th><th><?= $e($labels['justification']) ?></th><th><?= $e($labels['confidence']) ?></th><th><?= $e($labels['status']) ?></th><th><?= $e($labels['actions']) ?></th></tr></thead><tbody>
                <?php foreach ($rows as $row): $rowStatus = strtoupper((string)($row['status'] ?? '')); ?>
                <tr data-grid-row data-potential-id="<?= $e($row['codpotencial'] ?? '') ?>" data-status="<?= $e($rowStatus) ?>" data-search="<?= $e(implode(' ', [(string)($row['tipo_potencial'] ?? ''), (string)($row['titulo'] ?? ''), (string)($row['descricao'] ?? ''), (string)($row['justificativa_ia'] ?? ''), (string)($rowStatus)])) ?>">
                    <td><?php if ($rowStatus === 'SUGERIDO' && $permission['pode_editar']): ?><input type="radio" name="selected_potential" value="<?= $e($row['codpotencial'] ?? '') ?>" aria-label="<?= $e($labels['selectPotential']) ?> <?= $e($row['codpotencial'] ?? '') ?>"><?php endif; ?></td>
                    <td><span class="badge text-bg-light border"><?= $e($row['tipo_potencial'] ?? '—') ?></span></td>
                    <td class="cell-title"><strong><?= $e($row['titulo'] ?? '—') ?></strong></td>
                    <td class="cell-long"><div class="cell-scroll"><?= nl2br($e($row['descricao'] ?? '—')) ?></div></td>
                    <td class="cell-long"><div class="cell-scroll"><?= nl2br($e($row['justificativa_ia'] ?? '—')) ?></div></td>
                    <td class="confidence"><?= $e($row['confianca_ia'] !== null && $row['confianca_ia'] !== '' ? number_format((((float)$row['confianca_ia']) > 1 ? (float)$row['confianca_ia'] : (float)$row['confianca_ia'] * 100), 0, ',', '.') . '%' : '—') ?></td>
                    <td><span class="badge <?= $e($statusClass($rowStatus)) ?>"><?= $e($statusLabel($rowStatus)) ?></span></td>
                    <td><?= $rowStatus === 'SUGERIDO' && $permission['pode_editar'] ? '<span class="text-muted small">' . $e($labels['selectRow']) . '</span>' : '—' ?></td>
                </tr>
                <?php endforeach; ?></tbody></table></div><div class="alert alert-info py-2 mt-3 is-hidden" id="filteredEmpty"><?= $e($labels['filteredEmpty']) ?></div><div class="pagination-bar mt-3"><span class="small text-muted" id="pageInfo"></span><div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-secondary" id="previousPage">‹</button><button type="button" class="btn btn-outline-secondary" id="nextPage">›</button></div></div>
            <?php endif; ?>
        </div>
    </div>
    </section>
    </div>
</div>
</main>
<form method="post" id="validationForm" class="d-none"><input type="hidden" name="action" value="validar"><input type="hidden" name="id" value="<?= $e($id) ?>"><input type="hidden" name="codpotencial" id="validationPotential"><input type="hidden" name="status" id="validationStatus"></form>
<div class="modal fade" id="abaAjudaModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header py-2"><h5 class="modal-title fs-6"><i class="bi bi-question-circle me-1"></i><span data-aba-ajuda-titulo></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body aj-corpo" data-aba-ajuda-corpo></div><div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $e($AJ['comum'][$ajL]['fechar']) ?></button></div></div></div></div>
<?php foreach (array_keys($tabPaginas) as $k): ?><template data-aba-ajuda-tpl="<?= $e($k) ?>" data-titulo="<?= $e($AJ['comum'][$ajL]['dica'] . ': ' . $categoryLabels[$k]) ?>"><?= $ajudaAba($k) ?></template><?php endforeach; ?>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v=2"></script>
<script>
(function () {
    'use strict';
    function abrir(k) {
        var t = document.querySelector('template[data-aba-ajuda-tpl="' + k + '"]'), m = document.getElementById('abaAjudaModal'); if (!t || !m || !window.bootstrap) return;
        m.querySelector('[data-aba-ajuda-titulo]').textContent = t.getAttribute('data-titulo') || '';
        m.querySelector('[data-aba-ajuda-corpo]').innerHTML = t.innerHTML;
        bootstrap.Modal.getOrCreateInstance(m).show();
    }
    // o "?" fica dentro do botão da aba: abre a explicação sem trocar de aba
    document.addEventListener('click', function (ev) { var a = ev.target.closest('[data-aba-ajuda]'); if (!a) return; ev.preventDefault(); ev.stopPropagation(); abrir(a.getAttribute('data-aba-ajuda')); }, true);
    document.addEventListener('keydown', function (ev) { var a = ev.target.closest && ev.target.closest('[data-aba-ajuda]'); if (a && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); ev.stopPropagation(); abrir(a.getAttribute('data-aba-ajuda')); } }, true);
}());
</script>
<script>var IA_TEXTOS = <?= json_encode(['newAnalysis' => $labels['newAnalysis'], 'pageOf' => $labels['pageOf'], 'records' => $labels['records']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="../assets/js/dialogo-portal.js?v=1"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var toolbar = document.querySelector('.page-toolbar .toolbar-actions');
    if (toolbar) {
        toolbar.querySelectorAll('a[href*="ia_potenciais_resultado_pdf"], button[onclick="location.reload()"], button[title*="PDF"], button[title*="recarregar"], button[title*="Recarregar"]').forEach(function (button) { button.remove(); });
        var newAnalysis = toolbar.querySelector('[data-request-new-analysis]') || document.createElement('button');
        newAnalysis.type = 'button'; newAnalysis.className = 'btn btn-sm btn-outline-warning'; newAnalysis.setAttribute('data-request-new-analysis', ''); newAnalysis.title = IA_TEXTOS.newAnalysis; newAnalysis.setAttribute('aria-label', IA_TEXTOS.newAnalysis); newAnalysis.innerHTML = '<i class="bi bi-stars"></i>';
        var help = toolbar.querySelector('[data-open-transacao-ajuda]'); toolbar.insertBefore(newAnalysis, help || toolbar.firstChild);
        newAnalysis.addEventListener('click', function () {
            var button = this, data = new FormData(); data.append('action', 'request_new_analysis'); button.disabled = true;
            fetch(window.location.href, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (response) { return response.json().then(function (body) { return { ok: response.ok, body: body }; }); }).then(function (result) { if (!result.body.ok) throw new Error(result.body.message || 'Não foi possível solicitar a nova análise.'); window.location.href = 'ia_potenciais_resultado.php?codsolicitacao=' + encodeURIComponent(result.body.codsolicitacao); }).catch(function (error) { window.GPDialogo.aviso(error.message || 'Não foi possível solicitar a nova análise.', 'erro'); button.disabled = false; });
        });
    }
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-grid-row]')), page = 1, pageSize = 10;
    var search = document.getElementById('potentialSearch'), status = document.getElementById('potentialStatus'), pageInfo = document.getElementById('pageInfo'), count = document.getElementById('gridCount'), empty = document.getElementById('filteredEmpty');
    function render() { if (!rows.length) return; var term = (search.value || '').toLowerCase().trim(), selected = status.value, filtered = rows.filter(function (row) { return (!selected || row.dataset.status === selected) && (!term || (row.dataset.search || '').toLowerCase().indexOf(term) >= 0); }); var pages = Math.max(1, Math.ceil(filtered.length / pageSize)); page = Math.min(page, pages); rows.forEach(function (row) { row.classList.add('is-hidden'); }); filtered.slice((page - 1) * pageSize, page * pageSize).forEach(function (row) { row.classList.remove('is-hidden'); }); empty.classList.toggle('is-hidden', filtered.length > 0); pageInfo.textContent = filtered.length ? IA_TEXTOS.pageOf.replace('{page}', page).replace('{pages}', pages) : ''; count.textContent = IA_TEXTOS.records.replace('{count}', filtered.length); document.getElementById('previousPage').disabled = page <= 1; document.getElementById('nextPage').disabled = page >= pages; }
    search?.addEventListener('input', function () { page = 1; render(); }); status?.addEventListener('change', function () { page = 1; render(); }); document.getElementById('previousPage')?.addEventListener('click', function () { page--; render(); }); document.getElementById('nextPage')?.addEventListener('click', function () { page++; render(); }); render();
    document.querySelectorAll('[data-grid-row]').forEach(function (row) { row.addEventListener('click', function (event) { if (event.target.closest('button,a,input,select,textarea')) { if (!event.target.closest('input[type="radio"]')) return; } var radio = row.querySelector('input[name="selected_potential"]'); if (!radio) return; radio.checked = true; rows.forEach(function (item) { item.classList.remove('selected'); }); row.classList.add('selected'); }); });
    document.querySelectorAll('[data-grid-action]').forEach(function (button) { button.addEventListener('click', function () { var selected = document.querySelector('input[name="selected_potential"]:checked'); if (!selected) { window.GPDialogo.aviso('Selecione um potencial clicando na linha antes de decidir.', 'aviso'); return; } var action = button.dataset.gridAction, approve = action === 'APROVADO'; window.GPDialogo.confirmar(approve ? <?= json_encode($labels['confirmApprove'], JSON_UNESCAPED_UNICODE) ?> : <?= json_encode($labels['confirmReject'], JSON_UNESCAPED_UNICODE) ?>, function () { document.getElementById('validationPotential').value = selected.value; document.getElementById('validationStatus').value = action; document.getElementById('validationForm').submit(); }); }); });
});
</script>
<script src="../assets/js/ajuda-transacao.js?v=2"></script><script src="../assets/js/ia-potenciais-resultado-ajuda.js?v=2"></script>
</body></html>
