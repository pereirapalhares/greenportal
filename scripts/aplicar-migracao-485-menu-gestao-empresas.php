<?php
declare(strict_types=1);

/*
 * Migração 485 — menu "Gestão das Empresas" (10/12/2026, pedido do usuário).
 * Tudo o que é da empresa cliente sai de Administração (e de Segurança) e vai para um menu próprio, na raiz, logo depois de
 * Administração (MenuCatalogoService, o mesmo do Setup › Menu; replica em todas as empresas):
 *   Unidades · Implantação de clientes · Migração (o grupo inteiro, com os submenus) · Módulos por empresa · Logo da empresa
 *   · Pesos do ranking de fornecedores. (Nova empresa entra depois, na 1ª posição.)
 * Os itens são achados pela tela (url), não pelo código; o código de cada tela não muda, então permissões, ajuda, favoritos e
 * endereços continuam valendo. Quem vê o quê também não muda: o grupo aparece quando algum item dele aparece para o usuário
 * (MenuService). Unidades, Logo e Pesos continuam para o administrador do próprio cliente (decisão de 10/12); Implantação,
 * Migração e Módulos seguem só do ADMINISTRADOR.
 * Rodar de novo não duplica. O pai original de cada item fica em storage/migracao_485_pais.json; --voltar devolve cada um.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-485-menu-gestao-empresas.php [--simular] [--voltar]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
set_time_limit(0);

const GRUPO = 'GESTAO_EMPRESAS';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$voltar = in_array('--voltar', $args, true);
$arqPais = dirname(__DIR__) . '/storage/migracao_485_pais.json';
// tela → posição no grupo (a 10 fica para Nova empresa); '@grupo' = mover o grupo pai da tela (Migração)
$ITENS = [
    'administracao_unidades.php' => [20, false],
    'administracao_implantacao.php' => [30, false],
    'administracao_migracao_empresas.php' => [40, true],
    'seguranca_modulos_empresa.php' => [50, false],
    'empresa_logo.php' => [60, false],
    'administracao_pesos.php' => [70, false],
];

$t0 = microtime(true);
$rel = ['ok' => true, 'migracao' => '485', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal();
    $menus = array_map('array_change_key_case', MigracaoCrud::selecionar($u, 'menus'));
    $porCodigo = []; $porId = [];
    foreach ($menus as $m) { $porCodigo[strtoupper((string)$m['codigo'])] = $m; $porId[(int)$m['codmenu']] = $m; }
    $rot = static fn(array $m): string => (string)($m['label_pt'] ?? '') !== '' ? (string)$m['label_pt'] : (string)($m['label'] ?? $m['codigo']);
    $tela = static fn(array $m): string => strtolower(basename((string)preg_replace('/[?#].*$/', '', (string)($m['url'] ?? ''))));
    $grupo = $porCodigo[GRUPO] ?? null;
    $gravar = static function (array $dados, int $cod) use ($cat, &$rel): string {
        $g = $cat->gravar($dados, $cod);
        $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
        if ($erros) { $rel['ok'] = false; $rel['erros'][$dados['codigo'] ?? $cod] = $erros; }
        return count($g['empresas']) . ' empresa(s)' . ($erros ? ', erro em: ' . implode(', ', array_keys($erros)) : '');
    };

    if ($voltar) {
        $pais = json_decode((string)@file_get_contents($arqPais), true);
        if (!is_array($pais) || !$pais) throw new RuntimeException("sem $arqPais: nada a devolver");
        foreach ($pais as $cod => $p) {
            $m = $porId[(int)$cod] ?? null; $pai = $porId[(int)$p['codmenu_pai']] ?? null;
            if (!$m || !$pai) { $rel['itens'][$cod] = 'menu ou pai não existe mais'; continue; }
            if ($simular) { $rel['itens'][$m['codigo']] = $rot($m) . ' volta para ' . $rot($pai); continue; }
            $rel['itens'][$m['codigo']] = $rot($m) . ' devolvido para ' . $rot($pai) . ' (' . $gravar(['codmenu_pai' => (int)$pai['codmenu'], 'nivel' => (int)$p['nivel'], 'ordem' => (int)$p['ordem']] + $m, (int)$m['codmenu']) . ')';
        }
        $rel['tempo_seg'] = round(microtime(true) - $t0, 1);
        echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit($rel['ok'] ? 0 : 1);
    }

    $adm = $porCodigo['ADMINISTRACAO'] ?? null;
    if (!$adm) foreach ($menus as $m) if (empty($m['codmenu_pai']) && str_starts_with(strtoupper((string)$m['codigo']), 'ADMINISTRA')) { $adm = $m; break; }
    if (!$adm) throw new RuntimeException('não achei o menu Administração');
    $rel['administracao'] = $rot($adm) . ' (' . $adm['codigo'] . ', codmenu ' . $adm['codmenu'] . ')';

    // 1. grupo na raiz, logo depois de Administração
    $dadosGrupo = ['codmenu_pai' => !empty($adm['codmenu_pai']) ? (int)$adm['codmenu_pai'] : null, 'modulo' => $adm['modulo'] ?? null, 'codigo' => GRUPO,
        'label' => 'Gestão das Empresas', 'label_pt' => 'Gestão das Empresas', 'label_en' => 'Company management', 'label_es' => 'Gestión de empresas',
        'url' => null, 'nivel' => (int)($adm['nivel'] ?? 0), 'ordem' => (int)($adm['ordem'] ?? 0) + 1, 'icone' => 'bi-buildings', 'ativo' => 1];
    if ($simular) $rel['grupo'] = ($grupo ? 'já existe; será atualizado' : 'será criado') . ': Gestão das Empresas (depois de ' . $rot($adm) . ')';
    else {
        $g = $cat->gravar($dadosGrupo, $grupo ? (int)$grupo['codmenu'] : null);
        $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
        $rel['grupo'] = ($grupo ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)' . ($erros ? ', erro em: ' . implode(', ', array_keys($erros)) : '') . ')';
        if ($erros) { $rel['ok'] = false; $rel['grupo_erros'] = $erros; }
        $grupo = ['codmenu' => $g['codmenu']] + $dadosGrupo;
    }
    $codGrupo = (int)($grupo['codmenu'] ?? 0);

    // 2. itens
    $pais = json_decode((string)@file_get_contents($arqPais), true) ?: [];
    foreach ($ITENS as $arquivo => [$ordem, $moverPai]) {
        $achados = array_values(array_filter($menus, static fn($m) => $tela($m) === $arquivo && (int)($m['ativo'] ?? 1) === 1));
        if (!$achados) { $rel['itens'][$arquivo] = 'sem menu no catálogo — não movido'; continue; }
        $m = $achados[0];
        if ($moverPai) {   // Migração: o grupo que contém a tela
            $pai = $porId[(int)($m['codmenu_pai'] ?? 0)] ?? null;
            if ($pai && (int)$pai['codmenu'] !== (int)$adm['codmenu'] && (int)$pai['codmenu'] !== $codGrupo && empty($pai['url'])) $m = $pai;
        }
        $paiAtual = $porId[(int)($m['codmenu_pai'] ?? 0)] ?? null;
        $desc = $rot($m) . ' (' . ($m['url'] ?: 'grupo com ' . count(array_filter($menus, static fn($x) => (int)($x['codmenu_pai'] ?? 0) === (int)$m['codmenu'])) . ' itens') . ', hoje em ' . ($paiAtual ? $rot($paiAtual) : 'raiz') . ')';
        if ($simular) { $rel['itens'][$m['codigo']] = "$desc → Gestão das Empresas, posição " . ($ordem / 10); continue; }
        if ($paiAtual && (int)$paiAtual['codmenu'] !== $codGrupo && !isset($pais[(int)$m['codmenu']])) $pais[(int)$m['codmenu']] = ['codmenu_pai' => (int)$paiAtual['codmenu'], 'nivel' => (int)($m['nivel'] ?? 1), 'ordem' => (int)($m['ordem'] ?? 0)];
        $rel['itens'][$m['codigo']] = "$desc → Gestão das Empresas, posição " . ($ordem / 10) . ' (' . $gravar(['codmenu_pai' => $codGrupo, 'nivel' => (int)$grupo['nivel'] + 1, 'ordem' => $ordem] + $m, (int)$m['codmenu']) . ')';
    }
    if (!$simular) { if (!is_dir(dirname($arqPais))) mkdir(dirname($arqPais), 0775, true); file_put_contents($arqPais, json_encode($pais, JSON_PRETTY_PRINT)); }
} catch (Throwable $e) {
    $rel['ok'] = false;
    $rel['erro'] = mb_substr($e->getMessage(), 0, 400);
}
$rel['tempo_seg'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
