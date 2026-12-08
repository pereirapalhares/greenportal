-- Modulo Legal / Revisao do LPRO, migrado do legado.
-- 08/12/2026: migração de DADOS do legado green_modelo — só vale no banco da MODELO. Em outro banco a linha abaixo
-- para o script (erro 1242), para não copiar os dados da MODELO para outra empresa.
DO (SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp' UNION ALL SELECT 1 FROM DUAL WHERE DATABASE() <> 'gmodelo_dbp');

SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `levantamentoocupacionalxrevisoes`
  LIKE `green_modelo`.`levantamentoocupacionalxrevisoes`;
ALTER TABLE `levantamentoocupacionalxrevisoes`
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
INSERT IGNORE INTO `levantamentoocupacionalxrevisoes`
  (`CHAVE`,`DSCREVISAO`,`DATA`)
SELECT `CHAVE`,`DSCREVISAO`,`DATA`
  FROM `green_modelo`.`levantamentoocupacionalxrevisoes`;

CREATE OR REPLACE VIEW `vw_lpro_revisao_grid` AS
SELECT `CHAVE`,`DSCREVISAO`,`DATA`
  FROM `levantamentoocupacionalxrevisoes`;

INSERT INTO `menus`
  (`codmenu_pai`,`modulo`,`codigo`,`label`,`label_pt`,`label_en`,`label_es`,`url`,`nivel`,`ordem`,`ativo`)
SELECT p.`codmenu`,'MODULO_LEGAL','LPRO_REVISAO','Revisão do LPRO','Revisão do LPRO',
       'LPRO Review','Revisión del LPRO','/principal/manutencaolegal_revisaolpro.php',2,25,1
  FROM `menus` p
 WHERE p.`codigo`='MODULO_LEGAL'
   AND NOT EXISTS (SELECT 1 FROM `menus` m WHERE m.`codigo`='LPRO_REVISAO');

INSERT INTO `permissoes`
  (`codperfil`,`codmenu`,`pode_incluir`,`pode_visualizar`,`pode_editar`,`pode_excluir`,`pode_exportar_excel`,`pode_gerar_pdf`)
SELECT p.`codperfil`,m.`codmenu`,
       IF(p.`codigo`='ADMINISTRADOR',1,0),IF(p.`codigo`='ADMINISTRADOR',1,0),
       IF(p.`codigo`='ADMINISTRADOR',1,0),IF(p.`codigo`='ADMINISTRADOR',1,0),
       IF(p.`codigo`='ADMINISTRADOR',1,0),0
  FROM `perfis` p CROSS JOIN `menus` m
 WHERE p.`ativo`=1 AND m.`codigo`='LPRO_REVISAO'
   AND NOT EXISTS (SELECT 1 FROM `permissoes` x
                    WHERE x.`codperfil`=p.`codperfil` AND x.`codmenu`=m.`codmenu`);

INSERT IGNORE INTO `guniversal_dbp`.`ajuda_transacoes`
 (`transacao`,`titulo_pt`,`titulo_en`,`titulo_es`,`texto_pt`,`texto_en`,`texto_es`,`ativo`)
VALUES ('manutencaolegal_revisaolpro','Revisão do LPRO','LPRO review','Revisión del LPRO',
        'Cadastre e consulte as revisões do LPRO.',
        'Register and consult LPRO reviews.',
        'Registre y consulte las revisiones del LPRO.',1);

INSERT INTO `registros_migracao`
  (`codigo_migracao`,`origem`,`destino`,`tipo`,`versao`,`status`,`quantidade_registros`,`iniciada_em`,`concluida_em`,`detalhes`)
VALUES ('MODULO_LEGAL_REVISAO_LPRO_154','green_modelo.levantamentoocupacionalxrevisoes',
        'gmodelo_dbp.levantamentoocupacionalxrevisoes; gmodelo_dbp.vw_lpro_revisao_grid',
        'DADOS','1.0.0','CONCLUIDA',
        (SELECT COUNT(*) FROM `levantamentoocupacionalxrevisoes`),
        CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,
        JSON_OBJECT('transacao','manutencaolegal_revisaolpro','menu','LPRO_REVISAO',
                    'chave','CHAVE','acentuacao_utf8mb4',TRUE))
ON DUPLICATE KEY UPDATE status=VALUES(status),quantidade_registros=VALUES(quantidade_registros),
  concluida_em=VALUES(concluida_em),detalhes=VALUES(detalhes);
