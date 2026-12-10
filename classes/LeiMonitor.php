<?php
declare(strict_types=1);

/*
 * Acompanhamento diário das leis pelo Diário Oficial da União (migração 481). Usado por scripts/lei-monitor-worker.php.
 *  LeiMonitorIndice   — leis federais do catálogo por chave tipo|número|ano (e NR|número), com o órgão emissor.
 *  LeiMonitorDetector — acha nos atos do DOU as citações das leis do índice e o que o ato faz com elas; normas novas por tema.
 *  LeiMonitorDou      — lê os XML de um zip do INLABS.
 *  LeiMonitorInlabs   — login e download no INLABS (Imprensa Nacional), como no script oficial (github.com/Imprensa-Nacional/inlabs).
 *  LeiMonitorFontes   — cadastro das fontes/órgãos (lei_monitor_fonte, tela Manutenção Legal › Fontes de acompanhamento das leis);
 *                       a senha do cadastro no órgão fica cifrada (AES-256-GCM, chave FONTES_CHAVE do .env ou storage/chaves/fontes.key).
 */

final class LeiMonitorAviso extends RuntimeException {}

final class LeiMonitorTexto
{
    public static function semAcento(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        return strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'î' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'º' => 'o', '°' => 'o', 'ª' => 'a']);
    }

    /** Tipo-base normalizado: lei, lc, dl, dleg, mp, decreto, resolucao, portaria, in, deliberacao, nr. '' = fora (ABNT etc.). */
    public static function tipoBase(string $tipo): array
    {
        $t = self::semAcento(trim($tipo));
        $mapa = [
            '/^lei complementar\b/' => 'lc', '/^decreto[ -]lei\b/' => 'dl', '/^decreto legislativo\b/' => 'dleg', '/^medida provisoria\b/' => 'mp',
            '/^lei\b/' => 'lei', '/^decreto\b/' => 'decreto',
            '/^(resolucao( normativa| da diretoria colegiada| conjunta)?|rdc)\b/' => 'resolucao',
            '/^portaria( interministerial| conjunta| normativa)?\b/' => 'portaria',
            '/^instrucao normativa( conjunta)?\b/' => 'in', '/^deliberacao( normativa)?\b/' => 'deliberacao',
            '/^(norma regulamentadora|nr)\b/' => 'nr',
        ];
        foreach ($mapa as $re => $base) if (preg_match($re, $t, $m)) return [$base, trim(mb_substr($tipo, mb_strlen($m[0])))];
        return ['', ''];
    }

    public static function numero(string $n): string { $d = preg_replace('/\D/', '', $n); return ltrim((string)$d, '0'); }

    public static function ano(string $a): string
    {
        $d = preg_replace('/\D/', '', $a);
        if (strlen($d) === 2) return ((int)$d >= 30 ? '19' : '20') . $d;
        return strlen($d) === 4 ? $d : '';
    }

    /** Siglas do órgão a partir do resto do tipo ("CONAMA", "ANVISA / RDC", "MTE-MS"). */
    public static function siglas(string $resto): array
    {
        $s = [];
        foreach (preg_split('/[\s\/\-,]+/u', $resto) as $p) {
            $p = trim($p);
            if ($p === '' || $p !== mb_strtoupper($p, 'UTF-8')) continue; // só siglas (em maiúsculas no cadastro): "Decreto Executivo" não tem sigla
            $p = strtoupper($p);
            if ($p === '' || in_array($p, ['RDC', 'DE', 'DA', 'DO', 'E', 'N', 'NO'], true)) continue;
            if ($p === 'ANVS') $p = 'ANVISA';
            if (preg_match('/^[A-Z]{2,12}$/', $p)) $s[] = $p;
        }
        return array_values(array_unique($s));
    }

    /** Nomes por extenso de órgãos frequentes (para casar a sigla com o texto/órgão do ato). */
    public const ORGAOS = [
        'CONAMA' => 'conselho nacional do meio ambiente', 'IBAMA' => 'instituto brasileiro do meio ambiente', 'ANVISA' => 'vigilancia sanitaria',
        'MTE' => 'trabalho', 'MTB' => 'trabalho', 'MTPS' => 'trabalho', 'MS' => 'ministerio da saude', 'INMETRO' => 'instituto nacional de metrologia',
        'MMA' => 'ministerio do meio ambiente', 'CONMETRO' => 'conselho nacional de metrologia', 'CNRH' => 'conselho nacional de recursos hidricos',
        'ANP' => 'agencia nacional do petroleo', 'CONTRAN' => 'conselho nacional de transito', 'MAPA' => 'agricultura', 'ANA' => 'agencia nacional de aguas',
        'CNEN' => 'energia nuclear', 'ANTT' => 'transportes terrestres', 'DPF' => 'policia federal', 'SVS' => 'vigilancia em saude', 'ICMBIO' => 'chico mendes',
        'ANEEL' => 'energia eletrica', 'MME' => 'minas e energia', 'SIT' => 'inspecao do trabalho', 'CONFEA' => 'engenharia e agronomia', 'CFQ' => 'conselho federal de quimica',
        'SDA' => 'defesa agropecuaria', 'COLOG' => 'logistica', 'DENATRAN' => 'transito', 'SENATRAN' => 'transito', 'CONCLA' => 'classificacoes',
    ];
}

