<?php
declare(strict_types=1);

/*
 * Migração 547 (20/12/2026) — bateria do assistente (N03): a Ajuda de Não Conformidades › Minhas ocorrências ainda dizia
 * "inclusive as finalizadas", mas desde o lg894 a tela abre só com as não finalizadas. Troca a frase em PT/EN/ES
 * (ajuda_transacoes NAOCONFORMIDADES_MINHASOCORRENCIAS). Uso: php scripts\aplicar-migracao-547-ajuda-minhas-ocorrencias.php [--simular].
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '547', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$TROCAS = [
    'pt' => ['/,?\s*inclusive as finalizadas\./u', '. A tela abre só com as não finalizadas; para ver as finalizadas, mude o filtro da coluna Etapa.'],
    'en' => ['/,?\s*(including|even) (the )?(finali[sz]ed|closed|finished)( ones)?\./iu', '. The screen opens with the open ones only; to see the closed ones, change the Stage column filter.'],
    'es' => ['/,?\s*(incluso|incluidas|inclusive) las finalizadas\./iu', '. La pantalla abre solo con las no finalizadas; para ver las finalizadas, cambie el filtro de la columna Etapa.'],
];
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'NAOCONFORMIDADES_MINHASOCORRENCIAS'; $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    if (!$x) $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach ($TROCAS as $lg => [$re, $novo]) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = (string)preg_replace($re, $novo, $t, 1);
            $rel['ajuda'][$tr . ' ' . $lg] = $n !== $t ? ($simular ? 'frase será trocada' : 'frase trocada') : (str_contains($t, $novo) ? 'já atualizada' : 'frase não encontrada: nada feito');
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = 'ERRO: ' . $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
