-- Migração 441 — Visualizador único, entrega 4: cópias controladas (baixar e imprimir) com marca d'água, carimbos,
-- marcações (se o usuário pedir), rodapé de controle e QR de verificação (requisitos do visualizador v1.5: MAG-06, MAG-09,
-- CAR-09 a 11, COP-01 a 08). Banco de CADA EMPRESA. Cada cópia gerada fica registrada com um código curto (impresso no
-- rodapé e no QR); a tela "Verificar cópia" mostra quem emitiu, quando e se o arquivo de origem ainda é o mesmo.
-- Leitura pela view; gravação pela procedure. Executado por scripts/aplicar-migracao-441-visualizador-copias.php.

-- @@
CREATE TABLE IF NOT EXISTS `doc_copias` (
    `codcopia` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(12) NOT NULL,
    `tipo` VARCHAR(40) NOT NULL,
    `valor` BIGINT NOT NULL,
    `arquivo` VARCHAR(255) NOT NULL,
    `hash_origem` CHAR(40) NOT NULL,
    `paginas` INT NOT NULL DEFAULT 0,
    `acao` VARCHAR(10) NOT NULL DEFAULT 'BAIXAR',
    `com_marcacoes` TINYINT NOT NULL DEFAULT 0,
    `marcas` INT NOT NULL DEFAULT 0,
    `carimbos` INT NOT NULL DEFAULT 0,
    `comentarios` INT NOT NULL DEFAULT 0,
    `detalhes` TEXT NULL,
    `codusuario` BIGINT NOT NULL,
    `usuario_nome` VARCHAR(150) NULL,
    `ip` VARCHAR(45) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codcopia`),
    UNIQUE KEY `ux_doc_copias_codigo` (`codigo`),
    KEY `ix_doc_copias_doc` (`tipo`, `valor`, `arquivo`(100)),
    KEY `ix_doc_copias_usuario` (`codusuario`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_doc_copias` AS
SELECT `codcopia`, `codigo`, `tipo`, `valor`, `arquivo`, `hash_origem`, `paginas`, `acao`, `com_marcacoes`, `marcas`, `carimbos`,
       `comentarios`, `detalhes`, `codusuario`, `usuario_nome`, `ip`, `criado_em`
FROM `doc_copias`

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_copia_registrar`

-- @@
-- p_dados: JSON com codigo, tipo, valor, arquivo, hash_origem, paginas, acao, com_marcacoes, marcas, carimbos, comentarios,
-- detalhes, usuario_nome, ip. Devolve a linha gravada.
CREATE PROCEDURE `sp_doc_copia_registrar`(IN p_dados LONGTEXT, IN p_usuario BIGINT)
BEGIN
    INSERT INTO `doc_copias` (`codigo`, `tipo`, `valor`, `arquivo`, `hash_origem`, `paginas`, `acao`, `com_marcacoes`, `marcas`,
        `carimbos`, `comentarios`, `detalhes`, `codusuario`, `usuario_nome`, `ip`)
    VALUES (JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.codigo')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.tipo')),
        CAST(JSON_EXTRACT(p_dados, '$.valor') AS SIGNED), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.arquivo')),
        JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.hash_origem')), COALESCE(CAST(JSON_EXTRACT(p_dados, '$.paginas') AS SIGNED), 0),
        JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.acao')), COALESCE(CAST(JSON_EXTRACT(p_dados, '$.com_marcacoes') AS SIGNED), 0),
        COALESCE(CAST(JSON_EXTRACT(p_dados, '$.marcas') AS SIGNED), 0), COALESCE(CAST(JSON_EXTRACT(p_dados, '$.carimbos') AS SIGNED), 0),
        COALESCE(CAST(JSON_EXTRACT(p_dados, '$.comentarios') AS SIGNED), 0), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.detalhes')),
        p_usuario, JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.usuario_nome')), JSON_UNQUOTE(JSON_EXTRACT(p_dados, '$.ip')));
    SELECT * FROM `vw_doc_copias` WHERE `codcopia` = LAST_INSERT_ID();
END
