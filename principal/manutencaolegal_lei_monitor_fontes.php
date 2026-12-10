<?php
declare(strict_types=1);

/*
 * Manutenção Legal › Fontes de acompanhamento das leis (migração 481, 10/12/2026; Fase 7 do plano de requisitos).
 * Cadastro dos órgãos/canais consultados pelo serviço diário LEI_MONITOR (glegislacao_dbp.lei_monitor_fonte): site, ENDEREÇO DO
 * CADASTRO no órgão (onde se cria a conta, ex. https://inlabs.in.gov.br/), usuário e senha do cadastro (senha cifrada, nunca mostrada;
 * em branco ao salvar mantém), responsável, validade, leitor, seções, dias e se está ativa. Botão Testar acesso faz o login no órgão
 * (hoje só o INLABS). Só o ADMINISTRADOR. Leitura por sp_crud_select (vw_lei_monitor_fonte, sem a senha); gravação por
 * sp_crud_insert / sp_crud_update / sp_crud_delete. Auditoria sem a senha.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/LeiMonitor.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
use PaginaSimples as P;

$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
P::abrir('LEGISLACAO_MONITOR_FONTES', $ajax);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), $ajax);
$env = GreenPortalDatabase::env();
$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$instalada = false;
try { $s = $leg->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lei_monitor_fonte'"); $instalada = (int)$s->fetchColumn() > 0; } catch (Throwable) {}
$csrf = P::csrf('lei_fontes_csrf');
$quem = trim((string)($_SESSION['usuario']['nome'] ?? '')) ?: (string)($_SESSION['usuario']['userid'] ?? ('#' . P::$uid));
$json = static function (array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$audit = static function (string $acao, string $res, ?int $id, array $det) { try { AuditService::record(P::$pdo, 'manutencaolegal_lei_monitor_fontes', $acao, $res, 'lei_monitor_fonte', $id === null ? null : (string)$id, $det); } catch (Throwable) {} };
$TIPOS = ['INLABS' => 'INLABS (DOU em XML)', 'PAGINA' => P::L('Página do órgão', 'Agency page', 'Página del órgano'), 'API' => 'API', 'ASSINATURA' => P::L('Assinatura paga', 'Paid subscription', 'Suscripción paga')];
$LEITORES = ['INLABS' => P::L('INLABS (pronto)', 'INLABS (ready)', 'INLABS (listo)'), 'A_DESENVOLVER' => P::L('A desenvolver', 'To be developed', 'A desarrollar')];
$UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
// glegislacao_dbp: a sp_crud_select de lá recebe o valor simples (sem {value, exact}) e compara texto com LIKE; o resultado é conferido aqui
$selLeg = static function (string $view, array $filtros = []) use ($leg): array {
    $s = $leg->prepare('CALL sp_crud_select(?, ?, NULL, 1000, 0)');
    $s->execute([$view, json_encode($filtros ?: new stdClass(), JSON_UNESCAPED_UNICODE)]);
    $r = []; foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $l) $r[] = array_change_key_case($l, CASE_UPPER);
    $s->closeCursor();
    return array_values(array_filter($r, static function ($l) use ($filtros) { foreach ($filtros as $k => $v) if ((string)($l[strtoupper($k)] ?? '') !== (string)$v) return false; return true; }));
};
$linha = static function (int $id) use ($selLeg): ?array { return $selLeg('lei_monitor_fonte', ['CODFONTE' => $id])[0] ?? null; };

if ($ajax) {
    P::conferirCsrf('lei_fontes_csrf', true);
    if (!$instalada) $json(['ok' => false, 'message' => P::L('Falta aplicar a migração 481.', 'Migration 481 is not applied.', 'Falta aplicar la migración 481.')], 503);
    $acao = (string)($_POST['acao'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($acao === 'salvar') {
            $atual = $id > 0 ? $linha($id) : null;
            if ($id > 0 && !$atual) $json(['ok' => false, 'message' => P::L('Fonte não encontrada.', 'Source not found.', 'Fuente no encontrada.')], 404);
            $t = static fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
            $data = static function (string $k): ?string { $v = trim((string)($_POST[$k] ?? '')); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null; };
            $v = ['NOME' => $t('nome', 150), 'ORGAO' => $t('orgao', 200), 'AMBITO' => $t('ambito', 100), 'UF' => in_array($t('uf', 2), $UFS, true) ? $t('uf', 2) : null,
                'URL_SITE' => $t('url_site', 400), 'URL_CADASTRO' => $t('url_cadastro', 400), 'REQUER_CADASTRO' => !empty($_POST['requer_cadastro']) ? 1 : 0,
                'TIPO_ACESSO' => isset($TIPOS[(string)($_POST['tipo_acesso'] ?? '')]) ? (string)$_POST['tipo_acesso'] : 'PAGINA',
                'LEITOR' => isset($LEITORES[(string)($_POST['leitor'] ?? '')]) ? (string)$_POST['leitor'] : 'A_DESENVOLVER',
                'USUARIO' => $t('usuario', 200), 'RESPONSAVEL_CADASTRO' => $t('responsavel', 150), 'CADASTRADO_EM' => $data('cadastrado_em'), 'VALIDADE_SENHA' => $data('validade_senha'),
                'SECOES' => strtoupper(preg_replace('/[^A-Za-z0-9,]/', '', $t('secoes', 100))), 'DIAS_LEITURA' => max(1, min(120, (int)($_POST['dias_leitura'] ?? 2))),
                'ATIVA' => !empty($_POST['ativa']) ? 1 : 0, 'OBSERVACAO' => $t('observacao', 1000), 'ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => mb_substr($quem, 0, 150)];
            $erros = [];
            if ($v['NOME'] === '') $erros[] = P::L('Informe o nome da fonte.', 'Enter the source name.', 'Informe el nombre de la fuente.');
            foreach (['URL_SITE' => P::L('Site', 'Site', 'Sitio'), 'URL_CADASTRO' => P::L('Endereço do cadastro', 'Registration address', 'Dirección del registro')] as $k => $r)
                if ($v[$k] !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $v[$k])) $erros[] = $r . ': ' . P::L('deve começar com http:// ou https://.', 'must start with http:// or https://.', 'debe empezar con http:// o https://.');
            if ($v['REQUER_CADASTRO'] && $v['URL_CADASTRO'] === '') $erros[] = P::L('Fonte que exige cadastro: informe o endereço do cadastro.', 'Source requires registration: enter the registration address.', 'La fuente exige registro: informe la dirección del registro.');
            if ($v['ATIVA'] && $v['LEITOR'] !== 'INLABS') $erros[] = P::L('Só fonte com leitor pronto (INLABS) pode ficar ativa.', 'Only a source with a ready reader (INLABS) can be active.', 'Solo una fuente con lector listo (INLABS) puede quedar activa.');
            if (!$atual) {
                $codigo = strtoupper($t('codigo', 40));
                if (!preg_match('/^[A-Z0-9_]{2,40}$/', $codigo)) $erros[] = P::L('Código: 2 a 40 letras maiúsculas, números ou _.', 'Code: 2 to 40 capital letters, digits or _.', 'Código: 2 a 40 letras mayúsculas, números o _.');
                elseif ($selLeg('lei_monitor_fonte', ['CODIGO' => $codigo])) $erros[] = P::L('Já existe fonte com este código.', 'A source with this code already exists.', 'Ya existe una fuente con este código.');
                $v['CODIGO'] = $codigo;
            }
            if ($erros) $json(['ok' => false, 'message' => implode(' ', $erros)], 422);
            $senha = (string)($_POST['senha'] ?? '');
            $det = $v; $det['senha'] = 'mantida';
            if (!empty($_POST['remover_senha'])) { $v['SENHA_CIFRADA'] = ''; $det['senha'] = 'removida'; }
            elseif ($senha !== '') { $v['SENHA_CIFRADA'] = LeiMonitorFontes::cifrar($senha, $env); $det['senha'] = 'alterada'; }
            foreach (['UF', 'CADASTRADO_EM', 'VALIDADE_SENHA'] as $k) if ($v[$k] === null) { if ($atual) $v[$k] = null; else unset($v[$k]); }
            if ($atual) P::upd('lei_monitor_fonte', ['CODFONTE' => $id], $v, $leg);
            else { P::ins('lei_monitor_fonte', $v, $leg); $id = (int)($selLeg('lei_monitor_fonte', ['CODIGO' => $v['CODIGO']])[0]['CODFONTE'] ?? 0); }
            $audit($atual ? 'ALTERAR' : 'INCLUIR', 'SUCESSO', $id, $det);
            $json(['ok' => true, 'message' => P::L('Fonte salva.', 'Source saved.', 'Fuente guardada.'), 'recarregar' => true]);
        }
        if ($acao === 'excluir') {
            $atual = $linha($id);
            if (!$atual) $json(['ok' => false, 'message' => P::L('Fonte não encontrada.', 'Source not found.', 'Fuente no encontrada.')], 404);
            if ((string)$atual['CODIGO'] === 'DOU_INLABS') $json(['ok' => false, 'message' => P::L('O DOU (INLABS) é usado pelo serviço diário: desative em vez de excluir.', 'The DOU (INLABS) is used by the daily service: deactivate it instead.', 'El DOU (INLABS) lo usa el servicio diario: desactívelo en lugar de eliminar.')], 422);
            P::del('lei_monitor_fonte', ['CODFONTE' => $id], $leg);
            $audit('EXCLUIR', 'SUCESSO', $id, ['codigo' => (string)$atual['CODIGO'], 'nome' => (string)$atual['NOME']]);
            $json(['ok' => true, 'message' => P::L('Fonte excluída.', 'Source deleted.', 'Fuente eliminada.'), 'recarregar' => true]);
        }
        if ($acao === 'testar') {
            $atual = $linha($id);
            if (!$atual) $json(['ok' => false, 'message' => P::L('Salve a fonte antes de testar.', 'Save the source before testing.', 'Guarde la fuente antes de probar.')], 422);
            if ((string)$atual['LEITOR'] !== 'INLABS') $json(['ok' => false, 'message' => P::L('O teste de acesso existe só para o INLABS por enquanto.', 'Access test is only available for INLABS for now.', 'La prueba de acceso existe solo para INLABS por ahora.')], 422);
            $usuario = trim((string)($_POST['usuario'] ?? '')) ?: (string)$atual['USUARIO'];
            $senha = (string)($_POST['senha'] ?? '') ?: LeiMonitorFontes::decifrar((string)($atual['SENHA_CIFRADA'] ?? ''), $env);
            if ($usuario === '' || $senha === '') $json(['ok' => false, 'message' => P::L('Informe usuário e senha (ou salve-os antes).', 'Enter user and password (or save them first).', 'Informe usuario y contraseña (o guárdelos antes).')], 422);
            try { (new LeiMonitorInlabs($usuario, $senha, dirname(__DIR__) . '/storage/runtime/lei-monitor'))->testar(); $res = 'OK: ' . P::L('login aceito pelo INLABS', 'login accepted by INLABS', 'login aceptado por INLABS'); }
            catch (Throwable $e) { $res = P::L('FALHOU: ', 'FAILED: ', 'FALLÓ: ') . mb_substr($e->getMessage(), 0, 400); }
            P::upd('lei_monitor_fonte', ['CODFONTE' => $id], ['ULTIMO_TESTE_EM' => date('Y-m-d H:i:s'), 'ULTIMO_TESTE_RESULTADO' => mb_substr($res, 0, 500)], $leg);
            $audit('TESTAR', str_starts_with($res, 'OK') ? 'SUCESSO' : 'ERRO', $id, ['codigo' => (string)$atual['CODIGO'], 'resultado' => $res]);
            $json(['ok' => str_starts_with($res, 'OK'), 'message' => $res, 'recarregar' => true]);
        }
        $json(['ok' => false, 'message' => P::L('Ação inválida.', 'Invalid action.', 'Acción inválida.')], 400);
    } catch (Throwable $e) {
        error_log('manutencaolegal_lei_monitor_fontes: ' . $e->getMessage());
        $json(['ok' => false, 'message' => P::L('Não foi possível concluir: ', 'Could not complete: ', 'No se pudo concluir: ') . mb_substr($e->getMessage(), 0, 300)], 500);
    }
}

$fontes = $instalada ? $selLeg('vw_lei_monitor_fonte') : [];
usort($fontes, static fn($a, $b) => [(int)$b['ATIVA'], (string)$a['AMBITO'] !== 'Federal', (string)$a['NOME']] <=> [(int)$a['ATIVA'], (string)$b['AMBITO'] !== 'Federal', (string)$b['NOME']]);
session_write_close();
$fmt = static fn(?string $d): string => $d && ($t = strtotime($d)) ? date(P::$idioma === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i', $t) : '';
$link = static fn(string $u): string => $u === '' ? '' : '<a href="' . P::e($u) . '" data-popup-url="' . P::e(preg_replace('#^https?://(www\.)?#i', '', rtrim($u, '/'))) . '">' . P::e(preg_replace('#^https?://(www\.)?#i', '', rtrim($u, '/'))) . ' <i class="bi bi-box-arrow-up-right"></i></a>';
P::cabecalho(P::L('Fontes de acompanhamento das leis', 'Law monitoring sources', 'Fuentes de seguimiento de leyes'), 'bi-broadcast', 'manutencaolegal_lei_monitor_fontes',
    '.lf-form .form-label{margin-bottom:0;font-size:12px}.lf-form .form-control,.lf-form .form-select{font-size:12px}.lf-ok{color:#1f6b40}.lf-falta{color:#a5281b}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Órgãos e canais que o serviço diário consulta para saber se uma lei mudou, foi revogada ou se saiu norma nova. Em "Endereço do cadastro" fica o link onde se cria a conta no órgão; crie a conta lá e informe aqui o usuário e a senha (a senha fica cifrada e nunca é mostrada). Só fontes com leitor pronto podem ficar ativas.', 'Agencies and channels the daily service checks to know whether a law changed, was revoked or a new rule was issued. "Registration address" is the link where the account is created at the agency; create it there and enter the user and password here (the password is encrypted and never shown). Only sources with a ready reader can be active.', 'Órganos y canales que el servicio diario consulta para saber si una ley cambió, fue derogada o salió una norma nueva. En "Dirección del registro" está el enlace donde se crea la cuenta en el órgano; créela allí e informe aquí el usuario y la contraseña (la contraseña queda cifrada y nunca se muestra). Solo fuentes con lector listo pueden quedar activas.')) ?></p>
<?php if (!$instalada): ?><div class="alert alert-warning py-2"><?= P::e(P::L('Falta aplicar a migração 481 (scripts\aplicar-migracao-481-lei-monitor.php).', 'Migration 481 is not applied yet.', 'Falta aplicar la migración 481.')) ?></div><?php endif; ?>
<div id="lfMsg" role="status"></div>
<div class="modal fade" id="lfModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form id="lfForm" class="modal-content lf-form" autocomplete="off">
  <div class="modal-header py-2"><h5 class="modal-title"><i class="bi bi-broadcast me-1"></i><span id="lfTitulo"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= P::e(P::L('Fechar', 'Close', 'Cerrar')) ?>"></button></div>
  <div class="modal-body">
  <input type="hidden" name="csrf" value="<?= P::e($csrf) ?>"><input type="hidden" name="id" value="0">
  <div id="lfModalMsg" role="status"></div>
  <div class="row g-2">
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Código', 'Code', 'Código')) ?></label><input class="form-control form-control-sm" name="codigo" maxlength="40" data-sem-memoria></div>
    <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Nome da fonte', 'Source name', 'Nombre de la fuente')) ?></label><input class="form-control form-control-sm" name="nome" maxlength="150" required data-sem-memoria></div>
    <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Órgão', 'Agency', 'Órgano')) ?></label><input class="form-control form-control-sm" name="orgao" maxlength="200" data-sem-memoria></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Âmbito', 'Scope', 'Ámbito')) ?></label><input class="form-control form-control-sm" name="ambito" maxlength="100" placeholder="Federal / Estadual - São Paulo" data-sem-memoria></div>
    <div class="col-md-1"><label class="form-label">UF</label><select class="form-select form-select-sm" name="uf"><option value=""></option><?php foreach ($UFS as $u): ?><option><?= $u ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Site', 'Site', 'Sitio')) ?></label><input class="form-control form-control-sm" name="url_site" maxlength="400" placeholder="https://" data-sem-memoria></div>
    <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Endereço do cadastro (onde criar a conta)', 'Registration address (where to create the account)', 'Dirección del registro (donde crear la cuenta)')) ?></label><input class="form-control form-control-sm" name="url_cadastro" maxlength="400" placeholder="https://inlabs.in.gov.br/" data-sem-memoria></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Tipo de acesso', 'Access type', 'Tipo de acceso')) ?></label><select class="form-select form-select-sm" name="tipo_acesso"><?= P::opcoes($TIPOS, 'PAGINA') ?></select></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Leitor', 'Reader', 'Lector')) ?></label><select class="form-select form-select-sm" name="leitor"><?= P::opcoes($LEITORES, 'A_DESENVOLVER') ?></select></div>
    <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Usuário / e-mail do cadastro', 'Registration user / e-mail', 'Usuario / e-mail del registro')) ?></label><input class="form-control form-control-sm" name="usuario" maxlength="200" autocomplete="off" data-sem-memoria></div>
    <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Senha do cadastro', 'Registration password', 'Contraseña del registro')) ?></label><input class="form-control form-control-sm" type="password" name="senha" autocomplete="new-password" data-sem-memoria>
      <div class="form-check small mt-1" id="lfRemover" hidden><input class="form-check-input" type="checkbox" name="remover_senha" value="1" id="lfRemoverSenha"><label class="form-check-label" for="lfRemoverSenha"><?= P::e(P::L('Remover a senha gravada', 'Remove the stored password', 'Quitar la contraseña grabada')) ?></label></div></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Responsável pelo cadastro', 'Registration owner', 'Responsable del registro')) ?></label><input class="form-control form-control-sm" name="responsavel" maxlength="150" data-sem-memoria></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Cadastrado em', 'Registered on', 'Registrado el')) ?></label><input class="form-control form-control-sm" type="date" name="cadastrado_em"></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Validade da senha', 'Password valid until', 'Validez de la contraseña')) ?></label><input class="form-control form-control-sm" type="date" name="validade_senha"></div>
    <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Seções lidas', 'Sections read', 'Secciones leídas')) ?></label><input class="form-control form-control-sm" name="secoes" maxlength="100" placeholder="DO1,DO1E" data-sem-memoria></div>
    <div class="col-md-1"><label class="form-label"><?= P::e(P::L('Dias', 'Days', 'Días')) ?></label><input class="form-control form-control-sm" type="number" name="dias_leitura" min="1" max="120" value="2"></div>
    <div class="col-md-3 d-flex align-items-end gap-3 small">
      <label><input type="checkbox" class="form-check-input me-1" name="requer_cadastro" value="1"><?= P::e(P::L('Exige cadastro', 'Requires registration', 'Exige registro')) ?></label>
      <label><input type="checkbox" class="form-check-input me-1" name="ativa" value="1"><?= P::e(P::L('Ativa (lida pelo serviço)', 'Active (read by the service)', 'Activa (leída por el servicio)')) ?></label></div>
    <div class="col-md-6"><label class="form-label"><?= P::e(P::L('Observação', 'Note', 'Observación')) ?></label><input class="form-control form-control-sm" name="observacao" maxlength="1000" data-sem-memoria></div>
  </div></div>
  <div class="modal-footer py-2">
    <button class="btn btn-sm btn-outline-info me-auto" type="button" data-lf-testar-form><i class="bi bi-plug me-1"></i><?= P::e(P::L('Testar acesso', 'Test access', 'Probar acceso')) ?></button>
    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal"><?= P::e(P::L('Fechar', 'Close', 'Cerrar')) ?></button>
    <button class="btn btn-sm btn-success" type="submit"><i class="bi bi-check2 me-1"></i><?= P::e(P::L('Salvar', 'Save', 'Guardar')) ?></button>
  </div></form></div></div>
<?php
$rows = []; $mapa = [];
foreach ($fontes as $f) {
    $id = (int)$f['CODFONTE'];
    $mapa[$id] = ['id' => $id, 'codigo' => (string)$f['CODIGO'], 'nome' => (string)$f['NOME'], 'orgao' => (string)$f['ORGAO'], 'ambito' => (string)$f['AMBITO'], 'uf' => (string)$f['UF'],
        'url_site' => (string)$f['URL_SITE'], 'url_cadastro' => (string)$f['URL_CADASTRO'], 'requer_cadastro' => (int)$f['REQUER_CADASTRO'], 'tipo_acesso' => (string)$f['TIPO_ACESSO'],
        'leitor' => (string)$f['LEITOR'], 'usuario' => (string)$f['USUARIO'], 'tem_senha' => (int)$f['TEM_SENHA'], 'responsavel' => (string)$f['RESPONSAVEL_CADASTRO'],
        'cadastrado_em' => substr((string)$f['CADASTRADO_EM'], 0, 10), 'validade_senha' => substr((string)$f['VALIDADE_SENHA'], 0, 10), 'secoes' => (string)$f['SECOES'],
        'dias_leitura' => (int)$f['DIAS_LEITURA'], 'ativa' => (int)$f['ATIVA'], 'observacao' => (string)$f['OBSERVACAO']];
    $cred = !(int)$f['REQUER_CADASTRO'] ? ['—', ''] : ((string)$f['USUARIO'] !== '' && (int)$f['TEM_SENHA'] ? [P::L('Cadastradas', 'Registered', 'Registradas'), 'lf-ok'] : [P::L('Faltam', 'Missing', 'Faltan'), 'lf-falta']);
    $venc = (string)$f['VALIDADE_SENHA'] !== '' && substr((string)$f['VALIDADE_SENHA'], 0, 10) < date('Y-m-d');
    $acoes = '<button type="button" data-linha-acao="editar" data-lf-id="' . $id . '"></button><button type="button" data-linha-acao="testar" data-lf-id="' . $id . '"></button><button type="button" data-linha-acao="excluir" data-lf-id="' . $id . '"></button>';
    $ativa = (int)$f['ATIVA'] ? P::L('Sim', 'Yes', 'Sí') : P::L('Não', 'No', 'No');
    $rows[] = ['cells' => [
        'NOME' => ['text' => (string)$f['NOME'], 'html' => P::e($f['NOME']) . greenPortalGridLocalLinha($acoes), 'title' => (string)$f['OBSERVACAO']],
        'ORGAO' => ['text' => (string)$f['ORGAO'], 'title' => (string)$f['ORGAO']],
        'AMBITO' => ['text' => (string)$f['AMBITO']],
        'CADASTRO' => ['text' => (string)$f['URL_CADASTRO'], 'html' => (string)$f['URL_CADASTRO'] !== '' ? $link((string)$f['URL_CADASTRO']) : '<span class="text-muted">' . P::e(P::L('não exige', 'not required', 'no exige')) . '</span>'],
        'SITE' => ['text' => (string)$f['URL_SITE'], 'html' => $link((string)$f['URL_SITE'])],
        'CREDENCIAIS' => ['text' => $cred[0] . ($venc ? ' · ' . P::L('senha vencida', 'password expired', 'contraseña vencida') : ''), 'html' => '<span class="' . $cred[1] . '">' . P::e($cred[0]) . '</span>' . ($venc ? ' <span class="badge text-bg-warning">' . P::e(P::L('senha vencida', 'password expired', 'contraseña vencida')) . '</span>' : '')],
        'LEITOR' => ['text' => $LEITORES[(string)$f['LEITOR']] ?? (string)$f['LEITOR']],
        'ATIVA' => ['text' => $ativa, 'html' => '<span class="badge text-bg-' . ((int)$f['ATIVA'] ? 'success' : 'secondary') . '">' . P::e($ativa) . '</span>'],
        'LEITURA' => ['text' => trim($fmt($f['ULTIMA_LEITURA_EM']) . ' ' . (string)$f['ULTIMO_RESULTADO']), 'sort' => (string)$f['ULTIMA_LEITURA_EM'], 'title' => (string)$f['ULTIMO_RESULTADO'],
            'html' => P::e($fmt($f['ULTIMA_LEITURA_EM'])) . ((string)$f['ULTIMO_RESULTADO'] !== '' ? ' <span class="text-muted">· ' . P::e(mb_substr((string)$f['ULTIMO_RESULTADO'], 0, 60)) . '</span>' : '')],
        'TESTE' => ['text' => trim($fmt($f['ULTIMO_TESTE_EM']) . ' ' . (string)$f['ULTIMO_TESTE_RESULTADO']), 'sort' => (string)$f['ULTIMO_TESTE_EM'], 'title' => (string)$f['ULTIMO_TESTE_RESULTADO']],
    ]];
}
$btn = static fn(string $acao, string $icone, string $cor, string $tit) => '<button type="button" class="btn btn-sm btn-outline-' . $cor . ' grid-crud-button" data-grid-acao-linha="' . $acao . '" disabled title="' . P::e($tit) . '" aria-label="' . P::e($tit) . '"><i class="bi ' . $icone . '"></i></button>';
P::grid([
    'transaction' => 'LEGISLACAO_MONITOR_FONTES', 'fragment_class' => 'lf-grid', 'id' => 'leiFontesGrid',
    'columns' => [
        'ATIVA' => ['label' => P::L('Ativa', 'Active', 'Activa'), 'filter' => 'select', 'width' => '70px'],
        'NOME' => ['label' => P::L('Fonte', 'Source', 'Fuente')], 'ORGAO' => ['label' => P::L('Órgão', 'Agency', 'Órgano')],
        'AMBITO' => ['label' => P::L('Âmbito', 'Scope', 'Ámbito'), 'filter' => 'select', 'width' => '150px'],
        'CADASTRO' => ['label' => P::L('Endereço do cadastro', 'Registration address', 'Dirección del registro')], 'SITE' => ['label' => P::L('Site', 'Site', 'Sitio')],
        'CREDENCIAIS' => ['label' => P::L('Credenciais', 'Credentials', 'Credenciales'), 'filter' => 'select', 'width' => '120px'],
        'LEITOR' => ['label' => P::L('Leitor', 'Reader', 'Lector'), 'filter' => 'select', 'width' => '120px'],
        'LEITURA' => ['label' => P::L('Última leitura', 'Last reading', 'Última lectura'), 'filter' => 'none'],
        'TESTE' => ['label' => P::L('Último teste', 'Last test', 'Última prueba'), 'filter' => 'none'],
    ],
    'rows' => $rows, 'buttons' => ['columns' => true], 'double_click_action' => 'editar',
    'extras' => '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" data-lf-novo title="' . P::e(P::L('Nova fonte', 'New source', 'Nueva fuente')) . '"><i class="bi bi-plus-lg"></i></button>'
        . $btn('editar', 'bi-pencil', 'primary', P::L('Alterar a fonte selecionada', 'Edit the selected source', 'Modificar la fuente seleccionada'))
        . $btn('testar', 'bi-plug', 'info', P::L('Testar acesso (login no órgão)', 'Test access (login at the agency)', 'Probar acceso (login en el órgano)'))
        . $btn('excluir', 'bi-trash', 'danger', P::L('Excluir a fonte selecionada', 'Delete the selected source', 'Eliminar la fuente seleccionada')),
    'empty' => P::L('Nenhuma fonte cadastrada.', 'No source registered.', 'Ninguna fuente registrada.'),
]);
$T = ['nova' => P::L('Nova fonte', 'New source', 'Nueva fuente'), 'alterar' => P::L('Alterar fonte', 'Edit source', 'Modificar fuente'),
    'gravada' => P::L('•••••• (gravada — em branco mantém)', '•••••• (stored — blank keeps it)', '•••••• (grabada — en blanco mantiene)'), 'sem' => P::L('sem senha gravada', 'no stored password', 'sin contraseña grabada'),
    'excluir' => P::L('Excluir esta fonte?', 'Delete this source?', '¿Eliminar esta fuente?'), 'aguarde' => P::L('Aguarde…', 'Please wait…', 'Espere…'),
    'falha' => P::L('Falha de comunicação com o servidor.', 'Communication failure with the server.', 'Falla de comunicación con el servidor.')];
?>
<script>
document.addEventListener('DOMContentLoaded', function () {

  // 10/12: links externos (DOU, sites dos órgãos) abrem no popup do portal, como as demais telas; fora do portal, nova aba
  document.addEventListener('click', function (ev) {
    var l = ev.target.closest('a[data-popup-url]'); if (!l) return;
    ev.preventDefault();
    var host = window.top || window, url = l.href, titulo = l.getAttribute('data-popup-url') || l.textContent.trim();
    if (host.GreenPortalPopups && host.jQuery) {
      var frame = host.jQuery('<iframe>', { title: titulo, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url);
      var op = { id: 'lmPop' + Date.now(), titulo: titulo, conteudo: frame, amplo: true, redimensionavel: true };
      if (typeof host.GreenPortalPopups.transacaoIndependente === 'function') host.GreenPortalPopups.transacaoIndependente(op); else host.GreenPortalPopups.transacao(op);
    } else window.open(url, '_blank', 'noopener');
  });
  var F = <?= json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, T = <?= json_encode($T, JSON_UNESCAPED_UNICODE) ?>, csrf = <?= json_encode($csrf) ?>;
  var form = document.getElementById('lfForm'), modalEl = document.getElementById('lfModal'), msg = document.getElementById('lfMsg'), mmsg = document.getElementById('lfModalMsg');
  function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl); }
  function aberto() { return modalEl.classList.contains('show'); }
  function aviso(t, ok) { var el = aberto() ? mmsg : msg; el.className = 'alert py-2 ' + (ok === null ? 'alert-secondary' : ok ? 'alert-success' : 'alert-danger'); el.textContent = t; el.scrollIntoView({ block: 'nearest' }); }
  function enviar(dados) {
    var d = new FormData(); d.append('csrf', csrf); Object.keys(dados).forEach(function (k) { d.append(k, dados[k]); });
    aviso(T.aguarde, null);
    fetch(window.location.pathname, { method: 'POST', body: d, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: T.falha }; }); })
      .then(function (j) { aviso(j.message || '', !!j.ok); if (j.recarregar && j.ok) setTimeout(function () { window.location.reload(); }, 900); })
      .catch(function () { aviso(T.falha, false); });
  }
  function abrir(f) {
    form.reset(); mmsg.className = ''; mmsg.textContent = '';
    document.getElementById('lfTitulo').textContent = f ? T.alterar + ' · ' + f.codigo : T.nova;
    form.elements.id.value = f ? f.id : 0; form.elements.codigo.readOnly = !!f;
    if (f) ['codigo', 'nome', 'orgao', 'ambito', 'uf', 'url_site', 'url_cadastro', 'tipo_acesso', 'leitor', 'usuario', 'responsavel', 'cadastrado_em', 'validade_senha', 'secoes', 'dias_leitura', 'observacao']
      .forEach(function (k) { if (form.elements[k]) form.elements[k].value = f[k] == null ? '' : f[k]; });
    form.elements.requer_cadastro.checked = !!(f && f.requer_cadastro); form.elements.ativa.checked = !!(f && f.ativa);
    form.elements.senha.placeholder = f && f.tem_senha ? T.gravada : T.sem;
    document.getElementById('lfRemover').hidden = !(f && f.tem_senha);
    document.querySelector('[data-lf-testar-form]').hidden = !(f && f.leitor === 'INLABS');
    modal().show();
  }
  modalEl.addEventListener('shown.bs.modal', function () { form.elements.nome.focus(); });
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-lf-novo]')) return abrir(null);
    if (ev.target.closest('[data-lf-testar-form]')) return enviar({ acao: 'testar', id: form.elements.id.value, usuario: form.elements.usuario.value, senha: form.elements.senha.value });
    var b = ev.target.closest('[data-linha-acao][data-lf-id]'); if (!b) return;
    var f = F[b.getAttribute('data-lf-id')], acao = b.getAttribute('data-linha-acao'); if (!f) return;
    if (acao === 'editar') return abrir(f);
    if (acao === 'testar') return enviar({ acao: 'testar', id: f.id, usuario: '', senha: '' });
    if (acao === 'excluir') window.GPDialogo.confirmar(T.excluir + ' ' + f.nome, function () { enviar({ acao: 'excluir', id: f.id }); });
  });
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var d = { acao: 'salvar' }; new FormData(form).forEach(function (v, k) { if (k !== 'csrf') d[k] = v; });
    enviar(d);
  });
});
</script>
<?php P::rodape(); ?>
