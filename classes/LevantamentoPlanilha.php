<?php
declare(strict_types=1);

require_once __DIR__ . '/LegislacaoEmpresas.php';
require_once __DIR__ . '/AplicabilidadePerguntas.php';
require_once __DIR__ . '/PlanilhaLeitor.php';
require_once __DIR__ . '/BuscaExportacaoXlsx.php';
require_once __DIR__ . '/IaTaximetro.php';
require_once __DIR__ . '/InteligenciaArtificialDocumento.php';

/*
 * Manutenção Legal › Levantamento por planilha (migração 472, 09/12/2026). Pedido do usuário (09/12, 15:56): o administrador do
 * Green carrega uma planilha Excel num formato fixo com as perguntas respondidas por unidade; a IA define os requisitos legais
 * e, se a unidade já tem requisitos, só propõe os ajustes; a tela mostra os ajustes e pede confirmação antes de gravar.
 * Decisões (09/12, 15:59): retirar = inativar na unidade (sp_requisito_inativar, migração 286 — preserva histórico e evidências);
 * a planilha traz só as perguntas-chave aprovadas (uma por norma, migração 468) e a Observação livre; só o ADMINISTRADOR usa.
 *
 * Fluxo: modelo() → importar() (valida linha a linha; nada de IA) → analisar() uma unidade por vez (prompt LEG_LEVANTAMENTO_PROPOR
 * quando a unidade não tem nenhum requisito destas normas, LEG_LEVANTAMENTO_AJUSTAR quando tem; Configurações › Prompts de IA da
 * empresa; taxímetro LEG_LEVANTAMENTO da empresa) → revisão → aplicar() / recusar() só as propostas marcadas.
 * A IA só escolhe entre as leis candidatas (versões das normas no catálogo) e os requisitos existentes daquelas normas: o código
 * confere cada proposta e descarta o que sair disso. As respostas também vão para o Questionário de aplicabilidade da unidade
 * (ml_aplicab_resposta_chave, origem PLANILHA). Dados da empresa: tabelas ml_levant* (views vw_ml_levant*), por sp_crud_*.
 */
final class LevantamentoPlanilha
{
    public const TIPO_IA = 'LEG_LEVANTAMENTO';
    public const COLUNAS = ['Código da unidade', 'Unidade', 'Norma', 'Código da pergunta', 'Pergunta', 'Resposta (Sim/Não/Não sei)', 'Observação'];
    private const RESP = ['SIM' => 'S', 'S' => 'S', 'YES' => 'S', 'SI' => 'S', 'SÍ' => 'S', 'NAO' => 'N', 'NÃO' => 'N', 'N' => 'N', 'NO' => 'N',
        'NAO SEI' => 'X', 'NÃO SEI' => 'X', 'NS' => 'X', "DON'T KNOW" => 'X', 'NO SE' => 'X', 'NO SÉ' => 'X', '?' => 'X'];

    public static function pdo(int $codempresa): PDO { return LegislacaoEmpresas::pdo($codempresa); }
    private static function sel(PDO $p, string $t, array $f = [], int $max = 0): array { return array_map(static fn($r) => array_change_key_case($r, CASE_UPPER), LegislacaoEmpresas::ler($p, $t, $f, $max)); }
    private static function chamar(PDO $p, string $sql, array $par): array { $s = $p->prepare($sql); $s->execute($par); $r = []; do { try { $r = array_merge($r, $s->fetchAll(PDO::FETCH_ASSOC)); } catch (Throwable) {} } while ($s->nextRowset()); $s->closeCursor(); return $r; }
    private static function ins(PDO $p, string $t, array $d): int { $r = self::chamar($p, 'CALL sp_crud_insert(?, ?)', [$t, json_encode($d, JSON_UNESCAPED_UNICODE)]); return (int)($r[0]['chave_gerada'] ?? 0); }
    private static function upd(PDO $p, string $t, array $k, array $d): void { self::chamar($p, 'CALL sp_crud_update(?, ?, ?)', [$t, json_encode($k), json_encode($d, JSON_UNESCAPED_UNICODE)]); }
    public static function instalada(PDO $p): bool { try { return (bool)self::chamar($p, "SELECT 1 AS X FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ml_levant_proposta'", []); } catch (Throwable) { return false; } }

    /** Perguntas-chave aprovadas: id => [grupo, texto, ajuda, leis[codlegislacao => [...]]] */
    public static function perguntas(bool $comLeis = false): array
    {
        $o = [];
        foreach (AplicabilidadePerguntas::lista() as $p) {
            if ((string)$p['SITUACAO'] !== 'APROVADA') continue;
            $id = (int)$p['CODAPLICABPERGUNTA'];
            $o[$id] = ['grupo' => (string)$p['GRUPO'], 'texto' => (string)$p['TEXTO_PT'], 'ajuda' => (string)$p['AJUDA_PT'], 'leis' => []];
            if ($comLeis) foreach (AplicabilidadePerguntas::leis($id) as $l) if (!preg_match('/revogad/i', (string)$l['SITUACAO_LEI']))
                $o[$id]['leis'][(int)$l['CODLEGISLACAO']] = ['codigo' => (string)$l['CODIGO'], 'tipo' => trim((string)$l['DSCTIPO']), 'numero' => (string)$l['NR'], 'ano' => (string)$l['ANO'], 'situacao' => (string)$l['SITUACAO_LEI'], 'ambito' => (int)($l['CODAMBITO'] ?? 0), 'dica' => (string)$l['DICA']];
        }
        return $o;
    }

