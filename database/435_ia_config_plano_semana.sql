-- Migração 435 — Configuração de IA por empresa e "Meu plano da semana" (02/12/2026).
-- Banco de cada empresa (g*_dbp). Decisões do usuário (02/12):
--   - Administração › Consumo de IA ganha a aba Configuração: IA ligada/desligada e o modelo da empresa (vazio = padrão do
--     sistema, GPT_AI_MODEL do .env); só o perfil ADMINISTRADOR altera, o ADM DA EMPRESA só consulta; cada troca fica no histórico.
--   - IA desligada: nenhum pedido novo de IA (IaTaximetro::exigirDisponivel); os que já estavam na fila terminam.
--   - Meu plano da semana na Home, para todos os usuários; o e-mail de segunda começa DESLIGADO (PLANO_EMAIL = 0) e cada
--     usuário pode recusar em Minha conta › Alertas por e-mail. PLANO_USUARIOS limita o plano a uma lista (piloto); vazio = todos.
--   - (02/12, 10h28) Ambiente de teste: o aviso do plano é um alerta do portal ("Seu plano da semana está pronto", link
--     principal/home_plano.php) e esse alerta NUNCA vira e-mail: sp_alertas_email_novos (343) devolve IGNORAR para ele. A mesma
--     regra foi gravada em database/343_alertas_email.sql para não se perder se a 343 for reaplicada.
-- Blocos separados por "-- @@" (scripts/aplicar-migracao-435-ia-config-plano.php). Textos comparados com COLLATE explícito.
-- @@
CREATE TABLE IF NOT EXISTS `ia_config` (
  `CHAVE` VARCHAR(40) NOT NULL,
  `VALOR` VARCHAR(500) NULL,
  `ALTERADO_POR` BIGINT NULL,
  `ALTERADO_POR_NOME` VARCHAR(150) NULL,
  `ALTERADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`CHAVE`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE TABLE IF NOT EXISTS `ia_config_historico` (
  `CODHISTORICO` BIGINT NOT NULL AUTO_INCREMENT,
  `CHAVE` VARCHAR(40) NOT NULL,
  `VALOR_ANTES` VARCHAR(500) NULL,
  `VALOR_DEPOIS` VARCHAR(500) NULL,
  `MOTIVO` VARCHAR(500) NULL,
  `CODUSUARIO` BIGINT NULL,
  `NOME_USUARIO` VARCHAR(150) NULL,
  `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODHISTORICO`),
  KEY `ix_ia_config_hist_chave` (`CHAVE`, `CRIADO_EM`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
INSERT IGNORE INTO `ia_config` (`CHAVE`, `VALOR`, `ALTERADO_POR_NOME`) VALUES
  ('IA_LIGADA', '1', 'migração 435'), ('MODELO', '', 'migração 435'), ('PLANO_LIGADO', '1', 'migração 435'),
  ('PLANO_EMAIL', '0', 'migração 435'), ('PLANO_USUARIOS', '', 'migração 435'),
  ('AGENTES_DESLIGADOS', '', 'migração 464')
-- @@
CREATE OR REPLACE VIEW `vw_ia_config` AS
SELECT CAST(COALESCE(MAX(CASE WHEN `CHAVE` = 'IA_LIGADA' THEN `VALOR` END), '1') AS UNSIGNED) AS `IA_LIGADA`,
       CONVERT(COALESCE(MAX(CASE WHEN `CHAVE` = 'MODELO' THEN `VALOR` END), '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `MODELO`,
       CAST(COALESCE(MAX(CASE WHEN `CHAVE` = 'PLANO_LIGADO' THEN `VALOR` END), '1') AS UNSIGNED) AS `PLANO_LIGADO`,
       CAST(COALESCE(MAX(CASE WHEN `CHAVE` = 'PLANO_EMAIL' THEN `VALOR` END), '0') AS UNSIGNED) AS `PLANO_EMAIL`,
       CONVERT(COALESCE(MAX(CASE WHEN `CHAVE` = 'PLANO_USUARIOS' THEN `VALOR` END), '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `PLANO_USUARIOS`,
       CONVERT(COALESCE(MAX(CASE WHEN `CHAVE` = 'AGENTES_DESLIGADOS' THEN `VALOR` END), '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `AGENTES_DESLIGADOS`,
       MAX(`ALTERADO_EM`) AS `ALTERADO_EM`
  FROM `ia_config`
-- @@
CREATE OR REPLACE VIEW `vw_ia_config_historico` AS
SELECT `CODHISTORICO`, `CHAVE`, `VALOR_ANTES`, `VALOR_DEPOIS`, `MOTIVO`, `CODUSUARIO`, `NOME_USUARIO`, `CRIADO_EM` FROM `ia_config_historico`
-- @@
DROP PROCEDURE IF EXISTS `sp_ia_config_salvar`
-- @@
CREATE PROCEDURE `sp_ia_config_salvar`(IN p_chave VARCHAR(40), IN p_valor VARCHAR(500), IN p_motivo VARCHAR(500), IN p_usuario BIGINT, IN p_nome VARCHAR(150))
BEGIN
  DECLARE v_chave VARCHAR(40) DEFAULT UPPER(TRIM(COALESCE(p_chave, '')));
  DECLARE v_valor VARCHAR(500) DEFAULT TRIM(COALESCE(p_valor, ''));
  DECLARE v_antes VARCHAR(500) DEFAULT NULL;
  IF v_chave COLLATE utf8mb4_unicode_ci NOT IN ('IA_LIGADA', 'MODELO', 'PLANO_LIGADO', 'PLANO_EMAIL', 'PLANO_USUARIOS', 'AGENTES_DESLIGADOS') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Configuração desconhecida.';
  END IF;
  IF v_chave COLLATE utf8mb4_unicode_ci IN ('IA_LIGADA', 'PLANO_LIGADO', 'PLANO_EMAIL') AND v_valor COLLATE utf8mb4_unicode_ci NOT IN ('0', '1') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Valor inválido: use 0 ou 1.';
  END IF;
  IF v_chave COLLATE utf8mb4_unicode_ci = 'MODELO' AND v_valor <> '' AND v_valor NOT REGEXP '^[A-Za-z0-9._:-]{2,100}$' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Nome de modelo inválido.';
  END IF;
  IF v_chave COLLATE utf8mb4_unicode_ci = 'PLANO_USUARIOS' AND v_valor <> '' AND v_valor NOT REGEXP '^[0-9]+(,[0-9]+)*$' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Lista de usuários inválida (códigos separados por vírgula).';
  END IF;
  -- Migração 464 (08/12/2026): agentes de IA desligados na empresa (tipos do taxímetro separados por vírgula; vazio = todos ligados)
  IF v_chave COLLATE utf8mb4_unicode_ci = 'AGENTES_DESLIGADOS' AND v_valor <> '' AND v_valor NOT REGEXP '^[A-Z0-9_]{2,40}(,[A-Z0-9_]{2,40})*$' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Lista de agentes inválida.';
  END IF;
  IF COALESCE(p_usuario, 0) < 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Usuário não informado.'; END IF;
  SELECT `VALOR` INTO v_antes FROM `ia_config` WHERE `CHAVE` = v_chave COLLATE utf8mb4_unicode_ci;
  IF NOT (COALESCE(v_antes, '') COLLATE utf8mb4_unicode_ci <=> v_valor COLLATE utf8mb4_unicode_ci) THEN
    INSERT INTO `ia_config` (`CHAVE`, `VALOR`, `ALTERADO_POR`, `ALTERADO_POR_NOME`) VALUES (v_chave, v_valor, p_usuario, p_nome)
      ON DUPLICATE KEY UPDATE `VALOR` = VALUES(`VALOR`), `ALTERADO_POR` = VALUES(`ALTERADO_POR`), `ALTERADO_POR_NOME` = VALUES(`ALTERADO_POR_NOME`);
    INSERT INTO `ia_config_historico` (`CHAVE`, `VALOR_ANTES`, `VALOR_DEPOIS`, `MOTIVO`, `CODUSUARIO`, `NOME_USUARIO`)
      VALUES (v_chave, v_antes, v_valor, NULLIF(TRIM(COALESCE(p_motivo, '')), ''), p_usuario, p_nome);
    SELECT v_chave AS `CHAVE`, v_antes AS `VALOR_ANTES`, v_valor AS `VALOR_DEPOIS`, 1 AS `ALTERADO`;
  ELSE
    SELECT v_chave AS `CHAVE`, v_antes AS `VALOR_ANTES`, v_valor AS `VALOR_DEPOIS`, 0 AS `ALTERADO`;
  END IF;
END
-- @@
CREATE TABLE IF NOT EXISTS `plano_semana` (
  `CODPLANO` BIGINT NOT NULL AUTO_INCREMENT,
  `CODUSUARIO` BIGINT NOT NULL,
  `SEMANA` DATE NOT NULL COMMENT 'segunda-feira da semana',
  `DIA` DATE NOT NULL,
  `TIPO` VARCHAR(10) NOT NULL COMMENT 'SEMANAL (segunda), DIARIO (terça a sexta, só quando as pendências mudaram), MANUAL (Atualizar)',
  `COM_IA` TINYINT NOT NULL DEFAULT 0,
  `MODELO` VARCHAR(100) NULL,
  `RESUMO` TEXT NULL,
  `ITENS` LONGTEXT NULL COMMENT 'JSON: [{id, pilar, titulo, motivo, prazo, url, grupo, porque}]',
  `QTD` INT NOT NULL DEFAULT 0,
  `HASH` CHAR(40) NULL,
  `ERRO` VARCHAR(500) NULL,
  `EMAIL_ENVIADO_EM` DATETIME NULL,
  `GERADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODPLANO`),
  KEY `ix_plano_semana_usuario` (`CODUSUARIO`, `SEMANA`, `GERADO_EM`),
  KEY `ix_plano_semana_dia` (`DIA`, `TIPO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE TABLE IF NOT EXISTS `plano_semana_feedback` (
  `CODPLANO` BIGINT NOT NULL,
  `CODUSUARIO` BIGINT NOT NULL,
  `UTIL` TINYINT NOT NULL,
  `RESPONDIDO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODPLANO`, `CODUSUARIO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE TABLE IF NOT EXISTS `plano_semana_pref` (
  `CODUSUARIO` BIGINT NOT NULL,
  `EMAIL` TINYINT NOT NULL DEFAULT 1,
  `ALTERADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODUSUARIO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE OR REPLACE VIEW `vw_plano_semana` AS
SELECT p.`CODPLANO`, p.`CODUSUARIO`, p.`SEMANA`, p.`DIA`, p.`TIPO`, p.`COM_IA`, p.`MODELO`, p.`RESUMO`, p.`ITENS`, p.`QTD`, p.`HASH`, p.`ERRO`,
       p.`EMAIL_ENVIADO_EM`, p.`GERADO_EM`, f.`UTIL`, f.`RESPONDIDO_EM`
  FROM `plano_semana` p LEFT JOIN `plano_semana_feedback` f ON f.`CODPLANO` = p.`CODPLANO` AND f.`CODUSUARIO` = p.`CODUSUARIO`
-- @@
CREATE OR REPLACE VIEW `vw_plano_semana_pref` AS
SELECT u.`codusuario` AS `CODUSUARIO`, CONVERT(COALESCE(u.`nome`, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `NOME`,
       CONVERT(TRIM(COALESCE(u.`email`, '')) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `EMAIL_ENDERECO`,
       COALESCE(p.`EMAIL`, 1) AS `EMAIL`, p.`ALTERADO_EM`
  FROM `usuarios` u LEFT JOIN `plano_semana_pref` p ON p.`CODUSUARIO` = u.`codusuario`
 WHERE u.`ativo` = 1
-- @@
CREATE OR REPLACE VIEW `vw_plano_semana_uso` AS
SELECT p.`SEMANA`, COUNT(*) AS `PLANOS`, COUNT(DISTINCT p.`CODUSUARIO`) AS `USUARIOS`, SUM(p.`COM_IA`) AS `COM_IA`,
       SUM(f.`UTIL` = 1) AS `UTIL_SIM`, SUM(f.`UTIL` = 0) AS `UTIL_NAO`, SUM(p.`EMAIL_ENVIADO_EM` IS NOT NULL) AS `EMAILS`
  FROM `plano_semana` p LEFT JOIN `plano_semana_feedback` f ON f.`CODPLANO` = p.`CODPLANO` AND f.`CODUSUARIO` = p.`CODUSUARIO`
 GROUP BY p.`SEMANA`
-- @@
DROP PROCEDURE IF EXISTS `sp_plano_semana_gravar`
-- @@
CREATE PROCEDURE `sp_plano_semana_gravar`(IN p_usuario BIGINT, IN p_semana DATE, IN p_tipo VARCHAR(10), IN p_com_ia TINYINT, IN p_modelo VARCHAR(100),
  IN p_resumo TEXT, IN p_itens LONGTEXT, IN p_qtd INT, IN p_hash CHAR(40), IN p_erro VARCHAR(500))
BEGIN
  IF COALESCE(p_usuario, 0) < 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Usuário não informado.'; END IF;
  IF UPPER(COALESCE(p_tipo, '')) COLLATE utf8mb4_unicode_ci NOT IN ('SEMANAL', 'DIARIO', 'MANUAL') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tipo de plano inválido.'; END IF;
  INSERT INTO `plano_semana` (`CODUSUARIO`, `SEMANA`, `DIA`, `TIPO`, `COM_IA`, `MODELO`, `RESUMO`, `ITENS`, `QTD`, `HASH`, `ERRO`)
  VALUES (p_usuario, p_semana, CURDATE(), UPPER(p_tipo), COALESCE(p_com_ia, 0), NULLIF(p_modelo, ''), p_resumo, p_itens, COALESCE(p_qtd, 0), p_hash, NULLIF(p_erro, ''));
  SELECT LAST_INSERT_ID() AS `CODPLANO`;
END
-- @@
DROP PROCEDURE IF EXISTS `sp_plano_semana_feedback`
-- @@
CREATE PROCEDURE `sp_plano_semana_feedback`(IN p_plano BIGINT, IN p_usuario BIGINT, IN p_util TINYINT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM `plano_semana` WHERE `CODPLANO` = p_plano AND `CODUSUARIO` = p_usuario) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Plano não encontrado.';
  END IF;
  INSERT INTO `plano_semana_feedback` (`CODPLANO`, `CODUSUARIO`, `UTIL`) VALUES (p_plano, p_usuario, IF(p_util = 1, 1, 0))
    ON DUPLICATE KEY UPDATE `UTIL` = VALUES(`UTIL`);
  SELECT p_plano AS `CODPLANO`, IF(p_util = 1, 1, 0) AS `UTIL`;
END
-- @@
DROP PROCEDURE IF EXISTS `sp_plano_semana_pref_salvar`
-- @@
CREATE PROCEDURE `sp_plano_semana_pref_salvar`(IN p_usuario BIGINT, IN p_email TINYINT)
BEGIN
  IF COALESCE(p_usuario, 0) < 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Usuário não informado.'; END IF;
  INSERT INTO `plano_semana_pref` (`CODUSUARIO`, `EMAIL`) VALUES (p_usuario, IF(p_email = 1, 1, 0)) ON DUPLICATE KEY UPDATE `EMAIL` = VALUES(`EMAIL`);
  SELECT p_usuario AS `CODUSUARIO`, IF(p_email = 1, 1, 0) AS `EMAIL`;
END
-- @@
DROP PROCEDURE IF EXISTS `sp_plano_semana_email_marcar`
-- @@
CREATE PROCEDURE `sp_plano_semana_email_marcar`(IN p_plano BIGINT)
BEGIN
  UPDATE `plano_semana` SET `EMAIL_ENVIADO_EM` = NOW() WHERE `CODPLANO` = p_plano AND `EMAIL_ENVIADO_EM` IS NULL;
  SELECT ROW_COUNT() AS `MARCADOS`;
END
-- @@
-- Alertas → e-mail (343) com a exceção do plano da semana; só é gravado onde a 343 está instalada (o runner confere)
DROP PROCEDURE IF EXISTS `sp_alertas_email_novos`
-- @@
CREATE PROCEDURE `sp_alertas_email_novos`(IN p_limite INT)
BEGIN
  -- Alertas depois da marca (o primeiro uso grava a marca no último alerta existente: o histórico não vai por e-mail),
  -- com o e-mail e a escolha da pessoa. Alerta com mais de 1 dia (serviço parado) e "Exportação iniciada" saem como IGNORAR.
  DECLARE v_marca BIGINT DEFAULT NULL;
  SELECT CAST(`VALOR` AS UNSIGNED) INTO v_marca FROM `alertas_email_controle` WHERE `CHAVE` = 'ULTIMO_CODALERTA';
  IF v_marca IS NULL THEN
    SELECT COALESCE(MAX(`codalerta`), 0) INTO v_marca FROM `alertas`;
    INSERT INTO `alertas_email_controle` (`CHAVE`, `VALOR`) VALUES ('ULTIMO_CODALERTA', v_marca) ON DUPLICATE KEY UPDATE `VALOR` = VALUES(`VALOR`);
  END IF;
  SELECT a.`codalerta` AS `CODALERTA`, a.`codusuario` AS `CODUSUARIO`, a.`titulo` AS `TITULO`, a.`mensagem` AS `MENSAGEM`, a.`link` AS `LINK`, a.`criado_em` AS `CRIADO_EM`,
         COALESCE(p.`NOME`, '') AS `NOME`, COALESCE(p.`EMAIL`, '') AS `EMAIL`, COALESCE(p.`MODO`, 'NAO') AS `MODO`,
         CASE WHEN p.`CODUSUARIO` IS NULL THEN 'IGNORAR'
              WHEN a.`criado_em` < NOW() - INTERVAL 1 DAY THEN 'IGNORAR'
              WHEN CONVERT(COALESCE(a.`titulo`, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE 'Exporta__o iniciada%' THEN 'IGNORAR'
              -- migração 435 (02/12/2026): o aviso do Meu plano da semana fica só no portal, nunca por e-mail
              WHEN CONVERT(COALESCE(a.`link`, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE '%home_plano.php%' THEN 'IGNORAR'
              ELSE p.`MODO` END AS `ACAO`
    FROM `alertas` a
    LEFT JOIN `vw_alertas_email_pref` p ON p.`CODUSUARIO` = a.`codusuario`
   WHERE a.`codalerta` > v_marca
   ORDER BY a.`codalerta`
   LIMIT p_limite;
END
