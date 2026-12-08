<?php
declare(strict_types=1);

/*
 * Migração 460 (08/12/2026) — Tarefa 2 do relatório de alinhamento dos bancos: 19 views do sistema antigo que só existem
 * no gatlas_dbp (vieram da migração do green_atlas).
 *
 * --simular (padrão, SÓ LEITURA): para cada view diz
 *   - em quais bancos de empresa ela existe;
 *   - onde o nome aparece no código do greenportal (arquivo:linha; .php .js .sql .json .ini .ps1 .html .tpl);
 *   - quais views / rotinas / gatilhos do gatlas_dbp dependem dela (referência `gatlas_dbp`.`view` nas views;
 *     nome inteiro nas rotinas e gatilhos);
 *   - recomendação: "pode apagar" (nenhum uso no código fora de database/ e scripts/, e nenhuma dependência no banco)
 *     ou "em uso" / "verificar".
 * --aplicar (SÓ COM AUTORIZAÇÃO): para as "pode apagar", grava SHOW CREATE VIEW em database/backups/460_gatlas_dbp_<view>.sql
 *   (o arquivo serve para recriar a view) e só então faz DROP VIEW. Nada mais é alterado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-460-limpeza-views-atlas.php --simular
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

const M460_BANCO = 'gatlas_dbp';
const M460_VIEWS = ['usuarios_emissor', 'usuarios_gestor', 'usuarios_responsavel', 'vdocumentosexigidosfornecedor',
    'vgruposxmenus', 'view_fo_fornecedorxcriterios', 'view_fo_funcionarioxtiposxcriterios', 'view_li_licencas_dashboard',
    'view_licencas_dashboard', 'view_palavrachavextipos', 'view_pendencias_planodeacao_dashboard',
    'vlegislacaoxaspectoimpactoatividade', 'vlegislacaoxempresa', 'vlegislacaoxempresaxpoder', 'vlegislacaoxsituacao',
    'vtaximetro', 'vusuarios', 'vusuarioslista', 'vusuariosxempresas'];

$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$raiz = dirname(__DIR__);
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$relatorio = ['ok' => true, 'migracao' => '460', 'modo' => $aplicar ? 'APLICAR' : 'SIMULACAO', 'banco' => M460_BANCO, 'views' => []];

// ------------------------------------------------------------------ 1. código do projeto
$ignorarDirs = ['vendor', 'node_modules', '.git', 'backups', 'GED', 'ged', 'uploads', 'logs', 'cache', 'tmp', 'temp', 'exportacoes'];
$extensoes = ['php', 'js', 'sql', 'json', 'ini', 'ps1', 'html', 'htm', 'tpl', 'xml', 'yml', 'yaml'];
$padrao = '/(?<![A-Za-z0-9_])(' . implode('|', array_map(static fn($v) => preg_quote($v, '/'), M460_VIEWS)) . ')(?![A-Za-z0-9_])/i';
$codigo = array_fill_keys(M460_VIEWS, []);
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS),
    static function (SplFileInfo $f) use ($ignorarDirs, $extensoes): bool {
        if ($f->isDir()) return !in_array($f->getFilename(), $ignorarDirs, true);
        return in_array(strtolower($f->getExtension()), $extensoes, true) && $f->getSize() < 5 * 1024 * 1024;
    }));
foreach ($it as $f) {
    $caminho = (string)$f->getPathname();
    if (realpath($caminho) === realpath(__FILE__)) continue;
    $rel = str_replace('\\', '/', substr($caminho, strlen($raiz) + 1));
    $linhas = @file($caminho);
    if ($linhas === false) continue;
    foreach ($linhas as $n => $linha) {
        if (!preg_match_all($padrao, $linha, $m)) continue;
        foreach (array_unique(array_map('strtolower', $m[1])) as $v) {
            // alias em SQL ("`usuarios` AS `usuarios_emissor`") não é uso da view
            $alias = (bool)preg_match('/\bAS\s+`?' . preg_quote($v, '/') . '`?(?![A-Za-z0-9_])/i', $linha) && !preg_match('/(FROM|JOIN)\s+`?' . preg_quote($v, '/') . '`?/i', $linha);
            $codigo[$v][] = ['arquivo' => "$rel:" . ($n + 1), 'tipo' => $alias ? 'alias' : (preg_match('#^(database|scripts)/#', $rel) ? 'migracao_script'
                : (preg_match('#^(docs|runtime|storage)/#', $rel) ? 'documentacao' : 'sistema'))];
        }
    }
}

// ------------------------------------------------------------------ 2. bancos
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$geral->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE '%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY TABLE_SCHEMA")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && !str_ends_with((string)$b, '_seguranca_dbp')));
$in = implode(', ', array_map(static fn($v) => $geral->quote($v), M460_VIEWS));
$existe = [];
// só os bancos de empresa do portal (*_dbp); os bancos do sistema antigo (green_*) não contam
foreach ($geral->query("SELECT TABLE_SCHEMA, LOWER(TABLE_NAME) FROM information_schema.VIEWS WHERE TABLE_NAME IN ($in)")->fetchAll(PDO::FETCH_NUM) as [$s, $t])
    if (in_array($s, $bancos, true)) $existe[$t][] = $s;

$pdo = GreenPortalDatabase::connect($env, M460_BANCO, 'GPT');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$defsViews = $pdo->query("SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
$defsRot = $pdo->query("SELECT CONCAT(ROUTINE_TYPE, ' ', ROUTINE_NAME), ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
foreach ($pdo->query("SELECT CONCAT('TRIGGER ', TRIGGER_NAME), ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $d) $defsRot[$k] = $d;

$apagar = [];
foreach (M460_VIEWS as $v) {
    $dep = [];
    foreach ($defsViews as $nome => $def) {
        if (strcasecmp((string)$nome, $v) === 0) continue;
        if (stripos((string)$def, '`' . M460_BANCO . '`.`' . $v . '`') !== false) $dep[] = "VIEW $nome";
    }
    foreach ($defsRot as $nome => $def)
        if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($v, '/') . '(?![A-Za-z0-9_])/i', (string)$def)) $dep[] = (string)$nome;
    $sistema = array_values(array_filter($codigo[$v], static fn($h) => $h['tipo'] === 'sistema'));
    $outros = array_values(array_filter($codigo[$v], static fn($h) => $h['tipo'] !== 'sistema'));
    $emAtlas = in_array(M460_BANCO, $existe[$v] ?? [], true);
    if (!$emAtlas) $rec = 'não existe no gatlas_dbp';
    elseif ($sistema || $dep) $rec = 'em uso';
    elseif (count($existe[$v] ?? []) > 1) $rec = 'verificar (existe também em outros bancos)';
    else { $rec = 'pode apagar'; $apagar[] = $v; }
    $relatorio['views'][$v] = array_filter([
        'bancos' => $existe[$v] ?? [],
        'codigo_sistema' => array_column($sistema, 'arquivo'),
        'codigo_migracoes_scripts_ou_alias' => array_map(static fn($h) => $h['arquivo'] . ($h['tipo'] !== 'migracao_script' ? ' (' . $h['tipo'] . ')' : ''), $outros),
        'dependem_no_banco' => $dep,
        'recomendacao' => $rec,
    ], static fn($x) => $x !== []);
}
$relatorio['resumo'] = ['pode_apagar' => $apagar, 'total_pode_apagar' => count($apagar)];

// ------------------------------------------------------------------ 3. aplicar (backup + DROP) — só com autorização
if ($aplicar && $apagar) {
    $dirBk = $raiz . '/database/backups';
    if (!is_dir($dirBk) && !mkdir($dirBk, 0775, true)) throw new RuntimeException("não consegui criar $dirBk");
    foreach ($apagar as $v) {
        try {
            $ddl = (string)($pdo->query('SHOW CREATE VIEW `' . $v . '`')->fetch(PDO::FETCH_NUM)[1] ?? '');
            if ($ddl === '') throw new RuntimeException('SHOW CREATE VIEW vazio');
            $arq = "$dirBk/460_" . M460_BANCO . "_$v.sql";
            $conteudo = "-- Backup da migração 460 (" . date('Y-m-d H:i:s') . "): view $v do " . M460_BANCO . ". Para recriar, rode este arquivo no banco.\r\n"
                . "USE `" . M460_BANCO . "`;\r\n" . $ddl . ";\r\n";
            if (file_put_contents($arq, $conteudo) === false || filesize($arq) < strlen($ddl)) throw new RuntimeException("backup não gravado ($arq)");
            $pdo->exec('DROP VIEW `' . $v . '`');
            $relatorio['aplicado'][$v] = 'backup ' . substr($arq, strlen($raiz) + 1) . '; view apagada';
        } catch (Throwable $e) { $relatorio['ok'] = false; $relatorio['aplicado'][$v] = 'ERRO: ' . $e->getMessage(); }
    }
}
echo json_encode($relatorio, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($relatorio['ok'] ? 0 : 1);
