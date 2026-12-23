<?php
declare(strict_types=1);

/*
 * Migração 548 (20/12/2026) — complemento da 547: no texto em inglês da Ajuda de Minhas ocorrências a frase não tinha a forma
 * esperada. Aqui a frase em inglês que fala de emitente/gestor/responsável E de NCs encerradas é trocada inteira pela regra atual.
 * Mostra a frase antiga no relatório. Uso: php scripts\aplicar-migracao-548-ajuda-minhas-ocorrencias-en.php [--simular].
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '548', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$NOVA = 'The NCs in which you are the issuer, manager, owner or owner of an action. The screen opens with the open ones only; to see the closed ones, change the Stage column filter.';
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'NAOCONFORMIDADES_MINHASOCORRENCIAS'; $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    if (!$x) $rel['ajuda'] = 'sem ajuda cadastrada: nada feito';
    else {
        $t = (string)($x['texto_en'] ?? '');
        if (str_contains($t, $NOVA)) $rel['ajuda'] = 'já atualizada';
        elseif (preg_match('/[A-Z][^.<>]*\b(issuer|manager)\b[^.<>]*\b(closed|finali[sz]ed|finished|completed|ended)\b[^.<>]*\./u', $t, $m)) {
            $rel['frase_antiga'] = $m[0];
            $rel['ajuda'] = $simular ? 'frase será trocada' : 'frase trocada';
            if (!$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], ['texto_en' => str_replace($m[0], $NOVA, $t)]);
        } else {
            $rel['ajuda'] = 'frase não encontrada: nada feito';
            $rel['inicio_do_texto_en'] = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($t)) ?? ''), 0, 400);
        }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = 'ERRO: ' . $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
