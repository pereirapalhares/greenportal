<?php
declare(strict_types=1);

require_once __DIR__ . '/MigracaoCrud.php';

/*
 * Responsável de requisitos legais (lei × unidade) — 10/12/2026, depois do teste ponta a ponta da Arno.
 *
 * Grava como "regra de um registro só" das Regras de responsáveis (migrações 361/407): resp_regras com AREA = 'LEGAL' e
 * REGISTRO_ID = legislacaoxempresa.CODLEGISLACAXEMPRESA, para um usuário ou uma equipe (grupo). Assim o responsável:
 *   - vale para o requisito e não para uma avaliação (não precisa de linha em legislacaoxsituacao);
 *   - entra em vw_ml_requisito_responsaveis → Meus requisitos, pendências e o passo 9 da Implantação de clientes;
 *   - recebe o aviso de atribuição (AVISO_ATRIBUICAO = 1) pelo serviço de Responsabilidades: alerta no sistema e, quando o
 *     servidor de e-mail estiver configurado, também e-mail; e os avisos de prazo (AVISO_PRAZO = 1).
 * É a mesma regra que a tela Responsáveis e avisos (?area=LEGAL&registro=...) mostra e edita.
 *
 * Usado pelo Levantamento por planilha (responsável padrão ao aplicar: o Gestor) e pela Atribuição de responsável em lote
 * do grid de Requisitos legais. Leitura por sp_crud_select; gravação por sp_crud_insert / sp_crud_update.
 */
final class RequisitoResponsaveis
{
    public const AREA = 'LEGAL';

    private static function existe(PDO $p, string $t): bool
    {
        try { return MigracaoCrud::existe($p, $t); } catch (Throwable) { return false; }
    }

    private static function ler(PDO $p, string $t, array $f = [], int $max = 0): array
    {
        return array_map(static fn(array $r): array => array_change_key_case($r, CASE_LOWER), MigracaoCrud::selecionar($p, $t, $f, $max));
    }

    /** O banco tem as Regras de responsáveis (migração 361)? */
    public static function disponivel(PDO $p): bool
    {
        return self::existe($p, 'resp_regras') && self::existe($p, 'legislacaoxempresa');
    }

    /**
     * Pessoas e equipes para escolher, e o responsável padrão (o primeiro usuário ativo com o perfil Gestor padrão;
     * sem ele, o primeiro com "GESTOR" no código ou nome do perfil).
     * ['usuarios' => [id => nome], 'grupos' => [id => nome], 'padrao' => ['tipo' => 'USUARIO', 'id' => n] | null]
     */
    public static function opcoes(PDO $p): array
    {
        $usuarios = [];
        $fonte = self::existe($p, 'vw_resp_regras_pessoas') ? self::ler($p, 'vw_resp_regras_pessoas')
            : (self::existe($p, 'vw_responsabilidade_usuarios_ativos') ? self::ler($p, 'vw_responsabilidade_usuarios_ativos') : self::ler($p, 'usuarios', ['ativo' => 1]));
        foreach ($fonte as $u) $usuarios[(int)$u['codusuario']] = trim((string)($u['nome'] ?? '')) ?: (string)($u['userid'] ?? $u['codusuario']);
        asort($usuarios, SORT_NATURAL | SORT_FLAG_CASE);
        $grupos = [];
        foreach (self::existe($p, 'vw_responsabilidade_grupos_ativos') ? self::ler($p, 'vw_responsabilidade_grupos_ativos') : self::ler($p, 'grupos', ['ativo' => 1]) as $g)
            $grupos[(int)$g['codgrupo']] = (string)($g['nome'] ?? $g['codgrupo']);
        asort($grupos, SORT_NATURAL | SORT_FLAG_CASE);
        return ['usuarios' => $usuarios, 'grupos' => $grupos, 'padrao' => ($g = self::gestor($p, $usuarios)) ? ['tipo' => 'USUARIO', 'id' => $g] : null];
    }

    /** Gestor da empresa: usuário ativo com o perfil PADRAO_GESTOR (ou perfil com "GESTOR"), entre as pessoas escolhíveis. */
    public static function gestor(PDO $p, ?array $usuarios = null): ?int
    {
        $usuarios ??= self::opcoes($p)['usuarios'];
        $perfis = [];
        foreach (self::ler($p, 'perfis') as $r) $perfis[(int)$r['codperfil']] = strtoupper((string)($r['codigo'] ?? '') . ' ' . (string)($r['nome'] ?? $r['dscperfil'] ?? ''));
        $pad = $outro = null;
        foreach (self::ler($p, 'usuarios', ['ativo' => 1]) as $u) {
            $cu = (int)$u['codusuario']; if (!isset($usuarios[$cu])) continue;
            $pf = $perfis[(int)($u['codperfil'] ?? 0)] ?? '';
            if ($pad === null && str_starts_with($pf, 'PADRAO_GESTOR')) $pad = $cu;
            if ($outro === null && str_contains($pf, 'GESTOR')) $outro = $cu;
        }
        return $pad ?? $outro;
    }

