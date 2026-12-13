<?php
declare(strict_types=1);

/*
 * Migração 501 (13/12/2026) — Ajuda das novidades de 13/12 (universal, ajuda_transacoes), acrescentada ao fim do texto de cada tela
 * (só se ainda não tiver a seção; marca data-ajuda-501):
 *   - LEGISLACAO_PERGUNTAS_APLICAB: perguntas por tema e o botão "Aprovar os rascunhos";
 *   - LEGISLACAO: botão "Traduzir com IA" no Padrão (inglês e espanhol sob demanda);
 *   - LEGISLACAO_LEVANTAMENTO_PLANILHA: como o levantamento trata as perguntas por tema.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-501-ajuda-novidades.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$S = [
 'LEGISLACAO_PERGUNTAS_APLICAB' => [
  'pt' => '<p data-ajuda-501="tema"><strong>Perguntas por tema (13/12/2026):</strong> além das perguntas das NRs, há uma pergunta para cada tema de requisitos (licenciamento, efluentes, frota, produtos químicos…), com o grupo "Tema: …". Um Sim no tema sugere as leis do tema que valem no estado e no município da unidade. O botão <em>Aprovar os rascunhos</em> aprova de uma vez todos os rascunhos que já têm texto e leis ligadas; os que faltam texto ou lei ficam em rascunho e aparecem na mensagem.</p>',
  'en' => '<p data-ajuda-501="tema"><strong>Questions by theme (13/12/2026):</strong> besides the NR questions, there is one question per requirement theme (licensing, wastewater, fleet, chemicals…), grouped as "Tema: …". A Yes to a theme suggests the theme laws that apply in the unit\'s state and municipality. The <em>Approve drafts</em> button approves at once every draft that already has text and linked laws; drafts missing text or laws stay as drafts and are listed in the message.</p>',
  'es' => '<p data-ajuda-501="tema"><strong>Preguntas por tema (13/12/2026):</strong> además de las preguntas de las NR, hay una pregunta por cada tema de requisitos (licenciamiento, efluentes, flota, productos químicos…), con el grupo "Tema: …". Un Sí en el tema sugiere las leyes del tema que valen en el estado y el municipio de la unidad. El botón <em>Aprobar borradores</em> aprueba de una vez todos los borradores que ya tienen texto y leyes vinculadas; los que no tienen texto o ley quedan en borrador y aparecen en el mensaje.</p>'],
 'LEGISLACAO' => [
  'pt' => '<p data-ajuda-501="traduzir"><strong>Padrão em inglês e espanhol (13/12/2026):</strong> no popup do Padrão, o botão <em>Traduzir com IA (EN/ES vazios)</em> preenche as abas Inglês e Espanhol que estiverem vazias a partir do texto em português. Confira a tradução, clique em Confirmar e salve o grid: só então ela é gravada. O texto em português não muda.</p>',
  'en' => '<p data-ajuda-501="traduzir"><strong>Pattern in English and Spanish (13/12/2026):</strong> in the Pattern popup, the <em>Translate with AI (empty EN/ES)</em> button fills the empty English and Spanish tabs from the Portuguese text. Check the translation, click Confirm and save the grid: only then is it stored. The Portuguese text does not change.</p>',
  'es' => '<p data-ajuda-501="traduzir"><strong>Patrón en inglés y español (13/12/2026):</strong> en el popup del Patrón, el botón <em>Traducir con IA (EN/ES vacíos)</em> completa las pestañas Inglés y Español que estén vacías a partir del texto en portugués. Revise la traducción, haga clic en Confirmar y guarde el grid: solo entonces se graba. El texto en portugués no cambia.</p>'],
 'LEGISLACAO_LEVANTAMENTO_PLANILHA' => [
  'pt' => '<p data-ajuda-501="tema"><strong>Perguntas por tema na planilha (13/12/2026):</strong> a planilha traz também as perguntas por tema. Num Sim, o levantamento propõe incluir as leis do tema que valem no local da unidade e que ela ainda não tem, sem passar pela IA. Não e Não sei em uma pergunta por tema não propõem inativar nada (a lei pode estar na unidade por outro motivo).</p>',
  'en' => '<p data-ajuda-501="tema"><strong>Theme questions in the spreadsheet (13/12/2026):</strong> the spreadsheet also includes the theme questions. On a Yes, the survey proposes to include the theme laws that apply at the unit\'s location and that it does not have yet, without AI. No and Don\'t know on a theme question do not propose deactivating anything (the law may be at the unit for another reason).</p>',
  'es' => '<p data-ajuda-501="tema"><strong>Preguntas por tema en la planilla (13/12/2026):</strong> la planilla trae también las preguntas por tema. En un Sí, el levantamiento propone incluir las leyes del tema que valen en el local de la unidad y que aún no tiene, sin IA. No y No sé en una pregunta por tema no proponen inactivar nada (la ley puede estar en la unidad por otro motivo).</p>'],
];
$rel = ['ok' => true, 'migracao' => '501', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'telas' => []];
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($S as $tr => $s) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
        $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), 'data-ajuda-501=')) { $rel['telas'][$tr] = 'já tem a seção'; continue; }
        if ($simular) { $rel['telas'][$tr] = $a ? 'seção será acrescentada' : 'Ajuda será criada com a seção'; continue; }
        if ($a) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $s['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $s['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $s['es']]);
        else MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => 'Ajuda', 'titulo_en' => 'Help', 'titulo_es' => 'Ayuda', 'texto_pt' => $s['pt'], 'texto_en' => $s['en'], 'texto_es' => $s['es'], 'ativo' => 1]);
        $rel['telas'][$tr] = $a ? 'seção acrescentada' : 'Ajuda criada com a seção';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
