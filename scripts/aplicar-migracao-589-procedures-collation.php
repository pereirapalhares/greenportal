<?php
declare(strict_types=1);

/*
 * Migração 589 (30/12/2026, lg1113) — corrige um efeito da 587 (teto de leitura 20000).
 * A 587 recriou sp_crud_select (e as cópias _ordenado) pela conexão do PHP; o MySQL guarda em cada procedure o conjunto de
 * caracteres e a collation da conexão que a criou, e os textos fixos dentro dela passam a usar essa collation. Com isso a
 * tela de Requisitos legais deu "1267 Illegal mix of collations (utf8mb4_general_ci / utf8mb4_0900_ai_ci)" às 18:32.
 * Em cada banco de empresa: toma como referência sp_crud_context_select (não foi mexida pela 587) e, nas procedures cuja
 * collation de criação for diferente, recria o mesmo texto com SET NAMES igual ao da referência. O texto não muda.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-589-procedures-collation.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '589', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];
$PROCS = ['sp_crud_select', 'sp_crud_select_ordenado', 'sp_crud_context_select_ordenado'];
$ok = static fn(string $s): bool => (bool)preg_match('/^[a-z0-9_]{1,64}$/i', $s);

foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $pdo) {
    $e = [];
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $info = [];
        foreach ($pdo->query("SELECT ROUTINE_NAME, CHARACTER_SET_CLIENT, COLLATION_CONNECTION, DATABASE_COLLATION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ROUTINE_NAME IN ('sp_crud_context_select', 'sp_crud_select', 'sp_crud_select_ordenado', 'sp_crud_context_select_ordenado')")->fetchAll(PDO::FETCH_ASSOC) as $l)
            $info[$l['ROUTINE_NAME']] = $l;
        $ref = $info['sp_crud_context_select'] ?? null;
        if (!$ref) { $e['situacao'] = 'sem sp_crud_context_select para comparar: nada feito'; $rel['empresas'][$banco] = $e; continue; }
        $cs = (string)$ref['CHARACTER_SET_CLIENT']; $col = (string)$ref['COLLATION_CONNECTION'];
        if (!$ok($cs) || !$ok($col)) throw new RuntimeException('referência com nome inesperado');
        $e['referencia'] = "$cs / $col (banco: {$ref['DATABASE_COLLATION']})";
        foreach ($PROCS as $proc) {
            $x = $info[$proc] ?? null;
            if (!$x) { $e[$proc] = 'não existe'; continue; }
            $atual = $x['CHARACTER_SET_CLIENT'] . ' / ' . $x['COLLATION_CONNECTION'];
            if ($x['CHARACTER_SET_CLIENT'] === $cs && $x['COLLATION_CONNECTION'] === $col) { $e[$proc] = "igual à referência ($atual)"; continue; }
            if ($simular) { $e[$proc] = "será recriada: $atual → $cs / $col"; continue; }
            $ddl = (string)($pdo->query("SHOW CREATE PROCEDURE `$proc`")->fetch(PDO::FETCH_ASSOC)['Create Procedure'] ?? '');
            if ($ddl === '') throw new RuntimeException("sem permissão para ler o texto de $proc");
            $pdo->exec("SET NAMES $cs COLLATE $col");
            try {
                $pdo->exec("DROP PROCEDURE IF EXISTS `$proc`");
                $pdo->exec($ddl);
            } finally { $pdo->exec('SET NAMES utf8mb4'); }
            $e[$proc] = "recriada: $atual → $cs / $col";
        }
        if (!$simular) {
            // conferência: leitura com filtro de texto (compara texto do filtro com a coluna) não pode dar 1267
            $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 5, 0)'); $s->execute(['vw_usuarios_grid', json_encode(['userid' => 'a'])]); $s->fetchAll(); $s->closeCursor();
            $s = $pdo->prepare('CALL sp_crud_select(?, NULL, ?, 5, 0)'); $s->execute(['vw_usuarios_grid', 'a']); $s->fetchAll(); $s->closeCursor();
            $e['conferencia'] = 'OK';
        }
    } catch (Throwable $x) {
        $e['falha'] = mb_substr($x->getMessage(), 0, 300);
        $rel['ok'] = false;
    }
    $rel['empresas'][$banco] = $e;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