final class LeiMonitorIndice
{
    /** chave => [ [cod, codigo, rotulo, siglas[], empresas, unidades], ... ] */
    private array $por = [];
    private array $cont = ['leis' => 0, 'fora_do_dou' => 0, 'sem_numero_ou_ano' => 0, 'em_uso' => 0];

    public function adicionar(int $cod, string $codigo, string $tipo, string $nr, string $ano, int $empresas, int $unidades): void
    {
        [$base, $resto] = LeiMonitorTexto::tipoBase($tipo);
        if ($base === '') { $this->cont['fora_do_dou']++; return; }
        $num = LeiMonitorTexto::numero($nr); $a = LeiMonitorTexto::ano($ano);
        if ($num === '' || ($base !== 'nr' && $a === '')) { $this->cont['sem_numero_ou_ano']++; return; }
        $chave = $base === 'nr' ? "nr|$num" : "$base|$num|$a";
        $this->por[$chave][] = ['cod' => $cod, 'codigo' => $codigo, 'rotulo' => trim($tipo) . ' ' . $nr . ($base !== 'nr' && $ano !== '' ? '/' . $ano : ''),
            'siglas' => LeiMonitorTexto::siglas($resto), 'empresas' => $empresas, 'unidades' => $unidades];
        $this->cont['leis']++; if ($empresas > 0) $this->cont['em_uso']++;
    }

    public function candidatos(string $chave): array { return $this->por[$chave] ?? []; }
    public function resumo(): array { return $this->cont + ['chaves' => count($this->por)]; }
}

final class LeiMonitorDetector
{
    private const RE_CITACAO = '/\b(lei complementar|decreto[ -]lei|decreto legislativo|decreto|lei|medida provisoria|resolucao(?: normativa| da diretoria colegiada| conjunta)?|rdc|portaria(?: interministerial| conjunta| normativa)?|instrucao normativa(?: conjunta)?|deliberacao(?: normativa)?)'
        . '((?:\s+[a-z][a-z\/\-]{1,15}){0,3}?)\s*(?:n[o\.]*\s*|numero\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,6})(?:\s*\/\s*(\d{2,4}))?(?:\s*,?\s*de\s+\d{1,2}o?\s+de\s+[a-z]+\s+de\s+(\d{4}))?/u';
    private const RE_NR = '/\b(?:nr|norma regulamentadora)\s*(?:n[o\.]*\s*)?-?\s*(\d{1,2})\b/u';
    private const RE_REVOGA = '/(ficam?\s+revogad[oa]s?|revogam-se|revoga-se|\brevoga\b|\brevogar\b)/u';
    private const RE_ALTERA = '/(\baltera\b|\balteram\b|nova redacao|\bacrescenta|\bacresce\b|passa(?:m)? a vigorar|\bprorroga|\bsuspende|\bmodifica\b)/u';
    private const RE_REGULA = '/\bregulamenta\b/u';
    private const RE_PESSOAL = '/\b(nomear|exonerar|designar|dispensar|aposentadoria|ferias|afastamento|cessao|remover|redistribuir|substituto|concede[r]?\s|homologa o resultado|torna publico o resultado|edital|licitacao|pregao|extrato)\b/u';
    private const RE_ORGAOS_NOVA = '/(meio ambiente|ibama|conama|chico mendes|agencia nacional de aguas|recursos hidricos|trabalho|vigilancia sanitaria|anvisa|saude|metrologia|inmetro|petroleo|energia nuclear|cnen|minas e energia|transportes terrestres|antt|transito|defesa civil|agricultura|defesa agropecuaria|policia federal|atos do poder executivo|atos do poder legislativo|presidencia da republica)/u';
    // 10/12 (1º teste real: 258 "normas novas" em 5 dias, quase todas atos individuais): o que NÃO é norma nova
    private const RE_NAO_NORMA_ATO = '/^(retifica|errata|apostila|extrato|aviso|edital|despacho|ato declaratorio|resolucao\s*-?\s*re\b|portaria de pessoal|anexo)/u';
    private const RE_NAO_NORMA_EMENTA = '/^(autoriza|concede|defere|indefere|habilita|credencia|desabilita|descredencia|registra|cancela|torna publico|aprova o (projeto|plano|resultado|enquadramento)|qualifica|reconhece|declara de utilidade|nomeia|designa|dispensa|exonera|homologa|inclui procedimento|altera atributo|prorroga o prazo|delega compet|institui (o |a )?(grupo|comissao|comite|rede|forum|conselho|nucleo|camara tecnica)|cria (o |a )?(grupo|comite|comissao)|dispoe sobre a composicao|exclui proposta|outorga|abre credito|concessao de bolsas|divulga a lista|altera o anexo da portaria [^.]{0,80}que divulga)/u';
    private const RE_NAO_NORMA_FINANCEIRO = '/(recursos (financeiros|repassados)|credito (extraordinario|suplementar|especial)|medalha|bolsas? (de|na modalidade)|parcelas? (unica|suplementar)|transferencia de recursos|teto financeiro)/u';
    private const RE_NAO_NORMA_ORGAO = '/(superintendencia federal de agricultura|superintendencia regional|gerencia regional|unidade regional|coordenacao regional|delegacia regional|secretaria de atencao especializada|gerencia-geral de (medicamentos|alimentos|toxicologia|tecnologia de produtos|registro e fiscalizacao|inspecao))/u';
    private const TIPOS_NORMATIVOS = '/^(lei|lei complementar|decreto|medida provisoria|resolucao|portaria|instrucao normativa|deliberacao|norma)/u';

