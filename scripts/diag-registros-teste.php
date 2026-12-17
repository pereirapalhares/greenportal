<?php
declare(strict_types=1);

/*
 * Diagnóstico (só leitura, 17/12/2026, teste de usabilidade da Crown): procura registros de TESTE num banco de empresa.
 * Varre as tabelas (não as views) e, nas colunas de texto curtas que parecem nome/título/descrição, as linhas com a palavra
 * inteira "teste"/"testes"/"test". Para cada tabela com achados: a chave primária, até 30 linhas (chave + texto) e as tabelas
 * filhas (chaves estrangeiras que apontam para ela). Nada é gravado.
 * Uso: php scripts\diag-registros-teste.php [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$banco = 'gcrown_dbp';
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $banco = strtolower(substr($a, 8));
if (!preg_match('/^g[a-z0-9_]+_dbp$/', $banco)) exit("banco inválido\n");
$rel = ['ok' => true, 'banco' => $banco, 'modo' => 'SO_LEITURA', 'tabelas' => []];
try {
    $env = GreenPortalDatabase::env();
    $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cols = $p->query("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' AND c.DATA_TYPE IN ('varchar', 'char') AND c.CHARACTER_MAXIMUM_LENGTH BETWEEN 10 AND 1000
          AND (c.COLUMN_NAME REGEXP '(nome|razao|fantasia|titulo|descri|^dsc|assunto|denomina|identifica)')
          AND t.TABLE_NAME NOT REGEXP '(log|historico|auditoria|alerta|email|busca_|embedding|fila|task|ia_|backup)'
        ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
    $porTabela = [];
    foreach ($cols as $c) $porTabela[$c['TABLE_NAME']][] = $c['COLUMN_NAME'];
    $pk = static function (string $t) use ($p): array {
        $s = $p->prepare("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION");
        $s->execute([$t]); return $s->fetchAll(PDO::FETCH_COLUMN);
    };
    $filhas = static function (string $t) use ($p): array {
        $s = $p->prepare('SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ?');
        $s->execute([$t]); return array_map(static fn($r) => $r['TABLE_NAME'] . '.' . $r['COLUMN_NAME'] . ' → ' . $r['REFERENCED_COLUMN_NAME'], $s->fetchAll(PDO::FETCH_ASSOC));
    };
    $rx = '(^|[^[:alpha:]])(teste|testes|test)([^[:alpha:]]|$)';
    foreach ($porTabela as $t => $cs) {
        $chave = $pk($t);
        $onde = implode(' OR ', array_map(static fn($c) => "LOWER(`$c`) REGEXP '$rx'", $cs));
        $n = (int)$p->query("SELECT COUNT(*) FROM `$t` WHERE $onde")->fetchColumn();
        if ($n === 0) continue;
        $sel = implode(', ', array_map(static fn($c) => "`$c`", array_unique(array_merge($chave, $cs))));
        $linhas = $p->query("SELECT $sel FROM `$t` WHERE $onde LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($linhas as &$l) foreach ($l as $k => $v) { if ($v === null || $v === '') unset($l[$k]); else $l[$k] = mb_substr((string)$v, 0, 120); }
        unset($l);
        $rel['tabelas'][$t] = ['achados' => $n, 'chave' => $chave, 'colunas' => $cs, 'filhas' => $filhas($t), 'linhas' => $linhas];
    }
    $rel['resumo'] = array_map(static fn($x) => $x['achados'], $rel['tabelas']);
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
