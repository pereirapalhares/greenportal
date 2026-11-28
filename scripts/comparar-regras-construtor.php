<?php
declare(strict_types=1);

/*
 * Migração 428.7 — conferência (SOMENTE LEITURA): para cada regra de evento pronto, compara quem receberia hoje pelo evento (como roda
 * hoje) com quem receberia pelas condições equivalentes do construtor (modelo do evento, EmailsFontes::modelo). Só cria tabelas
 * temporárias; não grava nada. Compara o conjunto (registro, prazo, pessoa) antes da repetição e dos destinatários extras, que são os
 * mesmos nos dois caminhos. Não mostra nomes nem e-mails: só contagens e códigos de registro.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\comparar-regras-construtor.php [--banco=gcrown_dbp] [--detalhe]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmailsRegras.php';
set_time_limit(0);

$args = $argv ?? [];
$soBanco = null; $detalhe = in_array('--detalhe', $args, true);
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8);
$env = GreenPortalDatabase::env();
$pdo = $GLOBALS['__pdo_teste'] ?? new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
    $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$t0 = microtime(true);
$rel = ['ok' => true, 'conferencia' => '428.7 evento × construtor (somente leitura)'];

$bancos = $GLOBALS['__bancos_teste'] ?? $pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$existe = static function (string $banco, string $t) use ($pdo): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'); $s->execute([$banco, $t]); return (int)$s->fetchColumn() > 0;
};
foreach ($bancos as $banco) {
    if ($soBanco !== null && strcasecmp($banco, $soBanco) !== 0) continue;
    if (!$existe($banco, 'email_regras') || !$existe($banco, 'email_fontes_campos')) continue;
    $pdo->exec('USE `' . $banco . '`');
    $temLista = $existe($banco, 'nc_listadistribuicaoxusuarios'); $temGrupo = $existe($banco, 'responsabilidade_grupoxusuario');
    $gx = 'g.CODGRUPO = c.CODGRUPO AND COALESCE(g.ATIVO, 1) = 1 AND (g.VALIDO_ATE IS NULL OR g.VALIDO_ATE >= CURDATE())';
    // (registro, prazo, pessoa) de tmp_email_cand conforme os destinatários
    $expandir = static function (int $pp, int $ps, int $pl, int $pg) use ($pdo, $temLista, $temGrupo, $gx): array {
        $q = [];
        if ($pp) $q[] = 'SELECT REGISTRO, CHAVE, CODUSUARIO AS U FROM tmp_email_cand WHERE CODUSUARIO > 0';
        if ($ps) $q[] = 'SELECT REGISTRO, CHAVE, CODUSUARIO2 FROM tmp_email_cand WHERE CODUSUARIO2 > 0';
        if ($pl && $temLista) $q[] = 'SELECT c.REGISTRO, c.CHAVE, l.CODUSUARIO FROM tmp_email_cand c JOIN nc_listadistribuicaoxusuarios l ON l.CODLISTA = c.CODLISTA WHERE c.CODLISTA > 0';
        if ($pg && $temGrupo) $q[] = "SELECT c.REGISTRO, c.CHAVE, g.CODUSUARIO FROM tmp_email_cand c JOIN responsabilidade_grupoxusuario g ON $gx WHERE c.CODGRUPO > 0";
        $r = [];
        foreach ($q as $sql) foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_NUM) as [$reg, $ch, $u]) $r[$reg . '|' . $ch . '|' . $u] = true;
        $pdo->exec('DROP TEMPORARY TABLE IF EXISTS tmp_email_cand');
        return $r;
    };
    $campos = [];
    foreach ($pdo->query('SELECT c.fonte, c.coluna, c.tipo FROM email_fontes_campos c JOIN email_fontes f ON f.codigo = c.fonte AND f.disponivel = 1') as $c) $campos[$c['fonte']][$c['coluna']] = $c['tipo'];
    $res = ['iguais' => 0, 'diferentes' => 0, 'sem_modelo' => 0, 'ja_pelo_construtor' => 0, 'regras' => []];
    foreach ($pdo->query("SELECT r.codregra, r.evento, r.dias, r.ativo, r.para_padrao pp, r.para_secundario ps, r.para_lista_registro pl, r.para_grupo_registro pg, r.definicao, e.medida, e.disponivel
                            FROM email_regras r JOIN email_eventos e ON e.codigo = r.evento ORDER BY r.codregra")->fetchAll() as $r) {
        $cod = (int)$r['codregra'];
        if ($r['evento'] === 'PERSONALIZADA' || $r['definicao'] !== null) { $res['ja_pelo_construtor']++; continue; }
        $def = EmailsFontes::modelo((string)$r['evento'], (int)$r['dias'], $campos, (int)$r['pp'], (int)$r['ps'], (int)$r['pl'], (int)$r['pg']);
        if ($def === null || !(int)$r['disponivel']) { $res['sem_modelo']++; continue; }
        try {
            // pelo evento (o mesmo filtro da prévia, sem a repetição)
            $pdo->exec('DROP TEMPORARY TABLE IF EXISTS tmp_email_cand');
            $s = $pdo->prepare("CREATE TEMPORARY TABLE tmp_email_cand AS SELECT x.* FROM vw_email_candidatos x WHERE x.EVENTO = ? AND IF(? = 'LE', x.DIAS <= ?, x.DIAS >= ?)");
            $s->execute([$r['evento'], $r['medida'], (int)$r['dias'], (int)$r['dias']]);
            $a = $expandir((int)$r['pp'], (int)$r['ps'], (int)$r['pl'], (int)$r['pg']);
            // pelo construtor
            $s = $pdo->prepare('CALL sp_email_personalizada_cand_def(?)'); $s->execute([json_encode($def, JSON_UNESCAPED_UNICODE)]); while ($s->nextRowset()) { } $s->closeCursor();
            $b = $expandir(1, 0, 1, 1);
            $soA = array_diff_key($a, $b); $soB = array_diff_key($b, $a);
            $igual = !$soA && !$soB;
            $res[$igual ? 'iguais' : 'diferentes']++;
            $linha = ['evento' => $r['evento'], 'dias' => (int)$r['dias'], 'ligada' => (int)$r['ativo'], 'pelo_evento' => count($a), 'pelo_construtor' => count($b)];
            if (!$igual) {
                $linha['so_no_evento'] = count($soA); $linha['so_no_construtor'] = count($soB);
                $linha['exemplos_evento'] = array_map(static fn($k) => implode('|', array_slice(explode('|', $k), 0, 2)), array_slice(array_keys($soA), 0, 5));
                $linha['exemplos_construtor'] = array_map(static fn($k) => implode('|', array_slice(explode('|', $k), 0, 2)), array_slice(array_keys($soB), 0, 5));
            }
            if (!$igual || $detalhe) $res['regras'][$cod] = $linha;
        } catch (Throwable $e) {
            $res['diferentes']++; $res['regras'][$cod] = ['evento' => $r['evento'], 'erro' => mb_substr($e->getMessage(), 0, 300)];
        }
    }
    if ($res['diferentes']) $rel['ok'] = false;
    $rel['bancos'][$banco] = $res;
}
$rel['tempo_seg'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
