<?php
declare(strict_types=1);

/*
 * Serviço de PREPARO de PDFs do visualizador único (migração 438, entrega 1 — documentos grandes; requisitos v1.5, PERF-01).
 * Roda SÓ pelo Agendador de Tarefas do Windows, pelo orquestrador (serviço VISUALIZADOR_PREPARO, trilha 2, a cada minuto).
 * A API do GED (principal/api/gestao_arquivos.php action=indice_estado) apenas pede o preparo na fila do banco universal
 * (visualizador_preparo); este serviço pega os pedidos e, UMA vez por revisão do PDF, gera em
 * storage/runtime/visualizador/indice/<chave>/: tamanho de cada página, texto de cada página para a busca no servidor e
 * miniaturas (Python + pypdfium2: scripts/visualizador_indice.py). O documento em si nunca é alterado.
 * Cada execução atende a fila por até ~50 segundos (um PDF grande pode passar disso: o tempo máximo é por PDF) e termina;
 * trava em storage/runtime/green-visualizador-preparo.lock (uma execução por vez). Índices sem acesso há 60 dias são apagados.
 * Idempotente: o resultado é gravado em <chave>.parcial e só vira <chave> no fim; interrompido, recomeça na próxima execução.
 *
 * Programas: GREEN_PYTHON (padrão E:\Python37\python.exe) com pypdfium2 (e Pillow para as miniaturas):
 *   E:\Python37\python.exe -m pip install pypdfium2
 *
 * Uso:
 *   php scripts\visualizador-preparo-worker.php                     atende a fila (o que o orquestrador executa)
 *   php scripts\visualizador-preparo-worker.php --diagnostico       confere Python, pypdfium2, Pillow, cache e fila
 *   php scripts\visualizador-preparo-worker.php --testar="C:\pasta\grande.pdf"   prepara um PDF sem a fila e mostra o tempo
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/VisualizadorIndice.php';

const VP_TEMPO_EXECUCAO = 50;            // segundos pegando pedidos novos por execução
const VP_TEMPO_PDF = 900;                // tempo máximo de preparo de um PDF
const VP_LIMITE_ARQUIVO = 400 * 1048576; // PDFs maiores não são preparados (o visualizador abre por faixas mesmo assim)
const VP_DIAS_CACHE = 60;

$args = $argv ?? [];
$opcao = static function (string $nome) use ($args): ?string {
    foreach ($args as $a) {
        if ($a === '--' . $nome) return '';
        if (str_starts_with($a, '--' . $nome . '=')) return trim(substr($a, strlen($nome) + 3), "\"' ");
    }
    return null;
};
$env = GreenPortalDatabase::env();
$windows = DIRECTORY_SEPARATOR === '\\';
$raiz = dirname(__DIR__);
$runtime = $raiz . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime';
$script = __DIR__ . DIRECTORY_SEPARATOR . 'visualizador_indice.py';

function vp_log(string $texto): void
{
    global $raiz;
    $dir = is_dir($raiz . '/storage/logs') ? $raiz . '/storage/logs' : $raiz . '/storage/runtime';
    if (!is_dir($dir)) @mkdir($dir, 0770, true);
    @file_put_contents($dir . DIRECTORY_SEPARATOR . 'visualizador-preparo-' . date('Ym') . '.log', date('Y-m-d H:i:s') . ' ' . $texto . PHP_EOL, FILE_APPEND);
}

function vp_python(): ?string
{
    global $env, $windows;
    $cfg = trim((string)($env['GREEN_PYTHON'] ?? (getenv('GREEN_PYTHON') ?: '')), "\"' ");
    foreach ([$cfg, 'E:\\Python37\\python.exe'] as $c) if ($c !== '' && is_file($c)) return $c;
    if (!$windows) foreach (['/usr/bin/python3', '/usr/local/bin/python3'] as $c) if (is_file($c)) return $c;
    return null;
}

/** Executa sem shell, com tempo máximo (mata a árvore de processos ao estourar). */
function vp_executar(array $comando, int $segundos, string $pasta): array
{
    global $windows;
    $saida = $pasta . DIRECTORY_SEPARATOR . '_stdout.txt';
    $erro = $pasta . DIRECTORY_SEPARATOR . '_stderr.txt';
    $pipes = [];
    $p = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $saida, 'w'], 2 => ['file', $erro, 'w']], $pipes, $pasta, null, ['bypass_shell' => true]);
    if (!is_resource($p)) return ['codigo' => -1, 'tempo_esgotado' => false, 'saida' => '', 'erro' => 'Não foi possível iniciar ' . basename((string)$comando[0])];
    fclose($pipes[0]);
    $inicio = microtime(true); $codigo = -1; $esgotado = false;
    while (true) {
        $st = proc_get_status($p);
        if (!$st['running']) { $codigo = (int)$st['exitcode']; break; }
        if (microtime(true) - $inicio > $segundos) {
            $esgotado = true;
            if ($windows) @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>NUL');
            else @proc_terminate($p, 9);
            break;
        }
        usleep(200000);
    }
    proc_close($p);
    $ler = static fn(string $f): string => is_file($f) ? trim((string)@file_get_contents($f)) : '';
    $r = ['codigo' => $codigo, 'tempo_esgotado' => $esgotado, 'saida' => $ler($saida), 'erro' => $ler($erro)];
    @unlink($saida); @unlink($erro);
    return $r;
}

