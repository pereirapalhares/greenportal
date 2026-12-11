<?php
declare(strict_types=1);

/*
 * Leis internacionais (11/12/2026) — SIMULAÇÃO DO FUNIL, SOMENTE LEITURA.
 * Baixa a base aberta de uma fonte (hoje: Argentina InfoLEG, normativa NACIONAL), aplica os filtros em camadas
 * de storage/lei_monitor/intl/filtros.json e mostra quantas normas sobram em cada camada.
 * Não grava em banco, não chama IA. As candidatas vão para storage/lei_monitor/intl/<FONTE>/candidatas.csv.
 *
 * Camadas: 1 tipo de ato · 2 ano mínimo (exceto leis) · 3 órgão e categoria (InfoLEG titulo_sumario) excluídos
 *          4 exclusões por texto (nomeações, licitações, tarifas, atos para uma empresa...) · 5 tema: precisa de termo FORTE
 *          6 vigência (revogada marcada, não descartada) · faixa ALTA/MÉDIA/BAIXA por pontos (termos, órgão prioritário, tipo, ano)
 * Escopo: cada fonte tem "escopo" (NACIONAL hoje; PROVINCIAL/REGIONAL no futuro, com outra fonte e o mesmo funil).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\lei-monitor-internacional.php --fonte=AR_INFOLEG > C:\Temp\ar1.json
 *      opções: --zip=C:\caminho\base.zip (usa um arquivo já baixado) · --rebaixar (ignora o cache de 30 dias) · --amostra=12
 *      --gravar: grava as candidatas ALTA e MÉDIA que não estão no catálogo em lei_monitor_achado (NOVA_NORMA, PENDENTE) para o ADMINISTRADOR
 *                confirmar na tela Acompanhamento das leis; sem --gravar só mostra o que seria gravado. Nunca altera o catálogo.
 */

set_time_limit(0);
ini_set('memory_limit', '2048M');
$raiz = dirname(__DIR__);
$args = [];
foreach (array_slice($argv, 1) as $a) if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) $args[$m[1]] = $m[2] ?? '1';
$fonte = strtoupper($args['fonte'] ?? 'AR_INFOLEG');
$amostra = max(1, (int)($args['amostra'] ?? 12));
$sair = static function (array $r): never { echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL; exit(($r['ok'] ?? false) ? 0 : 1); };

$cfgArq = $raiz . '/storage/lei_monitor/intl/filtros.json';
$cfg = json_decode((string)@file_get_contents($cfgArq), true);
if (!is_array($cfg)) $sair(['ok' => false, 'erro' => 'filtros.json ausente ou inválido', 'arquivo' => $cfgArq]);
$f = $cfg['fontes'][$fonte] ?? null;
if (!$f) $sair(['ok' => false, 'erro' => "fonte desconhecida: $fonte", 'fontes' => array_keys($cfg['fontes'] ?? [])]);
$pasta = $raiz . '/storage/lei_monitor/intl/' . $fonte;
if (!is_dir($pasta)) mkdir($pasta, 0775, true);

