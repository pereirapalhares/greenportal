<?php
declare(strict_types=1);

/*
 * 17/12/2026 (lote lg857) — diagnóstico SÓ LEITURA para o versionamento do Questionário de aplicabilidade por empresa:
 *  1. definição e colunas das views da empresa vw_aplicab_pergunta_chave e vw_aplicab_pergunta_chave_lei (gmodelo_dbp);
 *  2. colunas das views/tabelas do catálogo central (glegislacao_dbp) que elas usam e da tabela legislacao;
 *  3. Atlas simulação: por que o questionário não aparece (perfis, permissões no menu, usuários, módulo).
 * Uso: php scripts\diag-questionario-versoes.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$env = GreenPortalDatabase::env();
$rel = ['ok' => true];
$is = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$q = static function (string $sql, array $p = []) use ($is): array { $s = $is->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_ASSOC); };
$cols = static fn(string $db, string $t): array => array_map(static fn($r) => $r['COLUMN_NAME'] . ' ' . $r['COLUMN_TYPE'], $q('SELECT COLUMN_NAME, COLUMN_TYPE FROM COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$db, $t]));

try {
    foreach (['vw_aplicab_pergunta_chave', 'vw_aplicab_pergunta_chave_lei', 'vw_ml_aplicab_resposta_chave'] as $v) {
        $d = $q('SELECT VIEW_DEFINITION FROM VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', ['gmodelo_dbp', $v]);
        $rel['empresa'][$v] = ['colunas' => $cols('gmodelo_dbp', $v), 'definicao' => $d[0]['VIEW_DEFINITION'] ?? '(não existe)'];
    }
    foreach (['ml_aplicab_resposta_chave'] as $t) $rel['empresa'][$t] = ['colunas' => $cols('gmodelo_dbp', $t)];
    $leg = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
    foreach (['aplicab_pergunta', 'aplicab_pergunta_lei', 'vw_aplicab_pergunta_grid', 'vw_aplicab_pergunta_lei', 'legislacao'] as $t) $rel['central'][$t] = $cols($leg, $t);
    $rel['central']['views_legislacao'] = array_column($q("SELECT TABLE_NAME FROM VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'vw\\_legisla%' ORDER BY 1", [$leg]), 'TABLE_NAME');
    $d = $q('SELECT VIEW_DEFINITION FROM VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$leg, 'vw_aplicab_pergunta_lei']);
    $rel['central']['vw_aplicab_pergunta_lei_definicao'] = $d[0]['VIEW_DEFINITION'] ?? '(não existe)';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro_estrutura'] = $e->getMessage(); }

// 3. Atlas simulação
try {
    $p = GreenPortalDatabase::connect($env, 'gatlassim_dbp', 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $menu = null; foreach (MigracaoCrud::selecionar($p, 'menus', ['codigo' => 'QUESTIONARIO_APLICABILIDADE_LEGAL']) as $m) if (strcasecmp((string)$m['codigo'], 'QUESTIONARIO_APLICABILIDADE_LEGAL') === 0) $menu = $m;
    $rel['atlas_sim']['menu_empresa'] = $menu ? ['codmenu' => $menu['codmenu'], 'ativo' => $menu['ativo'] ?? null, 'codmenu_pai' => $menu['codmenu_pai'] ?? null] : '(não existe)';
    $u = (new MenuCatalogoService($env))->universal();
    $mu = null; foreach (MigracaoCrud::selecionar($u, 'menus', ['codigo' => 'QUESTIONARIO_APLICABILIDADE_LEGAL']) as $m) if (strcasecmp((string)$m['codigo'], 'QUESTIONARIO_APLICABILIDADE_LEGAL') === 0) $mu = $m;
    $rel['atlas_sim']['menu_universal'] = $mu ? ['codmenu' => $mu['codmenu'], 'ativo' => $mu['ativo'] ?? null, 'codmenu_pai' => $mu['codmenu_pai'] ?? null] : '(não existe)';
    $perfis = []; foreach (MigracaoCrud::selecionar($p, 'perfis') as $pf) $perfis[(int)$pf['codperfil']] = ($pf['codigo'] ?? '') . ' / ' . ($pf['nome'] ?? '');
    $perm = [];
    if ($menu) foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codmenu' => (int)$menu['codmenu']]) as $x) {
        $f = []; foreach ($x as $k => $v) if (str_starts_with((string)$k, 'pode_') && (int)$v === 1) $f[] = substr((string)$k, 5);
        $perm[] = ($perfis[(int)$x['codperfil']] ?? $x['codperfil']) . ': ' . ($f ? implode(',', $f) : '(nenhuma)');
    }
    $rel['atlas_sim']['permissoes_no_questionario'] = $perm;
    $us = [];
    foreach (MigracaoCrud::selecionar($p, 'usuarios') as $x) {
        if (isset($x['ativo']) && (string)$x['ativo'] !== '' && !in_array(strtoupper((string)$x['ativo']), ['1', 'S', 'SIM'], true)) continue;
        $us[] = '#' . $x['codusuario'] . ' ' . ($x['nome'] ?? $x['login'] ?? '') . ' → ' . ($perfis[(int)($x['codperfil'] ?? 0)] ?? ($x['codperfil'] ?? '?'));
    }
    $rel['atlas_sim']['usuarios'] = array_slice($us, 0, 40);
    $emp = $q("SELECT TABLE_NAME FROM TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'vw_empresa_modulos_situacao'", [(string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp')]);
    if ($emp) {
        $s = $u->query("SELECT * FROM vw_empresa_modulos_situacao"); $mods = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) { $r = array_change_key_case($r); if (stripos(json_encode($r), 'atlas') !== false || stripos(json_encode($r), 'gatlassim') !== false) $mods[] = $r; }
        $rel['atlas_sim']['modulos'] = $mods ?: '(nenhuma linha com atlas: veja codempresa)';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro_atlas'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
