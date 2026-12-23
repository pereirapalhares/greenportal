<?php
declare(strict_types=1);

/*
 * Migração 554 (21/12/2026) — ajuda de Home › Meu plano da semana: abas por módulo sempre visíveis (com 0) e sem a faixa do topo (pedido do usuário).
 * Universal: trecho ajuda-554 em ajuda_transacoes (transação home_plano), PT/EN/ES. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-554-ajuda-plano-abas.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '554', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$H = [
    'pt' => '<h6>Abas por módulo</h6><p>Acima do grid há uma aba para cada módulo que você pode ver (Licenças, Requisitos legais, Não conformidades, Homologação de Fornecedores…), com a quantidade de pendências. A aba aparece mesmo quando o módulo está em dia: mostra 0 e, ao clicar, "Nenhuma pendência". A aba Todas mostra tudo.</p>',
    'en' => '<h6>Tabs by module</h6><p>Above the grid there is one tab for each module you can see (Licenses, Legal requirements, Nonconformities, Supplier Homologation…), with the number of pending items. The tab shows even when the module is up to date: it shows 0 and, when clicked, "No pending items". The All tab shows everything.</p>',
    'es' => '<h6>Pestañas por módulo</h6><p>Encima de la grilla hay una pestaña para cada módulo que usted puede ver (Licencias, Requisitos legales, No conformidades, Homologación de Proveedores…), con la cantidad de pendientes. La pestaña aparece aun cuando el módulo está al día: muestra 0 y, al hacer clic, "Ningún pendiente". La pestaña Todas muestra todo.</p>',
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
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-554 -->.*?<!-- \/ajuda-554 -->/s', '', $t)) . "\n<!-- ajuda-554 -->" . $H[$lg] . '<!-- /ajuda-554 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda_cita_numeros_do_topo'] = preg_match('/vencem em 30 dias|due in 30 days/i', (string)($x['texto_pt'] ?? '') . (string)($x['texto_en'] ?? '')) ? 'sim' : 'não';
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
