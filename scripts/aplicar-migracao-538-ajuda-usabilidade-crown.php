<?php
declare(strict_types=1);

/*
 * Migração 538 (18/12/2026) — Ajuda, Guia e assistente com as mudanças do teste de usabilidade da Crown (lg894–lg929).
 * Pedido do usuário: "começo pelo 1" (Ajuda em PT/EN/ES, catálogo do assistente e Guia antes dos próximos itens).
 * 1. ajuda_transacoes (guniversal_dbp): acrescenta um trecho marcado <!-- ajuda-538 --> ... <!-- /ajuda-538 --> ao texto PT/EN/ES
 *    das telas que mudaram; rodar de novo troca o trecho (não duplica). A Ficha do fornecedor (homologacaofornecedores_ficha),
 *    que não tinha ajuda, ganha o texto inteiro.
 * 2. Guia do usuário: termos no assunto geral (Ocultar pendência, Por tipo de achado, Célula só leitura, Abas na janela,
 *    Nome do botão) e publicação de nova versão.
 * O catálogo do assistente (database/511_assistente_funcionalidades.php) vai no mesmo lote, pela migração 511 --atualizar.
 * Uso: php scripts\aplicar-migracao-538-ajuda-usabilidade-crown.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '538', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => [], 'guia' => []];
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];

// ---------------------------------------------------------------- textos (trechos acrescentados)
$GRIDS = $L(
    '<h6>Barra de ícones</h6><p>Os botões ficam em grupos (Operações, Associações, Avaliação, Outros). Passe o mouse sobre um ícone para ver o nome dele numa etiqueta logo abaixo. Os botões que dependem de um registro só ligam depois de clicar numa linha; nas Associações, o número no ícone mostra quantos itens a linha tem (verde com itens, cinza com 0).</p>'
    . '<h6>Célula cinza = só leitura</h6><p>Célula com fundo cinza e sem borda não pode ser alterada na linha. Célula branca com borda pode ser editada ali mesmo e é gravada no <strong>Salvar</strong>.</p>'
    . '<h6>Seta › da linha</h6><p>Mostra os itens ligados ao registro (documentos, arquivos, licenças...), com a situação (bolinha colorida) e a validade logo depois do nome.</p>'
    . '<h6>Janelas com abas</h6><p>Fichas e janelas com muito conteúdo vêm divididas em abas, para não precisar rolar a janela. A aba escolhida na Ficha do registro continua ao trocar de linha.</p>',
    '<h6>Icon bar</h6><p>Buttons are in groups (Operations, Associations, Evaluation, Others). Hover over an icon to see its name in a label right below it. Buttons that depend on a record only turn on after you click a row; in Associations, the number on the icon shows how many items the row has (green with items, grey with 0).</p>'
    . '<h6>Grey cell = read only</h6><p>A cell with a grey background and no border cannot be changed in the row. A white cell with a border can be edited right there and is stored with <strong>Save</strong>.</p>'
    . '<h6>Row arrow ›</h6><p>Shows the items linked to the record (documents, files, licenses...), with the status (colored dot) and the expiry right after the name.</p>'
    . '<h6>Windows with tabs</h6><p>Sheets and windows with a lot of content are split into tabs, so you do not need to scroll the window. The tab chosen in the Record sheet stays when you change rows.</p>',
    '<h6>Barra de íconos</h6><p>Los botones están en grupos (Operaciones, Asociaciones, Evaluación, Otros). Pase el mouse sobre un ícono para ver su nombre en una etiqueta justo debajo. Los botones que dependen de un registro solo se activan después de hacer clic en una fila; en Asociaciones, el número en el ícono muestra cuántos ítems tiene la fila (verde con ítems, gris con 0).</p>'
    . '<h6>Celda gris = solo lectura</h6><p>Una celda con fondo gris y sin borde no se puede cambiar en la fila. Una celda blanca con borde se puede editar allí mismo y se graba con <strong>Guardar</strong>.</p>'
    . '<h6>Flecha › de la fila</h6><p>Muestra los ítems vinculados al registro (documentos, archivos, licencias...), con la situación (punto de color) y el vencimiento justo después del nombre.</p>'
    . '<h6>Ventanas con pestañas</h6><p>Las fichas y ventanas con mucho contenido vienen divididas en pestañas, para no tener que desplazar la ventana. La pestaña elegida en la Ficha del registro se mantiene al cambiar de fila.</p>'
);
$PLANO = $L(
    '<h6>Resumo da IA e Ocultar</h6><p>O texto da IA fica no ícone ✦ ao lado de "Meu plano da semana": passe o mouse para ler; clique para mostrar ou esconder o texto. Para tirar do plano uma pendência que não vale (teste, já resolvida fora do sistema), clique na linha e no ícone <strong>Ocultar</strong> (olho cortado) da barra, informe o motivo e confirme: ela some do plano, de Minhas pendências, do sino e da Agenda, e volta sozinha se o prazo mudar. Para mostrar antes, o gestor ou o administrador reativa em Home › Gestão de pendências.</p>',
    '<h6>AI summary and Hide</h6><p>The AI text is on the ✦ icon next to "My plan for the week": hover to read it; click to show or hide the text. To remove from the plan a pending item that does not apply (test, already solved outside the system), click the row and the <strong>Hide</strong> icon (crossed eye) on the bar, enter the reason and confirm: it disappears from the plan, My pending items, the bell and the Calendar, and comes back by itself if the due date changes. To show it earlier, the manager or the administrator reactivates it in Home › Pending items management.</p>',
    '<h6>Resumen de la IA y Ocultar</h6><p>El texto de la IA está en el ícono ✦ junto a "Mi plan de la semana": pase el mouse para leerlo; haga clic para mostrar u ocultar el texto. Para quitar del plan un pendiente que no vale (prueba, ya resuelto fuera del sistema), haga clic en la fila y en el ícono <strong>Ocultar</strong> (ojo tachado) de la barra, informe el motivo y confirme: desaparece del plan, de Mis pendientes, de la campana y de la Agenda, y vuelve solo si cambia el plazo. Para mostrarlo antes, el gestor o el administrador lo reactiva en Inicio › Gestión de pendientes.</p>'
);
$AGENTE = $L(
    '<h6>Por tipo de achado</h6><p>Acima do grid, cada verificação aparece com a quantidade de achados, das mais graves para as mais leves. Clique numa para ver só aqueles achados; clique de novo (ou no × verde da barra) para ver todos.</p>'
    . '<h6>Aceitar com justificativa</h6><p>Clique na linha e no ícone <strong>Aceitar com justificativa</strong>. A janela mostra a verificação, o achado, a unidade e a evidência; escreva a justificativa e escolha por quanto tempo o aceite vale (3, 6 ou 12 meses). Depois desse prazo, se o problema continuar, o achado reabre.</p>',
    '<h6>By type of finding</h6><p>Above the grid, each check appears with its number of findings, from the most to the least severe. Click one to see only those findings; click it again (or the green × on the bar) to see all.</p>'
    . '<h6>Accept with justification</h6><p>Click the row and the <strong>Accept with justification</strong> icon. The window shows the check, the finding, the unit and the evidence; write the justification and choose how long the acceptance is valid (3, 6 or 12 months). After that period, if the problem persists, the finding reopens.</p>',
    '<h6>Por tipo de hallazgo</h6><p>Encima de la grilla, cada verificación aparece con la cantidad de hallazgos, de los más graves a los más leves. Haga clic en una para ver solo esos hallazgos; haga clic de nuevo (o en la × verde de la barra) para ver todos.</p>'
    . '<h6>Aceptar con justificación</h6><p>Haga clic en la fila y en el ícono <strong>Aceptar con justificación</strong>. La ventana muestra la verificación, el hallazgo, la unidad y la evidencia; escriba la justificación y elija por cuánto tiempo vale la aceptación (3, 6 o 12 meses). Después de ese plazo, si el problema continúa, el hallazgo se reabre.</p>'
);
$REQ = $L(
    '<h6>Atalhos "Mostrar:"</h6><p>Meus requisitos, Sem evidência, Não avaliados e Com divergência se combinam: cada clique liga ou desliga só aquele filtro (ex.: Meus requisitos + Não avaliados). <strong>Todos</strong> tira todos.</p>'
    . '<h6>Situação</h6><p>Clique na linha e no botão <strong>Situação</strong> (grupo Avaliação). No alto aparece uma situação só, a que vale, e de onde ela vem. Para registrar: <strong>Nova situação</strong> › Atendido? (Sim / Parcialmente / Não) › Descrição da situação › Data de Vencimento (já com +12 meses) › Observação › <strong>Salvar</strong>.</p>',
    '<h6>"Show:" shortcuts</h6><p>My requirements, No evidence, Not assessed and With divergence combine: each click turns only that filter on or off (e.g. My requirements + Not assessed). <strong>All</strong> removes them all.</p>'
    . '<h6>Status</h6><p>Click the row and the <strong>Status</strong> button (Evaluation group). At the top there is a single status, the one that applies, and where it comes from. To record it: <strong>New status</strong> › Attended? (Yes / Partially / No) › Situation description › Due Date (already +12 months) › Notes › <strong>Save</strong>.</p>',
    '<h6>Atajos "Mostrar:"</h6><p>Mis requisitos, Sin evidencia, No evaluados y Con divergencia se combinan: cada clic activa o desactiva solo ese filtro (ej.: Mis requisitos + No evaluados). <strong>Todos</strong> los quita todos.</p>'
    . '<h6>Situación</h6><p>Haga clic en la fila y en el botón <strong>Situación</strong> (grupo Evaluación). Arriba aparece una sola situación, la que vale, y de dónde viene. Para registrar: <strong>Nueva situación</strong> › ¿Atendido? (Sí / Parcialmente / No) › Descripción de la situación › Fecha de vencimiento (ya con +12 meses) › Observación › <strong>Guardar</strong>.</p>'
);
$SIT = $L(
    '<h6>Uma situação só, com abas</h6><p>No alto aparece a situação que vale (ex.: Atendido) e a origem: "definida pela avaliação do responsável" ou "calculada pelas evidências vinculadas". O painel tem abas: <strong>Resumo</strong> (Nova situação, Sugerir a situação com IA, % de atendimento, risco e a decisão quando há divergência), <strong>Como a situação foi definida</strong> (a situação calculada e a avaliação do responsável) e <strong>Itens de gestão considerados</strong>. O grid das situações registradas continua embaixo.</p>'
    . '<h6>Nova situação</h6><p>Atendido? (Sim / Parcialmente / Não), Descrição da situação (obrigatória), Data de Vencimento (já vem com +12 meses), Observação e Salvar. Se a lei não se aplica à unidade, inative o requisito em vez de avaliar.</p>',
    '<h6>A single status, with tabs</h6><p>At the top you see the status that applies (e.g. Compliant) and its origin: "set by the owner assessment" or "calculated from the linked evidence". The panel has tabs: <strong>Summary</strong> (New status, Suggest the status with AI, % of compliance, risk and the decision when there is a divergence), <strong>How the status was set</strong> (the calculated status and the owner assessment) and <strong>Management items considered</strong>. The grid of recorded statuses stays below.</p>'
    . '<h6>New status</h6><p>Attended? (Yes / Partially / No), Situation description (required), Due Date (already +12 months), Notes and Save. If the law does not apply to the unit, deactivate the requirement instead of assessing it.</p>',
    '<h6>Una sola situación, con pestañas</h6><p>Arriba aparece la situación que vale (ej.: Atendido) y el origen: "definida por la evaluación del responsable" o "calculada por las evidencias vinculadas". El panel tiene pestañas: <strong>Resumen</strong> (Nueva situación, Sugerir la situación con IA, % de cumplimiento, riesgo y la decisión cuando hay divergencia), <strong>Cómo se definió la situación</strong> (la calculada y la evaluación del responsable) e <strong>Ítems de gestión considerados</strong>. La grilla de las situaciones registradas sigue abajo.</p>'
    . '<h6>Nueva situación</h6><p>¿Atendido? (Sí / Parcialmente / No), Descripción de la situación (obligatoria), Fecha de vencimiento (ya con +12 meses), Observación y Guardar. Si la ley no se aplica a la unidad, inactive el requisito en vez de evaluarlo.</p>'
);
$LIC = $L(
    '<h6>Ficha da licença em abas</h6><p>O duplo clique na linha abre a ficha da licença em abas: Situação, Dados da licença, Validade, Renovação (protocolo, que aparece com "Em protocolo?" = Sim), Responsáveis, Risco, Arquivos e observação e Outros dados. As alterações vão para a linha e são gravadas no <strong>Salvar</strong>.</p>',
    '<h6>License sheet with tabs</h6><p>A double click on the row opens the license sheet in tabs: Status, License data, Validity, Renewal (protocol, shown when "In protocol?" = Yes), Owners, Risk, Files and notes and Other data. Changes go to the row and are stored with <strong>Save</strong>.</p>',
    '<h6>Ficha de la licencia con pestañas</h6><p>El doble clic en la fila abre la ficha de la licencia en pestañas: Situación, Datos de la licencia, Validez, Renovación (protocolo, que aparece con "¿En protocolo?" = Sí), Responsables, Riesgo, Archivos y observación y Otros datos. Los cambios van a la fila y se graban con <strong>Guardar</strong>.</p>'
);
$FORN = $L(
    '<h6>Documentos na seta ›</h6><p>A seta à esquerda da linha mostra os documentos e arquivos do fornecedor com a situação (bolinha colorida: vermelho vencido ou reprovado, amarelo a vencer ou pendente, verde aprovado) e a validade logo depois do nome. O arquivo que fica debaixo do documento não repete a situação dele.</p>',
    '<h6>Documents under the arrow ›</h6><p>The arrow on the left of the row shows the supplier documents and files with the status (colored dot: red expired or rejected, yellow expiring or pending, green approved) and the expiry right after the name. A file below a document does not repeat its status.</p>',
    '<h6>Documentos en la flecha ›</h6><p>La flecha a la izquierda de la fila muestra los documentos y archivos del proveedor con la situación (punto de color: rojo vencido o reprobado, amarillo por vencer o pendiente, verde aprobado) y el vencimiento justo después del nombre. El archivo debajo del documento no repite su situación.</p>'
);
$FICHA_TIT = $L('Ficha do fornecedor', 'Supplier sheet', 'Ficha del proveedor');
$FICHA = $L(
    '<p>A <strong>Ficha do fornecedor</strong> reúne, numa janela, a situação da homologação de um fornecedor.</p><ul>'
    . '<li><strong>No alto</strong>: unidade, nome, tipos, situação geral (quantos itens em vermelho e amarelo), faixa no ranking e % de documentos atendidos.</li>'
    . '<li><strong>Abrir documentos</strong> abre a tela de documentos do fornecedor; <strong>Imprimir ficha (PDF)</strong> gera a ficha para impressão.</li>'
    . '<li><strong>Documentos</strong> (abas por categoria): item, situação, validade, dias para vencer (negativo = vencido) e responsável, em vermelho, amarelo ou verde.</li>'
    . '<li><strong>À direita, em abas</strong>: O que falta (os itens vermelhos e amarelos), Responsáveis (pelo fornecedor, integração, usuários do fornecedor, nível de serviço) e Últimas alterações nos documentos.</li></ul>',
    '<p>The <strong>Supplier sheet</strong> gathers, in one window, the approval status of a supplier.</p><ul>'
    . '<li><strong>At the top</strong>: unit, name, types, overall status (how many red and yellow items), ranking band and % of documents met.</li>'
    . '<li><strong>Open documents</strong> opens the supplier documents screen; <strong>Print sheet (PDF)</strong> generates the sheet for printing.</li>'
    . '<li><strong>Documents</strong> (tabs by category): item, status, expiry, days to expire (negative = expired) and owner, in red, yellow or green.</li>'
    . '<li><strong>On the right, in tabs</strong>: What is missing (red and yellow items), Owners (for the supplier, onboarding, supplier users, service level) and Latest document changes.</li></ul>',
    '<p>La <strong>Ficha del proveedor</strong> reúne, en una ventana, la situación de la homologación de un proveedor.</p><ul>'
    . '<li><strong>Arriba</strong>: unidad, nombre, tipos, situación general (cuántos ítems en rojo y amarillo), franja en el ranking y % de documentos atendidos.</li>'
    . '<li><strong>Abrir documentos</strong> abre la pantalla de documentos del proveedor; <strong>Imprimir ficha (PDF)</strong> genera la ficha para imprimir.</li>'
    . '<li><strong>Documentos</strong> (pestañas por categoría): ítem, situación, vencimiento, días para vencer (negativo = vencido) y responsable, en rojo, amarillo o verde.</li>'
    . '<li><strong>A la derecha, en pestañas</strong>: Qué falta (ítems rojos y amarillos), Responsables (por el proveedor, integración, usuarios del proveedor, nivel de servicio) y Últimos cambios en los documentos.</li></ul>'
);

$TRECHOS = [
    'PORTAL_GRIDS' => $GRIDS,
    'home_plano' => $PLANO,
    'AGENTE_ISO14001' => $AGENTE,
    'AGENTE_HOMOLOGACAO' => $AGENTE,
    'REQUISITOS_LEGAIS' => $REQ,
    'MODULOLEGAL_REQUISITOSLEGAIS' => $REQ,
    'manutencaolegalrequisitoslegais_situacao' => $SIT,
    'MANUTENCAOLEGAL_LICENCAS' => $LIC,
    'HOMOLOGACAOFORNECEDOR_FORNECEDOR' => $FORN,
];

// ---------------------------------------------------------------- 1. ajuda das telas
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $ler = static function (string $tr) use ($u): ?array {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) return $l; }
        return null;
    };
    $marca = static fn(string $html): string => "\n<!-- ajuda-538 -->" . $html . "<!-- /ajuda-538 -->";
    foreach ($TRECHOS as $tr => $txt) {
        $x = $ler($tr);
        if (!$x) { $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito'; continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $atual = (string)($x['texto_' . $lg] ?? '');
            $base = (string)preg_replace('/\s*<!-- ajuda-538 -->.*?<!-- \/ajuda-538 -->/s', '', $atual);
            $novo = rtrim($base) . $marca($txt[$lg]);
            if ($novo !== $atual) $d['texto_' . $lg] = $novo;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado (' . implode(', ', array_map(static fn($k) => substr($k, 6), array_keys($d))) . ')' : 'trecho acrescentado (' . implode(', ', array_map(static fn($k) => substr($k, 6), array_keys($d))) . ')') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
    // Ficha do fornecedor: texto inteiro
    $tr = 'homologacaofornecedores_ficha'; $x = $ler($tr); $d = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        if ((string)($x['texto_' . $lg] ?? '') !== $FICHA[$lg]) $d['texto_' . $lg] = $FICHA[$lg];
        if ((string)($x['titulo_' . $lg] ?? '') !== $FICHA_TIT[$lg]) $d['titulo_' . $lg] = $FICHA_TIT[$lg];
    }
    if (!$x) { $rel['ajuda'][$tr] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); }
    else { $rel['ajuda'][$tr] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada'; if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d + ['ativo' => 1]); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $x->getMessage(); }

// ---------------------------------------------------------------- 2. Guia do usuário (termos no assunto geral)
$TERMOS = [
    ['termo' => $L('Ocultar pendência', 'Hide pending item', 'Ocultar pendiente'),
     'texto' => $L('Em Meu plano da semana, a linha selecionada + ícone Ocultar + motivo tira a pendência do plano, de Minhas pendências, do sino e da Agenda; volta se o prazo mudar. O gestor reativa em Gestão de pendências.',
         'In My plan for the week, the selected row + Hide icon + reason removes the pending item from the plan, My pending items, the bell and the Calendar; it comes back if the due date changes. The manager reactivates it in Pending items management.',
         'En Mi plan de la semana, la fila seleccionada + ícono Ocultar + motivo quita el pendiente del plan, de Mis pendientes, de la campana y de la Agenda; vuelve si cambia el plazo. El gestor lo reactiva en Gestión de pendientes.')],
    ['termo' => $L('Por tipo de achado', 'By type of finding', 'Por tipo de hallazgo'),
     'texto' => $L('Nos agentes auditores (ISO 14001 e Homologação), etiquetas acima do grid com cada verificação e a quantidade de achados; o clique filtra o grid.',
         'In the audit agents (ISO 14001 and Supplier approval), labels above the grid with each check and its number of findings; a click filters the grid.',
         'En los agentes auditores (ISO 14001 y Homologación), etiquetas encima de la grilla con cada verificación y la cantidad de hallazgos; el clic filtra la grilla.')],
    ['termo' => $L('Célula só leitura', 'Read-only cell', 'Celda solo lectura'),
     'texto' => $L('Nos grids, célula com fundo cinza e sem borda não pode ser alterada na linha; a branca com borda pode (grava no Salvar).',
         'In grids, a cell with a grey background and no border cannot be changed in the row; a white one with a border can (stored with Save).',
         'En las grillas, la celda con fondo gris y sin borde no se puede cambiar en la fila; la blanca con borde sí (se graba con Guardar).')],
    ['termo' => $L('Abas na janela', 'Tabs in the window', 'Pestañas en la ventana'),
     'texto' => $L('Fichas e janelas com muito conteúdo vêm divididas em abas (ex.: ficha da licença, Situação do requisito, Ficha do fornecedor), sem precisar rolar.',
         'Sheets and windows with a lot of content are split into tabs (e.g. license sheet, requirement Status, Supplier sheet), with no need to scroll.',
         'Las fichas y ventanas con mucho contenido vienen divididas en pestañas (ej.: ficha de la licencia, Situación del requisito, Ficha del proveedor), sin necesidad de desplazar.')],
    ['termo' => $L('Nome do botão', 'Button name', 'Nombre del botón'),
     'texto' => $L('Nas barras de ícones, o nome de cada botão aparece numa etiqueta logo abaixo dele ao passar o mouse (ou ao chegar nele pelo teclado).',
         'In icon bars, the name of each button appears in a label right below it when you hover (or reach it with the keyboard).',
         'En las barras de íconos, el nombre de cada botón aparece en una etiqueta justo debajo al pasar el mouse (o al llegar con el teclado).')],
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
    $alvo = null;
    foreach (['portal', 'geral', 'inicio', 'primeiros_passos', 'primeiros-passos', 'comecar', 'home', 'navegacao'] as $id) foreach ($doc['modulos'] as $i => $m) if ($alvo === null && strtolower($m['id']) === $id) $alvo = $i;
    if ($alvo === null) foreach ($doc['modulos'] as $i => $m) if ($alvo === null && !empty($m['ativo'])) $alvo = $i;
    if ($alvo === null) throw new RuntimeException('nenhum assunto ativo no Guia');
    $rel['guia']['assunto'] = $doc['modulos'][$alvo]['id'] . ' (' . ($doc['modulos'][$alvo]['nome']['pt'] ?? '') . ')';
    $existentes = array_map(static fn($t) => mb_strtolower((string)($t['termo']['pt'] ?? '')), $doc['modulos'][$alvo]['termos']);
    $incl = []; $fora = [];
    foreach ($TERMOS as $t) {
        $k = array_search(mb_strtolower($t['termo']['pt']), $existentes, true);
        if ($k !== false) { $doc['modulos'][$alvo]['termos'][$k] = $t; continue; }
        if (count($doc['modulos'][$alvo]['termos']) >= 60) { $fora[] = $t['termo']['pt']; continue; }
        $doc['modulos'][$alvo]['termos'][] = $t; $incl[] = $t['termo']['pt'];
    }
    $rel['guia']['termos_novos'] = $incl; if ($fora) $rel['guia']['ficaram_de_fora'] = $fora;
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 538', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 538: ajuda das mudanças do teste de usabilidade da Crown.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
