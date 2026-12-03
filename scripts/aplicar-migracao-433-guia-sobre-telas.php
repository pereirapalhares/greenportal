<?php
declare(strict_types=1);

/*
 * Migração 433 — Ajuda das telas, onda 3 (parte 2) da revisão de 30/11/2026: "Sobre esta tela" do Guia do usuário
 * (guniversal_dbp, Administração › Guia do usuário) para 39 telas que não tinham, e o texto de Licenças sem a "cor da situação".
 * Conteúdo em database/433_guia_sobre_telas.php. Cada tela entra no assunto indicado (legal, nc ou geral):
 *   - tela nova (nenhuma chave dela já usada no assunto): incluída;
 *   - tela já existente com o texto desta migração ou com o original indicado ('substituir_se'): trocada;
 *   - tela já existente com texto editado no Guia do usuário: mantida (aparece no relatório).
 * Depois salva o rascunho e publica uma nova versão. Se o rascunho tiver alterações não publicadas, para e avisa, a não ser com
 * --publicar-pendente. Gravação só por procedures (sp_guia_usuario_*). Pode ser executada mais de uma vez.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-433-guia-sobre-telas.php [--simular] [--publicar-pendente]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$publicarPendente = in_array('--publicar-pendente', $args, true);
$env = GreenPortalDatabase::env();
$universal = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
$universal->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$servico = new GuiaUsuarioService($universal);
if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
$autor = ['nome' => 'Migração 433', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
$rel = ['ok' => true, 'migracao' => '433', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'telas' => [], 'resumo' => []];

try {
    $def = require dirname(__DIR__) . '/database/433_guia_sobre_telas.php';
    $rascunho = $servico->rascunho();
    if (!$rascunho) throw new RuntimeException('O Guia do usuário ainda não tem rascunho no banco (rode antes a migração 199/363).');
    if ($rascunho['pendente'] && !$publicarPendente) throw new RuntimeException('O rascunho do Guia do usuário tem alterações não publicadas (' . $rascunho['alterado_por'] . ', ' . $rascunho['alterado_em'] . '). Publique ou descarte em Administração › Guia do usuário, ou rode com --publicar-pendente.');
    $revisao = (int)$rascunho['revisao'];
    $doc = $servico->normalizar($rascunho['conteudo']);
    $antes = json_encode($doc, JSON_UNESCAPED_UNICODE);
    $rel['base'] = 'rascunho revisão ' . $revisao . ($rascunho['publicado'] ? ' (publicada a versão ' . $rascunho['publicado']['numero'] . ')' : '');

    // normaliza as telas da migração pelo mesmo serviço (limites e textos simples)
    $modIdx = [];
    foreach ($doc['modulos'] as $i => $m) $modIdx[$m['id']] = $i;
    $cont = ['incluída' => 0, 'trocada' => 0, 'igual' => 0, 'mantida' => 0, 'erro' => 0];
    foreach ($def['telas'] as $tDef) {
        $nome = $tDef['chaves'][0];
        $assunto = $tDef['assunto'];
        if (!isset($modIdx[$assunto])) { $rel['telas'][$nome] = 'ERRO: assunto "' . $assunto . '" não existe no Guia'; $cont['erro']++; $rel['ok'] = false; continue; }
        $nova = $servico->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$tDef]]]])['modulos'][0]['telas'][0] ?? null;
        if (!$nova) { $rel['telas'][$nome] = 'ERRO: tela inválida'; $cont['erro']++; $rel['ok'] = false; continue; }
        $m = &$doc['modulos'][$modIdx[$assunto]];
        $chavesNovas = array_map('strtolower', $nova['chaves']);
        $achou = null;
        foreach ($m['telas'] as $k => $atual) {
            if (array_intersect($chavesNovas, array_map('strtolower', $atual['chaves']))) { $achou = $k; break; }
        }
        if ($achou === null) {
            if (count($m['telas']) >= 60) { $rel['telas'][$nome] = 'ERRO: assunto "' . $assunto . '" já tem 60 telas'; $cont['erro']++; $rel['ok'] = false; unset($m); continue; }
            $m['telas'][] = $nova;
            $rel['telas'][$nome] = 'incluída em ' . $assunto; $cont['incluída']++;
        } else {
            $atual = $m['telas'][$achou];
            if (json_encode($atual, JSON_UNESCAPED_UNICODE) === json_encode($nova, JSON_UNESCAPED_UNICODE)) { $rel['telas'][$nome] = 'igual'; $cont['igual']++; }
            elseif ($atual['oque']['pt'] === $nova['oque']['pt'] || $atual['oque']['pt'] === trim((string)($tDef['substituir_se'] ?? "\0"))) {
                $m['telas'][$achou] = $nova;
                $rel['telas'][$nome] = 'trocada em ' . $assunto; $cont['trocada']++;
            } else { $rel['telas'][$nome] = 'mantida (texto editado no Guia do usuário)'; $cont['mantida']++; }
        }
        unset($m);
    }
    $rel['resumo'] = $cont;

    $doc = $servico->normalizar($doc);
    $servico->validarParaPublicacao($doc);
    $mudou = json_encode($doc, JSON_UNESCAPED_UNICODE) !== $antes;
    if (!$mudou) $rel['acao'] = 'nada a fazer';
    elseif ($simular) $rel['acao'] = 'será salvo no rascunho e publicado como nova versão';
    else {
        $revisao = $servico->salvarRascunho($doc, $revisao, $autor);
        $pub = $servico->publicar($revisao, 'Migração 433: "Sobre esta tela" de Controles, Treinamentos, InfraEstrutura, Medição, Legislação, Homes, Auditoria, Administração e Segurança', $autor);
        $rel['acao'] = 'publicada a versão ' . $pub['numero'];
    }
} catch (Throwable $e) {
    $rel['ok'] = false;
    $rel['erro'] = $e->getMessage();
}

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
