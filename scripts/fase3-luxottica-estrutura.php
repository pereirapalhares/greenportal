<?php
declare(strict_types=1);

/*
 * Fase 3 da Luxottica (03/12/2026): deixa a ESTRUTURA do gluxottica_dbp igual à do gmodelo_dbp (que é igual à da Crown),
 * sem apagar nada e sem mexer nos dados de uso.
 *
 * O que faz (só o que falta ou está diferente; o que existe só na Luxottica fica como está):
 *   1. tabelas que faltam (estrutura do gmodelo, sem dados);
 *   2. colunas que faltam (mesma definição e posição do gmodelo); colunas com definição diferente: só listadas;
 *   3. índices e chaves estrangeiras que faltam (um índice único que bate em linhas repetidas fica listado como erro);
 *   4. views que faltam ou diferentes (versão do gmodelo); várias passadas por causa da dependência entre views;
 *   5. rotinas (procedures/funções) e 6. gatilhos que faltam ou diferentes; se a nova versão falhar, a antiga volta.
 *   7. semente: tabelas vazias na Luxottica com o MESMO conteúdo no gmodelo e na Crown (critério da Fase 2 da Sumaré);
 *      regras automáticas copiadas ficam DESLIGADAS; nenhuma regra de e-mail; gatilhos de sincronismo calados.
 *   8. marca da Reavaliação por mudança de lei (346) se a tabela de controle for criada agora (evita milhares de tarefas);
 *   9. migração 290 (painel lateral) no banco da Luxottica.
 * Diferenças esperadas, não aplicadas: vw_painel_prazos e vw_painel_calendario (a 290 monta conforme os dados),
 * vw_unidades_admin (é por empresa), trg_fo_tipotreinamentos_antes_excluir (mesmo efeito).
 * Antes de aplicar: backup completo do banco (mysqldump com rotinas e gatilhos) em E:\backup\fase3_<banco>_<data>.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\fase3-luxottica-estrutura.php            (simulação: nada é gravado)
 *      ... --aplicar                                                                       (backup e aplicação)
 *      ... --banco=gluxottica_dbp  --sem-semente
 * Relatório completo: E:\backup\fase3_<banco>_<data>\relatorio.json; na tela, o resumo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$semSemente = in_array('--sem-semente', $args, true);
$DEST = 'gluxottica_dbp'; $MOD = 'gmodelo_dbp'; $REF = 'gcrown_dbp';
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $DEST = strtolower(substr($a, 8));
if (!preg_match('/^g[a-z0-9_]+_dbp$/', $DEST) || in_array($DEST, [$MOD, $REF], true)) { fwrite(STDERR, "Banco inválido: $DEST\n"); exit(1); }
$ESPERADAS = ['view' => ['vw_painel_prazos', 'vw_painel_calendario', 'vw_unidades_admin'], 'trigger' => ['trg_fo_tipotreinamentos_antes_excluir']];
$FORA = '/^(green_|orq_|busca_|ia_consumo|ia_limite|ia_config|plano_semana|alertas_|email|smtp|registros_migracao|migracao_|sessao|sessoes|tmp_|bkp|log_|logs?$|logs_|lei_reav)|(_log|_logs|_bkp|_bkp\d*|_controle|_fila|_historico|_execucoes|_tentativas|_cache)$/i';
$REGRAS = ['fo_regras_documentos' => 'ativo', 'resp_regras' => 'ATIVO', 'nc_lembrete_regras' => 'ATIVO'];
$q = static fn(string $n): string => '`' . str_replace('`', '``', $n) . '`';
$norm = static fn(string $s): string => strtolower(preg_replace('/\s+/', ' ', trim($s)) ?? '');

$env = GreenPortalDatabase::env();
$dir = 'E:\\backup\\fase3_' . $DEST . '_' . date('Ymd_Hi');
$rel = ['modo' => $aplicar ? 'APLICAR' : 'SIMULAR (nada é gravado)', 'banco' => $DEST, 'modelo' => $MOD, 'referencia' => $REF, 'inicio' => date('d/m/Y H:i:s')];
$resumo = [];
try {
    $pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
        (string)($env['GPT_DB_USERNAME'] ?? ''), (string)($env['GPT_DB_PASSWORD'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("SET SESSION collation_connection = 'utf8mb4_general_ci'");
    $modoOriginal = (string)$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $one = static function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
    $all = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $row = static function (string $sql) use ($pdo): array { $s = $pdo->query($sql); $r = $s->fetch(PDO::FETCH_NUM) ?: []; $s->closeCursor(); return $r; };
    foreach ([$DEST, $MOD, $REF] as $b) if (!(int)$one('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$b])) throw new RuntimeException("banco $b não existe");
    $exec = static function (string $sql, string $modo = '') use ($pdo, $modoOriginal): void {
        if ($modo !== '') $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($modo));
        try { $pdo->exec($sql); } finally { if ($modo !== '') $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($modoOriginal)); }
    };
    $semDefiner = static fn(string $s): string => preg_replace('/\sDEFINER\s*=\s*(`[^`]*`|\'[^\']*\'|\S+)@(`[^`]*`|\'[^\']*\'|\S+)/i', '', $s, 1) ?? $s;
    $semEsquema = static fn(string $s, string $b): string => str_ireplace(['`' . $b . '`.', $b . '.'], '', $s);

    // ---------------------------------------------------------------- tabelas, colunas, índices
    $tabelas = static function (string $b) use ($all): array {
        $r = []; foreach ($all("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$b]) as $t) $r[strtolower($t['TABLE_NAME'])] = $t['TABLE_NAME'];
        return $r;
    };
    $tM = $tabelas($MOD); $tD = $tabelas($DEST); $tR = $tabelas($REF);
    $createTable = static fn(string $b, string $t): string => (string)($row('SHOW CREATE TABLE ' . $q($b) . '.' . $q($t))[1] ?? '');
    $partes = static function (string $create): array {
        $cols = []; $ordem = []; $idx = [];
        foreach (preg_split('/\R/', $create) as $l) {
            $l = rtrim(trim($l), ',');
            if (preg_match('/^`((?:[^`]|``)+)`\s/', $l, $m)) { $cols[strtolower($m[1])] = $l; $ordem[] = $m[1]; }
            elseif (preg_match('/^(UNIQUE KEY|KEY|FULLTEXT KEY|SPATIAL KEY)\s+`((?:[^`]|``)+)`/i', $l, $m)) $idx['i:' . strtolower($m[2])] = $l;
            elseif (preg_match('/^CONSTRAINT\s+`((?:[^`]|``)+)`/i', $l, $m)) $idx['c:' . strtolower($m[1])] = $l;
            elseif (preg_match('/^PRIMARY KEY/i', $l)) $idx['p:primary'] = $l;
        }
        return [$cols, $ordem, $idx];
    };
    $novasTabelas = []; $novasColunas = []; $colunasDiferentes = []; $novosIndices = [];
    foreach ($tM as $k => $t) {
        $cM = $createTable($MOD, $t);
        if (!isset($tD[$k])) { $novasTabelas[$t] = preg_replace('/\sAUTO_INCREMENT=\d+/i', '', $cM); continue; }
        [$colsM, $ordemM, $idxM] = $partes($cM);
        [$colsD, , $idxD] = $partes($createTable($DEST, $tD[$k]));
        $anterior = null;
        foreach ($ordemM as $c) {
            $kc = strtolower($c);
            if (!isset($colsD[$kc])) $novasColunas[] = ['tabela' => $tD[$k], 'coluna' => $c, 'sql' => 'ALTER TABLE ' . $q($tD[$k]) . ' ADD COLUMN ' . $colsM[$kc] . ($anterior === null ? ' FIRST' : ' AFTER ' . $q($anterior))];
            elseif ($norm($colsD[$kc]) !== $norm($colsM[$kc])) $colunasDiferentes[] = $tD[$k] . '.' . $c . ' — Luxottica: ' . $colsD[$kc] . ' | modelo: ' . $colsM[$kc];
            $anterior = $c;
        }
        foreach ($idxM as $ki => $def) {
            if (isset($idxD[$ki]) || $ki === 'p:primary') continue;
            $novosIndices[] = ['tabela' => $tD[$k], 'indice' => substr($ki, 2), 'sql' => 'ALTER TABLE ' . $q($tD[$k]) . ' ADD ' . $def, 'fk' => $ki[0] === 'c'];
        }
    }
    foreach ($novasTabelas as $t => $sql) {
        [, , $idx] = $partes($sql);
        // as chaves estrangeiras das tabelas novas vão no fim (podem apontar para outra tabela nova)
        foreach ($idx as $ki => $def) if ($ki[0] === 'c') { $novasTabelas[$t] = preg_replace('/,\s*\R\s*' . preg_quote($def, '/') . '/', '', $novasTabelas[$t]); $novosIndices[] = ['tabela' => $t, 'indice' => substr($ki, 2), 'sql' => 'ALTER TABLE ' . $q($t) . ' ADD ' . $def, 'fk' => true]; }
    }

    // ---------------------------------------------------------------- views, rotinas, gatilhos
    $views = static function (string $b) use ($all, $semEsquema): array {
        $r = []; foreach ($all('SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [$b]) as $v) $r[strtolower($v['TABLE_NAME'])] = [$v['TABLE_NAME'], $semEsquema((string)$v['VIEW_DEFINITION'], $b)];
        return $r;
    };
    $vM = $views($MOD); $vD = $views($DEST);
    $viewsAplicar = []; $viewsFaltam = []; $viewsDiferentes = [];
    foreach ($vM as $k => [$n, $def]) {
        if (in_array($k, $ESPERADAS['view'], true)) continue;
        if (!isset($vD[$k])) $viewsFaltam[] = $n; elseif ($norm($vD[$k][1]) !== $norm($def)) $viewsDiferentes[] = $n; else continue;
        $viewsAplicar[$n] = $semEsquema($semDefiner((string)($row('SHOW CREATE VIEW ' . $q($MOD) . '.' . $q($n))[1] ?? '')), $MOD);
    }
    $rotinas = static function (string $b) use ($all): array {
        $r = []; foreach ($all('SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?', [$b]) as $x) $r[strtolower($x['ROUTINE_TYPE'] . ':' . $x['ROUTINE_NAME'])] = [$x['ROUTINE_TYPE'], $x['ROUTINE_NAME']];
        return $r;
    };
    $criaRotina = static function (string $b, string $tipo, string $n) use ($pdo, $q, $semDefiner, $semEsquema): array {
        $s = $pdo->query('SHOW CREATE ' . $tipo . ' ' . $q($b) . '.' . $q($n)); $r = $s->fetch(PDO::FETCH_ASSOC) ?: []; $s->closeCursor();
        $sql = (string)($r['Create Procedure'] ?? $r['Create Function'] ?? '');
        return [$semEsquema($semDefiner($sql), $b), (string)($r['sql_mode'] ?? '')];
    };
    $rM = $rotinas($MOD); $rD = $rotinas($DEST);
    $rotinasAplicar = []; $rotinasFaltam = []; $rotinasDiferentes = [];
    foreach ($rM as $k => [$tipo, $n]) {
        [$sqlM, $modoM] = $criaRotina($MOD, $tipo, $n);
        if (!isset($rD[$k])) { $rotinasFaltam[] = $n; $rotinasAplicar[$n] = [$tipo, $sqlM, $modoM, null]; continue; }
        $atual = $criaRotina($DEST, $tipo, $rD[$k][1]);
        if ($norm($atual[0]) !== $norm($sqlM)) { $rotinasDiferentes[] = $n; $rotinasAplicar[$n] = [$tipo, $sqlM, $modoM, $atual]; }
    }
    $gatilhos = static function (string $b) use ($all): array {
        $r = []; foreach ($all('SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_ORDER FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION, ACTION_ORDER', [$b]) as $x) $r[strtolower($x['TRIGGER_NAME'])] = $x;
        return $r;
    };
    $criaGatilho = static function (string $b, string $n) use ($pdo, $q, $semDefiner, $semEsquema): array {
        $s = $pdo->query('SHOW CREATE TRIGGER ' . $q($b) . '.' . $q($n)); $r = $s->fetch(PDO::FETCH_ASSOC) ?: []; $s->closeCursor();
        return [$semEsquema($semDefiner((string)($r['SQL Original Statement'] ?? '')), $b), (string)($r['sql_mode'] ?? '')];
    };
    $gM = $gatilhos($MOD); $gD = $gatilhos($DEST);
    $gatilhosAplicar = []; $gatilhosFaltam = []; $gatilhosDiferentes = [];
    foreach ($gM as $k => $x) {
        if (in_array($k, $ESPERADAS['trigger'], true)) continue;
        $n = $x['TRIGGER_NAME']; [$sqlM, $modoM] = $criaGatilho($MOD, $n);
        if (!isset($gD[$k])) { if (!isset($tD[strtolower($x['EVENT_OBJECT_TABLE'])]) && !isset($novasTabelas[$x['EVENT_OBJECT_TABLE']])) continue; $gatilhosFaltam[] = $n; $gatilhosAplicar[$n] = [$sqlM, $modoM, null]; continue; }
        $atual = $criaGatilho($DEST, $gD[$k]['TRIGGER_NAME']);
        if ($norm($atual[0]) !== $norm($sqlM)) { $gatilhosDiferentes[] = $n; $gatilhosAplicar[$n] = [$sqlM, $modoM, $atual]; }
    }

    $rel['plano'] = [
        'tabelas_novas' => array_keys($novasTabelas),
        'colunas_novas' => array_map(static fn($c) => $c['tabela'] . '.' . $c['coluna'], $novasColunas),
        'indices_novos' => array_map(static fn($i) => $i['tabela'] . '.' . $i['indice'] . ($i['fk'] ? ' (chave estrangeira)' : ''), $novosIndices),
        'views_que_faltam' => $viewsFaltam, 'views_diferentes' => $viewsDiferentes,
        'rotinas_que_faltam' => $rotinasFaltam, 'rotinas_diferentes' => $rotinasDiferentes,
        'gatilhos_que_faltam' => $gatilhosFaltam, 'gatilhos_diferentes' => $gatilhosDiferentes,
        'colunas_com_definicao_diferente_so_listadas' => $colunasDiferentes,
        'tabelas_so_na_luxottica_ficam' => array_values(array_diff_key($tD, $tM)),
    ];
    $resumo['plano'] = ['tabelas novas' => count($novasTabelas), 'colunas novas' => count($novasColunas), 'índices/chaves novos' => count($novosIndices),
        'views (faltam/diferentes)' => count($viewsFaltam) . '/' . count($viewsDiferentes), 'rotinas (faltam/diferentes)' => count($rotinasFaltam) . '/' . count($rotinasDiferentes),
        'gatilhos (faltam/diferentes)' => count($gatilhosFaltam) . '/' . count($gatilhosDiferentes), 'colunas com definição diferente (só listadas)' => count($colunasDiferentes)];

    if ($aplicar) {
        // ------------------------------------------------------------ backup
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $dump = $env['MYSQLDUMP_PATH'] ?? 'E:\\wamp\\bin\\mysql\\mysql8.4.7\\bin\\mysqldump.exe';
        $arq = $dir . DIRECTORY_SEPARATOR . $DEST . '.sql';
        $cmd = '"' . $dump . '" --host=' . escapeshellarg((string)($env['GPT_DB_HOST'] ?? '127.0.0.1')) . ' --port=' . escapeshellarg((string)($env['GPT_DB_PORT'] ?? '3306'))
            . ' --user=' . escapeshellarg((string)($env['GPT_DB_USERNAME'] ?? '')) . ' --password=' . escapeshellarg((string)($env['GPT_DB_PASSWORD'] ?? ''))
            . ' --default-character-set=utf8mb4 --init-command=' . escapeshellarg("SET SESSION collation_connection = '" . ($env['BACKUP_COLLATION'] ?? 'utf8mb4_general_ci') . "'")
            . ' --single-transaction --routines --triggers --events --hex-blob --result-file=' . escapeshellarg($arq) . ' ' . escapeshellarg($DEST) . ' 2>&1';
        $saida = []; $cod = 0; exec($cmd, $saida, $cod);
        $tam = is_file($arq) ? (int)filesize($arq) : 0;
        $fim = $tam > 0 ? (string)file_get_contents($arq, false, null, max(0, $tam - 200)) : '';
        if ($cod !== 0 || $tam < 1000000 || !str_contains($fim, 'Dump completed')) throw new RuntimeException('Backup falhou (código ' . $cod . ', ' . $tam . ' bytes): ' . mb_substr(implode(' ', $saida), 0, 300) . ' — nada foi aplicado.');
        $rel['backup'] = $arq . ' (' . number_format($tam / 1048576, 1, ',', '.') . ' MB)'; $resumo['backup'] = $rel['backup'];

        $pdo->exec('USE ' . $q($DEST));
        $pdo->exec('SET SESSION FOREIGN_KEY_CHECKS = 0');
        $pdo->exec('SET @gp_sinc_legado = 1');
        $feito = []; $erros = [];
        $tenta = static function (string $grupo, string $nome, callable $f) use (&$feito, &$erros): bool {
            try { $f(); $feito[$grupo] = ($feito[$grupo] ?? 0) + 1; return true; } catch (Throwable $e) { $erros[$grupo][$nome] = $e->getMessage(); return false; }
        };
        $existiaReav = isset($tD['lei_reav_controle']);
        foreach ($novasTabelas as $t => $sql) $tenta('tabelas', $t, static fn() => $exec($sql));
        foreach ($novasColunas as $c) $tenta('colunas', $c['tabela'] . '.' . $c['coluna'], static fn() => $exec($c['sql']));
        foreach ($novosIndices as $i) if (!$i['fk']) $tenta('indices', $i['tabela'] . '.' . $i['indice'], static fn() => $exec($i['sql']));
        foreach ($novosIndices as $i) if ($i['fk']) $tenta('chaves_estrangeiras', $i['tabela'] . '.' . $i['indice'], static fn() => $exec($i['sql']));
        // views: várias passadas (uma view pode usar outra que ainda não foi criada)
        $pend = $viewsAplicar;
        $ultimo = [];
        for ($passo = 0; $pend && $passo < 8; $passo++) {
            $antes = count($pend); $ultimo = [];
            foreach ($pend as $n => $sql) {
                try { $exec(preg_replace('/^CREATE\s+/i', 'CREATE OR REPLACE ', $sql, 1)); unset($pend[$n]); $feito['views'] = ($feito['views'] ?? 0) + 1; }
                catch (Throwable $e) { $ultimo[$n] = $e->getMessage(); }
            }
            if (count($pend) === $antes) break; // nenhuma view nova nesta passada
        }
        if ($pend) foreach ($pend as $n => $_) $erros['views'][$n] = $ultimo[$n] ?? 'não criada';
        foreach ($rotinasAplicar as $n => [$tipo, $sql, $modo, $antiga]) {
            $tenta('rotinas', $n, static function () use ($exec, $q, $tipo, $n, $sql, $modo, $antiga) {
                if ($antiga !== null) $exec('DROP ' . $tipo . ' IF EXISTS ' . $q($n));
                try { $exec($sql, $modo); }
                catch (Throwable $e) { if ($antiga !== null) { try { $exec($antiga[0], $antiga[1]); } catch (Throwable) {} } throw new RuntimeException($e->getMessage() . ($antiga !== null ? ' (versão antiga mantida)' : '')); }
            });
        }
        foreach ($gatilhosAplicar as $n => [$sql, $modo, $antiga]) {
            $tenta('gatilhos', $n, static function () use ($exec, $q, $n, $sql, $modo, $antiga) {
                if ($antiga !== null) $exec('DROP TRIGGER IF EXISTS ' . $q($n));
                try { $exec($sql, $modo); }
                catch (Throwable $e) { if ($antiga !== null) { try { $exec($antiga[0], $antiga[1]); } catch (Throwable) {} } throw new RuntimeException($e->getMessage() . ($antiga !== null ? ' (versão antiga mantida)' : '')); }
            });
        }

        // ------------------------------------------------------------ semente (critério da Fase 2)
        if (!$semSemente) {
            $tD2 = $tabelas($DEST);
            $conta = static fn(string $b, string $t): int => (int)$one('SELECT COUNT(*) FROM ' . $q($b) . '.' . $q($t));
            $colunas = static fn(string $b, string $t): array => $all('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$b, $t]);
            $digital = static function (string $b, string $t, array $cols) use ($one, $q): string {
                $ex = [];
                foreach ($cols as $c) {
                    if (in_array(strtolower($c['DATA_TYPE']), ['datetime', 'timestamp'], true)) continue;
                    if (preg_match('/^(alterad[oa]_por|criad[oa]_por|usuario_alteracao|codusuario_alteracao)/i', $c['COLUMN_NAME'])) continue;
                    $ex[] = 'IFNULL(CAST(' . $q($c['COLUMN_NAME']) . ' AS BINARY), 0x00)';
                }
                return $ex ? (string)$one('SELECT CONCAT(COUNT(*), ":", IFNULL(BIT_XOR(CRC32(CONCAT_WS(0x1f, ' . implode(', ', $ex) . '))), 0)) FROM ' . $q($b) . '.' . $q($t)) : '';
            };
            $copiadas = []; $decidir = [];
            foreach ($tM as $k => $t) {
                if (!isset($tD2[$k]) || preg_match($FORA, $t)) continue;
                $nM = $conta($MOD, $t); if ($nM === 0 || $conta($DEST, $tD2[$k]) > 0) continue;
                $nR = isset($tR[$k]) ? $conta($REF, $tR[$k]) : -1;
                if ($nR !== $nM || $nM > 200000) { $decidir[$t] = "gmodelo $nM / " . ($nR < 0 ? 'não existe na Crown' : "Crown $nR"); continue; }
                $dM = $digital($MOD, $t, $colunas($MOD, $t));
                if ($dM === '' || $dM !== $digital($REF, $tR[$k], $colunas($REF, $tR[$k]))) { $decidir[$t] = "gmodelo $nM / Crown $nR (conteúdo diferente)"; continue; }
                try {
                    $cs = array_map(static fn($c) => $q($c['COLUMN_NAME']), array_filter($colunas($DEST, $tD2[$k]), static fn($c) => stripos((string)$c['EXTRA'], 'GENERATED') === false));
                    $lista = implode(', ', $cs);
                    $pdo->exec('INSERT INTO ' . $q($DEST) . '.' . $q($tD2[$k]) . " ($lista) SELECT $lista FROM " . $q($MOD) . '.' . $q($t));
                    $copiadas[$t] = $conta($DEST, $tD2[$k]);
                    if (isset($REGRAS[$k])) { $pdo->exec('UPDATE ' . $q($DEST) . '.' . $q($tD2[$k]) . ' SET ' . $q($REGRAS[$k]) . ' = 0'); $copiadas[$t] .= ' (regras desligadas)'; }
                } catch (Throwable $e) { $erros['semente'][$t] = $e->getMessage(); }
            }
            $rel['semente_copiada'] = $copiadas; $rel['semente_a_decidir_nada_copiado'] = $decidir;
            $resumo['semente'] = count($copiadas) . ' tabelas copiadas (' . array_sum(array_map('intval', $copiadas)) . ' linhas); ' . count($decidir) . ' a decidir (nada copiado)';
        }
        $pdo->exec('SET @gp_sinc_legado = NULL');
        $pdo->exec('SET SESSION FOREIGN_KEY_CHECKS = 1');

        // ------------------------------------------------------------ marca da reavaliação (346)
        if (!$existiaReav && isset($tabelas($DEST)['lei_reav_controle'])) {
            try {
                $ult = (int)$pdo->query('SELECT COALESCE(MAX(CODALTERACAO),0) FROM ' . $q($DEST) . '.`vw_lei_alteracoes`')->fetchColumn();
                $st = $pdo->prepare('CALL ' . $q($DEST) . '.`sp_lei_reav_marca`(?)'); $st->execute([(string)$ult]); while ($st->nextRowset()) {} $st->closeCursor();
                $resumo['reavaliacao_346'] = 'marca gravada em ' . $ult;
            } catch (Throwable $e) { $erros['reavaliacao_346'] = $e->getMessage(); }
        } else $resumo['reavaliacao_346'] = $existiaReav ? 'já existia (sem mudança)' : 'tabela não existe';

        // ------------------------------------------------------------ 290
        $saida = []; $cod = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . DIRECTORY_SEPARATOR . 'aplicar-migracao-290-painel-lateral.php') . ' --banco=' . $DEST . ' 2>&1', $saida, $cod);
        $j = json_decode(trim(implode("\n", $saida)), true);
        $resumo['migracao_290'] = $cod === 0 && (!is_array($j) || ($j['ok'] ?? true)) ? 'ok' : 'ERRO (ver relatório)';
        $rel['migracao_290'] = mb_substr(trim(implode("\n", $saida)), 0, 2000);

        $rel['aplicado'] = $feito; $rel['erros'] = $erros;
        $resumo['aplicado'] = $feito;
        $resumo['erros'] = array_map('count', $erros) ?: 'nenhum';
    }

    // ---------------------------------------------------------------- comparação final
    $obj = static function (string $b) use ($one): array {
        return ['tabelas' => (int)$one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$b]),
            'views' => (int)$one('SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [$b]),
            'rotinas' => (int)$one('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?', [$b]),
            'gatilhos' => (int)$one('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$b])];
    };
    $resumo['objetos'] = [$DEST => $obj($DEST), $MOD => $obj($MOD), $REF => $obj($REF)];
} catch (Throwable $e) { $resumo['erro'] = $e->getMessage(); $rel['erro'] = $e->getMessage(); }
$rel['fim'] = date('d/m/Y H:i:s');
if (!is_dir($dir)) @mkdir($dir, 0775, true);
@file_put_contents($dir . DIRECTORY_SEPARATOR . 'relatorio.json', json_encode($rel + ['resumo' => $resumo], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo json_encode(['modo' => $rel['modo'], 'banco' => $DEST, 'relatorio' => $dir . '\\relatorio.json'] + $resumo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
