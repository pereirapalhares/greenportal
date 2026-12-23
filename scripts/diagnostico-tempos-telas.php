<?php
declare(strict_types=1);

/*
 * Diagnóstico (23/12/2026, só leitura) — onde o servidor gasta tempo na Home, NC, Licenças e Requisitos (Crown, Nathalia).
 * 1) performance_schema: consultas mais lentas do banco gcrown_dbp vistas hoje (média e máximo).
 * 2) Mede, para a usuária, as chamadas do painel lateral e do plano da semana, consulta por consulta.
 * Nada é gravado. Uso: php scripts\diagnostico-tempos-telas.php [--userid=nathalia.capacla]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

final class DiagStmt extends PDOStatement
{
    public static array $log = [];
    protected function __construct() {}
    public function execute(?array $params = null): bool
    {
        $t = hrtime(true);
        try { return parent::execute($params); }
        finally {
            $ms = (hrtime(true) - $t) / 1e6;
            $k = preg_replace('/\s+/', ' ', mb_substr($this->queryString, 0, 90)) . ' | ' . mb_substr(json_encode($params, JSON_UNESCAPED_UNICODE) ?: '', 0, 140);
            self::$log[] = [round($ms, 1), $k];
        }
    }
}

$login = 'nathalia.capacla';
foreach ($argv ?? [] as $a) if (preg_match('/^--userid=(.+)$/', $a, $m)) $login = $m[1];
$rel = ['ok' => true, 'diagnostico' => 'tempos-telas', 'banco' => 'gcrown_dbp'];
try {
    $p = null;
    foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };

    $u = $q('SELECT codusuario FROM usuarios WHERE userid = ? LIMIT 1', [$login]);
    $uid = (int)($u[0]['codusuario'] ?? 0);
    $rel['usuario'] = $uid;

    // 1) performance_schema
    try {
        $rows = $q("SELECT LEFT(REGEXP_REPLACE(DIGEST_TEXT, '\\\\s+', ' '), 260) sql_txt, COUNT_STAR n, ROUND(AVG_TIMER_WAIT/1e9,1) media_ms, ROUND(MAX_TIMER_WAIT/1e9,1) max_ms, ROUND(SUM_TIMER_WAIT/1e12,1) total_s, SUM_ROWS_EXAMINED exam
            FROM performance_schema.events_statements_summary_by_digest
            WHERE SCHEMA_NAME = 'gcrown_dbp' AND LAST_SEEN >= CURDATE() AND AVG_TIMER_WAIT > 150e9
            ORDER BY AVG_TIMER_WAIT DESC LIMIT 40");
        $rel['lentas_hoje'] = array_map(static fn($r) => $r['media_ms'] . ' ms (max ' . $r['max_ms'] . ', ' . $r['n'] . 'x, exam ' . $r['exam'] . ') ' . $r['sql_txt'], $rows);
    } catch (Throwable $x) { $rel['lentas_hoje'] = 'não consultado: ' . mb_substr($x->getMessage(), 0, 200); }

    // 2) medição direta das classes da Home
    $p->setAttribute(PDO::ATTR_STATEMENT_CLASS, [DiagStmt::class, []]);
    $med = static function (string $nome, callable $f) use (&$rel): void {
        DiagStmt::$log = []; $t = hrtime(true);
        try { $r = $f(); $res = is_array($r) ? count($r) . ' itens' : (string)$r; } catch (Throwable $x) { $res = 'falha: ' . mb_substr($x->getMessage(), 0, 160); }
        $log = DiagStmt::$log; usort($log, static fn($a, $b) => $b[0] <=> $a[0]);
        $rel['medicoes'][$nome] = ['total_ms' => round((hrtime(true) - $t) / 1e6), 'resultado' => $res, 'consultas' => count($log),
            'mais_lentas' => array_map(static fn($l) => $l[0] . ' ms ' . $l[1], array_slice($log, 0, 12))];
    };
    if ($uid > 0) {
        foreach (['PainelLateralService', 'MinhasPendencias', 'PlanoSemana'] as $c) { $f = dirname(__DIR__) . "/classes/$c.php"; if (is_file($f)) require_once $f; }
        if (!isset($_SESSION)) $_SESSION = [];
        $med('painel_contagens', static fn() => (new PainelLateralService($p, $uid))->contagens());
        if (class_exists('MinhasPendencias')) {
            $med('pendencias_modulos', static fn() => (new MinhasPendencias($p, $uid))->modulos());
            $med('pendencias_itens', static fn() => (new MinhasPendencias($p, $uid))->itens());
        }
        foreach (['vw_nc_ocorrencia' => ['CODUSUARIO_ENVOLVIDO' => (string)$uid], 'vw_licencas_grid' => [], 'vw_minhas_licencas_grid' => []] as $v => $f) {
            $med('view_' . $v, static function () use ($p, $v, $f) { $s = $p->prepare('CALL sp_crud_select(?, ?, NULL, 25, 0)'); $s->execute([$v, $f ? json_encode($f) : null]); $r = $s->fetchAll(); while ($s->nextRowset()) {} return $r; });
        }
    }
} catch (Throwable $e) {
    $rel['ok'] = false; $rel['falha'] = $e->getMessage();
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
