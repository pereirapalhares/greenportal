<?php
declare(strict_types=1);

/*
 * Migração 544 (18/12/2026) — Dashboard da empresa › aba Indicadores (visão do ADM DA EMPRESA, teste de usabilidade da Crown;
 * escolha do usuário: Evolução mês a mês, Quem está atrasado e Placar por unidade, numa aba nova antes da Visão geral).
 * Em cada empresa: tabela dash_indicador_mes (um valor por mês e indicador), view vw_dash_indicador_mes e procedure
 * sp_dash_indicador_gravar. A tela (classes/DashboardIndicadores.php) grava o mês corrente sempre que a aba abre; a série começa aqui.
 * Universal: trecho ajuda-544 na ajuda do Dashboard da empresa (PT/EN/ES).
 * Uso: php scripts\aplicar-migracao-544-dashboard-indicadores.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '544', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => [], 'ajuda' => []];

$TABELA = "CREATE TABLE IF NOT EXISTS `dash_indicador_mes` (
  `MES` CHAR(7) NOT NULL COMMENT 'AAAA-MM',
  `INDICADOR` VARCHAR(40) NOT NULL,
  `VALOR` DECIMAL(14,2) NULL,
  `ATUALIZADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`MES`, `INDICADOR`)
) ENGINE=InnoDB COMMENT='Indicadores do Dashboard da empresa por mês (migração 544)'";
$VIEW = "CREATE OR REPLACE VIEW `vw_dash_indicador_mes` AS SELECT `MES`, `INDICADOR`, `VALOR`, `ATUALIZADO_EM` FROM `dash_indicador_mes`";
$SP = "CREATE PROCEDURE `sp_dash_indicador_gravar`(IN p_mes CHAR(7), IN p_indicador VARCHAR(40), IN p_valor DECIMAL(14,2))
BEGIN
    INSERT INTO `dash_indicador_mes` (`MES`, `INDICADOR`, `VALOR`) VALUES (p_mes, LEFT(p_indicador, 40), p_valor)
        ON DUPLICATE KEY UPDATE `VALOR` = VALUES(`VALOR`), `ATUALIZADO_EM` = NOW();
    SELECT 1 AS `OK`;
END";

$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $um = static function (string $sql, array $a = []) use ($p) { $s = $p->prepare($sql); $s->execute($a); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
        $temTab = (int)$um("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dash_indicador_mes'") > 0;
        $e['tabela'] = $temTab ? 'já existe' : ($simular ? 'será criada' : 'criada');
        $e['dashboard_285'] = (int)$um("SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_dash_legal_unidade'") > 0 ? 'sim' : 'não (a aba mostra só o que houver)';
        if ($simular) { $rel['empresas'][$banco] = $e; continue; }
        $p->exec($TABELA);
        $p->exec($VIEW);
        $p->exec('DROP PROCEDURE IF EXISTS `sp_dash_indicador_gravar`');
        $p->exec($SP);
        $e['conferencia'] = (int)$um("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_dash_indicador_gravar'") === 1 ? 'OK' : 'ERRO: procedure não criada';
        if ($e['conferencia'] !== 'OK') $rel['ok'] = false;
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = 'ERRO: ' . $x->getMessage(); $rel['empresas'][$banco] = $e; }
}

$H = [
    'pt' => '<h6>Indicadores</h6><p>Primeira aba do Dashboard da empresa. Os cartões mostram o valor de hoje e a diferença para o mês anterior (verde = melhorou, vermelho = piorou). Sub-abas: <strong>Evolução mês a mês</strong> (12 meses; os indicadores são guardados por mês a partir de 12/2026, e as NCs registradas e encerradas vêm do histórico das NCs), <strong>Quem está atrasado</strong> (pessoas com pendências vencidas, pela mesma regra de Minhas pendências; Abrir leva à Gestão de pendências da pessoa) e <strong>Placar por unidade</strong> (atendimento legal, licenças, NCs, ações de plano e fornecedores, uma linha por unidade, as piores primeiro).</p>',
    'en' => '<h6>Indicators</h6><p>First tab of the Company dashboard. The cards show today\'s value and the difference from last month (green = improved, red = worse). Sub-tabs: <strong>Month by month</strong> (12 months; indicators are stored monthly from 12/2026, and registered and closed NCs come from the NC history), <strong>Who is behind</strong> (people with overdue items, same rule as My pending items; Open goes to the person in Pending items management) and <strong>Scoreboard by unit</strong> (legal compliance, licenses, NCs, plan actions and suppliers, one row per unit, worst first).</p>',
    'es' => '<h6>Indicadores</h6><p>Primera pestaña del Panel de la empresa. Las tarjetas muestran el valor de hoy y la diferencia con el mes anterior (verde = mejoró, rojo = empeoró). Sub-pestañas: <strong>Evolución mes a mes</strong> (12 meses; los indicadores se guardan por mes desde 12/2026, y las NC registradas y cerradas vienen del historial de las NC), <strong>Quién está atrasado</strong> (personas con pendientes vencidos, misma regla de Mis pendientes; Abrir lleva a la Gestión de pendientes de la persona) y <strong>Marcador por unidad</strong> (cumplimiento legal, licencias, NC, acciones de plan y proveedores, una fila por unidad, las peores primero).</p>',
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach (['DASHBOARD', 'DASHBOARD_ADMIN', 'dashboard_admin'] as $tr) {
        $x = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
        if (!$x) { $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito'; continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-544 -->.*?<!-- \/ajuda-544 -->/s', '', $t)) . "\n<!-- ajuda-544 -->" . $H[$lg] . '<!-- /ajuda-544 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
        break;
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
