<?php
declare(strict_types=1);

/*
 * Manutenção Legal › Perguntas de aplicabilidade (migração 468, 09/12/2026; reunião com o Ricardo de 07/12).
 * Catálogo central (glegislacao_dbp.aplicab_pergunta / aplicab_pergunta_lei): uma pergunta-chave por norma, montada a partir do
 * questionário 20; a IA escreve a pergunta, a ajuda e as dicas das variantes; os usuários com perfil ADMINISTRADOR ajustam e
 * aprovam (decisão do usuário de 09/12). Só as aprovadas entram no Questionário de aplicabilidade das unidades.
 * Só o ADMINISTRADOR abre (menu LEGISLACAO_PERGUNTAS_APLICAB em PermissaoTransacao::MENUS_SO_ADMIN).
 * Leitura e gravação por AplicabilidadePerguntas (sp_crud_*); IA com o limite e o taxímetro da empresa da sessão.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/AplicabilidadePerguntas.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
use PaginaSimples as P;
use AplicabilidadePerguntas as AP;

$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || isset($_GET['acao']);
P::abrir('LEGISLACAO_PERGUNTAS_APLICAB', $ajax);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), $ajax);
if (!AP::instalada()) P::sair(503, P::L('As perguntas de aplicabilidade ainda não foram instaladas (migração 468).', 'Applicability questions are not installed yet (migration 468).', 'Las preguntas de aplicabilidad aún no fueron instaladas (migración 468).'), $ajax);
$csrf = P::csrf('aplicab_perg_csrf');
$nome = (string)($_SESSION['usuario']['nome'] ?? $_SESSION['usuario']['login'] ?? ('#' . P::$uid));
$json = static function (array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$auditar = static function (string $acao, int $id, array $det = []): void { try { AuditService::record(P::$pdo, 'manutencaolegal_perguntas_aplicabilidade', $acao, 'SUCESSO', 'aplicab_pergunta', (string)$id, $det); } catch (Throwable) {} };
$detalhe = static fn(int $id): array => ['ok' => true, 'p' => AP::pergunta($id), 'leis' => AP::leis($id)];

if ($ajax) {
    $acao = (string)($_POST['acao'] ?? $_GET['acao'] ?? '');
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    try {
        if ($acao === 'padrao') {
            // 09/12/2026: olho ao lado do código da lei (grid e janela da pergunta) — texto do Padrão do catálogo
            $l = AP::leiPorCodigo((string)($_GET['codigo'] ?? ''));
            if (!$l) $json(['ok' => false, 'message' => P::L('Lei não encontrada pelo código.', 'Law not found by code.', 'Ley no encontrada por el código.')], 404);
            $json(['ok' => true, 'codigo' => (string)$l['CODIGO'], 'padrao' => trim((string)($l['PADRAO'] ?? ''))]);
        }
        if ($acao === 'detalhe') { if (!AP::pergunta($id)) $json(['ok' => false, 'message' => 'Pergunta não encontrada.'], 404); $json($detalhe($id)); }
        P::conferirCsrf('aplicab_perg_csrf', true);
        $agora = date('Y-m-d H:i:s');
        if ($acao === 'nova') {
            $grupo = trim((string)($_POST['grupo'] ?? ''));
            if (mb_strlen($grupo) < 2) $json(['ok' => false, 'message' => P::L('Informe a norma do grupo (ex.: NR 22).', 'Enter the group standard (e.g. NR 22).', 'Informe la norma del grupo (ej.: NR 22).')], 422);
            foreach (AP::lista() as $p) if (mb_strtolower((string)$p['GRUPO']) === mb_strtolower($grupo)) $json(['ok' => false, 'message' => P::L('Já existe uma pergunta para esta norma.', 'There is already a question for this standard.', 'Ya existe una pregunta para esta norma.')], 422);
            $novo = AP::incluir($grupo, ['SITUACAO' => 'SEM_TEXTO', 'ORIGEM' => 'MANUAL', 'ORDEM' => 9000, 'ALTERADO_EM' => $agora, 'ALTERADO_POR' => $nome]);
            $auditar('NOVA', $novo, ['grupo' => $grupo]);
            $json(['ok' => true, 'id' => $novo]);
        }
        $p = AP::pergunta($id);
        if (!$p) $json(['ok' => false, 'message' => 'Pergunta não encontrada.'], 404);
        $aprovada = (string)$p['SITUACAO'] === 'APROVADA';
        if ($acao === 'salvar') {
            $d = [];
            foreach (['TEXTO_PT', 'TEXTO_EN', 'TEXTO_ES', 'AJUDA_PT', 'AJUDA_EN', 'AJUDA_ES'] as $c) $d[$c] = trim((string)($_POST[$c] ?? '')) ?: null;
            foreach ((array)json_decode((string)($_POST['dicas'] ?? '{}'), true) as $idLei => $dica) AP::atualizarLei((int)$idLei, ['DICA' => trim((string)$dica) !== '' ? mb_substr(trim((string)$dica), 0, 500) : null]);
            $aprovar = !empty($_POST['aprovar']);
            if ($aprovar) {
                if (!$d['TEXTO_PT']) $json(['ok' => false, 'message' => P::L('Escreva a pergunta em português antes de aprovar.', 'Write the question in Portuguese before approving.', 'Escriba la pregunta en portugués antes de aprobar.')], 422);
                if (!AP::leis($id)) $json(['ok' => false, 'message' => P::L('Ligue pelo menos uma lei antes de aprovar.', 'Link at least one law before approving.', 'Vincule al menos una ley antes de aprobar.')], 422);
                $d += ['SITUACAO' => 'APROVADA', 'APROVADO_EM' => $agora, 'APROVADO_POR' => mb_substr($nome, 0, 150), 'MOTIVO_RECUSA' => null];
            } else $d['SITUACAO'] = $d['TEXTO_PT'] ? 'RASCUNHO' : 'SEM_TEXTO';
            $mudouTexto = false;
            foreach (['TEXTO_PT', 'TEXTO_EN', 'TEXTO_ES', 'AJUDA_PT', 'AJUDA_EN', 'AJUDA_ES'] as $c) if ((string)($p[$c] ?? '') !== (string)($d[$c] ?? '')) $mudouTexto = true;
            if ($mudouTexto && (string)($p['TEXTO_ORIGEM'] ?? '') === 'IA') $d['TEXTO_ORIGEM'] = 'IA+USUARIO';
            elseif ($mudouTexto && !$p['TEXTO_ORIGEM']) $d['TEXTO_ORIGEM'] = 'USUARIO';
            AP::atualizar($id, $d + ['ALTERADO_EM' => $agora, 'ALTERADO_POR' => mb_substr($nome, 0, 150)]);
            $auditar($aprovar ? 'APROVAR' : 'SALVAR', $id, ['grupo' => $p['GRUPO'], 'situacao_antes' => $p['SITUACAO'], 'situacao' => $d['SITUACAO']]);
            $json($detalhe($id) + ['message' => $aprovar ? P::L('Pergunta aprovada.', 'Question approved.', 'Pregunta aprobada.') : ($aprovada ? P::L('Gravada. A pergunta voltou para rascunho até alguém aprovar de novo.', 'Saved. The question is back to draft until someone approves it again.', 'Guardada. La pregunta volvió a borrador hasta que alguien la apruebe de nuevo.') : P::L('Gravada como rascunho.', 'Saved as draft.', 'Guardada como borrador.'))]);
        }
        if ($acao === 'recusar') {
            $motivo = trim((string)($_POST['motivo'] ?? ''));
            if (mb_strlen($motivo) < 3) $json(['ok' => false, 'message' => P::L('Informe o motivo da recusa.', 'Enter the reason for rejecting.', 'Informe el motivo del rechazo.')], 422);
            AP::atualizar($id, ['SITUACAO' => 'RECUSADA', 'MOTIVO_RECUSA' => mb_substr($motivo, 0, 500), 'ALTERADO_EM' => $agora, 'ALTERADO_POR' => mb_substr($nome, 0, 150)]);
            $auditar('RECUSAR', $id, ['grupo' => $p['GRUPO'], 'motivo' => $motivo]);
            $json($detalhe($id) + ['message' => P::L('Pergunta recusada: não entra no questionário.', 'Question rejected: it will not be in the questionnaire.', 'Pregunta rechazada: no entra en el cuestionario.')]);
        }
        if ($acao === 'rascunho') {
            AP::atualizar($id, ['SITUACAO' => $p['TEXTO_PT'] ? 'RASCUNHO' : 'SEM_TEXTO', 'ALTERADO_EM' => $agora, 'ALTERADO_POR' => mb_substr($nome, 0, 150)]);
            $auditar('RASCUNHO', $id, ['grupo' => $p['GRUPO'], 'situacao_antes' => $p['SITUACAO']]);
            $json($detalhe($id) + ['message' => P::L('A pergunta voltou para rascunho.', 'The question is back to draft.', 'La pregunta volvió a borrador.')]);
        }
        if ($acao === 'gerar_ia') {
            AP::gerarIa($id, P::$pdo, $nome, P::$uid, P::$idioma);
            $auditar('GERAR_IA', $id, ['grupo' => $p['GRUPO']]);
            $json($detalhe($id) + ['message' => P::L('A IA escreveu a pergunta. Confira e aprove.', 'AI wrote the question. Review and approve.', 'La IA escribió la pregunta. Revise y apruebe.')]);
        }
        if ($acao === 'lei_incluir') {
            $l = AP::leiPorCodigo((string)($_POST['codigo'] ?? ''));
            if (!$l) $json(['ok' => false, 'message' => P::L('Lei não encontrada pelo código.', 'Law not found by code.', 'Ley no encontrada por el código.')], 404);
            foreach (AP::leis($id) as $x) if ((int)$x['CODLEGISLACAO'] === (int)$l['CODLEGISLACAO']) $json(['ok' => false, 'message' => P::L('Esta lei já está na pergunta.', 'This law is already in the question.', 'Esta ley ya está en la pregunta.')], 422);
            AP::incluirLei($id, (int)$l['CODLEGISLACAO'], 'MANUAL');
            if ($aprovada) AP::atualizar($id, ['SITUACAO' => 'RASCUNHO', 'ALTERADO_EM' => $agora, 'ALTERADO_POR' => mb_substr($nome, 0, 150)]);
            $auditar('LEI_INCLUIR', $id, ['codlegislacao' => (int)$l['CODLEGISLACAO'], 'codigo' => $l['CODIGO']]);
            $json($detalhe($id) + ['message' => P::L('Lei incluída.', 'Law added.', 'Ley incluida.') . ($aprovada ? ' ' . P::L('A pergunta voltou para rascunho.', 'The question is back to draft.', 'La pregunta volvió a borrador.') : '')]);
        }
        if ($acao === 'lei_tirar') {
            $idLei = (int)($_POST['idlei'] ?? 0);
            $ok = false;
            foreach (AP::leis($id) as $x) if ((int)$x['CODAPLICABPERGUNTALEI'] === $idLei) { $ok = true; $cod = (string)$x['CODIGO']; }
            if (!$ok) $json(['ok' => false, 'message' => 'Lei não está nesta pergunta.'], 404);
            AP::tirarLei($idLei);
            if ($aprovada) AP::atualizar($id, ['SITUACAO' => 'RASCUNHO', 'ALTERADO_EM' => $agora, 'ALTERADO_POR' => mb_substr($nome, 0, 150)]);
            $auditar('LEI_TIRAR', $id, ['codigo' => $cod ?? '']);
            $json($detalhe($id) + ['message' => P::L('Lei tirada da pergunta (continua no catálogo).', 'Law removed from the question (still in the catalog).', 'Ley quitada de la pregunta (sigue en el catálogo).') . ($aprovada ? ' ' . P::L('A pergunta voltou para rascunho.', 'The question is back to draft.', 'La pregunta volvió a borrador.') : '')]);
        }
        $json(['ok' => false, 'message' => 'Ação inválida.'], 400);
    } catch (Throwable $e) { $json(['ok' => false, 'message' => $e->getMessage()], 500); }
}

// ---------------------------------------------------------------- tela
$lista = AP::lista();
$cont = ['SEM_TEXTO' => 0, 'RASCUNHO' => 0, 'APROVADA' => 0, 'RECUSADA' => 0];
foreach ($lista as $p) $cont[(string)$p['SITUACAO']] = ($cont[(string)$p['SITUACAO']] ?? 0) + 1;
$sit = ['SEM_TEXTO' => [P::L('Sem texto', 'No text', 'Sin texto'), 'secondary'], 'RASCUNHO' => [P::L('Rascunho', 'Draft', 'Borrador'), 'warning'],
    'APROVADA' => [P::L('Aprovada', 'Approved', 'Aprobada'), 'success'], 'RECUSADA' => [P::L('Recusada', 'Rejected', 'Rechazada'), 'danger']];
$lg = strtoupper(P::$idioma);
$custo = 0.0;
try { $s = P::$pdo->query("SELECT COALESCE(AVG(CUSTO_BRL), 0) FROM vw_ia_consumo WHERE TIPO = 'LEG_PALAVRAS_CHAVE' AND SUCESSO = 1"); $custo = (float)$s->fetchColumn(); $s->closeCursor(); } catch (Throwable) {}
$titulo = P::L('Perguntas de aplicabilidade', 'Applicability questions', 'Preguntas de aplicabilidad');
P::cabecalho($titulo, 'bi-patch-question', 'manutencaolegal_perguntas_aplicabilidade', '.ap-leis{font-size:11px;color:#6c757d}.ap-modal textarea{font-size:13px}.ap-tab-leis td{vertical-align:middle}.ap-prog{min-width:220px}'
    . '.ap-lei{display:inline-flex;align-items:center;white-space:nowrap;margin:0 8px 2px 0}.ap-lei .btn{line-height:1;color:var(--gp-primary,#062143)}.ap-lei .btn:hover{color:var(--gp-primary-dark,#0a152e)}'
    . '#apPadrao .ap-padrao-texto{white-space:pre-wrap;font-size:13px;line-height:1.5}');
$rotPadrao = P::L('Ler Padrão', 'Read Standard', 'Leer Patrón');
$rotPdf = P::L('Íntegra da norma', 'Full text of the standard', 'Texto íntegro de la norma');
// código da lei com os dois ícones à esquerda: olho = Padrão; PDF = texto da lei (mesmo padrão de Requisitos legais)
$lei = static fn(string $cod): string => '<span class="ap-lei"><button type="button" class="btn btn-link btn-sm p-0 me-1" data-ap-padrao="' . P::e($cod) . '" title="' . P::e($rotPadrao) . '" aria-label="' . P::e($rotPadrao) . '"><i class="bi bi-eye"></i></button>'
    . '<button type="button" class="btn btn-link btn-sm p-0 me-1" data-ap-pdf="' . P::e($cod) . '" title="' . P::e($rotPdf) . '" aria-label="' . P::e($rotPdf) . '"><i class="bi bi-file-earmark-pdf"></i></button>' . P::e($cod) . '</span>';
$rows = [];
// 09/12/2026: a coluna diz quem escreveu o texto da pergunta (TEXTO_ORIGEM)
$origemRot = ['IA' => P::L('IA', 'AI', 'IA'), 'USUARIO' => P::L('Usuário', 'User', 'Usuario'), 'IA+USUARIO' => P::L('IA, ajustada pelo usuário', 'AI, adjusted by a user', 'IA, ajustada por el usuario')];
$assuntos = AP::assuntos();
foreach (array_values($lista) as $i => $p) {
    $as = $assuntos[(int)$p['CODAPLICABPERGUNTA']] ?? ['qtd' => 0, 'texto' => ''];
    $asLista = array_values(array_filter(array_map('trim', explode(';', $as['texto']))));
    $s = $sit[(string)$p['SITUACAO']] ?? [(string)$p['SITUACAO'], 'secondary'];
    $texto = (string)($p['TEXTO_' . $lg] ?: $p['TEXTO_PT']);
    $codigos = array_values(array_filter(array_map('trim', explode(',', (string)$p['LEIS']))));
    $quando = (string)($p['APROVADO_EM'] ?: $p['ALTERADO_EM']);
    $rows[] = ['cells' => [
        'NORMA' => ['text' => (string)$p['GRUPO'], 'sort' => sprintf('%05d', $i), 'html' => '<span class="fw-semibold">' . P::e($p['GRUPO']) . '</span>'
            . greenPortalGridLocalLinha('<button type="button" data-linha-acao="abrir" data-ap-abrir="' . (int)$p['CODAPLICABPERGUNTA'] . '"></button>')],
        'PERGUNTA' => ['text' => $texto, 'title' => $texto, 'html' => $texto !== '' ? P::e($texto) : '<span class="text-muted fst-italic">' . P::e(P::L('(sem texto)', '(no text)', '(sin texto)')) . '</span>'],
        'LEIS' => ['text' => implode(', ', $codigos), 'html' => implode('', array_map($lei, $codigos))],
        'ASSUNTO' => ['text' => $as['texto'], 'title' => $as['texto'], 'html' => $asLista ? P::e(implode('; ', array_slice($asLista, 0, 3))) . (count($asLista) > 3 ? ' <span class="text-muted">+' . (count($asLista) - 3) . '</span>' : '') : '<span class="text-muted">—</span>'],
        'QTD' => ['text' => (string)(int)$p['QTD_LEIS'], 'sort' => sprintf('%05d', (int)$p['QTD_LEIS'])],
        'SITUACAO' => ['text' => $s[0], 'html' => '<span class="badge text-bg-' . P::e($s[1]) . '">' . P::e($s[0]) . '</span>'],
        'ORIGEM' => ['text' => $origemRot[(string)$p['TEXTO_ORIGEM']] ?? (string)$p['TEXTO_ORIGEM'], 'title' => P::L('Quem escreveu o texto da pergunta; a pessoa e a data estão em Última alteração.', 'Who wrote the question text; the person and date are in Last change.', 'Quién escribió el texto de la pregunta; la persona y la fecha están en Último cambio.')],
        'ALTERADO' => ['text' => P::celData($quando)['text'] . ' ' . (string)($p['SITUACAO'] === 'APROVADA' ? $p['APROVADO_POR'] : $p['ALTERADO_POR']), 'sort' => P::celData($quando)['sort'],
            'html' => P::e(P::celData($quando)['text']) . '<div class="ap-leis">' . P::e((string)($p['SITUACAO'] === 'APROVADA' ? $p['APROVADO_POR'] : $p['ALTERADO_POR'])) . '</div>'],
    ], 'attrs' => 'data-sit="' . P::e($p['SITUACAO']) . '" data-ap-id="' . (int)$p['CODAPLICABPERGUNTA'] . '" data-ap-grupo="' . P::e($p['GRUPO']) . '"'];
}
$rotAbrir = P::L('Abrir a pergunta selecionada', 'Open the selected question', 'Abrir la pregunta seleccionada');
$rotIa = P::L('Gerar com IA as perguntas sem texto', 'Generate with AI the questions without text', 'Generar con IA las preguntas sin texto');
$rotNova = P::L('Nova pergunta', 'New question', 'Nueva pregunta');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Uma pergunta-chave por norma, montada a partir do questionário 20 (checklist de cumprimento). O "Sim" da unidade sugere as leis da pergunta. A IA escreve o texto; um administrador confere e aprova. Só as aprovadas entram no Questionário de aplicabilidade e no Levantamento por planilha. Ao lado de cada lei: o olho abre o Padrão e o PDF abre o texto da lei.', 'One key question per standard, built from questionnaire 20 (compliance checklist). A unit "Yes" suggests the laws of the question. AI writes the text; an administrator reviews and approves. Only approved questions go into the Applicability questionnaire and the Spreadsheet survey. Next to each law: the eye opens the Standard and the PDF opens the law text.', 'Una pregunta clave por norma, a partir del cuestionario 20 (checklist de cumplimiento). El "Sí" de la unidad sugiere las leyes de la pregunta. La IA escribe el texto; un administrador revisa y aprueba. Solo las aprobadas entran en el Cuestionario de aplicabilidad y en el Levantamiento por planilla. Junto a cada ley: el ojo abre el Patrón y el PDF abre el texto de la ley.')) ?></p>
<div id="ap" data-csrf="<?= P::e($csrf) ?>">
<div class="d-flex align-items-center gap-2"><span class="small text-muted ap-prog" data-ap-prog></span></div>
<div class="alert d-none py-1 px-2 small" data-ap-msg></div>
<?php P::grid([
    'transaction' => 'LEGISLACAO_PERGUNTAS_APLICAB', 'fragment_class' => 'ap-grid', 'id' => 'apGrid', 'rows' => $rows,
    'columns' => [
        'NORMA' => ['label' => P::L('Norma (tipo e número)', 'Standard (type and number)', 'Norma (tipo y número)'), 'width' => '190px'],
        'PERGUNTA' => ['label' => P::L('Pergunta', 'Question', 'Pregunta')],
        'LEIS' => ['label' => P::L('Leis (Padrão · texto)', 'Laws (Standard · text)', 'Leyes (Patrón · texto)'), 'width' => '260px'],
        'ASSUNTO' => ['label' => P::L('Assunto', 'Subject', 'Asunto'), 'width' => '240px'],
        'QTD' => ['label' => P::L('Nº leis', 'No. laws', 'Nº leyes'), 'filter' => 'none', 'width' => '80px'],
        'SITUACAO' => ['label' => P::L('Situação', 'Status', 'Estado'), 'filter' => 'select', 'width' => '120px'],
        'ORIGEM' => ['label' => P::L('Pergunta criada por', 'Question created by', 'Pregunta creada por'), 'filter' => 'select', 'width' => '170px'],
        'ALTERADO' => ['label' => P::L('Última alteração', 'Last change', 'Último cambio'), 'width' => '170px'],
    ],
    'default_sort' => ['NORMA', 'asc'], 'buttons' => ['columns' => true], 'double_click_action' => 'abrir',
    'extras' => '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="abrir" disabled title="' . P::e($rotAbrir) . '" aria-label="' . P::e($rotAbrir) . '"><i class="bi bi-box-arrow-up-right"></i></button>'
        . '<button type="button" class="btn btn-sm btn-outline-secondary grid-crud-button" data-ap-nova title="' . P::e($rotNova) . '" aria-label="' . P::e($rotNova) . '"><i class="bi bi-plus-lg"></i></button>'
        . '<button type="button" class="btn btn-sm btn-outline-primary" data-ap-ia-todas' . ($cont['SEM_TEXTO'] ? '' : ' disabled') . ' title="' . P::e($rotIa) . '"><i class="bi bi-stars me-1"></i>' . P::e(P::L('Gerar com IA as sem texto', 'Generate missing with AI', 'Generar con IA las sin texto')) . ' (' . (int)$cont['SEM_TEXTO'] . ')</button>',
    'empty' => P::L('Nenhuma pergunta. Rode a migração 468.', 'No questions. Run migration 468.', 'Ninguna pregunta. Ejecute la migración 468.'),
]); ?>
</div>

<div class="modal fade ap-modal" id="apModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header py-2"><h5 class="modal-title"><i class="bi bi-patch-question me-1"></i><span data-ap-m-titulo></span> <span class="badge" data-ap-m-sit></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
<div class="alert d-none py-1 px-2 small" data-ap-m-msg></div>
<div class="small text-muted mb-2" data-ap-m-info></div>
<div class="row g-2">
<?php foreach (['PT' => 'Português', 'EN' => 'English', 'ES' => 'Español'] as $k => $r): ?>
<div class="col-md-4"><label class="form-label small fw-semibold mb-0"><?= P::e(P::L('Pergunta', 'Question', 'Pregunta')) ?> · <?= P::e($r) ?></label><textarea class="form-control" rows="3" data-ap-campo="TEXTO_<?= $k ?>"></textarea>
<label class="form-label small mb-0 mt-1"><?= P::e(P::L('Ajuda (o que conta como "Sim")', 'Help (what counts as "Yes")', 'Ayuda (qué cuenta como "Sí")')) ?></label><textarea class="form-control" rows="3" data-ap-campo="AJUDA_<?= $k ?>"></textarea></div>
<?php endforeach; ?>
</div>
<div class="d-flex align-items-center gap-2 mt-3 mb-1"><strong class="small"><?= P::e(P::L('Leis que o "Sim" sugere (variantes da norma)', 'Laws suggested by "Yes" (standard variants)', 'Leyes que sugiere el "Sí" (variantes de la norma)')) ?></strong>
<input class="form-control form-control-sm ms-auto" style="max-width:160px" placeholder="<?= P::e(P::L('Código da lei', 'Law code', 'Código de la ley')) ?>" data-ap-lei-cod><button type="button" class="btn btn-sm btn-outline-secondary" data-ap-lei-incluir><i class="bi bi-plus-lg"></i> <?= P::e(P::L('Incluir', 'Add', 'Incluir')) ?></button></div>
<div class="border rounded"><table class="table table-sm mb-0 ap-tab-leis"><thead class="table-light"><tr><th style="width:100px"><?= P::e(P::L('Código', 'Code', 'Código')) ?></th><th style="width:170px"><?= P::e(P::L('Tipo / nº', 'Type / no.', 'Tipo / nº')) ?></th><th><?= P::e(P::L('Quando escolher esta variante', 'When to choose this variant', 'Cuándo elegir esta variante')) ?></th><th style="width:60px" class="text-end"><?= P::e(P::L('Itens', 'Items', 'Ítems')) ?></th><th style="width:40px"></th></tr></thead><tbody data-ap-leis></tbody></table></div>
</div>
<div class="modal-footer py-2">
<button type="button" class="btn btn-sm btn-outline-primary me-auto" data-ap-gerar><i class="bi bi-stars me-1"></i><?= P::e(P::L('Gerar com IA', 'Generate with AI', 'Generar con IA')) ?><?= $custo > 0 ? ' <span class="small opacity-75">(~R$ ' . number_format($custo, 2, ',', '.') . ')</span>' : '' ?></button>
<button type="button" class="btn btn-sm btn-outline-secondary" data-ap-rascunho><i class="bi bi-arrow-counterclockwise me-1"></i><?= P::e(P::L('Voltar para rascunho', 'Back to draft', 'Volver a borrador')) ?></button>
<button type="button" class="btn btn-sm btn-outline-danger" data-ap-recusar><i class="bi bi-x-lg me-1"></i><?= P::e(P::L('Recusar', 'Reject', 'Rechazar')) ?></button>
<button type="button" class="btn btn-sm btn-outline-success" data-ap-salvar="0"><i class="bi bi-save me-1"></i><?= P::e(P::L('Salvar', 'Save', 'Guardar')) ?></button>
<button type="button" class="btn btn-sm btn-success" data-ap-salvar="1"><i class="bi bi-check2-circle me-1"></i><?= P::e(P::L('Salvar e aprovar', 'Save and approve', 'Guardar y aprobar')) ?></button>
</div></div></div></div>

<div class="modal fade" id="apNormaAjuda" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-question-circle me-1"></i><?= P::e(P::L('Norma (tipo e número)', 'Standard (type and number)', 'Norma (tipo y número)')) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body small"><?= P::e(P::L('A Norma é calculada a partir do tipo, do número e do ano de cada lei do catálogo: Norma Regulamentadora vira "NR" + número (NR 01, NR 12); a portaria que aprovou uma NR vai para essa NR (ex.: Portaria SEPRT 6.730/2020 → NR 01); as demais ficam tipo + número/ano (Decreto 8.468/1976, NBR 9.843-1/2019, RDC 216/2004). Uma norma junta as versões e partes da mesma lei no catálogo (ex.: NR 01 = LIC4836, SSO3237, SSO3237A) e tem uma pergunta-chave. Não é o Assunto: o Assunto é a classificação temática das leis (Manutenção Legal › Assuntos) e aparece na coluna Assunto.', 'The Standard is calculated from each catalog law\'s type, number and year: a Regulatory Standard becomes "NR" + number (NR 01, NR 12); the ordinance that approved an NR goes to that NR (e.g. Ordinance SEPRT 6,730/2020 → NR 01); the others become type + number/year (Decree 8,468/1976, NBR 9,843-1/2019, RDC 216/2004). A standard groups the versions and parts of the same law in the catalog (e.g. NR 01 = LIC4836, SSO3237, SSO3237A) and has one key question. It is not the Subject: the Subject is the thematic classification of laws (Legal Maintenance › Subjects) and shows in the Subject column.', 'La Norma se calcula a partir del tipo, el número y el año de cada ley del catálogo: Norma Reglamentadora se vuelve "NR" + número (NR 01, NR 12); la ordenanza que aprobó una NR va a esa NR (ej.: Portaria SEPRT 6.730/2020 → NR 01); las demás quedan tipo + número/año (Decreto 8.468/1976, NBR 9.843-1/2019, RDC 216/2004). Una norma reúne las versiones y partes de la misma ley en el catálogo (ej.: NR 01 = LIC4836, SSO3237, SSO3237A) y tiene una pregunta clave. No es el Asunto: el Asunto es la clasificación temática de las leyes (Mantenimiento Legal › Asuntos) y aparece en la columna Asunto.')) ?></div></div></div></div>
<div class="modal fade" id="apPadrao" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-eye me-1"></i><span data-ap-padrao-titulo></span></h6>
<button type="button" class="btn btn-sm btn-outline-primary ms-auto me-2" data-ap-padrao-pdf><i class="bi bi-file-earmark-pdf me-1"></i><?= P::e($rotPdf) ?></button><button type="button" class="btn-close ms-0" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><div class="ap-padrao-texto" data-ap-padrao-texto></div></div></div></div></div>

<div class="modal fade" id="apPergunta" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header py-2"><h6 class="modal-title" data-ap-q-titulo></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><label class="form-label small mb-1" data-ap-q-rotulo></label><input class="form-control form-control-sm" data-ap-q-valor><div class="text-danger small mt-1 d-none" data-ap-q-erro></div></div>
<div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= P::e(P::L('Cancelar', 'Cancel', 'Cancelar')) ?></button><button type="button" class="btn btn-sm btn-primary" data-ap-q-ok><?= P::e(P::L('Confirmar', 'Confirm', 'Confirmar')) ?></button></div></div></div></div>
<?php
$TX = ['sit' => array_map(static fn($s) => $s[0], $sit), 'cor' => array_map(static fn($s) => $s[1], $sit),
    'nova' => P::L('Nova pergunta', 'New question', 'Nueva pregunta'), 'nova_rot' => P::L('Norma do grupo (ex.: NR 22, Lei 12.305/2010)', 'Group standard (e.g. NR 22)', 'Norma del grupo (ej.: NR 22)'),
    'recusar' => P::L('Recusar pergunta', 'Reject question', 'Rechazar pregunta'), 'recusar_rot' => P::L('Motivo da recusa', 'Reason for rejecting', 'Motivo del rechazo'),
    'tirar' => P::L('Tirar da pergunta', 'Remove from question', 'Quitar de la pregunta'), 'gerando' => P::L('Gerando {i} de {n}: {g}…', 'Generating {i} of {n}: {g}…', 'Generando {i} de {n}: {g}…'),
    'fim' => P::L('Pronto: {ok} gerada(s), {erro} com erro. Confira e aprove cada uma.', 'Done: {ok} generated, {erro} with errors. Review and approve each one.', 'Listo: {ok} generada(s), {erro} con error. Revise y apruebe cada una.'),
    'ia_espera' => P::L('A IA está escrevendo…', 'AI is writing…', 'La IA está escribiendo…'), 'info' => P::L('{n} lei(s) · origem {o} · alterada por {a} · aprovada por {p}', '{n} law(s) · origin {o} · changed by {a} · approved by {p}', '{n} ley(es) · origen {o} · cambiada por {a} · aprobada por {p}'),
    'norma_titulo' => P::L('Norma (tipo e número)', 'Standard (type and number)', 'Norma (tipo y número)'), 'norma_ajuda' => P::L('Como a Norma é montada (clique)', 'How the Standard is built (click)', 'Cómo se arma la Norma (clic)'),
    'padrao' => P::L('Padrão', 'Standard', 'Patrón'), 'pdf' => $rotPdf, 'rot_padrao' => $rotPadrao, 'sem_padrao' => P::L('Esta lei não tem Padrão cadastrado.', 'This law has no Standard registered.', 'Esta ley no tiene Patrón registrado.'),
    'motivo' => P::L('Motivo da recusa: ', 'Rejection reason: ', 'Motivo del rechazo: '), 'sair_sem_salvar' => P::L('Há alterações não gravadas. Clique em Salvar antes de gerar com IA.', 'There are unsaved changes. Click Save before generating with AI.', 'Hay cambios sin guardar. Haga clic en Guardar antes de generar con IA.')];
ob_start(); ?>
<script>
(function () {
  var raiz = document.getElementById('ap'), csrf = raiz.dataset.csrf, TX = <?= json_encode($TX, JSON_UNESCAPED_UNICODE) ?>;
  var modalEl = document.getElementById('apModal'), modal = bootstrap.Modal.getOrCreateInstance(modalEl), qEl = document.getElementById('apPergunta'), qModal = bootstrap.Modal.getOrCreateInstance(qEl);
  var atual = null, sujo = false, recarregar = false;
  function f(t, o) { return String(t).replace(/\{(\w+)\}/g, function (_, k) { return o[k] == null ? '' : o[k]; }); }
  function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
  function msg(sel, tipo, t) { var m = document.querySelector(sel); m.className = 'alert py-1 px-2 small alert-' + tipo + (t ? '' : ' d-none'); m.textContent = t || ''; }
  function post(dados) { var b = new URLSearchParams(dados); b.set('csrf', csrf); return fetch(location.pathname, { method: 'POST', credentials: 'same-origin', body: b }).then(function (r) { return r.json(); }); }
  function perguntar(titulo, rotulo, cb) {
    qEl.querySelector('[data-ap-q-titulo]').textContent = titulo; qEl.querySelector('[data-ap-q-rotulo]').textContent = rotulo;
    var inp = qEl.querySelector('[data-ap-q-valor]'); inp.value = ''; var er = qEl.querySelector('[data-ap-q-erro]'); er.classList.add('d-none');
    qEl.querySelector('[data-ap-q-ok]').onclick = function () { cb(inp.value.trim(), function (t) { if (t) { er.textContent = t; er.classList.remove('d-none'); } else qModal.hide(); }); };
    qModal.show(); setTimeout(function () { inp.focus(); }, 300);
  }
  // 09/12/2026: ? ao lado do rótulo da coluna Norma (o grid não aceita HTML no rótulo; o botão entra depois de montado)
  (function () {
    var th = document.querySelector('th[data-column="NORMA"] .column-heading span'); if (!th || th.querySelector('[data-norma-ajuda]')) return;
    var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-link btn-sm p-0 ms-1 align-baseline'; b.setAttribute('data-norma-ajuda', ''); b.title = TX.norma_ajuda; b.setAttribute('aria-label', TX.norma_titulo);
    b.innerHTML = '<i class="bi bi-question-circle"></i>'; th.insertBefore(b, th.firstChild ? th.firstChild.nextSibling : null);
    var el = document.getElementById('apNormaAjuda'), m = bootstrap.Modal.getOrCreateInstance(el);
    b.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); m.show(); });
    b.addEventListener('mousedown', function (ev) { ev.stopPropagation(); });
  })();
  // 09/12/2026: olho = Padrão; PDF = texto da lei (popup padrão do portal com o visualizador de PDF)
  function iconesLei(cod) { return '<button type="button" class="btn btn-link btn-sm p-0 me-1" data-ap-padrao="' + esc(cod) + '" title="' + esc(TX.rot_padrao) + '"><i class="bi bi-eye"></i></button>'
    + '<button type="button" class="btn btn-link btn-sm p-0 me-1" data-ap-pdf="' + esc(cod) + '" title="' + esc(TX.pdf) + '"><i class="bi bi-file-earmark-pdf"></i></button>'; }
  var padraoEl = document.getElementById('apPadrao'), padraoModal = bootstrap.Modal.getOrCreateInstance(padraoEl);
  function abrirPadrao(cod) {
    padraoEl.querySelector('[data-ap-padrao-titulo]').textContent = TX.padrao + ': ' + cod; padraoEl.querySelector('[data-ap-padrao-pdf]').dataset.apPdf = cod;
    var t = padraoEl.querySelector('[data-ap-padrao-texto]'); t.textContent = '…'; padraoModal.show();
    fetch(location.pathname + '?acao=padrao&codigo=' + encodeURIComponent(cod), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (r) { t.textContent = r.ok ? (r.padrao || TX.sem_padrao) : (r.message || 'Erro'); }).catch(function () { t.textContent = 'Erro'; });
  }
  function abrirPdf(cod) {
    if (!/^[A-Za-z0-9_-]+$/.test(cod)) return;
    var src = 'visualizadopdf.php?codigo=' + encodeURIComponent(cod) + '&transacao=LEGISLACAO', titulo = TX.pdf + ': ' + cod, url = new URL('visualizador_pdf.php?src=' + encodeURIComponent(src) + '&nome=' + encodeURIComponent(cod), location.href).toString(), host = null;
    try { host = window.top && window.top.GreenPortalPopups && window.top.jQuery ? window.top : null; } catch (e) { host = null; }
    if (host) host.GreenPortalPopups.transacaoIndependente({ titulo: titulo, conteudo: host.jQuery('<iframe>', { src: url, title: titulo, style: 'width:100%;height:100%;border:0;display:block;' }), redimensionavel: true });
    else window.open(url, '_blank', 'noopener');
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-ap-padrao],[data-ap-pdf]'); if (!b) return;
    ev.preventDefault(); ev.stopPropagation();
    if (b.hasAttribute('data-ap-padrao')) abrirPadrao(b.dataset.apPadrao); else abrirPdf(b.dataset.apPdf);
  }, true);
  function preencher(r) {
    atual = r; sujo = false; var p = r.p;
    modalEl.querySelector('[data-ap-m-titulo]').textContent = p.GRUPO;
    var b = modalEl.querySelector('[data-ap-m-sit]'); b.className = 'badge text-bg-' + (TX.cor[p.SITUACAO] || 'secondary'); b.textContent = TX.sit[p.SITUACAO] || p.SITUACAO;
    modalEl.querySelectorAll('[data-ap-campo]').forEach(function (c) { c.value = p[c.dataset.apCampo] || ''; });
    modalEl.querySelector('[data-ap-m-info]').textContent = f(TX.info, { n: r.leis.length, o: p.TEXTO_ORIGEM || '—', a: p.ALTERADO_POR || '—', p: p.APROVADO_POR || '—' }) + (p.SITUACAO === 'RECUSADA' && p.MOTIVO_RECUSA ? ' · ' + TX.motivo + p.MOTIVO_RECUSA : '');
    modalEl.querySelector('[data-ap-leis]').innerHTML = r.leis.map(function (l) {
      return '<tr data-idlei="' + l.CODAPLICABPERGUNTALEI + '"><td class="text-nowrap">' + iconesLei(l.CODIGO) + esc(l.CODIGO) + (l.ORIGEM === 'MANUAL' ? ' <span class="badge text-bg-light border">+</span>' : '') + '</td><td class="small">' + esc((l.DSCTIPO || '') + ' ' + (l.NR || '') + (l.ANO ? '/' + l.ANO : '')) + '<div class="ap-leis">' + esc(l.SITUACAO_LEI) + '</div></td>'
        + '<td><input class="form-control form-control-sm" data-ap-dica value="' + esc(l.DICA || '') + '" title="' + esc(l.PADRAO || '') + '"></td><td class="text-end small">' + (l.ITENS_Q20 || '') + '</td>'
        + '<td><button type="button" class="btn btn-sm btn-outline-danger py-0" data-ap-lei-tirar title="' + esc(TX.tirar) + '"><i class="bi bi-x"></i></button></td></tr>';
    }).join('');
    modalEl.querySelector('[data-ap-gerar]').disabled = p.SITUACAO === 'APROVADA';
    modalEl.querySelector('[data-ap-rascunho]').disabled = p.SITUACAO === 'RASCUNHO' || p.SITUACAO === 'SEM_TEXTO';
  }
  function abrir(id) { msg('[data-ap-m-msg]', 'info', ''); fetch(location.pathname + '?acao=detalhe&id=' + id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { if (!r.ok) { msg('[data-ap-msg]', 'danger', r.message); return; } preencher(r); modal.show(); }); }
  function resposta(r, botao) { if (botao) botao.disabled = false; if (!r.ok) { msg('[data-ap-m-msg]', 'danger', r.message || 'Erro'); return; } recarregar = true; preencher(r); msg('[data-ap-m-msg]', 'success', r.message || ''); }

  raiz.addEventListener('click', function (ev) { var a = ev.target.closest('[data-ap-abrir]'); if (a) abrir(a.dataset.apAbrir); });
  modalEl.addEventListener('input', function (ev) { if (ev.target.matches('[data-ap-campo],[data-ap-dica]')) sujo = true; });
  modalEl.addEventListener('hidden.bs.modal', function () { if (recarregar) location.replace(String(location.href).replace(/#.*$/, '')); });

  modalEl.addEventListener('click', function (ev) {
    var b;
    if ((b = ev.target.closest('[data-ap-salvar]'))) {
      var d = { acao: 'salvar', id: atual.p.CODAPLICABPERGUNTA, aprovar: b.dataset.apSalvar }, dicas = {};
      modalEl.querySelectorAll('[data-ap-campo]').forEach(function (c) { d[c.dataset.apCampo] = c.value; });
      modalEl.querySelectorAll('[data-ap-leis] tr').forEach(function (tr) { dicas[tr.dataset.idlei] = tr.querySelector('[data-ap-dica]').value; });
      d.dicas = JSON.stringify(dicas); b.disabled = true; post(d).then(function (r) { resposta(r, b); }).catch(function () { b.disabled = false; });
    } else if ((b = ev.target.closest('[data-ap-gerar]'))) {
      if (sujo) { msg('[data-ap-m-msg]', 'warning', TX.sair_sem_salvar); return; }
      b.disabled = true; msg('[data-ap-m-msg]', 'info', TX.ia_espera); post({ acao: 'gerar_ia', id: atual.p.CODAPLICABPERGUNTA }).then(function (r) { resposta(r, b); }).catch(function () { b.disabled = false; });
    } else if ((b = ev.target.closest('[data-ap-rascunho]'))) {
      b.disabled = true; post({ acao: 'rascunho', id: atual.p.CODAPLICABPERGUNTA }).then(function (r) { resposta(r, b); });
    } else if (ev.target.closest('[data-ap-recusar]')) {
      perguntar(TX.recusar, TX.recusar_rot, function (v, fim) { post({ acao: 'recusar', id: atual.p.CODAPLICABPERGUNTA, motivo: v }).then(function (r) { if (!r.ok) { fim(r.message); return; } fim(); resposta(r); }); });
    } else if ((b = ev.target.closest('[data-ap-lei-incluir]'))) {
      var cod = modalEl.querySelector('[data-ap-lei-cod]').value.trim(); if (!cod) return;
      b.disabled = true; post({ acao: 'lei_incluir', id: atual.p.CODAPLICABPERGUNTA, codigo: cod }).then(function (r) { resposta(r, b); if (r.ok) modalEl.querySelector('[data-ap-lei-cod]').value = ''; });
    } else if ((b = ev.target.closest('[data-ap-lei-tirar]'))) {
      b.disabled = true; post({ acao: 'lei_tirar', id: atual.p.CODAPLICABPERGUNTA, idlei: b.closest('tr').dataset.idlei }).then(function (r) { resposta(r, b); });
    }
  });

  var bn = raiz.querySelector('[data-ap-nova]');
  bn.addEventListener('click', function () { perguntar(TX.nova, TX.nova_rot, function (v, fim) { post({ acao: 'nova', grupo: v }).then(function (r) { if (!r.ok) { fim(r.message); return; } fim(); recarregar = true; abrir(r.id); }); }); });

  var bt = raiz.querySelector('[data-ap-ia-todas]');
  bt.addEventListener('click', function () {
    var ids = Array.prototype.map.call(raiz.querySelectorAll('tr[data-ap-id][data-sit="SEM_TEXTO"]'), function (tr) { return [tr.dataset.apId, tr.dataset.apGrupo]; });
    if (!ids.length) return; bt.disabled = true; var ok = 0, erro = 0, i = 0, prog = raiz.querySelector('[data-ap-prog]');
    (function proximo() {
      if (i >= ids.length) { prog.textContent = ''; msg('[data-ap-msg]', erro ? 'warning' : 'success', f(TX.fim, { ok: ok, erro: erro })); setTimeout(function () { location.replace(String(location.href).replace(/#.*$/, '')); }, 2500); return; }
      var it = ids[i++]; prog.textContent = f(TX.gerando, { i: i, n: ids.length, g: it[1] });
      post({ acao: 'gerar_ia', id: it[0] }).then(function (r) { if (r.ok) ok++; else { erro++; msg('[data-ap-msg]', 'danger', it[1] + ': ' + (r.message || 'Erro')); } }).catch(function () { erro++; }).then(proximo);
    })();
  });
})();
</script>
<?php P::rodape((string)ob_get_clean());
