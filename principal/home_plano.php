<?php
declare(strict_types=1);

/*
 * Home › Meu plano da semana (migração 435, 02/12/2026; protótipo aprovado pelo usuário em 02/12).
 * Mostra o plano desta semana do usuário (classes/PlanoSemana.php) com as pendências de agora: o resumo da IA, os grupos
 * Fazer primeiro / Ao longo da semana / Esperando outra pessoa, os números da semana, a semana por dia e "Este plano foi útil?".
 * Abrir leva à tela de origem como aba do portal (mesmo padrão de Minhas pendências). Atualizar (até 3 por dia) e a resposta
 * "útil" vão para api/plano_semana.php.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$t = static fn(string $chave, array $padrao, array $v = []): string => $v ? IdiomaService::f('plano_semana.' . $chave, $padrao, $v) : IdiomaService::t('plano_semana.' . $chave, $padrao);
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit(IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PlanoSemana.php';
$pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), (string)$_SESSION['tenant']['banco_dados'], 'GPT');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); exit(IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
header('Cache-Control: no-store');
$uid = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$nome = trim((string)($_SESSION['usuario']['nome'] ?? ''));
$idioma = IdiomaService::idioma();
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['plano_semana_csrf'])) $_SESSION['plano_semana_csrf'] = bin2hex(random_bytes(16));

$erro = '';
$dados = ['plano' => null, 'itens' => [], 'resumo' => '', 'com_ia' => false, 'gerado_em' => null, 'desatualizado' => false];
$iaLigada = true; $manuais = 0; $permitido = false;
try {
    $permitido = IaConfiguracao::planoPara($pdo, $uid);
    if ($permitido) {
        $dados = PlanoSemana::paraTela($pdo, $uid);
        $iaLigada = IaConfiguracao::ligada($pdo);
        $manuais = PlanoSemana::manuaisHoje($pdo, $uid);
    }
} catch (Throwable $x) {
    $erro = $t('erro', ['pt' => 'Não foi possível montar o plano agora. Tente de novo em instantes.', 'en' => 'The plan could not be built now. Try again in a moment.', 'es' => 'No fue posible armar el plan ahora. Intente de nuevo en instantes.']);
    error_log('[home_plano] ' . $x->getMessage());
}
$itens = $dados['itens'];
$num = PlanoSemana::numeros($itens);
$grupos = ['primeiro' => [], 'semana' => [], 'aguardando' => [], 'depois' => []];
foreach ($itens as $i) $grupos[$i['grupo']][] = $i;
foreach ($grupos as &$g) usort($g, static fn($a, $b) => [$a['dias'] === null, $a['dias'] ?? 0] <=> [$b['dias'] === null, $b['dias'] ?? 0]);
unset($g);
$titulosGrupo = [
    'primeiro' => [$t('g_primeiro', ['pt' => 'Fazer primeiro', 'en' => 'Do first', 'es' => 'Hacer primero']), 'gp-plano-g-primeiro'],
    'semana' => [$t('g_semana', ['pt' => 'Ao longo da semana', 'en' => 'During the week', 'es' => 'Durante la semana']), 'gp-plano-g-semana'],
    'aguardando' => [$t('g_aguardando', ['pt' => 'Esperando outra pessoa', 'en' => 'Waiting on someone else', 'es' => 'Esperando a otra persona']), 'gp-plano-g-aguardando'],
];
$fmtData = static fn(?string $d): string => $d ? (new DateTimeImmutable($d))->format($idioma === 'en' ? 'm/d/Y' : 'd/m/Y') : '';
$segunda = PlanoSemana::segunda();
$diasSemana = [];
$nomesDias = ['pt' => ['Seg', 'Ter', 'Qua', 'Qui', 'Sex'], 'en' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'], 'es' => ['Lun', 'Mar', 'Mié', 'Jue', 'Vie']][$idioma] ?? ['Seg', 'Ter', 'Qua', 'Qui', 'Sex'];
for ($d = 0; $d < 5; $d++) {
    $dia = $segunda->modify("+$d days")->format('Y-m-d');
    $diasSemana[] = ['rotulo' => $nomesDias[$d] . ' ' . substr($dia, 8, 2), 'qtd' => count(array_filter($itens, static fn($i) => $i['prazo'] === $dia)), 'hoje' => $dia === date('Y-m-d')];
}
$geradoTexto = '';
if ($dados['gerado_em']) {
    $g = new DateTimeImmutable((string)$dados['gerado_em']);
    $geradoTexto = $dados['com_ia']
        ? $t('gerado_ia', ['pt' => 'Montado pela IA em {d} às {h} a partir das suas {n} pendências', 'en' => 'Put together by AI on {d} at {h} from your {n} pending items', 'es' => 'Armado por la IA el {d} a las {h} a partir de sus {n} pendientes'],
            ['d' => $g->format($idioma === 'en' ? 'm/d' : 'd/m'), 'h' => $g->format('H:i'), 'n' => count($itens)])
        : $t('gerado_sem_ia', ['pt' => 'Montado pelo sistema em {d} às {h} a partir das suas {n} pendências', 'en' => 'Put together by the system on {d} at {h} from your {n} pending items', 'es' => 'Armado por el sistema el {d} a las {h} a partir de sus {n} pendientes'],
            ['d' => $g->format($idioma === 'en' ? 'm/d' : 'd/m'), 'h' => $g->format('H:i'), 'n' => count($itens)]);
} else {
    $geradoTexto = $t('ainda_nao', ['pt' => 'Suas {n} pendências organizadas pelo prazo. O resumo da IA é montado na segunda às 6h (ou clique em Atualizar).', 'en' => 'Your {n} pending items organized by due date. The AI summary is put together on Monday at 6 a.m. (or click Refresh).', 'es' => 'Sus {n} pendientes organizados por plazo. El resumen de la IA se arma el lunes a las 6 h (o haga clic en Actualizar).'], ['n' => count($itens)]);
}
$podeAtualizar = $manuais < PlanoSemana::MANUAL_POR_DIA;
$planoErro = trim((string)($dados['plano']['ERRO'] ?? ''));
$util = $dados['plano']['UTIL'] ?? null;
?>
<!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($t('titulo', ['pt' => 'Meu plano da semana', 'en' => 'My plan for the week', 'es' => 'Mi plan de la semana'])) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<link href="../assets/css/app.css?v=5" rel="stylesheet">
<?php require_once dirname(__DIR__) . '/components/pagina_padrao.php'; greenPortalEstiloPagina(); ?>
<style>
body{background:var(--gp-page,#f0f0e8);color:var(--gp-text,#062143)}
.gp-plano{padding:16px;display:flex;flex-direction:column;gap:14px;max-width:1240px;margin:0 auto}
.gp-plano-topo{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px}
.gp-plano-num{display:flex;gap:10px;flex-wrap:wrap}.gp-plano-num div{background:#fff;border:1px solid var(--gp-border,#e1e1d8);border-radius:10px;padding:8px 14px;min-width:120px}
.gp-plano-num b{display:block;font-size:22px;line-height:1.2}.gp-plano-num span{font-size:12px;color:var(--gp-muted, #5f6878)}
.gp-plano-corpo{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start}
.gp-plano-card{flex:999 1 600px;min-width:0;background:#fff;border:1px solid var(--gp-border,#e1e1d8);border-radius:12px;overflow:hidden}
.gp-plano-lado{flex:1 1 260px;min-width:0;display:flex;flex-direction:column;gap:14px}.gp-plano-lado .box{background:#fff;border:1px solid var(--gp-border,#e1e1d8);border-radius:12px;padding:14px 16px}
.gp-plano-cab{padding:14px 18px;border-bottom:1px solid var(--gp-border, #e1e1d8);display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center}
.gp-plano-resumo{padding:12px 18px;background:var(--gp-primary-soft,#e2f3fa);font-size:14px;line-height:1.55}
.gp-plano-aviso{padding:10px 18px;background:#f6f7f8;font-size:13px;color:var(--gp-muted, #5f6878)}
.gp-plano-grupo{padding:6px 18px 2px;margin-top:8px;font-weight:700;font-size:12px;letter-spacing:.04em;text-transform:uppercase}
.gp-plano-g-primeiro{color:#a33a1f}.gp-plano-g-semana{color:#8a5300}.gp-plano-g-aguardando{color:var(--gp-muted, #5f6878)}
.gp-plano-item{display:flex;gap:12px;padding:10px 18px;border-bottom:1px solid var(--gp-page, #f0f0e8);align-items:flex-start}
.gp-plano-item:last-child{border-bottom:0}.gp-plano-pilar{font-size:11px;font-weight:600;border-radius:6px;padding:3px 7px;white-space:nowrap;background:#edf0f2;color:#3f5159}
.gp-plano-item .tit{font-weight:600;font-size:14px}.gp-plano-item .txt{font-size:13px;color:var(--gp-muted, #5f6878);margin-top:2px}
.gp-plano-prazo{font-size:12px;white-space:nowrap}.gp-plano-prazo.vencido{color:#a33a1f;font-weight:600}.gp-plano-prazo.a-vencer{color:#8a5300;font-weight:600}
.gp-plano-rodape{padding:10px 18px;border-top:1px solid var(--gp-border, #e1e1d8);display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;font-size:13px;color:var(--gp-muted, #5f6878)}
.gp-plano-dia{display:flex;justify-content:space-between;font-size:13px;padding:3px 0}.gp-plano-dia.hoje{font-weight:700}
</style>
</head><body data-transacao="home_plano" data-csrf="<?= $e($_SESSION['plano_semana_csrf']) ?>">
<main class="gp-plano">
<?php if ($erro !== ''): ?><div class="alert alert-warning py-2"><?= $e($erro) ?></div>
<?php elseif (!$permitido): ?><div class="alert alert-info py-2"><?= $e($t('fora', ['pt' => 'O plano da semana não está ligado para você nesta empresa.', 'en' => 'The plan for the week is not turned on for you in this company.', 'es' => 'El plan de la semana no está activado para usted en esta empresa.'])) ?></div>
<?php else: ?>
  <div class="gp-plano-topo">
    <div>
      <div class="small text-muted"><?= $e($t('semana_de', ['pt' => 'Semana de {ini} a {fim}', 'en' => 'Week of {ini} to {fim}', 'es' => 'Semana del {ini} al {fim}'], ['ini' => $segunda->format($idioma === 'en' ? 'm/d' : 'd/m'), 'fim' => $segunda->modify('+4 days')->format($idioma === 'en' ? 'm/d' : 'd/m')])) ?></div>
      <h1 class="h4 mb-0" style="font-family:var(--gp-font-heading,inherit);font-weight:800"><?= $e($t('ola', ['pt' => 'Olá, {nome}', 'en' => 'Hello, {nome}', 'es' => 'Hola, {nome}'], ['nome' => (string)(strtok($nome, ' ') ?: $nome)])) ?></h1>
    </div>
    <div class="gp-plano-num" role="list">
      <div role="listitem"><b style="color:#a33a1f"><?= (int)$num['atrasadas'] ?></b><span><?= $e($t('n_atrasadas', ['pt' => 'atrasadas', 'en' => 'overdue', 'es' => 'vencidos'])) ?></span></div>
      <div role="listitem"><b style="color:#8a5300"><?= (int)$num['semana'] ?></b><span><?= $e($t('n_semana', ['pt' => 'vencem em 7 dias', 'en' => 'due in 7 days', 'es' => 'vencen en 7 días'])) ?></span></div>
      <div role="listitem"><b><?= (int)$num['mes'] ?></b><span><?= $e($t('n_mes', ['pt' => 'vencem em 30 dias', 'en' => 'due in 30 days', 'es' => 'vencen en 30 días'])) ?></span></div>
    </div>
  </div>

  <div class="gp-plano-corpo">
    <section class="gp-plano-card" aria-labelledby="gpPlanoTitulo">
      <div class="gp-plano-cab">
        <div>
          <h2 id="gpPlanoTitulo" class="h5 mb-0" style="font-weight:800"><?= $e($t('titulo', ['pt' => 'Meu plano da semana', 'en' => 'My plan for the week', 'es' => 'Mi plan de la semana'])) ?></h2>
          <div class="small text-muted"><?= $e($geradoTexto) ?><?php if ($dados['desatualizado']): ?> · <span class="text-warning-emphasis"><?= $e($t('mudou', ['pt' => 'suas pendências mudaram desde então', 'en' => 'your pending items changed since then', 'es' => 'sus pendientes cambiaron desde entonces'])) ?></span><?php endif; ?></div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
          <button type="button" class="btn btn-sm btn-outline-success" data-ia-livre data-plano-atualizar<?= $podeAtualizar ? '' : ' disabled' ?>
            title="<?= $e($podeAtualizar ? ($iaLigada ? $t('atualizar_tit', ['pt' => 'Montar de novo com as pendências de agora (até 3 vezes por dia)', 'en' => 'Build again with the current pending items (up to 3 times a day)', 'es' => 'Armar de nuevo con los pendientes de ahora (hasta 3 veces por día)']) : $t('atualizar_sem_ia', ['pt' => 'Montar de novo com as pendências de agora (sem IA: desligada na empresa)', 'en' => 'Build again with the current pending items (no AI: turned off for the company)', 'es' => 'Armar de nuevo con los pendientes de ahora (sin IA: desactivada en la empresa)'])) : $t('atualizar_limite', ['pt' => 'Você já atualizou 3 vezes hoje', 'en' => 'You have already refreshed 3 times today', 'es' => 'Ya actualizó 3 veces hoy'])) ?>">
            <i class="bi bi-arrow-clockwise me-1"></i><?= $e($t('atualizar', ['pt' => 'Atualizar', 'en' => 'Refresh', 'es' => 'Actualizar'])) ?></button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-plano-todas><i class="bi bi-list-check me-1"></i><?= $e($t('todas', ['pt' => 'Ver todas as pendências', 'en' => 'See all pending items', 'es' => 'Ver todos los pendientes'])) ?></button>
        </div>
      </div>
      <?php if ($dados['resumo'] !== ''): ?><div class="gp-plano-resumo"><?= nl2br($e($dados['resumo'])) ?></div>
      <?php elseif ($itens && $dados['plano'] && $planoErro !== ''): ?><div class="gp-plano-aviso"><i class="bi bi-info-circle me-1"></i><?= $e($t('sem_ia', ['pt' => 'Plano montado sem o texto da IA', 'en' => 'Plan put together without the AI text', 'es' => 'Plan armado sin el texto de la IA'])) ?>: <?= $e(mb_substr($planoErro, 0, 200)) ?></div><?php endif; ?>

      <?php if (!$itens): ?>
      <div class="p-4 text-center text-muted"><i class="bi bi-check2-circle fs-3 d-block mb-1 text-success"></i><?= $e($t('vazio', ['pt' => 'Nenhuma pendência para você. Semana em dia!', 'en' => 'No pending items for you. Your week is on track!', 'es' => 'Ningún pendiente para usted. ¡Semana al día!'])) ?></div>
      <?php endif; ?>
      <?php foreach ($titulosGrupo as $g => [$titulo, $classe]): if (!$grupos[$g]) continue; ?>
      <div class="gp-plano-grupo <?= $e($classe) ?>"><?= $e($titulo) ?> <span class="badge text-bg-light border"><?= count($grupos[$g]) ?></span></div>
      <?php foreach (array_slice($grupos[$g], 0, 15) as $i): $sinal = MinhasPendencias::sinal($i['prazo'] ? new DateTimeImmutable($i['prazo']) : null); ?>
      <div class="gp-plano-item">
        <span class="gp-plano-pilar"><?= $e($i['pilar']) ?></span>
        <div class="flex-grow-1" style="min-width:0">
          <div class="tit"><?= $e($i['titulo']) ?></div>
          <div class="txt"><?= $e($i['porque'] !== '' ? $i['porque'] : $i['motivo']) ?></div>
        </div>
        <?php if ($i['prazo']): ?><span class="gp-plano-prazo <?= $e($sinal) ?>"><?= $e($fmtData($i['prazo'])) ?></span><?php endif; ?>
        <button type="button" class="btn btn-sm btn-link p-0 px-1" data-plano-abrir="<?= $e($i['url']) ?>" data-plano-titulo="<?= $e($i['pilar'] . ' - ' . $i['titulo']) ?>"><?= $e($t('abrir', ['pt' => 'Abrir', 'en' => 'Open', 'es' => 'Abrir'])) ?></button>
      </div>
      <?php endforeach; ?>
      <?php if (count($grupos[$g]) > 15): ?><div class="px-3 pb-2 small text-muted"><?= $e($t('mais_grupo', ['pt' => '… e mais {n} neste grupo (Ver todas as pendências)', 'en' => '… and {n} more in this group (See all pending items)', 'es' => '… y {n} más en este grupo (Ver todos los pendientes)'], ['n' => count($grupos[$g]) - 15])) ?></div><?php endif; ?>
      <?php endforeach; ?>
      <?php if ($grupos['depois']): ?>
      <div class="px-3 py-2 small text-muted border-top"><?= $e($t('depois', ['pt' => 'Mais {n} pendência(s) com prazo depois de 7 dias ou sem prazo.', 'en' => '{n} more pending item(s) due after 7 days or with no due date.', 'es' => '{n} pendiente(s) más con plazo después de 7 días o sin plazo.'], ['n' => count($grupos['depois'])])) ?></div>
      <?php endif; ?>

      <div class="gp-plano-rodape">
        <?php if ($dados['plano']): ?>
        <span><?= $e($t('util', ['pt' => 'Este plano foi útil?', 'en' => 'Was this plan useful?', 'es' => '¿Este plan fue útil?'])) ?></span>
        <div class="d-flex gap-2" data-plano-util="<?= (int)$dados['plano']['CODPLANO'] ?>">
          <button type="button" class="btn btn-sm <?= $util !== null && (int)$util === 1 ? 'btn-success' : 'btn-outline-secondary' ?>" data-util="1" aria-pressed="<?= $util !== null && (int)$util === 1 ? 'true' : 'false' ?>"><?= $e($t('sim', ['pt' => 'Sim', 'en' => 'Yes', 'es' => 'Sí'])) ?></button>
          <button type="button" class="btn btn-sm <?= $util !== null && (int)$util === 0 ? 'btn-secondary' : 'btn-outline-secondary' ?>" data-util="0" aria-pressed="<?= $util !== null && (int)$util === 0 ? 'true' : 'false' ?>"><?= $e($t('nao', ['pt' => 'Não', 'en' => 'No', 'es' => 'No'])) ?></button>
        </div>
        <?php endif; ?>
        <span class="w-100 small"><?= $e($t('aviso_ia', ['pt' => 'Sugestões da IA a partir das suas pendências. Nada é alterado sem você.', 'en' => 'AI suggestions based on your pending items. Nothing is changed without you.', 'es' => 'Sugerencias de la IA a partir de sus pendientes. Nada se modifica sin usted.'])) ?></span>
      </div>
    </section>

    <aside class="gp-plano-lado">
      <div class="box">
        <h3 class="h6 fw-bold mb-2"><?= $e($t('por_dia', ['pt' => 'A semana por dia', 'en' => 'The week by day', 'es' => 'La semana por día'])) ?></h3>
        <?php foreach ($diasSemana as $d): ?><div class="gp-plano-dia<?= $d['hoje'] ? ' hoje' : '' ?>"><span><?= $e($d['rotulo']) ?></span><span><?= $d['qtd'] ? $e($t('prazos', ['pt' => '{n} prazo(s)', 'en' => '{n} due', 'es' => '{n} plazo(s)'], ['n' => $d['qtd']])) : '—' ?></span></div><?php endforeach; ?>
        <?php if ($num['atrasadas']): ?><div class="gp-plano-dia text-danger"><span><?= $e($t('ja_vencidas', ['pt' => 'Já vencidas', 'en' => 'Already overdue', 'es' => 'Ya vencidos'])) ?></span><span><?= (int)$num['atrasadas'] ?></span></div><?php endif; ?>
      </div>
      <div class="box small text-muted">
        <h3 class="h6 fw-bold mb-2 text-body"><?= $e($t('como', ['pt' => 'Como o plano é montado', 'en' => 'How the plan is put together', 'es' => 'Cómo se arma el plan'])) ?></h3>
        <?= $e($t('como_txt', ['pt' => 'Junta as suas pendências (as mesmas de Minhas pendências, inclusive as recebidas por transferência). O sistema separa pelo prazo e a IA ordena pelo risco de perder o prazo e escreve o porquê de cada item. Na segunda às 6h o plano é montado; de terça a sexta, ele é atualizado quando as pendências mudam.', 'en' => 'Gathers your pending items (the same as My pending items, including those transferred to you). The system groups them by due date and the AI orders them by the risk of missing the deadline and writes why for each item. The plan is put together on Monday at 6 a.m.; from Tuesday to Friday it is refreshed when the pending items change.', 'es' => 'Reúne sus pendientes (los mismos de Mis pendientes, incluidos los recibidos por transferencia). El sistema los separa por plazo y la IA los ordena por el riesgo de perder el plazo y escribe el porqué de cada uno. El lunes a las 6 h se arma el plan; de martes a viernes se actualiza cuando los pendientes cambian.'])) ?>
      </div>
    </aside>
  </div>
<?php endif; ?>
</main>
<div class="toast-container position-fixed bottom-0 end-0 p-3"><div class="toast align-items-center border-0" role="status" aria-live="polite" data-plano-toast><div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="<?= $e($t('fechar', ['pt' => 'Fechar', 'en' => 'Close', 'es' => 'Cerrar'])) ?>"></button></div></div></div>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v=2"></script>
<script>
(function () {
  'use strict';
  var csrf = document.body.getAttribute('data-csrf');
  var msgs = <?= json_encode([
      'gerando' => $t('gerando', ['pt' => 'Montando o plano… pode levar alguns segundos.', 'en' => 'Building the plan… this may take a few seconds.', 'es' => 'Armando el plan… puede tardar unos segundos.']),
      'obrigado' => $t('obrigado', ['pt' => 'Obrigado pela resposta.', 'en' => 'Thank you for your answer.', 'es' => 'Gracias por su respuesta.']),
      'falha' => $t('falha', ['pt' => 'Não foi possível concluir. Tente de novo.', 'en' => 'It could not be completed. Try again.', 'es' => 'No fue posible concluir. Intente de nuevo.']),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  function aviso(texto, tipo) {
    var el = document.querySelector('[data-plano-toast]'); if (!el || !window.bootstrap) return;
    el.className = 'toast align-items-center border-0 text-bg-' + (tipo || 'success');
    el.querySelector('.toast-body').textContent = texto;
    window.bootstrap.Toast.getOrCreateInstance(el, { delay: 4000 }).show();
  }
  function enviar(dados) {
    return fetch('api/plano_semana.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(dados) })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (r) { if (!r.ok) throw new Error(r.erro || msgs.falha); return r; });
  }
  // Abrir: a tela de origem como aba do portal (mesmo padrão de Minhas pendências)
  document.querySelectorAll('[data-plano-abrir]').forEach(function (b) {
    b.addEventListener('click', function () {
      var url = new URL(b.getAttribute('data-plano-abrir'), window.location.href).toString(), titulo = b.getAttribute('data-plano-titulo') || '';
      var host = null; try { host = window.top; } catch (x) { host = null; }
      if (host && typeof host.greenPortalOpenTab === 'function') {
        var u = new URL(url), id = 'link-' + (u.pathname + u.search).replace(/[^a-z0-9]+/gi, '-').replace(/^-+|-+$/g, '').toLowerCase().slice(-80);
        host.greenPortalOpenTab(id, url, titulo.length > 40 ? titulo.slice(0, 40) + '…' : titulo);
      } else window.open(url, '_blank');
    });
  });
  var todas = document.querySelector('[data-plano-todas]');
  if (todas) todas.addEventListener('click', function () {
    var aba = null; try { aba = window.parent.document.querySelector('[data-home-tab="pendencias"]'); } catch (x) { aba = null; }
    if (aba) aba.click(); else window.location.href = 'home_pendencias.php';
  });
  var at = document.querySelector('[data-plano-atualizar]');
  if (at) at.addEventListener('click', function () {
    at.disabled = true;
    var html = at.innerHTML; at.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + msgs.gerando;
    enviar({ acao: 'atualizar' }).then(function () { window.location.reload(); })
      .catch(function (e) { at.disabled = false; at.innerHTML = html; aviso(e.message, 'danger'); });
  });
  var u = document.querySelector('[data-plano-util]');
  if (u) u.querySelectorAll('[data-util]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = Number(b.getAttribute('data-util'));
      enviar({ acao: 'util', codplano: Number(u.getAttribute('data-plano-util')), util: v }).then(function () {
        u.querySelectorAll('[data-util]').forEach(function (x) { var sel = x === b; x.className = 'btn btn-sm ' + (sel ? (v === 1 ? 'btn-success' : 'btn-secondary') : 'btn-outline-secondary'); x.setAttribute('aria-pressed', sel ? 'true' : 'false'); });
        aviso(msgs.obrigado, 'success');
      }).catch(function (e) { aviso(e.message, 'danger'); });
    });
  });
}());
</script>
</body></html>
