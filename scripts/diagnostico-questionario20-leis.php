<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura, 09/12/2026) — item 1 da reunião com o Ricardo, opção escolhida: uma pergunta-chave de
 * aplicabilidade por lei do questionário 20. Lista as leis ligadas às perguntas do questionário 20
 * (amb_questionario_pergunta_legado_vinculo) e confere cada uma no catálogo glegislacao_dbp: código, tipo, número, ano,
 * âmbito, situação, início do texto, itens no questionário 20 e no checklist da lei (legislacaoxpergunta) e se é lei pai/filha.
 * Nada é gravado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-questionario20-leis.php > C:\Temp\q20leis.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true];
$lc = static fn(array $l): array => array_change_key_case($l);
$corta = static fn($t, int $n = 140): string => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string)$t, ENT_QUOTES | ENT_HTML5, 'UTF-8')))), 0, $n, '…');
$pega = static function (array $l, array $nomes) { foreach ($nomes as $n) if (array_key_exists($n, $l) && $l[$n] !== null && $l[$n] !== '') return $l[$n]; return null; };
try {
    $env = GreenPortalDatabase::env();
    $u = (new MenuCatalogoService($env))->universal();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $versao = 0;
    foreach (MigracaoCrud::selecionar($u, 'amb_questionario_versao', ['codquestionario' => 20]) as $v) $versao = max($versao, (int)$lc($v)['codversao']);
    $ids = [];
    foreach (MigracaoCrud::selecionar($u, 'amb_questionario_pergunta', ['codversao' => $versao]) as $p) $ids[(int)$lc($p)['codpergunta']] = true;
    $itensQ20 = [];
    foreach (MigracaoCrud::selecionar($u, 'amb_questionario_pergunta_legado_vinculo') as $v) {
        $v = $lc($v);
        if (isset($ids[(int)($v['codpergunta_destino'] ?? 0)])) $itensQ20[(int)$v['codigo_legislacao_origem']][(int)$v['codpergunta_destino']] = true;
    }
    $rel['leis_no_q20'] = count($itensQ20);

    $tipos = []; foreach (MigracaoCrud::selecionar($leg, 'tipos') as $t) { $t = $lc($t); $tipos[(int)($t['codtipo'] ?? 0)] = (string)($t['dsctipo'] ?? ''); }
    $ambitos = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) { $a = $lc($a); $ambitos[(int)($a['codambito'] ?? 0)] = (string)($a['dscambito'] ?? ''); }
    $checklist = MigracaoCrud::existe($leg, 'legislacaoxpergunta') ? MigracaoCrud::contarPor($leg, 'legislacaoxpergunta', 'CODLEGISLACAO') : [];
    $pais = []; $filhas = [];
    if (MigracaoCrud::existe($leg, 'legislacaopaixlegislacaofilha')) foreach (MigracaoCrud::selecionar($leg, 'legislacaopaixlegislacaofilha') as $r) {
        $r = $lc($r); $p = (int)($pega($r, ['codlegislacaopai', 'codlegislacao_pai', 'codpai']) ?? 0); $f = (int)($pega($r, ['codlegislacaofilha', 'codlegislacao_filha', 'codfilha']) ?? 0);
        if ($p && $f) { $filhas[$p][] = $f; $pais[$f][] = $p; }
    }
    $colunas = null; $leis = []; $naoAchadas = [];
    foreach ($itensQ20 as $cod => $perg) {
        $l = MigracaoCrud::primeiro($leg, 'legislacao', ['CODLEGISLACAO' => $cod]);
        if (!$l) { $naoAchadas[] = $cod; continue; }
        $l = $lc($l);
        $colunas ??= array_keys($l);
        $leis[] = [
            'cod' => $cod, 'codigo' => $pega($l, ['codigo']), 'tipo' => $tipos[(int)($l['codtipo'] ?? 0)] ?? null, 'nr' => $pega($l, ['nr', 'numero']), 'ano' => $pega($l, ['ano']),
            'ambito' => $ambitos[(int)($l['codambito'] ?? 0)] ?? null,
            'situacao' => $pega($l, ['situacao_da_lei', 'situacao', 'situacaodalei', 'status']),
            'texto' => $corta($pega($l, ['ementa', 'padrao', 'titulo', 'descricao']) ?? ''),
            'itens_q20' => count($perg), 'itens_checklist' => (int)($checklist[(string)$cod] ?? 0),
            'pais' => $pais[$cod] ?? [], 'filhas' => count($filhas[$cod] ?? []),
        ];
    }
    usort($leis, static fn($a, $b) => $b['itens_q20'] <=> $a['itens_q20']);
    $rel['colunas_legislacao'] = $colunas;
    $rel['nao_achadas_no_catalogo'] = $naoAchadas;
    $rel['por_tipo'] = array_count_values(array_map(static fn($x) => (string)$x['tipo'], $leis));
    $rel['por_ambito'] = array_count_values(array_map(static fn($x) => (string)$x['ambito'], $leis));
    $rel['por_situacao'] = array_count_values(array_map(static fn($x) => (string)$x['situacao'], $leis));
    $rel['leis'] = $leis;
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
