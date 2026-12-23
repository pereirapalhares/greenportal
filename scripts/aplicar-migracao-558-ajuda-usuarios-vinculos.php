<?php
declare(strict_types=1);

/*
 * Migração 558 (21/12/2026) — ajuda de Segurança › Usuários: botões Unidades do usuário e Fornecedores do usuário; coluna Grupos saiu do grid (pedido do usuário).
 * Universal: trecho ajuda-558 em ajuda_transacoes (transação seguranca_usuarios), PT/EN/ES. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-558-ajuda-usuarios-vinculos.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '558', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
$H = [
    'pt' => '<h6>Grupos, unidades e fornecedores do usuário</h6><p>Selecione o usuário no grid e use os botões de Associações: <b>Grupos do usuário</b>, <b>Unidades do usuário</b> e <b>Fornecedores do usuário</b> (no sistema anterior, as abas Grupos, Unidades e Fornecedores do cadastro). Cada um abre uma lista dupla: marque e use › para incluir ou ‹ para retirar (ou dê duplo clique no item); grava na hora. A coluna Grupos saiu do grid: os grupos ficam no botão. Até a virada, o sincronismo com o sistema anterior traz só o que mudar lá e mantém o que for feito aqui.</p>',
    'en' => '<h6>User groups, units and suppliers</h6><p>Select the user in the grid and use the Associations buttons: <b>User groups</b>, <b>User units</b> and <b>User suppliers</b> (in the previous system, the Groups, Units and Suppliers tabs of the record). Each one opens a dual list: check items and use › to add or ‹ to remove (or double-click the item); it saves at once. The Groups column left the grid: groups are in the button. Until go-live, the sync with the previous system brings only what changes there and keeps what is done here.</p>',
    'es' => '<h6>Grupos, unidades y proveedores del usuario</h6><p>Seleccione el usuario en la grilla y use los botones de Asociaciones: <b>Grupos del usuario</b>, <b>Unidades del usuario</b> y <b>Proveedores del usuario</b> (en el sistema anterior, las pestañas Grupos, Unidades y Proveedores del registro). Cada uno abre una lista doble: marque y use › para incluir o ‹ para retirar (o haga doble clic en el elemento); graba en el acto. La columna Grupos salió de la grilla: los grupos están en el botón. Hasta la migración definitiva, la sincronización con el sistema anterior trae solo lo que cambie allí y mantiene lo que se haga aquí.</p>',
];
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $x = null; $tr = '';
    foreach (['seguranca_usuarios', 'SEGURANCA_USUARIOS'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) { $x = $l; $tr = $cand; } }
    }
    if (!$x) $rel['ajuda']['seguranca_usuarios'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-558 -->.*?<!-- \/ajuda-558 -->/s', '', $t)) . "\n<!-- ajuda-558 -->" . $H[$lg] . '<!-- /ajuda-558 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
