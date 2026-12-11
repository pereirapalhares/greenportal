<?php
declare(strict_types=1);

/*
 * Exclui uma empresa criada pela Nova empresa (10/12/2026) — feito para a empresa de TESTE (ex.: gtesteclaude_dbp).
 * Segurança: só aceita um banco que esteja num processo da tabela empresa_nova (CRIADA / ERRO / CRIANDO); empresas reais
 * (migradas do legado) são recusadas. --simular lista tudo o que será apagado (tabelas do banco com nº de linhas e as linhas
 * do universal); sem --simular: apaga as linhas do universal (empresa, configuração do banco, módulos e o que mais tiver o
 * codempresa ou o nome do banco), faz DROP DATABASE e devolve o processo para RASCUNHO (o rascunho fica, para criar de novo).
 * Uso: php scripts\excluir-empresa-teste.php --banco=gtesteclaude_dbp --simular   /   ... --banco=gtesteclaude_dbp
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
set_time_limit(0);
$simular = in_array('--simular', $argv ?? [], true); $banco = '';
foreach ($argv ?? [] as $a) if (preg_match('/^--banco=(g[a-z0-9]{2,40}_dbp)$/', $a, $m)) $banco = $m[1];
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'banco' => $banco];
try {
    if ($banco === '') throw new RuntimeException('informe --banco=gnome_dbp');
    if (in_array($banco, ['gmodelo_dbp', 'gmodelo2_dbp', 'guniversal_dbp', 'glegislacao_dbp'], true)) throw new RuntimeException('banco protegido');
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL'); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $proc = null; foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); if (strcasecmp((string)$l['BANCO'], $banco) === 0 && in_array($l['SITUACAO'], ['CRIADA', 'ERRO', 'CRIANDO'], true)) $proc = $l; }
    if (!$proc) throw new RuntimeException("$banco não foi criado pela Nova empresa (sem processo CRIADA/ERRO): recusado");
    $emp = null; foreach (MigracaoCrud::selecionar($u, 'empresa') as $e) { $e = array_change_key_case($e); if (strcasecmp((string)$e['banco_dados'], $banco) === 0) $emp = $e; }
    $cod = $emp ? (int)$emp['codempresa'] : (int)($proc['CODEMPRESA'] ?? 0);
    if ($emp && (int)($emp['codigo_legado'] ?? 0) > 0) throw new RuntimeException('a empresa tem código do legado (empresa real): recusado');
    $rel['processo'] = (int)$proc['CODNOVA'] . ' · ' . $proc['NOME']; $rel['codempresa'] = $cod;
    $dbHost = (string)($env['GPT_DB_HOST'] ?? '127.0.0.1'); $dbPort = (string)($env['GPT_DB_PORT'] ?? '3306');
    $server = new PDO('mysql:host=' . $dbHost . ';port=' . $dbPort . ';charset=utf8mb4', (string)($env['GPT_DB_USERNAME'] ?? ''), (string)($env['GPT_DB_PASSWORD'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $s = $server->prepare("SELECT TABLE_NAME, TABLE_TYPE, TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?"); $s->execute([$banco]);
    $tabs = $s->fetchAll(PDO::FETCH_ASSOC);
    $comLinhas = []; foreach ($tabs as $t) if ($t['TABLE_TYPE'] === 'BASE TABLE' && (int)$t['TABLE_ROWS'] > 0) $comLinhas[$t['TABLE_NAME']] = (int)$t['TABLE_ROWS'];
    arsort($comLinhas);
    $rel['banco_sera_apagado'] = $tabs ? count($tabs) . ' tabela(s)/view(s); com linhas (aprox.): ' . json_encode($comLinhas, JSON_UNESCAPED_UNICODE) : 'banco não existe';
    // universal: tabelas com codempresa ou banco/banco_dados
    $s = $server->prepare("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
        WHERE c.TABLE_SCHEMA = ? AND LOWER(c.COLUMN_NAME) IN ('codempresa','banco_dados','banco','banco_novo') AND c.TABLE_NAME <> 'empresa_nova'");
    $s->execute([(string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp')]);
    $apagar = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $col = $c['COLUMN_NAME']; $val = strtolower($col) === 'codempresa' ? $cod : $banco;
        if (strtolower($col) === 'codempresa' && $cod < 1) continue;
        $linhas = array_filter(MigracaoCrud::selecionar($u, $c['TABLE_NAME']), static fn($r) => (string)(array_change_key_case($r)[strtolower($col)] ?? '') === (string)$val);
        if ($linhas) $apagar[$c['TABLE_NAME'] . '.' . $col] = [$c['TABLE_NAME'], $col, $val, count($linhas)];
    }
    // 11/12/2026: filhas antes da empresa (fk_empresa_migracao_empresa etc.): a tabela empresa vai por último
    uksort($apagar, static fn($x, $y) => [(int)str_starts_with($x, 'empresa.'), $x] <=> [(int)str_starts_with($y, 'empresa.'), $y]);
    $rel['universal_sera_apagado'] = array_map(static fn($a) => $a[3] . ' linha(s) com ' . $a[1] . ' = ' . $a[2], $apagar);
    if ($simular) { echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL; exit(0); }
    foreach ($apagar as $k => [$t, $col, $val]) { $st = $u->prepare('CALL sp_crud_delete(?, ?)'); $st->execute([$t, json_encode([$col => $val])]); while ($st->nextRowset()) {} $st->closeCursor(); $rel['apagado'][] = $k; }
    if ($tabs) { $server->exec('DROP DATABASE `' . str_replace('`', '``', $banco) . '`'); $rel['apagado'][] = "DROP DATABASE $banco"; }
    MigracaoCrud::atualizar($u, 'empresa_nova', ['CODNOVA' => (int)$proc['CODNOVA']], ['SITUACAO' => 'RASCUNHO', 'CODEMPRESA' => null, 'LOG' => trim((string)$proc['LOG'] . "\n" . date('d/m/Y H:i') . " excluída pelo excluir-empresa-teste"), 'ALTERADO_EM' => date('Y-m-d H:i:s')]);
    $rel['processo_volta_para'] = 'RASCUNHO';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
