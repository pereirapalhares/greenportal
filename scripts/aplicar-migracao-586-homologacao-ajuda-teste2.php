<?php
declare(strict_types=1);

/*
 * Migração 586 (30/12/2026, lg1107 — 2º teste visual da Homologação de fornecedores): ajuda PT/EN/ES de
 *  - responsaveis_regras: corrige o parágrafo m585 (Excluir mostra "Excluído com sucesso");
 *  - homologacaofornecedor_fornecedorxauditoria: Tipos só leitura; título do cronograma com o tipo;
 *  - homologacaofornecedor_fornecedorxplanodeacao: Status numérico como no legado.
 * Troca só o parágrafo marcado (<!-- m585 --> ou <!-- m586 -->); não mexe no resto. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-586-homologacao-ajuda-teste2.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '586', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajudas' => []];
$TEXTOS = [
    // corrige o parágrafo da 585: Excluir mostra "Excluído com sucesso" (lg1105)
    'responsaveis_regras' => [
        'pt' => '<!-- m585 --><p><strong>Excluir:</strong> marque as regras e clique em <strong>Excluir</strong>; a tela pede confirmação e grava na hora (aparece "Excluído com sucesso"). <strong>Salvar</strong> também pede confirmação antes de gravar (aparece "Salvo com sucesso").</p><!-- /m585 -->',
        'en' => '<!-- m585 --><p><strong>Delete:</strong> check the rules and click <strong>Delete</strong>; the screen asks for confirmation and saves right away ("Deleted successfully" appears). <strong>Save</strong> also asks for confirmation before saving ("Saved successfully" appears).</p><!-- /m585 -->',
        'es' => '<!-- m585 --><p><strong>Eliminar:</strong> marque las reglas y haga clic en <strong>Eliminar</strong>; la pantalla pide confirmación y graba en el momento (aparece "Eliminado con éxito"). <strong>Guardar</strong> también pide confirmación antes de grabar (aparece "Guardado con éxito").</p><!-- /m585 -->',
    ],
    'homologacaofornecedor_fornecedorxauditoria' => [
        'pt' => '<!-- m586 --><p><strong>Tipos:</strong> só leitura nesta aba (o tipo vem da associação do fornecedor). O cronograma abre com o nome do tipo no título.</p><!-- /m586 -->',
        'en' => '<!-- m586 --><p><strong>Types:</strong> read-only on this tab (the type comes from the supplier association). The schedule opens with the type name in its title.</p><!-- /m586 -->',
        'es' => '<!-- m586 --><p><strong>Tipos:</strong> solo lectura en esta pestaña (el tipo viene de la asociación del proveedor). El cronograma se abre con el nombre del tipo en el título.</p><!-- /m586 -->',
    ],
    'homologacaofornecedor_fornecedorxplanodeacao' => [
        'pt' => '<!-- m586 --><p><strong>Status:</strong> campo numérico, como no sistema anterior (aceita só números).</p><!-- /m586 -->',
        'en' => '<!-- m586 --><p><strong>Status:</strong> numeric field, as in the previous system (numbers only).</p><!-- /m586 -->',
        'es' => '<!-- m586 --><p><strong>Estado:</strong> campo numérico, como en el sistema anterior (solo números).</p><!-- /m586 -->',
    ],
];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $pk = $u->query("SELECT LOWER(COLUMN_NAME) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ajuda_transacoes' AND CONSTRAINT_NAME = 'PRIMARY'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($TEXTOS as $TR => $P) {
        // sp_crud_select compara texto com LIKE: confere o nome exato aqui
        $todas = array_map('array_change_key_case', MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $TR]));
        $x = null; $iguais = 0; foreach ($todas as $l) if (strcasecmp((string)$l['transacao'], $TR) === 0) { $x = $l; $iguais++; }
        if (!$x) { $rel['ajudas'][$TR] = 'sem ajuda cadastrada: nada feito'; continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $txt = (string)($x['texto_' . $lg] ?? '');
            preg_match('~^<!-- (m58[56]) -->~', $P[$lg], $mm); $marca = $mm[1];
            $novo = preg_replace('~<!-- ' . $marca . ' -->.*?<!-- /' . $marca . ' -->~s', '', $txt) . $P[$lg];
            if ($novo !== $txt) $d['texto_' . $lg] = $novo;
        }
        if (!$d) { $rel['ajudas'][$TR] = 'já atualizada'; continue; }
        $chave = (count($pk) === 1 && $pk[0] !== 'transacao' && isset($x[$pk[0]])) ? [$pk[0] => $x[$pk[0]]] : ['transacao' => (string)$x['transacao']];
        if (isset($chave['transacao']) && count($todas) > 1) throw new RuntimeException("o nome $TR pega " . count($todas) . ' linhas da ajuda e a tabela não tem outra chave: não gravado');
        if (!$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $d);
        $rel['ajudas'][$TR] = ($simular ? 'será atualizada' : 'atualizada') . ' (' . implode(', ', array_keys($d)) . ')';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
