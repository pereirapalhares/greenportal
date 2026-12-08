<?php
declare(strict_types=1);

/*
 * Requisitos legais › Grupos de leis (migração 419; tela no padrão em 07/12/2026, migração 452 = Ajuda).
 * Popup (iframe, 90% de quem chamou) aberto pelo botão "Grupos de leis" do grid de Requisitos legais com a linha selecionada
 * (lei × unidade): título com a lei, explicação, grid padrão (components/grid_local.php: barra de ícones com Ajuda da transação
 * modulolegal_legislacao_grupos, "Buscar no grid", filtro e ordenação por coluna, paginação) com os grupos da empresa
 * (os grupos da lei selecionada primeiro; coluna "Esta lei" retirada a pedido em 07/12/2026). Novo (IA), Ver/editar e Excluir ficam na barra (Compartilhar documentos retirado a pedido em 07/12/2026); editor e compartilhamento
 * em modal. Dados e gravações: principal/api/legislacao_grupos.php (mesma permissão REQUISITOS_LEGAIS, CSRF da sessão).
 */
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
require_once dirname(__DIR__) . '/classes/LegislacaoTextos.php';

const LG_TRANSACAO = 'modulolegal_legislacao_grupos';
$X = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('legislacao_grupos.tela.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit($h($X('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired.', 'Su sesión expiró.'))); }
$pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit($h($X('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired.', 'Su sesión expiró.'))); }
$perm = PermissaoTransacao::obter('REQUISITOS_LEGAIS');
if (empty($perm['pode_visualizar'])) { http_response_code(403); exit($h($X('sem_permissao', 'Sem permissão em Requisitos legais.', 'No permission in Legal requirements.', 'Sin permiso en Requisitos legales.'))); }
$podeEditar = !empty($perm['pode_editar']);
if (empty($_SESSION['legislacao_grupos_csrf'])) $_SESSION['legislacao_grupos_csrf'] = bin2hex(random_bytes(24));
$csrf = (string)$_SESSION['legislacao_grupos_csrf'];
$leg = max(0, (int)($_GET['leg'] ?? 0));
$unid = (int)($_GET['unid'] ?? -1);
$codigo = mb_substr(trim((string)($_GET['codigo'] ?? '')), 0, 60);
$unidade = mb_substr(trim((string)($_GET['unidade'] ?? '')), 0, 120);
$idioma = IdiomaService::idioma();

$sel = static function (string $t, array $f, int $n = 1000) use ($pdo): array {
    $s = $pdo->prepare('CALL sp_crud_select(:t,:f,NULL,:n,0)');
    $s->execute(['t' => $t, 'f' => json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE), 'n' => $n]);
    $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r;
};
$exato = static fn($v): array => ['value' => (string)$v, 'exact' => true];
$erro = '';
$grupos = [];
try {
    $membro = [];
    if ($leg > 0) foreach ($sel('vw_legislacao_grupoxlei', ['CODLEGISLACAO' => $exato($leg)], 500) as $r) $membro[(int)$r['CODGRUPO']] = true;
    foreach ($sel('vw_legislacao_grupos', [], 1000) as $g) $grupos[] = $g + ['_membro' => isset($membro[(int)$g['CODGRUPO']])];
    usort($grupos, static fn($a, $b) => [!$a['_membro'], mb_strtolower((string)($a['NOME'] ?? ''))] <=> [!$b['_membro'], mb_strtolower((string)($b['NOME'] ?? ''))]);
} catch (Throwable $e) {
    error_log('[legislacao_grupos tela] ' . $e->getMessage());
    $erro = $X('sem_migracao', 'Grupos de leis ainda não instalados nesta empresa (migração 419).', 'Law groups not installed in this company (migration 419).', 'Grupos de leyes no instalados en esta empresa (migración 419).');
}

$sim = $X('sim', 'Sim', 'Yes', 'Sí'); $nao = $X('nao', 'Não', 'No', 'No');
$linhas = [];
foreach ($grupos as $g) {
    $id = (int)$g['CODGRUPO']; $eh = (bool)$g['_membro']; $ia = (string)($g['ORIGEM'] ?? '') === 'IA';
    $acoes = '<button type="button" data-linha-acao="editar" data-id="' . $id . '"></button>';
    if ($podeEditar) $acoes .= '<button type="button" data-linha-acao="excluir" data-id="' . $id . '" data-nome="' . $h($g['NOME'] ?? '') . '"></button>';
    $linhas[] = ['cells' => [
        'SETA' => ['text' => '', 'html' => '<button type="button" class="lg-seta" data-lg-seta="' . $id . '" title="' . $h($X('seta', 'Mostrar as leis do grupo', 'Show the group laws', 'Mostrar las leyes del grupo')) . '" aria-expanded="false"><i class="bi bi-chevron-right"></i></button>'],
        'NOME' => ['text' => (string)($g['NOME'] ?? ''), 'html' => '<strong>' . $h($g['NOME'] ?? '') . '</strong>' . greenPortalGridLocalLinha($acoes)],
        'PALAVRAS' => ['text' => (string)($g['PALAVRAS_CHAVE'] ?? '')],
        'QTD' => ['text' => (string)(int)($g['QTD_LEIS'] ?? 0), 'sort' => str_pad((string)(int)($g['QTD_LEIS'] ?? 0), 6, '0', STR_PAD_LEFT)],
        'ORIGEM' => ['text' => $ia ? 'IA' : $X('manual', 'Manual', 'Manual', 'Manual'), 'html' => $ia ? '<span class="badge text-bg-light border"><i class="bi bi-stars"></i> IA</span>' : $h($X('manual', 'Manual', 'Manual', 'Manual'))],
    ]];
}
$btn = static fn(string $icone, string $dica, string $attr, bool $linha = false, string $cor = 'outline-primary'): string =>
    '<button type="button" class="btn btn-sm btn-' . $cor . ' grid-crud-button" ' . $attr . ($linha ? ' disabled' : '') . ' title="' . $h($dica) . '" aria-label="' . $h($dica) . '"><i class="bi ' . $h($icone) . '"></i></button>';