/* ---------- utilitários ---------- */
function intl_norm(string $s): string
{
    if (!mb_check_encoding($s, 'UTF-8')) $s = mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    $s = mb_strtoupper($s, 'UTF-8');
    $s = strtr($s, ['Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ñ' => 'N', 'Ç' => 'C', 'º' => 'O', '°' => 'O', 'ª' => 'A']);
    return preg_replace('/\s+/', ' ', $s) ?? $s;
}
function intl_utf8(string $s): string { return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1'); }
/** Termos encontrados (com limite de palavra no início: "SGA" não casa "RESGATE"). */
function intl_achar(string $txt, array $termos): array
{
    $ach = [];
    foreach ($termos as $t) {
        $t = intl_norm((string)$t);
        if ($t === '') continue;
        if (preg_match('/(?<![A-Z0-9])' . preg_quote($t, '/') . '/', $txt)) $ach[] = $t;
    }
    return $ach;
}
/** Chave de citação: LEY 24051 ou DECRETO 351/79 ('' para outros tipos). */
function intl_chave(string $tipo, string $numero, int $ano): string
{
    $n = ltrim((string)preg_replace('/\D/', '', $numero), '0');
    if ($n === '') return '';
    if (in_array($tipo, ['LEY', 'DECRETO/LEY', 'DECRETO LEY'], true)) return 'LEY ' . $n;
    if (str_starts_with($tipo, 'DECRETO') && $ano) return 'DECRETO ' . $n . '/' . substr((string)$ano, -2);
    return '';
}
/** Leis e decretos citados num texto já normalizado. */
function intl_citacoes(string $t): array
{
    $k = [];
    if (preg_match_all('/\bLEY(?:ES)? (?:NACIONAL )?(?:N(?:O|RO|UMERO)?\.? ?)?(\d{1,2}\.?\d{3})\b/', $t, $m)) foreach ($m[1] as $n) $k['LEY ' . str_replace('.', '', $n)] = true;
    if (preg_match_all('/\bDEC(?:RETO|\.)? ?(?:REGLAMENTARIO )?(?:N(?:O|RO|UMERO)?\.? ?)?(\d{1,5})\/(\d{2,4})\b/', $t, $m, PREG_SET_ORDER))
        foreach ($m as $x) $k['DECRETO ' . ltrim($x[1], '0') . '/' . substr($x[2], -2)] = true;
    return array_keys($k);
}
/** Leis já cadastradas em glegislacao_dbp nos âmbitos da fonte (leitura com sp_crud_select paginado). Falha = sem comparação. */
function intl_catalogo(string $ambito, array $extras): array
{
    $out = ['ok' => false, 'ambitos' => [], 'leis' => [], 'chaves' => [], 'erro' => ''];
    try {
        $raiz = dirname(__DIR__);
        if (!is_file($raiz . '/classes/GreenPortalDatabase.php')) throw new RuntimeException('classes do portal não encontradas');
        require_once $raiz . '/classes/GreenPortalDatabase.php';
        require_once $raiz . '/classes/MigracaoCrud.php';
        $env = GreenPortalDatabase::env();
        $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
        $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $alvo = array_map('intl_norm', array_merge([$ambito], $extras));
        foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) {
            $a = array_change_key_case($a, CASE_UPPER);
            if (in_array(intl_norm((string)($a['DSCAMBITO'] ?? '')), $alvo, true)) $out['ambitos'][(int)$a['CODAMBITO']] = (string)$a['DSCAMBITO'];
        }
        $tipos = [];
        foreach (MigracaoCrud::selecionar($leg, 'tipos') as $t) { $t = array_change_key_case($t, CASE_UPPER); $tipos[(int)($t['CODTIPO'] ?? 0)] = (string)($t['DSCTIPO'] ?? ''); }
        if ($out['ambitos']) foreach (MigracaoCrud::selecionar($leg, 'legislacao') as $l) {
            $l = array_change_key_case($l, CASE_UPPER);
            if (!isset($out['ambitos'][(int)($l['CODAMBITO'] ?? 0)])) continue;
            $n = ltrim((string)preg_replace('/\D/', '', (string)($l['NR'] ?? '')), '0');
            $tipoDsc = $tipos[(int)($l['CODTIPO'] ?? 0)] ?? '';
            $amb = $out['ambitos'][(int)$l['CODAMBITO']];
            $item = ['codigo' => (string)($l['CODIGO'] ?? ''), 'tipo' => $tipoDsc, 'nr' => (string)($l['NR'] ?? ''), 'ano' => (string)($l['ANO'] ?? ''), 'ambito' => $amb,
                'familia' => intl_familia($tipoDsc), 'siglas' => intl_siglas($tipoDsc), 'mercosul' => str_contains(intl_norm($amb), 'MERCOSUL'),
                // tipo com sigla de órgão que não reconhecemos (ex.: "Resolución Conjunta SRYGS y MSYDS"): número+ano não basta para dizer que é a mesma norma
                'verificavel' => intl_siglas($tipoDsc) || trim((string)preg_replace('/\b(LEY|LEI|DECRETO|LEY|RESOLUCION|RESOLUCAO|DISPOSICION|DISPOSICAO|DECISION|DECISAO|CONJUNTA|GENERAL|N|NO|NRO|E|Y|DE|DO|DA)\b|[^A-Z ]/', ' ', intl_norm($tipoDsc))) === '',
                'ma' => (string)($l['MEIO_AMBIENTE'] ?? ''), 'seg' => (string)($l['SEGURANCA'] ?? ''), 'qual' => (string)($l['QUALIDADE'] ?? ''), 'rs' => (string)($l['RESPOSABILIDADE'] ?? '')];
            $out['leis'][] = $item;
            if ($n !== '' && $item['ano'] !== '') $out['chaves'][$n . '|' . $item['ano']][] = $item;
        }
        $out['ok'] = true;
    } catch (Throwable $e) { $out['erro'] = $e->getMessage(); }
    return $out;
}
/** Para cada lei do catálogo: foi achada na fonte? em que etapa do funil parou? */
function intl_resumo_catalogo(array $cat, array $hits): array
{
    if (!$cat['ok']) return ['ok' => false, 'erro' => $cat['erro']];
    $porEtapa = []; $lista = []; $areas = ['ma_ou_seg' => 0, 'so_qualidade' => 0]; $naoVerif = 0;
    foreach ($cat['leis'] as $l) {
        $h = $hits[$l['codigo']] ?? null;
        $etapa = $h['etapa'] ?? (empty($l['verificavel']) ? 'não comparável (sigla de órgão desconhecida)' : 'não achada na fonte');
        $porEtapa[$etapa] = ($porEtapa[$etapa] ?? 0) + 1;
        $maSeg = $l['ma'] === 'Sim' || $l['seg'] === 'Sim' || $l['rs'] === 'Sim';
        $areas[$maSeg ? 'ma_ou_seg' : 'so_qualidade']++;
        if ($maSeg || str_starts_with($etapa, 'candidata')) $lista[] = ['codigo' => $l['codigo'], 'tipo' => $l['tipo'], 'nr' => $l['nr'], 'ano' => $l['ano'], 'ambito' => $l['ambito'],
            'areas' => trim(($l['ma'] === 'Sim' ? 'MA ' : '') . ($l['seg'] === 'Sim' ? 'SEG ' : '') . ($l['qual'] === 'Sim' ? 'QUAL ' : '') . ($l['rs'] === 'Sim' ? 'RS' : '')),
            'etapa' => $etapa, 'casamento' => $h['casamento'] ?? '', 'motivo' => $h['motivo'] ?? '', 'fonte' => $h['fonte'] ?? '', 'titulo_fonte' => $h['titulo'] ?? ''];
    }
    arsort($porEtapa);
    return ['ok' => true, 'ambitos' => array_values($cat['ambitos']), 'leis' => count($cat['leis']), 'areas' => $areas, 'por_etapa' => $porEtapa, 'ma_seg_rs_ou_candidatas' => $lista];
}
/** Família do tipo de ato (português ou espanhol): LEY, DECRETO, RESOLUCION, DISPOSICION, DECISION ou ''. */
function intl_familia(string $t): string
{
    $t = intl_norm($t);
    if (preg_match('/\b(DECRETO[- \/]?LEI|DECRETO[- \/]?LEY)\b/', $t)) return 'LEY';
    if (preg_match('/\b(LEI|LEY)\b/', $t)) return 'LEY';
    if (str_contains($t, 'DECRETO')) return 'DECRETO';
    if (str_contains($t, 'RESOLU')) return 'RESOLUCION';
    if (str_contains($t, 'DISPOSI')) return 'DISPOSICION';
    if (str_contains($t, 'DECIS')) return 'DECISION';
    return '';
}
/** Siglas de órgão reconhecidas num texto (tipo do catálogo ou órgão da InfoLEG). */
function intl_siglas(string $t): array
{
    $t = intl_norm($t);
    $mapa = ['ANMAT' => ['ANMAT', 'MEDICAMENTOS, ALIMENTOS', 'MEDICAMENTOS ALIMENTOS'], 'SENASA' => ['SENASA', 'SANIDAD Y CALIDAD AGROALIMENTARIA', 'SANIDAD ANIMAL'],
        'SRT' => ['SRT', 'RIESGOS DEL TRABAJO'], 'GMC' => ['GMC', 'GRUPO DEL MERCADO COMUN', 'GRUPO MERCADO COMUM'], 'CMC' => ['CMC', 'CONSEJO DEL MERCADO COMUN', 'CONSELHO DO MERCADO COMUM'],
        'SEDRONAR' => ['SEDRONAR', 'PREV.DROG', 'PREVENCION D/LA DROG', 'DROGADICCION', 'PRECURSORES'], 'AMBIENTE' => ['MAYDS', 'SAYDS', 'AMBIENTE'], 'ENERGIA' => ['SECRETARIA DE ENERGIA', 'COMBUSTIBLES', ' SE '],
        'INAL' => ['INAL', 'INSTITUTO NACIONAL DE ALIMENTOS'], 'SAGPYA' => ['SAGPYA', 'AGRICULTURA, GANADERIA'], 'MS' => [' MS ', 'MINISTERIO DE SALUD']];
    $s = [];
    foreach ($mapa as $sg => $pistas) foreach ($pistas as $p) if (str_contains(' ' . $t . ' ', $p)) { $s[] = $sg; break; }
    return $s;
}
/** Linha de lei_monitor_achado (NOVA_NORMA pendente) para uma candidata. */
function intl_achado(string $fonte, array $f, array $c, string $faixa, int $pontos, int $cit): array
{
    $r = $c['r'];
    $nomes = ['LEY' => 'Ley', 'DECRETO' => 'Decreto', 'DECRETO/LEY' => 'Decreto/Ley', 'DECRETO LEY' => 'Decreto/Ley', 'DECRETO DE NECESIDAD Y URGENCIA' => 'Decreto', 'RESOLUCION' => 'Resolución',
        'RESOLUCION CONJUNTA' => 'Resolución Conjunta', 'RESOLUCION GENERAL' => 'Resolución General', 'DISPOSICION' => 'Disposición', 'DECISION' => 'Decisión', 'DIRECTIVA' => 'Directiva'];
    $temasPt = ['MEIO_AMBIENTE' => 'Meio ambiente', 'SST' => 'Saúde e segurança do trabalho', 'RESIDUOS' => 'Resíduos', 'QUIMICOS' => 'Produtos químicos', 'LICENCIAMENTO' => 'Licenciamento', 'RESP_SOCIAL' => 'Responsabilidade social'];
    $num = trim((string)($r['numero_norma'] ?? ''));
    if (in_array($c['tipo'], ['LEY', 'DECRETO/LEY', 'DECRETO LEY'], true) && ctype_digit($num) && strlen($num) > 3) $num = number_format((int)$num, 0, ',', '.');
    $ano = $c['ano'] ? (string)$c['ano'] : '';
    $ato = ($nomes[$c['tipo']] ?? ucfirst(mb_strtolower($c['tipo']))) . ' ' . $num . ($ano !== '' ? '/' . $ano : '');
    $data = (string)($r['fecha_boletin'] ?? '') ?: (string)($r['fecha_sancion'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) $data = $ano !== '' ? $ano . '-01-01' : '1900-01-01';
    $merc = $c['amb'] !== (string)$f['ambito'];
    $tit = intl_utf8(trim((string)($r['titulo_resumido'] ?? ''))); $sum = intl_utf8(trim((string)($r['titulo_sumario'] ?? ''))); $res = intl_utf8(trim((string)($r['texto_resumido'] ?? '')));
    return [
        'CHAVE' => mb_substr($fonte . ':' . (string)($r['id_norma'] ?? ''), 0, 160), 'FONTE' => $merc ? mb_substr($fonte . '_MERCOSUL', 0, 20) : $fonte, 'TIPO' => 'NOVA_NORMA',
        'CONFIANCA' => $faixa, 'DATA_PUBLICACAO' => $data, 'ORGAO' => mb_substr(intl_utf8((string)($r['organismo_origen'] ?? '')), 0, 400), 'ATO' => mb_substr($ato, 0, 400),
        'EMENTA' => mb_substr(trim(($tit !== '' ? $tit : $sum) . ($res !== '' ? ' — ' . $res : '')), 0, 4000),
        'TRECHO' => mb_substr(sprintf('%s · %s · pontos %d · citada por %d · modificada por %d · termos: %s%s', $c['amb'], $sum, $pontos, $cit, (int)($r['modificada_por'] ?? 0), implode(', ', $c['fortes']),
            $c['vol'] ? ' · possível caráter voluntário' : ''), 0, 4000),
        'URL' => mb_substr((string)($r['texto_actualizado'] ?? '') ?: (string)($r['texto_original'] ?? ''), 0, 600),
        'TEMAS' => mb_substr($temasPt[$c['tema']] ?? $c['tema'], 0, 400), 'SITUACAO' => 'PENDENTE',
    ];
}
/** Grava (ou só conta) a fila de normas novas; cadastra as fontes em lei_monitor_fonte (inativas: a carga é por este script). */
function intl_fila(array $fila, string $fonte, array $f, bool $gravar): array
{
    $out = ['modo' => $gravar ? 'GRAVAR' : 'SIMULACAO', 'candidatas' => count($fila), 'por_faixa' => [], 'por_fonte' => [], 'ja_na_fila' => 0, 'inseridos' => 0, 'erros' => []];
    foreach ($fila as $a) { $out['por_faixa'][$a['CONFIANCA']] = ($out['por_faixa'][$a['CONFIANCA']] ?? 0) + 1; $out['por_fonte'][$a['FONTE']] = ($out['por_fonte'][$a['FONTE']] ?? 0) + 1; }
    try {
        $raiz = dirname(__DIR__);
        if (!is_file($raiz . '/classes/GreenPortalDatabase.php')) throw new RuntimeException('classes do portal não encontradas');
        require_once $raiz . '/classes/GreenPortalDatabase.php';
        require_once $raiz . '/classes/MigracaoCrud.php';
        $env = GreenPortalDatabase::env();
        $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
        $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!MigracaoCrud::existe($leg, 'lei_monitor_achado')) throw new RuntimeException('lei_monitor_achado não existe (migração 481).');
        // fontes
        $codigos = array_keys($out['por_fonte']) ?: [$fonte];
        $existentes = [];
        foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_fonte') as $x) $existentes[strtoupper((string)(array_change_key_case($x, CASE_UPPER)['CODIGO'] ?? ''))] = true;
        foreach ($codigos as $cod) {
            if (isset($existentes[strtoupper($cod)])) continue;
            $merc = str_ends_with($cod, '_MERCOSUL');
            $linha = ['CODIGO' => $cod, 'NOME' => $merc ? 'Mercosul (via InfoLEG Argentina)' : (string)($f['nome'] ?? $cod), 'ORGAO' => $merc ? 'Mercosul — GMC/CMC' : 'Ministerio de Justicia — InfoLEG',
                'AMBITO' => $merc ? (string)(array_values($f['ambito_por_orgao'] ?? [])[0] ?? 'Internacional - Mercosul') : (string)$f['ambito'], 'URL_SITE' => 'https://www.argentina.gob.ar/normativa',
                'TIPO_ACESSO' => 'ARQUIVO', 'LEITOR' => 'INFOLEG', 'ATIVA' => 0, 'OBSERVACAO' => 'Carga sob demanda: scripts/lei-monitor-internacional.php --fonte=' . $fonte . ' --gravar (escopo ' . ($f['escopo'] ?? 'NACIONAL') . ').'];
            $out['fontes_criadas'][] = $cod;
            if ($gravar) MigracaoCrud::inserir($leg, 'lei_monitor_fonte', $linha);
        }
        // já na fila (mesma CHAVE)
        $chaves = [];
        foreach ($codigos as $cod) foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_achado', ['FONTE' => $cod]) as $x) { $x = array_change_key_case($x, CASE_UPPER); if ((string)$x['FONTE'] === $cod) $chaves[(string)$x['CHAVE']] = true; }
        foreach ($fila as $a) {
            if (isset($chaves[$a['CHAVE']])) { $out['ja_na_fila']++; continue; }
            if (!$gravar) continue;
            try { MigracaoCrud::inserir($leg, 'lei_monitor_achado', $a); $out['inseridos']++; $chaves[$a['CHAVE']] = true; }
            catch (Throwable $e) { if (count($out['erros']) < 10) $out['erros'][] = $a['CHAVE'] . ': ' . mb_substr($e->getMessage(), 0, 200); }
        }
        $out['seriam_inseridos'] = count($fila) - $out['ja_na_fila'];
        if ($gravar && MigracaoCrud::existe($leg, 'lei_monitor_execucao'))
            MigracaoCrud::inserir($leg, 'lei_monitor_execucao', ['DATA_EDICAO' => date('Y-m-d'), 'FONTE' => $fonte, 'SITUACAO' => $out['erros'] ? 'PARCIAL' : 'OK', 'ARTIGOS' => count($fila),
                'ACHADOS' => $out['inseridos'], 'MENSAGEM' => mb_substr(sprintf('Carga InfoLEG: %d normas novas (ALTA %d, MÉDIA %d) para confirmação.', $out['inseridos'], $out['por_faixa']['ALTA'] ?? 0, $out['por_faixa']['MEDIA'] ?? 0), 0, 1000)]);
    } catch (Throwable $e) { $out['erro'] = $e->getMessage(); }
    return $out;
}
function intl_curl(string $url, ?string $destino = null): array
{
    $ch = curl_init($url);
    $o = [CURLOPT_CONNECTTIMEOUT => 30, CURLOPT_TIMEOUT => $destino ? 1800 : 60, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'GreenPortal-LeiMonitor/1.0'];
    foreach (['E:\\wamp\\apps\\phpmyadmin5.2.3\\vendor\\composer\\ca-bundle\\res\\cacert.pem', 'C:\\wamp\\bin\\php\\cacert.pem', 'C:\\wamp64\\bin\\php\\cacert.pem', 'C:\\php\\cacert.pem',
        php_ini_loaded_file() ? dirname((string)php_ini_loaded_file()) . DIRECTORY_SEPARATOR . 'cacert.pem' : ''] as $c) if ($c !== '' && is_file($c)) { $o[CURLOPT_CAINFO] = $c; break; }
    $fh = null;
    if ($destino) { $fh = fopen($destino . '.part', 'wb'); $o[CURLOPT_FILE] = $fh; } else $o[CURLOPT_RETURNTRANSFER] = true;
    curl_setopt_array($ch, $o);
    $corpo = curl_exec($ch);
    $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch);
    curl_close($ch);
    if ($fh) { fclose($fh); if ($cod === 200 && $err === '') rename($destino . '.part', $destino); else @unlink($destino . '.part'); }
    return ['codigo' => $cod, 'erro' => $err, 'corpo' => is_string($corpo) ? $corpo : ''];
}

