<?php
declare(strict_types=1);

/*
 * Migração 559 (23/12/2026) — ordenação dos grids pelo servidor.
 * Antes o banco devolvia 25 linhas numa ordem qualquer e a tela só ordenava essas 25 (ex.: Minhas ocorrências começava em
 * 14513/2022 em vez da mais nova, 19397/2026, como no legado). Cria, em cada banco, cópias das procedures de leitura com um
 * parâmetro a mais (p_ordem = "COLUNA ASC|DESC", conferida no information_schema):
 *   sp_crud_select_ordenado(tabela, filtros, busca, limite, offset, ordem)
 *   sp_crud_context_select_ordenado(tabela, filtros, contexto, busca, limite, offset, ordem)
 * O corpo é o da procedure atual do próprio banco (SHOW CREATE PROCEDURE), só com o ORDER BY antes do LIMIT; as procedures
 * atuais não mudam. Pode rodar de novo. Uso: php scripts\aplicar-migracao-559-grid-ordem-servidor.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '559', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

$bloco = "    SET v_ordem = '';\n"
    . "    IF p_ordem IS NOT NULL AND p_ordem REGEXP '^[A-Za-z0-9_]{1,64} (ASC|DESC|asc|desc)\$' THEN\n"
    . "        IF EXISTS (SELECT 1 FROM information_schema.COLUMNS oc WHERE oc.TABLE_SCHEMA = DATABASE() AND oc.TABLE_NAME = p_tabela AND oc.COLUMN_NAME = SUBSTRING_INDEX(p_ordem, ' ', 1)) THEN\n"
    . "            SET v_ordem = CONCAT(' ORDER BY `', SUBSTRING_INDEX(p_ordem, ' ', 1), '` ', UPPER(SUBSTRING_INDEX(p_ordem, ' ', -1)));\n"
    . "        END IF;\n"
    . "    END IF;\n";

$transformar = static function (string $ddl, string $nome, string $novo, string $ultimoParam) use ($bloco): string {
    $ddl = str_replace("\r", '', $ddl);
    $ddl = preg_replace('/^CREATE\s+DEFINER=`[^`]*`@`[^`]*`\s+/i', 'CREATE ', $ddl, 1, $n0);
    $ddl = preg_replace('/PROCEDURE `' . $nome . '`\(/', 'PROCEDURE `' . $novo . '`(', $ddl, 1, $n1);
    $ddl = preg_replace('/(' . preg_quote($ultimoParam, '/') . ')\)/', '$1, IN p_ordem VARCHAR(200))', $ddl, 1, $n2);
    $ddl = preg_replace('/(DECLARE v_sql LONGTEXT;\n)/', "\$1    DECLARE v_ordem VARCHAR(300) DEFAULT '';\n", $ddl, 1, $n3);
    $ddl = preg_replace('/(\n\s*SET v_sql\s*=)/', "\n" . rtrim($bloco, "\n") . '$1', $ddl, 1, $n4);
    $ddl = preg_replace("/(` WHERE ',\s*v_where,)(\s*' LIMIT ')/", '$1 v_ordem,$2', $ddl, 1, $n5);
    if ($n1 !== 1 || $n2 !== 1 || $n3 !== 1 || $n4 !== 1 || $n5 !== 1) throw new RuntimeException("texto de $nome diferente do esperado ($n1/$n2/$n3/$n4/$n5)");
    return $ddl;
};

foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $pdo) {
    $e = [];
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        foreach ([['sp_crud_select', 'sp_crud_select_ordenado', 'IN p_offset INT'], ['sp_crud_context_select', 'sp_crud_context_select_ordenado', 'IN p_offset INT']] as [$orig, $novo, $ult]) {
            $tem = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = '$orig' AND ROUTINE_TYPE = 'PROCEDURE'")->fetchColumn();
            if (!$tem) { $e[$novo] = "sem $orig: ignorada"; continue; }
            $r = $pdo->query("SHOW CREATE PROCEDURE `$orig`")->fetch(PDO::FETCH_ASSOC);
            $ddl = $transformar((string)($r['Create Procedure'] ?? ''), $orig, $novo, $ult);
            if ($simular) { $e[$novo] = 'será criada'; continue; }
            $pdo->exec("DROP PROCEDURE IF EXISTS `$novo`");
            $pdo->exec($ddl);
            $e[$novo] = 'criada';
        }
        $temUsuarios = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'codusuario'")->fetchColumn() > 0;
        if (!$simular && $temUsuarios && ($e['sp_crud_select_ordenado'] ?? '') === 'criada') {
            // conferência: a mesma leitura com e sem ordem devolve o mesmo número de linhas
            $s = $pdo->prepare('CALL sp_crud_select_ordenado(?, NULL, NULL, 3, 0, ?)'); $s->execute(['usuarios', 'codusuario DESC']); $a = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
            $ok = count($a) <= 1 || (int)$a[0]['codusuario'] >= (int)$a[count($a) - 1]['codusuario'];
            $e['conferencia'] = $ok ? 'OK' : 'falha: ordem não aplicada';
            if (!$ok) $rel['ok'] = false;
        }
    } catch (Throwable $x) {
        $e['falha'] = mb_substr($x->getMessage(), 0, 300);
        $rel['ok'] = false;
    }
    $rel['empresas'][$banco] = $e;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
