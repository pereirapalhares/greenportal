<?php
declare(strict_types=1);

/*
 * Migração 508 (14/12/2026) — Não conformidades: erro "Illegal mix of collations (utf8mb4_0900_ai_ci,COERCIBLE) and
 * (utf8mb4_general_ci,COERCIBLE) for operation '='" ao ler vw_nc_opcoes por LISTA (Correção de ocorrência e demais telas que
 * leem as opções com filtro exato).
 * Causa (diagnóstico diag-nc-opcoes-collation.php, 14/12): em todos os bancos a coluna LISTA da view vem de textos fixos
 * ('UNIDADE', 'AREA'...) e fica "COERCIBLE" em utf8mb4_0900_ai_ci; o portal conecta em utf8mb4_general_ci e o valor do filtro
 * também é COERCIBLE; com os dois no mesmo nível o MySQL recusa a comparação.
 * Correção: a view passa a ser SELECT LISTA/CODIGO/DESCRICAO COLLATE utf8mb4_0900_ai_ci (EXPLICIT) sobre a mesma união de sempre
 * (o texto da união é lido do próprio banco, sem mudar nada nele). EXPLICIT vence o COERCIBLE do filtro: a comparação passa a
 * funcionar com qualquer collation de conexão. Mesmas linhas, mesmas colunas, mesmo DEFINER.
 * --simular: não grava nada; monta a nova consulta e confere, sem criar a view, que ela devolve as mesmas linhas por LISTA
 *            e que o filtro LISTA = 'UNIDADE' passa a funcionar.
 * Aplicar: guarda a definição atual em storage/migracoes/508_vw_nc_opcoes_<banco>.sql, recria a view e repete o teste da tela
 *          (sp_crud_select LISTA = UNIDADE exato). Pode rodar de novo (pula os bancos já corrigidos).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-508-nc-opcoes-collation.php [--simular] [--banco=gmodelo_dbp] > C:\Temp\m508.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(0);
$simular = in_array('--simular', $argv ?? [], true);
$filtro = [];
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $filtro = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
$rel = ['ok' => true, 'migracao' => '508', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
$MARCA = 'select (`u`.`LISTA` collate utf8mb4_0900_ai_ci)';
$porLista = static function (PDO $pdo, string $sql): array {
    $r = [];
    foreach ($pdo->query('SELECT LISTA, COUNT(*) AS N FROM (' . $sql . ') t GROUP BY LISTA ORDER BY LISTA')->fetchAll(PDO::FETCH_ASSOC) as $l) $r[(string)$l['LISTA']] = (int)$l['N'];
    return $r;
};
try {
    $env = GreenPortalDatabase::env();
    $g = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
    $bancos = $g->query("SELECT TABLE_SCHEMA FROM information_schema.VIEWS WHERE TABLE_NAME = 'vw_nc_opcoes' AND TABLE_SCHEMA LIKE 'g%' ORDER BY TABLE_SCHEMA")->fetchAll(PDO::FETCH_COLUMN);
    if ($filtro) $bancos = array_values(array_intersect($bancos, $filtro));
    $dirBackup = dirname(__DIR__) . '/storage/migracoes';
    foreach ($bancos as $b) {
        $r = ['banco' => $b];
        try {
            $pdo = GreenPortalDatabase::connect($env, $b, 'GPT');
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci");
            $cv = $pdo->query('SHOW CREATE VIEW vw_nc_opcoes')->fetch(PDO::FETCH_ASSOC);
            $def = (string)($cv['Create View'] ?? '');
            if (!preg_match('/^CREATE\s+ALGORITHM=\S+\s+(DEFINER=\S+)\s+SQL SECURITY (DEFINER|INVOKER)\s+VIEW\s+`vw_nc_opcoes`\s+AS\s+(.+)$/is', $def, $m)) throw new RuntimeException('Definição da view em formato inesperado.');
            [$definer, $seguranca, $corpo] = [$m[1], $m[2], trim($m[3])];
            if (stripos($corpo, $MARCA) === 0) { $r['situacao'] = 'JA_CORRIGIDA'; $rel['bancos'][] = $r; continue; }
            $novo = 'select (`u`.`LISTA` collate utf8mb4_0900_ai_ci) AS `LISTA`,(`u`.`CODIGO` collate utf8mb4_0900_ai_ci) AS `CODIGO`,'
                . '(`u`.`DESCRICAO` collate utf8mb4_0900_ai_ci) AS `DESCRICAO`,`u`.`ATIVO` AS `ATIVO` from (' . $corpo . ') `u`';
            $r['antes'] = $porLista($pdo, 'SELECT * FROM vw_nc_opcoes');
            $r['depois'] = $porLista($pdo, $novo);
            $r['mesmas_linhas'] = $r['antes'] === $r['depois'];
            // o teste é feito na collation de conexão do portal (utf8mb4_general_ci), como na tela
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci");
            try { $r['teste_filtro_nova'] = ['ok' => true, 'linhas_unidade' => (int)$pdo->query('SELECT COUNT(*) FROM (' . $novo . ") t WHERE t.LISTA = 'UNIDADE'")->fetchColumn()]; }
            catch (Throwable $e) { $r['teste_filtro_nova'] = ['ok' => false, 'erro' => $e->getMessage()]; }
            if (!$r['mesmas_linhas'] || !$r['teste_filtro_nova']['ok']) throw new RuntimeException('ERRO: a nova consulta não confere; nada gravado neste banco.');
            if ($simular) { $r['situacao'] = 'SERIA_CORRIGIDA'; $rel['bancos'][] = $r; continue; }
            if (!is_dir($dirBackup)) @mkdir($dirBackup, 0775, true);
            $arq = $dirBackup . '/508_vw_nc_opcoes_' . $b . '.sql';
            if (file_put_contents($arq, $def . ";\n") === false) throw new RuntimeException('ERRO: não consegui guardar a definição atual em ' . $arq . '; nada gravado.');
            $r['backup'] = 'storage/migracoes/' . basename($arq);
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci");
            $pdo->exec('CREATE OR REPLACE ALGORITHM=UNDEFINED ' . $definer . ' SQL SECURITY ' . $seguranca . ' VIEW `vw_nc_opcoes` AS ' . $novo);
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci");
            $q = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1000, 0)');
            $q->execute(['vw_nc_opcoes', json_encode(['LISTA' => ['value' => 'UNIDADE', 'exact' => true]])]);
            $r['teste_tela'] = ['ok' => true, 'linhas_unidade' => count($q->fetchAll())]; $q->closeCursor();
            $r['depois_gravado'] = $porLista($pdo, 'SELECT * FROM vw_nc_opcoes');
            $r['situacao'] = $r['depois_gravado'] === $r['antes'] ? 'CORRIGIDA' : 'ERRO: linhas diferentes depois de gravar (restaurar pelo backup)';
        } catch (Throwable $e) { $r['situacao'] = str_starts_with($e->getMessage(), 'ERRO') ? $e->getMessage() : 'ERRO: ' . $e->getMessage(); $rel['ok'] = false; }
        $rel['bancos'][] = $r;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
$rel['resumo'] = array_count_values(array_map(static fn($r) => str_starts_with((string)$r['situacao'], 'ERRO') ? 'ERRO' : (string)$r['situacao'], $rel['bancos']));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
