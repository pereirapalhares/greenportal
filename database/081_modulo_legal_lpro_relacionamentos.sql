-- LPRO: tabelas e views dos seis correlacionamentos legados.
-- 08/12/2026: migração de DADOS do legado green_modelo — só vale no banco da MODELO. Em outro banco a linha abaixo
-- para o script (erro 1242), para não copiar os dados da MODELO para outra empresa.
DO (SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp' UNION ALL SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp');

SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `infraestrutura` LIKE `green_modelo`.`infraestrutura`;
CREATE TABLE IF NOT EXISTS `infraestruturaxunidades` LIKE `green_modelo`.`infraestruturaxunidades`;
CREATE TABLE IF NOT EXISTS `atividadesxinfraestrutura` LIKE `green_modelo`.`atividadesxinfraestrutura`;
CREATE TABLE IF NOT EXISTS `controleadmin` LIKE `green_modelo`.`controleadmin`;
CREATE TABLE IF NOT EXISTS `controleadminxunidades` LIKE `green_modelo`.`controleadminxunidades`;
CREATE TABLE IF NOT EXISTS `atividadesxcontroleadmin` LIKE `green_modelo`.`atividadesxcontroleadmin`;
CREATE TABLE IF NOT EXISTS `epis` LIKE `green_modelo`.`epis`;
CREATE TABLE IF NOT EXISTS `episxunidades` LIKE `green_modelo`.`episxunidades`;
CREATE TABLE IF NOT EXISTS `atividadesxepis` LIKE `green_modelo`.`atividadesxepis`;
CREATE TABLE IF NOT EXISTS `documentosxperigos` LIKE `green_modelo`.`documentosxperigos`;
CREATE TABLE IF NOT EXISTS `documentosxriscos` LIKE `green_modelo`.`documentosxriscos`;
CREATE TABLE IF NOT EXISTS `objetivosmetasxperigos` LIKE `green_modelo`.`objetivosmetasxperigos`;
CREATE TABLE IF NOT EXISTS `objetivosmetasxriscos` LIKE `green_modelo`.`objetivosmetasxriscos`;

INSERT IGNORE INTO `infraestrutura` SELECT * FROM `green_modelo`.`infraestrutura`;
INSERT IGNORE INTO `infraestruturaxunidades` SELECT * FROM `green_modelo`.`infraestruturaxunidades`;
INSERT IGNORE INTO `atividadesxinfraestrutura` SELECT * FROM `green_modelo`.`atividadesxinfraestrutura`;
INSERT IGNORE INTO `controleadmin` SELECT * FROM `green_modelo`.`controleadmin`;
INSERT IGNORE INTO `controleadminxunidades` SELECT * FROM `green_modelo`.`controleadminxunidades`;
INSERT IGNORE INTO `atividadesxcontroleadmin` SELECT * FROM `green_modelo`.`atividadesxcontroleadmin`;
INSERT IGNORE INTO `epis` SELECT * FROM `green_modelo`.`epis`;
INSERT IGNORE INTO `episxunidades` SELECT * FROM `green_modelo`.`episxunidades`;
INSERT IGNORE INTO `atividadesxepis` SELECT * FROM `green_modelo`.`atividadesxepis`;
INSERT IGNORE INTO `documentosxperigos` SELECT * FROM `green_modelo`.`documentosxperigos`;
INSERT IGNORE INTO `documentosxriscos` SELECT * FROM `green_modelo`.`documentosxriscos`;
INSERT IGNORE INTO `objetivosmetasxperigos` SELECT * FROM `green_modelo`.`objetivosmetasxperigos`;
INSERT IGNORE INTO `objetivosmetasxriscos` SELECT * FROM `green_modelo`.`objetivosmetasxriscos`;

CREATE OR REPLACE VIEW `vw_lpro_requisitos_legais_grid` AS
SELECT DISTINCT l.`CODLEGISLACAO`, CONCAT(COALESCE(l.`CODIGO`,''),'/',COALESCE(l.`NR`,''),'/',COALESCE(l.`ANO`,'')) AS `LEGISLACAO`, l.`CODIGO` AS `ARQUIVO`, p.`CODPERIGO`, NULL AS `CODRISCO`, e.`CODUNIDADE`
  FROM `legislacaoxperigo` p JOIN `legislacaoxempresa` e ON e.`CODLEGISLACAO`=p.`CODLEGISLACAO` JOIN `glegislacao_dbp`.`legislacao` l ON l.`CODLEGISLACAO`=p.`CODLEGISLACAO`
 UNION
