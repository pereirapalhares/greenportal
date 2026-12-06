<?php
declare(strict_types=1);
// Migração 443 — Ajudas do visualizador, entrega 7: OCR das páginas escaneadas e comparação de revisões (entrega 6, ainda sem
// ajuda), sumário e links do PDF, busca nos comentários, confirmação de leitura e o texto da norma no visualizador único;
// Configurações › Visualizador (as duas chaves da leitura) e a tela nova Confirmações de leitura (LEITURA_DOCUMENTOS).
// Parte do texto da 442.

$base = require __DIR__ . '/442_ajuda_visualizador.php';
$vis = $base['telas']['VISUALIZADOR'];
$set = $base['telas']['SETUP_VISUALIZADOR'];
$extraVis = [
    'pt' => '<li><strong>Páginas escaneadas (OCR)</strong>: o servidor lê o texto das páginas que são só imagem. Enquanto lê, aparece "Lendo o texto das páginas escaneadas"; a busca já encontra o que foi lido e o destaque cai sobre o texto da imagem.</li>'
        . '<li><strong>Comparar com outra revisão</strong> (<i class="bi bi-layout-split"></i>): escolha outro arquivo do mesmo registro (a revisão anterior aparece marcada). <em>Lado a lado</em> alinha as páginas pelo texto; <em>Sobrepor</em> mostra a diferença de desenho (azul = só no aberto, vermelho = só no comparado); <em>Diferenças</em> lista o que mudou página a página.</li>'
        . '<li><strong>Sumário</strong> (<i class="bi bi-list-nested"></i>): aparece quando o PDF tem marcadores. Clique num item para ir à página. Os <strong>links do PDF</strong> também funcionam: o link interno leva à página de destino e o externo abre numa aba nova.</li>'
        . '<li><strong>Buscar nos comentários</strong>: no painel de comentários, digite parte do texto, do nome do autor ou do responsável, do tipo ou das respostas. A lista e as marcações na página mostram só o que combina.</li>'
        . '<li><strong>Confirmação de leitura</strong> (<i class="bi bi-person-check"></i>): quem tem a permissão pede a leitura desta revisão a pessoas (uma a uma, por perfil ou por grupo, com prazo opcional). Cada pessoa vê a faixa <em>Leitura solicitada</em>, percorre o documento e, na última página, clica em <em>Li e entendi</em>. O quadro mostra quem leu (data, hora e páginas percorridas) e quem falta, e exporta a lista em CSV. O pedido aparece em Minhas pendências; nenhum e-mail é enviado.</li>'
        . '<li><strong>Texto da norma</strong>: o ícone de PDF do código da legislação abre a norma neste visualizador, com busca, sumário, comentários e cópia controlada.</li>',
    'en' => '<li><strong>Scanned pages (OCR)</strong>: the server reads the text of image-only pages. While it reads, "Reading the scanned pages" shows; search already finds what was read and the highlight lands on the image text.</li>'
        . '<li><strong>Compare with another revision</strong> (<i class="bi bi-layout-split"></i>): pick another file of the same record (the previous revision is marked). <em>Side by side</em> aligns pages by text; <em>Overlay</em> shows drawing differences (blue = only in the open one, red = only in the compared one); <em>Differences</em> lists what changed page by page.</li>'
        . '<li><strong>Outline</strong> (<i class="bi bi-list-nested"></i>): shows up when the PDF has bookmarks. Click an item to go to its page. <strong>PDF links</strong> also work: an internal link goes to its target page and an external one opens in a new tab.</li>'
        . '<li><strong>Search the comments</strong>: in the comments panel, type part of the text, the author or assignee name, the type or the replies. The list and the markups on the page show only what matches.</li>'
        . '<li><strong>Read confirmation</strong> (<i class="bi bi-person-check"></i>): whoever has the permission requests that people read this revision (one by one, by profile or by group, with an optional due date). Each person sees the <em>Reading requested</em> bar, goes through the document and, on the last page, clicks <em>I have read and understood</em>. The panel shows who has read (date, time and pages viewed) and who is missing, and exports the list as CSV. The request shows up in My pending items; no e-mail is sent.</li>'
        . '<li><strong>Text of the standard</strong>: the PDF icon of the legislation code opens the standard in this viewer, with search, outline, comments and controlled copy.</li>',
    'es' => '<li><strong>Páginas escaneadas (OCR)</strong>: el servidor lee el texto de las páginas que son solo imagen. Mientras lee, aparece "Leyendo las páginas escaneadas"; la búsqueda ya encuentra lo leído y el resaltado cae sobre el texto de la imagen.</li>'
        . '<li><strong>Comparar con otra revisión</strong> (<i class="bi bi-layout-split"></i>): elija otro archivo del mismo registro (la revisión anterior aparece marcada). <em>Lado a lado</em> alinea las páginas por el texto; <em>Superponer</em> muestra la diferencia de dibujo (azul = solo en el abierto, rojo = solo en el comparado); <em>Diferencias</em> lista lo que cambió página por página.</li>'
        . '<li><strong>Índice</strong> (<i class="bi bi-list-nested"></i>): aparece cuando el PDF tiene marcadores. Haga clic en un elemento para ir a la página. Los <strong>enlaces del PDF</strong> también funcionan: el interno lleva a la página de destino y el externo se abre en una pestaña nueva.</li>'
        . '<li><strong>Buscar en los comentarios</strong>: en el panel de comentarios, escriba parte del texto, del nombre del autor o del responsable, del tipo o de las respuestas. La lista y las marcaciones en la página muestran solo lo que coincide.</li>'
        . '<li><strong>Confirmación de lectura</strong> (<i class="bi bi-person-check"></i>): quien tiene el permiso pide la lectura de esta revisión a personas (una a una, por perfil o por grupo, con plazo opcional). Cada persona ve la franja <em>Lectura solicitada</em>, recorre el documento y, en la última página, hace clic en <em>Leí y entendí</em>. El panel muestra quién leyó (fecha, hora y páginas recorridas) y quién falta, y exporta la lista en CSV. El pedido aparece en Mis pendientes; no se envía ningún correo.</li>'
        . '<li><strong>Texto de la norma</strong>: el ícono de PDF del código de la legislación abre la norma en este visualizador, con búsqueda, índice, comentarios y copia controlada.</li>',
];
$ancora = ['pt' => '<li><strong>Copiar link', 'en' => '<li><strong>Copy link', 'es' => '<li><strong>Copiar enlace'];
$extraSet = [
    'pt' => '<li><strong>Confirmar leitura só depois da última página</strong> (aba Geral, ligado por padrão): o botão <em>Li e entendi</em> só libera quando a pessoa chega ao fim do documento.</li>'
        . '<li><strong>Nova versão no Controle pede a leitura</strong> (aba Geral, desligado por padrão): quando um documento do Controle ganha nova versão com "Notificar alteração", quem é avisado também recebe o pedido de leitura do arquivo novo.</li>',
    'en' => '<li><strong>Confirm reading only after the last page</strong> (General tab, on by default): the <em>I have read and understood</em> button only unlocks when the person reaches the end of the document.</li>'
        . '<li><strong>A new version in Document control requests reading</strong> (General tab, off by default): when a Document control document gets a new version with "Notify change", whoever is notified also gets the reading request for the new file.</li>',
    'es' => '<li><strong>Confirmar lectura solo después de la última página</strong> (pestaña General, activado por defecto): el botón <em>Leí y entendí</em> solo se habilita cuando la persona llega al final del documento.</li>'
        . '<li><strong>Nueva versión en el Control pide la lectura</strong> (pestaña General, desactivado por defecto): cuando un documento del Control recibe nueva versión con "Notificar cambio", quien es avisado también recibe el pedido de lectura del archivo nuevo.</li>',
];
$ancoraSet = ['pt' => '<li><strong>Vale para</strong>', 'en' => '<li><strong>Applies to</strong>', 'es' => '<li><strong>Vale para</strong>'];
foreach (['pt', 'en', 'es'] as $lg) {
    $p = strpos($vis[$lg], $ancora[$lg]);
    $vis[$lg] = $p === false ? $vis[$lg] . '<ul>' . $extraVis[$lg] . '</ul>' : substr($vis[$lg], 0, $p) . $extraVis[$lg] . substr($vis[$lg], $p);
    $p = strpos($set[$lg], $ancoraSet[$lg]);
    $set[$lg] = $p === false ? $set[$lg] . '<ul>' . $extraSet[$lg] . '</ul>' : substr($set[$lg], 0, $p) . $extraSet[$lg] . substr($set[$lg], $p);
}
$leitura = [
    'titulo' => ['pt' => 'Confirmações de leitura', 'en' => 'Read confirmations', 'es' => 'Confirmaciones de lectura'],
    'pt' => '<p>Acompanha as leituras de documentos pedidas pelo visualizador: quem deve ler cada revisão, quem já leu e quem está atrasado. É a evidência de que a equipe conhece a versão vigente de procedimentos e instruções.</p>'
        . '<ul><li><strong>Para eu ler</strong>: leituras pedidas a você e ainda não confirmadas. Clique na linha, percorra o documento até a última página e clique em <em>Li e entendi</em> na faixa do alto.</li>'
        . '<li><strong>Já li</strong>: o que você confirmou, com data e hora.</li>'
        . '<li><strong>Pedidas por mim</strong> e <strong>Todas</strong> (com a permissão Visualizar): quem leu e quem falta. Marque <em>Agrupar por documento</em> para ver quantos leram, quantos faltam e os atrasados de cada revisão.</li>'
        . '<li><strong>Exportar CSV</strong>: baixa o que está na tela, com data da leitura, páginas percorridas e o SHA-1 do arquivo lido.</li></ul>'
        . '<p><strong>Como pedir a leitura</strong>: abra o documento, clique em <i class="bi bi-person-check"></i> e em <em>Pedir leitura</em>. Escolha as pessoas (uma a uma, todo um perfil ou todo um grupo) e, se quiser, um prazo. O pedido vale para aquele arquivo (aquela revisão) e aparece em Minhas pendências de cada pessoa; nenhum e-mail é enviado. Pedido pendente pode ser cancelado, com motivo.</p>'
        . '<p><strong>Permissões</strong> (Segurança › Permissões › Confirmações de leitura): Visualizar = ver todas as leituras; Incluir = pedir leitura; Excluir = cancelar pedidos de outras pessoas. Todos confirmam as próprias leituras.</p>',
    'en' => '<p>Follows the document readings requested through the viewer: who must read each revision, who has read it and who is overdue. It is the evidence that the team knows the current version of procedures and instructions.</p>'
        . '<ul><li><strong>For me to read</strong>: readings requested from you and not yet confirmed. Click the row, go through the document to the last page and click <em>I have read and understood</em> in the bar at the top.</li>'
        . '<li><strong>Already read</strong>: what you confirmed, with date and time.</li>'
        . '<li><strong>Requested by me</strong> and <strong>All</strong> (with the View permission): who has read and who is missing. Tick <em>Group by document</em> to see how many have read, how many are missing and the overdue ones for each revision.</li>'
        . '<li><strong>Export CSV</strong>: downloads what is on screen, with the reading date, pages viewed and the SHA-1 of the file read.</li></ul>'
        . '<p><strong>How to request a reading</strong>: open the document, click <i class="bi bi-person-check"></i> and <em>Request reading</em>. Pick the people (one by one, a whole profile or a whole group) and, if you wish, a due date. The request applies to that file (that revision) and shows up in each person\'s My pending items; no e-mail is sent. A pending request can be cancelled, with a reason.</p>'
        . '<p><strong>Permissions</strong> (Security › Permissions › Read confirmations): View = see all readings; Add = request reading; Delete = cancel other people\'s requests. Everyone confirms their own readings.</p>',
    'es' => '<p>Sigue las lecturas de documentos pedidas por el visualizador: quién debe leer cada revisión, quién ya leyó y quién está atrasado. Es la evidencia de que el equipo conoce la versión vigente de procedimientos e instrucciones.</p>'
        . '<ul><li><strong>Para que yo lea</strong>: lecturas pedidas a usted y aún no confirmadas. Haga clic en la fila, recorra el documento hasta la última página y haga clic en <em>Leí y entendí</em> en la franja de arriba.</li>'
        . '<li><strong>Ya leí</strong>: lo que usted confirmó, con fecha y hora.</li>'
        . '<li><strong>Pedidas por mí</strong> y <strong>Todas</strong> (con el permiso Visualizar): quién leyó y quién falta. Marque <em>Agrupar por documento</em> para ver cuántos leyeron, cuántos faltan y los atrasados de cada revisión.</li>'
        . '<li><strong>Exportar CSV</strong>: descarga lo que está en pantalla, con la fecha de lectura, las páginas recorridas y el SHA-1 del archivo leído.</li></ul>'
        . '<p><strong>Cómo pedir la lectura</strong>: abra el documento, haga clic en <i class="bi bi-person-check"></i> y en <em>Pedir lectura</em>. Elija las personas (una a una, todo un perfil o todo un grupo) y, si quiere, un plazo. El pedido vale para ese archivo (esa revisión) y aparece en Mis pendientes de cada persona; no se envía ningún correo. El pedido pendiente puede cancelarse, con motivo.</p>'
        . '<p><strong>Permisos</strong> (Seguridad › Permisos › Confirmaciones de lectura): Visualizar = ver todas las lecturas; Incluir = pedir lectura; Excluir = cancelar pedidos de otras personas. Todos confirman sus propias lecturas.</p>',
];
return ['marca' => 'ajuda-443-leitura', 'telas' => ['VISUALIZADOR' => $vis, 'SETUP_VISUALIZADOR' => $set, 'LEITURA_DOCUMENTOS' => $leitura]];
