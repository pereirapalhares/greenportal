<?php
declare(strict_types=1);

/*
 * Minhas atividades › Minhas ações (migração 358, GER-5.2 do 01_Mudancas_Gerais; decisão do usuário de 12/11/2026: tela única
 * com filtro). Ações dos planos de ação em que o usuário logado é o responsável: Condicionantes de licenças (li_planodeacao),
 * Fornecedores (fo_planodeacao) e Não Conformidades (nc_planodeacao), pela vw_minhas_acoes. Só aparecem os módulos que o perfil
 * pode ver. Situação pelo % (100 = concluída) e pelo prazo. Clicar na ação abre o plano de ação no módulo, onde ela é atualizada.
 * 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, Colunas, paginação);
 * os cartões filtram pela situação (abre em "Em aberto"); Abrir na barra (linha selecionada) ou duplo clique, como aba do portal.
 */
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$sessao = static function (): never { http_response_code(401); exit(IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $sessao();
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/HomologacaoFornecedorAcesso.php';
$pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), (string)$_SESSION['tenant']['banco_dados'], 'GPT');
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) $sessao();
$uid = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$idioma = IdiomaService::idioma();
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$t = static fn(string $chave, array $padrao): string => IdiomaService::t('minhas_acoes.' . $chave, $padrao);
$pode = static fn(string $c): bool => !empty(PermissaoTransacao::obter($c)['pode_visualizar']);
$externo = HomologacaoFornecedorAcesso::externo();
// módulo => [rótulo, pode ver na lista, pode abrir o plano]
$modulos = [
    'CONDICIONANTE' => [$t('modulo.condicionante', ['pt' => 'Condicionantes de licenças', 'en' => 'License conditions', 'es' => 'Condicionantes de licencias']), $pode('LICENCAS') || $pode('MINHAS_LICENCAS'), $pode('LICENCAS')],
    'FORNECEDOR' => [$t('modulo.fornecedor', ['pt' => 'Fornecedores', 'en' => 'Suppliers', 'es' => 'Proveedores']), !$externo && $pode('HOMOLOGACAO_FORNECEDOR_FORNECEDOR'), !$externo && $pode('HOMOLOGACAO_FORNECEDOR_FORNECEDOR')],
    'NC' => [$t('modulo.nc', ['pt' => 'Não Conformidades', 'en' => 'Nonconformities', 'es' => 'No Conformidades']), $pode('NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'), $pode('NAO_CONFORMIDADES_MINHAS_OCORRENCIAS')],
];
$linhas = []; $erro = '';
try {
    $filtro = json_encode(['CODUSUARIO' => ['value' => (string)$uid, 'exact' => true]]);
    for ($off = 0; $off < 5000; $off += 1000) {
        $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1000, ?)');
        $s->execute(['vw_minhas_acoes', $filtro, $off]);
        $lote = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        foreach ($lote as $r) if ((int)$r['CODUSUARIO'] === $uid && !empty($modulos[(string)$r['MODULO']][1])) $linhas[] = $r;
        if (count($lote) < 1000) break;
    }
} catch (Throwable $ex) { error_log('minhas_acoes: ' . $ex->getMessage()); $erro = $t('erro', ['pt' => 'Não foi possível carregar as ações. Avise o administrador (migração 358).', 'en' => 'Could not load the actions. Tell the administrator (migration 358).', 'es' => 'No fue posible cargar las acciones. Avise al administrador (migración 358).']); }

