<?php
declare(strict_types=1);

/*
 * Agente ISO 14001 — liga os alertas-resumo (cria storage/auditor_iso14001/alertas.ok). Decisão do usuário em 17/12/2026, depois de
 * conferir os destinatários da MODELO (Administrador Modelo, Caroline Gazana — consultora de teste — e adminsso). O agente continua
 * desligado nas outras empresas: nelas nada é enviado até o ADMINISTRADOR ligar o agente em Consumo de IA › Agentes de IA.
 * Uso: php scripts\auditor-iso14001-ligar-alertas.php [--simular] [--desligar]
 */
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$desligar = in_array('--desligar', $args, true);
$arq = dirname(__DIR__) . '/storage/auditor_iso14001/alertas.ok';
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'antes' => is_file($arq) ? 'alertas ligados' : 'alertas desligados'];
if ($desligar) {
    if ($simular) $rel['acao'] = is_file($arq) ? 'os alertas serão desligados' : 'nada a fazer';
    elseif (is_file($arq)) { unlink($arq); $rel['acao'] = 'alertas desligados'; } else $rel['acao'] = 'nada a fazer';
} elseif (is_file($arq)) $rel['acao'] = 'nada a fazer (já ligados)';
elseif ($simular) $rel['acao'] = 'os alertas serão ligados';
else { @mkdir(dirname($arq), 0775, true); file_put_contents($arq, date('c') . " alertas ligados (decisão do usuário 17/12/2026)\n"); $rel['acao'] = 'alertas ligados'; }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
