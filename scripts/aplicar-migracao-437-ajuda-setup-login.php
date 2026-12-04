<?php
declare(strict_types=1);

/*
 * Migração 437 — Ajuda de Segurança › Login (SETUP_LOGIN), 04/12/2026: nova tela que edita todos os textos do login em PT/EN/ES.
 * A ajuda antiga (431) é TROCADA inteira (título e texto); o texto anterior fica no log JSON (storage/logs) para voltar se preciso.
 * Só o universal (ajuda_transacoes). Nada muda nas tabelas das empresas. Runner da 436, com troca completa.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-437-ajuda-setup-login.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$remover = false;
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/437_ajuda_setup_login.php';
$m = $def['marca'];
$rel = ['ok' => true, 'migracao' => '437', 'anterior' => [], 'modo' => ($remover ? 'REMOVER' : 'APLICAR') . ($simular ? ' (SIMULACAO)' : ''), 'ajuda' => []];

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
                if ($atual !== null) $rel['anterior'][$transacao]['titulo_' . $lg] = (string)($atual['titulo_' . $lg] ?? '');
                if ($atual !== null) $rel['anterior'][$transacao]['texto_' . $lg] = (string)($atual['texto_' . $lg] ?? '');
                $dados['texto_' . $lg] = "<!-- $m -->\n" . $t[$lg] . "\n<!-- /$m -->";
                $dados['titulo_' . $lg] = $t['titulo'][$lg];
            }
            if ($atual !== null) {
                $igual = true;
                foreach ($dados as $k => $v) if ((string)($atual[$k] ?? '') !== $v) $igual = false;
                if ($igual) { $rel['ajuda'][$transacao] = 'igual'; continue; }
            }
            $acao = $atual === null ? 'incluída' : 'trocada';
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
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_437_ajuda_setup_login' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$saida = $rel; unset($saida['anterior']);
echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
