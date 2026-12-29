<?php
declare(strict_types=1);

/*
 * Migração 576 (29/12/2026) — ajuda do Meu plano da semana (home_plano): os totais por módulo viraram cards e o grid abre em
 * popup com dois cliques no card (pedido do usuário). Acrescenta o trecho <!-- ml576 --> no texto da ajuda (pt/en/es), sem apagar
 * o resto; se a ajuda não existir, inclui só esse trecho. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-576-ajuda-plano-cards.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '576', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$M = '<!-- ml576 -->';
$H = [
    'pt' => $M . '<h5>Cards por módulo</h5><p>Os totais ficam em cards: <b>Todas</b> e um card por módulo, com a quantidade de pendências e quantas estão vencidas. <b>Dois cliques</b> num card (ou Enter) abrem o grid num popup só com as pendências daquele módulo; no grid, dois cliques na linha abrem a tela da pendência. Os cards de "Esta semana por módulo", à direita, também abrem o popup com dois cliques.</p>',
    'en' => $M . '<h5>Cards by module</h5><p>The totals are shown as cards: <b>All</b> and one card per module, with the number of pending items and how many are overdue. <b>Double-click</b> a card (or press Enter) to open the grid in a popup with only that module\'s pending items; in the grid, double-click a row to open the pending item screen. The "This week by module" cards on the right also open the popup with a double-click.</p>',
    'es' => $M . '<h5>Tarjetas por módulo</h5><p>Los totales aparecen en tarjetas: <b>Todas</b> y una tarjeta por módulo, con la cantidad de pendientes y cuántos están vencidos. <b>Doble clic</b> en una tarjeta (o Enter) abre la grilla en un popup solo con los pendientes de ese módulo; en la grilla, doble clic en la fila abre la pantalla del pendiente. Las tarjetas de "Esta semana por módulo", a la derecha, también abren el popup con doble clic.</p>',
];
$TIT = ['pt' => 'Meu plano da semana', 'en' => 'My plan for the week', 'es' => 'Mi plan de la semana'];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'home_plano'; $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    $d = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        $atual = (string)($x['texto_' . $lg] ?? '');
        if (!str_contains($atual, $M)) $d['texto_' . $lg] = $atual . $H[$lg];
    }
    if (!$x) {
        foreach ($TIT as $lg => $tt) $d['titulo_' . $lg] = $tt;
        $rel['ajuda'] = $simular ? 'será incluída' : 'incluída';
        if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d);
    } else {
        $rel['ajuda'] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
