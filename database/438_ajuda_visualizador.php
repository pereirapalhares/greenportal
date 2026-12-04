<?php
declare(strict_types=1);
// Migração 438 — Ajuda do visualizador único (transação VISUALIZADOR), 04/12/2026: aparece no botão ? do próprio visualizador
// (principal/visualizador.php → api/ajuda.php?action=transacao&chaves=VISUALIZADOR). Só as marcas aceitas pela Ajuda.

return [
    'marca' => 'ajuda-438-visualizador',
    'telas' => [
        'VISUALIZADOR' => [
            'titulo' => ['pt' => 'Visualizador de documentos', 'en' => 'Document viewer', 'es' => 'Visualizador de documentos'],
            'pt' => '<p>O visualizador abre os documentos do sistema <strong>sem baixar o arquivo inteiro</strong>: mesmo um PDF de 1.000 páginas abre na hora e só as páginas que você está vendo são carregadas.</p><ul>'
                . '<li><strong>Páginas</strong>: role normalmente, use as setas ou digite o número da página e tecle Enter para ir direto a ela.</li>'
                . '<li><strong>Miniaturas</strong> (botão à esquerda): mostra as páginas em tamanho pequeno; clique numa delas para ir até lá.</li>'
                . '<li><strong>Zoom</strong>: aumentar, diminuir, <em>ajustar à largura</em> ou <em>página inteira</em>. <strong>Girar</strong> muda só a tela, nunca o arquivo.</li>'
                . '<li><strong>Buscar no documento</strong> (ou Ctrl+F): digite a palavra e tecle Enter. Aparecem o total de ocorrências e a lista das páginas com um trecho; clique num resultado para ir até ele. Enter vai para a próxima ocorrência e Shift+Enter volta. A busca não diferencia maiúsculas nem acentos.</li>'
                . '<li>Na primeira vez que um documento grande é aberto, o servidor o prepara para a busca rápida (aviso na parte de cima). Enquanto isso, a busca é feita página a página e pode ser cancelada.</li>'
                . '<li><strong>Copiar link desta página</strong>: copia um endereço que abre o documento na página atual (quem abrir precisa ter permissão para ver o registro).</li>'
                . '<li><strong>Baixar</strong> e <strong>Imprimir</strong> só aparecem para quem tem a permissão <em>Baixar/imprimir arquivos</em> no perfil (ou para quem enviou o arquivo).</li>'
                . '<li>Uma faixa amarela avisa quando a revisão aberta <strong>não é mais a vigente</strong>.</li>'
                . '<li><strong>Abrir no visualizador anterior</strong>: volta a abrir o arquivo no visualizador antigo, se precisar.</li></ul>',
            'en' => '<p>The viewer opens system documents <strong>without downloading the whole file</strong>: even a 1,000-page PDF opens right away and only the pages you are looking at are loaded.</p><ul>'
                . '<li><strong>Pages</strong>: scroll normally, use the arrows or type a page number and press Enter to go straight to it.</li>'
                . '<li><strong>Thumbnails</strong> (button on the left): shows small pages; click one to go there.</li>'
                . '<li><strong>Zoom</strong>: in, out, <em>fit width</em> or <em>whole page</em>. <strong>Rotate</strong> changes only the screen, never the file.</li>'
                . '<li><strong>Search the document</strong> (or Ctrl+F): type the word and press Enter. The total number of matches and the list of pages with an excerpt appear; click a result to go to it. Enter goes to the next match and Shift+Enter goes back. Search ignores case and accents.</li>'
                . '<li>The first time a large document is opened, the server prepares it for fast search (notice at the top). Meanwhile, the search runs page by page and can be cancelled.</li>'
                . '<li><strong>Copy link to this page</strong>: copies an address that opens the document on the current page (whoever opens it must be allowed to see the record).</li>'
                . '<li><strong>Download</strong> and <strong>Print</strong> are shown only to profiles with the <em>Download/print files</em> permission (or to whoever uploaded the file).</li>'
                . '<li>A yellow bar warns when the open revision is <strong>no longer current</strong>.</li>'
                . '<li><strong>Open in the previous viewer</strong>: opens the file in the old viewer, if needed.</li></ul>',
            'es' => '<p>El visualizador abre los documentos del sistema <strong>sin descargar el archivo entero</strong>: incluso un PDF de 1.000 páginas abre al instante y solo se cargan las páginas que usted está viendo.</p><ul>'
                . '<li><strong>Páginas</strong>: desplácese normalmente, use las flechas o escriba el número de la página y pulse Enter para ir directo a ella.</li>'
                . '<li><strong>Miniaturas</strong> (botón a la izquierda): muestra las páginas en tamaño pequeño; haga clic en una para ir allí.</li>'
                . '<li><strong>Zoom</strong>: aumentar, reducir, <em>ajustar al ancho</em> o <em>página entera</em>. <strong>Girar</strong> cambia solo la pantalla, nunca el archivo.</li>'
                . '<li><strong>Buscar en el documento</strong> (o Ctrl+F): escriba la palabra y pulse Enter. Aparecen el total de coincidencias y la lista de páginas con un fragmento; haga clic en un resultado para ir a él. Enter va a la siguiente coincidencia y Shift+Enter vuelve. La búsqueda no distingue mayúsculas ni acentos.</li>'
                . '<li>La primera vez que se abre un documento grande, el servidor lo prepara para la búsqueda rápida (aviso en la parte superior). Mientras tanto, la búsqueda se hace página por página y puede cancelarse.</li>'
                . '<li><strong>Copiar enlace de esta página</strong>: copia una dirección que abre el documento en la página actual (quien la abra debe tener permiso para ver el registro).</li>'
                . '<li><strong>Descargar</strong> e <strong>Imprimir</strong> solo aparecen para quien tiene el permiso <em>Descargar/imprimir archivos</em> en el perfil (o para quien envió el archivo).</li>'
                . '<li>Una franja amarilla avisa cuando la revisión abierta <strong>ya no es la vigente</strong>.</li>'
                . '<li><strong>Abrir en el visualizador anterior</strong>: vuelve a abrir el archivo en el visualizador antiguo, si lo necesita.</li></ul>',
        ],
    ],
];
