<?php
declare(strict_types=1);

/*
 * Administração › Caixa de e-mails › E-mail (migração 427, 28/11/2026): aberto em popup pela Caixa (duplo clique ou Abrir).
 * Mostra o e-mail consolidado (remetente, destinatários, módulo, situação do último envio, primeiro e último envio), os tipos de
 * saneamento ligados a ele (com a categoria e o detalhe), o texto (numa moldura isolada: sem scripts, formulários ou janelas) e
 * cada envio (data, situação, remetente e transação de cada um, código no legado). Só leitura, pelas views vw_emails_conteudo,
 * vw_emails_saneamento_lista (sp_crud_select) e sp_emails_pesquisar (envios do e-mail, do mais recente).
 */

require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/NaoConformidadeAdministracao.php';
require_once dirname(__DIR__) . '/classes/EmailsCaixa.php';
require_once dirname(__DIR__) . '/components/grid_local.php';

$pdo = TransactionSecurity::connect(EmailsCaixa::MENU);
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$T = [EmailsCaixa::class, 't'];
$A = NaoConformidadeAdministracao::class;
$idioma = IdiomaService::idioma();
$id = (int)($_GET['id'] ?? 0);
$m = null; $tipos = []; $envios = []; $erro = '';
try {
    if ($id > 0) $m = EmailsCaixa::ler($pdo, 'vw_emails_conteudo', ['codemail' => $id], 1)[0] ?? null;
    if ($m) {
        $tipos = EmailsCaixa::ler($pdo, 'vw_emails_saneamento_lista', ['codemail' => $id], 100);
        usort($tipos, static fn($a, $b) => (int)$a['ordem'] <=> (int)$b['ordem']);
        $envios = EmailsCaixa::envios($pdo, $id, 1000);
    }
} catch (Throwable $ex) {
    error_log('[caixa de e-mails] detalhe: ' . $ex->getMessage());
    $erro = $T('sem_427', 'A pesquisa dos e-mails enviados ainda não está disponível nesta empresa: aplique as migrações 426 e 427 (scripts\\aplicar-migracao-427-emails-pesquisa.php).',
        'The sent e-mail search is not available for this company yet: apply migrations 426 and 427.', 'La búsqueda de correos enviados aún no está disponible en esta empresa: aplique las migraciones 426 y 427.');
}
$sit = EmailsCaixa::situacoes();
$sitBadge = ['ENVIADO' => 'text-bg-success', 'NAO_ENVIADO' => 'text-bg-secondary', 'ERRO' => 'text-bg-danger'];
$cats = EmailsCaixa::categorias();

