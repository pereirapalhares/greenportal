<?php
declare(strict_types=1);

require_once __DIR__ . '/IaTaximetro.php';
require_once __DIR__ . '/InteligenciaArtificialDocumento.php';

/**
 * Fila dos potenciais de gestão por IA do Módulo Legal (ml_potenciais_solicitacoes, migrações 138, 140, 144 e 177).
 *
 * 07/12/2026: o processamento tinha ficado sem dono. O serviço HTTP legado (services/InteligenciaArtificialService.php) foi
 * desativado e o serviço "ia" do orquestrador (INTELIGENCIA_ARTIFICIAL) só atendia a fila green_ia_document_jobs; os pedidos
 * de "Solicitar análise" dos Requisitos legais ficavam PENDENTE para sempre. Agora o serviço "ia" chama esta classe.
 *
 * Regras (docs/estabilidade_servico_ia_diretrizes.md):
 * - PROCESSANDO há mais de 30 min volta para PENDENTE (sp_ia_potencial_recuperar_expiradas);
 * - falha temporária (comunicação, HTTP 408/409/425/429/5xx): até 3 tentativas com espera crescente;
 * - a resposta precisa de um objeto JSON com "potenciais"; item sem título ou com tipo fora do catálogo é descartado;
 *   confiança limitada a 0–100; idioma do conteúdo = idioma da solicitação;
 * - a IA só grava sugestões (sp_ia_potencial_concluir, que também cria o alerta de pronto ou de erro); nada é convertido.
 * - pedido com mais de DIAS_VALIDADE dias termina em ERRO sem alerta (pedidos esquecidos de quando a fila não rodava).
 * - (467) concluída a análise, os potenciais são encaminhados a quem aprova cada pilar (IaPotencialEncaminhamento).
 */
final class IaPotencialFila
{
    public const PROMPT = 'ML_REQUISITO_LEGAL';
    public const TIPO_TAXIMETRO = 'ML_POTENCIAIS';
    public const DIAS_VALIDADE = 7;
    private const TIPOS = ['LICENCA', 'MONITORAMENTO', 'TREINAMENTO', 'INFRAESTRUTURA', 'CONTROLE', 'INFLUENCIA'];
    private const MAX_CONTEXTO = 30000;

    public function __construct(private readonly PDO $pdo, private readonly string $processador = 'GreenPortalIaWorker') {}

    public static function disponivel(PDO $pdo): bool
    {
        try {
            $s = $pdo->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME IN ('sp_ia_potencial_proxima_solicitacao','sp_ia_potencial_concluir')");
            return (int)$s->fetchColumn() === 2;
        } catch (Throwable) {
            return false;
        }
    }

