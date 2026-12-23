<?php
declare(strict_types=1);

/*
 * Migração 555 (21/12/2026) — ajuda da Home: abas reorganizadas (Gestão em menu; Minhas pendências pelo botão do plano; Agenda só com eventos e tarefas).
 * Universal: trecho ajuda-555 em ajuda_transacoes (transação home, home_plano e da Agenda, as que existirem), PT/EN/ES. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-555-ajuda-home-abas.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '555', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$H = [
    'pt' => '<h6>Abas da Home</h6><p>As abas do dia a dia são Meu plano da semana, Dashboard pessoal, Agenda, Minhas atividades e Alertas. Minhas pendências abre pelo botão "Ver todas as pendências" do plano (é o mesmo conteúdo, sem o agrupamento). A Agenda mostra eventos, lembretes e tarefas com data; as pendências ficam no plano. Para gestores e administradores, o botão Gestão, no fim da barra, abre Minha equipe (só para quem tem equipe), Gestão de pendências, Transferências, Painel de bordo e Dashboard da empresa.</p>',
    'en' => '<h6>Home tabs</h6><p>The day-to-day tabs are My plan for the week, Personal dashboard, Agenda, My work and Alerts. My pending items opens from the plan\'s "See all pending items" button (same content, without the grouping). The Agenda shows events, reminders and dated tasks; pending items stay in the plan. For managers and administrators, the Management button, at the end of the bar, opens My team (only for those with a team), Pending items management, Handovers, Management dashboard and Company dashboard.</p>',
    'es' => '<h6>Pestañas de inicio</h6><p>Las pestañas del día a día son Mi plan de la semana, Panel personal, Agenda, Mis actividades y Alertas. Mis pendientes se abre con el botón "Ver todos los pendientes" del plan (mismo contenido, sin la agrupación). La Agenda muestra eventos, recordatorios y tareas con fecha; los pendientes quedan en el plan. Para gestores y administradores, el botón Gestión, al final de la barra, abre Mi equipo (solo para quien tiene equipo), Gestión de pendientes, Transferencias, Panel de control y Panel de la empresa.</p>',
];
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $x = null; $tr = '';
    foreach (['home', 'HOME', 'home_plano', 'HOME_PLANO'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) { $x = $l; $tr = $cand; } }
    }
    if (!$x) $rel['ajuda']['home_plano'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-555 -->.*?<!-- \/ajuda-555 -->/s', '', $t)) . "\n<!-- ajuda-555 -->" . $H[$lg] . '<!-- /ajuda-555 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda_cita_numeros_do_topo'] = preg_match('/vencem em 30 dias|due in 30 days/i', (string)($x['texto_pt'] ?? '') . (string)($x['texto_en'] ?? '')) ? 'sim' : 'não';
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
