<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/classes/ManutencaoLegalCadastroGrid.php';

$_GET['filtros'] = json_encode([
    'CODLEGISLACAO' => (int)($_GET['CODLEGISLACAO'] ?? 0),
    'CODUNIDADE' => (int)($_GET['CODUNIDADE'] ?? 0),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

ManutencaoLegalCadastroGrid::render([
    // 08/12/2026: o que é a tela e o que fazer quando não há nada vinculado
    'intro' => ['pt' => 'Documentos de controle (procedimentos, planos, programas, registros) que comprovam o atendimento deste requisito nesta unidade. Cada documento vinculado conta como evidência.', 'en' => 'Control documents (procedures, plans, programs, records) that prove compliance with this requirement at this unit. Each linked document counts as evidence.', 'es' => 'Documentos de control (procedimientos, planes, programas, registros) que demuestran el cumplimiento de este requisito en esta unidad. Cada documento vinculado cuenta como evidencia.'],
    'empty_message' => ['pt' => 'Nenhum documento de controle vinculado a este requisito nesta unidade. Para vincular, clique em + (Novo), escolha o documento na coluna Controle e clique em ✓ (Salvar). Para cadastrar um documento novo, use Controle de documentos.', 'en' => 'No control document linked to this requirement at this unit. To link one, click + (New), choose the document in the Control column and click ✓ (Save). To register a new document, use Document control.', 'es' => 'Ningún documento de control vinculado a este requisito en esta unidad. Para vincular, haga clic en + (Nuevo), elija el documento en la columna Control y haga clic en ✓ (Guardar). Para registrar un documento nuevo, use Control de documentos.'],
    'context_crud' => true,
    'context_crud_keys' => ['CODLEGISLACAO', 'CODUNIDADE'],
    'association_read_only' => true,
    'menu' => 'REQUISITOS_LEGAIS',
    'title' => ['pt' => 'Controles e documentos', 'en' => 'Controls and documents', 'es' => 'Controles y documentos'],
    'transaction' => 'manutencaolegalrequisitoslegais_controles',
    'questionnaire_context' => 'LEGAL',
    'questionnaire_origin_fields' => ['CODLEGISLACAO', 'CODUNIDADE'],
    'database' => 'gmodelo_dbp',
    'prefix' => 'GPT',
    'table' => 'legislacaoxdocumentos',
    'view' => 'vw_modulolegal_requisitos_controles_grid',
    'primary' => 'CODDOCUMENTO',
    'unique_context_field' => 'CODDOCUMENTO',
    'primary_editable' => false,
    'fragment_class' => 'controle-documentos-grid-fragment',
    'button_options' => ['save' => true, 'new' => true, 'duplicate' => false, 'delete' => true, 'reload' => true, 'export' => true, 'columns' => true],
    'legacy_fixed' => true,
    'legacy_order' => ['UNIDADES', 'CODIGO', 'TITULO', 'ARQUIVO', 'ATIVIDADES', 'ASPECTOS', 'IMPACTOS', 'PERIGOS', 'RISCOS', 'PALAVRAS_CHAVES', 'RESPONSAVEIS', 'ASPECTOS_SOCIAIS', 'IMPACTOS_SOCIAIS', 'CODDOCUMENTO'],
    'fields' => [
        'CODDOCUMENTO' => [
            'label' => ['pt' => 'Controle', 'en' => 'Control', 'es' => 'Control'],
            'foreign' => ['view' => 'vw_controle_documentos_grid', 'value' => 'CODDOCUMENTO', 'label' => 'TITULO', 'description' => 'TITULO'],
        ],
        'CODIGO' => ['label' => ['pt' => 'Código do documento', 'en' => 'Document code', 'es' => 'Código del documento'], 'readonly' => true, 'filter' => 'text', 'width' => 240],
        'TITULO' => ['label' => ['pt' => 'Título', 'en' => 'Title', 'es' => 'Título'], 'readonly' => true, 'show_foreign_description' => true, 'filter' => 'text', 'width' => 420, 'type' => 'textarea'],
        'ARQUIVO' => ['label' => ['pt' => 'Arquivo', 'en' => 'File', 'es' => 'Archivo'], 'readonly' => true, 'filter' => 'text', 'width' => 150],
        'UNIDADES' => ['label' => ['pt' => 'Unidades', 'en' => 'Units', 'es' => 'Unidades'], 'readonly' => true, 'filter' => 'text', 'width' => 220],
        'ATIVIDADES' => ['label' => ['pt' => 'Atividades', 'en' => 'Activities', 'es' => 'Actividades'], 'readonly' => true, 'filter' => 'text', 'width' => 260],
        'ASPECTOS' => ['label' => ['pt' => 'Aspectos', 'en' => 'Aspects', 'es' => 'Aspectos'], 'readonly' => true, 'filter' => 'text', 'width' => 220],
        'IMPACTOS' => ['label' => ['pt' => 'Impactos', 'en' => 'Impacts', 'es' => 'Impactos'], 'readonly' => true, 'filter' => 'text', 'width' => 220],
        'PERIGOS' => ['label' => ['pt' => 'Perigos', 'en' => 'Hazards', 'es' => 'Peligros'], 'readonly' => true, 'filter' => 'text', 'width' => 220],
        'RISCOS' => ['label' => ['pt' => 'Riscos', 'en' => 'Risks', 'es' => 'Riesgos'], 'readonly' => true, 'filter' => 'text', 'width' => 220],
        'PALAVRAS_CHAVES' => ['label' => ['pt' => 'Palavras-chave', 'en' => 'Keywords', 'es' => 'Palabras clave'], 'readonly' => true, 'filter' => 'text', 'width' => 220],
        'RESPONSAVEIS' => ['label' => ['pt' => 'Responsáveis', 'en' => 'Responsible parties', 'es' => 'Responsables'], 'readonly' => true, 'filter' => 'text', 'width' => 240],
        'ASPECTOS_SOCIAIS' => ['label' => ['pt' => 'Aspectos sociais', 'en' => 'Social aspects', 'es' => 'Aspectos sociales'], 'readonly' => true, 'filter' => 'text', 'width' => 240],
        'IMPACTOS_SOCIAIS' => ['label' => ['pt' => 'Impactos sociais', 'en' => 'Social impacts', 'es' => 'Impactos sociales'], 'readonly' => true, 'filter' => 'text', 'width' => 240],
        'CODLEGISLACAO' => ['label' => ['pt' => 'Código da legislação', 'en' => 'Legislation code', 'es' => 'Código de legislación']],
        'CODUNIDADE' => ['label' => ['pt' => 'Código da unidade', 'en' => 'Unit code', 'es' => 'Código de unidad']],
    ],
]);
?>
<script src="../assets/js/modulo-legal-arquivos.js?v=10"></script>
