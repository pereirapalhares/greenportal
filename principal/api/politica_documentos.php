<?php
declare(strict_types=1);
/*
 * API da Política de documentos (migração 447) — aba "Política de documentos" de Configurações › Visualizador.
 * Só ADMINISTRADOR e ADM DA EMPRESA (perfil da sessão) leem e gravam.
 * GET  action=dados                     → regras, tipos de controle, usuários ativos internos, últimas aplicações da política
 * POST action=salvar  (JSON) regra      → sp_doc_politica_salvar (uma regra por tipo de controle; 0 = padrão)
 * POST action=excluir (JSON) tipo       → sp_doc_politica_excluir
 * POST exige o token da tela (X-CSRF-Token). Tudo vai para a auditoria (POLITICA_DOCUMENTOS). Nenhum e-mail é enviado.
 */
require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/DocumentoPolitica.php';
require_once dirname(__DIR__, 2) . '/classes/AuditService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('api.politica_documentos.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => $t('sessao', 'Sua sessão expirou. Entre novamente no portal.', 'Your session has expired. Please sign in again.', 'Su sesión expiró. Vuelva a entrar al portal.')], 401);
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$corpo = $metodo === 'POST' ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
$acao = strtolower((string)($corpo['action'] ?? $_GET['action'] ?? 'dados'));
if ($metodo === 'POST' && !hash_equals((string)($_SESSION['politica_documentos_csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')))
    $json(['ok' => false, 'message' => $t('token', 'Token de segurança inválido. Abra a tela de novo.', 'Invalid security token. Open the screen again.', 'Token de seguridad inválido. Abra la pantalla de nuevo.')], 419);
$admin = VisualizadorAssinatura::administrador();
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$nome = (string)($_SESSION['usuario']['nome'] ?? '');
$banco = (string)$_SESSION['tenant']['banco_dados'];
session_write_close();
if (!$admin) $json(['ok' => false, 'message' => $t('so_admin', 'Só ADMINISTRADOR e ADM DA EMPRESA configuram a política de documentos.', 'Only ADMINISTRATOR and COMPANY ADMIN configure the document policy.', 'Solo ADMINISTRADOR y ADM DE LA EMPRESA configuran la política de documentos.')], 403);
try { $pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION); }
catch (Throwable $e) { error_log('politica_documentos: ' . $e->getMessage()); $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500); }
if (!DocumentoPolitica::disponivel($pdo)) $json(['ok' => false, 'message' => $t('sem_migracao', 'A política de documentos ainda não foi instalada nesta empresa (migração 447).', 'The document policy is not installed in this company yet (migration 447).', 'La política de documentos aún no fue instalada en esta empresa (migración 447).')], 409);
$audit = static function (string $a, string $id, array $det) use ($pdo): void { try { AuditService::record($pdo, 'POLITICA_DOCUMENTOS', $a, 'SUCESSO', 'POLITICA', $id, $det); } catch (Throwable) {} };
$call = static function (string $sql, array $p) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); while ($s->nextRowset()) {} $s->closeCursor(); return $r; };

