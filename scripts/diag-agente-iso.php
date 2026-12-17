<?php
declare(strict_types=1);

/*
 * 17/12/2026 — Diagnóstico SÓ DE LEITURA para o Agente Auditor ISO 14001: lista as views de cada área (requisitos/reavaliação,
 * licenças/condicionantes, monitoramento/calibração, treinamentos, documentos, NC/eficácia, fornecedores/homologação, auditoria),
 * com as colunas e o total de linhas, num banco de empresa. Não grava nada.
 * Uso: php scripts\diag-agente-iso.php [--banco=gmodelo_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$banco = 'gmodelo_dbp';
foreach (array_slice($argv ?? [], 1) as $a) if (preg_match('/^--banco=(g[a-z0-9_]+_dbp)$/', $a, $m)) $banco = $m[1];
$rel = ['ok' => true, 'banco' => $banco, 'areas' => []];
$areas = [
    'requisitos' => ['%requisit%', '%situacao_legal%', '%reaval%', '%leis_nao_avaliad%', '%legislacaoxempresa%'],
    'licencas' => ['%licen%', '%condicion%', '%taxa%'],
    'monitoramento' => ['%monitor%', '%medic%', '%calibr%', '%equipament%'],
    'treinamentos' => ['%treinam%'],
    'documentos' => ['%controle%', '%documento%'],
    'nc' => ['%nc\\_%', '%ocorr%', '%eficacia%', '%plano%acao%'],
    'fornecedores' => ['%homolog%', '%fornecedor%'],
    'auditoria' => ['%aud\\_%', '%auditor%'],
    'adm' => ['vw_resp_auto_adm', '%alerta%'],
];
try {
    $pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), $banco, 'GPT');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $views = $pdo->query("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
    $cols = [];
    foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION") as $r) $cols[$r['TABLE_NAME']][] = $r['COLUMN_NAME'];
    foreach ($areas as $area => $pads) {
        $achou = [];
        foreach ($views as $nome => $tipo) {
            if ($tipo !== 'VIEW') continue;
            $ok = false; foreach ($pads as $p) { $re = '/^' . str_replace(['%', '\\_'], ['.*', '_'], preg_quote($p, '/')) . '$/i'; $re = str_replace(['\\.\\*', '\\\\_'], ['.*', '_'], $re); if (preg_match($re, $nome)) { $ok = true; break; } }
            if (!$ok) continue;
            $n = null; try { $n = (int)$pdo->query('SELECT COUNT(*) FROM `' . $nome . '`')->fetchColumn(); } catch (Throwable $e) { $n = 'erro: ' . mb_substr($e->getMessage(), 0, 80); }
            $achou[$nome] = ['linhas' => $n, 'colunas' => implode(',', $cols[$nome] ?? [])];
        }
        ksort($achou);
        $rel['areas'][$area] = $achou;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
