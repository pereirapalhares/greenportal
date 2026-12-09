<?php
declare(strict_types=1);

require_once __DIR__ . '/ResponsavelAutomatico.php';

/*
 * Potenciais da IA encaminhados a quem APROVA o pilar no perfil de atribuições (migração 467, 09/12/2026; reunião com o
 * Ricardo de 07/12: "direcionamento dos potenciais pelo perfil de atribuição").
 *
 * - encaminhar(): chamado pela fila (IaPotencialFila) quando a análise termina. Para cada tipo de potencial sugerido, busca
 *   quem APROVA o pilar na unidade do requisito (ResponsavelAutomatico::aprovadores, mesmo perfil vigente da migração 345),
 *   grava o encaminhamento (sp_ia_potencial_encaminhar) e manda um alerta por pessoa com os pilares dela. Quem pediu a análise
 *   recebe um alerta dizendo para quem foi. Ninguém aprova o pilar: nada muda (fica com quem pediu, como antes).
 * - tipos(): tipos de potencial encaminhados ao usuário num pedido. As telas do resultado usam para liberar a abertura e a
 *   decisão (aprovar/rejeitar) desses tipos, mesmo sem a permissão da tela Potenciais IA.
 * - doPedido(): quem recebeu cada tipo (mostrado no resultado da análise).
 * Leitura pela view vw_ml_potenciais_encaminhamentos; gravação pela procedure.
 */
final class IaPotencialEncaminhamento
{
    /** Tipo do potencial → rótulo do pilar (PT, EN, ES) */
    public const ROTULOS = [
        'LICENCA' => ['Licenças', 'Licenses', 'Licencias'],
        'MONITORAMENTO' => ['Medição e monitoramento', 'Measurement and monitoring', 'Medición y monitoreo'],
        'TREINAMENTO' => ['Treinamentos', 'Training', 'Capacitaciones'],
        'INFRAESTRUTURA' => ['Infraestrutura', 'Infrastructure', 'Infraestructura'],
        'CONTROLE' => ['Controles (documentos)', 'Controls (documents)', 'Controles (documentos)'],
        'INFLUENCIA' => ['Homologação de fornecedores (influências)', 'Supplier approval (influences)', 'Homologación de proveedores (influencias)'],
    ];

    public static function disponivel(PDO $pdo): bool
    {
        try {
            $s = $pdo->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_ia_potencial_encaminhar'");
            $n = (int)$s->fetchColumn(); $s->closeCursor();
            return $n === 1 && ResponsavelAutomatico::disponivel($pdo);
        } catch (Throwable) { return false; }
    }

    private static function sel(PDO $pdo, string $sql, array $p = []): array
    {
        $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        return $r;
    }

    private static function rotulo(string $tipo, string $idioma = 'pt'): string
    {
        $r = self::ROTULOS[$tipo] ?? [$tipo, $tipo, $tipo];
        return $r[['pt' => 0, 'en' => 1, 'es' => 2][$idioma] ?? 0];
    }

