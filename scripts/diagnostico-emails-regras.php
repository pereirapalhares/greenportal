<?php
declare(strict_types=1);

/*
 * Diagnóstico (SÓ LEITURA) — catálogo de eventos de e-mail (migração 428), 28/11/2026.
 *  1. Em cada banco de empresa (g*_dbp): colunas e linhas aproximadas das tabelas que os eventos usam (NC, Licenças, Homologação,
 *     usuários, grupos e listas), regras de lembrete de NC já gravadas e algumas contagens por situação.
 *  2. No legado de cada empresa migrada: as regras de <banco>_seguranca.politicaemails (sem o corpo inteiro) e os grupos citados.
 * Não mostra e-mails nem nomes de pessoas. Grava storage/logs/diag_emails_regras.json (UTF-8).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-emails-regras.php
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(600);
$env = GreenPortalDatabase::env();
$pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
    $env['GPT_DB_USERNAME'] ?? '', $env['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$q = static function (string $sql, array $a = []) use ($pdo): array { try { $s = $pdo->prepare($sql); $s->execute($a); $r = $s->fetchAll(); $s->closeCursor(); return $r; } catch (Throwable $e) { return [['erro' => mb_substr($e->getMessage(), 0, 200)]]; } };
$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$pares = [];
foreach ($q("SELECT e.banco_dados, c.banco_legado FROM `$uni`.empresa e LEFT JOIN `$uni`.empresa_migracao_config c ON c.codempresa = e.codempresa WHERE e.banco_dados IS NOT NULL") as $r)
    if (preg_match('/^g[a-z0-9_]+_dbp$/i', (string)$r['banco_dados'])) $pares[(string)$r['banco_dados']] = trim((string)$r['banco_legado']);
ksort($pares);
$out = ['gerado_em' => date('c')];
$padroes = ['nc\\_%', 'li\\_%', 'fo\\_%', '%grupo%', 'usuarios', 'alertas%', 'email%', 'vw_nc_pessoas', 'vw_resp_%', 'resp\\_%', 'unidades', 'hd\\_%'];
foreach ($pares as $banco => $legado) {
    $b = ['legado' => $legado];
    $onde = implode(' OR ', array_fill(0, count($padroes), 'TABLE_NAME LIKE ?'));
    foreach ($q("SELECT TABLE_NAME, TABLE_TYPE, TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND ($onde) ORDER BY TABLE_NAME", array_merge([$banco], $padroes)) as $t) {
        if (isset($t['erro'])) { $b['erro'] = $t['erro']; break; }
        $cols = array_column($q('SELECT CONCAT(COLUMN_NAME, " ", COLUMN_TYPE) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$banco, $t['TABLE_NAME']]), 'c');
        $b['tabelas'][$t['TABLE_NAME']] = ['tipo' => $t['TABLE_TYPE'] === 'VIEW' ? 'view' : 'tabela', 'linhas' => (int)$t['TABLE_ROWS'], 'colunas' => $cols];
    }
    $t = $b['tabelas'] ?? [];
    $tem = static fn(string $n) => isset($t[$n]);
    if ($tem('nc_lembrete_regras')) $b['nc_lembrete_regras'] = $q("SELECT CODREGRA, EVENTO, NOME, ATIVO, DIAS, REPETIR_DIAS, ESCALAR_APOS, ENVIAR_EMAIL, TIPOS, QTD_ENVIADOS FROM `$banco`.nc_lembrete_regras");
    if ($tem('nc_config_parametros')) $b['nc_config_parametros'] = $q("SELECT CHAVE, VALOR FROM `$banco`.nc_config_parametros");
    if ($tem('li_licencas')) $b['li_licencas_contagens'] = $q("SELECT COUNT(*) total, SUM(DATA_VALIDADE < CURDATE()) vencidas, SUM(DATA_VALIDADE BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY) vencem_30d FROM `$banco`.li_licencas");
    foreach (['li_licencas' => ['EMPROTOCOLO', 'emprotocolo', 'ARQUIVADA', 'VALIDADE_INEXISTENTE'], 'fo_fornecedorxcriterios' => ['situacao'], 'fo_funcionarioxtiposxcriterios' => ['situacao'], 'li_planodeacao' => ['STATUS']] as $tab => $cs)
        if ($tem($tab)) foreach ($cs as $c) if (preg_grep('/^' . preg_quote($c, '/') . ' /i', $t[$tab]['colunas'])) $b['valores']["$tab.$c"] = $q("SELECT `$c` valor, COUNT(*) n FROM `$banco`.`$tab` GROUP BY 1 ORDER BY 2 DESC LIMIT 15");
    // grupos e listas (só nomes e quantidade de membros)
    foreach (['grupos', 'nc_listas_distribuicao', 'nc_listadedistribuicao', 'nc_listas'] as $g)
        if ($tem($g)) $b['nomes'][$g] = $q("SELECT * FROM `$banco`.`$g` LIMIT 60");
    if (isset($b['nomes'])) foreach ($b['nomes'] as $g => &$linhas) foreach ($linhas as &$l) foreach ($l as $k => $v) if (is_string($v) && str_contains($v, '@')) $l[$k] = '<e-mail>';
    unset($linhas, $l);
    // legado: regras
    if ($legado !== '' && preg_match('/^[A-Za-z0-9_]+$/', $legado)) {
        $pe = $legado . '_seguranca';
        $b['legado_regras'] = $q("SELECT codpolitica, modulo, descricao, repeticao, frequencia, data_ultimo_envio, tabela_campo_enviar, operador_enviar, comparacao_enviar,
                                         enviar_para_usuario, enviar_para_grupo, assunto, qtd_envio_superior, qtd_enviado, LEFT(REPLACE(REPLACE(corpoemail, '\r', ''), '\n', ' '), 400) corpo_inicio
                                    FROM `$pe`.politicaemails ORDER BY codpolitica");
        $grupos = array_values(array_unique(array_filter(array_map(static fn($r) => trim((string)($r['enviar_para_grupo'] ?? '')), $b['legado_regras']))));
        $b['legado_grupos_citados'] = $grupos;
        foreach (['grupos', 'grupo'] as $gt) {
            $x = $q("SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?", [$pe, $gt]);
            if ((int)($x[0]['n'] ?? 0) > 0) { $b['legado_tabela_grupos'][$gt] = $q("SELECT * FROM `$pe`.`$gt` LIMIT 80"); }
        }
    }
    $out['bancos'][$banco] = $b;
}
$arq = dirname(__DIR__) . '/storage/logs/diag_emails_regras.json';
file_put_contents($arq, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
echo "Gravado em $arq (" . round(filesize($arq) / 1024) . " KB)\n";
