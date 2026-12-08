<?php
declare(strict_types=1);
/*
 * Relacionamentos de requisitos legais (08/12/2026) — classes/RequisitoRelacionamentos.php.
 * GET acao=qtd&pares=chave:leg:unid,...   → {ok, qtd:{chave:n}} — a seta do grid de Requisitos legais só aparece com n > 0
 * GET leg=&unid=                          → {ok, dados:{codigo, unidade, assunto, secoes:[{chave, rotulo, icone, itens:[...]}]}}
 * Permissão Visualizar de REQUISITOS_LEGAIS. Só leitura.
 */
require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__, 2) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/RequisitoRelacionamentos.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store');
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('requisito.assoc.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => $x('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired.', 'Su sesión expiró.')], 401);
try {
    $pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!UsuarioSessao::atualizar($pdo, $_SESSION)) $json(['ok' => false, 'message' => $x('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired.', 'Su sesión expiró.')], 401);
    if (empty(PermissaoTransacao::obter('REQUISITOS_LEGAIS')['pode_visualizar'])) $json(['ok' => false, 'message' => $x('sem_permissao', 'Sem permissão em Requisitos legais.', 'No permission in Legal requirements.', 'Sin permiso en Requisitos legales.')], 403);
    session_write_close();
    if ((string)($_GET['acao'] ?? '') === 'qtd') {
        $pares = [];
        foreach (array_slice(explode(',', (string)($_GET['pares'] ?? '')), 0, 200) as $p) if (preg_match('/^(\d+):(\d+):(\d+)$/', trim($p), $m)) $pares[$m[1]] = [(int)$m[2], (int)$m[3]];
        $json(['ok' => true, 'qtd' => (object)RequisitoRelacionamentos::contar($pdo, $pares)]);
    }
    // 08/12/2026: análises de IA com sugestões esperando decisão, por lei (ícone de estrelas na linha de Requisitos legais)
    if ((string)($_GET['acao'] ?? '') === 'ia') {
        $legs = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_GET['legs'] ?? ''))), static fn($v) => $v > 0)));
        $out = [];
        if ($legs) { try { $in = implode(',', array_slice($legs, 0, 200)); foreach ($pdo->query("SELECT codrequisitolegal, SUM(UPPER(status) = 'SUGERIDO'), MAX(CASE WHEN UPPER(status) = 'SUGERIDO' THEN codsolicitacao END) FROM vw_ml_potenciais_grid WHERE codrequisitolegal IN ($in) GROUP BY codrequisitolegal")->fetchAll(PDO::FETCH_NUM) as $r) if ((int)$r[1] > 0) $out[(string)(int)$r[0]] = ['pend' => (int)$r[1], 'sol' => (int)$r[2]]; } catch (Throwable $e) { error_log('[requisito_associacoes ia] ' . $e->getMessage()); } }
        $json(['ok' => true, 'ia' => (object)$out]);
    }
    $leg = (int)($_GET['leg'] ?? 0); $unid = (int)($_GET['unid'] ?? -1);
    if ($leg < 1 || $unid < 0) $json(['ok' => false, 'message' => $x('invalido', 'Requisito inválido.', 'Invalid requirement.', 'Requisito inválido.')], 400);
    $json(['ok' => true, 'dados' => RequisitoRelacionamentos::dados($pdo, $leg, $unid)]);
} catch (Throwable $e) {
    error_log('[requisito_associacoes] ' . $e->getMessage());
    $json(['ok' => false, 'message' => $x('erro', 'Não foi possível carregar os relacionamentos.', 'Could not load the relationships.', 'No fue posible cargar las relaciones.')], 500);
}
