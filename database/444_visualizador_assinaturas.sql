-- Migração 444 — Visualizador único, entrega 8: assinatura eletrônica interna (requisitos do visualizador v1.5, 10.2: ASS nível 1).
-- Banco de CADA EMPRESA. Executado por scripts/aplicar-migracao-444-visualizador-assinaturas.php.
-- Um ENVELOPE é o pedido de assinatura de um arquivo do GED (o nome do arquivo identifica a revisão). Ao criar o envelope, o serviço
-- gera o PDF DE EMISSÃO (o arquivo com os carimbos aplicados, gravados de vez); é esse PDF, guardado fora do GED com o seu SHA-256,
-- que é assinado. Cada SIGNATÁRIO assina com a própria senha do portal; cada assinatura guarda data/hora, IP, navegador e um hash
-- encadeado (SHA-256 dos dados da assinatura + o hash da anterior). Com todas as assinaturas, o serviço gera o PDF ASSINADO: o de
-- emissão com o rodapé de verificação (código + QR) e o MANIFESTO de assinaturas no fim. Fluxo em sequência (um de cada vez, na
-- ordem) ou em paralelo (todos ao mesmo tempo). Recusar (com motivo) encerra o envelope. Nada é apagado.
-- Leitura pelas views; gravação pelas procedures. Comparações de texto com parâmetros usam COLLATE utf8mb4_unicode_ci (as tabelas
-- são unicode_ci e os parâmetros vêm com o padrão do banco, 0900_ai_ci: sem isso, erro 1267).

