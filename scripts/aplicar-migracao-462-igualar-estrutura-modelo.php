<?php
declare(strict_types=1);

/*
 * Migração 462 (08/12/2026): iguala a ESTRUTURA de um banco de empresa à do gmodelo_dbp (referência), sem mexer em dados.
 *   1. colunas que faltam: ALTER TABLE ... ADD COLUMN com a definição exata da MODELO (SHOW CREATE TABLE);
 *   2. tabelas que faltam: CREATE TABLE ... LIKE (vazias). Ficam de fora as de backup (bkp*) e as de sincronismo com o
 *      legado (*_sinc_base, legal_sinc_exclusoes): o serviço de sincronismo cria/usa essas conforme a empresa;
 *   3. com --objetos: views e procedures/funções que diferem da MODELO são recriadas com a definição da MODELO (sem nome
 *      de banco). Antes, a definição atual vai para database/backups/462_<banco>_<objeto>.sql. Se a recriação de uma
 *      procedure falhar, a antiga é restaurada. Gatilhos não são tocados.
 *      Ficam de fora as diferenças esperadas/por desenho (lista M462_FORA).
 *
 * Sem --aplicar: só mostra o que faria (nada é gravado).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-462-igualar-estrutura-modelo.php --banco=gmodelo2_dbp [--objetos] [--aplicar]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

const M462_MODELO = 'gmodelo_dbp';
const M462_FORA = ['VIEW vw_unidades_admin', 'VIEW vw_migracao_orfaos_integridade', 'PROCEDURE sp_migracao_orfao_decidir',
    'PROCEDURE sp_migracao_orfaos_deduplicar', 'VIEW vw_fo_cronograma_checklists', 'VIEW vw_homologacao_tipos_fornecedores_cadastro_grid',
    'PROCEDURE sp_fo_tipofornecedores_validar_exclusao', 'PROCEDURE sp_ia_prompts_registrar_migracao',
    // só da MODELO: origem da replicação de IA para os outros bancos
    'PROCEDURE sp_ia_config_replicar', 'PROCEDURE sp_ia_historico_replicar', 'PROCEDURE sp_ia_prompts_replicar'];

$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$comObjetos = in_array('--objetos', $args, true);
$banco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $banco = strtolower(trim(substr($a, 8)));
$env = GreenPortalDatabase::env();
if ($banco === null || $banco === M462_MODELO) { fwrite(STDERR, "Informe --banco=<banco de empresa> (diferente do gmodelo_dbp).\n"); exit(1); }
EmpresasBancos::lista($env, [$banco]); // erro se não for banco de empresa
$raiz = dirname(__DIR__);
$rel = ['ok' => true, 'migracao' => '462', 'modo' => $aplicar ? 'APLICAR' : 'SIMULACAO', 'banco' => $banco, 'colunas' => [], 'tabelas' => [], 'objetos' => []];

$m = GreenPortalDatabase::connect($env, M462_MODELO, 'GPT'); $m->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$b = GreenPortalDatabase::connect($env, $banco, 'GPT'); $b->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$q = static fn(string $x): string => '`' . str_replace('`', '``', $x) . '`';
$tabelas = static function (PDO $p): array {
    $r = [];
    foreach ($p->query("SELECT LOWER(TABLE_NAME), TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$l, $n]) $r[$l] = $n;
    return $r;
};
$colunas = static function (PDO $p, string $t): array {
    $st = $p->prepare('SELECT LOWER(COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $st->execute([$t]);
    return array_flip($st->fetchAll(PDO::FETCH_COLUMN));
};
$backup = static function (string $nome, string $ddl) use ($raiz, $banco): string {
    $dir = $raiz . '/database/backups';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $arq = "$dir/462_{$banco}_" . preg_replace('/[^a-z0-9_]+/i', '_', $nome) . '.sql';
    if (file_put_contents($arq, "-- Backup da migração 462 (" . date('Y-m-d H:i:s') . "): $nome em $banco, antes da mudança.\r\nDELIMITER $$\r\n$ddl$$\r\nDELIMITER ;\r\n") === false)
        throw new RuntimeException("backup não gravado: $arq");
    return substr($arq, strlen($raiz) + 1);
};

// ------------------------------------------------------------------ 1 e 2: tabelas e colunas
$tM = $tabelas($m); $tB = $tabelas($b);
foreach ($tM as $l => $nome) {
    if (!isset($tB[$l])) {
        if (str_starts_with($l, 'bkp') || str_ends_with($l, '_sinc_base') || $l === 'legal_sinc_exclusoes') { $rel['tabelas'][$nome] = 'fora (backup/sincronismo)'; continue; }
        $sql = 'CREATE TABLE ' . $q($nome) . ' LIKE ' . $q(M462_MODELO) . '.' . $q($nome);
        if ($aplicar) { try { $b->exec($sql); $rel['tabelas'][$nome] = 'criada (vazia)'; } catch (Throwable $e) { $rel['ok'] = false; $rel['tabelas'][$nome] = 'ERRO: ' . $e->getMessage(); } }
        else $rel['tabelas'][$nome] = 'seria criada (vazia)';
        continue;
    }
    $cB = $colunas($b, $tB[$l]);
    $faltam = array_diff_key($colunas($m, $nome), $cB);
    if (!$faltam) continue;
    $create = (string)($m->query('SHOW CREATE TABLE ' . $q($nome))->fetch(PDO::FETCH_NUM)[1] ?? '');
    foreach (preg_split('/\R/', $create) as $linha) {
        if (!preg_match('/^\s*`([^`]+)`\s+(.+?),?$/', $linha, $mm) || !isset($faltam[strtolower($mm[1])])) continue;
        $sql = 'ALTER TABLE ' . $q($tB[$l]) . ' ADD COLUMN ' . $q($mm[1]) . ' ' . rtrim($mm[2], ',');
        $chave = $tB[$l] . '.' . $mm[1];
        if ($aplicar) { try { $b->exec($sql); $rel['colunas'][$chave] = 'criada: ' . rtrim($mm[2], ','); } catch (Throwable $e) { $rel['ok'] = false; $rel['colunas'][$chave] = 'ERRO: ' . $e->getMessage(); } }
        else $rel['colunas'][$chave] = 'seria criada: ' . rtrim($mm[2], ',');
    }
}

// ------------------------------------------------------------------ 3: views e rotinas diferentes da MODELO
if ($comObjetos) {
    $defs = static function (PDO $p): array {
        $o = [];
        foreach ($p->query("SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_NUM) as [$n, $d]) $o["VIEW $n"] = (string)$d;
        foreach ($p->query("SELECT ROUTINE_TYPE, ROUTINE_NAME, ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_NUM) as [$t, $n, $d]) $o["$t $n"] = (string)$d;
        return $o;
    };
    $norm = static fn(string $d, string $s): string => strtolower((string)preg_replace('/\s+/', ' ', str_ireplace('`' . $s . '`.', '', $d)));
    $dM = $defs($m); $dB = $defs($b);
    $fila = [];
    foreach ($dM as $k => $d) {
        if (in_array($k, M462_FORA, true)) continue;
        if (isset($dB[$k]) && $norm($dB[$k], $banco) === $norm($d, M462_MODELO)) continue;
        $fila[$k] = isset($dB[$k]) ? 'difere' : 'falta';
    }
    $limpa = static fn(string $ddl): string => str_ireplace('`' . M462_MODELO . '`.', '',
        (string)preg_replace('/^CREATE\s+(ALGORITHM=\w+\s+)?(DEFINER=\S+\s+)?(SQL SECURITY \w+\s+)?/i', 'CREATE ', $ddl));
    if (!$aplicar) foreach ($fila as $k => $s) $rel['objetos'][$k] = "seria recriado ($s)";
    else {
        $salvos = [];
        for ($passo = 1; $passo <= 3 && $fila; $passo++) {
            foreach ($fila as $k => $s) {
                [$tipo, $nome] = explode(' ', $k, 2);
                try {
                    if ($tipo === 'VIEW') {
                        $ddl = $limpa((string)($m->query('SHOW CREATE VIEW ' . $q($nome))->fetch(PDO::FETCH_NUM)[1] ?? ''));
                        $ddl = (string)preg_replace('/^CREATE VIEW/i', 'CREATE OR REPLACE VIEW', $ddl);
                        if ($s === 'difere' && !isset($salvos[$k])) $salvos[$k] = $bk = $backup($k, (string)($b->query('SHOW CREATE VIEW ' . $q($nome))->fetch(PDO::FETCH_NUM)[1] ?? ''));
                        $b->exec($ddl);
                    } else {
                        $ddl = $limpa((string)($m->query("SHOW CREATE $tipo " . $q($nome))->fetch(PDO::FETCH_NUM)[2] ?? ''));
                        $antigo = $s === 'difere' ? (string)($b->query("SHOW CREATE $tipo " . $q($nome))->fetch(PDO::FETCH_NUM)[2] ?? '') : '';
                        if ($antigo !== '') $bk = $backup($k, $antigo);
                        if ($antigo !== '') $b->exec("DROP $tipo " . $q($nome));
                        try { $b->exec($ddl); }
                        catch (Throwable $e) { if ($antigo !== '') $b->exec($limpa($antigo)); throw $e; }
                    }
                    $rel['objetos'][$k] = 'recriado' . (isset($bk) ? " (backup $bk)" : '');
                    unset($fila[$k], $bk);
                } catch (Throwable $e) { $rel['objetos'][$k] = "ERRO (passo $passo): " . $e->getMessage(); unset($bk); }
            }
        }
        if ($fila) $rel['ok'] = false;
    }
}
$rel['resumo'] = ['colunas' => count($rel['colunas']), 'tabelas' => count($rel['tabelas']), 'objetos' => count($rel['objetos'])];
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
