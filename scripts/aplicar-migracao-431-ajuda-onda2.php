<?php
declare(strict_types=1);

/*
 * Migração 431 — Ajuda das telas, onda 2 da revisão de 30/11/2026: 35 telas do menu sem ajuda (Setup, Administração, Segurança,
 * catálogos do Módulo Legal, Medição, Homologação…) e 10 telas que tinham só uma linha (Usuários, Grupos, Formulários, Listas,
 * Setup/Menu, Tipos, Âmbitos, Assuntos, Legislação × Empresa e Legislação × Controle).
 * Só o universal (ajuda_transacoes). Tela sem ajuda ganha uma nova; tela com ajuda de uma linha (marcada 'substituir') tem a linha
 * antiga trocada pelo trecho <!-- ml431 --> (o texto antigo fica no log); nas demais o trecho é acrescentado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-431-ajuda-onda2.php [--simular]
 *      ... --remover   tira o trecho <!-- ml431 -->
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$remover = in_array('--remover', $args, true);
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/431_ajuda_onda2.php';
$m = $def['marca'];
$rel = ['ok' => true, 'migracao' => '431', 'modo' => ($remover ? 'REMOVER' : 'APLICAR') . ($simular ? ' (SIMULACAO)' : ''), 'ajuda' => []];

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem a tabela ajuda_transacoes no universal');
    foreach ($def['telas'] as $transacao => $t) {
        try {
            $atual = null;
            foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $transacao]) as $r) if (strcasecmp((string)($r['transacao'] ?? ''), $transacao) === 0) { $atual = $r; break; }
            if ($atual === null && $remover) { $rel['ajuda'][$transacao] = 'sem ajuda'; continue; }
            $dados = [];
            $trocas = 0;
            foreach (['pt', 'en', 'es'] as $lg) {
                $velho = trim((string)preg_replace('/\s*<!-- ' . $m . ' -->.*?<!-- \/' . $m . ' -->/s', '', (string)($atual['texto_' . $lg] ?? '')));
                if (!$remover && !empty($t['substituir']) && $velho !== '' && mb_strlen(strip_tags($velho)) <= 200) { $rel['texto_antigo'][$transacao][$lg] = $velho; $velho = ''; $trocas++; }
                if (!$remover) foreach ((array)($t['trocas'][$lg] ?? []) as $re => $novo) { $n = 0; $velho = (string)preg_replace($re, $novo, $velho, -1, $n); $trocas += $n; }
                $dados['texto_' . $lg] = $remover ? $velho : ($velho === '' ? '' : $velho . "\n") . "<!-- $m -->\n" . $t[$lg] . "\n<!-- /$m -->";
                if (!$remover && ($atual === null || trim((string)($atual['titulo_' . $lg] ?? '')) === '')) $dados['titulo_' . $lg] = $t['titulo'][$lg];
            }
            if ($atual !== null) {
                $igual = true;
                foreach ($dados as $k => $v) if ((string)($atual[$k] ?? '') !== $v) $igual = false;
                if ($igual) { $rel['ajuda'][$transacao] = 'igual'; continue; }
            }
            $acao = ($atual === null ? 'incluída' : ($remover ? 'trecho retirado' : 'atualizada')) . ($trocas ? " ($trocas troca(s) no texto antigo)" : '');
            if ($simular) { $rel['ajuda'][$transacao] = 'será ' . $acao; continue; }
            if ($atual === null) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $transacao] + $dados + ['ativo' => 1]);
            else {
                $chave = ['transacao' => (string)$atual['transacao']];
                foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($atual[$pk]) && $atual[$pk] !== '') { $chave = [$pk => $atual[$pk]]; break; }
                MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
            }
            $rel['ajuda'][$transacao] = $acao;
        } catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda'][$transacao] = 'ERRO: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_431_ajuda_onda2' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
