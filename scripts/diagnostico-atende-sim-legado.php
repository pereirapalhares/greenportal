<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, só leitura; pedido do usuário depois do lg1099): até o lg1099 as listas Sim/Não dos critérios e
 * treinamentos do funcionário não tinham opção vazia — o vazio aparecia como "Sim" e era gravado como "Sim" ao salvar a linha.
 * Compara o greenportal (gcrown_dbp) com o legado (green_crown), linha a linha pela chave da tabela:
 *   - fo_funcionarioxtiposxcriterios.atendeaocriterio
 *   - fo_funcionarioxtiposxtreinamentos.treinamentorealizado
 * Lista onde aqui está "Sim" e no legado está vazio/NULL (ou outro valor), e as linhas que só existem aqui com "Sim".
 * Uso: php scripts\diagnostico-atende-sim-legado.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'atende-sim-legado', 'aqui' => 'gcrown_dbp', 'legado' => 'green_crown'];
const ALVOS = [
    'criterios' => ['tabela' => 'fo_funcionarioxtiposxcriterios', 'campo' => 'atendeaocriterio'],
    'treinamentos' => ['tabela' => 'fo_funcionarioxtiposxtreinamentos', 'campo' => 'treinamentorealizado'],
];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $cols = static function (string $b, string $t) use ($q): array { return array_column($q('SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$b, $t]), 'c'); };
    $achar = static function (array $cs, array $nomes): ?string { foreach ($nomes as $n) foreach ($cs as $c) if (strcasecmp($c, $n) === 0) return $c; return null; };
    $descCrit = null; $cc = $cols('gcrown_dbp', 'fo_criteriofuncionarios');
    foreach ($cc as $c) if (preg_match('/^DSC|DESCRI/i', $c)) { $descCrit = $c; break; }
    $descTrein = null; $ct = $cols('gcrown_dbp', 'fo_tipotreinamentos');
    foreach ($ct as $c) if (preg_match('/^DSC|DESCRI/i', $c)) { $descTrein = $c; break; }

    foreach (ALVOS as $nome => $a) {
        $t = $a['tabela'];
        $cs = $cols('gcrown_dbp', $t);
        $csL = $cols('green_crown', $t);
        $campo = $achar($cs, [$a['campo']]);
        $pk = array_column($q("SELECT COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = 'gcrown_dbp' AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION", [$t]), 'c');
        if (!$campo || count($pk) !== 1 || !$csL || !$achar($csL, [$a['campo']]) || !$achar($csL, [$pk[0]])) { $rel[$nome] = ['falha' => 'estrutura inesperada', 'pk' => $pk, 'colunas_aqui' => count($cs), 'colunas_legado' => count($csL)]; continue; }
        $pk = $pk[0];
        $cf = $achar($cs, ['CODFUNCIONARIO']);
        $ccr = $nome === 'criterios' ? $achar($cs, ['CODCRITERIOFUNCIONARIO', 'CODCRITERIO']) : $achar($cs, ['CODTIPOTREINAMENTO', 'CODTREINAMENTO']);
        $cval = $nome === 'criterios' ? $achar($cs, ['DATADEVALIDADE', 'DATAVALIDADE']) : $achar($cs, ['DATAVALIDADETREINAMENTO', 'DATADEVALIDADE', 'DATAVALIDADE']);
        $sim = "TRIM(UPPER(g.`$campo`)) = 'SIM'";
        $vazioL = "(l.`$campo` IS NULL OR TRIM(l.`$campo`) = '')";
        $base = "FROM gcrown_dbp.`$t` g LEFT JOIN green_crown.`$t` l ON l.`$pk` = g.`$pk`";
        $r = [];
        $r['total_aqui_sim'] = (int)$q("SELECT COUNT(*) n FROM gcrown_dbp.`$t` g WHERE $sim")[0]['n'];
        $r['sim_aqui_vazio_no_legado'] = (int)$q("SELECT COUNT(*) n $base WHERE $sim AND l.`$pk` IS NOT NULL AND $vazioL")[0]['n'];
        $r['sim_aqui_outro_valor_no_legado'] = $q("SELECT l.`$campo` legado, COUNT(*) n $base WHERE $sim AND l.`$pk` IS NOT NULL AND NOT $vazioL AND TRIM(UPPER(l.`$campo`)) <> 'SIM' GROUP BY l.`$campo`");
        $r['sim_so_aqui'] = (int)$q("SELECT COUNT(*) n $base WHERE $sim AND l.`$pk` IS NULL")[0]['n'];
        $r['vazio_aqui_sim_no_legado'] = (int)$q("SELECT COUNT(*) n $base WHERE (g.`$campo` IS NULL OR TRIM(g.`$campo`) = '') AND TRIM(UPPER(l.`$campo`)) = 'SIM'")[0]['n'];
        // lista (até 200) dos que aparecem como "Sim" aqui sem "Sim" no legado, com funcionário, fornecedor e item
        $sel = "g.`$pk` chave, g.`$campo` aqui, l.`$campo` legado, IF(l.`$pk` IS NULL, 'só aqui', 'nos dois') onde";
        $join = '';
        if ($cf) { $sel .= ", f.NOME funcionario, fo.razaosocial fornecedor, f.ATIVO ativo_func"; $join .= " LEFT JOIN gcrown_dbp.fo_funcionarios f ON f.CODFUNCIONARIO = g.`$cf` LEFT JOIN gcrown_dbp.fo_fornecedores fo ON fo.codfornecedor = f.CODFORNECEDOR"; }
        if ($ccr && $nome === 'criterios' && $descCrit) { $sel .= ", c.`$descCrit` item"; $join .= " LEFT JOIN gcrown_dbp.fo_criteriofuncionarios c ON c.CODCRITERIOFUNCIONARIO = g.`$ccr`"; }
        if ($ccr && $nome === 'treinamentos' && $descTrein) { $sel .= ", c.`$descTrein` item"; $join .= " LEFT JOIN gcrown_dbp.fo_tipotreinamentos c ON c.CODTIPOTREINAMENTO = g.`$ccr`"; }
        if ($cval) $sel .= ", g.`$cval` validade_aqui";
        $sql = "SELECT $sel $base $join WHERE $sim AND (l.`$pk` IS NULL OR $vazioL OR TRIM(UPPER(l.`$campo`)) <> 'SIM')" . ($cf ? " ORDER BY fornecedor, funcionario" : "") . " LIMIT 200";
        try { $lista = $q($sql); }
        catch (Throwable $e) {   // coluna ATIVO pode não existir: tenta sem ela
            $lista = $q(str_replace(', f.ATIVO ativo_func', '', $sql));
        }
        $r['lista'] = array_map(static fn($l) => implode(' | ', array_map(static fn($k, $v) => "$k=" . ($v === null ? 'NULL' : $v), array_keys($l), $l)), $lista);
        $r['por_fornecedor'] = $cf ? $q("SELECT fo.razaosocial fornecedor, COUNT(*) n $base LEFT JOIN gcrown_dbp.fo_funcionarios f ON f.CODFUNCIONARIO = g.`$cf` LEFT JOIN gcrown_dbp.fo_fornecedores fo ON fo.codfornecedor = f.CODFORNECEDOR WHERE $sim AND (l.`$pk` IS NULL OR $vazioL OR TRIM(UPPER(l.`$campo`)) <> 'SIM') GROUP BY fo.razaosocial ORDER BY n DESC LIMIT 30") : [];
        $r['colunas_usadas'] = ['chave' => $pk, 'campo' => $campo, 'funcionario' => $cf, 'item' => $ccr, 'validade' => $cval];
        $rel[$nome] = $r;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