/* ---------- 0. obter o arquivo da fonte ---------- */
$gravar = isset($args['gravar']);
$rel = ['ok' => true, 'fonte' => $fonte, 'nome' => $f['nome'] ?? $fonte, 'escopo' => $f['escopo'] ?? 'NACIONAL', 'simulacao' => !$gravar,
    'gravou_em_banco' => false, 'usou_ia' => false, 'filtros_versao' => $cfg['versao'] ?? ''];
if ($fonte !== 'AR_INFOLEG') $sair($rel + ['ok' => false, 'erro' => 'leitor desta fonte ainda não implementado (próxima etapa)', 'status' => $f['_status'] ?? '']);

$zip = $args['zip'] ?? ($pasta . '/' . ($f['recurso'] ?? 'base.zip'));
if (!isset($args['zip']) && (!is_file($zip) || isset($args['rebaixar']) || filemtime($zip) < time() - 30 * 86400)) {
    $api = intl_curl((string)$f['ckan_api']);
    $pk = json_decode($api['corpo'], true);
    $url = '';
    foreach (($pk['result']['resources'] ?? []) as $res) {
        $u = (string)($res['url'] ?? '');
        if (str_contains(strtolower($u), strtolower((string)$f['recurso']))) { $url = $u; break; }
    }
    $rel['download'] = ['api' => $f['ckan_api'], 'api_http' => $api['codigo'], 'api_erro' => $api['erro'], 'url' => $url,
        'recursos_vistos' => array_map(static fn($r) => basename((string)($r['url'] ?? '')), $pk['result']['resources'] ?? [])];
    if ($url === '') $sair($rel + ['ok' => false, 'erro' => 'não achei o arquivo na API do portal de dados. Baixe o zip manualmente e rode com --zip=caminho']);
    $d = intl_curl($url, $zip);
    $rel['download'] += ['http' => $d['codigo'], 'erro' => $d['erro']];
    if (!is_file($zip)) $sair($rel + ['ok' => false, 'erro' => 'falha no download']);
}
if (!is_file($zip)) $sair($rel + ['ok' => false, 'erro' => 'arquivo não encontrado', 'zip' => $zip]);
$rel['arquivo'] = ['caminho' => $zip, 'bytes' => filesize($zip), 'data' => date('Y-m-d H:i', (int)filemtime($zip))];

