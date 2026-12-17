<?php
declare(strict_types=1);

/*
 * Serviço AUDITOR_PEDIDOS (migração 529; orquestrador trilha 2, a cada minuto): atende os pedidos de Administração › Agentes auditores.
 * Para cada empresa com pedidos PENDENTE em iso_auditor_pedido (os mais antigos primeiro, até 5 por empresa por ciclo):
 *   marca RODANDO, avisa quem pediu (início), roda scripts/auditor-iso14001.php com --agente e --banco
 *   (SIMULAR = --simular --todas: não grava, não alerta; EXECUTAR = grava e segue a configuração de alerta da empresa),
 *   guarda o resumo (achados por severidade e por verificação, com 3 exemplos) e avisa quem pediu (fim), com o link para o resultado.
 * Pedido RODANDO há mais de 30 min (processo que morreu) vira ERRO.
 * Uso: php scripts\auditor-pedidos-worker.php [--banco=gmodelo_dbp]
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

date_default_timezone_set('America/Sao_Paulo');
@set_time_limit(0);
$filtro = []; foreach (array_slice($argv ?? [], 1) as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$raiz = dirname(__DIR__);
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'pedidos' => []];
@mkdir($raiz . '/storage/runtime', 0775, true);
$trava = fopen($raiz . '/storage/runtime/auditor-pedidos.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) { echo json_encode($rel + ['mensagem' => 'outra execução está rodando'], JSON_UNESCAPED_UNICODE), PHP_EOL; exit(0); }

$NOMES = ['ISO14001' => ['ISO', 'Agente ISO 14001'], 'HOMOLOGACAO' => ['HOM', 'Agente de Homologação']];
$alertar = static function (PDO $pdo, int $u, string $titulo, string $msg, string $link): void {
    if ($u <= 0) return;
    GreenPortalDatabase::call($pdo, 'CALL sp_crud_insert(:tabela, :dados)', ['tabela' => 'alertas', 'dados' => json_encode(['codusuario' => $u, 'titulo' => mb_substr($titulo, 0, 200),
        'mensagem' => $msg, 'link' => $link, 'lido' => 0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
};
$env = GreenPortalDatabase::env();
$php = PHP_BINARY ?: 'php';
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!MigracaoCrud::existe($pdo, 'iso_auditor_pedido')) continue;
        $todos = array_map(static fn($x) => array_change_key_case($x, CASE_UPPER), MigracaoCrud::selecionar($pdo, 'vw_iso_auditor_pedido'));
        foreach ($todos as $p) if ((string)$p['SITUACAO'] === 'RODANDO' && (string)$p['INICIO_EM'] < date('Y-m-d H:i:s', strtotime('-30 minutes')))
            MigracaoCrud::atualizar($pdo, 'iso_auditor_pedido', ['CODPEDIDO' => (int)$p['CODPEDIDO']], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => 'O processo parou sem terminar (mais de 30 minutos). Peça de novo.']);
        $pend = array_values(array_filter($todos, static fn($p) => (string)$p['SITUACAO'] === 'PENDENTE'));
        usort($pend, static fn($a, $b) => (int)$a['CODPEDIDO'] <=> (int)$b['CODPEDIDO']);
        foreach (array_slice($pend, 0, 5) as $p) {
            $cod = (int)$p['CODPEDIDO']; $ag = strtoupper((string)$p['AGENTE']); $tipo = strtoupper((string)$p['TIPO']); $u = (int)($p['CODUSUARIO'] ?? 0);
            if (!isset($NOMES[$ag]) || !in_array($tipo, ['SIMULAR', 'EXECUTAR'], true)) { MigracaoCrud::atualizar($pdo, 'iso_auditor_pedido', ['CODPEDIDO' => $cod], ['SITUACAO' => 'ERRO', 'MENSAGEM' => 'Pedido inválido.']); continue; }
            [$sigla, $nome] = $NOMES[$ag];
            $acao = $tipo === 'SIMULAR' ? 'simulação' : 'verificação';
            $link = '/principal/agentes_auditores.php?pedido=' . $cod;
            MigracaoCrud::atualizar($pdo, 'iso_auditor_pedido', ['CODPEDIDO' => $cod], ['SITUACAO' => 'RODANDO', 'INICIO_EM' => date('Y-m-d H:i:s')]);
            try { $alertar($pdo, $u, $nome . ': ' . $acao . ' iniciada', 'O pedido nº ' . $cod . ' começou a rodar. Você recebe outro alerta quando terminar.', $link); } catch (Throwable) {}
            $args = [$php, $raiz . '/scripts/auditor-iso14001.php', '--agente=' . $sigla, '--banco=' . $banco, '--amostras=3'];
            if ($tipo === 'SIMULAR') { $args[] = '--simular'; $args[] = '--todas'; }
            $t0 = microtime(true);
            $proc = proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $raiz);
            $saida = ''; $erro = '';
            if (is_resource($proc)) { $saida = (string)stream_get_contents($pipes[1]); $erro = (string)stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); proc_close($proc); }
            $j = json_decode($saida, true);
            $e = is_array($j) ? ($j['empresas'][$banco] ?? null) : null;
            if (!is_array($e) || isset($e['erro']) || isset($e['aviso']) || !isset($e['achados'])) {
                $msg = is_array($e) ? (string)($e['erro'] ?? $e['aviso'] ?? ('agente ' . ($e['agente'] ?? '?'))) : 'saída inválida: ' . mb_substr(trim($erro ?: $saida), 0, 300);
                MigracaoCrud::atualizar($pdo, 'iso_auditor_pedido', ['CODPEDIDO' => $cod], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => mb_substr($msg, 0, 1000)]);
                try { $alertar($pdo, $u, $nome . ': ' . $acao . ' com erro', 'O pedido nº ' . $cod . ' não terminou: ' . mb_substr($msg, 0, 300), $link); } catch (Throwable) {}
                $rel['pedidos'][] = ['banco' => $banco, 'pedido' => $cod, 'situacao' => 'ERRO', 'mensagem' => $msg];
                continue;
            }
            $res = ['agente' => $ag, 'tipo' => $tipo, 'segundos' => round(microtime(true) - $t0, 1), 'achados' => (int)$e['achados'], 'por_severidade' => $e['por_severidade'] ?? [],
                'por_regra' => $e['por_regra'] ?? [], 'novos' => $e['novos'] ?? null, 'resolvidos' => $e['resolvidos'] ?? null, 'alertas_enviados' => $e['alertas_enviados'] ?? 0, 'avisos' => $e['avisos'] ?? []];
            $txt = json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $ps = $res['por_severidade'];
            MigracaoCrud::atualizar($pdo, 'iso_auditor_pedido', ['CODPEDIDO' => $cod], ['SITUACAO' => 'CONCLUIDO', 'FIM_EM' => date('Y-m-d H:i:s'), 'ACHADOS' => $res['achados'],
                'ALTA' => (int)($ps['ALTA'] ?? 0), 'MEDIA' => (int)($ps['MEDIA'] ?? 0), 'BAIXA' => (int)($ps['BAIXA'] ?? 0), 'RESULTADO' => $txt,
                'MENSAGEM' => $tipo === 'SIMULAR' ? 'Simulação: nada foi gravado.' : 'Achados gravados na tela do agente.']);
            try { $alertar($pdo, $u, $nome . ': ' . $acao . ' concluída — ' . $res['achados'] . ' achado(s)',
                ($tipo === 'SIMULAR' ? 'Simulação (nada foi gravado nem avisado): ' : 'Verificação gravada: ') . (int)($ps['ALTA'] ?? 0) . ' de severidade alta, ' . (int)($ps['MEDIA'] ?? 0) . ' média e ' . (int)($ps['BAIXA'] ?? 0) . ' baixa. Abra o pedido nº ' . $cod . ' para ver o resultado por verificação.', $link); } catch (Throwable) {}
            $rel['pedidos'][] = ['banco' => $banco, 'pedido' => $cod, 'agente' => $ag, 'tipo' => $tipo, 'situacao' => 'CONCLUIDO', 'achados' => $res['achados']];
        }
    } catch (Throwable $ex) { $rel['ok'] = false; $rel['erros'][$banco] = 'ERRO: ' . $ex->getMessage(); }
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
