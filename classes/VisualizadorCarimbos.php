<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';

/*
 * Carimbos e marcas d'água do visualizador único (migração 440, entrega 3 — requisitos do visualizador v1.5: CAR-01 a 04, 06 a 08,
 * 12; MAG-01 a 05, 07, 08, 10). Cadastro em Configurações › Visualizador (principal/setup_visualizador.php).
 *   - Por empresa (codunidade NULL) ou por unidade; um item da unidade com o mesmo CÓDIGO de um da empresa prevalece sobre ele.
 *   - Restrição por tipo de documento do GED (tipos, CSV; vazio = todos) e, nos carimbos, por perfil (perfis, CSV; vazio = todos que
 *     podem comentar).
 *   - O carimbo aplicado é "congelado": título, cor, formato e os campos preenchidos (usuário, data, hora, empresa, unidade,
 *     documento, página e o campo digitado) ficam gravados no comentário (doc_comentarios, ferramenta CARIMBO) com a versão usada.
 *   - A marca d'água é desenhada por cima do documento na tela (aplicar_tela); nas cópias impressas/baixadas, na entrega 4.
 */
final class VisualizadorCarimbos
{
    public const CAMPOS = ['USUARIO', 'LOGIN', 'PERFIL', 'DATA', 'HORA', 'EMPRESA', 'UNIDADE', 'DOCUMENTO', 'PAGINA'];
    public const FORMATOS = ['RETANGULO', 'ARREDONDADO', 'CIRCULO'];
    public const POSICOES = ['CENTRO', 'MOSAICO', 'CABECALHO', 'RODAPE'];
    public const MODELOS = [
        ['APROVADO', 'Aprovado', 'APROVADO', 'APPROVED', 'APROBADO', '#2e7d32'],
        ['APROVADO_COM_COMENTARIOS', 'Aprovado com comentários', 'APROVADO COM COMENTÁRIOS', 'APPROVED WITH COMMENTS', 'APROBADO CON COMENTARIOS', '#f9a825'],
        ['REPROVADO', 'Reprovado', 'REPROVADO', 'REJECTED', 'RECHAZADO', '#c62828'],
        ['PARA_INFORMACAO', 'Para informação', 'PARA INFORMAÇÃO', 'FOR INFORMATION', 'PARA INFORMACIÓN', '#1565c0'],
        ['COPIA_CONTROLADA', 'Cópia controlada', 'CÓPIA CONTROLADA', 'CONTROLLED COPY', 'COPIA CONTROLADA', '#2e7d32'],
        ['COPIA_NAO_CONTROLADA', 'Cópia não controlada', 'CÓPIA NÃO CONTROLADA', 'UNCONTROLLED COPY', 'COPIA NO CONTROLADA', '#c62828'],
        ['RECEBIDO', 'Recebido', 'RECEBIDO', 'RECEIVED', 'RECIBIDO', '#455a64'],
        ['CANCELADO', 'Cancelado', 'CANCELADO', 'CANCELLED', 'CANCELADO', '#6d4c41'],
        ['OBSOLETO', 'Obsoleto', 'OBSOLETO', 'OBSOLETE', 'OBSOLETO', '#6d4c41'],
    ];

