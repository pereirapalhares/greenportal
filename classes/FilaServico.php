<?php
declare(strict_types=1);

/**
 * Fila de trabalhos pesados atendida pelos serviços do orquestrador (Agendador do Windows) — 05/12/2026.
 *
 * A tela NÃO executa mais conversões, OCR, geração de PDF nem comparações: ela grava o pedido aqui e acompanha; quem executa
 * é o serviço da trilha (scripts/visualizador-worker.php na trilha 1, scripts/visualizador-preparo-worker.php na trilha 2),
 * que atende a fila nos segundos em que a fila dele está vazia.
 *
 * Fila em arquivos (storage/runtime/filas/<trilha>/), sem migração de banco:
 *   <id>.json        o pedido: tipo, argumentos, dono (empresa + usuário), situação e resultado
 *   <id>.pendente    marca de "na fila"; o serviço a renomeia para <id>.processando (atômico: só um pega)
 * Tipos (lista fechada: o serviço só executa estes scripts, nunca um comando vindo do pedido):
 *   trilha1: copia (cópia controlada, scripts/visualizador_copia.py), pdf_html (relatório HTML → PDF, scripts/fila-pdf-html.php)
 *   trilha2: comparar (scripts/visualizador_comparar.py), texto (extração de texto/OCR/Office, scripts/fila-texto.php)
 * Os arquivos de entrada e saída ficam dentro de storage/; o resultado é apagado depois de 1 dia.
 * Pedido com extra.retorno = 'assinatura' (migração 444): ao terminar, o serviço chama VisualizadorAssinatura::retornoFila().
 */
final class FilaServico
{
    public const TIPOS = ['copia' => 'trilha1', 'pdf_html' => 'trilha1', 'comparar' => 'trilha2', 'texto' => 'trilha2'];
    private const TEMPO = ['copia' => 600, 'pdf_html' => 300, 'comparar' => 300, 'texto' => 600];

    public static function base(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'filas';
    }

