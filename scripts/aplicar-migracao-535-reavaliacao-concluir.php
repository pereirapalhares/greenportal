<?php
declare(strict_types=1);

/*
 * Migração 535 (17/12/2026, lote lg862) — teste de usabilidade da Crown (item 1: alertas demais).
 * O serviço da Reavaliação por mudança de lei mandava ao ADM DA EMPRESA uma tarefa "Revisar" e um alerta para cada lei FORA dos
 * requisitos com algum item "parecido pelo sentido" a partir de 55% (ex.: lei de uso do solo do DF parecida 63-70% com leis de
 * Teresina e Uberaba). A tela não tinha como fechar a tarefa. Agora (classes/LeiReavaliacao.php):
 *   - fora dos requisitos só gera tarefa com item parecido >= 80% (CORTE_ADM); aviso aos responsáveis dos itens >= 70%;
 *   - a tela ganha Revisado / Não se aplica (sp_lei_reav_concluir): fecha a reavaliação, conclui as tarefas e marca os alertas lidos.
 * Em cada empresa com a reavaliação (migração 346):
 *   1. colunas RESOLUCAO, RESOLVIDO_POR, RESOLVIDO_EM, OBSERVACAO em lei_reavaliacao; view vw_lei_reavaliacao com elas;
 *   2. procedure sp_lei_reav_concluir;
 *   3. limpeza do que já foi gerado pela regra antiga: reavaliações ABERTAS, fora dos requisitos, sem resolução e com o item mais
 *      parecido abaixo de 80% passam a SEM_IMPACTO; as tarefas "Revisar" delas são CANCELADAS (com histórico) e os alertas que
 *      apontam para elas ficam lidos (nada é apagado).
 * Universal: trecho ajuda-535 na ajuda da tela e o Guia do usuário (item Revisado / Não se aplica com Mostre-me e 2 dúvidas).
 * Uso: php scripts\aplicar-migracao-535-reavaliacao-concluir.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '535', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => [], 'ajuda' => [], 'guia' => []];
$CORTE = 0.80;
$LINK = 'modulolegal_reavaliacao_leis\\.php\\?codreav=';

$COLUNAS = [
    'RESOLUCAO' => "ADD COLUMN `RESOLUCAO` VARCHAR(20) NULL COMMENT 'REVISADA ou NAO_SE_APLICA (tela, migração 535)'",
    'RESOLVIDO_POR' => 'ADD COLUMN `RESOLVIDO_POR` BIGINT NULL',
    'RESOLVIDO_EM' => 'ADD COLUMN `RESOLVIDO_EM` DATETIME NULL',
    'OBSERVACAO' => 'ADD COLUMN `OBSERVACAO` VARCHAR(1000) NULL',
];
$VIEW = "CREATE OR REPLACE VIEW `vw_lei_reavaliacao` AS
SELECT r.`CODREAV`, r.`CODALTERACAO`, r.`CODLEGISLACAO`, r.`LEI`, r.`TIPO`, r.`DESCRICAO`, r.`DATA_ALTERACAO`, r.`EH_REQUISITO`,
       IF(r.`EH_REQUISITO` = 1, 'Sim', 'Não') AS `EH_REQUISITO_DESC`, r.`ITENS`, r.`CODTAREFA`, r.`CODUSUARIO`, u.`nome` AS `RESPONSAVEL`,
       t.`status` AS `STATUS_TAREFA`, r.`SITUACAO`, r.`MOTIVO`, r.`CRIADO_EM`,
       r.`RESOLUCAO`, r.`RESOLVIDO_POR`, ur.`nome` AS `RESOLVIDO_POR_NOME`, r.`RESOLVIDO_EM`, r.`OBSERVACAO`
  FROM `lei_reavaliacao` r
  LEFT JOIN `usuarios` u ON u.`codusuario` = r.`CODUSUARIO`
  LEFT JOIN `usuarios` ur ON ur.`codusuario` = r.`RESOLVIDO_POR`
  LEFT JOIN `green_tasks` t ON t.`codtarefa` = r.`CODTAREFA`";
$SP = "CREATE PROCEDURE `sp_lei_reav_concluir`(IN p_codreav BIGINT, IN p_resolucao VARCHAR(20), IN p_obs VARCHAR(1000), IN p_usuario BIGINT, IN p_pode TINYINT)
BEGIN
    DECLARE v_sit VARCHAR(20) DEFAULT NULL;
    DECLARE v_res VARCHAR(20) DEFAULT NULL;
    DECLARE v_tar INT DEFAULT 0;
    DECLARE v_ale INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
    SELECT `SITUACAO`, `RESOLUCAO` INTO v_sit, v_res FROM `lei_reavaliacao` WHERE `CODREAV` = p_codreav;
    IF v_sit IS NULL THEN SELECT 0 AS `OK`, 'NAO_ENCONTRADA' AS `ERRO`;
    ELSEIF v_res IS NOT NULL THEN SELECT 0 AS `OK`, 'JA_CONCLUIDA' AS `ERRO`;
    ELSEIF p_resolucao NOT IN ('REVISADA', 'NAO_SE_APLICA') THEN SELECT 0 AS `OK`, 'RESOLUCAO' AS `ERRO`;
    ELSEIF COALESCE(p_pode, 0) = 0 AND NOT EXISTS (SELECT 1 FROM `green_tasks` WHERE `origem_entidade` = 'lei_reavaliacao' AND `origem_id` = p_codreav AND `codusuario_destino` = p_usuario) THEN
        SELECT 0 AS `OK`, 'SEM_PERMISSAO' AS `ERRO`;
    ELSE
        START TRANSACTION;
        UPDATE `lei_reavaliacao` SET `RESOLUCAO` = p_resolucao, `RESOLVIDO_POR` = NULLIF(p_usuario, 0), `RESOLVIDO_EM` = NOW(), `OBSERVACAO` = NULLIF(TRIM(p_obs), '')
         WHERE `CODREAV` = p_codreav;
        INSERT INTO `green_task_history` (`codtarefa`, `status`, `detalhe`)
        SELECT `codtarefa`, 'CONCLUIDA', CONCAT('Reavaliação concluída na tela: ', p_resolucao)
          FROM `green_tasks` WHERE `origem_entidade` = 'lei_reavaliacao' AND `origem_id` = p_codreav AND `status` IN ('PENDENTE', 'PROCESSANDO', 'ERRO');
        UPDATE `green_tasks` SET `status` = 'CONCLUIDA', `bloqueado_ate` = NULL, `processado_em` = NOW(), `atualizado_em` = NOW(), `erro` = NULL
         WHERE `origem_entidade` = 'lei_reavaliacao' AND `origem_id` = p_codreav AND `status` IN ('PENDENTE', 'PROCESSANDO', 'ERRO');
        SET v_tar = ROW_COUNT();
        UPDATE `alertas` SET `lido` = 1
         WHERE `lido` = 0 AND (`link` LIKE CONCAT('%modulolegal_reavaliacao_leis.php?codreav=', p_codreav) OR `link` LIKE CONCAT('%modulolegal_reavaliacao_leis.php?codreav=', p_codreav, '&%'));
        SET v_ale = ROW_COUNT();
        COMMIT;
        SELECT 1 AS `OK`, v_tar AS `TAREFAS`, v_ale AS `ALERTAS`;
    END IF;
END";

// ---------------------------------------------------------------- empresas
$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $um = static function (string $sql, array $a = []) use ($p) { $s = $p->prepare($sql); $s->execute($a); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
        $tem = static fn(string $t): bool => (int)$um('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) > 0;
        if (!$tem('lei_reavaliacao') || !$tem('green_tasks') || !$tem('alertas')) { $rel['empresas'][$banco] = 'sem a reavaliação por mudança de lei (migração 346): ignorada'; continue; }
        $falta = [];
        foreach ($COLUNAS as $c => $ddl) if ((int)$um('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['lei_reavaliacao', $c]) === 0) $falta[] = $ddl;
        $e['colunas'] = $falta ? count($falta) . ($simular ? ' a incluir' : ' incluída(s)') : 'já existem';
        $temSp = (int)$um("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_lei_reav_concluir'") > 0;
        $e['procedure'] = $simular ? ($temSp ? 'será refeita' : 'será criada') : ($temSp ? 'refeita' : 'criada');
        // Candidatas à limpeza (regra antiga)
        $semRes = $falta ? '1 = 1' : 'r.`RESOLUCAO` IS NULL';
        $cand = $p->query("SELECT r.`CODREAV` FROM `lei_reavaliacao` r WHERE r.`SITUACAO` = 'ABERTA' AND r.`EH_REQUISITO` = 0 AND $semRes
            AND COALESCE((SELECT MAX(i.`SEMELHANCA`) FROM `lei_reavaliacao_itens` i WHERE i.`CODREAV` = r.`CODREAV`), 0) < $CORTE")->fetchAll(PDO::FETCH_COLUMN);
        $cand = array_map('intval', $cand);
        $abertas = (int)$um("SELECT COUNT(*) FROM `lei_reavaliacao` WHERE `SITUACAO` = 'ABERTA'");
        $nTar = 0; $nAle = 0;
        if ($cand) {
            $in = implode(',', $cand);
            $nTar = (int)$um("SELECT COUNT(*) FROM `green_tasks` WHERE `origem_entidade` = 'lei_reavaliacao' AND `origem_id` IN ($in) AND `status` IN ('PENDENTE', 'PROCESSANDO', 'ERRO')");
            $rx = $LINK . '(' . implode('|', $cand) . ')(&|$)';
            $nAle = (int)$um("SELECT COUNT(*) FROM `alertas` WHERE `lido` = 0 AND `link` LIKE '%modulolegal_reavaliacao_leis.php?codreav=%' AND `link` REGEXP ?", [$rx]);
        }
        $e['limpeza'] = ['reavaliacoes_abertas' => $abertas, 'passam_a_sem_impacto' => count($cand), 'tarefas_canceladas' => $nTar, 'alertas_marcados_lidos' => $nAle];
        if ($simular) { $rel['empresas'][$banco] = $e; continue; }
        if ($falta) $p->exec('ALTER TABLE `lei_reavaliacao` ' . implode(', ', $falta));
        $p->exec($VIEW);
        $p->exec('DROP PROCEDURE IF EXISTS `sp_lei_reav_concluir`');
        $p->exec($SP);
        if ($cand) {
            $p->beginTransaction();
            try {
                $in = implode(',', $cand);
                $p->exec("UPDATE `lei_reavaliacao` SET `SITUACAO` = 'SEM_IMPACTO', `MOTIVO` = LEFT(CONCAT(COALESCE(`MOTIVO`, ''), ' [17/12/2026: fora dos requisitos e abaixo de 80% de semelhança; sem tarefa]'), 1000) WHERE `CODREAV` IN ($in)");
                $p->exec("INSERT INTO `green_task_history` (`codtarefa`, `status`, `detalhe`) SELECT `codtarefa`, 'CANCELADA', 'Migração 535: lei fora dos requisitos e pouco parecida (< 80%)'
                    FROM `green_tasks` WHERE `origem_entidade` = 'lei_reavaliacao' AND `origem_id` IN ($in) AND `status` IN ('PENDENTE', 'PROCESSANDO', 'ERRO')");
                $p->exec("UPDATE `green_tasks` SET `status` = 'CANCELADA', `bloqueado_ate` = NULL, `atualizado_em` = NOW() WHERE `origem_entidade` = 'lei_reavaliacao' AND `origem_id` IN ($in) AND `status` IN ('PENDENTE', 'PROCESSANDO', 'ERRO')");
                $s = $p->prepare("UPDATE `alertas` SET `lido` = 1 WHERE `lido` = 0 AND `link` LIKE '%modulolegal_reavaliacao_leis.php?codreav=%' AND `link` REGEXP ?");
                $s->execute([$LINK . '(' . implode('|', $cand) . ')(&|$)']);
                $p->commit();
            } catch (Throwable $x) { if ($p->inTransaction()) $p->rollBack(); throw $x; }
        }
        $e['conferencia'] = (int)$um("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_lei_reavaliacao' AND COLUMN_NAME = 'RESOLUCAO'") === 1 ? 'OK' : 'ERRO: view sem RESOLUCAO';
        if ($e['conferencia'] !== 'OK') $rel['ok'] = false;
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $x) { $rel['ok'] = false; $e['erro'] = 'ERRO: ' . $x->getMessage(); $rel['empresas'][$banco] = $e; }
}

// ---------------------------------------------------------------- ajuda (universal)
$H = [
    'pt' => '<h6>Concluir a reavaliação</h6><p>No detalhe de uma lei (Abrir ou duplo clique), depois de olhar os itens, use <strong>Revisado</strong> (os requisitos e itens foram revistos e está tudo certo) ou <strong>Não se aplica</strong> (a mudança não afeta a empresa, por exemplo lei de outro estado ou município). A observação é opcional. A tarefa "Revisar" é concluída e os alertas dessa lei saem do sino. Pode concluir quem recebeu a tarefa ou quem tem permissão de editar nesta tela.</p><p>Desde 17/12/2026, uma lei que <strong>não</strong> está nos requisitos da empresa só gera tarefa quando algum item da empresa é pelo menos 80% parecido com ela; abaixo disso, fica registrada como "Sem impacto".</p>',
    'en' => '<h6>Closing the review</h6><p>In a law detail (Open or double click), after checking the items, use <strong>Reviewed</strong> (requirements and items were reviewed and all is fine) or <strong>Does not apply</strong> (the change does not affect the company, e.g. a law from another state or city). The note is optional. The "Review" task is completed and this law alerts leave the bell. The task owner or users who can edit this screen can close it.</p><p>Since 12/17/2026, a law that is <strong>not</strong> in the company requirements only creates a task when some company item is at least 80% similar; below that it is recorded as "No impact".</p>',
    'es' => '<h6>Concluir la revisión</h6><p>En el detalle de una ley (Abrir o doble clic), después de revisar los ítems, use <strong>Revisado</strong> (los requisitos e ítems fueron revisados y todo está bien) o <strong>No se aplica</strong> (el cambio no afecta a la empresa, por ejemplo ley de otro estado o municipio). La observación es opcional. La tarea "Revisar" se concluye y las alertas de esa ley salen de la campana. Puede concluir quien recibió la tarea o quien puede editar en esta pantalla.</p><p>Desde el 17/12/2026, una ley que <strong>no</strong> está en los requisitos de la empresa solo genera tarea cuando algún ítem de la empresa es al menos 80% parecido; por debajo queda registrada como "Sin impacto".</p>',
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $tr = 'MODULOLEGAL_REAVALIACAO_LEIS'; $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    $d = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        $t = (string)($x['texto_' . $lg] ?? ''); $trecho = '<!-- ajuda-535 -->' . $H[$lg] . '<!-- /ajuda-535 -->';
        $n = preg_match('/<!-- ajuda-535 -->.*?<!-- \/ajuda-535 -->/s', $t) ? preg_replace('/<!-- ajuda-535 -->.*?<!-- \/ajuda-535 -->/s', $trecho, $t) : $t . $trecho;
        if ($n !== $t) $d['texto_' . $lg] = $n;
    }
    if (!$x) {
        $rel['ajuda'][$tr] = $simular ? 'será incluída' : 'incluída';
        if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1, 'titulo_pt' => 'Reavaliação por mudança de lei', 'titulo_en' => 'Review on law changes', 'titulo_es' => 'Revisión por cambio de ley'] + $d);
    } else {
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será incluído/atualizado' : 'trecho incluído/atualizado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['erro'] = 'ERRO: ' . $x->getMessage(); }

// ---------------------------------------------------------------- Guia do usuário
$T = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$CHAVES = ['MODULOLEGAL_REAVALIACAO_LEIS', 'arquivo:modulolegal_reavaliacao_leis.php', 'modulolegal_reavaliacao_leis'];
$PODE = [['texto' => $T('Concluir: Revisado ou Não se aplica (fecha a tarefa e os alertas)', 'Close: Reviewed or Does not apply (closes the task and alerts)', 'Concluir: Revisado o No se aplica (cierra la tarea y las alertas)'), 'alvo' => 'css:[data-reav-concluir]']];
$DUV = [
    ['p' => $T('Como tiro a tarefa "Revisar" da minha lista?', 'How do I remove the "Review" task from my list?', '¿Cómo saco la tarea "Revisar" de mi lista?'),
     'r' => $T('Abra a lei, confira os itens e clique em Revisado ou em Não se aplica. A tarefa é concluída e os alertas dessa lei ficam lidos.', 'Open the law, check the items and click Reviewed or Does not apply. The task is completed and this law alerts are marked as read.', 'Abra la ley, revise los ítems y haga clic en Revisado o No se aplica. La tarea se concluye y las alertas de esa ley quedan leídas.')],
    ['p' => $T('Por que recebi uma lei de outro estado?', 'Why did I get a law from another state?', '¿Por qué recibí una ley de otro estado?'),
     'r' => $T('Pela regra antiga (até 17/12/2026), leis fora dos requisitos parecidas a partir de 55% geravam tarefa. Agora só a partir de 80%. Para as que já chegaram, use Não se aplica.', 'Under the old rule (until 12/17/2026), laws outside the requirements similar from 55% created a task. Now only from 80%. For those already received, use Does not apply.', 'Con la regla antigua (hasta el 17/12/2026), leyes fuera de los requisitos parecidas desde 55% generaban tarea. Ahora solo desde 80%. Para las que ya llegaron, use No se aplica.')],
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
    $lower = array_map('strtolower', $CHAVES); $achou = null;
    foreach ($doc['modulos'] as $i => $m) foreach ($m['telas'] as $k => $t) if (!$achou && array_intersect($lower, array_map('strtolower', $t['chaves']))) $achou = [$i, $k];
    if (!$achou) {
        $nova = ['chaves' => $CHAVES,
            'oque' => $T('Quando uma lei muda ou é revogada, mostra o que a empresa tem ligado a ela (requisitos da própria lei e itens parecidos) e quem deve revisar.', 'When a law changes or is repealed, shows what the company has linked to it (its requirements and similar items) and who must review.', 'Cuando una ley cambia o se deroga, muestra lo que la empresa tiene vinculado (requisitos de la ley e ítems parecidos) y quién debe revisar.'),
            'antes' => $T('Chega aqui pela tarefa "Revisar" ou pelo alerta da lei.', 'You get here from the "Review" task or the law alert.', 'Llega aquí por la tarea "Revisar" o por la alerta de la ley.'),
            'depois' => $T('Ao concluir, a tarefa sai das pendências e os alertas ficam lidos.', 'After closing, the task leaves the pending list and the alerts are read.', 'Al concluir, la tarea sale de los pendientes y las alertas quedan leídas.'),
            'pode' => $PODE, 'duvidas' => $DUV];
        $alvo = null; foreach ($doc['modulos'] as $i => $m) if (!$alvo && in_array($m['id'], ['legal', 'requisitos'], true)) $alvo = $i;
        if ($alvo === null) throw new RuntimeException('assunto "legal" não encontrado no Guia');
        $doc['modulos'][$alvo]['telas'][] = $nova;
        $rel['guia']['tela'] = 'criada em "' . $doc['modulos'][$alvo]['id'] . '"';
    } else {
        [$i, $k] = $achou; $t = $doc['modulos'][$i]['telas'][$k];
        $rel['guia']['tela'] = 'encontrada em "' . $doc['modulos'][$i]['id'] . '"';
        $alvos = array_map(static fn($x) => (string)($x['alvo'] ?? ''), $t['pode']); $fora = [];
        foreach ($PODE as $x) { if (in_array($x['alvo'], $alvos, true)) continue; if (count($t['pode']) >= 15) { $fora[] = $x['texto']['pt']; continue; } $t['pode'][] = $x; }
        $ps = array_map(static fn($x) => mb_strtolower((string)($x['p']['pt'] ?? '')), $t['duvidas']);
        foreach ($DUV as $x) { if (in_array(mb_strtolower($x['p']['pt']), $ps, true)) continue; if (count($t['duvidas']) >= 20) { $fora[] = $x['p']['pt']; continue; } $t['duvidas'][] = $x; }
        if ($fora) $rel['guia']['ficaram_de_fora'] = $fora;
        $doc['modulos'][$i]['telas'][$k] = $t;
    }
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 535', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 535: Reavaliação por mudança de lei — Revisado / Não se aplica.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['erro'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
