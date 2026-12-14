<?php
declare(strict_types=1);

/*
 * Migração 506 (13/12/2026) — leitores municipais do acompanhamento das leis (lote 2, "leis municipais que faltam").
 * glegislacao_dbp.lei_monitor_fonte (fontes da migração 498):
 *   DOM_FORTALEZA → LEITOR = SAPL_FORTALEZA (API do SAPL da Câmara Municipal de Fortaleza, sapl.fortaleza.ce.leg.br)
 *   DOM_GOIANIA   → LEITOR = SILEG_GOIANIA  (SILEG da Prefeitura de Goiânia: leis complementares, leis e decretos por ano)
 *   DOM_CURITIBA  → LEITOR = LEGISLADOC_CWB (Legisladoc da Prefeitura de Curitiba: consulta externa de atos)
 * glegislacao_dbp.ambitos: confere "Municipal - Fortaleza", "Municipal - Goiânia" e "Municipal - Curitiba" e cria o que faltar
 * (a norma nova confirmada na tela Acompanhamento das leis é cadastrada nesse âmbito).
 * NÃO ativa as fontes: conferir a simulação (scripts\lei-monitor-estadual.php --simular --forcar-inativa --fontes=DOM_FORTALEZA,...)
 * e ativar na tela Manutenção Legal › Fontes de acompanhamento das leis. Pode rodar de novo (só muda o que falta).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-506-leitores-municipais.php [--simular] > C:\Temp\m506.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '506', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => [], 'ambitos' => []];
$ALVO = [
    'DOM_FORTALEZA' => ['LEITOR' => 'SAPL_FORTALEZA', 'TIPO_ACESSO' => 'API', 'AMBITO' => 'Municipal - Fortaleza', 'URL' => 'https://sapl.fortaleza.ce.leg.br',
        'OBS' => 'Leitor SAPL Fortaleza (13/12/2026): leis, leis complementares e decretos legislativos pela API pública do SAPL da Câmara Municipal (sapl.fortaleza.ce.leg.br).'],
    'DOM_GOIANIA' => ['LEITOR' => 'SILEG_GOIANIA', 'TIPO_ACESSO' => 'PAGINA', 'AMBITO' => 'Municipal - Goiânia', 'URL' => 'https://www.goiania.go.gov.br/casa-civil/legislacao-municipal/',
        'OBS' => 'Leitor SILEG Goiânia (13/12/2026): leis complementares, leis e decretos pela consulta da Casa Civil (sistemas/sileg).'],
    'DOM_CURITIBA' => ['LEITOR' => 'LEGISLADOC_CWB', 'TIPO_ACESSO' => 'PAGINA', 'AMBITO' => 'Municipal - Curitiba', 'URL' => 'https://legisladocexterno.curitiba.pr.gov.br/AtosConsultaExterna.aspx',
        'OBS' => 'Leitor Legisladoc Curitiba (13/12/2026): leis, leis complementares e decretos pela consulta externa de atos da Prefeitura.'],
];
$tem = static fn(array $cols, string $c): bool => in_array(strtolower($c), array_map('strtolower', $cols), true);
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_fonte')) throw new RuntimeException('lei_monitor_fonte não existe (migração 481).');
    $cols = MigracaoCrud::colunas($leg, 'lei_monitor_fonte');

    // âmbitos municipais
    $semAcento = static fn(string $s): string => mb_strtolower(trim(strtr($s, ['â' => 'a', 'ã' => 'a', 'á' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c'])));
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
        if (!$f) { $rel['fontes'][$cod] = 'ERRO: fonte não cadastrada (migração 498)'; $rel['ok'] = false; continue; }
        $d = ['LEITOR' => $a['LEITOR']];
        if ($tem($cols, 'TIPO_ACESSO')) $d['TIPO_ACESSO'] = $a['TIPO_ACESSO'];
        if ($tem($cols, 'URL_SITE')) $d['URL_SITE'] = $a['URL'];
        if ($tem($cols, 'DIAS_LEITURA') && (int)($f['DIAS_LEITURA'] ?? 0) < 1) $d['DIAS_LEITURA'] = 7;
        if ($tem($cols, 'OBSERVACAO')) {
            // tira o "Leitor automático a desenvolver" da 498 e acrescenta o leitor
            $obs = trim(str_replace(['Leitor automático a desenvolver. ', 'Leitor automático a desenvolver.'], '', (string)($f['OBSERVACAO'] ?? '')));
            $obs = trim(preg_replace('/Endereço da consulta às edições a confirmar no site da prefeitura\.\s*/u', '', $obs) ?? $obs);
            if (!str_contains($obs, 'Leitor ' . explode(' (', $a['OBS'])[0] . ' (')) $obs = trim($a['OBS'] . ' ' . $obs);
            $d['OBSERVACAO'] = mb_substr($obs, 0, 1000);
        }
        $mud = array_filter($d, static fn($v, $k) => (string)($f[$k] ?? '') !== (string)$v, ARRAY_FILTER_USE_BOTH);
        $rel['fontes'][$cod] = ['ativa' => (int)$f['ATIVA'], 'ambito' => (string)($f['AMBITO'] ?? ''), 'leitor_atual' => (string)($f['LEITOR'] ?? ''), 'muda' => array_keys($mud) ?: 'nada (já aplicada)'];
        if (!$simular && $mud) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], $mud);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
