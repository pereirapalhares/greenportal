-- Migração 443 — Visualizador único, entrega 7: confirmação de leitura (requisito VIS-12) e busca nos comentários (VIS-14).
-- Banco de CADA EMPRESA. Executado por scripts/aplicar-migracao-443-visualizador-leitura.php.
-- Confirmação de leitura: quem tem a permissão pede a leitura de um arquivo do GED (a revisão = o nome do arquivo) a pessoas;
-- cada pessoa abre o documento no visualizador e confirma "Li e entendi". Fica gravado quando, de qual arquivo (com o SHA-1 do
-- arquivo naquele momento) e quantas páginas a pessoa percorreu. O pedido pendente aparece em Minhas pendências.
-- Uma linha por arquivo e pessoa: pedir de novo a quem já leu não apaga a leitura; pedido cancelado pode ser refeito.
-- Leitura pelas views; gravação pelas procedures. As comparações com os parâmetros usam COLLATE utf8mb4_unicode_ci (a tabela é
-- unicode_ci e os parâmetros vêm com a collation padrão do banco, 0900_ai_ci: sem isso, erro 1267 "Illegal mix of collations").

-- @@
CREATE TABLE IF NOT EXISTS `doc_leituras` (
    `codleitura` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tipo` VARCHAR(40) NOT NULL,
    `valor` BIGINT NOT NULL,
    `arquivo` VARCHAR(255) NOT NULL,
    `codusuario` BIGINT NOT NULL,
    `situacao` VARCHAR(12) NOT NULL DEFAULT 'PENDENTE',
    `prazo` DATE NULL,
    `origem` VARCHAR(20) NOT NULL DEFAULT 'MANUAL',
    `pedido_por` BIGINT NULL,
    `nome_pedido_por` VARCHAR(150) NULL,
    `pedido_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `lido_em` DATETIME NULL,
    `hash_arquivo` VARCHAR(64) NULL,
    `paginas_vistas` INT NULL,
    `total_paginas` INT NULL,
    `cancelado_por` BIGINT NULL,
    `cancelado_em` DATETIME NULL,
    `motivo` VARCHAR(500) NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`codleitura`),
    UNIQUE KEY `ux_doc_leitura` (`tipo`, `valor`, `arquivo`(150), `codusuario`),
    KEY `ix_doc_leitura_usuario` (`codusuario`, `situacao`),
    KEY `ix_doc_leitura_pedido` (`pedido_por`, `situacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_doc_leituras` AS
SELECT l.`codleitura`, l.`tipo`, l.`valor`, l.`arquivo`, l.`codusuario`,
       (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = l.`codusuario` LIMIT 1) AS `nome_usuario`,
       l.`situacao`, l.`prazo`, l.`origem`, l.`pedido_por`, l.`nome_pedido_por`, l.`pedido_em`, l.`lido_em`, l.`hash_arquivo`,
       l.`paginas_vistas`, l.`total_paginas`, l.`cancelado_por`,
       (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = l.`cancelado_por` LIMIT 1) AS `nome_cancelado_por`,
       l.`cancelado_em`, l.`motivo`, l.`atualizado_em`
  FROM `doc_leituras` l

-- @@
-- Minhas pendências: leitura pedida e ainda não confirmada (CODUSUARIO = quem deve ler), com prazo quando houver.
CREATE OR REPLACE VIEW `vw_doc_leituras_pendentes` AS
SELECT l.`codusuario` AS `CODUSUARIO`, l.`codleitura` AS `CODLEITURA`, l.`tipo` AS `TIPO`, l.`valor` AS `VALOR`, l.`arquivo` AS `ARQUIVO`,
       l.`prazo` AS `PRAZO`, l.`nome_pedido_por` AS `NOME_PEDIDO_POR`, l.`pedido_em` AS `PEDIDO_EM`, l.`origem` AS `ORIGEM`
  FROM `doc_leituras` l
 WHERE l.`situacao` = 'PENDENTE'

-- @@
-- Busca nos comentários (VIS-14): a view ganha o texto das respostas (texto_respostas), para a busca do painel achar também o que foi respondido.
CREATE OR REPLACE VIEW `vw_doc_comentarios` AS
SELECT c.`codcomentario`, c.`tipo`, c.`valor`, c.`arquivo`, c.`pagina`, c.`ferramenta`, c.`geometria`, c.`cor`, c.`texto`, c.`trecho`, c.`categoria`,
       c.`situacao`, c.`visibilidade`, c.`codusuario_autor`, c.`nome_autor`, c.`codusuario_responsavel`,
       (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = c.`codusuario_responsavel` LIMIT 1) AS `nome_responsavel`,
       c.`prazo`, c.`resolvido_por`, (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = c.`resolvido_por` LIMIT 1) AS `nome_resolvido_por`,
       c.`resolvido_em`, c.`motivo`, c.`criado_em`, c.`atualizado_em`,
       (SELECT COUNT(*) FROM `doc_comentario_respostas` r WHERE r.`codcomentario` = c.`codcomentario`) AS `respostas`,
       (SELECT SUBSTRING(GROUP_CONCAT(CONCAT(IFNULL(r.`nome`, ''), ' ', r.`texto`) ORDER BY r.`codresposta` SEPARATOR ' | '), 1, 4000)
          FROM `doc_comentario_respostas` r WHERE r.`codcomentario` = c.`codcomentario`) AS `texto_respostas`
  FROM `doc_comentarios` c

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_leitura_pedir`

-- @@
-- Pede a leitura do arquivo a uma pessoa. Sem pedido: cria PENDENTE. Pedido cancelado: volta a PENDENTE (novo pedido).
-- Pendente: atualiza o prazo. Já lido: mantém a leitura (devolve a linha como está).
CREATE PROCEDURE `sp_doc_leitura_pedir`(IN p_tipo VARCHAR(40), IN p_valor BIGINT, IN p_arquivo VARCHAR(255), IN p_usuario BIGINT,
    IN p_prazo DATE, IN p_origem VARCHAR(20), IN p_por BIGINT, IN p_nome_por VARCHAR(150))
BEGIN
    DECLARE v_cod BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_sit VARCHAR(12) DEFAULT NULL;
    SET v_cod = (SELECT `codleitura` FROM `doc_leituras`
                  WHERE `tipo` = p_tipo COLLATE utf8mb4_unicode_ci AND `valor` = p_valor AND `arquivo` = p_arquivo COLLATE utf8mb4_unicode_ci AND `codusuario` = p_usuario LIMIT 1);
    SET v_sit = (SELECT `situacao` FROM `doc_leituras` WHERE `codleitura` = v_cod);
    IF v_cod IS NULL THEN
        INSERT INTO `doc_leituras` (`tipo`, `valor`, `arquivo`, `codusuario`, `situacao`, `prazo`, `origem`, `pedido_por`, `nome_pedido_por`)
        VALUES (p_tipo, p_valor, p_arquivo, p_usuario, 'PENDENTE', p_prazo, IFNULL(p_origem, 'MANUAL'), p_por, p_nome_por);
        SET v_cod = LAST_INSERT_ID();
    ELSEIF v_sit = 'CANCELADO' THEN
        UPDATE `doc_leituras`
           SET `situacao` = 'PENDENTE', `prazo` = p_prazo, `origem` = IFNULL(p_origem, 'MANUAL'), `pedido_por` = p_por, `nome_pedido_por` = p_nome_por,
               `pedido_em` = NOW(), `cancelado_por` = NULL, `cancelado_em` = NULL, `motivo` = NULL
         WHERE `codleitura` = v_cod;
    ELSEIF v_sit = 'PENDENTE' THEN
        UPDATE `doc_leituras` SET `prazo` = p_prazo WHERE `codleitura` = v_cod;
    END IF;
    SELECT * FROM `vw_doc_leituras` WHERE `codleitura` = v_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_leitura_confirmar`

-- @@
-- A própria pessoa confirma a leitura do arquivo (só um pedido PENDENTE dela). Guarda o SHA-1 do arquivo e as páginas percorridas.
CREATE PROCEDURE `sp_doc_leitura_confirmar`(IN p_tipo VARCHAR(40), IN p_valor BIGINT, IN p_arquivo VARCHAR(255), IN p_usuario BIGINT,
    IN p_hash VARCHAR(64), IN p_paginas INT, IN p_total INT)
BEGIN
    UPDATE `doc_leituras`
       SET `situacao` = 'LIDO', `lido_em` = NOW(), `hash_arquivo` = p_hash, `paginas_vistas` = p_paginas, `total_paginas` = p_total
     WHERE `tipo` = p_tipo COLLATE utf8mb4_unicode_ci AND `valor` = p_valor AND `arquivo` = p_arquivo COLLATE utf8mb4_unicode_ci AND `codusuario` = p_usuario AND `situacao` = 'PENDENTE';
    SELECT * FROM `vw_doc_leituras` WHERE `tipo` = p_tipo COLLATE utf8mb4_unicode_ci AND `valor` = p_valor AND `arquivo` = p_arquivo COLLATE utf8mb4_unicode_ci AND `codusuario` = p_usuario;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_leitura_cancelar`

-- @@
-- Cancela um pedido ainda pendente (com motivo). A leitura já confirmada não é cancelada.
CREATE PROCEDURE `sp_doc_leitura_cancelar`(IN p_cod BIGINT, IN p_por BIGINT, IN p_motivo VARCHAR(500))
BEGIN
    UPDATE `doc_leituras`
       SET `situacao` = 'CANCELADO', `cancelado_por` = p_por, `cancelado_em` = NOW(), `motivo` = p_motivo
     WHERE `codleitura` = p_cod AND `situacao` = 'PENDENTE';
    SELECT * FROM `vw_doc_leituras` WHERE `codleitura` = p_cod;
END
