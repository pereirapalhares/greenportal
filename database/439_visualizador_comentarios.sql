-- Migração 439 — Visualizador único, entrega 2: comentários e marcações (requisitos do visualizador v1.5: COM-01 a 07, 12, 13;
-- MKP-01 a 03, 06, 07). Banco de CADA EMPRESA. O arquivo nunca muda: comentários e marcações ficam aqui, ligados ao registro do
-- GED (tipo + valor), ao arquivo (o nome do arquivo no GED identifica a revisão), à página e à posição na página.
-- Geometria em coordenadas relativas à página (0 a 1, página como é mostrada sem girar), por isso vale em qualquer zoom.
-- Leitura pelas views; gravação pelas procedures (com histórico). Executado por scripts/aplicar-migracao-439-visualizador-comentarios.php.

-- @@
CREATE TABLE IF NOT EXISTS `doc_comentarios` (
    `codcomentario` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tipo` VARCHAR(40) NOT NULL,
    `valor` BIGINT NOT NULL,
    `arquivo` VARCHAR(255) NOT NULL,
    `pagina` INT NOT NULL DEFAULT 1,
    `ferramenta` VARCHAR(20) NOT NULL DEFAULT 'NOTA',
    `geometria` TEXT NULL,
    `cor` VARCHAR(9) NULL,
    `texto` TEXT NULL,
    `trecho` VARCHAR(500) NULL,
    `categoria` VARCHAR(20) NOT NULL DEFAULT 'GERAL',
    `situacao` VARCHAR(12) NOT NULL DEFAULT 'ABERTO',
    `visibilidade` VARCHAR(10) NOT NULL DEFAULT 'EQUIPE',
    `codusuario_autor` BIGINT NOT NULL,
    `nome_autor` VARCHAR(150) NULL,
    `codusuario_responsavel` BIGINT NULL,
    `prazo` DATE NULL,
    `resolvido_por` BIGINT NULL,
    `resolvido_em` DATETIME NULL,
    `motivo` VARCHAR(500) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`codcomentario`),
    KEY `ix_doc_coment_arquivo` (`tipo`, `valor`, `arquivo`(100), `pagina`),
    KEY `ix_doc_coment_resp` (`codusuario_responsavel`, `situacao`),
    KEY `ix_doc_coment_autor` (`codusuario_autor`, `situacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_comentario_respostas` (
    `codresposta` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codcomentario` BIGINT UNSIGNED NOT NULL,
    `texto` TEXT NOT NULL,
    `codusuario` BIGINT NOT NULL,
    `nome` VARCHAR(150) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codresposta`),
    KEY `ix_doc_coment_resp_coment` (`codcomentario`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_comentario_historico` (
    `codhistorico` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codcomentario` BIGINT UNSIGNED NOT NULL,
    `acao` VARCHAR(20) NOT NULL,
    `detalhe` TEXT NULL,
    `codusuario` BIGINT NULL,
    `nome` VARCHAR(150) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codhistorico`),
    KEY `ix_doc_coment_hist` (`codcomentario`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_doc_comentarios` AS
SELECT c.`codcomentario`, c.`tipo`, c.`valor`, c.`arquivo`, c.`pagina`, c.`ferramenta`, c.`geometria`, c.`cor`, c.`texto`, c.`trecho`, c.`categoria`,
       c.`situacao`, c.`visibilidade`, c.`codusuario_autor`, c.`nome_autor`, c.`codusuario_responsavel`,
       (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = c.`codusuario_responsavel` LIMIT 1) AS `nome_responsavel`,
       c.`prazo`, c.`resolvido_por`, (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = c.`resolvido_por` LIMIT 1) AS `nome_resolvido_por`,
       c.`resolvido_em`, c.`motivo`, c.`criado_em`, c.`atualizado_em`,
       (SELECT COUNT(*) FROM `doc_comentario_respostas` r WHERE r.`codcomentario` = c.`codcomentario`) AS `respostas`
  FROM `doc_comentarios` c

-- @@
CREATE OR REPLACE VIEW `vw_doc_comentario_respostas` AS
SELECT `codresposta`, `codcomentario`, `texto`, `codusuario`, `nome`, `criado_em` FROM `doc_comentario_respostas`

-- @@
CREATE OR REPLACE VIEW `vw_doc_comentario_historico` AS
SELECT `codhistorico`, `codcomentario`, `acao`, `detalhe`, `codusuario`, `nome`, `criado_em` FROM `doc_comentario_historico`

-- @@
-- Minhas pendências: comentário em aberto com responsável vira pendência dele (CODUSUARIO = responsável), com prazo quando houver.
CREATE OR REPLACE VIEW `vw_doc_comentarios_pendentes` AS
SELECT c.`codusuario_responsavel` AS `CODUSUARIO`, c.`codcomentario` AS `CODCOMENTARIO`, c.`tipo` AS `TIPO`, c.`valor` AS `VALOR`, c.`arquivo` AS `ARQUIVO`,
       c.`pagina` AS `PAGINA`, c.`texto` AS `TEXTO`, c.`categoria` AS `CATEGORIA`, c.`prazo` AS `PRAZO`, c.`nome_autor` AS `NOME_AUTOR`, c.`criado_em` AS `CRIADO_EM`
  FROM `doc_comentarios` c
 WHERE c.`situacao` = 'ABERTO' AND c.`codusuario_responsavel` IS NOT NULL

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_comentario_salvar`

-- @@
-- Inclui (p_cod NULL ou 0) ou altera um comentário/marcação. Na alteração, só os campos editáveis (texto, categoria, responsável,
-- prazo, visibilidade, geometria, cor); quem pode alterar é conferido pela API. Registra o histórico.
CREATE PROCEDURE `sp_doc_comentario_salvar`(IN p_cod BIGINT, IN p_tipo VARCHAR(40), IN p_valor BIGINT, IN p_arquivo VARCHAR(255), IN p_pagina INT,
    IN p_ferramenta VARCHAR(20), IN p_geometria TEXT, IN p_cor VARCHAR(9), IN p_texto TEXT, IN p_trecho VARCHAR(500), IN p_categoria VARCHAR(20),
    IN p_visibilidade VARCHAR(10), IN p_responsavel BIGINT, IN p_prazo DATE, IN p_usuario BIGINT, IN p_nome VARCHAR(150))
BEGIN
    DECLARE v_cod BIGINT UNSIGNED;
    IF p_cod IS NULL OR p_cod = 0 THEN
        INSERT INTO `doc_comentarios` (`tipo`, `valor`, `arquivo`, `pagina`, `ferramenta`, `geometria`, `cor`, `texto`, `trecho`, `categoria`, `visibilidade`,
               `codusuario_autor`, `nome_autor`, `codusuario_responsavel`, `prazo`)
        VALUES (p_tipo, p_valor, p_arquivo, GREATEST(1, IFNULL(p_pagina, 1)), IFNULL(p_ferramenta, 'NOTA'), p_geometria, p_cor, p_texto, p_trecho,
               IFNULL(p_categoria, 'GERAL'), IFNULL(p_visibilidade, 'EQUIPE'), p_usuario, p_nome, NULLIF(p_responsavel, 0), p_prazo);
        SET v_cod = LAST_INSERT_ID();
        INSERT INTO `doc_comentario_historico` (`codcomentario`, `acao`, `detalhe`, `codusuario`, `nome`)
        VALUES (v_cod, 'INCLUIDO', CONCAT('{"ferramenta":"', IFNULL(p_ferramenta, 'NOTA'), '","pagina":', GREATEST(1, IFNULL(p_pagina, 1)), '}'), p_usuario, p_nome);
    ELSE
        SET v_cod = p_cod;
        UPDATE `doc_comentarios`
           SET `texto` = p_texto, `categoria` = IFNULL(p_categoria, `categoria`), `visibilidade` = IFNULL(p_visibilidade, `visibilidade`),
               `codusuario_responsavel` = NULLIF(p_responsavel, 0), `prazo` = p_prazo,
               `geometria` = IFNULL(p_geometria, `geometria`), `cor` = IFNULL(p_cor, `cor`)
         WHERE `codcomentario` = p_cod;
        INSERT INTO `doc_comentario_historico` (`codcomentario`, `acao`, `detalhe`, `codusuario`, `nome`) VALUES (p_cod, 'ALTERADO', NULL, p_usuario, p_nome);
    END IF;
    SELECT * FROM `vw_doc_comentarios` WHERE `codcomentario` = v_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_comentario_situacao`

-- @@
-- Resolver (RESOLVIDO), reabrir (ABERTO) ou cancelar (CANCELADO, com motivo). Nada é apagado: o cancelado fica no histórico.
CREATE PROCEDURE `sp_doc_comentario_situacao`(IN p_cod BIGINT, IN p_situacao VARCHAR(12), IN p_motivo VARCHAR(500), IN p_usuario BIGINT, IN p_nome VARCHAR(150))
BEGIN
    UPDATE `doc_comentarios`
       SET `situacao` = p_situacao,
           `resolvido_por` = IF(p_situacao = 'ABERTO', NULL, p_usuario),
           `resolvido_em` = IF(p_situacao = 'ABERTO', NULL, NOW()),
           `motivo` = IF(p_situacao = 'CANCELADO', p_motivo, IF(p_situacao = 'ABERTO', NULL, `motivo`))
     WHERE `codcomentario` = p_cod;
    INSERT INTO `doc_comentario_historico` (`codcomentario`, `acao`, `detalhe`, `codusuario`, `nome`)
    VALUES (p_cod, p_situacao, p_motivo, p_usuario, p_nome);
    SELECT * FROM `vw_doc_comentarios` WHERE `codcomentario` = p_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_comentario_responder`

-- @@
CREATE PROCEDURE `sp_doc_comentario_responder`(IN p_cod BIGINT, IN p_texto TEXT, IN p_usuario BIGINT, IN p_nome VARCHAR(150))
BEGIN
    DECLARE v_id BIGINT UNSIGNED;
    INSERT INTO `doc_comentario_respostas` (`codcomentario`, `texto`, `codusuario`, `nome`) VALUES (p_cod, p_texto, p_usuario, p_nome);
    SET v_id = LAST_INSERT_ID();
    INSERT INTO `doc_comentario_historico` (`codcomentario`, `acao`, `detalhe`, `codusuario`, `nome`) VALUES (p_cod, 'RESPOSTA', NULL, p_usuario, p_nome);
    UPDATE `doc_comentarios` SET `atualizado_em` = NOW() WHERE `codcomentario` = p_cod;
    SELECT `codresposta`, `codcomentario`, `texto`, `codusuario`, `nome`, `criado_em` FROM `doc_comentario_respostas` WHERE `codresposta` = v_id;
END
