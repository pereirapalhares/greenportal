<?php
declare(strict_types=1);

/*
 * Migração 588 (30/12/2026, lg1109 — pedido do usuário: "Ajuda da Auditoria crio a ajuda dessa aba em PT/EN/ES"):
 * ajuda PT/EN/ES da aba Auditoria de homologação (homologacaofornecedor_fornecedorxauditoria), que não tinha ajuda.
 * Inclui a ajuda; se já existir, troca só o trecho <!-- m588 --> … <!-- /m588 -->. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-588-ajuda-auditoria-homologacao.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '588', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajudas' => []];
$TEXTOS = [
    'homologacaofornecedor_fornecedorxauditoria' => [
        'pt' => '<!-- m588 --><h5>Auditoria de homologação</h5><p>Mostra os tipos de fornecimento do fornecedor e, para cada um, os dados da auditoria de homologação. O cabeçalho da janela diz de qual fornecedor é e quem responde por ele.</p><ul><li><strong>Tipos</strong>: só leitura; o tipo vem da associação do fornecedor (Tipos do fornecedor).</li><li><strong>Necessário Auditoria?</strong>: vem do cadastro do tipo; só os tipos com "Sim" têm cronograma.</li><li><strong>Data Validade Auditoria</strong>, <strong>Nº de dias para Reação Auditoria</strong>, <strong>Fornecedor Aprovado em Auditoria?</strong> e <strong>Nota</strong>: preencha na linha e clique em <strong>Salvar</strong> (aparece "Salvo com sucesso").</li><li><strong>Evidência</strong>: abre os arquivos da auditoria no GED.</li><li><strong>Cronograma</strong>: abre a agenda da auditoria (título com o nome do tipo); o número é a quantidade de eventos ainda não vencidos.</li></ul><!-- /m588 -->',
        'en' => '<!-- m588 --><h5>Qualification audit</h5><p>Shows the supplier\'s supply types and, for each one, the qualification audit data. The window header shows which supplier it is and who is responsible for it.</p><ul><li><strong>Types</strong>: read-only; the type comes from the supplier association (Supplier types).</li><li><strong>Audit Required?</strong>: comes from the type registration; only types marked "Yes" have a schedule.</li><li><strong>Audit Expiry Date</strong>, <strong>Days for Audit Reaction</strong>, <strong>Supplier Approved in Audit?</strong> and <strong>Score</strong>: fill in on the row and click <strong>Save</strong> ("Saved successfully" appears).</li><li><strong>Evidence</strong>: opens the audit files in the document management (GED).</li><li><strong>Schedule</strong>: opens the audit agenda (title with the type name); the number is how many events are not yet expired.</li></ul><!-- /m588 -->',
        'es' => '<!-- m588 --><h5>Auditoría de homologación</h5><p>Muestra los tipos de suministro del proveedor y, para cada uno, los datos de la auditoría de homologación. El encabezado de la ventana indica de qué proveedor es y quién responde por él.</p><ul><li><strong>Tipos</strong>: solo lectura; el tipo viene de la asociación del proveedor (Tipos del proveedor).</li><li><strong>¿Necesita Auditoría?</strong>: viene del registro del tipo; solo los tipos con "Sí" tienen cronograma.</li><li><strong>Fecha de Validez de la Auditoría</strong>, <strong>N.º de días para Reacción a la Auditoría</strong>, <strong>¿Proveedor Aprobado en la Auditoría?</strong> y <strong>Nota</strong>: complete en la fila y haga clic en <strong>Guardar</strong> (aparece "Guardado con éxito").</li><li><strong>Evidencia</strong>: abre los archivos de la auditoría en el GED.</li><li><strong>Cronograma</strong>: abre la agenda de la auditoría (título con el nombre del tipo); el número es la cantidad de eventos aún vigentes.</li></ul><!-- /m588 -->',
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
        if (!$x) { $rel['ajudas'][$TR] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $TR, 'ativo' => 1, 'texto_pt' => $P['pt'], 'texto_en' => $P['en'], 'texto_es' => $P['es']]); continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $txt = (string)($x['texto_' . $lg] ?? '');
            $novo = preg_replace('~<!-- m588 -->.*?<!-- /m588 -->~s', '', $txt) . $P[$lg];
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
