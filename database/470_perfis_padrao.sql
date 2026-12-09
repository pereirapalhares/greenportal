-- Migração 470 (09/12/2026) — Perfis padrão em 3 níveis (reunião com o Ricardo, 07/12). Banco universal (guniversal_dbp).
-- Aplicada por scripts/aplicar-migracao-470-perfis-padrao.php, que também monta o catálogo pelas regras (classes/PerfisPadrao.php)
-- só quando o nível ainda não tem nenhuma linha (os ajustes feitos na tela não são desfeitos). Pode ser executada mais de uma vez.
-- @@
CREATE TABLE IF NOT EXISTS `perfil_padrao` (
    `codpadrao` INT NOT NULL AUTO_INCREMENT,
    `codigo` VARCHAR(40) NOT NULL,
    `nivel` INT NOT NULL,
    `nome_pt` VARCHAR(120) NOT NULL,
    `nome_en` VARCHAR(120) NULL,
    `nome_es` VARCHAR(120) NULL,
    `descricao_pt` VARCHAR(600) NULL,
    `descricao_en` VARCHAR(600) NULL,
    `descricao_es` VARCHAR(600) NULL,
    `alterado_em` DATETIME NULL,
    `alterado_por` VARCHAR(150) NULL,
    PRIMARY KEY (`codpadrao`),
    UNIQUE KEY `ux_perfil_padrao_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE TABLE IF NOT EXISTS `perfil_padrao_permissao` (
    `codpadraopermissao` INT NOT NULL AUTO_INCREMENT,
    `codigo_perfil` VARCHAR(40) NOT NULL,
    `codigo_menu` VARCHAR(100) NOT NULL,
    `pode_visualizar` TINYINT NOT NULL DEFAULT 0,
    `pode_visualizar_total` TINYINT NOT NULL DEFAULT 0,
    `pode_incluir` TINYINT NOT NULL DEFAULT 0,
    `pode_editar` TINYINT NOT NULL DEFAULT 0,
    `pode_excluir` TINYINT NOT NULL DEFAULT 0,
    `pode_exportar_excel` TINYINT NOT NULL DEFAULT 0,
    `pode_gerar_pdf` TINYINT NOT NULL DEFAULT 0,
    `pode_importar_arquivos` TINYINT NOT NULL DEFAULT 0,
    `pode_visualizar_arquivos` TINYINT NOT NULL DEFAULT 0,
    `pode_baixar_arquivos` TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (`codpadraopermissao`),
    UNIQUE KEY `ux_perfil_padrao_perm` (`codigo_perfil`, `codigo_menu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
-- @@
CREATE OR REPLACE VIEW `vw_perfil_padrao` AS SELECT * FROM `perfil_padrao`
-- @@
CREATE OR REPLACE VIEW `vw_perfil_padrao_permissao` AS SELECT * FROM `perfil_padrao_permissao`
