<?php
declare(strict_types=1);

/*
 * Fase 2 da Luxottica Sumaré (02/12/2026) — só leituras.
 * O que já existe no banco gluxotticasumare_dbp (criado quando? quantas tabelas, views, rotinas, gatilhos, linhas?),
 * as solicitações de migração da Sumaré (com as etapas) e o legado (contagem certa de tabelas).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-sumare-banco.php [--banco=gluxotticasumare_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

$banco = 'gluxotticasumare_dbp';
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $banco = strtolower(substr($a, 8));
$env = GreenPortalDatabase::env();
$rel = ['banco' => $banco];
try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $um = static function (string $sql, array $p = []) use ($u): array { $s = $u->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };

    $sch = $um('SELECT SCHEMA_NAME, DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$banco]);
    $rel['existe'] = (bool)$sch;
    if ($sch) {
        $rel['charset'] = $sch[0]['DEFAULT_CHARACTER_SET_NAME'] . ' / ' . $sch[0]['DEFAULT_COLLATION_NAME'];
        $c = $um("SELECT
            (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE') AS tabelas,
            (SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?) AS views,
            (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?) AS rotinas,
            (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?) AS gatilhos,
            (SELECT MIN(CREATE_TIME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE') AS primeira_tabela_criada_em,
            (SELECT MAX(CREATE_TIME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE') AS ultima_tabela_criada_em,
            (SELECT MAX(UPDATE_TIME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?) AS ultima_alteracao_de_dados,
            (SELECT MIN(CREATED) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?) AS primeira_rotina_criada_em", array_fill(0, 8, $banco))[0];
        $rel['conteudo'] = $c;
        $m = $um("SELECT
            (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'gmodelo_dbp' AND TABLE_TYPE = 'BASE TABLE') AS tabelas,
            (SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = 'gmodelo_dbp') AS views,
            (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'gmodelo_dbp') AS rotinas,
            (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'gmodelo_dbp') AS gatilhos")[0];
        $rel['gmodelo_para_comparar'] = $m;
        // linhas exatas das tabelas com dados (até 40)
        $tabs = $um("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME", [$banco]);
        $com = []; $total = 0;
        foreach ($tabs as $t) {
            $n = (int)$u->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $banco) . '`.`' . str_replace('`', '``', $t['TABLE_NAME']) . '`')->fetchColumn();
            if ($n > 0) { $com[$t['TABLE_NAME']] = $n; $total += $n; }
        }
        arsort($com);
        $rel['tabelas_com_dados'] = count($com);
        $rel['linhas_total'] = $total;
        $rel['maiores'] = array_slice($com, 0, 40, true);
    }

    // solicitações de migração da Sumaré (codempresa 141) ou para este banco
    $sol = $um("SELECT * FROM migracao_solicitacoes WHERE banco_destino = ? OR codempresa = 141 ORDER BY codsolicitacao", [$banco]);
    foreach ($sol as &$s) {
        foreach (array_keys($s) as $k) if (preg_match('/senha|password|token/i', (string)$k)) unset($s[$k]);
        try {
            $s['etapas'] = array_map(static fn($e) => implode(' | ', array_map(static fn($k, $v) => "$k=$v", array_keys(array_filter($e, static fn($v) => $v !== null && $v !== '')), array_filter($e, static fn($v) => $v !== null && $v !== ''))),
                $um('SELECT * FROM migracao_etapas WHERE codsolicitacao = ? ORDER BY ordem', [(int)$s['codsolicitacao']]));
        } catch (Throwable $e) { $s['etapas'] = 'erro: ' . $e->getMessage(); }
    }
    unset($s);
    $rel['solicitacoes'] = $sol;

    // legado
    foreach (['green_luxottica_sumare', 'green_luxottica_sumare_seguranca'] as $o) {
        $r = $um("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$o]);
        $rel['legado'][$o] = (int)$r[0]['n'] . ' tabelas';
    }
    $rel['ged'] = is_dir('E:\\projetoGreen\\GED\\green_luxottica_sumare') ? 'E:\\projetoGreen\\GED\\green_luxottica_sumare existe' : 'pasta do GED não encontrada';
} catch (Throwable $e) { $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
