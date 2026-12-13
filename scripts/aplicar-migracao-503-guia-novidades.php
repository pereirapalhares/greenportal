<?php
declare(strict_types=1);

/*
 * Migração 503 (13/12/2026) — Guia do usuário das telas novas da criação e manutenção dos requisitos legais (assunto Legal):
 * "Sobre esta tela" de Levantamento por planilha, Perguntas de aplicabilidade, Acompanhamento das leis e Fontes de acompanhamento,
 * e 3 guias passo a passo com Mostre-me (ml-levantamento-planilha, ml-acompanhamento-leis, ml-perguntas-aprovar).
 * Conteúdo em database/503_guia_novidades.php (PT/EN/ES). Mesmas regras da 433: tela nova é incluída; tela que já existe com texto
 * editado no Guia do usuário é mantida (aparece no relatório). Guia com o mesmo id não é trocado.
 * Salva o rascunho e publica uma versão nova (dá para voltar em Administração › Guia do usuário › Versões). Para se houver rascunho
 * não publicado, a não ser com --publicar-pendente. Pode rodar mais de uma vez.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-503-guia-novidades.php [--simular] [--publicar-pendente] > C:\Temp\m503.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$publicarPendente = in_array('--publicar-pendente', $args, true);
$rel = ['ok' => true, 'migracao' => '503', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'telas' => [], 'guias' => []];
try {
    $env = GreenPortalDatabase::env();
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($u);
    $def = require dirname(__DIR__) . '/database/503_guia_novidades.php';
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('O Guia do usuário ainda não tem rascunho no banco.');
    if (!empty($ras['pendente']) && !$publicarPendente) throw new RuntimeException('O rascunho do Guia do usuário tem alterações não publicadas (' . ($ras['alterado_por'] ?? '?') . '). Publique ou descarte em Administração › Guia do usuário, ou rode com --publicar-pendente.');
    $revisao = (int)$ras['revisao'];
    $doc = $s->normalizar($ras['conteudo']);
    $antes = json_encode($doc, JSON_UNESCAPED_UNICODE);
    $modIdx = []; foreach ($doc['modulos'] as $i => $m) $modIdx[$m['id']] = $i;
    if (!isset($modIdx['legal'])) throw new RuntimeException('assunto "legal" não existe no Guia');
    $L = &$doc['modulos'][$modIdx['legal']];

    foreach ($def['telas'] as $tDef) {
        $nome = $tDef['chaves'][0];
        $nova = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$tDef]]]])['modulos'][0]['telas'][0] ?? null;
        if (!$nova) { $rel['telas'][$nome] = 'ERRO: tela inválida'; $rel['ok'] = false; continue; }
        $chaves = array_map('strtolower', $nova['chaves']); $achou = null;
        foreach ($L['telas'] as $k => $atual) if (array_intersect($chaves, array_map('strtolower', $atual['chaves']))) { $achou = $k; break; }
        if ($achou === null) {
            if (count($L['telas']) >= 60) { $rel['telas'][$nome] = 'ERRO: assunto Legal já tem 60 telas'; $rel['ok'] = false; continue; }
            $L['telas'][] = $nova; $rel['telas'][$nome] = 'incluída';
        } elseif (json_encode($L['telas'][$achou], JSON_UNESCAPED_UNICODE) === json_encode($nova, JSON_UNESCAPED_UNICODE)) $rel['telas'][$nome] = 'igual';
        else $rel['telas'][$nome] = 'mantida (já existe com texto do Guia do usuário)';
    }
    $ids = []; foreach ($doc['modulos'] as $m) foreach ($m['guias'] as $g) $ids[$g['id']] = true;
    foreach ($def['guias'] as $g) {
        if (isset($ids[$g['id']])) { $rel['guias'][$g['id']] = 'já existe (mantido)'; continue; }
        $novo = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'guias' => [$g]]]])['modulos'][0]['guias'][0] ?? null;
        if (!$novo) { $rel['guias'][$g['id']] = 'ERRO: guia inválido'; $rel['ok'] = false; continue; }
        $L['guias'][] = $novo;
        $rel['guias'][$g['id']] = 'incluído com ' . count($novo['passos']) . ' passos (' . count(array_filter($novo['passos'], static fn($p) => trim((string)$p['alvo']) !== '')) . ' com Mostre-me)';
    }
    unset($L);
    $doc = $s->normalizar($doc);
    $s->validarParaPublicacao($doc);
    if (json_encode($doc, JSON_UNESCAPED_UNICODE) === $antes) $rel['acao'] = 'nada a fazer';
    elseif ($simular) $rel['acao'] = 'será salvo no rascunho e publicado como nova versão';
    else {
        $autor = ['nome' => 'Migração 503', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
        $revisao = $s->salvarRascunho($doc, $revisao, $autor);
        $pub = $s->publicar($revisao, 'Migração 503: Guia do Levantamento por planilha, Perguntas de aplicabilidade, Acompanhamento das leis e Fontes (SP e PR).', $autor);
        $rel['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?');
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
