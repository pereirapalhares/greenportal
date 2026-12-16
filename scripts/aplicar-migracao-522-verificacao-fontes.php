<?php
declare(strict_types=1);

/*
 * Migração 522 (16/12/2026) — verificação das Fontes de acompanhamento das leis (pedido do usuário: "temos que ter um processo que
 * verifique de tempos em tempos novas fontes, se os endereços ainda são válidos e etc ... este serviço tem que rodar no Task Manager do windows").
 *  glegislacao_dbp:
 *   - lei_monitor_verificacao (+ vw_lei_monitor_verificacao): histórico das verificações (diária, completa de domingo, "Verificar agora");
 *   - lei_monitor_fonte: colunas SAUDE (OK/ATENCAO/PROBLEMA), SAUDE_MOTIVO, SAUDE_EM; vw_lei_monitor_fonte recriada com elas (sem a senha).
 *  guniversal_dbp:
 *   - serviço LEI_MONITOR_VERIFICAR no orquestrador (trilha 3 = Agendador do Windows), 1 vez ao dia às 08:20 — scripts/lei-monitor-verificar.php.
 *  A ajuda (tela e janela "Verificações") está na migração 521 (database/521_ajuda_fontes.php).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-522-verificacao-fontes.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '522', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'universal' => []];
$ddl = "CREATE TABLE IF NOT EXISTS `lei_monitor_verificacao` (
  `CODVERIF` BIGINT NOT NULL AUTO_INCREMENT,
  `TIPO` VARCHAR(10) NOT NULL DEFAULT 'DIARIA',
  `COMPLETA` TINYINT(1) NOT NULL DEFAULT 0,
  `CODCARGA` BIGINT NULL,
  `SITUACAO` VARCHAR(12) NOT NULL DEFAULT 'RODANDO',
  `INICIO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `FIM_EM` DATETIME NULL,
  `OK` INT NULL,
  `ATENCAO` INT NULL,
  `PROBLEMA` INT NULL,
  `MENSAGEM` VARCHAR(1000) NULL,
  `RESUMO` MEDIUMTEXT NULL,
  PRIMARY KEY (`CODVERIF`),
  KEY `ix_lei_monitor_verif_inicio` (`INICIO_EM`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
$vwFonte = "CREATE OR REPLACE VIEW `vw_lei_monitor_fonte` AS
SELECT `CODFONTE`, `CODIGO`, `NOME`, `ORGAO`, `AMBITO`, `UF`, `URL_SITE`, `URL_CADASTRO`, `REQUER_CADASTRO`, `TIPO_ACESSO`, `LEITOR`, `USUARIO`,
       CASE WHEN COALESCE(`SENHA_CIFRADA`, '') <> '' THEN 1 ELSE 0 END AS `TEM_SENHA`, `RESPONSAVEL_CADASTRO`, `CADASTRADO_EM`, `VALIDADE_SENHA`,
       `SECOES`, `DIAS_LEITURA`, `ATIVA`, `OBSERVACAO`, `ULTIMA_LEITURA_EM`, `ULTIMO_RESULTADO`, `ULTIMOS_ACHADOS`, `ULTIMO_TESTE_EM`, `ULTIMO_TESTE_RESULTADO`,
       `SAUDE`, `SAUDE_MOTIVO`, `SAUDE_EM`, `ALTERADO_EM`, `ALTERADO_POR`, `CRIADO_EM`
  FROM `lei_monitor_fonte`";
$servico = ['codigo' => 'LEI_MONITOR_VERIFICAR', 'nome' => 'Verificação das fontes de acompanhamento das leis', 'trilha' => 3, 'ordem' => 56, 'ativo' => 1,
    'script' => 'scripts/lei-monitor-verificar.php', 'argumentos' => null, 'intervalo_min' => 1440, 'horario' => '08:20:00', 'dias_semana' => null,
    'janela_inicio' => null, 'janela_fim' => null, 'limite_seg' => 3600,
    'descricao' => 'Todo dia às 08:20 confere as fontes ativas (leitura diária rodou? deu erro? senha vencendo?); aos domingos verifica todas as fontes (site responde, DNS, endereço mudou, certificado, teste do leitor de 7 dias sem gravar). Marca a saúde de cada fonte e avisa o ADMINISTRADOR nos alertas; nunca ativa nem desativa fonte (migração 522).'];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_fonte')) throw new RuntimeException('lei_monitor_fonte não existe: aplique antes a migração 481');
    if (MigracaoCrud::existe($leg, 'lei_monitor_verificacao')) $rel['legislacao']['lei_monitor_verificacao'] = 'já existe';
    elseif ($simular) $rel['legislacao']['lei_monitor_verificacao'] = 'será criada';
    else { $leg->exec($ddl); $rel['legislacao']['lei_monitor_verificacao'] = 'criada'; }
    if (!$simular) { $leg->exec('CREATE OR REPLACE VIEW `vw_lei_monitor_verificacao` AS SELECT * FROM `lei_monitor_verificacao`'); $rel['legislacao']['vw_lei_monitor_verificacao'] = 'criada/recriada'; }
    $cols = ['SAUDE' => 'VARCHAR(10) NULL AFTER `ULTIMO_TESTE_RESULTADO`', 'SAUDE_MOTIVO' => 'VARCHAR(1000) NULL AFTER `SAUDE`', 'SAUDE_EM' => 'DATETIME NULL AFTER `SAUDE_MOTIVO`'];
    foreach ($cols as $c => $def) {
        $tem = (int)$leg->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lei_monitor_fonte' AND COLUMN_NAME = '$c'")->fetchColumn() > 0;
        if ($tem) $rel['legislacao'][$c] = 'coluna já existe';
        elseif ($simular) $rel['legislacao'][$c] = 'coluna será criada';
        else { $leg->exec("ALTER TABLE `lei_monitor_fonte` ADD COLUMN `$c` $def"); $rel['legislacao'][$c] = 'coluna criada'; }
    }
    if ($simular) $rel['legislacao']['vw_lei_monitor_fonte'] = 'será recriada com SAUDE, SAUDE_MOTIVO e SAUDE_EM';
    else { $leg->exec($vwFonte); $rel['legislacao']['vw_lei_monitor_fonte'] = 'recriada (com a saúde, sem a senha)'; }

    $u = (new MenuCatalogoService($env))->universal();
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe (migração 352): o serviço LEI_MONITOR_VERIFICAR não foi cadastrado.';
    else {
        $ja = null; foreach (MigracaoCrud::selecionar($u, 'orq_servicos', ['codigo' => 'LEI_MONITOR_VERIFICAR']) as $s) if (strtoupper((string)(array_change_key_case($s)['codigo'] ?? '')) === 'LEI_MONITOR_VERIFICAR') $ja = $s;
        if ($ja) $rel['universal']['orq_servicos'] = 'LEI_MONITOR_VERIFICAR já cadastrado (mantido)';
        elseif ($simular) $rel['universal']['orq_servicos'] = 'LEI_MONITOR_VERIFICAR será cadastrado (trilha 3, todo dia às 08:20)';
        else { MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip(MigracaoCrud::colunas($u, 'orq_servicos')))); $rel['universal']['orq_servicos'] = 'LEI_MONITOR_VERIFICAR cadastrado (trilha 3, todo dia às 08:20)'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
