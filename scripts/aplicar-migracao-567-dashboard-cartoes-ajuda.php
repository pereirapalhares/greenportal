<?php
declare(strict_types=1);

/*
 * Migração 567 (29/12/2026) — Ajuda do Dashboard pessoal em cartões (lg1038/lg1039). Acrescenta (ou atualiza) o trecho
 * ajuda-567 em PT/EN/ES na ajuda das transações "dashboard" e "home" (as que existirem). Universal. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-567-dashboard-cartoes-ajuda.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '567', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$H = [
    'pt' => '<h6>Dashboard pessoal em cartões</h6><p>Cada aba mostra só cartões, em dois grupos: <b>Precisam da minha ação</b> (vermelho e laranja) e <b>Acompanhamento</b>. Cartão com 0 fica apagado. <b>Dê dois cliques</b> (ou Enter) num cartão para abrir a lista dele num popup, já filtrada; o cabeçalho do popup mostra de onde ele veio. Os cartões que levam a outra tela abrem a tela em popup; os da Visão geral que resumem uma aba abrem essa aba.</p>',
    'en' => '<h6>Personal dashboard in cards</h6><p>Each tab shows only cards, in two groups: <b>Need my action</b> (red and orange) and <b>Monitoring</b>. Cards with 0 are dimmed. <b>Double-click</b> (or press Enter on) a card to open its list in a popup, already filtered; the popup header shows where it came from. Cards that lead to another screen open it in a popup; the Overview cards that summarize a tab open that tab.</p>',
    'es' => '<h6>Panel personal en tarjetas</h6><p>Cada pestaña muestra solo tarjetas, en dos grupos: <b>Necesitan mi acción</b> (rojo y naranja) y <b>Seguimiento</b>. La tarjeta con 0 queda atenuada. <b>Haga doble clic</b> (o Enter) en una tarjeta para abrir su lista en un popup, ya filtrada; el encabezado del popup muestra de dónde viene. Las tarjetas que llevan a otra pantalla la abren en popup; las de la Visión general que resumen una pestaña abren esa pestaña.</p>',
];
try {
    $env = GreenPortalDatabase::env();
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach (['dashboard', 'home'] as $tr) {
        $x = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
        if (!$x) { $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito'; continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) { $t = (string)($x['texto_' . $lg] ?? ''); $nv = rtrim((string)preg_replace('/\s*<!-- ajuda-567 -->.*?<!-- \/ajuda-567 -->/s', '', $t)) . "\n<!-- ajuda-567 -->" . $H[$lg] . '<!-- /ajuda-567 -->'; if ($nv !== $t) $d['texto_' . $lg] = $nv; }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
