<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura) dos temas que classificam "norma nova" no Acompanhamento das leis (database/480_temas_rascunho.json).
 * Em 15/12/2026 o leitor do CE trouxe achados com tema errado (ex.: "veiculados pela internet" → FROTA; "pessoas com deficiência"
 * em hospitais → TRABALHISTA; "política estadual de cooperativas" → POLITICA_AMB). Este script mede, ANTES de mudar o mapa:
 *   A) nos achados NOVA_NORMA já gravados (federais e estaduais): qual trecho de cada tema casou, por situação (PENDENTE, DESCARTADO,
 *      CADASTRADA...), e o que muda com as expressões propostas — em especial se algum achado aceito perderia o tema;
 *   B) no catálogo: leis classificadas em cada tema alterado (497_temas_leis.json) que hoje casam pelo texto padrão e deixariam de casar.
 * Não grava nada.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-temas-nova-norma.php > C:\Temp\diagtemas.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';
ini_set('memory_limit', '1024M');
/** Lê uma tabela pela sp_crud_select em lotes de 500, entregando cada linha à função (sem guardar a tabela inteira na memória). */
function porLotes(PDO $pdo, string $tabela, ?string $filtroJson, callable $fn): void
{
    $pdo->exec('SET SESSION group_concat_max_len = 16777216');
    for ($off = 0; ; $off += 500) {
        $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 500, ?)'); $s->execute([$tabela, $filtroJson, $off]);
        $n = 0; while ($l = $s->fetch(PDO::FETCH_ASSOC)) { $n++; $fn($l); } $s->closeCursor(); $s = null;
        if ($n < 500) break;
    }
}

$PROPOSTA = [ // 2ª versão (15/12/2026, depois da 1ª rodada): "veicular", deficiência perto de empresa/acessibilidade/perícia, política com assunto ambiental em até 100 letras
    'FROTA' => ['de' => 've[ií]cul', 'para' => 've[ií]culos?\b|veicular(es)?\b'],
    'TRABALHISTA' => ['de' => 'defici[eê]ncia', 'para' => '(emprego|empregad|empresa|admit|contrata[cç]|vagas|cotas?|trabalh|estabelecimentos?|acessibilidade|per[ií]cia|previd|benef[ií]cio)[^.;]{0,150}\bdefici[eê]ncia|\bdefici[eê]ncia[^.;]{0,150}(emprego|empregad|empresa|admit|contrata[cç]|vagas|cotas?|trabalh|estabelecimentos?|acessibilidade|per[ií]cia|previd|benef[ií]cio)'],
    'POLITICA_AMB' => ['de' => 'pol[ií]tica (nacional|estadual)', 'para' => 'pol[ií]tica (nacional|estadual|municipal|do estado|do munic[ií]pio)[^.;]{0,100}(ambient|meio ambiente|clim[aá]|sustent|res[ií]duos|h[ií]dric|biodivers|saneamento|barragens|florest|desertifica|degradad|ecol[oó]gic|telhados verdes|empregos verdes|ve[ií]culos el[eé]tricos|terras raras|miner|energ|carbono|emiss)'],
];
// exclusão geral proposta (atos de repartição de receita / transferências a municípios não são norma para as empresas)
$EXCLUI_FISCAL = '/(reparticao (aos municipios )?(da|das|de) receitas?|cota-parte|transferencias? (constitucionais|aos municipios)|receita recebida pelo estado)/u';

