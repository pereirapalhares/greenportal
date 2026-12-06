<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/PermissaoTransacao.php';

/*
 * Confirmação de leitura dos documentos (requisito VIS-12 do visualizador, migração 443, entrega 7).
 * Quem tem a permissão pede a leitura de um arquivo do GED (o nome do arquivo identifica a revisão) a pessoas; cada pessoa abre
 * o documento no visualizador e confirma "Li e entendi". Fica gravado quando, o SHA-1 do arquivo naquele momento e quantas
 * páginas a pessoa percorreu. O pedido pendente aparece em Minhas pendências (vw_doc_leituras_pendentes).
 * Banco da empresa: doc_leituras; leitura por vw_doc_leituras / vw_doc_leituras_pendentes; gravação por sp_doc_leitura_pedir /
 * _confirmar / _cancelar. Permissões pela transação LEITURA_DOCUMENTOS (Segurança › Permissões):
 *   Visualizar = ver quem leu e quem falta em todos os documentos (quadro do visualizador e tela Confirmações de leitura)
 *   Incluir    = pedir a leitura          Excluir = cancelar pedidos ainda pendentes (com motivo)
 * Todo usuário vê e confirma as próprias leituras; quem pediu vê e cancela os próprios pedidos.
 * Configuração (visualizador_config): LEITURA_EXIGE_FIM = 1 (padrão) → o botão só libera depois de chegar à última página;
 * LEITURA_NOVA_VERSAO = 1 → a nova versão de um documento do Controle pede a leitura a quem é avisado (padrão 0).
 */
final class VisualizadorLeitura
{
    public const TRANSACAO = 'LEITURA_DOCUMENTOS';
    public const SITUACOES = ['PENDENTE', 'LIDO', 'CANCELADO'];
    /** Perfis do fornecedor externo: não entram na lista de pessoas. */
    private const PERFIS_EXTERNOS = ['FORNECEDOR', 'FORNECEDOR_GESTOR'];

    public function __construct(private PDO $pdo, private int $usuario, private string $nome) {}

    public static function permissoes(): array
    {
        $p = PermissaoTransacao::obter(self::TRANSACAO);
        return ['ver_todas' => !empty($p['pode_visualizar']), 'pedir' => !empty($p['pode_incluir']), 'cancelar' => !empty($p['pode_excluir'])];
    }

    /** "documentos" e "controles" são o mesmo arquivo do Controle de documentos: a leitura é guardada como "controles". */
    public static function tipo(string $tipo): string
    {
        $tipo = strtolower(trim($tipo));
        return $tipo === 'documentos' ? 'controles' : $tipo;
    }

    public static function disponivel(PDO $pdo): bool
    {
        try { GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,NULL,NULL,1,0)', ['t' => 'vw_doc_leituras']); return true; } catch (Throwable) { return false; }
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
        foreach ($this->selecionar('vw_doc_leituras', ['codleitura' => $cod], 1) as $r) if ((int)$r['codleitura'] === $cod) return $r;
        return null;
    }

