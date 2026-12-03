<?php
declare(strict_types=1);

/*
 * Fase 2 da Sumaré (02/12/2026) — só leituras. Gera a estrutura do gmodelo_dbp com as MESMAS opções do migracao-worker
 * (--no-data --routines --triggers --events --hex-blob, collation da sessão) em storage/diagnostico/gmodelo_estrutura.sql
 * e mostra: as linhas em volta da linha informada (padrão 4052, onde a importação parou na solicitação 12) e as linhas
 * que terminam o objeto (;;) com um comentário antes — o ;; fica dentro do comentário e a importação quebra.
 * A senha vai num arquivo temporário (não aparece na linha de comando) e o arquivo é apagado no fim.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-dump-gmodelo.php [--linha=4052]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$linha = 4052;
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--linha=')) $linha = max(1, (int)substr($a, 8));
$env = GreenPortalDatabase::env();
$dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'diagnostico';
if (!is_dir($dir)) @mkdir($dir, 0770, true);
$saida = $dir . DIRECTORY_SEPARATOR . 'gmodelo_estrutura.sql';
$cnf = $dir . DIRECTORY_SEPARATOR . 'dump_' . bin2hex(random_bytes(6)) . '.cnf';
file_put_contents($cnf, "[client]\nhost=" . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . "\nport=" . ($env['GPT_DB_PORT'] ?? '3306')
    . "\nuser=" . ($env['GPT_DB_USERNAME'] ?? '') . "\npassword=\"" . str_replace('"', '\\"', (string)($env['GPT_DB_PASSWORD'] ?? '')) . "\"\n");
$dump = (string)($env['MYSQLDUMP_PATH'] ?? 'E:\\wamp\\bin\\mysql\\mysql8.4.7\\bin\\mysqldump.exe');
$col = (string)($env['BACKUP_COLLATION'] ?? 'utf8mb4_general_ci');
$cmd = [$dump, '--defaults-extra-file=' . $cnf, '--default-character-set=utf8mb4', "--init-command=SET SESSION collation_connection = '$col'",
    '--no-data', '--routines', '--triggers', '--events', '--hex-blob', '--result-file=' . $saida, 'gmodelo_dbp'];
$rel = ['arquivo' => $saida];
$t = microtime(true);
$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
$cod = proc_close($p);
@unlink($cnf);
$rel['mysqldump'] = 'código ' . $cod . ' em ' . round(microtime(true) - $t) . ' s' . (trim($err) !== '' ? ': ' . mb_substr(trim($err), 0, 400) : '');
if (is_file($saida)) {
    $linhas = file($saida, FILE_IGNORE_NEW_LINES);
    $rel['linhas_no_arquivo'] = count($linhas);
    $ctx = [];
    for ($i = max(1, $linha - 25); $i <= min(count($linhas), $linha + 5); $i++) $ctx[] = str_pad((string)$i, 6, ' ', STR_PAD_LEFT) . ': ' . mb_substr($linhas[$i - 1], 0, 220);
    $rel['em_volta_da_linha_' . $linha] = $ctx;
    // objeto em que a linha está (último CREATE antes dela)
    for ($i = $linha - 1; $i >= 0; $i--) if (preg_match('/CREATE\b.*?\b(TRIGGER|PROCEDURE|FUNCTION|EVENT|VIEW|TABLE)\b\s*`?([A-Za-z0-9_]+)`?/i', $linhas[$i], $m)) { $rel['objeto_da_linha'] = $m[1] . ' ' . $m[2] . ' (linha ' . ($i + 1) . ')'; break; }
    // linhas que fecham o objeto (;;) com comentário antes
    $susp = [];
    foreach ($linhas as $n => $l) if (preg_match('/;;\s*$/', $l) && preg_match('/(--\s|#)/', $l)) $susp[] = ($n + 1) . ': ' . mb_substr($l, 0, 200);
    $rel['fim_de_objeto_com_comentario'] = $susp;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
