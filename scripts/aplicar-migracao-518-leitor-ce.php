<?php
declare(strict_types=1);

/*
 * Migração 518 (15/12/2026) — leitor estadual do Ceará (ALECE). Pode rodar de novo (só muda o que falta).
 * glegislacao_dbp.lei_monitor_fonte: DOE_CE → LEITOR = CE_ALECE (leis ordinárias e complementares pelos ementários da Assembleia).
 * NÃO ativa a fonte: depois de conferir a simulação (scripts\lei-monitor-estadual.php --fontes=DOE_CE --simular --forcar-inativa),
 * o ADMINISTRADOR ativa na tela Manutenção Legal › Fontes de acompanhamento das leis.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-518-leitor-ce.php [--simular] > C:\Temp\m518.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '518', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => []];
$ALVO = [
    'DOE_CE' => ['LEITOR' => 'CE_ALECE', 'TIPO_ACESSO' => 'PAGINA', 'OBS' => 'Leitor ALECE (15/12/2026): leis ordinárias e complementares do Ceará pelos ementários da Assembleia (www2.al.ce.gov.br/legislativo); decretos do Executivo não estão nesse site.'],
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
        if (!str_contains($obs, 'Leitor ' . (['DOE_CE' => 'ALECE'][$cod] ?? $cod))) $d['OBSERVACAO'] = mb_substr(trim($obs . ($obs !== '' ? ' ' : '') . $a['OBS']), 0, 2000);
        $mud = array_filter($d, static fn($v, $k) => (string)($f[$k] ?? '') !== (string)$v, ARRAY_FILTER_USE_BOTH);
        $rel['fontes'][$cod] = ['ativa' => (int)$f['ATIVA'], 'leitor_atual' => (string)($f['LEITOR'] ?? ''), 'muda' => array_keys($mud) ?: 'nada (já aplicada)'];
        if (!$simular && $mud) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], $mud);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
