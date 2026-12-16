<?php
declare(strict_types=1);

/*
 * Implantação por lotes (15/12/2026, pedido do usuário: "incluir nos scripts tudo que for necessário para agilizar as implementações").
 * Um comando só roda, em ordem, todos os lotes ainda não aplicados de scripts/implantacao/lgNNN.json e grava UM arquivo de resultado.
 *
 * Cada passo do lote:
 *   "grava": true  → roda com --simular; se a simulação vier sem erro, roda de novo para aplicar (a regra de sempre: simular, conferir,
 *                    aplicar — a conferência "sem ERRO" é feita aqui; as duas saídas ficam no resultado).
 *   "opcional": true → se falhar, fica registrado ("FALHOU (opcional)") mas não segura a fila: o lote termina OK_COM_AVISO e os
 *                      seguintes rodam (16/12/2026: diagnóstico de site fora do ar travava os lotes depois dele).
 *   "pausar": true → só simula (para decisões que o usuário precisa ver antes, como exclusões e DROP: a aplicação vem num lote seguinte).
 *   "grava": false → passo só de leitura (diagnóstico, simulação de leitor): roda uma vez.
 *   "tipo": "lint" → confere a sintaxe (php -l) dos arquivos listados.
 * Para no primeiro erro (nada dos passos seguintes roda). Os filhos rodam com o fuso America/Sao_Paulo e 1 GB de memória.
 * Histórico em storage/implantacao/historico.json (lote aplicado não roda de novo sem --de-novo); cópia de cada resultado em
 * storage/implantacao/<lote>_<data>.json. O resultado é gravado em UTF-8 pelo próprio script (sem o problema de acentos do ">" do PowerShell).
 *
 * Uso:  E:\wamp\bin\php\php8.4.15\php.exe scripts\implantar.php
 *       opções: --lote=lg807 (só esse) · --simular (simula todos os passos, não grava nada) · --de-novo (roda lote já aplicado)
 *               --listar (mostra os lotes e a situação) · --saida=C:\Temp\implantar.json (padrão)
 */

date_default_timezone_set('America/Sao_Paulo');
set_time_limit(0);
$raiz = dirname(__DIR__);
$op = ['lote' => '', 'simular' => false, 'de-novo' => false, 'listar' => false, 'saida' => (is_dir('C:\\Temp') ? 'C:\\Temp\\implantar.json' : $raiz . '/storage/implantacao/ultimo.json')];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--(lote|saida)=(.+)$/', $a, $m)) $op[$m[1]] = $m[2];
    elseif (in_array($a, ['--simular', '--de-novo', '--listar'], true)) $op[substr($a, 2)] = true;
}
$dirHist = $raiz . '/storage/implantacao';
if (!is_dir($dirHist)) mkdir($dirHist, 0775, true);
$arqHist = $dirHist . '/historico.json';
$hist = is_file($arqHist) ? (json_decode((string)file_get_contents($arqHist), true) ?: []) : [];
$lotes = glob($raiz . '/scripts/implantacao/lg*.json') ?: [];
natsort($lotes);

$temErro = static function ($v) use (&$temErro): bool {
    if (is_string($v)) return str_starts_with(ltrim($v), 'ERRO');
    if (!is_array($v)) return false;
    foreach ($v as $k => $x) {
        if ($k === 'erro' && $x !== null && $x !== '' && $x !== [] && $x !== false) return true;
        if ($k === 'ok' && $x === false) return true;
        if ($temErro($x)) return true;
    }
    return false;
};
$rodar = static function (array $cmd, int $tempoMax) use ($raiz, $dirHist): array {
    // saída dos filhos em arquivos: no Windows os pipes não aceitam leitura sem bloqueio (risco de travar com muita saída)
    $t = microtime(true); $fo = tempnam($dirHist, 'out'); $fe = tempnam($dirHist, 'err');
    $p = proc_open($cmd, [1 => ['file', $fo, 'w'], 2 => ['file', $fe, 'w']], $pipes, $raiz);
    if (!is_resource($p)) return ['codigo' => -1, 'saida' => '', 'erros' => 'não iniciou', 'segundos' => 0];
    $estourou = false;
    while (true) {
        $st = proc_get_status($p);
        if (!$st['running']) { $cod = (int)$st['exitcode']; break; }
        if (microtime(true) - $t > $tempoMax) { $estourou = true; proc_terminate($p); $cod = -2; break; }
        usleep(200000);
    }
    proc_close($p);
    $out = (string)file_get_contents($fo); $err = (string)file_get_contents($fe); @unlink($fo); @unlink($fe);
    return ['codigo' => $cod, 'saida' => $out, 'erros' => trim($err) . ($estourou ? " (passou de {$tempoMax} s e foi encerrado)" : ''), 'segundos' => round(microtime(true) - $t, 1)];
};
$json = static function (string $s): ?array {
    $i = strpos($s, '{'); if ($i === false) return null;
    $j = json_decode(substr($s, $i), true);
    return is_array($j) ? $j : null;
};
$php = [PHP_BINARY, '-d', 'date.timezone=America/Sao_Paulo', '-d', 'memory_limit=1024M'];