-- @@
CREATE TABLE IF NOT EXISTS `doc_assinatura_envelopes` (
    `codenvelope` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(9) NOT NULL,
    `tipo` VARCHAR(40) NOT NULL,
    `valor` BIGINT NOT NULL,
    `arquivo` VARCHAR(255) NOT NULL,
    `titulo` VARCHAR(255) NULL,
    `mensagem` TEXT NULL,
    `modo` VARCHAR(12) NOT NULL DEFAULT 'SEQUENCIAL',
    `exige_leitura` TINYINT NOT NULL DEFAULT 1,
    `prazo` DATE NULL,
    `situacao` VARCHAR(14) NOT NULL DEFAULT 'PREPARANDO',
    `hash_origem` VARCHAR(64) NULL,
    `fila_id` VARCHAR(32) NULL,
    `emissao_arquivo` VARCHAR(255) NULL,
    `emissao_sha256` VARCHAR(64) NULL,
    `emissao_paginas` INT NULL,
    `carimbos` INT NULL,
    `final_arquivo` VARCHAR(255) NULL,
    `final_sha256` VARCHAR(64) NULL,
    `erro` VARCHAR(1000) NULL,
    `base_url` VARCHAR(255) NULL,
    `criado_por` BIGINT NOT NULL,
    `nome_criado_por` VARCHAR(150) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `concluido_em` DATETIME NULL,
    `cancelado_por` BIGINT NULL,
    `cancelado_em` DATETIME NULL,
    `motivo` VARCHAR(500) NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`codenvelope`),
    UNIQUE KEY `ux_doc_assin_codigo` (`codigo`),
    KEY `ix_doc_assin_arquivo` (`tipo`, `valor`, `arquivo`(150)),
    KEY `ix_doc_assin_criador` (`criado_por`, `situacao`),
    KEY `ix_doc_assin_final` (`final_sha256`),
    KEY `ix_doc_assin_emissao` (`emissao_sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_assinatura_signatarios` (
    `codsignatario` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codenvelope` BIGINT UNSIGNED NOT NULL,
    `ordem` INT NOT NULL DEFAULT 1,
    `codusuario` BIGINT NOT NULL,
    `nome` VARCHAR(150) NULL,
    `papel` VARCHAR(12) NOT NULL DEFAULT 'APROVOU',
    `situacao` VARCHAR(12) NOT NULL DEFAULT 'AGUARDANDO',
    `liberado_em` DATETIME NULL,
    `assinado_em` DATETIME NULL,
    `ip` VARCHAR(45) NULL,
    `navegador` VARCHAR(255) NULL,
    `dados` TEXT NULL,
    `hash_assinatura` VARCHAR(64) NULL,
    `paginas_vistas` INT NULL,
    `motivo` VARCHAR(500) NULL,
    PRIMARY KEY (`codsignatario`),
    KEY `ix_doc_assin_sig_env` (`codenvelope`, `ordem`),
    KEY `ix_doc_assin_sig_usu` (`codusuario`, `situacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_assinatura_eventos` (
    `codevento` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `codenvelope` BIGINT UNSIGNED NOT NULL,
    `acao` VARCHAR(20) NOT NULL,
    `detalhe` TEXT NULL,
    `codusuario` BIGINT NULL,
    `nome` VARCHAR(150) NULL,
    `ip` VARCHAR(45) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codevento`),
    KEY `ix_doc_assin_evt_env` (`codenvelope`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_doc_assinatura_envelopes` AS
SELECT e.`codenvelope`, e.`codigo`, e.`tipo`, e.`valor`, e.`arquivo`, e.`titulo`, e.`mensagem`, e.`modo`, e.`exige_leitura`, e.`prazo`, e.`situacao`,
       e.`hash_origem`, e.`fila_id`, e.`emissao_arquivo`, e.`emissao_sha256`, e.`emissao_paginas`, e.`carimbos`, e.`final_arquivo`, e.`final_sha256`, e.`erro`, e.`base_url`,
       e.`criado_por`, e.`nome_criado_por`, e.`criado_em`, e.`concluido_em`, e.`cancelado_por`,
       (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = e.`cancelado_por` LIMIT 1) AS `nome_cancelado_por`,
       e.`cancelado_em`, e.`motivo`, e.`atualizado_em`,
       (SELECT COUNT(*) FROM `doc_assinatura_signatarios` s WHERE s.`codenvelope` = e.`codenvelope`) AS `total_signatarios`,
       (SELECT COUNT(*) FROM `doc_assinatura_signatarios` s WHERE s.`codenvelope` = e.`codenvelope` AND s.`situacao` = 'ASSINADO') AS `assinados`
  FROM `doc_assinatura_envelopes` e

-- @@
CREATE OR REPLACE VIEW `vw_doc_assinatura_signatarios` AS
SELECT s.`codsignatario`, s.`codenvelope`, s.`ordem`, s.`codusuario`, s.`nome`, s.`papel`, s.`situacao`, s.`liberado_em`, s.`assinado_em`, s.`ip`, s.`navegador`,
       s.`dados`, s.`hash_assinatura`, s.`paginas_vistas`, s.`motivo`,
       e.`codigo`, e.`tipo`, e.`valor`, e.`arquivo`, e.`titulo`, e.`situacao` AS `situacao_envelope`, e.`prazo`, e.`modo`, e.`criado_por`, e.`nome_criado_por`, e.`criado_em`
  FROM `doc_assinatura_signatarios` s
  JOIN `doc_assinatura_envelopes` e ON e.`codenvelope` = s.`codenvelope`

-- @@
CREATE OR REPLACE VIEW `vw_doc_assinatura_eventos` AS
SELECT `codevento`, `codenvelope`, `acao`, `detalhe`, `codusuario`, `nome`, `ip`, `criado_em` FROM `doc_assinatura_eventos`

-- @@
-- Minhas pendências: assinatura liberada para a pessoa (a vez dela, no sequencial; todos, no paralelo) num envelope em andamento.
CREATE OR REPLACE VIEW `vw_doc_assinaturas_pendentes` AS
SELECT s.`codusuario` AS `CODUSUARIO`, s.`codsignatario` AS `CODSIGNATARIO`, e.`codenvelope` AS `CODENVELOPE`, e.`codigo` AS `CODIGO`,
       e.`tipo` AS `TIPO`, e.`valor` AS `VALOR`, e.`arquivo` AS `ARQUIVO`, e.`titulo` AS `TITULO`, s.`papel` AS `PAPEL`, e.`prazo` AS `PRAZO`,
       e.`nome_criado_por` AS `NOME_CRIADO_POR`, s.`liberado_em` AS `LIBERADO_EM`
  FROM `doc_assinatura_signatarios` s
  JOIN `doc_assinatura_envelopes` e ON e.`codenvelope` = s.`codenvelope`
 WHERE s.`situacao` = 'PENDENTE' AND e.`situacao` = 'EM_ANDAMENTO'

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_criar`

-- @@
-- Cria o envelope (PREPARANDO) e os signatários (AGUARDANDO). p_signatarios: JSON [{"codusuario":1,"nome":"...","papel":"APROVOU"}, ...]
-- na ordem. A liberação acontece quando o PDF de emissão fica pronto (sp_doc_assinatura_emissao).
CREATE PROCEDURE `sp_doc_assinatura_criar`(IN p_codigo VARCHAR(9), IN p_tipo VARCHAR(40), IN p_valor BIGINT, IN p_arquivo VARCHAR(255), IN p_titulo VARCHAR(255),
    IN p_mensagem TEXT, IN p_modo VARCHAR(12), IN p_exige_leitura TINYINT, IN p_prazo DATE, IN p_hash_origem VARCHAR(64), IN p_carimbos INT,
    IN p_signatarios TEXT, IN p_usuario BIGINT, IN p_nome VARCHAR(150), IN p_ip VARCHAR(45), IN p_base_url VARCHAR(255))
BEGIN
    DECLARE v_cod BIGINT UNSIGNED;
    DECLARE v_i INT DEFAULT 0;
    DECLARE v_n INT DEFAULT 0;
    INSERT INTO `doc_assinatura_envelopes` (`codigo`, `tipo`, `valor`, `arquivo`, `titulo`, `mensagem`, `modo`, `exige_leitura`, `prazo`, `hash_origem`, `carimbos`,
           `base_url`, `criado_por`, `nome_criado_por`)
    VALUES (p_codigo, p_tipo, p_valor, p_arquivo, p_titulo, p_mensagem, IF(p_modo = 'PARALELO', 'PARALELO', 'SEQUENCIAL'), IFNULL(p_exige_leitura, 1), p_prazo,
           p_hash_origem, p_carimbos, p_base_url, p_usuario, p_nome);
    SET v_cod = LAST_INSERT_ID();
    SET v_n = JSON_LENGTH(p_signatarios);
    WHILE v_i < v_n DO
        INSERT INTO `doc_assinatura_signatarios` (`codenvelope`, `ordem`, `codusuario`, `nome`, `papel`)
        VALUES (v_cod, v_i + 1,
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p_signatarios, CONCAT('$[', v_i, '].codusuario'))) AS UNSIGNED),
                JSON_UNQUOTE(JSON_EXTRACT(p_signatarios, CONCAT('$[', v_i, '].nome'))),
                IFNULL(JSON_UNQUOTE(JSON_EXTRACT(p_signatarios, CONCAT('$[', v_i, '].papel'))), 'APROVOU'));
        SET v_i = v_i + 1;
    END WHILE;
    INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`, `codusuario`, `nome`, `ip`)
    VALUES (v_cod, 'CRIADO', CONCAT('{"signatarios":', v_n, ',"modo":"', IF(p_modo = 'PARALELO', 'PARALELO', 'SEQUENCIAL'), '"}'), p_usuario, p_nome, p_ip);
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = v_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_fila`