    /** Pedidos do arquivo (sem os cancelados, salvo pedido), por situação e nome. */
    public function doArquivo(string $tipo, int $valor, string $arquivo, bool $cancelados = false): array
    {
        $tipo = self::tipo($tipo);
        $out = [];
        foreach ($this->selecionar('vw_doc_leituras', ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo]) as $r) {
            if ($r['tipo'] !== $tipo || (int)$r['valor'] !== $valor || $r['arquivo'] !== $arquivo) continue;
            if (!$cancelados && $r['situacao'] === 'CANCELADO') continue;
            $out[] = $this->publico($r);
        }
        $ordem = ['PENDENTE' => 0, 'LIDO' => 1, 'CANCELADO' => 2];
        usort($out, static fn($a, $b) => [$ordem[$a['situacao']] ?? 3, mb_strtolower($a['nome'])] <=> [$ordem[$b['situacao']] ?? 3, mb_strtolower($b['nome'])]);
        return $out;
    }

    /** O pedido de leitura do usuário logado para o arquivo (ou null). */
    public function minha(string $tipo, int $valor, string $arquivo): ?array
    {
        $tipo = self::tipo($tipo);
        foreach ($this->selecionar('vw_doc_leituras', ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'codusuario' => $this->usuario], 1) as $r) {
            if ($r['tipo'] === $tipo && (int)$r['valor'] === $valor && $r['arquivo'] === $arquivo && (int)$r['codusuario'] === $this->usuario) return $this->publico($r);
        }
        return null;
    }

    /**
     * Pede a leitura às pessoas (códigos de usuário ativos e internos). Devolve [quantos pedidos novos ou refeitos, quantos já tinham lido, inválidos].
     * @param int[] $usuarios
     */
    public function pedir(string $tipo, int $valor, string $arquivo, array $usuarios, ?string $prazo, string $origem = 'MANUAL'): array
    {
        $tipo = self::tipo($tipo);
        $prazo = $prazo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $prazo) ? $prazo : null;
        $ativos = [];
        foreach ($this->usuarios() as $u) $ativos[$u['codusuario']] = true;
        $res = ['pedidos' => 0, 'ja_lidos' => 0, 'pendentes' => 0, 'invalidos' => 0];
        foreach (array_unique(array_map('intval', $usuarios)) as $u) {
            if ($u < 1 || !isset($ativos[$u])) { $res['invalidos']++; continue; }
            $antes = $this->selecionar('vw_doc_leituras', ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'codusuario' => $u], 1)[0]['situacao'] ?? null;
            $this->call('CALL sp_doc_leitura_pedir(?,?,?,?,?,?,?,?)', [$tipo, $valor, $arquivo, $u, $prazo, $origem, $this->usuario ?: null, mb_substr($this->nome, 0, 150)]);
            if ($antes === 'LIDO') $res['ja_lidos']++;
            elseif ($antes === 'PENDENTE') $res['pendentes']++;
            else $res['pedidos']++;
        }
        return $res;
    }

    /** A pessoa logada confirma a leitura (só se houver pedido pendente dela). */
    public function confirmar(string $tipo, int $valor, string $arquivo, ?string $hash, int $paginas, int $total): ?array
    {
        $tipo = self::tipo($tipo);
        $r = $this->call('CALL sp_doc_leitura_confirmar(?,?,?,?,?,?,?)', [$tipo, $valor, $arquivo, $this->usuario, $hash, max(0, $paginas), max(0, $total)]);
        return isset($r[0]) ? $this->publico($r[0]) : null;
    }

    public function cancelar(int $cod, string $motivo): ?array
    {
        $r = $this->call('CALL sp_doc_leitura_cancelar(?,?,?)', [$cod, $this->usuario, mb_substr($motivo, 0, 500)]);
        return isset($r[0]) ? $this->publico($r[0]) : null;
    }

    /** Pode cancelar o pedido: ainda pendente e (quem pediu ou quem tem Excluir na transação). */
    public function podeCancelar(array $r, array $perm): bool
    {
        return ($r['situacao'] ?? '') === 'PENDENTE' && ($perm['cancelar'] || (int)($r['pedido_por'] ?? 0) === $this->usuario);
    }

    /** Pode ver o quadro do arquivo (quem leu e quem falta): Visualizar na transação, quem pede ou quem pediu algum desses pedidos. */
    public function podeVerQuadro(array $perm, array $pedidos): bool
    {
        if ($perm['ver_todas'] || $perm['pedir']) return true;
        foreach ($pedidos as $p) if ((int)$p['pedido_por'] === $this->usuario) return true;
        return false;
    }

    /**
     * Tela Confirmações de leitura. A_LER = minhas pendentes; LIDAS = minhas confirmadas; PEDIDAS = pedidas por mim;
     * TODAS = todas (só com Visualizar). $registroOk confere se o usuário ainda pode ver o registro do GED.
     */
    public function painel(string $filtro, array $perm, callable $registroOk, int $limite = 3000): array
    {
        $f = match ($filtro) {
            'LIDAS' => ['codusuario' => $this->usuario, 'situacao' => 'LIDO'],
            'PEDIDAS' => ['pedido_por' => $this->usuario],
            'TODAS' => [],
            default => ['codusuario' => $this->usuario, 'situacao' => 'PENDENTE'],
        };
        if ($filtro === 'TODAS' && !$perm['ver_todas']) return [];
        $out = []; $ok = [];
        foreach ($this->selecionar('vw_doc_leituras', $f, 20000) as $r) {
            if (in_array($filtro, ['TODAS', 'PEDIDAS'], true) && $r['situacao'] === 'CANCELADO') continue;
            $k = $r['tipo'] . '|' . $r['valor'];
            if (!($ok[$k] ??= (bool)$registroOk((string)$r['tipo'], (int)$r['valor']))) continue;
            $c = $this->publico($r);
            $c['tipo'] = (string)$r['tipo']; $c['valor'] = (int)$r['valor']; $c['arquivo'] = (string)$r['arquivo'];
            $c['documento'] = self::nomeDocumento((string)$r['arquivo']);
            $c['url'] = self::url((string)$r['tipo'], (int)$r['valor'], (string)$r['arquivo']);
            $c['pode_cancelar'] = $this->podeCancelar($r, $perm);
            $out[] = $c;
            if (count($out) >= $limite) break;
        }
        return $out;
    }

    /** Pessoas que podem receber o pedido: usuários ativos, sem o fornecedor externo, com perfil e grupo (para escolher em bloco). */
    public function usuarios(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $out = [];
        foreach ($this->selecionar('vw_usuarios_grid', ['ativo' => 1], 20000) as $u) {
            if ((int)($u['ativo'] ?? 1) !== 1 || (int)($u['codusuario'] ?? 0) < 1) continue;
            if (in_array(strtoupper((string)($u['perfil_codigo'] ?? '')), self::PERFIS_EXTERNOS, true)) continue;
            $out[] = ['codusuario' => (int)$u['codusuario'], 'nome' => (string)($u['nome'] ?? $u['userid'] ?? ''),
                'perfil' => (string)($u['perfil_nome'] ?? $u['perfil_codigo'] ?? ''), 'grupo' => (string)($u['grupo_nome'] ?? '')];
        }
        usort($out, static fn($a, $b) => strcasecmp($a['nome'], $b['nome']));
        return $cache = $out;
    }

    public static function nomeDocumento(string $arquivo): string
    {
        return (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', $arquivo);
    }

    /** Endereço do visualizador (relativo a principal/). */
    public static function url(string $tipo, int $valor, string $arquivo): string
    {
        $u = 'api/gestao_arquivos.php?' . http_build_query(['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'action' => 'visualizar']);
        return 'visualizador.php?' . http_build_query(['u' => $u]);
    }

    /** Caminho do arquivo no GED (para o SHA-1 da revisão lida), com a mesma regra da API do GED; null se não achar. */
    public static function caminho(PDO $pdo, array $env, array $sessao, string $tipo, int $valor, string $arquivo): ?string
    {
        require_once __DIR__ . '/GedTipos.php';
        require_once __DIR__ . '/GedStorageService.php';
        $cfg = GedTipos::config($tipo);
        if ($cfg === null) return null;
        $pasta = $valor;
        try {
            if ($cfg['table'] === 'li_licencas') {
                $r = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => 'li_licencas', 'f' => json_encode(['CODLICENCA' => ['value' => (string)$valor, 'exact' => true]])]);
                $pasta = max(1, (int)($r[0]['CODLICENCA_BASE'] ?? 0) ?: $valor);
            }
            return (new GedStorageService($pdo, $env, $sessao))->resolve($cfg['folder'], $pasta, $arquivo);
        } catch (Throwable) { return null; }
    }

    private function publico(array $r): array
    {
        return [
            'codleitura' => (int)$r['codleitura'], 'codusuario' => (int)$r['codusuario'], 'nome' => (string)($r['nome_usuario'] ?? ('#' . $r['codusuario'])),
            'situacao' => (string)$r['situacao'], 'prazo' => (string)($r['prazo'] ?? ''), 'origem' => (string)($r['origem'] ?? 'MANUAL'),
            'pedido_por' => (int)($r['pedido_por'] ?? 0), 'nome_pedido_por' => (string)($r['nome_pedido_por'] ?? ''), 'pedido_em' => (string)($r['pedido_em'] ?? ''),
            'lido_em' => (string)($r['lido_em'] ?? ''), 'hash' => (string)($r['hash_arquivo'] ?? ''),
            'paginas_vistas' => $r['paginas_vistas'] === null ? null : (int)$r['paginas_vistas'], 'total_paginas' => $r['total_paginas'] === null ? null : (int)$r['total_paginas'],
            'cancelado_por' => (string)($r['nome_cancelado_por'] ?? ''), 'cancelado_em' => (string)($r['cancelado_em'] ?? ''), 'motivo' => (string)($r['motivo'] ?? ''),
        ];
    }
}
