<?php
declare(strict_types=1);

/*
 * Limpeza da fila de "norma nova" pendente do Acompanhamento das leis (15/12/2026, pedido do usuário).
 * Marca como DESCARTADO os achados NOVA_NORMA PENDENTES que as regras atuais não gerariam mais (temas de
 * database/480_temas_rascunho.json revistos em 15/12 e filtros de "não é norma"), com o motivo na OBSERVACAO. Pode ser reaberto na tela
 * Manutenção Legal › Acompanhamento das leis (botão Reabrir).
 * SÓ FONTES BRASILEIRAS (DOU, DOE_*, DOM_*): os achados AR_INFOLEG* estão em espanhol e o mapa de temas é em português — "sem tema" lá não
 * quer dizer que a norma não interessa (ex.: Decreto 351/1979, regulamento de higiene e segurança). A fila argentina fica para decisão à parte.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\limpar-fila-nova-norma.php --simular > C:\Temp\limpafila_s.json
 *      E:\wamp\bin\php\php8.4.15\php.exe scripts\limpar-fila-nova-norma.php > C:\Temp\limpafila.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';
ini_set('memory_limit', '1024M');
date_default_timezone_set('America/Sao_Paulo'); // 15/12: sem isto o PHP de linha de comando grava em UTC (DECIDIDO_EM 3 h adiantado)

$simular = in_array('--simular', $argv, true);
$c = static fn(string $classe, string $nome): string => (string)(new ReflectionClassConstant($classe, $nome))->getValue();
$sa = static fn(string $s): string => LeiMonitorTexto::semAcento($s);
$out = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'quando' => date('Y-m-d H:i:s')];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $temas = [];
    foreach (json_decode((string)file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) ?: [] as $t)
        if (($t['regex'] ?? '') !== '') $temas[(string)$t['codigo']] = '/' . str_replace('/', '\/', $sa((string)$t['regex'])) . '/u';
    $F = [
        'ato que não é norma (retificação, extrato, aviso...)' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_ATO'), 'ato'],
        'ementa de ato individual (autoriza, concede, designa...)' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_EMENTA'), 'ementa'],
        'ato financeiro ou orçamentário' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_FINANCEIRO'), 'ementa'],
        'ato de pessoal' => [$c('LeiMonitorDetector', 'RE_PESSOAL'), 'ementa'],
        'órgão fora do acompanhamento' => [$c('LeiMonitorDetector', 'RE_NAO_NORMA_ORGAO'), 'orgao'],
        'ato estadual que não é norma nova (altera, declara, ponto facultativo...)' => [$c('LeiMonitorEstadual', 'RE_NAO_NORMA_ESTADUAL'), 'ementa_estadual'],
    ];
    $ler = static function () use ($leg): array {
        $lst = []; $leg->exec('SET SESSION group_concat_max_len = 16777216');
        for ($off = 0; ; $off += 500) {
            $s = $leg->prepare('CALL sp_crud_select(?, ?, NULL, 500, ?)'); $s->execute(['lei_monitor_achado', json_encode(['TIPO' => 'NOVA_NORMA']), $off]);
            $n = 0; while ($a = $s->fetch(PDO::FETCH_ASSOC)) { $n++; $a = array_change_key_case($a, CASE_UPPER); if ((string)($a['TIPO'] ?? '') === 'NOVA_NORMA') $lst[(int)$a['CODACHADO']] = $a; }
            $s->closeCursor(); $s = null; if ($n < 500) break;
        }
        return $lst;
    };
    $antes = $ler();
    $alvo = []; $R = ['pendentes_brasileiros' => 0, 'pendentes_argentinos_fora' => 0, 'descartar' => 0, 'por_motivo' => [], 'por_fonte' => [], 'lista' => []];
    foreach ($antes as $id => $a) {
        if ((string)($a['SITUACAO'] ?? '') !== 'PENDENTE') continue;
        $fonte = (string)($a['FONTE'] ?? '');
        if (str_starts_with($fonte, 'AR_')) { $R['pendentes_argentinos_fora']++; continue; }
        $R['pendentes_brasileiros']++;
        $ementa = $sa((string)($a['EMENTA'] ?? '')); $base = $ementa !== '' ? $ementa : $sa(mb_substr((string)($a['TRECHO'] ?? ''), 0, 600));
        $txt = ['ato' => $sa((string)($a['ATO'] ?? '')), 'ementa' => $ementa, 'orgao' => $sa((string)($a['ORGAO'] ?? '')), 'ementa_estadual' => $fonte !== 'DOU' && !str_starts_with($fonte, 'INLABS') ? $ementa : ''];
        $motivo = null;
        foreach ($F as $nome => [$re, $campo]) if ($txt[$campo] !== '' && @preg_match($re, $txt[$campo])) { $motivo = $nome; break; }
        if ($motivo === null) { $tem = false; foreach ($temas as $re) if (preg_match($re, $base)) { $tem = true; break; } if (!$tem) $motivo = 'nenhum tema de aplicabilidade (mapa de temas revisto)'; }
        if ($motivo === null) continue;
        $alvo[$id] = $motivo;
        $R['descartar']++; $R['por_motivo'][$motivo] = ($R['por_motivo'][$motivo] ?? 0) + 1; $R['por_fonte'][$fonte] = ($R['por_fonte'][$fonte] ?? 0) + 1;
        $R['lista'][] = "#$id · $fonte · " . mb_substr((string)($a['ATO'] ?? ''), 0, 70) . ' · ' . mb_substr((string)($a['EMENTA'] ?? ''), 0, 140) . " → $motivo";
    }
    if (!$simular && $alvo) {
        $quando = date('Y-m-d H:i:s');
        foreach ($alvo as $id => $motivo) {
            $obs = mb_substr('Limpeza automática da fila – regras de 15/12/2026: ' . $motivo . '. Reabra se a norma interessar.', 0, 250);
            $s = $leg->prepare('CALL sp_crud_update(?, ?, ?)');
            $s->execute(['lei_monitor_achado', json_encode(['CODACHADO' => $id]), json_encode(['SITUACAO' => 'DESCARTADO', 'USUARIO_DECISAO' => 'Limpeza automática (regras de 15/12/2026)', 'DECIDIDO_EM' => $quando, 'OBSERVACAO' => $obs], JSON_UNESCAPED_UNICODE)]);
            while ($s->nextRowset()) {} $s->closeCursor();
        }
        // conferência: só os alvos podem ter mudado
        $depois = $ler(); $erros = [];
        foreach ($antes as $id => $a) {
            $sitA = (string)($a['SITUACAO'] ?? ''); $sitD = (string)($depois[$id]['SITUACAO'] ?? '?');
            if (isset($alvo[$id]) && $sitD !== 'DESCARTADO') $erros[] = "#$id não ficou DESCARTADO ($sitD)";
            if (!isset($alvo[$id]) && $sitA !== $sitD) $erros[] = "#$id mudou sem ser alvo ($sitA → $sitD)";
        }
        $R['conferencia'] = $erros ? $erros : 'OK: só os ' . count($alvo) . ' achados da lista mudaram';
        if ($erros) $out['ok'] = false;
    }
    $out['limpeza'] = $R;
} catch (Throwable $e) { $out['ok'] = false; $out['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