$za = new ZipArchive();
if ($za->open($zip) !== true) $sair($rel + ['ok' => false, 'erro' => 'zip inválido']);
$csv = '';
for ($i = 0; $i < $za->numFiles; $i++) { $n = (string)$za->getNameIndex($i); if (str_ends_with(strtolower($n), '.csv') && ($csv === '' || $za->statIndex($i)['size'] > $za->statName($csv)['size'])) $csv = $n; }
if ($csv === '') $sair($rel + ['ok' => false, 'erro' => 'zip sem CSV']);
$fh = $za->getStream($csv);

/* ---------- funil ---------- */
$tipos = array_map('intl_norm', $f['tipos_permitidos'] ?? []);
$tiposFortes = array_map('intl_norm', $f['tipos_fortes'] ?? []);
$tiposSemAno = array_map('intl_norm', $f['tipos_sem_ano_minimo'] ?? []);
$anoMin = (int)($f['ano_minimo'] ?? 0);
$orgaos = $f['orgaos_prioritarios'] ?? [];
$orgExcl = $f['orgaos_excluir'] ?? [];
$sumExcl = array_map('intl_norm', $cfg['excluir_sumario'] ?? []);
$excluir = $cfg['excluir_se_conter'] ?? [];
$excecoes = $cfg['excecoes_da_exclusao'] ?? [];
$revog = $cfg['revogacao'] ?? [];
$voluntario = $cfg['voluntario_se_conter'] ?? [];
$temas = $cfg['temas'] ?? [];
$ambOrg = $f['ambito_por_orgao'] ?? [];
/** Remove termos contidos em outro termo achado ("RESIDUOS" dentro de "RESIDUOS PELIGROSOS"): conta raízes distintas. */
$distintos = static function (array $t): array {
    $t = array_values(array_unique($t));
    return array_values(array_filter($t, static function ($a) use ($t) { foreach ($t as $b) if ($b !== $a && str_contains($b, $a)) return false; return true; }));
};

