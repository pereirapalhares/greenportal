<?php
declare(strict_types=1);

/*
 * Home › Agenda: tela de eventos.php?modo=agenda (os itens vêm de $agendaItems, montados em eventos.php).
 * c454: padrão de grid do portal (components/grid_local.php + assets/js/grid-local.js) — barra de ícones e Ajuda, busca,
 * filtro e ordenação por coluna, paginação na barra, datas no formato do idioma com sinal de prazo, botão Abrir em popup.
 * c479: Abrir deixou de ser coluna — é um botão da barra (selecione a linha; duplo clique também abre) — e as células seguem o
 * formato dos campos do grid padrão (caixa com borda, uma linha, texto completo na dica); botão Colunas.
 * 29/11/2026 (Revisão G, item 14): botões Novo lembrete (avulso, do próprio usuário) e Excluir lembrete.
 */

require_once dirname(__DIR__) . '/components/grid_local.php';
// Situações gravadas como código (ATIVO, PENDENTE...): só o texto exibido segue o idioma.
$agendaStatus = static function (string $codigo) use ($labels): string {
    $mapa = ['ATIVO' => ['pt' => 'Agendado', 'en' => 'Scheduled', 'es' => 'Programado'], 'PENDENTE' => ['pt' => 'Pendente', 'en' => 'Pending', 'es' => 'Pendiente'], 'PROCESSANDO' => ['pt' => 'Processando', 'en' => 'Processing', 'es' => 'Procesando'], 'CONCLUIDO' => ['pt' => 'Concluído', 'en' => 'Completed', 'es' => 'Concluido'], 'CANCELADO' => ['pt' => 'Cancelado', 'en' => 'Cancelled', 'es' => 'Cancelado'], 'ATRASADO' => ['pt' => 'Atrasado', 'en' => 'Overdue', 'es' => 'Atrasado']];
    $chave = strtoupper(trim($codigo));
    return isset($mapa[$chave]) ? $labels($mapa[$chave]) : $codigo;
};
// Migração 345: concluir tarefa (só aparece com a procedure sp_tarefa_concluir no banco)
$podeConcluir = false;
try { $sc = $pdo->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_tarefa_concluir'"); $podeConcluir = (int)$sc->fetchColumn() > 0; $sc->closeCursor(); } catch (Throwable) { $podeConcluir = false; }
if (empty($_SESSION['tarefa_concluir_csrf'])) $_SESSION['tarefa_concluir_csrf'] = bin2hex(random_bytes(16));
$rotuloConcluir = $labels(['pt' => 'Concluir a tarefa selecionada (quem aprova o pilar recebe o aviso para conferir)', 'en' => 'Complete the selected task (the pillar approvers are notified)', 'es' => 'Concluir la tarea seleccionada (quien aprueba el pilar recibe el aviso)']);
$rotuloLembrete = $labels(['pt' => 'Novo lembrete na minha agenda', 'en' => 'New reminder in my agenda', 'es' => 'Nuevo recordatorio en mi agenda']);
$rotuloExcluirLembrete = $labels(['pt' => 'Excluir o lembrete selecionado (só os seus)', 'en' => 'Delete the selected reminder (yours only)', 'es' => 'Eliminar el recordatorio seleccionado (solo los suyos)']);
$rows = [];
foreach ($agendaItems as $item) {
    $d = $item['date'] ?? null;
    $texto = $d ? MinhasPendencias::formatar($d, !empty($item['time']) && $d->format('H:i') !== '00:00') : '';
    $rows[] = ['cells' => [
        'DATA' => ['text' => $texto, 'html' => greenPortalGridLocalPrazo($texto, MinhasPendencias::sinal($d)), 'sort' => $d ? $d->format('Y-m-d H:i:s') : '9999-12-31'],
        'TIPO' => ['text' => (string)$item['type']],
        'ACAO' => ['text' => (string)$item['title'], 'title' => (string)$item['title']],
        'DESCRICAO' => ['text' => (string)$item['description']],
        'STATUS' => ['text' => $agendaStatus((string)$item['status']), 'html' => $e($agendaStatus((string)$item['status']))
            . (!empty($item['codtarefa']) && $podeConcluir ? greenPortalGridLocalLinha('<button type="button" data-linha-acao="concluir" data-codtarefa="' . (int)$item['codtarefa'] . '"></button>') : '')
            . (!empty($item['lembrete']) ? greenPortalGridLocalLinha('<button type="button" data-linha-acao="excluir-lembrete" data-chave="' . $e($item['lembrete']) . '"></button>') : '')],
    ], 'open' => ['url' => (string)$item['url'], 'title' => (string)$item['type'] . ' - ' . (string)$item['title']]];
}
?><!doctype html>
<html lang="<?= $e($locale) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $e($agendaTitle) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>.home-agenda-grid-fragment th[data-column="DATA"]{width:140px}.home-agenda-grid-fragment th[data-column="TIPO"]{width:170px}.home-agenda-grid-fragment th[data-column="STATUS"]{width:120px}.home-agenda-grid-fragment th[data-column="ACAO"]{width:32%}</style>
</head>
<body data-transacao="home_agenda">
<?php greenPortalGridLocal([
    'transaction' => 'home_agenda', 'fragment_class' => 'home-agenda-grid-fragment', 'id' => 'homeAgendaGrid',
    'columns' => [
        'DATA' => ['label' => $labels(['pt' => 'Data', 'en' => 'Date', 'es' => 'Fecha'])],
        'TIPO' => ['label' => $labels(['pt' => 'Tipo', 'en' => 'Type', 'es' => 'Tipo']), 'filter' => 'select'],
        'ACAO' => ['label' => $labels(['pt' => 'Ação', 'en' => 'Action', 'es' => 'Acción'])],
        'DESCRICAO' => ['label' => $labels(['pt' => 'Descrição / motivo', 'en' => 'Description / reason', 'es' => 'Descripción / motivo'])],
        'STATUS' => ['label' => $labels(['pt' => 'Situação', 'en' => 'Status', 'es' => 'Situación']), 'filter' => 'select'],
    ],
    // c479: Abrir como botão na barra (seleciona a linha e abre; duplo clique também abre), células no formato do grid padrão e Colunas.
    'open_button' => true, 'open_in_tab' => true, 'cell_boxes' => true, 'buttons' => ['columns' => true],
    // 29/11/2026 (item 14): Novo lembrete (avulso) e Excluir lembrete (só os do próprio usuário)
    'extras' => '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-lembrete-novo title="' . $e($rotuloLembrete) . '" aria-label="' . $e($rotuloLembrete) . '"><i class="bi bi-calendar-plus"></i></button>'
        . '<button type="button" class="btn btn-sm btn-outline-danger grid-crud-button" data-grid-acao-linha="excluir-lembrete" disabled title="' . $e($rotuloExcluirLembrete) . '" aria-label="' . $e($rotuloExcluirLembrete) . '"><i class="bi bi-calendar-x"></i></button>'
        . ($podeConcluir ? '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" data-grid-acao-linha="concluir" disabled title="' . $e($rotuloConcluir) . '" aria-label="' . $e($rotuloConcluir) . '"><i class="bi bi-check2-square"></i></button>' : ''),
    'rows' => $rows, 'default_sort' => ['DATA', 'asc'], 'empty' => $emptyLabel,
    'notice' => $agendaMissing ? strtr($labels(['pt' => 'Parte da agenda não pôde ser lida: execute a(s) migração(ões) {m}.', 'en' => 'Part of the agenda could not be read: run migration(s) {m}.', 'es' => 'Parte de la agenda no pudo leerse: ejecute la(s) migración(es) {m}.']), ['{m}' => implode(', ', $agendaMissing)]) : '',
]); ?>
<?php greenPortalGridLocalScripts(); ?>
<?php if ($podeConcluir): ?>
<script>
(function () {
    // Migração 345: concluir a tarefa (api/tarefa_concluir.php); confirmação no popup de mensagem do portal
    var host = window.top || window, csrf = <?= json_encode($_SESSION['tarefa_concluir_csrf']) ?>;
    var txt = <?= json_encode(['titulo' => $labels(['pt' => 'Concluir tarefa', 'en' => 'Complete task', 'es' => 'Concluir tarea']), 'pergunta' => $labels(['pt' => 'Confirma a conclusão desta tarefa?', 'en' => 'Complete this task?', 'es' => '¿Confirma la conclusión de esta tarea?']), 'erro' => $labels(['pt' => 'Não foi possível concluir a tarefa.', 'en' => 'The task could not be completed.', 'es' => 'No fue posible concluir la tarea.'])], JSON_UNESCAPED_UNICODE) ?>;
    function confirmar(fn) {
        if (host.GreenPortalPopups && typeof host.GreenPortalPopups.mensagem === 'function' && host.document.getElementById('greenPortalMensagemModal')) host.GreenPortalPopups.mensagem({ titulo: txt.titulo, mensagem: txt.pergunta, icone: 'bi-check2-square', confirmar: fn });
        else if (window.confirm(txt.pergunta)) fn();
    }
    function aviso(m, ok) { if (host.GreenPortalPopups && typeof host.GreenPortalPopups.mensagem === 'function' && host.document.getElementById('greenPortalMensagemModal')) host.GreenPortalPopups.mensagem({ titulo: txt.titulo, mensagem: m, icone: ok ? 'bi-check2-circle' : 'bi-exclamation-triangle' }); }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest ? ev.target.closest('[data-linha-acao="concluir"]') : null;
        if (!b) return;
        ev.preventDefault();
        var id = b.getAttribute('data-codtarefa');
        confirmar(function () {
            var f = new FormData(); f.append('codtarefa', id); f.append('csrf', csrf);
            fetch('api/tarefa_concluir.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
                if (!d || !d.ok) { aviso((d && d.message) || txt.erro, false); return; }
                aviso(d.message, true);
                window.setTimeout(function () { window.location.reload(); }, 900);
            }).catch(function () { aviso(txt.erro, false); });
        });
    });
}());
</script>
<?php endif; ?>
<div class="lb-fundo" data-lembrete-fundo hidden><form class="lb-caixa" data-lembrete-form autocomplete="off">
<div class="lb-tit"><i class="bi bi-calendar-plus me-2"></i><?= $e($rotuloLembrete) ?><button type="button" class="btn-close ms-auto" data-lembrete-fechar aria-label="<?= $e($labels(['pt' => 'Fechar', 'en' => 'Close', 'es' => 'Cerrar'])) ?>"></button></div>
<label class="form-label mb-1"><?= $e($labels(['pt' => 'Título', 'en' => 'Title', 'es' => 'Título'])) ?> *</label><input class="form-control form-control-sm mb-2" name="titulo" maxlength="180" required>
<div class="d-flex gap-2 mb-2"><div class="flex-fill"><label class="form-label mb-1"><?= $e($labels(['pt' => 'Data', 'en' => 'Date', 'es' => 'Fecha'])) ?> *</label><input class="form-control form-control-sm" type="date" name="data" required></div>
<div style="width:120px"><label class="form-label mb-1"><?= $e($labels(['pt' => 'Hora', 'en' => 'Time', 'es' => 'Hora'])) ?></label><input class="form-control form-control-sm" type="time" name="hora" value="09:00"></div></div>
<label class="form-label mb-1"><?= $e($labels(['pt' => 'Descrição', 'en' => 'Description', 'es' => 'Descripción'])) ?></label><textarea class="form-control form-control-sm mb-2" name="descricao" rows="3" maxlength="2000"></textarea>
<div class="lb-erro text-danger small mb-2" data-lembrete-erro></div>
<div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-lembrete-fechar><?= $e($labels(['pt' => 'Cancelar', 'en' => 'Cancel', 'es' => 'Cancelar'])) ?></button><button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i><?= $e($labels(['pt' => 'Salvar', 'en' => 'Save', 'es' => 'Guardar'])) ?></button></div>
</form></div>
<style>.lb-fundo{position:fixed;inset:0;background:rgba(20,40,30,.35);display:flex;align-items:flex-start;justify-content:center;padding-top:60px;z-index:2000}.lb-fundo[hidden]{display:none}.lb-caixa{background:#fff;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);padding:14px 16px;width:min(460px,94vw);font-size:13px}.lb-tit{display:flex;align-items:center;font-weight:600;color:var(--gp-primary-dark, #0a152e);margin-bottom:10px}</style>
<script>
(function () {
    // 29/11/2026 (item 14): lembrete avulso — grava por eventos.php?modo=agenda (POST event_action=lembrete_salvar / lembrete_excluir)
    var host = window.top || window, csrf = <?= json_encode($csrf) ?>, fundo = document.querySelector('[data-lembrete-fundo]'), form = document.querySelector('[data-lembrete-form]'), erro = document.querySelector('[data-lembrete-erro]');
    var txt = <?= json_encode(['excluir' => $labels(['pt' => 'Excluir este lembrete da sua agenda?', 'en' => 'Delete this reminder from your agenda?', 'es' => '¿Eliminar este recordatorio de su agenda?']), 'titulo' => $labels(['pt' => 'Lembrete', 'en' => 'Reminder', 'es' => 'Recordatorio']), 'falha' => $labels(['pt' => 'Não foi possível gravar o lembrete.', 'en' => 'The reminder could not be saved.', 'es' => 'No fue posible grabar el recordatorio.'])], JSON_UNESCAPED_UNICODE) ?>;
    function enviar(dados) {
        dados.append('csrf', csrf);
        return fetch('eventos.php?modo=agenda', { method: 'POST', body: dados, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
    }
    function abrir() { form.reset(); form.hora.value = '09:00'; form.data.value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10); erro.textContent = ''; fundo.hidden = false; form.titulo.focus(); }
    function fechar() { fundo.hidden = true; }
    document.querySelector('[data-lembrete-novo]').addEventListener('click', abrir);
    document.querySelectorAll('[data-lembrete-fechar]').forEach(function (b) { b.addEventListener('click', fechar); });
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var d = new FormData(form); d.append('event_action', 'lembrete_salvar');
        enviar(d).then(function (j) { if (j && j.ok) location.reload(); else erro.textContent = (j && j.message) || txt.falha; }).catch(function () { erro.textContent = txt.falha; });
    });
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest ? ev.target.closest('[data-linha-acao="excluir-lembrete"]') : null;
        if (!b) return;
        ev.preventDefault();
        var chave = b.getAttribute('data-chave');
        var ir = function () { var d = new FormData(); d.append('event_action', 'lembrete_excluir'); d.append('chave', chave); enviar(d).then(function (j) { if (j && j.ok) location.reload(); }); };
        if (host.GreenPortalPopups && typeof host.GreenPortalPopups.mensagem === 'function' && host.document.getElementById('greenPortalMensagemModal')) host.GreenPortalPopups.mensagem({ titulo: txt.titulo, mensagem: txt.excluir, icone: 'bi-calendar-x', confirmar: ir });
        else ir();
    });
})();
</script>
</body>
</html>
