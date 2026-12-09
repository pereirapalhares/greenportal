<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/VisualizadorConfig.php';
require_once __DIR__ . '/VisualizadorCarimbos.php';
require_once __DIR__ . '/VisualizadorComentarios.php';
require_once __DIR__ . '/GedTipos.php';

/**
 * Visualizador único — entrega 4 (migração 441): cópia controlada de um PDF para baixar ou imprimir.
 *
 * A cópia sai do servidor com: as marcas d'água marcadas "Aplicar nas cópias" (empresa ou unidade, tipo do documento),
 * os carimbos aplicados (sempre, fazem parte do estado do documento), as marcações dos comentários e um resumo no fim
 * (só se o usuário pedir), o rodapé de controle (quem, quando, código) e o QR de verificação (COPIA_QR).
 * O desenho é feito por scripts/visualizador_copia.py (pypdfium2 + pypdf + segno), chamado aqui sem shell e com tempo
 * máximo; o texto do documento continua selecionável. Cada cópia fica em doc_copias (sp_doc_copia_registrar).
 * Configurações (visualizador_config): COPIA_CONTROLADA (padrão 1: Baixar/Imprimir do visualizador geram a cópia) e
 * COPIA_QR (padrão 1).
 */
final class VisualizadorCopia
{
    private const TEMPO = 600;              // segundos (PDF de 1.000 páginas leva poucos segundos)
    private const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function ligada(PDO $pdo): bool
    {
        try { return (VisualizadorConfig::valor($pdo, 'COPIA_CONTROLADA') ?? '1') !== '0'; } catch (Throwable) { return false; }
    }

    /**
     * QR de verificação na cópia. 09/12/2026 (reunião com o Ricardo): COPIA_QR_TIPOS = tipos de documento do GED que levam o QR
     * (CSV; vazio = todos). Com $tipo, o QR só sai se o tipo estiver na lista.
     */
    public static function qr(PDO $pdo, ?string $tipo = null): bool
    {
        try {
            if ((VisualizadorConfig::valor($pdo, 'COPIA_QR') ?? '1') === '0') return false;
            if ($tipo === null || trim($tipo) === '') return true;
            $tipos = array_values(array_filter(array_map(static fn($x) => strtolower(trim((string)$x)), explode(',', (string)(VisualizadorConfig::valor($pdo, 'COPIA_QR_TIPOS') ?? '')))));
            return !$tipos || in_array(strtolower(trim($tipo)), $tipos, true);
        } catch (Throwable) { return false; }
    }

    /**
     * Perfis que podem baixar o ARQUIVO ORIGINAL (sem marca d'água) com a cópia controlada ligada (migração 442;
     * Configurações › Visualizador › Geral, chave ORIGINAL_PERFIS, códigos separados por vírgula). Os demais recebem a cópia.
     */
    public static function perfisOriginal(PDO $pdo): array
    {
        try { $v = (string)(VisualizadorConfig::valor($pdo, 'ORIGINAL_PERFIS') ?? ''); } catch (Throwable) { return []; }
        return array_values(array_filter(array_map(static fn($x) => strtoupper(trim($x)), explode(',', $v))));
    }

    public static function podeOriginal(PDO $pdo, string $perfil): bool
    {
        return $perfil !== '' && in_array(strtoupper($perfil), self::perfisOriginal($pdo), true);
    }

    /** O PDF sobre o qual a cópia é feita: o próprio PDF, a foto embrulhada em PDF ou a prévia em PDF já convertida. */
    public static function pdfDe(string $arquivo): ?string
    {
        require_once __DIR__ . '/VisualizadorPrevia.php';
        $ext = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
        if ($ext === 'pdf') return $arquivo;
        if (is_file(__DIR__ . '/VisualizadorImagem.php')) {
            require_once __DIR__ . '/VisualizadorImagem.php';
            if (VisualizadorImagem::suportada($ext)) return VisualizadorImagem::pdf($arquivo);
        }
        return VisualizadorPrevia::alvo($ext) === 'pdf' ? VisualizadorPrevia::cachePronto(VisualizadorPrevia::chave($arquivo, 'pdf'), 'pdf') : null;
    }

