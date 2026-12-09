<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/AdministracaoTextos.php';

/*
 * Configurações › Prompts de IA (SETUP_IA_PROMPT). 09/12/2026 (pedido do usuário): no padrão de formulário do portal —
 * barra de ícones (Novo, Editar, Histórico, Recarregar, Colunas, Ajuda); duplo clique na linha ou Editar abre o formulário
 * (modal) com Código, Nomes PT/EN/ES, Ativo e os prompts em abas PT/EN/ES. O grid só mostra (o texto do prompt resumido).
 * Gravação: prompts por sp_ia_prompt_atualizar (versão + histórico); nomes e Ativo por sp_crud_update; prompt novo por
 * sp_crud_insert (versão 1). Não há exclusão física: o código do prompt é usado pelas telas (sp_ia_prompt_obter), então
 * "retirar" = deixar inativo (sp_ia_prompt_obter só devolve os ativos).
 */
session_start();
header('Content-Type: text/html; charset=utf-8');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/AuditService.php';
require_once dirname(__DIR__) . '/components/botoes_crud.php';

if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
$env = GreenPortalDatabase::env();
$pdo = GreenPortalDatabase::connect($env, (string)$_SESSION['tenant']['banco_dados'], 'GPT');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit(adm_t('Sessao expirada.')); }
$transaction = 'SETUP_IA_PROMPT';
$permission = PermissaoTransacao::obter($transaction);
if (!$permission['pode_visualizar']) { http_response_code(403); exit(adm_t('Perfil sem permissao para consultar os prompts de IA.')); }
$language = in_array((string)($_SESSION['idioma'] ?? 'pt'), ['pt', 'en', 'es'], true) ? (string)$_SESSION['idioma'] : 'pt';
$L = static fn(string $pt, string $en, string $es): string => $language === 'en' ? $en : ($language === 'es' ? $es : $pt);
$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$json = static fn(mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (empty($_SESSION['setup_ia_prompt_csrf'])) $_SESSION['setup_ia_prompt_csrf'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['setup_ia_prompt_csrf'];
$uid = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$responder = static function (array $d, int $status = 200) use ($json): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo $json($d); exit; };

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) $responder(['ok' => false, 'message' => adm_t('Token de seguranca invalido.')], 419);
    $acao = (string)($_POST['action'] ?? '');
    if ($acao === 'save_prompt') {
        $id = (int)($_POST['codprompt'] ?? 0);
        if ($id > 0 && empty($permission['pode_editar'])) $responder(['ok' => false, 'message' => adm_t('Perfil sem permissao para alterar prompts.')], 403);
        if ($id <= 0 && empty($permission['pode_incluir'])) $responder(['ok' => false, 'message' => $L('Perfil sem permissão para incluir prompts.', 'Your profile cannot add prompts.', 'Su perfil no puede incluir prompts.')], 403);
        $nomes = []; foreach (['pt', 'en', 'es'] as $lg) $nomes['nome_' . $lg] = mb_substr(trim((string)($_POST['nome_' . $lg] ?? '')), 0, 180);
        $textos = []; foreach (['pt', 'en', 'es'] as $lg) $textos[$lg] = trim(str_replace("\r\n", "\n", (string)($_POST['prompt_' . $lg] ?? '')));
        $ativo = !empty($_POST['ativo']) ? 1 : 0;
        if (in_array('', $nomes, true)) $responder(['ok' => false, 'message' => $L('Informe o nome em PT, EN e ES.', 'Enter the name in PT, EN and ES.', 'Informe el nombre en PT, EN y ES.')], 422);
        if (in_array('', $textos, true)) $responder(['ok' => false, 'message' => $L('Os prompts PT, EN e ES são obrigatórios.', 'The PT, EN and ES prompts are required.', 'Los prompts PT, EN y ES son obligatorios.')], 422);
        try {
            if ($id <= 0) {
                $codigo = strtoupper(trim((string)($_POST['codigo'] ?? '')));
                if (!preg_match('/^[A-Z][A-Z0-9_]{2,79}$/', $codigo)) $responder(['ok' => false, 'message' => $L('Código inválido: use letras maiúsculas, números e _ (ex.: LEG_MEU_PROMPT).', 'Invalid code: use capital letters, numbers and _ (e.g. LEG_MY_PROMPT).', 'Código inválido: use mayúsculas, números y _ (ej.: LEG_MI_PROMPT).')], 422);
                if (GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => 'vw_ia_prompts_grid', 'f' => $json(['codigo' => $codigo])])) $responder(['ok' => false, 'message' => $L('Já existe um prompt com este código.', 'A prompt with this code already exists.', 'Ya existe un prompt con este código.')], 422);
                GreenPortalDatabase::call($pdo, 'CALL sp_crud_insert(:t,:d)', ['t' => 'ia_prompts', 'd' => $json(['codigo' => $codigo] + $nomes + ['prompt_pt' => $textos['pt'], 'prompt_en' => $textos['en'], 'prompt_es' => $textos['es'], 'versao' => 1, 'ativo' => $ativo, 'alterado_por' => $uid ?: null, 'alterado_em' => date('Y-m-d H:i:s')])]);
                $novo = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => 'vw_ia_prompts_grid', 'f' => $json(['codigo' => $codigo])])[0] ?? [];
                try { AuditService::record($pdo, $transaction, 'INCLUIR', 'SUCESSO', 'ia_prompts', (string)($novo['codprompt'] ?? ''), ['codigo' => $codigo]); } catch (Throwable) {}
                $responder(['ok' => true, 'message' => $L('Prompt incluído.', 'Prompt added.', 'Prompt incluido.'), 'codprompt' => (int)($novo['codprompt'] ?? 0), 'versao' => 1]);
            }
            $atual = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => 'vw_ia_prompts_grid', 'f' => $json(['codprompt' => $id])])[0] ?? null;
            if (!$atual) $responder(['ok' => false, 'message' => adm_t('Prompt nao encontrado.')], 404);
            $mudaCab = $ativo !== (int)$atual['ativo'];
            foreach ($nomes as $k => $v) if ($v !== (string)$atual[$k]) $mudaCab = true;
            if ($mudaCab) GreenPortalDatabase::call($pdo, 'CALL sp_crud_update(:t,:c,:d)', ['t' => 'ia_prompts', 'c' => $json(['codprompt' => $id]), 'd' => $json($nomes + ['ativo' => $ativo, 'alterado_por' => $uid ?: null, 'alterado_em' => date('Y-m-d H:i:s')])]);
            // texto: versão nova e histórico só quando algum idioma mudou (a procedure compara)
            $r = GreenPortalDatabase::call($pdo, 'CALL sp_ia_prompt_atualizar(:id,:pt,:en,:es,:usuario)', ['id' => $id, 'pt' => $textos['pt'], 'en' => $textos['en'], 'es' => $textos['es'], 'usuario' => $uid]);
            $versao = (int)($r[0]['versao'] ?? $atual['versao']);
            try { AuditService::record($pdo, $transaction, 'ALTERAR', 'SUCESSO', 'ia_prompts', (string)$id, ['codigo' => $atual['codigo'], 'versao' => $versao, 'ativo' => $ativo]); } catch (Throwable) {}
            $responder(['ok' => true, 'message' => $versao > (int)$atual['versao'] ? $L('Prompt salvo (versão ' . $versao . '; a anterior fica no histórico).', 'Prompt saved (version ' . $versao . '; the previous one stays in the history).', 'Prompt guardado (versión ' . $versao . '; la anterior queda en el historial).') : $L('Alterações gravadas.', 'Changes saved.', 'Cambios guardados.'), 'codprompt' => $id, 'versao' => $versao]);
        } catch (Throwable $error) { $responder(['ok' => false, 'message' => $error instanceof PDOException && preg_match('/45000.*?:\s*\d*\s*(.+)$/s', $error->getMessage(), $m) ? trim($m[1]) : $error->getMessage()], 422); }
    }
    if ($acao === 'history') {
        $result = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,500,0)', ['tabela' => 'vw_ia_prompts_historico_grid', 'filtros' => $json(['codprompt' => (int)($_POST['codprompt'] ?? 0)])]);
        $responder(['ok' => true, 'rows' => $result]);
    }
    $responder(['ok' => false, 'message' => 'Ação inválida.'], 400);
}
$rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,500,0)', ['tabela' => 'vw_ia_prompts_grid', 'filtros' => $json([])]);
usort($rows, static fn($a, $b) => strcmp((string)$a['codigo'], (string)$b['codigo']));
$cols = ['codigo' => $L('Código', 'Code', 'Código'), 'nome' => $L('Nome', 'Name', 'Nombre'), 'prompt' => $L('Prompt', 'Prompt', 'Prompt'), 'ativo' => $L('Ativo', 'Active', 'Activo'),
    'versao' => $L('Versão', 'Version', 'Versión'), 'alterado_em' => $L('Alterado em', 'Changed at', 'Modificado en')];
