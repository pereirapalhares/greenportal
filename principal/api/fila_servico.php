<?php
declare(strict_types=1);

/*
 * Acompanhamento dos pedidos da fila de serviços (classes/FilaServico.php — 05/12/2026): relatórios em PDF gerados pelo
 * serviço da trilha 1 (Dompdf fora da requisição). Só o dono do pedido (mesma empresa e mesmo usuário da sessão) consulta
 * e recebe o arquivo.
 *   ?acao=estado&tipo=pdf_html&id=…   {ok, status, pronto, na_frente, erro}
 *   ?acao=baixar&tipo=pdf_html&id=…   o PDF (inline, ou anexo quando o pedido foi "baixar")
 */

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$json = static function (array $d, int $codigo = 200): never { http_response_code($codigo); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok' => false, 'message' => 'Sessão expirada.'], 401);
session_write_close();

require_once dirname(__DIR__, 2) . '/classes/FilaServico.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';

$tipo = (string)($_GET['tipo'] ?? '');
$id = (string)($_GET['id'] ?? '');
if ($tipo !== 'pdf_html') $json(['ok' => false, 'message' => 'Pedido inválido.'], 400);
$p = FilaServico::estado($id, $tipo);
if ($p === null) $json(['ok' => false, 'message' => IdiomaService::t('comum.fila.nao_encontrado', ['pt' => 'Pedido não encontrado (pode ter expirado). Gere de novo.', 'en' => 'Request not found (it may have expired). Generate it again.', 'es' => 'Pedido no encontrado (puede haber expirado). Genérelo de nuevo.'])], 404);

if (($_GET['acao'] ?? '') === 'baixar') {
    if (!$p['pronto']) $json(['ok' => false, 'message' => 'O arquivo ainda não está pronto.'], 409);
    $nome = (string)($p['extra']['nome'] ?? 'relatorio.pdf');
    $arq = (string)$p['saida'];
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (!empty($p['extra']['baixar']) ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $nome) . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
    header('Content-Length: ' . filesize($arq));
    header('X-Content-Type-Options: nosniff');
    readfile($arq);
    exit;
}
$json(['ok' => true, 'status' => $p['status'], 'pronto' => $p['pronto'], 'na_frente' => (int)($p['na_frente'] ?? 0), 'erro' => $p['status'] === 'ERRO' ? (string)($p['erro'] ?? '') : null]);
