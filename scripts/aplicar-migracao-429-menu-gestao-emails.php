<?php
declare(strict_types=1);

/*
 * Migração 429 — menu "Gestão de e-mail" (28/11/2026).
 * Pedido do usuário: tirar as telas de e-mail de Administração e criar um menu próprio, "Gestão de e-mail", com elas dentro.
 *  1. Cria no catálogo universal o grupo GESTAO_EMAILS ("Gestão de e-mail", sem tela, ícone bi-envelope), na raiz do menu,
 *     logo depois de Administração, e replica em todas as empresas (MenuCatalogoService, o mesmo do Setup › Menu).
 *  2. Move para dentro dele os itens de e-mail que hoje estão em Administração (código com EMAIL, no universal), na ordem:
 *     Caixa de e-mails, Regras de e-mail, Configuração de e-mail e os demais que houver. O código de cada tela não muda,
 *     então as permissões dos perfis, a ajuda e os endereços continuam valendo.
 *  O grupo não precisa de permissão: o menu lateral mostra um grupo quando algum item dele aparece para o usuário
 *  (MenuService), e um grupo fora dos módulos comerciais vale para todas as empresas (ModuloEmpresaService).
 *  Rodar de novo não duplica. --voltar devolve os itens para Administração (o grupo fica vazio e some do menu).
 *  A simulação também lista os outros menus de e-mail do catálogo (fora de Administração); --incluir=CODIGO,... leva esses junto.
 *  A Caixa de e-mails passa a se chamar "Caixa de e-mails" no menu (estava "Emails"), como o título da tela.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-429-menu-gestao-emails.php [--simular] [--voltar] [--incluir=CODIGO,...]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
set_time_limit(0);

const GRUPO = 'GESTAO_EMAILS';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$voltar = in_array('--voltar', $args, true);
$incluir = [];   // --incluir=CODIGO1,CODIGO2: itens de e-mail que estão fora de Administração e também devem ir para o grupo
foreach ($args as $a) {
    if ($a === $args[0] || in_array($a, ['--simular', '--voltar'], true)) continue;
    if (str_starts_with($a, '--incluir=')) { $incluir = array_filter(array_map(static fn($c) => strtoupper(trim($c)), explode(',', substr($a, 10)))); continue; }
    fwrite(STDERR, "opção desconhecida: $a\n"); exit(2);
}

$t0 = microtime(true);
$rel = ['ok' => true, 'migracao' => '429', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal();
    $menus = array_map('array_change_key_case', MigracaoCrud::selecionar($u, 'menus'));
    $porCodigo = []; $porId = [];
    foreach ($menus as $m) { $porCodigo[strtoupper((string)$m['codigo'])] = $m; $porId[(int)$m['codmenu']] = $m; }
    $rot = static fn(array $m): string => (string)($m['label_pt'] ?? '') !== '' ? (string)$m['label_pt'] : (string)($m['label'] ?? $m['codigo']);

    // Administração: o pai atual da Caixa de e-mails (ou o menu ADMINISTRACAO)
    $caixa = $porCodigo['ADMINISTRACAO_EMAILS_ENVIADOS'] ?? null;
    $grupo = $porCodigo[GRUPO] ?? null;
    $adm = null;
    if ($caixa && !empty($caixa['codmenu_pai']) && (!$grupo || (int)$caixa['codmenu_pai'] !== (int)$grupo['codmenu'])) $adm = $porId[(int)$caixa['codmenu_pai']] ?? null;
    $adm ??= $porCodigo['ADMINISTRACAO'] ?? null;
    if (!$adm) foreach ($menus as $m) if (empty($m['codmenu_pai']) && str_starts_with(strtoupper((string)$m['codigo']), 'ADMINISTRA')) { $adm = $m; break; }   // rodando de novo
    if (!$adm) throw new RuntimeException('não achei o menu Administração (pai da Caixa de e-mails)');
    $rel['administracao'] = $rot($adm) . ' (' . $adm['codigo'] . ', codmenu ' . $adm['codmenu'] . ')';

    if ($voltar) {
        if (!$grupo) throw new RuntimeException('o menu ' . GRUPO . ' não existe: nada a devolver');
        $itens = array_filter($menus, static fn($m) => (int)($m['codmenu_pai'] ?? 0) === (int)$grupo['codmenu']);
        foreach ($itens as $m) {
            if ($simular) { $rel['itens'][$m['codigo']] = 'volta para ' . $rot($adm); continue; }
            $g = $cat->gravar(['codmenu_pai' => (int)$adm['codmenu'], 'nivel' => (int)($adm['nivel'] ?? 0) + 1] + $m, (int)$m['codmenu']);
            $rel['itens'][$m['codigo']] = 'devolvido para ' . $rot($adm) . ' (' . count($g['empresas']) . ' empresa(s))';
        }
        $rel['tempo_seg'] = round(microtime(true) - $t0, 1);
        echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }

    // 1. grupo na raiz, logo depois de Administração (mesmo nível e módulo de Administração)
    $dadosGrupo = ['codmenu_pai' => !empty($adm['codmenu_pai']) ? (int)$adm['codmenu_pai'] : null, 'modulo' => $adm['modulo'] ?? null, 'codigo' => GRUPO,
        'label' => 'Gestão de e-mail', 'label_pt' => 'Gestão de e-mail', 'label_en' => 'E-mail management', 'label_es' => 'Gestión de correos',
        'url' => null, 'nivel' => (int)($adm['nivel'] ?? 0), 'ordem' => (int)($adm['ordem'] ?? 0) + 1, 'icone' => 'bi-envelope', 'ativo' => 1];
    $irmaos = array_values(array_filter($menus, static fn($m) => (int)($m['codmenu_pai'] ?? 0) === (int)($adm['codmenu_pai'] ?? 0) && (int)($m['ativo'] ?? 1) === 1));
    usort($irmaos, static fn($a, $b) => ((int)$a['ordem'] <=> (int)$b['ordem']) ?: ((int)$a['codmenu'] <=> (int)$b['codmenu']));
    $rel['raiz_antes'] = array_map(static fn($m) => $m['ordem'] . ' ' . $rot($m), $irmaos);
    if ($simular) $rel['grupo'] = ($grupo ? 'já existe; será atualizado' : 'será criado') . ': Gestão de e-mail (ordem ' . $dadosGrupo['ordem'] . ', depois de ' . $rot($adm) . ')';
    else {
        $g = $cat->gravar($dadosGrupo, $grupo ? (int)$grupo['codmenu'] : null);
        $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
        $rel['grupo'] = ($grupo ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)' . ($erros ? ', erro em: ' . implode(', ', array_keys($erros)) : '') . ')';
        if ($erros) { $rel['ok'] = false; $rel['grupo_erros'] = $erros; }
        $grupo = ['codmenu' => $g['codmenu']] + $dadosGrupo;
    }

    // 2. itens de e-mail de Administração (e os que já estão no grupo, para acertar a ordem)
    $ordem = ['ADMINISTRACAO_EMAILS_ENVIADOS' => 1, 'ADMINISTRACAO_EMAILS_REGRAS' => 2, 'ADMINISTRACAO_EMAILS' => 3];
    $ehEmail = static fn(array $m): bool => (bool)preg_match('/E-?MAIL|SMTP/i', (string)$m['codigo'] . ' ' . ($m['url'] ?? '') . ' ' . ($m['label_pt'] ?? $m['label'] ?? ''));
    foreach ($incluir as $c) if (!isset($porCodigo[$c])) throw new RuntimeException("--incluir: o menu $c não existe no catálogo");
    $itens = array_filter($menus, static fn($m) => strtoupper((string)$m['codigo']) !== GRUPO && (in_array(strtoupper((string)$m['codigo']), $incluir, true)
        || ($ehEmail($m) && ((int)($m['codmenu_pai'] ?? 0) === (int)$adm['codmenu'] || ($grupo && isset($grupo['codmenu']) && (int)($m['codmenu_pai'] ?? 0) === (int)$grupo['codmenu'])))));
    // outros menus de e-mail no catálogo (fora de Administração e do grupo): só listados; entram com --incluir=CODIGO
    foreach ($menus as $m) {
        if (isset($itens[array_search($m, $menus, true)]) || strtoupper((string)$m['codigo']) === GRUPO || !$ehEmail($m)) continue;
        $pai = $porId[(int)($m['codmenu_pai'] ?? 0)] ?? null;
        $rel['outros_menus_de_email'][$m['codigo']] = $rot($m) . ' (' . ($m['url'] ?? 'grupo') . ') em ' . ($pai ? $rot($pai) : 'raiz') . ((int)($m['ativo'] ?? 1) === 1 ? '' : ' — inativo');
    }
    if (!$itens) throw new RuntimeException('nenhum item de e-mail em ' . $rot($adm));
    uasort($itens, static fn($a, $b) => (($ordem[strtoupper((string)$a['codigo'])] ?? 9) <=> ($ordem[strtoupper((string)$b['codigo'])] ?? 9)) ?: ((int)$a['ordem'] <=> (int)$b['ordem']));
    // nome do menu igual ao título da tela (a Caixa aparecia como "Emails")
    $novoNome = ['ADMINISTRACAO_EMAILS_ENVIADOS' => ['label' => 'Caixa de e-mails', 'label_pt' => 'Caixa de e-mails', 'label_en' => 'E-mail box', 'label_es' => 'Bandeja de correos']];
    $n = 0;
    foreach ($itens as $m) {
        $n++;
        $nn = $novoNome[strtoupper((string)$m['codigo'])]['label_pt'] ?? null;
        $desc = $rot($m) . ($nn && $nn !== $rot($m) ? " (passa a se chamar \"$nn\")" : '') . ' (' . ($m['url'] ?? '') . ')';
        if ($simular) { $rel['itens'][$m['codigo']] = "$desc → Gestão de e-mail, posição $n"; continue; }
        $g = $cat->gravar(['codmenu_pai' => (int)$grupo['codmenu'], 'nivel' => (int)$grupo['nivel'] + 1, 'ordem' => $n * 10] + ($novoNome[strtoupper((string)$m['codigo'])] ?? []) + $m, (int)$m['codmenu']);
        $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
        $rel['itens'][$m['codigo']] = "$desc → Gestão de e-mail, posição $n (" . count($g['empresas']) . ' empresa(s)' . ($erros ? ', erro em: ' . implode(', ', array_keys($erros)) : '') . ')';
        if ($erros) { $rel['ok'] = false; $rel['itens_erros'][$m['codigo']] = $erros; }
    }
} catch (Throwable $e) {
    $rel['ok'] = false;
    $rel['erro'] = mb_substr($e->getMessage(), 0, 400);
}
$rel['tempo_seg'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
