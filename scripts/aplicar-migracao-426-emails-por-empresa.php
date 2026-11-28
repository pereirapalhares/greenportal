<?php
declare(strict_types=1);

/*
 * Migração 426 — E-mails enviados do legado no banco de cada empresa (28/11/2026; decisão do usuário: uma tabela por empresa).
 *
 *  1. Apaga do guniversal_dbp o que a migração 425 criou (emails_enviados, emails_enviados_envios, emails_importacao e as
 *     procedures sp_emails_enviados_importar, sp_emails_enviados_totais e sp_emails_importacao_marcar): a carga ficou incompleta
 *     (interrompida) e passa a ser feita por empresa.
 *  2. Em cada banco de empresa (g*_dbp): emails_enviados, emails_enviados_envios, emails_sinc_legado e as procedures
 *     (classes/EmailsLegadoSincronismo.php) — também nas empresas sem e-mails no legado, para os e-mails do greenportal.
 *  3. Carga inicial: para cada empresa migrada (empresa_migracao_config: banco_legado → banco_novo), lê de
 *     green_universal.emails_enviados só as linhas daquela empresa (EMPRESA = banco do legado), SANEIA ANTES DE GRAVAR e consolida;
 *     cada e-mail fica ligado aos tipos de saneamento encontrados (emails_saneamento_tipos × emails_enviados_saneamento: repetidos,
 *     repetidos no mesmo dia, destinatário inválido/vazio/inativo/externo, sem dados, teste, não enviado, erro, HTML saneado,
 *     acentos corrigidos/perdidos etc.); "válido" = nenhum tipo da categoria INVALIDO. O relatório traz cada tipo por empresa.
 *     É a mesma rotina do sincronismo diário (scripts\sincronizar-fo-legado.php), que depois só traz o que for novo.
 *     As empresas que ainda não estão no greenportal entram sozinhas quando forem migradas (o sincronismo começa do zero).
 * Pode ser executada de novo: continua de onde parou e não duplica.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-426-emails-por-empresa.php [--simular] [--banco=gcrown_dbp] [--reiniciar] [--limite=N]
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmailsLegadoSincronismo.php';
set_time_limit(0);
ini_set('memory_limit', '1024M');

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$reiniciar = in_array('--reiniciar', $args, true);
$soBanco = null; $limite = 0;
foreach ($args as $a) { if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8); if (str_starts_with($a, '--limite=')) $limite = (int)substr($a, 9); }
$env = GreenPortalDatabase::env();
$pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
    $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$val = static function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
$t0 = microtime(true);
$rel = ['ok' => true, 'migracao' => '426', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$progresso = static fn(string $m) => fwrite(STDERR, '[' . date('H:i:s') . '] ' . $m . PHP_EOL);

// 1) sobras da 425 no universal
$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$sobras = [];
foreach (['emails_enviados', 'emails_enviados_envios', 'emails_importacao'] as $t)
    if ((int)$val('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$uni, $t]))
        $sobras[$t] = (int)$val("SELECT COUNT(*) FROM `$uni`.`$t`");
foreach (['sp_emails_enviados_importar', 'sp_emails_enviados_totais', 'sp_emails_importacao_marcar'] as $p)
    if ((int)$val("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_NAME = ?", [$uni, $p])) $sobras[$p] = 'procedure';
if (!$simular) {
    foreach (['sp_emails_enviados_importar', 'sp_emails_enviados_totais', 'sp_emails_importacao_marcar'] as $p) $pdo->exec("DROP PROCEDURE IF EXISTS `$uni`.`$p`");
    foreach (['emails_enviados_envios', 'emails_enviados', 'emails_importacao'] as $t) $pdo->exec("DROP TABLE IF EXISTS `$uni`.`$t`");
}
$rel['universal_425'] = $sobras ? [($simular ? 'serão apagadas' : 'apagadas') => $sobras] : 'nada a apagar';

// 2) empresas do greenportal e a origem no legado
$pares = [];
foreach ($pdo->query("SELECT e.codempresa, e.banco_dados, c.banco_legado FROM `$uni`.empresa e LEFT JOIN `$uni`.empresa_migracao_config c ON c.codempresa = e.codempresa
                      WHERE e.banco_dados IS NOT NULL")->fetchAll() as $r) {
    $b = (string)$r['banco_dados'];
    if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $b) || !(int)$val('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$b])) continue;
    if ($soBanco !== null && strcasecmp($b, $soBanco) !== 0) continue;
    $pares[$b] = trim((string)$r['banco_legado']);
}
ksort($pares);
foreach ($pares as $banco => $legado) {
    $info = ['legado' => $legado ?: '(sem banco do legado)'];
    try {
        if (!$simular) { EmailsLegadoSincronismo::estrutura($pdo, $banco); $info['estrutura'] = 'criada/atualizada'; }
        else $info['estrutura'] = (int)$val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'emails_enviados'", [$banco]) ? 'existe' : 'será criada';
        if ($legado !== '' && preg_match('/^[A-Za-z0-9_]+$/', $legado)) {
            $progresso("$legado → $banco: início");
            $info['carga'] = EmailsLegadoSincronismo::sincronizar($pdo, $legado, $banco, !$simular, ['reiniciar' => $reiniciar, 'limite' => $limite, 'progresso' => $progresso]);
            if (isset($info['carga']['erro'])) $rel['ok'] = false;
            $progresso("$legado → $banco: fim (" . ($info['carga']['lidas'] ?? $info['carga']['linhas_a_ler'] ?? 0) . ' linhas)');
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = mb_substr($e->getMessage(), 0, 400); }
    $rel['bancos'][$banco] = $info;
}
$rel['tempo_seg'] = round(microtime(true) - $t0, 1);
$rel['depois'] = 'o sincronismo diário (scripts\\sincronizar-fo-legado.php) traz só o que for novo; empresa migrada depois entra com carga completa na primeira execução';
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
