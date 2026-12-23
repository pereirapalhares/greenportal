<?php
declare(strict_types=1);

/*
 * Migração 552 (21/12/2026) — Não Conformidades › Minhas ocorrências: desempenho e "Meu papel" (opção 2 aprovada pelo usuário).
 * Em cada empresa com vminhasocorrenciasnc:
 *   1. mede a consulta da tela (contagem e 1ª página de um usuário com muitas NCs) ANTES;
 *   2. cria os índices que faltam nas colunas usadas para achar as NCs de uma pessoa (nc_indicacao_ocorrencia: emitente, gestor,
 *      responsável; nc_planodeacao: usuário, ocorrência, causa; nc_causas: ocorrência);
 *   3. recria vminhasocorrenciasnc com as MESMAS colunas + MEU_PAPEL ("Gestor/Responsável", "Responsável por ação",
 *      "Emitente (acompanho)", pela ordem de prioridade) + PAPEL_FILTRO (|todos|meus|gestor|acao|emitente|, para o filtro da barra).
 *      Uma linha por NC e pessoa, como antes (mesmos papéis: emitente, gestor, responsável, ação do plano e ação das causas);
 *   4. mede DEPOIS; se a tela ficar mais lenta que antes (mais de 1,5x e mais de 300 ms), volta a definição antiga da view
 *      (os índices ficam: só ajudam).
 * Uso: php scripts\aplicar-migracao-552-nc-minhas-papel.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '552', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

$INDICES = [
    ['nc_indicacao_ocorrencia', 'CODUSUARIO_EMISSOR', 'ix_nc_ind_emissor'],
    ['nc_indicacao_ocorrencia', 'CODUSUARIO_GESTOR', 'ix_nc_ind_gestor'],
    ['nc_indicacao_ocorrencia', 'CODUSUARIO_RESPONSAVEL', 'ix_nc_ind_responsavel'],
    ['nc_planodeacao', 'CODUSUARIO', 'ix_nc_plano_usuario'],
    ['nc_planodeacao', 'CODOCORRENCIA', 'ix_nc_plano_ocorrencia'],
    ['nc_planodeacao', 'CODCAUSA', 'ix_nc_plano_causa'],
    ['nc_causas', 'CODOCORRENCIA', 'ix_nc_causas_ocorrencia'],
    ['nc_causas', 'CODCAUSA', 'ix_nc_causas_causa'],
];

foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t): bool => (int)($q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t])[0]['n'] ?? 0) > 0;
        $coluna = static fn(string $t, string $c): bool => (int)($q('SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$t, $c])[0]['n'] ?? 0) > 0;
        if (!$existe('vminhasocorrenciasnc') || !$existe('vlistadeocorrenciasnc') || !$existe('nc_indicacao_ocorrencia')) { $rel['empresas'][$banco] = 'sem Não Conformidades: ignorada'; continue; }

        // usuário de teste da medição: quem tem mais NCs na view
        $u = $q('SELECT CODUSUARIO_EMISSOR u, COUNT(*) n FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_EMISSOR IS NOT NULL GROUP BY CODUSUARIO_EMISSOR ORDER BY n DESC LIMIT 1');
        $uid = (int)($u[0]['u'] ?? 0);
        $medir = static function () use ($q, $uid): array {
            $t0 = microtime(true);
            $n = (int)($q("SELECT COUNT(*) n FROM vminhasocorrenciasnc WHERE CODUSUARIO_ENVOLVIDO = ? AND ETAPA <> 'Finalizado'", [$uid])[0]['n'] ?? 0);
            $t1 = microtime(true);
            $q("SELECT * FROM vminhasocorrenciasnc WHERE CODUSUARIO_ENVOLVIDO = ? AND ETAPA <> 'Finalizado' ORDER BY CODOCORRENCIA DESC LIMIT 25", [$uid]);
            $t2 = microtime(true);
            return ['ncs' => $n, 'contagem_ms' => (int)round(($t1 - $t0) * 1000), 'pagina_ms' => (int)round(($t2 - $t1) * 1000)];
        };
        $e['linhas'] = ['nc_indicacao_ocorrencia' => (int)($q('SELECT COUNT(*) n FROM nc_indicacao_ocorrencia')[0]['n'] ?? 0),
            'nc_planodeacao' => $existe('nc_planodeacao') ? (int)($q('SELECT COUNT(*) n FROM nc_planodeacao')[0]['n'] ?? 0) : null,
            'nc_causas' => $existe('nc_causas') ? (int)($q('SELECT COUNT(*) n FROM nc_causas')[0]['n'] ?? 0) : null];
        $e['antes'] = $medir();

        // índices
        $idx = [];
        foreach ($INDICES as [$t, $c, $nome]) {
            if (!$existe($t) || !$coluna($t, $c)) { $idx["$t.$c"] = 'coluna não existe'; continue; }
            $tem = (int)($q('SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND SEQ_IN_INDEX = 1', [$t, $c])[0]['n'] ?? 0) > 0;
            if ($tem) { $idx["$t.$c"] = 'já tem'; continue; }
            if ($simular) { $idx["$t.$c"] = 'será criado'; continue; }
            $p->exec("ALTER TABLE `$t` ADD INDEX `$nome` (`$c`)");
            $idx["$t.$c"] = 'criado';
        }
        $e['indices'] = $idx;

        // nova view
        $cols = array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vminhasocorrenciasnc' ORDER BY ORDINAL_POSITION"), 'COLUMN_NAME');
        $colsLista = array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vlistadeocorrenciasnc'"), 'COLUMN_NAME');
        $sel = [];
        foreach ($cols as $c) {
            if (in_array($c, ['CODUSUARIO_ENVOLVIDO', 'MEU_PAPEL', 'PAPEL_FILTRO'], true)) continue;
            if (!in_array($c, $colsLista, true)) throw new RuntimeException("coluna $c não existe em vlistadeocorrenciasnc");
            $sel[] = $c === 'ETAPA' ? '(CONVERT(`fn_nc_etapa`(v.`ETAPA`) USING utf8mb4) COLLATE utf8mb4_0900_ai_ci) AS `ETAPA`' : 'v.`' . $c . '` AS `' . $c . '`';
        }
        $partes = [
            "SELECT CODOCORRENCIA, CODUSUARIO_EMISSOR AS CODUSUARIO_ENVOLVIDO, 'E' AS P FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_EMISSOR IS NOT NULL",
            "SELECT CODOCORRENCIA, CODUSUARIO_GESTOR, 'G' FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_GESTOR IS NOT NULL",
            "SELECT CODOCORRENCIA, CODUSUARIO_RESPONSAVEL, 'G' FROM nc_indicacao_ocorrencia WHERE CODUSUARIO_RESPONSAVEL IS NOT NULL",
        ];
        if ($existe('nc_planodeacao') && $coluna('nc_planodeacao', 'CODUSUARIO')) {
            if ($coluna('nc_planodeacao', 'CODOCORRENCIA')) $partes[] = "SELECT CODOCORRENCIA, CODUSUARIO, 'A' FROM nc_planodeacao WHERE CODUSUARIO IS NOT NULL";
            if ($existe('nc_causas') && $coluna('nc_causas', 'CODCAUSA') && $coluna('nc_planodeacao', 'CODCAUSA') && $coluna('nc_causas', 'CODOCORRENCIA'))
                $partes[] = "SELECT c.CODOCORRENCIA, p.CODUSUARIO, 'A' FROM nc_causas c JOIN nc_planodeacao p ON p.CODCAUSA = c.CODCAUSA WHERE p.CODUSUARIO IS NOT NULL";
        }
        $papel = "CONVERT(CASE WHEN env.G = 1 THEN 'Gestor/Responsável' WHEN env.A = 1 THEN 'Responsável por ação' ELSE 'Emitente (acompanho)' END USING utf8mb4) COLLATE utf8mb4_0900_ai_ci";
        $filtro = "CONVERT(CONCAT('|todos|', IF(env.G = 1 OR env.A = 1, 'meus|', ''), IF(env.G = 1, 'gestor|', ''), IF(env.A = 1, 'acao|', ''), IF(env.E = 1, 'emitente|', '')) USING utf8mb4) COLLATE utf8mb4_0900_ai_ci";
        $nova = 'CREATE OR REPLACE VIEW `vminhasocorrenciasnc` AS SELECT ' . implode(', ', $sel) . ', env.CODUSUARIO_ENVOLVIDO AS `CODUSUARIO_ENVOLVIDO`, '
            . $papel . ' AS `MEU_PAPEL`, ' . $filtro . ' AS `PAPEL_FILTRO` FROM `vlistadeocorrenciasnc` v JOIN ('
            . "SELECT x.CODOCORRENCIA, x.CODUSUARIO_ENVOLVIDO, MAX(x.P = 'G') AS G, MAX(x.P = 'A') AS A, MAX(x.P = 'E') AS E FROM ("
            . implode(' UNION ALL ', $partes) . ') x GROUP BY x.CODOCORRENCIA, x.CODUSUARIO_ENVOLVIDO) env ON env.CODOCORRENCIA = v.CODOCORRENCIA';
        $e['papeis_considerados'] = count($partes);
        if ($simular) { $e['view'] = 'será recriada com MEU_PAPEL e PAPEL_FILTRO'; $rel['empresas'][$banco] = $e; continue; }

        $antiga = (string)($q('SHOW CREATE VIEW `vminhasocorrenciasnc`')[0]['Create View'] ?? '');
        $p->exec($nova);
        $depois = $medir();
        $e['depois'] = $depois;
        $lento = ($depois['contagem_ms'] + $depois['pagina_ms']) > 1.5 * ($e['antes']['contagem_ms'] + $e['antes']['pagina_ms']) && ($depois['contagem_ms'] + $depois['pagina_ms']) > 300;
        $mudou = $depois['ncs'] !== $e['antes']['ncs'];
        if (($lento || $mudou) && $antiga !== '') {
            $p->exec(preg_replace('/^CREATE\s+(ALGORITHM=\S+\s+)?(DEFINER=\S+\s+)?(SQL SECURITY \S+\s+)?VIEW/i', 'CREATE OR REPLACE VIEW', $antiga));
            $e['view'] = 'voltou a antiga (' . ($mudou ? 'quantidade de NCs mudou' : 'ficou mais lenta') . ')';
            $rel['ok'] = false;
        } else {
            $e['view'] = 'recriada com MEU_PAPEL e PAPEL_FILTRO';
            $e['papeis_do_usuario_medido'] = $q('SELECT MEU_PAPEL, COUNT(*) n FROM vminhasocorrenciasnc WHERE CODUSUARIO_ENVOLVIDO = ? GROUP BY MEU_PAPEL', [$uid]);
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}
// ---------------------------------------------------------------- ajuda (universal)
$H = [
    'pt' => '<h6>Meu papel</h6><p>A coluna <strong>Meu papel</strong> diz por que a NC está na sua lista: Gestor/Responsável, Responsável por ação ou Emitente (você abriu a RNC e acompanha). O filtro da barra abre em <strong>Meus</strong> (gestor, responsável ou ação), que é o que depende de você; escolha Emitente (acompanho) para ver as que você abriu ou Todos os papéis para ver tudo.</p>',
    'en' => '<h6>My role</h6><p>The <strong>My role</strong> column tells why the NC is in your list: Manager/Responsible, Responsible for an action or Issuer (you opened the NC and follow it up). The toolbar filter opens on <strong>Mine</strong> (manager, responsible or action), which is what depends on you; choose Issuer (I follow up) to see the ones you opened or All roles to see everything.</p>',
    'es' => '<h6>Mi rol</h6><p>La columna <strong>Mi rol</strong> dice por qué la NC está en su lista: Gestor/Responsable, Responsable de acción o Emisor (usted abrió la RNC y la acompaña). El filtro de la barra abre en <strong>Míos</strong> (gestor, responsable o acción), que es lo que depende de usted; elija Emisor (acompaño) para ver las que abrió o Todos los roles para ver todo.</p>',
];
try {
    require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $x = null; $tr = '';
    foreach (['naoconformidades_minhasocorrencias', 'NAOCONFORMIDADES_MINHASOCORRENCIAS'] as $cand) {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) { $x = $l; $tr = $cand; } }
    }
    if (!$x) $rel['ajuda'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $n = rtrim((string)preg_replace('/\s*<!-- ajuda-552 -->.*?<!-- \/ajuda-552 -->/s', '', $t)) . "\n<!-- ajuda-552 -->" . $H[$lg] . '<!-- /ajuda-552 -->';
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda'] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda_falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