SELECT DISTINCT l.`CODLEGISLACAO`, CONCAT(COALESCE(l.`CODIGO`,''),'/',COALESCE(l.`NR`,''),'/',COALESCE(l.`ANO`,'')), l.`CODIGO`, NULL, r.`CODRISCO`, e.`CODUNIDADE`
  FROM `legislacaoxrisco` r JOIN `legislacaoxempresa` e ON e.`CODLEGISLACAO`=r.`CODLEGISLACAO` JOIN `glegislacao_dbp`.`legislacao` l ON l.`CODLEGISLACAO`=r.`CODLEGISLACAO`;

CREATE OR REPLACE VIEW `vw_lpro_controles_documentos_grid` AS
SELECT DISTINCT d.`CODDOCUMENTO`, d.`CODIGO`, d.`TITULO`, d.`ARQUIVO`, p.`CODPERIGO`, r.`CODRISCO`, u.`CODUNIDADE`, pg.`DSCPERIGO`, rs.`DSCRISCO`
  FROM `documentos` d LEFT JOIN `documentosxperigos` p ON p.`CODDOCUMENTO`=d.`CODDOCUMENTO` LEFT JOIN `documentosxriscos` r ON r.`CODDOCUMENTO`=d.`CODDOCUMENTO` INNER JOIN `documentosxunidades` u ON u.`CODDOCUMENTO`=d.`CODDOCUMENTO` LEFT JOIN `perigos` pg ON pg.`CODPERIGO`=p.`CODPERIGO` LEFT JOIN `riscos` rs ON rs.`CODRISCO`=r.`CODRISCO`;

CREATE OR REPLACE VIEW `vw_lpro_objetivos_metas_grid` AS
SELECT DISTINCT o.`CODOBJETIVO`, o.`CODIGO`, o.`ITEM_ATENDIDO_DA_POLITICA`, o.`OBJETIVO`, o.`META`, o.`INDICADOR`, o.`LIDER`, o.`TIPO_ESTRATEGICO_TATICO`, p.`CODPERIGO`, r.`CODRISCO`, o.`CODUNIDADE`
  FROM `objetivosmetas` o LEFT JOIN `objetivosmetasxperigos` p ON p.`CODOBJETIVO`=o.`CODOBJETIVO` LEFT JOIN `objetivosmetasxriscos` r ON r.`CODOBJETIVO`=o.`CODOBJETIVO`;

CREATE OR REPLACE VIEW `vw_lpro_infraestrutura_grid` AS
SELECT DISTINCT i.`CODINFRAESTRUTURA`, i.`DSCINFRAESTRUTURA`, a.`CODATIVIDADE`, u.`CODUNIDADE`
  FROM `infraestrutura` i JOIN `atividadesxinfraestrutura` a ON a.`CODINFRAESTRUTURA`=i.`CODINFRAESTRUTURA` JOIN `infraestruturaxunidades` u ON u.`CODINFRAESTRUTURA`=i.`CODINFRAESTRUTURA`;

CREATE OR REPLACE VIEW `vw_lpro_controles_administrativos_grid` AS
SELECT DISTINCT c.`CODCONTROLEADMIN`, c.`DSCCONTROLEADMIN`, a.`CODATIVIDADE`, u.`CODUNIDADE`
  FROM `controleadmin` c JOIN `atividadesxcontroleadmin` a ON a.`CODCONTROLEADMIN`=c.`CODCONTROLEADMIN` JOIN `controleadminxunidades` u ON u.`CODCONTROLEADMIN`=c.`CODCONTROLEADMIN`;

CREATE OR REPLACE VIEW `vw_lpro_epis_grid` AS
SELECT DISTINCT e.`CODEPIS`, e.`DSCEPIS`, a.`CODATIVIDADE`, u.`CODUNIDADE`
  FROM `epis` e JOIN `atividadesxepis` a ON a.`CODEPIS`=e.`CODEPIS` JOIN `episxunidades` u ON u.`CODEPIS`=e.`CODEPIS`;

INSERT INTO `registros_migracao` (`codigo_migracao`,`origem`,`destino`,`tipo`,`versao`,`status`,`quantidade_registros`,`iniciada_em`,`concluida_em`,`detalhes`)
VALUES ('LPRO_RELACIONAMENTOS_LEGADO_081','green_modelo.lpro_relacionamentos','gmodelo_dbp.vw_lpro_*_grid','DADOS','1.0.0','CONCLUIDA',0,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,JSON_OBJECT('transacoes',6,'filtros_contextuais',TRUE))
ON DUPLICATE KEY UPDATE status=VALUES(status),concluida_em=VALUES(concluida_em),detalhes=VALUES(detalhes);
SET FOREIGN_KEY_CHECKS=1;
