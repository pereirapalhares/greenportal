-- =====================================================================================================================
-- Tuning do MySQL do GreenPortal — 30/11/2026
-- Base: relatórios tuning_20261130_1553.txt e tuning2_20261130_1606.txt (33 dias de uso desde o último início do MySQL).
-- Rodar como root, de preferência fora do horário de uso (cada ALTER reconstrói o índice da tabela; são tabelas pequenas,
-- leva segundos). Pode ser rodado no HeidiSQL/Workbench ou:
--   E:\wamp\bin\mysql\mysql8.4.7\bin\mysql.exe -u root -p --default-character-set=utf8mb4 < tuning_mysql_20261130.sql
-- Se uma tabela não existir em algum banco, o MySQL mostra o erro dessa linha; as outras continuam (use --force no mysql.exe).
-- =====================================================================================================================

-- ---------------------------------------------------------------------------------------------------------------------
-- 1) Índices duplicados (sys.schema_redundant_indexes): cada um já é coberto por outro índice da mesma tabela.
--    Menos trabalho em cada gravação e menos espaço; nenhuma consulta perde índice.
-- ---------------------------------------------------------------------------------------------------------------------
ALTER TABLE gatlas_dbp.chatscript DROP INDEX `id`;
ALTER TABLE gatlas_dbp.fo_tipofornecedoresxcriteriofornecedores       DROP INDEX `codchave`, DROP INDEX `ifo_tipofornecedoresxcriteriofornecedores`;
ALTER TABLE gcrown_dbp.fo_tipofornecedoresxcriteriofornecedores       DROP INDEX `codchave`, DROP INDEX `ifo_tipofornecedoresxcriteriofornecedores`;
ALTER TABLE gganchieta_dbp.fo_tipofornecedoresxcriteriofornecedores   DROP INDEX `codchave`, DROP INDEX `ifo_tipofornecedoresxcriteriofornecedores`;
ALTER TABLE ggdamericana_dbp.fo_tipofornecedoresxcriteriofornecedores DROP INDEX `codchave`, DROP INDEX `ifo_tipofornecedoresxcriteriofornecedores`;
ALTER TABLE gmodelo_dbp.fo_tipofornecedoresxcriteriofornecedores      DROP INDEX `codchave`, DROP INDEX `ifo_tipofornecedoresxcriteriofornecedores`;
ALTER TABLE gmodelo2_dbp.fo_tipofornecedoresxcriteriofornecedores     DROP INDEX `codchave`, DROP INDEX `ifo_tipofornecedoresxcriteriofornecedores`;
ALTER TABLE gluxottica_dbp.fo_tipofornecedoresxcriteriofornecedores   DROP INDEX `codchave`;
ALTER TABLE glegislacao_dbp.legislacao DROP INDEX `i_legislacao_1`;

-- ---------------------------------------------------------------------------------------------------------------------
-- 2) Fila de tarefas (green_tasks): a consulta dos serviços
--      WHERE status = ? AND tipo = ? AND disponivel_em <= NOW() ... ORDER BY prioridade DESC, criado_em, codtarefa
--      LIMIT ? FOR UPDATE SKIP LOCKED
--    roda ~14 mil vezes por banco e em 58% a 75% das vezes lia a tabela inteira (o índice de fila não tem a coluna tipo).
--    Além da leitura, a leitura inteira com FOR UPDATE prende mais linhas que o necessário.
-- ---------------------------------------------------------------------------------------------------------------------
ALTER TABLE gatlas_dbp.green_tasks       ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);
ALTER TABLE gcrown_dbp.green_tasks       ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);
ALTER TABLE gganchieta_dbp.green_tasks   ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);
ALTER TABLE ggdamericana_dbp.green_tasks ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);
ALTER TABLE gluxottica_dbp.green_tasks   ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);
ALTER TABLE gmodelo_dbp.green_tasks      ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);
ALTER TABLE gmodelo2_dbp.green_tasks     ADD INDEX ix_green_tasks_fila_tipo (status, tipo, disponivel_em);

-- ---------------------------------------------------------------------------------------------------------------------
-- 3) Estatísticas dos índices atualizadas nas tabelas mais lidas (o otimizador escolhe melhor o índice).
--    ANALYZE só lê amostras; não bloqueia gravações.
-- ---------------------------------------------------------------------------------------------------------------------
ANALYZE TABLE gcrown_dbp.li_licencas, gcrown_dbp.nc_planodeacao, gcrown_dbp.nc_indicacao_ocorrencia, gcrown_dbp.agenda_eventos,
              gcrown_dbp.busca_indice, gcrown_dbp.fo_fornecedorxcriterios_historico, gcrown_dbp.responsabilidade_atribuicoes,
              gcrown_dbp.green_tasks, gcrown_dbp.legislacaoxsituacao;
ANALYZE TABLE gatlas_dbp.li_licencas, gatlas_dbp.agenda_eventos, gatlas_dbp.busca_indice, gatlas_dbp.green_tasks;
ANALYZE TABLE ggdamericana_dbp.li_licencas, ggdamericana_dbp.agenda_eventos, ggdamericana_dbp.green_tasks;
ANALYZE TABLE gluxottica_dbp.li_licencas, gluxottica_dbp.busca_indice, gluxottica_dbp.green_tasks, gluxottica_dbp.agenda_eventos;
ANALYZE TABLE gmodelo_dbp.responsabilidade_atribuicoes, gmodelo_dbp.li_licencas, gmodelo_dbp.busca_indice;
ANALYZE TABLE glegislacao_dbp.legislacao, glegislacao_dbp.legislacaoxalteracao;

-- ---------------------------------------------------------------------------------------------------------------------
-- 4) Espaço livre da única tabela fragmentada (gcrown nc_planodeacao: 19 MB usados, 11 MB livres).
--    Reconstrói a tabela (online no InnoDB, alguns segundos).
-- ---------------------------------------------------------------------------------------------------------------------
OPTIMIZE TABLE gcrown_dbp.nc_planodeacao;

-- ---------------------------------------------------------------------------------------------------------------------
-- Conferência
-- ---------------------------------------------------------------------------------------------------------------------
SELECT TABLE_SCHEMA banco, INDEX_NAME indice, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) colunas
  FROM information_schema.STATISTICS
 WHERE TABLE_NAME = 'green_tasks' AND INDEX_NAME = 'ix_green_tasks_fila_tipo'
 GROUP BY 1, 2 ORDER BY 1;
