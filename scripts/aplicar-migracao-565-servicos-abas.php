<?php
declare(strict_types=1);

/*
 * Migração 565 (28/12/2026) — Administração › Serviços em abas (Orquestrador, Tarefas do Windows, Histórico), decisão do usuário:
 * "completar a tela Serviços com o que falta, em abas ... Só para os ADMINISTRADORES, só mostrar". Universal (guniversal_dbp):
 *   orq_tarefas_windows (+ orq_tarefas_windows_coleta) — todas as tarefas das pastas raiz, GreenSolutions, GreenPortal e MySQL do
 *     Agendador, gravadas pelo vigia a cada 10 min (sp_orq_tarefas_windows_gravar). Só leitura: a tela não mexe no Agendador.
 *   sp_orq_tarefas_windows_listar — para a aba Tarefas do Windows (situação, resultado em texto, papel da tarefa).
 *   sp_orq_avisos_abertos — avisos em aberto do vigia, que viram pendência dos ADMINISTRADORES (Home › Minhas pendências).
 *   sp_orq_saude ganha 3 problemas (entre as marcas m565): serviço com falha (diário: 1 falha; os outros: 2 seguidas), serviço
 *     diário que não rodou hoje (3 h depois do horário) e tarefa do Windows ativa cujo último resultado foi erro. O vigia abre o aviso
 *     (e o alerta aos administradores, como já fazia) e o fecha sozinho quando o problema some.
 * A nova sp_orq_saude é testada antes como sp_orq_saude_teste565 (criada e apagada). Ajuda da tela atualizada (PT/EN/ES).
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-565-servicos-abas.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '565', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$env = GreenPortalDatabase::env();
try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($u): array {
        $s = $u->prepare($sql); $s->execute($a); $r = [];
        do { try { $x = $s->fetchAll(PDO::FETCH_ASSOC); if ($x && !$r) $r = $x; } catch (Throwable) {} } while ($s->nextRowset());
        $s->closeCursor(); return $r;
    };
    $existe = static fn(string $t): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t])[0]['n'] > 0;
    foreach (['orq_servicos', 'orq_trilhas', 'orq_avisos'] as $t) if (!$existe($t)) throw new RuntimeException("o universal não tem $t (migrações 352 e 353)");

    $ddl = [
        'orq_tarefas_windows' => "CREATE TABLE IF NOT EXISTS orq_tarefas_windows (
            codtarefa INT UNSIGNED NOT NULL AUTO_INCREMENT, pasta VARCHAR(200) NOT NULL, nome VARCHAR(200) NOT NULL, estado VARCHAR(20) NULL,
            ultima DATETIME NULL, proxima DATETIME NULL, resultado BIGINT NULL, acao VARCHAR(1000) NULL, gatilho VARCHAR(500) NULL, autor VARCHAR(200) NULL,
            coletada_em DATETIME NOT NULL, PRIMARY KEY (codtarefa), UNIQUE KEY uk_orq_tarefas_windows (pasta, nome)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'orq_tarefas_windows_coleta' => "CREATE TABLE IF NOT EXISTS orq_tarefas_windows_coleta (
            id TINYINT UNSIGNED NOT NULL, coletada_em DATETIME NULL, tarefas INT NULL, erro VARCHAR(900) NULL, PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'orq_tarefas_windows_coleta_linha' => 'INSERT IGNORE INTO orq_tarefas_windows_coleta (id) VALUES (1)',
    ];
    $orq = "'GreenPortal-Orquestrador-T1','GreenPortal-Orquestrador-T2','GreenPortal-Orquestrador-T3','GreenPortal-Orquestrador-Vigia'";
    // as tarefas que o orquestrador substituiu (scripts\criar-agendamento-orquestrador.ps1 -Ativar)
    $antigas = "'GreenPortal-AgendaWorker','GreenPortal-BuscaWorker','GreenPortal-ContentWorker','GreenPortal-DocumentosHomologacao','GreenPortal-EmailWorker',"
        . "'GreenPortal-ExportWorker','GreenPortal-GedWorker','GreenPortal-IaConsumo','GreenPortal-IaWorker','GreenPortal-Migracao-Worker','GreenPortal-NcLembretes',"
        . "'GreenPortal-NotificationWorker','GreenPortal-OcrWorker','GreenPortal-ProtocoloHomologacao','GreenPortal-RankingFornecedores','GreenPortal-RelatoriosHomologacao',"
        . "'GreenPortal-ResponsibilityWorker','GreenPortal-ResumoHomologacao','GreenPortal-ServiceMonitor','GreenPortal-SincronismoWorker','GreenPortal-VisualizadorWorker','GreenPortal-WorkflowWorker'";
    $ok = '0, 267008, 267009, 267011, 267014, 2147750687'; // sucesso, pronta, rodando, ainda não rodou, encerrada pelo usuário, já estava rodando
    $sp = [];
    $sp['sp_orq_tarefas_windows_gravar'] = "CREATE PROCEDURE sp_orq_tarefas_windows_gravar(IN p_json JSON, IN p_erro VARCHAR(900)) BEGIN
        DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
        START TRANSACTION;
        DELETE FROM orq_tarefas_windows;
        INSERT INTO orq_tarefas_windows (pasta, nome, estado, ultima, proxima, resultado, acao, gatilho, autor, coletada_em)
        SELECT DISTINCT j.pasta, j.nome, j.estado, NULLIF(j.ultima, ''), NULLIF(j.proxima, ''), j.resultado, j.acao, j.gatilho, j.autor, NOW()
          FROM JSON_TABLE(p_json, '$[*]' COLUMNS (pasta VARCHAR(200) PATH '$.pasta', nome VARCHAR(200) PATH '$.nome', estado VARCHAR(20) PATH '$.estado',
               ultima VARCHAR(19) PATH '$.ultima', proxima VARCHAR(19) PATH '$.proxima', resultado BIGINT PATH '$.resultado', acao VARCHAR(1000) PATH '$.acao',
               gatilho VARCHAR(500) PATH '$.gatilho', autor VARCHAR(200) PATH '$.autor')) j
         WHERE COALESCE(j.nome, '') <> '';
        UPDATE orq_tarefas_windows_coleta SET coletada_em = NOW(), tarefas = (SELECT COUNT(*) FROM orq_tarefas_windows), erro = p_erro WHERE id = 1;
        COMMIT;
    END";
    $sp['sp_orq_tarefas_windows_listar'] = "CREATE PROCEDURE sp_orq_tarefas_windows_listar() BEGIN
        SELECT w.codtarefa, w.pasta, w.nome, w.estado,
               CASE w.estado WHEN 'READY' THEN 'Pronta' WHEN 'RUNNING' THEN 'Rodando' WHEN 'QUEUED' THEN 'Na fila' WHEN 'DISABLED' THEN 'Desativada' ELSE w.estado END AS situacao,
               CASE WHEN w.nome IN ($orq) THEN 'Orquestrador' WHEN w.nome IN ($antigas) THEN 'Substituída pelo orquestrador' ELSE 'Outra' END AS papel,
               w.gatilho, w.acao, w.ultima, w.proxima, w.resultado,
               CASE WHEN w.ultima IS NULL THEN 'Ainda não rodou' WHEN w.resultado = 0 THEN 'Sucesso' WHEN w.resultado = 267009 THEN 'Rodando'
                    WHEN w.resultado = 267011 THEN 'Ainda não rodou' WHEN w.resultado = 267014 THEN 'Encerrada pelo usuário' WHEN w.resultado = 267008 THEN 'Pronta'
                    WHEN w.resultado = 2147750687 THEN 'Já estava rodando' ELSE CONCAT('Erro (0x', LPAD(HEX(w.resultado), 8, '0'), ')') END AS resultado_texto,
               (w.estado IN ('READY','RUNNING','QUEUED') AND w.ultima IS NOT NULL AND w.resultado NOT IN ($ok)) AS com_erro,
               w.autor, w.coletada_em, c.erro AS erro_coleta
          FROM orq_tarefas_windows w CROSS JOIN orq_tarefas_windows_coleta c WHERE c.id = 1
         ORDER BY (w.nome IN ($orq)) DESC, w.estado = 'DISABLED', w.pasta, w.nome;
    END";
    $sp['sp_orq_avisos_abertos'] = "CREATE PROCEDURE sp_orq_avisos_abertos() BEGIN
        SELECT a.codaviso, a.chave, a.tipo, a.gravidade, a.banco, a.titulo, a.mensagem, a.aberto_em
          FROM orq_avisos a WHERE a.resolvido_em IS NULL ORDER BY a.gravidade = 'ERRO' DESC, a.aberto_em;
    END";

    // problemas novos em sp_orq_saude (mesmas colunas: chave, tipo, gravidade, banco, titulo, mensagem, ordem)
    $extra = "UNION ALL /* m565 */
  SELECT LEFT(CONCAT('SERVICO_FALHOU_', s.codigo), 120), 'SERVICO', 'ERRO', NULL, CONCAT('Serviço com falha: ', s.nome),
         CONCAT('Última execução em ', DATE_FORMAT(s.ultima_inicio, '%d/%m/%Y %H:%i'), ': ', s.ultima_status, ' (', s.falhas_seguidas, ' falha(s) seguida(s))',
                IF(COALESCE(s.ultima_mensagem, '') = '', '', CONCAT(' — ', LEFT(s.ultima_mensagem, 400))), '. Veja a aba Histórico de Administração › Serviços.'), 3
    FROM orq_servicos s JOIN orq_trilhas t ON t.trilha = s.trilha
   WHERE s.ativo = 1 AND t.ativo = 1 AND t.modo = 'EXECUTAR' AND (s.suspenso_ate IS NULL OR s.suspenso_ate <= NOW())
     AND s.ultima_status IN ('ERRO', 'TEMPO_ESGOTADO', 'ABANDONADA') AND (s.horario IS NOT NULL OR s.falhas_seguidas >= 2)
  UNION ALL
  SELECT LEFT(CONCAT('SERVICO_ATRASADO_', s.codigo), 120), 'SERVICO', 'AVISO', NULL, CONCAT('Serviço diário não rodou hoje: ', s.nome),
         CONCAT('Deveria rodar às ', TIME_FORMAT(s.horario, '%H:%i'), '; última execução ', IF(s.ultima_inicio IS NULL, 'nunca', DATE_FORMAT(s.ultima_inicio, '%d/%m/%Y %H:%i')),
                '. Confira se a trilha ', s.trilha, ' está rodando (pode estar presa num serviço demorado, como o sincronismo).'), 3
    FROM orq_servicos s JOIN orq_trilhas t ON t.trilha = s.trilha
   WHERE s.ativo = 1 AND t.ativo = 1 AND t.modo = 'EXECUTAR' AND s.horario IS NOT NULL AND s.codexecucao_atual IS NULL
     AND (s.suspenso_ate IS NULL OR s.suspenso_ate <= NOW())
     AND (COALESCE(s.dias_semana, '') = '' OR FIND_IN_SET(WEEKDAY(CURDATE()) + 1, s.dias_semana) > 0)
     AND CURTIME() >= ADDTIME(s.horario, '03:00:00') AND (s.ultima_inicio IS NULL OR DATE(s.ultima_inicio) < CURDATE())
  UNION ALL
  SELECT LEFT(CONCAT('TAREFA_WINDOWS_', w.nome), 120), 'TAREFA', 'AVISO', NULL, CONCAT('Tarefa do Windows com erro: ', w.nome),
         CONCAT('Última execução em ', DATE_FORMAT(w.ultima, '%d/%m/%Y %H:%i'), ' terminou com o código 0x', LPAD(HEX(w.resultado), 8, '0'), ' (pasta ', w.pasta, ').',
                ' Veja a aba Tarefas do Windows de Administração › Serviços.'), 3
    FROM orq_tarefas_windows w
   WHERE w.coletada_em >= NOW() - INTERVAL 30 MINUTE AND w.estado IN ('READY', 'RUNNING', 'QUEUED') AND w.ultima IS NOT NULL AND w.resultado NOT IN ($ok)
  /* /m565 */
  ";

    $rel['universal'] = [];
    foreach ($ddl as $k => $sql) {
        if (str_starts_with($k, 'orq_') && !str_ends_with($k, '_linha') && $existe($k)) { $rel['universal'][$k] = 'já existe'; continue; }
        if ($simular) { $rel['universal'][$k] = 'será criado'; continue; }
        $u->exec($sql); $rel['universal'][$k] = 'ok';
    }
    // a sp_orq_tarefas_windows_listar lê as tabelas novas: na simulação só a gravação/listagem não é testada
    foreach ($sp as $nome => $sql) {
        if ($simular) { $rel['universal'][$nome] = 'será criada'; continue; }
        $u->exec("DROP PROCEDURE IF EXISTS `$nome`"); $u->exec($sql); $rel['universal'][$nome] = 'ok';
    }

    // sp_orq_saude: injeta os 3 problemas antes do bloco do vigia (VIGIA_PARADO); testa como sp_orq_saude_teste565
    $cria = (string)($q('SHOW CREATE PROCEDURE `sp_orq_saude`')[0]['Create Procedure'] ?? '');
    if ($cria === '') throw new RuntimeException('não consegui ler a sp_orq_saude');
    $cria = (string)preg_replace('/UNION ALL \/\* m565 \*\/.*?\/\* \/m565 \*\/\s*/s', '', $cria);
    $cria = (string)preg_replace('/^CREATE\s+DEFINER=\S+\s+PROCEDURE/i', 'CREATE PROCEDURE', $cria);
    if (!preg_match("/UNION ALL\s+SELECT\s+'VIGIA_PARADO'/", $cria, $m, PREG_OFFSET_CAPTURE)) throw new RuntimeException("não encontrei o bloco VIGIA_PARADO na sp_orq_saude: nada alterado");
    $nova = substr($cria, 0, $m[0][1]) . $extra . substr($cria, $m[0][1]);
    if ($simular && !$existe('orq_tarefas_windows')) {
        $rel['sp_orq_saude'] = 'será alterada (+3 problemas); o teste roda na aplicação, depois de criar orq_tarefas_windows';
    } else {
        $teste = (string)preg_replace('/^CREATE PROCEDURE\s+`?sp_orq_saude`?/i', 'CREATE PROCEDURE `sp_orq_saude_teste565`', $nova);
        $u->exec('DROP PROCEDURE IF EXISTS `sp_orq_saude_teste565`');
        $u->exec($teste);
        try { $agora = $q('CALL sp_orq_saude_teste565()'); } finally { $u->exec('DROP PROCEDURE IF EXISTS `sp_orq_saude_teste565`'); }
        $rel['problemas_com_a_nova'] = array_map(static fn($r) => $r['gravidade'] . ' · ' . $r['titulo'], $agora);
        if ($simular) $rel['sp_orq_saude'] = 'será alterada (+3 problemas); teste ok';
        else { $u->exec('DROP PROCEDURE IF EXISTS `sp_orq_saude`'); $u->exec($nova); $rel['sp_orq_saude'] = 'alterada (+3 problemas)'; }
    }

    // ajuda da tela
    $H = [
        'pt' => '<h6>Abas</h6><ul><li><b>Orquestrador</b>: problemas atuais, as 3 trilhas, o vigia e cada serviço (última execução, próxima, falhas, suspensão). Dê dois cliques num serviço para alterar o cadastro (só ADMINISTRADOR); o botão de histórico abre a aba Histórico já filtrada pelo serviço escolhido.</li><li><b>Tarefas do Windows</b>: todas as tarefas do Agendador do Windows nas pastas do greenportal, do legado e do MySQL — situação, quando roda, o que roda, última execução e resultado. Coletado pelo vigia a cada 10 min. A tela só mostra: ligar ou desligar tarefas continua sendo feito no servidor.</li><li><b>Histórico</b>: as últimas execuções dos serviços (o orquestrador guarda 30 dias), com duração, situação e mensagem. Para saber se o Relatório de pendencias rodou, filtre o serviço "Relatório de pendencias (NC)".</li></ul><h6>Pendências</h6><p>Quando um serviço falha, fica suspenso, um serviço diário não roda no dia ou uma tarefa do Windows termina com erro, os <b>ADMINISTRADORES</b> recebem uma pendência em Minhas pendências (módulo Serviços). Ela some sozinha quando o problema é resolvido.</p>',
        'en' => '<h6>Tabs</h6><ul><li><b>Orchestrator</b>: current problems, the 3 tracks, the watchdog and each service (last run, next run, failures, suspension). Double-click a service to change its settings (ADMINISTRATOR only); the history button opens the History tab filtered by the selected service.</li><li><b>Windows tasks</b>: all Windows Task Scheduler tasks in the greenportal, legacy and MySQL folders — status, schedule, what runs, last run and result. Collected by the watchdog every 10 min. The screen only shows them: enabling or disabling tasks is still done on the server.</li><li><b>History</b>: the latest service runs (the orchestrator keeps 30 days), with duration, status and message. To check whether the Pending items report ran, filter the service "Relatório de pendencias (NC)".</li></ul><h6>Pending items</h6><p>When a service fails, is suspended, a daily service does not run on the day or a Windows task ends with an error, the <b>ADMINISTRATORS</b> get a pending item in My pending items (Services module). It disappears by itself when the problem is solved.</p>',
        'es' => '<h6>Pestañas</h6><ul><li><b>Orquestador</b>: problemas actuales, las 3 pistas, el vigía y cada servicio (última ejecución, próxima, fallas, suspensión). Haga doble clic en un servicio para cambiar su registro (solo ADMINISTRADOR); el botón de historial abre la pestaña Historial filtrada por el servicio elegido.</li><li><b>Tareas de Windows</b>: todas las tareas del Programador de tareas de Windows en las carpetas del greenportal, del sistema anterior y de MySQL — situación, cuándo corre, qué corre, última ejecución y resultado. Recolectado por el vigía cada 10 min. La pantalla solo muestra: activar o desactivar tareas se sigue haciendo en el servidor.</li><li><b>Historial</b>: las últimas ejecuciones de los servicios (el orquestador guarda 30 días), con duración, situación y mensaje. Para saber si el Informe de pendientes corrió, filtre el servicio "Relatório de pendencias (NC)".</li></ul><h6>Pendientes</h6><p>Cuando un servicio falla, queda suspendido, un servicio diario no corre en el día o una tarea de Windows termina con error, los <b>ADMINISTRADORES</b> reciben un pendiente en Mis pendientes (módulo Servicios). Desaparece solo cuando se resuelve el problema.</p>',
    ];
    $x = null;
    foreach (['servicos', 'SERVICOS'] as $cand) foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) $x = $l; }
    if (!$x) $rel['ajuda'] = 'sem ajuda cadastrada para "servicos": nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) { $t = (string)($x['texto_' . $lg] ?? ''); $nv = rtrim((string)preg_replace('/\s*<!-- ajuda-565 -->.*?<!-- \/ajuda-565 -->/s', '', $t)) . "\n<!-- ajuda-565 -->" . $H[$lg] . '<!-- /ajuda-565 -->'; if ($nv !== $t) $d['texto_' . $lg] = $nv; }
        $rel['ajuda'] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
