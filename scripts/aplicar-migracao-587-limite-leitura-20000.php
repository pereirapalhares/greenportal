<?php
declare(strict_types=1);

/*
 * Migração 587 (30/12/2026, lg1108 — decisão do usuário no 2º teste da Homologação: "Subir o limite").
 * As procedures de leitura cortavam o LIMIT em 1000 linhas: LEAST(GREATEST(COALESCE(p_limite,50),1),1000).
 * Com isso a tela de Integração (1081 linhas na Crown) e as listas de Responsável (1134 usuários ativos) ficavam incompletas.
 * Em cada banco de empresa troca o teto 1000 por 20000 em sp_crud_select, sp_crud_context_select e nas cópias
 * _ordenado (migração 559). O resto do corpo, o DEFINER e o padrão de 50 linhas não mudam (cada tela continua pedindo o que pede).
 * Procedure sem esse teto (texto diferente) não é tocada e aparece no relatório. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-587-limite-leitura-20000.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '587', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'teto_novo' => 20000, 'empresas' => []];
$PROCS = ['sp_crud_select', 'sp_crud_context_select', 'sp_crud_select_ordenado', 'sp_crud_context_select_ordenado'];
$TETO_ANTIGO = '/(LEAST\(\s*GREATEST\(\s*COALESCE\(\s*p_limite\s*,\s*50\s*\)\s*,\s*1\s*\)\s*,\s*)1000(\s*\))/i';
$TETO_NOVO = '/LEAST\(\s*GREATEST\(\s*COALESCE\(\s*p_limite\s*,\s*50\s*\)\s*,\s*1\s*\)\s*,\s*20000\s*\)/i';

foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $pdo) {
    $e = [];
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        foreach ($PROCS as $proc) {
            $tem = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = '$proc' AND ROUTINE_TYPE = 'PROCEDURE'")->fetchColumn();
            if (!$tem) { $e[$proc] = 'não existe neste banco: ignorada'; continue; }
            $r = $pdo->query("SHOW CREATE PROCEDURE `$proc`")->fetch(PDO::FETCH_ASSOC);
            $ddl = str_replace("\r", '', (string)($r['Create Procedure'] ?? ''));
            if ($ddl === '') throw new RuntimeException("sem permissão para ler o texto de $proc");
            if (preg_match($TETO_NOVO, $ddl) && !preg_match($TETO_ANTIGO, $ddl)) { $e[$proc] = 'já com teto 20000'; continue; }
            $novo = preg_replace($TETO_ANTIGO, '${1}20000${2}', $ddl, -1, $n);
            if (!$n) { $e[$proc] = 'sem o teto de 1000 (texto diferente): não alterada'; continue; }
            if ($simular) { $e[$proc] = "será alterada ($n ocorrência(s))"; continue; }
            $pdo->exec("DROP PROCEDURE IF EXISTS `$proc`");
            try { $pdo->exec($novo); }
            catch (Throwable $x) { $pdo->exec($ddl); throw new RuntimeException("$proc: recriação falhou e o texto anterior foi restaurado — " . $x->getMessage()); }
            $e[$proc] = "alterada ($n ocorrência(s))";
        }
        // conferência: com limite 5000 a leitura de usuarios devolve todas as linhas (até 5000)
        $temUsuarios = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios'")->fetchColumn() > 0;
        $estado = (string)($e['sp_crud_select'] ?? '');
        if (!$simular && $temUsuarios && (str_starts_with($estado, 'alterada') || $estado === 'já com teto 20000')) {
            $total = min(5000, (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn());
            $s = $pdo->prepare('CALL sp_crud_select(?, NULL, NULL, 5000, 0)'); $s->execute(['usuarios']); $lidas = count($s->fetchAll(PDO::FETCH_ASSOC)); $s->closeCursor();
            $e['conferencia'] = ($lidas === $total ? 'OK' : 'falha') . " ($lidas de $total linhas de usuarios)";
            if ($lidas !== $total) $rel['ok'] = false;
        }
    } catch (Throwable $x) {
        $e['falha'] = mb_substr($x->getMessage(), 0, 300);
        $rel['ok'] = false;
    }
    $rel['empresas'][$banco] = $e;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