$funil = ['1_total' => 0, '2_tipo_permitido' => 0, '3_ano' => 0, '4_orgao_e_categoria' => 0, '5_sem_exclusao' => 0, '6_com_tema' => 0];
$porTipo = []; $porTipoFora = []; $exclMotivo = []; $porTema = []; $porFaixa = ['ALTA' => 0, 'MEDIA' => 0, 'BAIXA' => 0];
$vig = ['vigente' => 0, 'revogada' => 0]; $porAmbito = []; $volunt = 0; $porDecada = []; $porOrgao = []; $soFracos = 0;
$amostras = []; $cands = []; $refs = []; $derrog = []; $revOutra = 0;
$penal = $cfg['penalizar_administrativo'] ?? [];
$remover = array_map('intl_norm', $cfg['remover_do_texto'] ?? []);
$saida = fopen($pasta . '/candidatas.csv', 'wb');
fwrite($saida, "\xEF\xBB\xBF");
fputcsv($saida, ['faixa', 'pontos', 'tema', 'ambito', 'escopo', 'id_norma', 'tipo', 'numero', 'classe', 'orgao', 'data_sancion', 'data_boletin', 'titulo', 'sumario', 'resumo', 'vigencia', 'motivo_baixa', 'ja_no_catalogo', 'voluntario', 'citada_por', 'modificada_por', 'termos_fortes', 'termos_fracos', 'link'], ';', '"', '');
$conta = static function (array &$a, string $k): void { $a[$k] = ($a[$k] ?? 0) + 1; };
$ultimo = '';
$excl = static function (string $m) use (&$exclMotivo, &$ultimo): void { $exclMotivo[$m] = ($exclMotivo[$m] ?? 0) + 1; $ultimo = $m; };
// catálogo atual (glegislacao_dbp, só leitura): normas já cadastradas nos âmbitos desta fonte, por número+ano
$catalogo = intl_catalogo((string)$f['ambito'], array_values($f['ambito_por_orgao'] ?? []));
// casa por número + ano + família do tipo + Mercosul/Argentina; se o tipo do catálogo traz sigla de órgão (ANMAT, SRT, GMC...), o órgão da fonte tem de bater
$catHit = []; $catInfo = []; $catMarca = static function (array $r) use ($catalogo, &$catInfo): array {
    $n = ltrim((string)preg_replace('/\D/', '', (string)($r['numero_norma'] ?? '')), '0');
    if ($n === '' || !$catalogo['chaves']) return [];
    $fam = intl_familia((string)($r['tipo_norma'] ?? ''));
    $org = (string)($r['organismo_origen'] ?? '');
    $merc = str_contains(intl_norm($org), 'MERCADO COMUN');
    $sigOrg = intl_siglas($org);
    $cods = [];
    foreach (array_unique([substr((string)($r['fecha_sancion'] ?? ''), 0, 4), substr((string)($r['fecha_boletin'] ?? ''), 0, 4)]) as $a) {
        foreach ($catalogo['chaves'][$n . '|' . $a] ?? [] as $it) {
            if ($it['familia'] !== '' && $it['familia'] !== $fam) continue;
            if (!$it['verificavel']) continue;
            if ($it['mercosul'] !== $merc) continue;
            if ($it['siglas'] && !array_intersect($it['siglas'], $sigOrg)) continue;
            $cods[$it['codigo']] = true;
            $catInfo[$it['codigo']] = ($it['familia'] !== '' ? 'tipo' : 'só número') . ($it['siglas'] ? '+órgão' : '');
        }
    }
    return array_keys($cods);
};

