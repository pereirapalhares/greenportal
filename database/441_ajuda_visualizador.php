<?php
declare(strict_types=1);
// Migração 441 — Ajudas: o visualizador (VISUALIZADOR) e Configurações › Visualizador (SETUP_VISUALIZADOR) passam a explicar a
// cópia controlada (Baixar/Imprimir), o QR de verificação e a aba "Cópias emitidas". Parte do texto da 440.

$base = require __DIR__ . '/440_ajuda_visualizador.php';
$vis = $base['telas']['VISUALIZADOR'];
$set = $base['telas']['SETUP_VISUALIZADOR'];
$extraVis = [
    'pt' => '<li><strong>Baixar e Imprimir</strong> (quando a empresa usa a cópia controlada): o sistema gera um PDF com a marca d\'água das cópias, os carimbos aplicados, um rodapé com o seu nome, a data e o <strong>código da cópia</strong> e um QR de verificação. Marque <em>Incluir as marcações</em> para levar também os desenhos dos comentários, numerados, e a lista dos comentários no fim. Cada cópia fica registrada; quem ler o QR (ou digitar o código em Verificar cópia) vê quem emitiu e se o arquivo de origem continua o mesmo.</li>',
    'en' => '<li><strong>Download and Print</strong> (when the company uses controlled copies): the system creates a PDF with the copy watermark, the stamps applied, a footer with your name, the date and the <strong>copy code</strong>, and a verification QR. Check <em>Include the markups</em> to also carry the comment drawings, numbered, and the list of comments at the end. Every copy is logged; whoever scans the QR (or types the code in Verify copy) sees who issued it and whether the source file is unchanged.</li>',
    'es' => '<li><strong>Descargar e Imprimir</strong> (cuando la empresa usa la copia controlada): el sistema genera un PDF con la marca de agua de las copias, los sellos aplicados, un pie con su nombre, la fecha y el <strong>código de la copia</strong> y un QR de verificación. Marque <em>Incluir las marcaciones</em> para llevar también los dibujos de los comentarios, numerados, y la lista de comentarios al final. Cada copia queda registrada; quien lee el QR (o escribe el código en Verificar copia) ve quién la emitió y si el archivo de origen sigue igual.</li>',
];
$ancora = ['pt' => '<li><strong>Copiar link', 'en' => '<li><strong>Copy link', 'es' => '<li><strong>Copiar enlace'];
$troca = [
    'pt' => ['Nesta versão aparece na tela; nas cópias baixadas e impressas, na próxima entrega.' => 'Aparece na tela e/ou nas cópias baixadas e impressas, conforme marcado.',
        '<li><strong>Vale para</strong>' => '<li><strong>Cópia controlada</strong> (aba Geral): ligada, Baixar e Imprimir do visualizador geram o PDF com marca d\'água, carimbos, rodapé com quem emitiu, data e código, e o <strong>QR de verificação</strong> (pode ser desligado). A aba <strong>Cópias emitidas</strong> lista as cópias, com o código e o link para verificar.</li><li><strong>Vale para</strong>'],
    'en' => ['In this version it shows on screen; on downloaded and printed copies, in the next delivery.' => 'It shows on screen and/or on downloaded and printed copies, as checked.',
        '<li><strong>Applies to</strong>' => '<li><strong>Controlled copy</strong> (General tab): when on, Download and Print in the viewer create the PDF with watermark, stamps, a footer with who issued it, date and code, and the <strong>verification QR</strong> (can be turned off). The <strong>Issued copies</strong> tab lists the copies, with the code and a link to verify.</li><li><strong>Applies to</strong>'],
    'es' => ['En esta versión aparece en pantalla; en las copias descargadas e impresas, en la próxima entrega.' => 'Aparece en pantalla y/o en las copias descargadas e impresas, según lo marcado.',
        '<li><strong>Vale para</strong>' => '<li><strong>Copia controlada</strong> (pestaña General): activada, Descargar e Imprimir del visualizador generan el PDF con marca de agua, sellos, pie con quién la emitió, fecha y código, y el <strong>QR de verificación</strong> (se puede apagar). La pestaña <strong>Copias emitidas</strong> lista las copias, con el código y el enlace para verificar.</li><li><strong>Vale para</strong>'],
];
foreach (['pt', 'en', 'es'] as $lg) {
    $p = strpos($vis[$lg], $ancora[$lg]);
    $vis[$lg] = $p === false ? $vis[$lg] . '<ul>' . $extraVis[$lg] . '</ul>' : substr($vis[$lg], 0, $p) . $extraVis[$lg] . substr($vis[$lg], $p);
    $set[$lg] = strtr($set[$lg], $troca[$lg]);
}
return ['marca' => 'ajuda-441-copias', 'telas' => ['VISUALIZADOR' => $vis, 'SETUP_VISUALIZADOR' => $set]];
