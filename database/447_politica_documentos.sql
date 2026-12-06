-- Migração 447 (06/12/2026) — Política de documentos: assinatura obrigatória e classificação (LGPD) por tipo de controle.
-- Cada empresa. Aplicada por scripts/aplicar-migracao-447-politica-documentos.php (blocos separados por "-- @@").
-- Antes destes blocos o script acrescenta, se faltarem, as colunas `origem` e `classificacao` em doc_assinatura_envelopes (444).
--
-- doc_politica: uma regra por tipo de controle (codtipocontrole = 0: padrão, vale para os tipos sem regra própria).
--   classificacao PUBLICA | INTERNA | CONFIDENCIAL | RESTRITA (LGPD: RESTRITA = contém dados pessoais ou sensíveis)
--   nova_versao = 1: arquivo enviado como NOVA VERSÃO no Controle só vira a versão vigente depois de assinado (gatilho 1)
--   revisao = 1: perto da Data de vencimento do documento, pede a assinatura de revisão do arquivo vigente (gatilho 2);
--                dias_antes (vazio = Dias de reação do documento); meses_validade: ao concluir, a nova Data de vencimento
--   signatarios: JSON [{"origem": QUEM_ENVIOU|EMITENTE|REVISOR|APROVADOR|RESPONSAVEIS|USUARIO, "codusuario": n, "papel": ELABOROU|REVISOU|APROVOU|CIENTE}]
--   gatilhos: JSON das etapas seguintes (licenças, treinamentos, NC) — reservado
-- doc_politica_aplicacao: o que a política já fez com cada envelope dela (ao concluir / recusar / cancelar), e as revisões pedidas.

