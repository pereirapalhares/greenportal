<?php
declare(strict_types=1);

/*
 * Diagnóstico (SÓ LEITURA, 12/12/2026) — compara as propostas do "Sugerir pela base" de uma empresa de simulação com a base real
 * montada pelos consultores (exercício cego, como o da Crown em 11/12).
 * Padrão: Atlas (simulação) gatlassim_dbp × Atlas real gatlas_dbp, último levantamento com ORIGEM = BASE.
 * Unidades casadas pelo nome (sem o prefixo "Atlas Sim - "). Unidades de agrupamento da base real (ex.: "Filiais Federal",
 * "Filiais SP Campinas Osasco Santos") somam às unidades reais que representam (regras em $AGRUPA abaixo).
 * Mede, por unidade, por âmbito (Federal/Estadual/Municipal/Outros) e por faixa de confiança: propostas, acertos, precisão, cobertura;
 * e o que falta por prefixo do código (RES, NT, LB…). Amostras do que falta e do que sobra em storage\diag\comparar-<sim>.json.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-comparar-levantamento-base.php [--sim=gatlassim_dbp] [--real=gatlas_dbp] [--levant=N] > C:\Temp\cmp.json
 * 13/12/2026 (piloto KW): --levant aceita vários ("7,6": junta as propostas, fica a maior confiança de cada lei) e --unidade=N mede
 * só essa unidade da simulação. Propostas sem confiança (lei do tema com resposta Sim) contam só em TODAS.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

ini_set('memory_limit', '1536M');
@set_time_limit(0);
$args = []; foreach (array_slice($argv ?? [], 1) as $a) if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) $args[$m[1]] = $m[2] ?? '1';
$sim = (string)($args['sim'] ?? 'gatlassim_dbp'); $real = (string)($args['real'] ?? 'gatlas_dbp'); $levList = array_values(array_filter(array_map('intval', explode(',', (string)($args['levant'] ?? '0'))))); $levant = $levList[0] ?? 0; $soUnidade = (int)($args['unidade'] ?? 0);
$t0 = microtime(true);
$rel = ['ok' => true, 'somente_leitura' => true, 'sim' => $sim, 'real' => $real];
// unidade de agrupamento da base real => unidades da simulação que ela representa (nomes sem prefixo; '*' = todas exceto as listadas em 'exceto')
$AGRUPA = [
    'Filiais Federal' => ['*', 'exceto' => ['1. KW Fábrica', '2. KG Matriz']],
    'Filiais SP Campinas Osasco Santos' => ['SPI - Campinas', 'SPL - Santos', 'TMC - Osasco'],
];
$norm = static fn(string $s): string => mb_strtolower(trim(preg_replace('/^\s*atlas\s+sim\s*-\s*/iu', '', $s) ?? $s));
$U = static fn(array $r): array => array_change_key_case($r, CASE_UPPER);

