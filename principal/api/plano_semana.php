<?php
declare(strict_types=1);

/*
 * Home › Meu plano da semana (migração 435) — ações da tela (POST JSON com o cabeçalho X-CSRF-Token):
 *   atualizar  monta o plano de novo com as pendências de agora (MANUAL; até 3 por dia; com a IA da empresa, se ligada)
 *   util       "Este plano foi útil?" (sp_plano_semana_feedback)
 * Só o próprio usuário, com o plano ligado para ele (IaConfiguracao::planoPara).
 */

require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$responder = static function (array $r, int $http = 200): never { http_response_code($http); echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
$t = static fn(string $c, array $p): string => IdiomaService::t('plano_semana.api_' . $c, $p);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $responder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $responder(['ok' => false, 'erro' => IdiomaService::t('home.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])], 401);
if (empty($_SESSION['plano_semana_csrf']) || !hash_equals((string)$_SESSION['plano_semana_csrf'], (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    $responder(['ok' => false, 'erro' => $t('csrf', ['pt' => 'A tela expirou: recarregue a página.', 'en' => 'The screen expired: reload the page.', 'es' => 'La pantalla expiró: recargue la página.'])], 403);
}
require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__, 2) . '/classes/PlanoSemana.php';
require_once dirname(__DIR__, 2) . '/classes/AuditService.php';
$d = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($d)) $responder(['ok' => false, 'erro' => 'Requisição inválida.'], 400);
$acao = (string)($d['acao'] ?? '');
try {
    $pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), (string)$_SESSION['tenant']['banco_dados'], 'GPT');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!UsuarioSessao::atualizar($pdo, $_SESSION)) $responder(['ok' => false, 'erro' => 'Sessão inválida.'], 401);
    $uid = (int)($_SESSION['usuario']['codusuario'] ?? 0);
    if (!IaConfiguracao::planoPara($pdo, $uid)) $responder(['ok' => false, 'erro' => $t('fora', ['pt' => 'O plano da semana não está ligado para você.', 'en' => 'The plan for the week is not turned on for you.', 'es' => 'El plan de la semana no está activado para usted.'])], 403);
    if ($acao === 'atualizar') {
        if (PlanoSemana::manuaisHoje($pdo, $uid) >= PlanoSemana::MANUAL_POR_DIA) {
            $responder(['ok' => false, 'erro' => $t('limite', ['pt' => 'Você já atualizou o plano 3 vezes hoje. Amanhã ele é atualizado de novo.', 'en' => 'You have already refreshed the plan 3 times today. It will be refreshed again tomorrow.', 'es' => 'Ya actualizó el plan 3 veces hoy. Mañana se actualiza de nuevo.'])], 429);
        }
        @set_time_limit(120);
        $plano = PlanoSemana::gerar($pdo, $uid, (string)($_SESSION['usuario']['nome'] ?? ''), 'MANUAL', 'TELA');
        try { AuditService::record($pdo, 'home_plano', 'ATUALIZAR', 'SUCESSO', 'plano_semana', (string)($plano['CODPLANO'] ?? ''), ['com_ia' => (int)($plano['COM_IA'] ?? 0)]); } catch (Throwable) {}
        $responder(['ok' => true, 'resultado' => ['codplano' => (int)($plano['CODPLANO'] ?? 0), 'com_ia' => (int)($plano['COM_IA'] ?? 0), 'erro_ia' => (string)($plano['ERRO'] ?? '')]]);
    }
    if ($acao === 'util') {
        $s = $pdo->prepare('CALL sp_plano_semana_feedback(?, ?, ?)');
        $s->execute([(int)($d['codplano'] ?? 0), $uid, (int)($d['util'] ?? 0) === 1 ? 1 : 0]);
        while ($s->nextRowset()) {}
        $s->closeCursor();
        $responder(['ok' => true]);
    }
    $responder(['ok' => false, 'erro' => 'Ação inválida.'], 400);
} catch (PDOException $e) {
    error_log('[api plano_semana] ' . $e->getMessage());
    $msg = (string)$e->getCode() === '45000' && preg_match('/\b1644\b\s*(.+)$/s', $e->getMessage(), $m) ? trim($m[1]) : $t('banco', ['pt' => 'Não foi possível gravar agora.', 'en' => 'It could not be saved now.', 'es' => 'No fue posible grabar ahora.']);
    $responder(['ok' => false, 'erro' => $msg], 422);
} catch (Throwable $e) {
    error_log('[api plano_semana] ' . $e->getMessage());
    $responder(['ok' => false, 'erro' => $t('falha', ['pt' => 'Não foi possível montar o plano agora. Tente de novo em instantes.', 'en' => 'The plan could not be built now. Try again in a moment.', 'es' => 'No fue posible armar el plan ahora. Intente de nuevo en instantes.'])], 500);
}