$fmtData = static function (string $v) use ($language): string { $t = strtotime($v); return $t ? date($language === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i', $t) : $v; };
$dados = [];
foreach ($rows as $r) $dados[(int)$r['codprompt']] = ['codprompt' => (int)$r['codprompt'], 'codigo' => (string)$r['codigo'], 'nome_pt' => (string)$r['nome_pt'], 'nome_en' => (string)$r['nome_en'], 'nome_es' => (string)$r['nome_es'],
    'prompt_pt' => (string)$r['prompt_pt'], 'prompt_en' => (string)$r['prompt_en'], 'prompt_es' => (string)$r['prompt_es'], 'versao' => (int)$r['versao'], 'ativo' => (int)$r['ativo'], 'alterado_em' => $fmtData((string)$r['alterado_em'])];
$podeEditar = !empty($permission['pode_editar']); $podeIncluir = !empty($permission['pode_incluir']);
$TX = ['novo' => $L('Novo prompt', 'New prompt', 'Nuevo prompt'), 'editar' => $L('Editar prompt', 'Edit prompt', 'Editar prompt'), 'consultar' => $L('Consultar prompt', 'View prompt', 'Consultar prompt'),
    'selecione' => $L('Selecione um prompt.', 'Select a prompt.', 'Seleccione un prompt.'), 'historico' => $L('Histórico do prompt', 'Prompt history', 'Historial del prompt'),
    'h_cols' => [$L('Histórico', 'History', 'Historial'), $L('Versão anterior', 'Previous version', 'Versión anterior'), $L('Nova versão', 'New version', 'Nueva versión'), $L('Usuário', 'User', 'Usuario'), $L('Data', 'Date', 'Fecha')],
    'h_vazio' => $L('Ainda não há alterações do texto.', 'No text changes yet.', 'Aún no hay cambios del texto.'), 'mensagem' => $L('Mensagem', 'Message', 'Mensaje'), 'erro' => $L('Erro', 'Error', 'Error'),
    'sucesso' => $L('Sucesso', 'Success', 'Éxito'), 'confirmar' => $L('Confirmar', 'Confirm', 'Confirmar'), 'conf_inativo' => $L('Este prompt ficará inativo: as telas que usam o código {c} deixam de usar a IA até ele voltar a ficar ativo. Confirmar?', 'This prompt will be inactive: the screens that use code {c} stop using AI until it is active again. Confirm?', 'Este prompt quedará inactivo: las pantallas que usan el código {c} dejan de usar la IA hasta que vuelva a estar activo. ¿Confirmar?'),
    'sujo' => $L('Há alterações não gravadas. Fechar mesmo assim?', 'There are unsaved changes. Close anyway?', 'Hay cambios sin guardar. ¿Cerrar de todos modos?'), 'caracteres' => $L('{n} caracteres', '{n} characters', '{n} caracteres'),
    'versao' => $L('Versão {v} · alterado em {d}', 'Version {v} · changed at {d}', 'Versión {v} · modificado en {d}')];
?>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet">
<link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<link href="../assets/css/app.css?v=5" rel="stylesheet">
<link href="../assets/css/main.css?v=18" rel="stylesheet"><link href="../assets/css/design-system.css?v=3" rel="stylesheet">
<link href="../assets/css/botoes-crud.css?v=4" rel="stylesheet">
<style>
#iaPromptGrid td{vertical-align:top}#iaPromptGrid td[data-column="prompt"]{max-width:520px;color:#495057}.iap-resumo{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:11px}
#iaPromptGrid tbody tr{cursor:pointer}.iap-modal textarea{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;min-height:46vh}.iap-modal .nav-link{padding:.3rem .8rem;font-size:.82rem}.iap-cont{font-size:11px;color:#6c757d}
.iap-modal input.form-control{height:auto!important;padding:.3rem .55rem!important;font-size:.84rem}
</style>
<section class="setup-fragment menu-grid-fragment ia-prompt-grid-fragment" data-grid-transaction="<?= $e($transaction) ?>" data-grid-permissions="<?= $e($json($permission)) ?>" data-csrf="<?= $e($csrf) ?>">
<div class="crud-toolbar menu-grid-toolbar"><?php greenPortalCrudButtons(['form_id' => 'iaPromptGridForm', 'language' => $language, 'permission' => $permission, 'permission_title' => adm_t('Perfil sem permissao de acesso!'), 'transaction' => $transaction,
    'save' => false, 'new' => true, 'new_attribute' => 'data-iap-novo', 'duplicate' => false, 'delete' => false, 'export' => false, 'columns' => true,
    'extras' => '<button class="btn btn-sm btn-outline-primary grid-crud-button" type="button" data-iap-editar disabled title="' . $e($L('Editar o prompt selecionado (ou duplo clique na linha)', 'Edit the selected prompt (or double-click the row)', 'Editar el prompt seleccionado (o doble clic en la fila)')) . '" aria-label="' . $e($TX['editar']) . '"><i class="bi bi-pencil-square"></i></button>'
        . '<button class="btn btn-sm btn-outline-secondary grid-crud-button" type="button" data-view-ia-history disabled title="' . $e($TX['historico']) . '" aria-label="' . $e($TX['historico']) . '"><i class="bi bi-clock-history"></i></button>']); ?>
<div class="crud-search"><i class="bi bi-search"></i><input type="search" data-grid-search placeholder="<?= $e($L('Buscar no grid', 'Search grid', 'Buscar en el grid')) ?>" aria-label="<?= $e($L('Buscar no grid', 'Search grid', 'Buscar en el grid')) ?>"></div></div>
<div class="alert alert-info py-2"><?= $e($L('Duplo clique na linha (ou Editar) abre o formulário do prompt. Mudar o texto gera uma versão nova e guarda a anterior no Histórico. PT, EN e ES são obrigatórios. Um prompt não é excluído: deixe-o inativo para a tela que usa o código parar de usar a IA.', 'Double-click the row (or Edit) to open the prompt form. Changing the text creates a new version and keeps the previous one in History. PT, EN and ES are required. A prompt is not deleted: set it inactive so the screen that uses the code stops using AI.', 'Doble clic en la fila (o Editar) abre el formulario del prompt. Cambiar el texto genera una versión nueva y guarda la anterior en el Historial. PT, EN y ES son obligatorios. Un prompt no se elimina: déjelo inactivo para que la pantalla que usa el código deje de usar la IA.')) ?></div>
<form id="iaPromptGridForm" class="menu-grid-form" onsubmit="return false"><div class="menu-grid-scroll"><table class="table table-sm menu-batch-grid" id="iaPromptGrid"><thead><tr>
<?php foreach ($cols as $c => $rot): ?><th data-column="<?= $e($c) ?>"><div class="column-heading"><span><?= $e($rot) ?></span><input class="column-filter" type="search" data-column-filter="<?= $e($c) ?>" placeholder="<?= $e($L('Buscar', 'Search', 'Buscar')) ?>" aria-label="<?= $e($rot) ?>"></div></th><?php endforeach; ?>
</tr></thead><tbody>
<?php foreach ($dados as $k => $r): $nome = (string)($r['nome_' . $language] ?: $r['nome_pt']); $texto = (string)($r['prompt_' . $language] ?: $r['prompt_pt']); ?>
<tr data-row data-key="<?= $k ?>"><td data-column="codigo" class="fw-semibold"><?= $e($r['codigo']) ?></td><td data-column="nome"><?= $e($nome) ?></td>
<td data-column="prompt" title="<?= $e(mb_strimwidth($texto, 0, 600, '…')) ?>"><div class="iap-resumo"><?= $e(mb_strimwidth($texto, 0, 260, '…')) ?></div></td>
<td data-column="ativo"><?= $r['ativo'] ? '<span class="badge text-bg-success">' . $e($L('Sim', 'Yes', 'Sí')) . '</span>' : '<span class="badge text-bg-secondary">' . $e($L('Não', 'No', 'No')) . '</span>' ?></td>
<td data-column="versao"><?= (int)$r['versao'] ?></td><td data-column="alterado_em"><?= $e($r['alterado_em']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></form>
</section>

<div class="modal fade iap-modal" id="iapForm" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header py-2"><h5 class="modal-title"><i class="bi bi-cpu me-1"></i><span data-iap-titulo></span></h5><button type="button" class="btn-close" data-iap-fechar aria-label="<?= $e($L('Fechar', 'Close', 'Cerrar')) ?>"></button></div>
<div class="modal-body">
<div class="alert d-none py-1 px-2 small" data-iap-msg></div>
<div class="row g-2 mb-2">
<div class="col-md-4"><label class="form-label small fw-semibold mb-0"><?= $e($L('Código', 'Code', 'Código')) ?> *</label><input class="form-control form-control-sm" data-iap-campo="codigo" maxlength="80" placeholder="LEG_MEU_PROMPT"><div class="iap-cont"><?= $e($L('Usado pelas telas para achar o prompt; não muda depois de incluído.', 'Used by the screens to find the prompt; cannot change after it is added.', 'Usado por las pantallas para encontrar el prompt; no cambia después de incluido.')) ?></div></div>
<div class="col-md-6"><label class="form-label small mb-0">&nbsp;</label><div class="small text-muted" data-iap-versao></div></div>
<div class="col-md-2 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="iapAtivo" data-iap-campo="ativo"><label class="form-check-label small fw-semibold" for="iapAtivo"><?= $e($L('Ativo', 'Active', 'Activo')) ?></label></div></div>
<?php foreach (['pt' => 'PT', 'en' => 'EN', 'es' => 'ES'] as $lg => $r): ?><div class="col-md-4"><label class="form-label small fw-semibold mb-0"><?= $e($L('Nome', 'Name', 'Nombre')) ?> <?= $r ?> *</label><input class="form-control form-control-sm" data-iap-campo="nome_<?= $lg ?>" maxlength="180"></div><?php endforeach; ?>
</div>
<ul class="nav nav-tabs" role="tablist"><?php foreach (['pt' => 'Português', 'en' => 'English', 'es' => 'Español'] as $lg => $r): ?><li class="nav-item"><button type="button" class="nav-link<?= $lg === 'pt' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#iapAba<?= $lg ?>">Prompt <?= strtoupper($lg) ?> · <?= $r ?> *</button></li><?php endforeach; ?></ul>
<div class="tab-content border border-top-0 rounded-bottom p-2"><?php foreach (['pt', 'en', 'es'] as $lg): ?><div class="tab-pane fade<?= $lg === 'pt' ? ' show active' : '' ?>" id="iapAba<?= $lg ?>"><textarea class="form-control" data-iap-campo="prompt_<?= $lg ?>" spellcheck="false"></textarea><div class="iap-cont text-end" data-iap-cont="<?= $lg ?>"></div></div><?php endforeach; ?></div>
</div>
<div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary me-auto" data-view-ia-history-form><i class="bi bi-clock-history me-1"></i><?= $e($TX['historico']) ?></button>
<button type="button" class="btn btn-sm btn-outline-secondary" data-iap-fechar><?= $e($L('Cancelar', 'Cancel', 'Cancelar')) ?></button>
<button type="button" class="btn btn-sm btn-success" data-iap-salvar><i class="bi bi-check2 me-1"></i><?= $e($L('Salvar', 'Save', 'Guardar')) ?></button></div>
</div></div></div>
<script type="application/json" id="iapDados"><?= $json(['rows' => $dados, 'tx' => $TX, 'pode_editar' => $podeEditar, 'pode_incluir' => $podeIncluir]) ?></script>
<script src="../assets/vendor/jquery/jquery-3.7.1.min.js?v=2"></script><script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v=2"></script><?= AdministracaoTextos::script() ?><script src="../assets/js/setup-ia-prompt.js?v=3"></script><script src="../assets/js/grid-sort.js?v=1"></script><script src="../assets/js/grid-column-filters.js?v=6"></script><script src="../assets/js/grid-column-resize.js?v=1"></script><script src="../assets/js/grid-loading.js?v=4"></script>
