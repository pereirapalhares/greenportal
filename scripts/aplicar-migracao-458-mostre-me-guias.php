<?php
declare(strict_types=1);

/*
 * Migração 458 (08/12/2026) — "Mostre-me" em 100% dos guias e itens da Ajuda (levantamento de 08/12/2026).
 *   1. Passos dos guias publicados sem alvo: recebem o item a apontar.
 *   2. "Sobre esta tela › O que você pode fazer aqui" sem alvo: recebem o "mostrar onde".
 *   3. "Como fazer" (texto simples, sem Mostre-me) dos assuntos Início, Geral e Legal: viram guias passo a passo com alvo,
 *      com o MESMO título e os mesmos textos (PT/EN/ES) — a Ajuda deixa de mostrar o "Como fazer" repetido e mostra o guia.
 * Lê o rascunho do Guia do usuário (universal), grava um rascunho novo e PUBLICA (versão nova; dá para voltar pela tela
 * Administração › Guia do usuário › Versões). Não roda se houver rascunho pendente de outra pessoa. Só mexe em alvo vazio.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-458-mostre-me-guias.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/AdministracaoTextos.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '458', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'passos' => [], 'sobre' => [], 'como_fazer' => [], 'avisos' => []];

// 1) passos de guias: id do guia => [índice do passo (0) => alvo]
$passos = [
    'inicio-minhas-acoes' => [5 => 'acao:save'],
    'ml-minhas' => [2 => 'menu:MEUS_TREINAMENTOS'],
    'forn-questionario' => [3 => 'css:[data-questionnaire-select]', 4 => 'texto:Concluir questionário', 5 => 'css:.portal-right-rail'],
    'forn-portaria' => [3 => 'texto:Evidências'],
    'forn-ranking' => [3 => 'aba:Documentos do fornecedor'],
    'nc-acao-status' => [5 => 'texto:Status'],
    'nc-planejamento-assistencia' => [5 => 'menu:NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'],
];
// 2) "O que você pode fazer aqui": primeira chave da tela => [índice => alvo]
$cartao = 'css:[data-grid-filtro], .hm-barra.hm-clica';
$sobre = [
    'DASHBOARD' => [0 => 'css:[data-gerar-relatorio]', 1 => 'menu:MODULOLEGAL_RISCO_SUGESTOES'],
    'ADMINISTRACAO_EMAILS_ENVIADOS' => [1 => 'linha'],
    'ADMINISTRACAO_SERVICOS' => [0 => 'linha'],
    'ADMINISTRACAO_CONSUMO_IA' => [0 => 'css:[data-ia-mes]'],
    'LICENCAS_TAXAS' => [2 => 'css:[data-taxa-comprovante]'],
    'RESP_REGRAS_LEGAL' => [1 => 'texto:Ativa'],
    'MM_PLANO_MEDICAO_MONITORAMENTO' => [1 => 'coluna:EVIDENCIA'],
    'LEGISLACAO_X_EMPRESAS' => [0 => 'busca'],
];
foreach (['HOME_LICENCAS', 'HOME_LEGAL', 'HOME_CONTROLES', 'HOME_TREINAMENTOS', 'HOME_INFRAESTRUTURA', 'HOME_MEDICAO', 'HOME_NAO_CONFORMIDADES', 'HOME_AUDITORIA'] as $h) $sobre[$h] = [1 => $cartao, 2 => 'linha'];
// 3) "Como fazer" que viram guias: assunto => [início do título PT => [id do guia, telas, tela do 1º passo, alvos por passo]]
$minhas = ['arquivo:home.php', 'minhas_atividades', 'arquivo:minhas_atividades.php', 'minhas_acoes', 'arquivo:minhas_acoes.php'];
$comoFazer = [
    'inicio' => [
        'Encontrar os registros que são meus' => ['inicio-meus-registros', $minhas, '', ['css:[data-home-tab="minhas-atividades"]', 'css:[data-ma-aba]', 'css:[data-ma-aba]', 'acao:save']],
        'Atualizar uma ação do plano' => ['inicio-atualizar-acao', $minhas, '', ['css:[data-ma-aba="acoes"]', 'css:.mac-card[data-sit="atrasada"]', 'css:.mac-tab tbody tr[data-url]', 'acao:save']],
        'Avaliar a eficácia de uma ação' => ['inicio-eficacia-acao', $minhas, '', ['css:.mac-card[data-sit="avaliar"]', 'css:.mac-tab tbody tr[data-url]', 'campo:EFICACIA', 'campo:EFICACIA_OBS', 'acao:save']],
    ],
    'geral' => [
        'Ver a prévia de um arquivo' => ['geral-previa-arquivo', ['LICENCAS', 'REQUISITOS_LEGAIS', 'BUSCA_DOCUMENTOS', 'arquivo:gestao_arquivos.php'], '', ['texto:Arquivos', 'linha', 'css:[data-vz-fila], .vz-fila, .modal.show .modal-body']],
        'Encontrar um documento pela pesquisa' => ['geral-pesquisa-documento', ['BUSCA_DOCUMENTOS', 'arquivo:busca_documentos.php'], 'BUSCA_DOCUMENTOS', ['menu:BUSCA_DOCUMENTOS', 'css:input[name="q"]', 'css:[data-busca-facetas]', 'css:[data-busca-linhas] tr']],
    ],
    'legal' => [
        'Registrar o protocolo de renovação' => ['ml-protocolo-renovacao', ['LICENCAS', 'MINHAS_LICENCAS', 'arquivo:manutencaolegal_licencas.php'], 'LICENCAS', ['linha', 'campo:EMPROTOCOLO', 'texto:Arquivos', 'coluna:SITUACAO_LICENCA']],
        'Ligar uma licença a um requisito e anexar' => ['ml-licenca-requisito-arquivos', ['REQUISITOS_LEGAIS', 'modulolegal_requisitoslegais'], 'REQUISITOS_LEGAIS', ['texto:Licenças', 'acao:new', 'texto:Arquivos', 'acao:save']],
        'Ligar fornecedores a uma lei de influência' => ['ml-influencia-fornecedores', ['REQUISITOS_LEGAIS', 'modulolegal_requisitoslegais'], 'REQUISITOS_LEGAIS', ['coluna:PODER', 'texto:Homologação de Fornecedores', 'acao:new']],
    ],
];

try {
    $env = GreenPortalDatabase::env();
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = new GuiaUsuarioService($u);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('Guia do usuário sem rascunho inicializado.');
    if (!empty($ras['pendente'])) throw new RuntimeException('Há um rascunho do Guia do usuário ainda não publicado (alterado por ' . ($ras['alterado_por'] ?? '?') . '). Publique ou descarte antes de rodar esta migração.');
    $doc = $s->normalizar($ras['conteudo']);
    $guiaIds = [];
    foreach ($doc['modulos'] as $m) foreach ($m['guias'] as $g) $guiaIds[$g['id']] = true;
    foreach ($doc['modulos'] as &$m) {
        foreach ($m['guias'] as &$g) {
            if (!isset($passos[$g['id']])) continue;
            foreach ($passos[$g['id']] as $i => $alvo) {
                if (!isset($g['passos'][$i])) { $rel['avisos'][] = "guia {$g['id']}: passo " . ($i + 1) . ' não existe'; continue; }
                if (trim($g['passos'][$i]['alvo']) !== '') { $rel['passos'][] = "{$g['id']} #" . ($i + 1) . ': já tinha alvo'; continue; }
                $g['passos'][$i]['alvo'] = $alvo; $rel['passos'][] = "{$g['id']} #" . ($i + 1) . " → $alvo";
            }
        }
        unset($g);
        foreach ($m['telas'] as &$t) {
            $k = strtoupper((string)($t['chaves'][0] ?? ''));
            if (!isset($sobre[$k])) continue;
            foreach ($sobre[$k] as $i => $alvo) {
                if (!isset($t['pode'][$i]) || trim($t['pode'][$i]['alvo']) !== '') continue;
                $t['pode'][$i]['alvo'] = $alvo; $rel['sobre'][] = "$k #" . ($i + 1) . ' "' . $t['pode'][$i]['texto']['pt'] . "\" → $alvo";
            }
        }
        unset($t);
        foreach ($comoFazer[$m['id']] ?? [] as $inicio => [$id, $telas, $tela1, $alvos]) {
            if (isset($guiaIds[$id])) { $rel['como_fazer'][] = "$id: já existe"; continue; }
            $tarefa = null;
            foreach ($m['tarefas'] as $tf) if (str_starts_with(mb_strtolower($tf['titulo']['pt']), mb_strtolower($inicio))) { $tarefa = $tf; break; }
            if (!$tarefa) { $rel['avisos'][] = "\"Como fazer\" \"$inicio\" não encontrado em {$m['id']}"; continue; }
            $ps = [];
            foreach ($tarefa['passos'] as $i => $texto) $ps[] = ['quem' => '', 'texto' => $texto, 'ver' => ['pt' => '', 'en' => '', 'es' => ''], 'alvo' => $alvos[$i] ?? '', 'tela' => $i === 0 ? $tela1 : '', 'auto' => true];
            $m['guias'][] = ['id' => $id, 'titulo' => $tarefa['titulo'], 'resumo' => ['pt' => '', 'en' => '', 'es' => ''], 'antes' => ['pt' => '', 'en' => '', 'es' => ''], 'depois' => ['pt' => '', 'en' => '', 'es' => ''], 'perfis' => [], 'telas' => $telas, 'passos' => $ps];
            $guiaIds[$id] = true;
            $rel['como_fazer'][] = "$id: \"{$tarefa['titulo']['pt']}\" vira guia com " . count($ps) . ' passos (' . count(array_filter(array_slice($alvos, 0, count($ps)))) . ' com Mostre-me)';
        }
    }
    unset($m);
    // conferência: passos e itens que continuam sem alvo
    $sem = 0; foreach ($doc['modulos'] as $m) { foreach ($m['guias'] as $g) foreach ($g['passos'] as $p) if (trim($p['alvo']) === '') $sem++; foreach ($m['telas'] as $t) foreach ($t['pode'] as $p) if (trim($p['alvo']) === '') $sem++; }
    $rel['continuam_sem_alvo'] = $sem;
    if (!$simular) {
        $autor = ['nome' => 'Migração 458', 'codusuario' => 0, 'banco' => ''];
        $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 458: Mostre-me em todos os guias e itens da Ajuda; "Como fazer" de Início, Geral e Legal viram guias passo a passo.', $autor);
        $rel['publicado'] = $pub;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
