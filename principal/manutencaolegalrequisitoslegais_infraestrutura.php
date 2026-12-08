<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/classes/ManutencaoLegalCadastroGrid.php';

$_GET['filtros'] = json_encode([
    'CODLEGISLACAO' => (int)($_GET['CODLEGISLACAO'] ?? 0),
    'CODUNIDADE' => (int)($_GET['CODUNIDADE'] ?? 0),
]);

ManutencaoLegalCadastroGrid::render([
    // 08/12/2026: o que é a tela e o que fazer quando não há nada vinculado
    'intro' => ['pt' => 'Instalações e equipamentos (infraestrutura) exigidos por este requisito legal nesta unidade. Cada item vinculado conta como evidência na situação do requisito.', 'en' => 'Facilities and equipment (infrastructure) required by this legal requirement at this unit. Each linked item counts as evidence in the requirement status.', 'es' => 'Instalaciones y equipos (infraestructura) exigidos por este requisito legal en esta unidad. Cada ítem vinculado cuenta como evidencia en la situación del requisito.'],
    'empty_message' => ['pt' => 'Nenhuma infraestrutura vinculada a este requisito nesta unidade. Para vincular, clique em + (Novo), escolha a infraestrutura e clique em ✓ (Salvar). Para cadastrar uma nova, use a tela Infraestrutura.', 'en' => 'No infrastructure linked to this requirement at this unit. To link one, click + (New), choose the infrastructure and click ✓ (Save). To register a new one, use the Infrastructure screen.', 'es' => 'Ninguna infraestructura vinculada a este requisito en esta unidad. Para vincular, haga clic en + (Nuevo), elija la infraestructura y haga clic en ✓ (Guardar). Para registrar una nueva, use la pantalla Infraestructura.'],
    'context_crud' => true,
    'context_crud_keys' => ['CODLEGISLACAO', 'CODUNIDADE'],
    'menu' => 'REQUISITOS_LEGAIS',
    'title' => ['pt' => 'Infraestrutura', 'en' => 'Infrastructure', 'es' => 'Infraestructura'],
    'transaction' => 'manutencaolegalrequisitoslegais_infraestrutura',
    'questionnaire_context' => 'SGA',
    'questionnaire_origin_fields' => ['CODLEGISLACAO', 'CODUNIDADE'],
    'database' => 'gmodelo_dbp',
    'prefix' => 'GPT',
    'table' => 'legislacaoxinfraestruturas',
    'view' => 'vw_modulolegal_requisitos_infraestrutura_grid',
    'primary' => 'CODRELACAOINFRAESTRUTURA',
    'primary_editable' => false,
    'unique_context_field' => 'CODINFRAESTRUTURA',
    'button_options' => [
        'save' => true,
        'new' => true,
        'delete' => true,
        'reload' => true,
        'export' => true,
        'columns' => true,
    ],
    'fields' => [
        'CODINFRAESTRUTURA' => [
            'label' => ['pt' => 'Infraestrutura', 'en' => 'Infrastructure', 'es' => 'Infraestructura'],
            'foreign' => [
                'view' => 'ml_infraestrutura',
                'value' => 'codinfraestrutura',
                'label' => 'dscinfraestrutura',
            ],
        ],
        'DSCINFRAESTRUTURA' => [
            'label' => ['pt' => 'Descrição', 'en' => 'Description', 'es' => 'Descripcion'],
            'readonly' => true,
            'hidden' => true,
            'filter' => 'none',
        ],
        'CODLEGISLACAO' => [
            'label' => ['pt' => 'Código da legislação', 'en' => 'Legislation code', 'es' => 'Codigo de legislacion'],
        ],
        'CODUNIDADE' => [
            'label' => ['pt' => 'Código da unidade', 'en' => 'Unit code', 'es' => 'Codigo de unidad'],
        ],
    ],
]);