    private array $temas = [];

    public function __construct(private LeiMonitorIndice $idx, array $temas)
    {
        foreach ($temas as $t) {
            $re = '/' . str_replace('/', '\/', LeiMonitorTexto::semAcento((string)($t['regex'] ?? ''))) . '/u';
            if (($t['regex'] ?? '') !== '' && @preg_match($re, '') !== false) $this->temas[(string)$t['codigo']] = $re;
        }
    }

    /** Achados de um ato: lista de linhas para lei_monitor_achado. */
    public function analisar(array $art): array
    {
        $ementa = LeiMonitorTexto::semAcento((string)$art['ementa']);
        $texto = LeiMonitorTexto::semAcento((string)$art['texto']);
        $orgao = LeiMonitorTexto::semAcento((string)$art['orgao']);
        $ident = LeiMonitorTexto::semAcento((string)$art['identifica']);
        $proprio = $this->chavesEm($ident);
        // 10/12: despacho (veto, registro), ato declaratório (prazo de MP), mensagem, aviso, extrato e edital não mudam lei
        if (preg_match('/^(despacho|ato declaratorio|mensagem|aviso|extrato|edital)/u', $ident)) return [];
        $achados = [];
        $peso = ['REVOGACAO' => 4, 'ALTERACAO' => 3, 'REGULAMENTACAO' => 2, 'CITACAO' => 1];
        foreach ([['ementa', $ementa], ['texto', $texto]] as [$onde, $t]) {
            if ($t === '') continue;
            $blocosRevoga = $this->blocosRevogacao($t);
            foreach ($this->citacoes($t) as $c) {
                if (isset($proprio[$c['chave']])) continue; // o próprio ato
                $frase = $this->frase($t, $c['pos']);
                $antes = $this->antes($t, $c['pos']);
                $tipo = null;
                $bloco = null;
                foreach ($blocosRevoga as [$i, $f]) if ($c['pos'] >= $i && $c['pos'] <= $f) { $tipo = 'REVOGACAO'; $bloco = [$i, $f]; break; }
                // 10/12: o verbo tem de vir ANTES da citação, na mesma frase, e não numa oração "que altera/regulamenta" (aí descreve outra lei);
                // frase que começa por "considerando" ou "nos termos" não conta. "X passa a vigorar" (verbo depois) continua valendo.
                $contexto = !preg_match('/^\s*(considerando|nos termos|tendo em vista|com fundamento)/u', $frase);
                $verbo = static fn(string $re): bool => $contexto && ((bool)preg_match_all($re, $antes, $mv, PREG_OFFSET_CAPTURE) && !preg_match('/\bque\s*$/u', substr($antes, 0, (int)end($mv[0])[1])));
                if (!$tipo && $verbo(self::RE_REVOGA)) $tipo = 'REVOGACAO';
                if (!$tipo && ($verbo(self::RE_ALTERA) || ($contexto && preg_match('/^(?:[^.;]|\.(?=\d)){0,200}?passa(m)? a vigorar/u', mb_substr($t, $c['pos'], 260))))) $tipo = 'ALTERACAO';
                if (!$tipo && $verbo(self::RE_REGULA)) $tipo = 'REGULAMENTACAO';
                if (!$tipo && $onde === 'ementa') $tipo = 'CITACAO';
                if (!$tipo) continue;
                $perto = mb_substr($t, max(0, $c['pos'] - 120), 320) . ' ' . $orgao;
                foreach ($this->idx->candidatos($c['chave']) as $lei) {
                    $conf = 'MEDIA';
                    if (in_array($c['base'], ['lei', 'lc', 'dl', 'mp', 'decreto', 'dleg', 'nr'], true)) $conf = 'ALTA';
                    elseif ($lei['siglas']) {
                        $ok = false;
                        foreach ($lei['siglas'] as $s) if (preg_match('/\b' . strtolower($s) . '\b/u', $perto) || (isset(LeiMonitorTexto::ORGAOS[$s]) && str_contains($perto, LeiMonitorTexto::ORGAOS[$s]))) $ok = true;
                        if (!$ok) continue; // órgão diferente: outra norma com o mesmo número
                        $conf = 'ALTA';
                    }
                    $k = $lei['cod'];
                    if (isset($achados[$k]) && $peso[$achados[$k]['TIPO']] >= $peso[$tipo]) continue;
                    $trecho = $bloco ? $this->fraseOriginal($art, $onde, mb_substr($t, $bloco[0], min(700, $bloco[1] - $bloco[0]))) : $this->fraseOriginal($art, $onde, $frase);
                    $achados[$k] = $this->linha($art, $tipo, $conf, $lei, mb_substr($trecho, 0, 1500));
                }
            }
        }
        $saida = array_values($achados);
        // norma nova: ato normativo que ainda não está no catálogo e não mexe em lei do catálogo (senão já virou achado acima)
        $tipoAto = LeiMonitorTexto::semAcento((string)$art['tipo']);
        $noCatalogo = false; foreach (array_keys($proprio) as $k) if ($this->idx->candidatos($k)) $noCatalogo = true;
        $leiFed = preg_match('/^(lei|lei complementar|decreto|medida provisoria)/u', $tipoAto) && preg_match('/(atos do poder|presidencia)/u', $orgao);
        $individual = $ident === '' || preg_match(self::RE_NAO_NORMA_ATO, $ident) || preg_match(self::RE_NAO_NORMA_EMENTA, $ementa)
            || preg_match(self::RE_NAO_NORMA_ORGAO, $orgao) || preg_match(self::RE_NAO_NORMA_FINANCEIRO, $ementa) || str_contains($ementa, 'tabela de procedimentos') || ($ementa === '' && !$leiFed);
        if (!$achados && !$noCatalogo && !$individual && preg_match(self::TIPOS_NORMATIVOS, $tipoAto) && !preg_match(self::RE_PESSOAL, $ementa . ' ' . mb_substr($texto, 0, 300))) {
            $base = $ementa !== '' ? $ementa : mb_substr($texto, 0, 600);
            if ($leiFed || preg_match(self::RE_ORGAOS_NOVA, $orgao)) {
                $temas = [];
                foreach ($this->temas as $cod => $re) if (preg_match($re, $base)) $temas[] = $cod;
                if ($temas) $saida[] = $this->linha($art, 'NOVA_NORMA', count($temas) > 0 && $ementa !== '' ? 'ALTA' : 'MEDIA', null, mb_substr((string)($art['ementa'] ?: mb_substr(strip_tags((string)$art['texto_original']), 0, 600)), 0, 1500), $temas);
            }
        }
        return $saida;
    }

