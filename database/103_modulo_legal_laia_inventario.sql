-- Green Portal - restauração do Inventário do LAIA.
-- A origem legada é green_modelo.laia_inventario (transação 182:
-- mlLaiaIventario). O tenant modelo usa gmodelo_dbp.

-- 08/12/2026: migração de DADOS do legado green_modelo — só vale no banco da MODELO. Em outro banco a linha abaixo
-- para o script (erro 1242), para não copiar os dados da MODELO para outra empresa.
DO (SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp' UNION ALL SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp');

SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `laia_inventario`
  LIKE `green_modelo`.`laia_inventario`;
ALTER TABLE `laia_inventario`
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci,
  ENGINE = InnoDB;
INSERT IGNORE INTO `laia_inventario`
  SELECT * FROM `green_modelo`.`laia_inventario`;

CREATE OR REPLACE VIEW `vw_laia_inventario_grid` AS
SELECT i.`CODINVENTARIO`, i.`CODLAIA`, i.`CODUNIDADE`,
       u.`DSCUNIDADE`, i.`QTD`, i.`DSCPROCEDIMENTO`, i.`ORIGEM`,
       i.`entrada_material`
  FROM `laia_inventario` i
  LEFT JOIN `unidades` u
    ON u.`CODUNIDADE` = i.`CODUNIDADE`;
