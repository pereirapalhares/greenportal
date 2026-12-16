<?php
declare(strict_types=1);

/*
 * Serviço LEI_MONITOR_VERIFICAR (migração 522, 16/12/2026) — verificação das Fontes de acompanhamento das leis.
 * Pedido do usuário: "temos que ter um processo que verifique de tempos em tempos novas fontes, se os endereços ainda são válidos
 * e etc ... este serviço tem que rodar no Task Manager do windows". Roda pelo orquestrador (trilha 3 = Agendador do Windows), 1 vez ao
 * dia às 08:20 (depois da leitura diária das 07:35); "Verificar agora" da tela vem pelo serviço LEI_MONITOR_CARGA (modo VERIFICAR).
 *
 *  DIÁRIA (todo dia, só as fontes ATIVAS, quase sem acessar sites):
 *    - a leitura diária rodou nas últimas 30 h? a última leitura deu erro? as últimas 5 leituras leram 0 atos?
 *    - cadastro no órgão: faltam usuário/senha? senha vencida ou vencendo em 15 dias?
 *    Vale também o resultado da última verificação completa (até 8 dias).
 *  COMPLETA (domingo, "Verificar agora", ou se a última completa tem mais de 8 dias) — TODAS as fontes cadastradas:
 *    - site: responde? nome encontrado (DNS)? redireciona para outro endereço? certificado de segurança vencendo?
 *    - fontes com leitor estadual/municipal: teste do leitor de 7 dias, sem gravar nada (scripts/lei-monitor-estadual.php --simular).
 *    Fonte candidata (cadastrada inativa, ex.: site fora do ar) que volta a responder aparece como Atenção, para o ADMINISTRADOR avaliar.
 *  Saúde de cada fonte: OK, ATENCAO ou PROBLEMA (o pior item), gravada em lei_monitor_fonte (SAUDE, SAUDE_MOTIVO, SAUDE_EM);
 *  histórico em lei_monitor_verificacao. NUNCA ativa, desativa nem altera outro dado da fonte: só marca e avisa.
 *  Alertas só para o ADMINISTRADOR (banco e usuário gravados pela tela Fontes em storage/lei_monitor/verificar_destino.json):
 *    completa → início e fim; diária → só quando há Problema ou quando a saúde de alguma fonte mudou.
 *  Sites: um acesso por fonte, com pausa de 1 s entre eles (respeito aos sites dos órgãos).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\lei-monitor-verificar.php [--completa] [--simular] [--codcarga=N]
 *   --simular   verifica e mostra, sem gravar nada e sem alertas      --completa  força a verificação completa
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';

date_default_timezone_set('America/Sao_Paulo');
@set_time_limit(0);
ini_set('memory_limit', '1024M');
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$codcarga = 0; foreach ($args as $a) if (preg_match('/^--codcarga=(\d+)$/', $a, $m)) $codcarga = (int)$m[1];
$raiz = dirname(__DIR__);
$t0 = microtime(true);
$rel = ['ok' => true, 'quando' => date('Y-m-d H:i:s'), 'modo' => $simular ? 'SIMULACAO' : 'GRAVAR'];
$sair = static function (array $r) use ($t0): never { $r['segundos'] = round(microtime(true) - $t0, 1); echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL; exit($r['ok'] ? 0 : 1); };

@mkdir($raiz . '/storage/runtime', 0775, true);
$trava = fopen($raiz . '/storage/runtime/lei-monitor-verificar.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) $sair($rel + ['mensagem' => 'outra verificação está rodando']);

$NIVEL = ['OK' => 0, 'ATENCAO' => 1, 'PROBLEMA' => 2];
$ROTULO = ['OK' => 'OK', 'ATENCAO' => 'Atenção', 'PROBLEMA' => 'Problema'];
$codverif = 0; $leg = null; $env = [];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_verificacao')) throw new RuntimeException('Rode antes a migração 522 (lei_monitor_verificacao não existe).');
    $up = static fn(array $l): array => array_change_key_case($l, CASE_UPPER);
    $fontes = array_map($up, MigracaoCrud::selecionar($leg, 'vw_lei_monitor_fonte'));
    $hist = array_map($up, MigracaoCrud::selecionar($leg, 'vw_lei_monitor_verificacao'));
    usort($hist, static fn($a, $b) => (int)$b['CODVERIF'] <=> (int)$a['CODVERIF']);
    $ultCompleta = null; foreach ($hist as $h) if ((string)$h['SITUACAO'] === 'CONCLUIDO' && (int)$h['COMPLETA'] === 1) { $ultCompleta = $h; break; }
    $completa = in_array('--completa', $args, true) || $codcarga > 0 || (int)date('N') === 7 || !$ultCompleta || strtotime((string)$ultCompleta['FIM_EM']) < time() - 8 * 86400;
    $tipo = $codcarga > 0 ? 'MANUAL' : ($completa ? 'SEMANAL' : 'DIARIA');
    $rel += ['tipo' => $tipo, 'completa' => $completa];

    // ---------------------------------------------------------------- alertas (só ADMINISTRADOR)
    $destino = null;
    foreach (array_filter([$codcarga ? $raiz . '/storage/lei_monitor/carga_avisos/' . $codcarga . '.json' : '', $raiz . '/storage/lei_monitor/verificar_destino.json']) as $arq)
        if (!$destino && is_file($arq)) { $d = json_decode((string)file_get_contents($arq), true); if (is_array($d) && !empty($d['banco']) && (int)($d['codusuario'] ?? 0) > 0) $destino = $d; }
    $alertar = static function (string $titulo, string $mensagem) use (&$destino, $env, $simular, &$rel): void {
        if ($simular || !$destino) return;
        try {
            $pdo = GreenPortalDatabase::connect($env, (string)$destino['banco'], 'GPT');
            GreenPortalDatabase::call($pdo, 'CALL sp_crud_insert(:tabela, :dados)', ['tabela' => 'alertas', 'dados' => json_encode(['codusuario' => (int)$destino['codusuario'],
                'titulo' => mb_substr($titulo, 0, 200), 'mensagem' => $mensagem, 'link' => '/principal/manutencaolegal_lei_monitor_fontes.php?verificacoes=1', 'lido' => 0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            $rel['alertas'][] = $titulo;
        } catch (Throwable $e) { $rel['avisos'][] = 'alerta não enviado: ' . $e->getMessage(); }
    };
    if (!$destino) $rel['avisos'][] = 'sem destino dos alertas: o ADMINISTRADOR precisa abrir a tela Fontes de acompanhamento das leis uma vez';
    $inicio = date('Y-m-d H:i:s');
    $nomeTipo = ['DIARIA' => 'diária', 'SEMANAL' => 'completa', 'MANUAL' => 'completa'][$tipo];
    if (!$simular) $codverif = (int)MigracaoCrud::inserir($leg, 'lei_monitor_verificacao', ['TIPO' => $tipo, 'COMPLETA' => $completa ? 1 : 0, 'CODCARGA' => $codcarga ?: null, 'SITUACAO' => 'RODANDO', 'INICIO_EM' => $inicio, 'MENSAGEM' => 'Verificando…']);
    if ($completa) $alertar('Verificação das fontes iniciada', 'O serviço começou a verificação completa de ' . count($fontes) . ' fontes em ' . date('d/m/Y H:i') . '. O resultado chegará nos alertas ao terminar.');

    $itens = []; // CODIGO => [[nivel, texto, origem]]
    $add = static function (string $cod, string $nivel, string $texto, string $origem) use (&$itens): void { $itens[$cod][] = ['nivel' => $nivel, 'texto' => $texto, 'origem' => $origem]; };

    // ---------------------------------------------------------------- diária: leitura das fontes ativas e cadastro
    $exec = [];
    if (MigracaoCrud::existe($leg, 'vw_lei_monitor_execucao')) {
        $desde = date('Y-m-d', strtotime('-20 days'));
        foreach ($leg->query("SELECT FONTE, DATA_EDICAO, SITUACAO, ARTIGOS FROM vw_lei_monitor_execucao WHERE EXECUTADO_EM >= '" . $desde . "' ORDER BY CODEXECUCAO DESC")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $e = $up($e);
            $exec[(string)$e['FONTE']][(string)$e['DATA_EDICAO']] = ($exec[(string)$e['FONTE']][(string)$e['DATA_EDICAO']] ?? 0) + (int)$e['ARTIGOS'];
        }
    }
    $hoje = date('Y-m-d');
    foreach ($fontes as $f) {
        $cod = (string)$f['CODIGO'];
        if ((int)$f['ATIVA'] === 1) {
            $ult = (string)($f['ULTIMA_LEITURA_EM'] ?? ''); $res = trim((string)($f['ULTIMO_RESULTADO'] ?? ''));
            $alt = strtotime((string)($f['ALTERADO_EM'] ?? '')) ?: 0;
            if ($ult === '' || strtotime($ult) < $alt) {
                if ($alt > time() - 30 * 3600) $add($cod, 'ATENCAO', 'Ativada há pouco: a primeira leitura diária é às 07:35.', 'diaria');
                elseif ($ult === '') $add($cod, 'PROBLEMA', 'Fonte ativa e ainda não lida pelo serviço diário (LEI_MONITOR).', 'diaria');
            } elseif (strtotime($ult) < time() - 30 * 3600) $add($cod, 'PROBLEMA', 'A leitura diária não roda desde ' . date('d/m/Y H:i', strtotime($ult)) . ' (serviço LEI_MONITOR parado? veja Administração › Serviços).', 'diaria');
            if ($res !== '' && preg_match('/(^|\|\s*|:\s)(ERRO|SEM_CREDENCIAL)\b/u', $res)) $add($cod, 'PROBLEMA', 'Última leitura com erro: ' . mb_substr($res, 0, 220), 'diaria');
            $ex = $exec[$cod === 'DOU_INLABS' ? 'DOU' : $cod] ?? [];
            if (count($ex) >= 5 && array_sum(array_slice($ex, 0, 5)) === 0) $add($cod, 'ATENCAO', 'Nenhum ato lido nas últimas 5 leituras: o site pode ter mudado de formato.', 'diaria');
        }
        if ((int)$f['REQUER_CADASTRO'] === 1 && (int)$f['ATIVA'] === 1 && (trim((string)$f['USUARIO']) === '' || (int)$f['TEM_SENHA'] !== 1)) $add($cod, 'PROBLEMA', 'Faltam usuário e senha do cadastro no órgão.', 'diaria');
        $val = substr((string)($f['VALIDADE_SENHA'] ?? ''), 0, 10);
        if ($val !== '') {
            if ($val < $hoje) $add($cod, (int)$f['ATIVA'] === 1 ? 'PROBLEMA' : 'ATENCAO', 'Senha do cadastro vencida em ' . date('d/m/Y', strtotime($val)) . '.', 'diaria');
            elseif ($val <= date('Y-m-d', strtotime('+15 days'))) $add($cod, 'ATENCAO', 'Senha do cadastro vence em ' . date('d/m/Y', strtotime($val)) . '.', 'diaria');
        }
    }

    // ---------------------------------------------------------------- completa: sites e teste dos leitores
    if ($completa) {
        $ca = null;
        foreach (['E:\\wamp\\apps\\phpmyadmin5.2.3\\vendor\\composer\\ca-bundle\\res\\cacert.pem', 'C:\\wamp\\bin\\php\\cacert.pem', 'C:\\wamp64\\bin\\php\\cacert.pem', 'C:\\php\\cacert.pem',
            php_ini_loaded_file() ? dirname((string)php_ini_loaded_file()) . DIRECTORY_SEPARATOR . 'cacert.pem' : ''] as $c) if ($c !== '' && is_file($c)) { $ca = $c; break; }
        $get = static function (string $url, bool $verificar) use ($ca): array {
            $ch = curl_init($url);
            $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 6, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 45, CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 GreenPortal-verificacao', CURLOPT_CERTINFO => true, CURLOPT_SSL_VERIFYPEER => $verificar, CURLOPT_SSL_VERIFYHOST => $verificar ? 2 : 0,
                CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: pt-BR,pt;q=0.9']];
            if ($ca) $o[CURLOPT_CAINFO] = $ca;
            curl_setopt_array($ch, $o);
            curl_exec($ch);
            $r = ['codigo' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'errno' => curl_errno($ch), 'erro' => curl_error($ch), 'final' => (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
                'tempo' => round((float)curl_getinfo($ch, CURLINFO_TOTAL_TIME), 1), 'cert' => curl_getinfo($ch, CURLINFO_CERTINFO)];
            curl_close($ch);
            return $r;
        };
        $host = static fn(string $u): string => preg_replace('/^www\d?\./', '', strtolower((string)parse_url($u, PHP_URL_HOST)));
        $rel['sites'] = [];
        foreach ($fontes as $f) {
            $cod = (string)$f['CODIGO']; $url = trim((string)$f['URL_SITE']); $ativa = (int)$f['ATIVA'] === 1;
            if ($url === '') { if ($ativa) $add($cod, 'ATENCAO', 'Sem endereço do site no cadastro.', 'completa'); continue; }
            if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
            $r = $get($url, true); $semCert = false;
            if (in_array($r['errno'], [35, 51, 58, 60, 77, 83], true)) { $r = $get($url, false); $semCert = true; }
            $rel['sites'][$cod] = ['url' => $url, 'http' => $r['codigo'], 'falha' => $r['erro'], 'final' => $r['final'], 'tempo' => $r['tempo']];
            $grave = $ativa ? 'PROBLEMA' : 'ATENCAO';
            if ($r['errno'] === 6) $add($cod, $grave, 'O nome do site não foi encontrado (DNS): ' . $host($url) . '. Veja o manual de instalação, item 15.', 'completa');
            elseif ($r['codigo'] === 0) $add($cod, $grave, 'O site não respondeu: ' . mb_substr($r['erro'], 0, 160), 'completa');
            elseif ($r['codigo'] >= 400) $add($cod, $grave, 'O site respondeu HTTP ' . $r['codigo'] . ' (' . $host($url) . ').', 'completa');
            else {
                if ($r['final'] !== '' && $host($r['final']) !== '' && $host($r['final']) !== $host($url)) $add($cod, 'ATENCAO', 'O endereço agora leva para ' . $host($r['final']) . ': confira e, se for o caso, atualize o campo Site.', 'completa');
                if (!$ativa && (string)$f['LEITOR'] === 'A_DESENVOLVER') $add($cod, 'OK', 'Site respondendo (fonte sem leitor: avaliar se vale desenvolver o leitor).', 'completa');
                else $add($cod, 'OK', 'Site respondendo (HTTP ' . $r['codigo'] . ', ' . $r['tempo'] . ' s).', 'completa');
            }
            if ($semCert && $r['codigo'] > 0) $add($cod, 'OK', 'Certificado do site sem cadeia reconhecida pelo servidor (comum em sites de governo; o acesso funciona).', 'completa'); // 16/12: era Atenção — gerava aviso semanal sem ação possível
            foreach ((array)$r['cert'] as $c) {
                $exp = is_array($c) ? strtotime((string)($c['Expire date'] ?? $c['Expire Date'] ?? '')) : false;
                if ($exp) { if ($exp < time()) $add($cod, 'ATENCAO', 'Certificado de segurança do site vencido em ' . date('d/m/Y', $exp) . '.', 'completa'); elseif ($exp < time() + 20 * 86400) $add($cod, 'ATENCAO', 'Certificado de segurança do site vence em ' . date('d/m/Y', $exp) . '.', 'completa'); }
                break; // só o certificado do próprio site
            }
            sleep(1);
        }
        // teste dos leitores estaduais e municipais (7 dias, sem gravar)
        $comLeitor = [];
        foreach ($fontes as $f) { $cod = (string)$f['CODIGO']; if (isset(LeiMonitorEstadual::FONTE_LEITOR[$cod]) && LeiMonitorEstadual::FONTE_LEITOR[$cod] === (string)$f['LEITOR']) $comLeitor[$cod] = $f; }
        if ($comLeitor) {
            $php = PHP_BINARY; if (stripos(basename($php), 'php') === false || !is_file($php)) $php = 'E:\\wamp\\bin\\php\\php8.4.15\\php.exe';
            $pasta = $raiz . '/storage/lei_monitor/estadual'; @mkdir($pasta, 0775, true);
            $saida = $pasta . '/verificacao-' . date('Ymd-His') . '.json'; $erroLog = $saida . '.err';
            $nulo = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
            $proc = proc_open([$php, '-d', 'date.timezone=America/Sao_Paulo', '-d', 'memory_limit=1024M', $raiz . '/scripts/lei-monitor-estadual.php', '--fontes=' . implode(',', array_keys($comLeitor)), '--dias=7', '--simular', '--forcar-inativa'],
                [0 => ['file', $nulo, 'r'], 1 => ['file', $saida, 'w'], 2 => ['file', $erroLog, 'w']], $pipes, $raiz, null, ['bypass_shell' => true]);
            if (is_resource($proc)) proc_close($proc);
            $j = is_file($saida) ? json_decode((string)file_get_contents($saida), true) : null;
            foreach ($comLeitor as $cod => $f) {
                $grave = (int)$f['ATIVA'] === 1 ? 'PROBLEMA' : 'ATENCAO';
                $fe = is_array($j) ? ($j['fontes'][$cod] ?? null) : null;
                if (!is_array($fe)) { $add($cod, $grave, 'Teste do leitor (7 dias) não devolveu resultado: ' . mb_substr(is_string($fe) ? $fe : (string)($j['erro'] ?? 'falha ao rodar o leitor'), 0, 200), 'completa'); continue; }
                if (($fe['situacao'] ?? '') === 'ERRO') { $add($cod, $grave, 'Teste do leitor (7 dias) com erro: ' . mb_substr((string)($fe['erro'] ?? ''), 0, 200), 'completa'); continue; }
                $av = [];
                foreach ($fe as $k => $v) if (is_array($v) && $v && array_is_list($v) && is_string($v[0])) foreach ($v as $s) if (preg_match('/HTTP [0-9]|erro|could not|resolve|falh|timed? ?out|empty reply|recus/iu', (string)$s)
                    && !((int)($fe['atos'] ?? 0) > 0 && preg_match('/\bp\d+: HTTP 404\b/', (string)$s))) $av[] = (string)$s; // 16/12: 404 numa página depois da última (paginação) não é falha
                foreach (array_slice(array_unique($av), 0, 3) as $s) $add($cod, 'ATENCAO', 'Teste do leitor: ' . mb_substr($s, 0, 200), 'completa');
                if ((int)($fe['atos'] ?? 0) === 0) $add($cod, 'ATENCAO', 'Teste do leitor: nenhum ato nos últimos 7 dias (período sem normas ou mudança no site).', 'completa');
                else $add($cod, 'OK', 'Teste do leitor: ' . (int)$fe['atos'] . ' atos lidos nos últimos 7 dias.', 'completa');
            }
            if (is_file($erroLog) && filesize($erroLog) === 0) @unlink($erroLog);
        }
    } elseif ($ultCompleta) {
        // diária: vale o resultado da última verificação completa (até 8 dias)
        $r0 = json_decode((string)($ultCompleta['RESUMO'] ?? ''), true);
        foreach ((array)($r0['fontes'] ?? []) as $cod => $x) foreach ((array)($x['itens'] ?? []) as $i) if (($i['origem'] ?? '') === 'completa')
            $add((string)$cod, (string)$i['nivel'], (string)$i['texto'] . ' (verificação completa de ' . date('d/m', strtotime((string)$ultCompleta['FIM_EM'])) . ')', 'completa');
    }

    // ---------------------------------------------------------------- saúde de cada fonte
    $res = []; $tot = ['OK' => 0, 'ATENCAO' => 0, 'PROBLEMA' => 0, 'SEM' => 0]; $mudou = [];
    foreach ($fontes as $f) {
        $cod = (string)$f['CODIGO']; $lst = $itens[$cod] ?? [];
        usort($lst, static fn($a, $b) => $NIVEL[$b['nivel']] <=> $NIVEL[$a['nivel']]);
        $saude = $lst ? $lst[0]['nivel'] : '';
        $motivo = implode(' · ', array_map(static fn($i) => $i['texto'], array_filter($lst, static fn($i) => $i['nivel'] === $saude)));
        $antes = (string)($f['SAUDE'] ?? '');
        $res[$cod] = ['nome' => (string)$f['NOME'], 'ativa' => (int)$f['ATIVA'], 'saude' => $saude, 'anterior' => $antes, 'itens' => $lst];
        $tot[$saude === '' ? 'SEM' : $saude]++;
        if ($saude !== '' && $antes !== '' && $antes !== $saude) $mudou[] = $cod . ' (' . $ROTULO[$antes] . ' → ' . $ROTULO[$saude] . ')';
        if (!$simular && $saude !== '' && ($completa || (int)$f['ATIVA'] === 1 || $antes !== $saude))
            MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], ['SAUDE' => $saude, 'SAUDE_MOTIVO' => mb_substr($motivo, 0, 1000), 'SAUDE_EM' => date('Y-m-d H:i:s')]);
    }
    $n = count($fontes) - $tot['SEM'];
    $msg = ($completa ? 'Verificação completa de ' . $n . ' fontes: ' : 'Verificação diária de ' . $n . ' fontes: ') . $tot['OK'] . ' OK, ' . $tot['ATENCAO'] . ' com atenção, ' . $tot['PROBLEMA'] . ' com problema.';
    $rel += ['mensagem' => $msg, 'totais' => $tot, 'mudaram' => $mudou, 'fontes' => $res];
    $fim = date('Y-m-d H:i:s');
    if (!$simular) MigracaoCrud::atualizar($leg, 'lei_monitor_verificacao', ['CODVERIF' => $codverif], ['SITUACAO' => 'CONCLUIDO', 'FIM_EM' => $fim, 'MENSAGEM' => mb_substr($msg, 0, 1000),
        'OK' => $tot['OK'], 'ATENCAO' => $tot['ATENCAO'], 'PROBLEMA' => $tot['PROBLEMA'],
        'RESUMO' => json_encode(['tipo' => $tipo, 'totais' => $tot, 'mudaram' => $mudou, 'fontes' => $res, 'sites' => $rel['sites'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]);
    $rel['codverif'] = $codverif;

    if ($completa || $tot['PROBLEMA'] > 0 || $mudou) {
        $linhas = [$msg];
        $ruins = array_filter($res, static fn($x) => in_array($x['saude'], ['PROBLEMA', 'ATENCAO'], true));
        uasort($ruins, static fn($a, $b) => [$NIVEL[$b['saude']], $b['ativa']] <=> [$NIVEL[$a['saude']], $a['ativa']]);
        foreach (array_slice($ruins, 0, 12, true) as $cod => $x) $linhas[] = $cod . ' — ' . $ROTULO[$x['saude']] . ': ' . mb_substr((string)$x['itens'][0]['texto'], 0, 160);
        if (count($ruins) > 12) $linhas[] = 'Mais ' . (count($ruins) - 12) . ' fontes na tela Fontes de acompanhamento das leis › Verificações.';
        if ($mudou) $linhas[] = 'Mudaram de situação: ' . implode(', ', $mudou) . '.';
        $linhas[] = 'Início: ' . date('d/m/Y H:i:s', strtotime($inicio)) . '. Fim: ' . date('d/m/Y H:i:s', strtotime($fim)) . '.';
        $titulo = $tot['PROBLEMA'] || $tot['ATENCAO'] ? 'Verificação das fontes: ' . $tot['PROBLEMA'] . ' com problema, ' . $tot['ATENCAO'] . ' com atenção' : 'Verificação das fontes concluída';
        $alertar($titulo, implode("\n", $linhas));
    }
} catch (Throwable $e) {
    $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine();
    if (!$simular && $leg && $codverif) try { MigracaoCrud::atualizar($leg, 'lei_monitor_verificacao', ['CODVERIF' => $codverif], ['SITUACAO' => 'ERRO', 'FIM_EM' => date('Y-m-d H:i:s'), 'MENSAGEM' => mb_substr('Falhou: ' . $e->getMessage(), 0, 1000)]); } catch (Throwable) {}
    if (isset($alertar)) $alertar('Verificação das fontes com erro', 'Falhou: ' . mb_substr($e->getMessage(), 0, 300));
}
$sair($rel);
