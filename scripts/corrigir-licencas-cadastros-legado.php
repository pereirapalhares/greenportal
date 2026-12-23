<?php
declare(strict_types=1);

/*
 * Correção (23/12/2026, pedido do usuário: comparar as Licenças do legado com o greenportal) — na Crown, as tabelas de apoio das
 * licenças estão vazias no greenportal (li_classificacao, li_frequencia, li_status_protocolo e li_tipos_documentos: 0 linhas),
 * por isso Classificação, Frequência e Status do protocolo aparecem como "N (não cadastrado)". No legado (green_crown) elas têm
 * os nomes. Copia as linhas do legado para o gcrown_dbp, só nas tabelas vazias, com as mesmas chaves (as licenças já guardam esses
 * códigos). Também confere os nomes das listas de distribuição usadas nas licenças (nc_listadistribuicao).
 * Uso: php scripts\corrigir-licencas-cadastros-legado.php [--simular]   (a implantação roda simulando e depois aplicando)
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'correcao' => 'licencas-cadastros-legado', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'destino' => 'gcrown_dbp', 'origem' => 'green_crown'];
$tabelas = ['li_classificacao', 'li_frequencia', 'li_status_protocolo', 'li_tipos_documentos'];
try {
    $empresas = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $empresas['gcrown_dbp'] ?? null;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $colsDe = static fn(string $banco, string $t): array => array_column($q('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$banco, $t]), 'COLUMN_NAME');
    foreach ($tabelas as $t) {
        $cd = $colsDe('gcrown_dbp', $t); $co = $colsDe('green_crown', $t);
        if (!$cd) { $rel['tabelas'][$t] = 'não existe no greenportal: nada feito'; continue; }
        if (!$co) { $rel['tabelas'][$t] = 'não existe no legado: nada feito'; continue; }
        $ja = (int)$q("SELECT COUNT(*) n FROM gcrown_dbp.`$t`")[0]['n'];
        if ($ja > 0) { $rel['tabelas'][$t] = "já tem $ja linha(s): nada feito"; continue; }
        $mapa = []; foreach ($cd as $c) foreach ($co as $o) if (strcasecmp($c, $o) === 0) $mapa[$c] = $o;
        $sel = implode(', ', array_map(static fn($c, $o) => "`$o` AS `$c`", array_keys($mapa), $mapa));
        $linhas = $q("SELECT $sel FROM green_crown.`$t`");
        $rel['tabelas'][$t] = ['linhas_no_legado' => count($linhas), 'colunas' => array_keys($mapa),
            'amostra' => array_map(static fn($r) => implode(' | ', array_map(static fn($v) => mb_substr((string)$v, 0, 40), $r)), array_slice($linhas, 0, 15))];
        if ($simular) { $rel['tabelas'][$t]['acao'] = count($linhas) . ' linha(s) serão copiadas'; continue; }
        $n = 0; foreach ($linhas as $l) { MigracaoCrud::inserir($p, $t, $l); $n++; }
        $depois = (int)$q("SELECT COUNT(*) n FROM gcrown_dbp.`$t`")[0]['n'];
        $rel['tabelas'][$t]['acao'] = "$n linha(s) copiadas; agora $depois";
        if ($depois !== count($linhas)) { $rel['ok'] = false; $rel['tabelas'][$t]['falha'] = 'contagem diferente do legado'; }
    }
    // listas de distribuição usadas nas licenças: o nome existe em nc_listadistribuicao?
    $usadas = $q("SELECT l.codlista c, COUNT(*) n, MAX(d.DSCLISTA) nome FROM gcrown_dbp.li_licencas l LEFT JOIN gcrown_dbp.nc_listadistribuicao d ON d.CODLISTA = l.codlista WHERE l.codlista IS NOT NULL AND l.codlista <> 0 GROUP BY l.codlista ORDER BY n DESC");
    $rel['listas_das_licencas'] = ['distintas' => count($usadas), 'sem_nome' => count(array_filter($usadas, static fn($r) => $r['nome'] === null)),
        'amostra' => array_map(static fn($r) => $r['c'] . ' (' . $r['n'] . 'x) ' . mb_substr((string)($r['nome'] ?? '— sem nome'), 0, 60), array_slice($usadas, 0, 8))];
    // as mesmas tabelas nas outras empresas (só para saber)
    foreach ($empresas as $banco => $pdo) {
        if ($banco === 'gcrown_dbp') continue;
        $c = [];
        foreach (['li_classificacao', 'li_frequencia', 'li_status_protocolo'] as $t) {
            try { $c[] = $t . '=' . (int)$q("SELECT COUNT(*) n FROM `$banco`.`$t`")[0]['n']; } catch (Throwable) { $c[] = $t . '=-'; }
        }
        $rel['outras_empresas'][$banco] = implode(' ', $c);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
