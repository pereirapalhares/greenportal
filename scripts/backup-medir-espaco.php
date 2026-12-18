<?php
declare(strict_types=1);

/*
 * Medição de espaço do backup (18/12/2026, lote lg892) — só lê, não grava nada.
 * Pedido do usuário: backup ocupando menos espaço, compactado com segurança. Antes de mudar o GED (hoje um espelho sem compactar),
 * mede quanto cada parte ocupa e quanto a compactação reduz de verdade:
 *   - bancos *_dbp (tamanho no MySQL);
 *   - aplicação (sem backups, exports, runtime, storage, .git, node_modules);
 *   - GED (portal e legado): total, por extensão, e a redução medida com gzip numa amostra de cada extensão;
 *   - pasta de destino (BACKUP_DIR): o que já existe lá (sem mostrar o caminho).
 * Uso: php scripts\backup-medir-espaco.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
@set_time_limit(0);
@ini_set('memory_limit', '1024M');
$env = GreenPortalDatabase::env();
$raiz = dirname(__DIR__);
$gb = static fn(float $b): string => number_format($b / 1073741824, 2, ',', '.') . ' GB';
$rel = ['ok' => true, 'modo' => 'SOMENTE LEITURA', 'bancos' => [], 'aplicacao' => [], 'ged' => [], 'destino' => []];

// Bancos
try {
    $is = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    $rows = $is->query("SELECT TABLE_SCHEMA b, SUM(DATA_LENGTH + INDEX_LENGTH) t FROM information_schema.TABLES WHERE TABLE_SCHEMA LIKE '%\\_dbp' GROUP BY TABLE_SCHEMA ORDER BY t DESC")->fetchAll(PDO::FETCH_ASSOC);
    $tot = 0; foreach ($rows as $r) { $tot += (float)$r['t']; }
    $rel['bancos'] = ['quantidade' => count($rows), 'total_no_mysql' => $gb($tot), 'maiores' => array_map(static fn($r) => $r['b'] . ': ' . $gb((float)$r['t']), array_slice($rows, 0, 8)),
        'observacao' => 'o .sql.gz costuma ficar entre 5% e 15% do tamanho no MySQL'];
} catch (Throwable $x) { $rel['bancos'] = ['falha' => $x->getMessage()]; }

/** Percorre uma pasta: total, quantidade, por extensão e amostra para medir a compactação. */
$medir = static function (string $origem, array $foraTopo) use ($gb): array {
    if (!is_dir($origem)) return ['aviso' => 'pasta não encontrada'];
    $base = rtrim($origem, '\\/') . DIRECTORY_SEPARATOR;
    $foraTopo = array_map('strtolower', $foraTopo);
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($origem, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $f) use ($base, $foraTopo): bool {
            if ($f->isLink()) return false;
            $rel = substr($f->getPathname(), strlen($base));
            return !(!str_contains($rel, DIRECTORY_SEPARATOR) && $f->isDir() && in_array(strtolower($rel), $foraTopo, true));
        }), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
    $ext = []; $tot = 0; $n = 0; $amostra = [];
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $e = strtolower($f->getExtension()) ?: '(sem)'; $t = (float)$f->getSize();
        $ext[$e] ??= ['bytes' => 0, 'arquivos' => 0]; $ext[$e]['bytes'] += $t; $ext[$e]['arquivos']++;
        $tot += $t; $n++;
        if ($t > 0 && $t <= 30 * 1048576 && count($amostra[$e] ?? []) < 15) $amostra[$e][] = $f->getPathname();
    }
    uasort($ext, static fn($a, $b) => $b['bytes'] <=> $a['bytes']);
    $res = ['arquivos' => $n, 'total' => $gb($tot), 'por_extensao' => []]; $lido = 0; $estimadoComp = 0; $estimadoBase = 0;
    foreach (array_slice($ext, 0, 15, true) as $e => $x) {
        $orig = 0; $comp = 0;
        foreach ($amostra[$e] ?? [] as $p) {
            if ($lido > 400 * 1048576) break;
            $c = @file_get_contents($p); if ($c === false) continue;
            $orig += strlen($c); $comp += strlen(gzencode($c, 6)); $lido += strlen($c);
        }
        $fator = $orig > 0 ? $comp / $orig : 1.0;
        $estimadoBase += $x['bytes']; $estimadoComp += $x['bytes'] * $fator;
        $res['por_extensao'][$e] = $gb($x['bytes']) . ' em ' . $x['arquivos'] . ' arquivo(s); compactado fica ~' . round($fator * 100) . '% (amostra de ' . number_format($orig / 1048576, 1, ',', '.') . ' MB)';
    }
    $res['estimativa_compactado'] = $estimadoBase > 0 ? $gb($estimadoComp + ($tot - $estimadoBase)) . ' (~' . round(($estimadoComp + ($tot - $estimadoBase)) / max(1, $tot) * 100) . '% do total)' : '-';
    return $res;
};

$rel['aplicacao'] = $medir($raiz, ['backups', 'exports', 'runtime', 'storage', '.git', 'node_modules']);
foreach (['portal' => (string)($env['GGED_STORAGE_LOCAL_ROOT'] ?? $raiz . DIRECTORY_SEPARATOR . 'storage'), 'legado' => (string)($env['GGED_LEGACY_ROOT'] ?? 'E:\\projetoGreen\\GED')] as $nome => $orig) {
    try { $rel['ged'][$nome] = $medir($orig, ['logs']); } catch (Throwable $x) { $rel['ged'][$nome] = ['falha' => $x->getMessage()]; }
}

// Destino (sem mostrar o caminho)
$dir = rtrim(trim((string)($env['BACKUP_DIR'] ?? '')), '\\/');
if ($dir === '') $dir = $raiz . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'automatico';
if (!is_dir($dir)) $rel['destino'] = ['situacao' => 'a pasta ainda não existe (o serviço cria no primeiro backup)'];
else {
    $livre = @disk_free_space($dir);
    $rel['destino'] = ['livre_no_disco' => $livre !== false ? $gb((float)$livre) : '?', 'conteudo' => []];
    foreach (scandir($dir) ?: [] as $x) {
        if ($x === '.' || $x === '..') continue;
        $p = $dir . DIRECTORY_SEPARATOR . $x; $t = 0.0; $n = 0;
        if (is_dir($p)) { foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $f) if ($f->isFile()) { $t += $f->getSize(); $n++; } }
        else { $t = (float)filesize($p); $n = 1; }
        $rel['destino']['conteudo'][$x] = $gb($t) . " ($n arquivo(s))";
    }
}

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit(0);
