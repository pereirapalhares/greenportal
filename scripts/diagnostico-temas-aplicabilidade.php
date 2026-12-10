<?php
declare(strict_types=1);

/*
 * Diagnóstico 2 (somente leitura, 10/12/2026) — base de leis e temas para as perguntas de aplicabilidade em camadas:
 *   1. BASE: leis vigentes presentes em quase todas as unidades do âmbito delas (proposta automática, sem pergunta);
 *   2. TEMAS: o resto, agrupado pelos assuntos do catálogo (legislacaoxassunto), com leis, unidades, empresas e a curva de
 *      cobertura (quantos assuntos cobrem 50/80/90% dos vínculos);
 *   3. o que já é coberto pelas 32 perguntas aprovadas (NRs).
 * "Unidades do âmbito" = unidades que têm ao menos uma lei vigente daquele âmbito (aproximação: o cadastro de unidades não tem o
 * âmbito). Leis revogadas ficam fora das contas (só contadas). Nada é gravado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-temas-aplicabilidade.php [--base=0.8] [--top=400] > C:\Temp\temas.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$limBase = 0.8; $top = 400;
foreach ($argv ?? [] as $a) {
    if (preg_match('/^--base=([0-9.]+)$/', $a, $m)) $limBase = max(0.3, min(1.0, (float)$m[1]));
    if (preg_match('/^--top=(\d+)$/', $a, $m)) $top = max(50, (int)$m[1]);
}
$lc = static fn(array $l): array => array_change_key_case($l);
$pega = static function (array $l, array $nomes) { foreach ($nomes as $n) if (array_key_exists($n, $l) && $l[$n] !== null && $l[$n] !== '') return $l[$n]; return null; };
$corta = static fn($t, int $n = 110): string => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string)$t, ENT_QUOTES | ENT_HTML5, 'UTF-8')))), 0, $n, '…');
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'parametros' => ['base_min_fracao_unidades_do_ambito' => $limBase, 'top' => $top]];
$t0 = microtime(true);
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $perg = []; foreach (MigracaoCrud::selecionar($leg, 'aplicab_pergunta') as $p) { $p = $lc($p); $perg[(int)$p['codaplicabpergunta']] = (string)$p['situacao']; }
    $cobertaNR = []; foreach (MigracaoCrud::selecionar($leg, 'aplicab_pergunta_lei') as $r) { $r = $lc($r); if (($perg[(int)$r['codaplicabpergunta']] ?? '') === 'APROVADA') $cobertaNR[(int)$r['codlegislacao']] = true; }
    $tipos = []; foreach (MigracaoCrud::selecionar($leg, 'tipos') as $t) { $t = $lc($t); $tipos[(int)($t['codtipo'] ?? 0)] = trim((string)($t['dsctipo'] ?? '')); }
    $ambitos = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) { $a = $lc($a); $ambitos[(int)($a['codambito'] ?? 0)] = trim((string)($a['dscambito'] ?? '')); }
    $assuntoNome = []; foreach (MigracaoCrud::selecionar($leg, 'assuntos') as $a) { $a = $lc($a); $assuntoNome[(int)($a['codassunto'] ?? 0)] = trim((string)($a['dscassunto'] ?? '')); }
    $assuntosLei = []; foreach (MigracaoCrud::selecionar($leg, 'legislacaoxassunto') as $r) { $r = $lc($r); $c = (int)($r['codassunto'] ?? 0); if (isset($assuntoNome[$c]) && $assuntoNome[$c] !== '') $assuntosLei[(int)$r['codlegislacao']][$c] = true; }
    $rel['catalogo'] = ['assuntos' => count($assuntoNome), 'leis_com_assunto' => count($assuntosLei)];

    // Vínculos unidade × lei de todas as empresas (unidade identificada por banco:codunidade)
    $porLei = []; $unidades = [];
    foreach (EmpresasBancos::lista($env) as $banco) {
        try {
            $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if (!MigracaoCrud::existe($p, 'legislacaoxempresa')) continue;
            foreach (MigracaoCrud::selecionar($p, 'legislacaoxempresa') as $r) {
                $r = $lc($r); $cod = (int)($r['codlegislacao'] ?? 0); if ($cod <= 0) continue;
                $u = $banco . ':' . (int)($r['codunidade'] ?? 0);
                $porLei[$cod][$u] = true; $unidades[$u] = $banco;
            }
        } catch (Throwable $e) { $rel['avisos'][] = $banco . ': ' . $e->getMessage(); }
    }

    // Catálogo das leis usadas
    $lei = []; $revogadas = ['leis' => 0, 'vinculos' => 0]; $foraCat = 0;
    foreach (array_keys($porLei) as $cod) {
        $l = MigracaoCrud::primeiro($leg, 'legislacao', ['CODLEGISLACAO' => $cod]);
        if (!$l) { $foraCat++; continue; }
        $l = $lc($l);
        $sit = trim((string)($pega($l, ['situacao_da_lei', 'situacao', 'situacaodalei', 'status']) ?? ''));
        if (stripos($sit, 'revog') !== false) { $revogadas['leis']++; $revogadas['vinculos'] += count($porLei[$cod]); continue; }
        $tipo = $tipos[(int)($l['codtipo'] ?? 0)] ?? '?'; $nr = trim((string)($pega($l, ['nr', 'numero']) ?? '')); $ano = trim((string)($pega($l, ['ano']) ?? ''));
        $lei[$cod] = ['codigo' => (string)$pega($l, ['codigo']), 'norma' => $tipo . ' ' . ($nr !== '' ? $nr : '?') . (preg_match('/^(NR|NBR|Norma)/i', $tipo) || $ano === '' ? '' : '/' . $ano),
            'ambito' => $ambitos[(int)($l['codambito'] ?? 0)] ?? '?', 'ementa' => $corta($pega($l, ['ementa', 'titulo', 'descricao', 'padrao']) ?? '')];
    }
    $rel['vinculos'] = ['unidades' => count($unidades), 'leis_usadas' => count($porLei), 'leis_vigentes_usadas' => count($lei), 'revogadas' => $revogadas, 'fora_do_catalogo' => $foraCat];

    // Unidades de cada âmbito
    $uAmb = [];
    foreach ($lei as $cod => $l) foreach ($porLei[$cod] as $u => $_) $uAmb[$l['ambito']][$u] = true;
    $rel['unidades_por_ambito'] = array_map('count', $uAmb); arsort($rel['unidades_por_ambito']);
    $rel['unidades_por_ambito'] = array_slice($rel['unidades_por_ambito'], 0, 60, true);

    // 1. BASE (por norma: soma das variantes; uma norma é base se alguma de suas leis está em >= limite das unidades do âmbito)
    $base = []; $baseNorma = []; $totalPares = 0; $paresBase = 0; $paresNR = 0;
    foreach ($lei as $cod => $l) {
        $n = count($porLei[$cod]); $totalPares += $n;
        $den = max(1, count($uAmb[$l['ambito']] ?? []));
        if (isset($cobertaNR[$cod])) { $paresNR += $n; continue; }
        if ($den >= 3 && $n / $den >= $limBase) {
            $base[$cod] = true; $paresBase += $n;
            $k = $l['norma'] . ' · ' . $l['ambito'];
            $baseNorma[$k] ??= ['norma' => $k, 'leis' => [], 'unidades' => 0, 'unidades_do_ambito' => $den, 'ementa' => $l['ementa']];
            $baseNorma[$k]['leis'][] = $l['codigo']; $baseNorma[$k]['unidades'] = max($baseNorma[$k]['unidades'], $n);
        }
    }
    $porAmbBase = []; foreach ($baseNorma as $b) { $amb = explode(' · ', $b['norma'])[1] ?? '?'; $porAmbBase[$amb] = ($porAmbBase[$amb] ?? 0) + 1; }
    arsort($porAmbBase);
    $baseLista = array_values($baseNorma); usort($baseLista, static fn($a, $b) => $b['unidades'] <=> $a['unidades']);
    $rel['base'] = ['normas' => count($baseNorma), 'leis' => count($base), 'vinculos' => $paresBase, 'normas_por_ambito' => $porAmbBase, 'lista' => array_slice($baseLista, 0, 250)];

    // 2. TEMAS (assuntos) com o que não é base nem NR
    $ass = []; $semAssunto = ['leis' => 0, 'vinculos' => 0, 'exemplos' => []]; $paresResto = 0;
    foreach ($lei as $cod => $l) {
        if (isset($base[$cod]) || isset($cobertaNR[$cod])) continue;
        $us = $porLei[$cod]; $n = count($us); $paresResto += $n;
        $cs = array_keys($assuntosLei[$cod] ?? []);
        if (!$cs) { $semAssunto['leis']++; $semAssunto['vinculos'] += $n; if (count($semAssunto['exemplos']) < 40) $semAssunto['exemplos'][] = $l['codigo'] . ' ' . $l['norma'] . ' · ' . $l['ambito'] . ' (' . $n . ')'; continue; }
        foreach ($cs as $c) {
            $a = &$ass[$c];
            $a ??= ['assunto' => $assuntoNome[$c], 'leis' => 0, 'vinculos' => 0, 'unidades' => [], 'empresas' => [], 'ambitos' => [], 'exemplos' => []];
            $a['leis']++; $a['vinculos'] += $n;
            foreach ($us as $u => $_) { $a['unidades'][$u] = true; $a['empresas'][$unidades[$u]] = true; }
            $a['ambitos'][$l['ambito']] = ($a['ambitos'][$l['ambito']] ?? 0) + 1;
            if (count($a['exemplos']) < 3) $a['exemplos'][] = $l['codigo'] . ' ' . $l['norma'] . ' · ' . $l['ambito'];
            unset($a);
        }
    }
    $lista = array_values(array_map(static function ($a) {
        arsort($a['ambitos']);
        return ['assunto' => $a['assunto'], 'leis' => $a['leis'], 'vinculos' => $a['vinculos'], 'unidades' => count($a['unidades']), 'empresas' => count($a['empresas']),
            'ambitos' => count($a['ambitos']), 'ambitos_top' => array_slice(array_keys($a['ambitos']), 0, 3), 'exemplos' => $a['exemplos']];
    }, $ass));
    usort($lista, static fn($a, $b) => $b['vinculos'] <=> $a['vinculos']);
    // curva de cobertura (por vínculos; um vínculo com vários assuntos conta no 1º que o cobre)
    $curva = []; $cobertos = []; $acum = 0; $i = 0; $marcos = [0.5, 0.8, 0.9, 0.95];
    $ordem = array_flip(array_column($lista, 'assunto'));
    $assPorLei = [];
    foreach ($lei as $cod => $l) { if (isset($base[$cod]) || isset($cobertaNR[$cod])) continue; foreach (array_keys($assuntosLei[$cod] ?? []) as $c) $assPorLei[$cod][] = $ordem[$assuntoNome[$c]] ?? PHP_INT_MAX; }
    $primeiro = []; foreach ($assPorLei as $cod => $ords) $primeiro[min($ords)][] = count($porLei[$cod]);
    ksort($primeiro);
    foreach ($primeiro as $pos => $ns) { $acum += array_sum($ns); while ($marcos && $acum >= $marcos[0] * max(1, $paresResto)) { $curva[(string)(array_shift($marcos) * 100) . '%'] = $pos + 1; } }
    $rel['temas'] = ['assuntos_usados' => count($lista), 'vinculos_restantes' => $paresResto, 'vinculos_sem_assunto' => $semAssunto['vinculos'],
        'assuntos_para_cobrir_vinculos_restantes' => $curva, 'sem_assunto' => $semAssunto, 'lista' => array_slice($lista, 0, $top)];

    $rel['resumo_vinculos_vigentes'] = ['total' => $totalPares, 'base' => $paresBase, 'perguntas_nr_atuais' => $paresNR, 'restante_por_tema' => $paresResto,
        'pct_base' => $totalPares ? round(100 * $paresBase / $totalPares, 1) : 0, 'pct_nr' => $totalPares ? round(100 * $paresNR / $totalPares, 1) : 0,
        'pct_restante' => $totalPares ? round(100 * $paresResto / $totalPares, 1) : 0];
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