    private static function selecionar(PDO $pdo, string $view, array $filtros = [], int $limite = 2000): array
    {
        $f = [];
        foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
        return GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,:limite,0)', ['tabela' => $view, 'filtros' => $f ? json_encode($f) : null, 'limite' => $limite]);
    }

    private static function csv(?string $s): array
    {
        return array_values(array_filter(array_map(static fn($x) => strtolower(trim($x)), explode(',', (string)$s)), static fn($x) => $x !== ''));
    }

    /** Itens ativos que valem para o registro: da empresa e da unidade (a da unidade prevalece pelo código), do tipo informado. */
    private static function aplicaveis(array $rows, string $tipo, int $unidade, ?callable $filtro = null): array
    {
        $porCodigo = [];
        foreach ($rows as $r) {
            if ((int)$r['ativo'] !== 1) continue;
            $u = (int)($r['codunidade'] ?? 0);
            if ($u !== 0 && $u !== $unidade) continue;
            $tipos = self::csv($r['tipos'] ?? '');
            if ($tipos && !in_array(strtolower($tipo), $tipos, true)) continue;
            if ($filtro && !$filtro($r)) continue;
            $k = strtoupper((string)$r['codigo']);
            if (!isset($porCodigo[$k]) || ($u !== 0 && (int)($porCodigo[$k]['codunidade'] ?? 0) === 0)) $porCodigo[$k] = $r;
        }
        $out = array_values($porCodigo);
        usort($out, static fn($a, $b) => [(int)$a['ordem'], $a['nome']] <=> [(int)$b['ordem'], $b['nome']]);
        return $out;
    }

    public static function carimbos(PDO $pdo, string $tipo, int $unidade, string $perfil): array
    {
        $perfil = strtolower($perfil);
        return self::aplicaveis(self::selecionar($pdo, 'vw_doc_carimbos'), $tipo, $unidade, static function ($r) use ($perfil): bool {
            $perfis = self::csv($r['perfis'] ?? '');
            return !$perfis || $perfil === 'administrador' || in_array($perfil, $perfis, true);
        });
    }

    public static function marcas(PDO $pdo, string $tipo, int $unidade, string $onde = 'TELA'): array
    {
        $col = $onde === 'COPIAS' ? 'aplicar_copias' : 'aplicar_tela';
        return self::aplicaveis(self::selecionar($pdo, 'vw_doc_marcas_dagua'), $tipo, $unidade, static fn($r) => (int)$r[$col] === 1);
    }

    public static function texto(array $r, string $campo, string $idioma): string
    {
        $v = trim((string)($r[$campo . '_' . $idioma] ?? ''));
        return $v !== '' && strtolower($v) !== 'null' ? $v : (string)$r[$campo . '_pt'];
    }

    /** Dados do momento para os campos automáticos. $ctx: usuario, login, perfil, empresa, unidade, documento, pagina, idioma. */
    public static function valores(array $ctx): array
    {
        $agora = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
        $idioma = $ctx['idioma'] ?? 'pt';
        return [
            'USUARIO' => (string)($ctx['usuario'] ?? ''), 'LOGIN' => (string)($ctx['login'] ?? ''), 'PERFIL' => (string)($ctx['perfil'] ?? ''),
            'DATA' => $agora->format($idioma === 'en' ? 'm/d/Y' : 'd/m/Y'), 'HORA' => $agora->format('H:i'),
            'EMPRESA' => (string)($ctx['empresa'] ?? ''), 'UNIDADE' => (string)($ctx['unidade'] ?? ''),
            'DOCUMENTO' => (string)($ctx['documento'] ?? ''), 'PAGINA' => (string)($ctx['pagina'] ?? ''),
        ];
    }

    /** Texto da marca d'água com os campos trocados ({usuario}, {login}, {data}, {hora}, {empresa}, {unidade}, {documento}). */
    public static function textoMarca(array $m, array $ctx): string
    {
        $v = self::valores($ctx);
        $troca = [];
        foreach ($v as $k => $x) $troca['{' . strtolower($k) . '}'] = $x;
        return trim(strtr(self::texto($m, 'texto', $ctx['idioma'] ?? 'pt'), $troca));
    }

    /** Marcas prontas para a tela (texto já com os dados do usuário). */
    public static function marcasTela(PDO $pdo, string $tipo, int $unidade, array $ctx, string $onde = 'TELA'): array
    {
        return array_map(static fn($m) => ['codigo' => (string)$m['codigo'], 'texto' => self::textoMarca($m, $ctx), 'cor' => (string)$m['cor'],
            'opacidade' => (float)$m['opacidade'], 'tamanho' => (int)$m['tamanho'], 'rotacao' => (int)$m['rotacao'], 'posicao' => (string)$m['posicao']],
            self::marcas($pdo, $tipo, $unidade, $onde));
    }

    /** Lista para a barra do visualizador (o que o usuário pode aplicar neste registro). */
    public static function carimbosTela(PDO $pdo, string $tipo, int $unidade, string $perfil, string $idioma): array
    {
        return array_map(static fn($c) => ['codcarimbo' => (int)$c['codcarimbo'], 'nome' => (string)$c['nome'], 'titulo' => self::texto($c, 'titulo', $idioma),
            'cor' => (string)$c['cor'], 'formato' => (string)$c['formato'], 'campo_digitado' => (string)($c['campo_digitado'] ?? ''), 'obrigatorio' => (int)$c['digitado_obrigatorio'] === 1,
            'campos' => array_map('strtoupper', self::csv($c['campos']))],
            self::carimbos($pdo, $tipo, $unidade, $perfil));
    }

    /**
     * Conteúdo congelado de um carimbo aplicado agora (o servidor monta; o navegador só escolhe o carimbo e o lugar).
     * Devolve null se o carimbo não vale para este registro/perfil. Lança InvalidArgumentException('digitado') se faltar o campo digitado.
     */
    public static function congelar(PDO $pdo, int $cod, string $tipo, int $unidade, string $perfil, array $ctx, string $digitado): ?array
    {
        foreach (self::carimbos($pdo, $tipo, $unidade, $perfil) as $c) {
            if ((int)$c['codcarimbo'] !== $cod) continue;
            $digitado = mb_substr(trim($digitado), 0, 120);
            if ((int)$c['digitado_obrigatorio'] === 1 && trim((string)$c['campo_digitado']) !== '' && $digitado === '') throw new InvalidArgumentException('digitado');
            $v = self::valores($ctx);
            $linhas = [];
            foreach (self::csv($c['campos']) as $campo) { $campo = strtoupper($campo); if (isset($v[$campo]) && $v[$campo] !== '') $linhas[] = ['campo' => $campo, 'valor' => $v[$campo]]; }
            if (trim((string)$c['campo_digitado']) !== '' && $digitado !== '') $linhas[] = ['campo' => 'DIGITADO', 'rotulo' => (string)$c['campo_digitado'], 'valor' => $digitado];
            return ['cod' => (int)$c['codcarimbo'], 'versao' => (int)$c['versao'], 'codigo' => (string)$c['codigo'], 'titulo' => self::texto($c, 'titulo', $ctx['idioma'] ?? 'pt'),
                'cor' => (string)$c['cor'], 'formato' => (string)$c['formato'], 'linhas' => $linhas];
        }
        return null;
    }

    // ------------------------------------------------------------------ cadastro (Configurações › Visualizador)
    public static function listarCadastro(PDO $pdo, string $entidade): array
    {
        return self::selecionar($pdo, $entidade === 'MARCA' ? 'vw_doc_marcas_dagua' : 'vw_doc_carimbos', [], 1000);
    }

    public static function versoes(PDO $pdo, string $entidade, int $cod): array
    {
        $r = array_values(array_filter(self::selecionar($pdo, 'vw_doc_config_versoes', ['entidade' => $entidade, 'codigo_registro' => $cod], 200),
            static fn($x) => $x['entidade'] === $entidade && (int)$x['codigo_registro'] === $cod));
        usort($r, static fn($a, $b) => (int)$b['versao'] <=> (int)$a['versao']);
        return $r;
    }

    private static function cor(string $c, string $padrao): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : $padrao;
    }

    private static function lista(mixed $v, array $permitidos = []): string
    {
        $itens = is_array($v) ? $v : explode(',', (string)$v);
        $out = [];
        foreach ($itens as $x) {
            $x = trim((string)$x);
            if ($x === '' || !preg_match('/^[A-Za-z0-9_]{1,40}$/', $x)) continue;
            if ($permitidos && !in_array(strtoupper($x), $permitidos, true)) continue;
            $out[] = $permitidos ? strtoupper($x) : $x;
        }
        return implode(',', array_unique($out));
    }

    /** Valida e normaliza o cadastro vindo da tela. Lança InvalidArgumentException com o nome do campo inválido. */
    public static function normalizar(string $entidade, array $d): array
    {
        $codigo = strtoupper(trim((string)($d['codigo'] ?? '')));
        if (!preg_match('/^[A-Z0-9_]{2,40}$/', $codigo)) throw new InvalidArgumentException('codigo');
        $nome = mb_substr(trim((string)($d['nome'] ?? '')), 0, 120);
        if ($nome === '') throw new InvalidArgumentException('nome');
        $base = ['codunidade' => max(0, (int)($d['codunidade'] ?? 0)), 'codigo' => $codigo, 'nome' => $nome, 'tipos' => self::lista($d['tipos'] ?? ''),
            'ordem' => max(0, min(9999, (int)($d['ordem'] ?? 100))), 'ativo' => empty($d['ativo']) ? 0 : 1];
        if ($entidade === 'MARCA') {
            $t = mb_substr(trim((string)($d['texto_pt'] ?? '')), 0, 300);
            if ($t === '') throw new InvalidArgumentException('texto_pt');
            $pos = strtoupper((string)($d['posicao'] ?? 'CENTRO'));
            return $base + ['texto_pt' => $t, 'texto_en' => mb_substr(trim((string)($d['texto_en'] ?? '')), 0, 300), 'texto_es' => mb_substr(trim((string)($d['texto_es'] ?? '')), 0, 300),
                'cor' => self::cor((string)($d['cor'] ?? ''), '#c62828'), 'opacidade' => max(0.03, min(0.8, round((float)($d['opacidade'] ?? 0.15), 2))),
                'tamanho' => max(10, min(160, (int)($d['tamanho'] ?? 48))), 'rotacao' => max(-90, min(90, (int)($d['rotacao'] ?? -35))),
                'posicao' => in_array($pos, self::POSICOES, true) ? $pos : 'CENTRO', 'aplicar_tela' => empty($d['aplicar_tela']) ? 0 : 1, 'aplicar_copias' => empty($d['aplicar_copias']) ? 0 : 1];
        }
        $titulo = mb_substr(trim((string)($d['titulo_pt'] ?? '')), 0, 80);
        if ($titulo === '') throw new InvalidArgumentException('titulo_pt');
        $formato = strtoupper((string)($d['formato'] ?? 'RETANGULO'));
        return $base + ['titulo_pt' => $titulo, 'titulo_en' => mb_substr(trim((string)($d['titulo_en'] ?? '')), 0, 80), 'titulo_es' => mb_substr(trim((string)($d['titulo_es'] ?? '')), 0, 80),
            'formato' => in_array($formato, self::FORMATOS, true) ? $formato : 'RETANGULO', 'cor' => self::cor((string)($d['cor'] ?? ''), '#1e88e5'),
            'campos' => self::lista($d['campos'] ?? '', self::CAMPOS), 'campo_digitado' => mb_substr(trim((string)($d['campo_digitado'] ?? '')), 0, 80),
            'digitado_obrigatorio' => empty($d['digitado_obrigatorio']) ? 0 : 1, 'perfis' => self::lista($d['perfis'] ?? '')];
    }

    public static function salvar(PDO $pdo, string $entidade, int $cod, array $dados, int $usuario): array
    {
        $proc = $entidade === 'MARCA' ? 'sp_doc_marca_dagua_salvar' : 'sp_doc_carimbo_salvar';
        $r = GreenPortalDatabase::call($pdo, 'CALL ' . $proc . '(?,?,?)', [$cod, json_encode($dados, JSON_UNESCAPED_UNICODE), $usuario])[0] ?? null;
        if (!$r) throw new RuntimeException('não gravou');
        return $r;
    }

    /** Unidades da empresa (cadastro por unidade). */
    public static function unidades(PDO $pdo): array
    {
        $out = [];
        try {
            foreach (self::selecionar($pdo, 'vw_unidades_grid', [], 2000) as $u) {
                $cod = (int)($u['codunidade'] ?? $u['CODUNIDADE'] ?? 0);
                $nome = (string)($u['DSCUNIDADE'] ?? $u['dscunidade'] ?? $u['nome'] ?? $u['NOME'] ?? $u['descricao'] ?? $u['DESCRICAO'] ?? $u['unidade'] ?? $u['UNIDADE'] ?? $cod);
                if ($cod > 0) $out[$cod] = $nome;
            }
        } catch (Throwable) { /* sem a view: só o nível da empresa */ }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /** Perfis da empresa (restrição dos carimbos). */
    public static function perfis(PDO $pdo): array
    {
        $out = [];
        try {
            foreach (GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,NULL,NULL,500,0)', ['t' => 'vw_perfis_grid']) as $p) {
                $c = (string)($p['codigo'] ?? '');
                if ($c !== '') $out[$c] = (string)($p['nome'] ?? $p['descricao'] ?? $c);
            }
        } catch (Throwable) { /* */ }
        return $out;
    }
}
