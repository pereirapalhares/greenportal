-- Migração 438 — Visualizador único, entrega 1 (requisitos do visualizador v1.5, seção 12.1: documentos grandes).
-- Banco UNIVERSAL: fila de preparo de PDFs (estrutura, tamanho das páginas, miniaturas e índice de texto por página).
-- A tela/API só pede; o serviço scripts/visualizador-preparo-worker.php (orquestrador, trilha 2, Agendador do Windows) prepara
-- e grava o resultado no cache storage/runtime/visualizador/indice/<chave>/ (meta.json, texto.json, miniaturas).
-- chave = sha1 do PDF (caminho + data + tamanho + versão do preparo): arquivo alterado gera chave nova e novo preparo.
-- Executado por scripts/aplicar-migracao-438-visualizador-base.php (blocos separados por "-- @@").

-- @@
CREATE TABLE IF NOT EXISTS `visualizador_preparo` (
    `chave` CHAR(40) NOT NULL,
    `origem` VARCHAR(1000) NOT NULL,
    `status` VARCHAR(12) NOT NULL DEFAULT 'PENDENTE',
    `prioridade` TINYINT NOT NULL DEFAULT 5,
    `tentativas` INT NOT NULL DEFAULT 0,
    `erro` VARCHAR(1000) NULL,
    `banco` VARCHAR(64) NULL,
    `codusuario` INT NULL,
    `paginas` INT NULL,
    `paginas_sem_texto` INT NULL,
    `bytes` BIGINT NULL,
    `pedido_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `inicio_em` DATETIME NULL,
    `fim_em` DATETIME NULL,
    `segundos` DECIMAL(8,1) NULL,
    PRIMARY KEY (`chave`),
    KEY `ix_visualizador_preparo_status` (`status`, `prioridade`, `pedido_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4

-- @@
DROP PROCEDURE IF EXISTS `sp_visualizador_preparo_pedir`

-- @@
-- Pede o preparo. Novo entra na fila; concluído com o cache apagado ou com erro há mais de 10 minutos volta para a fila.
-- Prioridade 1 = alguém está com o documento aberto agora (passa à frente); 5 = preparo em segundo plano.
CREATE PROCEDURE `sp_visualizador_preparo_pedir`(IN p_chave CHAR(40), IN p_origem VARCHAR(1000), IN p_banco VARCHAR(64), IN p_usuario INT, IN p_prioridade TINYINT)
BEGIN
    DECLARE v_status VARCHAR(12) DEFAULT NULL;
    DECLARE v_fim DATETIME DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;
    SELECT `status`, `fim_em` INTO v_status, v_fim FROM `visualizador_preparo` WHERE `chave` = p_chave;
    IF v_status IS NULL THEN
        INSERT IGNORE INTO `visualizador_preparo` (`chave`, `origem`, `status`, `prioridade`, `banco`, `codusuario`)
        VALUES (p_chave, p_origem, 'PENDENTE', IFNULL(p_prioridade, 5), p_banco, p_usuario);
    ELSEIF v_status = 'CONCLUIDO' OR (v_status = 'ERRO' AND (v_fim IS NULL OR v_fim < DATE_SUB(NOW(), INTERVAL 10 MINUTE))) THEN
        UPDATE `visualizador_preparo`
           SET `status` = 'PENDENTE', `tentativas` = 0, `erro` = NULL, `pedido_em` = NOW(), `origem` = p_origem, `banco` = p_banco,
               `codusuario` = p_usuario, `prioridade` = IFNULL(p_prioridade, 5)
         WHERE `chave` = p_chave;
    ELSEIF v_status = 'PENDENTE' THEN
        UPDATE `visualizador_preparo` SET `prioridade` = LEAST(`prioridade`, IFNULL(p_prioridade, 5)) WHERE `chave` = p_chave;
    END IF;
    SELECT `status`, `erro`, `tentativas`, `paginas`, GREATEST(0, TIMESTAMPDIFF(SECOND, `pedido_em`, NOW())) AS `espera_segundos`,
           (SELECT COUNT(*) FROM `visualizador_preparo` f WHERE f.`status` = 'PENDENTE'
               AND (f.`prioridade` < c.`prioridade` OR (f.`prioridade` = c.`prioridade` AND f.`pedido_em` < c.`pedido_em`))) AS `na_frente`
      FROM `visualizador_preparo` c WHERE `chave` = p_chave;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_visualizador_preparo_proximo`

-- @@
-- Próximo pedido (maior prioridade, depois o mais antigo). Presos em PROCESSANDO há mais de 20 minutos (serviço interrompido)
-- voltam para a fila, ou viram ERRO depois da 3ª tentativa.
CREATE PROCEDURE `sp_visualizador_preparo_proximo`()
BEGIN
    DECLARE v_chave CHAR(40) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_chave = NULL;
    UPDATE `visualizador_preparo`
       SET `status` = IF(`tentativas` < 3, 'PENDENTE', 'ERRO'), `erro` = IF(`tentativas` < 3, `erro`, 'Preparo interrompido (tempo esgotado).'), `fim_em` = NOW()
     WHERE `status` = 'PROCESSANDO' AND `inicio_em` < DATE_SUB(NOW(), INTERVAL 20 MINUTE);
    START TRANSACTION;
    SELECT `chave` INTO v_chave FROM `visualizador_preparo`
     WHERE `status` = 'PENDENTE' AND `pedido_em` <= NOW() ORDER BY `prioridade`, `pedido_em` LIMIT 1 FOR UPDATE;
    IF v_chave IS NOT NULL THEN
        UPDATE `visualizador_preparo` SET `status` = 'PROCESSANDO', `inicio_em` = NOW(), `tentativas` = `tentativas` + 1 WHERE `chave` = v_chave;
    END IF;
    COMMIT;
    SELECT `chave`, `origem`, `tentativas`, `banco` FROM `visualizador_preparo` WHERE `chave` = v_chave;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_visualizador_preparo_concluir`

-- @@
-- Resultado do serviço: CONCLUIDO (com o número de páginas), ou ERRO (volta para a fila 1 minuto depois, até a 3ª tentativa).
CREATE PROCEDURE `sp_visualizador_preparo_concluir`(IN p_chave CHAR(40), IN p_status VARCHAR(12), IN p_erro VARCHAR(1000), IN p_paginas INT, IN p_sem_texto INT, IN p_bytes BIGINT)
BEGIN
    UPDATE `visualizador_preparo`
       SET `status` = IF(p_status = 'ERRO' AND `tentativas` < 3, 'PENDENTE', p_status),
           `erro` = LEFT(p_erro, 1000),
           `paginas` = p_paginas, `paginas_sem_texto` = p_sem_texto, `bytes` = p_bytes,
           `fim_em` = NOW(),
           `segundos` = LEAST(999999, TIMESTAMPDIFF(MICROSECOND, `inicio_em`, NOW()) / 1000000),
           `pedido_em` = IF(p_status = 'ERRO' AND `tentativas` < 3, DATE_ADD(NOW(), INTERVAL 1 MINUTE), `pedido_em`)
     WHERE `chave` = p_chave;
END

-- @@
CREATE OR REPLACE VIEW `vw_visualizador_preparo` AS
SELECT `chave`, `status`, `prioridade`, `tentativas`, `erro`, `banco`, `codusuario`, `paginas`, `paginas_sem_texto`, `bytes`,
       `pedido_em`, `inicio_em`, `fim_em`, `segundos`,
       SUBSTRING_INDEX(REPLACE(`origem`, '\\', '/'), '/', -1) AS `arquivo`
  FROM `visualizador_preparo`
