<?php
declare(strict_types=1);

/*
 * Migração 504 (13/12/2026) — limpeza do levantamento de TESTE 3 da Crown (simulação), gcrownsim_dbp, criado no reteste da regra
 * do lg675 (federais só no Corporativo; nenhuma proposta estadual/municipal na unidade 7). Aprovado pelo usuário na sequência de 13/12.
 * Mesmo código da migração 496 (Atlas simulação). Só bancos de SIMULAÇÃO (gcrownsim_dbp, gatlassim_dbp); no Atlas o 6 fica sempre.
 * Apaga, pelo sp_crud_delete com a chave CODLEVANT, as linhas de toda tabela do banco que tem a coluna CODLEVANT
 * (propostas, respostas, unidades, histórico…) e por último o ml_levant.
 * Trava: só apaga o levantamento se nenhuma proposta foi APLICADA (nada entrou nos requisitos); senão pula e avisa.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-504-limpar-levantamento-crown-sim.php [--simular] [--banco=gcrownsim_dbp] [--levant=3]
 * É exclusão: rodar primeiro com --simular e mandar o resultado antes de aplicar.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$levs = [3]; $banco = 'gcrownsim_dbp';
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $banco = substr($a, 8);
if (!in_array($banco, ['gcrownsim_dbp', 'gatlassim_dbp'], true)) { echo json_encode(['ok' => false, 'erro' => 'só bancos de simulação (gcrownsim_dbp, gatlassim_dbp)']), PHP_EOL; exit(1); }
foreach ($args as $a) if (str_starts_with($a, '--levant=')) $levs = array_values(array_filter(array_map('intval', explode(',', substr($a, 9)))));
if ($banco === 'gatlassim_dbp') $levs = array_values(array_diff($levs, [6])); // no Atlas (simulação) o 6 fica sempre (referência)
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '504', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'banco' => $banco, 'levantamentos' => []];
try {
    $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = $p->query("SELECT LOWER(c.TABLE_NAME) FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' AND UPPER(c.COLUMN_NAME) = 'CODLEVANT' AND LOWER(c.TABLE_NAME) <> 'ml_levant'");
    $tabelas = $s->fetchAll(PDO::FETCH_COLUMN); $s->closeCursor();
    // filhas primeiro (propostas antes das unidades)
    $peso = static fn(string $t): int => ['ml_levant_proposta' => 0, 'ml_levant_resposta' => 1, 'ml_levant_unidade' => 9][$t] ?? 5;
    usort($tabelas, static fn($a, $b) => $peso($a) <=> $peso($b));
    $rel['tabelas_com_codlevant'] = $tabelas;
    $conta = static function (string $t, int $id) use ($p): int { $s = $p->prepare('SELECT COUNT(*) FROM `' . $t . '` WHERE CODLEVANT = ?'); $s->execute([$id]); $n = (int)$s->fetchColumn(); $s->closeCursor(); return $n; };
    $del = static function (string $t, int $id) use ($p): void { $s = $p->prepare('CALL sp_crud_delete(?, ?)'); $s->execute([$t, json_encode(['CODLEVANT' => $id])]); while ($s->nextRowset()) {} $s->closeCursor(); };
    foreach ($levs as $id) {
        $lev = MigracaoCrud::primeiro($p, 'ml_levant', ['CODLEVANT' => $id]);
        if (!$lev) { $rel['levantamentos'][$id] = 'não existe'; continue; }
        $lev = array_change_key_case($lev, CASE_UPPER);
        $s = $p->prepare('SELECT DECISAO, COUNT(*) n FROM ml_levant_proposta WHERE CODLEVANT = ? GROUP BY DECISAO'); $s->execute([$id]);
        $dec = array_map('intval', $s->fetchAll(PDO::FETCH_KEY_PAIR)); $s->closeCursor();
        $info = ['situacao' => $lev['SITUACAO'] ?? '', 'criado' => $lev['DATADECRIACAO'] ?? ($lev['CRIADO_EM'] ?? ''), 'propostas_por_decisao' => $dec, 'linhas' => []];
        foreach ($tabelas as $t) $info['linhas'][$t] = $conta($t, $id);
        if (!empty($dec['APLICADA'])) { $info['acao'] = 'PULADO: tem propostas aplicadas'; $rel['levantamentos'][$id] = $info; continue; }
        if ($simular) { $info['acao'] = 'será excluído'; $rel['levantamentos'][$id] = $info; continue; }
        foreach ($tabelas as $t) if ($info['linhas'][$t]) $del($t, $id);
        $del('ml_levant', $id);
        $info['acao'] = 'excluído'; $info['sobrou'] = array_sum(array_map(static fn($t) => $conta($t, $id), $tabelas)) + count(MigracaoCrud::selecionar($p, 'ml_levant', ['CODLEVANT' => $id]));
        $rel['levantamentos'][$id] = $info;
    }
    $rel['ficam'] = array_map(static fn($l) => (int)array_change_key_case($l, CASE_UPPER)['CODLEVANT'], MigracaoCrud::selecionar($p, 'ml_levant'));
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
