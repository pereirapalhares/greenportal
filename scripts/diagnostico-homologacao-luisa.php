<?php
declare(strict_types=1);

/*
 * Diagnóstico (21/12/2026, só leitura) — por que o Meu plano da semana da luisa.alencar (Crown, 12456) não tem a aba
 * Homologação de Fornecedores. Conta, para ela e no total, as linhas de cada view que alimenta essa aba, e mostra os vínculos
 * dela com fornecedores (fo_fornecedorxusuario e colunas de responsável em fo_fornecedores).
 * Uso: php scripts\diagnostico-homologacao-luisa.php [--usuario=12456]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$uid = 12456;
foreach ($argv ?? [] as $a) if (preg_match('/^--usuario=(\d+)$/', $a, $m)) $uid = (int)$m[1];
$rel = ['ok' => true, 'diagnostico' => 'homologacao-plano-semana', 'usuario' => $uid];
try {
    $p = null;
    foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    $views = ['vw_homologacao_pendencias_fornecedor_responsavel', 'vw_homologacao_responsabilidade_fornecedor', 'vw_homologacao_pendencias_documento_interno',
        'vw_homologacao_pendencias_funcionario_interno', 'vw_homologacao_pendencias_treinamento_interno', 'vw_homologacao_pendencias_planoacao_interno'];
    foreach ($views as $v) {
        try {
            $tot = $q("SELECT COUNT(*) n, COUNT(DISTINCT CODUSUARIO) u FROM `$v`")[0];
            $dela = (int)$q("SELECT COUNT(*) n FROM `$v` WHERE CODUSUARIO = ?", [$uid])[0]['n'];
            $rel['views'][$v] = ['da_usuaria' => $dela, 'total' => (int)$tot['n'], 'pessoas' => (int)$tot['u']];
        } catch (Throwable $x) { $rel['views'][$v] = 'não consultada: ' . mb_substr($x->getMessage(), 0, 160); }
    }
    // vínculos diretos
    try {
        $rel['fo_fornecedorxusuario'] = $q('SELECT COUNT(*) n FROM fo_fornecedorxusuario WHERE CODUSUARIO = ?', [$uid])[0]['n'];
    } catch (Throwable $x) { $rel['fo_fornecedorxusuario'] = 'não consultada: ' . mb_substr($x->getMessage(), 0, 160); }
    foreach (['fo_fornecedores', 'fo_fornecedor'] as $t) {
        $cols = array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME LIKE 'CODUSUARIO%'", [$t]), 'COLUMN_NAME');
        foreach ($cols as $c) {
            try { $rel['responsavel_em_' . $t][$c] = (int)$q("SELECT COUNT(*) n FROM `$t` WHERE `$c` = ?", [$uid])[0]['n']; }
            catch (Throwable $x) { $rel['responsavel_em_' . $t][$c] = 'falha'; }
        }
    }
    // quem mais aparece como responsável (para comparar com o perfil da Nathalia)
    try {
        $rel['top_responsaveis'] = array_map(static fn($r) => $r['CODUSUARIO'] . ' | ' . $r['nome'] . ' | ' . $r['n'],
            $q('SELECT v.CODUSUARIO, u.nome, COUNT(*) n FROM vw_homologacao_pendencias_fornecedor_responsavel v LEFT JOIN usuarios u ON u.codusuario = v.CODUSUARIO GROUP BY v.CODUSUARIO, u.nome ORDER BY n DESC LIMIT 8'));
    } catch (Throwable $x) { $rel['top_responsaveis'] = 'não consultado'; }
} catch (Throwable $e) {
    $rel['ok'] = false; $rel['falha'] = $e->getMessage();
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
