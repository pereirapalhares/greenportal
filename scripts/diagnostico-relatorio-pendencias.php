<?php
declare(strict_types=1);

/*
 * Diagnóstico (28/12/2026, só leitura) — para o "Relatório de pendencias" no greenportal (igual ao legado
 * newlegislacao/configuracoes/PendenciasPlanodeAcao.php + processos/pendencias/pendencias.php):
 * colunas das tabelas usadas pelo legado no gcrown_dbp, onde está a legislação, acesso por unidade, perfis e o menu da Lista geral.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'relatorio-pendencias', 'banco' => 'gcrown_dbp'];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $p = $cat->empresas()['gcrown_dbp'] ?? null;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = static function (PDO $db, string $sql, array $a = []): array { $s = $db->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $tabs = ['nc_planodeacao', 'nc_causas', 'nc_indicacao_ocorrencia', 'nc_origemacao', 'unidades', 'usuarios', 'nc_classificacao_fornecedor', 'nc_tipoocorrencia',
        'mm_planodeacao', 'mm_monitoramento', 'mm_equipamento', 'planodeacao', 'legislacaoxsituacao', 'li_planodeacao', 'li_condicionantes', 'li_licencas',
        'usuariosxunidades', 'perfis', 'permissoes', 'menus', 'pendencias_planodeacao'];
    foreach ($tabs as $t) {
        $c = $q($p, 'SELECT COLUMN_NAME c, TABLE_NAME t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ? ORDER BY ORDINAL_POSITION', [$t]);
        if (!$c) { $rel['tabelas'][$t] = 'não existe'; continue; }
        $nome = $c[0]['t'];
        $n = (int)$q($p, "SELECT COUNT(*) n FROM `$nome`")[0]['n'];
        $rel['tabelas'][$t] = $nome . ' (' . $n . ' linhas): ' . implode(',', array_column($c, 'c'));
    }
    $rel['legislacao_em'] = array_map(static fn($r) => $r['TABLE_SCHEMA'] . '.' . $r['TABLE_NAME'] . ' ' . $r['TABLE_TYPE'],
        $q($p, "SELECT t.TABLE_SCHEMA, t.TABLE_NAME, t.TABLE_TYPE FROM information_schema.TABLES t WHERE LOWER(t.TABLE_NAME) IN ('legislacao','vw_legislacao') AND t.TABLE_SCHEMA NOT LIKE 'green%' ORDER BY 1,2 LIMIT 20"));
    $rel['etapas_nc'] = array_map(static fn($r) => $r['e'] . ' (' . $r['n'] . ')', $q($p, 'SELECT ETAPA e, COUNT(*) n FROM nc_indicacao_ocorrencia GROUP BY ETAPA ORDER BY n DESC'));
    $rel['perfis'] = array_map(static fn($r) => implode(' | ', $r), $q($p, 'SELECT * FROM perfis LIMIT 40'));
    $rel['menus_nc'] = array_map(static fn($r) => $r['codmenu'] . ' ' . $r['codigo'] . ' ' . ($r['url'] ?? ''), $q($p, "SELECT codmenu, codigo, url FROM menus WHERE codigo LIKE 'NAO_CONFORMIDADES%' ORDER BY codigo"));
    $rel['perm_lista_geral'] = array_map(static fn($r) => $r['codigo'] . ' ' . $r['perfil'], $q($p, "SELECT m.codigo, pf.codigo perfil FROM permissoes pe JOIN menus m ON m.codmenu = pe.codmenu JOIN perfis pf ON pf.codperfil = pe.codperfil WHERE m.url LIKE '%listageralocorrencias%' OR m.url LIKE '%saneamento%' ORDER BY 1,2"));
    $rel['usuarios_por_perfil'] = array_map(static fn($r) => $r['p'] . ' (' . $r['n'] . ')', $q($p, "SELECT COALESCE(pf.codigo, CONCAT('perfil ', u.codperfil)) p, COUNT(*) n FROM usuarios u LEFT JOIN perfis pf ON pf.codperfil = u.codperfil WHERE u.ativo IN (1,'S','1') GROUP BY p ORDER BY n DESC"));
    // Tempo da consulta ao vivo (blocos de NC do legado, os maiores): contagem + 1 página de 25, 1 vez e 4 vezes seguidas
    $temCols = static function (string $t, array $cols) use ($p, $q): bool { foreach ($cols as $c) if (!(int)$q($p, 'SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ? AND LOWER(COLUMN_NAME) = ?', [strtolower($t), strtolower($c)])[0]['n']) return false; return true; };
    if ($temCols('nc_planodeacao', ['codplanoacao', 'codcausa', 'codocorrencia', 'codusuario', 'datafinal', 'status']) && $temCols('nc_causas', ['codcausa', 'codocorrencia'])) {
        $sqlNc = "SELECT un.DSCUNIDADE, o.NRANO, o.IDENTIFICACAO, o.ETAPA, pa.ACAO, u4.NOME, pa.DATAFINAL, pa.STATUS, DATEDIFF(pa.DATAFINAL, NOW()) QTDDIAS
            FROM nc_planodeacao pa
            LEFT JOIN nc_causas ca ON ca.CODCAUSA = pa.CODCAUSA
            JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = COALESCE(ca.CODOCORRENCIA, pa.CODOCORRENCIA)
            LEFT JOIN unidades un ON un.CODUNIDADE = o.CODUNIDADE
            LEFT JOIN usuarios u1 ON u1.CODUSUARIO = o.CODUSUARIO_EMISSOR
            LEFT JOIN usuarios u2 ON u2.CODUSUARIO = o.CODUSUARIO_RESPONSAVEL
            LEFT JOIN usuarios u3 ON u3.CODUSUARIO = o.CODUSUARIO_GESTOR
            LEFT JOIN usuarios u4 ON u4.CODUSUARIO = pa.CODUSUARIO
            WHERE o.ETAPA IS NOT NULL AND o.ETAPA <> 'Finalizado'";
        try {
            $t = hrtime(true); $n = (int)$q($p, "SELECT COUNT(*) n FROM ($sqlNc) x")[0]['n']; $ms1 = (hrtime(true) - $t) / 1e6;
            $t = hrtime(true); $q($p, "$sqlNc ORDER BY o.CODOCORRENCIA DESC LIMIT 25"); $ms2 = (hrtime(true) - $t) / 1e6;
            $t = hrtime(true); for ($i = 0; $i < 4; $i++) { $q($p, "SELECT COUNT(*) n FROM ($sqlNc) x"); $q($p, "$sqlNc ORDER BY o.CODOCORRENCIA DESC LIMIT 25 OFFSET " . ($i * 25)); } $ms4 = (hrtime(true) - $t) / 1e6;
            $rel['tempo_consulta_nc'] = ['linhas' => $n, 'contagem_ms' => round($ms1), 'pagina_ms' => round($ms2), 'quatro_pedidos_seguidos_ms' => round($ms4)];
        } catch (Throwable $x) { $rel['tempo_consulta_nc'] = 'não medido: ' . mb_substr($x->getMessage(), 0, 200); }
    } else $rel['tempo_consulta_nc'] = 'colunas diferentes do legado: medir depois de ajustar';
    $u = $cat->universal();
    $rel['menu_universal_nc'] = array_map(static fn($r) => $r['codmenu'] . ' ' . $r['codigo'] . ' pai=' . $r['codmenu_pai'] . ' n=' . $r['nivel'] . ' o=' . $r['ordem'] . ' ' . ($r['url'] ?? '') . ' | ' . $r['label'], $q($u, "SELECT codmenu, codigo, codmenu_pai, nivel, ordem, url, label FROM menus WHERE modulo = 'NAO_CONFORMIDADES' AND nivel <= 2 ORDER BY codmenu_pai, ordem"));
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