$cab = null;
while (($l = fgetcsv($fh, 0, ',', '"', '')) !== false) {
    if ($cab === null) { $cab = array_map(static fn($c) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$c))), $l); continue; }
    if (count($l) < count($cab)) continue;
    $r = array_combine($cab, array_slice($l, 0, count($cab)));
    $funil['1_total']++;
    $ck = $catMarca($r); $ultimo = '';
    foreach ($ck as $c) $catHit[$c] = ['etapa' => 'tipo de ato fora', 'motivo' => (string)($r['tipo_norma'] ?? ''), 'id_norma' => (string)($r['id_norma'] ?? ''), 'casamento' => $catInfo[$c] ?? '',
        'fonte' => intl_utf8(trim((string)($r['tipo_norma'] ?? '') . ' ' . (string)($r['numero_norma'] ?? '') . ' — ' . (string)($r['organismo_origen'] ?? ''))), 'titulo' => intl_utf8((string)($r['titulo_resumido'] ?? ''))];
    $tipo = intl_norm((string)($r['tipo_norma'] ?? ''));
    if (!in_array($tipo, $tipos, true)) { $conta($porTipoFora, $tipo); continue; }
    $funil['2_tipo_permitido']++;
    // conta citações a leis/decretos em toda a base permitida (a própria norma não conta)
    $proprio = intl_chave($tipo, (string)($r['numero_norma'] ?? ''), (int)substr((string)($r['fecha_sancion'] ?? ''), 0, 4));
    $txtCit = intl_norm((string)($r['titulo_resumido'] ?? '') . ' ' . (string)($r['texto_resumido'] ?? ''));
    foreach (intl_citacoes($txtCit) as $cit1) if ($cit1 !== $proprio) $refs[$cit1] = ($refs[$cit1] ?? 0) + 1;
    // revogação feita por OUTRA norma ("DEROGASE LA LEY 13.908"): só derrogação total (sem artigo/inciso/anexo no trecho)
    if (str_contains($txtCit, 'DEROGA') && preg_match_all('/\bDEROGA(?:SE|NSE)\b((?:[^.;]|\.(?=\d)){0,160})/', $txtCit, $mm))
        foreach ($mm[1] as $trecho) if (!preg_match('/ARTICULO|ART\.|INCISO|ANEXO|PARRAFO|CAPITULO|PUNTO/', $trecho)) foreach (intl_citacoes($trecho) as $cit1) if ($cit1 !== $proprio) $derrog[$cit1] = intl_utf8(trim((string)($r['tipo_norma'] ?? '') . ' ' . (string)($r['numero_norma'] ?? '')));

    $data = (string)($r['fecha_sancion'] ?? '') ?: (string)($r['fecha_boletin'] ?? '');
    $ano = (int)substr($data, 0, 4);
    if ($anoMin && $ano && $ano < $anoMin && !in_array($tipo, $tiposSemAno, true)) { $excl('(anterior a ' . $anoMin . ')'); foreach ($ck as $c) $catHit[$c] = ['etapa' => 'ano'] + $catHit[$c]; continue; }
    $funil['3_ano']++;
    $org = intl_norm((string)($r['organismo_origen'] ?? ''));
    $sumN = intl_norm((string)($r['titulo_sumario'] ?? ''));
    if ($e = intl_achar($org, $orgExcl)) { $excl('(órgão) ' . $e[0]); foreach ($ck as $c) $catHit[$c] = ['etapa' => 'exclusão', 'motivo' => $ultimo] + $catHit[$c]; continue; }
    $se = '';
    foreach ($sumExcl as $s) if ($s !== '' && str_starts_with($sumN, $s)) { $se = $s; break; }
    if ($se !== '') { $excl('(categoria) ' . $se); foreach ($ck as $c) $catHit[$c] = ['etapa' => 'exclusão', 'motivo' => $ultimo] + $catHit[$c]; continue; }
    $funil['4_orgao_e_categoria']++;
    $porTipo[$tipo] = ($porTipo[$tipo] ?? 0) + 1;

    $tit = (string)($r['titulo_resumido'] ?? ''); $sum = (string)($r['titulo_sumario'] ?? ''); $res = (string)($r['texto_resumido'] ?? '');
    $txt = intl_norm($tit . ' | ' . $sum . ' | ' . mb_substr($res, 0, 1500));
    $ex = intl_achar($txt, $excluir);
    if ($ex && !intl_achar($txt, $excecoes)) { $excl($ex[0]); foreach ($ck as $c) $catHit[$c] = ['etapa' => 'exclusão', 'motivo' => $ultimo] + $catHit[$c]; continue; }
    if (preg_match('/\b(S\.? ?A\.?|S\.? ?R\.? ?L\.?|S\.? ?A\.? ?U\.?|S\.A\.I\.C\.?|LLC\.?|PLC|LTDA\.?|INC\.?)( |$|\)|,)/', intl_norm($tit))) { $excl('(empresa no título)'); foreach ($ck as $c) $catHit[$c] = ['etapa' => 'exclusão', 'motivo' => $ultimo] + $catHit[$c]; continue; }
    $funil['5_sem_exclusao']++;

    $orgPri = (bool)intl_achar($org, $orgaos);
    $txtT = $txt; foreach ($remover as $rm) $txtT = str_replace($rm, ' ', $txtT);
    $porT = []; $fortes = []; $fracos = [];
    foreach ($temas as $tema => $lst) {
        $fo = $distintos(intl_achar($txtT, $lst['fortes'] ?? []));
        $fr = $distintos(intl_achar($txtT, $lst['fracos'] ?? []));
        $fr = array_values(array_filter($fr, static function ($a) use ($fo) { foreach ($fo as $b) if (str_contains($b, $a)) return false; return true; }));
        if ($fo || $fr) { $porT[$tema] = 2 * count($fo) + count($fr); $fortes = array_merge($fortes, $fo); $fracos = array_merge($fracos, $fr); }
    }
    $fortes = $distintos($fortes); $fracos = $distintos($fracos);
    // candidata: ao menos um termo forte (os fracos só somam pontos)
    if (!$fortes) { if ($fracos) $soFracos++; foreach ($ck as $c) $catHit[$c] = ['etapa' => 'sem tema', 'motivo' => implode(', ', $fracos)] + $catHit[$c]; continue; }
    $funil['6_com_tema']++;
    arsort($porT);
    $temaPrinc = (string)array_key_first($porT);
    foreach (array_keys($porT) as $t) $conta($porTema, $t);

    $obsTxt = intl_norm((string)($r['observaciones'] ?? '') . ' | ' . mb_substr($res, 0, 300));
    $v = intl_achar($obsTxt, $revog) ? 'revogada' : 'vigente';
    $vig[$v]++;
    $conta($porOrgao, $org);
    $vol = (bool)intl_achar($txt, $voluntario);
    if ($vol) $volunt++;
    $amb = (string)$f['ambito'];
    foreach ($ambOrg as $chave => $a) if (str_contains($org, intl_norm((string)$chave))) { $amb = (string)$a; break; }
    $conta($porAmbito, $amb);
    $cands[] = ['r' => $r, 'tipo' => $tipo, 'ano' => $ano, 'data' => $data, 'tema' => $temaPrinc, 'amb' => $amb, 'v' => $v, 'vol' => $vol, 'orgPri' => $orgPri,
        'fortes' => $fortes, 'fracos' => $fracos, 'adm' => (bool)intl_achar(intl_norm($tit . ' | ' . mb_substr($res, 0, 200)), $penal),
        'cat' => $ck, 'chave' => intl_chave($tipo, (string)($r['numero_norma'] ?? ''), $ano)];
}
$za->close();

