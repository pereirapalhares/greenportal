<?php
declare(strict_types=1);

/*
 * Migração 556 (21/12/2026) — ajuda de Home › Meu plano da semana: tira os trechos que ainda falam da faixa do topo (semana e números
 * atrasadas / vencem em 7 dias / vencem em 30 dias), que saiu da tela no lote lg978. Universal (ajuda_transacoes, home_plano), PT/EN/ES.
 * Só remove parágrafos e itens de lista que citam esses números; mostra no relatório o que foi tirado. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-556-ajuda-plano-sem-topo.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '556', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$pad = '/vencem em (7|30) dias|due in (7|30) days|vencen en (7|30) d[ií]as|Semana de \d|Week of \d|Semana del \d/iu';
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $x = null;
    foreach (['home_plano', 'HOME_PLANO'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) $x = $l; }
    }
    if (!$x) $rel['ajuda']['home_plano'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = preg_replace_callback('/<(p|li)\b[^>]*>.*?<\/\1>/isu', static function ($m) use ($pad, $lg, &$rel) {
                if (!preg_match($pad, strip_tags($m[0]))) return $m[0];
                $rel['removido'][$lg][] = mb_substr(trim(strip_tags($m[0])), 0, 220);
                return '';
            }, $t) ?? $t;
            $n = preg_replace('/<(ul|ol)\b[^>]*>\s*<\/\1>/iu', '', $n) ?? $n;
            if ($n !== $t) $d['texto_' . $lg] = $n;
            if (preg_match($pad, strip_tags($n))) $rel['ainda_cita'][$lg] = 'sim (fora de parágrafo ou item de lista; ver à mão)';
        }
        $rel['ajuda']['home_plano'] = $d ? ($simular ? 'trechos serão tirados' : 'trechos tirados') : 'nada a tirar';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
