<?php
declare(strict_types=1);

/*
 * Migração 491 (11/12/2026) — Norma nova no Acompanhamento das leis: "Buscar texto na fonte" e "Gerar Padrão com IA".
 * Bancos das empresas (que têm ia_prompts, migração 142): prompt LEG_PADRAO_NORMA (Setup › Prompts de IA), só se ainda não existir.
 * Universal (ajuda_transacoes): ACRESCENTA a seção "Texto da fonte e Padrão com IA" na Ajuda de LEGISLACAO_MONITOR_PENDENCIAS (se ainda não tem).
 * Sem tabela nova. O tipo LEG_PADRAO_NORMA do taxímetro está em classes/IaTaximetro.php.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-491-padrao-norma-ia.php [--simular] [--banco=a,b]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '491', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => [], 'universal' => [], 'avisos' => []];

$regras = "Você redige o campo PADRÃO de uma norma para um catálogo de requisitos legais usado por empresas (meio ambiente, saúde e segurança do trabalho, resíduos, produtos químicos, licenciamento, responsabilidade social).\n"
    . "Recebe em JSON: norma, órgão, fonte, âmbito, ementa, temas e o texto da norma (pode estar em espanhol ou outro idioma).\n"
    . "Escreva SEMPRE em português do Brasil, em texto simples (sem markdown, sem HTML), no estilo do catálogo:\n"
    . "1. Um parágrafo de abertura dizendo o que a norma estabelece (ex.: \"Este requisito estabelece...\" ou \"Fica estabelecido...\").\n"
    . "2. Depois, os blocos da norma em MAIÚSCULAS com a indicação dos artigos, um por linha (ex.: \"DOS PRAZOS: vide arts 2 a 3\").\n"
    . "3. Depois, em parágrafos curtos, as obrigações que a empresa precisa cumprir (o que fazer, prazos, registros, comunicações, licenças, limites), citando o artigo (\"conforme art. 5\").\n"
    . "Não invente obrigações nem artigos que não estão no texto; se o texto vier cortado, trate só do que foi lido. Não traduza nomes de órgãos nem siglas. Mantenha números de leis como no original (ex.: Ley 25.675).\n"
    . "Normas só de organização do Estado, sem dever para empresas: diga isso no parágrafo de abertura e resuma em poucas linhas.\n"
    . "Responda só com JSON no formato {\"padrao\": \"texto\"}.";
$prompt = ['codigo' => 'LEG_PADRAO_NORMA', 'nome_pt' => 'Padrão da norma nova (Acompanhamento das leis)', 'nome_en' => 'New rule standard (Law monitoring)', 'nome_es' => 'Padrón de la norma nueva (Seguimiento de leyes)',
    'prompt_pt' => $regras, 'prompt_en' => $regras, 'prompt_es' => $regras, 'versao' => 1, 'ativo' => 1];

try {
    $geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    $bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'ia_prompts' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    $bancos = array_values(array_filter($bancos, static fn($b) => $b !== $uni && (!$filtro || in_array($b, $filtro, true))));
    if (!$bancos) $rel['avisos'][] = 'nenhum banco de empresa com ia_prompts';
    foreach ($bancos as $banco) {
        try {
            $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if (MigracaoCrud::primeiro($pdo, 'ia_prompts', ['codigo' => 'LEG_PADRAO_NORMA'])) { $rel['bancos'][$banco] = 'prompt já existia (mantido)'; continue; }
            if ($simular) { $rel['bancos'][$banco] = 'prompt será cadastrado'; continue; }
            MigracaoCrud::inserir($pdo, 'ia_prompts', array_intersect_key($prompt, array_flip(MigracaoCrud::colunas($pdo, 'ia_prompts'))));
            $rel['bancos'][$banco] = 'prompt cadastrado';
        } catch (Throwable $e) { $rel['ok'] = false; $rel['bancos'][$banco] = 'ERRO: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['avisos'][] = 'bancos: ' . $e->getMessage(); }

$secao = [
    'marca' => 'data-ajuda-491="texto-padrao"',
    'pt' => '<p data-ajuda-491="texto-padrao"><strong>Norma nova — texto da fonte e Padrão com IA:</strong> ao abrir uma norma nova sem texto (ex.: InfoLEG da Argentina), a tela busca sozinha o texto no endereço da fonte — primeiro o texto atualizado com as modificações, se existir, senão o original. O botão <em>Buscar texto na fonte</em> repete a busca. Na aba Padrão, <em>Gerar Padrão com IA</em> lê o texto e propõe o Padrão em português, no estilo do catálogo; revise e ajuste antes de confirmar (nada é gravado até a confirmação). O PDF traz no rodapé a fonte real e o endereço do texto.</p>',
    'en' => '<p data-ajuda-491="texto-padrao"><strong>New rule — source text and AI Standard:</strong> when a new rule without text is opened (e.g. Argentina\'s InfoLEG), the screen fetches the text from the source address — first the updated text with amendments, if any, otherwise the original. <em>Fetch text from the source</em> repeats it. In the Standard tab, <em>Generate Standard with AI</em> reads the text and proposes the Standard in Portuguese, in the catalog style; review and adjust before confirming (nothing is saved until confirmation). The PDF footer shows the real source and the text address.</p>',
    'es' => '<p data-ajuda-491="texto-padrao"><strong>Norma nueva — texto de la fuente y Padrón con IA:</strong> al abrir una norma nueva sin texto (ej.: InfoLEG de Argentina), la pantalla busca sola el texto en la dirección de la fuente — primero el texto actualizado con las modificaciones, si existe; si no, el original. <em>Buscar texto en la fuente</em> repite la búsqueda. En la pestaña Padrón, <em>Generar Padrón con IA</em> lee el texto y propone el Padrón en portugués, al estilo del catálogo; revise y ajuste antes de confirmar (nada se graba hasta la confirmación). El PDF muestra en el pie la fuente real y la dirección del texto.</p>',
];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $tr = 'LEGISLACAO_MONITOR_PENDENCIAS';
    $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
    $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
    if (!$a) $rel['avisos'][] = "$tr sem Ajuda cadastrada (migração 482)";
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $secao['marca'])) $rel['universal'][$tr] = 'já tem a seção (nada a fazer)';
    elseif ($simular) $rel['universal'][$tr] = 'a seção será acrescentada no fim da Ajuda atual';
    else {
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $secao['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $secao['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $secao['es']]);
        $rel['universal'][$tr] = 'seção acrescentada';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
