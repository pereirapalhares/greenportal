<?php
declare(strict_types=1);

/*
 * Migração 570 (29/12/2026) — Não Conformidades: etapa 2 da adaptação ao legado (decisão do usuário: as mesmas transações do
 * legado, com os mesmos nomes, mas com melhorias).
 *   Estatísticas                     — legado cadastros/nc_estatisticas_c.php: a árvore com 10 situações e a lista das NCs;
 *   Consolidação das Estatísticas    — legado nc_estatisticas_geral_c.php: totais e gráfico por Fase de Solução do Problema,
 *                                      Área, Classificação, Tipo de Ocorrência, Origem da Ocorrência e Sistema de Gestão;
 *   Indicadores de não conformidades — legado transação IndicadoresTotaisNC: total por Ano × Origem × Etapa, com os NR/Ano.
 *                                      O legado regravava a etapa de todas as NCs ao abrir; aqui nada é gravado.
 * As 10 situações (mesmas regras do legado; uma NC pode estar em mais de uma):
 *   1 Encerradas (etapa Finalizado) · 2 Abertas (não finalizada, com ação do plano com status < 100) · 3 Sem Ação de Contenção
 *   (sumário vazio, não finalizada) · 4 Sem Análise de Causa Raíz (Com o Gestor) · 5 Sem Plano de Ação (causa sem ação, não
 *   finalizada) · 6 Plano de Ação Em Atraso (ação com data final vencida e status < 100, não finalizada; a Consolidação do legado
 *   contava "data final > hoje" — corrigido para a mesma regra da árvore) · 7 Sem Análise de Eficácia (Em Analise da Causa Raiz)
 *   · 8 Recusado pela Avaliação da Eficácia · 9 Em Processo de Avaliação da Eficácia · 10 Em criação.
 * Em cada empresa com Não Conformidades:
 *   vw_nc_estatisticas            — uma linha por NC, com as colunas da lista do legado e CATEGORIAS ('|1|2|6|');
 *   vw_nc_estatisticas_envolvido  — a mesma, por CODUSUARIO_ENVOLVIDO (emitente, gestor, responsável ou responsável por ação),
 *                                    para quem não tem "visualizar total" (mesmo escopo da Lista geral);
 *   vw_nc_indicadores_totais[_envolvido] — Ano × Origem × Etapa.
 * Universal: menus Estatísticas, Consolidação das Estatísticas e Indicadores de não conformidades (depois de Ocorrencias por
 * cliente, como no legado), permissões dos perfis da Lista geral (só leitura e exportação) e ajuda PT/EN/ES.
 * lg1050 (29/12/2026, Estatísticas levava 20 s para abrir): as situações comparam a etapa gravada (com LIKE para as variações de
 *   acento), sem chamar fn_nc_etapa nove vezes por linha; fn_nc_etapa fica só na coluna Etapa mostrada.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-570-nc-estatisticas-legado.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '570', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => [], 'empresas' => []];
const M570_LISTA = 'NAO_CONFORMIDADES_LISTA_OCORRENCIAS';
const M570_MENUS = [
    'NAO_CONFORMIDADES_ESTATISTICAS' => ['Estatísticas', 'Statistics', 'Estadísticas', '/principal/naoconformidades_estatisticas.php', 14, 'bi-diagram-3'],
    'NAO_CONFORMIDADES_CONSOLIDACAO' => ['Consolidação das Estatísticas', 'Statistics consolidation', 'Consolidación de las Estadísticas', '/principal/naoconformidades_consolidacao.php', 15, 'bi-pie-chart'],
    'NAO_CONFORMIDADES_INDICADORES' => ['Indicadores de não conformidades', 'Nonconformity indicators', 'Indicadores de no conformidades', '/principal/naoconformidades_indicadores.php', 16, 'bi-graph-up'],
];

function t570(string $x): string { return "(CONVERT($x USING utf8mb4) COLLATE utf8mb4_0900_ai_ci)"; }

$cat = new MenuCatalogoService(GreenPortalDatabase::env());

// ---------------------------------------------------------------- menus
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $raiz = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'NAO_CONFORMIDADES']);
    if (!$raiz) throw new RuntimeException('o universal não tem o menu NAO_CONFORMIDADES');
    $raiz = array_change_key_case($raiz);
    foreach (M570_MENUS as $codigo => [$pt, $en, $es, $url, $ordem, $icone]) {
        $atual = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $codigo]);
        $atual = $atual ? (int)array_change_key_case($atual)['codmenu'] : null;
        if ($simular) { $rel['menus'][$codigo] = $atual ? "já existe (codmenu $atual)" : "será criado: $pt"; continue; }
        $g = $cat->gravar(['codmenu_pai' => (int)$raiz['codmenu'], 'modulo' => 'NAO_CONFORMIDADES', 'codigo' => $codigo, 'label' => $pt, 'label_pt' => $pt, 'label_en' => $en, 'label_es' => $es,
            'url' => $url, 'nivel' => (int)$raiz['nivel'] + 1, 'ordem' => $ordem, 'icone' => $icone, 'ativo' => 1], $atual);
        $rel['menus'][$codigo] = ($atual ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . ')';
        foreach ($g['empresas'] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menus_empresas'][$b][] = "$codigo: falha: " . substr((string)$r, 6); }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['menus']['falha'] = $x->getMessage(); }

// ---------------------------------------------------------------- cada empresa
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ?', [strtolower($t)])[0]['n'] > 0;
        $col = static fn(string $t, string $c): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ? AND LOWER(COLUMN_NAME) = ?', [strtolower($t), strtolower($c)])[0]['n'] > 0;
        if (!$existe('nc_indicacao_ocorrencia') || !$existe('nc_causas') || !$existe('nc_planodeacao') || !$existe('usuarios') || !$existe('unidades')) { $rel['empresas'][$banco] = 'sem Não Conformidades: ignorada'; continue; }
        $temFn = (int)$q("SELECT COUNT(*) n FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'fn_nc_etapa'")[0]['n'] > 0;
        $et = t570($temFn ? '`fn_nc_etapa`(o.ETAPA)' : 'o.ETAPA');
        $lk = static function (string $t, string $al, string $on, string $dsc) use ($existe): array { return $existe($t) ? ["$al.`$dsc`", " LEFT JOIN `$t` $al ON $on"] : ['NULL', '']; };
        [$dArea, $jArea] = $lk('areas', 'a', 'a.CODAREA = o.CODAREA', 'DSCAREA');
        [$dTp, $jTp] = $lk('nc_tipoocorrencia', 'tp', 'tp.CODTIPOOCORRENCIA = o.CODTIPOOCORRENCIA', 'DSCTIPOOCORRENCIA');
        [$dCf, $jCf] = $lk('nc_classificacao_fornecedor', 'cf', 'cf.codclassificacao = o.CODTIPOOCORRENCIA', 'dscclassificacao');
        [$dTa, $jTa] = $lk('nc_tipoacao', 'ta', 'ta.CODTIPOACAO = o.CODTIPOACAO', 'DSCTIPOACAO');
        [$dOa, $jOa] = $lk('nc_origemacao', 'oa', 'oa.CODORIGEMACAO = o.CODORIGEMACAO', 'DSCORIGEMACAO');
        [$dSg, $jSg] = $lk('nc_siglagestao', 'sg', 'sg.CODSIGLAGESTAO = o.CODSIGLAGESTAO', 'DSCSIGLAGESTAO');
        [$dTn, $jTn] = $lk('nc_tipo_de_naoconformidade', 'tn', 'tn.CODTIPONAOCONFORMIDADE = o.CODTIPONAOCONFORMIDADE', 'DSCTIPONAOCONFORMIDADE');
        $data = static fn(string $c): string => "DATE_FORMAT(o.`$c`, '%d/%m/%Y')";
        // situação das ações do plano por NC (pelas causas, como no legado)
        $st = 'LEFT JOIN (SELECT c.CODOCORRENCIA, MAX(p.CODPLANOACAO IS NOT NULL AND p.STATUS < 100) AS ABERTA, MAX(p.CODPLANOACAO IS NULL) AS SEM_PLANO,'
            . ' MAX(p.CODPLANOACAO IS NOT NULL AND p.DATAFINAL < CURDATE() AND (p.STATUS IS NULL OR p.STATUS < 100)) AS ATRASO'
            . ' FROM nc_causas c LEFT JOIN nc_planodeacao p ON p.CODCAUSA = c.CODCAUSA GROUP BY c.CODOCORRENCIA) st ON st.CODOCORRENCIA = o.CODOCORRENCIA';
        // etapa gravada (como o legado compara); LIKE cobre "Avaliação"/"Avaliacao"/acentos gravados errado
        $naoFin = "COALESCE(o.ETAPA <> 'Finalizado', 0)";
        $categorias = "CONCAT('|', IF(o.ETAPA = 'Finalizado', '1|', ''), IF($naoFin AND COALESCE(st.ABERTA, 0) = 1, '2|', ''), IF(o.IDENTIFICACAO = '' AND $naoFin, '3|', ''),"
            . " IF(o.ETAPA = 'Com o Gestor', '4|', ''), IF($naoFin AND COALESCE(st.SEM_PLANO, 0) = 1, '5|', ''), IF($naoFin AND COALESCE(st.ATRASO, 0) = 1, '6|', ''),"
            . " IF(o.ETAPA LIKE 'Em An%lise da Causa Raiz', '7|', ''), IF(o.ETAPA LIKE 'Recusado pela Avalia%Efic%', '8|', ''), IF(o.ETAPA LIKE 'Avalia%Efic%', '9|', ''), IF(o.ETAPA LIKE 'Em cria%', '10|', ''))";
        $sel = 'SELECT o.CODOCORRENCIA, o.codunidade AS CODUNIDADE, un.DSCUNIDADE, o.NRANO, ' . t570("RIGHT(TRIM(o.NRANO), 4)") . ' AS ANO, o.IDENTIFICACAO, '
            . "$et AS ETAPA, ug.nome AS NOME_GESTOR, ur.nome AS NOME_RESPONSAVEL, o.SITUACAO, $dArea AS DSCAREA, "
            . t570("IF(o.CODTIPONAOCONFORMIDADE = 1, $dCf, $dTp)") . " AS CLASSIFICACAO, o.CODTIPONAOCONFORMIDADE, $dTn AS DSCTIPONAOCONFORMIDADE, o.DESCRICAO, o.PROVIDENCIA, "
            . $data('DATA_OCORRENCIA') . " AS DATA_OCORRENCIA, o.ANALISE_DA_PROVIDENCIA, $dTa AS DSCTIPOACAO, $dOa AS DSCORIGEMACAO, $dSg AS DSCSIGLAGESTAO, o.POSSIBILIDADE, o.RISCO, "
            . 'ue.nome AS NOME_EMISSOR, ' . $data('DATA_DE_CONCLUSAO_PREVISTA') . ' AS DATA_DE_CONCLUSAO_PREVISTA, o.ANALISE_DA_CAUSA, o.VERIFICACAO_DA_EFICACIA, o.RECUSA_DO_GESTOR, '
            . t570($categorias) . ' AS CATEGORIAS'
            . ' FROM nc_indicacao_ocorrencia o LEFT JOIN unidades un ON un.CODUNIDADE = o.codunidade'
            . ' LEFT JOIN usuarios ue ON ue.codusuario = o.CODUSUARIO_EMISSOR LEFT JOIN usuarios ug ON ug.codusuario = o.CODUSUARIO_GESTOR LEFT JOIN usuarios ur ON ur.codusuario = o.CODUSUARIO_RESPONSAVEL'
            . "$jArea$jTp$jCf$jTa$jOa$jSg$jTn $st";
        // envolvidos (emitente, gestor, responsável, responsável por ação direto ou pela causa) — mesma regra de vminhasocorrenciasnc
        $temPlanoOc = $col('nc_planodeacao', 'CODOCORRENCIA');
        $env = 'SELECT DISTINCT x.CODOCORRENCIA, x.CODUSUARIO_ENVOLVIDO FROM ('
            . 'SELECT CODOCORRENCIA, CODUSUARIO_EMISSOR AS CODUSUARIO_ENVOLVIDO FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_EMISSOR IS NOT NULL'
            . ' UNION ALL SELECT CODOCORRENCIA, CODUSUARIO_GESTOR FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_GESTOR IS NOT NULL'
            . ' UNION ALL SELECT CODOCORRENCIA, CODUSUARIO_RESPONSAVEL FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_RESPONSAVEL IS NOT NULL'
            . ($temPlanoOc ? ' UNION ALL SELECT CODOCORRENCIA, CODUSUARIO FROM nc_planodeacao WHERE CODUSUARIO IS NOT NULL AND CODOCORRENCIA IS NOT NULL' : '')
            . ' UNION ALL SELECT c.CODOCORRENCIA, p.CODUSUARIO FROM nc_causas c JOIN nc_planodeacao p ON p.CODCAUSA = c.CODCAUSA WHERE p.CODUSUARIO IS NOT NULL) x';
        // Indicadores (Ano × Origem × Etapa), direto da tabela (sem a situação das ações)
        $ind = static fn(string $from, string $extraSel, string $extraGroup): string => 'SELECT ' . t570("CONCAT_WS('|', RIGHT(TRIM(o.NRANO), 4), COALESCE($dOa, ''), COALESCE($et, '')$extraGroup)") . ' AS CHAVE, '
            . t570('RIGHT(TRIM(o.NRANO), 4)') . " AS ANO, $dOa AS DSCORIGEMACAO, $et AS ETAPA, COUNT(*) AS TOTAL, "
            . t570("GROUP_CONCAT(DISTINCT o.NRANO ORDER BY o.NRANO SEPARATOR '; ')") . " AS NRANOS$extraSel FROM $from$jOa GROUP BY 1, 2, 3, 4" . ($extraSel !== '' ? ', 7' : '');
        $views = [
            'vw_nc_estatisticas' => $sel,
            'vw_nc_estatisticas_envolvido' => "SELECT v.*, e.CODUSUARIO_ENVOLVIDO FROM vw_nc_estatisticas v JOIN ($env) e ON e.CODOCORRENCIA = v.CODOCORRENCIA",
            'vw_nc_indicadores_totais' => $ind('nc_indicacao_ocorrencia o', '', ''),
            'vw_nc_indicadores_totais_envolvido' => $ind("nc_indicacao_ocorrencia o JOIN ($env) e ON e.CODOCORRENCIA = o.CODOCORRENCIA", ', e.CODUSUARIO_ENVOLVIDO', ", '|', e.CODUSUARIO_ENVOLVIDO"),
        ];
        foreach ($views as $nome => $sql) {
            if ($simular) {
                if (str_starts_with($nome, 'vw_nc_estatisticas_envolvido')) { $e['views'][$nome] = 'será criada'; continue; }
                $t = hrtime(true); $n = (int)$q("SELECT COUNT(*) n FROM ($sql) z")[0]['n'];
                $e['views'][$nome] = "$n linhas (" . (int)round((hrtime(true) - $t) / 1e6) . ' ms); será criada';
                continue;
            }
            $p->exec("CREATE OR REPLACE VIEW `$nome` AS $sql");
            $t = hrtime(true); $n = (int)$q("SELECT COUNT(*) n FROM `$nome`")[0]['n'];
            $e['views'][$nome] = "criada: $n linhas (" . (int)round((hrtime(true) - $t) / 1e6) . ' ms)';
        }
        if (!$simular) {
            $t = hrtime(true); $q('SELECT * FROM vw_nc_estatisticas ORDER BY CODOCORRENCIA DESC LIMIT 25'); $e['pagina_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $t = hrtime(true); $q("SELECT * FROM vw_nc_estatisticas WHERE CATEGORIAS LIKE '%|6|%' ORDER BY CODOCORRENCIA DESC LIMIT 25"); $e['pagina_atraso_ms'] = (int)round((hrtime(true) - $t) / 1e6);
            $um = $q('SELECT CODUSUARIO_ENVOLVIDO u FROM vw_nc_estatisticas_envolvido GROUP BY 1 ORDER BY COUNT(*) DESC LIMIT 1');
            if ($um) { $t = hrtime(true); $q('SELECT * FROM vw_nc_estatisticas_envolvido WHERE CODUSUARIO_ENVOLVIDO = ? ORDER BY CODOCORRENCIA DESC LIMIT 25', [(int)$um[0]['u']]); $e['pagina_usuario_restrito_ms'] = (int)round((hrtime(true) - $t) / 1e6); }
            $sit = $q("SELECT SUM(CATEGORIAS LIKE '%|1|%') s1, SUM(CATEGORIAS LIKE '%|2|%') s2, SUM(CATEGORIAS LIKE '%|3|%') s3, SUM(CATEGORIAS LIKE '%|4|%') s4, SUM(CATEGORIAS LIKE '%|5|%') s5,"
                . " SUM(CATEGORIAS LIKE '%|6|%') s6, SUM(CATEGORIAS LIKE '%|7|%') s7, SUM(CATEGORIAS LIKE '%|8|%') s8, SUM(CATEGORIAS LIKE '%|9|%') s9, SUM(CATEGORIAS LIKE '%|10|%') s10 FROM vw_nc_estatisticas")[0];
            $e['situacoes'] = implode(', ', array_map(static fn($k, $v) => substr($k, 1) . '=' . (int)$v, array_keys($sit), $sit));
        }

        // conferência com o legado (Crown, só leitura): as mesmas contagens da Consolidação do legado (com a regra de atraso da árvore)
        if ($banco === 'gcrown_dbp' && (int)$q("SELECT COUNT(*) n FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'green_crown'")[0]['n'] > 0) {
            try {
                $L = 'green_crown';
                $c = $q("SELECT
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE ETAPA = 'Finalizado') s1,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia n WHERE n.ETAPA <> 'Finalizado' AND EXISTS (SELECT 1 FROM $L.nc_causas c JOIN $L.nc_planodeacao p ON p.CODCAUSA = c.CODCAUSA WHERE c.CODOCORRENCIA = n.CODOCORRENCIA AND p.STATUS < 100)) s2,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE IDENTIFICACAO = '' AND ETAPA <> 'Finalizado') s3,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE ETAPA = 'Com o Gestor') s4,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia n WHERE n.ETAPA <> 'Finalizado' AND EXISTS (SELECT 1 FROM $L.nc_causas c WHERE c.CODOCORRENCIA = n.CODOCORRENCIA AND NOT EXISTS (SELECT 1 FROM $L.nc_planodeacao p WHERE p.CODCAUSA = c.CODCAUSA))) s5,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia n WHERE n.ETAPA <> 'Finalizado' AND EXISTS (SELECT 1 FROM $L.nc_causas c JOIN $L.nc_planodeacao p ON p.CODCAUSA = c.CODCAUSA WHERE c.CODOCORRENCIA = n.CODOCORRENCIA AND p.DATAFINAL < CURDATE() AND (p.STATUS IS NULL OR p.STATUS < 100))) s6,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE ETAPA = 'Em Analise da Causa Raiz') s7,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE ETAPA = 'Recusado pela Avaliacao da Eficacia') s8,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE ETAPA = 'Avaliação da Eficacia') s9,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia WHERE ETAPA = 'Em criação') s10,
                    (SELECT COUNT(*) FROM $L.nc_indicacao_ocorrencia n WHERE n.ETAPA <> 'Finalizado' AND EXISTS (SELECT 1 FROM $L.nc_causas c JOIN $L.nc_planodeacao p ON p.CODCAUSA = c.CODCAUSA WHERE c.CODOCORRENCIA = n.CODOCORRENCIA AND p.DATAFINAL > CURDATE())) s6_regra_antiga_da_consolidacao")[0];
                $e['legado_situacoes'] = implode(', ', array_map(static fn($k, $v) => substr($k, 1) . '=' . (int)$v, array_keys($c), $c));
            } catch (Throwable $x) { $e['legado_situacoes'] = 'falha: ' . mb_substr($x->getMessage(), 0, 200); }
        }

        // permissões: os perfis que veem a Lista geral (só leitura e exportação, como lá)
        $colsPerm = array_map('strtolower', MigracaoCrud::colunas($p, 'permissoes'));
        $leitura = ['pode_visualizar', 'pode_visualizar_total', 'pode_exportar_excel', 'pode_gerar_pdf', 'pode_visualizar_arquivos', 'pode_baixar_arquivos'];
        $mo = MigracaoCrud::primeiro($p, 'menus', ['codigo' => M570_LISTA]);
        foreach (array_keys(M570_MENUS) as $destino) {
            $md = MigracaoCrud::primeiro($p, 'menus', ['codigo' => $destino]);
            if (!$mo) { $e['permissoes'][$destino] = 'empresa sem a Lista geral: nenhuma permissão dada'; continue; }
            if (!$md && !$simular) { $e['permissoes'][$destino] = 'falha: menu não replicado'; $rel['ok'] = false; continue; }
            $feitas = [];
            foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codmenu' => (int)array_change_key_case($mo)['codmenu']]) as $pe) {
                $pe = array_change_key_case($pe);
                if ((int)($pe['pode_visualizar'] ?? 0) !== 1 && (int)($pe['pode_visualizar_total'] ?? 0) !== 1) continue;
                $perfil = (string)(MigracaoCrud::primeiro($p, 'perfis', ['codperfil' => (int)$pe['codperfil']])['codigo'] ?? $pe['codperfil']);
                if ($md && MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pe['codperfil'], 'codmenu' => (int)array_change_key_case($md)['codmenu']])) { $feitas[] = "$perfil (já tinha)"; continue; }
                $nova = ['codperfil' => (int)$pe['codperfil'], 'codmenu' => $md ? (int)array_change_key_case($md)['codmenu'] : 0];
                foreach ($colsPerm as $cp) if (str_starts_with($cp, 'pode_')) $nova[$cp] = in_array($cp, $leitura, true) ? (int)($pe[$cp] ?? 0) : 0;
                if (!$simular) MigracaoCrud::inserir($p, 'permissoes', $nova);
                $feitas[] = $perfil;
            }
            $e['permissoes'][$destino] = ($simular ? 'serão dadas a: ' : 'dadas a: ') . implode(', ', $feitas);
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- ajuda
$escopo = [
    'pt' => '<p>Quem tem "visualizar total" nesta transação vê todas as ocorrências da empresa; os outros perfis veem só as ocorrências em que estão envolvidos (emitente, gestor, responsável ou responsável por ação), como na Lista geral.</p>',
    'en' => '<p>Profiles with "view all" in this transaction see every occurrence of the company; other profiles see only the occurrences they are involved in (issuer, manager, responsible or action owner), as in the General list.</p>',
    'es' => '<p>Quien tiene "visualizar total" en esta transacción ve todas las ocurrencias de la empresa; los demás perfiles ven solo las ocurrencias en las que participan (emisor, gestor, responsable o responsable de acción), como en la Lista general.</p>',
];
$sit = [
    'pt' => '<ul><li><b>Encerradas</b>: etapa Finalizado.</li><li><b>Abertas</b>: não finalizadas e com alguma ação do plano ainda abaixo de 100%.</li><li><b>Sem Ação de Contenção</b>: não finalizadas e sem o sumário da ocorrência.</li><li><b>Sem Análise de Causa Raíz</b>: com o gestor.</li><li><b>Sem Plano de Ação Corretiva e Preventiva</b>: não finalizadas e com causa sem ação.</li><li><b>Com Plano de Ação Em Atraso</b>: não finalizadas e com ação vencida abaixo de 100%.</li><li><b>Sem Análise de Eficácia</b>: em análise da causa raiz.</li><li><b>Recusado pela Avaliação da Eficácia</b>, <b>Em Processo de Avaliação da Eficácia</b> e <b>Em criação</b>: a etapa da ocorrência.</li></ul><p>Uma ocorrência pode estar em mais de uma situação.</p>',
    'en' => '<ul><li><b>Closed</b>: stage Finished.</li><li><b>Open</b>: not finished and with an action plan item still below 100%.</li><li><b>Without Containment Action</b>: not finished and without the occurrence summary.</li><li><b>Without Root Cause Analysis</b>: with the manager.</li><li><b>Without Corrective and Preventive Action Plan</b>: not finished and with a cause without actions.</li><li><b>Action Plan Overdue</b>: not finished and with an overdue action below 100%.</li><li><b>Without Effectiveness Analysis</b>: in root cause analysis.</li><li><b>Refused in the Effectiveness Evaluation</b>, <b>In Effectiveness Evaluation</b> and <b>Being created</b>: the occurrence stage.</li></ul><p>An occurrence may be in more than one situation.</p>',
    'es' => '<ul><li><b>Cerradas</b>: etapa Finalizado.</li><li><b>Abiertas</b>: no finalizadas y con alguna acción del plan todavía por debajo del 100%.</li><li><b>Sin Acción de Contención</b>: no finalizadas y sin el resumen de la ocurrencia.</li><li><b>Sin Análisis de Causa Raíz</b>: con el gestor.</li><li><b>Sin Plan de Acción Correctiva y Preventiva</b>: no finalizadas y con causa sin acciones.</li><li><b>Plan de Acción Atrasado</b>: no finalizadas y con acción vencida por debajo del 100%.</li><li><b>Sin Análisis de Eficacia</b>: en análisis de la causa raíz.</li><li><b>Rechazado en la Evaluación de la Eficacia</b>, <b>En Evaluación de la Eficacia</b> y <b>En creación</b>: la etapa de la ocurrencia.</li></ul><p>Una ocurrencia puede estar en más de una situación.</p>',
];
$AJ = [
    'naoconformidades_estatisticas' => [['pt' => 'Estatísticas', 'en' => 'Statistics', 'es' => 'Estadísticas'], [
        'pt' => '<p>As ocorrências por situação, como a árvore estatística do sistema anterior. Escolha a situação na caixa "Situação" do topo (o número ao lado é quantas ocorrências estão nela); sem escolha, a lista mostra todas. Dê dois cliques numa linha para abrir a ocorrência; a seta ▸ mostra os anexos; o botão de exportar gera o Excel.</p>' . $sit['pt'] . $escopo['pt'],
        'en' => '<p>Occurrences by situation, like the statistics tree of the previous system. Pick the situation in the "Situation" box at the top (the number is how many occurrences are in it); with no choice, the list shows all. Double-click a row to open the occurrence; the ▸ arrow shows the attachments; the export button generates the Excel file.</p>' . $sit['en'] . $escopo['en'],
        'es' => '<p>Las ocurrencias por situación, como el árbol estadístico del sistema anterior. Elija la situación en el cuadro "Situación" superior (el número es cuántas ocurrencias hay); sin elección, la lista muestra todas. Haga doble clic en una fila para abrir la ocurrencia; la flecha ▸ muestra los anexos; el botón de exportar genera el Excel.</p>' . $sit['es'] . $escopo['es']]],
    'naoconformidades_consolidacao' => [['pt' => 'Consolidação das Estatísticas', 'en' => 'Statistics consolidation', 'es' => 'Consolidación de las Estadísticas'], [
        'pt' => '<p>Totais das ocorrências, com gráfico de barras e de pizza, em seis abas, como no sistema anterior: <b>Fase de Solução do Problema</b> (as situações da tela Estatísticas), <b>Área</b>, <b>Classificação</b>, <b>Tipo de Ocorrência</b>, <b>Origem da Ocorrência</b> e <b>Sistema de Gestão</b>. Inclui as encerradas. Os filtros do topo (unidade, tipo e ano) valem para todas as abas. Clique numa barra para destacar a linha na tabela abaixo dela; na aba Fase de Solução do Problema, dois cliques numa linha da tabela abrem a tela Estatísticas com as ocorrências daquela situação.</p>' . $escopo['pt'],
        'en' => '<p>Occurrence totals, with bar and pie charts, in six tabs, as in the previous system: <b>Problem Solving Phase</b> (the situations of the Statistics screen), <b>Area</b>, <b>Classification</b>, <b>Occurrence Type</b>, <b>Occurrence Origin</b> and <b>Management System</b>. Closed ones are included. The filters at the top (unit, type and year) apply to all tabs. Click a bar to highlight its row in the table below; in the Problem Solving Phase tab, double-click a table row to open the Statistics screen with the occurrences of that situation.</p>' . $escopo['en'],
        'es' => '<p>Totales de las ocurrencias, con gráfico de barras y de torta, en seis pestañas, como en el sistema anterior: <b>Fase de Solución del Problema</b> (las situaciones de la pantalla Estadísticas), <b>Área</b>, <b>Clasificación</b>, <b>Tipo de Ocurrencia</b>, <b>Origen de la Ocurrencia</b> y <b>Sistema de Gestión</b>. Incluye las cerradas. Los filtros superiores (unidad, tipo y año) valen para todas las pestañas. Haga clic en una barra para destacar su fila en la tabla de abajo; en la pestaña Fase de Solución del Problema, doble clic en una fila de la tabla abre la pantalla Estadísticas con las ocurrencias de esa situación.</p>' . $escopo['es']]],
    'naoconformidades_indicadores' => [['pt' => 'Indicadores de não conformidades', 'en' => 'Nonconformity indicators', 'es' => 'Indicadores de no conformidades'], [
        'pt' => '<p>Total de ocorrências por <b>Ano</b>, <b>Origem da ocorrência</b> e <b>Etapa</b>, com os números (NR/Ano) de cada grupo na coluna Ocorrências, como no sistema anterior. Abre já carregado (no sistema anterior era preciso clicar em Carregar) e não altera nenhuma ocorrência. Filtre pelas colunas e use o botão de exportar para gerar o Excel.</p>' . $escopo['pt'],
        'en' => '<p>Total of occurrences by <b>Year</b>, <b>Occurrence origin</b> and <b>Stage</b>, with the numbers (NR/Year) of each group in the Occurrences column, as in the previous system. It opens already loaded and does not change any occurrence. Filter by the columns and use the export button to generate the Excel file.</p>' . $escopo['en'],
        'es' => '<p>Total de ocurrencias por <b>Año</b>, <b>Origen de la ocurrencia</b> y <b>Etapa</b>, con los números (NR/Año) de cada grupo en la columna Ocurrencias, como en el sistema anterior. Abre ya cargado y no modifica ninguna ocurrencia. Filtre por las columnas y use el botón de exportar para generar el Excel.</p>' . $escopo['es']]],
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach ($AJ as $tr => [$TIT, $H]) {
        $x = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            if ((string)($x['texto_' . $lg] ?? '') !== $H[$lg]) $d['texto_' . $lg] = $H[$lg];
            if ((string)($x['titulo_' . $lg] ?? '') !== $TIT[$lg]) $d['titulo_' . $lg] = $TIT[$lg];
        }
        if (!$x) { $rel['ajuda'][$tr] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); }
        else { $rel['ajuda'][$tr] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada'; if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d + ['ativo' => 1]); }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
