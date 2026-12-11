<?php
declare(strict_types=1);
/* Diagnóstico SOMENTE LEITURA (11/12/2026): mede onde a tela Acompanhamento das leis gasta tempo.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-lei-monitor-tempo.php > C:\Temp\lmt.json */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/LegislacaoEmpresas.php';
set_time_limit(0); ini_set('memory_limit', '2048M');
$t = microtime(true); $lap = static function () use (&$t): float { $n = microtime(true); $d = round($n - $t, 2); $t = $n; return $d; };
$env = GreenPortalDatabase::env();
$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$r = ['conexao' => $lap()];
$ach = MigracaoCrud::selecionar($leg, 'vw_lei_monitor_achado'); $r['achados'] = count($ach); $r['ler_achados_s'] = $lap();
$bytes = 0; foreach ($ach as $a) foreach ($a as $v) $bytes += strlen((string)$v); $r['achados_bytes'] = $bytes;
$idx = MigracaoCrud::selecionar($leg, 'vw_lei_monitor_indice'); $r['indice'] = count($idx); $r['ler_indice_s'] = $lap();
$leis = []; foreach ($ach as $a) { $a = array_change_key_case($a, CASE_UPPER); if ((int)($a['CODLEGISLACAO'] ?? 0) > 0 && ($a['SITUACAO'] ?? '') !== 'CONFIRMADO') $leis[(int)$a['CODLEGISLACAO']] = true; }
$r['leis_distintas_dou'] = count($leis);
$mig = LegislacaoEmpresas::migradas(); $r['empresas_migradas'] = count($mig); $r['migradas_s'] = $lap();
$amostra = array_slice(array_keys($leis), 0, 3);
foreach ($amostra as $lei) {
    foreach ($mig as $cod => $e) { try { $pdo = LegislacaoEmpresas::pdo((int)$cod); LegislacaoEmpresas::ler($pdo, 'legislacaoxempresa', ['CODLEGISLACAO' => $lei]); } catch (Throwable) {} }
}
$r['uso_3_leis_s'] = $lap();
$r['uso_estimado_todas_s'] = $amostra ? round($r['uso_3_leis_s'] / count($amostra) * count($leis), 1) : 0;
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
