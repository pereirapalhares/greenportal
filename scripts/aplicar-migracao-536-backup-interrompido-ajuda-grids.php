<?php
declare(strict_types=1);

/*
 * Migração 536 (18/12/2026, lote lg890).
 * 1. Backup interrompido (Administração › Backup): o backup nº 1 (manual, 26/10/2026) ficou "Em execução" para sempre. O serviço parou
 *    no meio e, como o serviço BACKUP_WORKER está desligado no orquestrador, ninguém mais o encerrou. Enquanto ele estava "Em execução",
 *    nenhum backup novo podia ser pedido (sp_backup_solicitar recusa) nem agendado (sp_backup_worker_agendar não põe na fila).
 *    - procedure nova sp_backup_interrompidos_encerrar (e a interna sp_backup_interrompidos_encerrar_int): quando o bloqueio do serviço
 *      (GET_LOCK 'greenportal_backup_worker') está livre, ou seja, o serviço não está rodando, o backup "Em execução" há mais de
 *      10 minutos vira ERRO ("Interrompido...") e o "Cancelando" vira CANCELADO. Nada é apagado; a pasta parcial fica registrada.
 *    - sp_backup_solicitar e sp_backup_cancelar passam a chamar a interna antes; a tela chama a pública ao abrir.
 *    - roda agora uma vez e informa a situação do serviço BACKUP_WORKER e se BACKUP_DIR está configurado (sem mostrar o valor).
 * 2. Ajuda das listas (revisão dos grids, lg881 a lg889): texto comum PORTAL_GRIDS em ajuda_transacoes (PT/EN/ES) — duplo clique,
 *    Ficha do registro e Detalhes da linha. principal/setup_ajuda.php mostra esse texto no fim da Ajuda de cada tela.
 * 3. Guia do usuário: termos "Duplo clique", "Ficha do registro" e "Detalhes da linha" no assunto geral do portal.
 * lg893: a situação do backup sai em minúsculas (o implantar.php trata texto começando por "ERRO" como falha).
 * lg891: a lista de backups no relatório usa "mensagem" (a coluna erro fazia o implantar.php achar que a migração falhou).
 * Uso: php scripts\aplicar-migracao-536-backup-interrompido-ajuda-grids.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '536', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'backup' => [], 'ajuda' => [], 'guia' => []];

$SP = [];
$SP['sp_backup_interrompidos_encerrar_int'] = "CREATE PROCEDURE sp_backup_interrompidos_encerrar_int(OUT p_qtd INT) BEGIN
 DECLARE v_a INT DEFAULT 0; DECLARE v_b INT DEFAULT 0;
 SET p_qtd = 0;
 IF IS_FREE_LOCK('greenportal_backup_worker') = 1 THEN
   UPDATE backup_execucoes SET status = 'ERRO', finalizado_em = NOW(),
          erro = CONCAT('Interrompido: o serviço de backup parou durante a execução e não estava mais rodando. Encerrado automaticamente em ', DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i'), '.')
    WHERE status = 'EM_EXECUCAO' AND COALESCE(iniciado_em, solicitado_em) < NOW() - INTERVAL 10 MINUTE;
   SET v_a = ROW_COUNT();
   UPDATE backup_execucoes SET status = 'CANCELADO', finalizado_em = NOW(),
          erro = 'Cancelado pelo usuário durante o backup (o serviço parou antes de concluir o cancelamento)'
    WHERE status = 'CANCELANDO' AND COALESCE(iniciado_em, solicitado_em) < NOW() - INTERVAL 10 MINUTE;
   SET v_b = ROW_COUNT();
   SET p_qtd = v_a + v_b;
 END IF; END";
$SP['sp_backup_interrompidos_encerrar'] = "CREATE PROCEDURE sp_backup_interrompidos_encerrar() BEGIN
 DECLARE v_qtd INT DEFAULT 0;
 CALL sp_backup_interrompidos_encerrar_int(v_qtd);
 SELECT v_qtd AS encerrados; END";
$SP['sp_backup_solicitar'] = "CREATE PROCEDURE sp_backup_solicitar(IN p_usuario BIGINT, IN p_usuario_nome VARCHAR(200)) BEGIN
 DECLARE v_qtd INT DEFAULT 0;
 CALL sp_backup_interrompidos_encerrar_int(v_qtd);
 IF EXISTS (SELECT 1 FROM backup_execucoes WHERE status IN ('NA_FILA', 'EM_EXECUCAO', 'CANCELANDO')) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Já existe um backup na fila ou em execução'; END IF;
 INSERT INTO backup_execucoes (origem, codusuario, usuario_nome) VALUES ('MANUAL', p_usuario, p_usuario_nome);
 SELECT LAST_INSERT_ID() AS codbackup; END";
$SP['sp_backup_cancelar'] = "CREATE PROCEDURE sp_backup_cancelar(IN p_id BIGINT, IN p_usuario BIGINT) BEGIN
 DECLARE v_qtd INT DEFAULT 0;
 CALL sp_backup_interrompidos_encerrar_int(v_qtd);
 UPDATE backup_execucoes SET status = 'CANCELADO', finalizado_em = NOW(), erro = 'Cancelado pelo usuário antes de começar' WHERE codbackup = p_id AND status = 'NA_FILA';
 IF ROW_COUNT() = 0 THEN
   UPDATE backup_execucoes SET status = 'CANCELANDO' WHERE codbackup = p_id AND status = 'EM_EXECUCAO';
   IF ROW_COUNT() = 0 AND NOT EXISTS (SELECT 1 FROM backup_execucoes WHERE codbackup = p_id AND status IN ('ERRO', 'CANCELADO') AND finalizado_em >= NOW() - INTERVAL 1 MINUTE) THEN
     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Só é possível cancelar backup na fila ou em execução';
   END IF;
 END IF;
 SELECT p_id AS codbackup, status FROM backup_execucoes WHERE codbackup = p_id; END";

$lista = static function (PDO $u): array {
    $s = $u->query('SELECT codbackup, origem, LOWER(status) AS situacao, solicitado_em, iniciado_em, finalizado_em, LEFT(COALESCE(erro, \'\'), 200) AS mensagem FROM backup_execucoes ORDER BY codbackup DESC LIMIT 5');
    $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r;
};

// ---------------------------------------------------------------- 1. backup
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $um = static function (string $q) use ($u): mixed { $s = $u->query($q); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
    $rel['backup']['antes'] = $lista($u);
    $rel['backup']['servico_rodando_agora'] = (int)$um("SELECT IS_FREE_LOCK('greenportal_backup_worker')") === 1 ? 'não (bloqueio livre)' : 'SIM (bloqueio em uso): nada será encerrado';
    $rel['backup']['serao_encerrados'] = (int)$um("SELECT COUNT(*) FROM backup_execucoes WHERE status IN ('EM_EXECUCAO', 'CANCELANDO') AND COALESCE(iniciado_em, solicitado_em) < NOW() - INTERVAL 10 MINUTE");
    foreach ($SP as $nome => $sql) {
        if ($simular) { $rel['backup']['procedures'][$nome] = 'será gravada'; continue; }
        $u->exec("DROP PROCEDURE IF EXISTS `$nome`"); $u->exec($sql); $rel['backup']['procedures'][$nome] = 'ok';
    }
    if (!$simular) {
        $s = $u->query('CALL sp_backup_interrompidos_encerrar()'); $r = $s->fetch(PDO::FETCH_ASSOC); do { try { $s->fetchAll(); } catch (Throwable) {} } while ($s->nextRowset()); $s->closeCursor();
        $rel['backup']['encerrados'] = (int)($r['encerrados'] ?? 0);
        $rel['backup']['depois'] = $lista($u);
    }
    // Situação do serviço (só informa)
    try {
        $s = $u->query("SELECT codigo, ativo, trilha, horario, ultima_inicio, LOWER(ultima_status) AS ultima_situacao, LEFT(COALESCE(ultima_mensagem, ''), 200) AS ultima_mensagem, suspenso_ate FROM orq_servicos WHERE codigo = 'BACKUP_WORKER'");
        $rel['backup']['servico_BACKUP_WORKER'] = $s->fetch(PDO::FETCH_ASSOC) ?: 'não cadastrado no orquestrador'; $s->closeCursor();
    } catch (Throwable $x) { $rel['backup']['servico_BACKUP_WORKER'] = 'não lido: ' . $x->getMessage(); }
    try {
        $s = $u->query('SELECT ativo, horario, worker_ultimo_ciclo_em, ultima_agendada FROM backup_config WHERE codconfig = 1');
        $rel['backup']['config'] = $s->fetch(PDO::FETCH_ASSOC) ?: null; $s->closeCursor();
    } catch (Throwable $x) { $rel['backup']['config'] = 'não lida: ' . $x->getMessage(); }
    $dir = trim((string)($env['BACKUP_DIR'] ?? ''));
    $rel['backup']['BACKUP_DIR'] = $dir === '' ? 'NÃO configurado no .env (backups ficariam no mesmo disco da aplicação)' : (is_dir($dir) ? 'configurado; a pasta existe' : 'configurado; a pasta NÃO existe (o serviço tenta criar)');
} catch (Throwable $x) { $rel['ok'] = false; $rel['backup']['erro'] = 'ERRO: ' . $x->getMessage(); }

// ---------------------------------------------------------------- 2. ajuda comum das listas
$TIT = ['pt' => 'Como usar as listas (grids)', 'en' => 'How to use the lists (grids)', 'es' => 'Cómo usar las listas (grids)'];
$TXT = [
    'pt' => '<h6>Duplo clique na linha</h6><p>Em qualquer lista do portal, o duplo clique numa linha abre o registro em popup:</p><ul>'
        . '<li><strong>Tela do registro</strong>: quando a linha tem uma tela própria (não conformidade, licença, requisito, fornecedor, tarefa), abre essa tela. O cabeçalho do popup mostra o assunto e o responsável; passe o mouse em Responsável para ver todos.</li>'
        . '<li><strong>Ficha do registro</strong>: nos cadastros editáveis na própria linha (licenças, fornecedores, funcionários, treinamentos, legislação, usuários, menus...), abre a ficha com todos os campos da linha, um embaixo do outro. O que você muda vai para a linha da grade e só é gravado ao clicar em <strong>Salvar</strong>.</li>'
        . '<li><strong>Detalhes da linha</strong>: nas listas só de consulta (logs, históricos, participantes, backups, resultados da IA), mostra cada coluna com o texto completo, só para leitura.</li></ul>'
        . '<p>O duplo clique num botão, link ou campo faz só a ação dele. Feche o popup com Esc, no × ou clicando fora. Algumas telas têm ação própria no duplo clique (ex.: Requisitos legais abre a avaliação; Painel de homologação abre a ficha do fornecedor; Gestão de arquivos abre o arquivo).</p>',
    'en' => '<h6>Double click on a row</h6><p>In any list of the portal, a double click on a row opens the record in a popup:</p><ul>'
        . '<li><strong>Record screen</strong>: when the row has its own screen (nonconformity, license, requirement, supplier, task), that screen opens. The popup header shows the subject and the person in charge; hover over Person in charge to see everyone.</li>'
        . '<li><strong>Record sheet</strong>: in registers edited directly in the row (licenses, suppliers, employees, trainings, legislation, users, menus...), it opens a sheet with all the row fields, one below the other. Your changes go to the grid row and are only saved when you click <strong>Save</strong>.</li>'
        . '<li><strong>Row details</strong>: in read-only lists (logs, histories, participants, backups, AI results), it shows each column with the full text, read only.</li></ul>'
        . '<p>A double click on a button, link or field only does that element\'s action. Close the popup with Esc, the × or by clicking outside. Some screens have their own double click action (e.g. Legal requirements opens the evaluation; Supplier approval panel opens the supplier sheet; File management opens the file).</p>',
    'es' => '<h6>Doble clic en la fila</h6><p>En cualquier lista del portal, el doble clic en una fila abre el registro en una ventana emergente:</p><ul>'
        . '<li><strong>Pantalla del registro</strong>: cuando la fila tiene pantalla propia (no conformidad, licencia, requisito, proveedor, tarea), se abre esa pantalla. El encabezado muestra el asunto y el responsable; pase el mouse sobre Responsable para ver a todos.</li>'
        . '<li><strong>Ficha del registro</strong>: en los catastros editables en la propia fila (licencias, proveedores, empleados, capacitaciones, legislación, usuarios, menús...), abre la ficha con todos los campos de la fila, uno debajo del otro. Lo que usted cambia va a la fila de la grilla y solo se graba al hacer clic en <strong>Guardar</strong>.</li>'
        . '<li><strong>Detalles de la fila</strong>: en las listas solo de consulta (logs, históricos, participantes, copias de seguridad, resultados de la IA), muestra cada columna con el texto completo, solo lectura.</li></ul>'
        . '<p>El doble clic en un botón, enlace o campo hace solo su propia acción. Cierre la ventana con Esc, en la × o haciendo clic afuera. Algunas pantallas tienen acción propia en el doble clic (ej.: Requisitos legales abre la evaluación; Panel de homologación abre la ficha del proveedor; Gestión de archivos abre el archivo).</p>',
];
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $tr = 'PORTAL_GRIDS'; $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    $d = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        if ((string)($x['texto_' . $lg] ?? '') !== $TXT[$lg]) $d['texto_' . $lg] = $TXT[$lg];
        if ((string)($x['titulo_' . $lg] ?? '') !== $TIT[$lg]) $d['titulo_' . $lg] = $TIT[$lg];
    }
    if (!$x) {
        $rel['ajuda'][$tr] = $simular ? 'será incluída' : 'incluída';
        if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d);
    } else {
        $rel['ajuda'][$tr] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d + ['ativo' => 1]);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['erro'] = 'ERRO: ' . $x->getMessage(); }

// ---------------------------------------------------------------- 3. Guia do usuário (termos no assunto geral)
$T = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$TERMOS = [
    ['termo' => $T('Duplo clique', 'Double click', 'Doble clic'),
     'texto' => $T('Em qualquer lista, o duplo clique na linha abre o registro em popup: a tela do registro, a Ficha do registro ou os Detalhes da linha.', 'In any list, a double click on the row opens the record in a popup: the record screen, the Record sheet or the Row details.', 'En cualquier lista, el doble clic en la fila abre el registro en una ventana: la pantalla del registro, la Ficha del registro o los Detalles de la fila.'), 'dica' => false],
    ['termo' => $T('Ficha do registro', 'Record sheet', 'Ficha del registro'),
     'texto' => $T('Popup com todos os campos da linha de um cadastro, um embaixo do outro. As alterações vão para a linha e só são gravadas no Salvar.', 'Popup with all the fields of a register row, one below the other. Changes go to the row and are only saved with Save.', 'Ventana con todos los campos de la fila de un catastro, uno debajo del otro. Los cambios van a la fila y solo se graban con Guardar.'), 'dica' => false],
    ['termo' => $T('Detalhes da linha', 'Row details', 'Detalles de la fila'),
     'texto' => $T('Popup só de leitura com cada coluna da linha e o texto completo, nas listas de consulta (logs, históricos, backups, resultados da IA).', 'Read-only popup with each column of the row and the full text, in read-only lists (logs, histories, backups, AI results).', 'Ventana solo de lectura con cada columna de la fila y el texto completo, en las listas de consulta (logs, históricos, copias de seguridad, resultados de la IA).'), 'dica' => false],
];
try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $alvo = null;
    foreach (['portal', 'geral', 'inicio', 'primeiros_passos', 'primeiros-passos', 'comecar', 'home', 'navegacao'] as $id) foreach ($doc['modulos'] as $i => $m) if ($alvo === null && strtolower($m['id']) === $id) $alvo = $i;
    if ($alvo === null) foreach ($doc['modulos'] as $i => $m) if ($alvo === null && !empty($m['ativo'])) $alvo = $i;
    if ($alvo === null) throw new RuntimeException('nenhum assunto ativo no Guia');
    $rel['guia']['assunto'] = $doc['modulos'][$alvo]['id'] . ' (' . ($doc['modulos'][$alvo]['nome']['pt'] ?? '') . ')';
    $existentes = array_map(static fn($t) => mb_strtolower((string)($t['termo']['pt'] ?? '')), $doc['modulos'][$alvo]['termos']);
    $incl = []; $fora = [];
    foreach ($TERMOS as $t) {
        $k = array_search(mb_strtolower($t['termo']['pt']), $existentes, true);
        if ($k !== false) { $doc['modulos'][$alvo]['termos'][$k] = $t; continue; }
        if (count($doc['modulos'][$alvo]['termos']) >= 60) { $fora[] = $t['termo']['pt']; continue; }
        $doc['modulos'][$alvo]['termos'][] = $t; $incl[] = $t['termo']['pt'];
    }
    $rel['guia']['termos_novos'] = $incl; if ($fora) $rel['guia']['ficaram_de_fora'] = $fora;
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 536', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 536: duplo clique, Ficha do registro e Detalhes da linha.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['erro'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
