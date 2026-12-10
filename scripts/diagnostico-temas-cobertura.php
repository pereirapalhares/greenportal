<?php
declare(strict_types=1);

/*
 * Diagnóstico 3 (somente leitura, 10/12/2026) — cobertura do RASCUNHO de temas de aplicabilidade (database/480_temas_rascunho.json).
 *  1. BASE por empresa: norma (tipo + número + âmbito) presente em >= --base (75%) das empresas que têm leis daquele âmbito
 *     (mínimo 2 empresas) → proposta sem pergunta (pacote padrão da consultoria por local).
 *  2. TEMAS: cada lei vigente cai nos temas cujo regex casa com algum dos seus assuntos; sem casar, pelo prefixo do código
 *     (EA, EL, RS…) quando o tema tem prefixo. Mostra leis, vínculos, unidades e empresas por tema, assuntos que casaram e exemplos.
 *  3. O que sobra sem tema (assuntos mais frequentes), para ajustar o rascunho.
 * Leis revogadas ficam fora. Nada é gravado.
 *
 * 10/12 (2ª rodada): tema com pergunta prevalece sobre a base; temas com "anexar_a" contam como anexo da pergunta da NR.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-temas-cobertura.php [--base=0.75] > C:\Temp\temas2.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$limBase = 0.75;
foreach ($argv ?? [] as $a) if (preg_match('/^--base=([0-9.]+)$/', $a, $m)) $limBase = max(0.3, min(1.0, (float)$m[1]));
$lc = static fn(array $l): array => array_change_key_case($l);
$pega = static function (array $l, array $nomes) { foreach ($nomes as $n) if (array_key_exists($n, $l) && $l[$n] !== null && $l[$n] !== '') return $l[$n]; return null; };
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'base_min_fracao_empresas_do_ambito' => $limBase];
$t0 = microtime(true);
try {
    $temas = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true);
    if (!is_array($temas)) throw new RuntimeException('database/480_temas_rascunho.json não encontrado');
    foreach ($temas as &$t) { $t['re'] = '/' . str_replace('/', '\/', $t['regex']) . '/iu'; if (@preg_match($t['re'], '') === false) throw new RuntimeException('regex inválido em ' . $t['codigo']); } unset($t);

    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $perg = []; foreach (MigracaoCrud::selecionar($leg, 'aplicab_pergunta') as $p) { $p = $lc($p); $perg[(int)$p['codaplicabpergunta']] = (string)$p['situacao']; }
    $cobertaNR = []; foreach (MigracaoCrud::selecionar($leg, 'aplicab_pergunta_lei') as $r) { $r = $lc($r); if (($perg[(int)$r['codaplicabpergunta']] ?? '') === 'APROVADA') $cobertaNR[(int)$r['codlegislacao']] = true; }
    $tipos = []; foreach (MigracaoCrud::selecionar($leg, 'tipos') as $t) { $t = $lc($t); $tipos[(int)($t['codtipo'] ?? 0)] = trim((string)($t['dsctipo'] ?? '')); }
    $ambitos = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) { $a = $lc($a); $ambitos[(int)($a['codambito'] ?? 0)] = trim((string)($a['dscambito'] ?? '')); }
    $assuntoNome = []; foreach (MigracaoCrud::selecionar($leg, 'assuntos') as $a) { $a = $lc($a); $assuntoNome[(int)($a['codassunto'] ?? 0)] = trim((string)($a['dscassunto'] ?? '')); }
    $assuntosLei = []; foreach (MigracaoCrud::selecionar($leg, 'legislacaoxassunto') as $r) { $r = $lc($r); $n = $assuntoNome[(int)($r['codassunto'] ?? 0)] ?? ''; if ($n !== '') $assuntosLei[(int)$r['codlegislacao']][$n] = true; }

    $porLei = []; $unidades = [];
    foreach (EmpresasBancos::lista($env) as $banco) {
        try {
            $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if (!MigracaoCrud::existe($p, 'legislacaoxempresa')) continue;
            foreach (MigracaoCrud::selecionar($p, 'legislacaoxempresa') as $r) {
                $r = $lc($r); $cod = (int)($r['codlegislacao'] ?? 0); if ($cod <= 0) continue;
                $u = $banco . ':' . (int)($r['codunidade'] ?? 0); $porLei[$cod][$u] = true; $unidades[$u] = $banco;
            }
        } catch (Throwable $e) { $rel['avisos'][] = $banco . ': ' . $e->getMessage(); }
    }
    $lei = [];
    foreach (array_keys($porLei) as $cod) {
        $l = MigracaoCrud::primeiro($leg, 'legislacao', ['CODLEGISLACAO' => $cod]); if (!$l) continue; $l = $lc($l);
        $sit = (string)($pega($l, ['situacao_da_lei', 'situacao', 'situacaodalei', 'status']) ?? '');
        if (stripos($sit, 'revog') !== false) continue;
        $tipo = $tipos[(int)($l['codtipo'] ?? 0)] ?? '?'; $nr = trim((string)($pega($l, ['nr', 'numero']) ?? '')); $ano = trim((string)($pega($l, ['ano']) ?? ''));
        $codigo = (string)$pega($l, ['codigo']);
        $lei[$cod] = ['codigo' => $codigo, 'prefixo' => preg_match('/^[A-Z]+/', $codigo, $m) ? $m[0] : '', 'ambito' => $ambitos[(int)($l['codambito'] ?? 0)] ?? '?',
            'norma' => $tipo . ' ' . ($nr !== '' ? $nr : $codigo) . (preg_match('/^(NR|NBR|Norma)/i', $tipo) || $ano === '' ? '' : '/' . $ano)];
    }

    // 1. BASE por empresa
    $empAmb = []; $empNorma = []; $leisNorma = [];
    foreach ($lei as $cod => $l) {
        $k = $l['norma'] . ' · ' . $l['ambito']; $leisNorma[$k][] = $cod;
        foreach ($porLei[$cod] as $u => $_) { $empAmb[$l['ambito']][$unidades[$u]] = true; $empNorma[$k][$unidades[$u]] = true; }
    }
    $base = []; $baseLista = [];
    foreach ($empNorma as $k => $emps) {
        $amb = substr($k, strrpos($k, ' · ') + 4); $den = count($empAmb[$amb] ?? []);
        if ($den >= 2 && count($emps) / $den >= $limBase) {
            foreach ($leisNorma[$k] as $cod) if (!isset($cobertaNR[$cod])) $base[$cod] = true;
            $baseLista[$amb][] = $k . ' (' . count($emps) . '/' . $den . ')';
        }
    }
    $porAmb = array_map('count', $baseLista); arsort($porAmb);

    // 2. TEMAS
    $stat = []; foreach ($temas as $t) $stat[$t['codigo']] = ['tema' => $t['nome'], 'pergunta' => $t['pergunta'], 'tipo' => !empty($t['anexar_a']) ? 'anexo ' . implode('/', $t['anexar_a']) : (!empty($t['base']) ? 'base' : 'pergunta'), 'leis' => 0, 'leis_base' => 0, 'vinculos' => 0, 'unidades' => [], 'empresas' => [], 'ambitos' => [], 'assuntos' => [], 'exemplos' => [], 'por_prefixo' => 0];
    $tot = ['vinculos' => 0, 'nr' => 0, 'tema' => 0, 'anexo_nr' => 0, 'base' => 0, 'tema_base' => 0, 'prefixo' => 0, 'sem_tema' => 0];
    $semTema = []; $semTemaPref = [];
    foreach ($lei as $cod => $l) {
        $n = count($porLei[$cod]); $tot['vinculos'] += $n;
        if (isset($cobertaNR[$cod])) { $tot['nr'] += $n; continue; }
        $ass = array_keys($assuntosLei[$cod] ?? []);
        $achou = []; $casou = [];
        foreach ($temas as $t) foreach ($ass as $a) if (preg_match($t['re'], $a)) { $achou[$t['codigo']] = $t; $casou[$t['codigo']][] = $a; break; }
        $porPref = false;
        if (!$achou) foreach ($temas as $t) if ($l['prefixo'] !== '' && in_array($l['prefixo'], $t['prefixos'], true)) { $achou[$t['codigo']] = $t; $porPref = true; break; }
        // Regra (10/12): tema com pergunta prevalece sobre a base por empresa; tema anexado a NR vai para a pergunta da NR.
        $comPergunta = array_filter($achou, static fn($t) => empty($t['base']) && empty($t['anexar_a']));
        $anexo = array_filter($achou, static fn($t) => !empty($t['anexar_a']));
        $ehBase = isset($base[$cod]) && !$comPergunta && !$anexo;
        if ($comPergunta && !$porPref) $tot['tema'] += $n;
        elseif ($anexo) $tot['anexo_nr'] += $n;
        elseif ($ehBase) $tot['base'] += $n;
        elseif (!$achou) { $tot['sem_tema'] += $n; foreach ($ass ?: ['(sem assunto)'] as $a) $semTema[$a] = ($semTema[$a] ?? 0) + $n; $semTemaPref[$l['prefixo']] = ($semTemaPref[$l['prefixo']] ?? 0) + $n; }
        elseif ($porPref) $tot['prefixo'] += $n;
        else $tot['tema_base'] += $n;
        foreach ($achou as $c => $t) {
            $s = &$stat[$c];
            $s['leis']++; if (isset($base[$cod])) $s['leis_base']++; $s['vinculos'] += $n; if ($porPref) $s['por_prefixo']++;
            foreach ($porLei[$cod] as $u => $_) { $s['unidades'][$u] = true; $s['empresas'][$unidades[$u]] = true; }
            $s['ambitos'][$l['ambito']] = true;
            foreach ($casou[$c] ?? [] as $a) $s['assuntos'][$a] = ($s['assuntos'][$a] ?? 0) + $n;
            if (count($s['exemplos']) < 4) $s['exemplos'][] = $l['codigo'] . ' ' . $l['norma'] . ' · ' . $l['ambito'];
            unset($s);
        }
    }
    foreach ($stat as &$s) { arsort($s['assuntos']); $s['assuntos'] = array_slice(array_keys($s['assuntos']), 0, 10); $s['unidades'] = count($s['unidades']); $s['empresas'] = count($s['empresas']); $s['ambitos'] = count($s['ambitos']); } unset($s);
    uasort($stat, static fn($a, $b) => $b['vinculos'] <=> $a['vinculos']);
    arsort($semTema); arsort($semTemaPref);
    $pct = static fn($v) => $tot['vinculos'] ? round(100 * $v / $tot['vinculos'], 1) : 0;
    $rel['resumo_vinculos_vigentes'] = $tot + ['pct' => array_map($pct, $tot)];
    $rel['base'] = ['normas' => array_sum($porAmb), 'leis' => count($base), 'normas_por_ambito' => $porAmb, 'exemplos_por_ambito' => array_map(static fn($l) => array_slice($l, 0, 40), array_slice($baseLista, 0, 12, true))];
    $rel['temas'] = $stat;
    $rel['sem_tema'] = ['por_prefixo_do_codigo' => array_slice($semTemaPref, 0, 30, true), 'assuntos_mais_frequentes' => array_slice($semTema, 0, 200, true)];
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
