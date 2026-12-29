<?php
declare(strict_types=1);

/*
 * Migração 562 (28/12/2026) — Não Conformidades › "Relatório de pendencias" (o mesmo do legado, decisão do usuário).
 * O legado montava a tabela pendencias_planodeacao por um processo agendado (pendencias.php), que apagava e refazia tudo e ainda
 * regravava a etapa das NCs. Aqui é uma consulta AO VIVO (medida em 28/12: ~0,3 s por pedido na Crown), sem processo e sem
 * alterar dados. Mesmos grupos do legado:
 *   Não Conformidade  — ações do plano (pela causa ou direto pela ocorrência) das NCs não finalizadas;
 *                       NC sem ação nas etapas Com o gestor, Em Analise da Causa Raiz, Recusado pelo Gestor, Recusado pela
 *                       Avaliacao da Eficacia e Avaliação da Eficacia; NC em Plano de Ação (tipos 1,2,3,5,6) sem causa ou com
 *                       causa sem ação. Como no legado, saem as linhas em Plano de Ação / Avaliação da Eficácia sem ação e sem
 *                       responsável, e as linhas sem unidade.
 *   Requisitos Legais — planodeacao com status < 100 (Origem = situação; Requisito Legal = código da lei).
 *   Licenças          — li_planodeacao com status < 100 (Origem = condicionante).
 *   Medição e Monitoramento — mm_planodeacao com status < 100 (Origem = equipamento).
 * Em cada empresa com Não Conformidades:
 *   vw_nc_relatorio_pendencias         — todas as linhas (ADMINISTRADOR e ADM DA EMPRESA);
 *   vw_nc_relatorio_pendencias_acesso  — mesma coisa + CODUSUARIO_ACESSO (usuariosxunidades), para os outros perfis, que veem só
 *                                        as unidades a que têm acesso (mesma regra da migração 316).
 * Universal: menu NAO_CONFORMIDADES_RELATORIO_PENDENCIAS logo depois de "Lista geral de ocorrências", replicado nas empresas;
 * permissão inicial = os mesmos perfis que veem a Lista geral (só visualizar e exportar). Ajuda PT/EN/ES.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-562-nc-relatorio-pendencias.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '562', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menu' => null, 'empresas' => []];
const MENU_562 = 'NAO_CONFORMIDADES_RELATORIO_PENDENCIAS';
const MENU_LISTA_562 = 'NAO_CONFORMIDADES_LISTA_OCORRENCIAS';

/** Texto com o mesmo conjunto de caracteres em todas as partes da consulta (evita "Illegal mix of collations" no UNION). */
function t562(string $x): string { return "(CONVERT($x USING utf8mb4) COLLATE utf8mb4_0900_ai_ci)"; }

$cat = new MenuCatalogoService(GreenPortalDatabase::env());

