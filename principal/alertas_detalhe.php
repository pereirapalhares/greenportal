<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
// Detalhes de um alerta do usuário logado (ícone de informação do sino, assets/js/alertas.js; classes/AlertaDetalhe.php)
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'UsuarioSessao.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'AlertaDetalhe.php';
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE); exit; }
$config = [];
foreach (file(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) { if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue; [$key, $value] = explode('=', $line, 2); if (!isset($config[trim($key)])) $config[trim($key)] = trim(trim($value), "\"'"); }
$pdo = new PDO('mysql:host=' . ($config['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($config['GPT_DB_PORT'] ?? '3306') . ';dbname=' . $_SESSION['tenant']['banco_dados'] . ';charset=utf8mb4', $config['GPT_DB_USERNAME'] ?? '', $config['GPT_DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) { http_response_code(401); echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE); exit; }
session_write_close();
$usuario = $_SESSION['usuario'] ?? [];
$nome = trim((string)($usuario['nome'] ?? $usuario['login'] ?? $usuario['userid'] ?? ''));
try {
    $servico = new AlertaDetalhe($pdo, (int)($usuario['codusuario'] ?? 0), $nome, (string)($_SESSION['idioma'] ?? 'pt'));
    // ?situacao=1: só a situação e o percentual da operação (link "Ver status" do alerta)
    $d = !empty($_GET['situacao']) ? $servico->situacao((int)($_GET['codalerta'] ?? 0)) : $servico->detalhar((int)($_GET['codalerta'] ?? 0));
    if (!$d) { http_response_code(404); echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[alertas_detalhe] ' . $e->getMessage());
    http_response_code(500); echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
}
