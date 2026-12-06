<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/TenantContext.php';
require_once __DIR__ . '/GedStorageService.php';
require_once __DIR__ . '/VisualizadorConfig.php';

/*
 * Migração 443 (visualizador único, entrega 7): o PDF da norma (texto íntegro da legislação) passa a abrir no visualizador único
 * (principal/visualizador.php, tipo do GED "legislacao") quando a empresa usa o visualizador novo (NOVO_VISUALIZADOR = 1).
 * As telas continuam chamando visualizador_pdf.php, legislacao_pdf.php e visualizadopdf.php; quando o pedido é a abertura da
 * página (navegação ou iframe), esses endereços redirecionam para o visualizador único. Pedidos por fetch (o visualizador
 * antigo, fora do portal) continuam recebendo o PDF como antes.
 */
final class LegislacaoVisualizador
{
    /** O pedido é a abertura de uma página (navegação, iframe) e não um fetch/XHR? */
    public static function navegacao(): bool
    {
        $destino = strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
        if ($destino !== '') return in_array($destino, ['document', 'iframe', 'frame', 'embed', 'object'], true);
        return !isset($_SERVER['HTTP_X_FILA']) && stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') !== false;
    }

    /** Endereço do visualizador único para a norma (relativo a principal/), ou null (sem a empresa no visualizador novo, sem a legislação ou sem o PDF). */
    public static function url(string $codigo): ?string
    {
        $codigo = trim($codigo);
        if (!preg_match('/^[A-Za-z0-9_-]{1,60}$/', $codigo) || empty($_SESSION['tenant']['banco_dados'])) return null;
        try {
            $env = GreenPortalDatabase::env();
            $pdo = TenantContext::connect($env, $_SESSION);
            if (!VisualizadorConfig::novoLigado($pdo)) return null;
            require_once __DIR__ . '/GedTipos.php';
            $r = GreenPortalDatabase::call(GedTipos::bancoLegislacao($env), 'CALL sp_crud_select(:t,:f,NULL,50,0)', ['t' => 'legislacao', 'f' => json_encode(['CODIGO' => $codigo])]);
            // o sp_crud_select do banco da legislação compara texto com LIKE: a igualdade exata é conferida aqui
            $lei = null;
            foreach ($r as $l) if (strcasecmp(trim((string)($l['CODIGO'] ?? $l['codigo'] ?? '')), $codigo) === 0) { $lei = $l; break; }
            $id = (int)($lei['CODLEGISLACAO'] ?? $lei['codlegislacao'] ?? 0);
            if ($id < 1) return null;
            $arquivo = (new GedStorageService($pdo, $env, $_SESSION))->resolve('legislacao', $id, GedStorageService::arquivoLegislacao($codigo));
            if ($arquivo === null) return null;
            $u = 'api/gestao_arquivos.php?' . http_build_query(['tipo' => 'legislacao', 'valor' => $id, 'arquivo' => basename($arquivo), 'action' => 'visualizar']);
            return 'visualizador.php?' . http_build_query(['u' => $u]);
        } catch (Throwable $e) {
            error_log('LegislacaoVisualizador: ' . $e->getMessage());
            return null;
        }
    }

    /** Se for a abertura da página e a empresa usar o visualizador novo, redireciona e encerra. */
    public static function redirecionar(string $codigo, bool $sempre = false): void
    {
        if (!$sempre && !self::navegacao()) return;
        $url = self::url($codigo);
        if ($url === null) return;
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Location: ' . $url, true, 302);
        exit;
    }
}
