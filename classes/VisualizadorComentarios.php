<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/PermissaoTransacao.php';

/*
 * Comentários e marcações do visualizador único (migração 439, entrega 2 — requisitos do visualizador v1.5, capítulo 6).
 * Banco da empresa: doc_comentarios (+ respostas e histórico); leitura pelas views vw_doc_comentario*, gravação pelas procedures
 * sp_doc_comentario_salvar / _situacao / _responder. Permissões pela transação COMENTARIOS_DOCUMENTOS (Segurança › Permissões):
 *   Visualizar = ver os comentários da equipe (e a tela Comentários dos documentos)   Incluir = comentar e marcar
 *   Editar     = resolver ou reabrir comentários de outras pessoas                       Excluir = cancelar comentários de outras pessoas
 * O autor sempre vê, altera (enquanto aberto), resolve e cancela os próprios; o responsável vê, responde e resolve o que é dele.
 * Além disso, quem comenta precisa poder ver o registro do GED (conferido pela API antes de chegar aqui).
 */
final class VisualizadorComentarios
{
    public const TRANSACAO = 'COMENTARIOS_DOCUMENTOS';
    public const FERRAMENTAS = ['NOTA', 'DESTAQUE', 'RETANGULO', 'ELIPSE', 'LINHA', 'SETA', 'POLIGONO', 'NUVEM', 'MAO_LIVRE', 'CARIMBO'];
    public const CATEGORIAS = ['GERAL', 'CORRECAO', 'DUVIDA', 'SUGESTAO', 'APROVACAO'];
    public const SITUACOES = ['ABERTO', 'RESOLVIDO', 'CANCELADO'];
    public const CORES = ['#e53935', '#fb8c00', '#fdd835', '#43a047', '#1e88e5', '#8e24aa', '#212121'];

    public function __construct(private PDO $pdo, private int $usuario, private string $nome) {}

    /** Permissões do usuário logado na transação dos comentários. */
    public static function permissoes(): array
    {
        $p = PermissaoTransacao::obter(self::TRANSACAO);
        return ['ver_equipe' => !empty($p['pode_visualizar']), 'comentar' => !empty($p['pode_incluir']),
            'resolver_outros' => !empty($p['pode_editar']), 'cancelar_outros' => !empty($p['pode_excluir'])];
    }

    private function call(string $sql, array $p = []): array
    {
        return GreenPortalDatabase::call($this->pdo, $sql, $p);
    }

