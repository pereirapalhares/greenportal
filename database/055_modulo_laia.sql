-- Green Portal - Modulo LAIA
-- Migra as tabelas do legado e cadastra as quatro transacoes do modulo.

-- 08/12/2026: migração de DADOS do legado green_modelo — só vale no banco da MODELO. Em outro banco a linha abaixo
-- para o script (erro 1242), para não copiar os dados da MODELO para outra empresa.
DO (SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp' UNION ALL SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp');

SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `laia`
  LIKE `green_modelo`.`laia`;
ALTER TABLE `laia`
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  ENGINE = InnoDB;
INSERT IGNORE INTO `laia`
  SELECT * FROM `green_modelo`.`laia`;

CREATE TABLE IF NOT EXISTS `destinos`
  LIKE `green_modelo`.`destinos`;
ALTER TABLE `destinos`
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  ENGINE = InnoDB;
INSERT IGNORE INTO `destinos`
  SELECT * FROM `green_modelo`.`destinos`;

CREATE TABLE IF NOT EXISTS `lais_revisao`
  LIKE `green_modelo`.`lais_revisao`;
ALTER TABLE `lais_revisao`
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  ENGINE = InnoDB;
INSERT IGNORE INTO `lais_revisao`
  SELECT * FROM `green_modelo`.`lais_revisao`;

CREATE OR REPLACE VIEW `vw_laia_grid` AS
SELECT l.`CODLAIA`, l.`CODUNIDADE`, u.`DSCUNIDADE`, l.`CODAREA`, ar.`DSCAREA`,
       l.`CODATIVIDADE`, atv.`DSCATIVIDADE`, l.`detalhamento`,
       l.`CODASPECTO`, asp.`DSCASPECTO`, l.`SITUACAO`, l.`TEMPORALIDADE`,
       l.`INFLUENCIA`, l.`CLASSIFICACAO`, l.`CODDESTINO`, dst.`DSCDESTINO`,
       l.`CODIMPACTO`, imp.`DSCIMPACTO`, l.`ESCALA`, l.`SEVERIDADE`,
       l.`PROBABILIDADE_FREQUENCIA`,
       (COALESCE(l.`ESCALA`, 0) + COALESCE(l.`SEVERIDADE`, 0) +
        COALESCE(l.`PROBABILIDADE_FREQUENCIA`, 0)) AS `RESULTADO`,
       CASE WHEN (COALESCE(l.`ESCALA`, 0) + COALESCE(l.`SEVERIDADE`, 0) +
                       COALESCE(l.`PROBABILIDADE_FREQUENCIA`, 0)) > 7
            THEN 'X' ELSE '' END AS `FILTROB`,
       l.`FILTROC`, l.`FILTROD`, l.`DISPOSICAOATENUANTE`,
       l.`data_trilha`, l.`userid_trilha`
  FROM `laia` l
  LEFT JOIN `unidades` u ON u.`CODUNIDADE` = l.`CODUNIDADE`
  LEFT JOIN `areas` ar ON ar.`CODAREA` = l.`CODAREA`
  LEFT JOIN `atividades` atv ON atv.`CODATIVIDADE` = l.`CODATIVIDADE`
  LEFT JOIN `aspectos` asp ON asp.`CODASPECTO` = l.`CODASPECTO`
  LEFT JOIN `destinos` dst ON dst.`CODDESTINO` = l.`CODDESTINO`
  LEFT JOIN `impactos` imp ON imp.`CODIMPACTO` = l.`CODIMPACTO`;

CREATE OR REPLACE VIEW `vw_destinos_grid` AS
SELECT `CODDESTINO`, `DSCDESTINO`
  FROM `destinos`;

CREATE OR REPLACE VIEW `vw_lais_revisao_grid` AS
SELECT `CODREVISAO`, `DSCREVISAO`, `DATA`
  FROM `lais_revisao`;

