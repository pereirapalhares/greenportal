<?php
declare(strict_types=1);

/*
 * Migração 452 (07/12/2026) — Ajuda da tela Requisitos legais › Grupos de leis (transação modulolegal_legislacao_grupos).
 * A tela passou para o padrão do projeto (popup com grid padrão, barra de ícones e Ajuda): principal/modulolegal_legislacao_grupos.php.
 * Universal: grava (ou atualiza) a Ajuda da transação em ajuda_transacoes, em PT/EN/ES. Não mexe nos bancos das empresas.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-452-ajuda-grupos-leis.php [--simular]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '452', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => []];

$ajuda = [
    'titulo_pt' => 'Ajuda — Grupos de leis',
    'titulo_en' => 'Help — Law groups',
    'titulo_es' => 'Ayuda — Grupos de leyes',
    'texto_pt' => '<p><strong>Para que serve:</strong> juntar leis parecidas (mesmo tema de obrigação) num <strong>grupo</strong>, para consultá-las juntas: ao abrir a seta de um grupo aparecem todas as leis dele, com os campos da Legislação.</p>'
        . '<p><strong>Como abrir:</strong> em Módulo Legal › Requisitos legais, selecione a linha de um requisito (lei numa unidade) e clique em <em>Grupos de leis</em> (grupo Associações). O título mostra a lei e a unidade escolhidas.</p>'
        . '<p><strong>O grid:</strong> mostra todos os grupos de leis da empresa. Os grupos de que a lei selecionada faz parte aparecem primeiro; <em>Leis</em> é a quantidade de leis do grupo e <em>Origem</em> indica se o grupo foi criado com a IA ou à mão. Use Buscar no grid, os filtros das colunas e a ordenação como nos demais grids.</p>'
        . '<p><strong>Seta (›) no início da linha:</strong> mostra logo abaixo todas as leis do grupo, com os mesmos campos do grid de Manutenção Legal › Legislação (código, assuntos, âmbito, tipo, número, ano, artigos, meio ambiente, segurança, qualidade, responsabilidade, padrão, data de atualização, situação, devido, razão da inclusão) e as palavras-chave da lei. O ícone ao lado do código abre o texto da lei. O botão <em>Colunas das leis</em> (acima da lista) escolhe quais colunas aparecem; a escolha vale para todos os grupos e fica gravada no navegador. Clique de novo na seta para fechar.</p>'
        . '<p><strong>Botões da barra</strong> (os de linha ficam ativos depois de selecionar um grupo):</p><ul>'
        . '<li><strong>Novo grupo a partir desta lei (IA)</strong> (estrelas): a IA lê a lei e sugere o nome do grupo e as palavras-chave; o sistema procura as leis da empresa que têm essas palavras e marca as que têm 2 ou mais. Você confere, ajusta o nome, as palavras e as leis marcadas e grava. Um grupo precisa de pelo menos 2 leis.</li>'
        . '<li><strong>Ver / editar</strong> (olho, ou duplo clique na linha): abre o grupo para mudar o nome, as palavras-chave (Buscar leis procura de novo) e as leis marcadas.</li>'
        . '<li><strong>Excluir</strong>: apaga só o grupo, depois de confirmar. As leis e os documentos já vinculados não mudam.</li>'
        . '<li><strong>Recarregar</strong>, <strong>Colunas</strong> e esta <strong>Ajuda</strong>.</li></ul>'
        . '<p><strong>Permissões:</strong> quem pode visualizar Requisitos legais consulta os grupos; criar, editar e excluir exige poder editar Requisitos legais. As alterações ficam registradas na auditoria (GRUPO_LEIS_SALVAR e GRUPO_LEIS_EXCLUIR).</p>',
    'texto_en' => '<p><strong>Purpose:</strong> put similar laws (same obligation theme) in a <strong>group</strong>, to view them together: opening the arrow of a group shows all its laws, with the Legislation fields.</p>'
        . '<p><strong>How to open:</strong> in Legal Module › Legal requirements, select a requirement row (a law at a unit) and click <em>Law groups</em> (Associations group). The title shows the selected law and unit.</p>'
        . '<p><strong>The grid:</strong> shows all the company law groups. The groups the selected law belongs to come first; <em>Laws</em> is the number of laws in the group and <em>Source</em> tells whether it was created with AI or by hand. Use Search in grid, column filters and sorting as in the other grids.</p>'
        . '<p><strong>Arrow (›) at the start of the row:</strong> shows all the group laws right below, with the same fields as the Legal Maintenance › Legislation grid and the law keywords. The icon beside the code opens the law text. The <em>Law columns</em> button (above the list) chooses which columns appear; the choice is kept in the browser. Click the arrow again to close.</p>'
        . '<p><strong>Toolbar buttons</strong> (row buttons become active after selecting a group):</p><ul>'
        . '<li><strong>New group from this law (AI)</strong> (stars): the AI reads the law and suggests the group name and keywords; the system finds the company laws that contain those words and marks those with 2 or more. Check, adjust name, keywords and marked laws, then save. A group needs at least 2 laws.</li>'
        . '<li><strong>View / edit</strong> (eye, or double-click the row): opens the group to change the name, keywords (Find laws searches again) and the marked laws.</li>'
        . '<li><strong>Delete</strong>: deletes only the group, after confirmation. Laws and linked documents do not change.</li>'
        . '<li><strong>Reload</strong>, <strong>Columns</strong> and this <strong>Help</strong>.</li></ul>'
        . '<p><strong>Permissions:</strong> users who can view Legal requirements can see the groups; creating, editing and deleting requires edit permission in Legal requirements. Changes are recorded in the audit log.</p>',
    'texto_es' => '<p><strong>Para qué sirve:</strong> reunir leyes parecidas (mismo tema de obligación) en un <strong>grupo</strong>, para consultarlas juntas: al abrir la flecha de un grupo aparecen todas sus leyes, con los campos de la Legislación.</p>'
        . '<p><strong>Cómo abrir:</strong> en Módulo Legal › Requisitos legales, seleccione la fila de un requisito (ley en una unidad) y haga clic en <em>Grupos de leyes</em> (grupo Asociaciones). El título muestra la ley y la unidad elegidas.</p>'
        . '<p><strong>La cuadrícula:</strong> muestra todos los grupos de leyes de la empresa. Los grupos de la ley seleccionada aparecen primero; <em>Leyes</em> es la cantidad de leyes del grupo y <em>Origen</em> indica si fue creado con IA o a mano. Use Buscar en la cuadrícula, los filtros de columna y el orden como en las demás cuadrículas.</p>'
        . '<p><strong>Flecha (›) al inicio de la fila:</strong> muestra debajo todas las leyes del grupo, con los mismos campos de la cuadrícula de Mantenimiento Legal › Legislación y las palabras clave de la ley. El icono junto al código abre el texto de la ley. El botón <em>Columnas de las leyes</em> (encima de la lista) elige qué columnas aparecen; la elección queda guardada en el navegador. Haga clic de nuevo en la flecha para cerrar.</p>'
        . '<p><strong>Botones de la barra</strong> (los de fila se activan al seleccionar un grupo):</p><ul>'
        . '<li><strong>Nuevo grupo a partir de esta ley (IA)</strong> (estrellas): la IA lee la ley y sugiere el nombre del grupo y las palabras clave; el sistema busca las leyes de la empresa que tienen esas palabras y marca las que tienen 2 o más. Revise, ajuste nombre, palabras y leyes marcadas y guarde. Un grupo necesita al menos 2 leyes.</li>'
        . '<li><strong>Ver / editar</strong> (ojo, o doble clic en la fila): abre el grupo para cambiar el nombre, las palabras clave (Buscar leyes busca de nuevo) y las leyes marcadas.</li>'
        . '<li><strong>Eliminar</strong>: elimina solo el grupo, después de confirmar. Las leyes y los documentos vinculados no cambian.</li>'
        . '<li><strong>Recargar</strong>, <strong>Columnas</strong> y esta <strong>Ayuda</strong>.</li></ul>'
        . '<p><strong>Permisos:</strong> quien puede ver Requisitos legales consulta los grupos; crear, editar y eliminar exige permiso de edición en Requisitos legales. Los cambios quedan en la auditoría.</p>',
];

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('ajuda_transacoes não existe no universal (migração 066).');
    $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_legislacao_grupos']);
    if ($simular) $rel['universal']['ajuda'] = $atual ? 'a Ajuda de modulolegal_legislacao_grupos será atualizada' : 'a Ajuda de modulolegal_legislacao_grupos será criada';
    elseif ($atual) {
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_legislacao_grupos'], $ajuda + ['ativo' => 1]);
        $rel['universal']['ajuda'] = 'Ajuda de modulolegal_legislacao_grupos atualizada';
    } else {
        MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modulolegal_legislacao_grupos'] + $ajuda + ['ativo' => 1]);
        $rel['universal']['ajuda'] = 'Ajuda de modulolegal_legislacao_grupos criada';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
