-- Migração 438 — Visualizador único, entrega 1. Banco de CADA EMPRESA: configuração do visualizador (chave/valor).
-- Nesta entrega só a chave NOVO_VISUALIZADOR ('1' = arquivos PDF do GED abrem no visualizador novo; '0' = visualizador atual).
-- As próximas entregas usam a mesma tabela (Configurações › Visualizador). Leitura pela view; gravação pela procedure.
-- Executado por scripts/aplicar-migracao-438-visualizador-base.php (blocos separados por "-- @@").

-- @@
CREATE TABLE IF NOT EXISTS `visualizador_config` (
    `chave` VARCHAR(60) NOT NULL,
    `valor` VARCHAR(2000) NULL,
    `atualizado_por` INT NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `visualizador_config_historico` (
    `codhistorico` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `chave` VARCHAR(60) NOT NULL,
    `valor_anterior` VARCHAR(2000) NULL,
    `valor_novo` VARCHAR(2000) NULL,
    `codusuario` INT NULL,
    `origem` VARCHAR(60) NULL,
    `alterado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codhistorico`),
    KEY `ix_visualizador_config_hist` (`chave`, `alterado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_visualizador_config` AS
SELECT `chave`, `valor`, `atualizado_por`, `atualizado_em` FROM `visualizador_config`

-- @@
DROP PROCEDURE IF EXISTS `sp_visualizador_config_salvar`

-- @@
-- Grava uma chave e registra o histórico (quem, quando, de onde) só quando o valor muda.
CREATE PROCEDURE `sp_visualizador_config_salvar`(IN p_chave VARCHAR(60), IN p_valor VARCHAR(2000), IN p_usuario INT, IN p_origem VARCHAR(60))
BEGIN
    DECLARE v_anterior VARCHAR(2000) DEFAULT NULL;
    DECLARE v_existe INT DEFAULT 0;
    SELECT COUNT(*), MAX(`valor`) INTO v_existe, v_anterior FROM `visualizador_config` WHERE `chave` = p_chave COLLATE utf8mb4_unicode_ci;
    IF v_existe = 0 OR NOT (v_anterior COLLATE utf8mb4_unicode_ci <=> p_valor COLLATE utf8mb4_unicode_ci) THEN
        INSERT INTO `visualizador_config` (`chave`, `valor`, `atualizado_por`) VALUES (p_chave, p_valor, p_usuario)
            ON DUPLICATE KEY UPDATE `valor` = VALUES(`valor`), `atualizado_por` = VALUES(`atualizado_por`);
        INSERT INTO `visualizador_config_historico` (`chave`, `valor_anterior`, `valor_novo`, `codusuario`, `origem`)
        VALUES (p_chave, v_anterior, p_valor, p_usuario, p_origem);
    END IF;
    SELECT `chave`, `valor` FROM `visualizador_config` WHERE `chave` = p_chave COLLATE utf8mb4_unicode_ci;
END