    /** O formato tem cópia controlada (PDF, foto, Office/desenho convertidos)? */
    public static function temCopia(string $nome): bool
    {
        require_once __DIR__ . '/VisualizadorPrevia.php';
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if ($ext === 'pdf' || VisualizadorPrevia::alvo($ext) === 'pdf') return true;
        if (is_file(__DIR__ . '/VisualizadorImagem.php')) { require_once __DIR__ . '/VisualizadorImagem.php'; return VisualizadorImagem::suportada($ext); }
        return false;
    }

    /** Pasta de trabalho das cópias (apagadas logo depois de enviadas). */
    public static function pasta(): string
    {
        $p = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'visualizador' . DIRECTORY_SEPARATOR . 'copias';
        if (!is_dir($p)) @mkdir($p, 0775, true);
        // limpeza de restos com mais de 1 hora
        foreach ((array)@glob($p . DIRECTORY_SEPARATOR . '*') as $f) if (is_file($f) && @filemtime($f) < time() - 3600) @unlink($f);
        return $p;
    }

    public static function python(): ?string
    {
        $env = GreenPortalDatabase::env();
        $cfg = trim((string)($env['GREEN_PYTHON'] ?? (getenv('GREEN_PYTHON') ?: '')), "\"' ");
        foreach ([$cfg, 'E:\\Python37\\python.exe'] as $c) if ($c !== '' && is_file($c)) return $c;
        if (DIRECTORY_SEPARATOR === '/') foreach (['/usr/bin/python3', '/usr/local/bin/python3'] as $c) if (is_file($c)) return $c;
        return null;
    }

    public static function codigo(): string
    {
        $s = '';
        for ($i = 0; $i < 8; $i++) $s .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        return substr($s, 0, 4) . '-' . substr($s, 4);
    }

