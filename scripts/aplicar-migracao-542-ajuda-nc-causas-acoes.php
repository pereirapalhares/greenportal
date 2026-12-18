<?php
declare(strict_types=1);

/*
 * Migração 542 (18/12/2026) — Ajuda e Guia da NC depois do lg945–lg947 (pedido do usuário):
 *  - aba Análise da causa e plano de ação só com as sub-abas Análise e Causas (sem a sub-aba Plano de ação);
 *  - Causas: o próprio grid é o editor (Novo abre uma linha; ✓ Salvar da barra grava as linhas alteradas);
 *  - ações: coluna Ações da causa › Ver ações › janela Ações da causa (somente leitura; duplo clique / Editar / Novo abrem o
 *    formulário da ação; clipe = Arquivos da ação); cabeçalho com a NC e a causa.
 * 1. ajuda_transacoes: naoconformidades_ocorrencia_causas (texto novo), trecho <!-- ajuda-542 --> em naoconformidades_ocorrencia e
 *    naoconformidades_ocorrencia_plano (PT/EN/ES; rodar de novo troca o trecho).
 * 2. Guia: passos dos guias nc-analise-plano, nc-acao-status, nc-anexos e nc-demo-analise que falavam da sub-aba Plano de ação, da
 *    janela Causa ou do botão Nova. Cada passo só é trocado se o alvo antigo confere (ou já é o novo); publica nova versão.
 * Uso: php scripts\aplicar-migracao-542-ajuda-nc-causas-acoes.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '542', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => [], 'guia' => []];
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];

$CAUSAS = $L(
    '<p>As causas encontradas na análise. O próprio grid é o editor: <strong>Novo</strong> (+) abre uma linha em branco no alto; escolha o <strong>Tipo de causa</strong>, escreva a <strong>Causa</strong> e clique em <strong>Salvar</strong> (✓ da barra). A linha alterada fica amarela até salvar; campo obrigatório vazio fica vermelho. <strong>Excluir</strong> apaga a causa selecionada e as ações dela.</p><p>A coluna <strong>Ações</strong> mostra quantas ações a causa tem (em amarelo quando nenhuma) e o link <strong>Ver ações</strong>, que abre a janela <strong>Ações da causa</strong>: duplo clique na ação (ou <strong>Editar</strong>) abre o formulário da ação; <strong>Novo</strong> cria uma ação já com a causa; o clipe guarda a evidência. Toda causa precisa de pelo menos 1 ação para enviar à avaliação da eficácia.</p>',
    '<p>The causes found in the analysis. The grid itself is the editor: <strong>New</strong> (+) opens a blank row at the top; choose the <strong>Cause type</strong>, write the <strong>Cause</strong> and click <strong>Save</strong> (✓ on the toolbar). A changed row stays yellow until saved; an empty required field turns red. <strong>Delete</strong> removes the selected cause and its actions.</p><p>The <strong>Actions</strong> column shows how many actions the cause has (yellow when none) and the <strong>View actions</strong> link, which opens the <strong>Actions of the cause</strong> window: double-click an action (or <strong>Edit</strong>) to open the action form; <strong>New</strong> creates an action already linked to the cause; the paperclip keeps the evidence. Every cause needs at least 1 action to be sent to the effectiveness assessment.</p>',
    '<p>Las causas encontradas en el análisis. La propia grilla es el editor: <strong>Nuevo</strong> (+) abre una fila en blanco arriba; elija el <strong>Tipo de causa</strong>, escriba la <strong>Causa</strong> y haga clic en <strong>Guardar</strong> (✓ de la barra). La fila modificada queda amarilla hasta guardar; un campo obligatorio vacío queda rojo. <strong>Eliminar</strong> borra la causa seleccionada y sus acciones.</p><p>La columna <strong>Acciones</strong> muestra cuántas acciones tiene la causa (en amarillo cuando ninguna) y el enlace <strong>Ver acciones</strong>, que abre la ventana <strong>Acciones de la causa</strong>: doble clic en la acción (o <strong>Editar</strong>) abre el formulario de la acción; <strong>Nuevo</strong> crea una acción ya con la causa; el clip guarda la evidencia. Toda causa necesita al menos 1 acción para enviar a la evaluación de la eficacia.</p>'
);
$OCOR = $L(
    '<h6>Análise da causa e plano de ação</h6><p>A aba tem as sub-abas <strong>Análise</strong> e <strong>Causas</strong>. As ações de cada causa ficam em Causas › coluna Ações › <strong>Ver ações</strong> (janela Ações da causa, com a NC e a causa no alto; duplo clique abre o formulário da ação). Nas NCs de Planejamento e Assistência Técnica, que não têm causas, as ações ficam num grid na própria aba.</p>',
    '<h6>Cause analysis and action plan</h6><p>The tab has the <strong>Analysis</strong> and <strong>Causes</strong> sub-tabs. The actions of each cause are in Causes › Actions column › <strong>View actions</strong> (Actions of the cause window, with the NC and the cause at the top; double-click opens the action form). In Planning and Technical Assistance NCs, which have no causes, the actions are in a grid on the tab itself.</p>',
    '<h6>Análisis de la causa y plan de acción</h6><p>La pestaña tiene las sub-pestañas <strong>Análisis</strong> y <strong>Causas</strong>. Las acciones de cada causa están en Causas › columna Acciones › <strong>Ver acciones</strong> (ventana Acciones de la causa, con la NC y la causa arriba; doble clic abre el formulario de la acción). En las NC de Planificación y Asistencia Técnica, que no tienen causas, las acciones están en una grilla en la propia pestaña.</p>'
);
$PLANO = $L(
    '<p>Nas NCs com causas, as ações ficam em Causas › coluna Ações › <strong>Ver ações</strong>. Duplo clique na ação (ou <strong>Editar</strong>) abre o formulário; <strong>Novo</strong> abre o formulário em branco.</p>',
    '<p>In NCs with causes, the actions are in Causes › Actions column › <strong>View actions</strong>. Double-click an action (or <strong>Edit</strong>) to open the form; <strong>New</strong> opens a blank form.</p>',
    '<p>En las NC con causas, las acciones están en Causas › columna Acciones › <strong>Ver acciones</strong>. Doble clic en la acción (o <strong>Editar</strong>) abre el formulario; <strong>Nuevo</strong> abre el formulario en blanco.</p>'
);

// passos novos: [guia, índice (0 = 1º passo), alvo antigo esperado (trecho), passo novo]
$P = static fn(array $texto, string $alvo, ?array $ver = null): array => ['texto' => $texto, 'alvo' => $alvo] + ($ver ? ['ver' => $ver] : []);
$VER_ACOES = $L('Abre a janela Ações da causa, com a NC e a causa no alto.', 'The Actions of the cause window opens, with the NC and the cause at the top.', 'Se abre la ventana Acciones de la causa, con la NC y la causa arriba.');
$TROCAS = [
    ['nc-analise-plano', 7, 'nc-sub', $P($L('Abra a sub-aba **Causas** e clique em **Novo** (+): abre uma linha em branco. Escolha o **Tipo de causa**, escreva a **Causa** e clique em **Salvar** (✓ da barra). Repita para cada causa.', 'Open the **Causes** sub-tab and click **New** (+): a blank row opens. Choose the **Cause type**, write the **Cause** and click **Save** (✓ on the toolbar). Repeat for each cause.', 'Abra la sub-pestaña **Causas** y haga clic en **Nuevo** (+): se abre una fila en blanco. Elija el **Tipo de causa**, escriba la **Causa** y haga clic en **Guardar** (✓ de la barra). Repita para cada causa.'), 'css:[data-nc-sub="causas"]', $L('A linha fica amarela até salvar. A coluna Ações mostra quantas ações cada causa tem; causa sem ação impede o envio.', 'The row stays yellow until saved. The Actions column shows how many actions each cause has; a cause without actions blocks sending.', 'La fila queda amarilla hasta guardar. La columna Acciones muestra cuántas acciones tiene cada causa; una causa sin acción impide el envío.'))],
    ['nc-analise-plano', 8, 'nc-sub', $P($L('Na coluna **Ações** de cada causa, clique em **Ver ações** e em **Novo** (+) para criar cada ação no formulário: ação, prioridade, **Responsável**, início, fim e status.', 'In the **Actions** column of each cause, click **View actions** and **New** (+) to create each action in the form: action, priority, **Owner**, start, end and status.', 'En la columna **Acciones** de cada causa, haga clic en **Ver acciones** y en **Nuevo** (+) para crear cada acción en el formulario: acción, prioridad, **Responsable**, inicio, fin y estado.'), 'css:[data-causa-acoes]', $L('O formulário já vem com a causa; ao salvar, a janela Ações da causa volta aberta.', 'The form already has the cause; after saving, the Actions of the cause window opens again.', 'El formulario ya viene con la causa; al guardar, la ventana Acciones de la causa vuelve a abrirse.'))],
    ['nc-acao-status', 3, 'nc-sub', $P($L('Abra a sub-aba **Causas** e, na coluna **Ações** da causa, clique em **Ver ações**.', 'Open the **Causes** sub-tab and, in the **Actions** column of the cause, click **View actions**.', 'Abra la sub-pestaña **Causas** y, en la columna **Acciones** de la causa, haga clic en **Ver acciones**.'), 'css:[data-causa-acoes]', $VER_ACOES)],
    ['nc-acao-status', 4, 'editar', $P($L('Dê **duplo clique** na sua ação (ou clique na linha e em **Editar**, lápis).', 'Double-click your action (or click the row and **Edit**, pencil).', 'Haga **doble clic** en su acción (o clic en la fila y en **Editar**, lápiz).'), 'css:[data-cx-editar]')],
    ['nc-acao-status', 6, 'ncplano', $P($L('Na janela Ações da causa, clique no clipe da sua ação para anexar a evidência do que foi feito.', 'In the Actions of the cause window, click the paperclip of your action to attach the evidence of what was done.', 'En la ventana Acciones de la causa, haga clic en el clip de su acción para adjuntar la evidencia de lo realizado.'), 'css:[data-cx-arquivos]')],
    ['nc-anexos', 5, 'ncplano', $P($L('Em Causas › **Ver ações**, o clipe de cada ação guarda a evidência do que foi feito.', 'In Causes › **View actions**, the paperclip of each action keeps the evidence of what was done.', 'En Causas › **Ver acciones**, el clip de cada acción guarda la evidencia de lo realizado.'), 'css:[data-causa-acoes]')],
    ['nc-demo-analise', 6, 'causa-nova', $P($L('Clique em **Novo** (+): abre uma linha em branco no alto do grid de causas.', 'Click **New** (+): a blank row opens at the top of the causes grid.', 'Haga clic en **Nuevo** (+): se abre una fila en blanco arriba en la grilla de causas.'), 'css:[data-ed-novo="causa"]', $L('A linha nova fica amarela até salvar.', 'The new row stays yellow until saved.', 'La fila nueva queda amarilla hasta guardar.'))],
    ['nc-demo-analise', 7, 'CODTIPOCAUSA', $P($L('Na linha nova, escolha o **Tipo de causa** (método, máquina, material, mão de obra, meio ambiente, medição...).', 'In the new row, choose the **Cause type** (method, machine, material, manpower, environment, measurement...).', 'En la fila nueva, elija el **Tipo de causa** (método, máquina, material, mano de obra, medio ambiente, medición...).'), 'css:tr[data-ed-nova] [data-campo="CODTIPOCAUSA"]')],
    ['nc-demo-analise', 8, 'DSCAUSA', $P($L('Descreva a **Causa** na mesma linha (ex.: "Mangueiras hidráulicas das prensas fora do plano de manutenção preventiva.").', 'Describe the **Cause** in the same row (e.g. "Press hydraulic hoses outside the preventive maintenance plan.").', 'Describa la **Causa** en la misma fila (ej.: "Mangueras hidráulicas de las prensas fuera del plan de mantenimiento preventivo.").'), 'css:tr[data-ed-nova] [data-campo="DSCAUSA"]')],
    ['nc-demo-analise', 9, 'submit', $P($L('Clique em **Salvar** (✓ da barra do grid). Repita para cada causa encontrada.', 'Click **Save** (✓ on the grid toolbar). Repeat for each cause found.', 'Haga clic en **Guardar** (✓ de la barra de la grilla). Repita para cada causa encontrada.'), 'css:[data-ed-salvar="causas"]', $L('A causa aparece na lista com 0 ações.', 'The cause appears in the list with 0 actions.', 'La causa aparece en la lista con 0 acciones.'))],
    ['nc-demo-analise', 10, 'nc-sub', $P($L('Na coluna **Ações** da causa, clique em **Ver ações**.', 'In the **Actions** column of the cause, click **View actions**.', 'En la columna **Acciones** de la causa, haga clic en **Ver acciones**.'), 'css:[data-causa-acoes]', $VER_ACOES)],
    ['nc-demo-analise', 11, 'plano-novo', $P($L('Clique em **Novo** (+) para incluir uma ação. Cada causa precisa de pelo menos uma ação.', 'Click **New** (+) to add an action. Each cause needs at least one action.', 'Haga clic en **Nuevo** (+) para incluir una acción. Cada causa necesita al menos una acción.'), 'css:[data-cx-novo]', $L('Abre o formulário Ação do plano, já com a causa e com a NC e a causa no alto.', 'The Plan action form opens, already with the cause, and with the NC and the cause at the top.', 'Se abre el formulario Acción del plan, ya con la causa, y con la NC y la causa arriba.'))],
    ['nc-demo-analise', 17, 'sub-plano', $P($L('Conforme a ação for feita, abra **Ver ações** da causa e dê duplo clique na ação para atualizar o **Status** até 100% e a observação. O clipe da linha guarda a evidência.', 'As the action is done, open the cause **View actions** and double-click the action to update the **Status** up to 100% and the notes. The row paperclip keeps the evidence.', 'A medida que se realice la acción, abra **Ver acciones** de la causa y haga doble clic en la acción para actualizar el **Estado** hasta 100% y la observación. El clip de la fila guarda la evidencia.'), 'css:[data-causa-acoes]')],
];

// ---------------------------------------------------------------- 1. ajuda
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $ler = static function (string $tr) use ($u): ?array {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) return $l; }
        return null;
    };
    $tr = 'naoconformidades_ocorrencia_causas'; $x = $ler($tr); $d = [];
    if (!$x) $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito';
    else {
        foreach (['pt', 'en', 'es'] as $lg) if ((string)($x['texto_' . $lg] ?? '') !== $CAUSAS[$lg]) $d['texto_' . $lg] = $CAUSAS[$lg];
        $rel['ajuda'][$tr] = $d ? ($simular ? 'texto será trocado' : 'texto trocado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
    $marca = static fn(string $html): string => "\n<!-- ajuda-542 -->" . $html . "<!-- /ajuda-542 -->";
    foreach (['naoconformidades_ocorrencia' => $OCOR, 'naoconformidades_ocorrencia_plano' => $PLANO] as $tr => $txt) {
        $x = $ler($tr);
        if (!$x) { $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito'; continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $atual = (string)($x['texto_' . $lg] ?? '');
            $novo = rtrim((string)preg_replace('/\s*<!-- ajuda-542 -->.*?<!-- \/ajuda-542 -->/s', '', $atual)) . $marca($txt[$lg]);
            if ($novo !== $atual) $d['texto_' . $lg] = $novo;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $x->getMessage(); }

// ---------------------------------------------------------------- 2. Guia
try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $onde = [];
    foreach ($doc['modulos'] as $mi => $m) foreach (($m['guias'] ?? []) as $gi => $g) $onde[(string)($g['id'] ?? '')] = [$mi, $gi];
    foreach ($TROCAS as [$id, $i, $esperado, $novo]) {
        $chave = $id . ' passo ' . ($i + 1);
        if (!isset($onde[$id])) { $rel['guia'][$chave] = 'guia não encontrado'; continue; }
        [$mi, $gi] = $onde[$id];
        $passo = $doc['modulos'][$mi]['guias'][$gi]['passos'][$i] ?? null;
        if (!$passo) { $rel['guia'][$chave] = 'passo não existe'; continue; }
        $alvo = (string)($passo['alvo'] ?? '');
        if ((string)($passo['texto']['pt'] ?? '') === $novo['texto']['pt']) { $rel['guia'][$chave] = 'já atualizado'; continue; }
        if (!str_contains($alvo, $esperado)) { $rel['guia'][$chave] = 'alvo diferente do esperado (' . $alvo . '): não mudado'; continue; }
        $doc['modulos'][$mi]['guias'][$gi]['passos'][$i] = array_merge($passo, $novo);
        $rel['guia'][$chave] = 'trocado';
    }
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 542', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 542: NC — Causas editadas no grid; ações em Ver ações (janela Ações da causa).', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
