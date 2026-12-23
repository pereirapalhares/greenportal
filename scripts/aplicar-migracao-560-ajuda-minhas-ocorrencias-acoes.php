<?php
declare(strict_types=1);

/*
 * Migração 560 (23/12/2026) — ajuda de Não Conformidades › Minhas ocorrências: escolha "Ações pendentes / Ações finalizadas" no topo (como no legado) e lista das mais novas primeiro (pedido do usuário).
 * Universal: trecho ajuda-560 em ajuda_transacoes (transação naoconformidades_minhasocorrencias), PT/EN/ES. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-560-ajuda-minhas-ocorrencias-acoes.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '560', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$H = [
    'pt' => '<h6>Ações pendentes / Ações finalizadas</h6><p>No topo da tela, escolha <b>Ações pendentes</b> (padrão: as ocorrências que ainda não foram finalizadas) ou <b>Ações finalizadas</b> (as já encerradas), como no sistema anterior. O filtro da coluna Etapa continua valendo junto. A lista abre com as ocorrências mais novas primeiro.</p>',
    'en' => '<h6>Pending actions / Completed actions</h6><p>At the top of the screen, choose <b>Pending actions</b> (default: occurrences not yet closed) or <b>Completed actions</b> (already closed ones), as in the previous system. The Stage column filter still applies together. The list opens with the newest occurrences first.</p>',
    'es' => '<h6>Acciones pendientes / Acciones finalizadas</h6><p>En la parte superior de la pantalla, elija <b>Acciones pendientes</b> (predeterminado: las ocurrencias aún no finalizadas) o <b>Acciones finalizadas</b> (las ya cerradas), como en el sistema anterior. El filtro de la columna Etapa sigue valiendo junto. La lista abre con las ocurrencias más nuevas primero.</p>',
];
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $x = null; $tr = '';
    foreach (['naoconformidades_minhasocorrencias', 'NAOCONFORMIDADES_MINHASOCORRENCIAS', 'NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) { $x = $l; $tr = $cand; } }
    }
    if (!$x) $rel['ajuda']['naoconformidades_minhasocorrencias'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-560 -->.*?<!-- \/ajuda-560 -->/s', '', $t)) . "\n<!-- ajuda-560 -->" . $H[$lg] . '<!-- /ajuda-560 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
