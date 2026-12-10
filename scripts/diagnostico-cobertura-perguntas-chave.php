<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura, 10/12/2026) — cobertura das perguntas-chave de aplicabilidade.
 * Cruza os requisitos atuais de cada empresa (legislacaoxempresa: lei × unidade) com as leis que têm pergunta-chave APROVADA
 * (glegislacao_dbp.aplicab_pergunta / aplicab_pergunta_lei) e mostra o que fica sem pergunta, agrupado por norma (tipo + número),
 * categoria central, assunto, âmbito e tipo, com quantas empresas e unidades têm cada norma. Serve para decidir as próximas
 * perguntas-chave (principalmente meio ambiente). Nada é gravado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-cobertura-perguntas-chave.php [--top=150] > C:\Temp\cobertura.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$top = 150;
foreach ($argv ?? [] as $a) if (preg_match('/^--top=(\d+)$/', $a, $m)) $top = max(10, (int)$m[1]);
$lc = static fn(array $l): array => array_change_key_case($l);
$pega = static function (array $l, array $nomes) { foreach ($nomes as $n) if (array_key_exists($n, $l) && $l[$n] !== null && $l[$n] !== '') return $l[$n]; return null; };
$corta = static fn($t, int $n = 160): string => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string)$t, ENT_QUOTES | ENT_HTML5, 'UTF-8')))), 0, $n, '…');
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s')];
$t0 = microtime(true);
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Perguntas-chave e leis cobertas
    $perg = []; foreach (MigracaoCrud::selecionar($leg, 'aplicab_pergunta') as $p) { $p = $lc($p); $perg[(int)$p['codaplicabpergunta']] = ['grupo' => (string)$p['grupo'], 'situacao' => (string)$p['situacao']]; }
    $cobertaAprov = []; $cobertaQualquer = [];
    foreach (MigracaoCrud::selecionar($leg, 'aplicab_pergunta_lei') as $r) {
        $r = $lc($r); $p = $perg[(int)$r['codaplicabpergunta']] ?? null; if (!$p) continue;
        $cobertaQualquer[(int)$r['codlegislacao']] = $p['grupo'];
        if ($p['situacao'] === 'APROVADA') $cobertaAprov[(int)$r['codlegislacao']] = $p['grupo'];
    }
    $rel['perguntas'] = ['total' => count($perg), 'por_situacao' => array_count_values(array_column($perg, 'situacao')), 'leis_cobertas_aprovadas' => count($cobertaAprov)];

    // Catálogos auxiliares
    $tipos = []; foreach (MigracaoCrud::selecionar($leg, 'tipos') as $t) { $t = $lc($t); $tipos[(int)($t['codtipo'] ?? 0)] = trim((string)($t['dsctipo'] ?? '')); }
    $ambitos = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) { $a = $lc($a); $ambitos[(int)($a['codambito'] ?? 0)] = trim((string)($a['dscambito'] ?? '')); }
    $assuntoNome = []; foreach (MigracaoCrud::selecionar($leg, 'assuntos') as $a) { $a = $lc($a); $assuntoNome[(int)($a['codassunto'] ?? 0)] = trim((string)($a['dscassunto'] ?? '')); }
    $assuntosLei = []; foreach (MigracaoCrud::selecionar($leg, 'legislacaoxassunto') as $r) { $r = $lc($r); $n = $assuntoNome[(int)($r['codassunto'] ?? 0)] ?? ''; if ($n !== '') $assuntosLei[(int)$r['codlegislacao']][$n] = true; }
    $catNome = []; if (MigracaoCrud::existe($leg, 'legislacao_categoria')) foreach (MigracaoCrud::selecionar($leg, 'legislacao_categoria') as $c) { $c = $lc($c); $catNome[(int)$c['codcategorialegislacao']] = trim((string)($c['nome'] ?? '')); }
    $catLei = []; if (MigracaoCrud::existe($leg, 'legislacaoxcategoria')) foreach (MigracaoCrud::selecionar($leg, 'legislacaoxcategoria') as $r) { $r = $lc($r); $n = $catNome[(int)($r['codcategorialegislacao'] ?? 0)] ?? ''; if ($n !== '') $catLei[(int)$r['codlegislacao']][$n] = true; }

    // Requisitos atuais de cada empresa
    $porLei = [];      // cod => [banco => [unidade => true]]
    $bancosRes = [];
    foreach (EmpresasBancos::lista($env) as $banco) {
        try {
            $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if (!MigracaoCrud::existe($p, 'legislacaoxempresa')) { $bancosRes[$banco] = 'sem legislacaoxempresa'; continue; }
            $pares = 0; $cob = 0; $unid = []; $leisB = [];
            foreach (MigracaoCrud::selecionar($p, 'legislacaoxempresa') as $r) {
                $r = $lc($r); $cod = (int)($r['codlegislacao'] ?? 0); $u = (int)($r['codunidade'] ?? 0); if ($cod <= 0) continue;
                $pares++; $unid[$u] = true; $leisB[$cod] = true; $porLei[$cod][$banco][$u] = true;
                if (isset($cobertaAprov[$cod])) $cob++;
            }
            $leisCob = count(array_intersect_key($leisB, $cobertaAprov));
            $bancosRes[$banco] = ['requisitos' => $pares, 'unidades' => count($unid), 'leis' => count($leisB),
                'requisitos_com_pergunta' => $cob, 'pct_requisitos_com_pergunta' => $pares ? round(100 * $cob / $pares, 1) : 0,
                'leis_com_pergunta' => $leisCob, 'leis_sem_pergunta' => count($leisB) - $leisCob];
        } catch (Throwable $e) { $bancosRes[$banco] = 'erro: ' . $e->getMessage(); }
    }
    $rel['empresas'] = $bancosRes;

    // Leis sem pergunta: dados do catálogo e agrupamento por norma
    $normas = []; $agreg = ['categoria' => [], 'assunto' => [], 'ambito' => [], 'tipo' => [], 'situacao' => []];
    $semCatalogo = 0;
    foreach ($porLei as $cod => $bancos) {
        if (isset($cobertaAprov[$cod])) continue;
        $l = MigracaoCrud::primeiro($leg, 'legislacao', ['CODLEGISLACAO' => $cod]);
        if (!$l) { $semCatalogo++; continue; }
        $l = $lc($l);
        $tipo = $tipos[(int)($l['codtipo'] ?? 0)] ?? '?';
        $nr = trim((string)($pega($l, ['nr', 'numero']) ?? ''));
        $ano = trim((string)($pega($l, ['ano']) ?? ''));
        $amb = $ambitos[(int)($l['codambito'] ?? 0)] ?? '?';
        $sit = trim((string)($pega($l, ['situacao_da_lei', 'situacao', 'situacaodalei', 'status']) ?? ''));
        $chave = $tipo . ' ' . ($nr !== '' ? $nr : (string)$pega($l, ['codigo'])) . (preg_match('/^(NR|NBR)/i', $tipo) || $ano === '' ? '' : '/' . $ano) . ' · ' . $amb;
        $uni = 0; foreach ($bancos as $us) $uni += count($us);
        $cats = array_keys($catLei[$cod] ?? []); $asss = array_keys($assuntosLei[$cod] ?? []);
        $n = &$normas[$chave];
        $n ??= ['norma' => $chave, 'tipo' => $tipo, 'ambito' => $amb, 'leis' => [], 'empresas' => [], 'unidades' => 0, 'categorias' => [], 'assuntos' => [], 'situacoes' => [], 'em_rascunho' => null, 'ementa' => ''];
        $n['leis'][] = (string)$pega($l, ['codigo']);
        foreach (array_keys($bancos) as $b) $n['empresas'][$b] = true;
        $n['unidades'] += $uni;
        foreach ($cats as $c) $n['categorias'][$c] = true;
        foreach ($asss as $a) $n['assuntos'][$a] = true;
        if ($sit !== '') $n['situacoes'][$sit] = true;
        if (isset($cobertaQualquer[$cod])) $n['em_rascunho'] = $cobertaQualquer[$cod];
        if ($n['ementa'] === '') $n['ementa'] = $corta($pega($l, ['ementa', 'titulo', 'descricao', 'padrao']) ?? '');
        unset($n);
        foreach ($cats ?: ['(sem categoria)'] as $c) $agreg['categoria'][$c] = ($agreg['categoria'][$c] ?? 0) + $uni;
        foreach ($asss ?: ['(sem assunto)'] as $a) $agreg['assunto'][$a] = ($agreg['assunto'][$a] ?? 0) + $uni;
        $agreg['ambito'][$amb] = ($agreg['ambito'][$amb] ?? 0) + $uni;
        $agreg['tipo'][$tipo] = ($agreg['tipo'][$tipo] ?? 0) + $uni;
        $agreg['situacao'][$sit ?: '?'] = ($agreg['situacao'][$sit ?: '?'] ?? 0) + $uni;
    }
    foreach ($agreg as &$a) arsort($a); unset($a);
    $agreg['assunto'] = array_slice($agreg['assunto'], 0, 60, true);
    $lista = array_values(array_map(static function ($n) {
        $n['leis'] = array_values(array_unique($n['leis'])); $n['qtd_leis'] = count($n['leis']); if ($n['qtd_leis'] > 12) $n['leis'] = array_merge(array_slice($n['leis'], 0, 12), ['+' . ($n['qtd_leis'] - 12)]);
        $n['empresas'] = array_keys($n['empresas']); $n['qtd_empresas'] = count($n['empresas']);
        $n['categorias'] = array_keys($n['categorias']); $n['assuntos'] = array_slice(array_keys($n['assuntos']), 0, 6); $n['situacoes'] = array_keys($n['situacoes']);
        return $n;
    }, $normas));
    usort($lista, static fn($a, $b) => [$b['qtd_empresas'], $b['unidades']] <=> [$a['qtd_empresas'], $a['unidades']]);
    $rel['sem_pergunta'] = ['normas' => count($lista), 'leis' => array_sum(array_column($lista, 'qtd_leis')), 'leis_fora_do_catalogo' => $semCatalogo,
        'normas_em_2_ou_mais_empresas' => count(array_filter($lista, static fn($n) => $n['qtd_empresas'] >= 2)),
        'unidades_x_lei_por_' => $agreg];
    $rel['normas_sem_pergunta_top'] = array_slice($lista, 0, $top);
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