// ---------------------------------------------------------------- menu (universal → empresas)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $lista = MigracaoCrud::primeiro($u, 'menus', ['codigo' => MENU_LISTA_562]);
    if (!$lista) throw new RuntimeException('o universal não tem o menu ' . MENU_LISTA_562);
    $lista = array_change_key_case($lista);
    $dados = ['codmenu_pai' => (int)$lista['codmenu_pai'], 'modulo' => 'NAO_CONFORMIDADES', 'codigo' => MENU_562,
        'label' => 'Relatório de pendencias', 'label_pt' => 'Relatório de pendencias', 'label_en' => 'Pending items report', 'label_es' => 'Informe de pendientes',
        'url' => '/principal/naoconformidades_relatoriopendencias.php', 'nivel' => (int)$lista['nivel'], 'ordem' => (int)$lista['ordem'] + 1, 'icone' => 'bi-list-check', 'ativo' => 1];
    $atual = MigracaoCrud::primeiro($u, 'menus', ['codigo' => MENU_562]);
    if ($simular) $rel['menu'] = $atual ? 'já existe (codmenu ' . $atual['codmenu'] . ')' : 'será criado: Relatório de pendencias (depois de Lista geral de ocorrências)';
    else {
        $g = $cat->gravar($dados, $atual ? (int)$atual['codmenu'] : null);
        $rel['menu'] = ($atual ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . ')';
        foreach ($g['empresas'] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menu_empresas'][$b] = 'falha: ' . substr((string)$r, 6); }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['menu'] = 'falha: ' . $x->getMessage(); }

// ---------------------------------------------------------------- views e permissões (cada empresa)
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ?', [strtolower($t)])[0]['n'] > 0;
        $cols = static function (string $t, array $c, ?string $schema = null) use ($q): bool {
            foreach ($c as $x) if (!(int)$q('SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = COALESCE(?, DATABASE()) AND LOWER(TABLE_NAME) = ? AND LOWER(COLUMN_NAME) = ?', [$schema, strtolower($t), strtolower($x)])[0]['n']) return false;
            return true;
        };
        if (!$existe('nc_indicacao_ocorrencia') || !$existe('nc_planodeacao') || !$existe('unidades') || !$existe('usuarios')) { $rel['empresas'][$banco] = 'sem Não Conformidades: ignorada'; continue; }

        $temFn = (int)$q("SELECT COUNT(*) n FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'fn_nc_etapa'")[0]['n'] > 0;
        $etapa = t562($temFn ? '`fn_nc_etapa`(o.ETAPA)' : 'o.ETAPA');
        $temCausas = $existe('nc_causas') && $cols('nc_causas', ['CODCAUSA', 'CODOCORRENCIA']);
        $temCf = $existe('nc_classificacao_fornecedor'); $temTp = $existe('nc_tipoocorrencia'); $temOa = $existe('nc_origemacao');
        $classif = 'IF(o.CODTIPONAOCONFORMIDADE = 1, ' . ($temCf ? 'cf.dscclassificacao' : 'NULL') . ', ' . ($temTp ? 'tp.DSCTIPOOCORRENCIA' : 'NULL') . ')';
        $nr = "CAST(SUBSTRING_INDEX(o.NRANO, '/', -1) AS UNSIGNED) * 1000000000000 + CAST(SUBSTRING_INDEX(o.NRANO, '/', 1) AS UNSIGNED) * 1000000";
        // ocorrência + pessoas (emitente, responsável pela causa raiz, gestor) e as unidades delas
        $joinsNc = ' LEFT JOIN unidades un ON un.CODUNIDADE = o.codunidade'
            . ($temOa ? ' LEFT JOIN nc_origemacao oa ON oa.CODORIGEMACAO = o.CODORIGEMACAO' : '')
            . ' LEFT JOIN usuarios u1 ON u1.codusuario = o.CODUSUARIO_EMISSOR LEFT JOIN unidades un1 ON un1.CODUNIDADE = u1.codunidade'
            . ' LEFT JOIN usuarios u2 ON u2.codusuario = o.CODUSUARIO_RESPONSAVEL LEFT JOIN unidades un2 ON un2.CODUNIDADE = u2.codunidade'
            . ' LEFT JOIN usuarios u3 ON u3.codusuario = o.CODUSUARIO_GESTOR LEFT JOIN unidades un3 ON un3.CODUNIDADE = u3.codunidade'
            . ($temCf ? ' LEFT JOIN nc_classificacao_fornecedor cf ON cf.codclassificacao = o.CODTIPOOCORRENCIA' : '')
            . ($temTp ? ' LEFT JOIN nc_tipoocorrencia tp ON tp.CODTIPOOCORRENCIA = o.CODTIPOOCORRENCIA' : '');
        $colsNc = static fn(string $chave, string $acao, string $nome, string $unNome, string $di, string $df, string $rec, string $st, string $cpa, string $dias, string $ordem, string $zero): string =>
            "SELECT " . t562($chave) . " AS CHAVE, o.codunidade AS CODUNIDADE, " . t562('un.DSCUNIDADE') . " AS DSCUNIDADE, " . t562("'Não Conformidade'") . " AS TIPO, "
            . t562('o.NRANO') . ' AS NRANO, ' . t562("''") . ' AS CODIGO, ' . t562('o.IDENTIFICACAO') . " AS IDENTIFICACAO, $etapa AS ETAPA, "
            . t562($temOa ? 'oa.DSCORIGEMACAO' : 'NULL') . " AS DSCEQUIPAMENTO, $acao AS ACAO, $nome AS NOME, $unNome AS UNIDADENOME, "
            . t562('u1.nome') . ' AS EMITENTE, ' . t562('un1.DSCUNIDADE') . ' AS UNIDADEEMITENTE, ' . t562('u2.nome') . ' AS RESPONSAVEL, ' . t562('un2.DSCUNIDADE') . ' AS UNIDADERESPONSAVEL, '
            . t562('u3.nome') . ' AS GESTOR, ' . t562('un3.DSCUNIDADE') . " AS UNIDADEGESTOR, $di AS DATAINICIAL, $df AS DATAFINAL, $rec AS RECURSOS, $st AS STATUS, $dias AS QTDDIAS, "
            . 'DATE(o.data_de_envia_analise_eficacia) AS DATA_DE_ENVIA_ANALISE_EFICACIA, ' . t562($classif) . " AS CLASSIFICACAO, o.CODOCORRENCIA AS CODOCORRENCIA, $cpa AS CODPLANOACAO, $ordem AS ORDEM, $zero AS DATAFINAL_ZERO";
        $semAcaoSemResp = "NOT (($etapa LIKE 'Plano de A%' OR $etapa LIKE '%da Eficacia%') AND COALESCE(TRIM(@ACAO@), '') = '' AND COALESCE(TRIM(u2.nome), '') = '')";
        $comUnidade = "COALESCE(TRIM(un.DSCUNIDADE), '') <> ''";

        $partes = []; $grupos = [];
        // 1) NC: ações do plano (pela causa e direto pela ocorrência; a mesma ação/ocorrência entra uma vez)
        $pares = 'SELECT CODPLANOACAO, CODOCORRENCIA FROM nc_planodeacao WHERE CODOCORRENCIA IS NOT NULL';
        if ($temCausas) $pares = 'SELECT pa0.CODPLANOACAO, c0.CODOCORRENCIA FROM nc_planodeacao pa0 JOIN nc_causas c0 ON c0.CODCAUSA = pa0.CODCAUSA WHERE c0.CODOCORRENCIA IS NOT NULL UNION ' . $pares;
        $partes[] = $colsNc("CONCAT('NCA-', pa.CODPLANOACAO, '-', o.CODOCORRENCIA)", t562('pa.ACAO'), t562('u4.nome'), t562('un4.DSCUNIDADE'), 'DATE(pa.DATAINICIAL)', 'DATE(pa.DATAFINAL)',
                t562('pa.RECURSOS'), 'pa.STATUS', 'pa.CODPLANOACAO', 'DATEDIFF(pa.DATAFINAL, CURDATE())', "$nr + MOD(pa.CODPLANOACAO, 1000000)", "IF(CAST(pa.DATAFINAL AS CHAR) LIKE '0000%', 1, 0)")
            . " FROM ($pares) k JOIN nc_planodeacao pa ON pa.CODPLANOACAO = k.CODPLANOACAO JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = k.CODOCORRENCIA$joinsNc"
            . ' LEFT JOIN usuarios u4 ON u4.codusuario = pa.CODUSUARIO LEFT JOIN unidades un4 ON un4.CODUNIDADE = u4.codunidade'
            . " WHERE o.ETAPA IS NOT NULL AND $etapa <> 'Finalizado' AND $comUnidade AND " . str_replace('@ACAO@', 'pa.ACAO', $semAcaoSemResp);
        $grupos[] = 'NC: ações do plano';
        // 2) NC sem ação: etapas do legado; em Plano de Ação (tipos 1,2,3,5,6) quando não tem causa ou tem causa sem ação
        $planoSemAcao = $temCausas
            ? "(NOT EXISTS (SELECT 1 FROM nc_causas c1 WHERE c1.CODOCORRENCIA = o.CODOCORRENCIA) OR EXISTS (SELECT 1 FROM nc_causas c2 WHERE c2.CODOCORRENCIA = o.CODOCORRENCIA AND NOT EXISTS (SELECT 1 FROM nc_planodeacao p2 WHERE p2.CODCAUSA = c2.CODCAUSA)))"
            : '1 = 1';
        $partes[] = $colsNc("CONCAT('NCO-', o.CODOCORRENCIA)", t562("''"), t562("''"), t562("''"), 'NULL', 'NULL', t562("''"), '0', 'NULL', '0', $nr, '0')
            . " FROM nc_indicacao_ocorrencia o$joinsNc WHERE $comUnidade AND (($etapa IN ('Com o gestor', 'Em Analise da Causa Raiz', 'Recusado pelo Gestor', 'Recusado pela Avaliacao da Eficacia', 'Avaliação da Eficacia'))"
            . " OR ($etapa LIKE 'Plano de A%' AND o.CODTIPONAOCONFORMIDADE IN (1, 2, 3, 5, 6) AND $planoSemAcao)) AND " . str_replace('@ACAO@', "''", $semAcaoSemResp);
        $grupos[] = 'NC: sem ação';
        // linha dos outros módulos (sem NC): emitente, responsável e gestor vazios, como no legado
        $outro = static fn(string $chave, string $un, string $tipo, string $codigo, string $origem, string $al, string $codun): string =>
            "SELECT " . t562($chave) . " AS CHAVE, $codun AS CODUNIDADE, " . t562("$un.DSCUNIDADE") . ' AS DSCUNIDADE, ' . t562("'$tipo'") . ' AS TIPO, ' . t562("''") . " AS NRANO, $codigo AS CODIGO, " . t562("''") . ' AS IDENTIFICACAO, ' . t562("''") . " AS ETAPA, "
            . t562($origem) . ' AS DSCEQUIPAMENTO, ' . t562("$al.acao") . ' AS ACAO, ' . t562('ux.nome') . ' AS NOME, ' . t562('unx.DSCUNIDADE') . ' AS UNIDADENOME, '
            . t562("''") . ' AS EMITENTE, ' . t562("''") . ' AS UNIDADEEMITENTE, ' . t562("''") . ' AS RESPONSAVEL, ' . t562("''") . ' AS UNIDADERESPONSAVEL, ' . t562("''") . ' AS GESTOR, ' . t562("''") . ' AS UNIDADEGESTOR, '
            . "DATE($al.datainicial) AS DATAINICIAL, DATE($al.datafinal) AS DATAFINAL, " . t562("$al.recursos") . " AS RECURSOS, $al.status AS STATUS, DATEDIFF($al.datafinal, CURDATE()) AS QTDDIAS, NULL AS DATA_DE_ENVIA_ANALISE_EFICACIA, "
            . t562("''") . " AS CLASSIFICACAO, NULL AS CODOCORRENCIA, $al.codplanoacao AS CODPLANOACAO, MOD($al.codplanoacao, 1000000) AS ORDEM, IF(CAST($al.datafinal AS CHAR) LIKE '0000%', 1, 0) AS DATAFINAL_ZERO";
        $usr = static fn(string $al): string => " LEFT JOIN usuarios ux ON ux.codusuario = $al.codusuario LEFT JOIN unidades unx ON unx.CODUNIDADE = ux.codunidade";
        // 3) Requisitos Legais
        if ($existe('planodeacao') && $existe('legislacaoxsituacao') && $cols('planodeacao', ['codplanoacao', 'codsituacao', 'acao', 'codusuario', 'datainicial', 'datafinal', 'recursos', 'status'])) {
            $temLei = $cols('legislacao', ['CODLEGISLACAO', 'CODIGO'], 'glegislacao_dbp');
            $partes[] = $outro("CONCAT('RL-', pl.codplanoacao)", 'unr', 'Requisitos Legais', $temLei ? t562('lg.CODIGO') : t562("''"), 'ls.dscsituacao', 'pl', 'ls.codunidade')
                . ' FROM planodeacao pl LEFT JOIN legislacaoxsituacao ls ON ls.CODSITUACAO = pl.codsituacao'
                . ($temLei ? ' LEFT JOIN glegislacao_dbp.legislacao lg ON lg.CODLEGISLACAO = ls.CODLEGISLACAO' : '')
                . ' LEFT JOIN unidades unr ON unr.CODUNIDADE = ls.codunidade' . $usr('pl') . " WHERE pl.status < 100 AND COALESCE(TRIM(unr.DSCUNIDADE), '') <> ''";
            $grupos[] = 'Requisitos Legais' . ($temLei ? '' : ' (sem o código da lei: glegislacao_dbp.legislacao não encontrada)');
        }
        // 4) Licenças
        if ($existe('li_planodeacao') && $existe('li_condicionantes') && $existe('li_licencas')) {
            $partes[] = $outro("CONCAT('LI-', lp.CODPLANOACAO)", 'unl', 'Licenças', t562("''"), 'lc.DSCCONDICIONANTE', 'lp', 'll.codunidade')
                . ' FROM li_planodeacao lp LEFT JOIN li_condicionantes lc ON lc.CODCONDICIONANTE = lp.CODCONDICIONANTE LEFT JOIN li_licencas ll ON ll.CODLICENCA = lc.CODLICENCA'
                . ' LEFT JOIN unidades unl ON unl.CODUNIDADE = ll.codunidade' . $usr('lp') . " WHERE lp.STATUS < 100 AND COALESCE(TRIM(unl.DSCUNIDADE), '') <> ''";
            $grupos[] = 'Licenças';
        }
        // 5) Medição e Monitoramento
        if ($existe('mm_planodeacao') && $existe('mm_monitoramento') && $existe('mm_equipamento')) {
            $partes[] = $outro("CONCAT('MM-', mp.codplanoacao)", 'unm', 'Medição e Monitoramento', t562("''"), 'eq.DSCEQUIPAMENTO', 'mp', 'eq.codunidade')
                . ' FROM mm_planodeacao mp LEFT JOIN mm_monitoramento mo ON mo.CODMONITORAMENTO = mp.codmonitoramento LEFT JOIN mm_equipamento eq ON eq.CODEQUIPAMENTO = mo.CODEQUIPAMENTO'
                . ' LEFT JOIN unidades unm ON unm.CODUNIDADE = eq.codunidade' . $usr('mp') . " WHERE mp.status < 100 AND COALESCE(TRIM(unm.DSCUNIDADE), '') <> ''";
            $grupos[] = 'Medição e Monitoramento';
        }
        $e['grupos'] = $grupos;
        // Cores do legado: data final 00/00/0000 = vermelho; status 100 ou mais de 30 dias = verde; 0 a 30 dias = amarelo; vencida = vermelho
        $situacao = "CASE WHEN x.DATAFINAL_ZERO = 1 THEN 'VENCIDO' WHEN x.STATUS >= 100 THEN 'OK' WHEN x.QTDDIAS > 30 THEN 'OK' WHEN COALESCE(x.QTDDIAS, 0) >= 0 THEN 'ATENCAO' ELSE 'VENCIDO' END";
        $saida = ['CHAVE', 'CODUNIDADE', 'DSCUNIDADE', 'TIPO', 'NRANO', 'CODIGO', 'IDENTIFICACAO', 'ETAPA', 'DSCEQUIPAMENTO', 'ACAO', 'NOME', 'UNIDADENOME', 'EMITENTE', 'UNIDADEEMITENTE',
            'RESPONSAVEL', 'UNIDADERESPONSAVEL', 'GESTOR', 'UNIDADEGESTOR', 'DATAINICIAL', 'DATAFINAL', 'RECURSOS', 'STATUS', 'QTDDIAS', 'DATA_DE_ENVIA_ANALISE_EFICACIA', 'CLASSIFICACAO',
            'CODOCORRENCIA', 'CODPLANOACAO', 'ORDEM'];
        $view = 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias` AS SELECT ' . implode(', ', array_map(static fn($c) => "x.`$c` AS `$c`", $saida))
            . ', ' . t562($situacao) . ' AS `SITUACAO_PRAZO` FROM (' . implode(' UNION ALL ', $partes) . ') x';
        $viewAcesso = 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_acesso` AS SELECT v.*, a.codusuario AS `CODUSUARIO_ACESSO` FROM `vw_nc_relatorio_pendencias` v'
            . ' JOIN (SELECT DISTINCT codusuario, codunidade FROM usuariosxunidades) a ON a.codunidade = v.CODUNIDADE';
        if (!$existe('usuariosxunidades')) $viewAcesso = 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_acesso` AS SELECT v.*, CAST(NULL AS SIGNED) AS `CODUSUARIO_ACESSO` FROM `vw_nc_relatorio_pendencias` v WHERE 1 = 0';

        if ($simular) {
            // confere a consulta sem criar nada: conta pelo SELECT da view
            $t = hrtime(true);
            $sel = substr($view, strpos($view, ' AS SELECT ') + 4);
            $e['por_modulo'] = array_map(static fn($r) => $r['TIPO'] . ' (' . $r['n'] . ')', $q("SELECT TIPO, COUNT(*) n FROM ($sel) z GROUP BY TIPO ORDER BY TIPO"));
            $e['consulta_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $e['views'] = 'serão criadas';
        } else {
            $p->exec($view);
            $p->exec($viewAcesso);
            $t = hrtime(true); $e['por_modulo'] = array_map(static fn($r) => $r['TIPO'] . ' (' . $r['n'] . ')', $q('SELECT TIPO, COUNT(*) n FROM vw_nc_relatorio_pendencias GROUP BY TIPO ORDER BY TIPO')); $e['contagem_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $t = hrtime(true); $q('SELECT * FROM vw_nc_relatorio_pendencias ORDER BY ORDEM DESC LIMIT 25'); $e['pagina_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $e['cores'] = array_map(static fn($r) => $r['SITUACAO_PRAZO'] . ' (' . $r['n'] . ')', $q('SELECT SITUACAO_PRAZO, COUNT(*) n FROM vw_nc_relatorio_pendencias GROUP BY SITUACAO_PRAZO'));
            $um = $q('SELECT CODUSUARIO_ACESSO u, COUNT(*) n FROM vw_nc_relatorio_pendencias_acesso GROUP BY CODUSUARIO_ACESSO ORDER BY n DESC LIMIT 1');
            if ($um) { $t = hrtime(true); $q('SELECT * FROM vw_nc_relatorio_pendencias_acesso WHERE CODUSUARIO_ACESSO = ? ORDER BY ORDEM DESC LIMIT 25', [(int)$um[0]['u']]); $e['pagina_usuario_restrito_ms'] = (int)round((hrtime(true) - $t) / 1e6); $e['linhas_usuario_restrito'] = (int)$um[0]['n']; }
            $e['views'] = 'criadas';
        }

        // permissões: os perfis que veem a Lista geral passam a ver o relatório (visualizar e exportar; nada de incluir/editar/excluir)
        $ml = MigracaoCrud::primeiro($p, 'menus', ['codigo' => MENU_LISTA_562]);
        $mr = MigracaoCrud::primeiro($p, 'menus', ['codigo' => MENU_562]);
        if (!$ml) $e['permissoes'] = 'empresa sem o menu Lista geral: nenhuma permissão dada';
        elseif (!$mr && !$simular) { $e['permissoes'] = 'falha: menu do relatório não foi replicado'; $rel['ok'] = false; }
        else {
            $colsPerm = MigracaoCrud::colunas($p, 'permissoes');
            $feitas = [];
            foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codmenu' => (int)$ml['codmenu']]) as $pe) {
                $pe = array_change_key_case($pe);
                if ((int)($pe['pode_visualizar'] ?? 0) !== 1) continue;
                $perfil = (string)(MigracaoCrud::primeiro($p, 'perfis', ['codperfil' => (int)$pe['codperfil']])['codigo'] ?? $pe['codperfil']);
                if ($mr && MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pe['codperfil'], 'codmenu' => (int)$mr['codmenu']])) { $feitas[] = $perfil . ' (já tinha)'; continue; }
                $nova = ['codperfil' => (int)$pe['codperfil'], 'codmenu' => $mr ? (int)$mr['codmenu'] : 0];
                foreach ($colsPerm as $c) if (str_starts_with(strtolower($c), 'pode_')) $nova[strtolower($c)] = 0;
                $nova['pode_visualizar'] = 1;
                if (in_array('pode_exportar_excel', array_map('strtolower', $colsPerm), true)) $nova['pode_exportar_excel'] = (int)($pe['pode_exportar_excel'] ?? 1);
                if (!$simular) MigracaoCrud::inserir($p, 'permissoes', $nova);
                $feitas[] = $perfil;
            }
            $e['permissoes'] = ($simular ? 'serão dadas a: ' : 'dadas a: ') . implode(', ', $feitas);
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- ajuda (universal)
$TIT = ['pt' => 'Relatório de pendencias', 'en' => 'Pending items report', 'es' => 'Informe de pendientes'];
$H = [
    'pt' => '<p>Mostra tudo o que ainda está pendente, como no sistema anterior: as <b>ações do plano</b> das não conformidades que não estão finalizadas, as <b>NCs ainda sem ação</b> (com o gestor, em análise da causa raiz, recusadas, em avaliação da eficácia ou em plano de ação sem ação cadastrada) e as ações abertas (status menor que 100) de <b>Requisitos Legais</b>, <b>Licenças</b> e <b>Medição e Monitoramento</b>.</p>'
        . '<p>Os dados são sempre os atuais (não há mais "Data da ultima atualização"). O administrador e o adm da empresa veem todas as unidades; os outros perfis veem só as unidades a que têm acesso.</p>'
        . '<h6>Cores</h6><ul><li><b>Verde</b>: data final acima de 30 dias ou Status=100%</li><li><b>Amarelo</b>: data final entre 0(zero) e 30 dias</li><li><b>Vermelho</b>: data final vencida</li></ul>'
        . '<p>A coluna <b>Origem</b> muda conforme o módulo: em NC é a origem da ocorrência; em Requisitos Legais, a situação; em Licenças, a condicionante; em Medição e Monitoramento, o equipamento. <b>QTDDIAS</b> é a quantidade de dias até a data final (negativo = vencida).</p>'
        . '<p>Dê dois cliques numa linha de NC para abrir a ocorrência. Filtre pelas colunas e use o botão de exportar para gerar o Excel.</p>',
    'en' => '<p>Shows everything still pending, as in the previous system: the <b>action plan items</b> of nonconformities that are not finished, the <b>NCs still without an action</b> (with the manager, in root cause analysis, refused, in effectiveness evaluation or in action plan with no action registered) and the open actions (status below 100) of <b>Legal Requirements</b>, <b>Licenses</b> and <b>Measurement and Monitoring</b>.</p>'
        . '<p>The data is always current (there is no "last update date" anymore). The administrator and the company administrator see all units; other profiles see only the units they have access to.</p>'
        . '<h6>Colors</h6><ul><li><b>Green</b>: final date more than 30 days away or Status=100%</li><li><b>Yellow</b>: final date between 0 (zero) and 30 days</li><li><b>Red</b>: final date overdue</li></ul>'
        . '<p>The <b>Origin</b> column depends on the module: for NC it is the occurrence origin; for Legal Requirements, the status; for Licenses, the condition; for Measurement and Monitoring, the equipment. <b>QTDDIAS</b> is the number of days until the final date (negative = overdue).</p>'
        . '<p>Double-click an NC row to open the occurrence. Filter by the columns and use the export button to generate the Excel file.</p>',
    'es' => '<p>Muestra todo lo que todavía está pendiente, como en el sistema anterior: las <b>acciones del plan</b> de las no conformidades no finalizadas, las <b>NC todavía sin acción</b> (con el gestor, en análisis de la causa raíz, rechazadas, en evaluación de la eficacia o en plan de acción sin acción registrada) y las acciones abiertas (estado menor que 100) de <b>Requisitos Legales</b>, <b>Licencias</b> y <b>Medición y Monitoreo</b>.</p>'
        . '<p>Los datos son siempre los actuales (ya no hay "fecha de la última actualización"). El administrador y el adm de la empresa ven todas las unidades; los demás perfiles ven solo las unidades a las que tienen acceso.</p>'
        . '<h6>Colores</h6><ul><li><b>Verde</b>: fecha final a más de 30 días o Status=100%</li><li><b>Amarillo</b>: fecha final entre 0 (cero) y 30 días</li><li><b>Rojo</b>: fecha final vencida</li></ul>'
        . '<p>La columna <b>Origen</b> cambia según el módulo: en NC es el origen de la ocurrencia; en Requisitos Legales, la situación; en Licencias, la condicionante; en Medición y Monitoreo, el equipo. <b>QTDDIAS</b> es la cantidad de días hasta la fecha final (negativo = vencida).</p>'
        . '<p>Haga doble clic en una fila de NC para abrir la ocurrencia. Filtre por las columnas y use el botón de exportar para generar el Excel.</p>',
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'naoconformidades_relatoriopendencias';
    $x = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
    $d = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        if ((string)($x['texto_' . $lg] ?? '') !== $H[$lg]) $d['texto_' . $lg] = $H[$lg];
        if ((string)($x['titulo_' . $lg] ?? '') !== $TIT[$lg]) $d['titulo_' . $lg] = $TIT[$lg];
    }
    if (!$x) { $rel['ajuda'] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); }
    else { $rel['ajuda'] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada'; if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d + ['ativo' => 1]); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda'] = 'falha: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
