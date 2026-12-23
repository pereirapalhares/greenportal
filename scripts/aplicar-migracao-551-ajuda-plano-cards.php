<?php
declare(strict_types=1);

/*
 * Migração 551 (21/12/2026) — ajuda de Home › Meu plano da semana: os mini cards "Esta semana por módulo" (pedido do usuário).
 * Universal: trecho ajuda-551 em ajuda_transacoes (transação home_plano), PT/EN/ES. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-551-ajuda-plano-cards.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '551', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$H = [
    'pt' => '<h6>Esta semana por módulo</h6><p>À direita do grid, mini cards mostram por módulo quantas pendências estão vencidas ou vencem em até 7 dias (em vermelho, quantas já venceram). Clique num card para ver no grid só aquele módulo; clique de novo para tirar o filtro.</p>',
    'en' => '<h6>This week by module</h6><p>To the right of the grid, mini cards show for each module how many pending items are overdue or due within 7 days (in red, how many are already overdue). Click a card to see only that module in the grid; click again to remove the filter.</p>',
    'es' => '<h6>Esta semana por módulo</h6><p>A la derecha de la grilla, mini tarjetas muestran por módulo cuántos pendientes están vencidos o vencen en hasta 7 días (en rojo, cuántos ya vencieron). Haga clic en una tarjeta para ver en la grilla solo ese módulo; haga clic de nuevo para quitar el filtro.</p>',
];
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $x = null; $tr = '';
    foreach (['home_plano', 'HOME_PLANO'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) { $x = $l; $tr = $cand; } }
    }
    if (!$x) $rel['ajuda']['home_plano'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-551 -->.*?<!-- \/ajuda-551 -->/s', '', $t)) . "\n<!-- ajuda-551 -->" . $H[$lg] . '<!-- /ajuda-551 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
