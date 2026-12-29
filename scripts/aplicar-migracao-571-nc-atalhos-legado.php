<?php
declare(strict_types=1);

/*
 * Migração 571 (29/12/2026) — Não Conformidades: etapas 3 e 4 da adaptação ao legado (decisão do usuário: a Nathalia encontra no
 * greenportal as mesmas transações do legado, com os mesmos nomes e na mesma estrutura de pastas, mas com melhorias).
 * Etapa 3 — Assistência Técnica › Relatório AT (legado: transação atecRelatorio): NCs do tipo 6 com as colunas do legado, sobre
 *   vw_nc_estatisticas (views vw_nc_relatorio_at e _envolvido; mesmo escopo da Lista geral). O "Relatório da ocorrência" do legado
 *   é o botão de PDF.
 * Etapa 4 — atalhos com o nome do legado para o que o greenportal já tem com outro nome (abrem a mesma tela; a permissão inicial
 *   é a mesma da tela de destino, que continua conferindo a própria permissão):
 *   pastas Planejamentos (Nova ocorrência PL, Minhas Ocorrências PL) e Assistência Técnica (Nova ocorrência AT, Minhas ocorrências
 *   AT, Relatório AT); na pasta Clientes não conformidades: Nova não conformidades Cliente, Minhas não conformidades Cliente,
 *   Solicitações e Minha solicitações (no legado, os dois últimos são o Planejamento); na raiz: Lista de Ocorrências e Ocorrencias
 *   por etapa (Lista geral), na ordem do legado; em Administração › Ocorrências: as telas "Alterar …" do legado, que abrem a
 *   Correção de ocorrência com o campo daquela tela destacado (?foco=).
 *   "Minhas … PL/AT/Cliente" abrem Minhas ocorrências já filtrada pelo tipo.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-571-nc-atalhos-legado.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '571', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => [], 'ordem' => [], 'empresas' => []];

$minhas = static fn(string $tipo): string => '/principal/naoconformidades_minhasocorrencias.php?filtros='
    . rawurlencode(json_encode(['DSCTIPONAOCONFORMIDADE' => ['value' => $tipo, 'exact' => true]], JSON_UNESCAPED_UNICODE));
$cor = static fn(string $foco): string => '/principal/naoconformidades_correcao.php?foco=' . $foco;
const M571_ROOT = 'NAO_CONFORMIDADES';
const M571_ADM_OC = 'NAO_CONFORMIDADES_ADM_OCORRENCIAS';
const M571_PASTA_CLI = 'NAO_CONFORMIDADES_PASTA_CLIENTES';
// código => [pai, rótulo pt, en, es, url (null = pasta), ordem, ícone, permissões copiadas de (menu de destino; null = pasta)]
$M = [
    'NAO_CONFORMIDADES_PASTA_PLANEJAMENTOS' => [M571_ROOT, 'Planejamentos', 'Planning', 'Planificaciones', null, 26, 'bi-calendar2-check', null],
    'NAO_CONFORMIDADES_PASTA_AT' => [M571_ROOT, 'Assistência Técnica', 'Technical Assistance', 'Asistencia Técnica', null, 27, 'bi-tools', null],
    'NAO_CONFORMIDADES_PL_NOVA' => ['NAO_CONFORMIDADES_PASTA_PLANEJAMENTOS', 'Nova ocorrência PL', 'New PL occurrence', 'Nueva ocurrencia PL', '/principal/naoconformidades_novaocorrenciaplanejamento.php', 1, 'bi-plus-circle', 'NAO_CONFORMIDADES_NOVA_OCORRENCIA_PLANEJAMENTO'],
    'NAO_CONFORMIDADES_PL_MINHAS' => ['NAO_CONFORMIDADES_PASTA_PLANEJAMENTOS', 'Minhas Ocorrências PL', 'My PL occurrences', 'Mis ocurrencias PL', $minhas('Planejamento'), 10, 'bi-person-lines-fill', 'NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'],
    'NAO_CONFORMIDADES_AT_NOVA' => ['NAO_CONFORMIDADES_PASTA_AT', 'Nova ocorrência AT', 'New AT occurrence', 'Nueva ocurrencia AT', '/principal/naoconformidades_novaocorrenciaassistencia.php', 1, 'bi-plus-circle', 'NAO_CONFORMIDADES_NOVA_OCORRENCIA_ASSISTENCIA'],
    'NAO_CONFORMIDADES_AT_MINHAS' => ['NAO_CONFORMIDADES_PASTA_AT', 'Minhas ocorrências AT', 'My AT occurrences', 'Mis ocurrencias AT', $minhas('Assistência Técnica'), 2, 'bi-person-lines-fill', 'NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'],
    'NAO_CONFORMIDADES_RELATORIO_AT' => ['NAO_CONFORMIDADES_PASTA_AT', 'Relatório AT', 'AT Report', 'Informe AT', '/principal/naoconformidades_relatorioat.php', 3, 'bi-file-earmark-text', 'NAO_CONFORMIDADES_LISTA_OCORRENCIAS:leitura'],
    'NAO_CONFORMIDADES_CLI_NOVA' => [M571_PASTA_CLI, 'Nova não conformidades Cliente', 'New customer nonconformity', 'Nueva no conformidad de Cliente', '/principal/naoconformidades_novaocorrenciacliente.php', 1, 'bi-plus-circle', 'NAO_CONFORMIDADES_NOVA_OCORRENCIA_CLIENTE'],
    'NAO_CONFORMIDADES_CLI_MINHAS' => [M571_PASTA_CLI, 'Minhas não conformidades Cliente', 'My customer nonconformities', 'Mis no conformidades de Cliente', $minhas('do Cliente'), 2, 'bi-person-lines-fill', 'NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'],
    'NAO_CONFORMIDADES_CLI_SOLICITACOES' => [M571_PASTA_CLI, 'Solicitações', 'Requests', 'Solicitudes', '/principal/naoconformidades_novaocorrenciaplanejamento.php', 3, 'bi-envelope-plus', 'NAO_CONFORMIDADES_NOVA_OCORRENCIA_PLANEJAMENTO'],
    'NAO_CONFORMIDADES_CLI_MINHA_SOLICITACOES' => [M571_PASTA_CLI, 'Minha solicitações', 'My Requests', 'Mis solicitudes', $minhas('Planejamento'), 4, 'bi-envelope-check', 'NAO_CONFORMIDADES_MINHAS_OCORRENCIAS'],
    'NAO_CONFORMIDADES_LISTA_DE_OCORRENCIAS' => [M571_ROOT, 'Lista de Ocorrências', 'Occurrence list', 'Lista de Ocurrencias', '/principal/naoconformidades_listageralocorrencias.php', 11, 'bi-list-ul', 'NAO_CONFORMIDADES_LISTA_OCORRENCIAS'],
    'NAO_CONFORMIDADES_POR_ETAPA' => [M571_ROOT, 'Ocorrencias por etapa', 'Occurrences by stage', 'Ocurrencias por etapa', '/principal/naoconformidades_listageralocorrencias.php', 12, 'bi-signpost-split', 'NAO_CONFORMIDADES_LISTA_OCORRENCIAS'],
    'NAO_CONFORMIDADES_ALT_DATA' => [M571_ADM_OC, 'Alterar Data da ocorrencia', 'Change occurrence date', 'Cambiar fecha de la ocurrencia', $cor('DATA_OCORRENCIA'), 10, 'bi-calendar-event', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_RESPONSAVEL' => [M571_ADM_OC, 'Alterar Responsavel', 'Change responsible', 'Cambiar responsable', $cor('CODUSUARIO_RESPONSAVEL'), 11, 'bi-person-gear', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_GESTOR' => [M571_ADM_OC, 'Alterar Gestor', 'Change manager', 'Cambiar gestor', $cor('CODUSUARIO_GESTOR'), 12, 'bi-person-check', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_EMITENTE' => [M571_ADM_OC, 'Alterar Emitente', 'Change issuer', 'Cambiar emisor', $cor('CODUSUARIO_EMISSOR'), 13, 'bi-person', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_ETAPA' => [M571_ADM_OC, 'Alterar Etapa', 'Change stage', 'Cambiar etapa', $cor('ETAPA'), 14, 'bi-signpost', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_OCORRENCIA' => [M571_ADM_OC, 'Alterar ocorrencia', 'Change occurrence', 'Cambiar ocurrencia', $cor('IDENTIFICACAO,DESCRICAO'), 15, 'bi-pencil', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_ACAO_IMEDIATA' => [M571_ADM_OC, 'Alterar Ação Imediata e Análise da Abrangência', 'Change immediate action and scope analysis', 'Cambiar acción inmediata y análisis del alcance', $cor('PROVIDENCIA,ANALISE_ABRANGENCIA'), 16, 'bi-lightning', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_LISTA_UNIDADES' => [M571_ADM_OC, 'Alterar lista e unidades', 'Change list and units', 'Cambiar lista y unidades', $cor('listadedistribuicao,codunidade'), 17, 'bi-people', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_CLIENTE' => [M571_ADM_OC, 'Alteração do cliente', 'Customer change', 'Cambio del cliente', $cor('DSCCLIENTE'), 18, 'bi-buildings', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_FORNECEDOR' => [M571_ADM_OC, 'Alterar fornecedor', 'Change supplier', 'Cambiar proveedor', $cor('CODFORNECEDOR'), 19, 'bi-truck', 'NAO_CONFORMIDADES_CORRECAO'],
    'NAO_CONFORMIDADES_ALT_QUANTIDADE' => [M571_ADM_OC, 'Alterar a quantidade', 'Change the quantity', 'Cambiar la cantidad', $cor('QTDENVOLVIDA,QTDDEVOLVIDA'), 20, 'bi-123', 'NAO_CONFORMIDADES_CORRECAO'],
];
// Ordem do legado na raiz: Lista geral, Lista de Ocorrências, por etapa, por fornecedor, por cliente, Estatísticas, Consolidação, Relatório de pendências, Indicadores
$REORDENAR = ['NAO_CONFORMIDADES_OCORRENCIAS_POR_FORNECEDOR' => 13, 'NAO_CONFORMIDADES_OCORRENCIAS_POR_CLIENTE' => 14, 'NAO_CONFORMIDADES_ESTATISTICAS' => 15,
    'NAO_CONFORMIDADES_CONSOLIDACAO' => 16, 'NAO_CONFORMIDADES_RELATORIO_PENDENCIAS' => 17, 'NAO_CONFORMIDADES_INDICADORES' => 18];

function t571(string $x): string { return "(CONVERT($x USING utf8mb4) COLLATE utf8mb4_0900_ai_ci)"; }
$cat = new MenuCatalogoService(GreenPortalDatabase::env());

// ---------------------------------------------------------------- menus (universal → empresas)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $menu = static function (string $codigo) use ($u): ?array { $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $codigo]); return $m ? array_change_key_case($m) : null; };
    foreach ($M as $codigo => [$pai, $pt, $en, $es, $url, $ordem, $icone]) {
        $mp = $menu($pai);
        if (!$mp && !$simular) throw new RuntimeException("pai $pai não existe no universal");
        $atual = $menu($codigo);
        if ($simular) { $rel['menus'][$codigo] = $atual ? 'já existe (codmenu ' . $atual['codmenu'] . ')' : "será criado: $pt" . ($mp ? '' : " (dentro de $pai, criada antes)"); continue; }
        $g = $cat->gravar(['codmenu_pai' => (int)$mp['codmenu'], 'modulo' => 'NAO_CONFORMIDADES', 'codigo' => $codigo, 'label' => $pt, 'label_pt' => $pt, 'label_en' => $en, 'label_es' => $es,
            'url' => $url, 'nivel' => (int)$mp['nivel'] + 1, 'ordem' => $ordem, 'icone' => $icone, 'ativo' => 1], $atual ? (int)$atual['codmenu'] : null);
        $rel['menus'][$codigo] = ($atual ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . ')';
        foreach ($g['empresas'] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menus_empresas'][$b][] = "$codigo: falha: " . substr((string)$r, 6); }
    }
    foreach ($REORDENAR as $codigo => $ordem) {
        $atual = $menu($codigo);
        if (!$atual) { $rel['ordem'][$codigo] = 'não existe'; continue; }
        if ((int)$atual['ordem'] === $ordem) { $rel['ordem'][$codigo] = "já na ordem $ordem"; continue; }
        if ($simular) { $rel['ordem'][$codigo] = 'ordem ' . $atual['ordem'] . " → $ordem"; continue; }
        $cat->gravar(['codigo' => $codigo, 'ordem' => $ordem], (int)$atual['codmenu']);
        $rel['ordem'][$codigo] = 'ordem ' . $atual['ordem'] . " → $ordem";
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['menus']['falha'] = $x->getMessage(); }

// ---------------------------------------------------------------- cada empresa: views do Relatório AT e permissões
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ?', [strtolower($t)])[0]['n'] > 0;
        if (!$existe('vw_nc_estatisticas') || !$existe('vw_nc_estatisticas_envolvido')) { $rel['empresas'][$banco] = 'sem as views da migração 570: ignorada'; continue; }
        $temPass = (int)$q("SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nc_indicacao_ocorrencia' AND LOWER(COLUMN_NAME) = 'pass_pela_nanalise_eficacia'")[0]['n'] > 0;
        $pass = $temPass ? t571('o.pass_pela_nanalise_eficacia') : 'NULL';
        foreach (['vw_nc_relatorio_at' => 'vw_nc_estatisticas', 'vw_nc_relatorio_at_envolvido' => 'vw_nc_estatisticas_envolvido'] as $nome => $base) {
            $sql = "SELECT v.*, $pass AS PASS_PELA_NANALISE_EFICACIA FROM `$base` v JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = v.CODOCORRENCIA WHERE v.CODTIPONAOCONFORMIDADE = 6";
            if ($simular) { $e['views'][$nome] = (int)$q("SELECT COUNT(*) n FROM ($sql) z")[0]['n'] . ' linhas; será criada'; continue; }
            $p->exec("CREATE OR REPLACE VIEW `$nome` AS $sql");
            $t = hrtime(true); $n = (int)$q("SELECT COUNT(*) n FROM `$nome`")[0]['n'];
            $e['views'][$nome] = "criada: $n linhas (" . (int)round((hrtime(true) - $t) / 1e6) . ' ms)';
        }
        if (!$simular) { $t = hrtime(true); $q('SELECT * FROM vw_nc_relatorio_at ORDER BY CODOCORRENCIA DESC LIMIT 25'); $e['pagina_ms'] = (int)round((hrtime(true) - $t) / 1e6); }
        if ($banco === 'gcrown_dbp') try { $e['legado_tipo6'] = (int)$q('SELECT COUNT(*) n FROM green_crown.nc_indicacao_ocorrencia WHERE CODTIPONAOCONFORMIDADE = 6')[0]['n']; } catch (Throwable) {}

        // permissões: as mesmas da tela de destino (pastas não precisam)
        $colsPerm = array_map('strtolower', MigracaoCrud::colunas($p, 'permissoes'));
        $leitura = ['pode_visualizar', 'pode_visualizar_total', 'pode_exportar_excel', 'pode_gerar_pdf', 'pode_visualizar_arquivos', 'pode_baixar_arquivos'];
        foreach ($M as $destino => $def) {
            $origem = $def[7];
            if ($origem === null) continue;
            [$origem, $modo] = array_pad(explode(':', $origem), 2, '');
            $mo = MigracaoCrud::primeiro($p, 'menus', ['codigo' => $origem]);
            $md = MigracaoCrud::primeiro($p, 'menus', ['codigo' => $destino]);
            if (!$mo) { $e['permissoes'][$destino] = "empresa sem $origem: nenhuma"; continue; }
            if (!$md && !$simular) { $e['permissoes'][$destino] = 'falha: menu não replicado'; $rel['ok'] = false; continue; }
            $n = 0; $ja = 0;
            foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codmenu' => (int)array_change_key_case($mo)['codmenu']]) as $pe) {
                $pe = array_change_key_case($pe);
                if ((int)($pe['pode_visualizar'] ?? 0) !== 1 && (int)($pe['pode_visualizar_total'] ?? 0) !== 1 && (int)($pe['pode_incluir'] ?? 0) !== 1) continue;
                if ($md && MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pe['codperfil'], 'codmenu' => (int)array_change_key_case($md)['codmenu']])) { $ja++; continue; }
                $nova = ['codperfil' => (int)$pe['codperfil'], 'codmenu' => $md ? (int)array_change_key_case($md)['codmenu'] : 0];
                foreach ($colsPerm as $cp) if (str_starts_with($cp, 'pode_')) $nova[$cp] = ($modo !== 'leitura' || in_array($cp, $leitura, true)) ? (int)($pe[$cp] ?? 0) : 0;
                if (!$simular) MigracaoCrud::inserir($p, 'permissoes', $nova);
                $n++;
            }
            $e['permissoes'][$destino] = ($simular ? "serão dadas a $n perfil(is)" : "dadas a $n perfil(is)") . ($ja ? " ($ja já tinham)" : '');
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- ajuda do Relatório AT
$H = [
    'pt' => '<p>As não conformidades de <b>Assistência Técnica</b>, com as mesmas colunas do Relatório AT do sistema anterior (unidade, NR/Ano, sumário, descrição, etapa, gestor, responsável, emitente, área, classificação, tipo e origem da ocorrência e se passa pela avaliação da eficácia). Abre já carregado; filtre pelas colunas. Dois cliques numa linha abrem a ocorrência; a seta ▸ mostra os anexos (a antiga coluna Arquivo); o botão de PDF gera o relatório da ocorrência para imprimir; o de exportar gera o Excel.</p>'
        . '<p>Quem tem "visualizar total" nesta transação vê todas as ocorrências; os outros perfis veem só as ocorrências em que estão envolvidos, como na Lista geral.</p>',
    'en' => '<p>The <b>Technical Assistance</b> nonconformities, with the same columns as the AT Report of the previous system (unit, NR/Year, summary, description, stage, manager, responsible, issuer, area, classification, occurrence type and origin and whether it goes through the effectiveness evaluation). It opens already loaded; filter by the columns. Double-click a row to open the occurrence; the ▸ arrow shows the attachments (the old File column); the PDF button generates the occurrence report to print; the export button generates the Excel file.</p>'
        . '<p>Profiles with "view all" in this transaction see every occurrence; other profiles see only the occurrences they are involved in, as in the General list.</p>',
    'es' => '<p>Las no conformidades de <b>Asistencia Técnica</b>, con las mismas columnas del Informe AT del sistema anterior (unidad, NR/Año, resumen, descripción, etapa, gestor, responsable, emisor, área, clasificación, tipo y origen de la ocurrencia y si pasa por la evaluación de la eficacia). Abre ya cargado; filtre por las columnas. Doble clic en una fila abre la ocurrencia; la flecha ▸ muestra los anexos (la antigua columna Archivo); el botón de PDF genera el informe de la ocurrencia para imprimir; el de exportar genera el Excel.</p>'
        . '<p>Quien tiene "visualizar total" en esta transacción ve todas las ocurrencias; los demás perfiles ven solo las ocurrencias en las que participan, como en la Lista general.</p>',
];
$TIT = ['pt' => 'Relatório AT', 'en' => 'AT Report', 'es' => 'Informe AT'];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $tr = 'naoconformidades_relatorioat';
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
