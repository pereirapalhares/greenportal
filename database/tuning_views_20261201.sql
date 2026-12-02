-- =====================================================================================================================
-- Tuning das views — 01/12/2026
-- Base: E:\backup\analise_views_20261201_1408 (EXPLAIN de 1.492 views em 5 bancos, tempo de COUNT(*) de 1.086 views
-- em 4 bancos e as consultas desde o último início do MySQL).
--
-- O que faz: cria índices que faltam nas colunas usadas pelas subconsultas das views (cada linha da view lia a tabela
-- inteira). Para cada banco de empresa e cada (tabela, coluna) abaixo, o índice só é criado se:
--   - o banco e a tabela existem e a coluna existe;
--   - a coluna não é texto longo (TEXT/BLOB/JSON);
--   - ainda não existe nenhum índice que comece por essa coluna.
-- Pode ser rodado mais de uma vez (o que já existe é pulado). No fim mostra o que foi feito em cada banco.
-- Não altera nenhuma view nem dado. Cada ALTER leva segundos (tabelas de até ~16 mil linhas).
--
-- Rodar: E:\wamp\bin\mysql\mysql8.4.7\bin\mysql.exe -u root -p --default-character-set=utf8mb4 < tuning_views_20261201.sql
-- =====================================================================================================================

USE guniversal_dbp;

