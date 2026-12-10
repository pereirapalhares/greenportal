<?php
declare(strict_types=1);

/*
 * Migração 483 (10/12/2026) — Acompanhamento das leis: código do catálogo da norma nova.
 * glegislacao_dbp: lei_monitor_achado.CODIGO_CATALOGO (VARCHAR 20) — obrigatório ao confirmar uma NOVA_NORMA (ex.: LB0444B é o código
 * da Lei 10.406/2002); recria vw_lei_monitor_achado (SELECT * guarda as colunas da criação).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-483-lei-monitor-codigo.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '483', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_achado')) throw new RuntimeException('lei_monitor_achado não existe (aplicar a 481)');
    $tem = in_array('CODIGO_CATALOGO', array_map('strtoupper', MigracaoCrud::colunas($leg, 'lei_monitor_achado')), true);
    if ($tem) $rel['coluna'] = 'CODIGO_CATALOGO já existe';
    elseif ($simular) $rel['coluna'] = 'CODIGO_CATALOGO será criada';
    else { $leg->exec("ALTER TABLE `lei_monitor_achado` ADD COLUMN `CODIGO_CATALOGO` VARCHAR(20) NULL AFTER `CODALTERACAO`"); $rel['coluna'] = 'CODIGO_CATALOGO criada'; }
    if (!$simular) { $leg->exec("CREATE OR REPLACE VIEW `vw_lei_monitor_achado` AS SELECT * FROM `lei_monitor_achado`"); $rel['view'] = 'vw_lei_monitor_achado recriada'; }
    else $rel['view'] = 'vw_lei_monitor_achado será recriada';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
