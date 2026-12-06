<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/PermissaoTransacao.php';
require_once __DIR__ . '/VisualizadorConfig.php';
require_once __DIR__ . '/FilaServico.php';

/*
 * Assinatura eletrônica interna dos documentos (requisitos do visualizador v1.5, 10.2 — nível 1; migração 444, entrega 8).
 *
 * Fluxo:
 *   1. Quem tem "Incluir" em ASSINATURAS_DOCUMENTOS cria o ENVELOPE de um arquivo do GED: signatários na ordem, com o papel de cada
 *      um (Elaborou, Revisou, Aprovou, Ciente), sequencial ou paralelo, prazo e mensagem opcionais.
 *   2. O serviço (FilaServico, tipo "copia", trilha 1) gera o PDF DE EMISSÃO: o arquivo com os carimbos aplicados gravados de vez.
 *      Ele fica em storage/assinaturas/<banco>/ com o SHA-256, e é o que se assina (o arquivo do GED nunca muda). Os carimbos do
 *      arquivo ficam congelados enquanto houver envelope em andamento ou concluído (congelado()).
 *   3. Cada signatário (a vez dele no sequencial; todos no paralelo) abre o documento, percorre até a última página (se o envelope
 *      exigir), confirma com a própria senha do portal e assina. A assinatura guarda data/hora, IP, navegador e o hash SHA-256 dos
 *      dados da assinatura encadeado com o da anterior (alterar qualquer assinatura quebra a cadeia: integridade()).
 *   4. Com todas as assinaturas o serviço gera o PDF ASSINADO: o de emissão com o rodapé "assinado eletronicamente" (código + QR
 *      para principal/verificar_assinatura.php) e o MANIFESTO de assinaturas no fim (scripts/visualizador_copia.py).
 *   Recusar (com motivo) encerra o envelope; quem criou (ou quem tem "Excluir") cancela, com motivo, o que não foi concluído.
 * O serviço avisa o banco quando termina (FilaServico::atender → retornoFila()); as telas também conferem (sincronizar()).
 * Banco da empresa: doc_assinatura_envelopes / _signatarios / _eventos; views vw_doc_assinatura_*; procedures sp_doc_assinatura_*.
 * Configuração: ASSINATURA_EXIGE_LEITURA (padrão 1: o envelope novo já vem marcado para exigir chegar à última página).
 * Nenhum e-mail é enviado: o pedido aparece em Minhas pendências (vw_doc_assinaturas_pendentes).
 */
