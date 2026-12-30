<?php
declare(strict_types=1);

/*
 * Migração 585 (30/12/2026, lg1101 — correções P1–P9 do teste de CRUD da Homologação de fornecedores): ajuda PT/EN/ES de
 *  - responsaveis_regras: Excluir pede confirmação e grava na hora; Salvar pede confirmação (P9);
 *  - homologacaofornecedor_fornecedorxcriterios (Documentos do fornecedor): Excluir pede confirmação na janela padrão (P8).
 * Parágrafo entre <!-- m585 --> … <!-- /m585 -->; não mexe no resto. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-585-homologacao-ajuda-correcoes.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '585', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajudas' => []];
$TEXTOS = [
    'responsaveis_regras' => [
        'pt' => '<!-- m585 --><p><strong>Excluir:</strong> marque as regras e clique em <strong>Excluir</strong>; a tela pede confirmação e grava na hora (aparece "Salvo com sucesso"). <strong>Salvar</strong> também pede confirmação antes de gravar.</p><!-- /m585 -->',
        'en' => '<!-- m585 --><p><strong>Delete:</strong> check the rules and click <strong>Delete</strong>; the screen asks for confirmation and saves right away ("Saved successfully" appears). <strong>Save</strong> also asks for confirmation before saving.</p><!-- /m585 -->',
        'es' => '<!-- m585 --><p><strong>Eliminar:</strong> marque las reglas y haga clic en <strong>Eliminar</strong>; la pantalla pide confirmación y graba en el momento (aparece "Guardado con éxito"). <strong>Guardar</strong> también pide confirmación antes de grabar.</p><!-- /m585 -->',
    ],
    'homologacaofornecedor_fornecedorxcriterios' => [
        'pt' => '<!-- m585 --><p><strong>Excluir documento:</strong> selecione a linha e clique em <strong>Excluir</strong>; a confirmação aparece na janela padrão do portal. Documento com evidência anexada não é excluído (remova os arquivos antes).</p><!-- /m585 -->',
        'en' => '<!-- m585 --><p><strong>Delete document:</strong> select the row and click <strong>Delete</strong>; the confirmation appears in the standard portal window. A document with attached evidence is not deleted (remove the files first).</p><!-- /m585 -->',
        'es' => '<!-- m585 --><p><strong>Eliminar documento:</strong> seleccione la fila y haga clic en <strong>Eliminar</strong>; la confirmación aparece en la ventana estándar del portal. Un documento con evidencia adjunta no se elimina (quite los archivos antes).</p><!-- /m585 -->',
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
            $novo = preg_replace('~<!-- m585 -->.*?<!-- /m585 -->~s', '', $txt) . $P[$lg];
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
