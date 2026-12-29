<?php
declare(strict_types=1);

/*
 * Diagnóstico (29/12/2026, só leitura) — menu de Não Conformidades do legado, para recriar a mesma estrutura no greenportal
 * (pastas Planejamentos, Assistência Técnica, Clientes não conformidades e Não Conformidade, com os mesmos nomes) e descobrir
 * para onde apontam Solicitações, Minha solicitações, Indicadores de não conformidades e Categorias (abrem em branco para a
 * Nathalia). Também lista as colunas de fornecedor/cliente das ocorrências na Crown (gcrown_dbp e green_crown).
 * Uso: php scripts\diagnostico-nc-menu-legado.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'nc-menu-legado'];
$nomes = ['Planejamentos', 'Nova ocorrência PL', 'Minhas Ocorrências PL', 'Assistência Técnica', 'Nova ocorrência AT', 'Minhas ocorrências AT', 'Relatório AT',
    'Clientes não conformidades', 'Nova não conformidades Cliente', 'Minhas não conformidades Cliente', 'Solicitações', 'Minha solicitações', 'Relatorio de Não conformidades Clientes',
    'Não Conformidade', 'Administração NC', 'Alterar Data da ocorrencia', 'Alterar Responsavel', 'Alterar Gestor', 'Alterar Etapa', 'Alterar ocorrencia',
    'Alterar Ação Imediata e Análise da Abrangência', 'Alterar lista e unidades', 'Participantes', 'Setores', 'Tipo de Ocorrência', 'Origem da Ocorrência', 'Sistema de Gestão',
    'Classificação', 'Tipos de Causas', 'Lista de distribuição', 'Categorias', 'Administração NC Clientes', 'Unidades do cliente', 'Clientes', 'Tipos do documento', 'Produtos',
    'Tamanho da lata', 'Tipo de tampa', 'Tipo de reclamação', 'Alteração do cliente', 'Administração NC Fornecedores', 'Alterar fornecedor', 'Alterar a quantidade',
    'Classificação de fornecedores', 'Nova Ocorrência.', 'da Empresa', 'do Cliente', 'do Fornecedor', 'Planejamento', 'Minhas Ocorrências NC', 'Lista Geral de Ocorrências',
    'Lista de Ocorrências', 'Ocorrencias por etapa', 'Ocorrencias por fornecedor', 'Ocorrencias por cliente', 'Estatísticas', 'Consolidação das Estatísticas',
    'Relatório de pendencias', 'Indicadores de não conformidades'];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    // tabelas de menu do legado (qualquer banco *seguranca* ou green_universal com tabela menu*)
    $tabs = $q("SELECT TABLE_SCHEMA s, TABLE_NAME t FROM information_schema.TABLES WHERE (TABLE_SCHEMA LIKE '%seguranca%' OR TABLE_SCHEMA IN ('green_universal','green_crown'))
                AND (TABLE_NAME LIKE 'menu%' OR TABLE_NAME LIKE '%_menu%' OR TABLE_NAME LIKE 'hpr_config%' OR TABLE_NAME LIKE 'configuracoes_transac%') ORDER BY 1, 2");
    $rel['tabelas_menu'] = array_map(static fn($r) => $r['s'] . '.' . $r['t'], $tabs);
    $ph = implode(',', array_fill(0, count($nomes), '?'));
    foreach ($tabs as $tb) {
        $cols = $q('SELECT COLUMN_NAME c, DATA_TYPE d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$tb['s'], $tb['t']]);
        $txt = array_values(array_map(static fn($c) => $c['c'], array_filter($cols, static fn($c) => in_array($c['d'], ['varchar', 'char', 'text', 'mediumtext', 'longtext', 'tinytext'], true))));
        $chave = $tb['s'] . '.' . $tb['t'];
        $rel['colunas'][$chave] = implode(',', array_map(static fn($c) => $c['c'], $cols));
        if (!$txt) continue;
        $onde = implode(' OR ', array_map(static fn($c) => "CONVERT(`$c` USING utf8mb4) IN ($ph)", $txt));
        $args = []; foreach ($txt as $_) foreach ($nomes as $n) $args[] = $n;
        try {
            $rows = $q("SELECT * FROM `{$tb['s']}`.`{$tb['t']}` WHERE $onde LIMIT 400", $args);
            $rel['itens'][$chave] = array_map(static function ($r) {
                $o = [];
                foreach ($r as $k => $v) { if ($v === null || $v === '') continue; if (preg_match('/senha|pass|token/i', (string)$k)) continue; $o[] = $k . '=' . mb_substr((string)$v, 0, 160); }
                return implode(' | ', $o);
            }, $rows);
        } catch (Throwable $x) { $rel['itens'][$chave] = 'falha: ' . mb_substr($x->getMessage(), 0, 200); }
    }
    // colunas de fornecedor/cliente das ocorrências
    foreach (['gcrown_dbp', 'green_crown'] as $b) {
        $rel['ocorrencia_colunas'][$b] = implode(',', array_column($q("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'nc_indicacao_ocorrencia'
            AND (COLUMN_NAME LIKE '%FORNEC%' OR COLUMN_NAME LIKE '%CLIENT%' OR COLUMN_NAME LIKE '%DOCUMENTO%' OR COLUMN_NAME LIKE '%RECLAMA%' OR COLUMN_NAME LIKE '%PROCED%'
            OR COLUMN_NAME LIKE '%SEGURANCA%' OR COLUMN_NAME LIKE '%PRODUTO%' OR COLUMN_NAME LIKE '%LATA%' OR COLUMN_NAME LIKE '%TAMPA%' OR COLUMN_NAME LIKE '%QUANT%' OR COLUMN_NAME LIKE '%CATEG%')", [$b]), 'c'));
    }
    $rel['tabelas_nc_cliente_fornecedor'] = array_map(static fn($r) => $r['s'] . '.' . $r['t'] . ' (' . $r['n'] . ')', $q("SELECT TABLE_SCHEMA s, TABLE_NAME t, TABLE_ROWS n FROM information_schema.TABLES
        WHERE TABLE_SCHEMA IN ('gcrown_dbp','green_crown') AND (TABLE_NAME LIKE 'nc_%client%' OR TABLE_NAME LIKE 'nc_%fornec%' OR TABLE_NAME LIKE 'nc_%solicita%' OR TABLE_NAME LIKE 'nc_%categ%'
        OR TABLE_NAME LIKE 'nc_%indicador%' OR TABLE_NAME LIKE 'sc_%' OR TABLE_NAME LIKE 'fo_fornecedor' OR TABLE_NAME LIKE 'nc_unidade%') ORDER BY 1, 2"));
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