    /** Âmbitos de glegislacao_dbp: CODAMBITO => DSCAMBITO ("Federal", "Estadual - São Paulo", "Municipal - Itatiaia"...). */
    private static ?array $ambitos = null;
    private static function ambitos(): array
    {
        if (self::$ambitos === null) {
            self::$ambitos = [];
            try { foreach (MigracaoCrud::selecionar(AplicabilidadePerguntas::legislacao(), 'ambitos') as $a) { $a = array_change_key_case($a, CASE_UPPER); self::$ambitos[(int)$a['CODAMBITO']] = trim((string)$a['DSCAMBITO']); } } catch (Throwable) {}
        }
        return self::$ambitos;
    }

    // ------------------------------------------------------------------ modelo e importação
    /** Gera o .xlsx do modelo da empresa (unidades × perguntas aprovadas, com a resposta já gravada no questionário, se houver). */
    public static function modelo(int $codempresa, string $arquivo, string $usuario): int
    {
        $p = self::pdo($codempresa);
        $atuais = [];
        try { foreach (self::sel($p, 'vw_ml_aplicab_resposta_chave') as $r) $atuais[(int)$r['CODUNIDADE']][(int)$r['CODAPLICABPERGUNTA']] = (string)$r['RESPOSTA']; } catch (Throwable) {}
        $txt = ['S' => 'Sim', 'N' => 'Não', 'X' => 'Não sei'];
        $linhas = [];
        $perg = self::perguntas();
        foreach (LegislacaoEmpresas::unidades($codempresa) as $cu => $nome) foreach ($perg as $id => $q)
            $linhas[] = array_combine(self::COLUNAS, [$cu, $nome, $q['grupo'], $id, $q['texto'], $txt[$atuais[$cu][$id] ?? ''] ?? '', '']);
        $emp = LegislacaoEmpresas::migradas()[$codempresa]['nome'] ?? '';
        BuscaExportacaoXlsx::gravar($arquivo, $linhas, $usuario, 'Levantamento de requisitos por planilha — ' . $emp . ' (preencha a Resposta e a Observação; não mude as colunas)',
            ['Código da unidade' => 12, 'Unidade' => 28, 'Norma' => 14, 'Código da pergunta' => 12, 'Pergunta' => 80, 'Resposta (Sim/Não/Não sei)' => 16, 'Observação' => 60]);
        return count($linhas);
    }

