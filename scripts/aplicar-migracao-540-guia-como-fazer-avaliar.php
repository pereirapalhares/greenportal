<?php
declare(strict_types=1);

/*
 * Migração 540 (18/12/2026) — Guia do usuário: o "Como fazer" "Avaliar se um requisito legal está sendo atendido" (assunto Módulo
 * Legal) ainda mandava preencher Atendido / Responsável / Data de Avaliação no grid. A bateria do assistente (rodada 3) mostrou que
 * esse é o trecho que o assistente usa primeiro. Troca os passos pela Nova situação (PT/EN/ES) e publica nova versão.
 * Uso: php scripts\aplicar-migracao-540-guia-como-fazer-avaliar.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '540', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'guia' => []];
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$PASSOS = [
    $L('No menu lateral, abra Módulo Legal › Requisitos › Requisitos legais.', 'In the side menu, open Legal Module › Requirements › Legal requirements.', 'En el menú lateral, abra Módulo Legal › Requisitos › Requisitos legales.'),
    $L('Encontre o requisito pela busca do grid ou pelos filtros (os atalhos Mostrar: Meus requisitos e Não avaliados podem ser usados juntos).', 'Find the requirement with the grid search or the filters (the Show: My requirements and Not assessed shortcuts can be used together).', 'Encuentre el requisito con la búsqueda de la grilla o los filtros (los atajos Mostrar: Mis requisitos y No evaluados se pueden usar juntos).'),
    $L('Clique na linha do requisito e depois no botão Situação (grupo Avaliação).', 'Click the requirement row and then the Status button (Evaluation group).', 'Haga clic en la fila del requisito y luego en el botón Situación (grupo Evaluación).'),
    $L('Na janela, clique em Nova situação.', 'In the window, click New status.', 'En la ventana, haga clic en Nueva situación.'),
    $L('Em Atendido?, escolha Sim, Parcialmente ou Não.', 'In Attended?, choose Yes, Partially or No.', 'En ¿Atendido?, elija Sí, Parcialmente o No.'),
    $L('Escreva a Descrição da situação (o que foi verificado). Confira a Data de Vencimento, que já vem com 12 meses, e, se quiser, a Observação.', 'Write the Situation description (what was checked). Check the Due Date, already set to 12 months, and, if you want, the Notes.', 'Escriba la Descripción de la situación (lo que se verificó). Revise la Fecha de vencimiento, que ya viene con 12 meses, y, si quiere, la Observación.'),
    $L('Clique em Salvar: a situação aparece no alto da janela ("definida pela avaliação do responsável") e no grid. Se a lei não se aplica à unidade, inative o requisito em vez de avaliar.', 'Click Save: the status appears at the top of the window ("set by the owner assessment") and in the grid. If the law does not apply to the unit, deactivate the requirement instead of assessing it.', 'Haga clic en Guardar: la situación aparece arriba en la ventana ("definida por la evaluación del responsable") y en la grilla. Si la ley no se aplica a la unidad, inactive el requisito en vez de evaluarlo.'),
];
try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $n = 0;
    foreach ($doc['modulos'] as $mi => $m) foreach (($m['tarefas'] ?? []) as $ti => $t) {
        $tit = mb_strtolower((string)($t['titulo']['pt'] ?? ''));
        if (!str_contains($tit, 'avaliar se um requisito legal')) continue;
        $doc['modulos'][$mi]['tarefas'][$ti]['passos'] = $PASSOS; $n++;
        $rel['guia']['como_fazer'][] = $m['id'] . ': ' . ($t['titulo']['pt'] ?? '');
    }
    if ($n === 0) throw new RuntimeException('"Como fazer" Avaliar se um requisito legal... não encontrado');
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 540', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 540: Como fazer Avaliar requisito com Nova situação.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
