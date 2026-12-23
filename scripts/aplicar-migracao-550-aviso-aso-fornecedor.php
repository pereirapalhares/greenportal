<?php
declare(strict_types=1);

/*
 * Migração 550 (21/12/2026) — aviso ao fornecedor quando o ASO de um funcionário vence ou está para vencer (pedido da Atlas).
 * Ordem combinada com o usuário: alerta para os usuários do portal ligados ao fornecedor (+ e-mail pela regra normal dos
 * alertas, quando o e-mail estiver ligado), um resumo por dia e por fornecedor, sem WhatsApp. Ver classes/AsoAviso.php.
 * Em cada empresa com a Homologação de Fornecedores (fo_funcionarioxtiposxcriterios etc. e sp_alerta_criar):
 *   1. tabelas fo_aso_aviso (o que já foi avisado) e fo_aso_aviso_controle (ATIVO, RESUMO_DIA);
 *   2. views vw_fo_aso_situacao (ASO a vencer/vencido de funcionário ativo, tipo atual, critério exigido, fornecedor ativo;
 *      vencido há mais de 365 dias fica de fora — legado, como nas NCs), vw_fo_aso_destinatarios, vw_fo_aso_aviso,
 *      vw_fo_aso_aviso_controle;
 *   3. procedures sp_fo_aso_aviso_gravar, sp_fo_aso_aviso_limpar, sp_fo_aso_aviso_controle_gravar.
 * O envio fica DESLIGADO por empresa até --ativar=banco[,banco] (o lote lg961 liga só a Atlas: gatlas_dbp); --desativar=banco
 * desliga. Rodar de novo não muda o que já foi ligado. A migração não manda alertas: o primeiro resumo sai no serviço dos
 * documentos da Homologação (de hora em hora, a partir das 7h).
 * Universal: trecho ajuda-550 na ajuda do Painel de Homologação (PT/EN/ES), se houver ajuda cadastrada.
 * Uso: php scripts\aplicar-migracao-550-aviso-aso-fornecedor.php [--simular] [--ativar=gatlas_dbp] [--desativar=banco]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/AsoAviso.php';

date_default_timezone_set('America/Sao_Paulo');
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$ativar = []; $desativar = [];
foreach ($args as $a) {
    if (preg_match('/^--ativar=([a-z0-9_,]+)$/', $a, $m)) $ativar = array_filter(explode(',', $m[1]));
    if (preg_match('/^--desativar=([a-z0-9_,]+)$/', $a, $m)) $desativar = array_filter(explode(',', $m[1]));
}
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '550', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ligar' => $ativar, 'empresas' => [], 'ajuda' => []];

$TABELAS = [
<<<'SQL'
CREATE TABLE IF NOT EXISTS `fo_aso_aviso` (
  `CODREGISTRO` BIGINT NOT NULL COMMENT 'fo_funcionarioxtiposxcriterios.codigo',
  `ESTADO` VARCHAR(10) NOT NULL COMMENT 'A_VENCER ou VENCIDO',
  `VALIDADE` DATE NULL,
  `AVISADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODREGISTRO`)
) ENGINE=InnoDB COMMENT='ASO de funcionário já avisado ao fornecedor (migração 550)'
SQL,
<<<'SQL'
CREATE TABLE IF NOT EXISTS `fo_aso_aviso_controle` (
  `CHAVE` VARCHAR(60) NOT NULL,
  `VALOR` VARCHAR(200) NULL,
  `ALTERADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`CHAVE`)
) ENGINE=InnoDB COMMENT='Controle do aviso de ASO ao fornecedor (migração 550)'
SQL,
];
$VIEWS = [
// ASO = critério de funcionário com "ASO", "saúde ocupacional" ou "exame médico" no nome (mesma ideia do Agente de Homologação)
<<<'SQL'
CREATE OR REPLACE VIEW `vw_fo_aso_situacao` AS
SELECT x.codigo AS CODREGISTRO, fu.CODFORNECEDOR AS CODFORNECEDOR, x.codfuncionario AS CODFUNCIONARIO,
       CONVERT(COALESCE(NULLIF(TRIM(fu.NOME), ''), CONCAT('Funcionário ', fu.CODFUNCIONARIO)) USING utf8mb4) COLLATE utf8mb4_0900_ai_ci AS NOME,
       CONVERT(COALESCE(cf.DSCRITERIO, '') USING utf8mb4) COLLATE utf8mb4_0900_ai_ci AS DSCRITERIO,
       CONVERT(COALESCE(NULLIF(TRIM(f.razaosocial), ''), CONCAT('Fornecedor ', f.codfornecedor)) USING utf8mb4) COLLATE utf8mb4_0900_ai_ci AS RAZAOSOCIAL,
       f.codunidade AS CODUNIDADE,
       DATE(x.datadevalidade) AS VALIDADE, DATEDIFF(x.datadevalidade, CURDATE()) AS DIAS,
       COALESCE(NULLIF(x.datadereacao, 0), 30) AS REACAO,
       IF(x.datadevalidade < CURDATE(), 'VENCIDO', 'A_VENCER') AS ESTADO,
       NULLIF(x.codusuario_responsavel_fornecedor, 0) AS CODUSUARIO_FORNECEDOR
  FROM `fo_funcionarioxtiposxcriterios` x
  JOIN `fo_funcionarios` fu ON fu.CODFUNCIONARIO = x.codfuncionario AND x.codtipofuncionario = fu.CODTIPOFUNCIONARIO
  JOIN `fo_criteriofuncionarios` cf ON cf.codcriteriofuncionario = x.codcriteriofuncionario
  JOIN `fo_fornecedores` f ON f.codfornecedor = fu.CODFORNECEDOR AND LOWER(TRIM(COALESCE(f.ativadofor, ''))) IN ('sim', 's', '1')
 WHERE UPPER(TRIM(COALESCE(fu.ativo, 'S'))) NOT IN ('N', 'NAO', 'NÃO', '0')
   AND UPPER(TRIM(COALESCE(x.atendeaocriterio, ''))) NOT IN ('NAP', 'DESLIGADO', 'AFASTADO')
   AND EXISTS (SELECT 1 FROM `fo_tipofuncionariosxcriteriofuncionarios` tcf
                WHERE tcf.codtipofuncionario = fu.CODTIPOFUNCIONARIO AND tcf.codcriteriofuncionario = x.codcriteriofuncionario)
   AND x.datadevalidade IS NOT NULL AND x.datadevalidade >= '1900-01-01'
   AND DATEDIFF(x.datadevalidade, CURDATE()) BETWEEN -365 AND COALESCE(NULLIF(x.datadereacao, 0), 30)
   AND REGEXP_LIKE(COALESCE(cf.DSCRITERIO, ''), '\\bASO\\b|sa[uú]de ocupacional|exame m[eé]dico', 'i')
SQL,
<<<'SQL'
CREATE OR REPLACE VIEW `vw_fo_aso_destinatarios` AS
SELECT fx.codfornecedor AS CODFORNECEDOR, u.codusuario AS CODUSUARIO
  FROM `fo_fornecedorxusuario` fx
  JOIN `usuarios` u ON u.codusuario = fx.codusuario AND u.ativo = 1
  JOIN `perfis` p ON p.codperfil = u.codperfil AND UPPER(TRIM(p.codigo)) IN ('FORNECEDOR', 'FORNECEDOR_GESTOR', 'FORNECEDORES')
UNION
SELECT s.CODFORNECEDOR, u.codusuario
  FROM `vw_fo_aso_situacao` s
  JOIN `usuarios` u ON u.codusuario = s.CODUSUARIO_FORNECEDOR AND u.ativo = 1
SQL,
'CREATE OR REPLACE VIEW `vw_fo_aso_aviso` AS SELECT `CODREGISTRO`, `ESTADO`, `VALIDADE`, `AVISADO_EM` FROM `fo_aso_aviso`',
'CREATE OR REPLACE VIEW `vw_fo_aso_aviso_controle` AS SELECT `CHAVE`, `VALOR`, `ALTERADO_EM` FROM `fo_aso_aviso_controle`',
];
$SPS = [
    'sp_fo_aso_aviso_gravar' => "CREATE PROCEDURE `sp_fo_aso_aviso_gravar`(IN p_codregistro BIGINT, IN p_estado VARCHAR(10), IN p_validade DATE)
BEGIN
    INSERT INTO `fo_aso_aviso` (`CODREGISTRO`, `ESTADO`, `VALIDADE`, `AVISADO_EM`) VALUES (p_codregistro, LEFT(p_estado, 10), p_validade, NOW())
        ON DUPLICATE KEY UPDATE `ESTADO` = VALUES(`ESTADO`), `VALIDADE` = VALUES(`VALIDADE`), `AVISADO_EM` = NOW();
    SELECT 1 AS `OK`;
END",
    'sp_fo_aso_aviso_limpar' => "CREATE PROCEDURE `sp_fo_aso_aviso_limpar`()
BEGIN
    DELETE a FROM `fo_aso_aviso` a WHERE NOT EXISTS (SELECT 1 FROM `vw_fo_aso_situacao` s WHERE s.`CODREGISTRO` = a.`CODREGISTRO`);
    SELECT ROW_COUNT() AS `REMOVIDOS`;
END",
    'sp_fo_aso_aviso_controle_gravar' => "CREATE PROCEDURE `sp_fo_aso_aviso_controle_gravar`(IN p_chave VARCHAR(60), IN p_valor VARCHAR(200))
BEGIN
    INSERT INTO `fo_aso_aviso_controle` (`CHAVE`, `VALOR`) VALUES (p_chave, p_valor) ON DUPLICATE KEY UPDATE `VALOR` = VALUES(`VALOR`);
    SELECT 1 AS `OK`;
END",
];
$PRECISA = ['fo_funcionarioxtiposxcriterios', 'fo_funcionarios', 'fo_criteriofuncionarios', 'fo_tipofuncionariosxcriteriofuncionarios', 'fo_fornecedores', 'fo_fornecedorxusuario', 'usuarios', 'perfis', 'alertas'];
// Mesma regra da view, para a simulação (antes de a view existir)
$CONTA = "SELECT COUNT(*) AS aso, SUM(DATEDIFF(x.datadevalidade, CURDATE()) < 0) AS vencidos, SUM(DATEDIFF(x.datadevalidade, CURDATE()) >= 0) AS a_vencer,
        COUNT(DISTINCT fu.CODFORNECEDOR) AS fornecedores
   FROM fo_funcionarioxtiposxcriterios x
   JOIN fo_funcionarios fu ON fu.CODFUNCIONARIO = x.codfuncionario AND x.codtipofuncionario = fu.CODTIPOFUNCIONARIO
   JOIN fo_criteriofuncionarios cf ON cf.codcriteriofuncionario = x.codcriteriofuncionario
   JOIN fo_fornecedores f ON f.codfornecedor = fu.CODFORNECEDOR AND LOWER(TRIM(COALESCE(f.ativadofor, ''))) IN ('sim', 's', '1')
  WHERE UPPER(TRIM(COALESCE(fu.ativo, 'S'))) NOT IN ('N', 'NAO', 'NÃO', '0')
    AND UPPER(TRIM(COALESCE(x.atendeaocriterio, ''))) NOT IN ('NAP', 'DESLIGADO', 'AFASTADO')
    AND EXISTS (SELECT 1 FROM fo_tipofuncionariosxcriteriofuncionarios tcf WHERE tcf.codtipofuncionario = fu.CODTIPOFUNCIONARIO AND tcf.codcriteriofuncionario = x.codcriteriofuncionario)
    AND x.datadevalidade IS NOT NULL AND x.datadevalidade >= '1900-01-01'
    AND DATEDIFF(x.datadevalidade, CURDATE()) BETWEEN %s AND COALESCE(NULLIF(x.datadereacao, 0), 30)
    AND REGEXP_LIKE(COALESCE(cf.DSCRITERIO, ''), '\\\\bASO\\\\b|sa[uú]de ocupacional|exame m[eé]dico', 'i')";

$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $um = static function (string $sql, array $a = []) use ($p) { $s = $p->prepare($sql); $s->execute($a); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
        $linha = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $v = $s->fetch(PDO::FETCH_ASSOC) ?: []; $s->closeCursor(); return $v; };
        $faltam = array_values(array_filter($PRECISA, static fn($t) => (int)$um('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) === 0));
        if ($faltam || (int)$um("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_alerta_criar'") === 0) {
            $rel['empresas'][$banco] = 'sem a Homologação de Fornecedores: ignorada'; continue;
        }
        // Critérios que contam como ASO (para conferir o nome usado na empresa)
        $s = $p->query("SELECT DISTINCT TRIM(cf.DSCRITERIO) FROM fo_criteriofuncionarios cf WHERE REGEXP_LIKE(COALESCE(cf.DSCRITERIO, ''), '\\\\bASO\\\\b|sa[uú]de ocupacional|exame m[eé]dico', 'i') ORDER BY 1 LIMIT 10");
        $e['criterios_de_aso'] = $s->fetchAll(PDO::FETCH_COLUMN); $s->closeCursor();
        $e['aso_para_avisar'] = array_map('intval', $linha(sprintf($CONTA, '-365')));
        $e['aso_vencidos_ha_mais_de_1_ano_fora'] = (int)($linha(sprintf($CONTA, '-1000000') . ' AND DATEDIFF(x.datadevalidade, CURDATE()) < -365')['aso'] ?? 0);
        $e['usuarios_de_fornecedor_ativos'] = (int)$um("SELECT COUNT(DISTINCT u.codusuario) FROM fo_fornecedorxusuario fx JOIN usuarios u ON u.codusuario = fx.codusuario AND u.ativo = 1
            JOIN perfis p ON p.codperfil = u.codperfil AND UPPER(TRIM(p.codigo)) IN ('FORNECEDOR', 'FORNECEDOR_GESTOR', 'FORNECEDORES')");
        $ligado = (int)$um("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fo_aso_aviso_controle'") > 0
            && (string)$um("SELECT VALOR FROM fo_aso_aviso_controle WHERE CHAVE = 'ATIVO'") === '1';
        $novo = in_array($banco, $ativar, true) ? true : (in_array($banco, $desativar, true) ? false : $ligado);
        $e['envio'] = ($novo ? 'LIGADO' : 'desligado') . ($novo !== $ligado ? ($simular ? ' (será alterado)' : ' (alterado agora)') : '');
        if ($simular) { $rel['empresas'][$banco] = $e; continue; }
        foreach ($TABELAS as $sql) $p->exec($sql);
        foreach ($VIEWS as $sql) $p->exec($sql);
        foreach ($SPS as $nome => $sql) { $p->exec('DROP PROCEDURE IF EXISTS `' . $nome . '`'); $p->exec($sql); }
        if ($novo !== $ligado) { $s = $p->prepare('CALL sp_fo_aso_aviso_controle_gravar(?, ?)'); $s->execute(['ATIVO', $novo ? '1' : '0']); $s->closeCursor(); }
        $prev = (new AsoAviso($p))->resumoDiario(true, true);
        $e['primeiro_resumo_previsto'] = ['fornecedores' => $prev['fornecedores_com_novos'], 'aso' => $prev['novos'], 'fornecedores_sem_usuario_no_portal' => $prev['fornecedores_sem_usuario']];
        $e['conferencia'] = AsoAviso::disponivel($p) ? 'OK' : 'falha: procedures não conferem';
        if ($e['conferencia'] !== 'OK') $rel['ok'] = false;
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); $rel['empresas'][$banco] = $e; }
}

// ---------------------------------------------------------------- ajuda (universal)
$H = [
    'pt' => '<h6>Aviso de ASO ao fornecedor</h6><p>Quando o ASO de um funcionário do fornecedor entra no prazo de reação (ou 30 dias) ou vence, os usuários do portal ligados ao fornecedor (Fornecedor x Usuários) e o responsável do fornecedor no documento recebem <strong>um alerta por dia e por fornecedor</strong> (a partir das 7h), com os totais e a lista dos ASO novos. Também vai por e-mail se o e-mail dos alertas estiver ligado. Cada ASO é avisado uma vez em "a vencer" e outra quando vence; renovado, sai do aviso. Liga por empresa.</p>',
    'en' => '<h6>Medical exam (ASO) notice to the supplier</h6><p>When a supplier employee\'s ASO enters the reaction period (or 30 days) or expires, the portal users linked to the supplier (Supplier x Users) and the supplier\'s person in charge of the document get <strong>one alert per day and per supplier</strong> (from 7 a.m.), with the totals and the list of new ASOs. It also goes by e-mail if alert e-mails are on. Each ASO is notified once when "expiring" and again when it expires; once renewed, it leaves the notice. Turned on per company.</p>',
    'es' => '<h6>Aviso de ASO al proveedor</h6><p>Cuando el ASO de un empleado del proveedor entra en el plazo de reacción (o 30 días) o vence, los usuarios del portal vinculados al proveedor (Proveedor x Usuarios) y el responsable del proveedor en el documento reciben <strong>una alerta por día y por proveedor</strong> (a partir de las 7h), con los totales y la lista de los ASO nuevos. También va por correo si el correo de las alertas está activado. Cada ASO se avisa una vez "por vencer" y otra cuando vence; renovado, sale del aviso. Se activa por empresa.</p>',
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'HOMOLOGACAO_PAINEL'; $x = null;
    foreach (['HOMOLOGACAO_PAINEL', 'homologacaofornecedores_painel'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) { $x = $l; $tr = $cand; } }
    }
    if (!$x) $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-550 -->.*?<!-- \/ajuda-550 -->/s', '', $t)) . "\n<!-- ajuda-550 -->" . $H[$lg] . '<!-- /ajuda-550 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