$extras = $btn('bi-eye', $podeEditar ? $X('btn_editar', 'Ver / editar o grupo (leis e palavras-chave)', 'View / edit the group', 'Ver / editar el grupo') : $X('btn_ver', 'Ver o grupo', 'View the group', 'Ver el grupo'), 'data-grid-acao-linha="editar"', true);
if ($podeEditar) {
    $extras .= $btn('bi-stars', $X('btn_novo_ia', 'Novo grupo a partir desta lei (a IA sugere o nome e as palavras-chave)', 'New group from this law (AI)', 'Nuevo grupo a partir de esta ley (IA)'), 'data-lg-novo' . ($leg > 0 ? '' : ' disabled'));
}
// Colunas das leis do grupo (seta): as mesmas do grid de Manutenção Legal › Legislação, mais as palavras-chave da lei (07/12/2026)
$CL = static fn(string $k): string => LegislacaoTextos::t('grid.col_' . $k);
$colunasLeis = [
    ['CODIGO', $CL('codigo'), 130], ['ASSUNTOS', $CL('assuntos'), 220], ['AMBITO', $CL('ambito'), 120], ['TIPO', $CL('tipo'), 150],
    ['NR', $CL('numero'), 80], ['ANO', $CL('ano'), 70], ['ARTIGOS', $CL('artigos'), 160], ['MEIO_AMBIENTE', $CL('meio_ambiente'), 105],
    ['SEGURANCA', $CL('seguranca'), 95], ['QUALIDADE', $CL('qualidade'), 95], ['RESPOSABILIDADE', $CL('responsabilidade'), 125], ['PADRAO', $CL('padrao'), 380],
    ['DATA_ATUALIZACAO', $CL('data_atualizacao'), 115], ['SITUACAO_DA_LEI', $CL('situacao'), 130], ['DEVIDO_DA_LEI', $CL('devido'), 160],
    ['RAZAO_INCLUSAO', $X('col_razao', 'Razão da inclusão', 'Reason for inclusion', 'Razón de la inclusión'), 170], ['PALAVRAS', $X('det_palavras', 'Palavras-chave da lei', 'Law keywords', 'Palabras clave de la ley'), 220],
];
$valoresLei = LegislacaoTextos::valores() + ['Sim' => $X('sim', 'Sim', 'Yes', 'Sí'), 'Não' => $X('nao', 'Não', 'No', 'No')];
$titulo = $X('titulo', 'Grupos de leis', 'Law groups', 'Grupos de leyes');
// assunto da lei selecionada, para o usuário saber do que trata o requisito (título do popup)
$assuntoLei = '';
if ($leg > 0) { try { require_once dirname(__DIR__) . '/classes/LegislacaoAssociacoes.php'; $assuntoLei = (string)(LegislacaoAssociacoes::resumoLeis([$leg])[$leg]['assuntos'] ?? ''); } catch (Throwable $e) { error_log('[legislacao_grupos tela] assunto: ' . $e->getMessage()); } }
$tituloCompleto = $titulo . ($codigo !== '' ? ' — ' . $codigo : '') . ($assuntoLei !== '' ? ' · ' . $assuntoLei : '') . ($unidade !== '' ? ' · ' . $unidade : '');
$tituloCurto = $titulo . ($codigo !== '' ? ' — ' . $codigo : '') . ($assuntoLei !== '' ? ' · ' . mb_strimwidth($assuntoLei, 0, 110, '…', 'UTF-8') : '') . ($unidade !== '' ? ' · ' . $unidade : '');
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>" data-popup-cheio><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($tituloCurto) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>
body{display:flex;flex-direction:column;padding:10px 12px;gap:8px;background:#fff}html,body{height:100%!important;overflow:hidden!important}
.lg-cab{flex:0 0 auto}.lg-cab h2{font-size:14px;margin:0;display:flex;align-items:center;gap:6px;flex-wrap:wrap}.lg-cab .lg-sub{font-size:11px;color:var(--gp-muted,#5f6878);margin-top:2px}
.lg-aviso{flex:0 0 auto;font-size:12px}.lg-aviso:empty{display:none}
.setup-fragment.grid-local-fragment{height:auto!important;flex:1 1 0!important;min-height:0!important;display:flex;flex-direction:column;margin:0;overflow:hidden!important;padding:0!important;background:transparent}
.grid-local-fragment>.crud-toolbar,.grid-local-fragment>.grid-pagination,.grid-local-fragment>.alert{flex:0 0 auto}
.grid-local-fragment .menu-grid-form{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}.grid-local-fragment .menu-grid-scroll{flex:1 1 auto;min-height:0;max-height:none!important;overflow:auto!important}
.grid-local-fragment .menu-batch-grid thead th{position:sticky;top:0;z-index:1}
.lg-modal .modal-body{font-size:12px}.lg-modal label{font-size:11px;margin-bottom:2px}.lg-leis{max-height:46vh;overflow:auto;border:1px solid var(--gp-border,#e1e1d8);border-radius:8px}
.lg-leis table{font-size:11px;margin:0}.lg-leis thead th{position:sticky;top:0;background:#fff;z-index:1}
.lg-seta{border:0;background:transparent;padding:0 4px;color:var(--gp-primary,#062143);font-size:13px;line-height:1}.lg-seta i{display:inline-block;transition:transform .15s}.lg-seta[aria-expanded="true"] i{transform:rotate(90deg)}
/* 07/12/2026: botão desativado também mostra o nome ao passar o mouse (o clique continua bloqueado pelo disabled) */
.crud-toolbar button:disabled{pointer-events:auto!important;cursor:default!important}
.crud-actions>.grid-pagination{order:1}.crud-actions>.lg-como-ia{order:2}.lg-bloq td{color:#8a8f98;background:#f4f5f7!important}.lg-bloq-aviso{font-size:10px;color:#a15c00;white-space:normal}
.lg-proc{display:none;position:fixed;inset:0;z-index:3000;background:rgba(6,33,67,.35)}.lg-proc-caixa{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;border-radius:8px;padding:18px 26px;min-width:280px;max-width:90%;text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.25);font-size:13px}
.lg-como-ia{align-self:center;margin-left:10px;font-size:11px;white-space:nowrap;color:var(--gp-primary,#062143);text-decoration:underline}.lg-como-ia:hover{color:var(--gp-accent,#39bae5)}
#lgGruposGrid{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
tr.lg-detalhe>td{background:var(--gp-page,#f0f0e8)!important;padding:6px 8px 10px 34px!important;cursor:default;white-space:normal!important;min-width:0!important;overflow:hidden}
.lg-det-barra{display:flex;align-items:center;gap:8px;margin-bottom:4px}.lg-det-wrap{width:100%;max-width:100%;overflow-x:auto;border:1px solid var(--gp-border,#e1e1d8);border-radius:6px;background:#fff}
.lg-det{table-layout:fixed;border-collapse:separate;border-spacing:0;font-size:11px;margin:0}.lg-det th{background:var(--gp-soft,#e2f3fa);font-weight:600;padding:4px 6px;position:static!important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lg-det td{padding:3px 4px;border-top:1px solid var(--gp-border,#e1e1d8);vertical-align:middle}.lg-det .grid-local-campo{min-height:26px;padding:3px 6px;overflow:hidden;text-overflow:ellipsis}
.lg-det td.lg-cod .grid-local-campo{display:flex;align-items:center;justify-content:space-between;gap:4px}
.lg-det .lg-cod{white-space:nowrap}.lg-det .lg-texto-lei{border:0;background:transparent;padding:0 0 0 4px;color:var(--gp-primary,#062143)}.lg-det .lg-texto-lei:hover{color:var(--gp-accent,#39bae5)}
.lg-det .lg-pal{display:inline-block;margin:0 3px 3px 0;padding:0 6px;border-radius:999px;background:var(--gp-soft,#e2f3fa);white-space:nowrap}
</style></head><body class="gp-pagina" data-transacao="<?= LG_TRANSACAO ?>">
<div class="lg-cab"><?php /* 07/12/2026: sem título repetido — o título fica só na barra do popup (lei, assunto e unidade) */ ?>
<div class="lg-sub"><?= $h($X('explica3', 'Leis parecidas (mesmo tema de obrigação) ficam num grupo, para consultá-las juntas. Os grupos de que a lei selecionada faz parte aparecem primeiro.', 'Similar laws (same obligation theme) are kept in a group, to be viewed together. The groups the selected law belongs to come first.', 'Las leyes parecidas (mismo tema de obligación) quedan en un grupo, para consultarlas juntas. Los grupos de la ley seleccionada aparecen primero.')) ?><?= $podeEditar ? '' : ' <i class="bi bi-lock"></i> ' . $h($X('somente_consulta', 'Somente consulta.', 'Read only.', 'Solo consulta.')) ?></div></div>
<div class="lg-aviso" data-lg-aviso><?= $erro !== '' ? '<div class="alert alert-warning py-1 px-2 mb-0">' . $h($erro) . '</div>' : '' ?></div>
<?php greenPortalGridLocal([
    'transaction' => LG_TRANSACAO, 'id' => 'lgGruposGrid', 'fragment_class' => 'lg-grid',
    'columns' => [
        'SETA' => ['label' => '', 'filter' => 'none', 'width' => '34px'],
        'NOME' => ['label' => $X('col_nome', 'Grupo', 'Group', 'Grupo'), 'filter' => 'text', 'width' => '28%'],
        'PALAVRAS' => ['label' => $X('col_palavras', 'Palavras-chave', 'Keywords', 'Palabras clave'), 'filter' => 'text'],
        'QTD' => ['label' => $X('col_qtd', 'Leis', 'Laws', 'Leyes'), 'filter' => 'none', 'width' => '70px'],
        'ORIGEM' => ['label' => $X('col_origem', 'Origem', 'Source', 'Origen'), 'filter' => 'select', 'width' => '90px'],
    ],
    'rows' => $linhas,
    'empty' => $X('vazio', 'Nenhum grupo de leis nesta empresa.', 'No law group in this company.', 'Ningún grupo de leyes en esta empresa.') . ($podeEditar ? ' ' . $X('vazio_dica', 'Use o botão com estrelas para criar um grupo a partir desta lei.', 'Use the stars button to create a group from this law.', 'Use el botón de estrellas para crear un grupo a partir de esta ley.') : ''),
    'default_sort' => [], // 07/12/2026: sem a coluna "Esta lei"; os grupos da lei selecionada vêm primeiro (ordem do servidor)
    'buttons' => ['reload' => true, 'columns' => true, 'delete' => $podeEditar, 'delete_attribute' => 'data-grid-acao-linha="excluir"'],
    'extras' => $extras, 'double_click_action' => 'editar',
]); ?>
<div class="modal fade lg-modal" id="lgEditor" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header py-2"><h5 class="modal-title fs-6" data-lg-ed-titulo></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div data-lg-ed-aviso></div>
    <div class="row g-2"><div class="col-md-5"><label><?= $h($X('nome', 'Nome do grupo', 'Group name', 'Nombre del grupo')) ?></label><input class="form-control form-control-sm" data-lg-nome maxlength="150"></div>
    <div class="col-md-7"><label><?= $h($X('palavras', 'Palavras-chave (separadas por ;)', 'Keywords (separated by ;)', 'Palabras clave (separadas por ;)')) ?></label><div class="input-group input-group-sm"><input class="form-control" data-lg-palavras><button type="button" class="btn btn-outline-primary" data-lg-buscar><i class="bi bi-search"></i> <?= $h($X('buscar', 'Buscar leis', 'Find laws', 'Buscar leyes')) ?></button></div></div></div>
    <div class="d-flex justify-content-between align-items-center mt-3 mb-1"><strong class="small"><?= $h($X('leis_grupo', 'Leis do grupo', 'Group laws', 'Leyes del grupo')) ?>: <span data-lg-qtd>0</span></strong><small class="text-muted" data-lg-info></small></div>
    <div class="lg-leis"><table class="table table-sm table-striped"><thead><tr><th style="width:32px"></th><th style="width:130px"><?= $h($X('lei', 'Lei', 'Law', 'Ley')) ?></th><th style="width:30%"><?= $h($X('termos', 'Palavras encontradas', 'Words found', 'Palabras encontradas')) ?></th><th><?= $h($X('requisito', 'Requisito', 'Requirement', 'Requisito')) ?></th></tr></thead><tbody data-lg-leis></tbody></table></div>
  </div>
  <div class="modal-footer py-2"><?php if ($podeEditar): ?><button type="button" class="btn btn-sm btn-success" data-lg-salvar><i class="bi bi-check2"></i> <?= $h($X('salvar', 'Gravar grupo', 'Save group', 'Guardar grupo')) ?></button><?php endif; ?><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $h($X('fechar', 'Fechar', 'Close', 'Cerrar')) ?></button></div>
</div></div></div>
<?php $comoIa = IdiomaService::t('legislacao_grupos.tela.como_ia_texto2', ['pt' => '<p>A IA <strong>não escolhe as leis</strong>. Ela só sugere o <strong>nome do grupo</strong> e as <strong>palavras-chave</strong>; quem encontra as leis é uma busca de texto.</p><ol><li><strong>A IA lê só a lei selecionada</strong> (a do título): código, artigos, assuntos e o texto do padrão. Com isso ela gera de 3 a 8 palavras-chave curtas que identificam o tema da obrigação, evitando palavras genéricas, e um nome para o grupo.</li><li><strong>O sistema procura as leis pelas palavras.</strong> Cada palavra-chave (até 10, com pelo menos 3 letras) passa pela mesma busca do “Buscar no grid” de Requisitos legais, em todos os requisitos da empresa (todas as unidades). Para cada lei encontrada ficam anotadas as palavras que bateram, e a lista vem ordenada das que bateram mais palavras para as que bateram menos (no máximo 300 leis).</li><li><strong>Pré-seleção:</strong> ficam marcadas as leis com <strong>2 ou mais palavras</strong> encontradas. Você confere, desmarca ou marca outras, pode mudar as palavras e clicar em Buscar leis de novo, e então grava o grupo.</li><li><strong>Grupos da mesma lei não se repetem:</strong> uma lei que já está em outro grupo desta lei aparece na lista desmarcada e bloqueada, com o aviso “Já está no grupo X”. A IA recebe as palavras-chave dos grupos que já existem e não pode repeti-las; se repetir, o sistema retira a palavra. Se você mesmo digitar uma palavra já usada em outro grupo, aparece só um aviso.</li></ol><p><strong>Atenção:</strong> o critério é coincidência de texto, não semelhança de sentido. Uma palavra muito comum (ex.: “licenciamento”, “CONAMA”) aparece em muitas leis e aumenta o grupo; nesses casos, troque por palavras mais específicas antes de gravar.</p>', 'en' => '<p>The AI <strong>does not choose the laws</strong>. It only suggests the <strong>group name</strong> and the <strong>keywords</strong>; the laws are found by a text search.</p><ol><li><strong>The AI reads only the selected law</strong> (the one in the title): code, articles, subjects and standard text. It creates 3 to 8 short keywords for the obligation theme, avoiding generic words, and a group name.</li><li><strong>The system searches the laws by the words.</strong> Each keyword (up to 10, at least 3 letters) goes through the same “Search in grid” of Legal requirements, over all company requirements (all units). For each law found, the matching words are noted, and the list is sorted from most to fewest matches (at most 300 laws).</li><li><strong>Pre-selection:</strong> laws with <strong>2 or more matching words</strong> are marked. You check, unmark or mark others, can change the words and click Find laws again, then save the group.</li><li><strong>Groups of the same law do not overlap:</strong> a law already in another group of this law is listed unmarked and locked, with the note “Already in group X”. The AI receives the keywords of the existing groups and cannot repeat them; if it does, the system removes the word. If you type a word already used in another group, only a warning is shown.</li></ol><p><strong>Note:</strong> the criterion is text match, not meaning. A very common word (e.g., “licensing”, “CONAMA”) appears in many laws and enlarges the group; in that case use more specific words before saving.</p>', 'es' => '<p>La IA <strong>no elige las leyes</strong>. Solo sugiere el <strong>nombre del grupo</strong> y las <strong>palabras clave</strong>; las leyes se encuentran por una búsqueda de texto.</p><ol><li><strong>La IA lee solo la ley seleccionada</strong> (la del título): código, artículos, asuntos y texto del estándar. Con eso genera de 3 a 8 palabras clave cortas sobre el tema de la obligación, evitando palabras genéricas, y un nombre para el grupo.</li><li><strong>El sistema busca las leyes por las palabras.</strong> Cada palabra clave (hasta 10, con al menos 3 letras) pasa por la misma búsqueda de “Buscar en la cuadrícula” de Requisitos legales, en todos los requisitos de la empresa (todas las unidades). Para cada ley encontrada se anotan las palabras que coincidieron, y la lista viene ordenada de más a menos coincidencias (máximo 300 leyes).</li><li><strong>Preselección:</strong> quedan marcadas las leyes con <strong>2 o más palabras</strong> encontradas. Usted revisa, desmarca o marca otras, puede cambiar las palabras y hacer clic en Buscar leyes de nuevo, y luego guarda el grupo.</li><li><strong>Los grupos de la misma ley no se repiten:</strong> una ley que ya está en otro grupo de esta ley aparece desmarcada y bloqueada, con el aviso “Ya está en el grupo X”. La IA recibe las palabras clave de los grupos existentes y no puede repetirlas; si las repite, el sistema retira la palabra. Si usted escribe una palabra ya usada en otro grupo, solo aparece un aviso.</li></ol><p><strong>Atención:</strong> el criterio es coincidencia de texto, no de sentido. Una palabra muy común (ej.: “licenciamiento”, “CONAMA”) aparece en muchas leyes y agranda el grupo; en ese caso use palabras más específicas antes de guardar.</p>']); ?>
<div class="modal fade lg-modal" id="lgComoIa" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header py-2"><h5 class="modal-title fs-6"><i class="bi bi-stars me-1"></i><?= $h($X('como_ia', 'Como a IA agrupa as leis', 'How the AI groups the laws', 'Cómo la IA agrupa las leyes')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body" style="font-size:12px"><?= strip_tags($comoIa, '<p><strong><ol><ul><li><em><br>') ?></div>
  <div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $h($X('fechar', 'Fechar', 'Close', 'Cerrar')) ?></button></div>
</div></div></div>
<?php greenPortalGridLocalScripts(); ?>
<script src="../assets/js/ajuda-transacao.js?v=1"></script>
<script>
(function () {
    'use strict';
    var $ = window.jQuery, API = 'api/legislacao_grupos.php';
    var C = <?= json_encode([
        'titulo' => $tituloCurto, 'titulo_completo' => $tituloCompleto,
        'colunas' => $colunasLeis, 'valores' => $valoresLei, 'idioma' => $idioma,
        'leg' => $leg, 'unid' => $unid, 'codigo' => $codigo, 'unidade' => $unidade, 'csrf' => $csrf, 'pode' => $podeEditar,
        't' => [
            'erro' => $X('erro', 'Não foi possível concluir.', 'Could not complete.', 'No fue posible concluir.'),
            'novo' => $X('novo_titulo', 'Novo grupo de leis', 'New law group', 'Nuevo grupo de leyes'),
            'grupo' => $X('editar_titulo', 'Grupo de leis', 'Law group', 'Grupo de leyes'),
            'ia_lendo' => $X('ia_lendo', 'A IA está lendo a lei e gerando as palavras-chave...', 'The AI is reading the law and creating the keywords...', 'La IA está leyendo la ley y generando las palabras clave...'),
            'achadas' => $X('achadas', '{n} leis encontradas; marcadas as que têm 2 ou mais palavras. Confira antes de gravar.', '{n} laws found; those with 2 or more words are marked. Check before saving.', '{n} leyes encontradas; marcadas las que tienen 2 o más palabras. Verifique antes de guardar.'),
            'excluir_t' => $X('excluir_titulo', 'Excluir grupo de leis', 'Delete law group', 'Eliminar grupo de leyes'),
            'excluir_m' => $X('excluir_texto', 'Excluir o grupo "{nome}"? As leis e os documentos não mudam; só o grupo deixa de existir.', 'Delete the group "{nome}"? Laws and documents do not change.', '¿Eliminar el grupo "{nome}"? Las leyes y los documentos no cambian.'),
            'excluido' => $X('excluido', 'Grupo excluído.', 'Group deleted.', 'Grupo eliminado.'),
            'ja_no_grupo' => $X('ja_no_grupo', 'Já está no grupo {g}', 'Already in group {g}', 'Ya está en el grupo {g}'),
            'palavra_repetida' => $X('palavra_repetida', 'A palavra “{p}” já é usada no grupo {g}.', 'The word “{p}” is already used in group {g}.', 'La palabra “{p}” ya se usa en el grupo {g}.'),
            'ia_retirou' => $X('ia_retirou', 'Palavras sugeridas pela IA e retiradas por já existirem em outro grupo desta lei: {p}.', 'Words suggested by the AI and removed because they already exist in another group of this law: {p}.', 'Palabras sugeridas por la IA y retiradas por ya existir en otro grupo de esta ley: {p}.'),
            'buscando' => $X('buscando', 'Buscando as leis… aguarde para gravar.', 'Searching the laws… wait to save.', 'Buscando las leyes… espere para guardar.'),
            'minimo2' => $X('minimo2', 'Marque pelo menos 2 leis para gravar o grupo.', 'Mark at least 2 laws to save the group.', 'Marque al menos 2 leyes para guardar el grupo.'),
            'processando' => $X('processando', 'Processando...', 'Processing...', 'Procesando...'),
            'resultado' => $X('resultado', 'Resultado da busca de leis', 'Law search result', 'Resultado de la búsqueda de leyes'),
            'marcadas_n' => $X('marcadas_n', 'Leis marcadas para o grupo: {n}.', 'Laws marked for the group: {n}.', 'Leyes marcadas para el grupo: {n}.'),
            'como_ia' => $X('como_ia', 'Como a IA agrupa as leis', 'How the AI groups the laws', 'Cómo la IA agrupa las leyes'),
            'det_lei' => $X('det_lei', 'Lei', 'Law', 'Ley'),
            'det_requisitos' => $X('det_requisitos', 'Requisitos', 'Requirements', 'Requisitos'),
            'det_palavras' => $X('det_palavras', 'Palavras-chave da lei', 'Law keywords', 'Palabras clave de la ley'),
            'det_padrao' => $X('det_padrao', 'Padrão', 'Standard', 'Estándar'),
            'det_vazio' => $X('det_vazio', 'Nenhuma lei neste grupo.', 'No law in this group.', 'Ninguna ley en este grupo.'),
            'det_carregando' => $X('det_carregando', 'Carregando as leis do grupo...', 'Loading the group laws...', 'Cargando las leyes del grupo...'),
            'det_texto' => $X('det_texto', 'Ver o texto da lei', 'View the law text', 'Ver el texto de la ley'),
            'colunas' => $X('colunas', 'Colunas das leis', 'Law columns', 'Columnas de las leyes'),
            'colunas_dica' => $X('colunas_dica', 'Escolha as colunas das leis do grupo (vale para todos os grupos e fica gravado neste navegador).', 'Choose the columns of the group laws (kept in this browser).', 'Elija las columnas de las leyes del grupo (queda guardado en este navegador).'),
            'aplicar' => $X('aplicar_colunas', 'Aplicar', 'Apply', 'Aplicar'),
            'todas' => $X('todas_colunas', 'Todas', 'All', 'Todas'),
            'padrao_colunas' => $X('padrao_colunas', 'Padrão', 'Default', 'Predeterminado'),
            'det_total' => $X('det_total', '{n} lei(s) no grupo', '{n} law(s) in the group', '{n} ley(es) en el grupo'),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
    // título da barra do popup: lei, assunto e unidade (o texto inteiro fica na dica)
    // ao lado do código da lei, o ícone que abre o texto da lei (como no grid de Legislação)
    function abrirTextoLei(cod) {
        var url = new URL('legislacao_pdf.php?codigo=' + encodeURIComponent(cod), window.location.href).toString(), hst = host();
        if (!hst || !hst.jQuery) { window.open(url, '_blank'); return; }
        var frame = hst.jQuery('<iframe>', { title: cod, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url), op = { titulo: C.t.det_texto + ' — ' + cod, conteudo: frame };
        if (typeof hst.GreenPortalPopups.transacaoIndependente === 'function') hst.GreenPortalPopups.transacaoIndependente(op); else hst.GreenPortalPopups.transacao(op);
    }
    try {
        var fe = window.frameElement, mod = fe && fe.closest('.modal'), tit = mod && mod.querySelector('[data-popup-transacao-title], .modal-title');
        if (tit) {
            var pd = tit.ownerDocument, ini = C.titulo, resto = '';
            tit.textContent = ''; tit.setAttribute('title', C.titulo_completo);
            if (C.codigo && ini.indexOf(C.codigo) >= 0) { resto = ini.slice(ini.indexOf(C.codigo) + C.codigo.length); ini = ini.slice(0, ini.indexOf(C.codigo) + C.codigo.length); }
            tit.appendChild(pd.createTextNode(ini));
            if (C.codigo) {
                var b = pd.createElement('button');
                b.type = 'button'; b.className = 'btn btn-link p-0 mx-1 align-baseline'; b.style.cssText = 'font-size:15px;line-height:1;color:inherit;text-decoration:none';
                b.title = C.t.det_texto + ' ' + C.codigo; b.setAttribute('aria-label', b.title);
                b.innerHTML = '<i class="bi bi-file-earmark-pdf"></i>';
                b.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); abrirTextoLei(C.codigo); });
                tit.appendChild(b);
            }
            if (resto) tit.appendChild(pd.createTextNode(resto));
        }
    } catch (e) {}
    function aviso($onde, txt, tipo) { $onde.html(txt ? '<div class="alert alert-' + (tipo || 'danger') + ' py-1 px-2 mb-2">' + esc(txt) + '</div>' : ''); }
    function host() { try { return window.top && window.top.GreenPortalPopups ? window.top : (window.parent && window.parent.GreenPortalPopups ? window.parent : null); } catch (e) { return null; } }
    function msgErro(x) { return (x && x.responseJSON && x.responseJSON.message) || (x && x.message) || C.t.erro; }
    function recarregar(msg) { try { if (msg) sessionStorage.setItem('lg-msg', msg); } catch (e) {} window.location.replace(window.location.href); }
    try { var m = sessionStorage.getItem('lg-msg'); if (m) { sessionStorage.removeItem('lg-msg'); aviso($('[data-lg-aviso]'), m, 'success'); setTimeout(function () { aviso($('[data-lg-aviso]'), ''); }, 6000); } } catch (e) {}

    // Editor do grupo (novo pela IA ou existente)
    var $ed = $('#lgEditor'), ed = bootstrap.Modal.getOrCreateInstance($ed[0]), estado = null;
    function desenhar() {
        var arr = Object.keys(estado.lista).map(function (k) { return estado.lista[k]; }).sort(function (a, b) { return (b.termos.length - a.termos.length) || String(a.codigo).localeCompare(String(b.codigo)); });
        var dis = C.pode ? '' : ' disabled';
        arr.sort(function (a, b) { return (a.grupo ? 1 : 0) - (b.grupo ? 1 : 0); });
        $ed.find('[data-lg-leis]').html(arr.map(function (l) {
            if (l.grupo) { var tt = C.t.ja_no_grupo.replace('{g}', l.grupo); return '<tr class="lg-bloq" title="' + esc(tt) + '"><td><input class="form-check-input" type="checkbox" disabled></td><td class="text-nowrap">' + esc(l.codigo) + '<div class="lg-bloq-aviso"><i class="bi bi-lock me-1"></i>' + esc(tt) + '</div></td><td>' + esc(l.termos.join(', ')) + '</td><td>' + esc(l.padrao) + '</td></tr>'; }
            return '<tr><td><input class="form-check-input" type="checkbox" data-lg-lei="' + l.leg + '"' + (estado.marcadas[l.leg] ? ' checked' : '') + dis + '></td><td class="text-nowrap">' + esc(l.codigo) + '</td><td>' + esc(l.termos.join(', ')) + '</td><td>' + esc(l.padrao) + '</td></tr>';
        }).join(''));
        $ed.find('[data-lg-qtd]').text(Object.keys(estado.marcadas).filter(function (k) { return estado.marcadas[k]; }).length);
    }
    function abrirEditor(g, leis, buscarJa) {
        estado = { id: g.id || 0, origem: g.origem || 'MANUAL', marcadas: {}, lista: {} };
        leis.forEach(function (l) { estado.marcadas[l.leg] = true; estado.lista[l.leg] = { leg: l.leg, codigo: l.codigo, termos: [], padrao: '' }; });
        $ed.find('[data-lg-ed-titulo]').html('<i class="bi bi-diagram-2 me-1"></i>' + esc(estado.id ? C.t.grupo : C.t.novo) + (estado.origem === 'IA' ? ' <span class="badge text-bg-light border">IA</span>' : ''));
        $ed.find('[data-lg-nome]').val(g.nome || '').prop('disabled', !C.pode); $ed.find('[data-lg-palavras]').val(g.palavras || '').prop('disabled', !C.pode); $ed.find('[data-lg-buscar]').prop('disabled', !C.pode);
        $ed.find('[data-lg-info]').text(''); aviso($ed.find('[data-lg-ed-aviso]'), '');
        desenhar(); ed.show(); if (buscarJa) buscar();
    }
    // 08/12/2026: popup "Processando..." enquanto a IA trabalha e a busca roda; no fim, mensagem com o resultado
    function processando(txt) {
        var $p = $('#lgProc');
        if (!$p.length) $p = $('<div id="lgProc" class="lg-proc" role="alertdialog" aria-modal="true"><div class="lg-proc-caixa"><div class="spinner-border text-success mb-2"></div><div class="fw-semibold">' + esc(C.t.processando) + '</div><div class="small text-muted" data-lg-proc-txt></div></div></div>').appendTo('body');
        $p.find('[data-lg-proc-txt]').text(txt || ''); $p.show();
    }
    function fimProcessando() { $('#lgProc').hide(); }
    function resultado(linhas, avisos) {
        var html = '<div>' + linhas.map(esc).join('<br>') + '</div>' + (avisos.length ? '<div class="alert alert-warning py-1 px-2 mt-2 mb-0" style="font-size:12px"><i class="bi bi-exclamation-triangle me-1"></i>' + avisos.map(esc).join('<br>') + '</div>' : '');
        var h = host();
        if (h) { try { h.GreenPortalPopups.mensagem({ titulo: C.t.resultado, html: html, icone: avisos.length ? 'bi-exclamation-triangle' : 'bi-check-circle' }); return; } catch (e) {} }
        $ed.find('[data-lg-ed-aviso]').html('<div class="alert alert-info py-1 px-2 mb-2">' + html + '</div>');
    }
    function buscar() {
        var pal = String($ed.find('[data-lg-palavras]').val() || '').split(/[;,\n]/).map(function (p) { return $.trim(p); }).filter(function (p) { return p.length >= 3; });
        if (!pal.length) { fimProcessando(); return; }
        processando(C.t.buscando);
        $ed.find('[data-lg-info]').html('<span class="spinner-border spinner-border-sm me-1"></span>' + esc(C.t.buscando)); $ed.find('[data-lg-salvar]').prop('disabled', true); aviso($ed.find('[data-lg-ed-aviso]'), '');
        $.ajax({ url: API, method: 'POST', dataType: 'json', data: { acao: 'buscar', palavras: JSON.stringify(pal), leg: C.leg, id: estado.id, csrf: C.csrf } }).done(function (b) {
            fimProcessando();
            if (!b || !b.ok) { $ed.find('[data-lg-info]').text((b && b.message) || C.t.erro); aviso($ed.find('[data-lg-ed-aviso]'), (b && b.message) || C.t.erro); return; }
            b.leis.forEach(function (l) { if (estado.lista[l.leg]) { estado.lista[l.leg].termos = l.termos; estado.lista[l.leg].padrao = l.padrao; estado.lista[l.leg].grupo = l.grupo || ''; } else { estado.lista[l.leg] = l; if (l.termos.length >= 2 && !l.grupo) estado.marcadas[l.leg] = true; } });
            (b.em_grupo || []).forEach(function (x) { if (estado.lista[x.leg]) estado.lista[x.leg].grupo = x.grupo; estado.marcadas[x.leg] = false; });
            var rep = (b.repetidas || []).map(function (x) { return C.t.palavra_repetida.replace('{p}', x.palavra).replace('{g}', x.grupo); });
            if (estado.retiradas && estado.retiradas.length) rep.unshift(C.t.ia_retirou.replace('{p}', estado.retiradas.join(', '))); estado.retiradas = null;
            $ed.find('[data-lg-ed-aviso]').html(rep.length ? '<div class="alert alert-warning py-1 px-2 mb-2"><i class="bi bi-exclamation-triangle me-1"></i>' + rep.map(esc).join('<br>') + '</div>' : '');
            $ed.find('[data-lg-info]').text(C.t.achadas.replace('{n}', b.total)); desenhar();
            resultado([C.t.achadas.replace('{n}', b.total), C.t.marcadas_n.replace('{n}', $ed.find('[data-lg-qtd]').text())], rep);
        }).fail(function (x) { fimProcessando(); $ed.find('[data-lg-info]').text(msgErro(x)); aviso($ed.find('[data-lg-ed-aviso]'), msgErro(x)); }).always(function () { $ed.find('[data-lg-salvar]').prop('disabled', false); });
    }
    $ed.on('change', '[data-lg-lei]', function () { estado.marcadas[$(this).data('lg-lei')] = this.checked; desenhar(); });
    $ed.on('click', '[data-lg-buscar]', buscar);
    $ed.on('click', '[data-lg-salvar]', function () {
        var leis = Object.keys(estado.marcadas).filter(function (k) { return estado.marcadas[k]; }).map(Number);
        if (leis.length < 2) { aviso($ed.find('[data-lg-ed-aviso]'), C.t.minimo2); return; }
        var $b = $(this).prop('disabled', true);
        $.ajax({ url: API, method: 'POST', dataType: 'json', data: { acao: 'salvar', id: estado.id, leg: C.leg, nome: $ed.find('[data-lg-nome]').val(), palavras: $ed.find('[data-lg-palavras]').val(), origem: estado.origem, leis: JSON.stringify(leis), csrf: C.csrf } })
            .done(function (x) { if (x && x.ok) { ed.hide(); recarregar(x.message); } else aviso($ed.find('[data-lg-ed-aviso]'), (x && x.message) || C.t.erro); })
            .fail(function (x) { aviso($ed.find('[data-lg-ed-aviso]'), msgErro(x)); }).always(function () { $b.prop('disabled', false); });
    });
    $(document).on('click', '[data-lg-novo]', function () {
        var $b = $(this).prop('disabled', true); processando(C.t.ia_lendo);
        $.ajax({ url: API, method: 'POST', dataType: 'json', data: { acao: 'sugerir', leg: C.leg, csrf: C.csrf } })
            .done(function (r) { if (!r || !r.ok) { fimProcessando(); aviso($('[data-lg-aviso]'), (r && r.message) || C.t.erro); return; } abrirEditor({ id: 0, nome: r.nome, palavras: (r.palavras || []).join('; '), origem: 'IA' }, [{ leg: Number(C.leg), codigo: C.codigo }], false); estado.retiradas = r.retiradas || []; buscar(); })
            .fail(function (x) { fimProcessando(); aviso($('[data-lg-aviso]'), msgErro(x)); }).always(function () { $b.prop('disabled', false); });
    });

    // Seta da linha (07/12/2026): mostra as leis do grupo logo abaixo — Lei (com o ícone do texto), Requisitos (assuntos), Palavras-chave da lei e Padrão
    var leisCache = {}, $tab = $('#lgGruposGrid'), ncol = $tab.find('thead th').length;
    function fecharDetalhes() { $tab.find('tr.lg-detalhe').remove(); $tab.find('[data-lg-seta]').attr('aria-expanded', 'false'); }
    // colunas visíveis das leis (escolha do usuário; fica gravada neste navegador)
    var CHAVE_COL = 'lg-leis-colunas', PADRAO_COL = ['CODIGO', 'ASSUNTOS', 'TIPO', 'NR', 'ANO', 'PADRAO', 'SITUACAO_DA_LEI', 'PALAVRAS'];
    function visiveis() { try { var v = JSON.parse(localStorage.getItem(CHAVE_COL) || 'null'); if (Array.isArray(v) && v.length) return v; } catch (e) {} return PADRAO_COL.slice(); }
    function gravarVisiveis(v) { try { localStorage.setItem(CHAVE_COL, JSON.stringify(v)); } catch (e) {} }
    function valorCampo(c, v) {
        v = v == null ? '' : String(v);
        if (c === 'DATA_ATUALIZACAO' && /^\d{4}-\d{2}-\d{2}/.test(v)) { var p = v.substr(0, 10).split('-'); v = C.idioma === 'en' ? p[1] + '/' + p[2] + '/' + p[0] : p[2] + '/' + p[1] + '/' + p[0]; }
        return C.valores[v] || v;
    }
    function tabelaLeis(leis) {
        if (!leis.length) return '<div class="text-muted small p-2">' + esc(C.t.det_vazio) + '</div>';
        var vis = visiveis(), cols = C.colunas.filter(function (c) { return vis.indexOf(c[0]) >= 0; }), largura = cols.reduce(function (s, c) { return s + c[2]; }, 0);
        var h = '<div class="lg-det-barra"><button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-lg-colunas title="' + esc(C.t.colunas) + '" aria-label="' + esc(C.t.colunas) + '"><i class="bi bi-layout-three-columns"></i></button><span class="small text-muted">' + esc(C.t.det_total.replace('{n}', leis.length)) + '</span></div>'
            + '<div class="lg-det-wrap"><table class="lg-det" style="width:' + largura + 'px"><colgroup>' + cols.map(function (c) { return '<col style="width:' + c[2] + 'px">'; }).join('') + '</colgroup><thead><tr>' + cols.map(function (c) { return '<th title="' + esc(c[1]) + '">' + esc(c[1]) + '</th>'; }).join('') + '</tr></thead><tbody>';
        leis.forEach(function (l) {
            var campos = l.campos || {};
            h += '<tr>' + cols.map(function (c) {
                var v = c[0] === 'CODIGO' ? (campos.CODIGO || l.codigo) : c[0] === 'PALAVRAS' ? (l.palavras || []).join('; ') : valorCampo(c[0], campos[c[0]]);
                if (c[0] === 'CODIGO') return '<td class="lg-cod"><div class="grid-local-campo" title="' + esc(v) + '"><span>' + esc(v) + '</span>' + (v ? '<button type="button" class="lg-texto-lei" data-lg-texto="' + esc(v) + '" title="' + esc(C.t.det_texto) + '" aria-label="' + esc(C.t.det_texto + ' ' + v) + '"><i class="bi bi-file-earmark-text"></i></button>' : '') + '</div></td>';
                return '<td><div class="grid-local-campo" title="' + esc(v) + '">' + esc(v) + '</div></td>';
            }).join('') + '</tr>';
        });
        return h + '</tbody></table></div>';
    }
    function redesenharAbertas() { $tab.find('tr.lg-detalhe').each(function () { var id = Number($(this).attr('data-grupo')); if (leisCache[id]) $(this).find('td').first().html(tabelaLeis(leisCache[id])); }); }
    // escolha das colunas: mensagem do portal com as caixas (sem diálogo do navegador)
    $tab.on('click', '[data-lg-colunas]', function (ev) {
        ev.stopPropagation();
        var vis = visiveis(), $m = $('#lgColunas');
        if (!$m.length) $m = $('<div class="modal fade lg-modal" id="lgColunas" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header py-2"><h5 class="modal-title fs-6"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"></div><div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary me-auto" data-lg-col-todas></button><button type="button" class="btn btn-sm btn-outline-secondary" data-lg-col-padrao></button><button type="button" class="btn btn-sm btn-success" data-lg-col-aplicar></button></div></div></div></div>').appendTo('body');
        $m.find('.modal-title').html('<i class="bi bi-layout-three-columns me-1"></i>' + esc(C.t.colunas));
        $m.find('[data-lg-col-todas]').text(C.t.todas); $m.find('[data-lg-col-padrao]').text(C.t.padrao_colunas); $m.find('[data-lg-col-aplicar]').text(C.t.aplicar);
        $m.find('.modal-body').html('<p class="small text-muted">' + esc(C.t.colunas_dica) + '</p>' + C.colunas.map(function (c) { return '<label class="form-check"><input class="form-check-input" type="checkbox" value="' + esc(c[0]) + '"' + (vis.indexOf(c[0]) >= 0 ? ' checked' : '') + (c[0] === 'CODIGO' ? ' disabled' : '') + '> ' + esc(c[1]) + '</label>'; }).join(''));
        var modal = bootstrap.Modal.getOrCreateInstance($m[0]);
        $m.off('click.lg').on('click.lg', '[data-lg-col-todas]', function () { $m.find('input[type=checkbox]').prop('checked', true); })
            .on('click.lg', '[data-lg-col-padrao]', function () { $m.find('input[type=checkbox]').each(function () { this.checked = PADRAO_COL.indexOf(this.value) >= 0; }); })
            .on('click.lg', '[data-lg-col-aplicar]', function () { var v = $m.find('input[type=checkbox]:checked').map(function () { return this.value; }).get(); if (v.indexOf('CODIGO') < 0) v.unshift('CODIGO'); gravarVisiveis(v); modal.hide(); redesenharAbertas(); });
        modal.show();
    });
    $tab.on('click', '[data-lg-seta]', function (ev) {
        ev.stopPropagation();
        var $b = $(this), id = Number($b.attr('data-lg-seta')), $tr = $b.closest('tr'), $prox = $tr.next('tr.lg-detalhe');
        if ($prox.length) { $prox.remove(); $b.attr('aria-expanded', 'false'); return; }
        $b.attr('aria-expanded', 'true');
        var $det = $('<tr class="lg-detalhe" data-grupo="' + id + '"><td colspan="' + ncol + '"><div class="small text-muted"><span class="spinner-border spinner-border-sm me-1"></span>' + esc(C.t.det_carregando) + '</div></td></tr>').insertAfter($tr);
        function mostrar(leis) { $det.find('td').html(tabelaLeis(leis)); }
        if (leisCache[id]) { mostrar(leisCache[id]); return; }
        $.ajax({ url: API, data: { acao: 'leis', id: id }, dataType: 'json' })
            .done(function (r) { if (r && r.ok) { leisCache[id] = r.leis; mostrar(r.leis); } else $det.find('td').html('<div class="text-danger small">' + esc((r && r.message) || C.t.erro) + '</div>'); })
            .fail(function (x) { $det.find('td').html('<div class="text-danger small">' + esc(msgErro(x)) + '</div>'); });
    });
    // a tabela das leis não seleciona a linha do grupo; o ícone abre o texto da lei (PDF da norma ou visualizador) num popup do portal
    $tab.on('click dblclick', 'tr.lg-detalhe', function (ev) { ev.stopPropagation(); });
    $tab.on('click', '[data-lg-texto]', function (ev) {
        ev.stopPropagation();
        var cod = this.getAttribute('data-lg-texto'), url = new URL('legislacao_pdf.php?codigo=' + encodeURIComponent(cod), window.location.href).toString(), hst = host();
        if (!hst || !hst.jQuery) { window.open(url, '_blank'); return; }
        var frame = hst.jQuery('<iframe>', { title: cod, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url), op = { titulo: C.t.det_texto + ' — ' + cod, conteudo: frame };
        if (typeof hst.GreenPortalPopups.transacaoIndependente === 'function') hst.GreenPortalPopups.transacaoIndependente(op); else hst.GreenPortalPopups.transacao(op);
    });
    // ordenar, filtrar, buscar ou mudar de página refaz a ordem das linhas: as leis abertas fecham
    $(document).on('click', '#lgGruposGrid thead th, .grid-pagination button', fecharDetalhes);
    $(document).on('input change', '.lg-grid [data-column-filter], .lg-grid .crud-search input', fecharDetalhes);

    // link "Como a IA agrupa as leis" ao lado da paginação (07/12/2026)
    function linkComoIa() {
        if (document.querySelector('[data-lg-como-ia]')) return;
        var pag = document.querySelector('.lg-grid .grid-pagination') || document.querySelector('.grid-pagination'); if (!pag) return;
        var a = $('<a href="#" class="lg-como-ia" data-lg-como-ia></a>').html('<i class="bi bi-stars me-1"></i>' + esc(C.t.como_ia));
        $(pag).after(a);
    }
    $(document).on('click', '[data-lg-como-ia]', function (ev) { ev.preventDefault(); bootstrap.Modal.getOrCreateInstance(document.getElementById('lgComoIa')).show(); });
    linkComoIa(); $(window).on('load', function () { setTimeout(linkComoIa, 300); }); setTimeout(linkComoIa, 800);

    // Ações da linha selecionada (botões da barra e duplo clique)
    $(document).on('click', '[data-linha-acao]', function () {
        var a = this.getAttribute('data-linha-acao'), id = Number(this.getAttribute('data-id'));
        if (a === 'editar') {
            $.ajax({ url: API, data: { acao: 'grupo', id: id }, dataType: 'json' }).done(function (r) { if (r && r.ok) abrirEditor(r.grupo, r.leis, false); else aviso($('[data-lg-aviso]'), (r && r.message) || C.t.erro); }).fail(function (x) { aviso($('[data-lg-aviso]'), msgErro(x)); });
            return;
        }
        if (a === 'excluir') {
            var nome = this.getAttribute('data-nome') || '', fazer = function () {
                $.ajax({ url: API, method: 'POST', dataType: 'json', data: { acao: 'excluir', id: id, csrf: C.csrf } }).done(function (x) { if (x && x.ok) recarregar(C.t.excluido); else aviso($('[data-lg-aviso]'), (x && x.message) || C.t.erro); }).fail(function (x) { aviso($('[data-lg-aviso]'), msgErro(x)); });
            }, h = host();
            if (h) h.GreenPortalPopups.mensagem({ titulo: C.t.excluir_t, mensagem: C.t.excluir_m.replace('{nome}', nome), icone: 'bi-exclamation-triangle text-warning', confirmar: fazer }); else fazer();
        }
    });
}());
</script>
</body></html>
