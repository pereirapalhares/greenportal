<?php
declare(strict_types=1);

/*
 * Migração 485b (10/12/2026) — completa a 485 nas empresas: o grupo Migração (ADMINISTRACAO_MIGRACAO) foi movido no catálogo
 * universal, mas a réplica falhou nas 8 empresas (1062 Duplicate entry 'ADMINISTRACAO_MIGRACAO' for key 'menus.uk_menus_codigo':
 * a linha da empresa tem o código escrito de outro jeito — maiúsculas/espaços — e a busca exata não a achou, então tentou incluir).
 * Aqui a linha é achada comparando o código sem diferença de maiúsculas e espaços (filtro em PHP sobre sp_crud_select),
 * e só muda pai, nível e ordem (e acerta o código para o do catálogo). Os itens de dentro não mudam (continuam no grupo).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-485b-menu-migracao.php [--simular]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
set_time_limit(0);

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '485b', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];
$norm = static fn($c): string => strtoupper(trim((string)$c));
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal();
    $uMenus = array_map('array_change_key_case', MigracaoCrud::selecionar($u, 'menus'));
    $uMig = null; $uGrupo = null;
    foreach ($uMenus as $m) { if ($norm($m['codigo']) === 'ADMINISTRACAO_MIGRACAO') $uMig = $m; if ($norm($m['codigo']) === 'GESTAO_EMPRESAS') $uGrupo = $m; }
    if (!$uMig || !$uGrupo) throw new RuntimeException('rode a 485 antes (Migração ou Gestão das Empresas não estão no catálogo)');
    if ((int)$uMig['codmenu_pai'] !== (int)$uGrupo['codmenu']) throw new RuntimeException('no catálogo, Migração não está em Gestão das Empresas');
    foreach ($cat->empresas() as $banco => $p) {
        try {
            $menus = array_map('array_change_key_case', MigracaoCrud::selecionar($p, 'menus'));
            $mig = null; $grupo = null;
            foreach ($menus as $m) { if ($norm($m['codigo']) === 'ADMINISTRACAO_MIGRACAO') $mig = $m; if ($norm($m['codigo']) === 'GESTAO_EMPRESAS') $grupo = $m; }
            if (!$grupo) { $rel['empresas'][$banco] = 'sem o grupo Gestão das Empresas'; $rel['ok'] = false; continue; }
            if (!$mig) { $rel['empresas'][$banco] = 'sem o menu Migração'; continue; }
            $d = ['codmenu_pai' => (int)$grupo['codmenu'], 'nivel' => (int)($grupo['nivel'] ?? 0) + 1, 'ordem' => (int)$uMig['ordem']];
            if ((string)$mig['codigo'] !== 'ADMINISTRACAO_MIGRACAO') $d['codigo'] = 'ADMINISTRACAO_MIGRACAO';
            $info = 'codmenu ' . $mig['codmenu'] . ', código gravado "' . $mig['codigo'] . '"';
            if ((int)$mig['codmenu_pai'] === (int)$grupo['codmenu'] && !isset($d['codigo'])) { $rel['empresas'][$banco] = "já em Gestão das Empresas ($info)"; continue; }
            if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$mig['codmenu']], $d);
            $rel['empresas'][$banco] = ($simular ? 'será movido' : 'movido') . " para Gestão das Empresas ($info)";
        } catch (Throwable $e) { $rel['empresas'][$banco] = 'ERRO: ' . mb_substr($e->getMessage(), 0, 200); $rel['ok'] = false; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = mb_substr($e->getMessage(), 0, 400); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