try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $ps = GreenPortalDatabase::connect($env, $sim, 'GPT');
    $pr = GreenPortalDatabase::connect($env, $real, 'GPT');
    foreach ([$leg, $ps, $pr] as $x) $x->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $ambs = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $r) { $r = $U($r); $ambs[(int)$r['CODAMBITO']] = (string)$r['DSCAMBITO']; }
    $grupo = static function (string $a): string { $a = mb_strtoupper($a); return str_contains($a, 'FEDERAL') ? 'Federal' : (str_starts_with($a, 'ESTADUAL') ? 'Estadual' : (str_starts_with($a, 'MUNICIPAL') ? 'Municipal' : 'Outros')); };
    $lei = []; foreach (MigracaoCrud::selecionar($leg, 'legislacao') as $r) { $r = $U($r); $lei[(int)$r['CODLEGISLACAO']] = ['cod' => (string)$r['CODIGO'], 'amb' => $grupo($ambs[(int)$r['CODAMBITO']] ?? ''), 'sit' => (string)($r['SITUACAO_DA_LEI'] ?? '')]; }
    $prefixo = static fn(string $c): string => preg_match('/^[A-Z]+/', $c, $m) ? $m[0] : '?';

    // levantamento
    $levs = array_map($U, MigracaoCrud::selecionar($ps, 'vw_ml_levant'));
    if (!$levant) { usort($levs, static fn($a, $b) => (int)$b['CODLEVANT'] <=> (int)$a['CODLEVANT']); foreach ($levs as $l) if (strtoupper((string)($l['ORIGEM'] ?? '')) === 'BASE') { $levant = (int)$l['CODLEVANT']; break; } }
    if (!$levList) $levList = [$levant];
    $rel['levantamento'] = implode(',', $levList);
    $props = []; $unsLev = [];
    foreach ($levList as $lv) {
        $props = array_merge($props, array_values(array_filter(array_map($U, MigracaoCrud::selecionar($ps, 'vw_ml_levant_proposta', ['CODLEVANT' => $lv], 60000)), static fn($x) => (int)$x['CODLEVANT'] === $lv && (string)$x['ACAO'] === 'INCLUIR' && (!$soUnidade || (int)$x['CODUNIDADE'] === $soUnidade))));
        $unsLev = array_merge($unsLev, array_values(array_filter(array_map($U, MigracaoCrud::selecionar($ps, 'vw_ml_levant_unidade', ['CODLEVANT' => $lv])), static fn($x) => (int)$x['CODLEVANT'] === $lv && (!$soUnidade || (int)$x['CODUNIDADE'] === $soUnidade))));
    }
    $rel['unidades_do_levantamento'] = array_map(static fn($x) => ['unidade' => (int)$x['CODUNIDADE'], 'situacao' => (string)$x['SITUACAO'], 'resumo' => mb_substr((string)($x['RESUMO'] ?? ''), 0, 200)], $unsLev);

    $nomeSim = []; foreach (MigracaoCrud::selecionar($ps, 'vw_unidades_grid') as $r) { $r = $U($r); $nomeSim[(int)$r['CODUNIDADE']] = (string)$r['DSCUNIDADE']; }
    $nomeReal = []; foreach (MigracaoCrud::selecionar($pr, 'vw_unidades_grid') as $r) { $r = $U($r); $nomeReal[(int)$r['CODUNIDADE']] = (string)$r['DSCUNIDADE']; }
    $simPorNome = []; foreach ($nomeSim as $cu => $n) $simPorNome[$norm($n)] = $cu;
    $nomesMedidos = $soUnidade ? array_intersect_key($nomeSim, [$soUnidade => 1]) : $nomeSim;

    // base real → conjunto esperado por unidade da simulação
    $esperado = []; $semPar = [];
    foreach (MigracaoCrud::selecionar($pr, 'legislacaoxempresa') as $r) {
        $r = $U($r); $nr = $nomeReal[(int)$r['CODUNIDADE']] ?? ''; $c = (int)$r['CODLEGISLACAO'];
        $alvos = [];
        if (isset($simPorNome[$norm($nr)])) $alvos = [$simPorNome[$norm($nr)]];
        else foreach ($AGRUPA as $ag => $lista) if ($norm($ag) === $norm($nr)) {
            if (($lista[0] ?? '') === '*') { $ex = array_map($norm, (array)($lista['exceto'] ?? [])); foreach ($simPorNome as $n => $cu) if (!in_array($n, $ex, true)) $alvos[] = $cu; }
            else foreach ($lista as $k => $n) if (is_int($k) && isset($simPorNome[$norm($n)])) $alvos[] = $simPorNome[$norm($n)];
        }
        if (!$alvos) { $semPar[$nr] = ($semPar[$nr] ?? 0) + 1; continue; }
        foreach ($alvos as $cu) $esperado[$cu][$c] = true;
    }
    $rel['base_real_sem_unidade_correspondente'] = $semPar;

    // propostas por unidade
    $prop = [];
    foreach ($props as $x) { $cu = (int)$x['CODUNIDADE']; $cl = (int)$x['CODLEGISLACAO']; $prop[$cu][$cl] = max($prop[$cu][$cl] ?? 0.0, (float)($x['CONFIANCA'] ?? 0)); }

    $faixas = ['ALTA' => 0.8, 'ALTA+MEDIA' => 0.6, 'TODAS' => 0.0];
    $vazio = static fn() => ['propostas' => 0, 'consultores' => 0, 'acertos' => 0];
    $tot = []; $porUn = []; $porAmb = []; $faltaPref = []; $sobraPref = []; $amFalta = []; $amSobra = [];
    foreach ($nomesMedidos as $cu => $nome) {
        $esp = $esperado[$cu] ?? []; $pp = $prop[$cu] ?? [];
        foreach ($faixas as $fx => $lim) {
            $sel = array_filter($pp, static fn($v) => $v >= $lim);
            $ac = count(array_intersect_key($sel, $esp));
            $tot[$fx] ??= $vazio(); $porUn[$nome][$fx] ??= $vazio();
            foreach (['propostas' => count($sel), 'consultores' => count($esp), 'acertos' => $ac] as $k => $v) { $tot[$fx][$k] += $v; $porUn[$nome][$fx][$k] += $v; }
            foreach (['sel' => $sel, 'esp' => $esp] as $q => $conj) foreach ($conj as $c => $_) {
                $a = $lei[$c]['amb'] ?? 'Outros'; $porAmb[$a][$fx] ??= $vazio();
                if ($q === 'sel') { $porAmb[$a][$fx]['propostas']++; if (isset($esp[$c])) $porAmb[$a][$fx]['acertos']++; } else $porAmb[$a][$fx]['consultores']++;
            }
        }
        foreach ($esp as $c => $_) if (!isset($pp[$c])) { $p = $prefixo($lei[$c]['cod'] ?? ''); $faltaPref[$p] = ($faltaPref[$p] ?? 0) + 1; if (count($amFalta[$nome] ?? []) < 15) $amFalta[$nome][] = ($lei[$c]['cod'] ?? $c) . ' (' . ($lei[$c]['amb'] ?? '?') . ')'; }
        foreach ($pp as $c => $v) if (!isset($esp[$c]) && $v >= 0.8) { $p = $prefixo($lei[$c]['cod'] ?? ''); $sobraPref[$p] = ($sobraPref[$p] ?? 0) + 1; if (count($amSobra[$nome] ?? []) < 15) $amSobra[$nome][] = ($lei[$c]['cod'] ?? $c) . ' ' . round($v * 100) . '%'; }
    }
    $taxa = static function (array &$m): void { foreach ($m as &$v) { $v['precisao'] = $v['propostas'] ? round(100 * $v['acertos'] / $v['propostas']) . '%' : '-'; $v['cobertura'] = $v['consultores'] ? round(100 * $v['acertos'] / $v['consultores']) . '%' : '-'; } unset($v); };
    $taxa($tot); foreach ($porUn as &$x) $taxa($x); unset($x); foreach ($porAmb as &$x) $taxa($x); unset($x);
    arsort($faltaPref); arsort($sobraPref);
    $rel['propostas_incluir'] = count($props);
    $rel['empresa'] = $tot;
    $rel['por_ambito'] = $porAmb;
    $rel['por_unidade'] = $porUn;
    $rel['falta_por_prefixo'] = array_slice($faltaPref, 0, 15, true);
    $rel['sobra_alta_por_prefixo'] = array_slice($sobraPref, 0, 15, true);
    @mkdir(dirname(__DIR__) . '/storage/diag', 0775, true);
    file_put_contents(dirname(__DIR__) . '/storage/diag/comparar-' . $sim . ($soUnidade ? '-u' . $soUnidade : '') . '-' . str_replace(',', '_', implode(',', $levList)) . '.json', json_encode(['falta' => $amFalta, 'sobra_alta' => $amSobra] + $rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $rel['amostras'] = 'storage\\diag\\comparar-' . $sim . ($soUnidade ? '-u' . $soUnidade : '') . '-' . str_replace(',', '_', implode(',', $levList)) . '.json';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
