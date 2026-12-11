<?php
declare(strict_types=1);

/*
 * Migração 490 (11/12/2026) — Ajuda da janela "Filtros da busca de normas" (tela Fontes de acompanhamento das leis).
 * Os filtros continuam em storage/lei_monitor/intl/filtros.json (lido por scripts/lei-monitor-internacional.php); a tela edita o arquivo,
 * guardando a versão anterior em storage/lei_monitor/intl/historico/. Não há tabela nova.
 * Universal (ajuda_transacoes), PT/EN/ES:
 *   1. modal_lfFiltros — Ajuda da janela;
 *   2. LEGISLACAO_MONITOR_FONTES — ACRESCENTA a seção "Filtros da busca de normas" (se ainda não tem).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-490-ajuda-filtros-busca.php [--simular]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '490', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'avisos' => []];

$janela = [
    'titulo_pt' => 'Ajuda — Filtros da busca de normas', 'titulo_en' => 'Help — Rule search filters', 'titulo_es' => 'Ayuda — Filtros de la búsqueda de normas',
    'texto_pt' => '<p><strong>Para que serve:</strong> ajustar as regras que a <em>Buscar normas novas</em> usa para escolher, numa base aberta de leis de outro país, as normas de meio ambiente, SST, resíduos, químicos, licenciamento e responsabilidade social.</p>'
        . '<p><strong>Aba Fonte (país):</strong> cada fonte (ex.: Argentina — InfoLEG, Chile — LeyChile) tem os tipos de norma lidos, os tipos fortes (+1 ponto), o ano mínimo, os órgãos prioritários (+1 ponto), os órgãos excluídos e o âmbito do catálogo onde as normas entram. <em>+ Nova fonte (país)</em> cria uma fonte nova; os filtros ficam prontos e passam a valer quando o leitor daquele país existir (hoje só a InfoLEG tem leitor pronto).</p>'
        . '<p><strong>Aba Temas:</strong> valem para todas as fontes. A norma só é candidata se tiver ao menos um <strong>termo forte</strong> de algum tema (2 pontos cada); os <strong>termos fracos</strong> somam 1 ponto (até 2).</p>'
        . '<p><strong>Aba Exclusões e regras:</strong> categorias e textos que tiram a norma da busca (nomeações, renúncias…), as exceções que nunca são excluídas, os termos que indicam norma revogada (fica em BAIXA, é mantida), norma voluntária (nunca ALTA) e assuntos administrativos (−2 pontos).</p>'
        . '<p><strong>Como escrever os termos:</strong> um por linha; maiúsculas e acentos não fazem diferença; o termo casa no início de palavra (AMBIENT casa AMBIENTAL). Espaço no fim conta (DESIGNA com espaço não pega DESIGNACION).</p>'
        . '<p><strong>Faixas:</strong> ALTA com 6 pontos ou mais (vigente e não voluntária); MÉDIA com 3 ou mais; o resto é BAIXA. Leis muito citadas por outras normas ganham até 3 pontos.</p>'
        . '<p><strong>Salvar e voltar atrás:</strong> ao salvar, a versão anterior fica na aba <em>Histórico</em>, de onde pode ser restaurada. Os filtros não mudam nada que já está na fila ou no catálogo: para ver o efeito, faça uma nova busca (simulação) e compare.</p>',
    'texto_en' => '<p><strong>Purpose:</strong> adjust the rules <em>Fetch new rules</em> uses to pick, from another country\'s open law database, the environment, OHS, waste, chemicals, licensing and social responsibility rules.</p>'
        . '<p><strong>Source (country) tab:</strong> each source (e.g. Argentina — InfoLEG, Chile — LeyChile) has the rule types read, strong types (+1 point), minimum year, priority agencies (+1 point), excluded agencies and the catalog scope where rules go. <em>+ New source (country)</em> creates a new source; its filters are ready and apply once a reader for that country exists (today only InfoLEG has a ready reader).</p>'
        . '<p><strong>Themes tab:</strong> apply to all sources. A rule is only a candidate with at least one <strong>strong term</strong> of some theme (2 points each); <strong>weak terms</strong> add 1 point (up to 2).</p>'
        . '<p><strong>Exclusions and rules tab:</strong> categories and texts that remove the rule from the search (appointments, resignations…), exceptions never excluded, terms marking a repealed rule (kept as LOW), a voluntary rule (never HIGH) and administrative matters (−2 points).</p>'
        . '<p><strong>Writing terms:</strong> one per line; case and accents are ignored; a term matches at the start of a word (AMBIENT matches AMBIENTAL). A trailing space counts (DESIGNA with a space does not match DESIGNACION).</p>'
        . '<p><strong>Bands:</strong> HIGH with 6 points or more (in force and not voluntary); MEDIUM with 3 or more; the rest is LOW. Laws cited by many other rules get up to 3 points.</p>'
        . '<p><strong>Save and undo:</strong> on save, the previous version goes to the <em>History</em> tab, where it can be restored. Filters change nothing already in the queue or catalog: to see the effect, run a new search (simulation) and compare.</p>',
    'texto_es' => '<p><strong>Para qué sirve:</strong> ajustar las reglas que <em>Buscar normas nuevas</em> usa para elegir, en una base abierta de leyes de otro país, las normas de medio ambiente, SST, residuos, químicos, habilitación y responsabilidad social.</p>'
        . '<p><strong>Pestaña Fuente (país):</strong> cada fuente (ej.: Argentina — InfoLEG, Chile — LeyChile) tiene los tipos de norma leídos, los tipos fuertes (+1 punto), el año mínimo, los órganos prioritarios (+1 punto), los órganos excluidos y el ámbito del catálogo donde entran las normas. <em>+ Nueva fuente (país)</em> crea una fuente nueva; sus filtros quedan listos y valen cuando exista el lector de ese país (hoy solo la InfoLEG tiene lector listo).</p>'
        . '<p><strong>Pestaña Temas:</strong> valen para todas las fuentes. La norma solo es candidata con al menos un <strong>término fuerte</strong> de algún tema (2 puntos cada uno); los <strong>términos débiles</strong> suman 1 punto (hasta 2).</p>'
        . '<p><strong>Pestaña Exclusiones y reglas:</strong> categorías y textos que sacan la norma de la búsqueda (designaciones, renuncias…), las excepciones que nunca se excluyen, los términos que indican norma derogada (queda en BAJA, se mantiene), norma voluntaria (nunca ALTA) y asuntos administrativos (−2 puntos).</p>'
        . '<p><strong>Cómo escribir los términos:</strong> uno por línea; mayúsculas y acentos no importan; el término coincide al inicio de palabra (AMBIENT coincide con AMBIENTAL). El espacio final cuenta (DESIGNA con espacio no coincide con DESIGNACION).</p>'
        . '<p><strong>Franjas:</strong> ALTA con 6 puntos o más (vigente y no voluntaria); MEDIA con 3 o más; el resto es BAJA. Las leyes muy citadas por otras normas ganan hasta 3 puntos.</p>'
        . '<p><strong>Guardar y volver atrás:</strong> al guardar, la versión anterior queda en la pestaña <em>Historial</em>, desde donde puede restaurarse. Los filtros no cambian nada de lo que ya está en la cola o en el catálogo: para ver el efecto, haga una nueva búsqueda (simulación) y compare.</p>',
];
$secao = [
    'marca' => 'data-ajuda-490="filtros"',
    'pt' => '<p data-ajuda-490="filtros"><strong>Filtros da busca de normas</strong> (funil, na barra do grid e na janela Buscar normas novas): países/fontes, tipos de norma, órgãos, termos de cada tema e exclusões usados na busca. Também cria a fonte de um país novo (ex.: Chile), que fica pronta para quando o leitor dele existir. A versão anterior fica no histórico.</p>',
    'en' => '<p data-ajuda-490="filtros"><strong>Rule search filters</strong> (funnel, on the grid bar and in the Fetch new rules window): countries/sources, rule types, agencies, theme terms and exclusions used by the search. It also creates a new country source (e.g. Chile), ready for when its reader exists. The previous version is kept in history.</p>',
    'es' => '<p data-ajuda-490="filtros"><strong>Filtros de la búsqueda de normas</strong> (embudo, en la barra de la cuadrícula y en la ventana Buscar normas nuevas): países/fuentes, tipos de norma, órganos, términos de cada tema y exclusiones usados en la búsqueda. También crea la fuente de un país nuevo (ej.: Chile), lista para cuando exista su lector. La versión anterior queda en el historial.</p>',
];

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('ajuda_transacoes não existe no universal (migração 066).');
    $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'modal_lfFiltros']);
    if ($simular) $rel['universal']['modal_lfFiltros'] = $atual ? 'será atualizada' : 'será criada';
    elseif ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'modal_lfFiltros'], $janela + ['ativo' => 1]); $rel['universal']['modal_lfFiltros'] = 'atualizada'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modal_lfFiltros'] + $janela + ['ativo' => 1]); $rel['universal']['modal_lfFiltros'] = 'criada'; }
    $tr = 'LEGISLACAO_MONITOR_FONTES';
    $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
    $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
    if (!$a) $rel['avisos'][] = "$tr sem Ajuda cadastrada (aplique a migração 489 antes)";
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $secao['marca'])) $rel['universal'][$tr] = 'já tem a seção (nada a fazer)';
    elseif ($simular) $rel['universal'][$tr] = 'a seção será acrescentada no fim da Ajuda atual';
    else {
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $secao['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $secao['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $secao['es']]);
        $rel['universal'][$tr] = 'seção acrescentada';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }
$dir = dirname(__DIR__) . '/storage/lei_monitor/intl';
if (!is_file($dir . '/filtros.json')) $rel['avisos'][] = 'storage/lei_monitor/intl/filtros.json não encontrado';
elseif (!is_writable($dir . '/filtros.json') || !is_writable($dir)) $rel['avisos'][] = 'storage/lei_monitor/intl/ sem permissão de escrita: a tela não conseguirá salvar os filtros';

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
