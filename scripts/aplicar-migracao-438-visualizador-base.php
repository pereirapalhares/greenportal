<?php
declare(strict_types=1);

/*
 * Migração 438 (04/12/2026) — Visualizador único, ENTREGA 1: base e desempenho para documentos grandes
 * (Requisitos do visualizador v1.5: VIS-01 a 05, 07, 10; PERF-01 a 08, 10 a 12, 15 a 17; SRV-01 a 05).
 *
 * Universal:
 *   1. database/438_visualizador_preparo.sql — fila visualizador_preparo, sp_visualizador_preparo_pedir/proximo/concluir e a view;
 *   2. serviço VISUALIZADOR_PREPARO no orquestrador (trilha 2, ordem 15, a cada 1 min): scripts/visualizador-preparo-worker.php;
 *   3. Ajuda da transação VISUALIZADOR (botão ? do visualizador), em PT/EN/ES.
 * Em cada empresa (banco g*_dbp com usuários):
 *   4. database/438_visualizador_config.sql — visualizador_config (+ histórico), vw_visualizador_config, sp_visualizador_config_salvar.
 *   5. --ligar=gatlas_dbp[,outro]   liga o visualizador novo NESSAS empresas (NOVO_VISUALIZADOR = 1);
 *      --desligar=gatlas_dbp        volta ao visualizador atual. Sem as opções, nada muda: o visualizador atual continua em todas.
 * No fim, mostra o diagnóstico do serviço de preparo (Python + pypdfium2 + Pillow).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-438-visualizador-base.php [--simular] [--banco=gatlas_dbp] [--ligar=gatlas_dbp] [--desligar=...]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$lista = static function (string $nome) use ($args): ?array {
    foreach ($args as $a) if (str_starts_with($a, '--' . $nome . '=')) return array_values(array_filter(array_map('trim', explode(',', strtolower(substr($a, strlen($nome) + 3))))));
    return null;
};
$soBancos = $lista('banco'); $ligar = $lista('ligar') ?? []; $desligar = $lista('desligar') ?? [];
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '438', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];
$blocosSql = static function (string $arquivo): array {
    $sql = (string)file_get_contents(dirname(__DIR__) . '/database/' . $arquivo);
    $out = [];
    foreach (preg_split('/^-- @@\s*$/m', $sql) ?: [] as $b) {
        $cmd = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b));
        if ($cmd !== '') $out[] = $cmd;
    }
    return $out;
};

// ---------------------------------------------------------------- universal
try {
    $u = GreenPortalDatabase::connect($env, $bancoUniversal, 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $blocos = $blocosSql('438_visualizador_preparo.sql');
    $existia = MigracaoCrud::existe($u, 'visualizador_preparo');
    if ($simular) $rel['universal']['fila_preparo'] = ($existia ? 'já existe (procedures e view serão regravadas)' : 'será criada') . ' — ' . count($blocos) . ' comandos';
    else { foreach ($blocos as $b) $u->exec($b); $rel['universal']['fila_preparo'] = ($existia ? 'mantida; procedures e view regravadas' : 'criada') . ' — ' . count($blocos) . ' comandos'; }

    $servico = ['codigo' => 'VISUALIZADOR_PREPARO', 'nome' => 'Visualizador: preparo de PDFs', 'trilha' => 2, 'ordem' => 15, 'ativo' => 1,
        'script' => 'scripts/visualizador-preparo-worker.php', 'argumentos' => null, 'intervalo_min' => 1, 'horario' => null, 'dias_semana' => null,
        'janela_inicio' => null, 'janela_fim' => null, 'limite_seg' => 1200,
        'descricao' => 'Prepara cada PDF uma vez por revisão para o visualizador: tamanho das páginas, miniaturas e texto por página (busca no servidor). Migração 438.'];
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe (migração 352): o serviço VISUALIZADOR_PREPARO não foi cadastrado.';
    elseif (MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'VISUALIZADOR_PREPARO'])) $rel['universal']['orq_servicos'] = 'VISUALIZADOR_PREPARO já cadastrado (mantido)';
    elseif ($simular) $rel['universal']['orq_servicos'] = 'VISUALIZADOR_PREPARO será cadastrado (trilha 2, ordem 15, a cada 1 min)';
    else {
        MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip(MigracaoCrud::colunas($u, 'orq_servicos'))));
        $rel['universal']['orq_servicos'] = 'VISUALIZADOR_PREPARO cadastrado (trilha 2, ordem 15, a cada 1 min)';
    }

    // Ajuda da transação VISUALIZADOR
    $def = require dirname(__DIR__) . '/database/438_ajuda_visualizador.php';
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['avisos'][] = 'sem a tabela ajuda_transacoes: ajuda não gravada';
    else foreach ($def['telas'] as $transacao => $tela) {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) { $dados['titulo_' . $lg] = $tela['titulo'][$lg]; $dados['texto_' . $lg] = '<!-- ' . $def['marca'] . " -->\n" . $tela[$lg] . "\n<!-- /" . $def['marca'] . ' -->'; }
        $atual = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $transacao]) as $r) if (strcasecmp((string)($r['transacao'] ?? ''), $transacao) === 0) { $atual = $r; break; }
        $igual = $atual !== null;
        if ($atual !== null) foreach ($dados as $k => $v) if ((string)($atual[$k] ?? '') !== $v) $igual = false;
        if ($igual) { $rel['universal']['ajuda'][$transacao] = 'igual'; continue; }
        $acao = $atual === null ? 'incluída' : 'trocada';
        if ($simular) { $rel['universal']['ajuda'][$transacao] = 'será ' . $acao; continue; }
        if ($atual === null) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $transacao] + $dados + ['ativo' => 1]);
        else {
            $chave = ['transacao' => (string)$atual['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($atual[$pk]) && $atual[$pk] !== '') { $chave = [$pk => $atual[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        }
        $rel['universal']['ajuda'][$transacao] = $acao;
    }
    if (!is_file(dirname(__DIR__) . '/scripts/visualizador-preparo-worker.php')) $rel['avisos'][] = 'scripts/visualizador-preparo-worker.php não encontrado';
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE 'g%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && $b !== 'glegislacao_dbp' && ($soBancos === null || in_array(strtolower((string)$b), $soBancos, true))));
foreach (array_merge($ligar, $desligar, $soBancos ?? []) as $pedido) if (!in_array($pedido, array_map('strtolower', $bancos), true)) $rel['avisos'][] = "banco $pedido não encontrado (ou fora de --banco)";
$blocosEmpresa = $blocosSql('438_visualizador_config.sql');

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $existia = MigracaoCrud::existe($pdo, 'visualizador_config');
        if ($simular) $info['objetos'] = $existia ? 'já instalados (view e procedure serão regravadas)' : 'serão criados (' . count($blocosEmpresa) . ' comandos)';
        else { foreach ($blocosEmpresa as $b) $pdo->exec($b); $info['objetos'] = $existia ? 'regravados (configuração mantida)' : 'criados'; }
        $b = strtolower((string)$banco);
        $novo = in_array($b, $ligar, true) ? '1' : (in_array($b, $desligar, true) ? '0' : null);
        if ($novo !== null) {
            if ($simular) $info['visualizador_novo'] = $novo === '1' ? 'será LIGADO' : 'será desligado';
            else {
                $q = $pdo->prepare('CALL sp_visualizador_config_salvar(?,?,?,?)'); $q->execute(['NOVO_VISUALIZADOR', $novo, null, 'migracao-438']); $q->closeCursor();
                $info['visualizador_novo'] = $novo === '1' ? 'LIGADO' : 'desligado';
            }
        } elseif ($existia) {
            $q = $pdo->query("SELECT valor FROM vw_visualizador_config WHERE chave = 'NOVO_VISUALIZADOR'"); $v = $q->fetchColumn(); $q->closeCursor();
            $info['visualizador_novo'] = $v === '1' ? 'ligado (mantido)' : 'desligado (mantido)';
        } else $info['visualizador_novo'] = 'desligado (visualizador atual)';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_438_visualizador' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
if ($rel['ok'] && !$simular) {
    echo PHP_EOL . 'Diagnóstico do serviço de preparo:' . PHP_EOL;
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . DIRECTORY_SEPARATOR . 'visualizador-preparo-worker.php') . ' --diagnostico');
}
exit($rel['ok'] ? 0 : 1);
