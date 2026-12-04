<?php
declare(strict_types=1);
// Migração 439 — Ajudas: tela Comentários dos documentos (COMENTARIOS_DOCUMENTOS) e o visualizador (VISUALIZADOR), que passa a
// explicar também os comentários e marcações. Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.

$visPt = '<p>O visualizador abre os documentos do sistema <strong>sem baixar o arquivo inteiro</strong>: mesmo um PDF de 1.000 páginas abre na hora e só as páginas que você está vendo são carregadas.</p><ul>'
    . '<li><strong>Páginas</strong>: role, use as setas ou digite o número da página e tecle Enter. <strong>Miniaturas</strong> (botão à esquerda) mostram as páginas pequenas.</li>'
    . '<li><strong>Zoom</strong>: aumentar, diminuir, ajustar à largura ou página inteira. <strong>Girar</strong> muda só a tela.</li>'
    . '<li><strong>Buscar no documento</strong> (Ctrl+F): mostra o total de ocorrências e a lista das páginas com um trecho. Não diferencia maiúsculas nem acentos.</li>'
    . '<li><strong>Comentar e marcar</strong>: abre a barra de ferramentas — nota (alfinete), destaque, retângulo, elipse, linha, seta, polígono (clique em cada canto e duplo clique para terminar), nuvem de revisão e mão livre, com a cor escolhida. Depois de desenhar, escreva o comentário, o tipo (comentário, correção, dúvida, sugestão, de acordo) e, se quiser, o <strong>responsável e o prazo</strong>: o comentário passa a aparecer em <em>Minhas pendências</em> do responsável. Marque <em>Só eu</em> para um comentário privado. Esc cancela.</li>'
    . '<li><strong>Comentários</strong> (botão com o número de abertos): lista lateral com respostas, Resolver, Reabrir, Editar e Cancelar comentário. Clique num comentário para ir até ele; clique numa marcação na página para ver o comentário. O documento nunca é alterado: as marcações ficam numa camada à parte e nada é apagado (cancelados ficam no histórico).</li>'
    . '<li><strong>Copiar link desta página</strong>, <strong>Baixar</strong> e <strong>Imprimir</strong> (com a permissão <em>Baixar/imprimir arquivos</em>), faixa amarela de <strong>revisão não vigente</strong> e <strong>Abrir no visualizador anterior</strong>.</li></ul>'
    . '<p>Quem pode comentar, resolver comentários de outras pessoas e ver os comentários da equipe é definido em Segurança › Permissões, na transação <em>Comentários dos documentos</em>.</p>';
$visEn = '<p>The viewer opens system documents <strong>without downloading the whole file</strong>: even a 1,000-page PDF opens right away and only the pages you are looking at are loaded.</p><ul>'
    . '<li><strong>Pages</strong>: scroll, use the arrows or type a page number and press Enter. <strong>Thumbnails</strong> (button on the left) show small pages.</li>'
    . '<li><strong>Zoom</strong>: in, out, fit width or whole page. <strong>Rotate</strong> changes only the screen.</li>'
    . '<li><strong>Search the document</strong> (Ctrl+F): shows the total number of matches and the list of pages with an excerpt. It ignores case and accents.</li>'
    . '<li><strong>Comment and mark up</strong>: opens the toolbar — note (pin), highlight, rectangle, ellipse, line, arrow, polygon (click each corner and double-click to finish), revision cloud and freehand, in the chosen color. After drawing, write the comment, its type (comment, correction, question, suggestion, agreed) and, if you wish, the <strong>person and due date</strong>: the comment then shows in that person\'s <em>My pending items</em>. Tick <em>Only me</em> for a private comment. Esc cancels.</li>'
    . '<li><strong>Comments</strong> (button with the number of open ones): side list with replies, Resolve, Reopen, Edit and Cancel comment. Click a comment to go to it; click a markup on the page to see its comment. The document is never changed: markups are a separate layer and nothing is deleted (cancelled ones stay in the history).</li>'
    . '<li><strong>Copy link to this page</strong>, <strong>Download</strong> and <strong>Print</strong> (with the <em>Download/print files</em> permission), yellow bar for a <strong>revision that is no longer current</strong> and <strong>Open in the previous viewer</strong>.</li></ul>'
    . '<p>Who can comment, resolve other people\'s comments and see the team\'s comments is set in Security › Permissions, in the <em>Document comments</em> transaction.</p>';
