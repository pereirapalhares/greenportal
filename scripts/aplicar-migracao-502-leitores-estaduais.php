<?php
declare(strict_types=1);

/*
 * Migração 502 (13/12/2026) — leitores estaduais do Acompanhamento das leis (Fase 7; pedido do usuário: começar por SP e PR).
 * glegislacao_dbp.lei_monitor_fonte:
 *   DOE_SP → LEITOR = ALESP (dados abertos da Assembleia Legislativa de SP: base de normas estaduais, atualizada todo dia)
 *   DOE_PR → LEITOR = PR_CASACIVIL (Sistema Estadual de Legislação da Casa Civil do PR)
 *   TIPO_ACESSO = ARQUIVO (SP) / PAGINA (PR); DIAS_LEITURA = 7 se estiver vazio; observação com a origem dos dados.
 * NÃO ativa as fontes: depois de conferir a simulação do leitor (scripts\lei-monitor-estadual.php --simular --forcar-inativa),
 * o ADMINISTRADOR ativa na tela Manutenção Legal › Fontes de acompanhamento das leis. Ativas, entram no serviço diário LEI_MONITOR.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-502-leitores-estaduais.php [--simular] > C:\Temp\m502.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '502', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => []];
$ALVO = [
    'DOE_SP' => ['LEITOR' => 'ALESP', 'TIPO_ACESSO' => 'ARQUIVO', 'OBS' => 'Leitor ALESP (13/12/2026): normas estaduais pelos dados abertos da Assembleia Legislativa (al.sp.gov.br/dados-abertos, legislacao_normas.zip, atualização diária).'],
    'DOE_PR' => ['LEITOR' => 'PR_CASACIVIL', 'TIPO_ACESSO' => 'PAGINA', 'OBS' => 'Leitor Casa Civil PR (13/12/2026): leis, leis complementares e decretos pelo Sistema Estadual de Legislação (legislacao.pr.gov.br).'],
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
        if (!str_contains($obs, 'Leitor ' . ($cod === 'DOE_SP' ? 'ALESP' : 'Casa Civil PR'))) $d['OBSERVACAO'] = mb_substr(trim($obs . ($obs !== '' ? ' ' : '') . $a['OBS']), 0, 2000);
        $mud = array_filter($d, static fn($v, $k) => (string)($f[$k] ?? '') !== (string)$v, ARRAY_FILTER_USE_BOTH);
        $rel['fontes'][$cod] = ['ativa' => (int)$f['ATIVA'], 'leitor_atual' => (string)($f['LEITOR'] ?? ''), 'muda' => array_keys($mud) ?: 'nada (já aplicada)'];
        if (!$simular && $mud) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], $mud);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
