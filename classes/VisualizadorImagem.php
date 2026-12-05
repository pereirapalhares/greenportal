<?php
declare(strict_types=1);

require_once __DIR__ . '/VisualizadorCopia.php';

/**
 * Visualizador único — entrega 5 (migração 442): fotos e imagens (JPG, PNG, GIF, BMP, WEBP) no visualizador novo.
 * A imagem é embrulhada num PDF de uma página (scripts/visualizador_imagem.py: JPEG sem recompressão, orientação da câmera
 * como /Rotate), guardado em storage/runtime/visualizador/imagens/<sha1>.pdf. Assim a foto ganha o mesmo tratamento do PDF:
 * zoom, giro, comentários, marcações, carimbos, marca d'água e cópia controlada. TIFF continua pela conversão do serviço.
 */
final class VisualizadorImagem
{
    public const FORMATOS = ['jpg', 'jpeg', 'jfif', 'pjpeg', 'png', 'gif', 'bmp', 'webp'];
    private const TEMPO = 60;

    public static function suportada(string $ext): bool
    {
        return in_array(strtolower(trim($ext, '. ')), self::FORMATOS, true);
    }

    private static function pasta(): string
    {
        $p = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'visualizador' . DIRECTORY_SEPARATOR . 'imagens';
        if (!is_dir($p)) @mkdir($p, 0775, true);
        return $p;
    }

    /** PDF da imagem (gera na primeira vez; troca sozinho se a imagem mudar). null se não der. */
    public static function pdf(string $arquivo): ?string
    {
        if (!is_file($arquivo)) return null;
        $chave = sha1((realpath($arquivo) ?: $arquivo) . '|' . filesize($arquivo) . '|' . filemtime($arquivo));
        $destino = self::pasta() . DIRECTORY_SEPARATOR . $chave . '.pdf';
        if (is_file($destino) && filesize($destino) > 0) return $destino;
        $python = VisualizadorCopia::python();
        $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'visualizador_imagem.py';
        if ($python === null || !is_file($script)) return null;
        $parcial = $destino . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $x = VisualizadorCopia::executar([$python, $script, $arquivo, $parcial], self::pasta(), self::TEMPO);
        $codigo = $x['codigo']; $saida = $x['saida']; $erro = $x['erro'];
        $r = json_decode(trim($saida), true);
        if ($codigo !== 0 || empty($r['ok']) || !is_file($parcial)) {
            @unlink($parcial);
            error_log('visualizador imagem: ' . $codigo . ' ' . substr($erro, -800));
            return null;
        }
        if (!@rename($parcial, $destino)) { @unlink($parcial); return is_file($destino) ? $destino : null; }
        return $destino;
    }
}
