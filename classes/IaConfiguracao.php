<?php
declare(strict_types=1);

/**
 * Configuração de IA por empresa (migração 435, 02/12/2026). Fica no banco da empresa (ia_config, lida por vw_ia_config):
 *   IA_LIGADA       1/0  — desligada: nenhum pedido novo de IA (IaTaximetro::exigirDisponivel); os que já estão na fila terminam;
 *   MODELO          ''   — modelo da OpenAI usado pela empresa; vazio = padrão do sistema (GPT_AI_MODEL do .env);
 *   PLANO_LIGADO    1/0  — Meu plano da semana (Home);
 *   PLANO_EMAIL     0/1  — e-mail do plano às segundas (começa desligado, decisão do usuário de 02/12);
 *   PLANO_USUARIOS  ''   — piloto: códigos de usuário separados por vírgula; vazio = todos;
 *   AGENTES_DESLIGADOS '' — migração 464 (08/12/2026): agentes de IA desligados (tipos de IaTaximetro::TIPOS, separados por vírgula;
 *                          vazio = todos ligados). Pedido novo de um agente desligado é recusado; os que já estão na fila terminam.
 * Só o perfil ADMINISTRADOR altera (Administração › Consumo de IA › Configuração, api/ia_consumo.php → sp_ia_config_salvar).
 * Banco sem a migração 435: tudo como antes (IA ligada, modelo padrão, plano desligado).
 */
final class IaConfiguracao
{
    public const PADRAO = ['IA_LIGADA' => 1, 'MODELO' => '', 'PLANO_LIGADO' => 0, 'PLANO_EMAIL' => 0, 'PLANO_USUARIOS' => '', 'AGENTES_DESLIGADOS' => [], 'INSTALADA' => false];
    /** Os serviços ficam horas no ar: a configuração é relida a cada minuto. */
    private const VALIDADE_SEG = 60;

    /** @var array<string, array{0:int, 1:array}> chave do banco => [lido em, configuração] */
    private static array $cache = [];

    /** @return array{IA_LIGADA:int, MODELO:string, PLANO_LIGADO:int, PLANO_EMAIL:int, PLANO_USUARIOS:string, INSTALADA:bool} */
    public static function ler(PDO $pdo): array
    {
        $chave = self::chave($pdo);
        if (isset(self::$cache[$chave]) && time() - self::$cache[$chave][0] < self::VALIDADE_SEG) return self::$cache[$chave][1];
        $cfg = self::PADRAO;
        try {
            $r = $pdo->query('SELECT * FROM vw_ia_config')->fetch(PDO::FETCH_ASSOC) ?: []; // * : a coluna AGENTES_DESLIGADOS só existe depois da 464
            $cfg = ['IA_LIGADA' => (int)($r['IA_LIGADA'] ?? 1) === 1 ? 1 : 0, 'MODELO' => trim((string)($r['MODELO'] ?? '')),
                'PLANO_LIGADO' => (int)($r['PLANO_LIGADO'] ?? 1) === 1 ? 1 : 0, 'PLANO_EMAIL' => (int)($r['PLANO_EMAIL'] ?? 0) === 1 ? 1 : 0,
                'PLANO_USUARIOS' => trim((string)($r['PLANO_USUARIOS'] ?? '')), 'AGENTES_DESLIGADOS' => self::lista((string)($r['AGENTES_DESLIGADOS'] ?? '')),
                'INSTALADA' => true];
        } catch (Throwable) {
            // banco sem a migração 435
        }
        self::$cache[$chave] = [time(), $cfg];
        return $cfg;
    }

    /** IA ligada na empresa; com $tipo (tipo do taxímetro), também o agente ligado (migração 464). */
    public static function ligada(PDO $pdo, ?string $tipo = null): bool
    {
        $c = self::ler($pdo);
        if ($c['IA_LIGADA'] !== 1) return false;
        return $tipo === null || trim($tipo) === '' || !in_array(strtoupper(trim($tipo)), $c['AGENTES_DESLIGADOS'], true);
    }

    /** Só o agente (sem olhar a chave geral). */
    public static function agenteLigado(PDO $pdo, string $tipo): bool
    {
        return !in_array(strtoupper(trim($tipo)), self::ler($pdo)['AGENTES_DESLIGADOS'], true);
    }

    /** "A,B" => ['A', 'B'] (maiúsculas, sem repetidos). @return list<string> */
    public static function lista(string $v): array
    {
        $out = [];
        foreach (explode(',', strtoupper($v)) as $x) { $x = trim($x); if ($x !== '' && preg_match('/^[A-Z0-9_]{2,40}$/', $x)) $out[$x] = true; }
        return array_keys($out);
    }

