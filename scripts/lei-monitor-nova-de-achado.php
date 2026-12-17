<?php
declare(strict_types=1);

/*
 * 17/12/2026 — Cria um achado "Norma nova" a partir de outro achado do mesmo ato, quando o ato revoga ou altera leis do catálogo e,
 * além disso, é ele mesmo uma norma nova que precisa entrar no catálogo (ex.: Resolução Conjunta CNRH/CONAMA nº 1/2026 — reúso de água —
 * que revogou as Res. CNRH 54/2005 e 121/2010: o leitor gerou só as revogações). O achado novo aparece pendente no Acompanhamento das leis
 * e é incluído pela tela (texto, PDF, Padrão revisado). Não grava nada no catálogo.
 * Uso: php scripts\lei-monitor-nova-de-achado.php --codachado=N --temas=TEMA1,TEMA2 [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

date_default_timezone_set('America/Sao_Paulo');
$op = ['simular' => false, 'cod' => 0, 'temas' => ''];
foreach (array_slice($argv ?? [], 1) as $a) {
    if ($a === '--simular') $op['simular'] = true;
    elseif (preg_match('/^--codachado=(\d+)$/', $a, $m)) $op['cod'] = (int)$m[1];
    elseif (preg_match('/^--temas=([A-Z0-9_,]+)$/', $a, $m)) $op['temas'] = str_replace(',', ', ', $m[1]);
}
$rel = ['ok' => true, 'modo' => $op['simular'] ? 'SIMULACAO' : 'APLICAR'];
try {
    if ($op['cod'] <= 0) throw new InvalidArgumentException('informe --codachado=N');
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $o = null;
    foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_achado', ['CODACHADO' => $op['cod']]) as $r) { $r = array_change_key_case($r, CASE_UPPER); if ((int)$r['CODACHADO'] === $op['cod']) $o = $r; }
    if (!$o) throw new RuntimeException('achado ' . $op['cod'] . ' não encontrado');
    $chave = mb_substr(preg_replace('/:[^:]*$/', '', (string)$o['CHAVE']) . ':NOVA', 0, 160);
    $ja = array_values(array_filter(MigracaoCrud::selecionar($leg, 'lei_monitor_achado', ['CHAVE' => $chave]), static fn($r) => (string)(array_change_key_case($r, CASE_UPPER)['CHAVE'] ?? '') === $chave));
    $rel['origem'] = ['codachado' => $op['cod'], 'ato' => (string)$o['ATO'], 'tipo' => (string)$o['TIPO'], 'texto' => mb_strlen(strip_tags((string)($o['TEXTO_HTML'] ?? ''))) . ' caracteres'];
    if ($ja) { $rel['resultado'] = 'já existe o achado de norma nova ' . (int)array_change_key_case($ja[0], CASE_UPPER)['CODACHADO'] . ' (nada a fazer)'; }
    else {
        $novo = ['CHAVE' => $chave, 'FONTE' => (string)$o['FONTE'], 'TIPO' => 'NOVA_NORMA', 'CONFIANCA' => 'ALTA', 'DATA_PUBLICACAO' => (string)$o['DATA_PUBLICACAO'],
            'SECAO' => $o['SECAO'] ?? null, 'ORGAO' => (string)$o['ORGAO'], 'ATO' => (string)$o['ATO'], 'EMENTA' => (string)$o['EMENTA'],
            'TRECHO' => mb_substr((string)($o['EMENTA'] ?: $o['TRECHO']), 0, 1500), 'URL' => (string)$o['URL'], 'TEMAS' => $op['temas'] !== '' ? $op['temas'] : ($o['TEMAS'] ?? null),
            'EMPRESAS' => 0, 'UNIDADES' => 0, 'SITUACAO' => 'PENDENTE', 'TEXTO_HTML' => $o['TEXTO_HTML'] ?? null,
            'OBSERVACAO' => 'Norma nova criada a partir do achado ' . $op['cod'] . ' (o leitor registrou só a revogação/alteração das leis do catálogo).'];
        if ($op['simular']) $rel['resultado'] = 'será criado o achado de norma nova (temas: ' . ($novo['TEMAS'] ?? '-') . ')';
        else { $id = MigracaoCrud::inserir($leg, 'lei_monitor_achado', array_filter($novo, static fn($v) => $v !== null)); $rel['resultado'] = 'criado o achado de norma nova ' . $id; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
