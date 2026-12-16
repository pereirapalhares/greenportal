<?php
declare(strict_types=1);

/*
 * Migração 513 (15/12/2026): ajuda da revisão do processo Questionário → requisitos legais (lg776). Acrescenta o trecho
 * "ajuda-513" no fim das ajudas QUESTIONARIO_APLICABILIDADE_LEGAL e LEGISLACAO_LEVANTAMENTO_PLANILHA (universal, ajuda_transacoes),
 * em pt/en/es, se ainda não estiver lá. Nada é gravado nas empresas. Pode ser executada mais de uma vez.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-513-ajuda-questionario-levantamento.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '513', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajudas' => []];
$trechos = [
    'QUESTIONARIO_APLICABILIDADE_LEGAL' => [
        '<div data-ajuda="ajuda-513"><h6>O que acontece ao salvar as perguntas-chave</h6><ul>'
        . '<li>As respostas passam pela <strong>mesma análise do Levantamento por planilha</strong>: <strong>Sim</strong> propõe incluir a lei da norma (ou as leis do tema que valem no local da unidade e que a base das outras empresas indica); <strong>Não</strong> propõe inativar as versões <strong>vigentes</strong> da norma.</li>'
        . '<li><strong>Leis revogadas nunca são inativadas nem trocadas</strong>: ficam nos requisitos. Lei que já foi recusada nesta unidade não é proposta de novo.</li>'
        . '<li>As propostas vão para o <strong>ADMINISTRADOR</strong>, que recebe um alerta e confirma em Manutenção Legal › Levantamento por planilha (levantamento "Questionário de aplicabilidade — unidade"). Nada muda nos requisitos antes disso.</li>'
        . '<li>Âmbitos considerados: Federal, o <strong>estado e a cidade do cadastro da unidade</strong> (Administração › Unidades) e os das leis que ela já tem.</li>'
        . '<li>A aba <strong>Leis sugeridas</strong> mostra só as leis das palavras-chave. Incluir uma lei que estava inativada na unidade <strong>reativa</strong> o requisito, com o histórico e as evidências.</li></ul></div>',
        '<div data-ajuda="ajuda-513"><h6>What happens when key questions are saved</h6><ul>'
        . '<li>Answers go through the <strong>same analysis as the Spreadsheet survey</strong>: <strong>Yes</strong> proposes adding the law of the standard (or the theme laws that apply where the unit is and that the base of other companies indicates); <strong>No</strong> proposes deactivating the <strong>current</strong> versions of the standard.</li>'
        . '<li><strong>Repealed laws are never deactivated or swapped</strong>: they stay in the requirements. A law already rejected in this unit is not proposed again.</li>'
        . '<li>Proposals go to the <strong>ADMINISTRADOR</strong>, who gets an alert and confirms in Legal maintenance › Spreadsheet survey. Nothing changes in the requirements before that.</li>'
        . '<li>Scopes considered: Federal, the <strong>state and city of the unit record</strong> and those of the laws it already has.</li>'
        . '<li>The <strong>Suggested laws</strong> tab shows only keyword laws. Adding a law that had been deactivated in the unit <strong>reactivates</strong> the requirement, with its history and evidence.</li></ul></div>',
        '<div data-ajuda="ajuda-513"><h6>Qué pasa al guardar las preguntas clave</h6><ul>'
        . '<li>Las respuestas pasan por el <strong>mismo análisis del Levantamiento por planilla</strong>: <strong>Sí</strong> propone incluir la ley de la norma (o las leyes del tema que valen donde está la unidad y que la base de las otras empresas indica); <strong>No</strong> propone inactivar las versiones <strong>vigentes</strong> de la norma.</li>'
        . '<li><strong>Las leyes derogadas nunca se inactivan ni se cambian</strong>: quedan en los requisitos. Una ley ya rechazada en esta unidad no se propone de nuevo.</li>'
        . '<li>Las propuestas van al <strong>ADMINISTRADOR</strong>, que recibe una alerta y confirma en Mantenimiento legal › Levantamiento por planilla. Nada cambia en los requisitos antes de eso.</li>'
        . '<li>Ámbitos considerados: Federal, el <strong>estado y la ciudad del registro de la unidad</strong> y los de las leyes que ya tiene.</li>'
        . '<li>La pestaña <strong>Leyes sugeridas</strong> muestra solo las leyes de las palabras clave. Incluir una ley inactivada en la unidad la <strong>reactiva</strong>, con su historial y evidencias.</li></ul></div>',
    ],
    'LEGISLACAO_LEVANTAMENTO_PLANILHA' => [
        '<div data-ajuda="ajuda-513"><h6>Regras revisadas em 15/12/2026</h6><ul>'
        . '<li><strong>Leis revogadas são mantidas</strong>: o levantamento não propõe inativar nem trocar uma versão revogada. Com resposta Não, só as versões vigentes da norma são propostas para inativar; com Sim, a versão vigente entra ao lado da revogada (sem troca).</li>'
        . '<li>Lei <strong>recusada</strong> antes na unidade (em qualquer levantamento) não volta a ser proposta; o resumo da análise diz quantas ficaram de fora por isso.</li>'
        . '<li>Levantamentos <strong>"Questionário de aplicabilidade — unidade"</strong>: criados quando alguém salva as perguntas-chave na tela do Questionário. A análise roda na hora e você recebe um alerta; confira e aplique aqui como nos demais. Salvar de novo antes de aplicar refaz as propostas pendentes.</li></ul></div>',
        '<div data-ajuda="ajuda-513"><h6>Rules revised on 12/15/2026</h6><ul>'
        . '<li><strong>Repealed laws are kept</strong>: the survey does not propose deactivating or swapping a repealed version. With No, only current versions are proposed for deactivation; with Yes, the current version is added next to the repealed one (no swap).</li>'
        . '<li>A law <strong>rejected</strong> before in the unit (in any survey) is not proposed again; the analysis summary says how many were left out.</li>'
        . '<li><strong>"Applicability questionnaire — unit"</strong> surveys: created when someone saves key questions on the Questionnaire screen. The analysis runs immediately and you get an alert; review and apply here as usual. Saving again before applying redoes the pending proposals.</li></ul></div>',
        '<div data-ajuda="ajuda-513"><h6>Reglas revisadas el 15/12/2026</h6><ul>'
        . '<li><strong>Las leyes derogadas se mantienen</strong>: el levantamiento no propone inactivar ni cambiar una versión derogada. Con No, solo se proponen para inactivar las versiones vigentes; con Sí, la versión vigente entra junto a la derogada (sin cambio).</li>'
        . '<li>Una ley <strong>rechazada</strong> antes en la unidad (en cualquier levantamiento) no se propone de nuevo; el resumen dice cuántas quedaron fuera.</li>'
        . '<li>Levantamientos <strong>"Cuestionario de aplicabilidad — unidad"</strong>: creados cuando alguien guarda las preguntas clave en la pantalla del Cuestionario. El análisis corre en el momento y usted recibe una alerta; revise y aplique aquí como en los demás. Guardar de nuevo antes de aplicar rehace las propuestas pendientes.</li></ul></div>',
    ],
];
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('tabela ajuda_transacoes não existe');
    foreach ($trechos as $tr => $tx) {
        $a = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === $tr) { $a = $r; break; } }
        if (!$a) { $rel['ajudas'][$tr] = 'ajuda não existe (nada feito)'; continue; }
        if (str_contains((string)($a['texto_pt'] ?? ''), 'ajuda-513')) { $rel['ajudas'][$tr] = 'trecho já presente'; continue; }
        if ($simular) { $rel['ajudas'][$tr] = 'trecho será acrescentado'; continue; }
        $d = []; foreach (['pt', 'en', 'es'] as $i => $lg) $d['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . $tx[$i];
        $k = ['transacao' => $tr]; foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $k = [$pk => $a[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $d);
        $rel['ajudas'][$tr] = 'trecho acrescentado';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
