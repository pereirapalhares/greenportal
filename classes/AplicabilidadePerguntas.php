<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/MigracaoCrud.php';
require_once __DIR__ . '/IaTaximetro.php';
require_once __DIR__ . '/InteligenciaArtificialDocumento.php';

/*
 * Perguntas-chave de aplicabilidade das leis (migração 468, 09/12/2026; reunião com o Ricardo de 07/12: "questionário gerando o
 * levantamento de leis").
 *
 * Decisões do usuário (09/12): a base é o questionário 20 ("Avaliação de Requisitos Legais", universal) como está, uma
 * pergunta-chave por lei, e quem aprova são os usuários com perfil ADMINISTRADOR.
 * O questionário 20 tem 9.621 itens de checklist de cumprimento de 149 leis (amb_questionario_pergunta_legado_vinculo). Muitas
 * são variantes da mesma norma (NR 12 = LIC0115, LIC0115A…O; NR 13 = SSO3307*, SSO3308*; Portaria MTP 1.846 = NR 13...).
 * Por isso a pergunta é por GRUPO (a norma): grupos() junta as leis vigentes do questionário 20 por norma; a IA lê o texto das
 * variantes e uma amostra dos itens e escreve a pergunta (PT/EN/ES), a ajuda e uma dica de quando escolher cada variante.
 * As leis revogadas e as que não estão no catálogo ficam de fora.
 *
 * Banco: glegislacao_dbp (aplicab_pergunta, aplicab_pergunta_lei e views vw_aplicab_pergunta_*); leitura por sp_crud_select,
 * gravação por sp_crud_insert/update/delete. A IA usa o limite e o taxímetro da empresa de quem está na tela
 * (tipo LEG_APLICAB_PERGUNTA).
 */
final class AplicabilidadePerguntas
{
    public const TIPO_IA = 'LEG_APLICAB_PERGUNTA';
    public const QUESTIONARIO = 20;
    public const MAX_AMOSTRA = 60;

    /** Portarias que aprovaram o texto de uma NR (número da portaria → NR) */
    private const PORTARIA_NR = ['6.730' => '01', '1.846' => '13', '1.690' => '33', '2.175' => '06', '2.318' => '04', '2.188' => '08', '2.189' => '14', '22.677' => '31'];

    private static ?PDO $leg = null;

    public static function legislacao(): PDO
    {
        if (self::$leg === null) {
            $env = GreenPortalDatabase::env();
            self::$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
            self::$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$leg->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // As sp_crud_* montam o comando com GROUP_CONCAT: sem isto, textos longos (amostra, ajuda) cortam o comando
            self::$leg->exec('SET SESSION group_concat_max_len = 16777216');
        }
        return self::$leg;
    }

    public static function instalada(): bool
    {
        try { return MigracaoCrud::existe(self::legislacao(), 'aplicab_pergunta'); } catch (Throwable) { return false; }
    }

    /** Grupo (norma) de uma lei do catálogo: NR nn; portaria que aprovou NR → a NR; outras: tipo + número/ano. */
    public static function grupoDaLei(string $tipo, ?string $nr, ?string $ano): string
    {
        $nr = trim((string)$nr); $ano = trim((string)$ano); $tipo = trim($tipo);
        if (stripos($tipo, 'Norma Regulamentadora') !== false && preg_match('/\d+/', $nr, $m)) return 'NR ' . str_pad($m[0], 2, '0', STR_PAD_LEFT);
        if (stripos($tipo, 'Portaria') !== false && isset(self::PORTARIA_NR[$nr])) return 'NR ' . self::PORTARIA_NR[$nr];
        $curto = preg_replace('/\s*\(.*?\)\s*/', ' ', $tipo);
        $curto = trim(str_ireplace(['Resolução ANVS / RDC', 'Norma Técnica Brasileira'], ['RDC', 'NBR'], $curto));
        return trim($curto . ($nr !== '' ? ' ' . $nr : '') . ($ano !== '' ? ($nr !== '' ? '/' : ' ') . $ano : ''));
    }

