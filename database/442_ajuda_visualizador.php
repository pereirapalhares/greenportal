<?php
declare(strict_types=1);
// Migração 442 — Ajudas: o visualizador (fotos no visualizador novo; Baixar do original) e Configurações › Visualizador
// (perfis que podem baixar o original). Parte do texto da 441.

$base = require __DIR__ . '/441_ajuda_visualizador.php';
$vis = $base['telas']['VISUALIZADOR'];
$set = $base['telas']['SETUP_VISUALIZADOR'];
$extraVis = [
    'pt' => '<li><strong>Fotos</strong> (JPG, PNG, GIF, BMP, WEBP) abrem neste visualizador, com zoom, giro, comentários, marcações, carimbos e marca d\'água, e também saem como cópia controlada.</li><li><strong>Arquivo original</strong>: com a cópia controlada ligada, Baixar entrega a cópia controlada. Só os perfis autorizados pela empresa (e quem enviou o arquivo) veem a opção <em>Baixar o arquivo original</em>, que fica registrada na auditoria. Planilhas, textos, áudio e vídeo ficam só para ver na tela, com a marca d\'água.</li>',
    'en' => '<li><strong>Photos</strong> (JPG, PNG, GIF, BMP, WEBP) open in this viewer, with zoom, rotation, comments, markups, stamps and watermark, and also come out as controlled copies.</li><li><strong>Original file</strong>: with controlled copies on, Download delivers the controlled copy. Only the profiles authorized by the company (and whoever uploaded the file) see <em>Download the original file</em>, which is logged. Spreadsheets, text, audio and video are view-only, with the watermark.</li>',
    'es' => '<li><strong>Fotos</strong> (JPG, PNG, GIF, BMP, WEBP) se abren en este visualizador, con zoom, giro, comentarios, marcaciones, sellos y marca de agua, y también salen como copia controlada.</li><li><strong>Archivo original</strong>: con la copia controlada activada, Descargar entrega la copia controlada. Solo los perfiles autorizados por la empresa (y quien subió el archivo) ven <em>Descargar el archivo original</em>, que queda registrado en la auditoría. Hojas de cálculo, textos, audio y video quedan solo para ver en pantalla, con la marca de agua.</li>',
];
$ancora = ['pt' => '<li><strong>Copiar link', 'en' => '<li><strong>Copy link', 'es' => '<li><strong>Copiar enlace'];
$extraSet = [
    'pt' => '<li><strong>Perfis que podem baixar o arquivo original</strong> (aba Geral): com a cópia controlada ligada, só esses perfis e quem enviou o arquivo baixam o original, sem marca d\'água (fica na auditoria). Os demais recebem a cópia controlada em PDF, fotos e documentos convertidos; planilhas, textos e mídia ficam só para ver na tela.</li>',
    'en' => '<li><strong>Profiles that can download the original file</strong> (General tab): with controlled copies on, only these profiles and whoever uploaded the file download the original, with no watermark (logged). Others get the controlled copy for PDFs, photos and converted documents; spreadsheets, text and media are view-only.</li>',
    'es' => '<li><strong>Perfiles que pueden descargar el archivo original</strong> (pestaña General): con la copia controlada activada, solo esos perfiles y quien subió el archivo descargan el original, sin marca de agua (queda en la auditoría). Los demás reciben la copia controlada en PDF, fotos y documentos convertidos; hojas de cálculo, textos y medios quedan solo para ver en pantalla.</li>',
];
$ancoraSet = ['pt' => '<li><strong>Vale para</strong>', 'en' => '<li><strong>Applies to</strong>', 'es' => '<li><strong>Vale para</strong>'];
foreach (['pt', 'en', 'es'] as $lg) {
    $p = strpos($vis[$lg], $ancora[$lg]);
    $vis[$lg] = $p === false ? $vis[$lg] . '<ul>' . $extraVis[$lg] . '</ul>' : substr($vis[$lg], 0, $p) . $extraVis[$lg] . substr($vis[$lg], $p);
    $p = strpos($set[$lg], $ancoraSet[$lg]);
    $set[$lg] = $p === false ? $set[$lg] . '<ul>' . $extraSet[$lg] . '</ul>' : substr($set[$lg], 0, $p) . $extraSet[$lg] . substr($set[$lg], $p);
}
return ['marca' => 'ajuda-442-original-fotos', 'telas' => ['VISUALIZADOR' => $vis, 'SETUP_VISUALIZADOR' => $set]];
