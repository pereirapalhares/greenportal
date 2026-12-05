<?php
declare(strict_types=1);
/**
 * Relatório HTML → PDF (Dompdf) para a fila de serviços (classes/FilaServico.php, tipo "pdf_html", trilha 1) — 05/12/2026.
 * Executado SÓ pelo serviço (scripts/visualizador-worker.php, orquestrador / Agendador do Windows), nunca pela tela.
 * Uso: php fila-pdf-html.php <entrada.html> <saida.pdf> <papel> <portrait|landscape> <fonte>
 * Saída padrão: uma linha JSON {"ok":true,"bytes":…,"segundos":…}.
 */
if (PHP_SAPI !== 'cli') exit(1);
@ini_set('memory_limit', '1024M');
@set_time_limit(0);
[$x, $entrada, $saida, $papel, $orientacao, $fonte] = array_pad($argv, 6, '');
$ini = microtime(true);
try {
    if (!is_file($entrada)) throw new RuntimeException('HTML de entrada não encontrado.');
    $auto = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($auto)) throw new RuntimeException('Dompdf não instalado (vendor/autoload.php).');
    require_once $auto;
    $o = new Dompdf\Options(); $o->set('isRemoteEnabled', false); $o->set('defaultFont', $fonte !== '' ? $fonte : 'Arial');
    $d = new Dompdf\Dompdf($o);
    $d->loadHtml((string)file_get_contents($entrada), 'UTF-8');
    $d->setPaper($papel !== '' ? $papel : 'A4', $orientacao === 'landscape' ? 'landscape' : 'portrait');
    $d->render();
    $pdf = $d->output();
    if (@file_put_contents($saida . '.parcial', $pdf) === false || !@rename($saida . '.parcial', $saida)) throw new RuntimeException('Não foi possível gravar o PDF.');
    echo json_encode(['ok' => true, 'bytes' => strlen($pdf), 'segundos' => round(microtime(true) - $ini, 1)]), PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    @unlink($saida . '.parcial');
    echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit(1);
}
