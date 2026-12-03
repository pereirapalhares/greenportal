<?php
declare(strict_types=1);

/*
 * Fase 2 da Luxottica Sumaré (02/12/2026) — complemento depois da Migração geral (solicitação #14).
 *
 * A Migração geral copia só a ESTRUTURA do gmodelo e carrega segurança, prompts e Módulo Legal do legado. As tabelas de
 * configuração/catálogo que as migrações do portal (2xx–4xx) semearam nos bancos das empresas ficam vazias no banco novo.
 * O gmodelo também é uma empresa com dados (MODELO), então NÃO dá para copiar tudo dele. Critério:
 *   COPIAR  = tabela vazia na Sumaré, com linhas no gmodelo, e com o MESMO conteúdo no gmodelo e na Crown (mesma contagem e
 *             mesma impressão digital das colunas, sem as de data/hora) — é semente das migrações, igual em todas as empresas.
 *   DECIDIR = vazia na Sumaré, com linhas no gmodelo, mas conteúdo diferente da Crown (dado ou configuração de cada empresa):
 *             só listada; nada é copiado.
 *   FORA    = logs, filas, índices de busca, consumo, controles de execução, histórico, e-mail, migração, cópias bkp.
 *   SUMARE  = já tem linhas na Sumaré (veio da migração): não mexe.
 * Na cópia: gatilhos de sincronismo calados (@gp_sinc_legado = 1) e chaves estrangeiras conferidas só no fim.
 * Regras automáticas copiadas ficam DESLIGADAS (fo_regras_documentos, resp_regras, nc_lembrete_regras). Nenhuma regra de e-mail.
 * Depois: migração 290 (painel lateral) e 435 (IA/plano da semana) no banco da Sumaré, e comparação de objetos com o gmodelo.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\fase2-sumare-complemento.php              (só compara; nada é gravado)
 *      ... --aplicar                                                                         (copia as COPIAR, 290 e 435)
 *      ... --detalhe                                                                         (lista também as SUMARE e FORA)
 *      ... --excluir=tab1,tab2                                                               (tira da lista COPIAR)
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$detalhe = in_array('--detalhe', $args, true);
$DEST = 'gluxotticasumare_dbp'; $MOD = 'gmodelo_dbp'; $REF = 'gcrown_dbp';
foreach ($args as $a) {
    if (str_starts_with($a, '--banco=')) $DEST = strtolower(substr($a, 8));
    if (str_starts_with($a, '--referencia=')) $REF = strtolower(substr($a, 13));
}
$excluir = [];
foreach ($args as $a) if (str_starts_with($a, '--excluir=')) $excluir = array_values(array_filter(array_map(static fn($x) => strtolower(trim($x)), explode(',', substr($a, 10)))));
$FORA = '/^(green_|orq_|busca_|ia_consumo|ia_limite|ia_config|plano_semana|alertas_|email|smtp|registros_migracao|migracao_|sessao|sessoes|tmp_|bkp|log_|logs?$|logs_)|(_log|_logs|_bkp|_bkp\d*|_controle|_fila|_historico|_hist|_envios|_avisos|_runs|_cache|_tmp|_temp|_auditoria)$|historico|bkp\d/i';
$REGRAS = ['fo_regras_documentos' => 'ativo', 'resp_regras' => 'ATIVO', 'nc_lembrete_regras' => 'ATIVO'];
$q = static fn(string $n): string => '`' . str_replace('`', '``', $n) . '`';

$env = GreenPortalDatabase::env();
$rel = ['modo' => $aplicar ? 'APLICAR' : 'COMPARAR (nada é gravado)', 'destino' => $DEST, 'modelo' => $MOD, 'referencia' => $REF];
try {
    $pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
        (string)($env['GPT_DB_USERNAME'] ?? ''), (string)($env['GPT_DB_PASSWORD'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true]);
    $pdo->exec("SET SESSION collation_connection = 'utf8mb4_general_ci'");
    $one = static function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
    $all = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    foreach ([$DEST, $MOD, $REF] as $b) if (!(int)$one('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$b])) throw new RuntimeException("banco $b não existe");

    $tabelas = static function (string $b) use ($all): array {
        $r = [];
        foreach ($all("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$b]) as $t) $r[strtolower($t['TABLE_NAME'])] = $t['TABLE_NAME'];
        return $r;
    };
    $tM = $tabelas($MOD); $tD = $tabelas($DEST); $tR = $tabelas($REF);
    $conta = static fn(string $b, string $t): int => (int)$one('SELECT COUNT(*) FROM ' . $q($b) . '.' . $q($t));
    $colunas = static function (string $b, string $t) use ($all): array {
        return $all('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$b, $t]);
    };
    $digital = static function (string $b, string $t, array $cols) use ($one, $q): string {
        $ex = [];
        foreach ($cols as $c) {
            if (in_array(strtolower($c['DATA_TYPE']), ['datetime', 'timestamp'], true)) continue;
            if (preg_match('/^(alterad[oa]_por|criad[oa]_por|usuario_alteracao|codusuario_alteracao)/i', $c['COLUMN_NAME'])) continue;
            $ex[] = 'IFNULL(CAST(' . $q($c['COLUMN_NAME']) . ' AS BINARY), 0x00)';
        }
        if (!$ex) return '';
        return (string)$one('SELECT CONCAT(COUNT(*), ":", IFNULL(BIT_XOR(CRC32(CONCAT_WS(0x1f, ' . implode(', ', $ex) . '))), 0)) FROM ' . $q($b) . '.' . $q($t));
    };

    $copiar = []; $decidir = []; $fora = []; $sumare = []; $faltaNaSumare = [];
    foreach ($tM as $k => $t) {
        if (!isset($tD[$k])) { $faltaNaSumare[] = $t; continue; }
        $nM = $conta($MOD, $t);
        if ($nM === 0) continue;
        $nD = $conta($DEST, $tD[$k]);
        if ($nD > 0) { $sumare[$t] = $nD; continue; }
        if (preg_match($FORA, $t)) { $fora[$t] = $nM; continue; }
        $nR = isset($tR[$k]) ? $conta($REF, $tR[$k]) : -1;
        if ($nR !== $nM || $nM > 200000) { $decidir[$t] = "gmodelo $nM / " . ($nR < 0 ? 'não existe' : "Crown $nR"); continue; }
        $cols = $colunas($MOD, $t);
        $dM = $digital($MOD, $t, $cols); $dR = $digital($REF, $tR[$k], $colunas($REF, $tR[$k]));
        if ($dM !== '' && $dM === $dR) $copiar[$t] = $nM; else $decidir[$t] = "gmodelo $nM / Crown $nR (mesma quantidade, conteúdo diferente)";
    }
    $excluidas = [];
    foreach ($excluir as $x) foreach (array_keys($copiar) as $t) if (strtolower($t) === $x) { $excluidas[$t] = $copiar[$t]; unset($copiar[$t]); }
    $soNaSumare = array_values(array_diff_key($tD, $tM));
    ksort($copiar); ksort($decidir); ksort($fora); ksort($sumare);
    $rel['resumo'] = ['copiar' => count($copiar) . ' tabelas (' . array_sum($copiar) . ' linhas)', 'decidir' => count($decidir), 'fora' => count($fora),
        'ja_com_dados_na_sumare' => count($sumare), 'tabelas_do_gmodelo_que_faltam_na_sumare' => count($faltaNaSumare)];
    $rel['copiar'] = $copiar;
    if ($excluidas) $rel['excluidas_da_copia'] = $excluidas;
    if ($soNaSumare) $rel['tabelas_so_na_sumare'] = $soNaSumare;
    $rel['decidir'] = $decidir;
    if ($faltaNaSumare) $rel['tabelas_do_gmodelo_que_faltam_na_sumare'] = $faltaNaSumare;
    if ($detalhe) { $rel['ja_com_dados_na_sumare'] = $sumare; $rel['fora'] = $fora; }

    if ($aplicar) {
        $feito = []; $erros = [];
        $pdo->exec('SET SESSION FOREIGN_KEY_CHECKS = 0');
        $pdo->exec('SET @gp_sinc_legado = 1');
        foreach ($copiar as $t => $n) {
            try {
                if ($conta($DEST, $t) > 0) { $feito[$t] = 'já tinha linhas: não copiado'; continue; }
                $cs = array_map(static fn($c) => $q($c['COLUMN_NAME']), array_filter($colunas($DEST, $t), static fn($c) => stripos((string)$c['EXTRA'], 'GENERATED') === false));
                $lista = implode(', ', $cs);
                $pdo->exec('INSERT INTO ' . $q($DEST) . '.' . $q($t) . " ($lista) SELECT $lista FROM " . $q($MOD) . '.' . $q($t));
                $feito[$t] = $conta($DEST, $t);
                if (isset($REGRAS[strtolower($t)])) {
                    $pdo->exec('UPDATE ' . $q($DEST) . '.' . $q($t) . ' SET ' . $q($REGRAS[strtolower($t)]) . ' = 0');
                    $feito[$t] .= ' (regras desligadas)';
                }
            } catch (Throwable $e) { $erros[$t] = $e->getMessage(); }
        }
        $pdo->exec('SET @gp_sinc_legado = NULL');
        $pdo->exec('SET SESSION FOREIGN_KEY_CHECKS = 1');
        // regras automáticas que já existiam (não copiadas agora) também ficam desligadas
        foreach ($REGRAS as $t => $c) if (isset($tD[$t]) && !isset($feito[$t]) && $conta($DEST, $t) > 0) { $pdo->exec('UPDATE ' . $q($DEST) . '.' . $q($t) . ' SET ' . $q($c) . ' = 0'); $feito[$t] = 'regras desligadas'; }
        $rel['copiadas'] = $feito;
        if ($erros) $rel['erros_na_copia'] = $erros;

        // chaves estrangeiras: linhas copiadas que apontam para registro inexistente
        $fk = $all('SELECT k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE k
            WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL', [$DEST]);
        $quebradas = [];
        foreach ($fk as $f) {
            if (!isset($feito[$f['TABLE_NAME']])) continue;
            $n = (int)$one('SELECT COUNT(*) FROM ' . $q($DEST) . '.' . $q($f['TABLE_NAME']) . ' a WHERE a.' . $q($f['COLUMN_NAME']) . ' IS NOT NULL AND NOT EXISTS (SELECT 1 FROM '
                . $q($DEST) . '.' . $q($f['REFERENCED_TABLE_NAME']) . ' b WHERE b.' . $q($f['REFERENCED_COLUMN_NAME']) . ' = a.' . $q($f['COLUMN_NAME']) . ')');
            if ($n > 0) $quebradas[] = $f['TABLE_NAME'] . '.' . $f['COLUMN_NAME'] . ' → ' . $f['REFERENCED_TABLE_NAME'] . ": $n linha(s)";
        }
        $rel['chaves_estrangeiras_sem_par'] = $quebradas ?: 'nenhuma';

        // 290 e 435 no banco da Sumaré
        $php = PHP_BINARY;
        foreach (['290' => 'aplicar-migracao-290-painel-lateral.php', '435' => 'aplicar-migracao-435-ia-config-plano.php'] as $m => $arq) {
            $saida = []; $cod = 0;
            exec(escapeshellarg($php) . ' ' . escapeshellarg(__DIR__ . DIRECTORY_SEPARATOR . $arq) . ' --banco=' . $DEST . ' 2>&1', $saida, $cod);
            $txt = trim(implode("\n", $saida));
            $j = json_decode($txt, true);
            $rel['migracao_' . $m] = ['codigo_saida' => $cod, 'ok' => is_array($j) ? ($j['ok'] ?? null) : null, 'saida' => mb_substr($txt, 0, 1500)];
        }
    }

    // objetos: Sumaré × gmodelo
    $obj = static function (string $b) use ($one): array {
        return [
            'tabelas' => (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$b]),
            'views' => (int)$one('SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [$b]),
            'rotinas' => (int)$one('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?', [$b]),
            'gatilhos' => (int)$one('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$b]),
        ];
    };
    $rel['objetos'] = ['sumare' => $obj($DEST), 'gmodelo' => $obj($MOD)];
    $vf = $all('SELECT a.TABLE_NAME FROM information_schema.VIEWS a WHERE a.TABLE_SCHEMA = ? AND NOT EXISTS (SELECT 1 FROM information_schema.VIEWS b WHERE b.TABLE_SCHEMA = ? AND b.TABLE_NAME = a.TABLE_NAME)', [$MOD, $DEST]);
    if ($vf) $rel['objetos']['views_do_gmodelo_que_faltam'] = array_column($vf, 'TABLE_NAME');
    $rf = $all('SELECT a.ROUTINE_NAME FROM information_schema.ROUTINES a WHERE a.ROUTINE_SCHEMA = ? AND NOT EXISTS (SELECT 1 FROM information_schema.ROUTINES b WHERE b.ROUTINE_SCHEMA = ? AND b.ROUTINE_NAME = a.ROUTINE_NAME)', [$MOD, $DEST]);
    if ($rf) $rel['objetos']['rotinas_do_gmodelo_que_faltam'] = array_column($rf, 'ROUTINE_NAME');
} catch (Throwable $e) { $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
