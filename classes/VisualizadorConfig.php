<?php
declare(strict_types=1);

/*
 * Configuração do visualizador por empresa (migração 438): tabela visualizador_config no banco da empresa,
 * lida pela view vw_visualizador_config e gravada por sp_visualizador_config_salvar (com histórico).
 * Entrega 1: NOVO_VISUALIZADOR = '1' faz os PDFs do GED (e os documentos convertidos para PDF) abrirem no visualizador
 * único (principal/visualizador.php); '0' ou sem a migração = visualizador atual (principal/visualizador_arquivo.php).
 */
final class VisualizadorConfig
{
    public const NOVO_VISUALIZADOR = 'NOVO_VISUALIZADOR';

    /** Valor da chave (null se não existir ou a empresa ainda não tiver a migração 438). */
    public static function valor(PDO $tenant, string $chave): ?string
    {
        try {
            $q = $tenant->prepare('SELECT valor FROM vw_visualizador_config WHERE chave = ?');
            $q->execute([$chave]);
            $v = $q->fetchColumn();
            $q->closeCursor();
            return $v === false ? null : (string)$v;
        } catch (Throwable) {
            return null;
        }
    }

    public static function novoLigado(PDO $tenant): bool
    {
        return self::valor($tenant, self::NOVO_VISUALIZADOR) === '1';
    }

    public static function salvar(PDO $tenant, string $chave, ?string $valor, int $usuario, string $origem): void
    {
        $q = $tenant->prepare('CALL sp_visualizador_config_salvar(?,?,?,?)');
        $q->execute([$chave, $valor, $usuario, $origem]);
        $q->closeCursor();
    }
}
