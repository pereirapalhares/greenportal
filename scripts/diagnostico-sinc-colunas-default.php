<?php
declare(strict_types=1);

/*
 * Diagnóstico (29/12/2026, só leitura) — o sincronismo legado → greenportal (scripts/sincronizar-fo-legado.php, função colunas())
 * deixa de fora toda coluna cujo EXTRA contém "GENERATED", para não gravar em colunas calculadas. Só que o MySQL 8 também marca
 * como "DEFAULT_GENERATED" a coluna comum com padrão CURRENT_TIMESTAMP — e essas colunas também ficam de fora: o greenportal
 * guarda a hora em que o sincronismo incluiu a linha, não a do legado (ex.: nc_planodeacao.data_de_criacao, 42.825 ações da
 * Crown, todas diferentes do legado — lg1045).
 * Lista, por empresa (pares legado → greenportal como no sincronismo) e na legislação central, as colunas comuns que estão
 * ficando de fora e, nas tabelas com chave primária, quantas linhas estão diferentes do legado nessas colunas.
 * Uso: php scripts\diagnostico-sinc-colunas-default.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/SincronismoLegado.php';

$rel = ['ok' => true, 'diagnostico' => 'sinc-colunas-default', 'pares' => []];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $existe = static fn(string $b): bool => (bool)$q('SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$b]);
    // pares como em sincronizar-fo-legado.php (paresSincronismo)
    $pares = [];
    foreach ($q("SELECT codigo, banco_dados FROM guniversal_dbp.empresa WHERE banco_dados IS NOT NULL AND status = 'ATIVA'") as $e) {
        $d = (string)$e['banco_dados']; if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $d) || !$existe($d)) continue;
        $orig = [];
        $req = $q('SELECT status, bancos_origem FROM guniversal_dbp.migracao_solicitacoes WHERE banco_destino = ? ORDER BY codsolicitacao DESC LIMIT 1', [$d]);
        if ($req) $orig = json_decode((string)$req[0]['bancos_origem'], true) ?: [];
        if (!$orig) try { foreach ($q("SELECT origem FROM `$d`.registros_migracao WHERE status = 'CONCLUIDA' AND origem LIKE 'green_%'") as $r) foreach (preg_split('/[^A-Za-z0-9_]+/', (string)$r['origem']) as $x) if (str_starts_with($x, 'green_')) $orig[] = $x; } catch (Throwable) {}
        foreach (array_unique($orig) as $o) if (is_string($o) && preg_match('/^[A-Za-z0-9_]+$/', $o) && $existe($o)) { $pares[] = [$o, $d]; break; }
    }
    $pares[] = ['green_legislacao', 'glegislacao_dbp'];
    foreach ($pares as [$o, $d]) {
        if (!$existe($o) || !$existe($d)) continue;
        $cols = $q("SELECT c.TABLE_NAME t, c.COLUMN_NAME c, c.EXTRA xd, s.EXTRA xo, c.COLUMN_DEFAULT dd FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES td ON td.TABLE_SCHEMA = c.TABLE_SCHEMA AND td.TABLE_NAME = c.TABLE_NAME AND td.TABLE_TYPE = 'BASE TABLE'
            JOIN information_schema.COLUMNS s ON s.TABLE_SCHEMA = ? AND s.TABLE_NAME = c.TABLE_NAME AND LOWER(s.COLUMN_NAME) = LOWER(c.COLUMN_NAME)
            JOIN information_schema.TABLES ts ON ts.TABLE_SCHEMA = s.TABLE_SCHEMA AND ts.TABLE_NAME = s.TABLE_NAME AND ts.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = ? AND (c.EXTRA LIKE '%DEFAULT_GENERATED%' OR s.EXTRA LIKE '%DEFAULT_GENERATED%')
              AND c.EXTRA NOT LIKE '%VIRTUAL GENERATED%' AND c.EXTRA NOT LIKE '%STORED GENERATED%' AND s.EXTRA NOT LIKE '%VIRTUAL GENERATED%' AND s.EXTRA NOT LIKE '%STORED GENERATED%'
            ORDER BY 1, 2", [$o, $d]);
        $par = ['colunas_de_fora' => count($cols), 'detalhe' => []];
        foreach ($cols as $c) {
            $t = (string)$c['t']; $cc = (string)$c['c'];
            $item = "$t.$cc" . (SincronismoLegado::sincronizada($t, $d) ? ' [fo/nc]' : '');
            $pk = array_column($q("SELECT COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION", [$d, $t]), 'c');
            $n = (int)($q('SELECT TABLE_ROWS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$d, $t])[0]['n'] ?? 0);
            if ($pk && $n <= 300000) {
                try {
                    $on = implode(' AND ', array_map(static fn($k) => "g.`$k` = l.`$k`", $pk));
                    $r = $q("SELECT COUNT(*) linhas, SUM(NOT (g.`$cc` <=> l.`$cc`)) diferentes FROM `$d`.`$t` g JOIN `$o`.`$t` l ON $on")[0];
                    $item .= " — {$r['diferentes']} de {$r['linhas']} linhas diferentes";
                } catch (Throwable $x) { $item .= ' — contagem falhou: ' . mb_substr($x->getMessage(), 0, 120); }
            } elseif (!$pk) $item .= ' — sem chave primária';
            else $item .= " — ~$n linhas (não contado)";
            $par['detalhe'][] = $item;
        }
        $rel['pares']["$o → $d"] = $par;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