// importância: quantas normas da base citam esta (LEY 24051, DECRETO 351/79) + quantas a modificam (campo modificada_por)
// resoluções conjuntas aparecem uma vez por órgão: fica uma só (mesmo tipo, número, data e título)
$vistos = []; $duplicadas = 0;
$cands = array_values(array_filter($cands, static function ($c) use (&$vistos, &$duplicadas) {
    $k = $c['tipo'] . '|' . ($c['r']['numero_norma'] ?? '') . '|' . $c['data'] . '|' . intl_norm((string)($c['r']['titulo_resumido'] ?? ''));
    if (isset($vistos[$k])) { $duplicadas++; return false; }
    return $vistos[$k] = true;
}));
$motivosBaixa = []; $jaNoCatalogo = 0; $fila = [];
foreach ($cands as $c) {
    $r = $c['r'];
    $cit = $c['chave'] !== '' ? (int)($refs[$c['chave']] ?? 0) : 0;
    if ($c['v'] === 'vigente' && $c['chave'] !== '' && isset($derrog[$c['chave']])) { $c['v'] = 'revogada'; $revOutra++; $vig['vigente']--; $vig['revogada']++; }
    $imp = $cit + (int)($r['modificada_por'] ?? 0);
    $bonusImp = $imp >= 20 ? 3 : ($imp >= 5 ? 2 : ($imp >= 1 ? 1 : 0));
    $pontos = 2 * count($c['fortes']) + min(2, count($c['fracos'])) + ($c['orgPri'] ? 1 : 0) + (in_array($c['tipo'], $tiposFortes, true) ? 1 : 0)
        + ($c['ano'] >= 1995 ? 1 : 0) + $bonusImp - ($c['adm'] ? 2 : 0);
    $faixa = $pontos >= 6 && $c['v'] === 'vigente' && !$c['vol'] ? 'ALTA' : ($pontos >= 3 && $c['v'] === 'vigente' ? 'MEDIA' : 'BAIXA');
    $porFaixa[$faixa]++;
    $motivo = $faixa !== 'BAIXA' ? '' : ($c['v'] !== 'vigente' ? 'revogada' : ($pontos < 3 ? 'poucos pontos' : 'voluntária'));
    if ($motivo !== '') $conta($motivosBaixa, $motivo);
    $noCat = [];
    foreach ($c['cat'] as $kc) { $noCat[] = $kc; $catHit[$kc] = ['etapa' => 'candidata ' . $faixa, 'motivo' => ''] + ($catHit[$kc] ?? []); }
    if ($noCat) $jaNoCatalogo++;
    if (!$noCat && ($faixa === 'ALTA' || $faixa === 'MEDIA')) $fila[] = intl_achado($fonte, $f, $c, $faixa, $pontos, $cit);
    if ($c['ano']) $conta($porDecada, substr((string)$c['ano'], 0, 3) . '0s');
    $tit = (string)($r['titulo_resumido'] ?? ''); $res = (string)($r['texto_resumido'] ?? '');
    $link = (string)($r['texto_actualizado'] ?? '') ?: (string)($r['texto_original'] ?? '');
    fputcsv($saida, [$faixa, $pontos, $c['tema'], $c['amb'], (string)$f['escopo'], (string)($r['id_norma'] ?? ''), $c['tipo'], (string)($r['numero_norma'] ?? ''), intl_utf8((string)($r['clase_norma'] ?? '')),
        intl_utf8((string)($r['organismo_origen'] ?? '')), (string)($r['fecha_sancion'] ?? ''), (string)($r['fecha_boletin'] ?? ''), intl_utf8($tit), intl_utf8((string)($r['titulo_sumario'] ?? '')),
        intl_utf8(mb_substr($res, 0, 400)), $c['v'], $motivo, implode(' ', $noCat), $c['vol'] ? 'S' : '', $cit, (int)($r['modificada_por'] ?? 0), implode(', ', $c['fortes']), implode(', ', $c['fracos']), $link], ';', '"', '');
    $amostras[$faixa . '|' . $c['tema']][] = ['tipo' => $c['tipo'] . ' ' . ($r['numero_norma'] ?? ''), 'data' => $c['data'], 'orgao' => intl_utf8((string)($r['organismo_origen'] ?? '')),
        'titulo' => intl_utf8($tit), 'resumo' => intl_utf8(mb_substr($res, 0, 160)), 'pontos' => $pontos, 'citada_por' => $cit, 'modificada_por' => (int)($r['modificada_por'] ?? 0),
        'fortes' => implode(', ', $c['fortes']), 'ja_no_catalogo' => implode(' ', $noCat)];
}
fclose($saida);
arsort($porTipo); arsort($porTipoFora); arsort($exclMotivo); arsort($porTema); arsort($porOrgao); ksort($porDecada); ksort($amostras);
// amostras: as de mais pontos (ALTA/MÉDIA) e as de menos pontos (BAIXA), para ver as bordas
foreach ($amostras as $k => &$am) {
    usort($am, static fn($a, $b) => $b['pontos'] <=> $a['pontos'] ?: strcmp((string)$b['data'], (string)$a['data']));
    $am = str_starts_with($k, 'BAIXA') ? array_slice($am, 0, $amostra) : array_merge(array_slice($am, 0, $amostra - 4), array_slice($am, -4));
}
unset($am);
$rel['fila'] = intl_fila($fila, $fonte, $f, $gravar);
if ($gravar && !empty($rel['fila']['inseridos'])) $rel['gravou_em_banco'] = true;
$rel += [
    'csv_interno' => $csv,
    'funil' => $funil,
    'descartadas_so_termos_fracos' => $soFracos,
    'faixas' => $porFaixa,
    'baixa_motivos' => $motivosBaixa,
    'revogadas_por_outra_norma' => $revOutra,
    'conjuntas_duplicadas_removidas' => $duplicadas,
    'candidatas_ja_no_catalogo' => $jaNoCatalogo,
    'catalogo_atual' => intl_resumo_catalogo($catalogo, $catHit),
    'vigencia' => $vig,
    'voluntarias' => $volunt,
    'por_tema' => $porTema,
    'por_ambito' => $porAmbito,
    'por_decada' => $porDecada,
    'tipos_aceitos' => $porTipo,
    'tipos_fora_top' => array_slice($porTipoFora, 0, 15, true),
    'exclusoes_top' => array_slice($exclMotivo, 0, 50, true),
    'orgaos_top' => array_slice($porOrgao, 0, 40, true),
    'candidatas_csv' => $pasta . DIRECTORY_SEPARATOR . 'candidatas.csv',
    'amostras' => $amostras,
];
$sair($rel);
