<?php
declare(strict_types=1);

/*
 * Migração 520 (16/12/2026) — "Simular e ativar" fontes estaduais e municipais pela tela (pedido do usuário: o ADMINISTRADOR ativa a fonte
 * quando achar necessário, depois de ver a simulação; serviço sempre pelo Agendador do Windows).
 * glegislacao_dbp:
 *   - lei_monitor_carga.DIAS (INT NULL): período da simulação de leitura (MODO LEITURA); recria vw_lei_monitor_carga.
 * guniversal_dbp (ajuda_transacoes, pt/en/es):
 *   - LEGISLACAO_MONITOR_FONTES: trecho "ajuda-520" (o botão, a coluna Ativa, o aviso de fontes prontas, a regra de ativação);
 *   - modal_lfLeitura: ajuda da janela "Simular e ativar".
 * O pedido é atendido pelo serviço LEI_MONITOR_CARGA (migração 489, orquestrador trilha 3 = Agendador do Windows, a cada 5 min).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-520-simular-ativar-fontes.php [--simular]   (pode rodar de novo)
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '520', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'universal' => []];
$tela = [
    '<div data-ajuda="ajuda-520"><h6>Simular e ativar (fontes estaduais e municipais)</h6><ul>'
    . '<li>Fonte com leitor estadual ou municipal pronto e ainda inativa aparece com o aviso <strong>Pronta – simular</strong> na coluna Ativa, e a lista dessas fontes fica no alto da tela.</li>'
    . '<li>Selecione a fonte e use <strong>Simular e ativar</strong> (▶ na barra). Na janela, "Simular leitura" pede ao serviço do Agendador do Windows que leia o site no período escolhido (padrão 30 dias), sem gravar nada. Em alguns minutos aparecem os atos lidos, os achados que sairiam, exemplos e avisos (site fora do ar, falha de DNS, limite do leitor).</li>'
    . '<li><strong>Ativar fonte</strong> só fica disponível com uma simulação concluída nos últimos 30 dias; se ela teve avisos, a tela pede confirmação. Na ativação informe quantos dias para trás cada leitura diária lê (sugestão: 7). <strong>Desativar</strong> pode ser feito a qualquer momento.</li>'
    . '<li>Marcar "Ativa" direto no formulário não vale para essas fontes sem a simulação. Pedidos, ativações e desativações ficam na auditoria.</li></ul></div>',
    '<div data-ajuda="ajuda-520"><h6>Simulate and activate (state and municipal sources)</h6><ul>'
    . '<li>A source with a ready state or municipal reader that is still inactive shows <strong>Ready – simulate</strong> in the Active column, and the list of such sources appears at the top of the screen.</li>'
    . '<li>Select the source and use <strong>Simulate and activate</strong> (▶ on the toolbar). In the window, "Simulate reading" asks the Windows Task Scheduler service to read the site for the chosen period (default 30 days), saving nothing. In a few minutes the acts read, the findings that would come out, examples and warnings (site down, DNS failure, reader limit) appear.</li>'
    . '<li><strong>Activate source</strong> is only available with a simulation finished in the last 30 days; if it had warnings, the screen asks for confirmation. When activating, enter how many days back each daily reading covers (suggested: 7). <strong>Deactivate</strong> at any time.</li>'
    . '<li>Ticking "Active" directly on the form does not work for these sources without the simulation. Requests, activations and deactivations are audited.</li></ul></div>',
    '<div data-ajuda="ajuda-520"><h6>Simular y activar (fuentes estatales y municipales)</h6><ul>'
    . '<li>Una fuente con lector estatal o municipal listo y aún inactiva aparece con el aviso <strong>Lista – simular</strong> en la columna Activa, y la lista de esas fuentes queda arriba en la pantalla.</li>'
    . '<li>Seleccione la fuente y use <strong>Simular y activar</strong> (▶ en la barra). En la ventana, "Simular lectura" pide al servicio del Programador de tareas de Windows que lea el sitio en el período elegido (30 días por defecto), sin grabar nada. En algunos minutos aparecen los actos leídos, los hallazgos que saldrían, ejemplos y avisos (sitio caído, falla de DNS, límite del lector).</li>'
    . '<li><strong>Activar fuente</strong> solo está disponible con una simulación concluida en los últimos 30 días; si tuvo avisos, la pantalla pide confirmación. Al activar indique cuántos días hacia atrás lee cada lectura diaria (sugerencia: 7). <strong>Desactivar</strong> en cualquier momento.</li>'
    . '<li>Marcar "Activa" directo en el formulario no vale para estas fuentes sin la simulación. Pedidos, activaciones y desactivaciones quedan en la auditoría.</li></ul></div>',
];
$janela = [
    ['Simular e ativar', 'Simulate and activate', 'Simular y activar'],
    ['<p>1) Escolha o período e clique em <strong>Simular leitura</strong>: o serviço do Agendador do Windows lê o site da fonte e o resultado aparece aqui em alguns minutos (a janela se atualiza sozinha). Nada é gravado.</p><p>2) Confira atos lidos, achados novos, exemplos e <strong>avisos</strong> (site fora do ar, falha de DNS, limite do leitor, nenhum ato no período).</p><p>3) <strong>Ativar fonte</strong>: informe quantos dias cada leitura diária lê (sugestão: 7). Exige simulação concluída nos últimos 30 dias; com avisos, pede confirmação. <strong>Desativar fonte</strong> a qualquer momento. Tudo vai para a auditoria.</p>',
     '<p>1) Choose the period and click <strong>Simulate reading</strong>: the Windows Task Scheduler service reads the source site and the result shows here in a few minutes (the window refreshes by itself). Nothing is saved.</p><p>2) Check acts read, new findings, examples and <strong>warnings</strong> (site down, DNS failure, reader limit, no acts in the period).</p><p>3) <strong>Activate source</strong>: enter how many days each daily reading covers (suggested: 7). Requires a simulation finished in the last 30 days; with warnings, asks for confirmation. <strong>Deactivate source</strong> at any time. Everything is audited.</p>',
     '<p>1) Elija el período y haga clic en <strong>Simular lectura</strong>: el servicio del Programador de tareas de Windows lee el sitio de la fuente y el resultado aparece aquí en algunos minutos (la ventana se actualiza sola). No se graba nada.</p><p>2) Revise actos leídos, hallazgos nuevos, ejemplos y <strong>avisos</strong> (sitio caído, falla de DNS, límite del lector, ningún acto en el período).</p><p>3) <strong>Activar fuente</strong>: indique cuántos días lee cada lectura diaria (sugerencia: 7). Exige simulación concluida en los últimos 30 días; con avisos, pide confirmación. <strong>Desactivar fuente</strong> en cualquier momento. Todo queda en la auditoría.</p>'],
];
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_carga')) throw new RuntimeException('lei_monitor_carga não existe: aplique antes a migração 489');
    $tem = (int)$leg->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lei_monitor_carga' AND COLUMN_NAME = 'DIAS'")->fetchColumn() > 0;
    if ($tem) $rel['legislacao']['DIAS'] = 'coluna já existe';
    elseif ($simular) $rel['legislacao']['DIAS'] = 'coluna será criada';
    else { $leg->exec('ALTER TABLE `lei_monitor_carga` ADD COLUMN `DIAS` INT NULL AFTER `MODO`'); $rel['legislacao']['DIAS'] = 'coluna criada'; }
    if (!$simular) { $leg->exec('CREATE OR REPLACE VIEW `vw_lei_monitor_carga` AS SELECT * FROM `lei_monitor_carga`'); $rel['legislacao']['vw_lei_monitor_carga'] = 'recriada'; }
    else $rel['legislacao']['vw_lei_monitor_carga'] = 'será recriada';

    $u = (new MenuCatalogoService($env))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('tabela ajuda_transacoes não existe');
    $achar = static function (string $tr) use ($u): ?array { foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === strtoupper($tr)) return $r; } return null; };
    $chave = static function (array $a, string $tr): array { foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') return [$pk => $a[$pk]]; return ['transacao' => $tr]; };
    $a = $achar('LEGISLACAO_MONITOR_FONTES');
    if ($a && str_contains((string)($a['texto_pt'] ?? ''), 'ajuda-520')) $rel['universal']['LEGISLACAO_MONITOR_FONTES'] = 'trecho já presente';
    elseif ($simular) $rel['universal']['LEGISLACAO_MONITOR_FONTES'] = $a ? 'trecho será acrescentado' : 'ajuda será criada';
    elseif ($a) { $d = []; foreach (['pt', 'en', 'es'] as $i => $lg) $d['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . $tela[$i]; MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave($a, 'LEGISLACAO_MONITOR_FONTES'), $d); $rel['universal']['LEGISLACAO_MONITOR_FONTES'] = 'trecho acrescentado'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_FONTES', 'titulo_pt' => 'Fontes de acompanhamento das leis', 'titulo_en' => 'Law monitoring sources', 'titulo_es' => 'Fuentes de seguimiento de leyes', 'texto_pt' => $tela[0], 'texto_en' => $tela[1], 'texto_es' => $tela[2], 'ativo' => 1]); $rel['universal']['LEGISLACAO_MONITOR_FONTES'] = 'ajuda criada'; }
    $a = $achar('modal_lfLeitura');
    $dados = ['titulo_pt' => $janela[0][0], 'titulo_en' => $janela[0][1], 'titulo_es' => $janela[0][2], 'texto_pt' => $janela[1][0], 'texto_en' => $janela[1][1], 'texto_es' => $janela[1][2], 'ativo' => 1];
    if ($simular) $rel['universal']['modal_lfLeitura'] = $a ? 'texto será regravado' : 'ajuda da janela será criada';
    elseif ($a) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave($a, 'modal_lfLeitura'), $dados); $rel['universal']['modal_lfLeitura'] = 'texto regravado'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modal_lfLeitura'] + $dados); $rel['universal']['modal_lfLeitura'] = 'ajuda da janela criada'; }
    $s = MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'LEI_MONITOR_CARGA']);
    $rel['universal']['servico_LEI_MONITOR_CARGA'] = $s ? 'cadastrado (ativo=' . (array_change_key_case($s)['ativo'] ?? '?') . ')' : 'ERRO: serviço não cadastrado — rode a migração 489';
    if (!$s) $rel['ok'] = false;
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
