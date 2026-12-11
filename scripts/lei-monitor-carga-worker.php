<?php
declare(strict_types=1);

/*
 * Serviço LEI_MONITOR_CARGA (migração 489, 11/12/2026) — atende os pedidos de "Buscar normas novas" da tela
 * Manutenção Legal › Fontes de acompanhamento das leis (glegislacao_dbp.lei_monitor_carga).
 * Roda pelo orquestrador (trilha 3 = tarefa do Agendador do Windows), a cada 5 minutos; sem pedido, sai na hora.
 *
 * Para cada pedido (o mais antigo primeiro, um por vez):
 *   SIMULAR → scripts/lei-monitor-internacional.php --fonte=X [--zip=arquivo anexado] — baixa a base aberta (cache de 30 dias),
 *             roda o funil e guarda o resultado no pedido (RESUMO). Nada vai para o Acompanhamento das leis.
 *   GRAVAR  → o mesmo com --gravar e o mesmo arquivo da simulação: as candidatas ALTA/MÉDIA que não estão no catálogo nem na fila
 *             entram em lei_monitor_achado (NOVA_NORMA, PENDENTE) para o ADMINISTRADOR confirmar. Nunca altera o catálogo.
 * Pedido RODANDO há mais de 2 horas (processo morto) vira ERRO.
 * Uso manual: php scripts\lei-monitor-carga-worker.php [--simular]   (--simular: só mostra os pedidos que atenderia)
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

date_default_timezone_set('America/Sao_Paulo');
@set_time_limit(0);
ini_set('memory_limit', '1024M');
$simular = in_array('--simular', $argv ?? [], true);
$raiz = dirname(__DIR__);
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'modo' => $simular ? 'SIMULACAO' : 'EXECUTAR', 'pedidos' => []];
$sair = static function (array $r): never { echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL; exit($r['ok'] ? 0 : 1); };

// um worker por vez (o orquestrador já garante, mas a execução manual também pode acontecer)
@mkdir($raiz . '/storage/runtime', 0775, true);
$trava = fopen($raiz . '/storage/runtime/lei-monitor-carga.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) $sair($rel + ['mensagem' => 'outro worker de carga está rodando']);

try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_carga')) $sair($rel + ['mensagem' => 'lei_monitor_carga não existe (migração 489): nada a fazer']);
    $todos = array_map(static fn($l) => array_change_key_case($l, CASE_UPPER), MigracaoCrud::selecionar($leg, 'vw_lei_monitor_carga'));

    // RODANDO há mais de 2 h: processo morreu
    foreach ($todos as $p) if ((string)$p['SITUACAO'] === 'RODANDO' && strtotime((string)$p['INICIO_EM']) < time() - 7200) {
        $rel['pedidos'][] = ['codcarga' => (int)$p['CODCARGA'], 'acao' => 'RODANDO há mais de 2 h → ERRO'];
        if (!$simular) MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => (int)$p['CODCARGA']], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'O serviço parou no meio da carga (mais de 2 horas sem terminar). Peça de novo.']);
    }
    $fila = array_values(array_filter($todos, static fn($p) => (string)$p['SITUACAO'] === 'PEDIDO'));
    usort($fila, static fn($a, $b) => (int)$a['CODCARGA'] <=> (int)$b['CODCARGA']);
    if (!$fila) $sair($rel + ['mensagem' => 'nenhum pedido']);
    if ($simular) { foreach ($fila as $p) $rel['pedidos'][] = ['codcarga' => (int)$p['CODCARGA'], 'fonte' => $p['FONTE'], 'modo' => $p['MODO'], 'acao' => 'seria atendido']; $sair($rel); }

    $php = PHP_BINARY;
    if (stripos(basename($php), 'php') === false || !is_file($php)) $php = 'E:\\wamp\\bin\\php\\php8.4.15\\php.exe';
    foreach ($fila as $p) {
        $id = (int)$p['CODCARGA']; $fonte = (string)$p['FONTE']; $modo = (string)$p['MODO'] === 'GRAVAR' ? 'GRAVAR' : 'SIMULAR';
        $t0 = microtime(true);
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'RODANDO', 'INICIO_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'Rodando…']);
        $pasta = $raiz . '/storage/lei_monitor/intl/' . preg_replace('/[^A-Z0-9_]/', '', strtoupper($fonte));
        @mkdir($pasta, 0775, true);
        $saida = $pasta . '/carga-' . $id . '.json';
        $cmd = [$php, $raiz . '/scripts/lei-monitor-internacional.php', '--fonte=' . $fonte, '--amostra=10'];
        $arq = (string)($p['ARQUIVO'] ?? '');
        if ($arq !== '') {
            if (!is_file($arq)) { MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'O arquivo anexado não está mais no servidor. Anexe de novo.']); continue; }
            $cmd[] = '--zip=' . $arq;
        }
        if ($modo === 'GRAVAR') $cmd[] = '--gravar';
        $nulo = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $erroLog = $pasta . '/carga-' . $id . '.err';
        $proc = proc_open($cmd, [0 => ['file', $nulo, 'r'], 1 => ['file', $saida, 'w'], 2 => ['file', $erroLog, 'w']], $pipes, $raiz, null, ['bypass_shell' => true]);
        $codigo = is_resource($proc) ? proc_close($proc) : -1;
        $j = is_file($saida) ? json_decode((string)file_get_contents($saida), true) : null;
        $dur = (int)round(microtime(true) - $t0);
        if (!is_array($j)) {
            $err = is_file($erroLog) ? trim(mb_substr((string)file_get_contents($erroLog), 0, 600)) : '';
            MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'),
                'MENSAGEM' => mb_substr('O script da carga não devolveu resultado (código ' . $codigo . ', ' . $dur . ' s). ' . $err, 0, 1000)]);
            $rel['pedidos'][] = ['codcarga' => $id, 'situacao' => 'ERRO', 'codigo' => $codigo];
            continue;
        }
        // planilha das candidatas deste pedido (o script sobrescreve candidatas.csv a cada rodada)
        $csv = (string)($j['candidatas_csv'] ?? '');
        if ($csv !== '' && is_file($csv)) @copy($csv, $pasta . '/carga-' . $id . '.csv');
        $fila1 = (array)($j['fila'] ?? []);
        $resumo = [
            'arquivo' => $j['arquivo'] ?? null, 'download' => isset($j['download']) ? array_intersect_key((array)$j['download'], array_flip(['url', 'api_http', 'api_erro', 'http', 'erro'])) : null,
            'funil' => $j['funil'] ?? null, 'faixas' => $j['faixas'] ?? null, 'baixa_motivos' => $j['baixa_motivos'] ?? null,
            'candidatas_ja_no_catalogo' => $j['candidatas_ja_no_catalogo'] ?? null, 'revogadas_por_outra_norma' => $j['revogadas_por_outra_norma'] ?? null,
            'conjuntas_duplicadas_removidas' => $j['conjuntas_duplicadas_removidas'] ?? null, 'vigencia' => $j['vigencia'] ?? null,
            'por_tema' => $j['por_tema'] ?? null, 'por_ambito' => $j['por_ambito'] ?? null,
            'fila' => array_intersect_key($fila1, array_flip(['modo', 'candidatas', 'por_faixa', 'por_fonte', 'ja_na_fila', 'seriam_inseridos', 'inseridos', 'erros', 'erro', 'fontes_criadas'])),
            'amostras' => array_filter((array)($j['amostras'] ?? []), static fn($k) => !str_starts_with((string)$k, 'BAIXA'), ARRAY_FILTER_USE_KEY),
            'csv' => is_file($pasta . '/carga-' . $id . '.csv'), 'duracao_seg' => $dur, 'filtros_versao' => (string)($j['filtros_versao'] ?? ''),
        ];
        $ok = !empty($j['ok']) && empty($fila1['erro']);
        if ($modo === 'GRAVAR')
            $msg = $ok ? sprintf('%d normas novas enviadas para o Acompanhamento das leis (%d já estavam lá).', (int)($fila1['inseridos'] ?? 0), (int)($fila1['ja_na_fila'] ?? 0))
                : 'Falhou: ' . (string)($j['erro'] ?? $fila1['erro'] ?? 'erro desconhecido');
        else
            $msg = $ok ? sprintf('Simulação pronta: %d candidatas (ALTA %d, MÉDIA %d, BAIXA %d); %d novas para a fila; %d já na fila; %d já no catálogo.',
                    array_sum((array)($j['faixas'] ?? [])), (int)($j['faixas']['ALTA'] ?? 0), (int)($j['faixas']['MEDIA'] ?? 0), (int)($j['faixas']['BAIXA'] ?? 0),
                    (int)($fila1['seriam_inseridos'] ?? 0), (int)($fila1['ja_na_fila'] ?? 0), (int)($j['candidatas_ja_no_catalogo'] ?? 0))
                : 'Falhou: ' . (string)($j['erro'] ?? $fila1['erro'] ?? 'erro desconhecido');
        if (!empty($fila1['erros'])) $msg .= ' Erros em ' . count((array)$fila1['erros']) . ' normas.';
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => $ok ? 'CONCLUIDO' : 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'),
            'MENSAGEM' => mb_substr($msg, 0, 1000), 'RESUMO' => json_encode($resumo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]);
        // situação na fonte
        $cod = MigracaoCrud::primeiro($leg, 'lei_monitor_fonte', ['CODIGO' => $fonte]);
        if ($cod && (string)(array_change_key_case($cod, CASE_UPPER)['CODIGO'] ?? '') === $fonte) {
            $dados = ['ULTIMA_LEITURA_EM' => date('Y-m-d H:i:s'), 'ULTIMO_RESULTADO' => mb_substr(($modo === 'GRAVAR' ? 'Carga: ' : 'Simulação: ') . $msg, 0, 500)];
            if ($modo === 'GRAVAR' && $ok) $dados['ULTIMOS_ACHADOS'] = (int)($fila1['inseridos'] ?? 0);
            try { MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)array_change_key_case($cod, CASE_UPPER)['CODFONTE']], $dados); } catch (Throwable) {}
        }
        $rel['pedidos'][] = ['codcarga' => $id, 'fonte' => $fonte, 'modo' => $modo, 'situacao' => $ok ? 'CONCLUIDO' : 'ERRO', 'mensagem' => $msg, 'duracao_seg' => $dur];
        if (is_file($erroLog) && filesize($erroLog) === 0) @unlink($erroLog);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
$sair($rel);
