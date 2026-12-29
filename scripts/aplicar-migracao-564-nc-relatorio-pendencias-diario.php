<?php
declare(strict_types=1);

/*
 * Migração 564 (28/12/2026) — Relatório de pendencias gerado 1 vez por dia, como no legado (decisão do usuário: "melhor gerar 1 vez
 * ao dia como é o legado"). Em cada empresa com Não Conformidades:
 *   vw_nc_relatorio_pendencias_fonte      — a consulta (a da migração 563; a etapa mostrada é corrigida como o legado fazia:
 *                                           "Plano de A…" → Plano de Ação, "Avalia…" → Avaliação da Eficacia, "Em cria…" → Em criação);
 *   nc_relatorio_pendencias               — a tabela pronta (mais novas primeiro em SEQ);
 *   nc_relatorio_pendencias_atualizacao   — início, fim e linhas de cada geração ("Data da ultima atualização" da tela);
 *   sp_nc_relatorio_pendencias_atualizar  — refaz a tabela numa transação (quem está na tela continua vendo a anterior até o fim);
 *   vw_nc_relatorio_pendencias e _acesso  — passam a ler a tabela (a tela não muda de view); vw_nc_relatorio_pendencias_ultima.
 * Diferente do legado: não altera nenhum dado das NCs e não depende da CPU. Gera agora uma vez.
 * Universal: serviço NC_RELATORIO_PENDENCIAS no orquestrador (trilha 3, todo dia às 01:30, depois do sincronismo), que roda
 * scripts/nc-relatorio-pendencias-worker.php. Ajuda da tela atualizada.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-564-nc-relatorio-pendencias-diario.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '564', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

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
        $etapa = t562("CASE WHEN o.ETAPA LIKE 'Plano de A%' THEN 'Plano de Ação' WHEN o.ETAPA LIKE 'Avalia%' THEN 'Avaliação da Eficacia' WHEN o.ETAPA LIKE 'Em cria%' THEN 'Em criação' ELSE o.ETAPA END");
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

        $fonte = str_replace('@VIEW@', 'vw_nc_relatorio_pendencias_fonte', $view);
        $tx = 'utf8mb4 COLLATE utf8mb4_0900_ai_ci';
        $ddlTabela = "CREATE TABLE IF NOT EXISTS `nc_relatorio_pendencias` (
            `SEQ` INT UNSIGNED NOT NULL AUTO_INCREMENT, `CHAVE` VARCHAR(80) NOT NULL, `CODUNIDADE` INT NULL, `DSCUNIDADE` VARCHAR(255) NULL,
            `TIPO` VARCHAR(40) NULL, `NRANO` VARCHAR(40) NULL, `CODIGO` VARCHAR(255) NULL, `IDENTIFICACAO` TEXT NULL, `ETAPA` VARCHAR(120) NULL,
            `DSCEQUIPAMENTO` TEXT NULL, `ACAO` TEXT NULL, `NOME` VARCHAR(255) NULL, `UNIDADENOME` VARCHAR(255) NULL, `EMITENTE` VARCHAR(255) NULL,
            `UNIDADEEMITENTE` VARCHAR(255) NULL, `RESPONSAVEL` VARCHAR(255) NULL, `UNIDADERESPONSAVEL` VARCHAR(255) NULL, `GESTOR` VARCHAR(255) NULL,
            `UNIDADEGESTOR` VARCHAR(255) NULL, `DATAINICIAL` DATE NULL, `DATAFINAL` DATE NULL, `RECURSOS` TEXT NULL, `STATUS` VARCHAR(20) NULL, `QTDDIAS` INT NULL,
            `DATA_DE_ENVIA_ANALISE_EFICACIA` DATE NULL, `CLASSIFICACAO` VARCHAR(255) NULL, `CODOCORRENCIA` INT NULL, `CODPLANOACAO` INT NULL,
            `ORDEM` BIGINT UNSIGNED NULL, `SITUACAO_PRAZO` VARCHAR(10) NULL,
            PRIMARY KEY (`SEQ`), UNIQUE KEY `uk_nc_relpend_chave` (`CHAVE`), KEY `ix_nc_relpend_ordem` (`ORDEM`), KEY `ix_nc_relpend_unidade` (`CODUNIDADE`), KEY `ix_nc_relpend_tipo` (`TIPO`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$tx";
        $ddlAtual = "CREATE TABLE IF NOT EXISTS `nc_relatorio_pendencias_atualizacao` (
            `codatualizacao` INT UNSIGNED NOT NULL AUTO_INCREMENT, `inicio` DATETIME NOT NULL, `fim` DATETIME NULL, `linhas` INT NULL, `origem` VARCHAR(40) NULL,
            PRIMARY KEY (`codatualizacao`), KEY `ix_nc_relpend_fim` (`fim`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$tx";
        $colsTab = ['CHAVE', 'CODUNIDADE', 'DSCUNIDADE', 'TIPO', 'NRANO', 'CODIGO', 'IDENTIFICACAO', 'ETAPA', 'DSCEQUIPAMENTO', 'ACAO', 'NOME', 'UNIDADENOME', 'EMITENTE', 'UNIDADEEMITENTE',
            'RESPONSAVEL', 'UNIDADERESPONSAVEL', 'GESTOR', 'UNIDADEGESTOR', 'DATAINICIAL', 'DATAFINAL', 'RECURSOS', 'STATUS', 'QTDDIAS', 'DATA_DE_ENVIA_ANALISE_EFICACIA', 'CLASSIFICACAO',
            'CODOCORRENCIA', 'CODPLANOACAO', 'ORDEM', 'SITUACAO_PRAZO'];
        $lista = implode(', ', array_map(static fn($c) => "`$c`", $colsTab));
        $proc = "CREATE PROCEDURE `sp_nc_relatorio_pendencias_atualizar`(IN p_origem VARCHAR(40))
            SQL SECURITY INVOKER
            BEGIN
                DECLARE v_ini DATETIME DEFAULT NOW();
                DECLARE v_linhas INT DEFAULT 0;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
                START TRANSACTION;
                DELETE FROM `nc_relatorio_pendencias`;
                INSERT INTO `nc_relatorio_pendencias` ($lista) SELECT $lista FROM `vw_nc_relatorio_pendencias_fonte` ORDER BY `ORDEM` DESC, `CHAVE`;
                SET v_linhas = ROW_COUNT();
                INSERT INTO `nc_relatorio_pendencias_atualizacao` (`inicio`, `fim`, `linhas`, `origem`) VALUES (v_ini, NOW(), v_linhas, p_origem);
                COMMIT;
                SELECT v_linhas AS linhas, TIMESTAMPDIFF(SECOND, v_ini, NOW()) AS segundos;
            END";
        $viewTabela = 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias` AS SELECT ' . $lista . ' FROM `nc_relatorio_pendencias`';
        $viewAcesso = $existe('usuariosxunidades')
            ? 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_acesso` AS SELECT v.*, a.codusuario AS `CODUSUARIO_ACESSO` FROM `vw_nc_relatorio_pendencias` v JOIN (SELECT DISTINCT codusuario, codunidade FROM usuariosxunidades) a ON a.codunidade = v.CODUNIDADE'
            : 'CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_acesso` AS SELECT v.*, CAST(NULL AS SIGNED) AS `CODUSUARIO_ACESSO` FROM `vw_nc_relatorio_pendencias` v WHERE 1 = 0';

        if ($simular) {
            $sel = substr($fonte, strpos($fonte, ' AS SELECT ') + 4);
            $t = hrtime(true);
            $m = []; foreach ($q("SELECT TIPO, COUNT(*) n FROM ($sel) z GROUP BY TIPO ORDER BY TIPO") as $r) $m[$r['TIPO']] = (int)$r['n'];
            $e['por_modulo'] = $m; $e['consulta_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $e['acao'] = 'tabela, procedure e views serão criadas e a tabela gerada agora';
        } else {
            $p->exec($fonte);
            $p->exec($ddlTabela);
            $p->exec($ddlAtual);
            $p->exec('DROP PROCEDURE IF EXISTS `sp_nc_relatorio_pendencias_atualizar`');
            // a procedure guarda o sql_mode de quando foi criada: sem o modo estrito, uma data inválida no cadastro (00/00/0000) vira
            // vazio em vez de parar a geração (o legado também gravava assim)
            $modo = (string)$q('SELECT @@SESSION.sql_mode m')[0]['m'];
            $p->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
            try { $p->exec($proc); } finally { $p->prepare('SET SESSION sql_mode = ?')->execute([$modo]); }
            $g = $q("CALL sp_nc_relatorio_pendencias_atualizar('migracao 564')");
            $e['geracao'] = ['linhas' => (int)($g[0]['linhas'] ?? 0), 'segundos' => (int)($g[0]['segundos'] ?? 0)];
            $p->exec($viewTabela);
            $p->exec($viewAcesso);
            $p->exec('CREATE OR REPLACE VIEW `vw_nc_relatorio_pendencias_ultima` AS SELECT `fim`, `linhas` FROM `nc_relatorio_pendencias_atualizacao` WHERE `fim` IS NOT NULL ORDER BY `codatualizacao` DESC LIMIT 1');
            $m = []; foreach ($q('SELECT TIPO, COUNT(*) n FROM vw_nc_relatorio_pendencias GROUP BY TIPO ORDER BY TIPO') as $r) $m[$r['TIPO']] = (int)$r['n'];
            $e['por_modulo'] = $m;
            $t = hrtime(true); $q('SELECT COUNT(*) FROM vw_nc_relatorio_pendencias'); $e['contagem_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $t = hrtime(true); $q('SELECT * FROM vw_nc_relatorio_pendencias ORDER BY ORDEM DESC LIMIT 25'); $e['pagina_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $um = $q('SELECT CODUSUARIO_ACESSO u FROM vw_nc_relatorio_pendencias_acesso LIMIT 1');
            if ($um) { $t = hrtime(true); $q('SELECT COUNT(*) FROM vw_nc_relatorio_pendencias_acesso WHERE CODUSUARIO_ACESSO = ?', [(int)$um[0]['u']]); $q('SELECT * FROM vw_nc_relatorio_pendencias_acesso WHERE CODUSUARIO_ACESSO = ? ORDER BY ORDEM DESC LIMIT 25', [(int)$um[0]['u']]); $e['usuario_restrito_ms'] = (int)round((hrtime(true) - $t) / 1e6); }
            $e['acao'] = 'tabela gerada';
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- orquestrador e ajuda (universal)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $s = MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'NC_RELATORIO_PENDENCIAS']);
    try { $rel['trilha_3'] = (string)(MigracaoCrud::primeiro($u, 'orq_trilhas', ['trilha' => 3])['modo'] ?? '?'); } catch (Throwable) { $rel['trilha_3'] = 'não lida'; }
    if ($s) $rel['orquestrador'] = 'serviço já existe (horário ' . ($s['horario'] ?? '—') . '): mantido como está';
    elseif ($simular) $rel['orquestrador'] = 'será cadastrado: trilha 3, todo dia às 01:30';
    else {
        MigracaoCrud::inserir($u, 'orq_servicos', ['codigo' => 'NC_RELATORIO_PENDENCIAS', 'nome' => 'Relatório de pendencias (NC)', 'trilha' => 3, 'ordem' => 15, 'ativo' => 1,
            'script' => 'scripts/nc-relatorio-pendencias-worker.php', 'argumentos' => null, 'intervalo_min' => 1440, 'horario' => '01:30:00', 'dias_semana' => null, 'limite_seg' => 1800,
            'descricao' => 'Gera 1 vez por dia a tabela do Relatório de pendencias de todas as empresas (como o processo do legado).']);
        $rel['orquestrador'] = 'cadastrado: trilha 3, todo dia às 01:30';
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['orquestrador'] = 'falha: ' . $x->getMessage(); }
$H = [
    'pt' => '<h6>Atualização</h6><p>O relatório é gerado <b>uma vez por dia</b>, de madrugada, como no sistema anterior. A data e a hora da última geração aparecem no alto da tela (<b>Data da ultima atualização</b>). O que mudar nas NCs, licenças ou requisitos durante o dia aparece no relatório do dia seguinte.</p><h6>Excel</h6><p>A planilha sai com <b>todos os registros</b> do relatório (não só a página que está na tela). Se houver filtros nas colunas, saem todos os registros desse filtro.</p>',
    'en' => '<h6>Update</h6><p>The report is generated <b>once a day</b>, overnight, as in the previous system. The date and time of the last generation are shown at the top of the screen (<b>Last update date</b>). Changes made to NCs, licenses or requirements during the day appear in the next day\'s report.</p><h6>Excel</h6><p>The spreadsheet contains <b>all records</b> of the report (not only the page on screen). If there are column filters, all records of that filter are exported.</p>',
    'es' => '<h6>Actualización</h6><p>El informe se genera <b>una vez al día</b>, de madrugada, como en el sistema anterior. La fecha y la hora de la última generación aparecen arriba en la pantalla (<b>Fecha de la última actualización</b>). Lo que cambie en las NC, licencias o requisitos durante el día aparece en el informe del día siguiente.</p><h6>Excel</h6><p>La planilla sale con <b>todos los registros</b> del informe (no solo la página en pantalla). Si hay filtros en las columnas, salen todos los registros de ese filtro.</p>',
];
try {
    $u = $cat->universal();
    $x = null; foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'naoconformidades_relatoriopendencias']) as $l) $x = array_change_key_case($l);
    if (!$x) $rel['ajuda'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t0 = (string)($x['texto_' . $lg] ?? '');
            $t1 = (string)preg_replace('#<p>Os dados são sempre os atuais \(não há mais "Data da ultima atualização"\)\. #u', '<p>', $t0);
            $t1 = (string)preg_replace('#<p>The data is always current \(there is no "last update date" anymore\)\. #u', '<p>', $t1);
            $t1 = (string)preg_replace('#<p>Los datos son siempre los actuales \(ya no hay "fecha de la última actualización"\)\. #u', '<p>', $t1);
            $t1 = rtrim((string)preg_replace('/\s*<!-- ajuda-564 -->.*?<!-- \/ajuda-564 -->/s', '', $t1)) . "\n<!-- ajuda-564 -->" . $H[$lg] . '<!-- /ajuda-564 -->';
            if ($t1 !== $t0) $d['texto_' . $lg] = $t1;
        }
        $rel['ajuda'] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda'] = 'falha: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
