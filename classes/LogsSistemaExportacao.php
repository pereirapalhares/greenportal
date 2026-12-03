<?php
declare(strict_types=1);

/**
 * Logs do sistema (principal/administracao_logs.php): consulta da tela e planilha da fila.
 * 03/12/2026: o Excel sai pelo serviço (GreenPortal-ExportWorker) no lugar do CSV da tela, igual ao que a tela mostra:
 * mesmas colunas, títulos no idioma de quem pediu, nome do usuário e "Quando" como na tela; mesmos filtros (aba, período,
 * usuário, texto). O CSV enviado por e-mail (logs-email-worker) continua como está.
 */
require_once __DIR__ . '/IdiomaService.php';

final class LogsSistemaExportacao
{
    public const TRANSACAO = 'administracao_logs';

    /** Colunas da tela (campo da view => título). */
    public static function colunas(string $aba, ?string $idioma = null): array
    {
        $i = $idioma ?? IdiomaService::idioma();
        $L = static fn(string $pt, string $en, string $es): string => ['pt' => $pt, 'en' => $en, 'es' => $es][$i] ?? $pt;
        return $aba === 'acoes'
            ? ['DATA_EVENTO' => $L('Quando', 'When', 'Cuándo'), 'NOME_USUARIO' => $L('Usuário', 'User', 'Usuario'), 'TRANSACAO' => $L('Tela', 'Screen', 'Pantalla'), 'ACAO' => $L('Ação', 'Action', 'Acción'), 'ENTIDADE' => $L('Objeto', 'Object', 'Objeto'), 'REGISTRO' => $L('Registro', 'Record', 'Registro'), 'RESULTADO' => $L('Resultado', 'Result', 'Resultado')]
            : ['DATA_EVENTO' => $L('Quando', 'When', 'Cuándo'), 'NOME_USUARIO' => $L('Usuário', 'User', 'Usuario'), 'TABELA' => $L('Tabela', 'Table', 'Tabla'), 'REGISTRO_ID' => $L('Registro', 'Record', 'Registro'), 'OPERACAO' => $L('Operação', 'Operation', 'Operación'), 'CAMPO' => $L('Campo', 'Field', 'Campo'), 'VALOR_ANTERIOR' => $L('Antes', 'Before', 'Antes'), 'VALOR_NOVO' => $L('Depois', 'After', 'Después'), 'ORIGEM' => $L('Origem', 'Source', 'Origen')];
    }

    /** "Quando" como na tela. */
    public static function quando(string $v, ?string $idioma = null): string
    {
        $t = strtotime($v);
        return $t ? date(($idioma ?? IdiomaService::idioma()) === 'en' ? 'm/d/Y H:i:s' : 'd/m/Y H:i:s', $t) : $v;
    }

    /** Mesma consulta da tela. @param array{aba:string,de:string,ate:string,usuario:int,texto:string} $f */
    public static function consultar(PDO $pdo, array $f, int $limite): array
    {
        $view = $f['aba'] === 'acoes' ? 'vw_logs_acoes' : 'vw_logs_alteracoes';
        $cols = $pdo->query('SELECT * FROM `' . $view . '` LIMIT 0');
        $nomes = []; for ($i = 0; $i < $cols->columnCount(); $i++) $nomes[] = (string)($cols->getColumnMeta($i)['name'] ?? '');
        $colUsu = current(array_filter($nomes, static fn($c) => in_array(strtolower($c), ['codusuario', 'usuario', 'cod_usuario'], true))) ?: null;
        $colTexto = array_values(array_filter($nomes, static fn($c) => in_array(strtolower($c), ['transacao', 'acao', 'entidade', 'registro', 'resultado', 'tabela', 'campo', 'operacao', 'registro_id', 'origem', 'valor_anterior', 'valor_novo', 'detalhes'], true)));
        $sql = 'SELECT * FROM `' . $view . '` WHERE `DATA_EVENTO` >= ? AND `DATA_EVENTO` < DATE_ADD(?, INTERVAL 1 DAY)';
        $par = [$f['de'], $f['ate']];
        if ($f['usuario'] > 0 && $colUsu) { $sql .= ' AND `' . $colUsu . '` = ?'; $par[] = $f['usuario']; }
        if ($f['texto'] !== '' && $colTexto) { $sql .= ' AND (' . implode(' OR ', array_map(static fn($c) => '`' . $c . '` LIKE ?', $colTexto)) . ')'; foreach ($colTexto as $_) $par[] = '%' . $f['texto'] . '%'; }
        $sql .= ' ORDER BY `DATA_EVENTO` DESC LIMIT ' . max(1, $limite);
        $s = $pdo->prepare($sql); $s->execute($par); $linhas = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        return $linhas;
    }

    public static function titulo(array $job): string
    {
        $f = self::filtros($job);
        $L = static fn(string $pt, string $en, string $es): string => ['pt' => $pt, 'en' => $en, 'es' => $es][IdiomaService::idioma()] ?? $pt;
        return $L('Logs do sistema', 'System logs', 'Registros del sistema') . ' — ' . ($f['aba'] === 'acoes' ? $L('Ações', 'Actions', 'Acciones') : $L('Alterações de dados', 'Data changes', 'Cambios de datos'));
    }

    /** @return list<array<string,string>> linhas já rotuladas para createProfessionalXlsx. */
    public static function linhas(PDO $pdo, array $job): array
    {
        $f = self::filtros($job);
        $mostrar = self::colunas($f['aba']);
        $out = [];
        foreach (self::consultar($pdo, $f, 100000) as $l) {
            $m = array_change_key_case($l, CASE_UPPER); $linha = [];
            foreach ($mostrar as $c => $r) { $v = is_scalar($m[$c] ?? null) ? (string)$m[$c] : ''; $linha[$r] = $c === 'DATA_EVENTO' ? self::quando($v) : $v; }
            $out[] = $linha;
        }
        return $out ?: [[ExportacaoTextos::t('informacao') => ExportacaoTextos::t('nenhum')]];
    }

    /** @return array{aba:string,de:string,ate:string,usuario:int,texto:string} */
    private static function filtros(array $job): array
    {
        $d = json_decode((string)($job['filtros'] ?? '{}'), true);
        $d = is_array($d) ? $d : [];
        $data = static fn($v, string $p): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : $p;
        return ['aba' => (string)($d['aba'] ?? '') === 'alteracoes' ? 'alteracoes' : 'acoes', 'de' => $data($d['de'] ?? '', date('Y-m-d', strtotime('-7 days'))),
            'ate' => $data($d['ate'] ?? '', date('Y-m-d')), 'usuario' => (int)($d['usuario'] ?? 0), 'texto' => mb_substr(trim((string)($d['texto'] ?? '')), 0, 100)];
    }
}
