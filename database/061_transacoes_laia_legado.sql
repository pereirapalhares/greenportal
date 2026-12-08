-- Green Portal - Transações LAIA conforme LAIAXLegislacao, LAIAXDocumentos e LAIAXObjetivosMetas.
-- 08/12/2026: migração de DADOS do legado green_modelo — só vale no banco da MODELO. Em outro banco a linha abaixo
-- para o script (erro 1242), para não copiar os dados da MODELO para outra empresa.
DO (SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp' UNION ALL SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp');

SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `vlaiaxlegislacao` AS SELECT * FROM `green_modelo`.`vlaiaxlegislacao` WHERE 1=0;
CREATE TABLE IF NOT EXISTS `documentos` LIKE `green_modelo`.`documentos`;
CREATE TABLE IF NOT EXISTS `documentosxaspectos` LIKE `green_modelo`.`documentosxaspectos`;
CREATE TABLE IF NOT EXISTS `documentosximpactos` LIKE `green_modelo`.`documentosximpactos`;
CREATE TABLE IF NOT EXISTS `documentosxatividades` LIKE `green_modelo`.`documentosxatividades`;
CREATE TABLE IF NOT EXISTS `documentosxunidades` LIKE `green_modelo`.`documentosxunidades`;
CREATE TABLE IF NOT EXISTS `objetivosmetasxaspectos` LIKE `green_modelo`.`objetivosmetasxaspectos`;

INSERT IGNORE INTO `vlaiaxlegislacao` SELECT * FROM `green_modelo`.`vlaiaxlegislacao`;
INSERT IGNORE INTO `documentos` SELECT * FROM `green_modelo`.`documentos`;
INSERT IGNORE INTO `documentosxaspectos` SELECT * FROM `green_modelo`.`documentosxaspectos`;
INSERT IGNORE INTO `documentosximpactos` SELECT * FROM `green_modelo`.`documentosximpactos`;
INSERT IGNORE INTO `documentosxatividades` SELECT * FROM `green_modelo`.`documentosxatividades`;
INSERT IGNORE INTO `documentosxunidades` SELECT * FROM `green_modelo`.`documentosxunidades`;
INSERT IGNORE INTO `objetivosmetasxaspectos` SELECT * FROM `green_modelo`.`objetivosmetasxaspectos`;

CREATE OR REPLACE VIEW `vw_laia_requisitos_legais_grid` AS
SELECT DISTINCT v.`CODLEGISLACAO`, v.`LEGISLACAO`, v.`CODIGO`, v.`ARQUIVO`,
       v.`CODASPECTO`, v.`CODIMPACTO`, v.`CODATIVIDADE`, v.`CODUNIDADE`
  FROM `vlaiaxlegislacao` v;

CREATE OR REPLACE VIEW `vw_laia_controles_documentos_grid` AS
SELECT DISTINCT d.`CODDOCUMENTO`, d.`CODIGO`, d.`TITULO`, d.`ARQUIVO`,
       a.`CODASPECTO`, i.`CODIMPACTO`, t.`CODATIVIDADE`, u.`CODUNIDADE`,
       asp.`DSCASPECTO`, imp.`DSCIMPACTO`, ati.`DSCATIVIDADE`
  FROM `documentos` d
  LEFT JOIN `documentosxaspectos` a ON a.`CODDOCUMENTO`=d.`CODDOCUMENTO`
  LEFT JOIN `documentosximpactos` i ON i.`CODDOCUMENTO`=d.`CODDOCUMENTO`
  LEFT JOIN `documentosxatividades` t ON t.`CODDOCUMENTO`=d.`CODDOCUMENTO`
  LEFT JOIN `documentosxunidades` u ON u.`CODDOCUMENTO`=d.`CODDOCUMENTO`
  LEFT JOIN `aspectos` asp ON asp.`CODASPECTO`=a.`CODASPECTO`
  LEFT JOIN `impactos` imp ON imp.`CODIMPACTO`=i.`CODIMPACTO`
  LEFT JOIN `atividades` ati ON ati.`CODATIVIDADE`=t.`CODATIVIDADE`;

