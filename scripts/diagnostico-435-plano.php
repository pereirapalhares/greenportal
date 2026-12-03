<?php
declare(strict_types=1);

/*
 * Migração 435 — conferência (só leituras): configuração de IA da empresa, último plano da semana de um usuário e o consumo de IA
 * do plano. Uso: php scripts\diagnostico-435-plano.php [--banco=gcrown_dbp] [--usuario=admin]
 */

date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
$banco = 'gcrown_dbp'; $login = 'admin';
foreach ($argv ?? [] as $a) {
    if (str_starts_with($a, '--banco=')) $banco = substr($a, 8);
    if (str_starts_with($a, '--usuario=')) $login = substr($a, 10);
}
$pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), $banco, 'GPT');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');
$um = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
$out = ['banco' => $banco];
$out['configuracao'] = $um('SELECT * FROM vw_ia_config')[0] ?? null;
$out['historico_configuracao'] = $um('SELECT CRIADO_EM, CHAVE, VALOR_ANTES, VALOR_DEPOIS, NOME_USUARIO FROM vw_ia_config_historico ORDER BY CODHISTORICO DESC LIMIT 10');
$s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1, 0)'); $s->execute(['usuarios', json_encode(['userid' => $login])]);
$u = $s->fetch(PDO::FETCH_ASSOC) ?: []; while ($s->nextRowset()) {} $s->closeCursor();
$uid = (int)($u['codusuario'] ?? 0);
$out['usuario'] = $login . ' (' . $uid . ')';
$planos = $um('SELECT CODPLANO, TIPO, DIA, GERADO_EM, COM_IA, MODELO, QTD, ERRO, UTIL, EMAIL_ENVIADO_EM, RESUMO, ITENS FROM vw_plano_semana WHERE CODUSUARIO = ? ORDER BY CODPLANO DESC LIMIT 5', [$uid]);
foreach ($planos as $i => &$p) {
    $itens = json_decode((string)$p['ITENS'], true) ?: [];
    $grupos = [];
    foreach ($itens as $it) $grupos[$it['grupo'] ?? '?'] = ($grupos[$it['grupo'] ?? '?'] ?? 0) + 1;
    $p['GRUPOS'] = $grupos;
    if ($i === 0) {
        $p['AMOSTRA'] = array_map(static fn($it) => ($it['grupo'] ?? '') . ' | ' . ($it['pilar'] ?? '') . ' | ' . mb_substr((string)($it['titulo'] ?? ''), 0, 60) . ' | prazo ' . ($it['prazo'] ?? '-')
            . ' | ' . mb_substr((string)(($it['porque'] ?? '') !== '' ? $it['porque'] : ($it['motivo'] ?? '')), 0, 120), array_slice($itens, 0, 12));
    }
    unset($p['ITENS']);
}
unset($p);
$out['planos'] = $planos;
try {
    $out['consumo_ia_plano'] = $um("SELECT * FROM vw_ia_consumo WHERE TIPO = 'PLANO_SEMANA' ORDER BY 1 DESC LIMIT 5");
} catch (Throwable $e) { $out['consumo_ia_plano'] = 'erro: ' . $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
