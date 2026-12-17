<?php
declare(strict_types=1);

/*
 * Agente ISO 14001 — quem receberia o alerta-resumo (vw_resp_auto_adm) em cada empresa com o agente ligado. Só leitura.
 * Mostra código, nome e perfil (sem e-mail). Uso: php scripts\auditor-iso14001-destinatarios.php [--banco=gmodelo_dbp] [--todas]
 * --todas (lg850): mostra também onde os agentes estão desligados (para conferir antes de ligar).
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/AuditorIso14001.php';
require_once dirname(__DIR__) . '/classes/AuditorHomologacao.php';

$todas = in_array('--todas', $argv ?? [], true);
$filtro = []; foreach (array_slice($argv ?? [], 1) as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'empresas' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $cfg = IaConfiguracao::ler($pdo);
        $lig = []; foreach ([AuditorIso14001::TIPO, AuditorHomologacao::TIPO] as $t) $lig[$t] = $cfg['INSTALADA'] && !in_array($t, $cfg['AGENTES_DESLIGADOS'], true);
        if (!array_filter($lig) && !$todas) { $rel['empresas'][$banco] = 'agentes desligados'; continue; }
        $l = [];
        foreach ($pdo->query('SELECT a.CODUSUARIO, a.NOME, a.ADMINISTRADOR FROM vw_resp_auto_adm a')->fetchAll(PDO::FETCH_ASSOC) as $r)
            $l[] = '#' . $r['CODUSUARIO'] . ' ' . trim((string)$r['NOME']) . ((int)$r['ADMINISTRADOR'] === 1 ? ' (ADMINISTRADOR)' : ' (ADM DA EMPRESA)');
        $rel['empresas'][$banco] = ['agentes' => array_map(static fn($x) => $x ? 'ligado' : 'desligado', $lig), 'ia_config' => $cfg['INSTALADA'] ? 'ok' : 'sem ia_config (435)', 'destinatarios' => $l];
    } catch (Throwable $e) { $rel['ok'] = false; $rel['empresas'][$banco] = 'ERRO: ' . $e->getMessage(); }
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
