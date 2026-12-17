<?php
declare(strict_types=1);

/*
 * Liga/desliga os agentes auditores numa empresa e define se ela recebe os alertas-resumo (17/12/2026, lg851).
 * O liga/desliga é o mesmo do quadro Agentes de IA (ia_config AGENTES_DESLIGADOS, gravado como ADMINISTRADOR).
 * O alerta por empresa fica em storage/auditor_iso14001/alertas_bancos.json (lido por scripts/auditor-iso14001.php).
 * Uso: php scripts\auditor-agentes-ligar.php --banco=gcrown_dbp --agentes=ISO,HOM [--desligar] [--sem-alerta|--com-alerta] [--excluir=1,2] [--simular]
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/AuditorIso14001.php';
require_once dirname(__DIR__) . '/classes/AuditorHomologacao.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$desligar = in_array('--desligar', $args, true);
$banco = ''; $ags = ['ISO', 'HOM']; $excluir = null; $alerta = null;
foreach ($args as $a) {
    if (preg_match('/^--banco=(g[a-z0-9_]+_dbp)$/', $a, $m)) $banco = $m[1];
    if (preg_match('/^--agentes=([A-Z,]+)$/i', $a, $m)) $ags = array_filter(array_map('strtoupper', explode(',', $m[1])));
    if (preg_match('/^--excluir=([0-9,]*)$/', $a, $m)) $excluir = array_values(array_filter(array_map('intval', explode(',', $m[1]))));
    if ($a === '--sem-alerta') $alerta = false;
    if ($a === '--com-alerta') $alerta = true;
}
$TIPOS = ['ISO' => AuditorIso14001::TIPO, 'HOM' => AuditorHomologacao::TIPO];
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'banco' => $banco];
try {
    if ($banco === '') throw new RuntimeException('informe --banco=');
    foreach ($ags as $x) if (!isset($TIPOS[$x])) throw new RuntimeException('agente desconhecido: ' . $x . ' (use ISO, HOM)');
    $pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), $banco, 'GPT');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cfg = IaConfiguracao::ler($pdo);
    if (!$cfg['INSTALADA']) throw new RuntimeException('a empresa não tem ia_config (migração 435)');
    $antes = $cfg['AGENTES_DESLIGADOS']; $off = $antes;
    foreach ($ags as $x) { $t = $TIPOS[$x]; $off = $desligar ? array_values(array_unique(array_merge($off, [$t]))) : array_values(array_diff($off, [$t])); }
    sort($off);
    foreach ($TIPOS as $x => $t) $rel['agentes'][$x] = (in_array($t, $antes, true) ? 'desligado' : 'ligado') . ' → ' . (in_array($t, $off, true) ? 'desligado' : 'ligado');
    if ($off !== $antes && !$simular) IaConfiguracao::salvar($pdo, 'AGENTES_DESLIGADOS', implode(',', $off), ($desligar ? 'Agentes auditores desligados' : 'Agentes auditores ligados') . ' a pedido do usuário (17/12/2026)', 1, 'ADMINISTRADOR (implantação)');

    $arq = dirname(__DIR__) . '/storage/auditor_iso14001/alertas_bancos.json';
    $j = is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : [];
    $e = is_array($j[$banco] ?? null) ? $j[$banco] : [];
    if ($alerta !== null) $e['alertas'] = $alerta;
    if ($excluir !== null) $e['excluir'] = $excluir;
    if ($alerta !== null || $excluir !== null) { $e['alterado_em'] = date('c'); $j[$banco] = $e; if (!$simular) { @mkdir(dirname($arq), 0775, true); file_put_contents($arq, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); } }
    $rel['alertas_empresa'] = ['alertas' => ($e['alertas'] ?? true) ? 'ligados' : 'desligados', 'excluir' => $e['excluir'] ?? []];
    $rel['alertas_geral'] = is_file(dirname(__DIR__) . '/storage/auditor_iso14001/alertas.ok') ? 'ligados' : 'desligados';
} catch (Throwable $ex) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $ex->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
