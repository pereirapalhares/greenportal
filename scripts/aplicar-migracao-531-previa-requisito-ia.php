<?php
declare(strict_types=1);

/*
 * Migração 531 (17/12/2026, lote lg855) — pedido do usuário: "mude o menu Levantamento por planilha por Prévia Requisito legal por IA".
 * O código da tela (LEGISLACAO_LEVANTAMENTO_PLANILHA) e o arquivo não mudam: permissões e links continuam valendo.
 *  - menu: rótulos PT/EN/ES;
 *  - ajuda das transações: troca o nome em títulos e textos de todas as ajudas (com o gênero: "do Levantamento" → "da Prévia");
 *  - Guia do usuário: a mesma troca, publicada como nova versão.
 * Uso: php scripts\aplicar-migracao-531-previa-requisito-ia.php [--simular]. Pode rodar de novo (não acha mais o nome antigo).
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '531', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menu' => '', 'ajuda' => [], 'guia' => ''];
const MENU = 'LEGISLACAO_LEVANTAMENTO_PLANILHA';
const ROTULO = ['label' => 'Prévia do requisito legal por IA', 'label_pt' => 'Prévia do requisito legal por IA', 'label_en' => 'AI legal requirement preview', 'label_es' => 'Vista previa del requisito legal por IA'];
const PARES = [
    'Manutenção Legal › Levantamento por planilha' => 'Manutenção Legal › Prévia do requisito legal por IA',
    'Levantamento por planilha não instalado' => 'Prévia do requisito legal por IA não instalada',
    'pelo Levantamento por planilha' => 'pela Prévia do requisito legal por IA',
    'do Levantamento por planilha' => 'da Prévia do requisito legal por IA',
    'no Levantamento por planilha' => 'na Prévia do requisito legal por IA',
    'ao Levantamento por planilha' => 'à Prévia do requisito legal por IA',
    'o Levantamento por planilha' => 'a Prévia do requisito legal por IA',
    'Levantamento por planilha' => 'Prévia do requisito legal por IA',
    'the Spreadsheet survey' => 'the AI legal requirement preview',
    'Spreadsheet survey' => 'AI legal requirement preview',
    'del Levantamiento por planilla' => 'de la Vista previa del requisito legal por IA',
    'en el Levantamiento por planilla' => 'en la Vista previa del requisito legal por IA',
    'al Levantamiento por planilla' => 'a la Vista previa del requisito legal por IA',
    'el Levantamiento por planilla' => 'la Vista previa del requisito legal por IA',
    'Levantamiento por planilla' => 'Vista previa del requisito legal por IA',
];

$cat = new MenuCatalogoService($env); $u = $cat->universal();
// troca só no início de palavra ("módulo Levantamento…" não pode virar "módula Prévia…"), sempre a chave mais longa
$troca = static function (string $t): string {
    static $re = null;
    if ($re === null) { $k = array_keys(PARES); usort($k, static fn($a, $b) => mb_strlen($b) <=> mb_strlen($a)); $re = '/(?<!\\p{L})(' . implode('|', array_map(static fn($x) => preg_quote($x, '/'), $k)) . ')/u'; }
    return preg_replace_callback($re, static fn($m) => PARES[$m[1]], $t);
};
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 1. menu
try {
    $m = null; foreach (MigracaoCrud::selecionar($u, 'menus', ['codigo' => MENU]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['codigo'], MENU) === 0) $m = $x; }
    if (!$m) throw new RuntimeException('menu ' . MENU . ' não existe');
    if (($m['label_pt'] ?? '') === ROTULO['label_pt'] && ($m['label_en'] ?? '') === ROTULO['label_en'] && ($m['label_es'] ?? '') === ROTULO['label_es']) $rel['menu'] = 'já renomeado';
    elseif ($simular) $rel['menu'] = '"' . ($m['label_pt'] ?? $m['label']) . '" / "' . ($m['label_en'] ?? '') . '" / "' . ($m['label_es'] ?? '') . '" → "' . implode('" / "', [ROTULO['label_pt'], ROTULO['label_en'], ROTULO['label_es']]) . '"';
    else { $d = ROTULO + $m; unset($d['codmenu']); $r = $cat->gravar($d, (int)$m['codmenu']);
        $err = array_filter($r['empresas'], static fn($x) => str_starts_with((string)$x, 'ERRO')); if ($err) $rel['ok'] = false;
        $rel['menu'] = 'renomeado (antes: "' . ($m['label_pt'] ?? $m['label']) . '"), replicado em ' . count($r['empresas']) . ' empresa(s)' . ($err ? '; ERROS: ' . json_encode($err, JSON_UNESCAPED_UNICODE) : ''); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['menu'] = 'ERRO: ' . $e->getMessage(); }

// 2. ajuda das transações
try {
    $campos = ['titulo_pt', 'titulo_en', 'titulo_es', 'texto_pt', 'texto_en', 'texto_es'];
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', []) as $x) {
        $x = array_change_key_case($x); $d = [];
        foreach ($campos as $c) if (isset($x[$c]) && is_string($x[$c])) { $n = $troca($x[$c]); if ($n !== $x[$c]) $d[$c] = $n; }
        if (!$d) continue;
        $rel['ajuda'][(string)$x['transacao']] = ($simular ? 'será atualizada' : 'atualizada') . ' (' . implode(', ', array_keys($d)) . ')';
        if (!$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
    if (!$rel['ajuda']) $rel['ajuda'] = 'nada a mudar';
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda'] = 'ERRO: ' . $e->getMessage(); }

// 3. Guia do usuário
try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']);
    $js = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $novo = $troca($js);
    if ($novo === $js) $rel['guia'] = 'nada a mudar';
    else {
        $n = 0; foreach (PARES as $a => $b) $n += substr_count($js, $a);
        $doc2 = $s->normalizar(json_decode($novo, true, 512, JSON_THROW_ON_ERROR)); $s->validarParaPublicacao($doc2);
        if ($simular) $rel['guia'] = $n . ' ocorrência(s); será publicado como nova versão';
        else { $autor = ['nome' => 'Migração 531', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc2, (int)$ras['revisao'], $autor);
            $pub = $s->publicar($rev, 'Migração 531: Levantamento por planilha passa a se chamar Prévia do requisito legal por IA.', $autor); $rel['guia'] = $n . ' ocorrência(s); publicada a versão ' . ($pub['numero'] ?? '?'); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
