<?php
declare(strict_types=1);

/*
 * Diagnóstico (23/12/2026, só leitura) — Licenças da Crown: por que Classificação, Frequência e Status do protocolo aparecem como
 * "N (não cadastrado)" e a Lista de distribuição aparece como código (ex.: 119), quando no legado aparecem os nomes.
 * Conta as linhas das tabelas li_* no gcrown_dbp e procura, em todos os bancos visíveis, as tabelas com essas colunas.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'licencas-campos'];
try {
    $p = null;
    foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    foreach ($q("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE 'li\\_%' OR TABLE_NAME LIKE '%lista%' OR TABLE_NAME LIKE '%licenc%') ORDER BY TABLE_NAME") as $t) {
        $n = $t['TABLE_TYPE'] === 'BASE TABLE' ? (int)$q('SELECT COUNT(*) n FROM `' . $t['TABLE_NAME'] . '`')[0]['n'] : 'view';
        $rel['gcrown_tabelas'][$t['TABLE_NAME']] = $n;
    }
    foreach (['li_classificacao', 'li_frequencia', 'li_status_protocolo'] as $t) {
        try { $rel['amostra'][$t] = array_map(static fn($r) => implode(' | ', array_map(static fn($v) => mb_substr((string)$v, 0, 40), $r)), $q("SELECT * FROM `$t` LIMIT 15")); }
        catch (Throwable $x) { $rel['amostra'][$t] = 'falha: ' . mb_substr($x->getMessage(), 0, 120); }
    }
    // valores usados nas licenças
    $tab = null;
    foreach (['li_licencas', 'licencas', 'li_licenca'] as $t) if ((int)$q("SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND TABLE_TYPE='BASE TABLE'", [$t])[0]['n']) { $tab = $t; break; }
    $rel['tabela_licencas'] = $tab;
    if ($tab) {
        $cols = array_column($q('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tab]), 'COLUMN_NAME');
        foreach (['CODCLASSIFICACAO', 'CODFREQUENCIA', 'CODSTATUS', 'CODLISTA'] as $c) {
            $real = null; foreach ($cols as $x) if (strcasecmp($x, $c) === 0) $real = $x;
            if ($real) $rel['valores_usados'][$c] = array_map(static fn($r) => $r['v'] . ' (' . $r['n'] . 'x)', $q("SELECT `$real` v, COUNT(*) n FROM `$tab` GROUP BY `$real` ORDER BY n DESC LIMIT 12"));
        }
    }
    // em que tabelas (de qualquer banco visível) existem colunas de lista de distribuição / classificação / frequência
    $rel['outros_bancos'] = array_map(static fn($r) => $r['TABLE_SCHEMA'] . '.' . $r['TABLE_NAME'] . ' (' . $r['COLS'] . ')',
        $q("SELECT TABLE_SCHEMA, TABLE_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY COLUMN_NAME) COLS FROM information_schema.COLUMNS
            WHERE COLUMN_NAME IN ('CODLISTA','DSCLISTA','DSCCLASSIFICACAO','DSCFREQUENCIA','DSCSTATUS') AND (TABLE_SCHEMA LIKE '%crown%')
            GROUP BY TABLE_SCHEMA, TABLE_NAME ORDER BY TABLE_SCHEMA, TABLE_NAME LIMIT 60"));
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