    /** Citações (chave, base, posição) num texto já sem acento. */
    public function citacoes(string $t): array
    {
        $r = [];
        if (preg_match_all(self::RE_CITACAO, $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $x) {
                [$base] = LeiMonitorTexto::tipoBase($x[1][0]);
                if ($base === '') continue;
                $num = LeiMonitorTexto::numero($x[3][0]);
                $ano = LeiMonitorTexto::ano((string)($x[5][0] ?? '') !== '' ? $x[5][0] : (string)($x[4][0] ?? ''));
                if ($num === '' || $ano === '') continue;
                $r[] = ['chave' => "$base|$num|$ano", 'base' => $base, 'pos' => mb_strlen(substr($t, 0, $x[0][1]))];
            }
        }
        if (preg_match_all(self::RE_NR, $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE))
            foreach ($m as $x) $r[] = ['chave' => 'nr|' . LeiMonitorTexto::numero($x[1][0]), 'base' => 'nr', 'pos' => mb_strlen(substr($t, 0, $x[0][1]))];
        return $r;
    }

    private function chavesEm(string $t): array { $k = []; foreach ($this->citacoes($t) as $c) if ($c['base'] !== 'nr') $k[$c['chave']] = true; return $k; }

    /** Trechos "ficam revogados ..." até o próximo artigo (ou 1.500 caracteres). Posições em caracteres. */
    private function blocosRevogacao(string $t): array
    {
        $b = [];
        if (preg_match_all('/(ficam?\s+revogad[oa]s?|revogam-se|revoga-se)/u', $t, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$txt, $off]) {
                $i = mb_strlen(substr($t, 0, $off));
                $resto = mb_substr($t, $i, 1500);
                $fim = preg_match('/\bart\.?\s*\d/u', mb_substr($resto, 20), $mm, PREG_OFFSET_CAPTURE) ? 20 + mb_strlen(substr(mb_substr($resto, 20), 0, $mm[0][1])) : mb_strlen($resto);
                $b[] = [$i, $i + $fim];
            }
        }
        return $b;
    }

    /** Frase em volta da posição (entre ". " / ";" / quebra), no texto sem acento. */
    private function frase(string $t, int $pos): string
    {
        $ini = $pos; $fim = $pos; $len = mb_strlen($t);
        for ($n = 0; $ini > 0 && $n < 400; $n++) { $ch = mb_substr($t, $ini - 1, 1); if ($ch === ';' || $ch === "\n" || ($ch === '.' && mb_substr($t, $ini, 1) === ' ' && !preg_match('/(art|n|inc|al|par)$/u', mb_substr($t, max(0, $ini - 5), 4)))) break; $ini--; }
        for ($n = 0; $fim < $len && $n < 400; $n++) { $ch = mb_substr($t, $fim, 1); if ($ch === ';' || $ch === "\n" || ($ch === '.' && mb_substr($t, $fim + 1, 1) === ' ' && !preg_match('/(art|n|inc|al|par)$/u', mb_substr($t, max(0, $fim - 4), 4)))) break; $fim++; }
        return mb_substr($t, $ini, $fim - $ini + 1);
    }

    /** Texto da frase ANTES da posição (até o início da frase). */
    private function antes(string $t, int $pos): string
    {
        $ini = $pos;
        for ($n = 0; $ini > 0 && $n < 400; $n++) { $ch = mb_substr($t, $ini - 1, 1); if ($ch === ';' || $ch === "\n" || ($ch === '.' && mb_substr($t, $ini, 1) === ' ' && !preg_match('/(art|n|inc|al|par)$/u', mb_substr($t, max(0, $ini - 5), 4)))) break; $ini--; }
        return mb_substr($t, $ini, $pos - $ini);
    }

    /** O mesmo trecho no texto original (com acentos), para mostrar ao usuário. */
    private function fraseOriginal(array $art, string $onde, string $frase): string
    {
        $orig = $onde === 'ementa' ? (string)$art['ementa'] : (string)$art['texto'];
        $p = mb_strpos(LeiMonitorTexto::semAcento($orig), $frase);
        return trim($p === false ? $frase : mb_substr($orig, $p, mb_strlen($frase)));
    }

    private function linha(array $art, string $tipo, string $conf, ?array $lei, string $trecho, array $temas = []): array
    {
        return ['CHAVE' => mb_substr('DOU:' . $art['id'] . ':' . ($lei ? $lei['cod'] : 'NOVA'), 0, 160), 'FONTE' => 'DOU', 'TIPO' => $tipo, 'CODLEGISLACAO' => $lei['cod'] ?? null,
            'LEI_CITADA' => $lei ? mb_substr($lei['codigo'] . ' ' . $lei['rotulo'], 0, 250) : null, 'CONFIANCA' => $conf, 'DATA_PUBLICACAO' => $art['data'], 'SECAO' => $art['secao'],
            'ORGAO' => mb_substr((string)$art['orgao'], 0, 400), 'ATO' => mb_substr((string)$art['identifica'], 0, 400), 'EMENTA' => mb_substr((string)$art['ementa'], 0, 4000),
            'TRECHO' => $trecho, 'URL' => mb_substr((string)$art['url'], 0, 600), 'TEMAS' => $temas ? mb_substr(implode(', ', $temas), 0, 400) : null,
            'EMPRESAS' => (int)($lei['empresas'] ?? 0), 'UNIDADES' => (int)($lei['unidades'] ?? 0), 'SITUACAO' => 'PENDENTE',
            'TEXTO_HTML' => mb_substr(LeiMonitorDou::htmlSeguro((string)($art['texto_original'] ?? '')), 0, 4000000)];
    }
}

