<?php
declare(strict_types=1);

/*
 * Migração 453 (08/12/2026) — Ajuda da tela Requisitos legais › Relacionamentos do requisito (transação
 * modulolegal_requisito_relacionamentos): popup aberto pela seta (›) do grid, principal/modulolegal_requisito_relacionamentos.php.
 * Universal: grava (ou atualiza) a Ajuda da transação em ajuda_transacoes, em PT/EN/ES. Não mexe nos bancos das empresas.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-453-ajuda-relacionamentos-requisito.php [--simular]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '453', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => []];

$ajuda = [
    'titulo_pt' => 'Ajuda — Relacionamentos do requisito',
    'titulo_en' => 'Help — Requirement relationships',
    'titulo_es' => 'Ayuda — Relaciones del requisito',
    'texto_pt' => '<p><strong>Para que serve:</strong> mostrar num só lugar <strong>tudo o que está ligado a um requisito legal</strong> (a lei numa unidade), para entender como ele está sendo atendido e onde estão as evidências.</p><p><strong>Como abrir:</strong> em Módulo Legal › Requisitos legais, clique na <strong>seta (›)</strong> no início da linha. A seta só aparece quando o requisito tem algo relacionado: associações (licenças, medições, treinamentos, infraestrutura, controles, fornecedores), grupos de leis, análises de IA, checklist, correlacionamentos ou itens marcados como não aplicáveis. O título mostra a lei, o assunto e a unidade.</p><p><strong>Resumo no topo:</strong> cada tipo com a quantidade de itens. Clique num tipo para filtrar o grid; <em>Todos</em> volta a mostrar tudo. Tipos em cinza não têm nada ligado.</p><p><strong>O que aparece:</strong></p><ul><li><strong>Lei:</strong> código, assunto, artigos e nível de controle; o olho abre o texto da lei.</li><li><strong>Situação do atendimento:</strong> a situação calculada, % de atendimento, risco e cada item avaliado.</li><li><strong>Responsáveis:</strong> quem responde pelo requisito (no registro, por atribuição ou por regra).</li><li><strong>Histórico:</strong> mudanças da situação calculada, do nível de controle, ativação/inativação e registros de situação.</li><li><strong>Análises de IA (potenciais):</strong> o que a IA sugeriu para esta lei nesta unidade, com tipo, situação e confiança; Abrir mostra o resultado da análise.</li><li><strong>Licenças, Medição e monitoramento, Treinamentos, Infraestrutura, Controles e Fornecedores (homologação):</strong> os itens associados ao requisito; Abrir leva à janela da associação e, na licença, Arquivos abre os documentos dela.</li><li><strong>Grupos de leis</strong> e <strong>Categorias da lei</strong>.</li><li><strong>Checklist</strong> e <strong>Itens marcados como não aplicáveis</strong> (com a justificativa).</li><li><strong>Correlacionamentos:</strong> atividades, aspectos, impactos, perigos, riscos, licenças e documentos dos correlacionamentos ambiental, ocupacional e social.</li><li><strong>Alterações da lei e reavaliações.</strong></li></ul><p><strong>Não conformidades e auditorias</strong> ainda não têm ligação com a lei no sistema, por isso não aparecem.</p><p>Use Buscar no grid, o filtro e a ordenação das colunas, Colunas e Recarregar. A tela é só de consulta: as mudanças são feitas nas telas de cada item. Precisa da permissão de visualizar Requisitos legais.</p>',
    'texto_en' => '<p><strong>Purpose:</strong> show in one place <strong>everything linked to a legal requirement</strong> (a law at a unit), to understand how it is being met and where the evidence is.</p><p><strong>How to open:</strong> in Legal Module › Legal requirements, click the <strong>arrow (›)</strong> at the start of the row. The arrow only appears when the requirement has something related: associations (licenses, measurements, training, infrastructure, controls, suppliers), law groups, AI analyses, checklist, correlations or items marked not applicable.</p><p><strong>Summary at the top:</strong> each type with its number of items. Click a type to filter the grid; <em>All</em> shows everything again. Grey types have nothing linked.</p><p><strong>What is shown:</strong> Law (the eye opens the law text) · Compliance status and evaluated items · Responsible parties · History (calculated status, control level, activation, status records) · AI analyses (potentials) · Licenses, Measurement and monitoring, Training, Infrastructure, Controls and Suppliers (Open goes to the association window; Files opens the license documents) · Law groups and Law categories · Checklist and items marked not applicable · Correlations (environmental, occupational, social) · Law changes and reassessments.</p><p><strong>Nonconformities and audits</strong> are not yet linked to laws in the system, so they do not appear.</p><p>Use Search in grid, column filters and sorting, Columns and Reload. This screen is view only; changes are made in each item\'s screen. Requires view permission in Legal requirements.</p>',
    'texto_es' => '<p><strong>Para qué sirve:</strong> mostrar en un solo lugar <strong>todo lo vinculado a un requisito legal</strong> (una ley en una unidad), para entender cómo se cumple y dónde están las evidencias.</p><p><strong>Cómo abrir:</strong> en Módulo Legal › Requisitos legales, haga clic en la <strong>flecha (›)</strong> al inicio de la fila. La flecha solo aparece cuando el requisito tiene algo relacionado: asociaciones (licencias, mediciones, capacitaciones, infraestructura, controles, proveedores), grupos de leyes, análisis de IA, checklist, correlaciones o ítems marcados como no aplicables.</p><p><strong>Resumen arriba:</strong> cada tipo con su cantidad de ítems. Haga clic en un tipo para filtrar; <em>Todos</em> vuelve a mostrar todo. Los tipos en gris no tienen nada vinculado.</p><p><strong>Qué aparece:</strong> Ley (el ojo abre el texto) · Situación del cumplimiento e ítems evaluados · Responsables · Historial (situación calculada, nivel de control, activación, registros de situación) · Análisis de IA (potenciales) · Licencias, Medición y monitoreo, Capacitaciones, Infraestructura, Controles y Proveedores (Abrir lleva a la ventana de la asociación; Archivos abre los documentos de la licencia) · Grupos de leyes y Categorías de la ley · Checklist e ítems no aplicables · Correlaciones (ambiental, ocupacional, social) · Cambios de la ley y reevaluaciones.</p><p><strong>No conformidades y auditorías</strong> aún no están vinculadas a leyes en el sistema, por eso no aparecen.</p><p>Use Buscar en la cuadrícula, filtros y orden de columnas, Columnas y Recargar. La pantalla es solo de consulta. Requiere permiso de ver Requisitos legales.</p>',
];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('ajuda_transacoes não existe no universal (migração 066).');
    $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_requisito_relacionamentos']);
    if ($simular) $rel['universal']['ajuda'] = $atual ? 'a Ajuda de modulolegal_requisito_relacionamentos será atualizada' : 'a Ajuda de modulolegal_requisito_relacionamentos será criada';
    elseif ($atual) {
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_requisito_relacionamentos'], $ajuda + ['ativo' => 1]);
        $rel['universal']['ajuda'] = 'Ajuda de modulolegal_requisito_relacionamentos atualizada';
    } else {
        MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_requisito_relacionamentos'] + $ajuda + ['ativo' => 1]);
        $rel['universal']['ajuda'] = 'Ajuda de modulolegal_requisito_relacionamentos criada';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
