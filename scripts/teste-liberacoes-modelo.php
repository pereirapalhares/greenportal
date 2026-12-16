<?php
declare(strict_types=1);

/*
 * TESTE (15/12/2026): liga ou desliga as 3 ações críticas no MODELO, com o admin (codusuario 1) como aprovador, para testar
 * Segurança › Liberações com a Carol (ADM DA EMPRESA) sem precisar entrar como admin no mesmo navegador.
 * Só roda no banco do MODELO. Gravação por sp_crud_insert/update (AcaoCritica::salvarConfig).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\teste-liberacoes-modelo.php --ligar|--desligar [--simular] > C:\Temp\tlib.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/AcaoCritica.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$ligar = in_array('--ligar', $args, true); $desligar = in_array('--desligar', $args, true);
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'banco' => 'gmodelo_dbp'];
try {
    if ($ligar === $desligar) throw new RuntimeException('Use --ligar ou --desligar.');
    $p = GreenPortalDatabase::connect(GreenPortalDatabase::env(), 'gmodelo_dbp', 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!AcaoCritica::instalada($p)) throw new RuntimeException('Migração 514 não aplicada no MODELO.');
    $antes = AcaoCritica::config($p);
    $rel['antes'] = array_map(static fn($c) => ['ativo' => $c['ativo'], 'aprovador' => $c['aprovador']], $antes);
    foreach (array_keys(AcaoCritica::ACOES) as $a) if (!$simular) AcaoCritica::salvarConfig($p, $a, $ligar, $ligar ? 1 : $antes[$a]['aprovador'], 'teste-liberacoes-modelo.php');
    $rel['depois'] = $simular ? 'todas ' . ($ligar ? 'ligadas, aprovador codusuario 1' : 'desligadas') : array_map(static fn($c) => ['ativo' => $c['ativo'], 'aprovador' => $c['aprovador']], AcaoCritica::config($p));
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
