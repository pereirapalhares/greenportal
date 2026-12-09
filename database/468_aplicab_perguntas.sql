-- Migração 468 (09/12/2026) — Perguntas-chave de aplicabilidade das leis (reunião com o Ricardo, 07/12: "questionário gerando
-- o levantamento de leis"; decisões do usuário em 09/12: base = questionário 20 como está, uma pergunta-chave por lei, quem
-- aprova = os usuários com perfil ADMINISTRADOR).
-- Banco glegislacao_dbp (catálogo central, o mesmo para todas as empresas). Aplicada por
-- scripts/aplicar-migracao-468-perguntas-aplicabilidade.php, que também monta os grupos a partir do questionário 20.
-- Pode ser executada mais de uma vez. Nenhum dado existente muda.
--
-- Modelo:
--   * aplicab_pergunta: uma pergunta por grupo (a norma: "NR 12", "NR 13", "RDC 216/2004"...), em PT/EN/ES, com texto de
--     ajuda, situação SEM_TEXTO → RASCUNHO (IA ou digitada) → APROVADA / RECUSADA, quem alterou e quem aprovou;
--   * aplicab_pergunta_lei: as leis (variantes da norma) que um "Sim" sugere, com uma dica de quando escolher cada variante.
-- @@
CREATE TABLE IF NOT EXISTS `aplicab_pergunta` (
    `CODAPLICABPERGUNTA` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `GRUPO` VARCHAR(80) NOT NULL COMMENT 'Norma do grupo (NR 12, RDC 216/2004...)',
    `TEXTO_PT` TEXT NULL,
    `TEXTO_EN` TEXT NULL,
    `TEXTO_ES` TEXT NULL,
    `AJUDA_PT` TEXT NULL,
    `AJUDA_EN` TEXT NULL,
    `AJUDA_ES` TEXT NULL,
    `SITUACAO` VARCHAR(20) NOT NULL DEFAULT 'SEM_TEXTO' COMMENT 'SEM_TEXTO, RASCUNHO, APROVADA, RECUSADA',
    `ORIGEM` VARCHAR(20) NOT NULL DEFAULT 'Q20' COMMENT 'Q20 (montada do questionário 20) ou MANUAL',
    `TEXTO_ORIGEM` VARCHAR(20) NULL COMMENT 'IA ou USUARIO',
    `AMOSTRA_ITENS` MEDIUMTEXT NULL COMMENT 'JSON: amostra dos itens do questionário 20 das leis do grupo (entrada da IA)',
    `ORDEM` INT NOT NULL DEFAULT 0,
    `MOTIVO_RECUSA` VARCHAR(500) NULL,
    `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ALTERADO_EM` DATETIME NULL,
    `ALTERADO_POR` VARCHAR(150) NULL,
    `APROVADO_EM` DATETIME NULL,
    `APROVADO_POR` VARCHAR(150) NULL,
    PRIMARY KEY (`CODAPLICABPERGUNTA`),
    UNIQUE KEY `ux_aplicab_pergunta_grupo` (`GRUPO`),
    KEY `ix_aplicab_pergunta_situacao` (`SITUACAO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE TABLE IF NOT EXISTS `aplicab_pergunta_lei` (
    `CODAPLICABPERGUNTALEI` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `CODAPLICABPERGUNTA` BIGINT UNSIGNED NOT NULL,
    `CODLEGISLACAO` BIGINT NOT NULL,
    `DICA` VARCHAR(500) NULL COMMENT 'Quando escolher esta variante da norma',
    `ORIGEM` VARCHAR(20) NOT NULL DEFAULT 'Q20' COMMENT 'Q20 ou MANUAL',
    `ITENS_Q20` INT NOT NULL DEFAULT 0,
    `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`CODAPLICABPERGUNTALEI`),
    UNIQUE KEY `ux_aplicab_pergunta_lei` (`CODAPLICABPERGUNTA`, `CODLEGISLACAO`),
    KEY `ix_aplicab_pergunta_lei_lei` (`CODLEGISLACAO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE OR REPLACE VIEW `vw_aplicab_pergunta_lei` AS
SELECT pl.`CODAPLICABPERGUNTALEI`, pl.`CODAPLICABPERGUNTA`, pl.`CODLEGISLACAO`, pl.`DICA`, pl.`ORIGEM`, pl.`ITENS_Q20`,
       l.`CODIGO`, l.`NR`, l.`ANO`, l.`CODAMBITO`, CONVERT(t.`DSCTIPO` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `DSCTIPO`,
       CONVERT(COALESCE(l.`situacao_da_lei`, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `SITUACAO_LEI`,
       CONVERT(LEFT(l.`PADRAO`, 8000) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `PADRAO`,
       CONVERT(LEFT(COALESCE(l.`ARTIGOS`, ''), 1500) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `ARTIGOS`,
       CONVERT(LEFT(COALESCE(l.`devido_da_lei`, ''), 500) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `DEVIDO_DA_LEI`,
       CONVERT(LEFT(COALESCE(l.`razao_inclusao`, ''), 500) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `RAZAO_INCLUSAO`
  FROM `aplicab_pergunta_lei` pl
  LEFT JOIN `legislacao` l ON l.`CODLEGISLACAO` = pl.`CODLEGISLACAO`
  LEFT JOIN `tipos` t ON t.`CODTIPO` = l.`CODTIPO`
-- @@
CREATE OR REPLACE VIEW `vw_aplicab_pergunta_grid` AS
SELECT p.`CODAPLICABPERGUNTA`, p.`GRUPO`, p.`TEXTO_PT`, p.`TEXTO_EN`, p.`TEXTO_ES`, p.`AJUDA_PT`, p.`AJUDA_EN`, p.`AJUDA_ES`,
       p.`SITUACAO`, p.`ORIGEM`, p.`TEXTO_ORIGEM`, p.`ORDEM`, p.`MOTIVO_RECUSA`, p.`CRIADO_EM`, p.`ALTERADO_EM`, p.`ALTERADO_POR`,
       p.`APROVADO_EM`, p.`APROVADO_POR`,
       (SELECT COUNT(*) FROM `aplicab_pergunta_lei` x WHERE x.`CODAPLICABPERGUNTA` = p.`CODAPLICABPERGUNTA`) AS `QTD_LEIS`,
       (SELECT GROUP_CONCAT(l.`CODIGO` ORDER BY l.`CODIGO` SEPARATOR ', ') FROM `aplicab_pergunta_lei` x JOIN `legislacao` l ON l.`CODLEGISLACAO` = x.`CODLEGISLACAO`
         WHERE x.`CODAPLICABPERGUNTA` = p.`CODAPLICABPERGUNTA`) AS `LEIS`
  FROM `aplicab_pergunta` p
-- @@
-- Amostra dos itens (entrada da IA) fica fora da view da tela (pode ser grande)
CREATE OR REPLACE VIEW `vw_aplicab_pergunta_amostra` AS
SELECT `CODAPLICABPERGUNTA`, `GRUPO`, `AMOSTRA_ITENS` FROM `aplicab_pergunta`