final class VisualizadorAssinatura
{
    public const TRANSACAO = 'ASSINATURAS_DOCUMENTOS';
    public const PAPEIS = ['ELABOROU', 'REVISOU', 'APROVOU', 'CIENTE'];
    public const MAX_SIGNATARIOS = 30;
    private const PERFIS_EXTERNOS = ['FORNECEDOR', 'FORNECEDOR_GESTOR'];
    private const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private PDO $pdo, private string $banco, private int $usuario = 0, private string $nome = '') {}

    public static function permissoes(): array
    {
        $p = PermissaoTransacao::obter(self::TRANSACAO);
        return ['ver_todas' => !empty($p['pode_visualizar']), 'solicitar' => !empty($p['pode_incluir']), 'cancelar' => !empty($p['pode_excluir'])];
    }

    /** ADMINISTRADOR ou ADM DA EMPRESA (perfil da sessão). */
    public static function administrador(): bool
    {
        $p = (string)preg_replace('/[\s\-]+/', '_', strtoupper(trim((string)($_SESSION['usuario']['codigo_perfil'] ?? ''))));
        return in_array($p, ['ADMINISTRADOR', 'ADM_DA_EMPRESA'], true);
    }

    /** LGPD: o IP de quem assinou só aparece para ADMINISTRADOR, ADM DA EMPRESA ou quem tem Visualizar em Assinaturas de documentos. */
    public static function veIp(): bool
    {
        return self::administrador() || self::permissoes()['ver_todas'];
    }

    public static function disponivel(PDO $pdo): bool
    {
        try { GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,NULL,NULL,1,0)', ['t' => 'vw_doc_assinatura_envelopes']); return true; } catch (Throwable) { return false; }
    }

    /** "documentos" e "controles" são o mesmo arquivo do Controle de documentos. */
    public static function tipo(string $tipo): string
    {
        $tipo = strtolower(trim($tipo));
        return $tipo === 'documentos' ? 'controles' : $tipo;
    }

    public static function exigeLeituraPadrao(PDO $pdo): bool
    {
        return (VisualizadorConfig::valor($pdo, 'ASSINATURA_EXIGE_LEITURA') ?? '1') !== '0';
    }

    /** Pasta dos PDFs de emissão e assinados da empresa (fora do GED e fora do acesso direto pela web). */
    public static function pasta(string $banco): string
    {
        $raiz = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'assinaturas';
        if (!is_dir($raiz)) @mkdir($raiz, 0770, true);
        if (!is_file($raiz . DIRECTORY_SEPARATOR . '.htaccess')) @file_put_contents($raiz . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
        $p = $raiz . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9_]/i', '', $banco);
        if (!is_dir($p)) @mkdir($p, 0770, true);
        return $p;
    }

    /** Caminho absoluto de um PDF do envelope (emissão ou assinado), ou null se não existir. */
    public function arquivo(?string $nome): ?string
    {
        $nome = basename((string)$nome);
        if ($nome === '' || !preg_match('/^[A-Z0-9]{8}_(emissao|assinado)\.pdf$/', $nome)) return null;
        $c = self::pasta($this->banco) . DIRECTORY_SEPARATOR . $nome;
        return is_file($c) ? $c : null;
    }

    private static function codigoNovo(): string
    {
        $s = '';
        for ($i = 0; $i < 8; $i++) $s .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        return substr($s, 0, 4) . '-' . substr($s, 4);
    }

    private function call(string $sql, array $p = []): array
    {
        return GreenPortalDatabase::call($this->pdo, $sql, $p);
    }

    /** sp_crud_select devolve no máximo 1.000 linhas por chamada: lê em páginas até o limite pedido. */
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

    // ------------------------------------------------------------------ leitura
    public function envelope(int $cod): ?array
    {
        foreach ($this->selecionar('vw_doc_assinatura_envelopes', ['codenvelope' => $cod], 1) as $r) if ((int)$r['codenvelope'] === $cod) return $r;
        return null;
    }

    public function porCodigo(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if (!preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $codigo)) return null;
        foreach ($this->selecionar('vw_doc_assinatura_envelopes', ['codigo' => $codigo], 1) as $r) if (strtoupper((string)$r['codigo']) === $codigo) return $r;
        return null;
    }

    public function signatarios(int $cod): array
    {
        $r = array_values(array_filter($this->selecionar('vw_doc_assinatura_signatarios', ['codenvelope' => $cod], 200), static fn($x) => (int)$x['codenvelope'] === $cod));
        usort($r, static fn($a, $b) => (int)$a['ordem'] <=> (int)$b['ordem']);
        return $r;
    }

    public function eventos(int $cod): array
    {
        $r = array_values(array_filter($this->selecionar('vw_doc_assinatura_eventos', ['codenvelope' => $cod], 500), static fn($x) => (int)$x['codenvelope'] === $cod));
        usort($r, static fn($a, $b) => (int)$a['codevento'] <=> (int)$b['codevento']);
        return $r;
    }

    /** Envelopes do arquivo, mais novos primeiro. */
    public function doArquivo(string $tipo, int $valor, string $arquivo): array
    {
        $tipo = self::tipo($tipo);
        $r = array_values(array_filter($this->selecionar('vw_doc_assinatura_envelopes', ['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo], 200),
            static fn($x) => $x['tipo'] === $tipo && (int)$x['valor'] === $valor && $x['arquivo'] === $arquivo));
        usort($r, static fn($a, $b) => (int)$b['codenvelope'] <=> (int)$a['codenvelope']);
        return $r;
    }

    /**
     * Pesquisa de documentos (migração 445): situação da assinatura dos arquivos de alguns registros do GED.
     * $registros = [[tipo, valor], ...] → ["tipo|valor|arquivo" => ['situacao' => ASSINADO|EM_ASSINATURA, 'codigo' => ...]]
     * (concluído vale mais que em andamento; o mais novo de cada situação).
     */
    public function situacaoArquivos(array $registros): array
    {
        $out = [];
        foreach ($registros as [$tipo, $valor]) {
            $tipo = self::tipo((string)$tipo); $valor = (int)$valor;
            if ($tipo === '' || $valor <= 0) continue;
            $envs = array_filter($this->selecionar('vw_doc_assinatura_envelopes', ['tipo' => $tipo, 'valor' => $valor], 2000),
                static fn($x) => $x['tipo'] === $tipo && (int)$x['valor'] === $valor);
            usort($envs, static fn($a, $b) => (int)$b['codenvelope'] <=> (int)$a['codenvelope']);
            foreach ($envs as $e) {
                $sit = $e['situacao'] === 'CONCLUIDO' ? 'ASSINADO' : (in_array($e['situacao'], ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO'], true) ? 'EM_ASSINATURA' : null);
                if ($sit === null) continue;
                $k = $tipo . '|' . $valor . '|' . $e['arquivo'];
                if (isset($out[$k]) && ($out[$k]['situacao'] === 'ASSINADO' || $sit === 'EM_ASSINATURA')) continue;
                $out[$k] = ['situacao' => $sit, 'codigo' => (string)$e['codigo']];
            }
        }
        return $out;
    }

    /** Os carimbos do arquivo não podem mais mudar: há envelope preparando, em andamento, finalizando ou concluído. */
    public static function congelado(PDO $pdo, string $tipo, int $valor, string $arquivo): bool
    {
        try {
            $svc = new self($pdo, '');
            foreach ($svc->doArquivo($tipo, $valor, $arquivo) as $e) if (in_array($e['situacao'], ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO', 'CONCLUIDO'], true)) return true;
        } catch (Throwable) { /* sem a migração 444 */ }
        return false;
    }

    /** O usuário vê o envelope: quem criou, signatário, "Visualizar" na transação. */
    public function podeVer(array $env, array $perm, ?array $sigs = null): bool
    {
        if ($perm['ver_todas'] || (int)$env['criado_por'] === $this->usuario) return true;
        foreach ($sigs ?? $this->signatarios((int)$env['codenvelope']) as $s) if ((int)$s['codusuario'] === $this->usuario) return true;
        return false;
    }

    public function podeCancelar(array $env, array $perm): bool
    {
        return in_array($env['situacao'], ['PREPARANDO', 'EM_ANDAMENTO', 'ERRO'], true) && ($perm['cancelar'] || (int)$env['criado_por'] === $this->usuario);
    }

    /** Pessoas que podem assinar: usuários ativos, sem o fornecedor externo (com perfil e grupo, para a busca). */
    public function usuarios(): array
    {
        $out = [];
        foreach ($this->selecionar('vw_usuarios_grid', ['ativo' => 1], 20000) as $u) {
            if ((int)($u['ativo'] ?? 1) !== 1 || (int)($u['codusuario'] ?? 0) < 1) continue;
            if (in_array(strtoupper((string)($u['perfil_codigo'] ?? '')), self::PERFIS_EXTERNOS, true)) continue;
            $out[(int)$u['codusuario']] = ['codusuario' => (int)$u['codusuario'], 'nome' => (string)($u['nome'] ?? $u['userid'] ?? ''), 'perfil' => (string)($u['perfil_nome'] ?? $u['perfil_codigo'] ?? ''), 'grupo' => (string)($u['grupo_nome'] ?? '')];
        }
        uasort($out, static fn($a, $b) => strcasecmp($a['nome'], $b['nome']));
        return $out;
    }

    // ------------------------------------------------------------------ criar e serviço
    /**
     * Cria o envelope e pede o PDF de emissão ao serviço. $d: signatarios [{codusuario, papel}], modo, exige_leitura, prazo, titulo,
     * mensagem. $ctx: ip, base_url. $caminho: o arquivo no GED. Devolve o envelope.
     * @throws InvalidArgumentException (signatarios | papel | prazo | formato)
     */
    public function criar(string $tipo, int $valor, string $arquivo, string $caminho, array $d, array $ctx): array
    {
        require_once __DIR__ . '/VisualizadorCopia.php';
        require_once __DIR__ . '/VisualizadorComentarios.php';
        $tipoGed = strtolower(trim($tipo));
        $tipo = self::tipo($tipo);
        $ativos = $this->usuarios();
        $sigs = []; $vistos = [];
        foreach (array_slice((array)($d['signatarios'] ?? []), 0, self::MAX_SIGNATARIOS + 1) as $s) {
            $u = (int)($s['codusuario'] ?? 0);
            $papel = strtoupper((string)($s['papel'] ?? 'APROVOU'));
            if (!isset($ativos[$u]) || isset($vistos[$u])) throw new InvalidArgumentException('signatarios');
            if (!in_array($papel, self::PAPEIS, true)) throw new InvalidArgumentException('papel');
            $vistos[$u] = true;
            $sigs[] = ['codusuario' => $u, 'nome' => mb_substr($ativos[$u]['nome'], 0, 150), 'papel' => $papel];
        }
        if (!$sigs || count($sigs) > self::MAX_SIGNATARIOS) throw new InvalidArgumentException('signatarios');
        $prazo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d['prazo'] ?? '')) ? (string)$d['prazo'] : null;
        if ($prazo !== null && $prazo < date('Y-m-d')) throw new InvalidArgumentException('prazo');
        $pdf = VisualizadorCopia::pdfDe($caminho);
        if ($pdf === null || !is_file($pdf)) throw new InvalidArgumentException('formato');

        // carimbos aplicados no arquivo (vão gravados de vez no PDF de emissão)
        $itens = [];
        $com = new VisualizadorComentarios($this->pdo, $this->usuario, $this->nome);
        foreach ($com->listar($tipoGed, $valor, $arquivo, ['ver_equipe' => true, 'comentar' => false, 'resolver_outros' => false, 'cancelar_outros' => false]) as $c) {
            if ($c['ferramenta'] === 'CARIMBO' && is_array($c['geometria']) && !empty($c['geometria']['carimbo'])) $itens[] = ['pagina' => $c['pagina'], 'ferramenta' => 'CARIMBO', 'geometria' => $c['geometria']];
        }
        if ($tipoGed !== $tipo) foreach ($com->listar($tipo, $valor, $arquivo, ['ver_equipe' => true, 'comentar' => false, 'resolver_outros' => false, 'cancelar_outros' => false]) as $c) {
            if ($c['ferramenta'] === 'CARIMBO' && is_array($c['geometria']) && !empty($c['geometria']['carimbo'])) $itens[] = ['pagina' => $c['pagina'], 'ferramenta' => 'CARIMBO', 'geometria' => $c['geometria']];
        }

        $env = null;
        for ($t = 0; $t < 5 && $env === null; $t++) {
            try {
                $env = $this->call('CALL sp_doc_assinatura_criar(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [self::codigoNovo(), $tipo, $valor, $arquivo,
                    mb_substr(trim((string)($d['titulo'] ?? '')) ?: (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', $arquivo), 0, 255),
                    mb_substr(trim((string)($d['mensagem'] ?? '')), 0, 2000) ?: null, strtoupper((string)($d['modo'] ?? '')) === 'PARALELO' ? 'PARALELO' : 'SEQUENCIAL',
                    !empty($d['exige_leitura']) ? 1 : 0, $prazo, (string)sha1_file($caminho), count($itens), json_encode($sigs, JSON_UNESCAPED_UNICODE),
                    $this->usuario, mb_substr($this->nome, 0, 150), mb_substr((string)($ctx['ip'] ?? ''), 0, 45), mb_substr((string)($ctx['base_url'] ?? ''), 0, 255)])[0] ?? null;
            } catch (PDOException $e) {
                if (!str_contains($e->getMessage(), 'ux_doc_assin_codigo') && !str_contains($e->getMessage(), 'Duplicate')) throw $e; // código repetido: tenta outro
            }
        }
        if ($env === null) throw new RuntimeException('codigo');

        $rotulos = [];
        foreach ((array)($ctx['rotulos'] ?? []) as $k => $v) $rotulos[(string)$k] = (string)$v;
        $this->pedir($env, $pdf, ['marcas' => [], 'rodape' => null, 'rotulos' => $rotulos, 'itens' => $itens, 'resumo' => null], 'EMISSAO', null);
        return $this->envelope((int)$env['codenvelope']) ?? $env;
    }

    /** Pede ao serviço o PDF (emissão ou assinado) e guarda o pedido no envelope. */
    private function pedir(array $env, string $pdf, array $spec, string $etapa, ?string $situacao): void
    {
        $dir = FilaServico::pastaArquivos();
        $base = $dir . DIRECTORY_SEPARATOR . 'assin_' . str_replace('-', '', (string)$env['codigo']) . '_' . strtolower($etapa) . '_' . bin2hex(random_bytes(4));
        file_put_contents($base . '.json', json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $id = FilaServico::pedir('copia', [$pdf, $base . '.pdf', $base . '.json'], $base . '.pdf', null,
            ['retorno' => 'assinatura', 'etapa' => $etapa, 'banco' => $this->banco, 'codenvelope' => (int)$env['codenvelope']]);
        $this->call('CALL sp_doc_assinatura_fila(?,?,?)', [(int)$env['codenvelope'], $id, $situacao]);
    }

    /**
     * Confere o pedido ao serviço do envelope e grava o resultado (PDF de emissão → EM_ANDAMENTO; PDF assinado → CONCLUIDO; erro).
     * Envelope FINALIZANDO sem pedido (acabou de receber a última assinatura, ou o serviço falhou): pede o PDF assinado.
     * Devolve o envelope atualizado.
     */
    public function sincronizar(array $env): array
    {
        $sit = (string)$env['situacao'];
        if (!in_array($sit, ['PREPARANDO', 'FINALIZANDO'], true)) return $env;
        $cod = (int)$env['codenvelope'];
        $fila = (string)($env['fila_id'] ?? '');
        if ($fila === '') {
            if ($sit === 'FINALIZANDO') { $this->pedirFinal($env); return $this->envelope($cod) ?? $env; }
            return $env;
        }
        $p = FilaServico::ler($fila, 'copia');
        if ($p === null) {
            // pedido perdido (limpeza da fila): pede de novo
            if ($sit === 'FINALIZANDO') { $this->pedirFinal($env); return $this->envelope($cod) ?? $env; }
            $this->call('CALL sp_doc_assinatura_erro(?,?)', [$cod, 'Pedido ao serviço não encontrado.']);
            return $this->envelope($cod) ?? $env;
        }
        if ($p['status'] === 'ERRO') {
            $this->call('CALL sp_doc_assinatura_erro(?,?)', [$cod, mb_substr((string)($p['erro'] ?? 'Erro no serviço.'), 0, 1000)]);
            return $this->envelope($cod) ?? $env;
        }
        if ($p['status'] !== 'CONCLUIDO' || !is_file((string)$p['saida'])) return $env;
        $etapa = $sit === 'PREPARANDO' ? 'emissao' : 'assinado';
        $nome = str_replace('-', '', (string)$env['codigo']) . '_' . $etapa . '.pdf';
        $destino = self::pasta($this->banco) . DIRECTORY_SEPARATOR . $nome;
        if (!is_file($destino) && !@rename((string)$p['saida'], $destino) && !@copy((string)$p['saida'], $destino)) return $env;
        @unlink((string)$p['saida']);
        $spec = substr((string)$p['saida'], 0, -4) . '.json'; if (is_file($spec)) @unlink($spec);
        $sha = (string)hash_file('sha256', $destino);
        if ($sit === 'PREPARANDO') $this->call('CALL sp_doc_assinatura_emissao(?,?,?,?)', [$cod, $nome, $sha, (int)($p['resultado']['paginas'] ?? 0)]);
        else $this->call('CALL sp_doc_assinatura_final(?,?,?)', [$cod, $nome, $sha]);
        return $this->envelope($cod) ?? $env;
    }

    /** Chamado pelo serviço quando termina um pedido com extra.retorno = assinatura (FilaServico::atender). */
    public static function retornoFila(array $job): void
    {
        $banco = (string)($job['extra']['banco'] ?? '');
        $cod = (int)($job['extra']['codenvelope'] ?? 0);
        if ($banco === '' || $cod < 1 || !preg_match('/^[a-z0-9_]+$/i', $banco)) return;
        $pdo = GreenPortalDatabase::connect(GreenPortalDatabase::env(), $banco, 'GPT');
        $svc = new self($pdo, $banco);
        $env = $svc->envelope($cod);
        if ($env !== null && (string)($env['fila_id'] ?? '') === (string)($job['id'] ?? '')) $svc->politica($svc->sincronizar($env));
    }

    /** Migração 447: envelope criado pela política de documentos que terminou → aplica o resultado (versão, distribuição, revisão). */
    public function politica(array $env): array
    {
        if (trim((string)($env['origem'] ?? '')) === '' || !in_array((string)$env['situacao'], ['CONCLUIDO', 'RECUSADO', 'CANCELADO'], true)) return $env;
        if (!is_file(__DIR__ . '/DocumentoPolitica.php')) return $env;
        try { require_once __DIR__ . '/DocumentoPolitica.php'; DocumentoPolitica::aplicar($this->pdo, $this->banco, $env); }
        catch (Throwable $e) { error_log('VisualizadorAssinatura politica: ' . $e->getMessage()); }
        return $env;
    }

    /** Pede o PDF assinado: o de emissão + rodapé "assinado eletronicamente" (código e QR) + manifesto das assinaturas. */
    private function pedirFinal(array $env): void
    {
        $emissao = $this->arquivo((string)$env['emissao_arquivo']);
        if ($emissao === null) { $this->call('CALL sp_doc_assinatura_erro(?,?)', [(int)$env['codenvelope'], 'PDF de emissão não encontrado.']); return; }
        $sigs = array_values(array_filter($this->signatarios((int)$env['codenvelope']), static fn($s) => $s['situacao'] === 'ASSINADO'));
        $papeis = ['ELABOROU' => 'Elaborou', 'REVISOU' => 'Revisou', 'APROVOU' => 'Aprovou', 'CIENTE' => 'Ciente'];
        $fmt = static fn(?string $s): string => $s ? date('d/m/Y H:i:s', (int)strtotime($s)) : '';
        $documento = (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$env['arquivo']);
        $url = rtrim((string)($env['base_url'] ?? ''), '/');
        $verificar = $url !== '' ? $url . '/principal/verificar_assinatura.php?c=' . rawurlencode((string)$env['codigo']) : '';
        $nomes = implode(', ', array_map(static fn($s) => (string)$s['nome'], $sigs));
        $linhas = [];
        foreach ($sigs as $i => $s) {
            $linhas[] = ['numero' => $i + 1, 'autor' => (string)$s['nome'], 'data' => $fmt($s['assinado_em']), 'situacao' => $papeis[$s['papel']] ?? $s['papel'], 'cor' => '#2f7d5b',
                // migração 447: documento RESTRITO (dados pessoais) — o manifesto sai sem o IP
                'texto' => 'Assinado eletronicamente com a senha do usuário no GreenPortal' . (($env['classificacao'] ?? '') === 'RESTRITA' ? '' : ' · IP ' . ($s['ip'] ?: '-')) . "\nHash da assinatura (SHA-256): " . $s['hash_assinatura']];
        }
        $spec = [
            'marcas' => [], 'rotulos' => [], 'itens' => [],
            'rodape' => ['texto' => 'Documento assinado eletronicamente no GreenPortal por ' . $nomes . ' · Código ' . $env['codigo'] . ($verificar !== '' ? ' · Verifique em ' . $verificar : ''),
                'qr' => $verificar !== '' ? $verificar : null],
            'resumo' => ['titulo' => 'Manifesto de assinaturas', 'subtitulo' => $documento . ' · Código ' . $env['codigo'] . ' · ' . count($sigs) . ' assinatura(s)',
                'pagina' => 'Página', 'vazio' => '-',
                'intro' => [
                    'Documento: ' . (string)($env['titulo'] ?: $documento) . ' (' . (int)$env['emissao_paginas'] . ' página(s) antes deste manifesto).',
                    'Solicitado por ' . $env['nome_criado_por'] . ' em ' . $fmt($env['criado_em']) . ' · Fluxo ' . ($env['modo'] === 'PARALELO' ? 'paralelo' : 'sequencial') . '.',
                    'SHA-256 do PDF de emissão (o conteúdo assinado): ' . $env['emissao_sha256'],
                    'Assinatura eletrônica interna: cada signatário confirmou a assinatura com a própria senha de acesso ao GreenPortal. Os hashes das assinaturas são encadeados; qualquer alteração no documento ou nas assinaturas é detectada na verificação' . ($verificar !== '' ? ' (' . $verificar . ').' : '.'),
                ],
                'linhas' => $linhas],
        ];
        $this->pedir($env, $emissao, $spec, 'ASSINADO', 'FINALIZANDO');
    }

    // ------------------------------------------------------------------ assinar, recusar, cancelar
    /** Signatário do usuário logado com assinatura liberada no envelope (ou null). */
    public function minhaVez(array $env): ?array
    {
        if ($env['situacao'] !== 'EM_ANDAMENTO') return null;
        foreach ($this->signatarios((int)$env['codenvelope']) as $s) if ((int)$s['codusuario'] === $this->usuario && $s['situacao'] === 'PENDENTE') return $s;
        return null;
    }

    /**
     * Assina. $ctx: ip, navegador. Confere a senha (UsuarioContaService::senhaConfere) e calcula o hash encadeado.
     * @throws InvalidArgumentException (vez | senha)
     */
    public function assinar(array $env, string $senha, int $paginas, array $ctx): array
    {
        require_once __DIR__ . '/UsuarioContaService.php';
        $s = $this->minhaVez($env);
        if ($s === null) throw new InvalidArgumentException('vez');
        if (!(new UsuarioContaService($this->pdo, $this->usuario))->senhaConfere($senha)) throw new InvalidArgumentException('senha');
        $anterior = '';
        $feitas = array_values(array_filter($this->signatarios((int)$env['codenvelope']), static fn($x) => $x['situacao'] === 'ASSINADO' && $x['hash_assinatura']));
        usort($feitas, static fn($a, $b) => [(string)$a['assinado_em'], (int)$a['codsignatario']] <=> [(string)$b['assinado_em'], (int)$b['codsignatario']]);
        if ($feitas) $anterior = (string)end($feitas)['hash_assinatura'];
        $quando = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');
        $dados = ['codigo' => (string)$env['codigo'], 'documento' => (string)$env['arquivo'], 'emissao_sha256' => (string)$env['emissao_sha256'],
            'ordem' => (int)$s['ordem'], 'codusuario' => $this->usuario, 'nome' => (string)$s['nome'], 'papel' => (string)$s['papel'],
            'assinado_em' => $quando, 'ip' => (string)($ctx['ip'] ?? ''), 'anterior' => $anterior];
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hash = hash('sha256', $json);
        $novo = $this->call('CALL sp_doc_assinatura_assinar(?,?,?,?,?,?,?)', [(int)$s['codsignatario'], mb_substr((string)($ctx['ip'] ?? ''), 0, 45),
            mb_substr((string)($ctx['navegador'] ?? ''), 0, 255), $json, $hash, max(0, $paginas), $quando])[0] ?? $env;
        if (($novo['situacao'] ?? '') === 'FINALIZANDO') { $this->pedirFinal($novo); $novo = $this->envelope((int)$env['codenvelope']) ?? $novo; }
        return ['envelope' => $novo, 'hash' => $hash, 'assinado_em' => $quando];
    }

    public function recusar(array $env, string $motivo, string $ip): array
    {
        $s = $this->minhaVez($env);
        if ($s === null) throw new InvalidArgumentException('vez');
        return $this->politica($this->call('CALL sp_doc_assinatura_recusar(?,?,?)', [(int)$s['codsignatario'], mb_substr($motivo, 0, 500), mb_substr($ip, 0, 45)])[0] ?? $env);
    }

    public function cancelar(array $env, string $motivo, string $ip): array
    {
        return $this->politica($this->call('CALL sp_doc_assinatura_cancelar(?,?,?,?,?)', [(int)$env['codenvelope'], $this->usuario, mb_substr($this->nome, 0, 150), mb_substr($motivo, 0, 500), mb_substr($ip, 0, 45)])[0] ?? $env);
    }

    public function evento(int $cod, string $acao, array $detalhe, string $ip): void
    {
        try { $this->call('CALL sp_doc_assinatura_evento(?,?,?,?,?,?)', [$cod, mb_substr($acao, 0, 20), json_encode($detalhe, JSON_UNESCAPED_UNICODE), $this->usuario ?: null, mb_substr($this->nome, 0, 150), mb_substr($ip, 0, 45)]); }
        catch (Throwable $e) { error_log('assinatura evento: ' . $e->getMessage()); }
    }

    // ------------------------------------------------------------------ verificação
    /**
     * Integridade do envelope: cada assinatura confere com o seu hash e com o hash da anterior; os PDFs guardados conferem com os
     * SHA-256 gravados. Devolve ['ok' => bool, 'assinaturas' => [codsignatario => bool], 'emissao' => bool|null, 'assinado' => bool|null].
     */
    public function integridade(array $env, ?array $sigs = null): array
    {
        $sigs = $sigs ?? $this->signatarios((int)$env['codenvelope']);
        $feitas = array_values(array_filter($sigs, static fn($x) => $x['situacao'] === 'ASSINADO'));
        usort($feitas, static fn($a, $b) => [(string)$a['assinado_em'], (int)$a['codsignatario']] <=> [(string)$b['assinado_em'], (int)$b['codsignatario']]);
        $ok = true; $res = []; $anterior = '';
        foreach ($feitas as $s) {
            $d = json_decode((string)$s['dados'], true);
            $bom = is_array($d) && hash('sha256', (string)$s['dados']) === (string)$s['hash_assinatura'] && (string)($d['anterior'] ?? '') === $anterior
                && (string)($d['emissao_sha256'] ?? '') === (string)$env['emissao_sha256'] && (int)($d['codusuario'] ?? 0) === (int)$s['codusuario'];
            $res[(int)$s['codsignatario']] = $bom;
            $ok = $ok && $bom;
            $anterior = (string)$s['hash_assinatura'];
        }
        $em = $this->arquivo((string)$env['emissao_arquivo']);
        $emissao = $env['emissao_sha256'] ? ($em !== null && hash_file('sha256', $em) === (string)$env['emissao_sha256']) : null;
        $fi = $this->arquivo((string)$env['final_arquivo']);
        $assinado = $env['final_sha256'] ? ($fi !== null && hash_file('sha256', $fi) === (string)$env['final_sha256']) : null;
        return ['ok' => $ok && $emissao !== false && $assinado !== false, 'assinaturas' => $res, 'emissao' => $emissao, 'assinado' => $assinado];
    }

    /** Envelope cujo PDF assinado (ou de emissão) tem este SHA-256 (verificação de um arquivo enviado). */
    public function porHash(string $sha256): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $sha256)) return null;
        foreach (['final_sha256' => 'ASSINADO', 'emissao_sha256' => 'EMISSAO'] as $campo => $qual) {
            foreach ($this->selecionar('vw_doc_assinatura_envelopes', [$campo => $sha256], 5) as $r) if ((string)$r[$campo] === $sha256) return $r + ['_qual' => $qual];
        }
        return null;
    }

    // ------------------------------------------------------------------ telas
    /**
     * Tela Assinaturas de documentos. A_ASSINAR = minhas assinaturas liberadas; ASSINADOS = as que eu assinei; SOLICITADOS = envelopes
     * que eu criei; TODOS = todos (só com Visualizar). $registroOk confere se o usuário ainda pode ver o registro do GED.
     */
    public function painel(string $filtro, array $perm, callable $registroOk, int $limite = 3000): array
    {
        $envs = [];
        if (in_array($filtro, ['A_ASSINAR', 'ASSINADOS'], true)) {
            $sit = $filtro === 'A_ASSINAR' ? 'PENDENTE' : 'ASSINADO';
            foreach ($this->selecionar('vw_doc_assinatura_signatarios', ['codusuario' => $this->usuario, 'situacao' => $sit], 5000) as $s) {
                if ($filtro === 'A_ASSINAR' && $s['situacao_envelope'] !== 'EM_ANDAMENTO') continue;
                $envs[(int)$s['codenvelope']] = ['papel' => $s['papel'], 'assinado_em' => $s['assinado_em']];
            }
            $lista = [];
            foreach (array_keys($envs) as $cod) { $e = $this->envelope($cod); if ($e) $lista[] = $e; }
        } elseif ($filtro === 'SOLICITADOS') {
            $lista = $this->selecionar('vw_doc_assinatura_envelopes', ['criado_por' => $this->usuario], 5000);
        } else {
            if (!$perm['ver_todas']) return [];
            $lista = $this->selecionar('vw_doc_assinatura_envelopes', [], 20000);
        }
        $out = []; $ok = [];
        usort($lista, static fn($a, $b) => (int)$b['codenvelope'] <=> (int)$a['codenvelope']);
        foreach ($lista as $e) {
            $k = $e['tipo'] . '|' . $e['valor'];
            if (!($ok[$k] ??= (bool)$registroOk((string)$e['tipo'], (int)$e['valor']))) continue;
            $out[] = $this->publico($e) + ['meu_papel' => $envs[(int)$e['codenvelope']]['papel'] ?? null, 'meu_assinado_em' => $envs[(int)$e['codenvelope']]['assinado_em'] ?? null];
            if (count($out) >= $limite) break;
        }
        return $out;
    }

    public function publico(array $e, ?array $sigs = null, array $perm = []): array
    {
        $r = [
            'codenvelope' => (int)$e['codenvelope'], 'codigo' => (string)$e['codigo'], 'tipo' => (string)$e['tipo'], 'valor' => (int)$e['valor'], 'arquivo' => (string)$e['arquivo'],
            'documento' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', (string)$e['arquivo']), 'titulo' => (string)($e['titulo'] ?? ''),
            'mensagem' => (string)($e['mensagem'] ?? ''), 'modo' => (string)$e['modo'], 'exige_leitura' => (int)$e['exige_leitura'] === 1, 'prazo' => (string)($e['prazo'] ?? ''),
            'situacao' => (string)$e['situacao'], 'erro' => (string)($e['erro'] ?? ''), 'emissao_sha256' => (string)($e['emissao_sha256'] ?? ''), 'emissao_paginas' => (int)($e['emissao_paginas'] ?? 0),
            'final_sha256' => (string)($e['final_sha256'] ?? ''), 'carimbos' => (int)($e['carimbos'] ?? 0),
            'criado_por' => (int)$e['criado_por'], 'nome_criado_por' => (string)($e['nome_criado_por'] ?? ''), 'criado_em' => (string)$e['criado_em'],
            'concluido_em' => (string)($e['concluido_em'] ?? ''), 'cancelado_por' => (string)($e['nome_cancelado_por'] ?? ''), 'cancelado_em' => (string)($e['cancelado_em'] ?? ''),
            'motivo' => (string)($e['motivo'] ?? ''), 'total' => (int)($e['total_signatarios'] ?? 0), 'assinados' => (int)($e['assinados'] ?? 0),
            'url' => self::url((string)$e['tipo'], (int)$e['valor'], (string)$e['arquivo']),
        ];
        if ($sigs !== null) {
            $r['signatarios'] = array_map(static fn($s) => ['codsignatario' => (int)$s['codsignatario'], 'ordem' => (int)$s['ordem'], 'codusuario' => (int)$s['codusuario'],
                'nome' => (string)$s['nome'], 'papel' => (string)$s['papel'], 'situacao' => (string)$s['situacao'], 'liberado_em' => (string)($s['liberado_em'] ?? ''),
                'assinado_em' => (string)($s['assinado_em'] ?? ''), 'ip' => self::veIp() ? (string)($s['ip'] ?? '') : '', 'hash' => (string)($s['hash_assinatura'] ?? ''),
                'paginas_vistas' => $s['paginas_vistas'] === null ? null : (int)$s['paginas_vistas'], 'motivo' => (string)($s['motivo'] ?? '')], $sigs);
            $r['pode_cancelar'] = $perm ? $this->podeCancelar($e, $perm) : false;
        }
        return $r;
    }

    /** Endereço do visualizador (relativo a principal/). */
    public static function url(string $tipo, int $valor, string $arquivo): string
    {
        $u = 'api/gestao_arquivos.php?' . http_build_query(['tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'action' => 'visualizar']);
        return 'visualizador.php?' . http_build_query(['u' => $u]);
    }
}
