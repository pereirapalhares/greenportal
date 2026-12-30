<?php
declare(strict_types=1);

/*
 * Migração 583 (30/12/2026) — decisão do usuário: "colocar checkbox para fornecedores desativados na Gestão de Fornecedores ...
 * o menu fornecedores desativados pode ser retirado".
 * - O menu "Gestão de Fornecedores desativados" (HOMOLOGACAO_FORNECEDORES_DESATIVADOS) sai do menu (ativo = 0) no universal e nas
 *   empresas. A tela e as permissões continuam (o endereço antigo ainda abre); a caixa usa a permissão da Gestão de Fornecedores.
 * - Ajuda PT/EN/ES da Gestão de Fornecedores (homologacaofornecedor_fornecedor): parágrafo sobre a caixa (entre <!-- m583 -->).
 * Menus e ajuda procurados pelo nome EXATO (sp_crud_select compara texto com LIKE) e gravados pela chave numérica.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-583-fornecedores-desativados-caixa.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '583', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => []];
$COD = 'HOMOLOGACAO_FORNECEDORES_DESATIVADOS';
$TR = 'homologacaofornecedor_fornecedor';
$P = [
    'pt' => '<!-- m583 --><p><strong>Fornecedores desativados:</strong> marque a caixa <em>Fornecedores desativados</em>, ao lado da busca, para ver só os desativados (substitui o antigo menu Gestão de Fornecedores desativados). Para reativar um fornecedor, mude <em>Ativado?</em> para Sim e salve. Desmarque a caixa para voltar aos ativos.</p><!-- /m583 -->',
    'en' => '<!-- m583 --><p><strong>Deactivated suppliers:</strong> check the <em>Deactivated suppliers</em> box next to the search to see only the deactivated ones (it replaces the old Deactivated Supplier Management menu). To reactivate a supplier, set <em>Activated?</em> to Yes and save. Uncheck the box to go back to the active ones.</p><!-- /m583 -->',
    'es' => '<!-- m583 --><p><strong>Proveedores desactivados:</strong> marque la casilla <em>Proveedores desactivados</em>, junto a la búsqueda, para ver solo los desactivados (sustituye el antiguo menú Gestión de Proveedores desactivados). Para reactivar un proveedor, cambie <em>¿Activado?</em> a Sí y guarde. Desmarque la casilla para volver a los activos.</p><!-- /m583 -->',
];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach (['universal' => $u] + $cat->empresas() as $banco => $p) {
        try {
            $m = null;
            foreach (MigracaoCrud::selecionar($p, 'menus', ['codigo' => $COD]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['codigo'], $COD) === 0) $m = $l; }
            if (!$m) { $rel['menus'][$banco] = 'não existe'; continue; }
            if ((int)$m['ativo'] === 0) { $rel['menus'][$banco] = 'já fora do menu'; continue; }
            if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$m['codmenu']], ['ativo' => 0]);
            $rel['menus'][$banco] = ($simular ? 'sairá do menu' : 'fora do menu') . ' (' . $m['label_pt'] . ')';
        } catch (Throwable $x) { $rel['ok'] = false; $rel['menus'][$banco] = 'falha: ' . $x->getMessage(); }
    }
    $todas = array_map('array_change_key_case', MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $TR]));
    $x = null; foreach ($todas as $l) if (strcasecmp((string)$l['transacao'], $TR) === 0) $x = $l;
    if (!$x) $rel['ajuda'] = 'a Gestão de Fornecedores não tem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $txt = (string)($x['texto_' . $lg] ?? '');
            $novo = preg_replace('~<!-- m583 -->.*?<!-- /m583 -->~s', '', $txt) . $P[$lg];
            if ($novo !== $txt) $d['texto_' . $lg] = $novo;
        }
        if (!$d) $rel['ajuda'] = 'já atualizada';
        else {
            $pk = $u->query("SELECT LOWER(COLUMN_NAME) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ajuda_transacoes' AND CONSTRAINT_NAME = 'PRIMARY'")->fetchAll(PDO::FETCH_COLUMN);
            $chave = (count($pk) === 1 && $pk[0] !== 'transacao' && isset($x[$pk[0]])) ? [$pk[0] => $x[$pk[0]]] : ['transacao' => (string)$x['transacao']];
            if (isset($chave['transacao']) && count($todas) > 1) throw new RuntimeException('o nome ' . $TR . ' pega ' . count($todas) . ' linhas da ajuda e a tabela não tem outra chave: ajuda não gravada');
            if (!$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $d);
            $rel['ajuda'] = ($simular ? 'será atualizada' : 'atualizada') . ' (' . implode(', ', array_keys($d)) . ')';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
