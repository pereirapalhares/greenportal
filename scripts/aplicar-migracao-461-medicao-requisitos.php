<?php
declare(strict_types=1);

/*
 * Migração 461 (08/12/2026): reaplica a view da migração 181 (vw_modulolegal_requisitos_medicao_grid — aba Medição e
 * Monitoramento dos requisitos legais) nos bancos que ficaram na versão antiga (Atlas e MODELO2; a 181 tinha USE gmodelo_dbp).
 * A definição é lida de database/181_corrigir_fonte_medicao_monitoramento_requisitos.sql (sem nome de banco).
 *
 * --simular (padrão no texto abaixo: sem --aplicar nada é gravado): por banco, confere as tabelas, a definição atual
 *   (igual à da 181 ou não) e quantas linhas a view tem hoje x quantas terá.
 * --aplicar: CREATE OR REPLACE VIEW (guarda antes a definição atual em database/backups/461_<banco>_vw_modulolegal_requisitos_medicao_grid.sql).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-461-medicao-requisitos.php [--aplicar] [--banco=gatlas_dbp,gmodelo2_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

const M461_VIEW = 'vw_modulolegal_requisitos_medicao_grid';
$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$bancos = ['gatlas_dbp', 'gmodelo2_dbp'];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $bancos = array_values(array_filter(array_map('trim', explode(',', substr($a, 8)))));
$raiz = dirname(__DIR__);
$sql = str_replace("\r\n", "\n", (string)file_get_contents($raiz . '/database/181_corrigir_fonte_medicao_monitoramento_requisitos.sql'));
if (!preg_match('/CREATE OR REPLACE VIEW `' . M461_VIEW . '` AS\n(.*?);\s*\n/s', $sql, $m)) { fwrite(STDERR, "definição não encontrada na 181\n"); exit(1); }
$corpo = trim($m[1]);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '461', 'modo' => $aplicar ? 'APLICAR' : 'SIMULACAO', 'bancos' => []];
$norm = static fn(string $d, string $b): string => strtolower((string)preg_replace('/\s+/', ' ', str_ireplace('`' . $b . '`.', '', $d)));

foreach ($bancos as $banco) {
    $info = [];
    try {
        if (!preg_match('/^g[a-z0-9_]+_dbp$/', $banco)) throw new InvalidArgumentException('nome de banco inválido');
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $faltam = [];
        foreach (['mm_medicaoxlegislacao', 'mm_monitoramento'] as $t)
            if (!$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t))->fetchColumn()) $faltam[] = $t;
        if ($faltam) throw new RuntimeException('faltam as tabelas ' . implode(', ', $faltam));
        $atual = $pdo->query("SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . M461_VIEW . "'")->fetchColumn();
        $info['linhas_nova'] = (int)$pdo->query("SELECT COUNT(*) FROM ($corpo) z")->fetchColumn();
        if ($atual !== false) {
            $info['linhas_atual'] = (int)$pdo->query('SELECT COUNT(*) FROM `' . M461_VIEW . '`')->fetchColumn();
            // a definição da MODELO (gmodelo_dbp) serve de referência do "já igual"
            $ref = GreenPortalDatabase::connect($env, 'gmodelo_dbp', 'GPT')->query("SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = 'gmodelo_dbp' AND TABLE_NAME = '" . M461_VIEW . "'")->fetchColumn();
            $info['ja_igual_modelo'] = $ref !== false && $norm((string)$atual, $banco) === $norm((string)$ref, 'gmodelo_dbp');
        } else $info['linhas_atual'] = 'view não existe';
        if ($aplicar) {
            if ($atual !== false) {
                $dirBk = $raiz . '/database/backups';
                if (!is_dir($dirBk)) mkdir($dirBk, 0775, true);
                $ddl = (string)($pdo->query('SHOW CREATE VIEW `' . M461_VIEW . '`')->fetch(PDO::FETCH_NUM)[1] ?? '');
                $arq = "$dirBk/461_{$banco}_" . M461_VIEW . '.sql';
                if ($ddl === '' || file_put_contents($arq, "-- Backup da migração 461 (" . date('Y-m-d H:i:s') . "). Para voltar, rode no banco $banco.\r\n$ddl;\r\n") === false)
                    throw new RuntimeException('backup não gravado');
                $info['backup'] = substr($arq, strlen($raiz) + 1);
            }
            $pdo->exec('CREATE OR REPLACE VIEW `' . M461_VIEW . "` AS\n$corpo");
            $st = $pdo->prepare('CALL sp_crud_select(:t, NULL, NULL, 1, 0)'); $st->execute(['t' => M461_VIEW]); $st->fetchAll(); $st->closeCursor();
            $info['linhas_depois'] = (int)$pdo->query('SELECT COUNT(*) FROM `' . M461_VIEW . '`')->fetchColumn();
            $info['aplicado'] = true;
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