final class LeiMonitorDou
{
    /** Atos de um zip do INLABS: [id, data (Y-m-d), secao, tipo, orgao, identifica, ementa, texto (sem tags), texto_original, url]. */
    public static function artigos(string $zip): Generator
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('Extensão zip do PHP não habilitada.');
        $z = new ZipArchive();
        if ($z->open($zip) !== true) throw new RuntimeException('Zip inválido: ' . basename($zip));
        try {
            for ($i = 0; $i < $z->numFiles; $i++) {
                $nome = (string)$z->getNameIndex($i);
                if (!preg_match('/\.xml$/i', $nome)) continue;
                $xml = (string)$z->getFromIndex($i);
                if ($xml === '') continue;
                $prev = libxml_use_internal_errors(true);
                $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
                libxml_clear_errors(); libxml_use_internal_errors($prev);
                if ($doc === false) continue;
                $arts = $doc->getName() === 'article' ? [$doc] : ($doc->xpath('//article') ?: []);
                foreach ($arts as $a) {
                    $at = []; foreach ($a->attributes() as $k => $v) $at[strtolower((string)$k)] = trim((string)$v);
                    $b = $a->body ?? $a;
                    $html = (string)($b->Texto ?? '');
                    $data = $at['pubdate'] ?? '';
                    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $data, $m)) $data = "$m[3]-$m[2]-$m[1]";
                    yield ['id' => ($at['id'] ?? '') !== '' ? $at['id'] : md5($nome), 'data' => $data !== '' ? $data : date('Y-m-d'), 'secao' => strtoupper($at['pubname'] ?? ''),
                        'tipo' => $at['arttype'] ?? '', 'orgao' => $at['artcategory'] ?? '', 'identifica' => self::limpa((string)($b->Identifica ?? '')),
                        'ementa' => self::limpa((string)($b->Ementa ?? '')), 'texto' => self::limpa($html), 'texto_original' => $html, 'url' => $at['pdfpage'] ?? ''];
                }
            }
        } finally { $z->close(); }
    }

    /** 10/12 (migração 484): HTML do ato só com marcação de texto (parágrafos, negrito, listas, tabelas), sem atributos nem scripts. */
    public static function htmlSeguro(string $html): string
    {
        $html = trim($html);
        if ($html === '') return '';
        $permitidas = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'sub', 'sup', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'span', 'div'];
        $prev = libxml_use_internal_errors(true);
        $d = new DOMDocument('1.0', 'UTF-8');
        $d->loadHTML('<?xml encoding="UTF-8"><div id="lmraiz">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        $raiz = $d->getElementById('lmraiz');
        if (!$raiz) return htmlspecialchars(self::limpa($html), ENT_QUOTES, 'UTF-8');
        $limpar = static function (DOMNode $n) use (&$limpar, $permitidas): void {
            foreach (iterator_to_array($n->childNodes) as $c) {
                if ($c instanceof DOMElement) {
                    $tag = strtolower($c->tagName);
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'img', 'link', 'meta'], true)) { $n->removeChild($c); continue; }
                    $limpar($c);
                    foreach (iterator_to_array($c->attributes) as $at) if (!in_array(strtolower($at->name), ['colspan', 'rowspan'], true)) $c->removeAttribute($at->name);
                    if (!in_array($tag, $permitidas, true)) { while ($c->firstChild) $n->insertBefore($c->firstChild, $c); $n->removeChild($c); }
                } elseif ($c instanceof DOMComment) $n->removeChild($c);
            }
        };
        $limpar($raiz);
        $out = '';
        foreach ($raiz->childNodes as $c) $out .= $d->saveHTML($c);
        return trim($out);
    }

    public static function limpa(string $html): string
    {
        $t = preg_replace('#<\s*(br|/p|/li|/tr|/h\d)\b[^>]*>#i', "\n", $html);
        $t = html_entity_decode(strip_tags((string)$t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
        return trim((string)preg_replace("/\n\s*\n+/", "\n", (string)$t));
    }
}

final class LeiMonitorInlabs
{
    private const LOGIN = 'https://inlabs.in.gov.br/logar.php';
    private const DOWNLOAD = 'https://inlabs.in.gov.br/index.php?p=';
    private ?string $cookie = null;

    public function __construct(private string $email, private string $senha, private string $pasta)
    {
        if (!is_dir($pasta)) @mkdir($pasta, 0770, true);
    }

    /** Caminho do zip baixado, ou null quando não há edição (404). */
    public function baixar(string $data, string $secao): ?string
    {
        if ($this->cookie === null) $this->login();
        $arq = $this->pasta . DIRECTORY_SEPARATOR . $data . '-' . $secao . '.zip';
        $fh = fopen($arq, 'wb');
        $ch = curl_init(self::DOWNLOAD . $data . '&dl=' . $data . '-' . $secao . '.zip');
        curl_setopt_array($ch, $this->opcoes() + [CURLOPT_FILE => $fh, CURLOPT_HTTPHEADER => ['Cookie: inlabs_session_cookie=' . $this->cookie, 'origem: 736372697074'], CURLOPT_TIMEOUT => 900]);
        $ok = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch); fclose($fh);
        if ($cod === 404) { @unlink($arq); return null; }
        if ($ok === false || $cod !== 200) { @unlink($arq); throw new RuntimeException("INLABS: download $data $secao falhou (HTTP $cod) $err"); }
        $ini = (string)file_get_contents($arq, false, null, 0, 2);
        if ($ini !== 'PK') { $amostra = (string)file_get_contents($arq, false, null, 0, 300); @unlink($arq); if (stripos($amostra, '<html') !== false && stripos($amostra, 'login') !== false) throw new RuntimeException('INLABS: sessão recusada no download (confira o e-mail e a senha na tela de fontes).'); return null; }
        return $arq;
    }

    /** Só o login (botão Testar acesso da tela de fontes). */
    public function testar(): void { $this->cookie = null; $this->login(); }

    private function login(): void
    {
        // PHP 8: curl_close() não grava mais o arquivo de cookies; a sessão vem do motor de cookies do curl (CURLINFO_COOKIELIST)
        // e, por garantia, dos cabeçalhos Set-Cookie de todas as respostas (o login pode redirecionar).
        $sets = [];
        $ch = curl_init(self::LOGIN);
        curl_setopt_array($ch, $this->opcoes() + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['email' => $this->email, 'password' => $this->senha]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'],
            CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
            CURLOPT_HEADERFUNCTION => static function ($h, string $linha) use (&$sets): int { if (stripos($linha, 'set-cookie:') === 0) $sets[] = trim(substr($linha, 11)); return strlen($linha); }]);
        $corpo = (string)curl_exec($ch); $err = curl_error($ch); $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $c = null;
        foreach ((array)curl_getinfo($ch, CURLINFO_COOKIELIST) as $l) { $p = explode("\t", (string)$l); if (count($p) >= 7 && $p[5] === 'inlabs_session_cookie' && $p[6] !== '') $c = $p[6]; }
        if ($c === null) foreach ($sets as $sc) if (preg_match('/^inlabs_session_cookie=([^;]+)/i', $sc, $m) && $m[1] !== '' && strtolower($m[1]) !== 'deleted') $c = $m[1];
        unset($ch);
        if ($c === null || $c === '') {
            $dica = $err !== '' ? 'falha de comunicação: ' . $err : "HTTP $cod" . (preg_match('/(senha|password|inv[aá]lid|incorret)/iu', strip_tags($corpo)) ? ' — o INLABS recusou o e-mail/senha' : '');
            throw new RuntimeException('INLABS: login sem sessão (' . $dica . '). Confira o e-mail e a senha na tela Fontes de acompanhamento das leis.');
        }
        $this->cookie = $c;
    }

    private function opcoes(): array
    {
        $o = [CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'GreenPortal-LeiMonitor/1.0'];
        foreach (['E:\\wamp\\apps\\phpmyadmin5.2.3\\vendor\\composer\\ca-bundle\\res\\cacert.pem', 'C:\\wamp\\bin\\php\\cacert.pem', 'C:\\wamp64\\bin\\php\\cacert.pem', 'C:\\php\\cacert.pem',
            php_ini_loaded_file() ? dirname((string)php_ini_loaded_file()) . DIRECTORY_SEPARATOR . 'cacert.pem' : ''] as $c) if ($c !== '' && is_file($c)) { $o[CURLOPT_CAINFO] = $c; break; }
        return $o;
    }
}