CREATE OR REPLACE VIEW `vw_laia_objetivos_metas_grid` AS
SELECT DISTINCT o.`CODOBJETIVO`, o.`CODIGO`, o.`ITEM_ATENDIDO_DA_POLITICA`, o.`OBJETIVO`,
       o.`META`, o.`INDICADOR`, o.`LIDER`, o.`TIPO_ESTRATEGICO_TATICO`,
       x.`CODASPECTO`, o.`codunidade` AS `CODUNIDADE`
  FROM `objetivosmetas` o
  LEFT JOIN `objetivosmetasxaspectos` x ON x.`CODOBJETIVO`=o.`CODOBJETIVO`;

INSERT INTO `menus`
 (`codmenu_pai`,`modulo`,`codigo`,`label`,`label_pt`,`label_en`,`label_es`,`url`,`nivel`,`ordem`,`ativo`)
SELECT p.`codmenu`,'MODULO_LEGAL',x.`codigo`,x.`label_pt`,x.`label_pt`,x.`label_en`,x.`label_es`,x.`url`,2,x.`ordem`,1
 FROM `menus` p CROSS JOIN (
 SELECT 'LAIA_REQUISITOS_LEGAIS' codigo,'LAIA - Requisitos legais' label_pt,'LAIA - Legal requirements' label_en,'LAIA - Requisitos legales' label_es,'/principal/modulolegal_requisitoslegais.php' url,29 ordem
 UNION ALL SELECT 'LAIA_CONTROLES_DOCUMENTOS','LAIA - Controles e documentos','LAIA - Controls and documents','LAIA - Controles y documentos','/principal/modulolegal_controles.php',30
 UNION ALL SELECT 'LAIA_OBJETIVOS_METAS','LAIA - Objetivos e metas','LAIA - Objectives and targets','LAIA - Objetivos y metas','/principal/modulolegal_objetivosmetas.php',31
 ) x WHERE p.`codigo`='MODULO_LEGAL' AND NOT EXISTS (SELECT 1 FROM `menus` e WHERE e.`codigo`=x.`codigo`);

INSERT INTO `permissoes`
 (`codperfil`,`codmenu`,`pode_incluir`,`pode_visualizar`,`pode_editar`,`pode_excluir`,`pode_exportar_excel`,`pode_gerar_pdf`)
SELECT p.`codperfil`,m.`codmenu`,0,IF(p.`codigo`='ADMINISTRADOR',1,0),0,0,IF(p.`codigo`='ADMINISTRADOR',1,0),0
 FROM `perfis` p CROSS JOIN `menus` m
 WHERE p.`ativo`=1 AND m.`codigo` IN ('LAIA_REQUISITOS_LEGAIS','LAIA_CONTROLES_DOCUMENTOS','LAIA_OBJETIVOS_METAS')
 AND NOT EXISTS (SELECT 1 FROM `permissoes` e WHERE e.`codperfil`=p.`codperfil` AND e.`codmenu`=m.`codmenu`);

INSERT INTO `registros_migracao`
 (`codigo_migracao`,`origem`,`destino`,`tipo`,`versao`,`status`,`quantidade_registros`,`iniciada_em`,`concluida_em`,`detalhes`)
VALUES ('LAIA_TRANSACOES_LEGADO_061','green_modelo.vlaiaxlegislacao; green_modelo.documentos*; green_modelo.objetivosmetasxaspectos','gmodelo_dbp.vlaiaxlegislacao; gmodelo_dbp.documentos*; gmodelo_dbp.objetivosmetasxaspectos','DADOS','1.0.0','CONCLUIDA',
 (SELECT COUNT(*) FROM `vlaiaxlegislacao`)+(SELECT COUNT(*) FROM `documentos`)+(SELECT COUNT(*) FROM `objetivosmetasxaspectos`),CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,
 JSON_OBJECT('transacoes',JSON_ARRAY('modulolegal_requisitoslegais.php','modulolegal_controles.php','modulolegal_objetivosmetas.php'),'filtro_legado','CODASPECTO_CODIMPACTO_CODATIVIDADE_CODUNIDADE'))
ON DUPLICATE KEY UPDATE status=VALUES(status),quantidade_registros=VALUES(quantidade_registros),concluida_em=VALUES(concluida_em),detalhes=VALUES(detalhes);
SET FOREIGN_KEY_CHECKS=1;