    /** sp_crud_select devolve no máximo 1.000 linhas por chamada: lê em páginas até o limite pedido (05/12/2026). */
    private function selecionar(string $view, array $filtros, int $limite = 5000): array
    {
        $f = [];
        foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
        $json = json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE);
        $out = [];
        for ($offset = 0; $offset < $limite; $offset += 1000) {
            $n = min(1000, $limite - $offset);
            $lote = $this->call('CALL sp_crud_select(:tabela,:filtros,NULL,:limite,:offset)', ['tabela' => $view, 'filtros' => $json, 'limite' => $n, 'offset' => $offset]);
            array_push($out, ...$lote);
            if (count($lote) < $n) break;
        }
        return $out;
    }

    public function obter(int $cod): ?array
    {
        foreach ($this->selecionar('vw_doc_comentarios', ['codcomentario' => $cod], 1) as $r) if ((int)$r['codcomentario'] === $cod) return $r;
        return null;
    }

    /** Pode ver o comentário: privado só o autor; de equipe, quem tem "Visualizar" na transação, o autor ou o responsável. */
    public function podeVer(array $c, array $perm): bool
    {
        $autor = (int)$c['codusuario_autor'] === $this->usuario;
        if ($c['visibilidade'] === 'PRIVADO') return $autor;
        return $autor || $perm['ver_equipe'] || (int)($c['codusuario_responsavel'] ?? 0) === $this->usuario;
    }

    /** Comentários do arquivo que o usuário pode ver (sem os cancelados, salvo pedido), mais antigos primeiro. */
    public function listar(string $tipo, int $valor, string $arquivo, array $perm, bool $cancelados = false): array
    {
        $out = [];
        foreach ($this->selecionar('vw_doc_comentarios', ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo]) as $r) {
            if ($r['tipo'] !== $tipo || (int)$r['valor'] !== $valor || $r['arquivo'] !== $arquivo) continue;
            if (!$cancelados && $r['situacao'] === 'CANCELADO') continue;
            if (!$this->podeVer($r, $perm)) continue;
            $out[] = $this->publico($r, $perm);
        }
        usort($out, static fn($a, $b) => [$a['pagina'], $a['codcomentario']] <=> [$b['pagina'], $b['codcomentario']]);
        return $out;
    }

    public function respostas(int $cod): array
    {
        $r = $this->selecionar('vw_doc_comentario_respostas', ['codcomentario' => $cod], 500);
        $r = array_values(array_filter($r, static fn($x) => (int)$x['codcomentario'] === $cod));
        usort($r, static fn($a, $b) => (int)$a['codresposta'] <=> (int)$b['codresposta']);
        return array_map(static fn($x) => ['codresposta' => (int)$x['codresposta'], 'texto' => (string)$x['texto'], 'nome' => (string)$x['nome'], 'codusuario' => (int)$x['codusuario'], 'criado_em' => (string)$x['criado_em']], $r);
    }

    /** O que o usuário pode fazer com o comentário (a tela mostra só os botões permitidos; a API confere de novo). */
    public function acoes(array $c, array $perm): array
    {
        $autor = (int)$c['codusuario_autor'] === $this->usuario;
        $resp = (int)($c['codusuario_responsavel'] ?? 0) === $this->usuario;
        $aberto = $c['situacao'] === 'ABERTO';
        return [
            'editar' => $autor && $aberto && $c['ferramenta'] !== 'CARIMBO', // carimbo aplicado não se edita (CAR-07): só se cancela
            'resolver' => $aberto && ($autor || $resp || $perm['resolver_outros']),
            'reabrir' => $c['situacao'] === 'RESOLVIDO' && ($autor || $resp || $perm['resolver_outros']),
            'cancelar' => $aberto && ($autor || $perm['cancelar_outros']),
            'responder' => $c['situacao'] !== 'CANCELADO' && ($perm['comentar'] || $resp || $autor),
        ];
    }

    private function publico(array $r, array $perm): array
    {
        $g = json_decode((string)($r['geometria'] ?? ''), true);
        return [
            'codcomentario' => (int)$r['codcomentario'], 'pagina' => (int)$r['pagina'], 'ferramenta' => (string)$r['ferramenta'],
            'geometria' => is_array($g) ? $g : null, 'cor' => (string)($r['cor'] ?? ''), 'texto' => (string)($r['texto'] ?? ''), 'trecho' => (string)($r['trecho'] ?? ''),
            'categoria' => (string)$r['categoria'], 'situacao' => (string)$r['situacao'], 'visibilidade' => (string)$r['visibilidade'],
            'autor' => (string)($r['nome_autor'] ?? ''), 'codusuario_autor' => (int)$r['codusuario_autor'],
            'codusuario_responsavel' => (int)($r['codusuario_responsavel'] ?? 0), 'responsavel' => (string)($r['nome_responsavel'] ?? ''),
            'prazo' => (string)($r['prazo'] ?? ''), 'resolvido_por' => (string)($r['nome_resolvido_por'] ?? ''), 'resolvido_em' => (string)($r['resolvido_em'] ?? ''),
            'motivo' => (string)($r['motivo'] ?? ''), 'criado_em' => (string)$r['criado_em'], 'respostas' => (int)($r['respostas'] ?? 0),
            // migração 443 (busca nos comentários, VIS-14): texto das respostas, para a busca do painel achar também o que foi respondido
            'textoRespostas' => mb_substr((string)($r['texto_respostas'] ?? ''), 0, 4000),
            'acoes' => $this->acoes($r, $perm),
        ];
    }

    /** Geometria: só números entre -0,05 e 1,05 (relativos à página), no máximo 2.000 pontos. */
    public static function geometria(string $ferramenta, mixed $g): ?string
    {
        if (!is_array($g)) return null;
        $num = static fn($v): float => max(-0.05, min(1.05, round((float)$v, 5)));
        $out = [];
        if (isset($g['pontos']) && is_array($g['pontos'])) {
            $pts = [];
            foreach (array_slice($g['pontos'], 0, 2000) as $p) if (is_array($p) && count($p) >= 2) $pts[] = [$num($p[0]), $num($p[1])];
            if (count($pts) < ($ferramenta === 'NOTA' ? 1 : 2)) return null;
            $out['pontos'] = $pts;
        } else {
            foreach (['x', 'y', 'w', 'h'] as $k) if (isset($g[$k])) $out[$k] = $num($g[$k]);
            if (!isset($out['x'], $out['y'])) return null;
        }
        // posição do texto do comentário na página (AUTO = padrão da ferramenta)
        $rotulo = strtoupper((string)($g['rotulo'] ?? 'AUTO'));
        if ($rotulo !== 'AUTO' && in_array($rotulo, ['DENTRO', 'DIREITA', 'ESQUERDA', 'ACIMA', 'ABAIXO', 'OCULTO'], true)) $out['rotulo'] = $rotulo;
        return json_encode($out);
    }

    /**
     * Inclui ou altera. $d: tipo, valor, arquivo, pagina, ferramenta, geometria, cor, texto, trecho, categoria, visibilidade, responsavel, prazo.
     * Devolve [comentário, responsável novo (0 se não mudou)].
     */
    public function salvar(array $d, array $perm, ?array $atual = null, array $extraGeo = []): array
    {
        $ferramenta = strtoupper((string)($d['ferramenta'] ?? 'NOTA'));
        if (!in_array($ferramenta, self::FERRAMENTAS, true)) throw new InvalidArgumentException('ferramenta');
        $texto = trim((string)($d['texto'] ?? ''));
        if (mb_strlen($texto) > 4000) $texto = mb_substr($texto, 0, 4000);
        $categoria = strtoupper((string)($d['categoria'] ?? 'GERAL'));
        if (!in_array($categoria, self::CATEGORIAS, true)) $categoria = 'GERAL';
        $visibilidade = strtoupper((string)($d['visibilidade'] ?? 'EQUIPE')) === 'PRIVADO' ? 'PRIVADO' : 'EQUIPE';
        $cor = in_array(strtolower((string)($d['cor'] ?? '')), self::CORES, true) ? strtolower((string)$d['cor']) : self::CORES[0];
        $responsavel = max(0, (int)($d['responsavel'] ?? 0));
        $prazo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d['prazo'] ?? '')) ? (string)$d['prazo'] : null;
        if ($visibilidade === 'PRIVADO') { $responsavel = 0; $prazo = null; }
        if ($responsavel > 0 && !$this->usuarioAtivo($responsavel)) throw new InvalidArgumentException('responsavel');
        $geometria = self::geometria($ferramenta, $d['geometria'] ?? null);
        // carimbo: conteúdo congelado montado pelo servidor (VisualizadorCarimbos::congelar), nunca vindo do navegador
        if ($geometria !== null && $extraGeo) $geometria = json_encode((json_decode($geometria, true) ?: []) + $extraGeo, JSON_UNESCAPED_UNICODE);
        if ($atual === null && $geometria === null) throw new InvalidArgumentException('geometria');
        if ($atual === null && $texto === '' && $ferramenta === 'NOTA') throw new InvalidArgumentException('texto');
        if ($atual === null && $ferramenta === 'CARIMBO' && !$extraGeo) throw new InvalidArgumentException('carimbo');
        $cod = $atual ? (int)$atual['codcomentario'] : 0;
        $r = $this->call('CALL sp_doc_comentario_salvar(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $cod, (string)$d['tipo'], (int)$d['valor'], (string)$d['arquivo'], max(1, (int)($d['pagina'] ?? 1)), $ferramenta,
            $geometria, $cor, $texto, mb_substr(trim((string)($d['trecho'] ?? '')), 0, 500) ?: null, $categoria, $visibilidade,
            $responsavel ?: null, $prazo, $this->usuario, $this->nome,
        ])[0] ?? null;
        if (!$r) throw new RuntimeException('não gravou');
        $novoResp = ($responsavel > 0 && $responsavel !== $this->usuario && (!$atual || (int)($atual['codusuario_responsavel'] ?? 0) !== $responsavel)) ? $responsavel : 0;
        return [$this->publico($r, $perm), $novoResp];
    }

    public function situacao(int $cod, string $situacao, ?string $motivo, array $perm): array
    {
        $r = $this->call('CALL sp_doc_comentario_situacao(?,?,?,?,?)', [$cod, $situacao, $motivo !== null ? mb_substr($motivo, 0, 500) : null, $this->usuario, $this->nome])[0] ?? null;
        if (!$r) throw new RuntimeException('não gravou');
        return $this->publico($r, $perm);
    }

    public function responder(int $cod, string $texto): array
    {
        $r = $this->call('CALL sp_doc_comentario_responder(?,?,?,?)', [$cod, mb_substr($texto, 0, 4000), $this->usuario, $this->nome])[0] ?? null;
        if (!$r) throw new RuntimeException('não gravou');
        return ['codresposta' => (int)$r['codresposta'], 'texto' => (string)$r['texto'], 'nome' => (string)$r['nome'], 'codusuario' => (int)$r['codusuario'], 'criado_em' => (string)$r['criado_em']];
    }

    /**
     * Tela "Comentários dos documentos": PARA_MIM (em aberto, responsável = eu), MEUS (criados por mim, todos), EQUIPE (em aberto, de
     * equipe — precisa de Visualizar na transação), RESOLVIDOS (resolvidos que eu criei ou eram meus). $registroOk: confere o GED.
     */
    public function painel(string $filtro, array $perm, callable $registroOk, int $limite = 500): array
    {
        $f = match ($filtro) {
            'MEUS' => ['codusuario_autor' => $this->usuario],
            'EQUIPE' => ['situacao' => 'ABERTO', 'visibilidade' => 'EQUIPE'],
            'RESOLVIDOS' => ['situacao' => 'RESOLVIDO'],
            default => ['situacao' => 'ABERTO', 'codusuario_responsavel' => $this->usuario],
        };
        if ($filtro === 'EQUIPE' && !$perm['ver_equipe']) return [];
        $out = []; $ok = [];
        foreach ($this->selecionar('vw_doc_comentarios', $f, 3000) as $r) {
            if ($filtro === 'RESOLVIDOS' && (int)$r['codusuario_autor'] !== $this->usuario && (int)($r['codusuario_responsavel'] ?? 0) !== $this->usuario) continue;
            if ($filtro !== 'MEUS' && $r['situacao'] === 'CANCELADO') continue;
            if (!$this->podeVer($r, $perm)) continue;
            $k = $r['tipo'] . '|' . $r['valor'];
            if (!($ok[$k] ??= (bool)$registroOk((string)$r['tipo'], (int)$r['valor']))) continue;
            $c = $this->publico($r, $perm);
            $c['tipo'] = (string)$r['tipo']; $c['valor'] = (int)$r['valor']; $c['arquivo'] = (string)$r['arquivo'];
            $c['documento'] = (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$r['arquivo']);
            $c['url'] = self::url((string)$r['tipo'], (int)$r['valor'], (string)$r['arquivo'], (int)$r['pagina'], (int)$r['codcomentario']);
            $out[] = $c;
            if (count($out) >= $limite) break;
        }
        usort($out, static fn($a, $b) => [$a['prazo'] === '' ? '9999' : $a['prazo'], $b['criado_em']] <=> [$b['prazo'] === '' ? '9999' : $b['prazo'], $a['criado_em']]);
        return $out;
    }

    /** Usuários ativos da empresa (para escolher o responsável). */
    public function usuarios(): array
    {
        $rows = $this->selecionar('vw_usuarios_grid', ['ativo' => 1], 5000);
        $out = [];
        foreach ($rows as $u) if ((int)($u['ativo'] ?? 1) === 1 && (int)($u['codusuario'] ?? 0) > 0) $out[] = ['codusuario' => (int)$u['codusuario'], 'nome' => (string)($u['nome'] ?? $u['userid'] ?? '')];
        usort($out, static fn($a, $b) => strcasecmp($a['nome'], $b['nome']));
        return $out;
    }

    private function usuarioAtivo(int $cod): bool
    {
        foreach ($this->selecionar('vw_usuarios_grid', ['codusuario' => $cod], 1) as $u) if ((int)$u['codusuario'] === $cod && (int)($u['ativo'] ?? 1) === 1) return true;
        return false;
    }

    /** Endereço do visualizador já na página e no comentário (relativo a principal/). */
    public static function url(string $tipo, int $valor, string $arquivo, int $pagina, int $cod = 0): string
    {
        $u = 'api/gestao_arquivos.php?' . http_build_query(['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'action' => 'visualizar']);
        return 'visualizador.php?' . http_build_query(array_filter(['u' => $u, 'p' => $pagina, 'c' => $cod ?: null]));
    }
}
