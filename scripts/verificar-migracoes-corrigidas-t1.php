<?php
declare(strict_types=1);

/*
 * Verificação SÓ DE LEITURA (08/12/2026, Tarefa 1 do relatório de alinhamento dos bancos).
 * Confirma que as migrações corrigidas no código recriariam os objetos IGUAIS aos que já estão nos bancos
 * (os bancos foram corrigidos antes, pelos scripts de C:\Temp). Nada é gravado: só SELECT e information_schema.
 *
 *   vw_homologacao_pendencias_fornecedor_externo  database/296  (COLLATE explícito)       -> mesmas linhas e conteúdo
 *   vw_medicao_monitoramento_*_grid (3 views)       database/157..159 (sem USE fixo)        -> mesmas linhas e conteúdo
 *   getNCPendentes                                  database/108  (sem nome de banco)       -> mesmo corpo da procedure
 *   (vw_fornecedor_ranking_calculo: scripts\aplicar-migracao-289-ranking-fornecedores.php --simular)
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\verificar-migracoes-corrigidas-t1.php [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$soBanco = null;
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8);
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$dir = dirname(__DIR__) . '/database/';

// ------------------------------------------------------------------ definições tiradas dos arquivos corrigidos
$ler = static fn(string $f): string => str_replace("\r\n", "\n", (string)file_get_contents($dir . $f));
$corpoView = static function (string $sql, string $view): ?string {
    if (!preg_match('/CREATE OR REPLACE VIEW `' . preg_quote($view, '/') . '` AS\n(.*?)(?:;\s*$|\n-- @@)/ms', $sql, $m)) return null;
    return rtrim(trim($m[1]), ';');
};
$views = [
    'vw_homologacao_pendencias_fornecedor_externo' => [$corpoView($ler('296_fornecedores_desativados_externo.sql'), 'vw_homologacao_pendencias_fornecedor_externo'), 'utf8mb4_0900_ai_ci'],
    'vw_medicao_monitoramento_equipamentos_grid' => [$corpoView($ler('157_crud_medicao_monitoramento_equipamentos.sql'), 'vw_medicao_monitoramento_equipamentos_grid'), 'utf8mb4_0900_ai_ci'],
    'vw_medicao_monitoramento_medicoes_grid' => [$corpoView($ler('158_crud_medicao_monitoramento_medicoes.sql'), 'vw_medicao_monitoramento_medicoes_grid'), 'utf8mb4_0900_ai_ci'],
    'vw_medicao_monitoramento_controle_calibracao_grid' => [$corpoView($ler('159_crud_medicao_monitoramento_calibracao.sql'), 'vw_medicao_monitoramento_controle_calibracao_grid'), 'utf8mb4_0900_ai_ci'],
];
$normalizar = static fn(string $s): string => strtolower((string)preg_replace('/[\s`]+/', '', $s));
$sql108 = $ler('108_corrigir_getNCPendentes.sql');
$proc108 = preg_match('/CREATE PROCEDURE `getNCPendentes`.*?\n(BEGIN\n.*?\nEND)\$\$/s', $sql108, $m) ? $normalizar($m[1]) : null;

$relatorio = ['ok' => true, 'modo' => 'SO_LEITURA', 'arquivos' => [], 'bancos' => []];
foreach ($views as $v => [$corpo]) $relatorio['arquivos'][$v] = $corpo === null ? 'definição NÃO encontrada no arquivo' : 'ok';
$relatorio['arquivos']['getNCPendentes'] = $proc108 === null ? 'definição NÃO encontrada no arquivo' : 'ok';
foreach ($relatorio['arquivos'] as $st) if ($st !== 'ok') $relatorio['ok'] = false;

// ------------------------------------------------------------------ bancos de empresa (mesma regra das migrações 289/290)
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE '%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY TABLE_SCHEMA")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && !str_ends_with((string)$b, '_seguranca_dbp')
    && preg_match('/^g[a-z0-9_]+_dbp$/', (string)$b) && ($soBanco === null || $b === $soBanco)));

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $collConexao = (string)$pdo->query('SELECT @@collation_connection')->fetchColumn();
        foreach ($views as $v => [$corpo, $coll]) {
            if ($corpo === null) continue;
            $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($v) . " ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
            if (!$cols) { $info[$v] = 'view não existe neste banco'; $relatorio['ok'] = false; continue; }
            $lista = implode(', ', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $cols));
            $assin = static fn(string $from): array => $pdo->query("SELECT COUNT(*) AS linhas, COALESCE(SUM(CRC32(CONCAT_WS('|', $lista))), 0) AS soma FROM $from z")->fetch(PDO::FETCH_ASSOC);
            try {
                $pdo->exec('SET NAMES utf8mb4 COLLATE ' . $coll);
                $nova = $assin("($corpo)");
                $atual = $assin('`' . $v . '`');
                $igual = $nova == $atual;
                $info[$v] = $igual ? ['igual' => true, 'linhas' => (int)$atual['linhas']] : ['igual' => false, 'arquivo' => $nova, 'banco' => $atual];
                if (!$igual) $relatorio['ok'] = false;
            } catch (Throwable $e) { $info[$v] = ['erro' => $e->getMessage()]; $relatorio['ok'] = false; }
            finally { $pdo->exec('SET NAMES utf8mb4 COLLATE ' . $collConexao); }
        }
        if ($proc108 !== null) {
            $st = $pdo->prepare("SELECT ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ROUTINE_NAME = 'getNCPendentes'");
            $st->execute();
            $def = $st->fetchColumn();
            if ($def === false) { $info['getNCPendentes'] = 'procedure não existe neste banco'; $relatorio['ok'] = false; }
            else {
                $igual = $normalizar((string)$def) === $proc108;
                $info['getNCPendentes'] = ['igual' => $igual, 'cita_outro_banco' => (bool)preg_match('/g[a-z0-9]+_dbp`?\./i', (string)$def)];
                if (!$igual) $relatorio['ok'] = false;
            }
        }
    } catch (Throwable $e) { $relatorio['ok'] = false; $info['erro'] = $e->getMessage(); }
    $relatorio['bancos'][$banco] = $info;
}
echo json_encode($relatorio, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($relatorio['ok'] ? 0 : 1);
