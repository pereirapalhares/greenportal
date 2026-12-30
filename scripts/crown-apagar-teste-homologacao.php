<?php
declare(strict_types=1);

/*
 * Crown (30/12/2026, teste de CRUD da Homologação de fornecedores feito pelo Claude como Nathalia, pedido do usuário):
 * apaga SÓ os registros criados no teste, todos com "TESTE GREENPORTAL" no nome. Antes de apagar, confere o nome de cada um
 * (se não bater, o grupo é cancelado). Cada grupo numa transação; tudo vai para storage/backups/crown-teste-homologacao-*.json.
 *   1. Fornecedores 696, 697 (inclusões duplicadas pelo erro corrigido no lg1096) e 698, com funcionários, documentos, tipos,
 *      contatos/certificados/produtos/equipamentos e o risco gravado (área de homologação);
 *   2. Cadastros: Tipo de funcionário, Critério de funcionário, Tipo de treinamento, Tipo de fornecedor e Critério de fornecedor
 *      de teste, com os vínculos entre eles. Linhas dependentes fora das tabelas fo_ ou em número alto cancelam o grupo.
 * Também lê (só leitura) o padrão das colunas "Atende o critério?" e "Treinamento realizado?" aqui e no legado (green_crown).
 * lg1106: fornecedores de teste pelo nome "TESTE GREENPORTAL…" (2º teste: 699 com funcionário, documentos do tipo SERVIÇO VIP - SORTER e auditoria).
 * lg1099: tabelas bkp* (cópias de migrações antigas) ficam fora; outra tabela fora de fo_ só cancela se tiver linha ligada ao teste.
 * Uso: php scripts\crown-apagar-teste-homologacao.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$GLOBALS['__simular'] = $simular; $GLOBALS['__bk'] = [];
$rel = ['ok' => true, 'banco' => 'gcrown_dbp', 'modo' => $simular ? 'SIMULACAO (nada é gravado)' : 'APLICAR', 'grupos' => []];

const MARCA = 'TESTE GREENPORTAL';
const NUNCA = ['usuarios', 'logs_auditoria', 'alertas', 'green_tasks', 'green_task_history'];
// tabela => [coluna chave, coluna do nome]
const CADASTROS = [
    'fo_tipofuncionarios' => ['CODTIPOFUNCIONARIO', 'DSCTIPOFUNCIONARIO'],
    'fo_criteriofuncionarios' => ['CODCRITERIOFUNCIONARIO', 'DSCRITERIOFUNCIONARIO'],
    'fo_tipotreinamentos' => ['CODTIPOTREINAMENTO', 'DSCTIPOTREINAMENTO'],
    'fo_tipofornecedores' => ['CODTIPOFORNECEDOR', 'DSCTIPOFORNECEDOR'],
    'fo_criteriofornecedores' => ['CODCRITERIOFORNECEDOR', 'DSCRITERIO'],
];

try {
    $p = GreenPortalDatabase::connect(GreenPortalDatabase::env(), 'gcrown_dbp', 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $GLOBALS['__pdo'] = $p;
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $colunas = static function (string $t) use ($q): array { return array_column($q('SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]), 'c'); };
    $tabelasCom = static function (string $col) use ($p): array {
        $s = $p->prepare("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' AND LOWER(c.COLUMN_NAME) = ?");
        $s->execute([strtolower($col)]); return $s->fetchAll(PDO::FETCH_KEY_PAIR);
    };
    $fks = [];
    foreach ($p->query('SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $f)
        $fks[strtolower($f['REFERENCED_TABLE_NAME'])][] = $f;
    $backup = []; $conta = [];
    $apagar = static function (string $t, string $col, array $ids, int $nivel = 0, int $limite = 0) use (&$apagar, $p, $fks, &$backup, &$conta, $simular): void {
        $ids = array_values(array_unique(array_filter($ids, static fn($v) => $v !== null && $v !== '')));
        if (!$ids) return;
        if (in_array(strtolower($t), NUNCA, true)) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $s = $p->prepare("SELECT COUNT(*) FROM `$t` WHERE `$col` IN ($ph)"); $s->execute($ids);
            if ((int)$s->fetchColumn() > 0) throw new RuntimeException("chegou em $t.$col: não apago essa tabela; grupo cancelado");
            return;
        }
        if ($nivel > 6) throw new RuntimeException("cadeia de chaves muito longa em $t");
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $s = $p->prepare("SELECT * FROM `$t` WHERE `$col` IN ($ph)"); $s->execute($ids); $linhas = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!$linhas) return;
        if ($limite > 0 && count($linhas) > $limite) throw new RuntimeException("$t.$col tem " . count($linhas) . " linhas ligadas ao teste (limite $limite): grupo cancelado para conferência");
        foreach ($fks[strtolower($t)] ?? [] as $f) {
            if (strcasecmp($f['TABLE_NAME'], $t) === 0) continue;
            $vals = array_map(static fn($l) => $l[$f['REFERENCED_COLUMN_NAME']] ?? null, $linhas);
            $apagar($f['TABLE_NAME'], $f['COLUMN_NAME'], $vals, $nivel + 1, $limite);
        }
        foreach ($linhas as $l) $backup[$t][] = $l;
        $conta[$t] = ($conta[$t] ?? 0) + count($linhas);
        if (!$simular) { $d = $p->prepare("DELETE FROM `$t` WHERE `$col` IN ($ph)"); $d->execute($ids); }
    };
    $grupo = static function (string $nome, callable $fn) use (&$rel, &$conta, $p, $simular): void {
        $conta = [];
        $p->beginTransaction();
        try { $extra = $fn(); if ($simular) $p->rollBack(); else $p->commit(); $rel['grupos'][$nome] = ['linhas' => $conta] + ($extra ?: []); }
        catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); $rel['ok'] = false; $rel['grupos'][$nome] = ['falha' => $e->getMessage(), 'nada_gravado' => true]; }
    };

    // 1. Fornecedores de teste e tudo o que aponta para eles
    $grupo('1_fornecedores_teste', static function () use ($p, $q, $apagar, $tabelasCom) {
        // lg1106: os fornecedores de teste são achados pelo nome (antes: lista fixa 696/697/698)
        $forn = $q("SELECT codfornecedor, razaosocial FROM fo_fornecedores WHERE razaosocial LIKE ?", [MARCA . '%']);
        if (count($forn) > 5) throw new RuntimeException(count($forn) . ' fornecedores com o nome de teste: grupo cancelado para conferência');
        foreach ($forn as $f) if (stripos((string)$f['razaosocial'], MARCA) !== 0) throw new RuntimeException('fornecedor ' . $f['codfornecedor'] . ' não é de teste: ' . $f['razaosocial']);
        $ids = array_map(static fn($f) => (int)$f['codfornecedor'], $forn);
        if (!$ids) return ['fornecedores' => 'nenhum (já apagados)'];
        $phi = implode(',', array_fill(0, count($ids), '?'));
        $func = $q("SELECT CODFUNCIONARIO, NOME FROM fo_funcionarios WHERE CODFORNECEDOR IN ($phi)", $ids);
        foreach ($func as $f) if (stripos((string)$f['NOME'], MARCA) !== 0) throw new RuntimeException('funcionário ' . $f['CODFUNCIONARIO'] . ' não é de teste: ' . $f['NOME']);
        $fids = array_map(static fn($f) => (int)$f['CODFUNCIONARIO'], $func);
        foreach ($tabelasCom('codfuncionario') as $t => $c) if (strtolower($t) !== 'fo_funcionarios' && !str_starts_with(strtolower($t), 'bkp')) $apagar($t, $c, $fids, 0, 50);
        $apagar('fo_funcionarios', 'CODFUNCIONARIO', $fids, 0, 50);
        foreach ($tabelasCom('codfornecedor') as $t => $c) {
            if (str_starts_with(strtolower($t), 'nc_')) { $s = $p->prepare("SELECT COUNT(*) FROM `$t` WHERE `$c` IN ($phi)"); $s->execute($ids); if ((int)$s->fetchColumn() > 0) throw new RuntimeException("o fornecedor de teste tem linhas em $t: grupo cancelado"); continue; }
            if (!in_array(strtolower($t), ['fo_fornecedores', 'fo_funcionarios'], true) && !str_starts_with(strtolower($t), 'bkp')) $apagar($t, $c, $ids, 0, 50);
        }
        // risco gravado pela ficha (área de homologação)
        $risco = [];
        foreach ($q("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME LIKE '%risco_itens%'") as $r) {
            $t = (string)$r['t'];
            $cs = array_map('strtolower', array_column($q('SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]), 'c'));
            if (!in_array('area', $cs, true) || !in_array('item_id', $cs, true)) continue;
            $linhas = $q("SELECT * FROM `$t` WHERE AREA LIKE 'HOMOLOG%' AND ITEM_ID IN ($phi)", $ids);
            if (!$linhas) continue;
            $risco[$t] = count($linhas);
            foreach ($linhas as $l) $GLOBALS['__bk'][$t][] = $l;
            if (!$GLOBALS['__simular']) { $d = $p->prepare("DELETE FROM `$t` WHERE AREA LIKE 'HOMOLOG%' AND ITEM_ID IN ($phi)"); $d->execute($ids); }
        }
        $apagar('fo_fornecedores', 'codfornecedor', $ids);
        return ['fornecedores' => array_column($forn, 'razaosocial', 'codfornecedor'), 'funcionarios' => array_column($func, 'NOME', 'CODFUNCIONARIO'), 'risco' => $risco];
    });

    // 2. Cadastros de teste (com os vínculos)
    $grupo('2_cadastros_teste', static function () use ($q, $colunas, $apagar, $tabelasCom) {
        $achados = [];
        foreach (CADASTROS as $t => [$pk, $nome]) {
            $cs = $colunas($t);
            $pkReal = null; $nomeReal = null;
            foreach ($cs as $c) { if (strcasecmp($c, $pk) === 0) $pkReal = $c; if (strcasecmp($c, $nome) === 0) $nomeReal = $c; }
            if ($pkReal && !$nomeReal) foreach ($cs as $c) if (preg_match('/^DSC|DESCRI|^NOME/i', $c)) { $nomeReal = $c; break; }
            if (!$pkReal || !$nomeReal) { $achados[$t] = 'colunas não encontradas (' . implode(', ', array_slice($cs, 0, 8)) . ')'; continue; }
            $linhas = $q("SELECT `$pkReal` k, `$nomeReal` n FROM `$t` WHERE `$nomeReal` LIKE ?", [MARCA . '%']);
            $achados[$t] = array_column($linhas, 'n', 'k');
            $ids = array_map(static fn($l) => $l['k'], $linhas);
            if (!$ids) continue;
            if (count($ids) > 2) throw new RuntimeException("$t tem " . count($ids) . ' registros com o nome de teste: grupo cancelado para conferência');
            foreach ($tabelasCom($pk) as $tt => $cc) {
                if (strcasecmp($tt, $t) === 0) continue;
                if (str_starts_with(strtolower($tt), 'bkp')) continue;   // cópias de backup de migrações antigas: não são cadastro vivo
                if (!str_starts_with(strtolower($tt), 'fo_')) {
                    $s = $GLOBALS['__pdo']->prepare("SELECT COUNT(*) FROM `$tt` WHERE `$cc` IN (" . implode(',', array_fill(0, count($ids), '?')) . ')'); $s->execute($ids);
                    if ((int)$s->fetchColumn() > 0) throw new RuntimeException("$t ligado a $tt (fora das tabelas de homologação): grupo cancelado");
                    continue;
                }
                $apagar($tt, $cc, $ids, 0, 10);
            }
            $apagar($t, $pkReal, $ids, 0, 2);
        }
        return ['cadastros' => $achados];
    });

    // 3. Só leitura: padrão de "Atende o critério?" e "Treinamento realizado?" aqui e no legado
    foreach (['gcrown_dbp', 'green_crown'] as $b) {
        try {
            $rel['padroes_atende'][$b] = array_map(static fn($r) => $r['t'] . '.' . $r['c'] . ' = ' . var_export($r['d'], true) . ' (' . $r['ty'] . ')', $q(
                "SELECT TABLE_NAME t, COLUMN_NAME c, COLUMN_DEFAULT d, COLUMN_TYPE ty FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'fo\\_%'
                 AND (COLUMN_NAME LIKE '%ATENDE%' OR COLUMN_NAME LIKE '%REALIZADO%') ORDER BY 1, 2", [$b]));
        } catch (Throwable $e) { $rel['padroes_atende'][$b] = 'falha: ' . $e->getMessage(); }
    }
    $rel['total_linhas'] = array_sum(array_map(static fn($g) => array_sum($g['linhas'] ?? []), $rel['grupos']));
    foreach ((array)($GLOBALS['__bk'] ?? []) as $t => $l) $backup[$t] = array_merge($backup[$t] ?? [], $l);
    if (!$simular && $backup) {
        $dir = dirname(__DIR__) . '/storage/backups'; if (!is_dir($dir)) mkdir($dir, 0775, true);
        $arq = $dir . '/crown-teste-homologacao-' . date('Ymd-His') . '.json';
        file_put_contents($arq, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $rel['backup'] = 'storage/backups/' . basename($arq);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
