-- Escopo de visualização por transação.
-- 08/12/2026: sem USE fixo; rodar dentro do banco de destino (scripts\aplicar_sql_bancos.ps1).

DELIMITER $$
DROP PROCEDURE IF EXISTS sp_migration_148_visualizacao_total $$
CREATE PROCEDURE sp_migration_148_visualizacao_total()
BEGIN
    DECLARE v_exists INT DEFAULT 0;
    SELECT COUNT(*) INTO v_exists
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name = 'permissoes'
       AND column_name = 'pode_visualizar_total';
    IF v_exists = 0 THEN
        ALTER TABLE permissoes ADD COLUMN pode_visualizar_total TINYINT(1) NOT NULL DEFAULT 0 AFTER pode_visualizar;
    END IF;

    CREATE OR REPLACE VIEW vw_permissoes_grid AS
    SELECT p.codpermissao,p.codperfil,pf.codigo AS perfil_codigo,p.codmenu,m.codigo AS menu_codigo,m.label_pt AS menu_label,
           p.pode_incluir,p.pode_visualizar,p.pode_visualizar_total,p.pode_editar,p.pode_excluir,p.pode_exportar_excel,p.pode_gerar_pdf
      FROM permissoes p
      JOIN perfis pf ON pf.codperfil=p.codperfil
      JOIN menus m ON m.codmenu=p.codmenu;

    UPDATE permissoes p
      JOIN perfis f ON f.codperfil=p.codperfil
      JOIN menus m ON m.codmenu=p.codmenu
       SET p.pode_visualizar=1,p.pode_visualizar_total=1
     WHERE m.codigo='LICENCAS' AND f.codigo IN ('ADMINISTRADOR','ADM_DA_EMPRESA');

    INSERT INTO registros_migracao
        (codigo_migracao,origem,destino,tipo,versao,status,quantidade_registros,iniciada_em,concluida_em,detalhes)
    VALUES ('148_permissao_visualizacao_total_licencas','greenportal','gmodelo_dbp.permissoes','ESTRUTURA','1','APLICADO',0,NOW(),NOW(),JSON_OBJECT('escopo','LICENCAS'));
END $$
DELIMITER ;
CALL sp_migration_148_visualizacao_total();
DROP PROCEDURE IF EXISTS sp_migration_148_visualizacao_total;
