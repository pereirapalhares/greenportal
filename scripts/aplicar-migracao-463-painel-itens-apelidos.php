<?php
declare(strict_types=1);

/*
 * Migração 463 (08/12/2026): recria vw_homologacao_painel_itens com a definição de database/298_painel_homologacao.sql, agora
 * com apelido em todas as colunas de todas as partes do UNION. Antes as partes 2 a 9 não tinham apelido: o MySQL guardava
 * nomes automáticos (> 64 caracteres) e a definição não podia ser recriada a partir do SHOW CREATE VIEW (erro 1166; por isso
 * Luxottica e Sumaré ficaram com nomes diferentes). O resultado da view não muda (os nomes das colunas vêm da 1ª parte).
 *
 * Sem --aplicar: só compara (lendo) o resultado da definição nova com o da view atual em cada banco (linhas + soma de controle).
 * Com --aplicar: recria a view (backup da atual em database/backups/463_<banco>_vw_homologacao_painel_itens.sql).
 * Bancos: os da homologação (classes/HomologacaoBancos.php); --banco= filtra.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-463-painel-itens-apelidos.php [--aplicar] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/HomologacaoBancos.php';

const M463_VIEW = 'vw_homologacao_painel_itens';
$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$raiz = dirname(__DIR__);
$sql = str_replace("\r\n", "\n", (string)file_get_contents($raiz . '/database/298_painel_homologacao.sql'));
$bloco = null;
foreach (preg_split('/^-- @@\s*$/m', $sql) as $b) if (str_contains($b, 'VIEW `' . M463_VIEW . '`')) $bloco = $b;
if ($bloco === null || !preg_match('/CREATE OR REPLACE VIEW `' . M463_VIEW . '` AS\n(.*)$/s', trim($bloco), $m) || !str_contains($bloco, "AS CODUSUARIO_FORNECEDOR\n      FROM (SELECT q.codplanoacao")) {
    fwrite(STDERR, "298_painel_homologacao.sql não está na versão da migração 463 (apelidos em todas as partes do UNION).\n"); exit(1);
}
$corpo = rtrim(trim($m[1]), ';');
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '463', 'modo' => $aplicar ? 'APLICAR' : 'SIMULACAO', 'bancos' => []];

foreach (HomologacaoBancos::lista($args) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        if (!$pdo->query("SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . M463_VIEW . "'")->fetchColumn()) {
            $rel['bancos'][$banco] = ['ignorado' => 'view não existe (migração 298 não aplicada)']; continue;
        }
        $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . M463_VIEW . "' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
        $lista = implode(', ', array_map(static fn($c) => '`' . $c . '`', $cols));
        $assin = static fn(string $from): array => $pdo->query("SELECT COUNT(*) AS linhas, COALESCE(SUM(CRC32(CONCAT_WS('|', $lista))), 0) AS soma FROM $from z")->fetch(PDO::FETCH_ASSOC);
        $atual = $assin('`' . M463_VIEW . '`');
        $nova = $assin("($corpo)");
        $info = ['igual' => $atual == $nova, 'atual' => $atual, 'nova' => $nova];
        if (!$info['igual']) $rel['ok'] = false;
        if ($aplicar && $info['igual']) {
            $dir = $raiz . '/database/backups';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $ddl = (string)($pdo->query('SHOW CREATE VIEW `' . M463_VIEW . '`')->fetch(PDO::FETCH_NUM)[1] ?? '');
            $arq = "$dir/463_{$banco}_" . M463_VIEW . '.sql';
            if ($ddl === '' || file_put_contents($arq, "-- Backup da migração 463 (" . date('Y-m-d H:i:s') . ") em $banco (pode não recriar: nomes automáticos longos).\r\n$ddl;\r\n") === false)
                throw new RuntimeException('backup não gravado');
            $pdo->exec('CREATE OR REPLACE VIEW `' . M463_VIEW . "` AS\n$corpo");
            $st = $pdo->prepare('CALL sp_crud_select(:t, NULL, NULL, 1, 0)'); $st->execute(['t' => M463_VIEW]); $st->fetchAll(); $st->closeCursor();
            $info['aplicado'] = 'recriada; backup ' . substr($arq, strlen($raiz) + 1);
        } elseif ($aplicar) $info['aplicado'] = 'NÃO: o resultado mudaria (veja atual x nova)';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
