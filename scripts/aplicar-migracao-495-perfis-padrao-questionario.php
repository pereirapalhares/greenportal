<?php
declare(strict_types=1);

/*
 * Migração 495 (13/12/2026) — empresas criadas pela Nova empresa: os perfis padrão Administrador da empresa (PADRAO_ADM_EMPRESA)
 * e Gestor (PADRAO_GESTOR) passam a ter "Aplicar questionário" ligado (perfis.aplicar_questionario = 1), como o PerfisPadrao faz
 * desde 11/12 (teste Arno). Sem isso ninguém recebe o questionário do perfil de atribuições. Os demais perfis não mudam.
 * Bancos: empresa_nova SITUACAO = CRIADA (ou --banco=, só entre esses).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-495-perfis-padrao-questionario.php [--simular] [--banco=garno_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
$env = GreenPortalDatabase::env();
$u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$criados = [];
foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); if ((string)$l['SITUACAO'] === 'CRIADA' && trim((string)$l['BANCO']) !== '') $criados[] = strtolower(trim((string)$l['BANCO'])); }
$bancos = $filtro ? array_values(array_intersect($filtro, $criados)) : $criados;
$rel = ['ok' => true, 'migracao' => '495', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
foreach ($bancos as $banco) {
    try {
        $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!in_array('aplicar_questionario', MigracaoCrud::colunas($p, 'perfis'), true)) { $rel['bancos'][$banco] = 'sem a coluna perfis.aplicar_questionario'; continue; }
        $info = [];
        foreach (MigracaoCrud::selecionar($p, 'perfis') as $pf) {
            $pf = array_change_key_case($pf, CASE_LOWER);
            $cod = strtoupper((string)$pf['codigo']);
            if (!in_array($cod, ['PADRAO_ADM_EMPRESA', 'PADRAO_GESTOR'], true)) continue;
            if ((int)$pf['aplicar_questionario'] === 1) { $info[$cod] = 'já estava ligado'; continue; }
            if (!$simular) MigracaoCrud::atualizar($p, 'perfis', ['codperfil' => (int)$pf['codperfil']], ['aplicar_questionario' => 1]);
            $info[$cod] = $simular ? 'seria ligado' : 'ligado';
        }
        $rel['bancos'][$banco] = $info ?: 'sem perfis padrão';
    } catch (Throwable $e) { $rel['ok'] = false; $rel['bancos'][$banco] = 'ERRO: ' . $e->getMessage(); }
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