$res = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'modo' => $op['simular'] ? 'SIMULACAO' : 'APLICAR', 'lotes' => []];
if ($op['listar']) {
    foreach ($lotes as $f) { $n = basename($f, '.json'); $res['lotes'][$n] = $hist[$n] ?? 'pendente'; }
} else {
    foreach ($lotes as $f) {
        $nome = basename($f, '.json');
        if ($op['lote'] !== '' && $nome !== $op['lote']) continue;
        if ($op['lote'] === '' && !$op['de-novo'] && in_array($hist[$nome]['situacao'] ?? '', ['OK', 'OK_COM_PAUSA', 'OK_COM_AVISO'], true)) continue;
        $man = json_decode((string)file_get_contents($f), true);
        $L = ['descricao' => $man['descricao'] ?? '', 'situacao' => 'OK', 'passos' => []];
        if (!is_array($man) || !is_array($man['passos'] ?? null)) { $L['situacao'] = 'FALHOU'; $L['erro'] = 'ERRO: manifesto inválido'; }
        else foreach ($man['passos'] as $p) {
            $P = ['id' => $p['id'] ?? '?', 'titulo' => $p['titulo'] ?? ''];
            $tempo = (int)($p['tempo_max'] ?? 1800);
            if (($p['tipo'] ?? '') === 'lint') {
                $P['lint'] = [];
                foreach ((array)($p['arquivos'] ?? []) as $arq) {
                    $r = $rodar([PHP_BINARY, '-l', $raiz . '/' . $arq], 60);
                    $ok = $r['codigo'] === 0; $P['lint'][$arq] = $ok ? 'OK' : 'ERRO: ' . trim($r['saida'] . ' ' . $r['erros']);
                    if (!$ok) $P['situacao'] = 'FALHOU';
                }
                $P['situacao'] ??= 'OK';
            } else {
                $script = (string)($p['script'] ?? '');
                if (!preg_match('#^scripts/[A-Za-z0-9._/-]+\.php$#', $script) || str_contains($script, '..') || !is_file($raiz . '/' . $script)) { $P['situacao'] = 'FALHOU'; $P['erro'] = "ERRO: script inválido ou ausente: $script"; }
                else {
                    $args = array_values(array_map('strval', (array)($p['args'] ?? [])));
                    $base = array_merge($php, [$raiz . '/' . $script], $args);
                    $etapas = !($p['grava'] ?? false) ? ['execucao' => $base]
                        : (($op['simular'] || ($p['pausar'] ?? false)) ? ['simulacao' => array_merge($base, ['--simular'])] : ['simulacao' => array_merge($base, ['--simular']), 'aplicacao' => $base]);
                    $P['situacao'] = 'OK';
                    foreach ($etapas as $etapa => $cmd) {
                        $r = $rodar($cmd, $tempo); $j = $json($r['saida']);
                        $P[$etapa] = $j ?? ['saida_nao_json' => mb_substr($r['saida'], 0, 4000)];
                        $P[$etapa . '_segundos'] = $r['segundos'];
                        if ($r['erros'] !== '') $P[$etapa . '_mensagens'] = mb_substr($r['erros'], 0, 4000);
                        if ($j === null || $r['codigo'] !== 0 || $temErro($j)) { $P['situacao'] = 'FALHOU'; $P['erro'] = "ERRO na $etapa (código {$r['codigo']})"; break; }
                    }
                    if ($P['situacao'] === 'OK' && ($p['grava'] ?? false) && !$op['simular'] && ($p['pausar'] ?? false)) $P['situacao'] = 'PAUSADO (só simulado; a aplicação vem num lote seguinte)';
                }
            }
            if ($P['situacao'] === 'FALHOU' && ($p['opcional'] ?? false)) {
                $P['situacao'] = 'FALHOU (opcional)';
                if (isset($P['erro'])) { $P['aviso'] = 'AVISO: ' . preg_replace('/^ERRO:?\s*/u', '', (string)$P['erro']); unset($P['erro']); }
                foreach (['execucao', 'simulacao', 'aplicacao'] as $e) if (is_array($P[$e] ?? null) && isset($P[$e]['erro'])) { $P[$e]['falha'] = $P[$e]['erro']; unset($P[$e]['erro']); }
                if (is_array($P['execucao']['robots'] ?? null) && isset($P['execucao']['robots']['erro'])) { $P['execucao']['robots']['falha'] = $P['execucao']['robots']['erro']; unset($P['execucao']['robots']['erro']); }
                if ($L['situacao'] === 'OK') $L['situacao'] = 'OK_COM_AVISO';
            }
            $L['passos'][] = $P;
            if ($P['situacao'] === 'FALHOU') { $L['situacao'] = 'FALHOU'; break; }
            if (str_starts_with($P['situacao'], 'PAUSADO')) $L['situacao'] = 'OK_COM_PAUSA';
        }
        $res['lotes'][$nome] = $L;
        if (!$op['simular']) { $hist[$nome] = ['situacao' => $L['situacao'], 'quando' => date('Y-m-d H:i:s')]; file_put_contents($arqHist, json_encode($hist, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); }
        if ($L['situacao'] === 'FALHOU') { $res['ok'] = false; break; }
    }
    if (!$res['lotes']) $res['mensagem'] = 'Nenhum lote pendente.';
}
$texto = json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
@mkdir(dirname($op['saida']), 0775, true);
file_put_contents($op['saida'], $texto);
if (!$op['listar']) file_put_contents($dirHist . '/' . (array_key_last($res['lotes']) ?? 'nada') . '_' . date('Ymd_His') . '.json', $texto);
echo ($res['ok'] ? 'OK' : 'FALHOU') . ' - ' . implode(', ', array_map(static fn($k, $v) => $k . ': ' . (is_array($v) ? ($v['situacao'] ?? '') : $v), array_keys($res['lotes']), $res['lotes'])) . PHP_EOL . 'Resultado: ' . $op['saida'] . PHP_EOL;
exit($res['ok'] ? 0 : 1);