CREATE TABLE IF NOT EXISTS `doc_politica` (
    `codpolitica` BIGINT NOT NULL AUTO_INCREMENT,
    `codtipocontrole` BIGINT NOT NULL DEFAULT 0,
    `ativo` TINYINT NOT NULL DEFAULT 1,
    `classificacao` VARCHAR(14) NOT NULL DEFAULT 'INTERNA',
    `nova_versao` TINYINT NOT NULL DEFAULT 0,
    `revisao` TINYINT NOT NULL DEFAULT 0,
    `dias_antes` INT NULL,
    `meses_validade` INT NULL,
    `signatarios` TEXT NULL,
    `modo` VARCHAR(10) NOT NULL DEFAULT 'SEQUENCIAL',
    `prazo_dias` INT NULL,
    `exige_leitura` TINYINT NOT NULL DEFAULT 1,
    `gatilhos` TEXT NULL,
    `atualizado_por` BIGINT NULL,
    `nome_atualizado_por` VARCHAR(150) NULL,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`codpolitica`),
    UNIQUE KEY `ux_doc_politica_tipo` (`codtipocontrole`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE TABLE IF NOT EXISTS `doc_politica_aplicacao` (
    `codaplicacao` BIGINT NOT NULL AUTO_INCREMENT,
    `chave` VARCHAR(120) NOT NULL COMMENT 'ENV:<codenvelope> ou REV:<coddocumento>:<data de vencimento>',
    `codenvelope` BIGINT NULL,
    `coddocumento` BIGINT NULL,
    `acao` VARCHAR(30) NOT NULL,
    `resultado` TEXT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`codaplicacao`),
    UNIQUE KEY `ux_doc_politica_aplic` (`chave`),
    KEY `ix_doc_politica_aplic_doc` (`coddocumento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci

-- @@
CREATE OR REPLACE VIEW `vw_doc_politica` AS
SELECT p.`codpolitica`, p.`codtipocontrole`, p.`ativo`, p.`classificacao`, p.`nova_versao`, p.`revisao`, p.`dias_antes`, p.`meses_validade`, p.`signatarios`,
       p.`modo`, p.`prazo_dias`, p.`exige_leitura`, p.`gatilhos`, p.`atualizado_por`, p.`nome_atualizado_por`, p.`atualizado_em`
  FROM `doc_politica` p

-- @@
CREATE OR REPLACE VIEW `vw_doc_politica_aplicacao` AS
SELECT a.`codaplicacao`, a.`chave`, a.`codenvelope`, a.`coddocumento`, a.`acao`, a.`resultado`, a.`criado_em` FROM `doc_politica_aplicacao` a

-- @@
CREATE OR REPLACE VIEW `vw_doc_assinatura_envelopes` AS
SELECT e.`codenvelope`, e.`codigo`, e.`tipo`, e.`valor`, e.`arquivo`, e.`titulo`, e.`mensagem`, e.`modo`, e.`exige_leitura`, e.`prazo`, e.`situacao`,
       e.`hash_origem`, e.`fila_id`, e.`emissao_arquivo`, e.`emissao_sha256`, e.`emissao_paginas`, e.`carimbos`, e.`final_arquivo`, e.`final_sha256`, e.`erro`, e.`base_url`,
       e.`criado_por`, e.`nome_criado_por`, e.`criado_em`, e.`concluido_em`, e.`cancelado_por`,
       (SELECT u.`nome` FROM `usuarios` u WHERE u.`codusuario` = e.`cancelado_por` LIMIT 1) AS `nome_cancelado_por`,
       e.`cancelado_em`, e.`motivo`, e.`atualizado_em`,
       (SELECT COUNT(*) FROM `doc_assinatura_signatarios` s WHERE s.`codenvelope` = e.`codenvelope`) AS `total_signatarios`,
       (SELECT COUNT(*) FROM `doc_assinatura_signatarios` s WHERE s.`codenvelope` = e.`codenvelope` AND s.`situacao` = 'ASSINADO') AS `assinados`,
       e.`origem`, e.`classificacao`
  FROM `doc_assinatura_envelopes` e

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_politica_salvar`

-- @@
CREATE PROCEDURE `sp_doc_politica_salvar`(IN p_tipo BIGINT, IN p_ativo TINYINT, IN p_classificacao VARCHAR(14), IN p_nova_versao TINYINT, IN p_revisao TINYINT,
    IN p_dias_antes INT, IN p_meses_validade INT, IN p_signatarios TEXT, IN p_modo VARCHAR(10), IN p_prazo_dias INT, IN p_exige_leitura TINYINT, IN p_gatilhos TEXT,
    IN p_usuario BIGINT, IN p_nome VARCHAR(150))
BEGIN
    INSERT INTO `doc_politica` (`codtipocontrole`, `ativo`, `classificacao`, `nova_versao`, `revisao`, `dias_antes`, `meses_validade`, `signatarios`, `modo`, `prazo_dias`,
                                `exige_leitura`, `gatilhos`, `atualizado_por`, `nome_atualizado_por`)
    VALUES (COALESCE(p_tipo, 0), COALESCE(p_ativo, 1), p_classificacao, COALESCE(p_nova_versao, 0), COALESCE(p_revisao, 0), p_dias_antes, p_meses_validade, p_signatarios,
            p_modo, p_prazo_dias, COALESCE(p_exige_leitura, 1), p_gatilhos, p_usuario, p_nome)
    ON DUPLICATE KEY UPDATE `ativo` = VALUES(`ativo`), `classificacao` = VALUES(`classificacao`), `nova_versao` = VALUES(`nova_versao`), `revisao` = VALUES(`revisao`),
        `dias_antes` = VALUES(`dias_antes`), `meses_validade` = VALUES(`meses_validade`), `signatarios` = VALUES(`signatarios`), `modo` = VALUES(`modo`),
        `prazo_dias` = VALUES(`prazo_dias`), `exige_leitura` = VALUES(`exige_leitura`), `gatilhos` = VALUES(`gatilhos`), `atualizado_por` = VALUES(`atualizado_por`),
        `nome_atualizado_por` = VALUES(`nome_atualizado_por`);
    SELECT * FROM `vw_doc_politica` WHERE `codtipocontrole` = COALESCE(p_tipo, 0);
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_politica_excluir`

-- @@
CREATE PROCEDURE `sp_doc_politica_excluir`(IN p_tipo BIGINT)
BEGIN
    DELETE FROM `doc_politica` WHERE `codtipocontrole` = p_tipo;
    SELECT ROW_COUNT() AS `excluidos`;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_politica_aplicar`

-- @@
-- Marca o que a política fez (chave única: chamar de novo não repete). Devolve inserido = 1 se é a primeira vez.
CREATE PROCEDURE `sp_doc_politica_aplicar`(IN p_chave VARCHAR(120), IN p_envelope BIGINT, IN p_documento BIGINT, IN p_acao VARCHAR(30), IN p_resultado TEXT)
BEGIN
    INSERT IGNORE INTO `doc_politica_aplicacao` (`chave`, `codenvelope`, `coddocumento`, `acao`, `resultado`) VALUES (p_chave, p_envelope, p_documento, p_acao, p_resultado);
    SELECT ROW_COUNT() AS `inserido`;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_politica_resultado`

-- @@
CREATE PROCEDURE `sp_doc_politica_resultado`(IN p_chave VARCHAR(120), IN p_envelope BIGINT, IN p_resultado TEXT)
BEGIN
    UPDATE `doc_politica_aplicacao` SET `resultado` = p_resultado, `codenvelope` = COALESCE(p_envelope, `codenvelope`) WHERE `chave` = p_chave COLLATE utf8mb4_unicode_ci;
    SELECT ROW_COUNT() AS `alterados`;
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_assinatura_origem`

-- @@
-- Envelope criado pela política: gatilho e dados para aplicar quando terminar; classificação do documento (o manifesto de um
-- documento RESTRITO sai sem o IP)
CREATE PROCEDURE `sp_doc_assinatura_origem`(IN p_cod BIGINT, IN p_origem TEXT, IN p_classificacao VARCHAR(14))
BEGIN
    UPDATE `doc_assinatura_envelopes` SET `origem` = p_origem, `classificacao` = p_classificacao WHERE `codenvelope` = p_cod;
    SELECT * FROM `vw_doc_assinatura_envelopes` WHERE `codenvelope` = p_cod;
END
