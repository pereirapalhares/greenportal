<?php
declare(strict_types=1);

/*
 * Migração 484 (10/12/2026) — Acompanhamento das leis: texto da norma e rascunho do formulário da norma nova.
 * glegislacao_dbp.lei_monitor_achado:
 *   TEXTO_HTML (MEDIUMTEXT) — texto do ato no DOU (HTML limpo), gravado pelo serviço; base do texto editável e do PDF;
 *   RASCUNHO (MEDIUMTEXT, JSON) — dados básicos, Padrão e texto editados no popup da norma nova (Salvar rascunho).
 * vw_lei_monitor_achado passa a listar as colunas SEM esses dois textos (o grid não carrega textos grandes; o popup lê da tabela).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-484-lei-monitor-texto.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '484', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'colunas' => []];
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_achado')) throw new RuntimeException('lei_monitor_achado não existe (aplicar a 481)');
    $cols = array_map('strtoupper', MigracaoCrud::colunas($leg, 'lei_monitor_achado'));
    foreach (['TEXTO_HTML' => "ADD COLUMN `TEXTO_HTML` MEDIUMTEXT NULL", 'RASCUNHO' => "ADD COLUMN `RASCUNHO` MEDIUMTEXT NULL"] as $c => $ddl) {
        if (in_array($c, $cols, true)) { $rel['colunas'][$c] = 'já existe'; continue; }
        if ($simular) { $rel['colunas'][$c] = 'será criada'; continue; }
        $leg->exec("ALTER TABLE `lei_monitor_achado` $ddl"); $rel['colunas'][$c] = 'criada';
    }
    $lista = array_values(array_diff($simular ? array_merge($cols, ['TEXTO_HTML', 'RASCUNHO']) : array_map('strtoupper', MigracaoCrud::colunas($leg, 'lei_monitor_achado')), ['TEXTO_HTML', 'RASCUNHO']));
    $sql = 'CREATE OR REPLACE VIEW `vw_lei_monitor_achado` AS SELECT ' . implode(', ', array_map(static fn($c) => '`' . $c . '`', $lista)) . ' FROM `lei_monitor_achado`';
    if ($simular) $rel['view'] = 'vw_lei_monitor_achado será refeita sem TEXTO_HTML e RASCUNHO (' . count($lista) . ' colunas)';
    else { $leg->exec($sql); $rel['view'] = 'vw_lei_monitor_achado refeita (' . count($lista) . ' colunas, sem os textos)'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
