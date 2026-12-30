<?php
declare(strict_types=1);

/*
 * Migração 582 (30/12/2026) — Responsáveis e avisos no padrão do grid (revisão da Homologação de fornecedores; a tela é a mesma
 * para todos os módulos): duplo clique na linha abre a ficha da regra em popup, "Buscar no grid" e "Salvo com sucesso" ao gravar.
 * Acrescenta à ajuda PT/EN/ES da transação responsaveis_regras um parágrafo sobre isso (entre <!-- m582 -->); não mexe no resto.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-582-responsaveis-ajuda-grid.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '582', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$TR = 'responsaveis_regras';
$P = [
    'pt' => '<!-- m582 --><p><strong>Na grade:</strong> altere direto na linha e clique em <strong>Salvar</strong> (aparece "Salvo com sucesso"); dois cliques numa linha (ou o botão Detalhes) abrem a <strong>ficha da regra</strong> em janela, com os mesmos campos; <strong>Buscar no grid</strong> filtra as regras por qualquer texto (tipo, unidade, responsável, observação).</p><!-- /m582 -->',
    'en' => '<!-- m582 --><p><strong>In the grid:</strong> edit in the row and click <strong>Save</strong> ("Saved successfully" appears); double-click a row (or the Details button) to open the <strong>rule form</strong> in a window with the same fields; <strong>Search the grid</strong> filters the rules by any text (type, unit, person, note).</p><!-- /m582 -->',
    'es' => '<!-- m582 --><p><strong>En la tabla:</strong> cambie en la fila y haga clic en <strong>Guardar</strong> (aparece "Guardado con éxito"); doble clic en una fila (o el botón Detalles) abre la <strong>ficha de la regla</strong> en ventana, con los mismos campos; <strong>Buscar en la tabla</strong> filtra las reglas por cualquier texto (tipo, unidad, responsable, observación).</p><!-- /m582 -->',
];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    // sp_crud_select compara texto com LIKE: confere o nome exato aqui
    $todas = array_map('array_change_key_case', MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $TR]));
    $x = null; foreach ($todas as $l) if (strcasecmp((string)$l['transacao'], $TR) === 0) $x = $l;
    if (!$x) { $rel['ajuda'] = 'a transação responsaveis_regras não tem ajuda cadastrada (migração 361): nada feito'; }
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $txt = (string)($x['texto_' . $lg] ?? '');
            $novo = preg_replace('~<!-- m582 -->.*?<!-- /m582 -->~s', '', $txt) . $P[$lg];
            if ($novo !== $txt) $d['texto_' . $lg] = $novo;
        }
        if (!$d) $rel['ajuda'] = 'já atualizada';
        else {
            // chave da gravação: a chave primária, se não for o nome da transação; senão só grava se o nome não pegar outras linhas
            $pk = $u->query("SELECT LOWER(COLUMN_NAME) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ajuda_transacoes' AND CONSTRAINT_NAME = 'PRIMARY'")->fetchAll(PDO::FETCH_COLUMN);
            $chave = (count($pk) === 1 && $pk[0] !== 'transacao' && isset($x[$pk[0]])) ? [$pk[0] => $x[$pk[0]]] : ['transacao' => (string)$x['transacao']];
            if (isset($chave['transacao']) && count($todas) > 1) throw new RuntimeException('o nome responsaveis_regras pega ' . count($todas) . ' linhas da ajuda e a tabela não tem outra chave: não gravado');
            if (!$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $d);
            $rel['ajuda'] = ($simular ? 'será atualizada' : 'atualizada') . ' (' . implode(', ', array_keys($d)) . ')';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
