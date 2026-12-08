<?php
declare(strict_types=1);

require_once __DIR__ . '/AlertaTextos.php';

final class AlertasService
{
    public function __construct(private PDO $pdo, private int $codusuario)
    {
    }

    private function call(string $procedure, array $params): array
    {
        $statement = $this->pdo->prepare($procedure);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $statement->closeCursor();
        return $rows;
    }

    public function listar(int $limite = 50): array
    {
        $alerts = $this->call('CALL sp_crud_select(:tabela, :filtros, NULL, :limite, 0)', [
            'tabela' => 'vw_alertas_grid',
            'filtros' => json_encode(['codusuario' => $this->codusuario], JSON_UNESCAPED_UNICODE),
            'limite' => max(1, min(500, $limite)),
        ]);
        usort($alerts, static function (array $a, array $b): int {
            $dateA = (string)($a['criado_em'] ?? $a['data_criacao'] ?? '');
            $dateB = (string)($b['criado_em'] ?? $b['data_criacao'] ?? '');
            $comparison = strcmp($dateB, $dateA);
            return $comparison !== 0
                ? $comparison
                : ((int)($b['codalerta'] ?? 0) <=> (int)($a['codalerta'] ?? 0));
        });
        // Onda 2 de idiomas: título e mensagem no idioma do usuário (os alertas são gravados em português)
        $alerts = array_map(static fn(array $a): array => AlertaTextos::linhaAlerta($a), $alerts);
        return $this->identificarAnaliseIa($alerts);
    }

    /**
     * 08/12/2026 (reunião com o Ricardo): o alerta da análise de IA do requisito não dizia de qual lei era, e o pedido estava sem
     * acentos ("Analise"). Os alertas são gravados pelas procedures sp_ia_potencial_*; aqui, na hora de mostrar, o título ganha
     * "— <lei> · <unidade>" (lidos do pedido em ml_potenciais_solicitacoes) e o texto em português ganha os acentos. Vale também
     * para os alertas já gravados.
     */
    private function identificarAnaliseIa(array $alerts): array
    {
        $ids = [];
        foreach ($alerts as $a) foreach (['link', 'link_status'] as $c) if (preg_match('/ia_potenciais_resultado\.php\?codsolicitacao=(\d+)/', (string)($a[$c] ?? ''), $m)) $ids[(int)$m[1]] = true;
        if (!$ids) return $alerts;
        $rotulo = [];
        try {
            foreach ($this->call('CALL sp_crud_select(:tabela, :filtros, NULL, 2000, 0)', ['tabela' => 'ml_potenciais_solicitacoes', 'filtros' => json_encode(['codusuario' => $this->codusuario])]) as $r) {
                if (!isset($ids[(int)($r['codsolicitacao'] ?? 0)])) continue;
                $ctx = json_decode((string)($r['contexto_json'] ?? ''), true);
                $txt = trim(implode(' · ', array_filter([trim((string)($ctx['CODIGO'] ?? '')), trim((string)($ctx['UNIDADE'] ?? ''))])));
                if ($txt !== '') $rotulo[(int)$r['codsolicitacao']] = $txt;
            }
        } catch (Throwable) { return $alerts; }
        $acentos = ['Analise de IA solicitada' => 'Análise de IA solicitada', 'A analise foi colocada na fila e sera processada em segundo plano.' => 'A análise foi colocada na fila e será processada em segundo plano.'];
        foreach ($alerts as $i => $a) {
            foreach (['titulo', 'mensagem'] as $c) if (isset($a[$c]) && isset($acentos[(string)$a[$c]])) $alerts[$i][$c] = $acentos[(string)$a[$c]];
            $id = 0;
            foreach (['link', 'link_status'] as $c) if (preg_match('/ia_potenciais_resultado\.php\?codsolicitacao=(\d+)/', (string)($a[$c] ?? ''), $m)) { $id = (int)$m[1]; break; }
            if ($id && isset($rotulo[$id]) && isset($alerts[$i]['titulo']) && !str_contains((string)$alerts[$i]['titulo'], $rotulo[$id])) $alerts[$i]['titulo'] = (string)$alerts[$i]['titulo'] . ' — ' . $rotulo[$id];
        }
        return $alerts;
    }

    /** Marca como lido um alerta do próprio usuário (abriu o link). */
    public function marcarLido(int $codalerta): bool
    {
        if ($codalerta <= 0) return false;
        $doUsuario = $this->call('CALL sp_crud_select(:tabela, :filtros, NULL, 1, 0)', [
            'tabela' => 'vw_alertas_grid',
            'filtros' => json_encode(['codusuario' => $this->codusuario, 'codalerta' => $codalerta], JSON_UNESCAPED_UNICODE),
        ]);
        if (!$doUsuario || (int)($doUsuario[0]['codalerta'] ?? 0) !== $codalerta) return false;
        if ((int)($doUsuario[0]['lido'] ?? 0) === 1) return true;
        $this->call('CALL sp_crud_update(:tabela, :chave, :dados)', [
            'tabela' => 'alertas',
            'chave' => json_encode(['codalerta' => $codalerta], JSON_UNESCAPED_UNICODE),
            'dados' => json_encode(['lido' => 1], JSON_UNESCAPED_UNICODE),
        ]);
        return true;
    }

    public function limpar(): int
    {
        $alerts = $this->listar(500);
        foreach ($alerts as $alert) {
            $this->call('CALL sp_crud_delete(:tabela, :chave)', [
                'tabela' => 'alertas',
                'chave' => json_encode(['codalerta' => (int)$alert['codalerta']], JSON_UNESCAPED_UNICODE),
            ]);
        }
        return count($alerts);
    }
}
