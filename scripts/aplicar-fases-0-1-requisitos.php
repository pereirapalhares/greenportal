<?php
declare(strict_types=1);

/*
 * Fases 0 e 1 do plano de requisitos (10/12/2026, aprovadas pelo usuário — claude/plano-proximas-fases-requisitos-10-12-2026.md).
 *  A. Fase 0: descartar os levantamentos por planilha de TESTE da MODELO (gmodelo_dbp): propostas, respostas, unidades e o
 *     levantamento, e as respostas das perguntas-chave que vieram da planilha (ml_aplicab_resposta_chave, ORIGEM = PLANILHA).
 *     Os requisitos da MODELO não mudam (as inclusões/trocas do teste já foram desfeitas em 09/12).
 *  B. Fase 1: UF/cidade das unidades da Atlas cujo nome não deixa dúvida e que ficaram vazias na migração 478
 *     (só preenche campo vazio).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-fases-0-1-requisitos.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$lc = static fn(array $l): array => array_change_key_case($l, CASE_UPPER);

// A. MODELO
try {
    $p = GreenPortalDatabase::connect($env, 'gmodelo_dbp', 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $del = static function (string $t, array $k) use ($p): void { $s = $p->prepare('CALL sp_crud_delete(?, ?)'); $s->execute([$t, json_encode($k)]); while ($s->nextRowset()) {} $s->closeCursor(); };
    $levs = MigracaoCrud::existe($p, 'ml_levant') ? array_map($lc, MigracaoCrud::selecionar($p, 'ml_levant')) : [];
    $a = ['levantamentos' => []];
    foreach ($levs as $l) {
        $id = (int)$l['CODLEVANT'];
        $n = [];
        foreach (['ml_levant_proposta', 'ml_levant_resposta', 'ml_levant_unidade'] as $t) $n[$t] = MigracaoCrud::existe($p, $t) ? count(MigracaoCrud::selecionar($p, $t, ['CODLEVANT' => $id])) : 0;
        $propostas = MigracaoCrud::existe($p, 'ml_levant_proposta') ? array_count_values(array_map(static fn($x) => (string)(array_change_key_case($x, CASE_UPPER)['DECISAO'] ?? ''), MigracaoCrud::selecionar($p, 'ml_levant_proposta', ['CODLEVANT' => $id]))) : [];
        $a['levantamentos'][$id] = ['arquivo' => $l['ARQUIVO'] ?? '', 'situacao' => $l['SITUACAO'] ?? '', 'linhas' => $n, 'propostas_por_decisao' => $propostas, 'acao' => $simular ? 'será excluído' : 'excluído'];
        if (!$simular) { foreach (['ml_levant_proposta', 'ml_levant_resposta', 'ml_levant_unidade'] as $t) if ($n[$t]) $del($t, ['CODLEVANT' => $id]); $del('ml_levant', ['CODLEVANT' => $id]); }
    }
    if (MigracaoCrud::existe($p, 'ml_aplicab_resposta_chave')) {
        $r = MigracaoCrud::selecionar($p, 'ml_aplicab_resposta_chave', ['ORIGEM' => 'PLANILHA']);
        $a['respostas_chave_da_planilha'] = count($r) . ($simular ? ' serão excluídas' : ' excluídas');
        if (!$simular && $r) $del('ml_aplicab_resposta_chave', ['ORIGEM' => 'PLANILHA']);
    }
    $rel['A_modelo'] = $a;
} catch (Throwable $e) { $rel['A_modelo'] = 'ERRO: ' . $e->getMessage(); $rel['ok'] = false; }

// B. Atlas — por CODUNIDADE (nomes conferidos no resultado da 478); o nome tem de conter a cidade
$mapa = [93 => ['DF', 'Brasília'], 94 => ['GO', 'Goiânia'], 98 => ['SP', 'Santos'], 101 => ['SP', 'Osasco'], 102 => ['CE', 'Fortaleza'], 103 => ['PR', 'Curitiba']];
try {
    $p = GreenPortalDatabase::connect($env, 'gatlas_dbp', 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($mapa as $cod => [$uf, $cid]) {
        $u = MigracaoCrud::primeiro($p, 'unidades', ['CODUNIDADE' => $cod]);
        if (!$u) { $rel['B_atlas'][$cod] = 'unidade não encontrada'; continue; }
        $u = $lc($u);
        $nome = trim((string)$u['DSCUNIDADE']);
        if (mb_stripos($nome, $cid) === false) { $rel['B_atlas'][$cod] = "nome '$nome' não cita $cid — não gravado"; continue; }
        $d = [];
        if (trim((string)($u['UF'] ?? '')) === '') $d['UF'] = $uf;
        if (trim((string)($u['CIDADE'] ?? '')) === '') $d['CIDADE'] = $cid;
        $rel['B_atlas'][$cod . ' ' . $nome] = $d ? ($simular ? 'será gravado: ' : 'gravado: ') . json_encode($d, JSON_UNESCAPED_UNICODE) : 'já preenchida';
        if ($d && !$simular) MigracaoCrud::atualizar($p, 'unidades', ['CODUNIDADE' => $cod], $d);
    }
} catch (Throwable $e) { $rel['B_atlas'] = 'ERRO: ' . $e->getMessage(); $rel['ok'] = false; }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
