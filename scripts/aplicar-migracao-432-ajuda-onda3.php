<?php
declare(strict_types=1);

/*
 * Migração 432 — Ajuda das telas, onda 3 da revisão de 30/11/2026: inglês e espanhol completos.
 * Só o universal (ajuda_transacoes). Para cada ajuda, cada trecho marcado (<!-- mlNNN -->…<!-- /mlNNN -->) do português que tem
 * tradução em database/432_ajuda_onda3.php (mesma marca e mesmo português) tem o trecho trocado no inglês e no espanhol
 * (ou acrescentado, se faltar). O português não muda. O texto anterior em EN/ES vai para o log (storage/logs).
 * Também lista os trechos que continuam com EN ou ES abaixo de 60% do português sem tradução aqui.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-432-ajuda-onda3.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/432_ajuda_onda3.php';
$rel = ['ok' => true, 'migracao' => '432', 'modo' => 'APLICAR' . ($simular ? ' (SIMULACAO)' : ''), 'ajuda' => [], 'sem_traducao' => []];
$antigo = [];

$blocos = static function (string $html): array {
    preg_match_all('/<!-- (ml\d+) -->(.*?)<!-- \/\1 -->/s', $html, $m, PREG_SET_ORDER);
    $r = [];
    foreach ($m as $x) $r[$x[1]] = $x[2];
    return $r;
};
$tam = static fn(string $h): int => mb_strlen(trim((string)preg_replace('/\s+/u', ' ', strip_tags($h))));

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem a tabela ajuda_transacoes no universal');
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes') as $r) {
        $tr = (string)($r['transacao'] ?? '');
        try {
            $pt = $blocos((string)($r['texto_pt'] ?? ''));
            if (!$pt) continue;
            $dados = ['texto_en' => (string)($r['texto_en'] ?? ''), 'texto_es' => (string)($r['texto_es'] ?? '')];
            $trocados = [];
            foreach ($pt as $marca => $conteudo) {
                $h = substr(md5(trim($conteudo)), 0, 10);
                $t = $def['blocos'][$marca][$h] ?? null;
                if ($t === null) {
                    foreach (['en', 'es'] as $lg) {
                        $b = $blocos($dados['texto_' . $lg]);
                        if ($tam($conteudo) > 0 && $tam($b[$marca] ?? '') < 0.6 * $tam($conteudo)) { $rel['sem_traducao'][$tr][] = "$marca/$lg"; }
                    }
                    continue;
                }
                foreach (['en', 'es'] as $lg) {
                    $txt = $dados['texto_' . $lg];
                    $re = '/(<!-- ' . $marca . ' -->)(\s*)(.*?)(\s*)(<!-- \/' . $marca . ' -->)/s';
                    if (preg_match($re, $txt)) {
                        $novo = (string)preg_replace_callback($re, static fn(array $x): string => $x[1] . $x[2] . $t[$lg] . $x[4] . $x[5], $txt, 1);
                    } else {
                        $novo = ($txt === '' ? '' : rtrim($txt) . "\n") . "<!-- $marca -->\n" . $t[$lg] . "\n<!-- /$marca -->";
                    }
                    if ($novo !== $txt) { $dados['texto_' . $lg] = $novo; $trocados[$marca] = true; }
                }
            }
            if (!$trocados) continue;
            $acao = 'EN/ES ' . ($simular ? 'serão trocados' : 'trocados') . ': ' . implode(', ', array_keys($trocados));
            if (!$simular) {
                $antigo[$tr] = ['texto_en' => $r['texto_en'] ?? '', 'texto_es' => $r['texto_es'] ?? ''];
                $chave = isset($r['codajudatransacao']) && $r['codajudatransacao'] !== '' ? ['codajudatransacao' => $r['codajudatransacao']] : ['transacao' => $tr];
                MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
            }
            $rel['ajuda'][$tr] = $acao;
        } catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda'][$tr] = 'ERRO: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }

$rel['total'] = count($rel['ajuda']);
$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) {
    @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_432_ajuda_onda3' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    if ($antigo) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_432_ajuda_onda3_texto_anterior.json', json_encode($antigo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
