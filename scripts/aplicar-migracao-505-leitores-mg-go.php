<?php
declare(strict_types=1);

/*
 * Migração 505 (13/12/2026) — leitores estaduais de MG, GO, BA, SC e RS (lote 2, mesmo código da 502). Pode rodar de novo (só muda o que falta).
 * glegislacao_dbp.lei_monitor_fonte:
 *   DOE_MG → LEITOR = ALMG (dados abertos da ALMG, CSV do ano); DOE_GO → LEITOR = GO_CASACIVIL (API do Legisla, Casa Civil de Goiás);
 *   DOE_BA → LEITOR = BA_CASACIVIL (Portal de Legislação da Casa Civil da Bahia); DOE_SC → SC_ALESC (Legislação SC);
 *   DOE_RS → RS_ALRS (Sistema Legis da Assembleia do RS).
 * NÃO ativa as fontes: depois de conferir a simulação do leitor (scripts\lei-monitor-estadual.php --simular --forcar-inativa),
 * o ADMINISTRADOR ativa na tela Manutenção Legal › Fontes de acompanhamento das leis. Ativas, entram no serviço diário LEI_MONITOR.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-505-leitores-mg-go.php [--simular] > C:\Temp\m505.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '505', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => []];
$ALVO = [
    'DOE_MG' => ['LEITOR' => 'ALMG', 'TIPO_ACESSO' => 'ARQUIVO', 'OBS' => 'Leitor ALMG (13/12/2026): legislação mineira pelos dados abertos da Assembleia (dadosabertos.almg.gov.br, CSV do ano, leis e decretos).'],
    'DOE_GO' => ['LEITOR' => 'GO_CASACIVIL', 'TIPO_ACESSO' => 'API', 'OBS' => 'Leitor Legisla GO (13/12/2026): leis e decretos pela API pública da Casa Civil de Goiás (legisla.casacivil.go.gov.br).'],
    'DOE_BA' => ['LEITOR' => 'BA_CASACIVIL', 'TIPO_ACESSO' => 'PAGINA', 'OBS' => 'Leitor Casa Civil BA (13/12/2026): leis, leis complementares e decretos numerados pelo Portal de Legislação (legislabahia.ba.gov.br).'],
    'DOE_SC' => ['LEITOR' => 'SC_ALESC', 'TIPO_ACESSO' => 'PAGINA', 'OBS' => 'Leitor ALESC (13/12/2026): leis e decretos do Executivo pelo Legislação SC (leis.alesc.sc.gov.br).'],
    'DOE_RS' => ['LEITOR' => 'RS_ALRS', 'TIPO_ACESSO' => 'PAGINA', 'OBS' => 'Leitor ALRS (13/12/2026): leis e decretos pelo Sistema Legis da Assembleia (al.rs.gov.br/legis).'],
];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_fonte')) throw new RuntimeException('lei_monitor_fonte não existe (migração 481).');
    $cols = MigracaoCrud::colunas($leg, 'lei_monitor_fonte');
    foreach ($ALVO as $cod => $a) {
        $f = null;
        foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_fonte', ['CODIGO' => $cod]) as $x) { $x = array_change_key_case($x, CASE_UPPER); if ((string)$x['CODIGO'] === $cod) $f = $x; }
        if (!$f) { $rel['fontes'][$cod] = 'ERRO: fonte não cadastrada'; $rel['ok'] = false; continue; }
        $d = ['LEITOR' => $a['LEITOR']];
        if (in_array('tipo_acesso', $cols, true) || in_array('TIPO_ACESSO', $cols, true)) $d['TIPO_ACESSO'] = $a['TIPO_ACESSO'];
        if ((in_array('dias_leitura', $cols, true) || in_array('DIAS_LEITURA', $cols, true)) && (int)($f['DIAS_LEITURA'] ?? 0) < 1) $d['DIAS_LEITURA'] = 7;
        $obs = trim((string)($f['OBSERVACAO'] ?? ''));
        if (!str_contains($obs, 'Leitor ' . (['DOE_MG' => 'ALMG', 'DOE_GO' => 'Legisla GO', 'DOE_BA' => 'Casa Civil BA', 'DOE_SC' => 'ALESC', 'DOE_RS' => 'ALRS'][$cod] ?? $cod))) $d['OBSERVACAO'] = mb_substr(trim($obs . ($obs !== '' ? ' ' : '') . $a['OBS']), 0, 2000);
        $mud = array_filter($d, static fn($v, $k) => (string)($f[$k] ?? '') !== (string)$v, ARRAY_FILTER_USE_BOTH);
        $rel['fontes'][$cod] = ['ativa' => (int)$f['ATIVA'], 'leitor_atual' => (string)($f['LEITOR'] ?? ''), 'muda' => array_keys($mud) ?: 'nada (já aplicada)'];
        if (!$simular && $mud) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], $mud);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
