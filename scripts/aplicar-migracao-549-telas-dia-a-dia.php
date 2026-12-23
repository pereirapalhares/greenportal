<?php
declare(strict_types=1);

/*
 * Migração 549 (21/12/2026) — Telas do dia a dia (decisão do usuário: "Mais usadas" no menu e telas que abrem ao entrar, só com o Sim
 * da pessoa). Em cada empresa:
 *   usuario_tela_uso    (CODUSUARIO, CODIGO, DIA, QTD, TITULO, URL) — uma linha por pessoa, tela do menu e dia; guarda 90 dias;
 *   usuario_tela_config (CODUSUARIO, ABRIR_AO_ENTRAR json, MAIS_USADAS, NAO_PERGUNTAR, ULTIMA_SUGESTAO);
 *   views vw_usuario_tela_uso (últimos 90 dias) e vw_usuario_tela_config;
 *   procedures sp_usuario_tela_uso_registrar, sp_usuario_tela_config_salvar, sp_usuario_tela_uso_limpar.
 * Tela: principal/main.php + assets/js/telas-uso.js + principal/api/telas_uso.php (classes/TelasUsoService.php).
 * Uso: php scripts\aplicar-migracao-549-telas-dia-a-dia.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '549', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

$SQL = [
"CREATE TABLE IF NOT EXISTS `usuario_tela_uso` (
  `CODUSUARIO` BIGINT NOT NULL, `CODIGO` VARCHAR(120) NOT NULL, `DIA` DATE NOT NULL, `QTD` INT NOT NULL DEFAULT 1,
  `TITULO` VARCHAR(200) NULL, `URL` VARCHAR(500) NULL,
  PRIMARY KEY (`CODUSUARIO`, `CODIGO`, `DIA`), KEY `ix_usuario_tela_uso_dia` (`DIA`)
) ENGINE=InnoDB COMMENT='Telas do dia a dia: aberturas por pessoa, tela e dia (migração 549)'",
"CREATE TABLE IF NOT EXISTS `usuario_tela_config` (
  `CODUSUARIO` BIGINT NOT NULL, `ABRIR_AO_ENTRAR` TEXT NULL, `MAIS_USADAS` TINYINT NOT NULL DEFAULT 1, `NAO_PERGUNTAR` TINYINT NOT NULL DEFAULT 0,
  `ULTIMA_SUGESTAO` DATE NULL, `ATUALIZADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODUSUARIO`)
) ENGINE=InnoDB COMMENT='Telas do dia a dia: escolhas da pessoa (migração 549)'",
"CREATE OR REPLACE VIEW `vw_usuario_tela_uso` AS SELECT `CODUSUARIO`, `CODIGO`, `DIA`, `QTD`, `TITULO`, `URL` FROM `usuario_tela_uso` WHERE `DIA` >= CURDATE() - INTERVAL 90 DAY",
"CREATE OR REPLACE VIEW `vw_usuario_tela_config` AS SELECT `CODUSUARIO`, `ABRIR_AO_ENTRAR`, `MAIS_USADAS`, `NAO_PERGUNTAR`, `ULTIMA_SUGESTAO`, `ATUALIZADO_EM` FROM `usuario_tela_config`",
"DROP PROCEDURE IF EXISTS `sp_usuario_tela_uso_registrar`",
"CREATE PROCEDURE `sp_usuario_tela_uso_registrar`(IN p_usuario BIGINT, IN p_codigo VARCHAR(120), IN p_titulo VARCHAR(200), IN p_url VARCHAR(500))
BEGIN
    INSERT INTO `usuario_tela_uso` (`CODUSUARIO`, `CODIGO`, `DIA`, `QTD`, `TITULO`, `URL`) VALUES (p_usuario, p_codigo, CURDATE(), 1, NULLIF(p_titulo, ''), NULLIF(p_url, ''))
        ON DUPLICATE KEY UPDATE `QTD` = `QTD` + 1, `TITULO` = COALESCE(NULLIF(p_titulo, ''), `TITULO`), `URL` = COALESCE(NULLIF(p_url, ''), `URL`);
    -- guarda só 90 dias (limpeza leve, uma vez por dia por pessoa: na primeira abertura do dia)
    IF ROW_COUNT() = 1 THEN DELETE FROM `usuario_tela_uso` WHERE `CODUSUARIO` = p_usuario AND `DIA` < CURDATE() - INTERVAL 90 DAY; END IF;
    SELECT 1 AS `OK`;
END",
"DROP PROCEDURE IF EXISTS `sp_usuario_tela_config_salvar`",
"CREATE PROCEDURE `sp_usuario_tela_config_salvar`(IN p_usuario BIGINT, IN p_abrir TEXT, IN p_mais TINYINT, IN p_nao TINYINT, IN p_marcar_sugestao TINYINT)
BEGIN
    INSERT INTO `usuario_tela_config` (`CODUSUARIO`, `ABRIR_AO_ENTRAR`, `MAIS_USADAS`, `NAO_PERGUNTAR`, `ULTIMA_SUGESTAO`)
        VALUES (p_usuario, p_abrir, IF(p_mais = 1, 1, 0), IF(p_nao = 1, 1, 0), IF(p_marcar_sugestao = 1, CURDATE(), NULL))
        ON DUPLICATE KEY UPDATE `ABRIR_AO_ENTRAR` = VALUES(`ABRIR_AO_ENTRAR`), `MAIS_USADAS` = VALUES(`MAIS_USADAS`), `NAO_PERGUNTAR` = VALUES(`NAO_PERGUNTAR`),
            `ULTIMA_SUGESTAO` = IF(p_marcar_sugestao = 1, CURDATE(), `ULTIMA_SUGESTAO`);
    SELECT 1 AS `OK`;
END",
"DROP PROCEDURE IF EXISTS `sp_usuario_tela_uso_limpar`",
"CREATE PROCEDURE `sp_usuario_tela_uso_limpar`(IN p_usuario BIGINT)
BEGIN
    DELETE FROM `usuario_tela_uso` WHERE `CODUSUARIO` = p_usuario;
    SELECT ROW_COUNT() AS `APAGADAS`;
END",
];

foreach ((new MenuCatalogoService($env))->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $s = $p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_tela_uso'"); $tem = (int)$s->fetchColumn() > 0; $s->closeCursor();
        $e['tabelas'] = $tem ? 'já existem' : ($simular ? 'serão criadas' : 'criadas');
        if (!$simular) {
            foreach ($SQL as $q) $p->exec($q);
            $s = $p->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME LIKE 'sp_usuario_tela_%'"); $n = (int)$s->fetchColumn(); $s->closeCursor();
            $e['conferencia'] = $n === 3 ? 'OK' : 'ERRO: procedures não conferem (' . $n . ')';
            if ($n !== 3) $rel['ok'] = false;
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = 'ERRO: ' . $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
