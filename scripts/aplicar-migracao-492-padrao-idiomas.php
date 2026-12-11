<?php
declare(strict_types=1);

/*
 * Migração 492 (11/12/2026) — Padrão da legislação em português, inglês e espanhol + prompt do Padrão com IA (versão 3, testada em 10 leis).
 * glegislacao_dbp.legislacao: colunas PADRAO_EN e PADRAO_ES (MEDIUMTEXT, vazias). O PADRAO atual continua sendo a versão em português.
 *   Telas: Manutenção Legal › Legislação (popup do Padrão com abas Português/Inglês/Espanhol) e Acompanhamento das leis (norma nova grava as 3).
 *   As demais telas continuam mostrando o PADRAO (português) por enquanto.
 * Bancos das empresas (ia_prompts): prompt LEG_PADRAO_NORMA passa ao texto de database/492_prompt_padrao_norma.txt (devolve padrao_pt/en/es),
 *   versão 2. Prompt já alterado pelo ADMINISTRADOR (versão maior que 1) é mantido.
 * Universal (ajuda_transacoes): seções acrescentadas na Ajuda de manutencaolegal_legislacao e de LEGISLACAO_MONITOR_PENDENCIAS.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-492-padrao-idiomas.php [--simular] [--banco=a,b]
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
$rel = ['ok' => true, 'migracao' => '492', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'bancos' => [], 'universal' => [], 'avisos' => []];

// 1. colunas no catálogo
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cols = array_map('strtoupper', MigracaoCrud::colunas($leg, 'legislacao'));
    foreach (['PADRAO_EN' => 'PADRAO', 'PADRAO_ES' => 'PADRAO_EN'] as $c => $depois) {
        if (in_array($c, $cols, true)) { $rel['legislacao'][$c] = 'já existe'; continue; }
        if ($simular) { $rel['legislacao'][$c] = 'será criada (MEDIUMTEXT, vazia)'; continue; }
        $leg->exec("ALTER TABLE `legislacao` ADD COLUMN `$c` MEDIUMTEXT NULL AFTER `$depois`");
        $rel['legislacao'][$c] = 'criada';
    }
    $rel['legislacao']['leis'] = (int)$leg->query('SELECT COUNT(*) FROM legislacao')->fetchColumn();
} catch (Throwable $e) { $rel['ok'] = false; $rel['legislacao']['erro'] = $e->getMessage(); }

// 2. prompt nas empresas
$arq = dirname(__DIR__) . '/database/492_prompt_padrao_norma.txt';
$texto = is_file($arq) ? trim(str_replace("\r\n", "\n", (string)file_get_contents($arq))) : '';
if ($texto === '') { $rel['ok'] = false; $rel['avisos'][] = 'database/492_prompt_padrao_norma.txt não encontrado'; }
else try {
    $geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    $bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'ia_prompts' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    $bancos = array_values(array_filter($bancos, static fn($b) => $b !== $uni && (!$filtro || in_array($b, $filtro, true))));
    $novo = ['nome_pt' => 'Padrão da norma (PT/EN/ES)', 'nome_en' => 'Rule standard (PT/EN/ES)', 'nome_es' => 'Padrón de la norma (PT/EN/ES)', 'prompt_pt' => $texto, 'prompt_en' => $texto, 'prompt_es' => $texto, 'versao' => 2, 'ativo' => 1];
    foreach ($bancos as $banco) {
        try {
            $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $cp = MigracaoCrud::colunas($pdo, 'ia_prompts');
            $at = MigracaoCrud::primeiro($pdo, 'ia_prompts', ['codigo' => 'LEG_PADRAO_NORMA']);
            $at = $at ? array_change_key_case($at, CASE_LOWER) : null;
            if ($at && (int)($at['versao'] ?? 1) > 1) { $rel['bancos'][$banco] = 'prompt versão ' . (int)$at['versao'] . ' mantido (já atualizado ou alterado pelo ADMINISTRADOR)'; continue; }
            if ($simular) { $rel['bancos'][$banco] = $at ? 'prompt será atualizado para a versão 2 (PT/EN/ES)' : 'prompt será cadastrado (versão 2)'; continue; }
            if ($at) MigracaoCrud::atualizar($pdo, 'ia_prompts', ['codigo' => 'LEG_PADRAO_NORMA'], array_intersect_key($novo, array_flip($cp)));
            else MigracaoCrud::inserir($pdo, 'ia_prompts', array_intersect_key(['codigo' => 'LEG_PADRAO_NORMA'] + $novo, array_flip($cp)));
            $rel['bancos'][$banco] = $at ? 'prompt atualizado (versão 2)' : 'prompt cadastrado (versão 2)';
        } catch (Throwable $e) { $rel['ok'] = false; $rel['bancos'][$banco] = 'ERRO: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['avisos'][] = 'bancos: ' . $e->getMessage(); }

// 3. Ajuda
$secoes = [
    'manutencaolegal_legislacao' => ['marca' => 'data-ajuda-492="padrao-idiomas"', 'titulo' => ['Ajuda — Legislação', 'Help — Legislation', 'Ayuda — Legislación'],
        'pt' => '<p data-ajuda-492="padrao-idiomas"><strong>Padrão em três idiomas:</strong> o popup do Padrão (lápis na coluna Padrão) tem as abas Português, Inglês e Espanhol. O Padrão em português é o de sempre; inglês e espanhol são carregados ao abrir o popup e gravados no Salvar do grid. Numa legislação nova, salve primeiro para liberar inglês e espanhol. As outras telas continuam mostrando o Padrão em português.</p>',
        'en' => '<p data-ajuda-492="padrao-idiomas"><strong>Pattern in three languages:</strong> the Pattern popup (pencil in the Pattern column) has the Portuguese, English and Spanish tabs. Portuguese is the usual Pattern; English and Spanish load when the popup opens and are saved with the grid Save. For a new legislation, save it first to enable English and Spanish. Other screens still show the Portuguese Pattern.</p>',
        'es' => '<p data-ajuda-492="padrao-idiomas"><strong>Patrón en tres idiomas:</strong> el popup del Patrón (lápiz en la columna Patrón) tiene las pestañas Portugués, Inglés y Español. El portugués es el Patrón de siempre; inglés y español se cargan al abrir el popup y se graban con el Guardar de la cuadrícula. En una legislación nueva, guárdela primero para habilitar inglés y español. Las demás pantallas siguen mostrando el Patrón en portugués.</p>'],
    'LEGISLACAO_MONITOR_PENDENCIAS' => ['marca' => 'data-ajuda-492="padrao-idiomas"', 'titulo' => ['Ajuda — Acompanhamento das leis', 'Help — Law monitoring', 'Ayuda — Seguimiento de leyes'],
        'pt' => '<p data-ajuda-492="padrao-idiomas"><strong>Padrão em português, inglês e espanhol:</strong> <em>Gerar Padrão com IA</em> preenche as três abas do Padrão no estilo do catálogo (dever da empresa no início, pontos práticos com o artigo, sem prazos vencidos nem frases genéricas de sanção). Revise as três antes de confirmar; ao confirmar, as três vão para o catálogo.</p>',
        'en' => '<p data-ajuda-492="padrao-idiomas"><strong>Standard in Portuguese, English and Spanish:</strong> <em>Generate Standard with AI</em> fills the three Standard tabs in the catalog style (company duty first, practical points with the article, no expired deadlines or generic penalty sentences). Review all three before confirming; on confirmation, all three go to the catalog.</p>',
        'es' => '<p data-ajuda-492="padrao-idiomas"><strong>Padrón en portugués, inglés y español:</strong> <em>Generar Padrón con IA</em> llena las tres pestañas del Padrón al estilo del catálogo (deber de la empresa al inicio, puntos prácticos con el artículo, sin plazos vencidos ni frases genéricas de sanción). Revise las tres antes de confirmar; al confirmar, las tres van al catálogo.</p>'],
];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($secoes as $tr => $sx) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
        $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), $sx['marca'])) { $rel['universal'][$tr] = 'já tem a seção (nada a fazer)'; continue; }
        if ($simular) { $rel['universal'][$tr] = $a ? 'a seção será acrescentada no fim da Ajuda atual' : 'sem Ajuda cadastrada: a seção será a Ajuda da transação'; continue; }
        if ($a) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $sx['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $sx['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $sx['es']]);
        else MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => $sx['titulo'][0], 'titulo_en' => $sx['titulo'][1], 'titulo_es' => $sx['titulo'][2], 'texto_pt' => $sx['pt'], 'texto_en' => $sx['en'], 'texto_es' => $sx['es'], 'ativo' => 1]);
        $rel['universal'][$tr] = $a ? 'seção acrescentada' : 'Ajuda criada com a seção';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