    /**
     * Grupos montados do questionário 20 (somente leitura): grupo => ['leis' => [codlegislacao => [...]], 'amostra' => [textos]].
     * Também devolve as leis de fora (revogadas e não achadas). Usado pela migração 468.
     */
    public static function gruposDoQuestionario(PDO $universal): array
    {
        $lc = static fn(array $l): array => array_change_key_case($l);
        $versao = 0;
        foreach (MigracaoCrud::selecionar($universal, 'amb_questionario_versao', ['codquestionario' => self::QUESTIONARIO]) as $v) $versao = max($versao, (int)$lc($v)['codversao']);
        if ($versao === 0) throw new RuntimeException('Questionário ' . self::QUESTIONARIO . ' não encontrado no universal.');
        $texto = [];
        foreach (MigracaoCrud::selecionar($universal, 'amb_questionario_pergunta', ['codversao' => $versao]) as $p) { $p = $lc($p); $texto[(int)$p['codpergunta']] = trim(preg_replace('/\s+/u', ' ', (string)$p['texto_pt'])); }
        $itens = [];
        foreach (MigracaoCrud::selecionar($universal, 'amb_questionario_pergunta_legado_vinculo') as $v) {
            $v = $lc($v); $p = (int)($v['codpergunta_destino'] ?? 0);
            if (isset($texto[$p])) $itens[(int)$v['codigo_legislacao_origem']][$p] = true;
        }
        $leg = self::legislacao();
        $tipos = [];
        foreach (MigracaoCrud::selecionar($leg, 'tipos') as $t) { $t = $lc($t); $tipos[(int)$t['codtipo']] = (string)$t['dsctipo']; }
        $grupos = []; $fora = ['revogadas' => [], 'nao_achadas' => []];
        foreach ($itens as $cod => $perg) {
            $l = MigracaoCrud::primeiro($leg, 'legislacao', ['CODLEGISLACAO' => $cod]);
            if (!$l) { $fora['nao_achadas'][] = $cod; continue; }
            $l = $lc($l);
            $sit = trim((string)($l['situacao_da_lei'] ?? ''));
            if (stripos($sit, 'revogad') !== false) { $fora['revogadas'][] = (string)$l['codigo']; continue; }
            $g = self::grupoDaLei($tipos[(int)($l['codtipo'] ?? 0)] ?? '', $l['nr'] ?? null, $l['ano'] ?? null);
            $grupos[$g]['leis'][$cod] = ['codigo' => (string)$l['codigo'], 'itens' => count($perg), 'situacao' => $sit];
            foreach (array_keys($perg) as $p) $grupos[$g]['itens'][$p] = $texto[$p];
        }
        foreach ($grupos as $g => &$d) {
            // amostra espalhada pela lista de itens (sem repetidos), textos curtos
            $todos = array_values(array_unique($d['itens'] ?? []));
            $passo = max(1, intdiv(count($todos), self::MAX_AMOSTRA));
            $am = [];
            for ($i = 0; $i < count($todos) && count($am) < self::MAX_AMOSTRA; $i += $passo) $am[] = mb_strimwidth($todos[$i], 0, 180, '…');
            $d['amostra'] = $am; $d['total_itens'] = count($todos); unset($d['itens']);
            uasort($d['leis'], static fn($a, $b) => strcmp($a['codigo'], $b['codigo']));
        }
        unset($d);
        uksort($grupos, 'strnatcasecmp');
        return [$grupos, $fora];
    }

