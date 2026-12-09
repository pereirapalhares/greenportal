<?php
declare(strict_types=1);

/*
 * Migração 473 (09/12/2026) — Ajuda detalhada de como montar e manter os requisitos legais de cada unidade.
 * Conteúdo: database/473_ajuda_requisitos_fluxo.php. Só o universal (guniversal_dbp) é alterado.
 *
 * 1. Guia do usuário (Administração › Guia do usuário), módulo "legal": junta ao rascunho e publica uma nova versão:
 *    - a fase "Definir e manter os requisitos de cada unidade" (logo depois de "Montar a base legal");
 *    - 4 tarefas "Como fazer", 3 itens de menu, 3 termos;
 *    - 4 guias passo a passo com "Mostre-me" (levantamento por planilha, perguntas-chave da unidade, aprovar perguntas,
 *      inativar requisito) e "Sobre esta tela" do Levantamento por planilha e das Perguntas de aplicabilidade.
 *    Cada item é achado pela chave (nome da fase, título da tarefa, caminho do menu, termo, id do guia, chaves da tela):
 *    existe → é trocado; não existe → é incluído. O resto do guia (editado pelo administrador) fica como está.
 *    Se o rascunho tiver alterações não publicadas, para e avisa (--publicar-pendente publica junto).
 * 2. Ajuda das transações (botão ? de cada tela):
 *    - Levantamento por planilha: texto completo (substitui o da 472, que descrevia a 1ª versão da análise);
 *    - Perguntas de aplicabilidade, Questionário de aplicabilidade, Requisitos legais, Legislação x Empresas e Requisitos
 *      inativados: trecho "Como os requisitos legais de uma unidade são montados e mantidos" entre <!-- ajuda-473-fluxo -->
 *      e <!-- /ajuda-473-fluxo --> no fim (rodar de novo troca o trecho, não duplica).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-473-ajuda-requisitos.php [--simular] [--publicar-pendente]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$publicarPendente = in_array('--publicar-pendente', $args, true);
$env = GreenPortalDatabase::env();
$u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$c = require dirname(__DIR__) . '/database/473_ajuda_requisitos_fluxo.php';
$rel = ['ok' => true, 'migracao' => '473', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'guia' => [], 'ajuda' => []];
$autor = ['nome' => 'Migração 473', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
$pt = static fn($v): string => mb_strtolower(trim((string)(is_array($v) ? ($v['pt'] ?? '') : $v)));

// ------------------------------------------------------------------ 1. Guia do usuário
try {
    $servico = new GuiaUsuarioService($u);
    $rascunho = $servico->rascunho();
    if (!$rascunho) throw new RuntimeException('Guia do usuário sem rascunho no banco (rode antes a migração 309).');
    if ($rascunho['pendente'] && !$publicarPendente) throw new RuntimeException('O rascunho do Guia do usuário tem alterações não publicadas (' . $rascunho['alterado_por'] . ', ' . $rascunho['alterado_em'] . '). Publique-as em Administração › Guia do usuário ou rode com --publicar-pendente.');
    $revisao = (int)$rascunho['revisao'];
    $doc = $servico->normalizar($rascunho['conteudo']);
    $antes = json_encode($doc, JSON_UNESCAPED_UNICODE);
    $g = $c['guia'];
    // junta uma lista: troca o item com a mesma chave ou acrescenta no fim (ou depois de $depois)
    $juntar = static function (array $lista, array $novos, callable $chave, string $nome) use (&$rel): array {
        $inc = 0; $tro = 0;
        foreach ($novos as $n) {
            $k = $chave($n); $achou = false;
            foreach ($lista as $i => $x) if ($chave($x) === $k) { $lista[$i] = $n; $achou = true; $tro++; break; }
            if (!$achou) { $lista[] = $n; $inc++; }
        }
        $rel['guia'][$nome] = "$inc incluído(s), $tro atualizado(s), total " . count($lista);
        return $lista;
    };
    $achouModulo = false;
    foreach ($doc['modulos'] as &$m) {
        if ($m['id'] !== $g['modulo']) continue;
        $achouModulo = true;
        // fase
        $nomeFase = $pt($g['fase']['nome']); $pos = null; $depois = null;
        foreach ($m['fases'] as $i => $f) { if ($pt($f['nome']) === $nomeFase) $pos = $i; if ($pt($f['nome']) === $pt($g['fase_depois_de'])) $depois = $i; }
        if ($pos !== null) { $m['fases'][$pos] = $g['fase']; $rel['guia']['fase'] = 'atualizada'; }
        else { array_splice($m['fases'], $depois === null ? count($m['fases']) : $depois + 1, 0, [$g['fase']]); $rel['guia']['fase'] = 'incluída' . ($depois === null ? ' no fim' : ' depois de "' . $g['fase_depois_de'] . '"'); }
        $m['tarefas'] = $juntar($m['tarefas'], $g['tarefas'], static fn($x) => $pt($x['titulo']), 'tarefas');
        $m['menu'] = $juntar($m['menu'], $g['menu'], static fn($x) => $pt($x['caminho']), 'menu');
        $m['termos'] = $juntar($m['termos'], $g['termos'], static fn($x) => $pt($x['termo']), 'termos');
        $m['guias'] = $juntar($m['guias'], $g['guias'], static fn($x) => (string)$x['id'], 'guias');
        // telas: mesma tela = alguma chave em comum
        $inc = 0; $tro = 0;
        foreach ($g['telas'] as $n) {
            $achou = false;
            foreach ($m['telas'] as $i => $x) if (array_intersect(array_map('strtolower', (array)$x['chaves']), array_map('strtolower', $n['chaves']))) { $m['telas'][$i] = $n; $achou = true; $tro++; break; }
            if (!$achou) { $m['telas'][] = $n; $inc++; }
        }
        $rel['guia']['telas'] = "$inc incluída(s), $tro atualizada(s), total " . count($m['telas']);
        foreach (['fases' => 20, 'tarefas' => 40, 'menu' => 60, 'termos' => 60, 'guias' => 60, 'telas' => 60] as $campo => $max)
            if (count($m[$campo]) > $max) throw new RuntimeException("O módulo legal passaria do limite de $max $campo (" . count($m[$campo]) . '); nada foi gravado.');
    }
    unset($m);
    if (!$achouModulo) throw new RuntimeException('Módulo "' . $g['modulo'] . '" não existe no Guia do usuário.');
    $doc = $servico->normalizar($doc);
    $servico->validarParaPublicacao($doc);
    if (json_encode($doc, JSON_UNESCAPED_UNICODE) === $antes) $rel['guia']['acao'] = 'nada a mudar';
    elseif ($simular) $rel['guia']['acao'] = 'será salvo no rascunho (revisão ' . $revisao . ') e publicado como nova versão';
    else {
        $revisao = $servico->salvarRascunho($doc, $revisao, $autor);
        $pub = $servico->publicar($revisao, 'Migração 473: como montar e manter os requisitos legais (perguntas-chave, questionário, levantamento por planilha, inativação)', $autor);
        $rel['guia']['acao'] = 'publicada a versão ' . $pub['numero'];
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['erro'] = $e->getMessage(); }

// ------------------------------------------------------------------ 2. Ajuda das transações
try {
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem ajuda_transacoes no universal');
    $marca = 'ajuda-473-fluxo';
    $semTrecho = static fn(string $t): string => trim((string)preg_replace('/\s*<!-- ' . preg_quote($marca, '/') . ' -->.*?<!-- \/' . preg_quote($marca, '/') . ' -->/s', '', $t));
    $comTrecho = static fn(string $t, string $trecho): string => ($t === '' ? '' : $t . "\n") . "<!-- $marca -->" . $trecho . "<!-- /$marca -->";
    $linhaDe = static function (string $chave) use ($u): ?array {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $chave]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $chave) === 0) return $x;
        return null;
    };
    $gravar = static function (?array $linha, string $chave, array $dados) use ($u): string {
        if (!$linha) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $chave, 'ativo' => 1] + $dados); return 'incluída'; }
        $k = ['transacao' => (string)$linha['transacao']];
        foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($linha[$pk]) && $linha[$pk] !== '') { $k = [$pk => $linha[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $dados);
        return 'atualizada';
    };
    $feitas = [];
    foreach ($c['ajudas']['substituir'] as $chave => $d) {
        $linha = $linhaDe($chave);
        $dados = [];
        foreach (['pt', 'en', 'es'] as $i => $lg) { $dados['titulo_' . $lg] = $d['titulo'][$lg]; $dados['texto_' . $lg] = $comTrecho($d['texto'][$lg], $c['ajudas']['trecho']['texto'][$lg]); }
        $rel['ajuda'][$chave] = $simular ? ($linha ? 'texto completo será substituído' : 'será incluída') : $gravar($linha, $chave, $dados) . ' (texto completo)';
        $feitas[strtoupper($chave)] = true;
    }
    $t = $c['ajudas']['trecho'];
    $chaves = [];
    foreach (MigracaoCrud::selecionar($u, 'menus', [], 5000) as $m) { $m = array_change_key_case($m); foreach ($t['urls'] as $trecho) if (str_contains(strtolower((string)($m['url'] ?? '')), strtolower($trecho))) $chaves[] = (string)$m['codigo']; }
    $chaves = array_values(array_unique(array_merge($chaves, $t['extra'])));
    foreach ($chaves as $chave) {
        if (isset($feitas[strtoupper($chave)])) continue;
        $linha = $linhaDe($chave);
        if (!$linha) { $rel['ajuda'][$chave] = 'sem ajuda cadastrada (não incluída)'; continue; }
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) $dados['texto_' . $lg] = $comTrecho($semTrecho((string)($linha['texto_' . $lg] ?? '')), $t['texto'][$lg]);
        $tinha = str_contains((string)($linha['texto_pt'] ?? ''), $marca);
        $rel['ajuda'][$chave] = $simular ? ($tinha ? 'trecho será regravado' : 'trecho será acrescentado') : $gravar($linha, $chave, $dados) . ($tinha ? ' (trecho regravado)' : ' (trecho acrescentado)');
        $feitas[strtoupper($chave)] = true;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
