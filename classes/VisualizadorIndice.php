<?php
declare(strict_types=1);

/*
 * Preparo de PDFs para o visualizador único (migração 438, entrega 1 — requisitos do visualizador v1.5, seção 12.1).
 * O serviço scripts/visualizador-preparo-worker.php (orquestrador, trilha 2, Agendador do Windows) prepara cada PDF UMA vez por
 * revisão e grava em storage/runtime/visualizador/indice/<chave>/:
 *   meta.json  (páginas, tamanho de cada página, páginas sem texto, miniaturas)   texto.json / busca.json (texto por página)
 *   mini/pNNNN.jpg (miniaturas)                                                    progresso.json (andamento)
 * A API do GED (principal/api/gestao_arquivos.php: indice_estado, buscar, miniatura) só lê daqui, depois de conferir
 * sessão, permissão e unidade do registro. A busca é feita no servidor, no índice, sem abrir o documento.
 */
final class VisualizadorIndice
{
    public const VERSAO = 'p1';
    private const LIMITE_TERMO = 120;

    /** Chave do preparo: arquivo (caminho, data, tamanho) + versão do preparo. Arquivo alterado = chave nova. */
    public static function chave(string $pdf): string
    {
        $real = realpath($pdf) ?: $pdf;
        clearstatcache(true, $real);
        return sha1(strtolower(str_replace('\\', '/', $real)) . '|' . (int)@filemtime($real) . '|' . (int)@filesize($real) . '|indice|' . self::VERSAO);
    }

    public static function pastaBase(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'visualizador' . DIRECTORY_SEPARATOR . 'indice';
    }

    public static function pasta(string $chave): string
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $chave)) throw new InvalidArgumentException('Chave de índice inválida.');
        return self::pastaBase() . DIRECTORY_SEPARATOR . $chave;
    }

    /** meta.json do preparo pronto, ou null. Marca o acesso (a limpeza apaga o que não é aberto há muito tempo). */
    public static function meta(string $chave): ?array
    {
        $f = self::pasta($chave) . DIRECTORY_SEPARATOR . 'meta.json';
        clearstatcache(true, $f);
        if (!is_file($f)) return null;
        $m = json_decode((string)@file_get_contents($f), true);
        if (!is_array($m) || (int)($m['paginas'] ?? 0) < 1) return null;
        @touch(self::pasta($chave) . DIRECTORY_SEPARATOR . 'acesso');
        return $m;
    }

    /** Andamento do preparo em curso: ['feitas' => n, 'total' => n] ou null. */
    public static function progresso(string $chave): ?array
    {
        $f = self::pasta($chave) . '.parcial' . DIRECTORY_SEPARATOR . 'progresso.json';
        if (!is_file($f)) return null;
        $p = json_decode((string)@file_get_contents($f), true);
        return is_array($p) ? ['feitas' => (int)($p['feitas'] ?? 0), 'total' => (int)($p['total'] ?? 0)] : null;
    }

    public static function miniatura(string $chave, int $pagina): ?string
    {
        if ($pagina < 1 || $pagina > 99999) return null;
        $f = self::pasta($chave) . DIRECTORY_SEPARATOR . 'mini' . DIRECTORY_SEPARATOR . sprintf('p%04d.jpg', $pagina);
        return is_file($f) ? $f : null;
    }

    /** Minúsculo e sem acento, caractere por caractere (mesmo algoritmo do scripts/visualizador_indice.py). */
    public static function dobrar(string $texto): string
    {
        $saida = '';
        foreach (mb_str_split($texto) as $c) {
            if (strlen($c) === 1) { $saida .= strtolower($c); continue; }
            $d = class_exists('Normalizer') ? (Normalizer::normalize($c, Normalizer::FORM_KD) ?: $c) : strtr($c, self::SEM_ACENTO);
            $b = mb_substr($d, 0, 1);
            $l = mb_strtolower($b);
            $saida .= $l !== '' ? mb_substr($l, 0, 1) : $b;
        }
        return $saida;
    }

    private const SEM_ACENTO = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a', 'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o', 'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u', 'Ç' => 'c', 'Ñ' => 'n'];

    /** Termo de busca normalizado (espaços reduzidos, dobrado) ou '' se curto/longo demais. */
    public static function termo(string $termo): string
    {
        $t = trim((string)preg_replace('/\s+/u', ' ', $termo));
        if (mb_strlen($t) < 2) return '';
        return self::dobrar(mb_substr($t, 0, self::LIMITE_TERMO));
    }

    /**
     * Busca no índice. Devolve total de ocorrências, páginas com resultado e os resultados de $inicio a $inicio+$limite
     * (página, ocorrências na página e um trecho do texto original em volta da primeira ocorrência).
     */
    public static function buscar(string $chave, string $termo, int $inicio = 0, int $limite = 50): array
    {
        $t = self::termo($termo);
        if ($t === '') return ['ok' => true, 'termo' => '', 'total' => 0, 'paginas' => 0, 'resultados' => [], 'mais' => false];
        $pasta = self::pasta($chave);
        $busca = json_decode((string)@file_get_contents($pasta . DIRECTORY_SEPARATOR . 'busca.json'), true);
        if (!is_array($busca)) throw new RuntimeException('Índice indisponível.');
        $total = 0; $achadas = [];
        foreach ($busca as $i => $pag) {
            $pag = (string)$pag;
            $n = substr_count($pag, $t);
            if ($n > 0) { $total += $n; $achadas[] = [$i + 1, $n, strpos($pag, $t)]; }
        }
        $inicio = max(0, $inicio); $limite = max(1, min(200, $limite));
        $fatia = array_slice($achadas, $inicio, $limite);
        $resultados = [];
        if ($fatia) {
            $texto = json_decode((string)@file_get_contents($pasta . DIRECTORY_SEPARATOR . 'texto.json'), true) ?: [];
            $tamanho = mb_strlen($t);
            foreach ($fatia as [$pagina, $n, $byte]) {
                $original = (string)($texto[$pagina - 1] ?? '');
                $pos = mb_strlen(substr((string)$busca[$pagina - 1], 0, (int)$byte)); // posição em caracteres (vale para o original)
                $ini = max(0, $pos - 70);
                $trecho = ($ini > 0 ? '…' : '') . mb_substr($original, $ini, $pos - $ini)
                    . '[[' . mb_substr($original, $pos, $tamanho) . ']]'
                    . mb_substr($original, $pos + $tamanho, 90) . (mb_strlen($original) > $pos + $tamanho + 90 ? '…' : '');
                $resultados[] = ['pagina' => $pagina, 'ocorrencias' => $n, 'trecho' => $trecho];
            }
        }
        return ['ok' => true, 'termo' => $t, 'total' => $total, 'paginas' => count($achadas), 'resultados' => $resultados,
            'inicio' => $inicio, 'mais' => $inicio + $limite < count($achadas), 'todas' => array_column($achadas, 0)];
    }
}
