<?php
declare(strict_types=1);
// Migração 440 — Ajudas: Configurações › Visualizador (SETUP_VISUALIZADOR, nova) e o visualizador (VISUALIZADOR), que passa a
// explicar também os carimbos e a marca d'água. Parte do texto da 439 e acrescenta um item. Só p, ul/ol/li, strong/b, em/i e a.

$base = require __DIR__ . '/439_ajuda_comentarios.php';
$vis = $base['telas']['VISUALIZADOR'];
$extra = [
    'pt' => '<li><strong>Carimbo</strong> (na barra de marcação, quando a empresa tem carimbos para o seu perfil e o tipo do documento): escolha o carimbo — por exemplo Aprovado, Reprovado, Cópia controlada — e clique no lugar da página. Usuário, data, hora e os demais campos são preenchidos sozinhos; se o carimbo pedir um campo (ex.: Nº da RNC), preencha antes de aplicar. Depois de aplicado o carimbo <strong>não pode ser alterado</strong>, só cancelado, com motivo, e aparece na lista de comentários.</li>'
        . '<li><strong>Marca d\'água</strong>: quando a empresa ou a unidade configura, um texto (por exemplo seu nome, a data e "Cópia não controlada") aparece por cima das páginas, sem atrapalhar o uso.</li>',
    'en' => '<li><strong>Stamp</strong> (in the markup bar, when the company has stamps for your profile and the document type): pick the stamp — e.g. Approved, Rejected, Controlled copy — and click where it goes on the page. User, date, time and the other fields are filled in automatically; if the stamp asks for a field (e.g. NCR no.), fill it in before applying. Once applied the stamp <strong>cannot be changed</strong>, only cancelled with a reason, and it shows in the comments list.</li>'
        . '<li><strong>Watermark</strong>: when the company or unit sets one up, a text (e.g. your name, the date and "Uncontrolled copy") appears over the pages without getting in the way.</li>',
    'es' => '<li><strong>Sello</strong> (en la barra de marcación, cuando la empresa tiene sellos para su perfil y el tipo de documento): elija el sello — por ejemplo Aprobado, Rechazado, Copia controlada — y haga clic donde va en la página. Usuario, fecha, hora y los demás campos se completan solos; si el sello pide un campo (ej.: Nº de la NC), complételo antes de aplicar. Una vez aplicado el sello <strong>no puede modificarse</strong>, solo cancelarse con motivo, y aparece en la lista de comentarios.</li>'
        . '<li><strong>Marca de agua</strong>: cuando la empresa o la unidad la configura, un texto (por ejemplo su nombre, la fecha y "Copia no controlada") aparece sobre las páginas sin estorbar.</li>',
];
$ancora = ['pt' => '<li><strong>Copiar link', 'en' => '<li><strong>Copy link', 'es' => '<li><strong>Copiar enlace'];
foreach (['pt', 'en', 'es'] as $lg) {
    $p = strpos($vis[$lg], $ancora[$lg]);
    $vis[$lg] = $p === false ? $vis[$lg] . '<ul>' . $extra[$lg] . '</ul>' : substr($vis[$lg], 0, $p) . $extra[$lg] . substr($vis[$lg], $p);
}

