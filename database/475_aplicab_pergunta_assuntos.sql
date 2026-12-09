-- Migração 475 (09/12/2026) — glegislacao_dbp: assuntos das leis de cada pergunta-chave (coluna Assunto de
-- Manutenção Legal › Perguntas de aplicabilidade). Só uma view nova; nenhuma tabela muda.
-- Assuntos = união dos assuntos (legislacaoxassunto → assuntos) de todas as leis ligadas à pergunta (aplicab_pergunta_lei).
-- @@
CREATE OR REPLACE VIEW `vw_aplicab_pergunta_assuntos` AS
SELECT pl.`CODAPLICABPERGUNTA`,
       COUNT(DISTINCT la.`CODASSUNTO`) AS `QTD_ASSUNTOS`,
       CONVERT(GROUP_CONCAT(DISTINCT a.`DSCASSUNTO` ORDER BY a.`DSCASSUNTO` SEPARATOR '; ') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `ASSUNTOS`
  FROM `aplicab_pergunta_lei` pl
  JOIN `legislacaoxassunto` la ON la.`CODLEGISLACAO` = pl.`CODLEGISLACAO`
  JOIN `assuntos` a ON a.`CODASSUNTO` = la.`CODASSUNTO`
 GROUP BY pl.`CODAPLICABPERGUNTA`
