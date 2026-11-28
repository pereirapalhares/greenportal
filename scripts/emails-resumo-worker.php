<?php
declare(strict_types=1);

/*
 * Resumo diário de e-mails (migração 428.5) — Administração › Regras de e-mail.
 * Agendador do Windows: \GreenSolutions\GreenPortal-EmailsResumo, todo dia às 06:47, como SYSTEM (scripts\criar-agendamento-emails-resumo.ps1).
 * Em cada empresa com a migração 428.5: junta os avisos das regras ligadas em um e-mail por pessoa (classes/EmailsResumo.php).
 * Enquanto o servidor de e-mail (SMTP) não estiver configurado, roda em SIMULAÇÃO: nada é enviado; o resumo fica na Caixa de e-mails
 * com a situação "Simulado" (módulo "Resumo diário"), para conferência. Roda uma vez por dia por empresa (a segunda chamada do dia
 * não faz nada, a não ser com --forcar).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\emails-resumo-worker.php [--banco=gcrown_dbp] [--simular] [--forcar]
 *      [--usuario=123 --banco=...]  só mostra o resumo de uma pessoa (texto), sem gravar nada
 */

date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmailsResumo.php';
set_time_limit(0);

$args = $argv ?? [];
$opc = ['simular' => in_array('--simular', $args, true), 'forcar' => in_array('--forcar', $args, true)];
$soBanco = null;
foreach ($args as $a) {
    if (preg_match('/^--banco=(g[a-z0-9_]+_dbp)$/i', $a, $m)) $soBanco = $m[1];
    if (str_starts_with($a, '--usuario=')) {
        if (!preg_match('/^--usuario=(\d+)$/', $a, $m) || (int)$m[1] < 1) exit("--usuario precisa do código numérico do usuário (ex.: --usuario=123)\n");
        $opc['usuario'] = (int)$m[1];
    }
    if (str_starts_with($a, '--') && !preg_match('/^--(banco=|usuario=|simular$|forcar$)/', $a)) exit("opção desconhecida: $a\n");
}
if (!empty($opc['usuario']) && $soBanco === null) exit("--usuario precisa de --banco\n");
$env = GreenPortalDatabase::env();
$universal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$saida = ['servico' => 'emails-resumo', 'inicio' => date('c'), 'bancos' => []];

$runtime = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime';
if (!is_dir($runtime)) @mkdir($runtime, 0770, true);
$trava = fopen($runtime . DIRECTORY_SEPARATOR . 'green-emails-resumo.lock', 'c');
if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) exit(0);

try {
    $is = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    $s = $is->query("SELECT ROUTINE_SCHEMA FROM information_schema.ROUTINES WHERE ROUTINE_NAME = 'sp_email_regra_previa_sim' AND ROUTINE_SCHEMA LIKE 'g%\\_dbp' ORDER BY ROUTINE_SCHEMA");
    $bancos = array_values(array_filter($s->fetchAll(PDO::FETCH_COLUMN), static fn($b) => $b !== $universal && preg_match('/^g[a-z0-9_]+_dbp$/i', (string)$b) && ($soBanco === null || strcasecmp($b, $soBanco) === 0)));
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); }

foreach ($bancos as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $r = EmailsResumo::executar($pdo, $banco, $env, $opc);
        if (isset($r['amostra'])) {   // --usuario: mostra o texto do e-mail (sem o HTML)
            echo "Para: {$r['amostra']['para']}\nAssunto: {$r['amostra']['assunto']}\n\n{$r['amostra']['texto']}\n";
            unset($r['amostra']);
        }
        $saida['bancos'][$banco] = $r;
    } catch (Throwable $e) { $saida['bancos'][$banco] = ['status' => 'ERRO', 'erro' => mb_substr($e->getMessage(), 0, 500)]; }
}
$saida['fim'] = date('c');
$json = json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
@file_put_contents(dirname(__DIR__) . '/storage/logs/emails-resumo.log', '[' . date('Y-m-d H:i:s') . '] ' . json_encode(array_map(static fn($b) => array_diff_key($b, ['por_regra' => 1]), $saida['bancos']), JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND);
echo $json, PHP_EOL;