DROP TEMPORARY TABLE IF EXISTS tmp_gp434_alvos;
CREATE TEMPORARY TABLE tmp_gp434_alvos (
    tabela VARCHAR(64) NOT NULL, coluna VARCHAR(64) NOT NULL, indice VARCHAR(64) NOT NULL, motivo VARCHAR(255) NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO tmp_gp434_alvos (tabela, coluna, indice, motivo) VALUES
-- Cadastros de NC: a coluna "Em uso" conta as ocorrências de cada item (vw_nc_cad_*). Crown: 1 a 2,8 s por tela.
('nc_indicacao_ocorrencia', 'codtipodereclamacao', 'ix434_nc_ocor_tiporeclamacao', 'vw_nc_cad_tipos_reclamacao (2,8 s / 183 linhas na Crown)'),
('nc_indicacao_ocorrencia', 'CODIGODOPRODUTO',     'ix434_nc_ocor_produto',        'vw_nc_cad_produtos (2,3 s / 132 linhas)'),
('nc_indicacao_ocorrencia', 'codunidade_cliente',  'ix434_nc_ocor_unidadecliente', 'vw_nc_cad_unidades_cliente (1,1 s / 76 linhas)'),
('nc_indicacao_ocorrencia', 'codtipodetampa',      'ix434_nc_ocor_tipotampa',      'vw_nc_cad_tipos_tampa'),
('nc_indicacao_ocorrencia', 'codtipodedocumento',  'ix434_nc_ocor_tipodocumento',  'vw_nc_cad_tipos_documento'),
('nc_indicacao_ocorrencia', 'codtamanhodalata',    'ix434_nc_ocor_tamanholata',    'vw_nc_cad_tamanhos_lata'),
('nc_indicacao_ocorrencia', 'codsetor',            'ix434_nc_ocor_setor',          'vw_nc_cad_setores'),
-- Dashboard de NC por mês: finalizadas no mês (vw_dash_nc_mes, 0,6 s / 12 linhas).
('nc_indicacao_ocorrencia', 'data_de_finalizacao', 'ix434_nc_ocor_finalizacao',    'vw_dash_nc_mes'),
-- Homologação: colunas "Em uso" e pendências por tipo/critério de funcionário e treinamento.
('fo_funcionarios',                           'CODTIPOFUNCIONARIO',     'ix434_fo_func_tipo',        'vw_homologacao_tipos_funcionarios_cadastro_grid'),
('fo_funcionariosxtipofuncionarios',          'codtipofuncionario',     'ix434_fo_funcxtipo_tipo',   'vw_homologacao_tipos_funcionarios_cadastro_grid'),
('fo_funcionarioxtiposxcriterios',            'codtipofuncionario',     'ix434_fo_funcxcrit_tipo',   'vw_homologacao_tipos_funcionarios_cadastro_grid (Luxottica: leitura inteira)'),
('fo_funcionarioxtiposxtreinamentos',         'codtipofuncionario',     'ix434_fo_funcxtrein_tipo',  'vw_homologacao_tipos_funcionarios_cadastro_grid'),
('fo_funcionarioxtiposxtreinamentos',         'codtipotreinamento',     'ix434_fo_funcxtrein_trein', 'vw_homologacao_tipos_treinamentos_grid'),
('fo_tipofuncionariosxcriteriofuncionarios',  'codcriteriofuncionario', 'ix434_fo_tipofxcrit_crit',  'vw_homologacao_criterios_funcionarios_grid, vw_homologacao_painel_itens, pendências de funcionário'),
('fo_fornecedorxusuario',                     'codusuario',             'ix434_fo_fornxusu_usuario', 'vw_homologacao_pendencias_fornecedor_externo');

DROP TEMPORARY TABLE IF EXISTS tmp_gp434_resultado;
CREATE TEMPORARY TABLE tmp_gp434_resultado (
    banco VARCHAR(64), tabela VARCHAR(64), coluna VARCHAR(64), resultado VARCHAR(120)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP PROCEDURE IF EXISTS tmp_gp434_indices;
DELIMITER $$
CREATE PROCEDURE tmp_gp434_indices()
BEGIN
    DECLARE v_fim INT DEFAULT 0;
    DECLARE v_banco, v_tabela, v_coluna, v_indice VARCHAR(64);
    DECLARE v_tipo VARCHAR(64);
    DECLARE v_tam BIGINT;
    DECLARE v_tem INT;
    DECLARE v_erro INT DEFAULT 0;
    DECLARE v_msg VARCHAR(200);
    DECLARE c CURSOR FOR
        SELECT s.SCHEMA_NAME, a.tabela, a.coluna, a.indice
          FROM information_schema.SCHEMATA s
          JOIN tmp_gp434_alvos a
         WHERE s.SCHEMA_NAME IN ('gatlas_dbp','gcrown_dbp','gganchieta_dbp','ggdamericana_dbp','ghype_dbp',
                                 'gluxottica_dbp','gmodelo2_dbp','gmodelo_dbp')
         ORDER BY s.SCHEMA_NAME, a.tabela, a.coluna;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_fim = 1;
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN GET DIAGNOSTICS CONDITION 1 v_msg = MESSAGE_TEXT; SET v_erro = 1; END;
    OPEN c;
    laco: LOOP
        FETCH c INTO v_banco, v_tabela, v_coluna, v_indice;
        IF v_fim = 1 THEN LEAVE laco; END IF;
        SET v_tipo = NULL, v_tam = NULL;
        -- MAX(): sempre devolve uma linha (sem linha, o handler NOT FOUND encerraria o laço)
        SELECT MAX(DATA_TYPE), MAX(CHARACTER_MAXIMUM_LENGTH) INTO v_tipo, v_tam
          FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = v_banco AND TABLE_NAME = v_tabela AND COLUMN_NAME = v_coluna;
        IF v_tipo IS NULL THEN
            -- tabela ou coluna inexistente neste banco: nada a fazer (não entra no resultado)
            ITERATE laco;
        END IF;
        IF v_tipo IN ('text','tinytext','mediumtext','longtext','blob','tinyblob','mediumblob','longblob','json') THEN
            INSERT INTO tmp_gp434_resultado VALUES (v_banco, v_tabela, v_coluna, CONCAT('pulado: coluna ', v_tipo));
            ITERATE laco;
        END IF;
        SELECT COUNT(*) INTO v_tem FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = v_banco AND TABLE_NAME = v_tabela AND COLUMN_NAME = v_coluna AND SEQ_IN_INDEX = 1;
        IF v_tem > 0 THEN
            INSERT INTO tmp_gp434_resultado VALUES (v_banco, v_tabela, v_coluna, 'já tinha índice');
            ITERATE laco;
        END IF;
        SET @gp434_sql = CONCAT('ALTER TABLE `', v_banco, '`.`', v_tabela, '` ADD INDEX `', v_indice, '` (`', v_coluna, '`',
                                IF(v_tipo IN ('varchar','char') AND v_tam > 255, '(191)', ''), ')');
        SET v_erro = 0, v_msg = NULL;
        PREPARE st FROM @gp434_sql;
        EXECUTE st;
        DEALLOCATE PREPARE st;
        IF v_erro = 1 THEN
            INSERT INTO tmp_gp434_resultado VALUES (v_banco, v_tabela, v_coluna, LEFT(CONCAT('ERRO: ', v_msg), 120));
        ELSE
            INSERT INTO tmp_gp434_resultado VALUES (v_banco, v_tabela, v_coluna, CONCAT('índice criado: ', v_indice));
        END IF;
    END LOOP;
    CLOSE c;
END$$
DELIMITER ;

CALL tmp_gp434_indices();
DROP PROCEDURE IF EXISTS tmp_gp434_indices;

-- (o InnoDB calcula as estatísticas do índice novo ao criá-lo; não precisa de ANALYZE)

SELECT banco, tabela, coluna, resultado FROM tmp_gp434_resultado ORDER BY banco, tabela, coluna;
SELECT resultado, COUNT(*) AS quantidade FROM tmp_gp434_resultado GROUP BY resultado ORDER BY 1;

DROP TEMPORARY TABLE IF EXISTS tmp_gp434_alvos;
DROP TEMPORARY TABLE IF EXISTS tmp_gp434_resultado;
