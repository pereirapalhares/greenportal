<?php
declare(strict_types=1);

/*
 * Carrega requisitos legais sugeridos (lei × unidade) numa empresa de TESTE (11/12/2026, exercício Crown simulação).
 * Entrada: JSON {"<CODUNIDADE>": [CODLEGISLACAO, ...], ...} (ex.: storage/crownsim/sugestao_sim.json).
 * Grava como o Levantamento por planilha (LegislacaoEmpresas::vincular): sp_crud_insert em legislacaoxempresa, pulando o que já existe.
 * Só aceita bancos de empresas criadas pela Nova empresa (empresa_nova CRIADA); nunca grava em empresa real.
 *
 * Uso (cmd):
 *   E:\wamp\bin\php\php8.4.15\php.exe scripts\carregar-requisitos-sugeridos.php --banco=gcrownsim_dbp --arquivo=storage\crownsim\sugestao_sim.json --simular > C:\Temp\cs3s.json
 *   E:\wamp\bin\php\php8.4.15\php.exe scripts\carregar-requisitos-sugeridos.php --banco=gcrownsim_dbp --arquivo=storage\crownsim\sugestao_sim.json > C:\Temp\cs3.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

set_time_limit(0);
$op = ['simular' => false, 'banco' => '', 'arquivo' => ''];
foreach ($argv ?? [] as $a) {
    if ($a === '--simular') $op['simular'] = true;
    elseif (preg_match('/^--banco=([a-z0-9_]+)$/i', $a, $m)) $op['banco'] = strtolower($m[1]);
    elseif (preg_match('/^--arquivo=(.+)$/', $a, $m)) $op['arquivo'] = $m[1];
}
$rel = ['ok' => true, 'modo' => $op['simular'] ? 'SIMULACAO' : 'APLICAR', 'banco' => $op['banco']];
try {
    if ($op['banco'] === '' || $op['arquivo'] === '') throw new RuntimeException('informe --banco=X e --arquivo=Y');
    $arq = is_file($op['arquivo']) ? $op['arquivo'] : dirname(__DIR__) . DIRECTORY_SEPARATOR . $op['arquivo'];
    $sug = json_decode((string)@file_get_contents($arq), true);
    if (!is_array($sug)) throw new RuntimeException('arquivo não encontrado ou inválido: ' . $arq);
    $env = GreenPortalDatabase::env();
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL'); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $proc = null;
    foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); $d = json_decode((string)($l['DADOS'] ?? ''), true) ?: [];
        if (strtolower(trim((string)($d['basicos']['banco'] ?? ''))) === $op['banco'] && (string)($l['SITUACAO'] ?? '') === 'CRIADA') $proc = $l; }
    if (!$proc) throw new RuntimeException('o banco ' . $op['banco'] . ' não é de uma empresa criada pela Nova empresa (recusado)');
    $codempresa = 0;
    foreach (MigracaoCrud::selecionar($u, 'empresa') as $l) { $l = array_change_key_case($l, CASE_LOWER); if (strtolower((string)($l['banco_dados'] ?? '')) === $op['banco']) $codempresa = (int)$l['codempresa']; }
    if (!$codempresa) throw new RuntimeException('empresa do banco não encontrada no cadastro central');
    $p = GreenPortalDatabase::connect($env, $op['banco'], 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $ler = static function (string $t) use ($p): array {   // sp_crud_select devolve no máximo 1000 linhas: lê em páginas
        $r = []; $off = 0;
        do { $s = $p->prepare('CALL sp_crud_select(:t, NULL, NULL, 1000, :o)'); $s->bindValue('t', $t); $s->bindValue('o', $off, PDO::PARAM_INT); $s->execute();
             $pag = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); foreach ($pag as $l) $r[] = array_change_key_case($l, CASE_UPPER); $off += 1000; } while (count($pag) === 1000);
        return $r;
    };
    $unid = []; foreach ($ler('unidades') as $l) $unid[(int)$l['CODUNIDADE']] = (string)$l['DSCUNIDADE'];
    $ja = []; foreach ($ler('legislacaoxempresa') as $l) $ja[(int)$l['CODLEGISLACAO'] . ':' . (int)$l['CODUNIDADE']] = true;
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $cat = []; $off = 0;
    do { $s = $leg->prepare('CALL sp_crud_select(\'legislacao\', NULL, NULL, 1000, :o)'); $s->bindValue('o', $off, PDO::PARAM_INT); $s->execute(); $pag = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
         foreach ($pag as $l) { $l = array_change_key_case($l, CASE_UPPER); $cat[(int)$l['CODLEGISLACAO']] = true; } $off += 1000; } while (count($pag) === 1000);
    $ins = $stmt = null; $tot = ['incluir' => 0, 'ja_existiam' => 0, 'lei_fora_do_catalogo' => 0, 'unidade_inexistente' => 0];
    foreach ($sug as $cu => $leis) {
        $cu = (int)$cu;
        if (!isset($unid[$cu])) { $tot['unidade_inexistente'] += count((array)$leis); continue; }
        $n = 0;
        foreach ((array)$leis as $cl) {
            $cl = (int)$cl;
            if (!isset($cat[$cl])) { $tot['lei_fora_do_catalogo']++; continue; }
            if (isset($ja[$cl . ':' . $cu])) { $tot['ja_existiam']++; continue; }
            if (!$op['simular']) { $s = $p->prepare('CALL sp_crud_insert(?, ?)'); $s->execute(['legislacaoxempresa', json_encode(['CODLEGISLACAO' => $cl, 'CODEMPRESA' => $codempresa, 'codunidade' => $cu])]); while ($s->nextRowset()) {} $s->closeCursor(); }
            $ja[$cl . ':' . $cu] = true; $n++; $tot['incluir']++;
        }
        $rel['unidades'][$cu . ' ' . $unid[$cu]] = $n;
    }
    $rel['total'] = $tot;
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