-- @@
-- Guarda o pedido feito ao serviço (PDF de emissão ou PDF assinado).
CREATE PROCEDURE `sp_doc_assinatura_fila`(IN p_cod BIGINT, IN p_fila VARCHAR(32), IN p_situacao VARCHAR(14))
BEGIN
    UPDATE `doc_assinatura_envelopes` SET `fila_id` = p_fila, `situacao` = IFNULL(p_situacao, `situacao`) WHERE `codenvelope` = p_cod;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = p_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_emissao`

-- @@
-- PDF de emissão pronto: grava o arquivo e o SHA-256, coloca o envelope EM_ANDAMENTO e libera o 1º signatário (sequencial) ou todos
-- (paralelo). Só age em envelope PREPARANDO (o serviço e a tela podem chamar ao mesmo tempo).
CREATE PROCEDURE `sp_doc_assinatura_emissao`(IN p_cod BIGINT, IN p_arquivo VARCHAR(255), IN p_sha256 VARCHAR(64), IN p_paginas INT)
BEGIN
    DECLARE v_modo VARCHAR(12);
    DECLARE v_sit VARCHAR(14);
    SET v_sit = (SELECT `situacao` FROM `doc_assinatura_envelopes` WHERE `codenvelope` = p_cod);
    SET v_modo = (SELECT `modo` FROM `doc_assinatura_envelopes` WHERE `codenvelope` = p_cod);
    IF v_sit = 'PREPARANDO' THEN
        UPDATE `doc_assinatura_envelopes`
           SET `situacao` = 'EM_ANDAMENTO', `emissao_arquivo` = p_arquivo, `emissao_sha256` = p_sha256, `emissao_paginas` = p_paginas, `fila_id` = NULL, `erro` = NULL
         WHERE `codenvelope` = p_cod;
        IF v_modo = 'PARALELO' THEN
            UPDATE `doc_assinatura_signatarios` SET `situacao` = 'PENDENTE', `liberado_em` = NOW() WHERE `codenvelope` = p_cod AND `situacao` = 'AGUARDANDO';
        ELSE
            UPDATE `doc_assinatura_signatarios` SET `situacao` = 'PENDENTE', `liberado_em` = NOW()
             WHERE `codenvelope` = p_cod AND `situacao` = 'AGUARDANDO'
             ORDER BY `ordem` LIMIT 1;
        END IF;
        INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`) VALUES (p_cod, 'EMISSAO', CONCAT('{"sha256":"', p_sha256, '","paginas":', IFNULL(p_paginas, 0), '}'));
    END IF;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = p_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_assinar`

-- @@
-- Registra a assinatura do signatário (só PENDENTE, com o envelope EM_ANDAMENTO). No sequencial libera o próximo; quando todos
-- assinaram, o envelope passa a FINALIZANDO (o serviço gera o PDF assinado). Devolve o envelope.
CREATE PROCEDURE `sp_doc_assinatura_assinar`(IN p_sig BIGINT, IN p_ip VARCHAR(45), IN p_navegador VARCHAR(255), IN p_dados TEXT, IN p_hash VARCHAR(64),
    IN p_paginas INT, IN p_quando DATETIME)
BEGIN
    DECLARE v_env BIGINT UNSIGNED;
    DECLARE v_faltam INT DEFAULT 0;
    SET v_env = (SELECT s.`codenvelope` FROM `doc_assinatura_signatarios` s JOIN `doc_assinatura_envelopes` e ON e.`codenvelope` = s.`codenvelope`
                  WHERE s.`codsignatario` = p_sig AND s.`situacao` = 'PENDENTE' AND e.`situacao` = 'EM_ANDAMENTO');
    IF v_env IS NOT NULL THEN
        UPDATE `doc_assinatura_signatarios`
           SET `situacao` = 'ASSINADO', `assinado_em` = p_quando, `ip` = p_ip, `navegador` = p_navegador, `dados` = p_dados, `hash_assinatura` = p_hash, `paginas_vistas` = p_paginas
         WHERE `codsignatario` = p_sig;
        INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`, `codusuario`, `nome`, `ip`)
        SELECT v_env, 'ASSINADO', CONCAT('{"signatario":', p_sig, ',"hash":"', p_hash, '"}'), `codusuario`, `nome`, p_ip FROM `doc_assinatura_signatarios` WHERE `codsignatario` = p_sig;
        SET v_faltam = (SELECT COUNT(*) FROM `doc_assinatura_signatarios` WHERE `codenvelope` = v_env AND `situacao` <> 'ASSINADO');
        IF v_faltam = 0 THEN
            UPDATE `doc_assinatura_envelopes` SET `situacao` = 'FINALIZANDO' WHERE `codenvelope` = v_env;
        ELSE
            -- sequencial: libera o próximo na ordem (no paralelo todos já estão liberados e não há AGUARDANDO)
            UPDATE `doc_assinatura_signatarios` SET `situacao` = 'PENDENTE', `liberado_em` = NOW()
             WHERE `codenvelope` = v_env AND `situacao` = 'AGUARDANDO'
             ORDER BY `ordem` LIMIT 1;
        END IF;
    END IF;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = (SELECT `codenvelope` FROM `doc_assinatura_signatarios` WHERE `codsignatario` = p_sig);
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_recusar`

-- @@
-- O signatário recusa (com motivo): o envelope fica RECUSADO e os demais pedidos ainda abertos, CANCELADOS.
CREATE PROCEDURE `sp_doc_assinatura_recusar`(IN p_sig BIGINT, IN p_motivo VARCHAR(500), IN p_ip VARCHAR(45))
BEGIN
    DECLARE v_env BIGINT UNSIGNED;
    SET v_env = (SELECT s.`codenvelope` FROM `doc_assinatura_signatarios` s JOIN `doc_assinatura_envelopes` e ON e.`codenvelope` = s.`codenvelope`
                  WHERE s.`codsignatario` = p_sig AND s.`situacao` = 'PENDENTE' AND e.`situacao` = 'EM_ANDAMENTO');
    IF v_env IS NOT NULL THEN
        UPDATE `doc_assinatura_signatarios` SET `situacao` = 'RECUSADO', `motivo` = p_motivo, `assinado_em` = NOW(), `ip` = p_ip WHERE `codsignatario` = p_sig;
        UPDATE `doc_assinatura_signatarios` SET `situacao` = 'CANCELADO' WHERE `codenvelope` = v_env AND `situacao` IN ('AGUARDANDO', 'PENDENTE');
        UPDATE `doc_assinatura_envelopes` SET `situacao` = 'RECUSADO', `motivo` = p_motivo, `concluido_em` = NOW() WHERE `codenvelope` = v_env;
        INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`, `codusuario`, `nome`, `ip`)
        SELECT v_env, 'RECUSADO', p_motivo, `codusuario`, `nome`, p_ip FROM `doc_assinatura_signatarios` WHERE `codsignatario` = p_sig;
    END IF;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = (SELECT `codenvelope` FROM `doc_assinatura_signatarios` WHERE `codsignatario` = p_sig);
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_cancelar`

-- @@
-- Cancela um envelope ainda não concluído (com motivo). Assinaturas já feitas ficam registradas, mas o documento não é emitido.
CREATE PROCEDURE `sp_doc_assinatura_cancelar`(IN p_cod BIGINT, IN p_usuario BIGINT, IN p_nome VARCHAR(150), IN p_motivo VARCHAR(500), IN p_ip VARCHAR(45))
BEGIN
    UPDATE `doc_assinatura_envelopes`
       SET `situacao` = 'CANCELADO', `cancelado_por` = p_usuario, `cancelado_em` = NOW(), `motivo` = p_motivo
     WHERE `codenvelope` = p_cod AND `situacao` IN ('PREPARANDO', 'EM_ANDAMENTO', 'ERRO');
    IF ROW_COUNT() > 0 THEN
        UPDATE `doc_assinatura_signatarios` SET `situacao` = 'CANCELADO' WHERE `codenvelope` = p_cod AND `situacao` IN ('AGUARDANDO', 'PENDENTE');
        INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`, `codusuario`, `nome`, `ip`) VALUES (p_cod, 'CANCELADO', p_motivo, p_usuario, p_nome, p_ip);
    END IF;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = p_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_final`

-- @@
-- PDF assinado pronto (só em FINALIZANDO): grava o arquivo e o SHA-256 e conclui o envelope.
CREATE PROCEDURE `sp_doc_assinatura_final`(IN p_cod BIGINT, IN p_arquivo VARCHAR(255), IN p_sha256 VARCHAR(64))
BEGIN
    UPDATE `doc_assinatura_envelopes`
       SET `situacao` = 'CONCLUIDO', `final_arquivo` = p_arquivo, `final_sha256` = p_sha256, `concluido_em` = NOW(), `fila_id` = NULL, `erro` = NULL
     WHERE `codenvelope` = p_cod AND `situacao` = 'FINALIZANDO';
    IF ROW_COUNT() > 0 THEN
        INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`) VALUES (p_cod, 'CONCLUIDO', CONCAT('{"sha256":"', p_sha256, '"}'));
    END IF;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = p_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_erro`

-- @@
-- O serviço não conseguiu gerar o PDF (de emissão ou assinado): guarda o erro. Na emissão o envelope fica ERRO (quem criou pode
-- cancelar e pedir de novo); no PDF assinado continua FINALIZANDO (o serviço tenta de novo na próxima vez).
CREATE PROCEDURE `sp_doc_assinatura_erro`(IN p_cod BIGINT, IN p_erro VARCHAR(1000))
BEGIN
    UPDATE `doc_assinatura_envelopes`
       SET `erro` = p_erro, `fila_id` = NULL, `situacao` = IF(`situacao` = 'PREPARANDO', 'ERRO', `situacao`)
     WHERE `codenvelope` = p_cod;
    INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`) VALUES (p_cod, 'ERRO_SERVICO', p_erro);
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = p_cod;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_evento`

-- @@
-- Evento avulso (ex.: PDF assinado baixado, verificação feita).
CREATE PROCEDURE `sp_doc_assinatura_evento`(IN p_cod BIGINT, IN p_acao VARCHAR(20), IN p_detalhe TEXT, IN p_usuario BIGINT, IN p_nome VARCHAR(150), IN p_ip VARCHAR(45))
BEGIN
    INSERT INTO `doc_assinatura_eventos` (`codenvelope`, `acao`, `detalhe`, `codusuario`, `nome`, `ip`) VALUES (p_cod, p_acao, p_detalhe, p_usuario, p_nome, p_ip);
    SELECT LAST_INSERT_ID() AS `codevento`;
END
