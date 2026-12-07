<?php
declare(strict_types=1);
/*
 * Serviço de MANUTENÇÃO do visualizador (migração 451, requisitos do visualizador v1.5 — SRV, PERF-13/14).
 * Roda SÓ pelo Agendador do Windows, pelo orquestrador (serviço VISUALIZADOR_MANUTENCAO, trilha 3, uma vez por noite).
 *
 *   1. Cache do visualizador (storage/runtime/visualizador):
 *      - apaga o que não é usado há muito tempo: prévias convertidas e fotos em PDF (30 dias), índices de páginas (60 dias),
 *        comparações (30 dias), cópias temporárias (1 hora) e pastas de diagnóstico/teste (7 dias);
 *      - limite de espaço (VISUALIZADOR_CACHE_MAX_GB no .env, padrão 20 GB): passando do limite, apaga os itens usados há mais
 *        tempo até ficar em 90% do limite. Nunca apaga o que foi usado nas últimas 24 horas. Tudo no cache é refeito sozinho
 *        quando alguém abre o documento de novo; o arquivo do GED nunca é tocado.
 *   2. Em cada empresa (somente leitura, exceto o evento de auditoria da assinatura):
 *      - revalida as assinaturas concluídas (hash de cada assinatura, cadeia e SHA-256 dos PDFs guardados). Quando uma deixa de
 *        conferir, grava o evento REVALIDACAO_FALHA no pedido (uma vez); quando volta a conferir, REVALIDACAO_OK;
 *      - pedidos de assinatura parados (preparando ou finalizando há mais de 2 horas);
 *      - cópias controladas emitidas no último ano de revisões que hoje estão obsoletas no Controle de documentos (a recolher);
 *      - confirmações de leitura com o prazo vencido.
 *   3. Grava os indicadores em storage/runtime/visualizador/manutencao/ (geral.json e <banco>.json), mostrados em
 *      Configurações › Visualizador › Manutenção. Nenhum e-mail ou aviso é enviado.
 *
 * Uso:
 *   php scripts\visualizador-manutencao-worker.php               o que o orquestrador executa
 *   php scripts\visualizador-manutencao-worker.php --simular     só mede e lista o que seria apagado (não apaga nem grava eventos)
 *   php scripts\visualizador-manutencao-worker.php --banco=gcrown_dbp
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
date_default_timezone_set('America/Sao_Paulo');   // o PHP de linha de comando não lê o fuso do .htaccess; horários dos indicadores em Brasília

const VM_DIAS_PREVIA = 30;
const VM_DIAS_INDICE = 60;
const VM_DIAS_COMPARAR = 30;
const VM_DIAS_DIAG = 7;
const VM_HORAS_COPIA = 1;
const VM_HORAS_PROTEGE = 24;     // nada usado nas últimas 24 h é apagado pelo limite de espaço
const VM_HORAS_PARADO = 2;       // pedido de assinatura preparando/finalizando há mais tempo que isso = parado
const VM_DIAS_COPIAS = 365;      // cópias emitidas no último ano entram no indicador de recolhimento

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$soBanco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = strtolower(substr($a, 8));
$raiz = dirname(__DIR__);
$runtime = $raiz . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime';
$base = $runtime . DIRECTORY_SEPARATOR . 'visualizador';
$saidaDir = $base . DIRECTORY_SEPARATOR . 'manutencao';
if (!is_dir($saidaDir)) @mkdir($saidaDir, 0770, true);
$logDir = is_dir($raiz . '/storage/logs') ? $raiz . '/storage/logs' : $runtime;
$log = static function (string $t) use ($logDir): void {
    $linha = date('Y-m-d H:i:s') . ' ' . $t;
    echo $linha, PHP_EOL;
    @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'visualizador-manutencao-' . date('Ym') . '.log', $linha . PHP_EOL, FILE_APPEND);
};
$trava = @fopen($runtime . DIRECTORY_SEPARATOR . 'green-visualizador-manutencao.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) { $log('outra execução em andamento; saindo'); exit(0); }
$inicio = microtime(true);
$agora = time();

// ---------------------------------------------------------------- utilitários de arquivo
function vm_tamanho(string $p): int
{
    if (is_file($p)) return (int)@filesize($p);
    if (!is_dir($p)) return 0;
    $t = 0;
    try {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $t += (int)$f->getSize();
    } catch (Throwable) {}
    return $t;
}
function vm_apagar(string $p): bool
{
    if (is_file($p)) return @unlink($p);
    if (!is_dir($p)) return false;
    try {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    } catch (Throwable) {}
    return @rmdir($p);
}
function vm_uso(string $p): int
{
    if (is_dir($p)) return max((int)@filemtime($p . DIRECTORY_SEPARATOR . 'acesso'), (int)@filemtime($p . DIRECTORY_SEPARATOR . 'meta.json'), (int)@filemtime($p));
    return max((int)@filemtime($p), (int)@fileatime($p));
}
function vm_mb(int $b): float { return round($b / 1048576, 1); }

// ---------------------------------------------------------------- 1. cache
$limiteGb = 20.0;
$env = GreenPortalDatabase::env();
if (isset($env['VISUALIZADOR_CACHE_MAX_GB']) && is_numeric($env['VISUALIZADOR_CACHE_MAX_GB']) && (float)$env['VISUALIZADOR_CACHE_MAX_GB'] > 0) $limiteGb = (float)$env['VISUALIZADOR_CACHE_MAX_GB'];
$limiteBytes = (int)($limiteGb * 1073741824);

// itens do cache por área: [caminho, área, dias sem uso para apagar (0 = só pelo limite de espaço), horas (cópias)]
$itens = [];
foreach (glob($base . DIRECTORY_SEPARATOR . '*.{pdf,html}', GLOB_BRACE) ?: [] as $f) $itens[] = [$f, 'previas'];
foreach (glob($base . DIRECTORY_SEPARATOR . 'imagens' . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $f) $itens[] = [$f, 'imagens'];
foreach (glob($base . DIRECTORY_SEPARATOR . 'indice' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $d) if (is_file($d . DIRECTORY_SEPARATOR . 'meta.json')) $itens[] = [$d, 'indices'];
foreach (glob($base . DIRECTORY_SEPARATOR . 'comparar' . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) $itens[] = [$f, 'comparacoes'];
foreach (glob($base . DIRECTORY_SEPARATOR . 'copias' . DIRECTORY_SEPARATOR . '*') ?: [] as $f) if (is_file($f)) $itens[] = [$f, 'copias_temporarias'];
$diasArea = ['previas' => VM_DIAS_PREVIA, 'imagens' => VM_DIAS_PREVIA, 'indices' => VM_DIAS_INDICE, 'comparacoes' => VM_DIAS_COMPARAR];

$areas = [];
foreach (['previas', 'imagens', 'indices', 'comparacoes', 'copias_temporarias', 'diagnostico'] as $a) $areas[$a] = ['itens' => 0, 'mb' => 0.0, 'apagados' => 0, 'mb_liberados' => 0.0];
$vivos = [];
$total = 0;
foreach ($itens as [$p, $area]) {
    $tam = vm_tamanho($p); $uso = vm_uso($p);
    $velho = $area === 'copias_temporarias' ? $uso < $agora - VM_HORAS_COPIA * 3600 : $uso < $agora - $diasArea[$area] * 86400;
    if ($velho) {
        if ($simular || vm_apagar($p)) { $areas[$area]['apagados']++; $areas[$area]['mb_liberados'] += vm_mb($tam); }
        continue;
    }
    $areas[$area]['itens']++; $areas[$area]['mb'] += vm_mb($tam);
    $total += $tam;
    if ($area !== 'copias_temporarias') $vivos[] = [$p, $area, $tam, $uso];
}
// pastas de diagnóstico e teste dos serviços do visualizador
foreach ([$runtime . DIRECTORY_SEPARATOR . 'visualizador-diag', $base . DIRECTORY_SEPARATOR . 'teste', $runtime . DIRECTORY_SEPARATOR . 'visualizador-preparo-diag'] as $d) {
    if (!is_dir($d) || vm_uso($d) >= $agora - VM_DIAS_DIAG * 86400) continue;
    $tam = vm_tamanho($d);
    if ($simular || vm_apagar($d)) { $areas['diagnostico']['apagados']++; $areas['diagnostico']['mb_liberados'] += vm_mb($tam); }
}
// limite de espaço: os usados há mais tempo saem primeiro, até 90% do limite
$peloLimite = ['itens' => 0, 'mb' => 0.0];
if ($total > $limiteBytes) {
    usort($vivos, static fn($a, $b) => $a[3] <=> $b[3]);
    $alvo = (int)($limiteBytes * 0.9);
    foreach ($vivos as [$p, $area, $tam, $uso]) {
        if ($total <= $alvo) break;
        if ($uso >= $agora - VM_HORAS_PROTEGE * 3600) break;   // daqui em diante tudo foi usado nas últimas 24 h
        if (!$simular && !vm_apagar($p)) continue;
        $total -= $tam;
        $areas[$area]['itens']--; $areas[$area]['mb'] -= vm_mb($tam); $areas[$area]['apagados']++; $areas[$area]['mb_liberados'] += vm_mb($tam);
        $peloLimite['itens']++; $peloLimite['mb'] += vm_mb($tam);
    }
}
foreach ($areas as &$a) { $a['mb'] = round(max(0, $a['mb']), 1); $a['mb_liberados'] = round($a['mb_liberados'], 1); } unset($a);
$cache = ['limite_gb' => $limiteGb, 'total_mb' => vm_mb($total), 'uso_pct' => $limiteBytes > 0 ? round($total * 100 / $limiteBytes, 1) : 0,
    'areas' => $areas, 'pelo_limite' => ['itens' => $peloLimite['itens'], 'mb' => round($peloLimite['mb'], 1)]];
$liberado = array_sum(array_column($areas, 'mb_liberados'));
$log(($simular ? 'SIMULAÇÃO ' : '') . 'cache: ' . vm_mb($total) . " MB de {$limiteGb} GB; " . array_sum(array_column($areas, 'apagados')) . ' itens ' . ($simular ? 'seriam apagados' : 'apagados') . " ({$liberado} MB)");

// ---------------------------------------------------------------- 2. empresas
$sel = static function (PDO $pdo, string $view, array $filtros = [], int $limite = 20000): array {
    $f = [];
    foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
    $json = json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE);
    $out = [];
    for ($o = 0; $o < $limite; $o += 1000) {
        $s = $pdo->prepare('CALL sp_crud_select(:t,:f,NULL,:n,:o)');
        $s->bindValue('t', $view); $s->bindValue('f', $json); $s->bindValue('n', 1000, PDO::PARAM_INT); $s->bindValue('o', $o, PDO::PARAM_INT);
        $s->execute(); $l = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        array_push($out, ...$l);
        if (count($l) < 1000) break;
    }
    return $out;
};
$universal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$tabelas = []; $erroLista = false;
try {
    $geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    foreach ($geral->query("SELECT TABLE_SCHEMA, TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA LIKE 'g%\\_dbp' AND TABLE_NAME IN
    ('doc_assinatura_envelopes','doc_copias','doc_leituras','vw_ctrl_documento_obsoleto')")->fetchAll(PDO::FETCH_NUM) as [$b, $t]) $tabelas[$b][$t] = true;
} catch (Throwable $e) { $log('ERRO ao listar as empresas: ' . $e->getMessage()); $erroLista = true; }
$bancos = array_values(array_filter(array_keys($tabelas), static fn($b) => $b !== $universal && ($soBanco === null || strtolower((string)$b) === $soBanco)));
sort($bancos);
$resumo = ['bancos' => 0, 'assinaturas_verificadas' => 0, 'assinaturas_falha' => 0, 'pedidos_parados' => 0, 'copias_recolher' => 0, 'leituras_atrasadas' => 0, 'erros' => 0];
if (!empty($erroLista)) $resumo['erros']++;
if (is_file($raiz . '/classes/VisualizadorAssinatura.php')) require_once $raiz . '/classes/VisualizadorAssinatura.php';
foreach ($bancos as $banco) {
    $t = $tabelas[$banco];
    $ind = ['banco' => $banco, 'em' => date('Y-m-d H:i:s'), 'assinaturas' => null, 'copias' => null, 'leituras' => null, 'erros' => []];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $resumo['bancos']++;

        // --- assinaturas: revalidação e pedidos parados
        if (!empty($t['doc_assinatura_envelopes']) && class_exists('VisualizadorAssinatura')) {
            try {
                $va = new VisualizadorAssinatura($pdo, $banco, 0, 'Serviço de manutenção do visualizador');
                $estadoArq = $saidaDir . DIRECTORY_SEPARATOR . 'assinaturas-' . preg_replace('/[^a-z0-9_]/i', '', $banco) . '.json';
                $antes = json_decode((string)@file_get_contents($estadoArq), true) ?: [];
                $depois = []; $falhas = []; $parados = []; $verificadas = 0;
                foreach ($sel($pdo, 'vw_doc_assinatura_envelopes') as $e) {
                    $cod = (string)$e['codigo'];
                    if ($e['situacao'] === 'CONCLUIDO') {
                        $r = $va->integridade($e);
                        $verificadas++;
                        $depois[$cod] = $r['ok'] ? 1 : 0;
                        if (!$r['ok']) {
                            $motivo = [];
                            if ($r['emissao'] === false) $motivo[] = 'PDF de emissão diferente ou ausente';
                            if ($r['assinado'] === false) $motivo[] = 'PDF assinado diferente ou ausente';
                            if (in_array(false, $r['assinaturas'], true)) $motivo[] = 'assinatura que não confere com o hash';
                            $falhas[] = ['codigo' => $cod, 'documento' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$e['arquivo']), 'motivo' => implode('; ', $motivo)];
                        }
                        $mudou = isset($antes[$cod]) ? (int)$antes[$cod] !== $depois[$cod] : !$r['ok'];
                        if ($mudou && !$simular) $va->evento((int)$e['codenvelope'], $r['ok'] ? 'REVALIDACAO_OK' : 'REVALIDACAO_FALHA', $r, '');
                    } elseif (in_array($e['situacao'], ['PREPARANDO', 'FINALIZANDO'], true) && strtotime((string)$e['atualizado_em']) < $agora - VM_HORAS_PARADO * 3600) {
                        $parados[] = ['codigo' => $cod, 'situacao' => $e['situacao'], 'desde' => $e['atualizado_em'], 'documento' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$e['arquivo'])];
                    }
                }
                if (!$simular) @file_put_contents($estadoArq, json_encode($depois));
                $ind['assinaturas'] = ['verificadas' => $verificadas, 'falhas' => $falhas, 'parados' => $parados];
                $resumo['assinaturas_verificadas'] += $verificadas; $resumo['assinaturas_falha'] += count($falhas); $resumo['pedidos_parados'] += count($parados);
                foreach ($falhas as $f) $log("$banco: ASSINATURA NÃO CONFERE {$f['codigo']} ({$f['motivo']})");
            } catch (Throwable $e) { $ind['erros'][] = 'assinaturas: ' . $e->getMessage(); }
        }

        // --- cópias controladas de revisões obsoletas (a recolher)
        if (!empty($t['doc_copias']) && !empty($t['vw_ctrl_documento_obsoleto'])) {
            try {
                $obs = [];
                foreach ($sel($pdo, 'vw_ctrl_documento_obsoleto', [], 50000) as $o) {
                    $o = array_change_key_case($o, CASE_UPPER);
                    $obs[(int)$o['CODDOCUMENTO'] . '|' . (string)$o['ARQUIVO']] = (string)($o['VERSAO'] ?? '');
                }
                $lista = [];
                $desde = date('Y-m-d H:i:s', $agora - VM_DIAS_COPIAS * 86400);
                foreach ($sel($pdo, 'vw_doc_copias', ['tipo' => 'controles'], 50000) as $c) {
                    if ((string)$c['criado_em'] < $desde) continue;
                    $k = (int)$c['valor'] . '|' . (string)$c['arquivo'];
                    if (!isset($obs[$k])) continue;
                    $lista[] = ['codigo' => $c['codigo'], 'emitida_em' => $c['criado_em'], 'usuario' => $c['usuario_nome'], 'acao' => $c['acao'], 'documento' => (int)$c['valor'],
                        'arquivo' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$c['arquivo']), 'versao_obsoleta' => $obs[$k]];
                }
                usort($lista, static fn($a, $b) => strcmp((string)$b['emitida_em'], (string)$a['emitida_em']));
                $ind['copias'] = ['recolher' => count($lista), 'lista' => array_slice($lista, 0, 300)];
                $resumo['copias_recolher'] += count($lista);
            } catch (Throwable $e) { $ind['erros'][] = 'cópias: ' . $e->getMessage(); }
        }

        // --- confirmações de leitura atrasadas
        if (!empty($t['doc_leituras'])) {
            try {
                $hoje = date('Y-m-d'); $atrasadas = 0; $pendentes = 0;
                foreach ($sel($pdo, 'vw_doc_leituras', ['situacao' => 'PENDENTE'], 50000) as $l) {
                    $pendentes++;
                    if (!empty($l['prazo']) && (string)$l['prazo'] < $hoje) $atrasadas++;
                }
                $ind['leituras'] = ['pendentes' => $pendentes, 'atrasadas' => $atrasadas];
                $resumo['leituras_atrasadas'] += $atrasadas;
            } catch (Throwable $e) { $ind['erros'][] = 'leituras: ' . $e->getMessage(); }
        }
    } catch (Throwable $e) {
        $ind['erros'][] = $e->getMessage();
    }
    if ($ind['erros']) { $resumo['erros']++; foreach ($ind['erros'] as $er) $log("$banco: ERRO $er"); }
    if (!$simular) @file_put_contents($saidaDir . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9_]/i', '', $banco) . '.json', json_encode($ind, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $log("$banco: assinaturas " . ($ind['assinaturas']['verificadas'] ?? '-') . ' verificadas, ' . count($ind['assinaturas']['falhas'] ?? []) . ' não conferem, '
        . count($ind['assinaturas']['parados'] ?? []) . ' parados; cópias a recolher ' . ($ind['copias']['recolher'] ?? '-') . '; leituras atrasadas ' . ($ind['leituras']['atrasadas'] ?? '-'));
}

// ---------------------------------------------------------------- 3. indicadores gerais
$geralJson = ['em' => date('Y-m-d H:i:s'), 'segundos' => round(microtime(true) - $inicio, 1), 'simulacao' => $simular, 'cache' => $cache, 'resumo' => $resumo];
if (!$simular) @file_put_contents($saidaDir . DIRECTORY_SEPARATOR . 'geral.json', json_encode($geralJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
$log('fim: ' . json_encode(['cache_mb' => $cache['total_mb'], 'liberado_mb' => round($liberado, 1)] + $resumo, JSON_UNESCAPED_UNICODE));
flock($trava, LOCK_UN);
exit($resumo['erros'] > 0 ? 1 : 0);
