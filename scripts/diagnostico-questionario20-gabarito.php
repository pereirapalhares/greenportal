<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura, 09/12/2026) — item 1 da reunião com o Ricardo: questionário gerando o levantamento de leis.
 * Decisão do usuário: a base de perguntas é o questionário 20 ("Avaliação de Requisitos Legais") como está.
 * Mostra, no universal: as versões do questionário 20, perguntas por bloco e tipo, quantas perguntas já têm vínculo com lei
 * (amb_questionario_pergunta_legado_vinculo, migração 203), quantas leis distintas, perguntas por lei, a classificação do
 * saneamento e uma amostra de 25 perguntas. Nada é gravado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-questionario20-gabarito.php [--questionario=20] > C:\Temp\q20.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$cod = 20;
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--questionario=')) $cod = (int)substr($a, 15);
$rel = ['ok' => true, 'questionario' => $cod];
$lc = static fn(array $l): array => array_change_key_case($l);
$corta = static fn($t, int $n = 160): string => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', (string)$t)), 0, $n, '…');
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    $q = MigracaoCrud::primeiro($u, 'amb_questionario', ['codquestionario' => $cod]);
    if (!$q) throw new RuntimeException("questionário $cod não encontrado");
    $q = $lc($q);
    $rel['nome'] = $q['nome_pt'] ?? ''; $rel['codigo'] = $q['codigo'] ?? ''; $rel['modulo'] = $q['modulo'] ?? '';
    $versoes = array_map($lc, MigracaoCrud::selecionar($u, 'amb_questionario_versao', ['codquestionario' => $cod]));
    $rel['versoes'] = array_map(static fn($v) => array_intersect_key($v, array_flip(['codversao', 'versao', 'numero', 'status', 'situacao', 'criado_em', 'publicado_em'])), $versoes);
    $ultima = $versoes ? max(array_map(static fn($v) => (int)$v['codversao'], $versoes)) : 0;
    $rel['versao_analisada'] = $ultima;

    $blocos = [];
    foreach (MigracaoCrud::selecionar($u, 'amb_questionario_bloco', ['codversao' => $ultima]) as $b) { $b = $lc($b); $blocos[(int)$b['codbloco']] = (string)$b['titulo_pt']; }
    $perg = array_map($lc, MigracaoCrud::selecionar($u, 'amb_questionario_pergunta', ['codversao' => $ultima]));
    $rel['perguntas'] = count($perg);
    $rel['perguntas_ativas'] = count(array_filter($perg, static fn($p) => (int)($p['ativo'] ?? 1) === 1));
    $porTipo = []; $porBloco = [];
    foreach ($perg as $p) { $porTipo[(string)$p['tipo']] = ($porTipo[(string)$p['tipo']] ?? 0) + 1; $bk = $blocos[(int)($p['codbloco'] ?? 0)] ?? '(sem bloco)'; $porBloco[$bk] = ($porBloco[$bk] ?? 0) + 1; }
    arsort($porBloco);
    $rel['por_tipo'] = $porTipo;
    $rel['blocos'] = count($blocos);
    $rel['por_bloco_30_maiores'] = array_slice($porBloco, 0, 30, true);

    // Vínculo pergunta → lei vindo do legado (migração 203)
    $ids = array_flip(array_map(static fn($p) => (int)$p['codpergunta'], $perg));
    if (MigracaoCrud::existe($u, 'amb_questionario_pergunta_legado_vinculo')) {
        $vinc = array_filter(array_map($lc, MigracaoCrud::selecionar($u, 'amb_questionario_pergunta_legado_vinculo')), static fn($v) => isset($ids[(int)($v['codpergunta_destino'] ?? 0)]));
        $leisPorPerg = []; $pergPorLei = [];
        foreach ($vinc as $v) { $leisPorPerg[(int)$v['codpergunta_destino']][(int)$v['codigo_legislacao_origem']] = true; $pergPorLei[(int)$v['codigo_legislacao_origem']][(int)$v['codpergunta_destino']] = true; }
        $rel['vinculos_lei'] = ['linhas' => count($vinc), 'perguntas_com_lei' => count($leisPorPerg), 'perguntas_sem_lei' => count($perg) - count($leisPorPerg), 'leis_distintas' => count($pergPorLei),
            'origens' => array_count_values(array_map(static fn($v) => (string)$v['tabela_origem'], $vinc))];
        $n = array_map('count', $pergPorLei); sort($n);
        $rel['vinculos_lei']['perguntas_por_lei'] = $n ? ['min' => $n[0], 'mediana' => $n[intdiv(count($n), 2)], 'max' => end($n)] : [];
        $m = array_map('count', $leisPorPerg); sort($m);
        $rel['vinculos_lei']['leis_por_pergunta'] = $m ? ['min' => $m[0], 'mediana' => $m[intdiv(count($m), 2)], 'max' => end($m)] : [];
        // As 10 leis com mais perguntas (código da lei no legado)
        arsort($n); $top = $pergPorLei; uasort($top, static fn($a, $b) => count($b) <=> count($a));
        $rel['vinculos_lei']['top10_leis'] = array_map('count', array_slice($top, 0, 10, true));
    } else $rel['vinculos_lei'] = 'sem a tabela amb_questionario_pergunta_legado_vinculo';
    if (MigracaoCrud::existe($u, 'amb_questionario_pergunta_saneamento')) {
        $san = array_filter(array_map($lc, MigracaoCrud::selecionar($u, 'amb_questionario_pergunta_saneamento')), static fn($s) => isset($ids[(int)($s['codpergunta_destino'] ?? 0)]));
        $rel['saneamento_classificacao'] = array_count_values(array_map(static fn($s) => (string)$s['classificacao'], $san));
    }
    // Amostra: 25 perguntas espalhadas pela lista
    $passo = max(1, intdiv(count($perg), 25)); $am = [];
    for ($i = 0; $i < count($perg) && count($am) < 25; $i += $passo) { $p = $perg[$i]; $am[] = ['cod' => (int)$p['codpergunta'], 'bloco' => $corta($blocos[(int)($p['codbloco'] ?? 0)] ?? '', 60), 'tipo' => $p['tipo'], 'texto' => $corta($p['texto_pt'])]; }
    $rel['amostra'] = $am;
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
