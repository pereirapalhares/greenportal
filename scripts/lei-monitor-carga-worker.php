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
 *   LEITURA → (16/12/2026, migração 520) fonte com leitor estadual/municipal: scripts/lei-monitor-estadual.php --fontes=X --dias=N
 *             --simular --forcar-inativa. Lê o site no período, nada é gravado; o resultado (atos, achados, exemplos, avisos) fica no
 *             pedido para a tela "Simular e ativar". A fonte só é ativada pelo ADMINISTRADOR na tela.
 * Pedido RODANDO há mais de 2 horas (processo morto) vira ERRO.
 *   VERIFICAR → (migração 522) "Verificar agora": scripts/lei-monitor-verificar.php --completa (alertas enviados pelo próprio script).
 * 16/12/2026: quem pediu recebe nos alertas o aviso de início e o de fim (concluído ou com erro), com link para a janela da fonte.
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
    $mortos = [];
    foreach ($todos as $p) if ((string)$p['SITUACAO'] === 'RODANDO' && strtotime((string)$p['INICIO_EM']) < time() - 7200) {
        $rel['pedidos'][] = ['codcarga' => (int)$p['CODCARGA'], 'acao' => 'RODANDO há mais de 2 h → ERRO'];
        if (!$simular) { MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => (int)$p['CODCARGA']], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'O serviço parou no meio da carga (mais de 2 horas sem terminar). Peça de novo.']); $mortos[] = $p; }
    }
    $fila = array_values(array_filter($todos, static fn($p) => (string)$p['SITUACAO'] === 'PEDIDO'));
    usort($fila, static fn($a, $b) => (int)$a['CODCARGA'] <=> (int)$b['CODCARGA']);
    if (!$fila && !$mortos) $sair($rel + ['mensagem' => 'nenhum pedido']);
    if ($simular) { foreach ($fila as $p) $rel['pedidos'][] = ['codcarga' => (int)$p['CODCARGA'], 'fonte' => $p['FONTE'], 'modo' => $p['MODO'], 'acao' => 'seria atendido']; $sair($rel); }

    // 16/12/2026: alertas de início e de fim para quem pediu (banco e usuário gravados pela tela em storage/lei_monitor/carga_avisos/<pedido>.json)
    $alertar = static function (array $p, string $fase, string $mensagem = '', bool $ok = true) use ($env, $raiz): void {
        $id = (int)$p['CODCARGA']; $arq = $raiz . '/storage/lei_monitor/carga_avisos/' . $id . '.json';
        $d = is_file($arq) ? json_decode((string)file_get_contents($arq), true) : null;
        if (!is_array($d) || empty($d['banco']) || (int)($d['codusuario'] ?? 0) <= 0) return;
        $fonte = (string)$p['FONTE']; $modo = (string)$p['MODO'];
        $nome = match ($modo) { 'VERIFICAR' => 'Verificação das fontes', 'LEITURA' => 'Simulação da fonte ' . $fonte, 'GRAVAR' => 'Envio de normas para a fila da fonte ' . $fonte, default => 'Busca de normas novas da fonte ' . $fonte };
        $fem = $modo !== 'GRAVAR';
        $titulo = $nome . ' ' . match (true) { $fase === 'inicio' => $fem ? 'iniciada' : 'iniciado', $ok => $fem ? 'concluída' : 'concluído', default => 'com erro' };
        if ($fase === 'inicio') $mensagem = match ($modo) {
            'LEITURA' => 'O serviço começou a ler o site da fonte ' . $fonte . ' (últimos ' . max(1, (int)($p['DIAS'] ?? 30)) . ' dias) em ' . date('d/m/Y H:i') . '. O resultado chegará nos alertas ao terminar.',
            'GRAVAR' => 'O serviço começou a enviar as normas da fonte ' . $fonte . ' para o Acompanhamento das leis em ' . date('d/m/Y H:i') . '. O resultado chegará nos alertas ao terminar.',
            default => 'O serviço começou a busca de normas novas da fonte ' . $fonte . ' em ' . date('d/m/Y H:i') . '. O resultado chegará nos alertas ao terminar.' };
        // "link" = botão Abrir da tela de alertas (abre a janela da fonte); "link_status" é só para exportação (Ver status lê JSON)
        $link = '/principal/manutencaolegal_lei_monitor_fontes.php?' . ($modo === 'VERIFICAR' ? 'verificacoes=1' : ($modo === 'LEITURA' ? 'leitura=' : 'carga=') . rawurlencode($fonte));
        try {
            $pdo = GreenPortalDatabase::connect($env, (string)$d['banco'], 'GPT');
            GreenPortalDatabase::call($pdo, 'CALL sp_crud_insert(:tabela, :dados)', ['tabela' => 'alertas', 'dados' => json_encode(['codusuario' => (int)$d['codusuario'], 'titulo' => mb_substr($titulo, 0, 200),
                'mensagem' => $mensagem, 'link' => $link, 'lido' => 0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        } catch (Throwable $e) { error_log('[lei-monitor-carga] alerta do pedido ' . $id . ': ' . $e->getMessage()); }
        if ($fase === 'fim') @unlink($arq);
    };
    $fimTexto = static function (array $p, string $msg): string {
        $ini = strtotime((string)($p['INICIO_EM'] ?? '')) ?: time();
        return str_replace(' Erros em ', "\nErros em ", $msg) . "\nInício: " . date('d/m/Y H:i:s', $ini) . '. Fim: ' . date('d/m/Y H:i:s') . '.';
    };
    foreach ($mortos as $p) $alertar($p, 'fim', 'Falhou: O serviço parou no meio do processamento (mais de 2 horas sem terminar). Peça de novo.', false);
    $php = PHP_BINARY;
    if (stripos(basename($php), 'php') === false || !is_file($php)) $php = 'E:\\wamp\\bin\\php\\php8.4.15\\php.exe';
    // 16/12/2026: simulação de leitor estadual/municipal (botão "Simular e ativar")
    $leitura = static function (array $p) use ($leg, $raiz, $php, $alertar, $fimTexto): array {
        $id = (int)$p['CODCARGA']; $fonte = (string)$p['FONTE']; $dias = max(1, min(60, (int)($p['DIAS'] ?? 30) ?: 30)); $t0 = microtime(true);
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'RODANDO', 'INICIO_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'Lendo o site da fonte…']);
        $p['INICIO_EM'] = date('Y-m-d H:i:s'); $alertar($p, 'inicio');
        $pasta = $raiz . '/storage/lei_monitor/estadual'; @mkdir($pasta, 0775, true);
        $saida = $pasta . '/carga-' . $id . '.json'; $erroLog = $pasta . '/carga-' . $id . '.err';
        $cmd = [$php, '-d', 'date.timezone=America/Sao_Paulo', '-d', 'memory_limit=1024M', $raiz . '/scripts/lei-monitor-estadual.php', '--fontes=' . $fonte, '--dias=' . $dias, '--simular', '--forcar-inativa'];
        $nulo = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $proc = proc_open($cmd, [0 => ['file', $nulo, 'r'], 1 => ['file', $saida, 'w'], 2 => ['file', $erroLog, 'w']], $pipes, $raiz, null, ['bypass_shell' => true]);
        $codigo = is_resource($proc) ? proc_close($proc) : -1;
        $dur = (int)round(microtime(true) - $t0);
        $j = is_file($saida) ? json_decode((string)file_get_contents($saida), true) : null;
        $fe = is_array($j) ? ($j['fontes'][$fonte] ?? null) : null;
        if (!is_array($fe)) {
            $err = is_file($erroLog) ? trim(mb_substr((string)file_get_contents($erroLog), 0, 600)) : '';
            $msg = is_string($fe) ? $fe : (is_array($j) ? (string)($j['erro'] ?? 'a fonte não foi lida') : 'o leitor não devolveu resultado (código ' . $codigo . ', ' . $dur . ' s). ' . $err);
            MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => mb_substr('Falhou: ' . $msg, 0, 1000)]);
            $alertar($p, 'fim', $fimTexto($p, 'Falhou: ' . trim((string)preg_replace('/\s+/', ' ', $msg))), false);
            return ['codcarga' => $id, 'fonte' => $fonte, 'modo' => 'LEITURA', 'situacao' => 'ERRO', 'mensagem' => $msg];
        }
        // mensagens do leitor (listas de textos, ex.: "rio_de_janeiro") e avisos: falha de acesso, DNS, limite do leitor, nenhum ato
        $mens = []; $avisos = [];
        foreach ($fe as $k => $v) if (is_array($v) && $v && array_is_list($v) && is_string($v[0])) $mens[$k] = array_slice(array_map('strval', $v), 0, 30);
        foreach ($mens as $lst) foreach ($lst as $s) if (preg_match('/HTTP [0-9]|erro|aten[cç][aã]o|limite|could not|resolve|falh|timed? ?out|empty reply|recus/iu', $s)) $avisos[] = $s;
        if (!empty($fe['erro'])) $avisos[] = (string)$fe['erro'];
        if ((int)($fe['atos'] ?? 0) === 0) $avisos[] = 'Nenhum ato lido no período: pode ser período sem normas ou falha de acesso ao site.';
        $ok = ($fe['situacao'] ?? '') !== 'ERRO';
        $resumo = ['dias' => $dias, 'leitor' => (string)($fe['leitor'] ?? ''), 'atos' => (int)($fe['atos'] ?? 0), 'achados_novos' => (int)($fe['achados_novos'] ?? 0), 'ja_existiam' => (int)($fe['ja_existiam'] ?? 0),
            'por_tipo' => $fe['por_tipo'] ?? [], 'exemplos' => $fe['exemplos'] ?? [], 'avisos' => array_values(array_unique($avisos)), 'mensagens' => $mens, 'indice' => $fe['indice'] ?? null, 'duracao_seg' => $dur];
        $msg = $ok ? sprintf('Simulação de %d dias: %d atos lidos, %d achados novos (%d já estavam na fila).', $dias, $resumo['atos'], $resumo['achados_novos'], $resumo['ja_existiam'])
            . ($resumo['avisos'] ? ' ' . count($resumo['avisos']) . ' aviso(s).' : '') : 'Falhou: ' . (string)($fe['erro'] ?? 'erro desconhecido');
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => $ok ? 'CONCLUIDO' : 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => mb_substr($msg, 0, 1000),
            'RESUMO' => json_encode($resumo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]);
        $txt = $ok ? sprintf('Simulação de %d dias: %d atos lidos, %d achados novos (%d já estavam na fila).', $dias, $resumo['atos'], $resumo['achados_novos'], $resumo['ja_existiam'])
            . ($resumo['avisos'] ? "\nAvisos: " . count($resumo['avisos']) . '. Confira antes de ativar a fonte.' : '')
            . "\nAbra Fontes de acompanhamento das leis › Simular e ativar para ver o resultado e ativar a fonte." : $msg;
        $alertar($p, 'fim', $fimTexto($p, $txt), $ok);
        if (is_file($erroLog) && filesize($erroLog) === 0) @unlink($erroLog);
        return ['codcarga' => $id, 'fonte' => $fonte, 'modo' => 'LEITURA', 'situacao' => $ok ? 'CONCLUIDO' : 'ERRO', 'mensagem' => $msg, 'duracao_seg' => $dur];
    };
    // 16/12/2026 (migração 522): "Verificar agora" da tela — roda a verificação completa das fontes; os alertas de início e fim
    // são enviados pelo próprio scripts/lei-monitor-verificar.php (para o ADMINISTRADOR que pediu)
    $verificar = static function (array $p) use ($leg, $raiz, $php, $alertar, $fimTexto): array {
        $id = (int)$p['CODCARGA']; $t0 = microtime(true);
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'RODANDO', 'INICIO_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'Verificando as fontes…']);
        $pasta = $raiz . '/storage/lei_monitor'; $saida = $pasta . '/verificacao-carga-' . $id . '.json'; $erroLog = $saida . '.err';
        $nulo = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $proc = proc_open([$php, '-d', 'date.timezone=America/Sao_Paulo', '-d', 'memory_limit=1024M', $raiz . '/scripts/lei-monitor-verificar.php', '--completa', '--codcarga=' . $id],
            [0 => ['file', $nulo, 'r'], 1 => ['file', $saida, 'w'], 2 => ['file', $erroLog, 'w']], $pipes, $raiz, null, ['bypass_shell' => true]);
        $codigo = is_resource($proc) ? proc_close($proc) : -1;
        $j = is_file($saida) ? json_decode((string)file_get_contents($saida), true) : null;
        $ok = is_array($j) && !empty($j['ok']);
        $msg = $ok ? (string)($j['mensagem'] ?? 'Verificação concluída.') : 'Falhou: ' . (is_array($j) ? (string)($j['erro'] ?? 'erro desconhecido') : 'o script da verificação não devolveu resultado (código ' . $codigo . ').');
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => $ok ? 'CONCLUIDO' : 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => mb_substr($msg, 0, 1000),
            'RESUMO' => json_encode(['codverif' => is_array($j) ? (int)($j['codverif'] ?? 0) : 0, 'totais' => is_array($j) ? ($j['totais'] ?? null) : null, 'duracao_seg' => (int)round(microtime(true) - $t0)], JSON_UNESCAPED_UNICODE)]);
        if (!is_array($j)) $alertar($p, 'fim', $fimTexto($p, $msg), false); // sem resultado o script não avisou
        @unlink($raiz . '/storage/lei_monitor/carga_avisos/' . $id . '.json');
        if (is_file($erroLog) && filesize($erroLog) === 0) @unlink($erroLog);
        return ['codcarga' => $id, 'modo' => 'VERIFICAR', 'situacao' => $ok ? 'CONCLUIDO' : 'ERRO', 'mensagem' => $msg];
    };
    foreach ($fila as $p) {
        if ((string)$p['MODO'] === 'VERIFICAR') { $rel['pedidos'][] = $verificar($p); continue; }
        if ((string)$p['MODO'] === 'LEITURA') { $rel['pedidos'][] = $leitura($p); continue; }
        $id = (int)$p['CODCARGA']; $fonte = (string)$p['FONTE']; $modo = (string)$p['MODO'] === 'GRAVAR' ? 'GRAVAR' : 'SIMULAR';
        $t0 = microtime(true);
        MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'RODANDO', 'INICIO_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'Rodando…']);
        $p['INICIO_EM'] = date('Y-m-d H:i:s'); $alertar($p, 'inicio');
        $pasta = $raiz . '/storage/lei_monitor/intl/' . preg_replace('/[^A-Z0-9_]/', '', strtoupper($fonte));
        @mkdir($pasta, 0775, true);
        $saida = $pasta . '/carga-' . $id . '.json';
        $cmd = [$php, $raiz . '/scripts/lei-monitor-internacional.php', '--fonte=' . $fonte, '--amostra=10'];
        $arq = (string)($p['ARQUIVO'] ?? '');
        if ($arq !== '') {
            if (!is_file($arq)) { MigracaoCrud::atualizar($leg, 'lei_monitor_carga', ['CODCARGA' => $id], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'O arquivo anexado não está mais no servidor. Anexe de novo.']); $alertar($p, 'fim', $fimTexto($p, 'Falhou: O arquivo anexado não está mais no servidor. Anexe de novo.'), false); continue; }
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
            $alertar($p, 'fim', $fimTexto($p, 'Falhou: o script da carga não devolveu resultado (código ' . $codigo . ').'), false);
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
        $alertar($p, 'fim', $fimTexto($p, $msg), $ok);
        $rel['pedidos'][] = ['codcarga' => $id, 'fonte' => $fonte, 'modo' => $modo, 'situacao' => $ok ? 'CONCLUIDO' : 'ERRO', 'mensagem' => $msg, 'duracao_seg' => $dur];
        if (is_file($erroLog) && filesize($erroLog) === 0) @unlink($erroLog);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
$sair($rel);