    /** Executa sem shell, com tempo máximo. */
    public static function executar(array $cmd, string $pasta, int $segundos): array
    {
        $tag = bin2hex(random_bytes(6));
        $out = $pasta . DIRECTORY_SEPARATOR . $tag . '.out'; $err = $pasta . DIRECTORY_SEPARATOR . $tag . '.err';
        $pipes = [];
        $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, $pasta, null, ['bypass_shell' => true]);
        if (!is_resource($p)) return ['codigo' => -1, 'saida' => '', 'erro' => 'proc_open'];
        fclose($pipes[0]);
        $ini = microtime(true); $codigo = -1;
        while (true) {
            $st = proc_get_status($p);
            if (!$st['running']) { $codigo = (int)$st['exitcode']; break; }
            if (microtime(true) - $ini > $segundos) {
                if (DIRECTORY_SEPARATOR === '\\') @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>NUL'); else @proc_terminate($p, 9);
                $codigo = -2; break;
            }
            usleep(100000);
        }
        proc_close($p);
        $r = ['codigo' => $codigo, 'saida' => trim((string)@file_get_contents($out)), 'erro' => trim((string)@file_get_contents($err))];
        @unlink($out); @unlink($err);
        return $r;
    }

    private static function data(string $s): string
    {
        $t = strtotime($s);
        if (!$t) return $s;
        return date('H:i:s', $t) === '00:00:00' ? date('d/m/Y', $t) : date('d/m/Y H:i', $t); // prazo é só data
    }

    /**
     * Gera a cópia. $ctx: usuario, codusuario, login, perfil, empresa, idioma, ip, base_url (para o QR).
     * $textos: rótulos já traduzidos (rodape, resumo_titulo, pagina, situacoes...). Devolve ['arquivo' => caminho, 'codigo' =>, 'paginas' =>].
     * @throws RuntimeException
     */
    /**
     * 05/12/2026: a cópia é gerada pelo serviço (FilaServico, tipo "copia", trilha 1 — scripts/visualizador-worker.php), não
     * mais dentro da requisição. preparar() monta tudo o que depende do banco e da sessão (marcas, carimbos, comentários,
     * textos, código) e grava a especificação; o serviço só roda o visualizador_copia.py; registrar() grava a cópia em
     * doc_copias quando ela é entregue.
     * Devolve ['spec', 'saida', 'pdf', 'codigo', 'nome', 'registro' (dados para registrar)].
     */
    public static function preparar(PDO $pdo, string $pdf, string $tipo, int $valor, string $arquivo, string $acao, bool $comMarcacoes, array $ctx, array $textos, ?string $origem = null): array
    {
        $pasta = self::pasta();
        $unidade = GedTipos::unidade($pdo, $tipo, $valor);
        $documento = (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', $arquivo);
        $ctxM = $ctx + ['documento' => $documento, 'unidade' => $unidade > 0 ? (VisualizadorCarimbos::unidades($pdo)[$unidade] ?? '') : ''];
        $codigo = self::codigo();
        $agora = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
        $quando = $agora->format(($ctx['idioma'] ?? 'pt') === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i');

        // marcas d'água das cópias
        $marcas = [];
        try { $marcas = VisualizadorCarimbos::marcasTela($pdo, $tipo, $unidade, $ctxM, 'COPIAS'); } catch (Throwable) { /* sem a migração 440 */ }

        // carimbos (sempre) e marcações (se pedido): comentários não cancelados do arquivo
        $itens = []; $linhas = []; $nCarimbos = 0; $nComentarios = 0;
        try {
            $perm = VisualizadorComentarios::permissoes();
            $svc = new VisualizadorComentarios($pdo, (int)($ctx['codusuario'] ?? 0), (string)($ctx['usuario'] ?? ''));
            $todos = $svc->listar($tipo, $valor, $arquivo, ['ver_equipe' => true] + $perm);
            $numero = 0;
            foreach ($todos as $c) {
                if ($c['ferramenta'] === 'CARIMBO') {
                    if (!is_array($c['geometria']) || empty($c['geometria']['carimbo'])) continue;
                    $itens[] = ['pagina' => $c['pagina'], 'ferramenta' => 'CARIMBO', 'geometria' => $c['geometria']];
                    $nCarimbos++;
                    continue;
                }
                if (!$comMarcacoes || !$svc->podeVer(['visibilidade' => $c['visibilidade'], 'codusuario_autor' => $c['codusuario_autor'], 'codusuario_responsavel' => $c['codusuario_responsavel']], $perm)) continue;
                $numero++; $nComentarios++;
                if (is_array($c['geometria'])) $itens[] = ['pagina' => $c['pagina'], 'ferramenta' => $c['ferramenta'], 'geometria' => $c['geometria'], 'cor' => $c['cor'], 'numero' => $numero];
                $resp = [];
                if ($c['respostas'] > 0) foreach ($svc->respostas($c['codcomentario']) as $r) $resp[] = ['autor' => $r['nome'], 'data' => self::data($r['criado_em']), 'texto' => $r['texto']];
                $linhas[] = ['numero' => $numero, 'pagina' => $c['pagina'], 'autor' => $c['autor'], 'data' => self::data($c['criado_em']),
                    'situacao' => $textos['sit_' . $c['situacao']] ?? $c['situacao'], 'cor' => $c['cor'],
                    'texto' => trim($c['texto'] . ($c['responsavel'] !== '' ? "\n" . ($textos['responsavel'] ?? 'Responsável') . ': ' . $c['responsavel'] . ($c['prazo'] !== '' ? ' · ' . ($textos['prazo'] ?? 'Prazo') . ' ' . self::data($c['prazo']) : '') : '')),
                    'respostas' => $resp];
            }
        } catch (Throwable $e) { error_log('copia comentarios: ' . $e->getMessage()); }

        $rotulos = [];
        foreach (VisualizadorCarimbos::CAMPOS as $k) $rotulos[$k] = $textos['campo_' . $k] ?? $k;
        $troca = ['{usuario}' => (string)($ctx['usuario'] ?? ''), '{data}' => $quando, '{codigo}' => $codigo, '{documento}' => $documento, '{empresa}' => (string)($ctx['empresa'] ?? '')];
        $spec = [
            'marcas' => $marcas,
            'rodape' => ['texto' => strtr((string)$textos['rodape'], $troca), 'texto_resumo' => strtr((string)$textos['rodape'], $troca),
                'qr' => self::qr($pdo, $tipo) && !empty($ctx['base_url']) ? rtrim((string)$ctx['base_url'], '/') . '/principal/verificar_copia.php?c=' . rawurlencode($codigo) : null],
            'rotulos' => $rotulos,
            'itens' => $itens,
            'resumo' => $comMarcacoes ? ['titulo' => $textos['resumo_titulo'] ?? 'Comentários', 'subtitulo' => $documento . ' · ' . count($linhas) . ' ' . ($textos['comentarios'] ?? 'comentário(s)') . ' · ' . $quando,
                'pagina' => $textos['pagina'] ?? 'Página', 'vazio' => $textos['resumo_vazio'] ?? '-', 'linhas' => $linhas] : null,
        ];
        $base = $pasta . DIRECTORY_SEPARATOR . str_replace('-', '', $codigo);
        file_put_contents($base . '.json', json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return ['spec' => $base . '.json', 'saida' => $base . '.pdf', 'pdf' => $pdf, 'codigo' => $codigo,
            'nome' => pathinfo($documento, PATHINFO_FILENAME) . ' - ' . $codigo . '.pdf',
            'registro' => ['codigo' => $codigo, 'tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'hash_origem' => (string)sha1_file($origem ?? $pdf), // o arquivo do GED (não o PDF intermediário)
                'acao' => $acao === 'IMPRIMIR' ? 'IMPRIMIR' : 'BAIXAR', 'com_marcacoes' => $comMarcacoes ? 1 : 0,
                'marcas' => count($marcas), 'carimbos' => $nCarimbos, 'comentarios' => $nComentarios,
                'qr' => $spec['rodape']['qr'] !== null, 'unidade' => $unidade, 'codigos_marcas' => array_column($marcas, 'codigo'),
                'usuario_nome' => (string)($ctx['usuario'] ?? ''), 'ip' => (string)($ctx['ip'] ?? ''), 'codusuario' => (int)($ctx['codusuario'] ?? 0)]];
    }

    /** Grava a cópia entregue em doc_copias (o código do rodapé e do QR). $res = resultado do visualizador_copia.py. */
    public static function registrar(PDO $pdo, array $reg, array $res): void
    {
        GreenPortalDatabase::call($pdo, 'CALL sp_doc_copia_registrar(?,?)', [json_encode([
            'codigo' => $reg['codigo'], 'tipo' => $reg['tipo'], 'valor' => $reg['valor'], 'arquivo' => $reg['arquivo'], 'hash_origem' => $reg['hash_origem'],
            'paginas' => (int)($res['paginas'] ?? 0), 'acao' => $reg['acao'], 'com_marcacoes' => $reg['com_marcacoes'],
            'marcas' => $reg['marcas'], 'carimbos' => $reg['carimbos'], 'comentarios' => $reg['comentarios'],
            'detalhes' => json_encode(['segundos' => $res['segundos'] ?? null, 'qr' => $reg['qr'], 'unidade' => $reg['unidade'], 'marcas' => $reg['codigos_marcas'], 'servico' => true], JSON_UNESCAPED_UNICODE),
            'usuario_nome' => $reg['usuario_nome'], 'ip' => $reg['ip'],
        ], JSON_UNESCAPED_UNICODE), (int)$reg['codusuario']]);
    }

    /** Geração direta (só para scripts de linha de comando, ex.: testes da migração): preparar + Python + registrar. */
    public static function gerar(PDO $pdo, string $pdf, string $tipo, int $valor, string $arquivo, string $acao, bool $comMarcacoes, array $ctx, array $textos, ?string $origem = null): array
    {
        $python = self::python();
        $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'visualizador_copia.py';
        if ($python === null || !is_file($script)) throw new RuntimeException('python');
        $p = self::preparar($pdo, $pdf, $tipo, $valor, $arquivo, $acao, $comMarcacoes, $ctx, $textos, $origem);
        $r = self::executar([$python, $script, $pdf, $p['saida'], $p['spec']], self::pasta(), self::TEMPO);
        @unlink($p['spec']);
        $res = json_decode($r['saida'], true);
        if ($r['codigo'] !== 0 || !is_array($res) || empty($res['ok']) || !is_file($p['saida'])) {
            @unlink($p['saida']);
            error_log('visualizador copia: codigo ' . $r['codigo'] . ' ' . substr($r['erro'], -1500));
            throw new RuntimeException('gerar');
        }
        self::registrar($pdo, $p['registro'], $res);
        return ['arquivo' => $p['saida'], 'codigo' => $p['codigo'], 'paginas' => (int)($res['paginas'] ?? 0), 'nome' => $p['nome']];
    }

    /** Dados da cópia pelo código (tela de verificação), ou null. */
    public static function buscar(PDO $pdo, string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if (!preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $codigo)) return null;
        $r = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => 'vw_doc_copias', 'f' => json_encode(['codigo' => ['value' => $codigo, 'exact' => true]])]);
        foreach ($r as $x) if (strtoupper((string)$x['codigo']) === $codigo) return $x;
        return null;
    }
}