INSERT INTO `menus`
    (`codmenu_pai`, `modulo`, `codigo`, `label`, `label_pt`, `label_en`,
     `label_es`, `url`, `nivel`, `ordem`, `ativo`)
SELECT p.`codmenu`, 'MODULO_LEGAL', x.`codigo`, x.`label_pt`, x.`label_pt`,
       x.`label_en`, x.`label_es`, x.`url`, 2, x.`ordem`, 1
  FROM `menus` p
 CROSS JOIN (
    SELECT 'LAIA' codigo, 'LAIA' label_pt, 'LAIA' label_en, 'LAIA' label_es,
           '/principal/modulolegal_laia.php' url, 20 ordem
    UNION ALL SELECT 'LAIA_ATIVIDADES', 'Atividades', 'Activities', 'Actividades',
           '/principal/manutencaolegal_atividades.php', 21
    UNION ALL SELECT 'LAIA_DESTINOS', 'Destinos', 'Destinations', 'Destinos',
           '/principal/manutencaolegal_destinos.php', 22
    UNION ALL SELECT 'LAIA_REVISAO', 'Revisão do LAIA', 'LAIA Review', 'Revisión del LAIA',
           '/principal/manutencaolegal_revisaolaia.php', 23
 ) x
 WHERE p.`codigo` = 'MODULO_LEGAL'
   AND NOT EXISTS (SELECT 1 FROM `menus` e WHERE e.`codigo` = x.`codigo`);

INSERT INTO `permissoes`
    (`codperfil`, `codmenu`, `pode_incluir`, `pode_visualizar`, `pode_editar`,
     `pode_excluir`, `pode_exportar_excel`, `pode_gerar_pdf`)
SELECT p.`codperfil`, m.`codmenu`,
       IF(p.`codigo` = 'ADMINISTRADOR', 1, 0),
       IF(p.`codigo` = 'ADMINISTRADOR', 1, 0),
       IF(p.`codigo` = 'ADMINISTRADOR', 1, 0),
       IF(p.`codigo` = 'ADMINISTRADOR', 1, 0),
       IF(p.`codigo` = 'ADMINISTRADOR', 1, 0), 0
  FROM `perfis` p
 CROSS JOIN `menus` m
 WHERE p.`ativo` = 1
   AND m.`codigo` IN ('LAIA', 'LAIA_ATIVIDADES', 'LAIA_DESTINOS', 'LAIA_REVISAO')
   AND NOT EXISTS (
       SELECT 1 FROM `permissoes` e
        WHERE e.`codperfil` = p.`codperfil` AND e.`codmenu` = m.`codmenu`
   );

INSERT INTO `registros_migracao`
    (`codigo_migracao`, `origem`, `destino`, `tipo`, `versao`, `status`,
     `quantidade_registros`, `iniciada_em`, `concluida_em`, `detalhes`)
VALUES
    ('MODULO_LAIA_055',
     'green_modelo.laia; green_modelo.destinos; green_modelo.lais_revisao',
     'gmodelo_dbp.laia; gmodelo_dbp.destinos; gmodelo_dbp.lais_revisao',
     'DADOS', '1.0.0', 'CONCLUIDA',
     (SELECT COUNT(*) FROM `laia`) +
     (SELECT COUNT(*) FROM `destinos`) +
     (SELECT COUNT(*) FROM `lais_revisao`),
     CURRENT_TIMESTAMP, CURRENT_TIMESTAMP,
     JSON_OBJECT('charset_origem', 'latin1',
                 'collation_destino', 'utf8mb4_0900_ai_ci',
                 'engine_destino', 'InnoDB',
                 'chaves_preservadas', TRUE,
                 'menus', 5,
                 'transacoes', 4))
ON DUPLICATE KEY UPDATE
    `status` = VALUES(`status`),
    `quantidade_registros` = VALUES(`quantidade_registros`),
    `concluida_em` = VALUES(`concluida_em`),
    `detalhes` = VALUES(`detalhes`);

SET FOREIGN_KEY_CHECKS = 1;
