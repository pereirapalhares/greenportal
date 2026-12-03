<?php
declare(strict_types=1);

/*
 * Só leituras (03/12/2026). Tarefas da fila green_tasks de um banco: por tipo, status, origem, usuário de destino e mês de
 * criação/prazo — para entender as 18.895 tarefas PENDENTES que o painel lateral (290) contou na Luxottica Sumaré.
 * Compara com a Crown.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-tarefas-banco.php [--banco=gluxotticasumare_dbp] [--comparar=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$banco = 'gluxotticasumare_dbp'; $cmp = 'gcrown_dbp';
foreach ($argv ?? [] as $a) {
    if (str_starts_with($a, '--banco=')) $banco = strtolower(substr($a, 8));
    if (str_starts_with($a, '--comparar=')) $cmp = strtolower(substr($a, 11));
}
$env = GreenPortalDatabase::env();
$rel = [];
try {
    $pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
        (string)($env['GPT_DB_USERNAME'] ?? ''), (string)($env['GPT_DB_PASSWORD'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $all = static function (string $sql) use ($pdo): array { $s = $pdo->query($sql); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    foreach ([$banco, $cmp] as $b) {
        $t = '`' . str_replace('`', '``', $b) . '`.`green_tasks`';
        $cols = array_column($all("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = " . $pdo->quote($b) . " AND TABLE_NAME = 'green_tasks'"), 'COLUMN_NAME');
        $tem = static fn(string $c): bool => in_array($c, $cols, true);
        $r = ['colunas' => implode(', ', $cols)];
        $r['total'] = (int)$all("SELECT COUNT(*) n FROM $t")[0]['n'];
        $grp = [];
        foreach (['tipo', 'status', 'origem_entidade', 'origem', 'modulo'] as $c) if ($tem($c)) $grp[] = "`$c`";
        if ($grp) $r['por_tipo_status_origem'] = $all('SELECT ' . implode(', ', $grp) . ", COUNT(*) n FROM $t GROUP BY " . implode(', ', $grp) . ' ORDER BY n DESC LIMIT 30');
        if ($tem('codusuario_destino')) $r['pendentes_por_usuario'] = $all("SELECT codusuario_destino, COUNT(*) n FROM $t WHERE status IN ('PENDENTE','PROCESSANDO') GROUP BY codusuario_destino ORDER BY n DESC LIMIT 15");
        $dc = $tem('criado_em') ? 'criado_em' : ($tem('created_at') ? 'created_at' : null);
        if ($dc) $r['criadas_por_dia'] = $all("SELECT DATE(`$dc`) dia, COUNT(*) n FROM $t GROUP BY DATE(`$dc`) ORDER BY dia DESC LIMIT 10");
        if ($tem('data_limite')) $r['pendentes_por_ano_do_prazo'] = $all("SELECT YEAR(data_limite) ano, COUNT(*) n FROM $t WHERE status IN ('PENDENTE','PROCESSANDO') GROUP BY YEAR(data_limite) ORDER BY ano");
        if ($tem('titulo')) $r['titulos_mais_comuns'] = $all("SELECT LEFT(titulo, 90) titulo, COUNT(*) n FROM $t WHERE status IN ('PENDENTE','PROCESSANDO') GROUP BY LEFT(titulo, 90) ORDER BY n DESC LIMIT 12");
        $rel[$b] = $r;
    }
} catch (Throwable $e) { $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
