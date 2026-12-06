-- Migração 448 (06/12/2026) — Política de documentos, etapa 3: áreas além do Controle de documentos.
-- Cada empresa. Aplicada por scripts/aplicar-migracao-448-politica-areas.php (blocos separados por "-- @@"); antes destes blocos o
-- script acrescenta a coluna `area` em doc_politica (se faltar) e troca a chave única (codtipocontrole) por (area, codtipocontrole).
--
-- doc_politica.area: CONTROLES (tipo de controle; migração 447) | LICENCAS (tipo documental da licença) |
--                    TREINAMENTOS (tipo de treinamento) | NC (tipo de não conformidade). codtipocontrole = código do tipo na área
--                    (0 = padrão da área). Fora de CONTROLES: nova_versao = gatilho ligado; classificação e revisão não se aplicam.
--   LICENCAS: licença nova ou renovada (arquivo enviado) → "Ciente" dos responsáveis da licença;
--   TREINAMENTOS: arquivo enviado no treinamento (lista de presença / material) → quem enviou "Elaborou", responsáveis do treinamento e
--                 responsáveis dos participantes (usuários) "Ciente";
--   NC: não conformidade finalizada → PDF do relatório final nos anexos da ocorrência → assinatura do gestor ("Aprovou").

CREATE OR REPLACE VIEW `vw_doc_politica` AS
SELECT p.`codpolitica`, p.`area`, p.`codtipocontrole`, p.`ativo`, p.`classificacao`, p.`nova_versao`, p.`revisao`, p.`dias_antes`, p.`meses_validade`, p.`signatarios`,
       p.`modo`, p.`prazo_dias`, p.`exige_leitura`, p.`gatilhos`, p.`atualizado_por`, p.`nome_atualizado_por`, p.`atualizado_em`
  FROM `doc_politica` p

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_politica_salvar`

-- @@
CREATE PROCEDURE `sp_doc_politica_salvar`(IN p_area VARCHAR(20), IN p_tipo BIGINT, IN p_ativo TINYINT, IN p_classificacao VARCHAR(14), IN p_nova_versao TINYINT,
    IN p_revisao TINYINT, IN p_dias_antes INT, IN p_meses_validade INT, IN p_signatarios TEXT, IN p_modo VARCHAR(10), IN p_prazo_dias INT, IN p_exige_leitura TINYINT,
    IN p_gatilhos TEXT, IN p_usuario BIGINT, IN p_nome VARCHAR(150))
BEGIN
    INSERT INTO `doc_politica` (`area`, `codtipocontrole`, `ativo`, `classificacao`, `nova_versao`, `revisao`, `dias_antes`, `meses_validade`, `signatarios`, `modo`,
                                `prazo_dias`, `exige_leitura`, `gatilhos`, `atualizado_por`, `nome_atualizado_por`)
    VALUES (COALESCE(p_area, 'CONTROLES'), COALESCE(p_tipo, 0), COALESCE(p_ativo, 1), p_classificacao, COALESCE(p_nova_versao, 0), COALESCE(p_revisao, 0), p_dias_antes,
            p_meses_validade, p_signatarios, p_modo, p_prazo_dias, COALESCE(p_exige_leitura, 1), p_gatilhos, p_usuario, p_nome)
    ON DUPLICATE KEY UPDATE `ativo` = VALUES(`ativo`), `classificacao` = VALUES(`classificacao`), `nova_versao` = VALUES(`nova_versao`), `revisao` = VALUES(`revisao`),
        `dias_antes` = VALUES(`dias_antes`), `meses_validade` = VALUES(`meses_validade`), `signatarios` = VALUES(`signatarios`), `modo` = VALUES(`modo`),
        `prazo_dias` = VALUES(`prazo_dias`), `exige_leitura` = VALUES(`exige_leitura`), `gatilhos` = VALUES(`gatilhos`), `atualizado_por` = VALUES(`atualizado_por`),
        `nome_atualizado_por` = VALUES(`nome_atualizado_por`);
    SELECT * FROM `vw_doc_politica` WHERE `area` = COALESCE(p_area, 'CONTROLES') COLLATE utf8mb4_unicode_ci AND `codtipocontrole` = COALESCE(p_tipo, 0);
END

-- @@
DROP PROCEDURE IF EXISTS `sp_doc_politica_excluir`

-- @@
CREATE PROCEDURE `sp_doc_politica_excluir`(IN p_area VARCHAR(20), IN p_tipo BIGINT)
BEGIN
    DELETE FROM `doc_politica` WHERE `area` = COALESCE(p_area, 'CONTROLES') COLLATE utf8mb4_unicode_ci AND `codtipocontrole` = p_tipo;
    SELECT ROW_COUNT() AS `excluidos`;
END