// texto do e-mail numa moldura isolada (sandbox sem permissões): HTML como veio (já saneado na carga) ou texto simples
$srcdoc = '';
if ($m) {
    $corpo = (string)($m['corpo'] ?? '');
    $html = preg_match('/<\s*(p|br|div|table|span|b|strong|a|font|html|body|ul|li|h[1-6])\b/i', $corpo) === 1;
    $srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{font:13px/1.45 Arial,Helvetica,sans-serif;color:#222;margin:12px;word-wrap:break-word}pre{white-space:pre-wrap;font:inherit;margin:0}img{max-width:100%}</style></head><body>'
        . ($html ? $corpo : '<pre>' . $e($corpo) . '</pre>') . '</body></html>';
}

$linha = static function (string $rot, string $valorHtml) use ($e): string {
    return $valorHtml === '' ? '' : '<tr><th class="text-muted fw-normal pe-3 text-nowrap">' . $e($rot) . '</th><td>' . $valorHtml . '</td></tr>';
};
$pessoa = static function (?string $nome, ?string $email) use ($e): string {
    $nome = trim((string)$nome); $email = trim((string)$email);
    if ($email === '') return $e($nome);
    return ($nome !== '' && strcasecmp($nome, $email) !== 0 ? $e($nome) . ' ' : '') . '<span class="text-muted">&lt;' . $e($email) . '&gt;</span>';
};
?>
<!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($T('titulo.email', 'E-mail', 'E-mail', 'Correo')) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>
body{font-size:12px;overflow:auto}.email-cab table{font-size:12px}.email-cab th{width:1%;vertical-align:top}
.email-texto{width:100%;height:min(62vh,640px);border:1px solid var(--gp-border, #e1e1d8);border-radius:8px;background:#fff}
.email-tipos .badge{font-size:10px;min-width:62px}.email-tipos li{padding:2px 0}
.email-envios{font-size:11px}.email-envios th{background:var(--gp-page, #f0f0e8);position:sticky;top:0}.email-envios-box{max-height:62vh;overflow:auto;border:1px solid var(--gp-border, #e1e1d8);border-radius:8px}
</style>
</head><body class="gp-pagina">
<div class="p-2">
<?php if ($erro !== ''): ?>
  <div class="alert alert-warning py-2"><?= $e($erro) ?></div>
<?php elseif (!$m): ?>
  <div class="alert alert-secondary py-2"><?= $e($T('nao_encontrado', 'E-mail não encontrado.', 'E-mail not found.', 'Correo no encontrado.')) ?></div>
<?php else: $st = (string)$m['situacao']; ?>
  <div class="d-flex align-items-start gap-2 mb-2">
    <h6 class="mb-0 flex-grow-1"><i class="bi bi-envelope-paper me-1 text-success"></i><?= $e(EmailsCaixa::assuntoTela($m['assunto'] ?? '') !== '' ? EmailsCaixa::assuntoTela($m['assunto'] ?? '') : $T('sem_assunto', '(sem assunto)', '(no subject)', '(sin asunto)')) ?></h6>
    <span class="badge <?= $sitBadge[$st] ?? 'text-bg-light' ?>"><?= $e($sit[$st] ?? $st) ?></span>
    <span class="badge <?= (int)$m['valido'] === 1 ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $e((int)$m['valido'] === 1 ? $T('valido', 'Válido', 'Valid', 'Válido') : $T('invalido', 'Inválido', 'Invalid', 'Inválido')) ?></span>
  </div>
  <div class="row g-2">
    <div class="col-12 col-lg-7 email-cab">
      <table class="table table-sm table-borderless mb-1">
        <?= $linha($T('col.de', 'Remetente', 'Sender', 'Remitente'), $pessoa($m['de_nome'], $m['de'])) ?>
        <?= $linha($T('col.para', 'Para', 'To', 'Para'), $pessoa($m['para_nome'], $m['para'])) ?>
        <?= $linha($T('modulo', 'Módulo', 'Module', 'Módulo'), $e($m['modulo'] ?? '')) ?>
        <?= $linha($T('col.envios', 'Envios', 'Sendings', 'Envíos'), $e((int)$m['qtd_envios']) . ((int)$m['qtd_envios'] > 0 ? ' <span class="text-muted">(' . $e($A::data($m['primeiro_envio'] ?? '', true)) . ((int)$m['qtd_envios'] > 1 ? ' → ' . $e($A::data($m['ultimo_envio'] ?? '', true)) : '') . ')</span>' : '')) ?>
        <?= $linha($T('col.transacao', 'Transação', 'Transaction', 'Transacción'), $e($m['transacao'] ?? '')) ?>
        <?= $linha($T('col.repeticao', 'Repetição', 'Repetition', 'Repetición'), $e($m['repeticao'] ?? '')) ?>
        <?= $linha($T('col.status', 'Retorno do envio', 'Sending result', 'Resultado del envío'), $e($m['status_legado'] ?? '')) ?>
        <?= $linha($T('col.origem', 'Origem', 'Source', 'Origen'), $e(($m['origem'] === 'LEGADO' ? $T('origem.legado', 'Sistema anterior', 'Previous system', 'Sistema anterior') . ' (' . $m['empresa_legado'] . ')' : 'greenportal'))) ?>
      </table>
    </div>
    <div class="col-12 col-lg-5">
      <div class="border rounded-3 p-2 h-100">
        <div class="fw-semibold mb-1"><i class="bi bi-funnel me-1"></i><?= $e($T('saneamento', 'Saneamento', 'Clean-up', 'Saneamiento')) ?></div>
        <?php if (!$tipos): ?><div class="text-muted"><?= $e($T('sem_saneamento', 'Nenhuma ocorrência.', 'Nothing found.', 'Ninguna ocurrencia.')) ?></div>
        <?php else: ?><ul class="list-unstyled mb-0 email-tipos">
          <?php foreach ($tipos as $t): $c = $cats[(string)$t['categoria']] ?? [(string)$t['categoria'], 'text-bg-light']; ?>
            <li><span class="badge <?= $e($c[1]) ?> me-1"><?= $e($c[0]) ?></span><?= $e(EmailsCaixa::descricao($t)) ?><?php if (trim((string)($t['detalhe'] ?? '')) !== ''): ?> <span class="text-muted">— <?= $e($t['detalhe']) ?></span><?php endif; ?></li>
          <?php endforeach; ?></ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <ul class="nav nav-tabs mt-2" role="tablist" style="font-size:12px">
    <li class="nav-item"><button class="nav-link active py-1" data-bs-toggle="tab" data-bs-target="#abaTexto" type="button"><i class="bi bi-file-text me-1"></i><?= $e($T('aba.texto', 'Texto do e-mail', 'E-mail text', 'Texto del correo')) ?></button></li>
    <li class="nav-item"><button class="nav-link py-1" data-bs-toggle="tab" data-bs-target="#abaEnvios" type="button"><i class="bi bi-clock-history me-1"></i><?= $e($T('aba.envios', 'Envios', 'Sendings', 'Envíos')) ?> <span class="badge rounded-pill text-bg-secondary"><?= count($envios) ?></span></button></li>
  </ul>
  <div class="tab-content pt-2">
    <div class="tab-pane fade show active" id="abaTexto">
      <iframe class="email-texto" sandbox="" referrerpolicy="no-referrer" title="<?= $e($T('aba.texto', 'Texto do e-mail', 'E-mail text', 'Texto del correo')) ?>" srcdoc="<?= $e($srcdoc) ?>"></iframe>
      <?php if (str_contains((string)$m['saneamento'], 'CORPO_CORTADO')): ?><div class="small text-muted mt-1"><i class="bi bi-scissors me-1"></i><?= $e($T('cortado', 'O sistema anterior guardava só os primeiros 5.000 caracteres do texto.', 'The previous system kept only the first 5,000 characters of the text.', 'El sistema anterior guardaba solo los primeros 5.000 caracteres del texto.')) ?></div><?php endif; ?>
    </div>
    <div class="tab-pane fade" id="abaEnvios">
      <div class="email-envios-box"><table class="table table-sm table-hover mb-0 email-envios">
        <thead><tr><th><?= $e($T('col.enviado', 'Enviado em', 'Sent on', 'Enviado el')) ?></th><th><?= $e($T('situacao', 'Situação', 'Status', 'Situación')) ?></th><th><?= $e($T('col.de', 'Remetente', 'Sender', 'Remitente')) ?></th>
          <th><?= $e($T('col.transacao', 'Transação', 'Transaction', 'Transacción')) ?></th><th><?= $e($T('col.repeticao', 'Repetição', 'Repetition', 'Repetición')) ?></th><th><?= $e($T('col.status', 'Retorno do envio', 'Sending result', 'Resultado del envío')) ?></th><th class="text-end"><?= $e($T('col.codigo_legado', 'Código no legado', 'Legacy code', 'Código anterior')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($envios as $v): $s2 = (string)$v['situacao']; ?>
          <tr><td class="text-nowrap"><?= $e($A::data($v['enviado_em'] ?? '', true) ?: $T('sem_data', '(sem data)', '(no date)', '(sin fecha)')) ?></td>
            <td><span class="badge <?= $sitBadge[$s2] ?? 'text-bg-light' ?>"><?= $e($sit[$s2] ?? $s2) ?></span></td>
            <td><?= $e($v['de'] ?? '') ?></td><td><?= $e($v['transacao'] ?? '') ?></td><td><?= $e($v['repeticao'] ?? '') ?></td><td><?= $e($v['status_legado'] ?? '') ?></td>
            <td class="text-end text-muted"><?= (int)$v['codemail_legado'] ?: '' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php if (count($envios) >= 1000): ?><div class="small text-muted mt-1"><?= $e($T('envios_1000', 'Mostrando os 1.000 envios mais recentes.', 'Showing the 1,000 most recent sendings.', 'Mostrando los 1.000 envíos más recientes.')) ?></div><?php endif; ?>
    </div>
  </div>
<?php endif; ?>
</div>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v=2"></script>
</body></html>
