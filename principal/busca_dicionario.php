<?php
declare(strict_types=1);

/*
 * Dicionário da pesquisa — menu BUSCA_DICIONARIO (Administração). Termos do negócio que a Pesquisa de documentos entende:
 * sigla / termo, significado, sinônimos, se é sigla (palavra inteira) e o contexto (tipos onde é mais relevante).
 * Base comum (guniversal_dbp, todas as empresas — só ADMINISTRADOR altera) + termos da empresa. Sugestões da carga inicial e
 * do serviço de indexação são revisadas aqui (Aprovar / Rejeitar); a pesquisa usa só os aprovados.
 * Dados: principal/api/busca_dicionario.php → sp_busca_dicionario_listar / _gravar / _status / _excluir (migração 264).
 * 06/12/2026: grid no padrão do projeto (components/grid_local.php): barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por
 * coluna, paginação na barra, Colunas; ações na barra (Aprovar, Rejeitar, Voltar para sugestão, Editar, Excluir) valem para as linhas
 * marcadas ou, sem marcação, para a linha selecionada; formulário em modal; confirmação pela mensagem do portal (sem diálogo nativo).
 * Abre filtrado em Sugestão (selo removível na barra), como antes.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/components/grid_local.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Content-Type: text/html; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$falhar = static function (int $codigo, string $mensagem): never { http_response_code($codigo); echo htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8'); exit; };
try {
    $pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
    if (!UsuarioSessao::atualizar($pdo, $_SESSION)) throw new RuntimeException('sessao');
} catch (Throwable) {
    $falhar(401, IdiomaService::t('comum.erro.sessao', ['pt' => 'Sua sessão expirou. Entre novamente no portal.', 'en' => 'Your session has expired. Please sign in again.', 'es' => 'Su sesión expiró. Vuelva a entrar al portal.']));
}
$permissao = PermissaoTransacao::obter('BUSCA_DICIONARIO');
if (empty($permissao['pode_visualizar'])) $falhar(403, IdiomaService::t('comum.erro.sem_permissao', ['pt' => 'Seu perfil não tem permissão para acessar esta transação.', 'en' => 'Your profile is not allowed to access this transaction.', 'es' => 'Su perfil no tiene permiso para acceder a esta transacción.']));
$admin = strtoupper((string)($_SESSION['usuario']['codigo_perfil'] ?? '')) === 'ADMINISTRADOR';
if (empty($_SESSION['busca_dicionario_csrf'])) $_SESSION['busca_dicionario_csrf'] = bin2hex(random_bytes(32));

$t = static fn(string $chave, array $padrao): string => IdiomaService::t('busca_dicionario.' . $chave, $padrao);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$T = [
    'titulo' => $t('titulo', ['pt' => 'Dicionário da pesquisa', 'en' => 'Search dictionary', 'es' => 'Diccionario de la búsqueda']),
    'novo' => $t('novo', ['pt' => 'Novo termo', 'en' => 'New term', 'es' => 'Nuevo término']),
    'aprovar' => $t('aprovar', ['pt' => 'Aprovar', 'en' => 'Approve', 'es' => 'Aprobar']),
    'rejeitar' => $t('rejeitar', ['pt' => 'Rejeitar', 'en' => 'Reject', 'es' => 'Rechazar']),
    'sugestao_voltar' => $t('sugestao_voltar', ['pt' => 'Voltar para sugestão', 'en' => 'Back to suggestion', 'es' => 'Volver a sugerencia']),
    'editar' => $t('editar', ['pt' => 'Editar', 'en' => 'Edit', 'es' => 'Editar']),
    'excluir' => $t('excluir', ['pt' => 'Excluir', 'en' => 'Delete', 'es' => 'Eliminar']),
    'buscar' => $t('buscar', ['pt' => 'Buscar no dicionário', 'en' => 'Search the dictionary', 'es' => 'Buscar en el diccionario']),
    'f_status' => $t('f_status', ['pt' => 'Situação', 'en' => 'Status', 'es' => 'Situación']),
    'f_base' => $t('f_base', ['pt' => 'Base', 'en' => 'Base', 'es' => 'Base']),
    'todos' => $t('todos', ['pt' => 'Todos', 'en' => 'All', 'es' => 'Todos']),
    's_SUGESTAO' => $t('status.sugestao', ['pt' => 'Sugestão', 'en' => 'Suggestion', 'es' => 'Sugerencia']),
    's_APROVADO' => $t('status.aprovado', ['pt' => 'Aprovado', 'en' => 'Approved', 'es' => 'Aprobado']),
    's_REJEITADO' => $t('status.rejeitado', ['pt' => 'Rejeitado', 'en' => 'Rejected', 'es' => 'Rechazado']),
    'b_UNIVERSAL' => $t('base.universal', ['pt' => 'Comum (todas as empresas)', 'en' => 'Common (all companies)', 'es' => 'Común (todas las empresas)']),
    'b_EMPRESA' => $t('base.empresa', ['pt' => 'Desta empresa', 'en' => 'This company', 'es' => 'De esta empresa']),
    'o_SETOR' => $t('origem.setor', ['pt' => 'Carga do setor', 'en' => 'Industry load', 'es' => 'Carga del sector']),
    'o_DADOS' => $t('origem.dados', ['pt' => 'Extraído dos cadastros', 'en' => 'Found in records', 'es' => 'Extraído de los registros']),
    'o_MANUAL' => $t('origem.manual', ['pt' => 'Manual', 'en' => 'Manual', 'es' => 'Manual']),
    'c_termo' => $t('coluna.termo', ['pt' => 'Termo / sigla', 'en' => 'Term / acronym', 'es' => 'Término / sigla']),
    'c_significado' => $t('coluna.significado', ['pt' => 'Significado', 'en' => 'Meaning', 'es' => 'Significado']),
    'c_sinonimos' => $t('coluna.sinonimos', ['pt' => 'Sinônimos', 'en' => 'Synonyms', 'es' => 'Sinónimos']),
    'c_sigla' => $t('coluna.sigla', ['pt' => 'Sigla (palavra inteira)', 'en' => 'Acronym (whole word)', 'es' => 'Sigla (palabra entera)']),
    'c_contexto' => $t('coluna.contexto', ['pt' => 'Contexto', 'en' => 'Context', 'es' => 'Contexto']),
    'c_base' => $t('coluna.base', ['pt' => 'Base', 'en' => 'Base', 'es' => 'Base']),
    'c_origem' => $t('coluna.origem', ['pt' => 'Origem', 'en' => 'Source', 'es' => 'Origen']),
    'c_ocorrencias' => $t('coluna.ocorrencias', ['pt' => 'Ocorrências', 'en' => 'Occurrences', 'es' => 'Ocurrencias']),
    'c_status' => $t('coluna.status', ['pt' => 'Situação', 'en' => 'Status', 'es' => 'Situación']),
    'sigla_curta' => $t('sigla_curta', ['pt' => 'sigla', 'en' => 'acronym', 'es' => 'sigla']),
    'sim' => $t('sim', ['pt' => 'Sim', 'en' => 'Yes', 'es' => 'Sí']),
    'nao' => $t('nao', ['pt' => 'Não', 'en' => 'No', 'es' => 'No']),
    'salvar' => $t('salvar', ['pt' => 'Salvar', 'en' => 'Save', 'es' => 'Guardar']),
    'cancelar' => $t('cancelar', ['pt' => 'Cancelar', 'en' => 'Cancel', 'es' => 'Cancelar']),
    'sinonimos_ajuda' => $t('sinonimos_ajuda', ['pt' => 'Separe com ponto e vírgula. Ex.: exame ocupacional; atestado médico ocupacional', 'en' => 'Separate with semicolons.', 'es' => 'Separe con punto y coma.']),
    'contexto_ajuda' => $t('contexto_ajuda', ['pt' => 'Onde o termo é mais relevante: esses resultados aparecem primeiro na pesquisa.', 'en' => 'Where the term matters most: those results come first.', 'es' => 'Donde el término es más relevante: esos resultados aparecen primero.']),
    'exemplo' => $t('exemplo', ['pt' => 'Encontrado em', 'en' => 'Found in', 'es' => 'Encontrado en']),
    'selecionados' => $t('selecionados', ['pt' => '{n} selecionado(s)', 'en' => '{n} selected', 'es' => '{n} seleccionado(s)']),
    'nenhum' => $t('nenhum', ['pt' => 'Nenhum termo encontrado.', 'en' => 'No terms found.', 'es' => 'Ningún término encontrado.']),
    'confirmar_excluir' => $t('confirmar_excluir', ['pt' => 'Excluir {n} termo(s)? Esta ação não pode ser desfeita.', 'en' => 'Delete {n} term(s)? This cannot be undone.', 'es' => '¿Eliminar {n} término(s)? No se puede deshacer.']),
    'so_admin' => $t('so_admin', ['pt' => 'Termos da base comum só podem ser alterados pelo ADMINISTRADOR.', 'en' => 'Common base terms can only be changed by ADMINISTRADOR.', 'es' => 'Los términos de la base común solo los cambia el ADMINISTRADOR.']),
    'obrigatorio' => $t('obrigatorio', ['pt' => 'Informe o termo e o significado.', 'en' => 'Enter the term and the meaning.', 'es' => 'Informe el término y el significado.']),
    'gravado' => $t('gravado', ['pt' => 'Gravado. A pesquisa já usa os termos aprovados.', 'en' => 'Saved. The search already uses approved terms.', 'es' => 'Guardado. La búsqueda ya usa los términos aprobados.']),
    'tipo.licencas' => IdiomaService::t('busca_documentos.tipo.licencas', ['pt' => 'Licença', 'en' => 'License', 'es' => 'Licencia']),
    'tipo.controles' => IdiomaService::t('busca_documentos.tipo.controles', ['pt' => 'Controle de documento', 'en' => 'Document control', 'es' => 'Control de documento']),
    'tipo.requisitos' => IdiomaService::t('busca_documentos.tipo.requisitos', ['pt' => 'Requisito legal', 'en' => 'Legal requirement', 'es' => 'Requisito legal']),
    'tipo.treinamentos' => IdiomaService::t('busca_documentos.tipo.treinamentos', ['pt' => 'Treinamento', 'en' => 'Training', 'es' => 'Capacitación']),
    'tipo.infraestrutura' => IdiomaService::t('busca_documentos.tipo.infraestrutura', ['pt' => 'Infraestrutura', 'en' => 'Infrastructure', 'es' => 'Infraestructura']),
    'tipo.fornecedorcriterios' => IdiomaService::t('busca_documentos.tipo.fornecedorcriterios', ['pt' => 'Documento de fornecedor', 'en' => 'Supplier document', 'es' => 'Documento de proveedor']),
    'tipo.funcionariocriterios' => IdiomaService::t('busca_documentos.tipo.funcionariocriterios', ['pt' => 'Documento de funcionário', 'en' => 'Employee document', 'es' => 'Documento de empleado']),
    'tipo.funcionariotreinamentos' => IdiomaService::t('busca_documentos.tipo.funcionariotreinamentos', ['pt' => 'Treinamento de funcionário', 'en' => 'Employee training', 'es' => 'Capacitación de empleado']),
    'voltar_sugestao' => $t('voltar_sugestao', ['pt' => 'Voltar para sugestão', 'en' => 'Back to suggestion', 'es' => 'Volver a sugerencia']),
    'marcar' => $t('marcar', ['pt' => 'Marcar os termos desta página', 'en' => 'Mark the terms on this page', 'es' => 'Marcar los términos de esta página']),
    'marcar_linha' => $t('marcar_linha', ['pt' => 'Marcar o termo', 'en' => 'Mark the term', 'es' => 'Marcar el término']),
    'selecione' => $t('selecione', ['pt' => 'Marque os termos ou selecione uma linha', 'en' => 'Mark the terms or select a row', 'es' => 'Marque los términos o seleccione una fila']),
    'so_sugestoes' => $t('so_sugestoes', ['pt' => 'Sugestões', 'en' => 'Suggestions', 'es' => 'Sugerencias']),
    'titulo_novo' => $t('titulo_novo', ['pt' => 'Novo termo', 'en' => 'New term', 'es' => 'Nuevo término']),
    'titulo_editar' => $t('titulo_editar', ['pt' => 'Editar termo', 'en' => 'Edit term', 'es' => 'Editar término']),
    'confirmar_status' => $t('confirmar_status', ['pt' => 'Marcar {n} termo(s) como {s}?', 'en' => 'Mark {n} term(s) as {s}?', 'es' => '¿Marcar {n} término(s) como {s}?']),
    'feito' => $t('feito', ['pt' => '{n} termo(s) alterado(s).', 'en' => '{n} term(s) changed.', 'es' => '{n} término(s) modificado(s).']),
    'excluidos' => $t('excluidos', ['pt' => '{n} termo(s) excluído(s).', 'en' => '{n} term(s) deleted.', 'es' => '{n} término(s) eliminado(s).']),
    'erro' => $t('erro', ['pt' => 'Não foi possível concluir agora. Tente de novo em instantes.', 'en' => 'This could not be completed now. Try again shortly.', 'es' => 'No fue posible concluir ahora. Intente de nuevo en instantes.']),
    'erro_carregar' => $t('erro_carregar', ['pt' => 'Não foi possível carregar o dicionário agora.', 'en' => 'Could not load the dictionary now.', 'es' => 'No fue posible cargar el diccionario ahora.']),
];
$tipos = ['licencas', 'controles', 'requisitos', 'treinamentos', 'infraestrutura', 'fornecedorcriterios', 'funcionariocriterios', 'funcionariotreinamentos'];
$pode = ['incluir' => !empty($permissao['pode_incluir']), 'editar' => !empty($permissao['pode_editar']), 'excluir' => !empty($permissao['pode_excluir']), 'admin' => $admin];
$csrf = (string)$_SESSION['busca_dicionario_csrf'];

// Termos (todas as situações e bases; os filtros são do grid). A view da empresa junta a base comum.
$itens = []; $erro = '';
try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = $pdo->prepare('CALL sp_busca_dicionario_listar(?, ?, ?)'); $s->execute(['', '', '']);
    $itens = $s->fetchAll(PDO::FETCH_ASSOC);
    while ($s->nextRowset()) {}
    $s->closeCursor();
} catch (Throwable $ex) { error_log('busca_dicionario: ' . $ex->getMessage()); $erro = $T['erro_carregar']; }

$COR = ['SUGESTAO' => 'a-vencer', 'APROVADO' => 'aprovado', 'REJEITADO' => 'reprovado'];
$linhas = [];
foreach ($itens as $it) {
    $base = (string)($it['base'] ?? ''); $status = (string)($it['status'] ?? '');
    $alteravel = $base !== 'UNIVERSAL' || $admin;
    $contexto = implode(', ', array_map(static fn($c) => $T['tipo.' . $c] ?? $c, array_values(array_filter(explode(',', (string)($it['contexto'] ?? ''))))));
    $termoTx = (string)($it['termo'] ?? '');
    $sigla = (int)($it['sigla'] ?? 0) === 1;
    $exemplo = trim((string)($it['exemplo'] ?? ''));
    $stTx = $T['s_' . $status] ?? $status;
    $dados = ['base' => $base, 'id' => (int)($it['coddicionario'] ?? 0), 'termo' => $termoTx, 'significado' => (string)($it['significado'] ?? ''),
        'sinonimos' => (string)($it['sinonimos'] ?? ''), 'sigla' => $sigla ? 1 : 0, 'contexto' => (string)($it['contexto'] ?? ''), 'status' => $status];
    // ações da linha (escondidas; a barra aciona a da linha selecionada)
    $acoesLinha = $alteravel && $pode['editar'] ? '<button type="button" data-linha-acao="editar"></button>' : '';
    $linhas[] = [
        'attrs' => 'data-dic="' . $h((string)json_encode($dados, JSON_UNESCAPED_UNICODE)) . '" data-dic-alteravel="' . ($alteravel ? '1' : '0') . '" data-grupo="' . $h($status) . '"',
        'cells' => [
            'TERMO' => ['text' => $termoTx, 'html' => '<strong>' . $h($termoTx) . '</strong>' . ($sigla ? ' <span class="dic-etq" title="' . $h($T['c_sigla']) . '">' . $h($T['sigla_curta']) . '</span>' : '') . greenPortalGridLocalLinha($acoesLinha),
                'title' => $exemplo !== '' ? $T['exemplo'] . ': ' . $exemplo : $termoTx],
            'SIGNIFICADO' => ['text' => (string)($it['significado'] ?? ''), 'title' => (string)($it['significado'] ?? '')],
            'SINONIMOS' => ['text' => (string)($it['sinonimos'] ?? ''), 'title' => (string)($it['sinonimos'] ?? '')],
            'CONTEXTO' => ['text' => $contexto, 'title' => $contexto],
            'BASE' => ['text' => $T['b_' . $base] ?? $base],
            'ORIGEM' => ['text' => $T['o_' . ($it['origem'] ?? '')] ?? (string)($it['origem'] ?? '')],
            'OCORRENCIAS' => ['text' => (int)($it['ocorrencias'] ?? 0) ? (string)(int)$it['ocorrencias'] : '', 'sort' => str_pad((string)(int)($it['ocorrencias'] ?? 0), 9, '0', STR_PAD_LEFT)],
            'STATUS' => ['text' => $stTx, 'html' => '<span class="pdf-situacao"><i class="pdf-legenda-cor pdf-cor-' . ($COR[$status] ?? 'sem-situacao') . '" aria-hidden="true"></i><span>' . $h($stTx) . '</span></span>'],
        ],
        'actions' => $alteravel && ($pode['editar'] || $pode['excluir'])
            ? '<input class="form-check-input" type="checkbox" data-grid-marcar data-dic-marcar aria-label="' . $h($T['marcar_linha']) . '">'
            : (!$alteravel ? '<i class="bi bi-lock text-muted" title="' . $h($T['so_admin']) . '"></i>' : ''),
    ];
}
$btn = static fn(string $attr, string $icone, string $cor, string $titulo) =>
    '<button type="button" class="btn btn-sm btn-outline-' . $cor . ' grid-crud-button" ' . $attr . ' disabled title="' . $h($titulo) . '" aria-label="' . $h($titulo) . '"><i class="bi ' . $icone . '"></i></button>';
$extras = '';
if ($pode['editar']) {
    $extras .= $btn('data-dic-lote="APROVADO"', 'bi-check2-circle', 'success', $T['aprovar'])
        . $btn('data-dic-lote="REJEITADO"', 'bi-x-circle', 'secondary', $T['rejeitar'])
        . $btn('data-dic-lote="SUGESTAO"', 'bi-arrow-counterclockwise', 'secondary', $T['sugestao_voltar'])
        . $btn('data-grid-acao-linha="editar"', 'bi-pencil', 'primary', $T['editar']);
}
?><!doctype html>
<html lang="<?= IdiomaService::idioma() === 'pt' ? 'pt-BR' : $h(IdiomaService::idioma()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $h($T['titulo']) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<link rel="stylesheet" href="../assets/css/portaria-documentacao-fornecedor.css?v=5">
<?php greenPortalGridLocalHead(); ?>
<link rel="stylesheet" href="../assets/css/busca-dicionario.css?v=3">
</head>
<body class="dic-pagina" data-transacao="BUSCA_DICIONARIO" data-csrf="<?= $h($csrf) ?>" data-api="api/busca_dicionario.php">
<div class="alert py-2 mb-2" role="status" data-nc-aviso hidden></div>
<?php if ($erro !== ''): ?><div class="alert alert-warning py-2"><?= $h($erro) ?></div><?php endif; ?>
<?php greenPortalGridLocal([
    'transaction' => 'BUSCA_DICIONARIO', 'fragment_class' => 'dic-grid', 'id' => 'buscaDicionarioGrid',
    'columns' => [
        'TERMO' => ['label' => $T['c_termo'], 'width' => '140px'],
        'SIGNIFICADO' => ['label' => $T['c_significado']],
        'SINONIMOS' => ['label' => $T['c_sinonimos']],
        'CONTEXTO' => ['label' => $T['c_contexto']],
        'BASE' => ['label' => $T['c_base'], 'filter' => 'select', 'width' => '150px'],
        'ORIGEM' => ['label' => $T['c_origem'], 'filter' => 'select', 'width' => '140px'],
        'OCORRENCIAS' => ['label' => $T['c_ocorrencias'], 'filter' => 'none', 'width' => '90px'],
        'STATUS' => ['label' => $T['c_status'], 'filter' => 'select', 'width' => '120px'],
    ],
    'rows' => $linhas,
    'actions_label' => $T['marcar'], 'select_all' => true,
    'buttons' => ['new' => true, 'new_attribute' => 'data-dic-novo', 'delete' => true, 'delete_attribute' => 'data-dic-excluir', 'columns' => true,
        'permission' => ['pode_incluir' => $pode['incluir'], 'pode_excluir' => $pode['excluir']]],
    'extras' => $extras,
    'double_click_action' => 'editar',
    'initial_group' => ['SUGESTAO', $T['so_sugestoes']],
    'default_sort' => ['TERMO', 'asc'],
    'empty' => $T['nenhum'],
]); ?>
<div class="modal fade" id="dicModal" tabindex="-1" aria-labelledby="dicModalTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content dic-form" data-dic-form novalidate>
    <div class="modal-header py-2"><h5 class="modal-title fs-6" id="dicModalTitulo" data-dic-form-titulo><?= $h($T['titulo_novo']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $h($T['cancelar']) ?>"></button></div>
    <div class="modal-body">
      <div class="alert alert-danger py-1 px-2 small" data-dic-form-erro hidden></div>
      <input type="hidden" name="base"><input type="hidden" name="id">
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label" for="dicTermo"><?= $h($T['c_termo']) ?> *</label><input type="text" class="form-control form-control-sm" id="dicTermo" name="termo" maxlength="100" required></div>
        <div class="col-md-8"><label class="form-label" for="dicSignificado"><?= $h($T['c_significado']) ?> *</label><input type="text" class="form-control form-control-sm" id="dicSignificado" name="significado" maxlength="300" required></div>
        <div class="col-12"><label class="form-label" for="dicSinonimos"><?= $h($T['c_sinonimos']) ?></label><input type="text" class="form-control form-control-sm" id="dicSinonimos" name="sinonimos" maxlength="1000"><div class="form-text"><?= $h($T['sinonimos_ajuda']) ?></div></div>
        <div class="col-md-6"><div class="form-check mt-1"><input type="checkbox" class="form-check-input" id="dicSigla" name="sigla" value="1"><label class="form-check-label" for="dicSigla"><?= $h($T['c_sigla']) ?></label></div></div>
        <?php if ($admin): ?>
        <div class="col-md-6" data-dic-base-nova><label class="form-label" for="dicBase"><?= $h($T['c_base']) ?></label><select class="form-select form-select-sm" id="dicBase" name="base_nova"><option value="EMPRESA"><?= $h($T['b_EMPRESA']) ?></option><option value="UNIVERSAL"><?= $h($T['b_UNIVERSAL']) ?></option></select></div>
        <?php endif; ?>
        <fieldset class="col-12"><legend class="form-label fs-6 mb-1"><?= $h($T['c_contexto']) ?> <small class="text-muted"><?= $h($T['contexto_ajuda']) ?></small></legend>
          <div class="dic-contexto"><?php foreach ($tipos as $tp): ?><div class="form-check"><input type="checkbox" class="form-check-input" id="dicCtx_<?= $h($tp) ?>" name="contexto" value="<?= $h($tp) ?>"><label class="form-check-label" for="dicCtx_<?= $h($tp) ?>"><?= $h($T['tipo.' . $tp]) ?></label></div><?php endforeach; ?></div>
        </fieldset>
      </div>
    </div>
    <div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $h($T['cancelar']) ?></button><button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2"></i> <?= $h($T['salvar']) ?></button></div>
  </form></div>
</div>
<script>window.DIC_TEXTOS = <?= json_encode($T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.DIC_PODE = <?= json_encode($pode) ?>;</script>
<?php greenPortalGridLocalScripts(); ?>
<script src="../assets/js/nc-administracao.js?v=1"></script>
<script src="../assets/js/busca-dicionario.js?v=4"></script>
</body>
</html>
