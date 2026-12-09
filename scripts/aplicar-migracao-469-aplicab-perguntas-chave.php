<?php
declare(strict_types=1);

/*
 * Migração 469 (09/12/2026): as perguntas-chave aprovadas (Manutenção Legal › Perguntas de aplicabilidade, migração 468, catálogo
 * em glegislacao_dbp) entram no Questionário de aplicabilidade legal das unidades (migração 421).
 * Em cada banco de empresa com o questionário (ml_aplicab_resposta):
 *   - ml_aplicab_resposta_chave: resposta Sim/Não da unidade a cada pergunta-chave (mesmo formato de ml_aplicab_resposta);
 *   - vw_ml_aplicab_resposta_chave;
 *   - vw_aplicab_pergunta_chave: só as perguntas APROVADAS, com a quantidade de leis;
 *   - vw_aplicab_pergunta_chave_lei: as leis (variantes) de cada pergunta aprovada, com a dica, o âmbito e a situação da lei.
 * Nenhum dado existente muda. Pode ser executada mais de uma vez.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-469-aplicab-perguntas-chave.php [--simular] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$leg = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
$u8 = static fn(string $c): string => "CONVERT($c USING utf8mb4) COLLATE utf8mb4_unicode_ci";
$ddl = [
    "CREATE TABLE IF NOT EXISTS `ml_aplicab_resposta_chave` (`CODAPLICABRESPCHAVE` INT NOT NULL AUTO_INCREMENT, `CODUNIDADE` INT NOT NULL, `CODAPLICABPERGUNTA` BIGINT NOT NULL,
      `RESPOSTA` CHAR(1) NOT NULL, `ORIGEM` VARCHAR(20) NOT NULL DEFAULT 'USUARIO', `CODUSUARIO` INT NULL, `RESPONDIDO_EM` DATETIME NULL,
      PRIMARY KEY (`CODAPLICABRESPCHAVE`), UNIQUE KEY `ux_arc` (`CODUNIDADE`, `CODAPLICABPERGUNTA`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE OR REPLACE VIEW `vw_ml_aplicab_resposta_chave` AS SELECT * FROM `ml_aplicab_resposta_chave`",
    "CREATE OR REPLACE VIEW `vw_aplicab_pergunta_chave` AS
     SELECT p.`CODAPLICABPERGUNTA`, {$u8('p.`GRUPO`')} AS `GRUPO`, {$u8('p.`TEXTO_PT`')} AS `TEXTO_PT`, {$u8('p.`TEXTO_EN`')} AS `TEXTO_EN`, {$u8('p.`TEXTO_ES`')} AS `TEXTO_ES`,
            {$u8('p.`AJUDA_PT`')} AS `AJUDA_PT`, {$u8('p.`AJUDA_EN`')} AS `AJUDA_EN`, {$u8('p.`AJUDA_ES`')} AS `AJUDA_ES`, p.`ORDEM`,
            (SELECT COUNT(*) FROM `$leg`.`aplicab_pergunta_lei` x WHERE x.`CODAPLICABPERGUNTA` = p.`CODAPLICABPERGUNTA`) AS `QTD_LEIS`
       FROM `$leg`.`aplicab_pergunta` p WHERE p.`SITUACAO` COLLATE utf8mb4_unicode_ci = 'APROVADA' COLLATE utf8mb4_unicode_ci",
    "CREATE OR REPLACE VIEW `vw_aplicab_pergunta_chave_lei` AS
     SELECT pl.`CODAPLICABPERGUNTA`, {$u8('p.`GRUPO`')} AS `GRUPO`, pl.`CODLEGISLACAO`, {$u8('pl.`DICA`')} AS `DICA`, l.`CODIGO`, l.`CODAMBITO`, {$u8('a.`DSCAMBITO`')} AS `DSCAMBITO`,
            {$u8('LEFT(l.`PADRAO`, 400)')} AS `PADRAO`, {$u8('COALESCE(l.`situacao_da_lei`, \'\')')} AS `SITUACAO_LEI`
       FROM `$leg`.`aplicab_pergunta_lei` pl
       JOIN `$leg`.`aplicab_pergunta` p ON p.`CODAPLICABPERGUNTA` = pl.`CODAPLICABPERGUNTA` AND p.`SITUACAO` COLLATE utf8mb4_unicode_ci = 'APROVADA' COLLATE utf8mb4_unicode_ci
       JOIN `$leg`.`legislacao` l ON l.`CODLEGISLACAO` = pl.`CODLEGISLACAO`
       LEFT JOIN `$leg`.`ambitos` a ON a.`CODAMBITO` = l.`CODAMBITO`",
];
$rel = ['ok' => true, 'migracao' => '469', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $tem = static fn(string $t): bool => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t))->fetchColumn();
        if (!$tem('ml_aplicab_resposta')) { $rel['bancos'][$banco] = ['ignorado' => 'sem o questionário de aplicabilidade (migração 421)']; continue; }
        $info['antes'] = $tem('ml_aplicab_resposta_chave') ? 'já tem a tabela (regrava as views)' : 'sem a tabela';
        if ($simular) $info['faria'] = 'tabela ml_aplicab_resposta_chave e views vw_ml_aplicab_resposta_chave, vw_aplicab_pergunta_chave, vw_aplicab_pergunta_chave_lei';
        else {
            foreach ($ddl as $sql) $pdo->exec($sql);
            $info['perguntas_aprovadas'] = (int)$pdo->query('SELECT COUNT(*) FROM vw_aplicab_pergunta_chave')->fetchColumn();
            $info['leis_das_perguntas'] = (int)$pdo->query('SELECT COUNT(*) FROM vw_aplicab_pergunta_chave_lei')->fetchColumn();
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