    // ------------------------------------------------------------------ leitura (tela)
    private static function sel(string $view, array $filtros = [], int $max = 5000): array
    {
        $f = [];
        // glegislacao_dbp: a sp_crud_select de lá compara por igualdade com o valor simples (como MigracaoCrud), sem o formato {value, exact}
        foreach ($filtros as $k => $v) $f[$k] = $v;
        $out = [];
        for ($off = 0; $off < $max; $off += 1000) {
            $s = self::legislacao()->prepare('CALL sp_crud_select(:t, :f, NULL, :n, :o)');
            $s->bindValue('t', $view); $s->bindValue('f', json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE));
            $s->bindValue('n', min(1000, $max - $off), PDO::PARAM_INT); $s->bindValue('o', $off, PDO::PARAM_INT);
            $s->execute(); $lote = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
            foreach ($lote as $l) $out[] = array_change_key_case($l, CASE_UPPER);
            if (count($lote) < 1000) break;
        }
        return $out;
    }

    /** 09/12/2026 (migração 475): [CODAPLICABPERGUNTA => ['qtd' => n, 'texto' => 'A; B; C']]; sem a view, lista vazia. */
    public static function assuntos(): array
    {
        $o = [];
        try { foreach (self::sel('vw_aplicab_pergunta_assuntos', [], 2000) as $r) $o[(int)$r['CODAPLICABPERGUNTA']] = ['qtd' => (int)$r['QTD_ASSUNTOS'], 'texto' => (string)$r['ASSUNTOS']]; } catch (Throwable) {}
        return $o;
    }

    public static function lista(): array
    {
        $r = self::sel('vw_aplicab_pergunta_grid', [], 2000);
        usort($r, static fn($a, $b) => [(int)$a['ORDEM'], (string)$a['GRUPO']] <=> [(int)$b['ORDEM'], (string)$b['GRUPO']] ?: strnatcasecmp((string)$a['GRUPO'], (string)$b['GRUPO']));
        return $r;
    }

    public static function pergunta(int $id): ?array { return self::sel('vw_aplicab_pergunta_grid', ['CODAPLICABPERGUNTA' => $id], 1)[0] ?? null; }

    public static function leis(int $id): array
    {
        $r = self::sel('vw_aplicab_pergunta_lei', ['CODAPLICABPERGUNTA' => $id], 500);
        usort($r, static fn($a, $b) => strnatcasecmp((string)$a['CODIGO'], (string)$b['CODIGO']));
        return $r;
    }

    /** Lei do catálogo pelo código (LIC0115A...) para incluir num grupo. */
    public static function leiPorCodigo(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '') return null;
        $l = MigracaoCrud::primeiro(self::legislacao(), 'legislacao', ['CODIGO' => $codigo]);
        return $l ? array_change_key_case($l, CASE_UPPER) : null;
    }

    // ------------------------------------------------------------------ gravação
    private static function call(string $sql, array $p): array
    {
        $s = self::legislacao()->prepare($sql); $s->execute($p);
        $r = [];
        do { try { $r = array_merge($r, $s->fetchAll(PDO::FETCH_ASSOC)); } catch (Throwable) {} } while ($s->nextRowset());
        $s->closeCursor();
        return $r;
    }
    public static function atualizar(int $id, array $dados): void { self::call('CALL sp_crud_update(?, ?, ?)', ['aplicab_pergunta', json_encode(['CODAPLICABPERGUNTA' => $id]), json_encode($dados, JSON_UNESCAPED_UNICODE)]); }
    public static function atualizarLei(int $idLei, array $dados): void { self::call('CALL sp_crud_update(?, ?, ?)', ['aplicab_pergunta_lei', json_encode(['CODAPLICABPERGUNTALEI' => $idLei]), json_encode($dados, JSON_UNESCAPED_UNICODE)]); }
    public static function incluirLei(int $id, int $lei, string $origem = 'MANUAL', int $itens = 0, string $dica = ''): void
    {
        self::call('CALL sp_crud_insert(?, ?)', ['aplicab_pergunta_lei', json_encode(['CODAPLICABPERGUNTA' => $id, 'CODLEGISLACAO' => $lei, 'ORIGEM' => $origem, 'ITENS_Q20' => $itens, 'DICA' => $dica !== '' ? mb_substr($dica, 0, 500) : null], JSON_UNESCAPED_UNICODE)]);
    }
    public static function tirarLei(int $idLei): void { self::call('CALL sp_crud_delete(?, ?)', ['aplicab_pergunta_lei', json_encode(['CODAPLICABPERGUNTALEI' => $idLei])]); }
    public static function incluir(string $grupo, array $dados): int
    {
        $r = self::call('CALL sp_crud_insert(?, ?)', ['aplicab_pergunta', json_encode(['GRUPO' => mb_substr($grupo, 0, 80)] + $dados, JSON_UNESCAPED_UNICODE)]);
        $id = (int)($r[0]['chave_gerada'] ?? 0);
        if ($id > 0) return $id;
        foreach (self::lista() as $p) if (mb_strtolower((string)$p['GRUPO']) === mb_strtolower(mb_substr($grupo, 0, 80))) return (int)$p['CODAPLICABPERGUNTA'];
        throw new RuntimeException('Não foi possível incluir o grupo ' . $grupo . ($r ? ': ' . json_encode($r[0], JSON_UNESCAPED_UNICODE) : ''));
    }

    // ------------------------------------------------------------------ IA
    private const PROMPT = 'Você é consultor de requisitos legais de saúde e segurança do trabalho e de meio ambiente no Brasil. '
        . 'Recebe um grupo de leis que são variantes da mesma norma (código, tipo, número, situação e o começo do texto de cada uma) e uma amostra dos itens do checklist de cumprimento dessa norma. '
        . 'Escreva UMA pergunta-chave de aplicabilidade, curta (até 25 palavras), em linguagem simples para quem conhece a unidade (não para advogados), cuja resposta "Sim" signifique que a norma se aplica à unidade: '
        . 'pergunte pela atividade, instalação, equipamento, produto ou situação que torna a norma obrigatória (ex.: "A unidade tem caldeiras ou vasos de pressão?"). '
        . 'Para normas gerais que valem para qualquer empresa com empregados (ex.: NR 01, NR 05, NR 07, NR 09), pergunte algo que quase sempre será Sim (ex.: "A unidade tem empregados registrados (CLT)?"). '
        . 'Não cite números de itens. Escreva também uma ajuda curta (até 40 palavras) explicando o que conta como "Sim". '
        . 'Para cada variante (pela chave codlegislacao), escreva em português uma dica curta (até 20 palavras) de quando escolher aquela variante, a partir do texto dela '
        . '(ex.: "Quando a própria empresa opera as máquinas", "Quando a obra é feita por prestador de serviço", "Quando a unidade está em condomínio"); quando a diferença for de anexos ou itens, diga em palavras o que cada anexo cobre (ex.: "Quando há prensas (Anexo VIII) ou injetoras de plástico (Anexo IX)"), sem só repetir os números; use o texto_proprio, os artigos/anexos, o devido_da_lei, a razao_inclusao e a quantidade de itens de cada variante; se ainda assim não houver diferença, escreva "Mesmo texto da variante <código>" usando o código (ex.: LIC0115A), nunca o número interno. '
        . 'Retorne só JSON: {"pergunta":{"pt":"","en":"","es":""},"ajuda":{"pt":"","en":"","es":""},"variantes":{"<codlegislacao>":"dica"}}.';

    /** Tamanho (em caracteres) do começo e do fim comuns a todos os textos (as variantes de uma norma). */
    private static function comum(array $t): array
    {
        $t = array_values(array_filter($t, static fn($x) => $x !== ''));
        if (count($t) < 2) return [0, 0];
        $a = $t[0]; $min = min(array_map('mb_strlen', $t));
        $ini = 0; while ($ini < $min) { $c = mb_substr($a, $ini, 1); foreach ($t as $x) if (mb_substr($x, $ini, 1) !== $c) break 2; $ini++; }
        $fim = 0; while ($fim < $min - $ini) { $c = mb_substr($a, -1 - $fim, 1); foreach ($t as $x) if (mb_substr($x, -1 - $fim, 1) !== $c) break 2; $fim++; }
        return [$ini, $fim];
    }

    /** Pede à IA a pergunta, a ajuda e as dicas do grupo e grava como RASCUNHO. Devolve o que gravou. */
    public static function gerarIa(int $id, PDO $empresa, string $usuario, int $codusuario, string $idioma = 'pt'): array
    {
        $p = self::pergunta($id);
        if (!$p) throw new RuntimeException('Pergunta não encontrada.');
        if ((string)$p['SITUACAO'] === 'APROVADA') throw new RuntimeException('A pergunta já está aprovada. Para gerar de novo, volte-a para rascunho.');
        $leis = self::leis($id);
        if (!$leis) throw new RuntimeException('O grupo não tem leis.');
        $am = self::sel('vw_aplicab_pergunta_amostra', ['CODAPLICABPERGUNTA' => $id], 1)[0]['AMOSTRA_ITENS'] ?? '[]';
        // 09/12/2026: as variantes de uma norma costumam ter o mesmo começo de texto (NR 12: LIC0115…O). A IA recebe o trecho
        // comum uma vez e, de cada variante, só o que difere dos outros, os artigos/anexos, o "devido da lei", a razão da inclusão
        // e quantos itens a variante tem no questionário 20.
        $limpa = static fn($t): string => trim((string)preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string)$t, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        // Comparação por frase (não só pelo começo): uma variante pode trocar "esta norma" por "este requisito" logo no início e
        // diferir só nos anexos do meio do texto (NR 15). Cada variante leva as frases que não estão em todas; os títulos de anexo
        // que aparecem no texto dela vão à parte.
        $textos = array_map(static fn($l) => $limpa($l['PADRAO']), $leis);
        $frases = array_map(static fn($t) => array_values(array_unique(array_filter(array_map('trim', preg_split('/(?<=[.;:])\s+/u', $t) ?: [])))), $textos);
        $conta = [];
        foreach ($frases as $fs) foreach ($fs as $f) $conta[$f] = ($conta[$f] ?? 0) + 1;
        $todas = count($frases);
        $comum = implode(' ', array_filter($frases[0] ?? [], static fn($f) => ($conta[$f] ?? 0) === $todas));
        $entrada = ['grupo' => (string)$p['GRUPO'], 'texto_comum_a_todas_as_variantes' => mb_strimwidth($comum, 0, 700, '…'),
            'variantes' => array_map(static function ($l, $t, $fs) use ($conta, $todas, $limpa) {
                $dif = $todas > 1 ? implode(' ', array_filter($fs, static fn($f) => ($conta[$f] ?? 0) < $todas)) : '';
                preg_match_all('/\bAnexo\s+(?:[IVXLC]+|\d+[A-Z]?)\b(?:\s*[–-]\s*[^.;:]{3,60})?/u', $t, $mm);
                $anexos = array_slice(array_values(array_unique(array_map(static fn($x) => trim($x), $mm[0]))), 0, 20);
                return ['codlegislacao' => (int)$l['CODLEGISLACAO'], 'codigo' => $l['CODIGO'], 'tipo' => $l['DSCTIPO'], 'numero' => $l['NR'], 'ano' => $l['ANO'], 'situacao' => $l['SITUACAO_LEI'],
                    'itens_no_checklist' => (int)$l['ITENS_Q20'], 'texto_proprio' => $dif !== '' ? mb_strimwidth($dif, 0, 900, '…') : '(igual ao texto comum)', 'anexos_citados_no_texto' => $anexos,
                    'artigos' => mb_strimwidth($limpa($l['ARTIGOS'] ?? ''), 0, 400, '…'), 'devido_da_lei' => mb_strimwidth($limpa($l['DEVIDO_DA_LEI'] ?? ''), 0, 250, '…'),
                    'razao_inclusao' => mb_strimwidth($limpa($l['RAZAO_INCLUSAO'] ?? ''), 0, 250, '…')];
            }, $leis, $textos, $frases),
            'amostra_itens_do_checklist' => json_decode((string)$am, true) ?: []];
        IaTaximetro::exigirDisponivel($empresa, self::TIPO_IA);
        IaTaximetro::contexto($empresa, ['tipo' => self::TIPO_IA, 'modulo' => 'Módulo Legal', 'entidade' => 'aplicab_pergunta', 'registro' => (string)$id, 'codusuario' => $codusuario, 'origem' => 'TELA']);
        try {
            $r = InteligenciaArtificialDocumento::analisar(json_encode($entrada, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), self::PROMPT, 'pt');
        } finally { IaTaximetro::limpar(); }
        $r = is_array($r['sugestao'] ?? null) ? $r['sugestao'] : $r;
        $txt = static fn($v, string $lg): string => trim((string)(is_array($v) ? ($v[$lg] ?? '') : ($lg === 'pt' ? $v : '')));
        $dados = ['TEXTO_PT' => $txt($r['pergunta'] ?? '', 'pt'), 'TEXTO_EN' => $txt($r['pergunta'] ?? '', 'en'), 'TEXTO_ES' => $txt($r['pergunta'] ?? '', 'es'),
            'AJUDA_PT' => $txt($r['ajuda'] ?? '', 'pt'), 'AJUDA_EN' => $txt($r['ajuda'] ?? '', 'en'), 'AJUDA_ES' => $txt($r['ajuda'] ?? '', 'es')];
        if ($dados['TEXTO_PT'] === '') throw new RuntimeException('A IA não devolveu a pergunta. Tente de novo.');
        self::atualizar($id, $dados + ['SITUACAO' => 'RASCUNHO', 'TEXTO_ORIGEM' => 'IA', 'ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => mb_substr($usuario . ' (IA)', 0, 150), 'MOTIVO_RECUSA' => null]);
        $dicas = (array)($r['variantes'] ?? []);
        foreach ($leis as $l) {
            $d = trim((string)($dicas[(string)$l['CODLEGISLACAO']] ?? $dicas[(string)$l['CODIGO']] ?? ''));
            // a IA às vezes cita a outra variante pelo número interno: troca pelo código da lei
            foreach ($leis as $o) $d = (string)preg_replace('/\b' . (int)$o['CODLEGISLACAO'] . '\b/', (string)$o['CODIGO'], $d);
            if ($d !== '') self::atualizarLei((int)$l['CODAPLICABPERGUNTALEI'], ['DICA' => mb_substr($d, 0, 500)]);
        }
        return $dados;
    }
}