    /** Modelo da empresa ou o padrão recebido (o do .env). */
    public static function modelo(PDO $pdo, string $padrao): string
    {
        $m = self::ler($pdo)['MODELO'];
        return $m !== '' ? $m : $padrao;
    }

    /** O plano da semana vale para este usuário? (ligado na empresa e, no piloto, o usuário na lista) */
    public static function planoPara(PDO $pdo, int $usuario): bool
    {
        $c = self::ler($pdo);
        if (!$c['INSTALADA'] || $c['PLANO_LIGADO'] !== 1 || $usuario < 1) return false;
        if ($c['PLANO_USUARIOS'] === '') return true;
        return in_array($usuario, array_map('intval', explode(',', $c['PLANO_USUARIOS'])), true);
    }

    /** Grava uma chave (só o ADMINISTRADOR chega aqui; a API confere). @return array{CHAVE:string, VALOR_ANTES:?string, VALOR_DEPOIS:string, ALTERADO:int} */
    public static function salvar(PDO $pdo, string $chave, string $valor, string $motivo, int $usuario, string $nome): array
    {
        $chave = strtoupper(trim($chave));
        if ($chave === 'MODELO' && trim($valor) !== '' && !in_array(trim($valor), self::modelosDisponiveis(), true)) {
            throw new DomainException('Modelo sem preço cadastrado em Preços e câmbio: cadastre o preço antes de escolhê-lo.');
        }
        $s = $pdo->prepare('CALL sp_ia_config_salvar(?, ?, ?, ?, ?)');
        try {
            $s->execute([$chave, trim($valor), mb_substr(trim($motivo), 0, 500), $usuario, mb_substr($nome, 0, 150)]);
        } catch (PDOException $e) {
            // mensagens da procedure (SIGNAL 45000) vão para a tela
            if ((string)$e->getCode() === '45000' && preg_match('/\b1644\b.*?:?\s*(.+)$/s', $e->getMessage(), $m)) throw new DomainException(trim($m[1]));
            throw $e;
        }
        $r = $s->fetch(PDO::FETCH_ASSOC) ?: [];
        while ($s->nextRowset()) {}
        $s->closeCursor();
        unset(self::$cache[self::chave($pdo)]);
        return $r;
    }

    /** Modelos com preço ativo na tabela do taxímetro (universal), sem a linha "*". @return list<string> */
    public static function modelosDisponiveis(): array
    {
        require_once __DIR__ . '/IaTaximetro.php';
        $out = [];
        foreach (IaTaximetro::precos() as $p) {
            $m = trim((string)($p['MODELO'] ?? ''));
            if ($m === '' || $m === '*' || (int)($p['ATIVO'] ?? 0) !== 1 || (string)($p['VIGENTE_DESDE'] ?? '') > date('Y-m-d')) continue;
            if (preg_match('/embedding|whisper|tts|dall-e|moderation/i', $m)) continue; // só modelos de conversa (a busca pelo sentido usa o de vetores)
            $out[$m] = true;
        }
        $out = array_keys($out);
        sort($out);
        return $out;
    }

    /** Preço vigente de cada modelo (US$ por 1 milhão de tokens), para mostrar ao lado da escolha. @return array<string, array{entrada:float, saida:float}> */
    public static function precosVigentes(): array
    {
        require_once __DIR__ . '/IaTaximetro.php';
        $out = [];
        foreach (self::modelosDisponiveis() as $m) {
            $p = IaTaximetro::preco($m, date('Y-m-d'));
            if ($p && (string)$p['MODELO'] !== '*') $out[$m] = ['entrada' => (float)$p['USD_ENTRADA'], 'saida' => (float)$p['USD_SAIDA']];
        }
        return $out;
    }

    public static function limparCache(): void
    {
        self::$cache = [];
    }

    /** @var array<int, string> spl_object_id => banco */
    private static array $bancos = [];

    private static function chave(PDO $pdo): string
    {
        $id = spl_object_id($pdo);
        if (!isset(self::$bancos[$id])) {
            try { $b = strtolower((string)$pdo->query('SELECT DATABASE()')->fetchColumn()); } catch (Throwable) { $b = ''; }
            self::$bancos[$id] = $b !== '' ? $b : 'pdo#' . $id;
        }
        return self::$bancos[$id];
    }
}
