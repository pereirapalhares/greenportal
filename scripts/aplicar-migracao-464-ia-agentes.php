<?php
declare(strict_types=1);

/*
 * Migração 464 (08/12/2026): ligar e desligar cada agente de IA por empresa (pedido do Ricardo, reunião de 07/12).
 * Nova chave AGENTES_DESLIGADOS em ia_config (migração 435): tipos do taxímetro separados por vírgula; vazio = todos ligados.
 * Regrava, a partir de database/435_ia_config_plano_semana.sql (já com a 464), só: o INSERT IGNORE das chaves, a view
 * vw_ia_config (coluna AGENTES_DESLIGADOS) e a procedure sp_ia_config_salvar (aceita e valida a chave nova). Nenhum dado muda
 * (a chave entra vazia = todos ligados). Bancos sem a 435 ficam de fora (avisados).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-464-ia-agentes.php [--simular] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/435_ia_config_plano_semana.sql'));
if (!str_contains($sql, "'AGENTES_DESLIGADOS'")) { fwrite(STDERR, "435_ia_config_plano_semana.sql não está na versão da 464.\n"); exit(1); }
$blocos = array_values(array_filter(array_map('trim', preg_split('/^-- @@\s*$/m', $sql) ?: []), static function (string $b): bool {
    return str_contains($b, 'INSERT IGNORE INTO `ia_config`') || str_contains($b, 'VIEW `vw_ia_config` AS')
        || str_contains($b, 'DROP PROCEDURE IF EXISTS `sp_ia_config_salvar`') || str_contains($b, 'CREATE PROCEDURE `sp_ia_config_salvar`');
}));
if (count($blocos) !== 4) { fwrite(STDERR, 'Esperados 4 blocos da 435, achados ' . count($blocos) . ".\n"); exit(1); }

$rel = ['ok' => true, 'migracao' => '464', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        if (!$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_config'")->fetchColumn()) {
            $rel['bancos'][$banco] = ['ignorado' => 'sem a migração 435 (ia_config)']; continue;
        }
        $tem = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_ia_config' AND COLUMN_NAME = 'AGENTES_DESLIGADOS'")->fetchColumn();
        $info['antes'] = $tem ? 'já tem a coluna AGENTES_DESLIGADOS (regrava igual)' : 'sem a coluna AGENTES_DESLIGADOS';
        if ($simular) { $info['faria'] = 'INSERT IGNORE da chave (vazia = todos ligados), view vw_ia_config e procedure sp_ia_config_salvar'; }
        else {
            foreach ($blocos as $b) {
                $cmd = trim((string)preg_replace('/^\s*--.*$/m', '', $b));
                if ($cmd !== '') $pdo->exec($cmd);
            }
            $r = $pdo->query('SELECT AGENTES_DESLIGADOS FROM vw_ia_config')->fetchColumn();
            $info['depois'] = 'AGENTES_DESLIGADOS = "' . (string)$r . '"';
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
