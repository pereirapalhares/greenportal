<?php
declare(strict_types=1);

/*
 * Migração 442 (05/12/2026) — Visualizador único, ENTREGA 5: fecha as saídas do arquivo original e leva as fotos ao
 * visualizador novo. Não cria tabela: o código já está publicado; esta migração só
 *   - confere o Python do servidor (pypdfium2 e Pillow, usados para embrulhar fotos em PDF) e, com --testar=foto.jpg, embrulha uma;
 *   - troca as ajudas VISUALIZADOR e SETUP_VISUALIZADOR (fotos, original restrito);
 *   - em cada empresa, se ainda não houver, grava ORIGINAL_PERFIS = ADMINISTRADOR,ADM_DA_EMPRESA (perfis que podem baixar
 *     o arquivo original sem marca d'água). Mude em Configurações › Visualizador › Geral. --sem-original-padrao não grava.
 * O que muda para os usuários (empresas com a cópia controlada ligada): Baixar (visualizador, lista de arquivos do GED,
 * Busca de documentos) entrega a cópia controlada; o original só para os perfis de ORIGINAL_PERFIS e quem enviou o arquivo;
 * planilhas, textos e mídia ficam só para ver; a API antiga api/ged_arquivos.php foi desativada.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-442-visualizador-original-fotos.php [--simular] [--banco=gcrown_dbp] [--sem-original-padrao] [--testar=foto.jpg]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorConfig.php';
require_once dirname(__DIR__) . '/classes/VisualizadorCopia.php';
require_once dirname(__DIR__) . '/classes/VisualizadorImagem.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$semPadrao = in_array('--sem-original-padrao', $args, true);
$lista = static function (string $nome) use ($args): ?array {
    foreach ($args as $a) if (str_starts_with($a, '--' . $nome . '=')) return array_values(array_filter(array_map('trim', explode(',', substr($a, strlen($nome) + 3)))));
    return null;
};
$soBancos = ($b = $lista('banco')) ? array_map('strtolower', $b) : null;
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '442', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'programas' => [], 'universal' => [], 'bancos' => []];

// executa sem shell (no Windows o cmd /c atrapalha as aspas)
$rodar = static function (array $cmd): array {
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($p)) return [1, 'proc_open'];
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($p), trim((string)$out)];
};

// ---------------------------------------------------------------- programas
$py = VisualizadorCopia::python();
if ($py === null) { $rel['ok'] = false; $rel['programas']['python'] = 'NÃO ENCONTRADO'; }
else {
    $rel['programas']['python'] = $py;
    foreach (['pypdfium2' => 'pypdfium2', 'PIL' => 'pillow'] as $mod => $pip) {
        [$c, $o] = $rodar([$py, '-c', 'import ' . $mod . ";print(getattr(" . $mod . ",'__version__','ok'))"]);
        $rel['programas'][$mod] = $c === 0 ? $o : 'FALTANDO -> ' . $py . ' -m pip install ' . $pip;
    }
    if (($t = $lista('testar')) && is_file($t[0])) {
        $ini = microtime(true); $pdf = VisualizadorImagem::pdf($t[0]);
        $rel['programas']['teste_foto'] = $pdf ? 'OK em ' . round(microtime(true) - $ini, 1) . ' s -> ' . $pdf : 'ERRO (veja o php_error.log)';
    }
}

// ---------------------------------------------------------------- universal: ajudas
try {
    $u = (new MenuCatalogoService($env))->universal();
    $def = require dirname(__DIR__) . '/database/442_ajuda_visualizador.php';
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
foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!MigracaoCrud::existe($pdo, 'visualizador_config')) { $info['original'] = 'sem a migração 438 (nada a fazer)'; $rel['bancos'][$banco] = $info; continue; }
        $atual = VisualizadorConfig::valor($pdo, 'ORIGINAL_PERFIS');
        $existentes = [];
        foreach (MigracaoCrud::selecionar($pdo, 'perfis') as $pf) $existentes[strtoupper((string)($pf['codigo'] ?? ''))] = 1;
        $padrao = implode(',', array_values(array_filter(['ADMINISTRADOR', 'ADM_DA_EMPRESA'], static fn($p) => isset($existentes[$p]))));
        if ($atual !== null) $info['original'] = 'já configurado: ' . ($atual === '' ? '(nenhum perfil)' : $atual);
        elseif ($semPadrao) $info['original'] = 'não gravado (--sem-original-padrao): só quem enviou o arquivo baixa o original';
        elseif ($simular) $info['original'] = 'será gravado: ' . $padrao;
        else { VisualizadorConfig::salvar($pdo, 'ORIGINAL_PERFIS', $padrao, 0, 'migracao_442'); $info['original'] = 'gravado: ' . $padrao; }
        $info['copia_controlada'] = MigracaoCrud::existe($pdo, 'doc_copias') ? (VisualizadorCopia::ligada($pdo) ? 'ligada' : 'desligada') : 'sem a migração 441';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_442_original_fotos' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
