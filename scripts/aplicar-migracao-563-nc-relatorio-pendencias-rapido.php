<?php
declare(strict_types=1);

/*
 * Migração 563 (28/12/2026) — Relatório de pendencias mais rápido. Na aplicação da 562 a Crown ficou em ~1 s para contar e ~1 s
 * para a página (o limite combinado era 0,5 s). Causas: a etapa era corrigida por fn_nc_etapa em cada linha DENTRO dos filtros
 * (centenas de milhares de chamadas) e as ações eram juntadas por uma lista de pares de 84 mil linhas. Agora os filtros usam a
 * etapa gravada (mesmas regras do legado, com LIKE para as grafias com acento quebrado) e a função só corrige o texto mostrado; as
 * ações partem das NCs não finalizadas. Índice em usuarios.codusuario, se faltar.
 * Segurança: a nova consulta é criada primeiro como vw_nc_relatorio_pendencias_novo; só substitui a atual se der o MESMO total
 * por módulo e for mais rápida (senão fica a atual e o relatório mostra a diferença). Na Crown, compara também com a tabela do
 * legado (green_crown.pendencias_planodeacao) — só leitura.
 * Uso: php scripts\aplicar-migracao-563-nc-relatorio-pendencias-rapido.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '563', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

function t562(string $x): string { return "(CONVERT($x USING utf8mb4) COLLATE utf8mb4_0900_ai_ci)"; }

$cat = new MenuCatalogoService(GreenPortalDatabase::env());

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
        $etapa = t562($temFn ? '`fn_nc_etapa`(o.ETAPA)' : "CASE WHEN o.ETAPA LIKE 'Plano de A%' THEN 'Plano de Ação' WHEN o.ETAPA LIKE 'Avalia%' THEN 'Avaliação da Eficacia' WHEN o.ETAPA LIKE 'Em cria%' THEN 'Em criação' ELSE o.ETAPA END");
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
        $semAcaoSemResp = "NOT ((o.ETAPA LIKE 'Plano de A%' OR o.ETAPA LIKE '%da Efic%') AND COALESCE(TRIM(@ACAO@), '') = '' AND COALESCE(TRIM(u2.nome), '') = '')";
        $comUnidade = "COALESCE(TRIM(un.DSCUNIDADE), '') <> ''";

        $partes = []; $grupos = [];
        // 1) NC: ações do plano — pela causa, e direto pela ocorrência quando a causa não leva à mesma NC (a mesma ação/NC entra uma vez)
        $selAcao = static fn(string $suf): string => $colsNc("CONCAT('NCA-', pa.CODPLANOACAO, '-', o.CODOCORRENCIA)", t562('pa.ACAO'), t562('u4.nome'), t562('un4.DSCUNIDADE'), 'DATE(pa.DATAINICIAL)', 'DATE(pa.DATAFINAL)',
                t562('pa.RECURSOS'), 'pa.STATUS', 'pa.CODPLANOACAO', 'DATEDIFF(pa.DATAFINAL, CURDATE())', "$nr + MOD(pa.CODPLANOACAO, 1000000)", "IF(CAST(pa.DATAFINAL AS CHAR) LIKE '0000%', 1, 0)")
            . $suf . $joinsNc . ' LEFT JOIN usuarios u4 ON u4.codusuario = pa.CODUSUARIO LEFT JOIN unidades un4 ON un4.CODUNIDADE = u4.codunidade'
            . " WHERE o.ETAPA IS NOT NULL AND o.ETAPA <> 'Finalizado' AND $comUnidade AND " . str_replace('@ACAO@', 'pa.ACAO', $semAcaoSemResp);
        if ($temCausas) $partes[] = $selAcao(' FROM nc_indicacao_ocorrencia o JOIN nc_causas cz ON cz.CODOCORRENCIA = o.CODOCORRENCIA JOIN nc_planodeacao pa ON pa.CODCAUSA = cz.CODCAUSA');
        $partes[] = $selAcao(' FROM nc_indicacao_ocorrencia o JOIN nc_planodeacao pa ON pa.CODOCORRENCIA = o.CODOCORRENCIA' . ($temCausas ? ' LEFT JOIN nc_causas cy ON cy.CODCAUSA = pa.CODCAUSA' : ''))
            . ($temCausas ? ' AND (cy.CODOCORRENCIA IS NULL OR cy.CODOCORRENCIA <> pa.CODOCORRENCIA)' : '');
        $grupos[] = 'NC: ações do plano';
        // 2) NC sem ação: etapas do legado; em Plano de Ação (tipos 1,2,3,5,6) quando não tem causa ou tem causa sem ação
        $planoSemAcao = $temCausas
            ? "(NOT EXISTS (SELECT 1 FROM nc_causas c1 WHERE c1.CODOCORRENCIA = o.CODOCORRENCIA) OR EXISTS (SELECT 1 FROM nc_causas c2 WHERE c2.CODOCORRENCIA = o.CODOCORRENCIA AND NOT EXISTS (SELECT 1 FROM nc_planodeacao p2 WHERE p2.CODCAUSA = c2.CODCAUSA)))"
            : '1 = 1';
        $partes[] = $colsNc("CONCAT('NCO-', o.CODOCORRENCIA)", t562("''"), t562("''"), t562("''"), 'NULL', 'NULL', t562("''"), '0', 'NULL', '0', $nr, '0')
            . " FROM nc_indicacao_ocorrencia o$joinsNc WHERE $comUnidade AND ((o.ETAPA IN ('Com o gestor', 'Em Analise da Causa Raiz', 'Recusado pelo Gestor', 'Recusado pela Avaliacao da Eficacia') OR o.ETAPA LIKE 'Avalia%')"
            . " OR (o.ETAPA LIKE 'Plano de A%' AND o.CODTIPONAOCONFORMIDADE IN (1, 2, 3, 5, 6) AND $planoSemAcao)) AND " . str_replace('@ACAO@', "''", $semAcaoSemResp);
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
        $e['grupos'] = count($grupos);
        // Cores do legado: data final 00/00/0000 = vermelho; status 100 ou mais de 30 dias = verde; 0 a 30 dias = amarelo; vencida = vermelho
        $situacao = "CASE WHEN x.DATAFINAL_ZERO = 1 THEN 'VENCIDO' WHEN x.STATUS >= 100 THEN 'OK' WHEN x.QTDDIAS > 30 THEN 'OK' WHEN COALESCE(x.QTDDIAS, 0) >= 0 THEN 'ATENCAO' ELSE 'VENCIDO' END";
        $saida = ['CHAVE', 'CODUNIDADE', 'DSCUNIDADE', 'TIPO', 'NRANO', 'CODIGO', 'IDENTIFICACAO', 'ETAPA', 'DSCEQUIPAMENTO', 'ACAO', 'NOME', 'UNIDADENOME', 'EMITENTE', 'UNIDADEEMITENTE',
            'RESPONSAVEL', 'UNIDADERESPONSAVEL', 'GESTOR', 'UNIDADEGESTOR', 'DATAINICIAL', 'DATAFINAL', 'RECURSOS', 'STATUS', 'QTDDIAS', 'DATA_DE_ENVIA_ANALISE_EFICACIA', 'CLASSIFICACAO',
            'CODOCORRENCIA', 'CODPLANOACAO', 'ORDEM'];
        $view = 'CREATE OR REPLACE VIEW `@VIEW@` AS SELECT ' . implode(', ', array_map(static fn($c) => "x.`$c` AS `$c`", $saida))
            . ', ' . t562($situacao) . ' AS `SITUACAO_PRAZO` FROM (' . implode(' UNION ALL ', $partes) . ') x';
        $viewAcesso = 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_acesso` AS SELECT v.*, a.codusuario AS `CODUSUARIO_ACESSO` FROM `vw_nc_relatorio_pendencias` v'
            . ' JOIN (SELECT DISTINCT codusuario, codunidade FROM usuariosxunidades) a ON a.codunidade = v.CODUNIDADE';
        if (!$existe('usuariosxunidades')) $viewAcesso = 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_acesso` AS SELECT v.*, CAST(NULL AS SIGNED) AS `CODUSUARIO_ACESSO` FROM `vw_nc_relatorio_pendencias` v WHERE 1 = 0';

        // índice para os nomes das pessoas
        $temIdx = (int)$q("SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'codusuario' AND SEQ_IN_INDEX = 1")[0]['n'] > 0;
        if ($temIdx) $e['indice_usuarios'] = 'já tem';
        elseif ($simular) $e['indice_usuarios'] = 'será criado';
        else { $p->exec('ALTER TABLE `usuarios` ADD INDEX `ix_usuarios_codusuario` (`codusuario`)'); $e['indice_usuarios'] = 'criado'; }

        $medir = static function (string $v) use ($q): array {
            $q("SELECT COUNT(*) n FROM `$v`"); // aquece
            $t = hrtime(true); $q("SELECT COUNT(*) n FROM `$v`"); $c = (hrtime(true) - $t) / 1e6;
            $t = hrtime(true); $q("SELECT * FROM `$v` ORDER BY ORDEM DESC LIMIT 25"); $pg = (hrtime(true) - $t) / 1e6;
            $t = hrtime(true); for ($i = 0; $i < 4; $i++) { $q("SELECT COUNT(*) n FROM `$v`"); $q("SELECT * FROM `$v` ORDER BY ORDEM DESC LIMIT 25 OFFSET " . ($i * 25)); } $q4 = (hrtime(true) - $t) / 1e6;
            $m = []; foreach ($q("SELECT TIPO, COUNT(*) n FROM `$v` GROUP BY TIPO ORDER BY TIPO") as $r) $m[$r['TIPO']] = (int)$r['n'];
            return ['por_modulo' => $m, 'contagem_ms' => (int)round($c), 'pagina_ms' => (int)round($pg), 'quatro_pedidos_ms' => (int)round($q4)];
        };
        $atualExiste = $existe('vw_nc_relatorio_pendencias');
        if ($atualExiste) $e['antes'] = $medir('vw_nc_relatorio_pendencias');
        $p->exec(str_replace('@VIEW@', 'vw_nc_relatorio_pendencias_novo', $view));
        $e['nova'] = $medir('vw_nc_relatorio_pendencias_novo');
        $iguais = !$atualExiste || $e['antes']['por_modulo'] === $e['nova']['por_modulo'];
        if (!$iguais) {
            // linhas que só uma das duas tem (amostra)
            $so = static fn(string $a, string $b): array => array_map(static fn($r) => implode(' | ', $r), $q("SELECT a.CHAVE, a.TIPO, a.NRANO, a.ETAPA FROM `$a` a WHERE NOT EXISTS (SELECT 1 FROM `$b` b WHERE b.CHAVE = a.CHAVE) LIMIT 10"));
            $e['so_na_atual'] = $so('vw_nc_relatorio_pendencias', 'vw_nc_relatorio_pendencias_novo');
            $e['so_na_nova'] = $so('vw_nc_relatorio_pendencias_novo', 'vw_nc_relatorio_pendencias');
        }
        $maisRapida = !$atualExiste || ($e['nova']['contagem_ms'] + $e['nova']['pagina_ms']) < ($e['antes']['contagem_ms'] + $e['antes']['pagina_ms']);
        if ($simular) $e['resultado'] = $iguais ? ($maisRapida ? 'a nova substituirá a atual' : 'mesmo total, mas não ficou mais rápida: fica a atual') : 'totais diferentes: fica a atual';
        elseif ($iguais && $maisRapida) {
            $p->exec(str_replace('@VIEW@', 'vw_nc_relatorio_pendencias', $view));
            $p->exec($viewAcesso);
            $e['resultado'] = 'substituída pela nova';
            $um = $q('SELECT CODUSUARIO_ACESSO u, COUNT(*) n FROM vw_nc_relatorio_pendencias_acesso GROUP BY CODUSUARIO_ACESSO ORDER BY n ASC LIMIT 1');
            if ($um) { $t = hrtime(true); $q('SELECT * FROM vw_nc_relatorio_pendencias_acesso WHERE CODUSUARIO_ACESSO = ? ORDER BY ORDEM DESC LIMIT 25', [(int)$um[0]['u']]); $e['pagina_usuario_restrito_ms'] = (int)round((hrtime(true) - $t) / 1e6); }
        } else $e['resultado'] = $iguais ? 'mesmo total, mas não ficou mais rápida: fica a atual' : 'totais diferentes: fica a atual';
        $p->exec('DROP VIEW IF EXISTS `vw_nc_relatorio_pendencias_novo`');
        $e['acima_de_meio_segundo'] = ($e['nova']['contagem_ms'] + $e['nova']['pagina_ms']) > 500 ? 'sim' : 'não';

        // Crown: comparação com a tabela do legado (só leitura)
        if ($banco === 'gcrown_dbp') {
            $leg = 'green_crown';
            $tem = (int)$q("SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'pendencias_planodeacao'", [$leg])[0]['n'] > 0;
            if (!$tem) $e['legado'] = 'green_crown.pendencias_planodeacao não encontrada';
            else {
                $c = [];
                try { $c['ultima_atualizacao'] = $q("SELECT MAX(dataultimaatualizacao_fim) d FROM `$leg`.pendencias_planodeacao_dataultimaatualizacao")[0]['d'] ?? null; } catch (Throwable) { $c['ultima_atualizacao'] = 'não lida'; }
                $c['por_modulo'] = array_map(static fn($r) => $r['t'] . ' (' . $r['n'] . ')', $q("SELECT CASE WHEN TIPO LIKE 'N%' THEN 'Não Conformidade' WHEN TIPO LIKE 'Req%' THEN 'Requisitos Legais' WHEN TIPO LIKE 'Lic%' THEN 'Licenças' ELSE 'Medição e Monitoramento' END t, COUNT(*) n FROM `$leg`.pendencias_planodeacao GROUP BY t ORDER BY t"));
                // chave comum: NC com ação = (NRANO, código da ação); NC sem ação = (NRANO, código da ocorrência, que o legado põe no CODPLANOACAO)
                $l = []; foreach ($q("SELECT CASE WHEN TIPO LIKE 'N%' THEN 'Não Conformidade' WHEN TIPO LIKE 'Req%' THEN 'Requisitos Legais' WHEN TIPO LIKE 'Lic%' THEN 'Licenças' ELSE 'Medição e Monitoramento' END t, CONVERT(NRANO USING utf8mb4) nr, CODPLANOACAO c, CONVERT(ETAPA USING utf8mb4) et, CONVERT(ACAO USING utf8mb4) ac FROM `$leg`.pendencias_planodeacao") as $r) $l[$r['t'] . '|' . $r['nr'] . '|' . $r['c']] = $r;
                $g = []; foreach ($q("SELECT TIPO t, NRANO nr, IF(CHAVE LIKE 'NCO-%', CODOCORRENCIA, CODPLANOACAO) c, ETAPA et, CHAVE ch FROM `vw_nc_relatorio_pendencias`") as $r) $g[$r['t'] . '|' . $r['nr'] . '|' . $r['c']] = $r;
                $c['linhas_legado'] = count($l); $c['linhas_greenportal'] = count($g);
                $soL = array_diff_key($l, $g); $soG = array_diff_key($g, $l);
                $porEt = static function (array $x): array { $m = []; foreach ($x as $r) { $k = $r['t'] . ' / ' . ($r['et'] ?: '(sem etapa)'); $m[$k] = ($m[$k] ?? 0) + 1; } arsort($m); return $m; };
                $c['so_no_legado'] = ['total' => count($soL), 'por_etapa' => $porEt($soL), 'amostra' => array_map(static fn($r) => $r['t'] . ' | ' . $r['nr'] . ' | ' . $r['c'] . ' | ' . $r['et'] . ' | ' . mb_substr((string)$r['ac'], 0, 40), array_slice(array_values($soL), 0, 12))];
                $c['so_no_greenportal'] = ['total' => count($soG), 'por_etapa' => $porEt($soG), 'amostra' => array_map(static fn($r) => $r['t'] . ' | ' . $r['nr'] . ' | ' . $r['c'] . ' | ' . $r['et'] . ' | ' . $r['ch'], array_slice(array_values($soG), 0, 12))];
                // NCs do "só no legado": como estão hoje no greenportal
                $nrs = array_values(array_unique(array_filter(array_map(static fn($r) => (string)$r['nr'], array_slice(array_values($soL), 0, 40)))));
                if ($nrs) $c['so_no_legado_hoje'] = array_map(static fn($r) => implode(' | ', $r), $q('SELECT NRANO, ETAPA, CODTIPONAOCONFORMIDADE tipo, codunidade un FROM nc_indicacao_ocorrencia WHERE NRANO IN (' . implode(',', array_fill(0, count($nrs), '?')) . ') LIMIT 40', $nrs));
                foreach (['planodeacao', 'li_planodeacao', 'mm_planodeacao'] as $t) {
                    try { $c['planos'][$t] = 'legado ' . (int)$q("SELECT COUNT(*) n FROM `$leg`.`$t`")[0]['n'] . ' (abertos ' . (int)$q("SELECT COUNT(*) n FROM `$leg`.`$t` WHERE status < 100")[0]['n'] . ') / greenportal ' . (int)$q("SELECT COUNT(*) n FROM `$t`")[0]['n']; } catch (Throwable $x) { $c['planos'][$t] = 'não lido: ' . mb_substr($x->getMessage(), 0, 80); }
                }
                $e['legado'] = $c;
            }
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); try { $p->exec('DROP VIEW IF EXISTS `vw_nc_relatorio_pendencias_novo`'); } catch (Throwable) {} }
    $rel['empresas'][$banco] = $e;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
