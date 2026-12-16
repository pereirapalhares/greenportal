<?php
declare(strict_types=1);

/*
 * Migração 510 (15/12/2026): revisões manuais da implantação (reunião com o Ricardo de 07/12). Ver classes/ImplantacaoRevisoes.php.
 * 1. Universal: tabelas implantacao_revisao_item, implantacao_revisao e implantacao_revisao_hist e as views
 *    (database/510_implantacao_revisoes.sql).
 * 2. Catálogo inicial (15 itens): só os códigos que ainda não existem; os já gravados não mudam.
 * 3. Ajuda da tela Administração › Implantação de clientes (ADMINISTRACAO_IMPLANTACAO): acrescenta o trecho "ajuda-510"
 *    no fim do texto, se ainda não estiver lá.
 * Nada é gravado nas empresas. Pode ser executada mais de uma vez.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-510-implantacao-revisoes.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/ImplantacaoRevisoes.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '510', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$trecho = [
    '<div data-ajuda="ajuda-510"><h6>Revisões manuais</h6><p>Ao escolher uma empresa, a aba <strong>Revisões manuais</strong> lista o que só uma pessoa pode conferir antes de liberar o Green ao cliente: questionário legal, perguntas-chave, leis propostas para cada unidade, padrões das leis, potenciais da IA, perfis de acesso, usuários, responsáveis, prompts e agentes de IA, regras de e-mail, fontes de acompanhamento das leis, logo e tema, treinamento e o teste completo com o cliente.</p><p>Selecione a linha e clique em <em>Editar</em> (ou dê dois cliques) para definir o <strong>responsável</strong> (Paulo, Ricardo, Camila, Tomás, André, Dani ou outro nome), o <strong>prazo</strong>, a <strong>situação</strong> (Pendente, Em andamento, Conferido, Não se aplica) e uma observação. <em>Conferido</em> grava quem conferiu e quando; <em>Não se aplica</em> pede o motivo. Cada alteração fica na aba <strong>Histórico</strong>. Na visão geral, a coluna <em>Revisões</em> mostra quantas estão resolvidas e quantas passaram do prazo.</p></div>',
    '<div data-ajuda="ajuda-510"><h6>Manual reviews</h6><p>When you choose a company, the <strong>Manual reviews</strong> tab lists what only a person can check before releasing Green to the customer: legal questionnaire, key questions, laws proposed for each unit, law standards, AI potentials, access profiles, users, responsibles, AI prompts and agents, e-mail rules, law monitoring sources, logo and theme, training and the full test with the customer.</p><p>Select the row and click <em>Edit</em> (or double-click) to set the <strong>responsible</strong>, the <strong>deadline</strong>, the <strong>status</strong> (Pending, In progress, Checked, Not applicable) and a note. <em>Checked</em> records who checked and when; <em>Not applicable</em> asks for the reason. Each change goes to the <strong>History</strong> tab. In the overview, the <em>Reviews</em> column shows how many are resolved and how many are overdue.</p></div>',
    '<div data-ajuda="ajuda-510"><h6>Revisiones manuales</h6><p>Al elegir una empresa, la pestaña <strong>Revisiones manuales</strong> lista lo que solo una persona puede verificar antes de liberar Green al cliente: cuestionario legal, preguntas clave, leyes propuestas para cada unidad, estándares de las leyes, potenciales de la IA, perfiles de acceso, usuarios, responsables, prompts y agentes de IA, reglas de e-mail, fuentes de seguimiento de leyes, logo y tema, capacitación y la prueba completa con el cliente.</p><p>Seleccione la fila y haga clic en <em>Editar</em> (o doble clic) para definir el <strong>responsable</strong>, el <strong>plazo</strong>, la <strong>situación</strong> (Pendiente, En curso, Verificado, No aplica) y una observación. <em>Verificado</em> registra quién y cuándo; <em>No aplica</em> pide el motivo. Cada cambio queda en la pestaña <strong>Historial</strong>. En la vista general, la columna <em>Revisiones</em> muestra cuántas están resueltas y cuántas pasaron del plazo.</p></div>',
];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/510_implantacao_revisoes.sql'));
    $blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
    if (count($blocos) !== 6) throw new RuntimeException('Esperados 6 comandos na 510, achados ' . count($blocos));
    $rel['universal'] = ImplantacaoRevisoes::instalado($u) ? 'já tem as tabelas' : 'sem as tabelas (serão criadas)';
    if (!$simular) foreach ($blocos as $b) $u->exec($b);

    // catálogo
    $existentes = [];
    if (MigracaoCrud::existe($u, 'implantacao_revisao_item')) foreach (MigracaoCrud::selecionar($u, 'implantacao_revisao_item') as $r) $existentes[strtoupper((string)array_change_key_case($r)['codigo'])] = true;
    $inc = []; $mant = [];
    foreach (ImplantacaoRevisoes::CATALOGO as [$cod, $ordem, $tit, $desc, $resp, $tela]) {
        if (isset($existentes[$cod])) { $mant[] = $cod; continue; }
        $inc[] = $cod;
        if (!$simular) MigracaoCrud::inserir($u, 'implantacao_revisao_item', ['codigo' => $cod, 'ordem' => $ordem,
            'titulo_pt' => $tit[0], 'titulo_en' => $tit[1], 'titulo_es' => $tit[2], 'descricao_pt' => $desc[0], 'descricao_en' => $desc[1], 'descricao_es' => $desc[2],
            'responsavel_sugerido' => $resp, 'tela' => $tela, 'ativo' => 1]);
    }
    $rel['catalogo'] = ['incluidos' => count($inc), 'ja_existiam' => count($mant), 'itens_incluidos' => $inc];
    if (!$simular) $rel['catalogo']['itens_ativos'] = count(ImplantacaoRevisoes::itens($u));

    // ajuda
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'ADMINISTRACAO_IMPLANTACAO']) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === 'ADMINISTRACAO_IMPLANTACAO') { $a = $r; break; } }
        if (!$a) $rel['ajuda'] = 'ajuda ADMINISTRACAO_IMPLANTACAO não existe (nada feito)';
        elseif (str_contains((string)($a['texto_pt'] ?? ''), 'ajuda-510')) $rel['ajuda'] = 'trecho já presente';
        else {
            $d = []; foreach (['pt', 'en', 'es'] as $i => $lg) $d['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . $trecho[$i];
            $k = ['transacao' => 'ADMINISTRACAO_IMPLANTACAO']; foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $k = [$pk => $a[$pk]]; break; }
            if ($simular) $rel['ajuda'] = 'trecho será acrescentado';
            else { MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $d); $rel['ajuda'] = 'trecho acrescentado'; }
        }
    } else $rel['ajuda'] = 'tabela ajuda_transacoes não existe';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