return [
    'marca' => 'ajuda-440-carimbos',
    'telas' => [
        'VISUALIZADOR' => $vis,
        'SETUP_VISUALIZADOR' => [
            'titulo' => ['pt' => 'Configurações do visualizador', 'en' => 'Viewer settings', 'es' => 'Configuración del visualizador'],
            'pt' => '<p>Configura o visualizador de documentos desta empresa.</p><ul>'
                . '<li><strong>Geral</strong>: liga o novo visualizador (desligado, os documentos abrem no visualizador antigo) e o aviso no sino para o responsável de um comentário. O comentário com responsável sempre aparece em <em>Minhas pendências</em>.</li>'
                . '<li><strong>Carimbos</strong>: título em português, inglês e espanhol, formato (retângulo, arredondado ou círculo), cor, campos preenchidos sozinhos (usuário, login, perfil, data, hora, empresa, unidade, documento, página), um campo para digitar (ex.: Nº da RNC, obrigatório ou não), os tipos de documento e os perfis que podem aplicar. A empresa começa com os modelos Aprovado, Aprovado com comentários, Reprovado, Para informação, Cópia controlada, Cópia não controlada, Recebido, Cancelado e Obsoleto — altere, desative ou crie outros.</li>'
                . '<li><strong>Marcas d\'água</strong>: texto com campos como {usuario}, {data}, {hora}, {empresa}, {unidade} e {documento}, cor, opacidade, tamanho, rotação, posição (centro, mosaico, cabeçalho ou rodapé) e os tipos de documento. Nesta versão aparece na tela; nas cópias baixadas e impressas, na próxima entrega.</li>'
                . '<li><strong>Vale para</strong>: toda a empresa ou uma unidade. Um item da unidade com o mesmo código de um da empresa substitui o da empresa nos documentos daquela unidade.</li>'
                . '<li>Cada alteração guarda a <strong>versão anterior</strong>. Carimbos já aplicados não mudam: guardam o conteúdo e a versão do dia em que foram aplicados. Nada é apagado: desative o que não usar mais.</li></ul>'
                . '<p>Permissões (Segurança › Permissões, transação <em>Visualizador</em>): <em>Visualizar</em> = consultar; <em>Incluir</em> = criar carimbos e marcas; <em>Editar</em> = alterar e mudar as configurações gerais.</p>',
            'en' => '<p>Sets up the document viewer for this company.</p><ul>'
                . '<li><strong>General</strong>: turns on the new viewer (when off, documents open in the old viewer) and the bell notice to the person assigned to a comment. A comment with an assignee always shows in <em>My pending items</em>.</li>'
                . '<li><strong>Stamps</strong>: title in Portuguese, English and Spanish, shape (rectangle, rounded or circle), color, fields filled in automatically (user, login, profile, date, time, company, unit, document, page), a field to type (e.g. NCR no., required or not), the document types and the profiles that can apply it. The company starts with the models Approved, Approved with comments, Rejected, For information, Controlled copy, Uncontrolled copy, Received, Cancelled and Obsolete — change, deactivate or create others.</li>'
                . '<li><strong>Watermarks</strong>: text with fields such as {usuario}, {data}, {hora}, {empresa}, {unidade} and {documento}, color, opacity, size, rotation, position (center, tiled, header or footer) and document types. In this version it shows on screen; on downloaded and printed copies, in the next delivery.</li>'
                . '<li><strong>Applies to</strong>: the whole company or one unit. A unit item with the same code as a company item replaces it for that unit\'s documents.</li>'
                . '<li>Each change keeps the <strong>previous version</strong>. Stamps already applied do not change: they keep the content and version of the day they were applied. Nothing is deleted: deactivate what you no longer use.</li></ul>'
                . '<p>Permissions (Security › Permissions, <em>Viewer</em> transaction): <em>View</em> = consult; <em>Add</em> = create stamps and watermarks; <em>Edit</em> = change them and the general settings.</p>',
            'es' => '<p>Configura el visualizador de documentos de esta empresa.</p><ul>'
                . '<li><strong>General</strong>: activa el nuevo visualizador (apagado, los documentos se abren en el visualizador antiguo) y el aviso en la campana para el responsable de un comentario. El comentario con responsable siempre aparece en <em>Mis pendientes</em>.</li>'
                . '<li><strong>Sellos</strong>: título en portugués, inglés y español, formato (rectángulo, redondeado o círculo), color, campos completados solos (usuario, login, perfil, fecha, hora, empresa, unidad, documento, página), un campo para escribir (ej.: Nº de la NC, obligatorio o no), los tipos de documento y los perfiles que pueden aplicarlo. La empresa empieza con los modelos Aprobado, Aprobado con comentarios, Rechazado, Para información, Copia controlada, Copia no controlada, Recibido, Cancelado y Obsoleto — modifique, desactive o cree otros.</li>'
                . '<li><strong>Marcas de agua</strong>: texto con campos como {usuario}, {data}, {hora}, {empresa}, {unidade} y {documento}, color, opacidad, tamaño, rotación, posición (centro, mosaico, encabezado o pie) y tipos de documento. En esta versión aparece en pantalla; en las copias descargadas e impresas, en la próxima entrega.</li>'
                . '<li><strong>Vale para</strong>: toda la empresa o una unidad. Un ítem de la unidad con el mismo código que uno de la empresa lo sustituye en los documentos de esa unidad.</li>'
                . '<li>Cada cambio guarda la <strong>versión anterior</strong>. Los sellos ya aplicados no cambian: guardan el contenido y la versión del día en que se aplicaron. Nada se borra: desactive lo que ya no use.</li></ul>'
                . '<p>Permisos (Seguridad › Permisos, transacción <em>Visualizador</em>): <em>Visualizar</em> = consultar; <em>Incluir</em> = crear sellos y marcas; <em>Editar</em> = modificarlos y cambiar la configuración general.</p>',
        ],
    ],
];
