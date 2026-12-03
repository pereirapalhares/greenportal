<?php
declare(strict_types=1);

/*
 * Conferência (só leituras) do envio de e-mails no ambiente de teste — 02/12/2026.
 * Decisão do usuário: ambiente de teste, nada de e-mail para as pessoas; só alertas no portal.
 * Mostra: serviços do orquestrador que transformam alertas em e-mail e enviam a fila; se há SMTP no .env (sim/não, sem valores);
 * a escolha de um usuário em Minha conta › Alertas por e-mail; e-mails na fila/enviados nos últimos 7 dias por empresa.
 * Endereços aparecem mascarados. Uso: php scripts\diagnostico-emails-teste.php [--banco=gcrown_dbp] [--usuario=nathalia.capacla]
 */

date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/SmtpCliente.php';
$banco = 'gcrown_dbp'; $login = 'nathalia.capacla';
foreach ($argv ?? [] as $a) {
    if (str_starts_with($a, '--banco=')) $banco = substr($a, 8);
    if (str_starts_with($a, '--usuario=')) $login = substr($a, 10);
}
$env = GreenPortalDatabase::env();
$mascara = static function (string $e): string { $e = trim($e); if ($e === '' || !str_contains($e, '@')) return $e === '' ? '(vazio)' : '(inválido)'; [$n, $d] = explode('@', $e, 2); return mb_substr($n, 0, 2) . '***@' . $d; };
$ler = static function (PDO $p, string $sql, array $a = []): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
$out = ['quando' => date('c'), 'smtp_configurado_no_env' => SmtpCliente::configurado($env)];

try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $out['servicos'] = $ler($u, "SELECT s.codigo, s.nome, s.ativo, s.trilha, s.intervalo_min, t.modo AS modo_trilha
        FROM orq_servicos s LEFT JOIN orq_trilhas t ON t.trilha = s.trilha WHERE s.codigo IN ('EMAIL_WORKER', 'NOTIFICATION_WORKER') ORDER BY s.codigo");
    $out['ultimas_execucoes_email'] = $ler($u, "SELECT codigo, status, inicio_em, duracao_seg, LEFT(mensagem, 300) mensagem FROM orq_execucoes WHERE codigo = 'EMAIL_WORKER' ORDER BY inicio_em DESC LIMIT 3");
    $bancos = array_unique(array_map('strtolower', array_column($ler($u, "SELECT banco_dados FROM empresa WHERE banco_dados IS NOT NULL AND banco_dados <> ''"), 'banco_dados')));
} catch (Throwable $e) { $out['universal_erro'] = $e->getMessage(); $bancos = [$banco]; }

foreach ($bancos as $b) {
    try {
        $p = GreenPortalDatabase::connect($env, $b, 'GPT');
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $linhas = $ler($p, "SELECT origem, status, COUNT(*) qtd, MAX(COALESCE(enviado_em, criado_em)) ultimo FROM vw_email_fila WHERE criado_em >= NOW() - INTERVAL 7 DAY GROUP BY origem, status ORDER BY origem, status");
        if ($linhas) $out['emails_7_dias'][$b] = $linhas;
    } catch (Throwable) { /* banco sem a fila de e-mail (343) */ }
}

try {
    $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = $p->prepare('CALL sp_crud_select(?, ?, NULL, 1, 0)'); $s->execute(['usuarios', json_encode(['userid' => $login])]);
    $usr = $s->fetch(PDO::FETCH_ASSOC) ?: []; while ($s->nextRowset()) {} $s->closeCursor();
    $uid = (int)($usr['codusuario'] ?? 0);
    $pref = $ler($p, 'SELECT MODO FROM vw_alertas_email_pref WHERE CODUSUARIO = ?', [$uid]);
    $out['usuario'] = [
        'login' => $login, 'codusuario' => $uid, 'email' => $mascara((string)($usr['email'] ?? '')),
        'alertas_por_email' => $pref[0]['MODO'] ?? '(sem escolha gravada)',
        'alertas_7_dias' => (int)($ler($p, 'SELECT COUNT(*) n FROM vw_alertas_grid WHERE codusuario = ? AND criado_em >= NOW() - INTERVAL 7 DAY', [$uid])[0]['n'] ?? 0),
        'emails_7_dias' => array_map(static fn($r) => ['origem' => $r['origem'], 'status' => $r['status'], 'qtd' => (int)$r['qtd']],
            $ler($p, 'SELECT origem, status, COUNT(*) qtd FROM vw_email_fila WHERE destinatario = ? AND criado_em >= NOW() - INTERVAL 7 DAY GROUP BY origem, status', [trim((string)($usr['email'] ?? ''))])),
    ];
} catch (Throwable $e) { $out['usuario_erro'] = $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
