<?php
declare(strict_types=1);

/**
 * Planilha do Painel de Homologação (transação homologacaofornecedores_painel).
 * Executada SOMENTE pelo GreenPortal-ExportWorker (Agendador do Windows) via classes/ExportacaoGridWorker.php.
 * O pedido (exportacoes_grid.filtros) traz os filtros da tela, a consulta escolhida, o idioma e se o solicitante é
 * usuário do fornecedor; os dados vêm de sp_fo_painel_itens com o código do solicitante (mesmo escopo da tela) e
 * as regras de consulta/cores são as de classes/HomologacaoPainelConsultas.php (as mesmas da tela).
 */
final class HomologacaoPainelExportacao
{
    /** @return list<array<string,mixed>> linhas já rotuladas para createProfessionalXlsx */
    public static function linhas(PDO $pdo, array $job): array
    {
        $pedido = json_decode((string)($job['filtros'] ?? '{}'), true);
        $pedido = is_array($pedido) ? $pedido : [];
        $f = is_array($pedido['filtros'] ?? null) ? $pedido['filtros'] : [];
        $inteiro = static fn($v): ?int => ($n = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false ? null : (int)$n;
        $externo = (int)($pedido['externo'] ?? 0) === 1;
        // Migração 316: modo de acesso do solicitante (0 tudo, 1 externo, 2 interno restrito por unidade); pedidos antigos só têm "externo".
        $modo = isset($pedido['modo']) && in_array((int)$pedido['modo'], [0, 1, 2], true) ? (int)$pedido['modo'] : ($externo ? 1 : 0);
        $filtros = [
            'unidade' => $inteiro($f['unidade'] ?? null),
            'tipo' => $externo ? null : $inteiro($f['tipo'] ?? null),
            'busca' => mb_substr(trim((string)($f['busca'] ?? '')), 0, 100),
            'responsavel' => in_array((string)($f['responsavel'] ?? ''), ['EU', 'SEM'], true) ? (string)$f['responsavel'] : '',
            'vencimento' => in_array((string)($f['vencimento'] ?? ''), ['VENCIDOS', '30', '90'], true) ? (string)$f['vencimento'] : '',
        ];
        $consulta = preg_match('/^[a-z0-9:]{1,40}$/', (string)($pedido['consulta'] ?? '')) ? (string)$pedido['consulta'] : 'todos';
        $idioma = in_array((string)($pedido['idioma'] ?? 'pt'), ['pt', 'en', 'es'], true) ? (string)$pedido['idioma'] : 'pt';
        $t = static fn(string $chave, array $padrao): string => (string)($padrao[$idioma] ?? $padrao['pt'] ?? '');
        $usuario = (int)($job['codusuario'] ?? 0);
        if ($usuario <= 0) throw new RuntimeException('Pedido sem usuário.');

        require __DIR__ . '/HomologacaoPainelConsultas.php';

        $s = $pdo->prepare('CALL sp_fo_painel_itens(?, ?, ?, ?, ?, ?, ?, ?)');
        $s->execute([$usuario, $modo, $filtros['unidade'], $filtros['tipo'], $filtros['busca'], $filtros['responsavel'], $filtros['vencimento'], null]);
        $conjuntos = [];
        do { try { $conjuntos[] = $s->fetchAll(PDO::FETCH_ASSOC); } catch (PDOException) { } } while ($s->nextRowset());
        $s->closeCursor();
        $lista = $conjuntos[0] ?? [];
        $forn = $conjuntos[1][0] ?? ['ATIVOS' => 0, 'DESATIVADOS' => 0];

        $res = $resumir($lista, $forn);
        [$c, $sel] = $aplicarConsulta($marcarOutras($lista, $res['unidadesPrincipais']), $consulta);
        if (!$c['fn']) [$c, $sel] = $aplicarConsulta($lista, 'todos');
        $ordenar($sel);

        // 03/12/2026: Excel igual à tela — as mesmas linhas da lista ($linhaSaida), com o filtro por coluna, a busca do grid e a ordem
        // escolhidos na tela (mesmas regras de principal/homologacaofornecedores_painel.php, ação 'dados'), e só as colunas da tela,
        // na ordem e com os títulos da janela (Unidade, Fornecedor, Item, Situação, Validade, Dias, Responsável).
        $grid = is_array($pedido['grid'] ?? null) ? $pedido['grid'] : [];
        $colunasGrid = ['unidade', 'fornecedor', 'item', 'situacao', 'validade', 'dias', 'responsavel'];
        $padrao = ['unidade' => ['Unidade', 'Unit', 'Unidad'], 'fornecedor' => ['Fornecedor', 'Supplier', 'Proveedor'], 'item' => ['Item', 'Item', 'Ítem'], 'situacao' => ['Situação', 'Status', 'Situación'],
            'validade' => ['Validade', 'Expiry', 'Validez'], 'dias' => ['Dias', 'Days', 'Días'], 'responsavel' => ['Responsável (empresa / fornecedor)', 'Responsible (company / supplier)', 'Responsable (empresa / proveedor)']];
        $ix = ['pt' => 0, 'en' => 1, 'es' => 2][$idioma] ?? 0;
        $titulos = [];
        foreach ((array)($grid['rotulos'] ?? []) as $r) { $c = (string)($r['campo'] ?? ''); if (in_array($c, $colunasGrid, true) && !isset($titulos[$c])) $titulos[$c] = trim((string)($r['rotulo'] ?? '')) ?: $padrao[$c][$ix]; }
        if (!$titulos) foreach ($colunasGrid as $c) $titulos[$c] = $padrao[$c][$ix];
        $linhas = array_map($linhaSaida, $sel);
        $semAcento = static fn(string $v): string => mb_strtolower(strtr($v, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','Á'=>'a','À'=>'a','Â'=>'a','Ã'=>'a','É'=>'e','Ê'=>'e','Í'=>'i','Ó'=>'o','Ô'=>'o','Õ'=>'o','Ú'=>'u','Ç'=>'c']));
        $valorColuna = static fn(array $l, string $c): string => $c === 'item' ? $l['item'] . ' ' . $l['categoria'] : (string)$l[$c];
        $buscaGrid = $semAcento(mb_substr(trim((string)($grid['busca_grid'] ?? '')), 0, 100));
        if ($buscaGrid !== '') $linhas = array_values(array_filter($linhas, static function (array $l) use ($buscaGrid, $semAcento, $colunasGrid, $valorColuna): bool {
            foreach ($colunasGrid as $c) if (str_contains($semAcento($valorColuna($l, $c)), $buscaGrid)) return true;
            return false;
        }));
        $filtroColunas = is_array($grid['colunas'] ?? null) ? array_intersect_key(array_filter(array_map(static fn($v) => is_scalar($v) ? trim((string)$v) : '', $grid['colunas']), 'strlen'), array_flip($colunasGrid)) : [];
        if ($filtroColunas) $linhas = array_values(array_filter($linhas, static function (array $l) use ($filtroColunas, $semAcento, $valorColuna): bool {
            foreach ($filtroColunas as $c => $v) if (!str_contains($semAcento($valorColuna($l, $c)), $semAcento((string)$v))) return false;
            return true;
        }));
        $ordemCol = in_array((string)($grid['ordem_col'] ?? ''), $colunasGrid, true) ? (string)$grid['ordem_col'] : '';
        if ($ordemCol !== '') {
            $dir = (string)($grid['ordem_dir'] ?? '') === 'desc' ? -1 : 1;
            $chave = static fn(array $l) => match ($ordemCol) {
                'dias' => $l['dias'] === '' ? PHP_INT_MAX : (int)$l['dias'],
                'validade' => preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $l['validade'], $m) ? "$m[3]$m[2]$m[1]" : '99999999',
                default => $semAcento($valorColuna($l, $ordemCol)),
            };
            usort($linhas, static fn($a, $b) => (is_int($chave($a)) ? $chave($a) <=> $chave($b) : strnatcmp((string)$chave($a), (string)$chave($b))) * $dir);
        }
        $saida = [];
        foreach ($linhas as $l) {
            $o = [];
            // a tela mostra o tipo do item (categoria) embaixo do item
            foreach ($titulos as $c => $titulo) $o[$titulo] = $c === 'item' ? trim($l['item'] . ($l['categoria'] !== '' ? ' (' . $l['categoria'] . ')' : '')) : (string)$l[$c];
            $saida[] = $o;
        }
        return $saida ?: [['Informação' => 'Nenhum item encontrado para os filtros e a consulta escolhidos.']];
    }
}
