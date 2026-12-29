<?php
declare(strict_types=1);

/*
 * Migração 574 (29/12/2026) — tema "Clássico (sistema anterior)" como padrão (decisão do usuário: "o tema clássico vale para
 * todos os usuários migrados por padrão"). Em cada empresa:
 *   - setup_empresa.layout_tema = 'classico' (o padrão da empresa, que vale para quem não escolheu o seu);
 *   - preferencias_usuario.layout_tema = 'kinea' → 'classico', menos para o perfil ADMINISTRADOR. 'kinea' era o padrão e é
 *     gravado junto quando a pessoa salva a tela inicial no Layout, então não indica escolha; quem escolheu Marinho, Verde ou
 *     Cinza continua com o seu.
 * Cada usuário pode voltar a outro tema em Layout (menu do usuário). Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-574-tema-classico.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '574', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];
$cat = new MenuCatalogoService(GreenPortalDatabase::env());
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // padrão da empresa
        if (!MigracaoCrud::existe($p, 'setup_empresa')) { $e['empresa'] = 'sem setup_empresa'; }
        else {
            $linhas = array_map('array_change_key_case', MigracaoCrud::selecionar($p, 'setup_empresa', ['chave' => 'layout_tema']));
            if (!$linhas) {
                $e['empresa'] = $simular ? 'padrão será Clássico (incluído)' : 'padrão Clássico (incluído)';
                if (!$simular) MigracaoCrud::inserir($p, 'setup_empresa', ['chave' => 'layout_tema', 'valor' => 'classico', 'idioma' => 'pt']);
            } else {
                $mudar = array_filter($linhas, static fn($l) => (string)$l['valor'] !== 'classico');
                $e['empresa'] = $mudar ? (($simular ? 'padrão será Clássico (era ' : 'padrão Clássico (era ') . implode(', ', array_unique(array_map(static fn($l) => (string)$l['valor'], $mudar))) . ')') : 'padrão já Clássico';
                if (!$simular) foreach ($mudar as $l) MigracaoCrud::atualizar($p, 'setup_empresa', ['codsetupempresa' => (int)$l['codsetupempresa']], ['valor' => 'classico']);
            }
        }
        // escolhas pessoais
        if (!MigracaoCrud::existe($p, 'preferencias_usuario')) { $e['usuarios'] = 'sem preferencias_usuario'; $rel['empresas'][$banco] = $e; continue; }
        $adm = [];
        foreach (MigracaoCrud::selecionar($p, 'vw_usuarios_grid') as $u) {
            $u = array_change_key_case($u);
            if (strtoupper(trim((string)($u['perfil_codigo'] ?? ''))) === 'ADMINISTRADOR') $adm[(int)$u['codusuario']] = true;
        }
        $porValor = []; $trocar = []; $admMantidos = 0;
        foreach (MigracaoCrud::selecionar($p, 'preferencias_usuario', ['chave' => 'layout_tema']) as $pr) {
            $pr = array_change_key_case($pr);
            $v = (string)$pr['valor']; $porValor[$v] = ($porValor[$v] ?? 0) + 1;
            if ($v !== 'kinea') continue;
            if (isset($adm[(int)$pr['codusuario']])) { $admMantidos++; continue; }
            $trocar[] = (int)$pr['codpreferenciausuario'];
        }
        if (!$simular) foreach ($trocar as $id) MigracaoCrud::atualizar($p, 'preferencias_usuario', ['codpreferenciausuario' => $id], ['valor' => 'classico']);
        ksort($porValor);
        $e['usuarios'] = ['escolhas_antes' => $porValor, ($simular ? 'passarão_a_classico' : 'passaram_a_classico') => count($trocar), 'administradores_mantidos' => $admMantidos];
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
