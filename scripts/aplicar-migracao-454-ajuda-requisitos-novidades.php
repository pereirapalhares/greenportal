<?php
declare(strict_types=1);

/*
 * Migração 454 (08/12/2026) — Ajuda da tela Requisitos legais (transação modulolegal_requisitoslegais): acrescenta, no fim do
 * texto que já existe, a parte "Como saber o que fazer" (coluna Lei, Próximo passo, atalhos Mostrar, selo de situação, estrelas
 * da IA, seta de relacionamentos e as frases das telas de associação). Não apaga nada do texto atual.
 * Universal: ajuda_transacoes, PT/EN/ES. Pode ser executada mais de uma vez (a parte só entra uma vez — marca rl-0812).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-454-ajuda-requisitos-novidades.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '454', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => []];
const MARCA = '<!--rl-0812-->';
$parte = [
    'pt' => MARCA . '<h6>Como saber o que fazer em cada requisito</h6><ul>'
        . '<li><strong>Coluna Lei</strong> (2ª coluna): o código da lei; o ícone abre o texto da lei.</li>'
        . '<li><strong>Ícone no início da linha</strong>: verde = atendido <em>com evidência</em>; laranja = parcialmente atendido ou "declarado atendido, mas sem evidência vinculada"; vermelho = não atendido; cinza = não avaliado. Passe o mouse para ver o que foi declarado pelo responsável e o que foi calculado pelas evidências.</li>'
        . '<li><strong>Próximo passo</strong>: diz o que falta (Avaliar o atendimento, Vincular evidência, Revisar a divergência, Tratar pendências críticas, Avaliar o risco dos itens) ou "Em dia". Clique para ir direto à tela certa; em "Vincular evidência" os botões de Associações ficam destacados.</li>'
        . '<li><strong>Mostrar</strong>: atalhos para ver só Meus requisitos, Sem evidência, Não avaliados ou Com divergência; <em>Todos</em> tira esses filtros.</li>'
        . '<li><strong>Escolher o requisito</strong>: clique na linha; o aviso à direita mostra qual está escolhido e os botões de Associações e Avaliação passam a funcionar para ele.</li>'
        . '<li><strong>Títulos das colunas</strong> de situação (Atendido?, Situação calculada, Divergência, Situação consolidada, % atendimento, Risco) explicam de onde vem cada valor ao passar o mouse. % e Risco vazios aparecem como "sem evidência" e "não avaliado".</li>'
        . '<li><strong>Estrelas ao lado da lei</strong>: há análise de IA com sugestões esperando sua decisão; clique para aprovar ou rejeitar.</li>'
        . '<li><strong>Seta (›)</strong>: só aparece quando o requisito tem algo relacionado; abre o popup Relacionamentos do requisito com tudo o que está ligado a ele.</li>'
        . '<li><strong>Telas de associação</strong> (Licenças, Medição, Treinamentos, Infraestrutura, Controles, Fornecedores): a frase no topo diz o que é a tela; sem nada vinculado, a tela diz como vincular.</li></ul>',
    'en' => MARCA . '<h6>How to know what to do in each requirement</h6><ul>'
        . '<li><strong>Law column</strong> (2nd column): the law code; the icon opens the law text.</li>'
        . '<li><strong>Icon at the start of the row</strong>: green = met <em>with evidence</em>; orange = partially met or "declared met, but no linked evidence"; red = not met; grey = not assessed. Hover to see what was declared and what was calculated from the evidence.</li>'
        . '<li><strong>Next step</strong>: what is missing (Assess compliance, Link evidence, Review the divergence, Handle critical issues, Assess item risk) or "Up to date". Click to go to the right screen; for "Link evidence" the Associations buttons are highlighted.</li>'
        . '<li><strong>Show</strong>: shortcuts to see only My requirements, No evidence, Not assessed or With divergence; <em>All</em> removes these filters.</li>'
        . '<li><strong>Choosing the requirement</strong>: click the row; the notice on the right shows which one is selected and the Associations and Assessment buttons work for it.</li>'
        . '<li><strong>Status column titles</strong> explain where each value comes from on hover. Empty % and Risk show "no evidence" and "not assessed".</li>'
        . '<li><strong>Stars beside the law</strong>: an AI analysis has suggestions waiting for your decision; click to approve or reject.</li>'
        . '<li><strong>Arrow (›)</strong>: only appears when the requirement has something related; opens the Requirement relationships popup.</li>'
        . '<li><strong>Association screens</strong>: the sentence at the top explains the screen; with nothing linked, the screen says how to link.</li></ul>',
    'es' => MARCA . '<h6>Cómo saber qué hacer en cada requisito</h6><ul>'
        . '<li><strong>Columna Ley</strong> (2ª columna): el código de la ley; el ícono abre el texto de la ley.</li>'
        . '<li><strong>Ícono al inicio de la fila</strong>: verde = cumplido <em>con evidencia</em>; naranja = parcialmente cumplido o "declarado cumplido, pero sin evidencia vinculada"; rojo = no cumplido; gris = no evaluado. Pase el mouse para ver lo declarado y lo calculado por las evidencias.</li>'
        . '<li><strong>Próximo paso</strong>: lo que falta (Evaluar el cumplimiento, Vincular evidencia, Revisar la divergencia, Tratar pendientes críticos, Evaluar el riesgo de los ítems) o "Al día". Haga clic para ir a la pantalla correcta; en "Vincular evidencia" se destacan los botones de Asociaciones.</li>'
        . '<li><strong>Mostrar</strong>: atajos para ver solo Mis requisitos, Sin evidencia, No evaluados o Con divergencia; <em>Todos</em> quita esos filtros.</li>'
        . '<li><strong>Elegir el requisito</strong>: haga clic en la fila; el aviso a la derecha muestra cuál está elegido y los botones de Asociaciones y Evaluación funcionan para él.</li>'
        . '<li><strong>Títulos de las columnas</strong> de situación explican de dónde viene cada valor al pasar el mouse. % y Riesgo vacíos aparecen como "sin evidencia" y "no evaluado".</li>'
        . '<li><strong>Estrellas junto a la ley</strong>: hay un análisis de IA con sugerencias esperando su decisión; haga clic para aprobar o rechazar.</li>'
        . '<li><strong>Flecha (›)</strong>: solo aparece cuando el requisito tiene algo relacionado; abre el popup Relaciones del requisito.</li>'
        . '<li><strong>Pantallas de asociación</strong>: la frase arriba explica la pantalla; sin nada vinculado, la pantalla dice cómo vincular.</li></ul>',
];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('ajuda_transacoes não existe no universal (migração 066).');
    $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_requisitoslegais']);
    $dados = [];
    foreach (['pt', 'en', 'es'] as $l) {
        $txt = (string)($atual['texto_' . $l] ?? '');
        if (str_contains($txt, MARCA)) continue;
        $dados['texto_' . $l] = $txt . $parte[$l];
    }
    if (!$dados) $rel['universal']['ajuda'] = 'a parte nova já está na Ajuda de modulolegal_requisitoslegais (nada a fazer)';
    elseif ($simular) $rel['universal']['ajuda'] = ($atual ? 'a Ajuda de modulolegal_requisitoslegais ganhará' : 'a Ajuda de modulolegal_requisitoslegais será criada com') . ' a parte "Como saber o que fazer" em ' . implode(', ', array_keys($dados));
    elseif ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_requisitoslegais'], $dados); $rel['universal']['ajuda'] = 'Ajuda de modulolegal_requisitoslegais atualizada (' . implode(', ', array_keys($dados)) . ')'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_requisitoslegais', 'titulo_pt' => 'Ajuda — Requisitos legais', 'titulo_en' => 'Help — Legal requirements', 'titulo_es' => 'Ayuda — Requisitos legales', 'ativo' => 1] + $dados); $rel['universal']['ajuda'] = 'Ajuda de modulolegal_requisitoslegais criada'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
