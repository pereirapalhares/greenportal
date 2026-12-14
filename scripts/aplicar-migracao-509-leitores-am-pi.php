<?php
declare(strict_types=1);

/*
 * Migração 509 (14/12/2026) — acompanhamento das leis: Amazonas e Piauí pelas Assembleias Legislativas (SAPL / Interlegis).
 * glegislacao_dbp.lei_monitor_fonte:
 *   DOE_AM → LEITOR = SAPL_ALEAM (API pública do SAPL da ALEAM, sapl.al.am.leg.br: leis ordinárias, complementares, delegadas,
 *            promulgadas e emendas à Constituição do Estado). Não ativa.
 *   DOE_PI → NOVA (se não existir), LEITOR = SAPL_ALEPI (API pública do SAPL da ALEPI, sapl.al.pi.leg.br: leis, leis complementares,
 *            leis delegadas, decretos e emendas). Não ativa.
 * Confere os âmbitos "Estadual - Amazonas" e "Estadual - Piauí" e cria o que faltar.
 * Depois: simular a leitura (scripts\lei-monitor-estadual.php --simular --forcar-inativa --fontes=DOE_AM,DOE_PI) e ativar na tela
 * Manutenção Legal › Fontes de acompanhamento das leis. Pode rodar de novo (só muda o que falta).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-509-leitores-am-pi.php [--simular] > C:\Temp\m509.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '509', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => [], 'ambitos' => []];
$tem = static fn(array $cols, string $c): bool => in_array(strtolower($c), array_map('strtolower', $cols), true);
$semAcento = static fn(string $s): string => mb_strtolower(trim(strtr($s, ['â' => 'a', 'ã' => 'a', 'á' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c'])));
$ALVO = [
    'DOE_AM' => ['NOME' => 'Diário Oficial do Estado do Amazonas', 'ORGAO' => 'Assembleia Legislativa do Estado do Amazonas (ALEAM)', 'AMBITO' => 'Estadual - Amazonas', 'UF' => 'AM',
        'LEITOR' => 'SAPL_ALEAM', 'TIPO_ACESSO' => 'API', 'URL' => 'https://sapl.al.am.leg.br',
        'OBS' => 'Leitor SAPL ALEAM (14/12/2026): leis ordinárias, complementares, delegadas, promulgadas e emendas à Constituição pela API pública do SAPL da Assembleia Legislativa do Amazonas.'],
    'DOE_PI' => ['NOME' => 'Diário Oficial do Estado do Piauí', 'ORGAO' => 'Assembleia Legislativa do Estado do Piauí (ALEPI)', 'AMBITO' => 'Estadual - Piauí', 'UF' => 'PI',
        'LEITOR' => 'SAPL_ALEPI', 'TIPO_ACESSO' => 'API', 'URL' => 'https://sapl.al.pi.leg.br',
        'OBS' => 'Leitor SAPL ALEPI (14/12/2026): leis, leis complementares, leis delegadas, decretos e emendas à Constituição pela API pública do SAPL da Assembleia Legislativa do Piauí.'],
];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_fonte')) throw new RuntimeException('lei_monitor_fonte não existe (migração 481).');
    $cols = MigracaoCrud::colunas($leg, 'lei_monitor_fonte');

    $ambs = [];
    foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) { $a = array_change_key_case($a, CASE_UPPER); $ambs[$semAcento((string)$a['DSCAMBITO'])] = $a; }
    $colsAmb = MigracaoCrud::colunas($leg, 'ambitos');
    foreach ($ALVO as $a) {
        $k = $semAcento($a['AMBITO']);
        if (isset($ambs[$k])) { $rel['ambitos'][$a['AMBITO']] = 'já existe (CODAMBITO ' . (int)$ambs[$k]['CODAMBITO'] . ')'; continue; }
        $d = ['DSCAMBITO' => $a['AMBITO']];
        foreach (['ATIVO' => 1, 'ATIVA' => 1] as $c => $v) if ($tem($colsAmb, $c)) $d[$c] = $v;
        $rel['ambitos'][$a['AMBITO']] = $simular ? 'será criado' : 'criado';
        if (!$simular) MigracaoCrud::inserir($leg, 'ambitos', $d);
    }

    foreach ($ALVO as $cod => $a) {
        $f = null;
        foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_fonte', ['CODIGO' => $cod]) as $x) { $x = array_change_key_case($x, CASE_UPPER); if ((string)$x['CODIGO'] === $cod) $f = $x; }
        if (!$f) {
            $d = ['CODIGO' => $cod, 'NOME' => $a['NOME'], 'ORGAO' => $a['ORGAO'], 'AMBITO' => $a['AMBITO'], 'UF' => $a['UF'], 'URL_SITE' => $a['URL'], 'REQUER_CADASTRO' => 0,
                'TIPO_ACESSO' => $a['TIPO_ACESSO'], 'LEITOR' => $a['LEITOR'], 'ATIVA' => 0, 'DIAS_LEITURA' => 10, 'OBSERVACAO' => $a['OBS']];
            $d = array_filter($d, static fn($k) => $tem($cols, $k), ARRAY_FILTER_USE_KEY);
            $rel['fontes'][$cod] = ['nova' => true, 'grava' => array_keys($d)];
            if (!$simular) MigracaoCrud::inserir($leg, 'lei_monitor_fonte', $d);
            continue;
        }
        $d = ['LEITOR' => $a['LEITOR']];
        if ($tem($cols, 'TIPO_ACESSO')) $d['TIPO_ACESSO'] = $a['TIPO_ACESSO'];
        if ($tem($cols, 'URL_SITE')) $d['URL_SITE'] = $a['URL'];
        if ($tem($cols, 'DIAS_LEITURA') && (int)($f['DIAS_LEITURA'] ?? 0) < 1) $d['DIAS_LEITURA'] = 10;
        if ($tem($cols, 'OBSERVACAO')) {
            $obs = trim(str_replace(['Leitor automático a desenvolver. ', 'Leitor automático a desenvolver.'], '', (string)($f['OBSERVACAO'] ?? '')));
            if (!str_contains($obs, explode(' (', $a['OBS'])[0] . ' (')) $obs = trim($a['OBS'] . ' ' . $obs);
            $d['OBSERVACAO'] = mb_substr($obs, 0, 1000);
        }
        $mud = array_filter($d, static fn($v, $k) => (string)($f[$k] ?? '') !== (string)$v, ARRAY_FILTER_USE_BOTH);
        $rel['fontes'][$cod] = ['ativa' => (int)$f['ATIVA'], 'ambito' => (string)($f['AMBITO'] ?? ''), 'leitor_atual' => (string)($f['LEITOR'] ?? ''), 'muda' => array_keys($mud) ?: 'nada (já aplicada)'];
        if (!$simular && $mud) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], $mud);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
