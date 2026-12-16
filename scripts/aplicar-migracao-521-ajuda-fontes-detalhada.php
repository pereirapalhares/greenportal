<?php
declare(strict_types=1);

/*
 * Migração 521 (16/12/2026) — ajuda detalhada da tela Fontes de acompanhamento das leis (pedido do usuário: "temos que ter uma ajuda
 * muito detalhada para isso que implementamos agora"). Conteúdo PT/EN/ES em database/521_ajuda_fontes.php.
 *  1. ajuda_transacoes LEGISLACAO_MONITOR_FONTES: texto refeito por inteiro (o anterior era curto e dizia que só o INLABS tinha leitor);
 *     mantém as marcas das migrações 489, 519 e 520. Cópia do texto anterior em storage/backup_ajuda/ antes de trocar.
 *  2. ajuda_transacoes modal_lfLeitura: ajuda da janela "Simular e ativar" detalhada.
 *  3. Guia do usuário (assunto Legal): "Sobre esta tela" refeita (só se ainda estiver igual à da migração 503 — texto editado no Guia é
 *     mantido e aparece no relatório) e guia passo a passo "ml-ativar-fonte" com Mostre-me. Publica uma versão nova do Guia.
 * Pode rodar de novo (marca ajuda-521). 16/12/2026 (lote lg814, versão 523): coluna Saúde, Verificações das fontes, janela modal_lfVerif e guia ml-verificar-fontes. 16/12/2026 (lote lg810): versão 522 do texto, com os alertas de início e fim do serviço. Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-521-ajuda-fontes-detalhada.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '521', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => [], 'guia' => []];
try {
    $env = GreenPortalDatabase::env();
    $def = require dirname(__DIR__) . '/database/521_ajuda_fontes.php';
    $u = (new MenuCatalogoService($env))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('tabela ajuda_transacoes não existe');
    $achar = static function (string $tr) use ($u): ?array { foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $r) { $r = array_change_key_case($r); if (strcasecmp((string)$r['transacao'], $tr) === 0) return $r; } return null; };
    $chave = static function (array $a, string $tr): array { foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') return [$pk => $a[$pk]]; return ['transacao' => $tr]; };
    $pasta = dirname(__DIR__) . '/storage/backup_ajuda';
    foreach ([['LEGISLACAO_MONITOR_FONTES', $def['tela'], ['Fontes de acompanhamento das leis', 'Law monitoring sources', 'Fuentes de seguimiento de leyes']],
              ['modal_lfLeitura', $def['janela'], ['Simular e ativar', 'Simulate and activate', 'Simular y activar']],
              ['modal_lfVerif', $def['janela_verif'], ['Verificações das fontes', 'Source checks', 'Verificaciones de las fuentes']]] as [$tr, $txt, $tit]) {
        $a = $achar($tr);
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), 'data-versao="523"')) { $rel['ajuda'][$tr] = 'já está na versão detalhada (com os alertas)'; continue; }
        if ($simular) { $rel['ajuda'][$tr] = $a ? 'texto será refeito (' . mb_strlen((string)($a['texto_pt'] ?? '')) . ' → ' . mb_strlen($txt['pt']) . ' caracteres em PT)' : 'ajuda será criada'; continue; }
        if ($a) {
            @mkdir($pasta, 0775, true);
            file_put_contents($pasta . '/' . $tr . '_' . date('Ymd_His') . '.json', json_encode($a, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave($a, $tr), ['texto_pt' => $txt['pt'], 'texto_en' => $txt['en'], 'texto_es' => $txt['es']]);
            $rel['ajuda'][$tr] = 'texto refeito (cópia do anterior em storage/backup_ajuda)';
        } else {
            MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => $tit[0], 'titulo_en' => $tit[1], 'titulo_es' => $tit[2], 'texto_pt' => $txt['pt'], 'texto_en' => $txt['en'], 'texto_es' => $txt['es'], 'ativo' => 1]);
            $rel['ajuda'][$tr] = 'ajuda criada';
        }
    }

    // Guia do usuário
    $g = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($g);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('O Guia do usuário ainda não tem rascunho no banco.');
    if (!empty($ras['pendente'])) throw new RuntimeException('ERRO: o rascunho do Guia do usuário tem alterações não publicadas (' . ($ras['alterado_por'] ?? '?') . '). Publique ou descarte em Administração › Guia do usuário e rode o lote de novo.');
    $doc = $s->normalizar($ras['conteudo']); $antes = json_encode($doc, JSON_UNESCAPED_UNICODE);
    $modIdx = []; foreach ($doc['modulos'] as $i => $m) $modIdx[$m['id']] = $i;
    if (!isset($modIdx['legal'])) throw new RuntimeException('assunto "legal" não existe no Guia');
    $L = &$doc['modulos'][$modIdx['legal']];
    $norm = static fn(array $t) => $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$t]]]])['modulos'][0]['telas'][0] ?? null;
    $nova = $norm($def['guia_tela']);
    $velha = null; foreach ((require dirname(__DIR__) . '/database/503_guia_novidades.php')['telas'] as $t) if (in_array('LEGISLACAO_MONITOR_FONTES', $t['chaves'], true)) $velha = $norm($t);
    if (!$nova) throw new RuntimeException('Sobre esta tela inválida (limites do Guia)');
    $achou = null; foreach ($L['telas'] as $k => $t) if (array_intersect(array_map('strtolower', $nova['chaves']), array_map('strtolower', $t['chaves']))) { $achou = $k; break; }
    $j = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
    if ($achou === null) { $L['telas'][] = $nova; $rel['guia']['sobre_esta_tela'] = 'incluída'; }
    elseif ($j($L['telas'][$achou]) === $j($nova)) $rel['guia']['sobre_esta_tela'] = 'igual (nada a fazer)';
    elseif (($velha && $j($L['telas'][$achou]) === $j($velha)) || str_starts_with((string)($L['telas'][$achou]['oque']['pt'] ?? ''), 'Cadastro das fontes que o acompanhamento das leis lê')) { $L['telas'][$achou] = $nova; $rel['guia']['sobre_esta_tela'] = 'refeita'; }
    else $rel['guia']['sobre_esta_tela'] = 'mantida: foi editada no Guia do usuário (confira em Administração › Guia do usuário)';
    $ids = []; foreach ($doc['modulos'] as $m) foreach ($m['guias'] as $x) $ids[$x['id']] = true;
    foreach ($def['guias'] ?? [$def['guia']] as $gx) {
        if (isset($ids[$gx['id']])) { $rel['guia'][$gx['id']] = 'já existe (mantido)'; continue; }
        $novo = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'guias' => [$gx]]]])['modulos'][0]['guias'][0] ?? null;
        if (!$novo) throw new RuntimeException('guia ' . $gx['id'] . ' inválido');
        $L['guias'][] = $novo; $rel['guia'][$gx['id']] = 'incluído com ' . count($novo['passos']) . ' passos';
    }
    unset($L);
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($j($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será salvo no rascunho e publicado como nova versão';
    else {
        $autor = ['nome' => 'Migração 521', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
        $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 521: Fontes de acompanhamento das leis — Simular e ativar e Verificações das fontes (ajuda detalhada).', $autor);
        $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?');
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = (str_starts_with($e->getMessage(), 'ERRO') ? '' : 'ERRO: ') . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
