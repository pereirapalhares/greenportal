<?php
declare(strict_types=1);

/*
 * Migração 441 (05/12/2026) — Visualizador único, ENTREGA 4: cópia controlada para baixar e imprimir, com marca d'água,
 * carimbos, marcações (se o usuário pedir), rodapé de controle e QR de verificação (Requisitos do visualizador v1.5).
 *
 * Universal: ajudas VISUALIZADOR e SETUP_VISUALIZADOR trocadas (cópia controlada, QR, aba Cópias emitidas).
 * Em cada empresa (banco g*_dbp com usuários): database/441_visualizador_copias.sql — doc_copias, vw_doc_copias e
 * sp_doc_copia_registrar. A cópia controlada fica LIGADA por padrão (COPIA_CONTROLADA e COPIA_QR = 1 quando não gravadas);
 * desligue por empresa em Configurações › Visualizador › Geral. Sem nenhum serviço novo: a cópia é gerada na hora do pedido.
 *
 * Programas no servidor (o script confere): o Python do preparo (GREEN_PYTHON ou E:\Python37\python.exe) com pypdfium2,
 * pypdf e segno:   E:\Python37\python.exe -m pip install "pypdf==3.17.4" segno
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-441-visualizador-copias.php [--simular] [--banco=gcrown_dbp] [--testar=arquivo.pdf]
 * --testar gera uma cópia de teste do PDF informado em storage\runtime\visualizador\copias (sem gravar nada no banco).
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorCopia.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$lista = static function (string $nome) use ($args): ?array {
    foreach ($args as $a) if (str_starts_with($a, '--' . $nome . '=')) return array_values(array_filter(array_map('trim', explode(',', substr($a, strlen($nome) + 3)))));
    return null;
};
$soBancos = ($b = $lista('banco')) ? array_map('strtolower', $b) : null;
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '441', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'programas' => [], 'universal' => [], 'bancos' => []];

// executa sem shell (no Windows o cmd /c atrapalha as aspas)
$rodar = static function (array $cmd): array {
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($p)) return [1, 'proc_open'];
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($p), trim((string)$out)];
};

// ---------------------------------------------------------------- programas (Python e módulos)
$py = VisualizadorCopia::python();
$script = dirname(__DIR__) . '/scripts/visualizador_copia.py';
if ($py === null) { $rel['ok'] = false; $rel['programas']['python'] = 'NÃO ENCONTRADO (GREEN_PYTHON no .env ou E:\\Python37\\python.exe)'; }
else {
    $rel['programas']['python'] = $py;
    foreach (['pypdfium2' => 'pypdfium2', 'pypdf' => 'pypdf==3.17.4', 'segno' => 'segno'] as $mod => $pip) {
        [$c, $o] = $rodar([$py, '-c', 'import ' . $mod . ";print(getattr(" . $mod . ",'__version__','ok'))"]);
        $rel['programas'][$mod] = $c === 0 ? $o : 'FALTANDO -> ' . $py . ' -m pip install "' . $pip . '"';
        if ($c !== 0) $rel['avisos'][] = 'instale ' . $pip . ' no Python do servidor (sem ele a cópia controlada não é gerada)';
    }
    $teste = ($t = $lista('testar')) ? $t[0] : null;
    if ($teste !== null) {
        if (!is_file($teste)) $rel['programas']['teste'] = 'arquivo não encontrado: ' . $teste;
        else {
            $dir = VisualizadorCopia::pasta();
            $spec = $dir . DIRECTORY_SEPARATOR . 'teste.json'; $saida = $dir . DIRECTORY_SEPARATOR . 'teste_copia.pdf';
            file_put_contents($spec, json_encode(['marcas' => [['texto' => 'TESTE · CÓPIA CONTROLADA', 'cor' => '#c62828', 'opacidade' => 0.15, 'tamanho' => 36, 'rotacao' => -35, 'posicao' => 'CENTRO']],
                'rodape' => ['texto' => 'Teste da migração 441 · código TEST-0000', 'qr' => 'https://example.invalid/verificar_copia.php?c=TEST-0000'], 'itens' => [], 'resumo' => null], JSON_UNESCAPED_UNICODE));
            $ini = microtime(true);
            [$c, $o] = $rodar([$py, $script, $teste, $saida, $spec]);
            @unlink($spec);
            $rel['programas']['teste'] = ($c === 0 ? 'OK em ' . round(microtime(true) - $ini, 1) . ' s -> ' . $saida : 'ERRO') . ' ' . substr($o, -600);
        }
    }
}

// ---------------------------------------------------------------- universal: ajudas
try {
    $u = (new MenuCatalogoService($env))->universal();
    $def = require dirname(__DIR__) . '/database/441_ajuda_visualizador.php';
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['avisos'][] = 'sem ajuda_transacoes: ajudas não gravadas';
    else foreach ($def['telas'] as $transacao => $tela) {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) { $dados['titulo_' . $lg] = $tela['titulo'][$lg]; $dados['texto_' . $lg] = '<!-- ' . $def['marca'] . " -->\n" . $tela[$lg] . "\n<!-- /" . $def['marca'] . ' -->'; }
        $a = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $transacao]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $transacao) === 0) { $a = $x; break; }
        $igual = $a !== null;
        if ($a !== null) foreach ($dados as $k => $v) if ((string)($a[$k] ?? '') !== $v) $igual = false;
        if ($igual) { $rel['universal']['ajuda'][$transacao] = 'igual'; continue; }
        $acao = $a === null ? 'incluída' : 'trocada';
        if ($simular) { $rel['universal']['ajuda'][$transacao] = 'será ' . $acao; continue; }
        if ($a === null) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $transacao] + $dados + ['ativo' => 1]);
        else {
            $chave = ['transacao' => (string)$a['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        }
        $rel['universal']['ajuda'][$transacao] = $acao;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$universalNome = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE 'g%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $universalNome && $b !== 'glegislacao_dbp' && ($soBancos === null || in_array(strtolower((string)$b), $soBancos, true))));
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/441_visualizador_copias.sql');
$blocos = [];
foreach (preg_split('/^-- @@\s*$/m', $sql) ?: [] as $b) { $c = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($c !== '') $blocos[] = $c; }

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $existia = MigracaoCrud::existe($pdo, 'doc_copias');
        if ($simular) $info['objetos'] = $existia ? 'já instalados (view e procedure serão regravadas)' : 'serão criados (' . count($blocos) . ' comandos)';
        else { foreach ($blocos as $b) $pdo->exec($b); $info['objetos'] = $existia ? 'regravados (cópias mantidas)' : 'criados'; }
        $info['copia_controlada'] = MigracaoCrud::existe($pdo, 'visualizador_config') ? (VisualizadorCopia::ligada($pdo) ? 'ligada' : 'desligada') . ' (QR ' . (VisualizadorCopia::qr($pdo) ? 'ligado' : 'desligado') . ')' : 'sem a migração 438';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_441_copias' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