    /** Processa até $limite pedidos; devolve quantos terminaram (pronto ou erro). */
    public function processar(int $limite = 2): int
    {
        if (!self::disponivel($this->pdo)) return 0;
        $this->recuperarExpiradas();
        $feitos = 0;
        while ($feitos < $limite && ($pedido = $this->reservar()) !== null) {
            $id = (int)$pedido['codsolicitacao'];
            try {
                $idade = time() - (int)strtotime((string)($pedido['solicitada_em'] ?? 'now'));
                if ($idade > self::DIAS_VALIDADE * 86400) {
                    $this->erroSemAlerta($id, 'Pedido antigo (mais de ' . self::DIAS_VALIDADE . ' dias na fila, de quando o serviço não atendia esta fila). Peça a análise de novo no requisito legal.');
                    $feitos++;
                    continue;
                }
                require_once __DIR__ . '/IaConfiguracao.php';
                if (!IaConfiguracao::ligada($this->pdo)) throw new RuntimeException('A IA está desligada para esta empresa.');
                $idioma = in_array((string)$pedido['idioma'], ['pt', 'en', 'es'], true) ? (string)$pedido['idioma'] : 'pt';
                $contexto = json_decode((string)($pedido['contexto_json'] ?? '{}'), true);
                $contexto = is_array($contexto) ? $contexto : [];
                $prompt = $this->prompt($idioma);
                $texto = $this->texto($contexto);
                IaTaximetro::contexto($this->pdo, ['tipo' => self::TIPO_TAXIMETRO, 'entidade' => 'ml_potenciais_solicitacoes', 'registro' => (string)$id, 'codusuario' => (int)($pedido['codusuario'] ?? 0), 'origem' => 'FILA']);
                $r = $this->chamarComTentativas($texto, $prompt, $idioma);
                $itens = $this->normalizar($r['sugestao'] ?? [], $idioma, (int)($contexto['CODLEGISLACAO'] ?? 0));
                $this->concluir($id, 'CONCLUIDA', ['potenciais' => $itens], null);
                // Migração 467 (09/12/2026): os potenciais vão para quem aprova cada pilar no perfil de atribuições
                try { require_once __DIR__ . '/IaPotencialEncaminhamento.php'; IaPotencialEncaminhamento::encaminhar($this->pdo, $id); }
                catch (Throwable $e3) { error_log('[ia potenciais] encaminhar ' . $id . ': ' . $e3->getMessage()); }
            } catch (Throwable $e) {
                $msg = mb_substr($e->getMessage(), 0, 900, 'UTF-8');
                error_log('[ia potenciais] solicitação ' . $id . ': ' . $msg);
                try { $this->concluir($id, 'ERRO', ['potenciais' => []], $msg); } catch (Throwable $e2) { error_log('[ia potenciais] concluir ' . $id . ': ' . $e2->getMessage()); }
            } finally {
                IaTaximetro::limpar();
            }
            $feitos++;
        }
        return $feitos;
    }

    private function recuperarExpiradas(): void
    {
        try { $s = $this->pdo->prepare('CALL sp_ia_potencial_recuperar_expiradas(30)'); $s->execute(); $s->closeCursor(); }
        catch (Throwable $e) { error_log('[ia potenciais] recuperar: ' . $e->getMessage()); }
    }

    private function reservar(): ?array
    {
        $this->pdo->prepare('SET @ia_processador = :p')->execute(['p' => substr($this->processador, 0, 150)]);
        $s = $this->pdo->prepare('CALL sp_ia_potencial_proxima_solicitacao()');
        $s->execute();
        $r = $s->fetch(PDO::FETCH_ASSOC);
        $s->closeCursor();
        return ($r && !empty($r['codsolicitacao'])) ? $r : null;
    }

    private function concluir(int $id, string $status, array $dados, ?string $erro): void
    {
        $s = $this->pdo->prepare('CALL sp_ia_potencial_concluir(:id, :status, :json, :erro)');
        $s->execute(['id' => $id, 'status' => $status, 'json' => json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'erro' => $erro]);
        $s->closeCursor();
    }

    private function erroSemAlerta(int $id, string $erro): void
    {
        try {
            $s = $this->pdo->prepare('CALL sp_ia_potencial_marcar_erro_sem_alerta(:id, :erro)');
            $s->execute(['id' => $id, 'erro' => $erro]);
            $s->closeCursor();
        } catch (Throwable) {
            $this->concluir($id, 'ERRO', ['potenciais' => []], $erro);
        }
    }

    private function prompt(string $idioma): string
    {
        $s = $this->pdo->prepare('CALL sp_ia_prompt_obter(?, ?)');
        $s->execute([self::PROMPT, $idioma]);
        $r = $s->fetch(PDO::FETCH_ASSOC) ?: [];
        $s->closeCursor();
        $p = trim((string)($r['prompt'] ?? ''));
        if ($p === '') throw new RuntimeException('Prompt ' . self::PROMPT . ' não configurado (Configurações › Prompts de IA).');
        return $p . "\n\nTipos aceitos em tipo_potencial: " . implode(', ', self::TIPOS) . '. confianca_ia de 0 a 100.';
    }