try {
    if ($acao === 'dados') {
        $tipos = [];
        try {
            foreach (GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,NULL,NULL,1000,0)', ['t' => 'ml_tipos_controle']) as $r) {
                $r = array_change_key_case($r, CASE_UPPER);
                $tipos[] = ['cod' => (int)$r['CODTIPOCONTROLE'], 'nome' => (string)($r['DSCTIPOCONTROLE'] ?? ''), 'ativo' => (int)($r['ATIVO'] ?? 1) === 1];
            }
        } catch (Throwable) {}
        usort($tipos, static fn($a, $b) => strcasecmp($a['nome'], $b['nome']));
        $usuarios = array_values(array_map(static fn($u) => ['codusuario' => $u['codusuario'], 'nome' => $u['nome']], (new VisualizadorAssinatura($pdo, $banco))->usuarios()));
        $aplic = [];
        try {
            $rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,NULL,NULL,1000,0)', ['t' => 'vw_doc_politica_aplicacao']);
            usort($rows, static fn($a, $b) => (int)$b['codaplicacao'] <=> (int)$a['codaplicacao']);
            foreach (array_slice($rows, 0, 60) as $a) {
                $doc = (int)$a['coddocumento'] > 0 ? DocumentoPolitica::documento($pdo, (int)$a['coddocumento']) : null;
                $aplic[] = ['quando' => $a['criado_em'], 'acao' => $a['acao'], 'documento' => $doc ? trim((string)($doc['CODIGO'] ?? '') . ' ' . (string)($doc['TITULO'] ?? '')) : '',
                    'resultado' => json_decode((string)($a['resultado'] ?? ''), true)];
            }
        } catch (Throwable) {}
        $json(['ok' => true, 'regras' => array_values(DocumentoPolitica::regras($pdo)), 'tipos' => $tipos, 'usuarios' => $usuarios, 'aplicacoes' => $aplic]);
    }
    if ($acao === 'salvar') {
        $r = (array)($corpo['regra'] ?? []);
        $tipo = max(0, (int)($r['codtipocontrole'] ?? 0));
        $classe = strtoupper((string)($r['classificacao'] ?? 'INTERNA'));
        if (!in_array($classe, DocumentoPolitica::CLASSES, true)) $json(['ok' => false, 'message' => $t('classe', 'Classificação inválida.', 'Invalid classification.', 'Clasificación inválida.')], 422);
        $sigs = [];
        foreach (array_slice((array)($r['signatarios'] ?? []), 0, VisualizadorAssinatura::MAX_SIGNATARIOS) as $s) {
            $origem = strtoupper((string)($s['origem'] ?? ''));
            $papel = strtoupper((string)($s['papel'] ?? 'APROVOU'));
            if (!in_array($origem, DocumentoPolitica::ORIGENS, true) || !in_array($papel, VisualizadorAssinatura::PAPEIS, true)) $json(['ok' => false, 'message' => $t('signatario', 'Signatário inválido.', 'Invalid signer.', 'Firmante inválido.')], 422);
            $item = ['origem' => $origem, 'papel' => $papel];
            if ($origem === 'USUARIO') { $item['codusuario'] = (int)($s['codusuario'] ?? 0); if ($item['codusuario'] < 1) $json(['ok' => false, 'message' => $t('pessoa', 'Escolha a pessoa do signatário.', 'Choose the signer person.', 'Elija la persona del firmante.')], 422); }
            $sigs[] = $item;
        }
        $nova = !empty($r['nova_versao']) ? 1 : 0; $rev = !empty($r['revisao']) ? 1 : 0;
        if (($nova || $rev) && !$sigs) $json(['ok' => false, 'message' => $t('sem_sigs', 'Com assinatura obrigatória, informe ao menos um signatário.', 'With mandatory signature, add at least one signer.', 'Con firma obligatoria, informe al menos un firmante.')], 422);
        $num = static fn($v, int $min, int $max): ?int => ($v === null || $v === '') ? null : max($min, min($max, (int)$v));
        $sigilosa = DocumentoPolitica::sigilosa($classe);
        $linha = $call('CALL sp_doc_politica_salvar(?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$tipo, !empty($r['ativo']) ? 1 : 0, $classe, $nova, $rev,
            $num($r['dias_antes'] ?? null, 0, 365), $num($r['meses_validade'] ?? null, 1, 120), json_encode($sigs, JSON_UNESCAPED_UNICODE),
            strtoupper((string)($r['modo'] ?? '')) === 'PARALELO' ? 'PARALELO' : 'SEQUENCIAL', $num($r['prazo_dias'] ?? null, 1, 365),
            $sigilosa || !empty($r['exige_leitura']) ? 1 : 0, json_encode((object)($r['gatilhos'] ?? []), JSON_UNESCAPED_UNICODE), $usuario, mb_substr($nome, 0, 150)])[0] ?? null;
        DocumentoPolitica::limparCache();
        $audit('SALVAR', (string)$tipo, ['classificacao' => $classe, 'nova_versao' => $nova, 'revisao' => $rev, 'signatarios' => $sigs]);
        $json(['ok' => true, 'regra' => $linha, 'message' => $t('salvo', 'Regra salva.', 'Rule saved.', 'Regla guardada.')]);
    }
    if ($acao === 'excluir') {
        $tipo = max(0, (int)($corpo['codtipocontrole'] ?? 0));
        $n = (int)($call('CALL sp_doc_politica_excluir(?)', [$tipo])[0]['excluidos'] ?? 0);
        $audit('EXCLUIR', (string)$tipo, ['excluidos' => $n]);
        $json(['ok' => true, 'excluidos' => $n, 'message' => $t('excluida', 'Regra excluída.', 'Rule deleted.', 'Regla eliminada.')]);
    }
    $json(['ok' => false, 'message' => $t('acao', 'Ação inválida.', 'Invalid action.', 'Acción inválida.')], 400);
} catch (Throwable $e) {
    error_log('politica_documentos ' . $acao . ': ' . $e->getMessage());
    $json(['ok' => false, 'message' => $t('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.')], 500);
}
