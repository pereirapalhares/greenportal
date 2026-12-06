<?php
declare(strict_types=1);

/*
 * Segurança › Validade dos usuários (Revisão G item 9; migração 421, 26/11/2026).
 * Monitora se cada usuário ativo continua na empresa: sem acesso há mais de N dias (padrão 90) e, se ligada, a confirmação periódica
 * (a cada N dias). O gestor confirma ("continua na empresa") ou o ADMINISTRADOR / ADM DA EMPRESA inativa. O ADMINISTRADOR e o
 * ADM DA EMPRESA veem todos e recebem a pendência "Usuários a revisar"; os demais veem a própria equipe (subordinados).
 * Permissão: menu VALIDADE_USUARIOS (visualizar; editar = confirmar e configurar). Regras em classes/UsuarioValidade.php.
 * Leitura por sp_crud_select; gravação por sp_crud_insert / sp_crud_update (usuarios.ativo = 0 ao inativar).
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/UsuarioValidade.php';
require_once dirname(__DIR__) . '/classes/PainelLateralService.php';
use PaginaSimples as P;

P::abrir('VALIDADE_USUARIOS');
if (!P::existe('usuario_validade')) P::sair(503, P::L('Validade dos usuários ainda não instalada nesta empresa (migração 421).', 'User validity is not installed yet (migration 421).', 'Validez de usuarios aún no instalada (migración 421).'));
$csrf = P::csrf('validade_usuarios_csrf');
$perfil = strtoupper((string)preg_replace('/[\s_-]+/', ' ', (string)($_SESSION['usuario']['codigo_perfil'] ?? '')));
$adm = in_array($perfil, ['ADMINISTRADOR', 'ADM DA EMPRESA', 'ADM EMPRESA'], true);
$equipe = $adm ? null : array_keys((new PainelLateralService(P::$pdo, P::$uid))->equipe());
$cfg = UsuarioValidade::config(P::$pdo);
$msg = ''; $erros = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    P::conferirCsrf('validade_usuarios_csrf');
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'config') {
        if (!$adm || !P::pode('editar')) P::sair(403, P::L('Só o ADM da empresa muda as regras.', 'Only the company admin changes the rules.', 'Solo el ADM de la empresa cambia las reglas.'));
        foreach (['USUARIO_DIAS_SEM_ACESSO' => [15, 730], 'USUARIO_REVALIDAR_DIAS' => [0, 730]] as $k => [$min, $max]) {
            $v = max($min, min($max, (int)($_POST[$k] ?? $cfg[$k])));
            if (P::sel('portal_config', ['CHAVE' => $k], 1)) P::upd('portal_config', ['CHAVE' => $k], ['VALOR' => (string)$v, 'CODUSUARIO' => P::$uid ?: null]);
            else P::ins('portal_config', ['CHAVE' => $k, 'VALOR' => (string)$v, 'CODUSUARIO' => P::$uid ?: null]);
        }
        $cfg = UsuarioValidade::config(P::$pdo);
        $msg = P::L('Regras gravadas.', 'Rules saved.', 'Reglas guardadas.');
    } elseif (in_array($acao, ['confirmar', 'inativar'], true)) {
        if (!P::pode('editar')) P::sair(403, P::L('Seu perfil só consulta.', 'Your profile can only view.', 'Su perfil solo consulta.'));
        if ($acao === 'inativar' && !$adm) P::sair(403, P::L('Só o ADM da empresa inativa usuários.', 'Only the company admin deactivates users.', 'Solo el ADM de la empresa inactiva usuarios.'));
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $obs = mb_substr(trim((string)($_POST['obs'] ?? '')), 0, 500) ?: null;
        $n = 0;
        foreach ($ids as $id) {
            if ($id === P::$uid && $acao === 'inativar') { $erros[] = P::L('Você não pode inativar o próprio usuário.', 'You cannot deactivate yourself.', 'No puede inactivarse a sí mismo.'); continue; }
            if ($equipe !== null && !in_array($id, $equipe, true)) continue;
            if ($acao === 'inativar') P::upd('usuarios', ['codusuario' => $id], ['ativo' => 0]);
            P::ins('usuario_validade', ['CODUSUARIO' => $id, 'SITUACAO' => $acao === 'inativar' ? 'INATIVADO' : 'CONFIRMADO', 'OBS' => $obs, 'CODUSUARIO_GESTOR' => P::$uid ?: null]);
            $n++;
        }
        AuditService::record(P::$pdo, 'seguranca_validade_usuarios', strtoupper($acao), 'SUCESSO', 'usuario_validade', null, ['usuarios' => $ids, 'qtd' => $n]);
        $msg = sprintf($acao === 'inativar' ? P::L('%d usuário(s) inativado(s).', '%d user(s) deactivated.', '%d usuario(s) inactivado(s).') : P::L('%d usuário(s) confirmado(s) como válido(s).', '%d user(s) confirmed as valid.', '%d usuario(s) confirmado(s).'), $n);
    }
}
$usuarios = UsuarioValidade::lista(P::$pdo, $cfg);
if ($equipe !== null) $usuarios = array_values(array_filter($usuarios, static fn($u) => in_array((int)$u['CODUSUARIO'], $equipe, true)));
$mostrar = (string)($_GET['mostrar'] ?? 'revisar');
$revisar = array_filter($usuarios, static fn($u) => $u['MOTIVO'] !== null);
$lista = $mostrar === 'todos' ? array_filter($usuarios, static fn($u) => (int)$u['ATIVO'] === 1) : $revisar;
usort($lista, static fn($a, $b) => [-(int)($a['DIAS_SEM_ACESSO'] ?? 99999), (string)$a['NOME']] <=> [-(int)($b['DIAS_SEM_ACESSO'] ?? 99999), (string)$b['NOME']]);
$nomes = [];
foreach ($usuarios as $u) $nomes[(int)$u['CODUSUARIO']] = (string)$u['NOME'];
session_write_close();
$fmt = static fn(?string $d): string => $d && ($t = strtotime($d)) ? date(P::$idioma === 'en' ? 'm/d/Y' : 'd/m/Y', $t) : '—';
$rotulo = static function (?array $m): string {
    if ($m === null) return '<span class="badge text-bg-success">' . P::e(P::L('Em dia', 'Up to date', 'Al día')) . '</span>';
    return match ($m['tipo']) {
        'SEM_ACESSO' => '<span class="badge text-bg-danger">' . P::e($m['dias'] === null ? P::L('Nunca entrou', 'Never logged in', 'Nunca ingresó') : sprintf(P::L('Sem acesso há %d dias', 'No access for %d days', 'Sin acceso hace %d días'), $m['dias'])) . '</span>',
        'NUNCA_CONFIRMADO' => '<span class="badge text-bg-warning">' . P::e(P::L('Nunca confirmado', 'Never confirmed', 'Nunca confirmado')) . '</span>',
        default => '<span class="badge text-bg-warning">' . P::e(sprintf(P::L('Confirmação vencida (%d dias)', 'Confirmation expired (%d days)', 'Confirmación vencida (%d días)'), (int)$m['dias'])) . '</span>',
    };
};
P::cabecalho(P::L('Validade dos usuários', 'User validity', 'Validez de los usuarios'), 'bi-person-check', 'seguranca_validade_usuarios');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('Garante que a lista de usuários ativos está atualizada: quem não entra há muito tempo (ou não teve a confirmação periódica) aparece aqui. Confirme quem continua na empresa ou inative quem saiu. Nada é enviado por e-mail.', 'Keeps the active users list up to date: who has not logged in for a long time (or lacks the periodic confirmation) shows here. Confirm who is still in the company or deactivate who left. No e-mail is sent.', 'Mantiene actualizada la lista de usuarios activos: quien no ingresa hace mucho (o no tuvo la confirmación periódica) aparece aquí. Confirme o inactive. No se envía correo.')) ?></p>
<?php if ($msg !== ''): ?><div class="alert alert-success py-2"><?= P::e($msg) ?></div><?php endif; foreach ($erros as $er): ?><div class="alert alert-danger py-1 mb-1"><?= P::e($er) ?></div><?php endforeach; ?>
<?php if ($adm): ?><form method="post" class="card mb-2"><div class="card-body py-2 d-flex flex-wrap gap-3 align-items-end"><input type="hidden" name="csrf" value="<?= P::e($csrf) ?>"><input type="hidden" name="acao" value="config">
<label class="small"><?= P::e(P::L('Revisar quem não entra há mais de (dias)', 'Review who has not logged in for more than (days)', 'Revisar quien no ingresa hace más de (días)')) ?><input type="number" min="15" max="730" class="form-control form-control-sm" name="USUARIO_DIAS_SEM_ACESSO" value="<?= (int)$cfg['USUARIO_DIAS_SEM_ACESSO'] ?>"<?= P::pode('editar') ? '' : ' disabled' ?> data-sem-memoria></label>
<label class="small"><?= P::e(P::L('Confirmação periódica de todos a cada (dias; 0 = desligada)', 'Periodic confirmation of everyone every (days; 0 = off)', 'Confirmación periódica de todos cada (días; 0 = apagada)')) ?><input type="number" min="0" max="730" class="form-control form-control-sm" name="USUARIO_REVALIDAR_DIAS" value="<?= (int)$cfg['USUARIO_REVALIDAR_DIAS'] ?>"<?= P::pode('editar') ? '' : ' disabled' ?> data-sem-memoria></label>
<?php if (P::pode('editar')): ?><button class="btn btn-sm btn-outline-success" type="submit"><?= P::e(P::L('Gravar regras', 'Save rules', 'Guardar reglas')) ?></button><?php endif; ?></div></form><?php endif; ?>
<div class="mb-2 small"><a href="?mostrar=revisar" class="btn btn-sm <?= $mostrar !== 'todos' ? 'btn-primary' : 'btn-outline-primary' ?>"><?= P::e(P::L('A revisar', 'To review', 'A revisar')) ?> (<?= count($revisar) ?>)</a> <a href="?mostrar=todos" class="btn btn-sm <?= $mostrar === 'todos' ? 'btn-primary' : 'btn-outline-primary' ?>"><?= P::e(P::L('Todos os ativos', 'All active', 'Todos los activos')) ?></a></div>
<form method="post" id="vuForm"><input type="hidden" name="csrf" value="<?= P::e($csrf) ?>"><input type="hidden" name="acao" id="vuAcao">
<?php
// 06/12/2026: grid padrão do portal; marque as linhas (caixa à direita; a do cabeçalho marca a página) e use Confirmar / Inativar na barra
$rowsVu = [];
foreach ($lista as $u) {
    $m = $u['MOTIVO'];
    $sitTx = $m === null ? P::L('Em dia', 'Up to date', 'Al día') : trim(strip_tags($rotulo($m)));
    $conf = $fmt($u['CONFIRMADO_EM'] ?? null) . (!empty($u['CONFIRMADO_POR']) ? ' · ' . ($nomes[(int)$u['CONFIRMADO_POR']] ?? '') : '');
    $rowsVu[] = ['cells' => [
        'USUARIO' => ['text' => $u['NOME'] . ' ' . $u['USERID'], 'html' => P::e($u['NOME']) . '<div class="small text-muted">' . P::e($u['USERID']) . '</div>'],
        'PERFIL' => ['text' => (string)($u['PERFIL'] ?? '')],
        'SUPERIOR' => ['text' => (string)($nomes[(int)($u['CODUSUARIO_SUPERIOR'] ?? 0)] ?? '')],
        'ACESSO' => ['text' => $fmt($u['ULTIMO_ACESSO'] ?? null), 'sort' => (string)($u['ULTIMO_ACESSO'] ?? '')],
        'CONFIRMADO' => ['text' => $conf, 'sort' => (string)($u['CONFIRMADO_EM'] ?? '')],
        'SITUACAO' => ['text' => $sitTx, 'html' => $rotulo($m)],
    ], 'actions' => P::pode('editar') ? '<input type="checkbox" class="form-check-input" name="ids[]" value="' . (int)$u['CODUSUARIO'] . '" data-grid-marcar aria-label="' . P::e(P::L('Marcar', 'Mark', 'Marcar')) . '">' : ''];
}
$extrasVu = '';
if (P::pode('editar') && $lista) {
    $extrasVu = '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" data-vu-acao="confirmar" title="' . P::e(P::L('Confirmar os marcados: continuam na empresa', 'Confirm the marked: still in the company', 'Confirmar los marcados: siguen en la empresa')) . '"><i class="bi bi-person-check"></i></button>';
    if ($adm) $extrasVu .= '<button type="button" class="btn btn-sm btn-outline-danger grid-crud-button" data-vu-acao="inativar" title="' . P::e(P::L('Inativar os marcados', 'Deactivate the marked', 'Inactivar los marcados')) . '"><i class="bi bi-person-x"></i></button>';
}
P::grid([
    'transaction' => 'VALIDADE_USUARIOS', 'fragment_class' => 'vu-grid', 'id' => 'validadeUsuariosGrid',
    'columns' => [
        'USUARIO' => ['label' => P::L('Usuário', 'User', 'Usuario')], 'PERFIL' => ['label' => P::L('Perfil', 'Profile', 'Perfil'), 'filter' => 'select'],
        'SUPERIOR' => ['label' => P::L('Superior', 'Manager', 'Superior'), 'filter' => 'select'], 'ACESSO' => ['label' => P::L('Último acesso', 'Last access', 'Último acceso'), 'filter' => 'none', 'width' => '110px'],
        'CONFIRMADO' => ['label' => P::L('Confirmado em', 'Confirmed on', 'Confirmado el')], 'SITUACAO' => ['label' => P::L('Situação', 'Status', 'Situación'), 'filter' => 'select'],
    ],
    'rows' => $rowsVu, 'default_sort' => ['USUARIO', 'asc'], 'buttons' => ['columns' => true], 'extras' => $extrasVu,
    'actions_label' => P::pode('editar') ? P::L('Marcar os usuários desta página', 'Mark the users on this page', 'Marcar los usuarios de esta página') : '', 'select_all' => P::pode('editar'),
    'empty' => P::L('Nenhum usuário a revisar.', 'No user to review.', 'Ningún usuario a revisar.'),
]);
?>
<?php if (P::pode('editar') && $lista): ?><div class="d-flex flex-wrap gap-2 mt-2 align-items-center"><input class="form-control form-control-sm" style="max-width:360px" name="obs" maxlength="500" placeholder="<?= P::e(P::L('Observação (opcional, vai junto da confirmação ou inativação)', 'Note (optional, goes with the confirmation or deactivation)', 'Observación (opcional)')) ?>" data-sem-memoria></div><?php endif; ?></form>
<script>
document.addEventListener('click', function (ev) {
  var b = ev.target.closest('[data-vu-acao]'); if (!b) return;
  var n = document.querySelectorAll('#vuForm [name="ids[]"]:checked').length, acao = b.getAttribute('data-vu-acao');
  if (!n) { window.GPDialogo.aviso(<?= json_encode(P::L('Marque os usuários na caixa à direita da linha.', 'Mark the users in the box on the right of the row.', 'Marque los usuarios en la casilla a la derecha de la fila.'), JSON_UNESCAPED_UNICODE) ?>, 'aviso'); return; }
  var msg = (acao === 'inativar' ? <?= json_encode(P::L('Inativar {n} usuário(s)? Eles deixam de entrar no portal.', 'Deactivate {n} user(s)? They will no longer sign in.', '¿Inactivar {n} usuario(s)? Dejan de ingresar al portal.'), JSON_UNESCAPED_UNICODE) ?> : <?= json_encode(P::L('Confirmar que {n} usuário(s) continuam na empresa?', 'Confirm that {n} user(s) are still in the company?', '¿Confirmar que {n} usuario(s) siguen en la empresa?'), JSON_UNESCAPED_UNICODE) ?>).replace('{n}', n);
  window.GPDialogo.confirmar(msg, function () { document.getElementById('vuAcao').value = acao; document.getElementById('vuForm').submit(); });
});
</script>
<?php P::rodape(); ?>
