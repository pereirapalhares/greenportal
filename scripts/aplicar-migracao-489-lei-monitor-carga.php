<?php
declare(strict_types=1);

/*
 * Migração 489 (11/12/2026) — Carga de normas de fontes de dados abertos (InfoLEG Argentina e, depois, Chile/províncias) pela aplicação.
 * glegislacao_dbp:
 *   - lei_monitor_carga: pedidos feitos na tela Fontes de acompanhamento das leis (botão "Buscar normas novas"):
 *     SIMULAR (roda o funil e mostra o resultado, sem gravar) e GRAVAR (manda as candidatas ALTA/MÉDIA para o Acompanhamento das leis);
 *   - vw_lei_monitor_carga.
 * guniversal_dbp:
 *   - serviço LEI_MONITOR_CARGA no orquestrador (trilha 3 = Agendador do Windows, a cada 5 min; só trabalha quando há pedido);
 *   - Ajuda: seção "Buscar normas novas" na Ajuda da tela (LEGISLACAO_MONITOR_FONTES) e Ajuda da janela (modal_lfCarga).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-489-lei-monitor-carga.php [--simular]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '489', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'universal' => [], 'avisos' => []];

$ddl = [
    'lei_monitor_carga' => "CREATE TABLE IF NOT EXISTS `lei_monitor_carga` (
  `CODCARGA` BIGINT NOT NULL AUTO_INCREMENT,
  `FONTE` VARCHAR(40) NOT NULL,
  `MODO` VARCHAR(10) NOT NULL DEFAULT 'SIMULAR',
  `SITUACAO` VARCHAR(12) NOT NULL DEFAULT 'PEDIDO',
  `ARQUIVO` VARCHAR(400) NULL,
  `CODCARGA_BASE` BIGINT NULL,
  `CODUSUARIO` INT NULL,
  `PEDIDO_POR` VARCHAR(150) NULL,
  `PEDIDO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `INICIO_EM` DATETIME NULL,
  `FIM_EM` DATETIME NULL,
  `MENSAGEM` VARCHAR(1000) NULL,
  `RESUMO` MEDIUMTEXT NULL,
  PRIMARY KEY (`CODCARGA`),
  KEY `ix_lei_monitor_carga_sit` (`SITUACAO`, `PEDIDO_EM`),
  KEY `ix_lei_monitor_carga_fonte` (`FONTE`, `PEDIDO_EM`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'vw_lei_monitor_carga' => "CREATE OR REPLACE VIEW `vw_lei_monitor_carga` AS SELECT * FROM `lei_monitor_carga`",
];

try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($ddl as $nome => $sql) {
        $existe = MigracaoCrud::existe($leg, $nome);
        if ($simular) { $rel['legislacao'][$nome] = $existe ? 'já existe' : 'será criada'; continue; }
        $leg->exec($sql);
        $rel['legislacao'][$nome] = $existe ? 'mantida/refeita' : 'criada';
    }
    if (!MigracaoCrud::existe($leg, 'lei_monitor_fonte')) $rel['avisos'][] = 'lei_monitor_fonte não existe: aplique antes a migração 481.';
} catch (Throwable $e) { $rel['ok'] = false; $rel['legislacao']['erro'] = $e->getMessage(); }

$servico = ['codigo' => 'LEI_MONITOR_CARGA', 'nome' => 'Carga de normas de dados abertos (InfoLEG…)', 'trilha' => 3, 'ordem' => 55, 'ativo' => 1,
    'script' => 'scripts/lei-monitor-carga-worker.php', 'argumentos' => null, 'intervalo_min' => 5, 'horario' => null, 'dias_semana' => null,
    'janela_inicio' => null, 'janela_fim' => null, 'limite_seg' => 3600,
    'descricao' => 'Atende os pedidos de "Buscar normas novas" da tela Fontes de acompanhamento das leis: baixa a base aberta, roda o funil (simulação) e, quando o ADMINISTRADOR manda, grava as candidatas no Acompanhamento das leis (migração 489).'];

$janela = [
    'titulo_pt' => 'Ajuda — Buscar normas novas', 'titulo_en' => 'Help — Fetch new rules', 'titulo_es' => 'Ayuda — Buscar normas nuevas',
    'texto_pt' => '<p><strong>Para que serve:</strong> trazer de uma base aberta de leis (hoje a InfoLEG da Argentina, só normas nacionais) as normas de meio ambiente, SST, resíduos, produtos químicos, licenciamento e responsabilidade social que ainda não estão no catálogo.</p>'
        . '<p><strong>1. Buscar normas novas (simulação):</strong> o pedido entra na fila e o serviço (Agendador do Windows) roda em alguns minutos: baixa a base, aplica os filtros e mostra aqui o resultado — candidatas por faixa de confiança (ALTA, MÉDIA, BAIXA), quantas já estão no catálogo, revogadas e exemplos. <strong>Nada é gravado</strong>.</p>'
        . '<p><strong>Arquivo manual:</strong> se o site do governo não deixar baixar, baixe o zip da base no navegador e anexe aqui antes de pedir.</p>'
        . '<p><strong>2. Enviar para a fila:</strong> depois de conferir a simulação, manda as candidatas ALTA e MÉDIA para <em>Acompanhamento das leis</em> como "Norma nova" pendente (as que já estão lá não se repetem). O catálogo só muda quando você confirma cada norma naquela tela.</p>'
        . '<p>A tela atualiza sozinha enquanto o pedido roda. Pode repetir a busca quando quiser (a InfoLEG atualiza a base todo mês): só as normas novas aparecem.</p>',
    'texto_en' => '<p><strong>Purpose:</strong> bring from an open law database (today Argentina\'s InfoLEG, national rules only) the environment, OHS, waste, chemicals, licensing and social responsibility rules that are not in the catalog yet.</p>'
        . '<p><strong>1. Fetch new rules (simulation):</strong> the request is queued and the service (Windows Task Scheduler) runs it in a few minutes: downloads the database, applies the filters and shows the result here — candidates by confidence band (HIGH, MEDIUM, LOW), how many are already in the catalog, repealed ones and examples. <strong>Nothing is saved</strong>.</p>'
        . '<p><strong>Manual file:</strong> if the government site blocks the download, download the database zip in the browser and attach it here before requesting.</p>'
        . '<p><strong>2. Send to the queue:</strong> after checking the simulation, sends the HIGH and MEDIUM candidates to <em>Law monitoring</em> as pending "New rule" (those already there are not repeated). The catalog only changes when you confirm each rule on that screen.</p>'
        . '<p>The screen refreshes by itself while the request runs. You may repeat the search any time (InfoLEG updates monthly): only new rules show up.</p>',
    'texto_es' => '<p><strong>Para qué sirve:</strong> traer de una base abierta de leyes (hoy la InfoLEG de Argentina, solo normas nacionales) las normas de medio ambiente, SST, residuos, productos químicos, habilitación y responsabilidad social que aún no están en el catálogo.</p>'
        . '<p><strong>1. Buscar normas nuevas (simulación):</strong> el pedido entra en la cola y el servicio (Programador de tareas de Windows) lo ejecuta en algunos minutos: descarga la base, aplica los filtros y muestra aquí el resultado — candidatas por franja de confianza (ALTA, MEDIA, BAJA), cuántas ya están en el catálogo, derogadas y ejemplos. <strong>No se graba nada</strong>.</p>'
        . '<p><strong>Archivo manual:</strong> si el sitio del gobierno no permite la descarga, descargue el zip de la base en el navegador y adjúntelo aquí antes de pedir.</p>'
        . '<p><strong>2. Enviar a la cola:</strong> después de revisar la simulación, envía las candidatas ALTA y MEDIA a <em>Seguimiento de leyes</em> como "Norma nueva" pendiente (las que ya están allí no se repiten). El catálogo solo cambia cuando usted confirma cada norma en esa pantalla.</p>'
        . '<p>La pantalla se actualiza sola mientras el pedido se ejecuta. Puede repetir la búsqueda cuando quiera (la InfoLEG se actualiza cada mes): solo aparecen las normas nuevas.</p>',
];
$secao = [
    'marca' => 'data-ajuda-489="carga"',
    'titulo' => ['Ajuda — Fontes de acompanhamento das leis', 'Help — Law monitoring sources', 'Ayuda — Fuentes de seguimiento de leyes'],
    'pt' => '<p data-ajuda-489="carga"><strong>Buscar normas novas</strong> (nuvem com seta, nas fontes de dados abertos como a InfoLEG): pede a simulação da carga da base aberta; com o resultado conferido, <em>Enviar para a fila</em> manda as candidatas para o Acompanhamento das leis, onde cada norma é confirmada ou descartada.</p>',
    'en' => '<p data-ajuda-489="carga"><strong>Fetch new rules</strong> (cloud with arrow, on open-data sources such as InfoLEG): requests the simulation of the open database load; once the result is checked, <em>Send to the queue</em> sends the candidates to Law monitoring, where each rule is confirmed or discarded.</p>',
    'es' => '<p data-ajuda-489="carga"><strong>Buscar normas nuevas</strong> (nube con flecha, en las fuentes de datos abiertos como la InfoLEG): pide la simulación de la carga de la base abierta; con el resultado revisado, <em>Enviar a la cola</em> envía las candidatas al Seguimiento de leyes, donde cada norma se confirma o descarta.</p>',
];

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // serviço no orquestrador
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe (migração 352): o serviço LEI_MONITOR_CARGA não foi cadastrado.';
    elseif (MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'LEI_MONITOR_CARGA'])) $rel['universal']['orq_servicos'] = 'LEI_MONITOR_CARGA já cadastrado (mantido)';
    elseif ($simular) $rel['universal']['orq_servicos'] = 'LEI_MONITOR_CARGA será cadastrado (trilha 3, a cada 5 min)';
    else { MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip(MigracaoCrud::colunas($u, 'orq_servicos')))); $rel['universal']['orq_servicos'] = 'LEI_MONITOR_CARGA cadastrado (trilha 3, a cada 5 min)'; }
    // Ajuda
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['avisos'][] = 'ajuda_transacoes não existe: Ajuda não cadastrada.';
    else {
        $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'modal_lfCarga']);
        if ($simular) $rel['universal']['modal_lfCarga'] = $atual ? 'será atualizada' : 'será criada';
        elseif ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'modal_lfCarga'], $janela + ['ativo' => 1]); $rel['universal']['modal_lfCarga'] = 'atualizada'; }
        else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modal_lfCarga'] + $janela + ['ativo' => 1]); $rel['universal']['modal_lfCarga'] = 'criada'; }
        $tr = 'LEGISLACAO_MONITOR_FONTES';
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
        $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), $secao['marca'])) $rel['universal'][$tr] = 'já tem a seção (nada a fazer)';
        elseif ($simular) $rel['universal'][$tr] = $a ? 'a seção será acrescentada no fim da Ajuda atual' : 'sem Ajuda cadastrada: a seção será a Ajuda da transação';
        elseif ($a) {
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $secao['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $secao['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $secao['es']]);
            $rel['universal'][$tr] = 'seção acrescentada';
        } else {
            MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => $secao['titulo'][0], 'titulo_en' => $secao['titulo'][1], 'titulo_es' => $secao['titulo'][2],
                'texto_pt' => $secao['pt'], 'texto_en' => $secao['en'], 'texto_es' => $secao['es'], 'ativo' => 1]);
            $rel['universal'][$tr] = 'Ajuda criada com a seção';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }
if (!is_file(dirname(__DIR__) . '/scripts/lei-monitor-carga-worker.php')) $rel['avisos'][] = 'scripts/lei-monitor-carga-worker.php não encontrado';

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
