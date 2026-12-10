<?php
declare(strict_types=1);

/*
 * Migração 482 (10/12/2026) — Fase 7: tela Manutenção Legal › Acompanhamento das leis (pendências do serviço LEI_MONITOR).
 * Só universal: menu LEGISLACAO_MONITOR_PENDENCIAS (depois de Fontes de acompanhamento das leis; só o ADMINISTRADOR) e ajuda.
 * As tabelas são da migração 481.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-482-lei-monitor-pendencias.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '482', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $ref = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'LEGISLACAO_MONITOR_FONTES']);
    if (!$ref) throw new RuntimeException('menu LEGISLACAO_MONITOR_FONTES não existe (aplicar a 481)');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'MANUTENCAO_LEGAL', 'codigo' => 'LEGISLACAO_MONITOR_PENDENCIAS', 'label' => 'Acompanhamento das leis',
        'label_pt' => 'Acompanhamento das leis', 'label_en' => 'Law monitoring', 'label_es' => 'Seguimiento de leyes', 'url' => '/principal/manutencaolegal_lei_monitor_pendencias.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 69) + 1, 'icone' => 'bi-bell', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'LEGISLACAO_MONITOR_PENDENCIAS']);
    if ($simular) $rel['menu'] = $existe ? 'já existe' : 'será criado em Manutenção Legal, depois de Fontes de acompanhamento das leis';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    $tit = ['Acompanhamento das leis', 'Law monitoring', 'Seguimiento de leyes'];
    $txt = [
        '<p>O serviço diário (Agendador do Windows, 07:35) lê o <strong>Diário Oficial da União</strong> e lista aqui o que pode ter mudado nas leis do catálogo e as normas novas dos temas acompanhados. Só o administrador usa.</p><ul><li><strong>Tipos</strong>: Alteração, Revogação, Regulamentação, Citada na ementa (lei do catálogo) e Norma nova.</li><li><strong>Analisar</strong> (duplo clique): mostra o ato, o órgão, a ementa, o trecho e o link do DOU, e quantas empresas/unidades usam a lei.</li><li><strong>Confirmar</strong> (lei do catálogo): grava a alteração na lei (data, tipo e descrição, como na tela Legislação) e, se marcado, a situação da lei. A reavaliação das empresas que usam a lei é criada pelo serviço.</li><li><strong>Confirmar</strong> (norma nova): marca para incluir no catálogo pela tela Legislação.</li><li><strong>Descartar</strong>: arquiva o item (com observação); um descartado pode ser reaberto.</li><li>O grid abre só com as pendentes; tire o filtro para ver o histórico. As fontes e o acesso ao INLABS ficam em Fontes de acompanhamento das leis.</li></ul>',
        '<p>The daily service (Windows Task Scheduler, 07:35) reads the <strong>Federal Official Gazette</strong> and lists here what may have changed in the catalog laws and the new rules on the monitored topics. Administrator only.</p><ul><li><strong>Types</strong>: Amendment, Repeal, Regulation, Cited in summary (catalog law) and New rule.</li><li><strong>Review</strong> (double click): shows the act, agency, summary, excerpt and DOU link, and how many companies/units use the law.</li><li><strong>Confirm</strong> (catalog law): saves the change on the law (date, type and description, as in the Legislation screen) and, if checked, the law status. The review for the companies using the law is created by the service.</li><li><strong>Confirm</strong> (new rule): marks it to be added to the catalog in the Legislation screen.</li><li><strong>Discard</strong>: archives the item (with a note); a discarded item can be reopened.</li><li>The grid opens with pending items only; remove the filter to see the history. Sources and INLABS access are in Law monitoring sources.</li></ul>',
        '<p>El servicio diario (Programador de tareas de Windows, 07:35) lee el <strong>Diario Oficial de la Unión</strong> y lista aquí lo que puede haber cambiado en las leyes del catálogo y las normas nuevas de los temas seguidos. Solo el administrador.</p><ul><li><strong>Tipos</strong>: Modificación, Derogación, Reglamentación, Citada en la ementa (ley del catálogo) y Norma nueva.</li><li><strong>Analizar</strong> (doble clic): muestra el acto, el órgano, la ementa, el fragmento y el enlace del DOU, y cuántas empresas/unidades usan la ley.</li><li><strong>Confirmar</strong> (ley del catálogo): graba la modificación en la ley (fecha, tipo y descripción, como en la pantalla Legislación) y, si está marcado, la situación de la ley. La reevaluación de las empresas que usan la ley la crea el servicio.</li><li><strong>Confirmar</strong> (norma nueva): la marca para incluir en el catálogo en la pantalla Legislación.</li><li><strong>Descartar</strong>: archiva el ítem (con observación); un descartado puede reabrirse.</li><li>El grid abre solo con los pendientes; quite el filtro para ver el historial. Las fuentes y el acceso a INLABS están en Fuentes de seguimiento de leyes.</li></ul>',
    ];
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_PENDENCIAS']);
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'já existe (será atualizada)' : 'será incluída';
        elseif ($a) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_PENDENCIAS'], $d); $rel['ajuda'] = 'atualizada'; }
        else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_PENDENCIAS'] + $d); $rel['ajuda'] = 'incluída'; }
    }
    if (!is_file(dirname(__DIR__) . '/principal/manutencaolegal_lei_monitor_pendencias.php')) $rel['avisos'][] = 'principal/manutencaolegal_lei_monitor_pendencias.php não encontrado';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