$hoje = new DateTimeImmutable('today');
$dt = static function (?string $v): ?DateTimeImmutable { $v = trim((string)$v); if ($v === '' || $v < '1900-01-02') return null; try { return new DateTimeImmutable(substr($v, 0, 10)); } catch (Throwable) { return null; } };
$itens = [];
foreach ($linhas as $r) {
    $fim = $dt($r['DATAFINAL'] ?? null); $ini = $dt($r['DATAINICIAL'] ?? null); $pct = max(0, min(100, (int)$r['STATUS']));
    $dias = $fim ? (int)$hoje->diff($fim)->format('%r%a') : null;
    $sit = $pct >= 100 ? 'concluida' : ($fim === null ? 'sem-prazo' : ($dias < 0 ? 'atrasada' : ($dias <= 7 ? 'vence' : 'no-prazo')));
    $mod = (string)$r['MODULO']; $orig = (int)$r['CODORIGEM'];
    $url = '';
    if (!empty($modulos[$mod][2]) && $orig > 0) $url = match ($mod) {
        'CONDICIONANTE' => 'manutencaolegal_licencas_condicionantesplanodeacao.php?filtros=' . rawurlencode(json_encode(['CODCONDICIONANTE' => (string)$orig])),
        'FORNECEDOR' => 'homologacaofornecedor_fornecedorxplanodeacao.php?filtros=' . rawurlencode(json_encode(['CODFORNECEDOR' => (string)$orig])),
        'NC' => 'naoconformidades_ocorrencia.php?codigo=' . $orig,
        default => '',
    };
    $itens[] = ['mod' => $mod, 'origem' => (string)$r['ORIGEM'], 'acao' => (string)$r['ACAO'], 'ini' => $ini, 'fim' => $fim, 'pct' => $pct, 'sit' => $sit, 'dias' => $dias, 'url' => $url, 'cod' => (int)$r['CODPLANOACAO']];
}
// Migração 362 (GER-5): ações concluídas em que o usuário é o avaliador da eficácia
if ($erro === '' && is_file(dirname(__DIR__) . '/classes/EficaciaPlanos.php')) {
    require_once dirname(__DIR__) . '/classes/EficaciaPlanos.php';
    try {
        foreach (EficaciaPlanos::pendentes($pdo, $uid) as $r) {
            $mod = (string)$r['MODULO'];
            if (empty($modulos[$mod][1])) continue;
            $itens[] = ['mod' => $mod, 'origem' => (string)$r['ORIGEM'], 'acao' => (string)$r['ACAO'], 'ini' => null, 'fim' => $dt($r['DATAFINAL'] ?? null), 'pct' => 100,
                'sit' => 'avaliar', 'dias' => null, 'url' => !empty($modulos[$mod][2]) ? EficaciaPlanos::url($mod, (int)$r['CODORIGEM']) : '', 'cod' => (int)$r['CODPLANOACAO']];
        }
    } catch (Throwable $ex) { error_log('minhas_acoes eficacia: ' . $ex->getMessage()); }
}
// ?contar=1: quantidade de ações não concluídas (número da aba em Minhas atividades)
if (!empty($_GET['contar'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $erro === '', 'total' => count(array_filter($itens, static fn($i) => $i['sit'] !== 'concluida'))]);
    exit;
}
$ordemSit = ['avaliar' => -1, 'atrasada' => 0, 'vence' => 1, 'no-prazo' => 2, 'sem-prazo' => 3, 'concluida' => 4];
usort($itens, static fn($a, $b) => [$ordemSit[$a['sit']], $a['fim']?->format('Ymd') ?? '99999999'] <=> [$ordemSit[$b['sit']], $b['fim']?->format('Ymd') ?? '99999999']);
$rotSit = [
    'avaliar' => $t('sit.avaliar', ['pt' => 'Avaliar eficácia', 'en' => 'Review effectiveness', 'es' => 'Evaluar eficacia']),
    'atrasada' => $t('sit.atrasada', ['pt' => 'Atrasada', 'en' => 'Overdue', 'es' => 'Atrasada']),
    'vence' => $t('sit.vence', ['pt' => 'Vence em até 7 dias', 'en' => 'Due within 7 days', 'es' => 'Vence en hasta 7 días']),
    'no-prazo' => $t('sit.no_prazo', ['pt' => 'No prazo', 'en' => 'On time', 'es' => 'En plazo']),
    'sem-prazo' => $t('sit.sem_prazo', ['pt' => 'Sem prazo', 'en' => 'No deadline', 'es' => 'Sin plazo']),
    'concluida' => $t('sit.concluida', ['pt' => 'Concluída', 'en' => 'Done', 'es' => 'Concluida']),
];
$cont = array_fill_keys(array_keys($rotSit), 0); foreach ($itens as $i) $cont[$i['sit']]++;
$fmt = static fn(?DateTimeImmutable $d): string => $d ? $d->format($idioma === 'en' ? 'm/d/Y' : 'd/m/Y') : '';
$theme = in_array((string)($_SESSION['layout_tema'] ?? ''), ['kinea', 'azul', 'verde', 'cinza'], true) ? (string)$_SESSION['layout_tema'] : 'kinea';
session_write_close();
require_once dirname(__DIR__) . '/components/grid_local.php';
$sinal = ['atrasada' => 'vencido', 'vence' => 'a-vencer', 'no-prazo' => 'no-prazo'];
$tituloAbrir = $t('abrir', ['pt' => 'Abrir o plano de ação no módulo', 'en' => 'Open the action plan in the module', 'es' => 'Abrir el plan de acción en el módulo']);
$rows = [];
foreach ($itens as $i) {
    $modNome = $modulos[$i['mod']][0] ?? $i['mod'];
    $acao = mb_strimwidth(trim($i['acao']), 0, 600, '…');
    $rows[] = [
        'attrs' => 'data-grupo="' . $e($i['sit'] . ($i['sit'] !== 'concluida' ? ' aberta' : '')) . '"',
        'open' => $i['url'] !== '' ? ['url' => $i['url'], 'title' => $modNome . ': ' . mb_strimwidth(trim($i['acao']), 0, 40, '…')] : [],
        'cells' => [
            'SITUACAO' => ['text' => $rotSit[$i['sit']], 'html' => '<span class="mac-sit ' . $e($i['sit']) . '">' . $e($rotSit[$i['sit']]) . '</span>', 'sort' => (string)$ordemSit[$i['sit']]],
            'MODULO' => ['text' => $modNome],
            'ACAO' => ['text' => $acao, 'title' => $acao],
            'ORIGEM' => ['text' => $i['origem'], 'title' => $i['origem']],
            'INICIO' => ['text' => $fmt($i['ini']), 'sort' => $i['ini']?->format('Y-m-d') ?? ''],
            'PRAZO' => ['text' => $fmt($i['fim']), 'html' => greenPortalGridLocalPrazo($fmt($i['fim']), $sinal[$i['sit']] ?? ''), 'sort' => $i['fim']?->format('Y-m-d') ?? '9999-12-31'],
            'REALIZADO' => ['text' => $i['pct'] . '%', 'html' => '<span class="mac-pct"><i style="width:' . (int)$i['pct'] . '%"></i></span>' . (int)$i['pct'] . '%', 'sort' => sprintf('%03d', $i['pct'])],
        ],
    ];
}
$abertas = count(array_filter($itens, static fn($i) => $i['sit'] !== 'concluida'));
$rotAbertas = $t('filtro.abertas', ['pt' => 'Em aberto (não concluídas)', 'en' => 'Open (not done)', 'es' => 'Abiertas (no concluidas)']);
?><!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($t('titulo', ['pt' => 'Minhas ações', 'en' => 'My actions', 'es' => 'Mis acciones'])) ?></title>
<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<style>
.mac{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.mac .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}
.mac-cards{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px}
.mac-card{border:1px solid var(--gp-border);border-radius:8px;padding:6px 12px;min-width:112px;background:#fff;cursor:pointer;text-align:left}
.mac-card b{display:block;font-size:18px;line-height:1.1}.mac-card small{color:var(--gp-muted)}.mac-card.ativo{outline:2px solid var(--gp-primary)}
.mac-card[data-sit=atrasada] b{color:#c0392b}.mac-card[data-sit=vence] b{color:#c47f00}.mac-card[data-sit=concluida] b{color:#2e7d4f}.mac-card[data-sit=avaliar] b{color:#1f4f9a}
.mac-sit{display:inline-block;border-radius:10px;padding:1px 8px;font-size:11px;white-space:nowrap;background:var(--gp-page, #f0f0e8)}
.mac-sit.avaliar{background:#e3ecfb;color:#1f4f9a}.mac-sit.atrasada{background:#fde4e1;color:#a5281b}.mac-sit.vence{background:#fff1d1;color:#8a5a00}.mac-sit.concluida{background:#dff2e7;color:#226b40}
.mac-pct{display:inline-block;width:56px;height:6px;border-radius:3px;background:var(--gp-border, #e1e1d8);vertical-align:middle;margin-right:5px;overflow:hidden}.mac-pct i{display:block;height:100%;background:var(--gp-primary,#062143)}
</style></head>
<body class="theme-<?= $e($theme) ?>" data-transacao="minhas_acoes"><main class="mac">
<?php if ($erro): ?><div class="alert alert-warning py-2"><?= $e($erro) ?></div><?php endif; ?>
<div class="mac-cards">
  <button type="button" class="mac-card" data-sit="aberta"><b><?= (int)$abertas ?></b><small><?= $e($t('filtro.abertas_curto', ['pt' => 'Em aberto', 'en' => 'Open', 'es' => 'Abiertas'])) ?></small></button>
  <?php foreach ($rotSit as $k => $r): ?><button type="button" class="mac-card" data-sit="<?= $e($k) ?>"><b><?= (int)$cont[$k] ?></b><small><?= $e($r) ?></small></button><?php endforeach; ?>
</div>
<?php greenPortalGridLocal([
    'transaction' => 'minhas_acoes', 'fragment_class' => 'mac-grid', 'id' => 'minhasAcoesGrid',
    'columns' => [
        'SITUACAO' => ['label' => $t('col.situacao', ['pt' => 'Situação', 'en' => 'Status', 'es' => 'Situación']), 'filter' => 'select', 'width' => '140px'],
        'MODULO' => ['label' => $t('col.modulo', ['pt' => 'Módulo', 'en' => 'Module', 'es' => 'Módulo']), 'filter' => 'select', 'width' => '170px'],
        'ACAO' => ['label' => $t('col.acao', ['pt' => 'Ação', 'en' => 'Action', 'es' => 'Acción'])],
        'ORIGEM' => ['label' => $t('col.origem', ['pt' => 'Origem', 'en' => 'Source', 'es' => 'Origen'])],
        'INICIO' => ['label' => $t('col.inicio', ['pt' => 'Início', 'en' => 'Start', 'es' => 'Inicio']), 'width' => '100px'],
        'PRAZO' => ['label' => $t('col.prazo', ['pt' => 'Prazo', 'en' => 'Deadline', 'es' => 'Plazo']), 'width' => '110px'],
        'REALIZADO' => ['label' => $t('col.realizado', ['pt' => 'Realizado', 'en' => 'Progress', 'es' => 'Realizado']), 'filter' => 'none', 'width' => '110px'],
    ],
    'rows' => $rows, 'open_button' => true, 'open_in_tab' => true, 'buttons' => ['columns' => true],
    'initial_group' => ['aberta', $rotAbertas],
    'empty' => $t('vazio', ['pt' => 'Nenhuma ação com estes filtros.', 'en' => 'No actions with these filters.', 'es' => 'Ninguna acción con estos filtros.']),
]); ?>
</main><?php greenPortalGridLocalScripts(); ?>
<script>
(function () {
  // Cartões: filtram o grid pela situação (clicar de novo volta para "Em aberto"); o "×" da barra mostra todas
  var sec = document.querySelector('.mac-grid'), cards = [].slice.call(document.querySelectorAll('.mac-card'));
  function marcar(v) { cards.forEach(function (c) { c.classList.toggle('ativo', c.getAttribute('data-sit') === v); }); }
  cards.forEach(function (c) {
    c.addEventListener('click', function () {
      var v = c.classList.contains('ativo') && c.getAttribute('data-sit') !== 'aberta' ? 'aberta' : c.getAttribute('data-sit');
      var alvo = cards.filter(function (x) { return x.getAttribute('data-sit') === v; })[0];
      sec.dispatchEvent(new CustomEvent('grid-local-grupo', { detail: { valor: v, rotulo: alvo ? alvo.querySelector('small').textContent : v } })); marcar(v);
    });
  });
  sec.addEventListener('click', function (ev) { if (ev.target.closest('.grid-local-grupo-aviso')) marcar(''); });
  marcar('aberta');
}());
</script></body></html>