$visEs = '<p>El visualizador abre los documentos del sistema <strong>sin descargar el archivo entero</strong>: incluso un PDF de 1.000 páginas abre al instante y solo se cargan las páginas que usted está viendo.</p><ul>'
    . '<li><strong>Páginas</strong>: desplácese, use las flechas o escriba el número de la página y pulse Enter. Las <strong>miniaturas</strong> (botón a la izquierda) muestran las páginas pequeñas.</li>'
    . '<li><strong>Zoom</strong>: aumentar, reducir, ajustar al ancho o página entera. <strong>Girar</strong> cambia solo la pantalla.</li>'
    . '<li><strong>Buscar en el documento</strong> (Ctrl+F): muestra el total de coincidencias y la lista de páginas con un fragmento. No distingue mayúsculas ni acentos.</li>'
    . '<li><strong>Comentar y marcar</strong>: abre la barra de herramientas — nota (alfiler), resaltado, rectángulo, elipse, línea, flecha, polígono (haga clic en cada esquina y doble clic para terminar), nube de revisión y mano alzada, en el color elegido. Después de dibujar, escriba el comentario, el tipo (comentario, corrección, duda, sugerencia, de acuerdo) y, si quiere, el <strong>responsable y el plazo</strong>: el comentario pasa a aparecer en <em>Mis pendientes</em> del responsable. Marque <em>Solo yo</em> para un comentario privado. Esc cancela.</li>'
    . '<li><strong>Comentarios</strong> (botón con el número de abiertos): lista lateral con respuestas, Resolver, Reabrir, Editar y Cancelar comentario. Haga clic en un comentario para ir a él; haga clic en una marcación de la página para ver su comentario. El documento nunca se modifica: las marcaciones quedan en una capa aparte y nada se borra (los cancelados quedan en el historial).</li>'
    . '<li><strong>Copiar enlace de esta página</strong>, <strong>Descargar</strong> e <strong>Imprimir</strong> (con el permiso <em>Descargar/imprimir archivos</em>), franja amarilla de <strong>revisión no vigente</strong> y <strong>Abrir en el visualizador anterior</strong>.</li></ul>'
    . '<p>Quién puede comentar, resolver comentarios de otras personas y ver los comentarios del equipo se define en Seguridad › Permisos, en la transacción <em>Comentarios de los documentos</em>.</p>';

return [
    'marca' => 'ajuda-439-comentarios',
    'telas' => [
        'VISUALIZADOR' => [
            'titulo' => ['pt' => 'Visualizador de documentos', 'en' => 'Document viewer', 'es' => 'Visualizador de documentos'],
            'pt' => $visPt, 'en' => $visEn, 'es' => $visEs,
        ],
        'COMENTARIOS_DOCUMENTOS' => [
            'titulo' => ['pt' => 'Comentários dos documentos', 'en' => 'Document comments', 'es' => 'Comentarios de los documentos'],
            'pt' => '<p>Reúne os <strong>comentários e marcações</strong> feitos nos documentos pelo visualizador.</p><ul>'
                . '<li><strong>Comigo, em aberto</strong>: comentários em que você é o responsável e que ainda não foram resolvidos (os mesmos de <em>Minhas pendências</em>).</li>'
                . '<li><strong>Criados por mim</strong>: tudo o que você comentou, inclusive resolvidos e cancelados.</li>'
                . '<li><strong>Todos em aberto</strong>: comentários de equipe ainda abertos (só para quem tem <em>Visualizar</em> nesta transação).</li>'
                . '<li><strong>Resolvidos</strong>: resolvidos que você criou ou que eram seus.</li>'
                . '<li>Clique numa linha para abrir o documento no visualizador, já na página e no comentário. Prazo vencido aparece em vermelho.</li></ul>'
                . '<p><strong>Permissões desta transação</strong> (Segurança › Permissões): <em>Visualizar</em> = ver os comentários da equipe; <em>Incluir</em> = comentar e marcar documentos; <em>Editar</em> = resolver ou reabrir comentários de outras pessoas; <em>Excluir</em> = cancelar comentários de outras pessoas (com motivo). O autor sempre resolve, edita e cancela os próprios, e o responsável resolve os que são dele.</p>',
            'en' => '<p>Gathers the <strong>comments and markups</strong> made on documents in the viewer.</p><ul>'
                . '<li><strong>Assigned to me, open</strong>: comments assigned to you that are not resolved yet (the same as in <em>My pending items</em>).</li>'
                . '<li><strong>Created by me</strong>: everything you commented, including resolved and cancelled ones.</li>'
                . '<li><strong>All open</strong>: team comments still open (only for profiles with <em>View</em> in this transaction).</li>'
                . '<li><strong>Resolved</strong>: resolved comments you created or that were assigned to you.</li>'
                . '<li>Click a row to open the document in the viewer, on the comment\'s page. Overdue dates are shown in red.</li></ul>'
                . '<p><strong>Permissions of this transaction</strong> (Security › Permissions): <em>View</em> = see the team\'s comments; <em>Add</em> = comment and mark up documents; <em>Edit</em> = resolve or reopen other people\'s comments; <em>Delete</em> = cancel other people\'s comments (with a reason). Authors can always resolve, edit and cancel their own, and the assigned person resolves theirs.</p>',
            'es' => '<p>Reúne los <strong>comentarios y marcaciones</strong> hechos en los documentos en el visualizador.</p><ul>'
                . '<li><strong>Conmigo, abiertos</strong>: comentarios en los que usted es el responsable y que aún no se resolvieron (los mismos de <em>Mis pendientes</em>).</li>'
                . '<li><strong>Creados por mí</strong>: todo lo que usted comentó, incluso resueltos y cancelados.</li>'
                . '<li><strong>Todos abiertos</strong>: comentarios de equipo aún abiertos (solo para quien tiene <em>Visualizar</em> en esta transacción).</li>'
                . '<li><strong>Resueltos</strong>: resueltos que usted creó o que eran suyos.</li>'
                . '<li>Haga clic en una línea para abrir el documento en el visualizador, en la página del comentario. El plazo vencido aparece en rojo.</li></ul>'
                . '<p><strong>Permisos de esta transacción</strong> (Seguridad › Permisos): <em>Visualizar</em> = ver los comentarios del equipo; <em>Incluir</em> = comentar y marcar documentos; <em>Editar</em> = resolver o reabrir comentarios de otras personas; <em>Excluir</em> = cancelar comentarios de otras personas (con motivo). El autor siempre resuelve, edita y cancela los suyos, y el responsable resuelve los que son de él.</p>',
        ],
    ],
];
