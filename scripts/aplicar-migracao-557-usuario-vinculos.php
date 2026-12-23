<?php
declare(strict_types=1);

/*
 * Migração 557 (23/12/2026) — vínculos do usuário como no legado (Administração › Usuários: abas Grupos, Unidades e Fornecedores;
 * tabelas usuariosxgrupos, <legado>_seguranca.usuariosxunidades e fo_fornecedorxusuario). Pedido e decisões do usuário:
 *  - grupos: continua a tabela que o greenportal já usa (responsabilidade_grupoxusuario, cheia pelo sincronismo a partir do
 *    usuariosxgrupos do legado); a view vw_usuariosxgrupos mostra os grupos ativos de cada usuário (principal = usuarios.codgrupo);
 *  - unidades e fornecedores: garante usuariosxunidades e fo_fornecedorxusuario (mesma estrutura do legado) em todos os bancos
 *    e cria vw_usuariosxunidades, vw_unidades_lista, vw_fo_fornecedorxusuario e vw_fo_fornecedores_lista (popups da tela de usuários);
 *  - vinculos_sinc_base: linha de base do sincronismo desses pares — a partir de agora o sincronismo traz só o que mudou no
 *    legado e mantém o que foi feito no greenportal (antes era espelho e apagava o que fosse feito aqui).
 * Universal: nada. Pode rodar de novo. Uso: php scripts\aplicar-migracao-557-usuario-vinculos.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '557', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];

foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $pdo) {
    $e = [];
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t): bool => (int)($q("SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND TABLE_TYPE = 'BASE TABLE'", [$t])[0]['n'] ?? 0) > 0;
        $cols = static function (string $t) use ($q): array { $o = []; foreach ($q('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) as $c) $o[strtolower($c['COLUMN_NAME'])] = $c['COLUMN_NAME']; return $o; };
        $pick = static function (array $c, array $nomes): ?string { foreach ($nomes as $n) if (isset($c[$n])) return $c[$n]; return null; };
        if (!$existe('usuarios')) { $rel['empresas'][$banco] = 'sem usuarios: ignorada'; continue; }
        $ddl = [];
        if (!$existe('usuariosxunidades')) $ddl['usuariosxunidades'] = 'CREATE TABLE IF NOT EXISTS usuariosxunidades (codusuario INT NOT NULL, codunidade INT NOT NULL, PRIMARY KEY (codusuario, codunidade), KEY ix_usuariosxunidades_unidade (codunidade)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci';
        if (!$existe('fo_fornecedorxusuario')) $ddl['fo_fornecedorxusuario'] = 'CREATE TABLE IF NOT EXISTS fo_fornecedorxusuario (CODFORNECEDORXUSUARIO INT NOT NULL AUTO_INCREMENT, CODFORNECEDOR INT DEFAULT NULL, CODUSUARIO INT DEFAULT NULL, PRIMARY KEY (CODFORNECEDORXUSUARIO), UNIQUE KEY uk_fo_fornecedorxusuario (CODFORNECEDOR, CODUSUARIO), KEY ix434_fo_fornxusu_usuario (CODUSUARIO)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci';
        if (!$existe('vinculos_sinc_base')) $ddl['vinculos_sinc_base'] = 'CREATE TABLE IF NOT EXISTS vinculos_sinc_base (tabela VARCHAR(64) NOT NULL, cod_a BIGINT NOT NULL, cod_b BIGINT NOT NULL, atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (tabela, cod_a, cod_b)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci';
        foreach (array_keys($ddl) as $t) $e['tabelas'][$t] = $simular ? 'será criada' : 'criada';
        if (!$simular) foreach ($ddl as $sql) $pdo->exec($sql);

        $views = [];
        // grupos (tabela atual do greenportal)
        if ($existe('responsabilidade_grupoxusuario') && $existe('grupos')) {
            $g = $cols('grupos'); $gn = $pick($g, ['nome', 'dscgrupo', 'descricao']) ?? 'codgrupo';
            $views['vw_usuariosxgrupos'] = "CREATE OR REPLACE VIEW vw_usuariosxgrupos AS SELECT r.CODUSUARIO AS codusuario, r.CODGRUPO AS codgrupo, g.`$gn` AS grupo, "
                . "IF(u.codgrupo = r.CODGRUPO, 1, 0) AS principal FROM responsabilidade_grupoxusuario r JOIN grupos g ON g.codgrupo = r.CODGRUPO JOIN usuarios u ON u.codusuario = r.CODUSUARIO "
                . "WHERE r.ATIVO = 1 AND r.VALIDO_DE <= CURDATE() AND (r.VALIDO_ATE IS NULL OR r.VALIDO_ATE >= CURDATE()) "
                . "UNION SELECT u.codusuario, u.codgrupo, g.`$gn`, 1 FROM usuarios u JOIN grupos g ON g.codgrupo = u.codgrupo "
                . "WHERE NOT EXISTS (SELECT 1 FROM responsabilidade_grupoxusuario r WHERE r.CODUSUARIO = u.codusuario AND r.CODGRUPO = u.codgrupo)";
        }
        // unidades
        $temUn = $existe('unidades');
        $un = $temUn ? $cols('unidades') : [];
        $unId = $pick($un, ['codunidade']); $unNome = $pick($un, ['dscunidade', 'nome', 'unidade', 'descricao']);
        if ($temUn && $unId) {
            $nome = $unNome ? "u.`$unNome`" : "CAST(u.`$unId` AS CHAR)";
            $views['vw_unidades_lista'] = "CREATE OR REPLACE VIEW vw_unidades_lista AS SELECT u.`$unId` AS codunidade, $nome AS unidade FROM unidades u";
            $views['vw_usuariosxunidades'] = "CREATE OR REPLACE VIEW vw_usuariosxunidades AS SELECT x.codusuario AS codusuario, x.codunidade AS codunidade, $nome AS unidade "
                . "FROM usuariosxunidades x LEFT JOIN unidades u ON u.`$unId` = x.codunidade";
        } else $e['avisos'][] = 'sem a tabela unidades: views de unidades não criadas';
        // fornecedores
        $temFo = $existe('fo_fornecedores');
        $fo = $temFo ? $cols('fo_fornecedores') : [];
        $foId = $pick($fo, ['codfornecedor']); $foNome = $pick($fo, ['razaosocial', 'nomefantasia', 'nome']); $foFant = $pick($fo, ['nomefantasia']); $foAtivo = $pick($fo, ['ativadofor', 'ativo']);
        if ($temFo && $foId) {
            $nome = $foNome ? "f.`$foNome`" : "CAST(f.`$foId` AS CHAR)";
            $fant = $foFant ? "f.`$foFant`" : 'NULL';
            $atv = $foAtivo ? "IF(UPPER(CAST(f.`$foAtivo` AS CHAR)) IN ('0','N','NAO','NÃO','I','INATIVO'), 0, 1)" : '1';
            $views['vw_fo_fornecedores_lista'] = "CREATE OR REPLACE VIEW vw_fo_fornecedores_lista AS SELECT f.`$foId` AS codfornecedor, $nome AS fornecedor, $fant AS nomefantasia, $atv AS ativo FROM fo_fornecedores f";
            $views['vw_fo_fornecedorxusuario'] = "CREATE OR REPLACE VIEW vw_fo_fornecedorxusuario AS SELECT x.CODFORNECEDORXUSUARIO AS codfornecedorxusuario, x.CODUSUARIO AS codusuario, x.CODFORNECEDOR AS codfornecedor, "
                . "$nome AS fornecedor, $fant AS nomefantasia, $atv AS ativo FROM fo_fornecedorxusuario x LEFT JOIN fo_fornecedores f ON f.`$foId` = x.CODFORNECEDOR";
        } else $e['avisos'][] = 'sem a tabela fo_fornecedores: views de fornecedores não criadas';
        foreach (array_keys($views) as $v) $e['views'][$v] = $simular ? 'será criada' : 'criada';
        if (!$simular) {
            if (!$existe('fo_fornecedorxusuario') || !$existe('usuariosxunidades')) throw new RuntimeException('tabelas de vínculo não foram criadas');
            foreach ($views as $sql) $pdo->exec($sql);
            foreach (array_keys($views) as $v) $q("SELECT * FROM `$v` LIMIT 1");
            $e['conferencia'] = 'OK';
        }
        if ($existe('usuariosxunidades')) $e['vinculos']['usuariosxunidades'] = (int)$q('SELECT COUNT(*) n FROM usuariosxunidades')[0]['n'];
        if ($existe('fo_fornecedorxusuario')) $e['vinculos']['fo_fornecedorxusuario'] = (int)$q('SELECT COUNT(*) n FROM fo_fornecedorxusuario')[0]['n'];
        if ($existe('responsabilidade_grupoxusuario')) $e['vinculos']['responsabilidade_grupoxusuario_ativos'] = (int)$q('SELECT COUNT(*) n FROM responsabilidade_grupoxusuario WHERE ATIVO = 1')[0]['n'];
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $x) {
        $rel['ok'] = false; $rel['empresas'][$banco] = $e + ['falha' => $x->getMessage()];
    }
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