final class LeiMonitorFontes
{
    public const TABELA = 'lei_monitor_fonte';

    public static function cifrar(string $senha, array $env): string
    {
        if ($senha === '') return '';
        $iv = random_bytes(12); $tag = '';
        $c = openssl_encrypt($senha, 'aes-256-gcm', self::chave($env, true), OPENSSL_RAW_DATA, $iv, $tag);
        if ($c === false) throw new RuntimeException('não foi possível cifrar a senha');
        return 'v1:' . base64_encode($iv . $tag . $c);
    }

    public static function decifrar(string $valor, array $env): string
    {
        if (!str_starts_with($valor, 'v1:')) return '';
        $b = base64_decode(substr($valor, 3), true);
        if ($b === false || strlen($b) < 29) return '';
        $k = self::chave($env, false);
        if ($k === '') return '';
        $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
        return $p === false ? '' : $p;
    }

    private static function chave(array $env, bool $criar): string
    {
        $k = trim((string)($env['FONTES_CHAVE'] ?? ''));
        if ($k !== '') return hash('sha256', $k, true);
        $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'chaves';
        $arq = $dir . DIRECTORY_SEPARATOR . 'fontes.key';
        if (!is_file($arq)) {
            if (!$criar) return '';
            if (!is_dir($dir)) mkdir($dir, 0700, true);
            if (!is_file($dir . DIRECTORY_SEPARATOR . '.htaccess')) @file_put_contents($dir . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
            if (file_put_contents($arq, base64_encode(random_bytes(32)), LOCK_EX) === false) throw new RuntimeException('não foi possível criar a chave de cifragem');
        }
        $b = base64_decode(trim((string)file_get_contents($arq)), true);
        return $b === false ? '' : hash('sha256', $b, true);
    }
}

/**
 * 10/12/2026 (pedido do usuário): o achado já está cadastrado no GreenPortal?
 *  - alteracao(): procura nas alterações da lei (legislacaoxalteracao, inclusive as cadastradas à mão) o ato publicado:
 *    CADASTRADA = a descrição cita o número do ato (com o tipo ou o ano); POSSIVEL = alteração com data a até 3 dias da publicação
 *    ou da data do ato.
 *  - norma(): a norma nova já está no catálogo (mesmo tipo, número e ano)?
 */
final class LeiMonitorJaCadastrado
{
    private const MESES = ['janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

    /** [tipo base, número sem pontos, ano, data do ato Y-m-d|null] a partir do título do ato (ex.: "LEI Nº 15.579, DE 9 DE DEZEMBRO DE 2026"). */
    public static function ato(string $ident): array
    {
        $t = LeiMonitorTexto::semAcento($ident);
        [$base] = LeiMonitorTexto::tipoBase(preg_replace('/^\s+/', '', $t));
        $num = preg_match('/\bn[o\.]*\s*(\d{1,3}(?:\.\d{3})+|\d+)/u', $t, $m) ? LeiMonitorTexto::numero($m[1]) : '';
        $data = null; $ano = '';
        if (preg_match('/de\s+(\d{1,2})o?\s+de\s+([a-z]+)\s+de\s+(\d{4})/u', $t, $m) && isset(self::MESES[$m[2]])) { $data = sprintf('%04d-%02d-%02d', (int)$m[3], self::MESES[$m[2]], (int)$m[1]); $ano = $m[3]; }
        elseif (preg_match('/(?:\/|de\s+)(\d{4})\b/u', $t, $m)) $ano = $m[1];
        return [$base, $num, $ano, $data];
    }

    /** $a: linha do achado (ATO, DATA_PUBLICACAO); $alts: alterações da lei. Devolve null ou ['nivel', 'cod', 'data', 'tipo', 'descricao']. */
    public static function alteracao(array $a, array $alts): ?array
    {
        [$base, $num, $ano, $dataAto] = self::ato((string)($a['ATO'] ?? ''));
        $pub = substr((string)($a['DATA_PUBLICACAO'] ?? ''), 0, 10);
        $tipoPalavra = ['lei' => 'lei', 'lc' => 'lei complementar', 'dl' => 'decreto', 'dleg' => 'decreto legislativo', 'mp' => 'medida provisoria', 'decreto' => 'decreto',
            'resolucao' => 'resolu', 'portaria' => 'portaria', 'in' => 'instrucao normativa', 'deliberacao' => 'deliberacao', 'nr' => 'nr'][$base] ?? '';
        $possivel = null;
        foreach ($alts as $r) {
            $r = array_change_key_case($r, CASE_LOWER);
            $desc = LeiMonitorTexto::semAcento((string)($r['descricao'] ?? '') . ' ' . (string)($r['tipo'] ?? ''));
            $dt = substr((string)($r['data_da_alteracao'] ?? ''), 0, 10);
            $item = ['cod' => (int)($r['codalteracao'] ?? 0), 'data' => $dt, 'tipo' => trim((string)($r['tipo'] ?? '')), 'descricao' => mb_substr(trim((string)($r['descricao'] ?? '')), 0, 400)];
            if ($num !== '') {
                $re = '/(?<!\d)' . implode('\.?', preg_split('/(?=(\d{3})+$)/', $num, -1, PREG_SPLIT_NO_EMPTY)) . '(?!\d)/u';
                if (preg_match($re, $desc)) {
                    $comTipo = $tipoPalavra !== '' && str_contains($desc, $tipoPalavra);
                    $comAno = $ano !== '' && str_contains($desc, $ano);
                    if (strlen($num) >= 3 ? ($comTipo || $comAno) : ($comTipo && $comAno)) return ['nivel' => 'CADASTRADA'] + $item;
                }
            }
            if ($dt !== '' && !$possivel) foreach (array_filter([$pub, $dataAto]) as $ref)
                if (abs(strtotime($dt) - strtotime($ref)) <= 3 * 86400) { $possivel = ['nivel' => 'POSSIVEL'] + $item; break; }
        }
        return $possivel;
    }

    /** Linha do catálogo com o mesmo tipo, número e ano do ato (norma nova já incluída), ou null. $leis: linhas de vw_lei_monitor_indice com o mesmo NR. */
    public static function norma(string $ident, array $leis): ?array
    {
        [$base, $num, $ano] = self::ato($ident);
        if ($base === '' || $num === '') return null;
        foreach ($leis as $l) {
            $l = array_change_key_case($l, CASE_UPPER);
            [$b2] = LeiMonitorTexto::tipoBase((string)($l['DSCTIPO'] ?? ''));
            if ($b2 === $base && LeiMonitorTexto::numero((string)($l['NR'] ?? '')) === $num && ($ano === '' || LeiMonitorTexto::ano((string)($l['ANO'] ?? '')) === $ano))
                return ['codigo' => (string)($l['CODIGO'] ?? ''), 'cod' => (int)($l['CODLEGISLACAO'] ?? 0)];
        }
        return null;
    }
}
