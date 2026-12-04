<?php
declare(strict_types=1);
// Migração 437 — Ajuda de Segurança › Login (SETUP_LOGIN), 04/12/2026: a tela passou a editar todos os textos da nova tela de login
// em PT/EN/ES (rascunho, prévia e publicação). A ajuda antiga (431) é trocada inteira.
// Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.

$telas = [];
$telas['SETUP_LOGIN'] = [
    'titulo' => ['pt' => 'Textos da tela de login', 'en' => 'Sign-in screen texts', 'es' => 'Textos de la pantalla de acceso'],
    'pt' => '<p>Aqui o <strong>ADMINISTRADOR</strong> altera <strong>todo o texto da tela de login</strong>, em português, inglês e espanhol. Os textos valem para todas as empresas (a tela de login é a mesma para todas).</p><ul>'
        . '<li><strong>Seções</strong>: Acesso (lado esquerdo), Avisos e erros, Vitrine (lado direito), um bloco para cada módulo do mapa (nome, resumo no cartão e o detalhe que aparece no balão ao passar o mouse) e Números e selos.</li>'
        . '<li><strong>Salvar rascunho</strong>: grava as alterações sem mudar o login. As linhas alteradas aparecem marcadas como <em>não salvo</em> e, depois de salvas, <em>não publicado</em>.</li>'
        . '<li><strong>Prévia PT / EN / ES</strong>: abre a tela de login com o rascunho salvo, no idioma escolhido. Só você vê a prévia.</li>'
        . '<li><strong>Publicar</strong>: leva o rascunho para a tela de login de todos. Se houver textos de outras telas salvos e não publicados em <em>Administração › Textos e idiomas</em>, a tela avisa antes, porque a publicação leva tudo junto.</li>'
        . '<li><strong>Descartar rascunho</strong>: volta os textos publicados do login.</li>'
        . '<li><strong>Padrão</strong> (em cada linha): volta os três idiomas para o texto original do sistema; salve e publique para valer.</li>'
        . '<li><strong>Esconder um item</strong>: escreva só um traço (<strong>-</strong>). Vale para o botão de demonstração, os números da vitrine, as novidades e outros textos opcionais.</li>'
        . '<li><strong>Botão de demonstração</strong>: informe o endereço (https://… ou mailto:…). Enquanto o endereço for um traço, o botão não aparece.</li>'
        . '<li><strong>Números da vitrine</strong>: escreva o número (ex.: 12.500) e o texto. Com traço no número, o bloco não aparece.</li>'
        . '<li><strong>Negrito</strong> no texto abaixo do mapa: coloque entre dois asteriscos, como <em>**Gestão de pendências**</em>. Os textos não aceitam &lt; e &gt;.</li>'
        . '<li>O português é obrigatório. Inglês ou espanhol vazio usa o texto original do sistema naquele idioma.</li></ul>'
        . '<p>Os mesmos textos aparecem no grupo <em>LOGIN</em> de <em>Administração › Textos e idiomas</em>, com o histórico das publicações.</p>',
    'en' => '<p>Here the <strong>ADMINISTRATOR</strong> changes <strong>all the text of the sign-in screen</strong>, in Portuguese, English and Spanish. The texts apply to all companies (the sign-in screen is the same for all of them).</p><ul>'
        . '<li><strong>Sections</strong>: Sign-in (left side), Notices and errors, Showcase (right side), one block for each module of the map (name, summary on the card and the detail shown in the balloon on mouse-over) and Numbers and seals.</li>'
        . '<li><strong>Save draft</strong>: saves the changes without changing the sign-in screen. Changed rows are marked <em>unsaved</em> and, once saved, <em>unpublished</em>.</li>'
        . '<li><strong>Preview PT / EN / ES</strong>: opens the sign-in screen with the saved draft, in the chosen language. Only you see the preview.</li>'
        . '<li><strong>Publish</strong>: takes the draft to everyone\'s sign-in screen. If there are texts from other screens saved and not published in <em>Administration › Texts and languages</em>, the screen warns you first, because publishing takes everything together.</li>'
        . '<li><strong>Discard draft</strong>: brings back the published sign-in texts.</li>'
        . '<li><strong>Default</strong> (on each row): restores the three languages to the original system text; save and publish to apply.</li>'
        . '<li><strong>Hiding an item</strong>: type only a dash (<strong>-</strong>). It works for the demo button, the showcase numbers, the news line and other optional texts.</li>'
        . '<li><strong>Demo button</strong>: enter the address (https://… or mailto:…). While the address is a dash, the button is not shown.</li>'
        . '<li><strong>Showcase numbers</strong>: type the number (e.g. 12,500) and the text. With a dash in the number, the block is not shown.</li>'
        . '<li><strong>Bold</strong> in the text below the map: put it between two asterisks, like <em>**Pending items management**</em>. Texts do not accept &lt; and &gt;.</li>'
        . '<li>Portuguese is required. Empty English or Spanish uses the original system text in that language.</li></ul>'
        . '<p>The same texts appear in the <em>LOGIN</em> group of <em>Administration › Texts and languages</em>, with the publication history.</p>',
    'es' => '<p>Aquí el <strong>ADMINISTRADOR</strong> cambia <strong>todo el texto de la pantalla de acceso</strong>, en portugués, inglés y español. Los textos valen para todas las empresas (la pantalla de acceso es la misma para todas).</p><ul>'
        . '<li><strong>Secciones</strong>: Acceso (lado izquierdo), Avisos y errores, Vitrina (lado derecho), un bloque para cada módulo del mapa (nombre, resumen en la tarjeta y el detalle que aparece en el globo al pasar el mouse) y Números y sellos.</li>'
        . '<li><strong>Guardar borrador</strong>: graba los cambios sin cambiar el acceso. Las filas cambiadas aparecen marcadas como <em>sin guardar</em> y, después de guardadas, <em>no publicado</em>.</li>'
        . '<li><strong>Vista previa PT / EN / ES</strong>: abre la pantalla de acceso con el borrador guardado, en el idioma elegido. Solo usted ve la vista previa.</li>'
        . '<li><strong>Publicar</strong>: lleva el borrador a la pantalla de acceso de todos. Si hay textos de otras pantallas guardados y no publicados en <em>Administración › Textos e idiomas</em>, la pantalla avisa antes, porque la publicación lleva todo junto.</li>'
        . '<li><strong>Descartar borrador</strong>: vuelven los textos publicados del acceso.</li>'
        . '<li><strong>Predeterminado</strong> (en cada fila): vuelve los tres idiomas al texto original del sistema; guarde y publique para que valga.</li>'
        . '<li><strong>Ocultar un ítem</strong>: escriba solo un guion (<strong>-</strong>). Vale para el botón de demostración, los números de la vitrina, las novedades y otros textos opcionales.</li>'
        . '<li><strong>Botón de demostración</strong>: informe la dirección (https://… o mailto:…). Mientras la dirección sea un guion, el botón no aparece.</li>'
        . '<li><strong>Números de la vitrina</strong>: escriba el número (ej.: 12.500) y el texto. Con guion en el número, el bloque no aparece.</li>'
        . '<li><strong>Negrita</strong> en el texto debajo del mapa: póngalo entre dos asteriscos, como <em>**Gestión de pendientes**</em>. Los textos no aceptan &lt; y &gt;.</li>'
        . '<li>El portugués es obligatorio. Inglés o español vacío usa el texto original del sistema en ese idioma.</li></ul>'
        . '<p>Los mismos textos aparecen en el grupo <em>LOGIN</em> de <em>Administración › Textos e idiomas</em>, con el historial de publicaciones.</p>',
];

return ['marca' => 'ml437', 'telas' => $telas];