    private static function norm(string $v): string { $v = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $v))); return rtrim($v, '.'); }

    /**
     * Lê e confere a planilha. Sem erros, grava o levantamento (ml_levant, ml_levant_resposta, ml_levant_unidade) e devolve
     * ['ok' => true, 'codlevant' => n, ...]; com erros devolve ['ok' => false, 'erros' => [...]] e não grava nada.
     */
    public static function importar(int $codempresa, string $arquivo, string $nomeOriginal, string $usuario): array
    {
        $p = self::pdo($codempresa);
        $planilha = PlanilhaLeitor::ler($arquivo, $nomeOriginal);
        $cab = 0; $col = [];
        foreach ($planilha as $l => $cels) {
            $mapa = [];
            foreach ($cels as $c => $v) foreach (self::COLUNAS as $nome) if (self::norm((string)$v) === self::norm($nome)) $mapa[$nome] = $c;
            if (isset($mapa['Código da unidade'], $mapa['Código da pergunta'], $mapa['Resposta (Sim/Não/Não sei)'])) { $cab = $l; $col = $mapa; break; }
        }
        if (!$cab) return ['ok' => false, 'erros' => ['Cabeçalho não encontrado: use o modelo baixado desta tela (colunas ' . implode(', ', self::COLUNAS) . ').']];
        $unidades = LegislacaoEmpresas::unidades($codempresa);
        $perg = self::perguntas();
        $erros = []; $resp = []; $vazias = 0;
        foreach ($planilha as $l => $cels) {
            if ($l <= $cab) continue;
            $cu = trim((string)($cels[$col['Código da unidade']] ?? '')); $cp = trim((string)($cels[$col['Código da pergunta']] ?? ''));
            $r = self::norm((string)($cels[$col['Resposta (Sim/Não/Não sei)']] ?? '')); $obs = trim((string)($cels[$col['Observação'] ?? 0] ?? ''));
            if ($cu === '' && $cp === '' && $r === '' && $obs === '') continue;
            if (!ctype_digit($cu) || !isset($unidades[(int)$cu])) { $erros[] = "Linha $l: código da unidade \"$cu\" não é uma unidade da empresa usada na Manutenção Legal."; continue; }
            if (!ctype_digit($cp) || !isset($perg[(int)$cp])) { $erros[] = "Linha $l: código da pergunta \"$cp\" não é uma pergunta-chave aprovada."; continue; }
            if ($r === '') { $vazias++; if ($obs === '') continue; $erros[] = "Linha $l: há observação mas falta a resposta (Sim, Não ou Não sei)."; continue; }
            if (!isset(self::RESP[$r])) { $erros[] = "Linha $l: resposta \"$r\" inválida (use Sim, Não ou Não sei)."; continue; }
            if (isset($resp[(int)$cu][(int)$cp])) { $erros[] = "Linha $l: a pergunta $cp da unidade $cu aparece mais de uma vez."; continue; }
            $resp[(int)$cu][(int)$cp] = ['r' => self::RESP[$r], 'obs' => mb_substr($obs, 0, 2000)];
        }
        if (!$resp && !$erros) $erros[] = 'Nenhuma resposta preenchida.';
        if ($erros) return ['ok' => false, 'erros' => array_slice($erros, 0, 200), 'total_erros' => count($erros)];
        $n = array_sum(array_map('count', $resp));
        $id = self::ins($p, 'ml_levant', ['ARQUIVO' => mb_substr($nomeOriginal, 0, 255), 'USUARIO' => mb_substr($usuario, 0, 150), 'SITUACAO' => 'EM_ANALISE', 'UNIDADES' => count($resp), 'RESPOSTAS' => $n]);
        if (!$id) throw new RuntimeException('Não foi possível gravar o levantamento.');
        foreach ($resp as $cu => $rs) {
            self::ins($p, 'ml_levant_unidade', ['CODLEVANT' => $id, 'CODUNIDADE' => $cu, 'SITUACAO' => 'PENDENTE']);
            foreach ($rs as $cp => $x) self::ins($p, 'ml_levant_resposta', ['CODLEVANT' => $id, 'CODUNIDADE' => $cu, 'CODAPLICABPERGUNTA' => $cp, 'GRUPO' => $perg[$cp]['grupo'], 'RESPOSTA' => $x['r'], 'OBSERVACAO' => $x['obs'] !== '' ? $x['obs'] : null]);
        }
        return ['ok' => true, 'codlevant' => $id, 'unidades' => count($resp), 'respostas' => $n, 'sem_resposta' => $vazias];
    }

    // ------------------------------------------------------------------ análise da IA
    /**
     * Analisa uma unidade. O código decide tudo o que sai direto das respostas (revisão de 09/12/2026, depois do 1º teste):
     *   Não      → inativa todos os requisitos da unidade daquela norma;
     *   Sim      → mantém os vigentes; se a unidade não tem nenhuma versão vigente do catálogo, inclui (uma candidata) ou pede
     *              à IA para escolher (várias candidatas); versão revogada vira TROCAR (quando entra outra) ou INATIVAR (quando já há vigente);
     *   Não sei  → mantém tudo; só pergunta à IA se houver observação.
     * A IA só escolhe versões entre as candidatas das normas que precisam de escolha; se não escolher, todas as candidatas
     * ficam propostas para o administrador marcar a certa. Sem norma que precise de escolha, não chama a IA (custo zero).
     */
    public static function analisar(int $codempresa, int $codlevant, int $codunidade, string $idioma, int $codusuarioLocal): array
    {
        $p = self::pdo($codempresa);
        $un = self::sel($p, 'vw_ml_levant_unidade', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $codunidade], 1)[0] ?? null;
        if (!$un) throw new RuntimeException('Unidade não está neste levantamento.');
        if (in_array((string)$un['SITUACAO'], ['APLICADA'], true)) throw new RuntimeException('Esta unidade já foi aplicada.');
        $perg = self::perguntas(true);
        $resp = self::sel($p, 'vw_ml_levant_resposta', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $codunidade], 500);
        $G = []; $catalogo = [];
        // 10/12/2026 (teste Arno): lei estadual/municipal de outro estado ou cidade não é candidata da unidade (âmbitos da unidade:
        // vw_unidades_grid, migração 478). Antes, a pergunta ligada só a leis de SP propunha essas leis para fábricas do RJ.
        $uAmb = self::sel($p, 'vw_unidades_grid', ['CODUNIDADE' => $codunidade], 1)[0] ?? [];
        $locais = array_values(array_filter([(int)($uAmb['CODAMBITO_ESTADUAL'] ?? 0), (int)($uAmb['CODAMBITO_MUNICIPAL'] ?? 0)]));
        $temAmb = array_key_exists('CODAMBITO_ESTADUAL', $uAmb); $nomesAmb = self::ambitos(); $foraLocal = [];
        $doLocal = static function (array $l) use ($temAmb, $locais, $nomesAmb, &$foraLocal): bool {
            if (!$temAmb) return true; // banco sem a migração 478: não filtra
            $d = $nomesAmb[(int)($l['ambito'] ?? 0)] ?? '';
            if (!preg_match('/^(Estadual|Municipal) - /u', $d) || in_array((int)$l['ambito'], $locais, true)) return true;
            $foraLocal[$l['codigo']] = $d; return false;
        };
        foreach ($resp as $r) {
            $q = $perg[(int)$r['CODAPLICABPERGUNTA']] ?? null; if (!$q) continue;
            $G[$q['grupo']] = ['r' => (string)$r['RESPOSTA'], 'obs' => trim((string)($r['OBSERVACAO'] ?? '')), 'pergunta' => $q['texto'], 'cand' => array_filter($q['leis'], $doLocal), 'exist' => []];
            foreach ($G[$q['grupo']]['cand'] as $cl => $l) $catalogo[$cl] = $q['grupo'];
        }
        // requisitos que a unidade já tem destas normas (pela lei do catálogo ou pela norma: tipo + número), com a situação da lei
        $leg = AplicabilidadePerguntas::legislacao();
        foreach (self::sel($p, 'vw_modulolegal_requisitos_grid', ['CODUNIDADE' => $codunidade], 50000) as $l) {
            $cl = (int)($l['CODLEGISLACAO'] ?? 0); if ($cl <= 0) continue;
            $g = $catalogo[$cl] ?? AplicabilidadePerguntas::grupoDaLei((string)($l['DSCTIPO'] ?? ''), (string)($l['NR'] ?? ''), (string)($l['ANO'] ?? ''));
            if (!isset($G[$g]) || isset($G[$g]['exist'][$cl])) continue;
            $sit = (string)(array_change_key_case((array)MigracaoCrud::primeiro($leg, 'legislacao', ['CODLEGISLACAO' => $cl]))['situacao_da_lei'] ?? '');
            $G[$g]['exist'][$cl] = ['codigo' => (string)$l['CODIGO'], 'revogada' => stripos($sit, 'revogad') !== false, 'catalogo' => isset($G[$g]['cand'][$cl])];
        }
        $recusadas = [];
        foreach (self::sel($p, 'vw_ml_levant_proposta', ['CODUNIDADE' => $codunidade, 'DECISAO' => 'RECUSADA'], 2000) as $x) $recusadas[(string)$x['ACAO'] . ':' . (int)$x['CODLEGISLACAO']] = true;
        $rot = ['S' => 'Sim', 'N' => 'Não', 'X' => 'Não sei'];
        $motivoBase = static fn(array $d): string => 'Respondeu ' . $rot[$d['r']] . ' a "' . mb_strimwidth($d['pergunta'], 0, 110, '…') . '"' . ($d['obs'] !== '' ? ' (obs.: ' . mb_strimwidth($d['obs'], 0, 120, '…') . ')' : '');
        $out = []; $paraIa = [];
        foreach ($G as $g => $d) {
            $base = $motivoBase($d);
            if ($d['r'] === 'N') { foreach ($d['exist'] as $cl => $e) $out[] = ['INATIVAR', $cl, null, $g, $base . '.']; continue; }
            $temVigenteCatalogo = false;
            foreach ($d['exist'] as $cl => $e) if (!$e['revogada']) { $out[] = ['MANTER', $cl, null, $g, $base . '; requisito vigente.']; if ($e['catalogo']) $temVigenteCatalogo = true; }
            $revogadas = array_keys(array_filter($d['exist'], static fn($e) => $e['revogada']));
            if ($d['r'] === 'X') {
                foreach ($revogadas as $cl) $out[] = ['MANTER', $cl, null, $g, $base . '; versão revogada mantida até a resposta ser confirmada.'];
                if ($d['obs'] !== '' && $d['cand']) $paraIa[$g] = ['revogadas' => $revogadas, 'precisa' => false];
                continue;
            }
            $faltam = array_diff_key($d['cand'], $d['exist']);
            if (!$temVigenteCatalogo && count($d['cand']) === 1 && $faltam) $paraIa[$g] = ['revogadas' => $revogadas, 'precisa' => true, 'escolha' => array_keys($faltam), 'motivo' => $base . '; única versão vigente no catálogo.'];
            elseif ($faltam && (!$temVigenteCatalogo || $d['obs'] !== '')) $paraIa[$g] = ['revogadas' => $revogadas, 'precisa' => !$temVigenteCatalogo];
            else { $temVigente = (bool)array_filter($d['exist'], static fn($e) => !$e['revogada']);
                foreach ($revogadas as $cl) $out[] = $temVigente ? ['INATIVAR', $cl, null, $g, 'Versão revogada; a unidade já tem a versão vigente da norma.'] : ['MANTER', $cl, null, $g, $base . '; versão revogada, sem versão vigente no catálogo.']; }
        }
        // IA: só as normas com mais de uma versão possível (ou observação para pesar)
        $pedir = array_filter($paraIa, static fn($x) => !isset($x['escolha']));
        $resumoIa = ''; $prompt = null; $descartadas = 0; $escolhas = []; $limitadas = [];
        if ($pedir) {
            $entrada = ['unidade' => (string)(LegislacaoEmpresas::unidades($codempresa)[$codunidade] ?? $codunidade), 'normas' => []];
            foreach ($pedir as $g => $x) { $d = $G[$g];
                $entrada['normas'][] = ['norma' => $g, 'pergunta' => $d['pergunta'], 'resposta' => $rot[$d['r']], 'observacao' => $d['obs'],
                    'candidatas' => array_map(static fn($cl, $l) => ['codlegislacao' => $cl, 'codigo' => $l['codigo'], 'dica' => $l['dica']] + (isset($recusadas['INCLUIR:' . $cl]) ? ['recusada_antes' => true] : []), array_keys($d['cand']), $d['cand']),
                    'versoes_que_a_unidade_ja_tem' => array_values(array_map(static fn($e) => $e['codigo'] . ($e['revogada'] ? ' (revogada)' : ''), $d['exist']))]; }
            $prompt = array_filter($G, static fn($d) => $d['exist']) ? 'LEG_LEVANTAMENTO_AJUSTAR' : 'LEG_LEVANTAMENTO_PROPOR';
            $texto = trim((string)((self::chamar($p, 'CALL sp_ia_prompt_obter(?, ?)', [$prompt, $idioma])[0] ?? [])['prompt'] ?? ''));
            if ($texto === '') throw new RuntimeException("Prompt $prompt não cadastrado nesta empresa (Configurações › Prompts de IA; migração 472).");
            IaTaximetro::exigirDisponivel($p, self::TIPO_IA);
            IaTaximetro::contexto($p, ['tipo' => self::TIPO_IA, 'modulo' => 'Módulo Legal', 'entidade' => 'ml_levant_unidade', 'registro' => (string)$un['CODLEVANTUN'], 'codusuario' => $codusuarioLocal ?: null, 'origem' => 'TELA']);
            try { $r = InteligenciaArtificialDocumento::analisar(json_encode($entrada, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), $texto, $idioma); }
            finally { IaTaximetro::limpar(); }
            $r = is_array($r['sugestao'] ?? null) ? $r['sugestao'] : $r;
            $resumoIa = trim((string)($r['resumo'] ?? ''));
            foreach ((array)($r['escolhas'] ?? $r['propostas'] ?? []) as $x) {
                $cl = (int)($x['codlegislacao'] ?? 0); $g = $catalogo[$cl] ?? null;
                if (!$g || !isset($pedir[$g]) || isset($G[$g]['exist'][$cl]) || isset($escolhas[$g][$cl])) { $descartadas++; continue; }
                $escolhas[$g][$cl] = mb_substr(trim((string)($x['motivo'] ?? '')), 0, 600);
            }
            // 09/12/2026 (teste na MODELO: a IA escolheu os 11 anexos da NR 07 sem observação): sem observação, uma versão por norma
            $limitadas = [];
            foreach ($escolhas as $g => $lista) if (count($lista) > 1 && $G[$g]['obs'] === '') { $escolhas[$g] = array_slice($lista, 0, 1, true); $limitadas[] = $g; }
        }
        $semEscolha = [];
        foreach ($paraIa as $g => $x) {
            $d = $G[$g]; $base = $motivoBase($d); $inc = [];
            if (isset($x['escolha'])) foreach ($x['escolha'] as $cl) $inc[$cl] = $x['motivo'];
            elseif (!empty($escolhas[$g])) foreach ($escolhas[$g] as $cl => $m) $inc[$cl] = $base . '. IA: ' . $m . ($d['r'] === 'X' ? ' (confirmar: resposta Não sei)' : '');
            elseif ($x['precisa']) { $semEscolha[] = $g; foreach (array_diff_key($d['cand'], $d['exist']) as $cl => $l) $inc[$cl] = $base . '. A IA não escolheu a versão: marque só a(s) que se aplica(m).'; }
            $rev = $x['revogadas'];
            foreach ($inc as $cl => $m) { $sub = $d['r'] === 'S' ? array_shift($rev) : null; $out[] = [$sub ? 'TROCAR' : 'INCLUIR', $cl, $sub, $g, $m]; }
            if ($d['r'] === 'S') foreach ($rev as $cl) $out[] = [$inc || !$x['precisa'] ? 'INATIVAR' : 'MANTER', $cl, null, $g, $inc || !$x['precisa'] ? 'Versão revogada; a vigente fica na unidade.' : 'Versão revogada mantida até escolher a vigente.'];
        }
        // nova análise substitui as propostas pendentes da unidade neste levantamento
        foreach (self::sel($p, 'vw_ml_levant_proposta', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $codunidade], 2000) as $x)
            if (in_array((string)$x['DECISAO'], ['PENDENTE', 'MANTIDA'], true)) self::chamar($p, 'CALL sp_crud_delete(?, ?)', ['ml_levant_proposta', json_encode(['CODLEVANTPROP' => (int)$x['CODLEVANTPROP']])]);
        $conta = ['INCLUIR' => 0, 'TROCAR' => 0, 'INATIVAR' => 0, 'MANTER' => 0];
        foreach ($out as [$acao, $cl, $sub, $g, $m]) {
            $conta[$acao]++;
            self::ins($p, 'ml_levant_proposta', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $codunidade, 'DECISAO' => $acao === 'MANTER' ? 'MANTIDA' : 'PENDENTE',
                'ACAO' => $acao, 'CODLEGISLACAO' => $cl, 'SUBSTITUI' => $sub, 'NORMA' => mb_substr($g, 0, 80), 'MOTIVO' => mb_substr($m, 0, 1000)]);
        }
        $resumo = "{$conta['INCLUIR']} inclusão(ões), {$conta['TROCAR']} troca(s) de versão, {$conta['INATIVAR']} inativação(ões); {$conta['MANTER']} requisito(s) mantido(s)."
            . ($prompt ? ' A IA escolheu a versão de ' . count($pedir) . ' norma(s).' : ' Não foi preciso usar a IA.') . ($resumoIa !== '' ? ' ' . $resumoIa : '');
        $erro = trim(($descartadas ? "$descartadas escolha(s) da IA descartada(s) (lei fora das candidatas). " : '') . (!empty($limitadas) ? 'Sem observação, ficou uma versão por norma em: ' . implode(', ', $limitadas) . ' (escreva na observação o que a unidade tem para incluir outras). ' : '') . ($semEscolha ? 'Sem escolha da IA, todas as versões ficaram propostas para: ' . implode(', ', $semEscolha) . '. ' : '') . ($foraLocal ? 'Fora do estado/município da unidade (não propostas): ' . implode(', ', array_map(static fn($c, $d) => "$c ($d)", array_keys($foraLocal), $foraLocal)) . '.' : ''));
        self::upd($p, 'ml_levant_unidade', ['CODLEVANTUN' => (int)$un['CODLEVANTUN']], ['SITUACAO' => 'ANALISADA', 'PROMPT' => $prompt, 'RESUMO' => mb_substr($resumo, 0, 2000),
            'ERRO' => $erro !== '' ? mb_substr($erro, 0, 1000) : null, 'ANALISADO_EM' => date('Y-m-d H:i:s')]);
        return ['propostas' => count($out), 'descartadas' => $descartadas, 'prompt' => $prompt, 'ia_normas' => count($pedir)] + $conta;
    }

    // ------------------------------------------------------------------ decisão
    /** Aplica as propostas marcadas (INCLUIR, TROCAR, INATIVAR) nos requisitos da unidade. Devolve [aplicadas, erros[]]. */
    public static function aplicar(int $codempresa, int $codlevant, array $ids, string $usuario, int $codusuarioLocal, ?array $responsavel = null): array
    {
        $p = self::pdo($codempresa);
        $props = []; foreach (self::sel($p, 'vw_ml_levant_proposta', ['CODLEVANT' => $codlevant], 5000) as $x) $props[(int)$x['CODLEVANTPROP']] = $x;
        $feitas = 0; $erros = []; $unidades = []; $novos = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $x = $props[$id] ?? null;
            if (!$x || (string)$x['DECISAO'] !== 'PENDENTE') continue;
            $cu = (int)$x['CODUNIDADE']; $cl = (int)$x['CODLEGISLACAO']; $motivo = 'Levantamento por planilha nº ' . $codlevant . ': ' . ((string)$x['MOTIVO'] ?: (string)$x['ACAO']);
            try {
                $res = match ((string)$x['ACAO']) {
                    'INCLUIR' => self::incluir($p, $codempresa, $cl, $cu, $motivo, $codusuarioLocal),
                    'INATIVAR' => self::inativar($p, $cl, $cu, $motivo, $codusuarioLocal),
                    'TROCAR' => self::incluir($p, $codempresa, $cl, $cu, $motivo, $codusuarioLocal) . '; ' . self::inativar($p, (int)$x['SUBSTITUI'], $cu, $motivo, $codusuarioLocal),
                    default => 'nada a fazer',
                };
                self::upd($p, 'ml_levant_proposta', ['CODLEVANTPROP' => $id], ['DECISAO' => 'APLICADA', 'DECIDIDO_POR' => mb_substr($usuario, 0, 150), 'DECIDIDO_EM' => date('Y-m-d H:i:s'), 'RESULTADO' => mb_substr($res, 0, 500)]);
                $feitas++; $unidades[$cu] = true;
                if (in_array((string)$x['ACAO'], ['INCLUIR', 'TROCAR'], true)) $novos[] = [$cl, $cu];
            } catch (Throwable $e) { $erros[] = (string)$x['CODIGO'] . ': ' . $e->getMessage(); }
        }
        foreach (array_keys($unidades) as $cu) self::fecharUnidade($p, $codlevant, $cu);
        // 10/12/2026: responsável dos requisitos que entraram (padrão: o Gestor; o administrador pode escolher outro usuário ou equipe).
        // Fica como regra de registro das Regras de responsáveis (classes/RequisitoResponsaveis.php); não troca quem já respondia.
        $resp = null;
        if ($novos && $responsavel && (int)($responsavel['id'] ?? 0) > 0) {
            require_once __DIR__ . '/RequisitoResponsaveis.php';
            try { $resp = RequisitoResponsaveis::atribuir($p, $novos, (string)($responsavel['tipo'] ?? 'USUARIO'), (int)$responsavel['id'], false, $codusuarioLocal); }
            catch (Throwable $e) { $erros[] = 'Responsável: ' . $e->getMessage(); }
        }
        return ['aplicadas' => $feitas, 'erros' => $erros, 'responsavel' => $resp];
    }

    public static function recusar(int $codempresa, int $codlevant, array $ids, string $usuario): int
    {
        $p = self::pdo($codempresa); $n = 0; $unidades = [];
        foreach (self::sel($p, 'vw_ml_levant_proposta', ['CODLEVANT' => $codlevant], 5000) as $x) {
            if (!in_array((int)$x['CODLEVANTPROP'], array_map('intval', $ids), true) || (string)$x['DECISAO'] !== 'PENDENTE') continue;
            self::upd($p, 'ml_levant_proposta', ['CODLEVANTPROP' => (int)$x['CODLEVANTPROP']], ['DECISAO' => 'RECUSADA', 'DECIDIDO_POR' => mb_substr($usuario, 0, 150), 'DECIDIDO_EM' => date('Y-m-d H:i:s')]);
            $n++; $unidades[(int)$x['CODUNIDADE']] = true;
        }
        foreach (array_keys($unidades) as $cu) self::fecharUnidade($p, $codlevant, $cu);
        return $n;
    }

    /**
     * Desfaz propostas já aplicadas (volta para PENDENTE): INATIVAR → reativa; INCLUIR → inativa (o vínculo fica nos
     * Requisitos inativados, com o histórico); TROCAR → inativa a nova e reativa a substituída. A unidade volta para revisão.
     */
    public static function desfazer(int $codempresa, int $codlevant, array $ids, string $usuario, int $codusuarioLocal): array
    {
        $p = self::pdo($codempresa); $feitas = 0; $erros = []; $ids = array_map('intval', $ids);
        foreach (self::sel($p, 'vw_ml_levant_proposta', ['CODLEVANT' => $codlevant], 5000) as $x) {
            if (!in_array((int)$x['CODLEVANTPROP'], $ids, true) || (string)$x['DECISAO'] !== 'APLICADA') continue;
            $cu = (int)$x['CODUNIDADE']; $cl = (int)$x['CODLEGISLACAO']; $motivo = 'Desfeito no levantamento por planilha nº ' . $codlevant . ' por ' . $usuario . '.';
            try {
                $res = match ((string)$x['ACAO']) {
                    'INATIVAR' => self::reativar($p, $cl, $cu, $motivo, $codusuarioLocal),
                    'INCLUIR' => self::inativar($p, $cl, $cu, $motivo, $codusuarioLocal),
                    'TROCAR' => self::inativar($p, $cl, $cu, $motivo, $codusuarioLocal) . '; ' . self::reativar($p, (int)$x['SUBSTITUI'], $cu, $motivo, $codusuarioLocal),
                    default => 'nada a fazer',
                };
                self::upd($p, 'ml_levant_proposta', ['CODLEVANTPROP' => (int)$x['CODLEVANTPROP']], ['DECISAO' => 'PENDENTE', 'DECIDIDO_POR' => null, 'DECIDIDO_EM' => null,
                    'RESULTADO' => mb_substr('Desfeita em ' . date('d/m/Y H:i') . ' por ' . $usuario . ' (' . $res . ')', 0, 500)]);
                $un = self::sel($p, 'vw_ml_levant_unidade', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $cu], 1)[0] ?? null;
                if ($un && (string)$un['SITUACAO'] === 'APLICADA') self::upd($p, 'ml_levant_unidade', ['CODLEVANTUN' => (int)$un['CODLEVANTUN']], ['SITUACAO' => 'ANALISADA']);
                self::upd($p, 'ml_levant', ['CODLEVANT' => $codlevant], ['SITUACAO' => 'EM_ANALISE']);
                $feitas++;
            } catch (Throwable $e) { $erros[] = (string)$x['CODIGO'] . ': ' . $e->getMessage(); }
        }
        return ['desfeitas' => $feitas, 'erros' => $erros];
    }

    private static function reativar(PDO $p, int $cl, int $cu, string $motivo, int $uid): string
    {
        self::chamar($p, 'CALL sp_requisito_reativar(?, ?, ?, ?, @r_lev)', [$cl, $cu, mb_substr($motivo, 0, 2000), $uid ?: null]);
        $r = (string)(self::chamar($p, 'SELECT @r_lev AS R', [])[0]['R'] ?? '');
        if (!in_array($r, ['OK', 'JA_ATIVO'], true)) throw new RuntimeException('não foi possível reativar (' . ($r ?: 'erro') . ')');
        return $r === 'OK' ? 'reativado' : 'já estava ativo';
    }

    /** Sem propostas pendentes: unidade APLICADA e respostas gravadas no Questionário de aplicabilidade (origem PLANILHA). */
    private static function fecharUnidade(PDO $p, int $codlevant, int $cu): void
    {
        if (self::sel($p, 'vw_ml_levant_proposta', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $cu, 'DECISAO' => 'PENDENTE'], 1)) return;
        $un = self::sel($p, 'vw_ml_levant_unidade', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $cu], 1)[0] ?? null;
        if ($un) self::upd($p, 'ml_levant_unidade', ['CODLEVANTUN' => (int)$un['CODLEVANTUN']], ['SITUACAO' => 'APLICADA']);
        try {
            $atuais = []; foreach (self::sel($p, 'ml_aplicab_resposta_chave', ['CODUNIDADE' => $cu], 2000) as $r) $atuais[(int)$r['CODAPLICABPERGUNTA']] = $r;
            foreach (self::sel($p, 'vw_ml_levant_resposta', ['CODLEVANT' => $codlevant, 'CODUNIDADE' => $cu], 500) as $r) {
                if (!in_array((string)$r['RESPOSTA'], ['S', 'N'], true)) continue;
                $d = ['RESPOSTA' => (string)$r['RESPOSTA'], 'ORIGEM' => 'PLANILHA', 'RESPONDIDO_EM' => date('Y-m-d H:i:s')];
                $a = $atuais[(int)$r['CODAPLICABPERGUNTA']] ?? null;
                if ($a) self::upd($p, 'ml_aplicab_resposta_chave', ['CODAPLICABRESPCHAVE' => (int)$a['CODAPLICABRESPCHAVE']], $d);
                else self::ins($p, 'ml_aplicab_resposta_chave', ['CODUNIDADE' => $cu, 'CODAPLICABPERGUNTA' => (int)$r['CODAPLICABPERGUNTA']] + $d);
            }
        } catch (Throwable) { /* empresa sem a migração 469: o levantamento vale do mesmo jeito */ }
        $pend = self::sel($p, 'vw_ml_levant_unidade', ['CODLEVANT' => $codlevant], 2000);
        if ($pend && !array_filter($pend, static fn($u) => (string)$u['SITUACAO'] !== 'APLICADA')) self::upd($p, 'ml_levant', ['CODLEVANT' => $codlevant], ['SITUACAO' => 'CONCLUIDO']);
    }

    /** Inclui o requisito; se a lei estava inativada na unidade, reativa (volta com o histórico e as evidências). */
    private static function incluir(PDO $p, int $codempresa, int $cl, int $cu, string $motivo, int $uid): string
    {
        if (self::sel($p, 'legislacaoxempresa', ['CODLEGISLACAO' => $cl, 'codunidade' => $cu], 1)) return 'já era requisito';
        $inativa = false;
        try { $inativa = (bool)self::sel($p, 'vw_requisitos_inativados_grid', ['CODLEGISLACAO' => $cl, 'CODUNIDADE' => $cu], 1); } catch (Throwable) {}
        if ($inativa) {
            self::chamar($p, 'CALL sp_requisito_reativar(?, ?, ?, ?, @r_lev)', [$cl, $cu, mb_substr($motivo, 0, 2000), $uid ?: null]);
            $r = (string)(self::chamar($p, 'SELECT @r_lev AS R', [])[0]['R'] ?? '');
            if (!in_array($r, ['OK', 'JA_ATIVO'], true)) throw new RuntimeException('não foi possível reativar (' . ($r ?: 'erro') . ')');
            return 'reativado';
        }
        LegislacaoEmpresas::vincular($cl, $codempresa, $cu);
        return 'incluído';
    }

    private static function inativar(PDO $p, int $cl, int $cu, string $motivo, int $uid): string
    {
        self::chamar($p, 'CALL sp_requisito_inativar(?, ?, ?, ?, @r_lev)', [$cl, $cu, mb_substr(str_pad($motivo, 10, '.'), 0, 2000), $uid ?: null]);
        $r = (string)(self::chamar($p, 'SELECT @r_lev AS R', [])[0]['R'] ?? '');
        if ($r === 'NAO_ENCONTRADO') return 'já não era requisito';
        if ($r !== 'OK') throw new RuntimeException('não foi possível inativar (' . ($r ?: 'erro') . ')');
        return 'inativado';
    }
}
