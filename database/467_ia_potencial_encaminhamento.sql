-- Migração 467 (09/12/2026) — Potenciais da IA encaminhados a quem APROVA o pilar no perfil de atribuições
-- (reunião com o Ricardo, 07/12/2026: "direcionamento dos potenciais pelo perfil de atribuição").
-- Aplicada por scripts/aplicar-migracao-467-ia-potencial-encaminhamento.php em cada banco de empresa com os potenciais da IA
-- (migração 138) e os responsáveis automáticos (migração 345). Pode ser executada mais de uma vez. Nenhum dado existente muda.
--
-- Regras:
--   * quando a análise de IA de um requisito termina, cada tipo de potencial sugerido (licença, monitoramento, treinamento,
--     infraestrutura, controle, influência) é encaminhado a quem APROVA o pilar correspondente na unidade do requisito
--     (perfil de atribuições vigente; sem unidade marcada no perfil = todas as unidades);
--   * quem foi encaminhado recebe um alerta, abre o resultado da análise e aprova ou rejeita os potenciais do seu pilar,
--     mesmo sem a permissão da tela Potenciais IA (o encaminhamento é a autorização);
--   * quem pediu a análise continua podendo abrir e decidir, como antes, e recebe um alerta dizendo para quem foi;
--   * ninguém aprova o pilar no perfil: nada muda (fica com quem pediu, como antes).
-- @@
CREATE TABLE IF NOT EXISTS `ml_potenciais_encaminhamentos` (
    `CODENCAMINHAMENTO` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `CODSOLICITACAO` BIGINT UNSIGNED NOT NULL COMMENT 'ml_potenciais_solicitacoes.codsolicitacao',
    `TIPO_POTENCIAL` VARCHAR(30) NOT NULL COMMENT 'LICENCA, MONITORAMENTO, TREINAMENTO, INFRAESTRUTURA, CONTROLE, INFLUENCIA',
    `CODUSUARIO` BIGINT UNSIGNED NOT NULL COMMENT 'Quem aprova o pilar no perfil de atribuições',
    `NOME` VARCHAR(150) NULL,
    `MODULO` VARCHAR(60) NULL,
    `PILAR` VARCHAR(100) NULL,
    `CODUNIDADE` BIGINT NULL,
    `MOTIVO` VARCHAR(500) NULL,
    `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`CODENCAMINHAMENTO`),
    UNIQUE KEY `ux_ml_pot_enc` (`CODSOLICITACAO`, `TIPO_POTENCIAL`, `CODUSUARIO`),
    KEY `ix_ml_pot_enc_usuario` (`CODUSUARIO`, `CODSOLICITACAO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE OR REPLACE VIEW `vw_ml_potenciais_encaminhamentos` AS
SELECT e.`CODENCAMINHAMENTO`, e.`CODSOLICITACAO`, e.`TIPO_POTENCIAL`, e.`CODUSUARIO`, e.`NOME`, e.`MODULO`, e.`PILAR`,
       e.`CODUNIDADE`, e.`MOTIVO`, e.`CRIADO_EM`,
       (SELECT COUNT(*) FROM `ml_potenciais` p
         WHERE p.`codsolicitacao` = e.`CODSOLICITACAO`
           AND UPPER(p.`tipo_potencial`) COLLATE utf8mb4_unicode_ci = e.`TIPO_POTENCIAL` COLLATE utf8mb4_unicode_ci
           AND p.`status` = 'SUGERIDO') AS `PENDENTES`
  FROM `ml_potenciais_encaminhamentos` e
-- @@
DROP PROCEDURE IF EXISTS `sp_ia_potencial_encaminhar`
-- @@
CREATE PROCEDURE `sp_ia_potencial_encaminhar`(IN p_solicitacao BIGINT, IN p_tipo VARCHAR(30), IN p_usuario BIGINT, IN p_nome VARCHAR(150),
    IN p_modulo VARCHAR(60), IN p_pilar VARCHAR(100), IN p_unidade BIGINT, IN p_motivo VARCHAR(500))
BEGIN
    -- Um registro por pedido, tipo de potencial e aprovador (repetir não duplica). Devolve NOVO = 1 quando gravou agora.
    DECLARE v_novo INT DEFAULT 0;
    IF COALESCE(p_solicitacao, 0) > 0 AND COALESCE(p_usuario, 0) > 0 AND TRIM(COALESCE(p_tipo, '')) <> '' THEN
        INSERT IGNORE INTO `ml_potenciais_encaminhamentos` (`CODSOLICITACAO`, `TIPO_POTENCIAL`, `CODUSUARIO`, `NOME`, `MODULO`, `PILAR`, `CODUNIDADE`, `MOTIVO`)
        VALUES (p_solicitacao, UPPER(TRIM(p_tipo)), p_usuario, LEFT(p_nome, 150), LEFT(p_modulo, 60), LEFT(p_pilar, 100), NULLIF(p_unidade, 0), LEFT(p_motivo, 500));
        SET v_novo = ROW_COUNT();
    END IF;
    SELECT GREATEST(v_novo, 0) AS `NOVO`;
END
