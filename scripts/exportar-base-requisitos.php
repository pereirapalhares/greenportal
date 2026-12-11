<?php
declare(strict_types=1);

/*
 * Exercício Crown (11/12/2026) — SOMENTE LEITURA.
 * Exporta, para análise fora do portal, a base de requisitos legais de todas as empresas:
 *   - catálogo (glegislacao_dbp): âmbitos e leis (sem os textos longos);
 *   - por banco de empresa (EmpresasBancos::lista): unidades e legislacaoxempresa (sem os textos longos).
 * Saída: storage/crownsim/base.json (e um resumo no stdout). Nada é gravado em banco.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\exportar-base-requisitos.php > C:\Temp\cs1.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

set_time_limit(0);
ini_set('memory_limit', '2048M');
$env = GreenPortalDatabase::env();
$pasta = dirname(__DIR__) . '/storage/crownsim';
if (!is_dir($pasta)) mkdir($pasta, 0775, true);
$rel = ['ok' => true, 'arquivo' => $pasta . DIRECTORY_SEPARATOR . 'base.json', 'empresas' => []];
// tira textos longos (íntegra, ementa grande, observações) para o arquivo ficar pequeno; mantém até 300 caracteres
$curto = static function (array $l): array {
    $o = [];
    foreach (array_change_key_case($l, CASE_UPPER) as $k => $v) {
        if (is_string($v) && mb_strlen($v) > 300) $v = mb_substr($v, 0, 300);
        $o[$k] = $v;
    }
    return $o;
};
$ler = static function (PDO $p, string $t) use ($curto): array {
    // sp_crud_select devolve no máximo 1000 linhas por chamada: lê em páginas
    $r = []; $off = 0;
    do {
        $s = $p->prepare('CALL sp_crud_select(:t, NULL, NULL, 1000, :o)'); $s->bindValue('t', $t); $s->bindValue('o', $off, PDO::PARAM_INT); $s->execute();
        $pag = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        foreach ($pag as $l) $r[] = $curto($l);
        $off += 1000;
    } while (count($pag) === 1000 && $off < 2000000);
    return $r;
};
$base = ['gerado_em' => date('c'), 'catalogo' => [], 'empresas' => []];
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $base['catalogo']['ambitos'] = $ler($leg, 'ambitos');
    $base['catalogo']['legislacao'] = $ler($leg, 'legislacao');
    $rel['catalogo'] = ['ambitos' => count($base['catalogo']['ambitos']), 'leis' => count($base['catalogo']['legislacao'])];
} catch (Throwable $e) { $rel['ok'] = false; $rel['catalogo_erro'] = $e->getMessage(); }

$nomes = [];
try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    foreach (MigracaoCrud::selecionar($u, 'empresa') as $em) { $em = array_change_key_case($em); $b = strtolower(trim((string)($em['banco_dados'] ?? ''))); if ($b !== '' && !isset($nomes[$b])) $nomes[$b] = (string)($em['nome'] ?? $b); }
} catch (Throwable) {}
foreach (EmpresasBancos::lista($env) as $banco) {
    try {
        $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $e = ['nome' => $nomes[$banco] ?? $banco, 'unidades' => $ler($p, 'unidades'),
              'requisitos' => MigracaoCrud::existe($p, 'legislacaoxempresa') ? $ler($p, 'legislacaoxempresa') : []];
        $base['empresas'][$banco] = $e;
        $rel['empresas'][$banco] = ['nome' => $e['nome'], 'unidades' => count($e['unidades']), 'requisitos' => count($e['requisitos'])];
    } catch (Throwable $ex) { $rel['empresas'][$banco] = 'ERRO: ' . $ex->getMessage(); $rel['ok'] = false; }
}
file_put_contents($rel['arquivo'], json_encode($base, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
$rel['bytes'] = filesize($rel['arquivo']);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
