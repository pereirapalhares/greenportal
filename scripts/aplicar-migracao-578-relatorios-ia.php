<?php
declare(strict_types=1);

/*
 * Migração 578 (29/12/2026) — Não Conformidades › Relatórios com IA (decisão do usuário: "Começamos por Não Conformidades, só
 * gestores e administradores no início"):
 *   - tabela relatorio_ia em cada empresa (pedido, o que a IA entendeu, a receita; Salvo/Compartilhado = Meus relatórios);
 *   - menu NAO_CONFORMIDADES_RELATORIOS_IA (/principal/naoconformidades_relatorios_ia.php), junto da Consolidação das Estatísticas;
 *   - permissões só para os perfis ADM DA EMPRESA e GESTORES (o ADMINISTRADOR tem acesso por regra do sistema): visualizar,
 *     incluir, editar, excluir e exportar. Os dados de cada relatório seguem o acesso da pessoa nas telas de origem;
 *   - ajuda PT/EN/ES da tela.
 * O tipo de IA RELATORIO_IA (taxímetro) está no código (classes/IaTaximetro.php). Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-578-relatorios-ia.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '578', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menu' => '', 'empresas' => [], 'ajuda' => ''];
const M578_MENU = 'NAO_CONFORMIDADES_RELATORIOS_IA';
const M578_URL = '/principal/naoconformidades_relatorios_ia.php';
const M578_PERFIS = ['ADM_DA_EMPRESA', 'ADM DA EMPRESA', 'GESTORES'];
const M578_ACOES = ['pode_visualizar', 'pode_incluir', 'pode_editar', 'pode_excluir', 'pode_exportar_excel'];
$cat = new MenuCatalogoService(GreenPortalDatabase::env());

$DDL = "CREATE TABLE IF NOT EXISTS relatorio_ia (
    CODRELATORIO INT NOT NULL AUTO_INCREMENT,
    CODUSUARIO INT NOT NULL,
    CODPAI INT NULL,
    FONTE VARCHAR(40) NOT NULL DEFAULT '',
    TITULO VARCHAR(200) NOT NULL DEFAULT '',
    PEDIDO TEXT NULL,
    ENTENDI TEXT NULL,
    RECEITA MEDIUMTEXT NULL,
    SALVO TINYINT NOT NULL DEFAULT 0,
    COMPARTILHADO TINYINT NOT NULL DEFAULT 0,
    CRIADO_EM DATETIME NOT NULL,
    ATUALIZADO_EM DATETIME NULL,
    PRIMARY KEY (CODRELATORIO),
    KEY ix_relatorio_ia_usuario (CODUSUARIO, SALVO),
    KEY ix_relatorio_ia_criado (CRIADO_EM)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Relatórios com IA (migração 578)'";

// ---------------------------------------------------------------- menu (universal + replicação)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $menu = static function (string $c) use ($u): ?array { $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $c]); return $m ? array_change_key_case($m) : null; };
    $raiz = $menu('NAO_CONFORMIDADES');
    if (!$raiz) throw new RuntimeException('o universal não tem o menu NAO_CONFORMIDADES');
    $vizinho = $menu('NAO_CONFORMIDADES_CONSOLIDACAO') ?? $menu('NAO_CONFORMIDADES_ESTATISTICAS');
    $pai = $vizinho ? (int)$vizinho['codmenu_pai'] : (int)$raiz['codmenu'];
    $paiRow = $pai === (int)$raiz['codmenu'] ? $raiz : (array_change_key_case(MigracaoCrud::primeiro($u, 'menus', ['codmenu' => $pai]) ?? []) ?: $raiz);
    $atual = $menu(M578_MENU);
    $ordem = 0;
    foreach (MigracaoCrud::selecionar($u, 'menus', ['codmenu_pai' => $pai]) as $m) { $m = array_change_key_case($m); if ((string)$m['codigo'] !== M578_MENU && (int)$m['ativo'] === 1) $ordem = max($ordem, (int)$m['ordem']); }
    $ordem = $atual && (int)$atual['codmenu_pai'] === $pai ? (int)$atual['ordem'] : $ordem + 1;
    $dados = ['codmenu_pai' => $pai, 'modulo' => 'NAO_CONFORMIDADES', 'codigo' => M578_MENU, 'label' => 'Relatórios com IA', 'label_pt' => 'Relatórios com IA', 'label_en' => 'AI reports', 'label_es' => 'Informes con IA',
        'url' => M578_URL, 'nivel' => (int)($paiRow['nivel'] ?? $raiz['nivel']) + 1, 'ordem' => $ordem, 'icone' => 'bi-stars', 'ativo' => 1];
    $onde = 'pasta "' . (string)($paiRow['label_pt'] ?? 'Não Conformidades') . '", ordem ' . $ordem;
    if ($simular) $rel['menu'] = $atual ? 'já existe (codmenu ' . $atual['codmenu'] . '): será conferido em ' . $onde : 'será criado: Relatórios com IA, ' . $onde;
    else {
        $g = $cat->gravar($dados, $atual ? (int)$atual['codmenu'] : null);
        $rel['menu'] = ($atual ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . '), ' . $onde;
        foreach ($g['empresas'] ?? [] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menu_empresas'][$b] = 'falha: ' . substr((string)$r, 6); }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['menu'] = 'falha: ' . $x->getMessage(); }

// ---------------------------------------------------------------- tabela e permissões em cada empresa
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (MigracaoCrud::existe($p, 'relatorio_ia')) $e['tabela'] = 'já existe';
        elseif ($simular) $e['tabela'] = 'será criada';
        else { $p->exec($DDL); $e['tabela'] = MigracaoCrud::existe($p, 'relatorio_ia') ? 'criada' : 'falha: não criada'; if (!MigracaoCrud::existe($p, 'relatorio_ia')) $rel['ok'] = false; }

        $m = MigracaoCrud::primeiro($p, 'menus', ['codigo' => M578_MENU]);
        if (!$m) { $e['permissoes'] = $simular ? 'serão dadas depois que o menu for replicado' : 'falha: menu não replicado'; if (!$simular) $rel['ok'] = false; $rel['empresas'][$banco] = $e; continue; }
        $codmenu = (int)array_change_key_case($m)['codmenu'];
        $tabelas = [];
        foreach (['permissoes', 'perfil_menus'] as $t) { $c = array_map('strtolower', MigracaoCrud::colunas($p, $t)); if ($c) $tabelas[$t] = $c; }
        $feitos = [];
        foreach (M578_PERFIS as $codigo) {
            $s = $p->prepare('SELECT codperfil, codigo FROM perfis WHERE UPPER(codigo) = ?'); $s->execute([$codigo]); $pf = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
            if (!$pf) continue;
            $estado = [];
            foreach ($tabelas as $t => $cols) {
                $flags = []; foreach (M578_ACOES as $a) if (in_array($a, $cols, true)) $flags[$a] = 1;
                if (!$flags) continue;
                $ja = MigracaoCrud::primeiro($p, $t, ['codperfil' => (int)$pf['codperfil'], 'codmenu' => $codmenu]);
                if (!$ja) { $estado[] = "$t: incluída"; if (!$simular) MigracaoCrud::inserir($p, $t, ['codperfil' => (int)$pf['codperfil'], 'codmenu' => $codmenu] + $flags); continue; }
                $ja = array_change_key_case($ja);
                $muda = array_filter($flags, static fn($v, $c) => (int)($ja[$c] ?? 0) !== 1, ARRAY_FILTER_USE_BOTH);
                $estado[] = $muda ? "$t: alterada (" . implode(', ', array_keys($muda)) . ')' : "$t: já estava assim";
                if ($muda && !$simular) MigracaoCrud::atualizar($p, $t, ['codperfil' => (int)$pf['codperfil'], 'codmenu' => $codmenu], $muda);
            }
            $feitos[(string)$pf['codigo']] = implode('; ', $estado);
        }
        $e['permissoes'] = $feitos ?: 'nenhum dos perfis ADM DA EMPRESA / GESTORES existe nesta empresa (só o ADMINISTRADOR verá)';
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- ajuda
$TIT = ['pt' => 'Relatórios com IA', 'en' => 'AI reports', 'es' => 'Informes con IA'];
$H = [
    'pt' => '<p>Escreva em palavras o relatório ou gráfico que você quer ver sobre as Não Conformidades (ex.: "quantas ocorrências por área em 2026, em barras", "ocorrências não finalizadas por responsável", "evolução mensal nos últimos 12 meses", "pizza por origem da ocorrência") e clique em <b>Gerar</b> (ou Ctrl+Enter). Enquanto a IA trabalha, a tela fica bloqueada.</p>'
        . '<p>A IA só entende o pedido: quem busca os dados é o sistema, nas mesmas listas das telas (Lista geral, Estatísticas, Ocorrências por fornecedor e por cliente, Relatório de pendências) e com o mesmo acesso que você tem nelas. Quem não tem "visualizar total" vê só as ocorrências em que está envolvido.</p>'
        . '<p>Confira o resultado em <b>Entendi</b> e nas etiquetas logo abaixo (lista usada, agrupamento, valor e filtros). Para mudar, escreva o ajuste ("só a unidade Itupeva", "em pizza", "por mês") e clique em <b>Ajustar</b>; <b>Novo</b> começa outro relatório.</p>'
        . '<p>Na barra do resultado: <b>Salvar</b> guarda em <b>Meus relatórios</b> (com a opção de compartilhar: cada pessoa vê os dados do próprio acesso), <b>Excel</b> baixa a tabela e <b>Atualizar</b> refaz com os dados de agora. Abrir um relatório salvo não usa a IA. Em Meus relatórios, dois cliques abrem o relatório e a lixeira tira um relatório seu da lista.</p>'
        . '<p>Limite: 40 pedidos à IA por pessoa por dia; o consumo aparece em Administração › Consumo de IA (Relatórios com IA).</p>',
    'en' => '<p>Write in words the report or chart you want about Nonconformities (e.g. "how many occurrences per area in 2026, as bars", "unfinished occurrences per responsible", "monthly occurrences over the last 12 months", "pie by occurrence origin") and click <b>Generate</b> (or Ctrl+Enter). The screen is locked while AI works.</p>'
        . '<p>AI only understands the request: the system fetches the data, from the same lists as the screens (General list, Statistics, Occurrences by supplier and by customer, Pending items report) and with the same access you have there. Without "view all", you see only the occurrences you are involved in.</p>'
        . '<p>Check the result in <b>Understood</b> and in the tags below it (list used, grouping, value and filters). To change it, write the adjustment ("only one unit", "as a pie", "per month") and click <b>Adjust</b>; <b>New</b> starts another report.</p>'
        . '<p>On the result bar: <b>Save</b> keeps it in <b>My reports</b> (optionally shared: each person sees data from their own access), <b>Excel</b> downloads the table and <b>Refresh</b> rebuilds it with current data. Opening a saved report does not use AI. In My reports, double-click opens a report and the bin removes one of yours from the list.</p>'
        . '<p>Limit: 40 AI requests per person per day; usage appears in Administration › AI usage (AI reports).</p>',
    'es' => '<p>Escriba en palabras el informe o gráfico que quiere sobre las No Conformidades (ej.: "cuántas ocurrencias por área en 2026, en barras", "ocurrencias no finalizadas por responsable", "evolución mensual en los últimos 12 meses", "torta por origen de la ocurrencia") y haga clic en <b>Generar</b> (o Ctrl+Enter). Mientras la IA trabaja, la pantalla queda bloqueada.</p>'
        . '<p>La IA solo entiende el pedido: los datos los busca el sistema, en las mismas listas de las pantallas (Lista general, Estadísticas, Ocurrencias por proveedor y por cliente, Informe de pendientes) y con el mismo acceso que usted tiene en ellas. Sin "visualizar total", ve solo las ocurrencias en las que participa.</p>'
        . '<p>Confirme el resultado en <b>Entendí</b> y en las etiquetas debajo (lista usada, agrupamiento, valor y filtros). Para cambiar, escriba el ajuste ("solo una unidad", "en torta", "por mes") y haga clic en <b>Ajustar</b>; <b>Nuevo</b> empieza otro informe.</p>'
        . '<p>En la barra del resultado: <b>Guardar</b> lo deja en <b>Mis informes</b> (con opción de compartir: cada persona ve los datos de su propio acceso), <b>Excel</b> descarga la tabla y <b>Actualizar</b> lo rehace con los datos actuales. Abrir un informe guardado no usa la IA. En Mis informes, doble clic abre un informe y la papelera quita uno suyo de la lista.</p>'
        . '<p>Límite: 40 pedidos a la IA por persona por día; el consumo aparece en Administración › Consumo de IA (Informes con IA).</p>',
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'naoconformidades_relatorios_ia';
    $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    $d = [];
    foreach (['pt', 'en', 'es'] as $lg) { $d['titulo_' . $lg] = $TIT[$lg]; $d['texto_' . $lg] = '<!-- ajuda-578 -->' . $H[$lg] . '<!-- /ajuda-578 -->'; }
    if (!$x) { $rel['ajuda'] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); }
    else {
        $muda = array_filter($d, static fn($v, $k) => (string)($x[$k] ?? '') !== $v, ARRAY_FILTER_USE_BOTH);
        $rel['ajuda'] = $muda ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada';
        if ($muda && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $muda);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda'] = 'falha: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
