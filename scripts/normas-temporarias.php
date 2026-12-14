<?php
declare(strict_types=1);

/*
 * Normas temporárias já vencidas (14/12/2026) — lista usada pela Sugestão pela base para NÃO propor essas normas
 * (medidas da COVID-19, estado de calamidade / situação de emergência, vigência "até dd/mm/aaaa" já passada).
 * Lê o Padrão do catálogo (glegislacao_dbp.legislacao, só leitura) e grava storage/modelo_requisitos/temporarias.json.
 * Não muda nenhum requisito nem o catálogo: só tira essas normas das SUGESTÕES novas. Os requisitos que as empresas já têm ficam como estão.
 * 14/12/2026 (regras v2): cada item traz o trecho do Padrão/Ementa que levou à classificação, para conferência.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\normas-temporarias.php [--reconstruir] > C:\Temp\temp.json
 */

require_once dirname(__DIR__) . '/classes/RequisitoSugestao.php';

$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s')];
try {
    $t0 = microtime(true);
    $leis = RequisitoSugestao::temporarias(in_array('--reconstruir', $argv ?? [], true));
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $info = [];
    foreach (MigracaoCrud::selecionar($leg, 'vw_lei_monitor_indice') as $l) {
        $l = array_change_key_case($l, CASE_UPPER);
        if (isset($leis[(int)$l['CODLEGISLACAO']])) $info[(int)$l['CODLEGISLACAO']] = [(string)$l['CODIGO'], (string)($l['DSCAMBITO'] ?? ''), trim((string)($l['DSCTIPO'] ?? '') . ' ' . (string)($l['NR'] ?? '') . '/' . (string)($l['ANO'] ?? ''), ' /')];
    }
    $cache = json_decode((string)@file_get_contents(RequisitoSugestao::pasta() . DIRECTORY_SEPARATOR . 'temporarias.json'), true);
    $trechos = is_array($cache['trechos'] ?? null) ? $cache['trechos'] : [];
    $porMotivo = []; $lista = [];
    foreach ($leis as $c => $m) {
        $chave = preg_replace('/ em \d{2}\/\d{2}\/\d{4}$/', '', $m);
        $porMotivo[$chave] = ($porMotivo[$chave] ?? 0) + 1;
        [$cod, $amb, $norma] = $info[$c] ?? ['#' . $c, '', ''];
        $lista[] = ['codigo' => $cod, 'norma' => $norma, 'ambito' => $amb, 'motivo' => $m, 'trecho' => (string)($trechos[$c] ?? $trechos[(string)$c] ?? '')];
    }
    usort($lista, static fn($a, $b) => [$a['ambito'], $a['codigo']] <=> [$b['ambito'], $b['codigo']]);
    arsort($porMotivo);
    $rel += ['total' => count($leis), 'por_motivo' => $porMotivo, 'segundos' => round(microtime(true) - $t0, 1), 'lista' => $lista];
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
