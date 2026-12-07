<?php
declare(strict_types=1);

/*
 * Home › Painel de bordo (Revisão G item 5.3; 26/11/2026): quem fez e quem não fez, por usuário, nos módulos da empresa.
 * Para cada pessoa: pendências por módulo (vencidas e a vencer em 30 dias, a mesma regra de Minhas pendências), ações gravadas nos
 * últimos 30 dias (logs) e o último acesso, com a bandeira do caminho crítico:
 *   vermelha = tem pendência vencida e (3 ou mais vencidas ou nenhuma ação gravada em 30 dias);
 *   amarela  = tem vencida, ou mais de 5 a vencer;  verde = em dia.
 * Os módulos que aparecem são os que geram pendências na empresa (os contratados). ADMINISTRADOR e ADM DA EMPRESA veem todos;
 * o gestor vê a própria equipe. A lista de cada pendência fica em Gestão de pendências.
 * 06/12/2026: grid padrão do portal (P::grid: barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, Colunas,
 * paginação); a bandeira é uma coluna com filtro em lista (no lugar da caixa "Só críticas").
 * Leitura: MinhasPendencias (sp_crud_select em lote) e SELECT na view vw_logs_acoes (migração 421).
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/MinhasPendencias.php';
require_once dirname(__DIR__) . '/classes/PainelLateralService.php';
require_once dirname(__DIR__) . '/classes/UsuarioImagem.php';
use PaginaSimples as P;

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$perfil = strtoupper((string)preg_replace('/[\s_-]+/', ' ', (string)($_SESSION['usuario']['codigo_perfil'] ?? '')));
$adm = in_array($perfil, ['ADMINISTRADOR', 'ADM DA EMPRESA', 'ADM EMPRESA'], true);
P::abrir('DASHBOARD', false, in_array($perfil, ['ADMINISTRADOR', 'ADM DA EMPRESA', 'ADM EMPRESA', 'GESTOR'], true));
@set_time_limit(180);
$equipe = (new PainelLateralService(P::$pdo, P::$uid))->equipe();
$pessoas = [];
// sem a migração 421 (vw_usuarios_validade), lê a tabela de usuários
if (P::existe('vw_usuarios_validade')) { foreach (P::sel('vw_usuarios_validade', ['ATIVO' => 1], 20000) as $u) if ((int)($u['CODFORNECEDOR'] ?? 0) === 0) $pessoas[(int)$u['CODUSUARIO']] = $u; }
else foreach (P::sel('usuarios', ['ativo' => 1], 20000) as $u) if ((int)($u['CODFORNECEDOR'] ?? 0) === 0 && (int)($u['ATIVO'] ?? 0) === 1) $pessoas[(int)$u['CODUSUARIO']] = ['CODUSUARIO' => (int)$u['CODUSUARIO'], 'NOME' => trim((string)($u['NOME'] ?? '')) ?: (string)($u['USERID'] ?? ''), 'PERFIL' => '', 'ULTIMO_ACESSO' => $u['ULTIMO_ACESSO'] ?? null];
if (!$adm) $pessoas = array_intersect_key($pessoas, $equipe);
$det = MinhasPendencias::detalhePorUsuario(P::$pdo, array_keys($pessoas));
$acoes = [];
if (!P::existe('vw_logs_acoes')) $acoes = null; else try {
    $s = P::$pdo->prepare("SELECT `codusuario` AS U, COUNT(*) AS N FROM `vw_logs_acoes` WHERE `DATA_EVENTO` >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND UPPER(COALESCE(`acao`, '')) NOT IN ('ACESSAR', 'VISUALIZAR', 'LER', 'LISTAR', 'NEGADO', 'DOWNLOAD') GROUP BY `codusuario`");
    $s->execute(); foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $acoes[(int)$r['U']] = (int)$r['N']; $s->closeCursor();
} catch (Throwable) { $acoes = null; }
$pilares = [];
foreach ($det as $p) foreach ($p as $nome => $_) $pilares[$nome] = true;
$pilares = array_keys($pilares); sort($pilares, SORT_NATURAL | SORT_FLAG_CASE);
$linhas = [];
foreach ($pessoas as $id => $u) {
    $t = ['total' => 0, 'vencidas' => 0, 'avencer' => 0];
    foreach ($det[$id] ?? [] as $c) foreach ($t as $k => $_) $t[$k] += $c[$k];
    $fez = $acoes === null ? null : ($acoes[$id] ?? 0);
    $flag = $t['vencidas'] > 0 && ($t['vencidas'] >= 3 || $fez === 0) ? 'vermelha' : ($t['vencidas'] > 0 || $t['avencer'] > 5 ? 'amarela' : 'verde');
    $linhas[] = ['id' => $id, 'u' => $u, 't' => $t, 'fez' => $fez, 'flag' => $flag];
}
$ordem = ['vermelha' => 0, 'amarela' => 1, 'verde' => 2];
usort($linhas, static fn($a, $b) => [$ordem[$a['flag']], -$a['t']['vencidas'], -$a['t']['total'], (string)$a['u']['NOME']] <=> [$ordem[$b['flag']], -$b['t']['vencidas'], -$b['t']['total'], (string)$b['u']['NOME']]);
$cont = array_count_values(array_column($linhas, 'flag'));
$banco = (string)$_SESSION['tenant']['banco_dados'];
session_write_close();
$fmt = static fn(?string $d): array => P::celData($d, false);
$rotFlag = ['vermelha' => P::L('Crítica', 'Critical', 'Crítica'), 'amarela' => P::L('Em atenção', 'Attention', 'En atención'), 'verde' => P::L('Em dia', 'Up to date', 'Al día')];
$cols = [
    'BANDEIRA' => ['label' => P::L('Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '120px'],
    'PESSOA' => ['label' => P::L('Pessoa', 'Person', 'Persona'), 'width' => '230px'],
    'PERFIL' => ['label' => P::L('Perfil', 'Profile', 'Perfil'), 'filter' => 'select', 'width' => '150px'],
];
foreach ($pilares as $n => $p) $cols['P' . $n] = ['label' => $p, 'filter' => 'none', 'width' => '96px'];
$cols += [
    'TOTAL' => ['label' => P::L('Total', 'Total', 'Total'), 'filter' => 'none', 'width' => '80px'],
    'ACOES' => ['label' => P::L('Ações (30 dias)', 'Actions (30 days)', 'Acciones (30 días)'), 'filter' => 'none', 'width' => '96px'],
    'ACESSO' => ['label' => P::L('Último acesso', 'Last access', 'Último acceso'), 'width' => '120px'],
];
$rows = [];
foreach ($linhas as $l) {
    $u = $l['u']; $v = UsuarioImagem::fotoVersao($banco, $l['id']); $ini = mb_strtoupper(mb_substr(trim((string)$u['NOME']), 0, 1));
    $c = [
        'BANDEIRA' => ['text' => $rotFlag[$l['flag']], 'html' => '<i class="bi bi-flag-fill pb-flag pb-' . $l['flag'] . '"></i> ' . P::e($rotFlag[$l['flag']]), 'sort' => (string)$ordem[$l['flag']]],
        'PESSOA' => ['text' => (string)$u['NOME'], 'html' => '<span class="pb-av"' . ($v ? ' style="background-image:url(usuario_foto.php?u=' . $l['id'] . '&amp;v=' . $v . ')"' : '') . '>' . ($v ? '' : P::e($ini)) . '</span>' . P::e($u['NOME']), 'title' => (string)$u['NOME']],
        'PERFIL' => ['text' => (string)($u['PERFIL'] ?? '')],
    ];
    foreach ($pilares as $n => $p) {
        $x = $det[$l['id']][$p] ?? null;
        $c['P' . $n] = $x ? ['text' => (string)(int)$x['total'], 'sort' => sprintf('%06d', (int)$x['vencidas']) . sprintf('%06d', (int)$x['total']), 'html' => (int)$x['total'] . ($x['vencidas'] ? ' <span class="v">(' . (int)$x['vencidas'] . ')</span>' : '') . ($x['avencer'] ? ' <span class="a">+' . (int)$x['avencer'] . '</span>' : '')]
            : ['text' => '', 'sort' => '-1', 'html' => '<span class="text-muted">—</span>'];
    }
    $c['TOTAL'] = ['text' => (string)(int)$l['t']['total'], 'sort' => (string)(int)$l['t']['total'], 'html' => '<b>' . (int)$l['t']['total'] . '</b>' . ($l['t']['vencidas'] ? ' <span class="v">(' . (int)$l['t']['vencidas'] . ')</span>' : '')];
    $c['ACOES'] = $l['fez'] === null ? ['text' => '—', 'sort' => '-1'] : ['text' => (string)(int)$l['fez'], 'sort' => (string)(int)$l['fez']];
    $c['ACESSO'] = $fmt($u['ULTIMO_ACESSO'] ?? null);
    $rows[] = ['cells' => $c];
}
P::cabecalho(P::L('Painel de bordo', 'Management dashboard', 'Panel de control'), 'bi-flag', 'painel_bordo', '.ps{--ps-grid-altura:calc(100vh - 175px)}.pb-av{width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:var(--gp-border, #e1e1d8) center/cover no-repeat;font-size:10px;font-weight:600;margin-right:6px;vertical-align:middle}.pb-flag{font-size:14px}.pb-vermelha{color:#c62828}.pb-amarela{color:#e0a800}.pb-verde{color:#2f8a5f}.pb-grid td[data-column^="P"]:not([data-column="PESSOA"]):not([data-column="PERFIL"]),.pb-grid td[data-column="TOTAL"],.pb-grid td[data-column="ACOES"]{text-align:center}.pb-grid .v{color:#c62828;font-weight:600}.pb-grid .a{color:#b8860b}');
?>
<p class="ps-ajuda small mb-1"><?= P::e(P::L('Quem fez e quem não fez: pendências de cada pessoa por módulo (vencidas em vermelho, a vencer em 30 dias em amarelo), ações gravadas nos últimos 30 dias e último acesso. Bandeira vermelha = caminho crítico. Na célula: total de pendências, (vencidas) em vermelho e +a vencer em 30 dias.', 'Who did and who did not: each person\'s pending items per module (overdue in red, due in 30 days in yellow), actions saved in the last 30 days and last access. Red flag = critical path. In each cell: total pending, (overdue) in red and +due within 30 days.', 'Quién hizo y quién no: pendientes de cada persona por módulo (vencidos en rojo, por vencer en 30 días en amarillo), acciones grabadas en 30 días y último acceso. Bandera roja = camino crítico. En la celda: total de pendientes, (vencidos) en rojo y +por vencer en 30 días.')) ?></p>
<div class="d-flex gap-3 mb-1 small"><span><i class="bi bi-flag-fill pb-vermelha"></i> <?= (int)($cont['vermelha'] ?? 0) ?> <?= P::e(P::L('críticas', 'critical', 'críticas')) ?></span><span><i class="bi bi-flag-fill pb-amarela"></i> <?= (int)($cont['amarela'] ?? 0) ?> <?= P::e(P::L('em atenção', 'attention', 'en atención')) ?></span><span><i class="bi bi-flag-fill pb-verde"></i> <?= (int)($cont['verde'] ?? 0) ?> <?= P::e(P::L('em dia', 'up to date', 'al día')) ?></span></div>
<?php P::grid([
    'transaction' => 'painel_bordo', 'fragment_class' => 'pb-grid', 'id' => 'painelBordoGrid', 'columns' => $cols, 'rows' => $rows,
    'default_sort' => ['BANDEIRA', 'asc'], 'buttons' => ['columns' => true], 'page_size' => 50,
    'empty' => P::L('Ninguém na sua equipe.', 'No one in your team.', 'Nadie en su equipo.'),
]); ?>
<?php P::rodape(); ?>