function vp_apagar(string $pasta): void
{
    if (!is_dir($pasta)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($pasta);
}

/** Prepara $pdf em <chave>.parcial e, se der certo, troca para <chave>. Devolve o resumo do Python. */
function vp_preparar(string $pdf, string $chave, string $python): array
{
    global $script;
    $final = VisualizadorIndice::pasta($chave);
    $parcial = $final . '.parcial';
    vp_apagar($parcial);
    if (!@mkdir($parcial, 0770, true) && !is_dir($parcial)) throw new RuntimeException('Não foi possível criar a pasta do índice.');
    $r = vp_executar([$python, $script, $pdf, $parcial], VP_TEMPO_PDF, $parcial);
    $linha = '';
    foreach (preg_split('/\R/', $r['saida']) ?: [] as $l) if (str_starts_with(trim($l), '{')) $linha = trim($l);
    $res = $linha !== '' ? (json_decode($linha, true) ?: []) : [];
    if ($r['tempo_esgotado']) { vp_apagar($parcial); throw new RuntimeException('O preparo excedeu o tempo máximo (' . VP_TEMPO_PDF . ' s).'); }
    if (empty($res['ok'])) {
        vp_apagar($parcial);
        $msg = (string)($res['erro'] ?? '');
        if ($msg === '') $msg = 'Python falhou (código ' . $r['codigo'] . '): ' . mb_substr(trim((string)preg_replace('/\s+/', ' ', $r['erro'] !== '' ? $r['erro'] : $r['saida'])), -500);
        throw new RuntimeException($msg);
    }
    if (!is_file($parcial . DIRECTORY_SEPARATOR . 'meta.json')) { vp_apagar($parcial); throw new RuntimeException('O preparo não gerou o índice.'); }
    @unlink($parcial . DIRECTORY_SEPARATOR . 'progresso.json');
    vp_apagar($final);
    if (!@rename($parcial, $final)) { vp_apagar($parcial); throw new RuntimeException('Não foi possível gravar o índice no cache.'); }
    return $res;
}

// ---------------------------------------------------------------- diagnóstico
if ($opcao('diagnostico') !== null) {
    $base = VisualizadorIndice::pastaBase();
    if (!is_dir($base)) @mkdir($base, 0770, true);
    $r = ['python' => vp_python(), 'script' => is_file($script) ? $script : 'FALTANDO', 'cache' => $base, 'cache_gravavel' => is_writable($base)];
    if ($r['python']) {
        $tmp = $runtime . DIRECTORY_SEPARATOR . 'visualizador-preparo-diag';
        if (!is_dir($tmp)) @mkdir($tmp, 0770, true);
        $p = vp_executar([$r['python'], '-c', 'import sys,struct;print(sys.version.split()[0], str(struct.calcsize("P")*8)+"bits")'], 30, $tmp);
        $r['python_versao'] = $p['saida'] ?: $p['erro'];
        $p = vp_executar([$r['python'], '-c', 'import pypdfium2;print(getattr(pypdfium2,"V_PYPDFIUM2",getattr(pypdfium2,"__version__","ok")))'], 30, $tmp);
        $r['pypdfium2'] = $p['codigo'] === 0 ? $p['saida'] : 'FALTANDO -> ' . $r['python'] . ' -m pip install pypdfium2';
        $p = vp_executar([$r['python'], '-c', 'import PIL;print(PIL.__version__)'], 30, $tmp);
        $r['pillow_miniaturas'] = $p['codigo'] === 0 ? $p['saida'] : 'FALTANDO (sem miniaturas) -> ' . $r['python'] . ' -m pip install pillow';
        vp_apagar($tmp);
    } else $r['python'] = 'NÃO ENCONTRADO (GREEN_PYTHON no .env ou E:\\Python37\\python.exe)';
    $r['indices_no_cache'] = count(glob($base . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: []);
    try {
        $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
        $r['fila'] = $u->query('SELECT status, COUNT(*) qtd FROM vw_visualizador_preparo GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR) ?: 'vazia';
        $r['ultimos'] = $u->query('SELECT arquivo, status, paginas, segundos, erro, fim_em FROM vw_visualizador_preparo ORDER BY COALESCE(fim_em, pedido_em) DESC LIMIT 5')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $r['fila'] = 'indisponível: ' . $e->getMessage() . ' (rode a migração 438)'; }
    echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

// ---------------------------------------------------------------- teste de um PDF (sem fila)
if (($teste = $opcao('testar')) !== null) {
    if ($teste === '' || !is_file($teste) || strtolower(pathinfo($teste, PATHINFO_EXTENSION)) !== 'pdf') { fwrite(STDERR, "Informe um PDF existente: --testar=\"C:\\pasta\\arquivo.pdf\"\n"); exit(2); }
    $python = vp_python();
    if ($python === null) { fwrite(STDERR, "Python não encontrado.\n"); exit(2); }
    $chave = VisualizadorIndice::chave($teste);
    $inicio = microtime(true);
    try {
        $res = vp_preparar($teste, $chave, $python);
        $meta = VisualizadorIndice::meta($chave) ?? [];
        $t2 = microtime(true);
        $busca = VisualizadorIndice::buscar($chave, $opcao('termo') ?: 'a', 0, 3);
        echo json_encode(['ok' => true, 'chave' => $chave, 'paginas' => $meta['paginas'] ?? null, 'sem_texto' => $meta['sem_texto'] ?? null,
            'miniaturas' => $meta['miniaturas'] ?? null, 'segundos_preparo' => round(microtime(true) - $inicio, 1),
            'busca_ms' => round((microtime(true) - $t2) * 1000), 'busca_total' => $busca['total'], 'pasta' => VisualizadorIndice::pasta($chave)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'erro' => $e->getMessage(), 'segundos' => round(microtime(true) - $inicio, 1)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(1);
    }
}

// ---------------------------------------------------------------- serviço (orquestrador / Agendador do Windows)
@set_time_limit(VP_TEMPO_EXECUCAO + VP_TEMPO_PDF + 60);
if (!is_dir($runtime)) @mkdir($runtime, 0770, true);
$trava = fopen($runtime . DIRECTORY_SEPARATOR . 'green-visualizador-preparo.lock', 'c');
if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) exit(0);   // execução anterior ainda em andamento

$base = VisualizadorIndice::pastaBase();
if (!is_dir($base)) @mkdir($base, 0770, true);
// O cache só é entregue pela API (que confere permissão e unidade): o Apache não serve a pasta
$raizCache = dirname($base);
if (is_dir($raizCache) && !is_file($raizCache . DIRECTORY_SEPARATOR . '.htaccess')) @file_put_contents($raizCache . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
if (!is_file($base . DIRECTORY_SEPARATOR . '.htaccess')) @file_put_contents($base . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
// Limpeza: índices não abertos há VP_DIAS_CACHE dias e sobras de preparos interrompidos
$limite = time() - VP_DIAS_CACHE * 86400;
foreach (glob($base . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $d) {
    if (str_ends_with($d, '.parcial')) { if ((int)@filemtime($d) < time() - 2 * VP_TEMPO_PDF) vp_apagar($d); continue; }
    $uso = max((int)@filemtime($d . DIRECTORY_SEPARATOR . 'acesso'), (int)@filemtime($d . DIRECTORY_SEPARATOR . 'meta.json'));
    if ($uso > 0 && $uso < $limite) vp_apagar($d);
}

$python = vp_python();
try {
    $universal = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
} catch (Throwable $e) { vp_log('ERRO conexão banco universal: ' . $e->getMessage()); exit(1); }
$chamar = static function (string $sql, array $p = []) use ($universal): array {
    $q = $universal->prepare($sql); $q->execute($p); $r = $q->fetchAll(PDO::FETCH_ASSOC); $q->closeCursor(); return $r;
};

$fim = time() + VP_TEMPO_EXECUCAO;
$feitos = 0; $erros = 0;
while (time() < $fim) {
    try { $pedido = $chamar('CALL sp_visualizador_preparo_proximo()')[0] ?? null; }
    catch (Throwable $e) { vp_log('ERRO fila: ' . $e->getMessage()); break; }
    if ($pedido === null) { sleep(2); continue; }
    $chave = (string)$pedido['chave']; $origem = (string)$pedido['origem'];
    $inicio = microtime(true);
    $status = 'CONCLUIDO'; $erro = null; $paginas = null; $semTexto = null; $bytes = null;
    try {
        if ($python === null) throw new RuntimeException('Python não encontrado no servidor (GREEN_PYTHON).');
        if (!preg_match('/^[a-f0-9]{40}$/', $chave) || strtolower(pathinfo($origem, PATHINFO_EXTENSION)) !== 'pdf') throw new RuntimeException('Pedido inválido.');
        if (!is_file($origem)) throw new RuntimeException('Arquivo não encontrado no servidor.');
        if (VisualizadorIndice::chave($origem) !== $chave) throw new RuntimeException('O arquivo foi alterado depois do pedido; abra-o de novo.');
        $bytes = (int)filesize($origem);
        if ($bytes > VP_LIMITE_ARQUIVO) throw new RuntimeException('PDF grande demais para o preparo (' . round($bytes / 1048576) . ' MB).');
        if (VisualizadorIndice::meta($chave) === null) vp_preparar($origem, $chave, $python);
        $meta = VisualizadorIndice::meta($chave) ?? [];
        $paginas = (int)($meta['paginas'] ?? 0); $semTexto = (int)($meta['sem_texto'] ?? 0);
    } catch (Throwable $e) {
        $status = 'ERRO'; $erro = $e->getMessage(); $erros++;
    }
    try { $chamar('CALL sp_visualizador_preparo_concluir(?,?,?,?,?,?)', [$chave, $status, $erro, $paginas, $semTexto, $bytes]); } catch (Throwable $e) { vp_log('ERRO concluir: ' . $e->getMessage()); }
    vp_log(sprintf('%s %s %s pág. %.1fs%s', $status, basename($origem), $paginas ?? '-', microtime(true) - $inicio, $erro ? ' | ' . $erro : ''));
    $feitos++;
}
flock($trava, LOCK_UN);
fclose($trava);
echo json_encode(['ok' => true, 'preparados' => $feitos, 'erros' => $erros], JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(0);