    public static function pasta(string $trilha): string
    {
        $p = self::base() . DIRECTORY_SEPARATOR . $trilha;
        if (!is_dir($p)) @mkdir($p, 0770, true);
        if (!is_file(self::base() . DIRECTORY_SEPARATOR . '.htaccess')) @file_put_contents(self::base() . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
        return $p;
    }

    /** Pasta de trabalho para os arquivos de entrada/saída de um pedido. */
    public static function pastaArquivos(): string
    {
        $p = self::base() . DIRECTORY_SEPARATOR . 'arquivos';
        if (!is_dir($p)) @mkdir($p, 0770, true);
        return $p;
    }

    /** Dono do pedido: a empresa e o usuário da sessão (só ele acompanha e recebe o resultado). */
    public static function dono(): array
    {
        return ['banco' => (string)($_SESSION['tenant']['banco_dados'] ?? ''), 'codusuario' => (int)($_SESSION['usuario']['codusuario'] ?? 0)];
    }

    /**
     * Grava o pedido. $args: argumentos do script do tipo (caminhos dentro de storage/). $chave: pedidos iguais (mesma chave,
     * mesmo dono) ainda na fila ou prontos são reaproveitados. $extra: dados da tela guardados com o pedido (devolvidos no fim).
     */
    public static function pedir(string $tipo, array $args, string $saida, ?string $chave = null, array $extra = []): string
    {
        if (!isset(self::TIPOS[$tipo])) throw new InvalidArgumentException('tipo');
        $dir = self::pasta(self::TIPOS[$tipo]);
        $dono = self::dono();
        if ($chave !== null) {
            $id = substr(hash('sha256', $tipo . '|' . $chave . '|' . $dono['banco'] . '|' . $dono['codusuario']), 0, 32);
            $atual = self::ler($id, $tipo);
            if ($atual !== null && in_array($atual['status'], ['PENDENTE', 'PROCESSANDO'], true)) return $id;
            if ($atual !== null && $atual['status'] === 'CONCLUIDO' && is_file((string)$atual['saida'])) return $id;
        } else $id = bin2hex(random_bytes(16));
        $p = ['id' => $id, 'tipo' => $tipo, 'args' => array_values(array_map('strval', $args)), 'saida' => $saida, 'dono' => $dono,
            'status' => 'PENDENTE', 'criado_em' => date('Y-m-d H:i:s'), 'extra' => $extra];
        self::gravar($dir . DIRECTORY_SEPARATOR . $id . '.json', $p);
        @unlink($dir . DIRECTORY_SEPARATOR . $id . '.processando');
        @file_put_contents($dir . DIRECTORY_SEPARATOR . $id . '.pendente', '');
        return $id;
    }

    /** Situação do pedido para o dono (null = não existe ou é de outro usuário/empresa). */
    public static function estado(string $id, string $tipo): ?array
    {
        $p = self::ler($id, $tipo);
        if ($p === null || $p['dono'] !== self::dono()) return null;
        $p['pronto'] = $p['status'] === 'CONCLUIDO' && is_file((string)$p['saida']);
        if ($p['status'] === 'PENDENTE') {
            $dir = self::pasta(self::TIPOS[$tipo]); $meu = (int)@filemtime($dir . DIRECTORY_SEPARATOR . $id . '.pendente'); $n = 0;
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pendente') ?: [] as $f) if ((int)@filemtime($f) < $meu) $n++;
            $p['na_frente'] = $n;
            $p['espera'] = max(0, time() - (int)strtotime((string)$p['criado_em']));
        }
        return $p;
    }

    /** Marca o pedido como entregue (ex.: a cópia registrada); devolve false se já estava. */
    public static function marcarEntregue(string $id, string $tipo): bool
    {
        $f = self::pasta(self::TIPOS[$tipo]) . DIRECTORY_SEPARATOR . $id . '.entregue';
        if (is_file($f)) return false;
        return @file_put_contents($f, date('Y-m-d H:i:s')) !== false;
    }

    public static function ler(string $id, string $tipo): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id) || !isset(self::TIPOS[$tipo])) return null;
        $d = json_decode((string)@file_get_contents(self::pasta(self::TIPOS[$tipo]) . DIRECTORY_SEPARATOR . $id . '.json'), true);
        return is_array($d) && ($d['tipo'] ?? '') === $tipo ? $d : null;
    }

    // ---------------------------------------------------------------- lado da tela
    /** A requisição veio de um fetch que entende a fila (cabeçalho X-Fila: 1) — e não de uma navegação (link, aba, iframe). */
    public static function pedidoPorFetch(): bool
    {
        return !empty($_SERVER['HTTP_X_FILA']) || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    }

    /**
     * Relatório em PDF (Dompdf) gerado pelo serviço: grava o HTML, pede o PDF e responde — a um fetch, com 202 e os endereços
     * de acompanhamento; a uma navegação, com a página de espera, que abre o PDF quando fica pronto. Não volta.
     */
    public static function responderPdf(string $html, string $nomeArquivo, string $papel = 'A4', string $orientacao = 'portrait', string $fonte = 'Arial', bool $baixar = false): never
    {
        $nome = (string)preg_replace('/[^A-Za-z0-9 ._()-]+/', '_', $nomeArquivo) ?: 'relatorio.pdf';
        if (!str_ends_with(strtolower($nome), '.pdf')) $nome .= '.pdf';
        $chave = sha1($html . '|' . $papel . '|' . $orientacao . '|' . $fonte);
        $dir = self::pastaArquivos();
        $entrada = $dir . DIRECTORY_SEPARATOR . 'html_' . $chave . '.html';
        $saida = $dir . DIRECTORY_SEPARATOR . 'pdf_' . $chave . '_' . substr(sha1(json_encode(self::dono())), 0, 8) . '.pdf';
        if (!is_file($entrada)) file_put_contents($entrada, $html);
        $id = self::pedir('pdf_html', [$entrada, $saida, $papel, $orientacao === 'landscape' ? 'landscape' : 'portrait', $fonte], $saida, $chave, ['nome' => $nome, 'baixar' => $baixar]);
        $base = self::urlApi();
        $estado = $base . '?' . http_build_query(['acao' => 'estado', 'tipo' => 'pdf_html', 'id' => $id]);
        $pronto = $base . '?' . http_build_query(['acao' => 'baixar', 'tipo' => 'pdf_html', 'id' => $id]);
        self::responderFila($id, $estado, $pronto, $nome);
    }

    /** Endereço (a partir da raiz do site) de principal/api/fila_servico.php, para a página que está respondendo (principal/ ou principal/api/). */
    public static function urlApi(): string
    {
        $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/principal/x.php'))), '/');
        return (str_ends_with($dir, '/api') ? $dir : $dir . '/api') . '/fila_servico.php';
    }

    /** Resposta padrão de "pedido na fila": JSON 202 para fetch, página de espera para navegação. */
    public static function responderFila(string $id, string $urlEstado, string $urlPronto, string $titulo): never
    {
        if (self::pedidoPorFetch()) {
            http_response_code(202);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => true, 'fila' => true, 'id' => $id, 'estado' => $urlEstado, 'pronto' => $urlPronto], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        self::paginaEspera($urlEstado, $urlPronto, $titulo);
    }

    /** Página de espera: acompanha o pedido e, pronto, abre o resultado no lugar dela (sem diálogos do navegador). */
    public static function paginaEspera(string $urlEstado, string $urlPronto, string $titulo): never
    {
        $t = static fn(string $k, string $pt, string $en, string $es): string => class_exists('IdiomaService') ? IdiomaService::t('comum.fila.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]) : $pt;
        $T = ['gerando' => $t('gerando', 'Gerando o arquivo pelo serviço do servidor...', 'The server service is generating the file...', 'El servicio del servidor está generando el archivo...'),
            'fila' => $t('fila', '{n} pedido(s) na frente.', '{n} request(s) ahead.', '{n} pedido(s) adelante.'),
            'parado' => $t('parado', 'O serviço ainda não começou. Se demorar, confira Administração › Serviços.', 'The service has not started yet. If it takes long, check Administration › Services.', 'El servicio aún no empezó. Si tarda, revise Administración › Servicios.'),
            'erro' => $t('erro', 'Não foi possível gerar o arquivo:', 'Could not generate the file:', 'No fue posible generar el archivo:'),
            'pronto' => $t('pronto', 'Pronto. Abrindo...', 'Ready. Opening...', 'Listo. Abriendo...')];
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e($titulo) . '</title>'
            . '<style>body{margin:0;font:14px/1.5 system-ui,Segoe UI,Arial,sans-serif;color:var(--gp-text, #062143);background:var(--gp-page, #f0f0e8);display:flex;align-items:center;justify-content:center;min-height:100vh}'
            . '.c{background:#fff;border:1px solid var(--gp-border, #e1e1d8);border-radius:10px;padding:22px 26px;max-width:460px;box-shadow:0 2px 10px rgba(0,0,0,.05)}'
            . '.g{display:inline-block;width:18px;height:18px;border:3px solid var(--gp-border, #e1e1d8);border-top-color:var(--gp-primary, #062143);border-radius:50%;animation:r 1s linear infinite;vertical-align:-4px;margin-right:8px}'
            . '@keyframes r{to{transform:rotate(360deg)}}.n{color:var(--gp-muted, #5f6878);font-size:12.5px;margin-top:6px}.erro{color:#b42318}</style></head><body><div class="c"><b>' . $e($titulo) . '</b>'
            . '<div id="m"><span class="g"></span>' . $e($T['gerando']) . '</div><div class="n" id="n"></div></div>'
            . '<script>(function(){var E=' . json_encode($urlEstado, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ',P=' . json_encode($urlPronto, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)
            . ',T=' . json_encode($T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ',ini=Date.now();'
            . 'function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;",\'"\':"&quot;"}[c];});}'
            . 'function ver(){fetch(E,{credentials:"same-origin",cache:"no-store"}).then(function(r){return r.json();}).then(function(j){'
            . 'if(!j||j.ok===false||j.status==="ERRO"){document.getElementById("m").innerHTML=\'<span class="erro">\'+esc(T.erro+" "+((j&&(j.erro||j.message))||""))+"</span>";return;}'
            . 'if(j.pronto){document.getElementById("m").textContent=T.pronto;location.replace(P);return;}'
            . 'var n=document.getElementById("n");n.textContent=(j.na_frente?T.fila.replace("{n}",j.na_frente)+" ":"")+(Date.now()-ini>60000&&j.status==="PENDENTE"?T.parado:"");'
            . 'setTimeout(ver,Date.now()-ini<20000?1000:3000);}).catch(function(){setTimeout(ver,4000);});}ver();})();</script></body></html>';
        exit;
    }

    // ---------------------------------------------------------------- lado do serviço
    /**
     * Atende a fila da trilha até $ate (timestamp). Devolve quantos pedidos atendeu. $log recebe uma linha por pedido.
     * $python: executável do Python (copia, comparar); $php: executável do PHP CLI (pdf_html, texto).
     */
    public static function atender(string $trilha, int $ate, ?string $python, string $php, callable $log): int
    {
        $dir = self::pasta($trilha);
        self::limpar($dir);
        $feitos = 0;
        while (time() < $ate - 3) {
            $marcas = glob($dir . DIRECTORY_SEPARATOR . '*.pendente') ?: [];
            if (!$marcas) break;
            usort($marcas, static fn($a, $b) => (int)@filemtime($a) <=> (int)@filemtime($b));
            $pegou = null;
            foreach ($marcas as $m) {
                $proc = substr($m, 0, -strlen('.pendente')) . '.processando';
                if (@rename($m, $proc)) { $pegou = $proc; break; }
            }
            if ($pegou === null) break;
            $id = basename($pegou, '.processando');
            $arq = $dir . DIRECTORY_SEPARATOR . $id . '.json';
            $p = json_decode((string)@file_get_contents($arq), true);
            if (!is_array($p) || (self::TIPOS[$p['tipo'] ?? ''] ?? '') !== $trilha) { @unlink($pegou); continue; }
            $p['status'] = 'PROCESSANDO'; $p['inicio'] = date('Y-m-d H:i:s'); self::gravar($arq, $p);
            $ini = microtime(true);
            try {
                $cmd = self::comando($p, $python, $php);
                $r = self::executar($cmd, self::pastaArquivos(), self::TEMPO[$p['tipo']]);
                $saida = null;
                foreach (preg_split('/\R/', $r['saida']) ?: [] as $l) if (str_starts_with(trim($l), '{')) $saida = json_decode(trim($l), true);
                if ($r['tempo_esgotado']) throw new RuntimeException('Tempo máximo excedido.');
                if ($r['codigo'] !== 0 || !is_file((string)$p['saida'])) throw new RuntimeException(trim((is_array($saida) && !empty($saida['erro']) ? $saida['erro'] : '') . ' ' . mb_substr(trim($r['erro']), -600)) ?: 'Falhou (código ' . $r['codigo'] . ').');
                $p['status'] = 'CONCLUIDO'; $p['resultado'] = is_array($saida) ? $saida : null; $p['erro'] = null;
            } catch (Throwable $e) {
                $p['status'] = 'ERRO'; $p['erro'] = mb_substr($e->getMessage(), 0, 1000);
            }
            $p['fim'] = date('Y-m-d H:i:s'); $p['segundos'] = round(microtime(true) - $ini, 1);
            self::gravar($arq, $p);
            @unlink($pegou);
            $log(sprintf('FILA %s %s %s %.1fs%s', $p['tipo'], $id, $p['status'], $p['segundos'], $p['erro'] ? ' | ' . $p['erro'] : ''));
            // Migração 444: o PDF de emissão / assinado da assinatura interna é gravado no banco da empresa assim que fica pronto
            if (($p['extra']['retorno'] ?? '') === 'assinatura' && is_file(__DIR__ . '/VisualizadorAssinatura.php')) {
                try { require_once __DIR__ . '/VisualizadorAssinatura.php'; VisualizadorAssinatura::retornoFila($p); }
                catch (Throwable $e) { $log('FILA assinatura ' . $id . ' retorno: ' . $e->getMessage()); }
            }
            // Migração 448: relatório final da NC pronto → anexos da ocorrência + pedido de assinatura da política de documentos
            if (($p['extra']['retorno'] ?? '') === 'politica' && is_file(__DIR__ . '/DocumentoPolitica.php')) {
                try { require_once __DIR__ . '/DocumentoPolitica.php'; DocumentoPolitica::retornoFila($p); }
                catch (Throwable $e) { $log('FILA politica ' . $id . ' retorno: ' . $e->getMessage()); }
            }
            $feitos++;
        }
        return $feitos;
    }

    /** Comando do tipo (lista fechada) com os argumentos do pedido, conferidos: só arquivos dentro de storage/. */
    private static function comando(array $p, ?string $python, string $php): array
    {
        $raiz = dirname(__DIR__);
        $storage = realpath($raiz . DIRECTORY_SEPARATOR . 'storage') ?: ($raiz . DIRECTORY_SEPARATOR . 'storage');
        $dentro = static function (string $c) use ($storage): bool {
            $r = realpath($c) ?: realpath(dirname($c));
            return $r !== false && stripos(str_replace('/', '\\', $r), str_replace('/', '\\', $storage)) === 0;
        };
        $args = (array)$p['args'];
        $s = $raiz . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR;
        switch ($p['tipo']) {
            case 'copia':     // <pdf de origem (GED ou prévia)> <saida.pdf> <spec.json>
                if ($python === null) throw new RuntimeException('Python não encontrado.');
                if (count($args) !== 3 || !is_file($args[0]) || !$dentro($args[1]) || !$dentro($args[2])) throw new RuntimeException('Pedido inválido.');
                return [$python, $s . 'visualizador_copia.py', $args[0], $args[1], $args[2]];
            case 'comparar':  // <texto_a.json> <texto_b.json> <saida.json>
                if ($python === null) throw new RuntimeException('Python não encontrado.');
                if (count($args) !== 3 || !$dentro($args[0]) || !$dentro($args[1]) || !$dentro($args[2])) throw new RuntimeException('Pedido inválido.');
                return [$python, $s . 'visualizador_comparar.py', $args[0], $args[1], $args[2]];
            case 'pdf_html':  // <entrada.html> <saida.pdf> <papel> <orientacao> <fonte>
                if (count($args) !== 5 || !$dentro($args[0]) || !$dentro($args[1])) throw new RuntimeException('Pedido inválido.');
                return [$php, $s . 'fila-pdf-html.php', $args[0], $args[1], $args[2], $args[3], $args[4]];
            case 'texto':     // <arquivo do GED> <saida.txt>
                if (count($args) !== 2 || !is_file($args[0]) || !$dentro($args[1])) throw new RuntimeException('Pedido inválido.');
                return [$php, $s . 'fila-texto.php', $args[0], $args[1]];
        }
        throw new RuntimeException('Tipo desconhecido.');
    }

    /** Executa sem shell, com tempo máximo (mata a árvore de processos no Windows). */
    private static function executar(array $cmd, string $pasta, int $segundos): array
    {
        $out = tempnam($pasta, 'fo_'); $err = tempnam($pasta, 'fe_');
        $p = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, $pasta, null, ['bypass_shell' => true]);
        if (!is_resource($p)) { @unlink($out); @unlink($err); throw new RuntimeException('Não foi possível iniciar o processo.'); }
        fclose($pipes[0]);
        $fim = microtime(true) + $segundos; $esgotou = false; $codigo = -1;
        while (true) {
            $st = proc_get_status($p);
            if (!$st['running']) { $codigo = (int)$st['exitcode']; break; }
            if (microtime(true) > $fim) {
                $esgotou = true;
                if (DIRECTORY_SEPARATOR === '\\') @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>NUL'); else @proc_terminate($p, 9);
                break;
            }
            usleep(100000);
        }
        $c = proc_close($p); if ($codigo === -1) $codigo = $c;
        $r = ['codigo' => $codigo, 'saida' => (string)@file_get_contents($out), 'erro' => (string)@file_get_contents($err), 'tempo_esgotado' => $esgotou];
        @unlink($out); @unlink($err);
        return $r;
    }

    /** Pedidos e arquivos com mais de 1 dia saem; pedidos "processando" há mais de 2 h (serviço interrompido) voltam para a fila. */
    private static function limpar(string $dir): void
    {
        static $feito = [];
        if (!empty($feito[$dir])) return;
        $feito[$dir] = true;
        $limite = time() - 86400;
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $f) {
            if ((int)@filemtime($f) >= $limite) continue;
            $p = json_decode((string)@file_get_contents($f), true);
            if (is_array($p) && !empty($p['saida']) && is_file((string)$p['saida'])) @unlink((string)$p['saida']);
            $b = substr($f, 0, -5);
            foreach (['.json', '.pendente', '.processando', '.entregue'] as $x) @unlink($b . $x);
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.processando') ?: [] as $f) if ((int)@filemtime($f) < time() - 7200) @rename($f, substr($f, 0, -strlen('.processando')) . '.pendente');
        foreach (glob(self::pastaArquivos() . DIRECTORY_SEPARATOR . '*') ?: [] as $f) if (is_file($f) && (int)@filemtime($f) < $limite) @unlink($f);
    }

    private static function gravar(string $f, array $d): void
    {
        @file_put_contents($f . '.tmp', json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @rename($f . '.tmp', $f);
    }
}