$sa = static fn(string $s): string => LeiMonitorTexto::semAcento($s);
$re = static fn(string $r): string => '/' . str_replace('/', '\/', LeiMonitorTexto::semAcento($r)) . '/u';
$out = ['ok' => true, 'quando' => date('c')];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $temasJson = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) ?: [];
    $antes = []; $depois = [];
    foreach ($temasJson as $t) {
        $cod = (string)$t['codigo']; $r = (string)($t['regex'] ?? ''); if ($r === '') continue;
        $antes[$cod] = $re($r);
        $novo = $r;
        if (isset($PROPOSTA[$cod])) {
            $para = $PROPOSTA[$cod]['para'];
            $novo = (string)preg_replace_callback('/(?<=^|\|)' . preg_quote($PROPOSTA[$cod]['de'], '/') . '(?=\||$)/u', static fn() => $para, $r, 1, $qtd);
            if (!$qtd) $out['avisos'][] = "$cod: termo '{$PROPOSTA[$cod]['de']}' não encontrado no mapa";
        }
        $depois[$cod] = $re($novo);
    }
    // ---------------- A) achados NOVA_NORMA
    $ach = [];
    porLotes($leg, 'lei_monitor_achado', json_encode(['TIPO' => 'NOVA_NORMA']), static function (array $a) use (&$ach): void {
        $a = array_change_key_case($a, CASE_UPPER); if ((string)($a['TIPO'] ?? '') !== 'NOVA_NORMA') return;
        $ach[] = ['SITUACAO' => $a['SITUACAO'] ?? '?', 'FONTE' => $a['FONTE'] ?? '', 'ATO' => mb_substr((string)($a['ATO'] ?? ''), 0, 80), 'EMENTA' => (string)($a['EMENTA'] ?? ''), 'TRECHO' => mb_substr((string)($a['TRECHO'] ?? ''), 0, 600)];
    });
    $A = ['total' => count($ach), 'por_situacao' => [], 'termos_por_tema' => [], 'perdem_todos_os_temas' => [], 'excluidos_fiscal' => [], 'exemplos_perdem' => [], 'aceitos_que_perdem' => []];
    foreach ($ach as $a) {
        $sit = (string)($a['SITUACAO'] ?? '?'); $A['por_situacao'][$sit] = ($A['por_situacao'][$sit] ?? 0) + 1;
        $base = $sa((string)($a['EMENTA'] ?? '') !== '' ? (string)$a['EMENTA'] : mb_substr((string)($a['TRECHO'] ?? ''), 0, 600));
        $tA = []; $tD = [];
        foreach ($antes as $cod => $r) if (preg_match($r, $base, $m)) { $tA[] = $cod; if (isset($PROPOSTA[$cod]) || $cod === 'MUNICIPAL_URB') { $k = mb_strtolower(trim($m[0])); $A['termos_por_tema'][$cod][$k][$sit] = ($A['termos_por_tema'][$cod][$k][$sit] ?? 0) + 1; } }
        foreach ($depois as $cod => $r) if (preg_match($r, $base)) $tD[] = $cod;
        $fiscal = (bool)preg_match($EXCLUI_FISCAL, $base);
        if ($fiscal) $A['excluidos_fiscal'][$sit] = ($A['excluidos_fiscal'][$sit] ?? 0) + 1;
        if (!$tA && $tD && !$fiscal) { $A['ganham_tema'][$sit] = ($A['ganham_tema'][$sit] ?? 0) + 1; if (count($A['exemplos_ganham'] ?? []) < 20) $A['exemplos_ganham'][] = implode(',', $tD) . ' · ' . mb_substr((string)$a['EMENTA'], 0, 160); }
        if ($tA && (!$tD || $fiscal)) {
            $A['perdem_todos_os_temas'][$sit] = ($A['perdem_todos_os_temas'][$sit] ?? 0) + 1;
            $linha = $sit . ' · ' . ($a['FONTE'] ?? '') . ' · ' . implode(',', $tA) . ' · ' . mb_substr((string)($a['ATO'] ?? ''), 0, 60) . ' · ' . mb_substr((string)($a['EMENTA'] ?? ''), 0, 160);
            if (!in_array($sit, ['PENDENTE', 'DESCARTADO'], true)) $A['aceitos_que_perdem'][] = $linha;
            elseif (count($A['exemplos_perdem']) < 40) $A['exemplos_perdem'][] = $linha;
        }
    }
    foreach ($A['termos_por_tema'] as $cod => &$lst) { uasort($lst, static fn($x, $y) => array_sum($y) <=> array_sum($x)); $lst = array_slice($lst, 0, 25, true); } unset($lst);
    $out['A_achados_nova_norma'] = $A;
    // ---------------- B) catálogo
    $mapa = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/497_temas_leis.json'), true) ?: [];
    $B = [];
    foreach (array_keys($PROPOSTA) as $cod) {
        $leis = array_map('intval', $mapa['tema_principal'][$cod] ?? []);
        foreach (($mapa['temas_por_lei'] ?? []) as $id => $ts) if (in_array($cod, (array)$ts, true)) $leis[] = (int)$id;
        $leis = array_values(array_unique($leis));
        $B[$cod] = ['leis_do_tema' => count($leis), 'casam_hoje' => 0, 'casam_depois' => 0, 'deixam_de_casar' => []];
    }
    $alvo = [];
    foreach ($B as $cod => $_) {
        foreach (array_map('intval', $mapa['tema_principal'][$cod] ?? []) as $id) $alvo[$id][$cod] = true;
        foreach (($mapa['temas_por_lei'] ?? []) as $id => $ts) if (in_array($cod, (array)$ts, true)) $alvo[(int)$id][$cod] = true;
    }
    porLotes($leg, 'legislacao', null, static function (array $l) use (&$B, $alvo, $antes, $depois, $sa): void {
        $l = array_change_key_case($l, CASE_LOWER); $id = (int)($l['codlegislacao'] ?? 0);
        if (!isset($alvo[$id])) return;
        $txt = $sa(trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)($l['padrao'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $txt = mb_substr($txt, 0, 1500);
        foreach (array_keys($alvo[$id]) as $cod) {
            $h = (bool)preg_match($antes[$cod], $txt); $d = (bool)preg_match($depois[$cod], $txt);
            if ($h) $B[$cod]['casam_hoje']++; if ($d) $B[$cod]['casam_depois']++;
            if ($h && !$d && count($B[$cod]['deixam_de_casar']) < 25) $B[$cod]['deixam_de_casar'][] = ($l['codigo'] ?? $id) . ' · ' . mb_substr($txt, 0, 160);
        }
    });
    $out['B_catalogo'] = $B;
} catch (Throwable $e) { $out['ok'] = false; $out['erro'] = $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
