<?php
declare(strict_types=1);

/*
 * Correção (15/12/2026): a limpeza da fila de norma nova (scripts/limpar-fila-nova-norma.php) gravou DECIDIDO_EM em UTC (19:48) em vez
 * da hora de Brasília (16:48), porque o PHP de linha de comando estava sem fuso. Volta 3 horas nos 7 achados dessa limpeza
 * (USUARIO_DECISAO 'Limpeza automática (regras de 15/12/2026)' e DECIDIDO_EM em 15/12/2026 entre 19:00 e 20:59). Pode rodar de novo.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\corrigir-hora-limpeza-fila.php [--simular] > C:\Temp\horafila.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';
date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv, true);
$out = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'quando' => date('Y-m-d H:i:s'), 'achados' => []];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ([3, 18, 1545, 1546, 1584, 1585, 1594] as $id) {
        $a = null; // o filtro pode comparar com LIKE (3 → 30, 31...): confere o código exato aqui
        foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_achado', ['CODACHADO' => $id]) as $x) { $x = array_change_key_case($x, CASE_UPPER); if ((int)$x['CODACHADO'] === $id) $a = $x; }
        if (!$a || (int)$a['CODACHADO'] !== $id) { $out['achados'][] = "#$id não encontrado"; continue; }
        $dec = (string)($a['DECIDIDO_EM'] ?? '');
        if ((string)($a['USUARIO_DECISAO'] ?? '') !== 'Limpeza automática (regras de 15/12/2026)' || !preg_match('/^2026-12-15 (19|20):/', $dec)) { $out['achados'][] = "#$id já certo ou não é da limpeza ($dec)"; continue; }
        $novo = date('Y-m-d H:i:s', strtotime($dec) - 3 * 3600);
        $out['achados'][] = "#$id: $dec → $novo";
        if (!$simular) MigracaoCrud::atualizar($leg, 'lei_monitor_achado', ['CODACHADO' => $id], ['DECIDIDO_EM' => $novo]);
    }
} catch (Throwable $e) { $out['ok'] = false; $out['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
