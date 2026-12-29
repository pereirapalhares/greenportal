<?php
declare(strict_types=1);

/*
 * Diagnóstico (29/12/2026, só leitura) — etapa 1 da adaptação de Não Conformidades ao legado:
 *  - definição no legado (hpr_configuracoes) de ncRelatorioClientes e atecRelatorio (campos, rótulos, consulta);
 *  - menu de Não Conformidades do greenportal (universal), para montar as pastas do legado;
 *  - views vlistadeocorrenciasnc / vminhasocorrenciasnc da Crown (colunas) e tabelas de apoio de cliente/fornecedor;
 *  - contagens por tipo (1 fornecedor, 2 cliente, 6 assistência técnica) no greenportal e no legado.
 * Uso: php scripts\diagnostico-nc-etapa1-legado.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'nc-etapa1-legado'];
$corta = static fn($v, int $n = 4000): string => mb_substr((string)$v, 0, $n);
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $emp = $cat->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };

    // 1) legado: configuração das transações
    foreach (['ncRelatorioClientes', 'atecRelatorio'] as $tr) {
        try {
            $t = $q('SELECT * FROM hpr_configuracoes.configuracoes_transacoes WHERE dsctransacao = ?', [$tr]);
            if (!$t) { $rel['legado'][$tr] = 'não encontrada'; continue; }
            $o = [];
            foreach ($t[0] as $k => $v) { if ($v === null || $v === '' || preg_match('/senha|pass|token/i', (string)$k)) continue; $o[$k] = $corta($v); }
            $grids = $q('SELECT * FROM hpr_configuracoes.configuracoes_grids WHERE codtransacao = ? ORDER BY orderdocampo', [(int)$t[0]['codtransacao']]);
            $o['grids'] = array_map(static function ($g) use ($corta) {
                $x = []; foreach ($g as $k => $v) { if ($v === null || $v === '') continue; $x[] = $k . '=' . $corta($v, 300); } return implode(' | ', $x);
            }, $grids);
            $rel['legado'][$tr] = $o;
        } catch (Throwable $x) { $rel['legado'][$tr] = 'falha: ' . $x->getMessage(); }
    }

    // 2) menu do greenportal (universal), módulo NAO_CONFORMIDADES
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $s = $u->prepare("SELECT codmenu, codmenu_pai, codigo, label, url, nivel, ordem, icone, ativo FROM menus WHERE modulo = 'NAO_CONFORMIDADES' OR codigo LIKE 'NAO_CONF%' ORDER BY nivel, codmenu_pai, ordem");
    $s->execute();
    $rel['menu_greenportal'] = array_map(static fn($r) => implode(' | ', array_map(static fn($k, $v) => "$k=$v", array_keys($r), $r)), $s->fetchAll(PDO::FETCH_ASSOC));
    $s = $u->prepare("SELECT codmenu, codigo, label, nivel, ordem FROM menus WHERE codmenu IN (SELECT codmenu_pai FROM menus WHERE modulo = 'NAO_CONFORMIDADES')");
    $s->execute(); $rel['menu_pais'] = $s->fetchAll(PDO::FETCH_ASSOC);

    // 3) views e tabelas na Crown
    foreach (['vlistadeocorrenciasnc', 'vminhasocorrenciasnc', 'vw_nc_ocorrencia'] as $v)
        $rel['views'][$v] = implode(',', array_column($q('SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$v]), 'c'));
    $def = $q("SELECT VIEW_DEFINITION d FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vlistadeocorrenciasnc'");
    $rel['vlistadeocorrenciasnc_def'] = $corta($def[0]['d'] ?? '', 6000);
    $def = $q("SELECT VIEW_DEFINITION d FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vminhasocorrenciasnc'");
    $rel['vminhasocorrenciasnc_def'] = $corta($def[0]['d'] ?? '', 6000);
    foreach (['nc_clientes', 'nc_unidadesdocliente', 'nc_tamanho_da_lata', 'nc_tipo_de_tampa', 'nc_tipo_de_reclamacao', 'nc_tipodedocumento', 'nc_produtos', 'fo_fornecedores', 'nc_classificacao_fornecedor', 'nc_categorias', 'nc_listadistribuicaoxcategoria'] as $t) {
        $c = $q('SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]);
        $n = $c[0]['c'] ? (int)$q("SELECT COUNT(*) n FROM `$t`")[0]['n'] : null;
        $rel['tabelas'][$t] = $c[0]['c'] ? "$n linhas: " . $c[0]['c'] : 'não existe';
    }
    $rel['nc_categorias'] = $q('SELECT * FROM nc_categorias');
    $rel['funcoes'] = array_column($q("SELECT ROUTINE_NAME r FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND (ROUTINE_NAME LIKE 'getNC%' OR ROUTINE_NAME LIKE 'getStatusPlano%' OR ROUTINE_NAME LIKE 'fn_nc%')"), 'r');
    $rel['procs_categoria'] = array_column($q("SELECT ROUTINE_NAME r FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME LIKE '%categ%'"), 'r');
    $rel['views_categoria'] = array_column($q("SELECT TABLE_NAME t FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '%categ%'"), 't');
    foreach (['gcrown_dbp', 'green_crown'] as $b) {
        try { $rel['por_tipo'][$b] = $q("SELECT CODTIPONAOCONFORMIDADE tipo, COUNT(*) n, SUM(ETAPA <> 'Finalizado') abertas FROM `$b`.nc_indicacao_ocorrencia GROUP BY 1 ORDER BY 1"); }
        catch (Throwable $x) { $rel['por_tipo'][$b] = 'falha: ' . $x->getMessage(); }
    }
    $rel['tipos'] = $q('SELECT * FROM nc_tipo_de_naoconformidade');
    // cliente: gravado por nome; fornecedor: por código
    $rel['clientes_sem_cadastro'] = (int)$q("SELECT COUNT(*) n FROM nc_indicacao_ocorrencia o WHERE o.CODTIPONAOCONFORMIDADE = 2 AND COALESCE(o.DSCCLIENTE,'') <> '' AND NOT EXISTS (SELECT 1 FROM nc_clientes c WHERE c.dsccliente = o.DSCCLIENTE)")[0]['n'];
    $t0 = hrtime(true); $q('SELECT * FROM vlistadeocorrenciasnc ORDER BY CODOCORRENCIA DESC LIMIT 25'); $rel['vlista_pagina_ms'] = (int)round((hrtime(true) - $t0) / 1e6);
    // categorias no sincronismo: vínculos que faltam
    try { $rel['categoria_vinculos_faltando'] = $q('SELECT l.CODLISTA, l.CODCATEGORIA FROM green_crown.nc_listadistribuicaoxcategoria l WHERE NOT EXISTS (SELECT 1 FROM nc_listadistribuicaoxcategoria g WHERE g.CODLISTA = l.CODLISTA AND g.CODCATEGORIA = l.CODCATEGORIA) LIMIT 60'); }
    catch (Throwable $x) { $rel['categoria_vinculos_faltando'] = 'falha: ' . $x->getMessage(); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