    /**
     * Encaminha os potenciais sugeridos do pedido. Devolve [tipo => [nomes]] dos encaminhamentos (vazio = ninguém no perfil).
     */
    public static function encaminhar(PDO $pdo, int $solicitacao): array
    {
        if ($solicitacao <= 0 || !self::disponivel($pdo)) return [];
        $ped = self::sel($pdo, "SELECT codusuario, contexto_json, status FROM vw_ml_potenciais_solicitacoes WHERE codsolicitacao = ? LIMIT 1", [$solicitacao])[0] ?? null;
        if (!$ped || strtoupper((string)$ped['status']) !== 'CONCLUIDA') return [];
        $solicitante = (int)($ped['codusuario'] ?? 0);
        $ctx = json_decode((string)($ped['contexto_json'] ?? ''), true);
        $ctx = is_array($ctx) ? $ctx : [];
        $unidade = max(0, (int)($ctx['CODUNIDADE'] ?? 0));
        $assunto = trim(implode(' · ', array_filter([trim((string)($ctx['CODIGO'] ?? '')), trim((string)($ctx['UNIDADE'] ?? ''))])));
        $tipos = [];
        foreach (self::sel($pdo, "SELECT UPPER(tipo_potencial) AS TIPO, COUNT(*) AS QTD FROM vw_ml_potenciais_grid WHERE codsolicitacao = ? AND status = 'SUGERIDO' GROUP BY UPPER(tipo_potencial)", [$solicitacao]) as $r)
            if (isset(ResponsavelAutomatico::POTENCIAL[(string)$r['TIPO']])) $tipos[(string)$r['TIPO']] = (int)$r['QTD'];
        if (!$tipos) return [];

        $auto = new ResponsavelAutomatico($pdo);
        $porPessoa = [];   // usuário => ['nome' => ..., 'tipos' => [tipo => qtd]]
        $resumo = [];      // tipo => [nomes]
        foreach ($tipos as $tipo => $qtd) {
            [$mod, $pilar] = ResponsavelAutomatico::POTENCIAL[$tipo];
            $aprov = $auto->aprovadores($mod, $pilar, $unidade);
            foreach ($aprov as $u => $nome) {
                $motivo = sprintf('Aprova "%s"%s no perfil de atribuições.', self::rotulo($tipo), $unidade > 0 ? ' nesta unidade' : '');
                $s = $pdo->prepare('CALL sp_ia_potencial_encaminhar(?, ?, ?, ?, ?, ?, ?, ?)');
                $s->execute([$solicitacao, $tipo, $u, mb_substr($nome, 0, 150), $mod, $pilar, $unidade, $motivo]);
                $s->fetchAll(); $s->closeCursor();
                $porPessoa[$u]['nome'] = $nome;
                $porPessoa[$u]['tipos'][$tipo] = $qtd;
                $resumo[$tipo][] = $nome;
            }
        }
        if (!$porPessoa) return [];

        $link = '/principal/ia_potenciais_resultado.php?codsolicitacao=' . $solicitacao;
        foreach ($porPessoa as $u => $p) {
            if ($u === $solicitante) continue;   // quem pediu já recebe o alerta de análise concluída
            $lista = implode(', ', array_map(static fn($t, $q) => self::rotulo($t) . ' (' . $q . ')', array_keys($p['tipos']), $p['tipos']));
            $auto->alertar($u, 'Potenciais da IA para sua aprovação' . ($assunto !== '' ? ' — ' . $assunto : ''),
                'A análise de IA do requisito' . ($assunto !== '' ? ' ' . $assunto : '') . ' sugeriu potenciais dos pilares que você aprova no seu perfil de atribuições: '
                . $lista . '. Abra o resultado e aprove ou rejeite cada sugestão.', $link . '&enc=aprova');
        }
        $outros = array_filter($porPessoa, static fn($k) => $k !== $solicitante, ARRAY_FILTER_USE_KEY);
        if ($solicitante > 0 && $outros) {
            $partes = [];
            foreach ($resumo as $t => $nomes) $partes[] = self::rotulo($t) . ': ' . implode(', ', array_unique($nomes));
            $auto->alertar($solicitante, 'Análise encaminhada para aprovação' . ($assunto !== '' ? ' — ' . $assunto : ''),
                'Os potenciais sugeridos foram encaminhados a quem aprova cada pilar no perfil de atribuições. ' . implode('; ', $partes)
                . '. Você também pode decidir pelo resultado da análise.', $link . '&enc=solicitante');
        }
        return array_map(static fn($n) => array_values(array_unique($n)), $resumo);
    }

    /** Tipos de potencial do pedido encaminhados ao usuário. */
    public static function tipos(PDO $pdo, int $solicitacao, int $usuario): array
    {
        if ($solicitacao <= 0 || $usuario <= 0) return [];
        try {
            return array_values(array_unique(array_map(static fn($r) => strtoupper((string)$r['TIPO_POTENCIAL']),
                self::sel($pdo, 'SELECT TIPO_POTENCIAL FROM vw_ml_potenciais_encaminhamentos WHERE CODSOLICITACAO = ? AND CODUSUARIO = ?', [$solicitacao, $usuario]))));
        } catch (Throwable) { return []; }   // banco sem a migração 467
    }

    /** Encaminhamentos do pedido: tipo => [nomes]. */
    public static function doPedido(PDO $pdo, int $solicitacao): array
    {
        $o = [];
        try {
            foreach (self::sel($pdo, 'SELECT TIPO_POTENCIAL, NOME FROM vw_ml_potenciais_encaminhamentos WHERE CODSOLICITACAO = ? ORDER BY TIPO_POTENCIAL, NOME', [$solicitacao]) as $r)
                $o[strtoupper((string)$r['TIPO_POTENCIAL'])][] = (string)$r['NOME'];
        } catch (Throwable) {}
        return $o;
    }

    public static function rotuloTipo(string $tipo, string $idioma = 'pt'): string { return self::rotulo(strtoupper($tipo), $idioma); }
}
