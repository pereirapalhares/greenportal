-- Migração 440 — Visualizador único, entrega 3: carimbos e marcas d'água configuráveis por empresa e unidade
-- (requisitos do visualizador v1.5: CAR-01 a 04, 06 a 08, 12; MAG-01 a 05, 07, 08, 10). Banco de CADA EMPRESA.
-- codunidade NULL = vale para a empresa toda; com unidade = só para os registros daquela unidade. Um carimbo/marca da unidade
-- com o mesmo CÓDIGO de um da empresa prevalece sobre ele (variação da unidade). Toda alteração gera nova versão (histórico);
-- o carimbo aplicado num documento guarda a aparência e os dados da versão usada (doc_comentarios, ferramenta CARIMBO).
-- Leitura pelas views; gravação pelas procedures. Executado por scripts/aplicar-migracao-440-visualizador-carimbos.php.

-- @@
CREATE TABLE IF NOT EXISTS `doc_carimbos` (
    `codcarimbo` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codunidade` BIGINT NULL,
    `codigo` VARCHAR(40) NOT NULL,
    `nome` VARCHAR(120) NOT NULL,
    `titulo_pt` VARCHAR(80) NOT NULL,
    `titulo_en` VARCHAR(80) NULL,
    `titulo_es` VARCHAR(80) NULL,
    `formato` VARCHAR(12) NOT NULL DEFAULT 'RETANGULO',
    `cor` VARCHAR(9) NOT NULL DEFAULT '#1e88e5',
    `campos` VARCHAR(300) NOT NULL DEFAULT 'USUARIO,DATA,HORA',
    `campo_digitado` VARCHAR(80) NULL,
    `digitado_obrigatorio` TINYINT NOT NULL DEFAULT 0,
    `tipos` VARCHAR(500) NULL,
    `perfis` VARCHAR(500) NULL,
    `ordem` INT NOT NULL DEFAULT 100,
    `ativo` TINYINT NOT NULL DEFAULT 1,
    `versao` INT NOT NULL DEFAULT 1,
    `atualizado_por` BIGINT NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`codcarimbo`),
    KEY `ix_doc_carimbos` (`codigo`, `codunidade`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_marcas_dagua` (
    `codmarca` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codunidade` BIGINT NULL,
    `codigo` VARCHAR(40) NOT NULL,
    `nome` VARCHAR(120) NOT NULL,
    `texto_pt` VARCHAR(300) NOT NULL,
    `texto_en` VARCHAR(300) NULL,
    `texto_es` VARCHAR(300) NULL,
    `cor` VARCHAR(9) NOT NULL DEFAULT '#c62828',
    `opacidade` DECIMAL(4,2) NOT NULL DEFAULT 0.15,
    `tamanho` INT NOT NULL DEFAULT 48,
    `rotacao` INT NOT NULL DEFAULT -35,
    `posicao` VARCHAR(12) NOT NULL DEFAULT 'CENTRO',
    `aplicar_tela` TINYINT NOT NULL DEFAULT 1,
    `aplicar_copias` TINYINT NOT NULL DEFAULT 1,
    `tipos` VARCHAR(500) NULL,
    `ordem` INT NOT NULL DEFAULT 100,
    `ativo` TINYINT NOT NULL DEFAULT 1,
    `versao` INT NOT NULL DEFAULT 1,
    `atualizado_por` BIGINT NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`codmarca`),
    KEY `ix_doc_marcas` (`codigo`, `codunidade`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_config_versoes` (
    `codversao` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entidade` VARCHAR(12) NOT NULL,
    `codigo_registro` BIGINT NOT NULL,
    `versao` INT NOT NULL,
    `dados` TEXT NOT NULL,
    `codusuario` BIGINT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codversao`),
    KEY `ix_doc_config_versoes` (`entidade`, `codigo_registro`, `versao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_doc_carimbos` AS
SELECT `codcarimbo`, `codunidade`, `codigo`, `nome`, `titulo_pt`, `titulo_en`, `titulo_es`, `formato`, `cor`, `campos`, `campo_digitado`, `digitado_obrigatorio`,
       `tipos`, `perfis`, `ordem`, `ativo`, `versao`, `atualizado_por`, `atualizado_em` FROM `doc_carimbos`

-- @@
CREATE OR REPLACE VIEW `vw_doc_marcas_dagua` AS
SELECT `codmarca`, `codunidade`, `codigo`, `nome`, `texto_pt`, `texto_en`, `texto_es`, `cor`, `opacidade`, `tamanho`, `rotacao`, `posicao`, `aplicar_tela`, `aplicar_copias`,
       `tipos`, `ordem`, `ativo`, `versao`, `atualizado_por`, `atualizado_em` FROM `doc_marcas_dagua`

-- @@
CREATE OR REPLACE VIEW `vw_doc_config_versoes` AS
SELECT `codversao`, `entidade`, `codigo_registro`, `versao`, `dados`, `codusuario`, `criado_em` FROM `doc_config_versoes`

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_carimbo_salvar`

-- @@
-- Inclui (p_cod 0) ou altera um carimbo; p_dados = JSON com os campos (validados pela API). Alteração soma 1 na versão e guarda a
-- versão anterior inteira em doc_config_versoes.
CREATE PROCEDURE `sp_doc_carimbo_salvar`(IN p_cod BIGINT, IN p_dados TEXT, IN p_usuario BIGINT)
BEGIN
    DECLARE v_cod BIGINT UNSIGNED;
    IF p_cod IS NULL OR p_cod = 0 THEN
        INSERT INTO `doc_carimbos` (`codunidade`, `codigo`, `nome`, `titulo_pt`, `titulo_en`, `titulo_es`, `formato`, `cor`, `campos`, `campo_digitado`, `digitado_obrigatorio`, `tipos`, `perfis`, `ordem`, `ativo`, `atualizado_por`)
        VALUES (NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codunidade')) + 0, 0), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codigo')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.nome')),
                JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.titulo_pt')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.titulo_en')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.titulo_es')),
                JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.formato')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.cor')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.campos')),
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.campo_digitado')), ''), JSON_EXTRACT(p_dados, '$.digitado_obrigatorio') + 0,
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.tipos')), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.perfis')), ''),
                JSON_EXTRACT(p_dados, '$.ordem') + 0, JSON_EXTRACT(p_dados, '$.ativo') + 0, p_usuario);
        SET v_cod = LAST_INSERT_ID();
    ELSE
        SET v_cod = p_cod;
        INSERT INTO `doc_config_versoes` (`entidade`, `codigo_registro`, `versao`, `dados`, `codusuario`)
        SELECT 'CARIMBO', c.`codcarimbo`, c.`versao`, JSON_OBJECT('codunidade', c.`codunidade`, 'codigo', c.`codigo`, 'nome', c.`nome`, 'titulo_pt', c.`titulo_pt`, 'titulo_en', c.`titulo_en`,
               'titulo_es', c.`titulo_es`, 'formato', c.`formato`, 'cor', c.`cor`, 'campos', c.`campos`, 'campo_digitado', c.`campo_digitado`, 'digitado_obrigatorio', c.`digitado_obrigatorio`,
               'tipos', c.`tipos`, 'perfis', c.`perfis`, 'ordem', c.`ordem`, 'ativo', c.`ativo`), p_usuario
          FROM `doc_carimbos` c WHERE c.`codcarimbo` = p_cod;
        UPDATE `doc_carimbos`
           SET `codunidade` = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codunidade')) + 0, 0), `codigo` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codigo')),
               `nome` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.nome')), `titulo_pt` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.titulo_pt')),
               `titulo_en` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.titulo_en')), `titulo_es` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.titulo_es')),
               `formato` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.formato')), `cor` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.cor')),
               `campos` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.campos')), `campo_digitado` = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.campo_digitado')), ''),
               `digitado_obrigatorio` = JSON_EXTRACT(p_dados, '$.digitado_obrigatorio') + 0,
               `tipos` = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.tipos')), ''), `perfis` = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.perfis')), ''),
               `ordem` = JSON_EXTRACT(p_dados, '$.ordem') + 0, `ativo` = JSON_EXTRACT(p_dados, '$.ativo') + 0,
               `versao` = `versao` + 1, `atualizado_por` = p_usuario
         WHERE `codcarimbo` = p_cod;
    END IF;
    SELECT * FROM `vw_doc_carimbos` WHERE `codcarimbo` = v_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_marca_dagua_salvar`

-- @@
CREATE PROCEDURE `sp_doc_marca_dagua_salvar`(IN p_cod BIGINT, IN p_dados TEXT, IN p_usuario BIGINT)
BEGIN
    DECLARE v_cod BIGINT UNSIGNED;
    IF p_cod IS NULL OR p_cod = 0 THEN
        INSERT INTO `doc_marcas_dagua` (`codunidade`, `codigo`, `nome`, `texto_pt`, `texto_en`, `texto_es`, `cor`, `opacidade`, `tamanho`, `rotacao`, `posicao`, `aplicar_tela`, `aplicar_copias`, `tipos`, `ordem`, `ativo`, `atualizado_por`)
        VALUES (NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codunidade')) + 0, 0), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codigo')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.nome')),
                JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.texto_pt')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.texto_en')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.texto_es')),
                JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.cor')), JSON_EXTRACT(p_dados, '$.opacidade') + 0, JSON_EXTRACT(p_dados, '$.tamanho') + 0, JSON_EXTRACT(p_dados, '$.rotacao') + 0,
                JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.posicao')), JSON_EXTRACT(p_dados, '$.aplicar_tela') + 0, JSON_EXTRACT(p_dados, '$.aplicar_copias') + 0,
                NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.tipos')), ''), JSON_EXTRACT(p_dados, '$.ordem') + 0, JSON_EXTRACT(p_dados, '$.ativo') + 0, p_usuario);
        SET v_cod = LAST_INSERT_ID();
    ELSE
        SET v_cod = p_cod;
        INSERT INTO `doc_config_versoes` (`entidade`, `codigo_registro`, `versao`, `dados`, `codusuario`)
        SELECT 'MARCA', m.`codmarca`, m.`versao`, JSON_OBJECT('codunidade', m.`codunidade`, 'codigo', m.`codigo`, 'nome', m.`nome`, 'texto_pt', m.`texto_pt`, 'texto_en', m.`texto_en`,
               'texto_es', m.`texto_es`, 'cor', m.`cor`, 'opacidade', m.`opacidade`, 'tamanho', m.`tamanho`, 'rotacao', m.`rotacao`, 'posicao', m.`posicao`,
               'aplicar_tela', m.`aplicar_tela`, 'aplicar_copias', m.`aplicar_copias`, 'tipos', m.`tipos`, 'ordem', m.`ordem`, 'ativo', m.`ativo`), p_usuario
          FROM `doc_marcas_dagua` m WHERE m.`codmarca` = p_cod;
        UPDATE `doc_marcas_dagua`
           SET `codunidade` = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codunidade')) + 0, 0), `codigo` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codigo')),
               `nome` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.nome')), `texto_pt` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.texto_pt')),
               `texto_en` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.texto_en')), `texto_es` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.texto_es')),
               `cor` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.cor')), `opacidade` = JSON_EXTRACT(p_dados, '$.opacidade') + 0,
               `tamanho` = JSON_EXTRACT(p_dados, '$.tamanho') + 0, `rotacao` = JSON_EXTRACT(p_dados, '$.rotacao') + 0,
               `posicao` = JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.posicao')), `aplicar_tela` = JSON_EXTRACT(p_dados, '$.aplicar_tela') + 0,
               `aplicar_copias` = JSON_EXTRACT(p_dados, '$.aplicar_copias') + 0, `tipos` = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.tipos')), ''),
               `ordem` = JSON_EXTRACT(p_dados, '$.ordem') + 0, `ativo` = JSON_EXTRACT(p_dados, '$.ativo') + 0,
               `versao` = `versao` + 1, `atualizado_por` = p_usuario
         WHERE `codmarca` = p_cod;
    END IF;
    SELECT * FROM `vw_doc_marcas_dagua` WHERE `codmarca` = v_cod;
END