    /** O que vai para a IA: o que a tela mandou (colunas do grid) e a linha completa do requisito na unidade, quando existir. */
    private function texto(array $contexto): string
    {
        $linhas = ["REQUISITO LEGAL (colunas da tela):"];
        foreach ($contexto as $k => $v) if (is_scalar($v) && trim((string)$v) !== '') $linhas[] = $k . ': ' . trim((string)$v);
        $leg = (int)($contexto['CODLEGISLACAO'] ?? 0);
        if ($leg > 0) {
            try {
                $filtros = ['CODLEGISLACAO' => $leg];
                if ((int)($contexto['CODUNIDADE'] ?? 0) > 0) $filtros['CODUNIDADE'] = (int)$contexto['CODUNIDADE'];
                $s = $this->pdo->prepare('CALL sp_crud_select(:t, :f, NULL, 1, 0)');
                $s->execute(['t' => 'vw_modulolegal_requisitos_grid', 'f' => json_encode($filtros)]);
                $row = $s->fetch(PDO::FETCH_ASSOC) ?: [];
                $s->closeCursor();
                if ($row) {
                    $linhas[] = '';
                    $linhas[] = 'DADOS DO REQUISITO NO CADASTRO:';
                    foreach ($row as $k => $v) {
                        if (!is_scalar($v)) continue;
                        $v = trim(strip_tags(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                        if ($v === '' || isset($contexto[$k])) continue;
                        $linhas[] = $k . ': ' . $v;
                    }
                }
            } catch (Throwable $e) {
                error_log('[ia potenciais] contexto ' . $leg . ': ' . $e->getMessage());
            }
        }
        $t = implode("\n", $linhas);
        return mb_substr($t, 0, self::MAX_CONTEXTO, 'UTF-8');
    }

    private function chamarComTentativas(string $texto, string $prompt, string $idioma): array
    {
        $ultimo = null;
        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            try {
                return InteligenciaArtificialDocumento::analisar($texto, $prompt, $idioma);
            } catch (Throwable $e) {
                $ultimo = $e;
                $m = $e->getMessage();
                $temporaria = str_contains($m, 'Falha na comunicação') || preg_match('/HTTP (408|409|425|429|5\d\d)/', $m) === 1;
                if (!$temporaria || $tentativa === 3) throw $e;
                sleep(3 * $tentativa);
            }
        }
        throw $ultimo ?? new RuntimeException('Falha na IA.');
    }

    private function normalizar(mixed $dados, string $idioma, int $codLegislacao): array
    {
        if (!is_array($dados) || !array_key_exists('potenciais', $dados) || !is_array($dados['potenciais'])) {
            throw new RuntimeException('A IA respondeu fora do contrato (sem a lista "potenciais").');
        }
        $saida = [];
        foreach ($dados['potenciais'] as $p) {
            if (!is_array($p)) continue;
            $tipo = strtoupper(trim((string)($p['tipo_potencial'] ?? '')));
            $titulo = trim((string)($p['titulo'] ?? ''));
            if ($titulo === '' || !in_array($tipo, self::TIPOS, true)) continue;
            $conf = is_numeric($p['confianca_ia'] ?? null) ? (float)$p['confianca_ia'] : null;
            if ($conf !== null) {
                if ($conf > 0 && $conf <= 1) $conf *= 100;
                $conf = round(max(0.0, min(100.0, $conf)), 2);
            }
            $saida[] = [
                'codrequisitolegal' => $codLegislacao > 0 ? $codLegislacao : null,
                'tipo_potencial' => $tipo,
                'titulo' => mb_substr($titulo, 0, 500, 'UTF-8'),
                'descricao' => mb_substr(trim((string)($p['descricao'] ?? '')), 0, 4000, 'UTF-8'),
                'justificativa_ia' => mb_substr(trim((string)($p['justificativa_ia'] ?? '')), 0, 4000, 'UTF-8'),
                'confianca_ia' => $conf,
                'idioma_conteudo' => $idioma,
            ];
            if (count($saida) >= 30) break;
        }
        return $saida;
    }
}
