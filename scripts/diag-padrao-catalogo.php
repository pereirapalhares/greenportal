<?php
declare(strict_types=1);

/*
 * Diagnóstico (SÓ LEITURA, 11/12/2026) — como o campo PADRÃO do catálogo de Legislação (glegislacao_dbp.legislacao) é escrito,
 * para montar o prompt de IA do Padrão (passos 1 a 4 combinados com o usuário).
 * Saída na tela (redirecione para um .json): colunas da tabela, totais, tamanhos, idioma provável, formas de abertura, uso de "vide art",
 * títulos em MAIÚSCULAS, HTML, por âmbito e por tipo.
 * Amostras completas (até 6.000 caracteres cada) em storage\diag\padrao-catalogo-amostras.json:
 *   por grupo de âmbito (Federal, Estadual, Municipal, Internacional) × tipo mais comum, normas internacionais por país,
 *   e candidatas ao teste do passo 4 (vigentes, Padrão de tamanho médio, com PDF na pasta das normas quando dá para conferir).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-padrao-catalogo.php > C:\Temp\pad1.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

ini_set('memory_limit', '1536M');
@set_time_limit(0);
mt_srand(20261211);
$t0 = microtime(true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'somente_leitura' => true];
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cols = MigracaoCrud::colunas($leg, 'legislacao');
    $rel['colunas_legislacao'] = $cols;
    $rel['colunas_padrao_ou_idioma'] = array_values(array_filter($cols, static fn($c) => preg_match('/padr|_en$|_es$|_pt$|idioma|ingl|espan/i', $c)));
    $tipos = []; foreach (MigracaoCrud::selecionar($leg, 'tipos') as $r) { $r = array_change_key_case($r, CASE_UPPER); $tipos[(int)$r['CODTIPO']] = (string)$r['DSCTIPO']; }
    $ambs = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $r) { $r = array_change_key_case($r, CASE_UPPER); $ambs[(int)$r['CODAMBITO']] = (string)$r['DSCAMBITO']; }
    $leis = array_map(static fn($r) => array_change_key_case($r, CASE_UPPER), MigracaoCrud::selecionar($leg, 'legislacao'));
    $rel['lidas'] = count($leis);

    // pasta das normas (PDF = <CODIGO>.pdf): tenta achar pelo .env; sem ela, não confere
    // mesma regra de GedStorageService::pastaLegislacao(): GGED_LEGACY_ROOT\legislacao; código terminado em letra usa o PDF sem a letra
    $pasta = rtrim((string)($env['GGED_LEGACY_ROOT'] ?? 'E:\\projetoGreen\\GED'), '\\/') . DIRECTORY_SEPARATOR . 'legislacao';
    if (!is_dir($pasta)) $pasta = '';
    $rel['pasta_pdf'] = $pasta !== '' ? 'encontrada' : 'não localizada (candidatas sem conferência de PDF)';

    $grupo = static function (string $amb): string {
        $a = mb_strtoupper($amb);
        if (str_starts_with($a, 'INTERNACIONAL')) return 'Internacional';
        if (str_contains($a, 'FEDERAL') || $a === 'BRASIL') return 'Federal';
        if (str_starts_with($a, 'ESTADUAL') || str_starts_with($a, 'ESTADO')) return 'Estadual';
        if (str_starts_with($a, 'MUNICIPAL') || str_starts_with($a, 'MUNIC')) return 'Municipal';
        if (str_contains($a, 'ABNT') || str_contains($a, 'NBR') || str_contains($a, 'ISO')) return 'Normas técnicas';
        return 'Outros';
    };
    $texto = static fn(string $p): string => trim(preg_replace('/[ \t]+/', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $p)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    $idioma = static function (string $t): string {
        $t = ' ' . mb_strtolower(mb_substr($t, 0, 3000)) . ' ';
        $pt = preg_match_all('/ (não|são|ção|ções|deverá|deverão| do | da | dos | das | em | ao | à | pela | pelo )/u', $t);
        $es = preg_match_all('/ (el|los|las|del|deberá|deberán|según|artículo|también|ción) /u', $t) + preg_match_all('/ción /u', $t);
        $en = preg_match_all('/ (the|shall|must|of the|and|which|with) /u', $t);
        $m = max($pt, $es, $en);
        if ($m < 3) return 'indefinido';
        return $m === $pt ? 'pt' : ($m === $es ? 'es' : 'en');
    };
    $abertura = static function (string $t): string {
        $p = mb_strtolower(mb_substr(ltrim($t), 0, 60));
        foreach (['este requisito' => 'Este requisito…', 'esta norma' => 'Esta norma…', 'esta lei' => 'Esta lei…', 'fica estabelecid' => 'Fica estabelecido…', 'ficam estabelecid' => 'Ficam estabelecidos…',
            'estabelece' => 'Estabelece…', 'dispõe' => 'Dispõe…', 'disp' => 'Dispõe…', 'institui' => 'Institui…', 'regulamenta' => 'Regulamenta…', 'aprova' => 'Aprova…', 'altera' => 'Altera…',
            'a empresa' => 'A empresa…', 'as empresas' => 'As empresas…', 'o empregador' => 'O empregador…', 'art' => 'Art. …', 'considerando' => 'Considerando…', 'resolve' => 'Resolve…'] as $k => $v)
            if (str_starts_with($p, $k)) return $v;
        return 'outra';
    };
    $pct = static function (array $v, float $p): int { if (!$v) return 0; sort($v); return (int)$v[(int)floor(($p / 100) * (count($v) - 1))]; };

    $tot = ['com_padrao' => 0, 'vazio' => 0, 'com_html' => 0, 'vide_art' => 0, 'cita_art' => 0, 'titulos_maiusculas' => 0, 'linhas_mais_de_5' => 0];
    $tam = []; $porIdioma = []; $porAbertura = []; $porGrupo = []; $porTipo = []; $porSit = []; $itens = [];
    foreach ($leis as $l) {
        $amb = $ambs[(int)($l['CODAMBITO'] ?? 0)] ?? ''; $g = $grupo($amb); $tp = $tipos[(int)($l['CODTIPO'] ?? 0)] ?? '';
        $raw = (string)($l['PADRAO'] ?? ''); $t = $texto($raw);
        $porGrupo[$g]['total'] = ($porGrupo[$g]['total'] ?? 0) + 1;
        $porSit[(string)($l['SITUACAO_DA_LEI'] ?? '')] = ($porSit[(string)($l['SITUACAO_DA_LEI'] ?? '')] ?? 0) + 1;
        if (mb_strlen($t) < 20) { $tot['vazio']++; $porGrupo[$g]['vazio'] = ($porGrupo[$g]['vazio'] ?? 0) + 1; continue; }
        $tot['com_padrao']++;
        $n = mb_strlen($t); $tam[] = $n; $porGrupo[$g]['tam'][] = $n;
        $id = $idioma($t); $porIdioma[$id] = ($porIdioma[$id] ?? 0) + 1; $porGrupo[$g]['idioma'][$id] = ($porGrupo[$g]['idioma'][$id] ?? 0) + 1;
        $ab = $abertura($t); $porAbertura[$ab] = ($porAbertura[$ab] ?? 0) + 1;
        if ($raw !== strip_tags($raw)) $tot['com_html']++;
        if (preg_match('/vide\s+art/i', $t)) $tot['vide_art']++;
        if (preg_match('/\bart(s|igo|igos)?\.?\s*\d/iu', $t)) $tot['cita_art']++;
        if (preg_match('/^[\p{Lu}\s,;:ÇÃÕÁÉÍÓÚÂÊÔ\-]{12,}:?/mu', $t)) $tot['titulos_maiusculas']++;
        if (substr_count($t, "\n") > 5) $tot['linhas_mais_de_5']++;
        $porTipo[$tp] = ($porTipo[$tp] ?? 0) + 1;
        $itens[] = ['codlegislacao' => (int)$l['CODLEGISLACAO'], 'codigo' => (string)$l['CODIGO'], 'tipo' => $tp, 'nr' => (string)($l['NR'] ?? ''), 'ano' => (string)($l['ANO'] ?? ''),
            'ambito' => $amb, 'grupo' => $g, 'situacao' => (string)($l['SITUACAO_DA_LEI'] ?? ''), 'data_atualizacao' => substr((string)($l['DATA_ATUALIZACAO'] ?? ''), 0, 10),
            'areas' => implode(',', array_keys(array_filter(['MA' => ($l['MEIO_AMBIENTE'] ?? '') === 'Sim', 'SEG' => ($l['SEGURANCA'] ?? '') === 'Sim', 'QUAL' => ($l['QUALIDADE'] ?? '') === 'Sim', 'RS' => ($l['RESPOSABILIDADE'] ?? '') === 'Sim']))),
            'idioma' => $id, 'abertura' => $ab, 'tamanho' => $n, 'html' => $raw !== strip_tags($raw), 'padrao' => mb_substr($t, 0, 6000)];
    }
    unset($leis);
    arsort($porIdioma); arsort($porAbertura); arsort($porTipo); arsort($porSit);
    $rel['totais'] = $tot + ['tamanho_caracteres' => ['p10' => $pct($tam, 10), 'p25' => $pct($tam, 25), 'mediana' => $pct($tam, 50), 'p75' => $pct($tam, 75), 'p90' => $pct($tam, 90), 'max' => $tam ? max($tam) : 0]];
    $rel['idioma_provavel'] = $porIdioma;
    $rel['abertura'] = $porAbertura;
    $rel['situacao_da_lei'] = $porSit;
    $rel['tipos_top'] = array_slice($porTipo, 0, 30, true);
    foreach ($porGrupo as $g => &$x) { $x['tamanho_mediana'] = $pct($x['tam'] ?? [], 50); unset($x['tam']); if (isset($x['idioma'])) arsort($x['idioma']); } unset($x);
    $rel['por_grupo_ambito'] = $porGrupo;

    // amostras: por grupo × 4 tipos mais comuns do grupo (3 cada, tamanho entre p25 e p90 do conjunto), internacionais por âmbito (até 8), extremos
    $sorteia = static function (array $l, int $n): array { if (count($l) <= $n) return $l; $k = array_rand($l, $n); return array_map(static fn($i) => $l[$i], (array)$k); };
    $amostras = []; $p25 = $pct($tam, 25); $p90 = $pct($tam, 90);
    $porGT = [];
    foreach ($itens as $i) $porGT[$i['grupo']][$i['tipo']][] = $i;
    foreach ($porGT as $g => $tt) {
        uasort($tt, static fn($a, $b) => count($b) <=> count($a));
        foreach (array_slice($tt, 0, 4, true) as $tp => $lista) {
            $meio = array_values(array_filter($lista, static fn($i) => $i['tamanho'] >= $p25 && $i['tamanho'] <= $p90 && $i['idioma'] === 'pt'));
            foreach ($sorteia($meio ?: $lista, 3) as $i) $amostras[] = ['motivo' => "grupo $g · tipo $tp"] + $i;
        }
    }
    $intl = [];
    foreach ($itens as $i) if ($i['grupo'] === 'Internacional') $intl[$i['ambito']][] = $i;
    foreach ($intl as $amb => $lista) foreach ($sorteia($lista, 8) as $i) $amostras[] = ['motivo' => "internacional $amb"] + $i;
    // candidatas ao passo 4: vigentes (não revogadas), pt, tamanho médio, MA ou SEG, de grupos variados
    $cands = array_values(array_filter($itens, static fn($i) => !preg_match('/revog/i', $i['situacao']) && $i['idioma'] === 'pt' && $i['tamanho'] >= $p25 && $i['tamanho'] <= $p90 && $i['areas'] !== ''));
    $porG = []; foreach ($cands as $i) $porG[$i['grupo']][] = $i;
    $teste = [];
    foreach (['Federal' => 4, 'Estadual' => 2, 'Municipal' => 1, 'Internacional' => 3] as $g => $n) foreach ($sorteia($porG[$g] ?? [], $n + 4) as $i) {
        $i['pdf'] = $pasta !== '' ? is_file($pasta . DIRECTORY_SEPARATOR . (preg_match('/[A-Za-z]$/', $i['codigo']) ? substr($i['codigo'], 0, -1) : $i['codigo']) . '.pdf') : null;
        $teste[] = ['motivo' => "candidata passo 4 · $g"] + $i;
    }
    $rel['amostras'] = count($amostras); $rel['candidatas_passo4'] = count($teste);
    $dir = dirname(__DIR__) . '/storage/diag';
    @mkdir($dir, 0775, true);
    file_put_contents($dir . '/padrao-catalogo-amostras.json', json_encode(['gerado' => date('Y-m-d H:i:s'), 'amostras' => $amostras, 'candidatas_passo4' => $teste], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    $rel['arquivo_amostras'] = 'storage\\diag\\padrao-catalogo-amostras.json';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
