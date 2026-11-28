<?php
declare(strict_types=1);

/*
 * Diagnóstico (SÓ LEITURA) — 28/11/2026. Na carga 426 da Crown, 1.685.867 linhas do legado viraram 1.331.016 envios: linhas com
 * o mesmo código do legado, o mesmo momento de envio e o mesmo conteúdo contam como um envio só. Este script lê o legado em blocos
 * (índice EMPRESA, CODEMAIL; sem agrupamentos no MySQL, por causa do C: cheio) e separa essas linhas em:
 *   - idênticas: todas as colunas iguais (registro duplicado no legado; nada se perde);
 *   - só a data: sem hora de envio (DATAHORAENVIO vazio), mesmo dia — podem ser envios diferentes no mesmo dia;
 *   - outras diferenças (situação, remetente etc.), com o nome das colunas.
 * Não mostra endereços nem textos: só contagens e alguns códigos do legado como exemplo.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-emails-duplicados.php [--empresa=green_crown]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(0);
ini_set('memory_limit', '1024M');
$empresa = 'green_crown';
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--empresa=')) $empresa = substr($a, 10);
if (!preg_match('/^[A-Za-z0-9_]+$/', $empresa)) exit("empresa inválida\n");
$env = GreenPortalDatabase::env();
$pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
    $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$T = 'green_universal.emails_enviados';
$cols = ['de', 'denome', 'para', 'paranome', 'transacao', 'assunto', 'corpo', 'DATA_ENVIO', 'STATUSENVIO', 'ENVIADO', 'DATAHORAENVIO', 'repeticao'];
$sel = 'CODEMAIL, ' . implode(', ', array_map(static fn($c) => in_array($c, ['DATA_ENVIO', 'DATAHORAENVIO', 'ENVIADO'], true) ? $c : "MD5(CAST($c AS BINARY)) $c", $cols));
$minS = $pdo->prepare("SELECT MIN(CODEMAIL) FROM $T WHERE EMPRESA = ? AND CODEMAIL > ?");
$rngS = $pdo->prepare("SELECT $sel FROM $T WHERE EMPRESA = ? AND CODEMAIL BETWEEN ? AND ?");
$t0 = microtime(true); $ult = 0; $lidas = 0; $prox = 200000;
$r = ['linhas' => 0, 'codigos_repetidos' => 0, 'linhas_a_mais' => ['identicas' => 0, 'mesmo_dia_sem_hora' => 0, 'outras_diferencas' => 0], 'colunas_diferentes' => [], 'exemplos' => []];
while (true) {
    $minS->execute([$empresa, $ult]); $ini = $minS->fetchColumn(); $minS->closeCursor();
    if ($ini === null || $ini === false) break;
    $ini = (int)$ini;
    $rngS->execute([$empresa, $ini, $ini + 1999]); $rows = $rngS->fetchAll(); $rngS->closeCursor();
    $por = [];
    foreach ($rows as $x) { $por[(int)$x['CODEMAIL']][] = $x; $ult = max($ult, (int)$x['CODEMAIL']); }
    $lidas += count($rows);
    foreach ($por as $cod => $g) {
        if (count($g) < 2) continue;
        $r['codigos_repetidos']++;
        $momentos = [];
        foreach ($g as $x) { $h = trim((string)$x['DATAHORAENVIO']); $momentos[$h !== '' && $h >= '1990' ? substr($h, 0, 19) : 'D:' . substr((string)$x['DATA_ENVIO'], 0, 10)][] = $x; }
        foreach ($momentos as $m => $mg) {
            // na 426 o envio é (e-mail = destinatário + assunto + texto, código, momento): só se juntam as linhas com o mesmo conteúdo
            $porConteudo = [];
            foreach ($mg as $x) $porConteudo[$x['para'] . '|' . $x['assunto'] . '|' . $x['corpo']][] = $x;
            foreach ($porConteudo as $cg) {
                for ($i = 1, $n = count($cg); $i < $n; $i++) {
                    $dif = array_keys(array_diff_assoc(array_intersect_key($cg[$i], array_flip($cols)), array_intersect_key($cg[0], array_flip($cols))));
                    $k = str_starts_with($m, 'D:') ? 'mesmo_dia_sem_hora' : ($dif ? 'outras_diferencas' : 'identicas');
                    $r['linhas_a_mais'][$k]++;
                    foreach ($dif as $c) $r['colunas_diferentes'][$c] = ($r['colunas_diferentes'][$c] ?? 0) + 1;
                    if (count($r['exemplos'][$k] ?? []) < 5 && !in_array($cod, $r['exemplos'][$k] ?? [], true)) $r['exemplos'][$k][] = $cod;
                }
            }
        }
    }
    if ($lidas >= $prox) { $prox += 200000; fwrite(STDERR, sprintf("[%s] %d linhas lidas — %.0f s\n", date('H:i:s'), $lidas, microtime(true) - $t0)); }
}
$r['linhas'] = $lidas;
$r['explicacao'] = [
    'identicas' => 'linha repetida no legado com todas as colunas iguais: um envio só (nada se perde)',
    'mesmo_dia_sem_hora' => 'sem hora de envio, mesmo dia e mesmo código: a 426 contou como um envio; podem ter sido envios diferentes no mesmo dia',
    'outras_diferencas' => 'mesmo código, momento e conteúdo, mas remetente, situação, transação ou repetição diferentes (veja colunas_diferentes): a 426 guardou só a primeira',
];
$r['tempo_seg'] = round(microtime(true) - $t0, 1);
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
