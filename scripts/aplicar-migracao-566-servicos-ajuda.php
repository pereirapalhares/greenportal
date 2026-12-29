<?php
declare(strict_types=1);

/*
 * Migração 566 (28/12/2026) — Ajuda da tela Administração › Serviços. A 565 não achou a ajuda da transação "servicos"
 * (ajuda_transacoes sem a linha); aqui ela é criada em PT/EN/ES: o que a tela mostra, as 3 abas e as pendências dos ADMINISTRADORES.
 * Se a linha já existir, só garante o trecho da 565. Universal. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-566-servicos-ajuda.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '566', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $env = GreenPortalDatabase::env();
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $H = [
        'pt' => '<h6>Abas</h6><ul><li><b>Orquestrador</b>: problemas atuais, as 3 trilhas, o vigia e cada serviço (última execução, próxima, falhas, suspensão). Dê dois cliques num serviço para alterar o cadastro (só ADMINISTRADOR); o botão de histórico abre a aba Histórico já filtrada pelo serviço escolhido.</li><li><b>Tarefas do Windows</b>: todas as tarefas do Agendador do Windows nas pastas do greenportal, do legado e do MySQL — situação, quando roda, o que roda, última execução e resultado. Coletado pelo vigia a cada 10 min. A tela só mostra: ligar ou desligar tarefas continua sendo feito no servidor.</li><li><b>Histórico</b>: as últimas execuções dos serviços (o orquestrador guarda 30 dias), com duração, situação e mensagem. Para saber se o Relatório de pendencias rodou, filtre o serviço "Relatório de pendencias (NC)".</li></ul><h6>Pendências</h6><p>Quando um serviço falha, fica suspenso, um serviço diário não roda no dia ou uma tarefa do Windows termina com erro, os <b>ADMINISTRADORES</b> recebem uma pendência em Minhas pendências (módulo Serviços). Ela some sozinha quando o problema é resolvido.</p>',
        'en' => '<h6>Tabs</h6><ul><li><b>Orchestrator</b>: current problems, the 3 tracks, the watchdog and each service (last run, next run, failures, suspension). Double-click a service to change its settings (ADMINISTRATOR only); the history button opens the History tab filtered by the selected service.</li><li><b>Windows tasks</b>: all Windows Task Scheduler tasks in the greenportal, legacy and MySQL folders — status, schedule, what runs, last run and result. Collected by the watchdog every 10 min. The screen only shows them: enabling or disabling tasks is still done on the server.</li><li><b>History</b>: the latest service runs (the orchestrator keeps 30 days), with duration, status and message. To check whether the Pending items report ran, filter the service "Relatório de pendencias (NC)".</li></ul><h6>Pending items</h6><p>When a service fails, is suspended, a daily service does not run on the day or a Windows task ends with an error, the <b>ADMINISTRATORS</b> get a pending item in My pending items (Services module). It disappears by itself when the problem is solved.</p>',
        'es' => '<h6>Pestañas</h6><ul><li><b>Orquestador</b>: problemas actuales, las 3 pistas, el vigía y cada servicio (última ejecución, próxima, fallas, suspensión). Haga doble clic en un servicio para cambiar su registro (solo ADMINISTRADOR); el botón de historial abre la pestaña Historial filtrada por el servicio elegido.</li><li><b>Tareas de Windows</b>: todas las tareas del Programador de tareas de Windows en las carpetas del greenportal, del sistema anterior y de MySQL — situación, cuándo corre, qué corre, última ejecución y resultado. Recolectado por el vigía cada 10 min. La pantalla solo muestra: activar o desactivar tareas se sigue haciendo en el servidor.</li><li><b>Historial</b>: las últimas ejecuciones de los servicios (el orquestador guarda 30 días), con duración, situación y mensaje. Para saber si el Informe de pendientes corrió, filtre el servicio "Relatório de pendencias (NC)".</li></ul><h6>Pendientes</h6><p>Cuando un servicio falla, queda suspendido, un servicio diario no corre en el día o una tarea de Windows termina con error, los <b>ADMINISTRADORES</b> reciben un pendiente en Mis pendientes (módulo Servicios). Desaparece solo cuando se resuelve el problema.</p>',
    ];
    $INTRO = [
        'pt' => '<p>Mostra como estão os serviços que rodam em segundo plano no greenportal (exportações, IA, e-mails, sincronismo com o legado, Relatório de pendencias e outros). Eles são chamados pelo <b>orquestrador</b>, em 3 trilhas, a partir de tarefas do Agendador do Windows. O ADMINISTRADOR pode alterar o cadastro de um serviço e tirar uma suspensão; o ADM DA EMPRESA só consulta.</p>',
        'en' => '<p>Shows the status of the background services of greenportal (exports, AI, e-mails, legacy synchronization, Pending items report and others). They are called by the <b>orchestrator</b>, in 3 tracks, from Windows Task Scheduler tasks. The ADMINISTRATOR can change a service and remove a suspension; the COMPANY ADMIN can only view.</p>',
        'es' => '<p>Muestra cómo están los servicios que corren en segundo plano en greenportal (exportaciones, IA, e-mails, sincronización con el sistema anterior, Informe de pendientes y otros). Los llama el <b>orquestador</b>, en 3 pistas, desde tareas del Programador de tareas de Windows. El ADMINISTRADOR puede cambiar el registro de un servicio y quitar una suspensión; el ADM DE LA EMPRESA solo consulta.</p>',
    ];
    $TIT = ['pt' => 'Serviços', 'en' => 'Services', 'es' => 'Servicios'];
    $x = null;
    foreach (['servicos', 'SERVICOS'] as $cand) foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) $x = $l; }
    $d = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        $t = (string)($x['texto_' . $lg] ?? '');
        if (trim($t) === '') $t = $INTRO[$lg];
        $nv = rtrim((string)preg_replace('/\s*<!-- ajuda-565 -->.*?<!-- \/ajuda-565 -->/s', '', $t)) . "\n<!-- ajuda-565 -->" . $H[$lg] . '<!-- /ajuda-565 -->';
        if ($nv !== (string)($x['texto_' . $lg] ?? '')) $d['texto_' . $lg] = $nv;
        if (trim((string)($x['titulo_' . $lg] ?? '')) === '') $d['titulo_' . $lg] = $TIT[$lg];
    }
    if (!$x) { $rel['ajuda'] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'servicos', 'ativo' => 1] + $d); }
    else { $rel['ajuda'] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada'; if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d); }
    $c = $u->query('SELECT coletada_em, tarefas, erro FROM orq_tarefas_windows_coleta WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $rel['tarefas_windows'] = ['coletada_em' => $c['coletada_em'] ?? null, 'tarefas' => $c['tarefas'] ?? null, 'aviso_da_coleta' => $c['erro'] ?? null];
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
