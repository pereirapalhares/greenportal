<?php
declare(strict_types=1);

/*
 * Migração 543 (18/12/2026) — resumo diário dos alertas de lei (reteste da Nathalia, Crown: o sino tinha dezenas de
 * "Revisar: lei…" e "Lei alterada pode afetar…", um por lei). Ordem combinada com o usuário (item 4).
 * As tarefas "Revisar" continuam uma por lei (Minhas pendências); os ALERTAS viram um por dia e por pessoa:
 * "Leis alteradas: N para revisar", com a lista das leis (classes/LeiReavaliacao.php::resumoDiario(), chamado pelo serviço da
 * Pesquisa de documentos a partir das 7h).
 * Em cada empresa com a reavaliação (migrações 346 e 535):
 *   1. tabela lei_reav_resumo, view vw_lei_reav_resumo_pendente (só reavaliações ABERTAS e sem resolução) e as procedures
 *      sp_lei_reav_resumo_registrar, sp_lei_reav_resumo_enviado e sp_lei_reav_controle_gravar;
 *   2. os alertas de lei ainda não lidos ("Revisar: …" / "Lei alterada pode afetar: …", link da Reavaliação) entram no resumo
 *      (só os de reavaliação ainda aberta) e ficam lidos — nada é apagado;
 *   3. manda já o primeiro resumo (um alerta por pessoa).
 * Universal: trecho ajuda-543 na ajuda da Reavaliação por mudança de lei (PT/EN/ES).
 * Uso: php scripts\aplicar-migracao-543-resumo-diario-leis.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/LeiReavaliacao.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '543', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => [], 'ajuda' => []];

$TABELA = "CREATE TABLE IF NOT EXISTS `lei_reav_resumo` (
  `CODRESUMO` BIGINT NOT NULL AUTO_INCREMENT,
  `CODUSUARIO` BIGINT NOT NULL,
  `CODREAV` BIGINT NOT NULL,
  `TIPO` VARCHAR(10) NOT NULL COMMENT 'REVISAR (tarefa Revisar) ou AFETA (item parecido)',
  `TITULO` VARCHAR(250) NULL,
  `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ENVIADO_EM` DATETIME NULL,
  PRIMARY KEY (`CODRESUMO`),
  UNIQUE KEY `ux_lei_reav_resumo` (`CODUSUARIO`, `CODREAV`, `TIPO`),
  KEY `ix_lei_reav_resumo_pend` (`ENVIADO_EM`, `CODUSUARIO`)
) ENGINE=InnoDB COMMENT='Resumo diário dos alertas de lei (migração 543)'";
$VIEW = "CREATE OR REPLACE VIEW `vw_lei_reav_resumo_pendente` AS
SELECT s.`CODRESUMO`, s.`CODUSUARIO`, s.`CODREAV`, s.`TIPO`, s.`TITULO`, r.`LEI`, s.`CRIADO_EM`
  FROM `lei_reav_resumo` s
  JOIN `lei_reavaliacao` r ON r.`CODREAV` = s.`CODREAV`
 WHERE s.`ENVIADO_EM` IS NULL AND r.`SITUACAO` = 'ABERTA' AND r.`RESOLUCAO` IS NULL";
$SPS = [
    'sp_lei_reav_resumo_registrar' => "CREATE PROCEDURE `sp_lei_reav_resumo_registrar`(IN p_usuario BIGINT, IN p_codreav BIGINT, IN p_tipo VARCHAR(10), IN p_titulo VARCHAR(250))
BEGIN
    INSERT IGNORE INTO `lei_reav_resumo` (`CODUSUARIO`, `CODREAV`, `TIPO`, `TITULO`) VALUES (p_usuario, p_codreav, LEFT(p_tipo, 10), LEFT(p_titulo, 250));
    SELECT ROW_COUNT() AS `INCLUIDAS`;
END",
    'sp_lei_reav_resumo_enviado' => "CREATE PROCEDURE `sp_lei_reav_resumo_enviado`(IN p_usuario BIGINT, IN p_ate BIGINT)
BEGIN
    UPDATE `lei_reav_resumo` SET `ENVIADO_EM` = NOW() WHERE `CODUSUARIO` = p_usuario AND `CODRESUMO` <= p_ate AND `ENVIADO_EM` IS NULL;
    SELECT ROW_COUNT() AS `ENVIADAS`;
END",
    'sp_lei_reav_controle_gravar' => "CREATE PROCEDURE `sp_lei_reav_controle_gravar`(IN p_chave VARCHAR(60), IN p_valor VARCHAR(200))
BEGIN
    INSERT INTO `lei_reav_controle` (`CHAVE`, `VALOR`) VALUES (p_chave, p_valor) ON DUPLICATE KEY UPDATE `VALOR` = VALUES(`VALOR`);
    SELECT 1 AS `OK`;
END",
];
// alertas de lei ainda não lidos (link da Reavaliação) — codreav tirado do link
$FILTRO = "a.`lido` = 0 AND a.`link` LIKE '%modulolegal_reavaliacao_leis.php?codreav=%' AND (a.`titulo` LIKE 'Revisar:%' OR a.`titulo` LIKE 'Lei alterada pode afetar:%')";
$COD = "CAST(SUBSTRING(REGEXP_SUBSTR(a.`link`, 'codreav=[0-9]+'), 9) AS UNSIGNED)";

$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $um = static function (string $sql, array $a = []) use ($p) { $s = $p->prepare($sql); $s->execute($a); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
        $tem = static fn(string $t): bool => (int)$um('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) > 0;
        if (!$tem('lei_reavaliacao') || !$tem('lei_reav_controle') || !$tem('alertas')) { $rel['empresas'][$banco] = 'sem a reavaliação por mudança de lei (migração 346): ignorada'; continue; }
        if ((int)$um("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lei_reavaliacao' AND COLUMN_NAME = 'RESOLUCAO'") === 0) { $rel['ok'] = false; $rel['empresas'][$banco] = 'ERRO: falta a migração 535 (coluna RESOLUCAO)'; continue; }
        $e['tabela'] = $tem('lei_reav_resumo') ? 'já existe' : ($simular ? 'será criada' : 'criada');
        $abertas = "JOIN `lei_reavaliacao` r ON r.`CODREAV` = $COD AND r.`SITUACAO` = 'ABERTA' AND r.`RESOLUCAO` IS NULL";
        $e['alertas_de_lei_nao_lidos'] = (int)$um("SELECT COUNT(*) FROM `alertas` a WHERE $FILTRO");
        $e['pessoas'] = (int)$um("SELECT COUNT(DISTINCT a.`codusuario`) FROM `alertas` a WHERE $FILTRO");
        $e['leis_que_entram_no_resumo'] = (int)$um("SELECT COUNT(DISTINCT r.`CODREAV`) FROM `alertas` a $abertas WHERE $FILTRO");
        if ($simular) { $e['acao'] = 'os alertas ficam lidos e cada pessoa recebe 1 alerta de resumo'; $rel['empresas'][$banco] = $e; continue; }
        $p->exec($TABELA);
        $p->exec($VIEW);
        foreach ($SPS as $nome => $sql) { $p->exec('DROP PROCEDURE IF EXISTS `' . $nome . '`'); $p->exec($sql); }
        $p->beginTransaction();
        try {
            $e['entraram_no_resumo'] = $p->exec("INSERT IGNORE INTO `lei_reav_resumo` (`CODUSUARIO`, `CODREAV`, `TIPO`, `TITULO`)
                SELECT a.`codusuario`, r.`CODREAV`, IF(a.`titulo` LIKE 'Revisar:%', 'REVISAR', 'AFETA'), LEFT(a.`titulo`, 250) FROM `alertas` a $abertas WHERE $FILTRO");
            $e['alertas_marcados_lidos'] = $p->exec("UPDATE `alertas` a SET a.`lido` = 1 WHERE $FILTRO");
            $p->commit();
        } catch (Throwable $x) { if ($p->inTransaction()) $p->rollBack(); throw $x; }
        $e['primeiro_resumo'] = (new LeiReavaliacao($p, $env))->resumoDiario(true);
        $e['conferencia'] = LeiReavaliacao::resumoDisponivel($p) && $tem('lei_reav_resumo') ? 'OK' : 'ERRO: procedures ou tabela não conferem';
        if ($e['conferencia'] !== 'OK') $rel['ok'] = false;
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = 'ERRO: ' . $x->getMessage(); $rel['empresas'][$banco] = $e; }
}

// ---------------------------------------------------------------- ajuda (universal)
$H = [
    'pt' => '<h6>Resumo diário no sino</h6><p>Quando uma lei muda, a tarefa <strong>Revisar</strong> continua indo para Minhas pendências, mas o sino não recebe mais um alerta por lei: chega <strong>um alerta por dia</strong> (a partir das 7h), "Leis alteradas: N para revisar", com a lista das leis. Lei concluída aqui (Revisado / Não se aplica) antes do resumo não entra nele.</p>',
    'en' => '<h6>Daily summary in the bell</h6><p>When a law changes, the <strong>Review</strong> task still goes to My pending items, but the bell no longer gets one alert per law: <strong>one alert per day</strong> arrives (from 7 a.m.), "Changed laws: N to review", with the list of laws. A law closed here (Reviewed / Does not apply) before the summary is left out of it.</p>',
    'es' => '<h6>Resumen diario en la campana</h6><p>Cuando una ley cambia, la tarea <strong>Revisar</strong> sigue yendo a Mis pendientes, pero la campana ya no recibe una alerta por ley: llega <strong>una alerta por día</strong> (a partir de las 7h), "Leyes modificadas: N para revisar", con la lista de leyes. Una ley concluida aquí (Revisado / No se aplica) antes del resumen no entra en él.</p>',
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'MODULOLEGAL_REAVALIACAO_LEIS'; $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    if (!$x) $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-543 -->.*?<!-- \/ajuda-543 -->/s', '', $t)) . "\n<!-- ajuda-543 -->" . $H[$lg] . '<!-- /ajuda-543 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
