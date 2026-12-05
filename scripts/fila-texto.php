<?php
declare(strict_types=1);
/**
 * Texto de um arquivo (PDF com texto, PDF escaneado/imagem por OCR, Word/Excel/PowerPoint pelo LibreOffice) para a fila de
 * serviços (classes/FilaServico.php, tipo "texto", trilha 2) — 05/12/2026. Executado SÓ pelo serviço
 * (scripts/visualizador-preparo-worker.php, orquestrador / Agendador do Windows), nunca pela tela.
 * Uso: php fila-texto.php <arquivo> <saida.txt>
 * Saída padrão: uma linha JSON {"ok":true,"caracteres":…,"fonte":…,"segundos":…}.
 */
if (PHP_SAPI !== 'cli') exit(1);
@set_time_limit(0);
[$x, $arquivo, $saida] = array_pad($argv, 3, '');
$ini = microtime(true);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/LicenseDocumentExtractionService.php';
try {
    if (!is_file($arquivo)) throw new RuntimeException('Arquivo não encontrado.');
    $env = GreenPortalDatabase::env();
    foreach (['GREEN_TESSERACT', 'GREEN_LIBREOFFICE', 'GREEN_PDFTOTEXT', 'GREEN_PDFTOPPM'] as $k) if (!empty($env[$k]) && getenv($k) === false) putenv($k . '=' . $env[$k]);
    if (preg_match('/\.(txt|csv|md)$/i', $arquivo)) { $r = ['texto' => (string)file_get_contents($arquivo), 'fonte' => 'TEXTO']; }
    else $r = (new LicenseDocumentExtractionService((string)($env['GGED_STORAGE_LOCAL_ROOT'] ?? dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage')))->extract($arquivo);
    $texto = (string)($r['texto'] ?? '');
    if (@file_put_contents($saida . '.parcial', $texto) === false || !@rename($saida . '.parcial', $saida)) throw new RuntimeException('Não foi possível gravar o texto.');
    echo json_encode(['ok' => true, 'caracteres' => mb_strlen($texto), 'fonte' => (string)($r['fonte'] ?? ''), 'segundos' => round(microtime(true) - $ini, 1)], JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    @unlink($saida . '.parcial');
    echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit(1);
}
