<?php
declare(strict_types=1);

/*
 * Migração 573 (29/12/2026) — Não Conformidades: Administração como no legado (decisão do usuário: "3 pastas na raiz", itens com o
 * nome do legado) e saem do menu "Lista de Ocorrências" e "Ocorrencias por etapa" (atalhos da 571 que abriam a Lista geral).
 *   📁 Administração NC (era "Administração"): Alterar Data da ocorrencia, Alterar Responsavel, Alterar Gestor, Alterar Emitente,
 *      Alterar Etapa, Alterar ocorrencia, Alterar Ação Imediata e Análise da Abrangência, Alterar lista e unidades, Participantes,
 *      Setores, Tipo de Ocorrência, Origem da Ocorrência, Sistema de Gestão, Classificação, Tipos de Causas, Lista de distribuição,
 *      Categorias; depois os só do greenportal: Correção de ocorrência, Transferência de responsabilidades, Painel de saneamento e
 *      a pasta Configuração.
 *   📁 Administração NC Clientes: Unidades do cliente, Clientes, Tipos do documento, Produtos, Tamanho da lata, Tipo de tampa,
 *      Tipo de reclamação, Alteração do cliente.
 *   📁 Administração NC Fornecedores: Alterar fornecedor, Alterar a quantidade, Classificação de fornecedores.
 * As pastas da migração 335 (Ocorrências, Listas e participantes, Cadastros gerais, Cadastros do cliente) e a "Alterações do sistema
 * anterior" (572) ficam vazias e são desativadas. Os códigos dos itens não mudam, então as permissões continuam.
 * Também: título da ajuda das telas renomeadas e ajuda nova da Transferência de responsabilidades (tela refeita no padrão do grid).
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-573-nc-administracao-legado.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '573', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'pastas' => [], 'menus' => [], 'desativados' => [], 'ajuda' => []];
$P = 'NAO_CONFORMIDADES_';
$ADM = $P . 'CADASTROS';
$CLI = $P . 'ADM_NC_CLIENTES';
$FOR = $P . 'ADM_NC_FORNECEDORES';
// pasta => [rótulos pt/en/es, ícone, deslocamento na raiz]
$PASTAS = [
    $ADM => [['Administração NC', 'NC Administration', 'Administración NC'], null, 0],
    $CLI => [['Administração NC Clientes', 'NC Customers Administration', 'Administración NC Clientes'], 'bi-buildings', 1],
    $FOR => [['Administração NC Fornecedores', 'NC Suppliers Administration', 'Administración NC Proveedores'], 'bi-truck', 2],
];
// item => [pasta, ordem, rótulos pt/en/es (null = mantém)]
$ITENS = [
    $P . 'ALT_DATA' => [$ADM, 1, null], $P . 'ALT_RESPONSAVEL' => [$ADM, 2, null], $P . 'ALT_GESTOR' => [$ADM, 3, null], $P . 'ALT_EMITENTE' => [$ADM, 4, null],
    $P . 'ALT_ETAPA' => [$ADM, 5, null], $P . 'ALT_OCORRENCIA' => [$ADM, 6, null], $P . 'ALT_ACAO_IMEDIATA' => [$ADM, 7, null], $P . 'ALT_LISTA_UNIDADES' => [$ADM, 8, null],
    $P . 'PARTICIPANTES' => [$ADM, 9, ['Participantes', 'Participants', 'Participantes']],
    $P . 'CAD_SETORES' => [$ADM, 10, null],
    $P . 'CAD_TIPOS_OCORRENCIA' => [$ADM, 11, ['Tipo de Ocorrência', 'Occurrence type', 'Tipo de Ocurrencia']],
    $P . 'CAD_ORIGENS' => [$ADM, 12, ['Origem da Ocorrência', 'Occurrence source', 'Origen de la Ocurrencia']],
    $P . 'CAD_SISTEMAS_GESTAO' => [$ADM, 13, ['Sistema de Gestão', 'Management system', 'Sistema de Gestión']],
    $P . 'CAD_CLASSIFICACAO' => [$ADM, 14, null],
    $P . 'CAD_TIPOS_CAUSA' => [$ADM, 15, ['Tipos de Causas', 'Cause types', 'Tipos de Causas']],
    $P . 'LISTAS_DISTRIBUICAO' => [$ADM, 16, ['Lista de distribuição', 'Distribution list', 'Lista de distribución']],
    $P . 'CAD_CATEGORIAS' => [$ADM, 17, null],
    $P . 'CORRECAO' => [$ADM, 20, null], $P . 'TRANSFERENCIA' => [$ADM, 21, null], $P . 'SANEAMENTO' => [$ADM, 22, null],
    $P . 'ADM_CONFIGURACAO' => [$ADM, 30, null],
    $P . 'CAD_UNIDADES_CLIENTE' => [$CLI, 1, null], $P . 'CAD_CLIENTES' => [$CLI, 2, null],
    $P . 'CAD_TIPOS_DOCUMENTO' => [$CLI, 3, ['Tipos do documento', 'Document types', 'Tipos de documento']],
    $P . 'CAD_PRODUTOS' => [$CLI, 4, null],
    $P . 'CAD_TAMANHOS_LATA' => [$CLI, 5, ['Tamanho da lata', 'Can size', 'Tamaño de lata']],
    $P . 'CAD_TIPOS_TAMPA' => [$CLI, 6, ['Tipo de tampa', 'Lid type', 'Tipo de tapa']],
    $P . 'CAD_TIPOS_RECLAMACAO' => [$CLI, 7, ['Tipo de reclamação', 'Complaint type', 'Tipo de reclamo']],
    $P . 'ALT_CLIENTE' => [$CLI, 8, null],
    $P . 'ALT_FORNECEDOR' => [$FOR, 1, null], $P . 'ALT_QUANTIDADE' => [$FOR, 2, null], $P . 'CAD_CLASSIFICACAO_FORNECEDOR' => [$FOR, 3, null],
];
// sai do menu (ativo = 0): atalhos pedidos pelo usuário e as pastas que ficam vazias
$DESATIVAR = [$P . 'LISTA_DE_OCORRENCIAS', $P . 'POR_ETAPA', $P . 'ADM_OCORRENCIAS', $P . 'ADM_PESSOAS', $P . 'ADM_CADASTROS', $P . 'ADM_CADASTROS_CLIENTE', $P . 'ADM_ALTERACOES'];

$cat = new MenuCatalogoService(GreenPortalDatabase::env());
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $menu = static function (string $codigo) use ($u): ?array { $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $codigo]); return $m ? array_change_key_case($m) : null; };
    $falhas = static function (array $g, string $codigo) use (&$rel): void { foreach ($g['empresas'] ?? [] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menus_empresas'][$b][] = "$codigo: falha: " . substr((string)$r, 6); } };
    $raiz = $menu('NAO_CONFORMIDADES'); if (!$raiz) throw new RuntimeException('o universal não tem o menu NAO_CONFORMIDADES');
    // as 3 pastas logo depois das pastas Planejamentos / Assistência Técnica / Clientes não conformidades
    $base = 0;
    foreach (['PASTA_PLANEJAMENTOS', 'PASTA_AT', 'PASTA_CLIENTES'] as $c) { $m = $menu($P . $c); if ($m) $base = max($base, (int)$m['ordem']); }
    $base = max($base + 1, 30);
    $pastaRow = [];
    foreach ($PASTAS as $codigo => [$rot, $icone, $desl]) {
        $atual = $menu($codigo);
        $dados = ['codigo' => $codigo, 'codmenu_pai' => (int)$raiz['codmenu'], 'nivel' => (int)$raiz['nivel'] + 1, 'ordem' => $base + $desl, 'label' => $rot[0], 'label_pt' => $rot[0], 'label_en' => $rot[1], 'label_es' => $rot[2], 'ativo' => 1];
        if (!$atual) $dados += ['modulo' => 'NAO_CONFORMIDADES', 'url' => null, 'icone' => $icone];
        $igual = $atual && (int)$atual['codmenu_pai'] === (int)$raiz['codmenu'] && (int)$atual['ordem'] === $base + $desl && (string)$atual['label_pt'] === $rot[0] && (int)$atual['ativo'] === 1;
        if ($igual) { $rel['pastas'][$codigo] = 'já no lugar'; $pastaRow[$codigo] = $atual; continue; }
        $desc = ($atual ? 'pasta "' . $atual['label_pt'] . '" → "' . $rot[0] . '"' : 'pasta nova "' . $rot[0] . '"') . ', raiz, ordem ' . ($base + $desl);
        if ($simular) { $rel['pastas'][$codigo] = ($atual ? 'será alterada: ' : 'será criada: ') . $desc; $pastaRow[$codigo] = $atual ?: ['codmenu' => 0, 'nivel' => (int)$raiz['nivel'] + 1]; continue; }
        $g = $cat->gravar($dados, $atual ? (int)$atual['codmenu'] : null);
        $falhas($g, $codigo);
        $rel['pastas'][$codigo] = ($atual ? 'alterada: ' : 'criada: ') . $desc . ' (codmenu ' . $g['codmenu'] . ')';
        $pastaRow[$codigo] = $menu($codigo);
    }
    $renomeados = [];
    foreach ($ITENS as $codigo => [$pasta, $ordem, $rot]) {
        $atual = $menu($codigo);
        if (!$atual) { $rel['menus'][$codigo] = 'não existe no universal'; continue; }
        $pr = $pastaRow[$pasta];
        $dados = ['codigo' => $codigo, 'codmenu_pai' => (int)$pr['codmenu'], 'nivel' => (int)$pr['nivel'] + 1, 'ordem' => $ordem];
        if ($rot) { $dados += ['label' => $rot[0], 'label_pt' => $rot[0], 'label_en' => $rot[1], 'label_es' => $rot[2]]; if ((string)$atual['label_pt'] !== $rot[0]) $renomeados[$codigo] = [$atual, $rot]; }
        $igual = (int)$pr['codmenu'] > 0 && (int)$atual['codmenu_pai'] === (int)$pr['codmenu'] && (int)$atual['ordem'] === $ordem && (!$rot || (string)$atual['label_pt'] === $rot[0]);
        if ($igual) { $rel['menus'][$codigo] = 'já no lugar'; continue; }
        $desc = $PASTAS[$pasta][0][0] . ", ordem $ordem" . ($rot && (string)$atual['label_pt'] !== $rot[0] ? ', nome "' . $atual['label_pt'] . '" → "' . $rot[0] . '"' : '');
        if ($simular) { $rel['menus'][$codigo] = "irá para $desc"; continue; }
        $g = $cat->gravar($dados, (int)$atual['codmenu']);
        $falhas($g, $codigo);
        $rel['menus'][$codigo] = "movido: $desc";
    }
    foreach ($DESATIVAR as $codigo) {
        $atual = $menu($codigo);
        if (!$atual) { $rel['desativados'][$codigo] = 'não existe no universal'; continue; }
        if ((int)$atual['ativo'] === 0) { $rel['desativados'][$codigo] = 'já fora do menu'; continue; }
        if ($atual['url'] === null || (string)$atual['url'] === '') {
            $filhos = 0;
            foreach (MigracaoCrud::selecionar($u, 'menus', ['codmenu_pai' => (int)$atual['codmenu']]) as $f) if ((int)array_change_key_case($f)['ativo'] === 1) $filhos++;
            if ($filhos > 0 && !$simular) { $rel['desativados'][$codigo] = "mantida: ainda tem $filhos item(ns)"; continue; }
        }
        if ($simular) { $rel['desativados'][$codigo] = 'sairá do menu: ' . $atual['label_pt']; continue; }
        $g = $cat->gravar(['codigo' => $codigo, 'ativo' => 0], (int)$atual['codmenu']);
        $falhas($g, $codigo);
        $rel['desativados'][$codigo] = 'fora do menu: ' . $atual['label_pt'];
    }

    // ------------------------------------------------------------ ajuda: título das telas renomeadas e a Transferência refeita
    $ajuda = static function (string $tr, array $d, bool $incluir = false) use ($u, $simular): string {
        $x = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
        if (!$x) { if (!$incluir) return 'sem ajuda cadastrada'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); return $simular ? 'será incluída' : 'incluída'; }
        $muda = [];
        foreach ($d as $k => $v) if ((string)($x[$k] ?? '') !== $v) $muda[$k] = $v;
        if (!$muda) return 'já atualizada';
        if (!$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $muda);
        return $simular ? 'será atualizada' : 'atualizada';
    };
    foreach ($renomeados as $codigo => [$atual, $rot]) {
        $tr = basename((string)parse_url((string)($atual['url'] ?? ''), PHP_URL_PATH), '.php');
        if ($tr === '') continue;
        $rel['ajuda'][$tr] = $ajuda($tr, ['titulo_pt' => $rot[0], 'titulo_en' => $rot[1], 'titulo_es' => $rot[2]]);
    }
    $H = [
        'pt' => '<h5>Para que serve</h5><p>Ver tudo o que está com uma pessoa em Não Conformidades (gestor, responsável e emitente de NCs em aberto, responsável de ação e listas de distribuição) e passar para outra, com motivo — por exemplo, num desligamento ou troca de função.</p>'
            . '<h5>Passo a passo</h5><ol><li>Em <b>Filtros › De</b>, escolha o usuário de origem: o grid mostra as responsabilidades dele.</li><li>Os itens do greenportal já vêm marcados; desmarque o que não vai.</li><li>Clique no botão <b>Transferir</b> (setas) da barra: no popup, escolha <b>Para</b> e informe o <b>Motivo</b>.</li><li>Clique em Transferir: aparece "Salvo com sucesso" com a quantidade; cada NC recebe o registro no histórico e quem assume é avisado em Alertas.</li></ol>'
            . '<h5>Itens do sistema anterior</h5><p>Até a virada, o que vem do sistema anterior (Origem "Sistema anterior", sem caixa de marcar) é trocado lá — a troca aqui seria desfeita pelo sincronismo. Para já passar as pendências e os alertas da pessoa para outra, use o botão <b>Transferência geral</b> (pessoas): ele abre Home › Transferências, que redireciona sem alterar as NCs.</p>'
            . '<p>Dois cliques numa linha abrem a NC.</p>',
        'en' => '<p>See everything a person holds in Nonconformities (manager, owner and issuer of open NCs, action owner and distribution lists) and pass it to someone else with a reason. Choose the source user in <b>Filters › From</b>; greenportal items come ticked. The <b>Transfer</b> button on the bar opens a popup to choose the destination and the reason; on saving, "Saved successfully" shows the count, each NC gets a history record and the new person is notified. Items from the previous system are changed there until the switchover; to pass the person\'s pending items and alerts now, use the <b>General transfer</b> button (Home › Transfers). Double-click a row to open the NC.</p>',
        'es' => '<p>Vea todo lo que una persona tiene en No Conformidades (gestor, responsable y emisor de NC abiertas, responsable de acción y listas de distribución) y páselo a otra con motivo. Elija el usuario de origen en <b>Filtros › De</b>; los ítems de greenportal vienen marcados. El botón <b>Transferir</b> de la barra abre un popup para elegir el destino y el motivo; al guardar, "Guardado con éxito" muestra la cantidad, cada NC recibe el registro en el historial y la nueva persona recibe un aviso. Los ítems del sistema anterior se cambian allí hasta el cambio; para pasar ya los pendientes y alertas de la persona, use el botón <b>Transferencia general</b> (Inicio › Transferencias). Doble clic en una fila abre la NC.</p>',
    ];
    $rel['ajuda']['naoconformidades_transferencia'] = $ajuda('naoconformidades_transferencia', ['texto_pt' => $H['pt'], 'texto_en' => $H['en'], 'texto_es' => $H['es'],
        'titulo_pt' => 'Transferência de responsabilidades', 'titulo_en' => 'Transfer of responsibilities', 'titulo_es' => 'Transferencia de responsabilidades'], true);
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
