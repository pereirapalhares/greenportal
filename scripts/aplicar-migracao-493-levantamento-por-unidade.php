<?php
declare(strict_types=1);

/*
 * Migração 493 (12/12/2026) — Levantamento por planilha com muitas propostas (Atlas simulação: 39.505) mostra uma unidade por vez.
 * Bancos das empresas (com o Levantamento por planilha, migração 472):
 *   - view vw_ml_levant_proposta_id: só CODLEVANTPROP, CODLEVANT, CODUNIDADE, ACAO, DECISAO e CONFIANCA — a tela conta as
 *     propostas por unidade e por faixa e busca as de confiança alta de todas as unidades sem carregar o texto de cada proposta.
 * Universal: acrescenta a seção "Levantamentos grandes" na Ajuda de LEGISLACAO_LEVANTAMENTO_PLANILHA (se ainda não tiver).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-493-levantamento-por-unidade.php [--simular] [--banco=a,b]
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
$view = "CREATE OR REPLACE VIEW `vw_ml_levant_proposta_id` AS SELECT `CODLEVANTPROP`, `CODLEVANT`, `CODUNIDADE`, `ACAO`, `DECISAO`, `CONFIANCA` FROM `ml_levant_proposta`";
$rel = ['ok' => true, 'migracao' => '493', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => [], 'universal' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $tem = static fn(string $t, ?string $c = null): bool => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema." . ($c ? 'COLUMNS' : 'TABLES') . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t) . ($c ? " AND COLUMN_NAME = " . $pdo->quote($c) : ''))->fetchColumn();
        if (!$tem('ml_levant_proposta')) { $rel['bancos'][$banco] = 'ignorado (sem o Levantamento por planilha, migração 472)'; continue; }
        if (!$tem('ml_levant_proposta', 'CONFIANCA')) { $rel['bancos'][$banco] = 'ignorado (falta a migração 488)'; continue; }
        $existe = $tem('vw_ml_levant_proposta_id');
        if ($simular) { $rel['bancos'][$banco] = $existe ? 'view será refeita' : 'view será criada'; continue; }
        $pdo->exec($view);
        $n = (int)$pdo->query('SELECT COUNT(*) FROM vw_ml_levant_proposta_id')->fetchColumn();
        $rel['bancos'][$banco] = ($existe ? 'view refeita' : 'view criada') . " ($n propostas)";
    } catch (Throwable $e) { $rel['ok'] = false; $rel['bancos'][$banco] = 'ERRO: ' . $e->getMessage(); }
}

$s = [
    'marca' => 'data-ajuda-493="unidade"',
    'pt' => '<p data-ajuda-493="unidade"><strong>Levantamentos grandes:</strong> quando o levantamento tem mais de 4.000 propostas (por exemplo, a sugestão pela base com as leis federais em cada unidade), a tela mostra as propostas de uma unidade por vez. O quadro de unidades traz quantas propostas pendentes cada uma tem em cada faixa (alta, média, baixa); use <em>Ver propostas</em> ou a lista acima das propostas para trocar de unidade. <em>Aceitar a faixa alta</em> continua valendo para todas as unidades de uma vez.</p>',
    'en' => '<p data-ajuda-493="unidade"><strong>Large surveys:</strong> when the survey has more than 4,000 proposals (for example, the suggestion from the base with federal laws at each unit), the screen shows the proposals of one unit at a time. The units table shows how many pending proposals each one has in each band (high, medium, low); use <em>View proposals</em> or the list above the proposals to switch units. <em>Accept the high band</em> still applies to all units at once.</p>',
    'es' => '<p data-ajuda-493="unidade"><strong>Levantamientos grandes:</strong> cuando el levantamiento tiene más de 4.000 propuestas (por ejemplo, la sugerencia por la base con las leyes federales en cada unidad), la pantalla muestra las propuestas de una unidad a la vez. El cuadro de unidades muestra cuántas propuestas pendientes tiene cada una en cada franja (alta, media, baja); use <em>Ver propuestas</em> o la lista encima de las propuestas para cambiar de unidad. <em>Aceptar la franja alta</em> sigue valiendo para todas las unidades a la vez.</p>',
];
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $tr = 'LEGISLACAO_LEVANTAMENTO_PLANILHA';
    $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
    $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
    if ($a && str_contains((string)($a['texto_pt'] ?? ''), $s['marca'])) $rel['universal'][$tr] = 'já tem a seção';
    elseif ($simular) $rel['universal'][$tr] = $a ? 'seção será acrescentada' : 'Ajuda será criada com a seção';
    elseif ($a) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $s['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $s['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $s['es']]); $rel['universal'][$tr] = 'seção acrescentada'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => 'Ajuda', 'titulo_en' => 'Help', 'titulo_es' => 'Ayuda', 'texto_pt' => $s['pt'], 'texto_en' => $s['en'], 'texto_es' => $s['es'], 'ativo' => 1]); $rel['universal'][$tr] = 'Ajuda criada com a seção'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
