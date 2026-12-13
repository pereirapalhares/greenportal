<?php
declare(strict_types=1);

/*
 * Migração 499 (13/12/2026) — Gestão das Empresas › Nova empresa: limpa os processos que terminaram em ERRO.
 * Hoje: processo 2 (banco gtesteclaude_dbp, sem empresa no universal).
 * --simular (OBRIGATÓRIO antes): lista o impacto — se o banco existe, quantas tabelas/linhas tem, se alguma empresa do universal
 *   (empresa.banco_dados ou empresa_migracao_config.banco_novo) aponta para ele, e o registro do processo.
 * Sem --simular e com --confirmar: só se nenhuma empresa apontar para o banco e o nome não for de empresa real/teste conhecida,
 *   faz DROP DATABASE do banco do processo e apaga o registro em empresa_nova (sp_crud_delete). Exclusão: duas rodadas.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-499-nova-empresa-erro.php --simular
 *      E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-499-nova-empresa-erro.php --confirmar
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$confirmar = in_array('--confirmar', $args, true);
$PROTEGIDOS = ['gmodelo_dbp', 'gmodelo2_dbp', 'gatlas_dbp', 'gcrown_dbp', 'gganchieta_dbp', 'ggdamericana_dbp', 'gluxottica_dbp', 'gluxotticasumare_dbp', 'garno_dbp', 'gcrownsim_dbp', 'gatlassim_dbp', 'glegislacao_dbp', 'guniversal_dbp'];
$env = GreenPortalDatabase::env();
$u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL'); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$g = GreenPortalDatabase::connect($env, 'information_schema', 'GPT'); $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$rel = ['ok' => true, 'migracao' => '499', 'modo' => $simular ? 'SIMULACAO' : ($confirmar ? 'APLICAR' : 'SEM_ACAO (use --simular ou --confirmar)'), 'processos' => []];
try {
    foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) {
        $l = array_change_key_case($l, CASE_UPPER);
        if ((string)$l['SITUACAO'] !== 'ERRO') continue;
        $id = (int)$l['CODNOVA']; $b = strtolower(trim((string)$l['BANCO']));
        $i = ['banco' => $b, 'codempresa' => $l['CODEMPRESA'] ?? null, 'erro_registrado' => mb_substr((string)($l['ERRO'] ?? $l['MENSAGEM'] ?? ''), 0, 300)];
        $st = $g->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'); $st->execute([$b]); $existe = (bool)$st->fetchColumn();
        $i['banco_existe'] = $existe;
        if ($existe) {
            $st = $g->prepare("SELECT COUNT(*), COALESCE(SUM(TABLE_ROWS),0) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"); $st->execute([$b]);
            [$nt, $nl] = $st->fetch(PDO::FETCH_NUM); $i['tabelas'] = (int)$nt; $i['linhas_estimadas'] = (int)$nl;
            $st = $g->prepare("SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?"); $st->execute([$b]); $i['views'] = (int)$st->fetchColumn();
        }
        $refs = [];
        foreach ($u->query('SELECT codempresa, nome, banco_dados FROM `empresa`')->fetchAll(PDO::FETCH_ASSOC) as $e) if (strtolower((string)$e['banco_dados']) === $b) $refs[] = 'empresa ' . $e['codempresa'] . ' ' . $e['nome'];
        try { foreach ($u->query('SELECT codempresa, banco_novo FROM `empresa_migracao_config`')->fetchAll(PDO::FETCH_ASSOC) as $e) if (strtolower((string)$e['banco_novo']) === $b) $refs[] = 'migracao_config da empresa ' . $e['codempresa']; } catch (Throwable) {}
        $i['referencias_no_universal'] = $refs;
        $pode = !$refs && !in_array($b, $PROTEGIDOS, true) && preg_match('/^g[a-z0-9_]+_dbp$/', $b);
        $i['pode_apagar'] = (bool)$pode;
        $i['acao'] = !$pode ? 'NÃO apaga (referenciado ou protegido)' : ($simular || !$confirmar ? 'apagaria: ' . ($existe ? 'DROP DATABASE ' . $b . ' + ' : '') . 'registro do processo ' . $id : '');
        if ($pode && $confirmar && !$simular) {
            if ($existe) $u->exec('DROP DATABASE `' . $b . '`');
            $s = $u->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['empresa_nova', json_encode(['CODNOVA' => $id])]); while ($s->nextRowset()) {} $s->closeCursor();
            $i['acao'] = ($existe ? 'banco apagado; ' : '') . 'registro do processo apagado';
        }
        $rel['processos'][$id] = $i;
    }
    if (!$rel['processos']) $rel['processos'] = 'nenhum processo em ERRO';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
