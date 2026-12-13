<?php
declare(strict_types=1);

/*
 * Acompanhamento das leis ESTADUAIS (13/12/2026) — SP pelos dados abertos da ALESP e PR pelo Sistema Estadual de Legislação.
 * Detalhes em classes/LeiMonitorEstadual.php. Também é chamado pelo serviço diário LEI_MONITOR (scripts/lei-monitor-worker.php),
 * para as fontes estaduais ATIVAS na tela Fontes de acompanhamento das leis.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\lei-monitor-estadual.php [--simular] [--fontes=DOE_SP,DOE_PR] [--dias=N] [--forcar-inativa] [--amostra]
 *   --simular        lê e mostra o que acharia, sem gravar (use primeiro)
 *   --fontes         só estas fontes (padrão: todas as ativas com leitor estadual)
 *   --dias=N         atos dos últimos N dias (padrão: DIAS_LEITURA da fonte ou 7; máx. 60)
 *   --forcar-inativa roda mesmo com a fonte inativa (teste antes de ativar)
 *   --amostra        SP: mostra o 1º registro cru do XML da ALESP (confere os nomes dos campos) e sai
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';

date_default_timezone_set('America/Sao_Paulo');
@set_time_limit(0);
ini_set('memory_limit', '1024M');
$op = ['simular' => false, 'fontes' => [], 'dias' => 0, 'forcar' => false, 'amostra' => false];
foreach (array_slice($argv ?? [], 1) as $a) {
    if ($a === '--simular') $op['simular'] = true;
    elseif ($a === '--forcar-inativa') $op['forcar'] = true;
    elseif ($a === '--amostra') { $op['amostra'] = true; $op['simular'] = true; }
    elseif (preg_match('/^--dias=(\d+)$/', $a, $m)) $op['dias'] = max(1, min(60, (int)$m[1]));
    elseif (preg_match('/^--fontes=([A-Z0-9_,]+)$/', $a, $m)) $op['fontes'] = array_values(array_filter(explode(',', $m[1])));
}
$t0 = microtime(true);
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'modo' => $op['simular'] ? 'SIMULACAO' : 'GRAVAR'];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_achado')) throw new RuntimeException('Rode antes a migração 481 (lei_monitor_achado não existe).');
    $temas = json_decode((string)@file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) ?: [];
    $est = new LeiMonitorEstadual($leg, $env, dirname(__DIR__) . '/storage/lei_monitor/estadual', $op['simular'], $temas);
    $rel += $est->executar($op['fontes'], $op['dias'], $op['forcar'], $op['amostra']);
    foreach ($rel['fontes'] ?? [] as $f) if (is_array($f) && ($f['situacao'] ?? '') === 'ERRO') $rel['ok'] = false;
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
