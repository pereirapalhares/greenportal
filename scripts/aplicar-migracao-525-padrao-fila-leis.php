<?php
declare(strict_types=1);

/*
 * Migração 525 (16/12/2026, lote lg825) — Acompanhamento das leis.
 *  1. Prompt LEG_PADRAO_NORMA versão 3 (database/525_prompt_padrao_norma.txt) nos bancos das empresas: não cria dever de homologar/exigir
 *     de fornecedores quando a norma não fala deles (caso da Lei 15.575/2026, Programa Empresa Rosa); programa/selo voluntário começa com
 *     "Caso a empresa adira ..."; cada parágrafo precisa sair de um artigo do texto. Só troca o prompt que ainda é a versão 2 da migração 492
 *     (texto igual); prompt alterado pelo ADMINISTRADOR é mantido e aparece no relatório.
 *  2. Ajuda de LEGISLACAO_MONITOR_PENDENCIAS: seção (PT/EN/ES) dos botões Brasil/Internacional/Tudo, revogação parcial = Alteração e o que
 *     conferir no Padrão com IA (marca data-ajuda-525).
 *  3. Guia do usuário (assunto Legal): "Sobre esta tela" do Acompanhamento das leis refeita (só se ainda for a da migração 503) e publicada.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-525-padrao-fila-leis.php [--simular]
 * Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '525', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'prompt' => [], 'ajuda' => [], 'guia' => []];
$def = require dirname(__DIR__) . '/database/525_padrao_fila_leis.php';
$ler = static fn(string $f): string => is_file($f) ? trim(str_replace("\r\n", "\n", (string)file_get_contents($f))) : '';

// 1. prompt
try {
    $novo = $ler(dirname(__DIR__) . '/database/525_prompt_padrao_norma.txt');
    $v2 = $ler(dirname(__DIR__) . '/database/492_prompt_padrao_norma.txt');
    if ($novo === '' || $v2 === '') throw new RuntimeException('arquivo do prompt (525 ou 492) não encontrado');
    $geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    $bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'ia_prompts' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($bancos as $banco) {
        if ($banco === $uni) continue;
        try {
            $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $at = MigracaoCrud::primeiro($pdo, 'ia_prompts', ['codigo' => 'LEG_PADRAO_NORMA']);
            $at = $at ? array_change_key_case($at, CASE_LOWER) : null;
            if (!$at) { $rel['prompt'][$banco] = 'sem o prompt (empresa sem a migração 492): nada a fazer'; continue; }
            $ver = (int)($at['versao'] ?? 1); $txt = trim(str_replace("\r\n", "\n", (string)($at['prompt_pt'] ?? '')));
            if ($ver >= 3 && $txt === $novo) { $rel['prompt'][$banco] = 'já na versão 3'; continue; }
            if ($ver > 2 || ($ver === 2 && $txt !== $v2)) { $rel['prompt'][$banco] = 'mantido: versão ' . $ver . ' alterada pelo ADMINISTRADOR (aplique a regra nova à mão em Configurações › Prompts de IA)'; continue; }
            if ($simular) { $rel['prompt'][$banco] = 'será atualizado da versão ' . $ver . ' para a 3'; continue; }
            $cp = MigracaoCrud::colunas($pdo, 'ia_prompts');
            MigracaoCrud::atualizar($pdo, 'ia_prompts', ['codigo' => 'LEG_PADRAO_NORMA'], array_intersect_key(['prompt_pt' => $novo, 'prompt_en' => $novo, 'prompt_es' => $novo, 'versao' => 3], array_flip($cp)));
            $rel['prompt'][$banco] = 'atualizado para a versão 3';
        } catch (Throwable $e) { $rel['ok'] = false; $rel['prompt'][$banco] = 'ERRO: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['prompt']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 2. ajuda
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $ax = $def['ajuda']; $tr = $ax['transacao'];
    $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
    $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
    if (!$a) $rel['ajuda'][$tr] = 'ERRO: a transação não tem Ajuda cadastrada';
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $ax['marca'])) $rel['ajuda'][$tr] = 'já tem a seção (nada a fazer)';
    elseif ($simular) $rel['ajuda'][$tr] = 'a seção será acrescentada no fim da Ajuda (PT/EN/ES)';
    else {
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $ax['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $ax['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $ax['es']]);
        $rel['ajuda'][$tr] = 'seção acrescentada';
    }
    if (str_starts_with((string)$rel['ajuda'][$tr], 'ERRO')) $rel['ok'] = false;
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 3. Guia do usuário
try {
    $g = GreenPortalDatabase::connect($env, $uni, 'GUNIVERSAL');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($g);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia do usuário tem alterações não publicadas (' . ($ras['alterado_por'] ?? '?') . '). Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $j = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $j($doc);
    $modIdx = []; foreach ($doc['modulos'] as $i => $m) $modIdx[$m['id']] = $i;
    if (!isset($modIdx['legal'])) throw new RuntimeException('assunto "legal" não existe no Guia');
    $L = &$doc['modulos'][$modIdx['legal']];
    $norm = static fn(array $t) => $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$t]]]])['modulos'][0]['telas'][0] ?? null;
    $nova = $norm($def['guia_tela']);
    if (!$nova) throw new RuntimeException('Sobre esta tela inválida (limites do Guia)');
    $velha = null; foreach ((require dirname(__DIR__) . '/database/503_guia_novidades.php')['telas'] as $t) if (in_array('LEGISLACAO_MONITOR_PENDENCIAS', $t['chaves'], true)) $velha = $norm($t);
    $achou = null; foreach ($L['telas'] as $k => $t) if (array_intersect(array_map('strtolower', $nova['chaves']), array_map('strtolower', $t['chaves']))) { $achou = $k; break; }
    if ($achou === null) { $L['telas'][] = $nova; $rel['guia']['sobre_esta_tela'] = 'incluída'; }
    elseif ($j($L['telas'][$achou]) === $j($nova)) $rel['guia']['sobre_esta_tela'] = 'igual (nada a fazer)';
    elseif ($velha && $j($L['telas'][$achou]) === $j($velha)) { $L['telas'][$achou] = $nova; $rel['guia']['sobre_esta_tela'] = 'refeita'; }
    else $rel['guia']['sobre_esta_tela'] = 'mantida: foi editada no Guia do usuário (confira em Administração › Guia do usuário)';
    unset($L);
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($j($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será salvo no rascunho e publicado como nova versão';
    else {
        $autor = ['nome' => 'Migração 525', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
        $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 525: Acompanhamento das leis — Brasil/Internacional/Tudo, revogação parcial e Padrão com IA.', $autor);
        $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?');
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