    /**
     * Atribui o responsável (usuário ou equipe) aos requisitos.
     * $requisitos: lista de [codlegislacao, codunidade] ou de CODLEGISLACAXEMPRESA (int).
     * $substituir: desativa as outras regras de registro (LEGAL) desses requisitos — não mexe nas regras por categoria/unidade,
     * no Responsável da avaliação nem nas atribuições.
     * Devolve ['incluidas' => n, 'ja_tinham' => n, 'substituidas' => n, 'nao_encontrados' => n].
     */
    public static function atribuir(PDO $p, array $requisitos, string $destino, int $id, bool $substituir, int $codusuario): array
    {
        $destino = strtoupper($destino);
        if (!in_array($destino, ['USUARIO', 'GRUPO'], true) || $id <= 0) throw new InvalidArgumentException('Escolha o usuário ou a equipe responsável.');
        if (!self::disponivel($p)) throw new RuntimeException('Este banco não tem as Regras de responsáveis (migração 361).');
        $op = self::opcoes($p);
        if (!isset($op[$destino === 'USUARIO' ? 'usuarios' : 'grupos'][$id])) throw new InvalidArgumentException('Responsável inválido ou inativo.');
        // chaves dos requisitos
        $chaves = []; $naoAchou = 0; $porPar = null;
        foreach ($requisitos as $r) {
            if (!is_array($r) && (is_int($r) || ctype_digit((string)$r))) { $chaves[(int)$r] = true; continue; }
            if ($porPar === null) { $porPar = []; foreach (self::ler($p, 'legislacaoxempresa') as $x) $porPar[(int)$x['codlegislacao'] . ':' . (int)$x['codunidade']] = (int)$x['codlegislacaxempresa']; }
            $k = $porPar[(int)($r[0] ?? $r['leg'] ?? 0) . ':' . (int)($r[1] ?? $r['unid'] ?? -1)] ?? 0;
            if ($k > 0) $chaves[$k] = true; else $naoAchou++;
        }
        // regras de registro que já existem nesses requisitos
        $atuais = [];
        foreach (self::ler($p, 'resp_regras', ['AREA' => self::AREA]) as $g) {
            $reg = (int)($g['registro_id'] ?? 0);
            if ($reg > 0 && isset($chaves[$reg]) && $g['codtipo'] === null && $g['codunidade'] === null) $atuais[$reg][] = $g;
        }
        $inc = $ja = $sub = 0;
        foreach (array_keys($chaves) as $reg) {
            $mesma = null;
            foreach ($atuais[$reg] ?? [] as $g) {
                $igual = strtoupper((string)$g['tipo_destino']) === $destino && (int)($destino === 'USUARIO' ? $g['codusuario'] : $g['codgrupo']) === $id;
                if ($igual) { $mesma = $g; continue; }
                if ($substituir && (int)$g['ativo'] === 1) { MigracaoCrud::atualizar($p, 'resp_regras', ['CODREGRA' => (int)$g['codregra']], ['ATIVO' => 0, 'CODUSUARIOALTERACAO' => $codusuario ?: null]); $sub++; }
            }
            if ($mesma) {
                if ((int)$mesma['ativo'] !== 1) { MigracaoCrud::atualizar($p, 'resp_regras', ['CODREGRA' => (int)$mesma['codregra']], ['ATIVO' => 1, 'AVISO_ATRIBUICAO' => 1, 'CODUSUARIOALTERACAO' => $codusuario ?: null]); $inc++; }
                else $ja++;
                continue;
            }
            MigracaoCrud::inserir($p, 'resp_regras', ['AREA' => self::AREA, 'REGISTRO_ID' => $reg, 'CODTIPO' => null, 'CODUNIDADE' => null, 'TIPO_DESTINO' => $destino,
                'CODUSUARIO' => $destino === 'USUARIO' ? $id : null, 'CODGRUPO' => $destino === 'GRUPO' ? $id : null,
                'AVISO_PRAZO' => 1, 'AVISO_ATRIBUICAO' => 1, 'AVISO_ALTERACAO' => 0, 'ATIVO' => 1, 'CODUSUARIO_CRIACAO' => $codusuario ?: null]);
            $inc++;
        }
        return ['incluidas' => $inc, 'ja_tinham' => $ja, 'substituidas' => $sub, 'nao_encontrados' => $naoAchou];
    }
}
