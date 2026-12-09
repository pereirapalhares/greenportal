<?php
declare(strict_types=1);

/*
 * Migração 474 (09/12/2026) — Ajuda das transações de Requisitos legais e de Legislação x Empresas (universal, ajuda_transacoes).
 * As duas telas não tinham texto; cada uma ganha um texto curto sobre a tela (database/474_ajuda_requisitos_xempresas.php)
 * e, no fim, o trecho "Como os requisitos legais de uma unidade são montados e mantidos" da 473 (marca ajuda-473-fluxo).
 * Se já existir ajuda cadastrada (alguém escreveu depois), ela é mantida e só o trecho do fluxo é acrescentado ou trocado,
 * a não ser com --substituir.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-474-ajuda-requisitos-xempresas.php [--simular] [--substituir]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$substituir = in_array('--substituir', $args, true);
$env = GreenPortalDatabase::env();
$u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// cada arquivo de conteúdo é lido no seu próprio escopo (o da 473 tem variáveis com os mesmos nomes)
$ler = static fn(string $arq): array => (static fn(): array => require $arq)();
$telas = $ler(dirname(__DIR__) . '/database/474_ajuda_requisitos_xempresas.php');
$fluxo = $ler(dirname(__DIR__) . '/database/473_ajuda_requisitos_fluxo.php')['ajudas']['trecho']['texto'];
$marca = 'ajuda-473-fluxo';
$rel = ['ok' => true, 'migracao' => '474', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];

try {
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem ajuda_transacoes no universal');
    foreach ($telas as $chave => $d) {
        $linha = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $chave]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $chave) === 0) { $linha = $x; break; }
        $temTexto = $linha && trim(strip_tags((string)preg_replace('/<!-- ' . preg_quote($marca, '/') . ' -->.*?<!-- \/' . preg_quote($marca, '/') . ' -->/s', '', (string)($linha['texto_pt'] ?? '')))) !== '';
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $base = ($temTexto && !$substituir) ? trim((string)preg_replace('/\s*<!-- ' . preg_quote($marca, '/') . ' -->.*?<!-- \/' . preg_quote($marca, '/') . ' -->/s', '', (string)($linha['texto_' . $lg] ?? ''))) : $d['texto'][$lg];
            $dados['texto_' . $lg] = $base . "\n<!-- $marca -->" . $fluxo[$lg] . "<!-- /$marca -->";
            if (!$temTexto || $substituir) $dados['titulo_' . $lg] = $d['titulo'][$lg];
        }
        $acao = !$linha ? 'incluída (texto da tela + fluxo)' : (($temTexto && !$substituir) ? 'já tinha texto: mantido, trecho do fluxo regravado' : 'atualizada (texto da tela + fluxo)');
        if ($simular) { $rel['ajuda'][$chave] = 'será ' . $acao; continue; }
        if (!$linha) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $chave, 'ativo' => 1] + $dados);
        else {
            $k = ['transacao' => (string)$linha['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($linha[$pk]) && $linha[$pk] !== '') { $k = [$pk => $linha[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $dados + ['ativo' => 1]);
        }
        $rel['ajuda'][$chave] = $acao;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
