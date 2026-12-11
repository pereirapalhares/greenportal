<?php
declare(strict_types=1);

/*
 * Migração 488 (11/12/2026) — Sugestão de requisitos pela base + faixas de confiança na prévia do Levantamento.
 * Bancos das empresas (com o Levantamento por planilha, migração 472):
 *   - ml_levant: ORIGEM ('PLANILHA' | 'BASE') e PARAMETROS (perfil e unidade das federais, em JSON);
 *   - ml_levant_proposta: CONFIANCA (0–1; vazia nas propostas da IA);
 *   - views vw_ml_levant e vw_ml_levant_proposta refeitas (SELECT * fixa as colunas na criação).
 * Universal: acrescenta a seção "Sugestão pela base e faixas de confiança" na Ajuda de LEGISLACAO_LEVANTAMENTO_PLANILHA
 * e a explicação das duas perguntas de perfil na Ajuda de GESTAO_EMPRESAS_NOVA (se ainda não tiverem).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-488-sugestao-base.php [--simular] [--banco=a,b]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$leg = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
$colunas = [
    ['ml_levant', 'ORIGEM', "ALTER TABLE `ml_levant` ADD COLUMN `ORIGEM` VARCHAR(10) NULL"],
    ['ml_levant', 'PARAMETROS', "ALTER TABLE `ml_levant` ADD COLUMN `PARAMETROS` VARCHAR(2000) NULL"],
    ['ml_levant_proposta', 'CONFIANCA', "ALTER TABLE `ml_levant_proposta` ADD COLUMN `CONFIANCA` DECIMAL(4,3) NULL"],
];
$views = [
    "CREATE OR REPLACE VIEW `vw_ml_levant` AS SELECT * FROM `ml_levant`",
    "CREATE OR REPLACE VIEW `vw_ml_levant_proposta` AS SELECT p.*, CONVERT(l.`CODIGO` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `CODIGO`,
       CONVERT(LEFT(l.`PADRAO`, 300) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `PADRAO`, CONVERT(s.`CODIGO` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `SUBSTITUI_CODIGO`
       FROM `ml_levant_proposta` p LEFT JOIN `$leg`.`legislacao` l ON l.`CODLEGISLACAO` = p.`CODLEGISLACAO` LEFT JOIN `$leg`.`legislacao` s ON s.`CODLEGISLACAO` = p.`SUBSTITUI`",
];
$rel = ['ok' => true, 'migracao' => '488', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => [], 'universal' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $tem = static fn(string $t, ?string $c = null): bool => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema." . ($c ? 'COLUMNS' : 'TABLES') . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . ($c ? " AND COLUMN_NAME = " . $pdo->quote($c) : ''))->fetchColumn();
        if (!$tem('ml_levant_proposta')) { $rel['bancos'][$banco] = ['ignorado' => 'sem o Levantamento por planilha (migração 472)']; continue; }
        foreach ($colunas as [$t, $c, $sql]) {
            if ($tem($t, $c)) { $info[$t . '.' . $c] = 'já existe'; continue; }
            if (!$simular) $pdo->exec($sql);
            $info[$t . '.' . $c] = $simular ? 'será criada' : 'criada';
        }
        if (!$simular) { foreach ($views as $v) $pdo->exec($v); $pdo->exec("UPDATE `ml_levant` SET `ORIGEM` = 'PLANILHA' WHERE `ORIGEM` IS NULL"); }
        $info['views'] = $simular ? 'serão refeitas' : 'refeitas';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$secoes = [
    'LEGISLACAO_LEVANTAMENTO_PLANILHA' => [
        'marca' => 'data-ajuda-488="base"',
        'pt' => '<p data-ajuda-488="base"><strong>Sugerir pela base de requisitos:</strong> monta a prévia sem planilha, a partir dos requisitos das outras empresas do GreenPortal (unidades parecidas, mesmo estado e cidade) e do catálogo de leis. Escolha se a empresa acompanha <em>Responsabilidade Social</em> e se inclui <em>normas ABNT (NBR)</em> (vêm da Nova empresa, quando a empresa foi criada por lá) e em que unidade ficam as leis federais (em cada unidade ou numa só, como um Corporativo). Cada proposta traz a <strong>confiança</strong>: <span class="badge text-bg-success">Alta</span> 80% ou mais, <span class="badge text-bg-warning">Média</span> 60–80%, <span class="badge text-bg-danger">Baixa</span> abaixo. No teste com a Crown, a faixa alta acertou 89%, a média 76% e a baixa 48%. <strong>Aceitar a faixa alta</strong> aplica de uma vez as propostas pendentes de confiança alta (com o responsável escolhido); revise a média e a baixa uma a uma. Nada muda nos requisitos até aplicar.</p>',
        'en' => '<p data-ajuda-488="base"><strong>Suggest from the requirements base:</strong> builds the preview without a spreadsheet, from the requirements of the other GreenPortal companies (similar units, same state and city) and the law catalog. Choose whether the company follows <em>Social Responsibility</em> and includes <em>ABNT (NBR) standards</em> (filled from New company when available) and where federal laws go (each unit or a single one, such as a Corporate unit). Each proposal shows its <strong>confidence</strong>: High 80%+, Medium 60–80%, Low below. In the Crown test, high was right 89% of the time, medium 76%, low 48%. <strong>Accept the high band</strong> applies all pending high-confidence proposals at once (with the chosen owner); review medium and low one by one. Requirements only change when applied.</p>',
        'es' => '<p data-ajuda-488="base"><strong>Sugerir por la base de requisitos:</strong> arma la vista previa sin planilla, a partir de los requisitos de las otras empresas del GreenPortal (unidades parecidas, mismo estado y ciudad) y del catálogo de leyes. Elija si la empresa sigue <em>Responsabilidad Social</em> e incluye <em>normas ABNT (NBR)</em> (vienen de Nueva empresa, cuando existe) y dónde quedan las leyes federales (en cada unidad o en una sola, como un Corporativo). Cada propuesta trae la <strong>confianza</strong>: Alta 80% o más, Media 60–80%, Baja menos. En la prueba con Crown, la alta acertó 89%, la media 76% y la baja 48%. <strong>Aceptar la franja alta</strong> aplica de una vez las propuestas pendientes de confianza alta (con el responsable elegido); revise la media y la baja una por una. Los requisitos solo cambian al aplicar.</p>',
    ],
    'GESTAO_EMPRESAS_NOVA' => [
        'marca' => 'data-ajuda-488="perfil"',
        'pt' => '<p data-ajuda-488="perfil"><strong>Perfil dos requisitos</strong> (Dados básicos): <em>Acompanha Responsabilidade Social?</em> — Sim inclui na sugestão as leis de responsabilidade social (incentivos, selos, programas) do estado, da cidade e federais; <em>Inclui normas ABNT (NBR)?</em> — Não tira as normas ABNT da sugestão. Usado pela Sugestão pela base do Levantamento por planilha.</p>',
        'en' => '<p data-ajuda-488="perfil"><strong>Requirements profile</strong> (Basic data): <em>Follows Social Responsibility?</em> — Yes adds social responsibility laws (incentives, seals, programs) of the state, city and federal; <em>Includes ABNT (NBR) standards?</em> — No removes ABNT standards. Used by Suggest from the requirements base.</p>',
        'es' => '<p data-ajuda-488="perfil"><strong>Perfil de los requisitos</strong> (Datos básicos): <em>¿Sigue Responsabilidad Social?</em> — Sí incluye las leyes de responsabilidad social (incentivos, sellos, programas) del estado, la ciudad y federales; <em>¿Incluye normas ABNT (NBR)?</em> — No quita las normas ABNT. Lo usa la Sugerencia por la base.</p>',
    ],
];
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($secoes as $tr => $s) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
        $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), $s['marca'])) { $rel['universal'][$tr] = 'já tem a seção'; continue; }
        if ($simular) { $rel['universal'][$tr] = $a ? 'seção será acrescentada' : 'Ajuda será criada com a seção'; continue; }
        if ($a) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $s['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $s['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $s['es']]);
        else MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => 'Ajuda', 'titulo_en' => 'Help', 'titulo_es' => 'Ayuda', 'texto_pt' => $s['pt'], 'texto_en' => $s['en'], 'texto_es' => $s['es'], 'ativo' => 1]);
        $rel['universal'][$tr] = $a ? 'seção acrescentada' : 'Ajuda criada';
    }
    $dir = dirname(__DIR__) . '/storage/modelo_requisitos';
    $rel['modelo'] = is_file($dir . '/modelo.json') ? 'modelo.json presente' : 'ATENÇÃO: falta storage/modelo_requisitos/modelo.json';
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
