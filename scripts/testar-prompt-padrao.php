<?php
declare(strict_types=1);

/*
 * Teste do prompt do Padrão (passo 4, 11/12/2026). NÃO grava no catálogo.
 * Para cada lei escolhida: lê o Padrão atual do catálogo, extrai o texto do PDF da pasta das normas (pdftotext), pede à IA o Padrão
 * em PT/EN/ES com o prompt do arquivo e monta uma página lado a lado (catálogo × IA) para o ADMINISTRADOR julgar.
 * Única gravação: o consumo de IA no taxímetro do banco escolhido (--banco, padrão gmodelo_dbp, empresa de teste).
 * Saída: storage\diag\teste-padrao-AAAAMMDD-HHMMSS.html (+ .json) e um resumo na tela.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\testar-prompt-padrao.php [--codigos=A,B] [--prompt=storage\diag\prompt-padrao-v1.txt] [--banco=gmodelo_dbp] > C:\Temp\pad4.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/IaTaximetro.php';
require_once dirname(__DIR__) . '/classes/LegislacaoTextos.php';
require_once dirname(__DIR__) . '/classes/LegislacaoAssociacoes.php';

@set_time_limit(0);
$raiz = dirname(__DIR__);
$args = []; foreach (array_slice($argv ?? [], 1) as $a) if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) $args[$m[1]] = $m[2] ?? '1';
$codigos = array_values(array_filter(array_map('trim', explode(',', (string)($args['codigos'] ?? 'LIC0058B,LB3414,NT0647,RS0061D,RS2159,LIC1937,RS1435,LIC5767,TER2252,COR0179')))));
$arqPrompt = (string)($args['prompt'] ?? $raiz . '/storage/diag/prompt-padrao-v1.txt');
if (!is_file($arqPrompt) && is_file($raiz . '/' . $arqPrompt)) $arqPrompt = $raiz . '/' . $arqPrompt;
$banco = (string)($args['banco'] ?? 'gmodelo_dbp');
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'grava_no_catalogo' => false, 'banco_taximetro' => $banco, 'prompt' => basename($arqPrompt), 'leis' => []];
$sair = static function (array $r): never { echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL; exit($r['ok'] ? 0 : 1); };
if (!is_file($arqPrompt)) $sair(['ok' => false, 'erro' => 'prompt não encontrado: ' . $arqPrompt]);
$prompt = (string)file_get_contents($arqPrompt);
$_SESSION = ['tenant' => ['banco_dados' => $banco], 'usuario' => ['codusuario' => 1]];

$env = GreenPortalDatabase::env();
$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$tipos = []; foreach (MigracaoCrud::selecionar($leg, 'tipos') as $r) { $r = array_change_key_case($r, CASE_UPPER); $tipos[(int)$r['CODTIPO']] = (string)$r['DSCTIPO']; }
$ambs = []; foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $r) { $r = array_change_key_case($r, CASE_UPPER); $ambs[(int)$r['CODAMBITO']] = (string)$r['DSCAMBITO']; }
$pasta = rtrim((string)($env['GGED_LEGACY_ROOT'] ?? 'E:\\projetoGreen\\GED'), '\\/') . DIRECTORY_SEPARATOR . 'legislacao';
$pdftotext = (string)(getenv('GREEN_PDFTOTEXT') ?: $raiz . '\\tools\\poppler\\Library\\bin\\pdftotext.exe');
if (!is_file($pdftotext)) $sair($rel + ['ok' => false, 'erro' => 'pdftotext não encontrado: ' . $pdftotext]);
@mkdir($raiz . '/storage/runtime/teste-padrao', 0775, true);

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$blocos = []; $tot = ['usd' => 0.0];
foreach ($codigos as $cod) {
    $l = null; foreach (MigracaoCrud::selecionar($leg, 'legislacao', ['CODIGO' => $cod], 20) as $x) { $x = array_change_key_case($x, CASE_UPPER); if (strcasecmp((string)$x['CODIGO'], $cod) === 0) { $l = $x; break; } }
    if (!$l) { $rel['leis'][$cod] = 'não encontrada no catálogo'; continue; }
    $pdf = $pasta . DIRECTORY_SEPARATOR . (preg_match('/[A-Za-z]$/', $cod) ? substr($cod, 0, -1) : $cod) . '.pdf';
    if (!is_file($pdf)) { $rel['leis'][$cod] = 'sem PDF na pasta das normas'; continue; }
    $txtArq = $raiz . '/storage/runtime/teste-padrao/' . $cod . '.txt';
    $p = proc_open([$pdftotext, '-enc', 'UTF-8', '-layout', $pdf, $txtArq], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $raiz, null, ['bypass_shell' => true]);
    if (is_resource($p)) { foreach ($pipes as $pp) fclose($pp); proc_close($p); }
    $texto = trim((string)@file_get_contents($txtArq)); @unlink($txtArq);
    $texto = preg_replace("/[ \t]{2,}/", ' ', $texto) ?? $texto; $texto = preg_replace("/\n{3,}/", "\n\n", $texto) ?? $texto;
    if (mb_strlen($texto) < 200) { $rel['leis'][$cod] = 'PDF sem texto (escaneado?)'; continue; }
    $corte = mb_strlen($texto) > 60000;
    $areas = implode(', ', array_keys(array_filter(['Meio ambiente' => ($l['MEIO_AMBIENTE'] ?? '') === 'Sim', 'Segurança' => ($l['SEGURANCA'] ?? '') === 'Sim', 'Qualidade' => ($l['QUALIDADE'] ?? '') === 'Sim', 'Responsabilidade social' => ($l['RESPOSABILIDADE'] ?? '') === 'Sim'])));
    $norma = trim(($tipos[(int)$l['CODTIPO']] ?? '') . ' ' . $l['NR'] . '/' . $l['ANO']);
    $dados = ['hoje' => date('Y-m-d'), 'norma' => $norma, 'orgao' => '', 'ambito' => $ambs[(int)$l['CODAMBITO']] ?? '', 'areas' => $areas, 'ementa' => '',
        'texto' => mb_substr($texto, 0, 60000) . ($corte ? "\n[texto cortado: a norma continua]" : '')];
    $t0 = microtime(true);
    try {
        $r = LegislacaoAssociacoes::iaJson('LEG_PADRAO_NORMA', 'LEG_PADRAO_NORMA', 'pt', $dados, 6000, 'legislacao', (string)$l['CODLEGISLACAO'], $prompt, 'SCRIPT');
        $ok = true; $erro = '';
    } catch (Throwable $ex) { $r = []; $ok = false; $erro = $ex->getMessage(); }
    $seg = round(microtime(true) - $t0, 1);
    $atual = trim((string)$l['PADRAO']);
    $rel['leis'][$cod] = ['norma' => $norma, 'ambito' => $ambs[(int)$l['CODAMBITO']] ?? '', 'ok' => $ok, 'erro' => $erro, 'segundos' => $seg, 'texto_chars' => mb_strlen($texto), 'cortado' => $corte,
        'catalogo_chars' => mb_strlen($atual), 'ia_pt_chars' => mb_strlen((string)($r['padrao_pt'] ?? '')), 'ia_en_chars' => mb_strlen((string)($r['padrao_en'] ?? '')), 'ia_es_chars' => mb_strlen((string)($r['padrao_es'] ?? ''))];
    $blocos[] = ['cod' => $cod, 'norma' => $norma, 'ambito' => $ambs[(int)$l['CODAMBITO']] ?? '', 'areas' => $areas, 'atual' => $atual, 'ia' => $r, 'erro' => $erro, 'seg' => $seg, 'corte' => $corte, 'chars' => mb_strlen($texto)];
    fwrite(STDERR, "$cod: " . ($ok ? 'ok' : 'ERRO ' . $erro) . " ($seg s)\n");
}

$h = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Teste do Padrão com IA</title><style>body{font-family:Arial,sans-serif;font-size:13px;margin:16px;color:#222}'
    . 'h1{font-size:18px}h2{font-size:15px;margin:22px 0 4px;border-top:2px solid #1f3b57;padding-top:8px}.meta{color:#555;margin-bottom:6px}.g{display:grid;grid-template-columns:1fr 1fr;gap:10px}'
    . '.c{border:1px solid #ccc;border-radius:6px;padding:8px;white-space:pre-wrap;background:#fafafa}.c h3{margin:0 0 6px;font-size:12px;color:#1f3b57;text-transform:uppercase}'
    . 'details{margin-top:6px}.err{color:#a5281b}</style></head><body><h1>Teste do Padrão com IA — catálogo × IA (' . $e(date('d/m/Y H:i')) . ')</h1>'
    . '<p>Prompt: ' . $e(basename($arqPrompt)) . '. Nada foi gravado no catálogo. Julgue cada lei: a versão da IA está no estilo do catálogo? Falta ou sobra algo? Inventou algo?</p>';
foreach ($blocos as $b) {
    $h .= '<h2>' . $e($b['cod'] . ' — ' . $b['norma']) . '</h2><div class="meta">' . $e($b['ambito']) . ' · ' . $e($b['areas']) . ' · texto do PDF: ' . number_format($b['chars'], 0, ',', '.') . ' caracteres'
        . ($b['corte'] ? ' (IA leu só os primeiros 60.000)' : '') . ' · ' . $b['seg'] . ' s</div>';
    if ($b['erro'] !== '') { $h .= '<p class="err">Erro: ' . $e($b['erro']) . '</p>'; continue; }
    $h .= '<div class="g"><div class="c"><h3>Catálogo hoje</h3>' . $e($b['atual']) . '</div><div class="c"><h3>IA — português</h3>' . $e($b['ia']['padrao_pt'] ?? '') . '</div></div>'
        . '<details><summary>IA — inglês e espanhol</summary><div class="g"><div class="c"><h3>IA — inglês</h3>' . $e($b['ia']['padrao_en'] ?? '') . '</div><div class="c"><h3>IA — espanhol</h3>' . $e($b['ia']['padrao_es'] ?? '') . '</div></div></details>';
}
$h .= '</body></html>';
$nome = 'teste-padrao-' . date('Ymd-His');
@mkdir($raiz . '/storage/diag', 0775, true);
file_put_contents($raiz . '/storage/diag/' . $nome . '.html', $h);
file_put_contents($raiz . '/storage/diag/' . $nome . '.json', json_encode($blocos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
$rel['pagina'] = 'storage\\diag\\' . $nome . '.html';
$sair($rel);
