<?php
declare(strict_types=1);
/*
 * Relacionamentos de um requisito legal (lei × unidade) — 08/12/2026.
 * Usado pelo popup principal/modulolegal_requisito_relacionamentos.php (aberto pela seta do grid de Requisitos legais)
 * e por principal/api/requisito_associacoes.php (acao=qtd: contagem em lote para mostrar a seta só onde há relacionamentos).
 * Só leitura: views (SELECT) e sp_crud_select. Nada é gravado.
 *
 * Seções: Lei · Situação do atendimento (e itens avaliados) · Responsáveis · Histórico (situação, nível de controle,
 * inativação, registros manuais) · Análises de IA (potenciais) · Licenças · Medição e monitoramento · Treinamentos ·
 * Infraestrutura · Controles · Fornecedores (homologação) · Grupos de leis · Categorias · Checklist · Itens não aplicáveis ·
 * Correlacionamentos (ambiental, ocupacional, social) · Alterações da lei e reavaliações.
 * Não conformidades e auditorias não têm ligação com a legislação no banco (nenhuma coluna de lei nessas tabelas).
 */
require_once __DIR__ . '/IdiomaService.php';

final class RequisitoRelacionamentos
{
    /** Associações (mesmas views das janelas e dos números dos botões): [chave, view, janela, ícone, tipo, colunas de nome, pt, en, es] */
    public const AREAS = [
        ['licencas', 'vw_modulolegal_requisitos_licencas_grid', 'manutencaolegalrequisitoslegais_licencas.php', 'bi-patch-check', ['DSCLICENCA'], 'Licenças', 'Licenses', 'Licencias'],
        ['medicao', 'vw_modulolegal_requisitos_medicao_grid', 'manutencaolegalrequisitoslegais_medicaomonitoramento.php', 'bi-graph-up', ['PARAMETROS'], 'Medição e monitoramento', 'Measurement and monitoring', 'Medición y monitoreo'],
        ['treinamentos', 'vw_modulolegal_requisitos_treinamentos_grid', 'manutencaolegalrequisitoslegais_treinamentos.php', 'bi-mortarboard', ['DSCTREINAMENTO'], 'Treinamentos', 'Training', 'Capacitaciones'],
        ['infraestrutura', 'vw_modulolegal_requisitos_infraestrutura_grid', 'manutencaolegalrequisitoslegais_infraestrutura.php', 'bi-building', ['DSCINFRAESTRUTURA'], 'Infraestrutura', 'Infrastructure', 'Infraestructura'],
        ['controles', 'vw_modulolegal_requisitos_controles_grid', 'manutencaolegalrequisitoslegais_controles.php', 'bi-file-earmark-text', ['TITULO', 'CODIGO'], 'Controles', 'Controls', 'Controles'],
        ['homologacao', 'vw_modulolegal_requisitos_homologacao_grid', 'manutencaolegalrequisitoslegais_homologacao.php', 'bi-truck', ['RAZAOSOCIAL', 'NOMEFANTASIA'], 'Fornecedores (homologação)', 'Suppliers (approval)', 'Proveedores (homologación)'],
    ];
    /** Correlacionamentos: [view, coluna do nome, grupo pt/en/es, item pt/en/es, tela]. 08/12/2026: as licenças e os documentos
     *  dos correlacionamentos saíram — são as mesmas ligações (legislacaoxlicencas / legislacaoxdocumentos) das associações
     *  Licenças e Controles, e apareciam repetidos (até 3 vezes). */
    public const CORREL = [
        ['vw_modulolegal_correlacionamento_ambiental_atividades', 'DSCATIVIDADE', ['Ambiental', 'Environmental', 'Ambiental'], ['Atividade', 'Activity', 'Actividad'], 'modulolegal_correlacionamentoambiental_atividades.php'],
        ['vw_modulolegal_correlacionamento_ambiental_aspectos', 'DSCASPECTO', ['Ambiental', 'Environmental', 'Ambiental'], ['Aspecto', 'Aspect', 'Aspecto'], 'modulolegal_correlacionamentoambiental_aspectos.php'],
        ['vw_modulolegal_correlacionamento_ambiental_impactos', 'DSCIMPACTO', ['Ambiental', 'Environmental', 'Ambiental'], ['Impacto', 'Impact', 'Impacto'], 'modulolegal_correlacionamentoambiental_impactos.php'],
        ['vw_modulolegal_correlacionamento_ocupacional_atividades', 'DSCATIVIDADE', ['Ocupacional', 'Occupational', 'Ocupacional'], ['Atividade', 'Activity', 'Actividad'], 'modulolegal_correlacionamentoocupacional_atividades.php'],
        ['vw_modulolegal_correlacionamento_ocupacional_perigos', 'DSCPERIGO', ['Ocupacional', 'Occupational', 'Ocupacional'], ['Perigo', 'Hazard', 'Peligro'], 'modulolegal_correlacionamentoocupacional_perigos.php'],
        ['vw_modulolegal_correlacionamento_ocupacional_riscos', 'DSCRISCO', ['Ocupacional', 'Occupational', 'Ocupacional'], ['Risco', 'Risk', 'Riesgo'], 'modulolegal_correlacionamentoocupacional_riscos.php'],
        ['vw_modulolegal_correlacionamento_social_aspectos', '', ['Social', 'Social', 'Social'], ['Aspecto social', 'Social aspect', 'Aspecto social'], 'modulolegal_correlacionamentosocial_aspectos.php'],
        ['vw_modulolegal_correlacionamento_social_impactos', '', ['Social', 'Social', 'Social'], ['Impacto social', 'Social impact', 'Impacto social'], 'modulolegal_correlacionamentosocial_impactos.php'],
    ];

    private static function t(string $k, string $pt, string $en, string $es): string
    {
        return IdiomaService::t('requisito.rel.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
    }
    private static function L(array $v): string { $i = IdiomaService::idioma(); return $i === 'en' ? $v[1] : ($i === 'es' ? $v[2] : $v[0]); }

    /** SELECT direto numa view, filtrando por lei (e unidade quando a view tiver), com igualdade conferida em PHP. */
    private static function view(PDO $pdo, string $view, int $leg, ?int $unid, int $max = 500, string $colLeg = 'CODLEGISLACAO', string $colUnid = 'CODUNIDADE'): array
    {
        try {
            $sql = 'SELECT * FROM `' . str_replace('`', '', $view) . '` WHERE `' . $colLeg . '` = ?' . ($unid !== null ? ' AND `' . $colUnid . '` = ?' : '') . ' LIMIT ' . (int)$max;
            $s = $pdo->prepare($sql); $s->execute($unid !== null ? [$leg, $unid] : [$leg]);
            $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
            return array_map(static fn($l) => array_change_key_case($l, CASE_UPPER), $r);
        } catch (Throwable $e) { error_log('[RequisitoRelacionamentos] ' . $view . ': ' . $e->getMessage()); return []; }
    }
    private static function data($v): string { $v = substr(trim((string)$v), 0, 16); return ($v === '' || str_starts_with($v, '0000')) ? '' : $v; }
    private static function nome(array $l, array $pref): string
    {
        foreach ($pref as $c) { $v = trim((string)($l[$c] ?? '')); if ($v !== '') return $v; }
        foreach ($l as $c => $v) if (!preg_match('/^(COD|DATA|QTD|ARQUIVO|CRONOGRAMA|ATIVADO)/', (string)$c) && is_string($v) && trim($v) !== '' && !is_numeric($v)) return trim($v);
        return '';
    }

    /** Contagem do que é "relacionado" (associações, grupos, IA, checklist, correlacionamentos e itens N/A) para vários pares lei|unidade. */
    public static function contar(PDO $pdo, array $pares): array
    {
        $legs = []; $out = [];
        foreach ($pares as $k => [$l, $u]) { $legs[(int)$l] = true; $out[$k] = 0; }
        if (!$legs) return $out;
        $in = implode(',', array_map('intval', array_keys($legs)));
        $porPar = []; $porLei = [];
        $somar = static function (string $sql, bool $comUnid) use ($pdo, &$porPar, &$porLei): void {
            try { foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_NUM) as $r) { if ($comUnid) $porPar[(int)$r[0] . '|' . (int)$r[1]] = ($porPar[(int)$r[0] . '|' . (int)$r[1]] ?? 0) + (int)$r[2]; else $porLei[(int)$r[0]] = ($porLei[(int)$r[0]] ?? 0) + (int)$r[1]; } }
            catch (Throwable $e) { error_log('[RequisitoRelacionamentos contar] ' . $e->getMessage()); }
        };
        foreach (self::AREAS as $a) $somar("SELECT CODLEGISLACAO, CODUNIDADE, COUNT(*) FROM `{$a[1]}` WHERE CODLEGISLACAO IN ($in) GROUP BY CODLEGISLACAO, CODUNIDADE", true);
        foreach (self::CORREL as $c) $somar("SELECT CODLEGISLACAO, codunidade, COUNT(*) FROM `{$c[0]}` WHERE CODLEGISLACAO IN ($in) GROUP BY CODLEGISLACAO, codunidade", true);
        $somar("SELECT CODLEGISLACAO, CODUNIDADE, COUNT(*) FROM vw_modulolegal_requisitos_checklist_grid WHERE CODLEGISLACAO IN ($in) GROUP BY CODLEGISLACAO, CODUNIDADE", true);
        $somar("SELECT CODLEGISLACAO, CODUNIDADE, COUNT(*) FROM vw_ml_requisito_item_na WHERE CODLEGISLACAO IN ($in) GROUP BY CODLEGISLACAO, CODUNIDADE", true);
        $somar("SELECT CODLEGISLACAO, COUNT(DISTINCT CODGRUPO) FROM vw_legislacao_grupoxlei WHERE CODLEGISLACAO IN ($in) GROUP BY CODLEGISLACAO", false);
        $somar("SELECT codrequisitolegal, COUNT(*) FROM vw_ml_potenciais_grid WHERE codrequisitolegal IN ($in) GROUP BY codrequisitolegal", false);
        foreach ($pares as $k => [$l, $u]) $out[$k] = ($porPar[(int)$l . '|' . (int)$u] ?? 0) + ($porLei[(int)$l] ?? 0);
        return $out;
    }

    /** Tudo o que está ligado ao requisito, em seções. */
    public static function dados(PDO $pdo, int $leg, int $unid): array
    {
        $t = [self::class, 't'];
        $req = self::view($pdo, 'vw_modulolegal_requisitos_grid', $leg, $unid, 1)[0] ?? null;
        $codigo = trim((string)($req['CODIGO'] ?? '')); $unidade = trim((string)($req['UNIDADE'] ?? $req['DSCUNIDADE'] ?? ''));
        $janela = static fn(string $pag, string $col = 'CODUNIDADE'): string => '/principal/' . $pag . '?' . http_build_query(['CODLEGISLACAO' => $leg, $col => $unid]);
        $secoes = [];
        $add = static function (string $chave, string $rotulo, string $icone, array $itens, string $nota = '') use (&$secoes): void {
            $secoes[] = ['chave' => $chave, 'rotulo' => $rotulo, 'icone' => $icone, 'itens' => $itens, 'nota' => $nota];
        };
        $it = static fn(array $a): array => $a + ['titulo' => '', 'nome' => '', 'detalhe' => '', 'situacao' => '', 'cor' => '', 'data' => '', 'responsavel' => '', 'abrir' => '', 'ver' => '', 'arquivos' => ''];

        // Lei
        if ($req) $add('lei', $t('sec_lei', 'Lei', 'Law', 'Ley'), 'bi-journal-bookmark', [$it([
            'nome' => $codigo, 'detalhe' => trim((string)($req['DSCASSUNTO'] ?? '')) . (trim((string)($req['ARTIGOS'] ?? '')) !== '' ? ' · ' . $t('artigos', 'Artigos', 'Articles', 'Artículos') . ': ' . trim((string)$req['ARTIGOS']) : ''),
            'situacao' => trim((string)($req['PODER'] ?? '')), 'responsavel' => trim((string)($req['DSCTIPO'] ?? '') . ' ' . ($req['NR'] ?? '') . '/' . ($req['ANO'] ?? '')),
            'ver' => $codigo !== '' ? '/principal/legislacao_pdf.php?' . http_build_query(['codigo' => $codigo]) : ''])]);

        // Situação do atendimento + itens avaliados
        $sit = self::view($pdo, 'vw_situacao_legal_grid', $leg, $unid, 1)[0] ?? null;
        $itens = [];
        if ($sit) {
            $pct = $sit['PCT_ATENDIMENTO'] ?? null;
            $itens[] = $it(['nome' => (string)($sit['SITUACAO_CALCULADA_TEXTO'] ?? $sit['SITUACAO_CALCULADA'] ?? ''), 'detalhe' => trim((string)($sit['MOTIVO'] ?? '')),
                'situacao' => ($pct !== null && $pct !== '' ? round((float)$pct) . '% · ' : '') . trim((string)($sit['RISCO_TEXTO'] ?? '')), 'data' => self::data($sit['CALCULADO_EM'] ?? ''),
                'responsavel' => str_replace(['{a}', '{t}'], [(string)(int)($sit['ITENS_ATENDIDOS'] ?? 0), (string)(int)($sit['ITENS_APLICAVEIS'] ?? 0)], $t('itens_at', '{a} de {t} itens atendidos', '{a} of {t} items met', '{a} de {t} ítems atendidos')),
                'abrir' => $janela('manutencaolegalrequisitoslegais_situacao.php')]);
            foreach (self::view($pdo, 'vw_situacao_legal_itens', $leg, $unid, 200) as $l) $itens[] = $it(['nome' => trim((string)($l['ITEM'] ?? '')), 'detalhe' => trim((string)($l['AREA'] ?? '')) . (trim((string)($l['MOTIVO'] ?? '')) !== '' ? ' · ' . trim((string)$l['MOTIVO']) : ''),
                'situacao' => (string)(((string)($l['NA'] ?? '') === '1' || strtoupper((string)($l['NA'] ?? '')) === 'S') ? 'N/A' : ($l['STATUS'] ?? '')), 'responsavel' => trim((string)($l['RISCO'] ?? ''))]);
        }
        $add('situacao', $t('sec_sit', 'Situação do atendimento', 'Compliance status', 'Situación del cumplimiento'), 'bi-clipboard-check', $itens);

        // Responsáveis
        $itens = [];
        foreach (self::view($pdo, 'vw_responsabilidade_requisitos', $leg, $unid, 200) as $l) {
            if ((string)($l['ATIVO'] ?? '1') === '0') continue;
            $itens[] = $it(['nome' => trim((string)($l['RESPONSAVEL_EXIBICAO'] ?? $l['RESPONSAVEL_NOME'] ?? '')), 'detalhe' => trim((string)($l['TIPO_NOME'] ?? '')) . (trim((string)($l['DESCRICAO_SITUACAO'] ?? '')) !== '' ? ' · ' . trim((string)$l['DESCRICAO_SITUACAO']) : ''),
                'situacao' => trim(((string)($l['PRINCIPAL'] ?? '') === '1' ? $t('principal', 'Principal', 'Main', 'Principal') . ' · ' : '') . (string)($l['ORIGEM'] ?? '')), 'data' => self::data($l['VALIDO_ATE'] ?? ''),
                'responsavel' => trim((string)($l['RESPONSAVEL_GRUPO'] ?? ''))]);
        }
        $add('responsaveis', $t('sec_resp', 'Responsáveis', 'Responsible parties', 'Responsables'), 'bi-people', $itens);

        // Histórico (situação calculada, nível de controle, inativação e registros manuais)
        $itens = [];
        $txtSit = [];   // código da situação calculada → texto (como aparece no grid)
        try { foreach ($pdo->query('SELECT DISTINCT SITUACAO_CALCULADA, SITUACAO_CALCULADA_TEXTO FROM vw_situacao_legal_grid LIMIT 50')->fetchAll(PDO::FETCH_NUM) as $r) if ((string)$r[0] !== '') $txtSit[(string)$r[0]] = (string)$r[1]; } catch (Throwable) {}
        $sitTxt = static fn($c): string => ($c = trim((string)$c)) === '' ? '—' : ($txtSit[$c] ?? $c);
        foreach (self::view($pdo, 'vw_situacao_legal_historico', $leg, $unid, 100) as $l) $itens[] = $it(['nome' => $sitTxt($l['SITUACAO_ANTERIOR'] ?? '') . ' → ' . $sitTxt($l['SITUACAO_NOVA'] ?? ''), 'detalhe' => trim((string)($l['RESUMO'] ?? '')), 'situacao' => $t('h_sit', 'Situação calculada', 'Calculated status', 'Situación calculada'), 'data' => self::data($l['REGISTRADO_EM'] ?? '')]);
        foreach (self::view($pdo, 'vw_legislacaoxpoder_historico', $leg, $unid, 100) as $l) $itens[] = $it(['nome' => trim((string)($l['PODER_ANTERIOR'] ?? '')) . ' → ' . trim((string)($l['PODER_NOVO'] ?? '')), 'detalhe' => trim((string)($l['JUSTIFICATIVA'] ?? '')), 'situacao' => $t('h_poder', 'Nível de controle', 'Control level', 'Nivel de control'), 'data' => self::data($l['DATA_ALTERACAO'] ?? ''), 'responsavel' => trim((string)($l['USUARIO'] ?? ''))]);
        foreach (self::view($pdo, 'vw_requisitos_inativacao_historico', $leg, $unid, 100) as $l) $itens[] = $it(['nome' => trim((string)($l['ACAO'] ?? '')), 'detalhe' => trim((string)($l['MOTIVO'] ?? '')), 'situacao' => $t('h_inat', 'Ativação / inativação', 'Activation / deactivation', 'Activación / inactivación'), 'data' => self::data($l['EM'] ?? ''), 'responsavel' => trim((string)($l['USUARIO'] ?? ''))]);
        foreach (self::view($pdo, 'vw_modulolegal_requisitos_situacaohistorico_grid', $leg, $unid, 100) as $l) $itens[] = $it(['nome' => mb_strimwidth(trim(strip_tags((string)($l['DESCRICAO'] ?? ''))), 0, 160, '…'), 'detalhe' => trim(strip_tags((string)($l['DESCRICAO'] ?? ''))), 'situacao' => $t('h_manual', 'Registro de situação', 'Status record', 'Registro de situación'), 'data' => self::data($l['DATAHISTORICO'] ?? ''), 'responsavel' => trim((string)($l['USUARIO'] ?? '')),
            'abrir' => '/principal/modulolegal_requisitoslegais_situacaohistorico.php?' . http_build_query(['CODLEGISLACAO' => $leg, 'CODUNIDADE' => $unid, 'filtros' => json_encode(['CODLEGISLACAO' => (string)$leg, 'CODUNIDADE' => (string)$unid])])]);
        usort($itens, static fn($a, $b) => strcmp($b['data'], $a['data']));
        $add('historico', $t('sec_hist', 'Histórico', 'History', 'Historial'), 'bi-clock-history', array_slice($itens, 0, 80));

        // Análises de IA (potenciais sugeridos para a lei; a unidade vem do pedido)
        $itens = [];
        $pots = self::view($pdo, 'vw_ml_potenciais_grid', $leg, null, 300, 'codrequisitolegal');
        $unidSol = [];
        foreach (array_unique(array_map(static fn($p) => (int)($p['CODSOLICITACAO'] ?? 0), $pots)) as $sid) {
            try { $s = $pdo->prepare('CALL sp_crud_select(:t, :f, NULL, 1, 0)'); $s->execute(['t' => 'ml_potenciais_solicitacoes', 'f' => json_encode(['codsolicitacao' => ['value' => (string)$sid, 'exact' => true]])]);
                $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); $ctx = json_decode((string)($r[0]['contexto_json'] ?? '{}'), true) ?: [];
                $unidSol[$sid] = ['u' => (int)($ctx['CODUNIDADE'] ?? 0), 'n' => (string)($ctx['UNIDADE'] ?? '')];
            } catch (Throwable) { $unidSol[$sid] = ['u' => 0, 'n' => '']; }
        }
        foreach ($pots as $p) {
            $sid = (int)($p['CODSOLICITACAO'] ?? 0); $us = $unidSol[$sid] ?? ['u' => 0, 'n' => ''];
            if ($us['u'] > 0 && $us['u'] !== $unid) continue; // pedido de outra unidade
            $conf = (float)($p['CONFIANCA_IA'] ?? 0); $conf = $conf > 1 ? $conf : $conf * 100;
            $itens[] = $it(['nome' => trim((string)($p['TITULO'] ?? '')), 'detalhe' => trim((string)($p['DESCRICAO'] ?? '')),
                'situacao' => trim((string)($p['TIPO_POTENCIAL'] ?? '')) . ' · ' . trim((string)($p['STATUS'] ?? '')) . ($conf > 0 ? ' · ' . round($conf) . '%' : ''),
                'data' => self::data($p['CRIADO_EM'] ?? ''), 'responsavel' => '#' . $sid . ($us['n'] !== '' ? ' · ' . $us['n'] : ''),
                'abrir' => '/principal/ia_potenciais_resultado.php?' . http_build_query(['codsolicitacao' => $sid])]);
        }
        usort($itens, static fn($a, $b) => strcmp($b['data'], $a['data']));
        $add('ia', $t('sec_ia', 'Análises de IA (potenciais)', 'AI analyses (potentials)', 'Análisis de IA (potenciales)'), 'bi-stars', $itens);

        // Associações
        foreach (self::AREAS as [$chave, $view, $pag, $icone, $pref, $pt, $en, $es]) {
            $itens = [];
            foreach (self::view($pdo, $view, $leg, $unid, 300) as $l) {
                $nome = self::nome($l, $pref);
                if ($chave === 'medicao') $nome = trim($t('medicao', 'Medição', 'Measurement', 'Medición') . ' ' . ($l['CODMEDICAO'] ?? '') . ($nome !== '' ? ' · ' . $nome : ''));
                if ($chave === 'controles' && trim((string)($l['CODIGO'] ?? '')) !== '' && trim((string)($l['TITULO'] ?? '')) !== '') $nome = trim((string)$l['CODIGO']) . ' · ' . trim((string)$l['TITULO']);
                $x = $it(['nome' => $nome !== '' ? mb_substr($nome, 0, 200) : '#', 'detalhe' => mb_substr(trim((string)($l['OBSERVACAO'] ?? $l['OBS'] ?? $l['RESPONSAVEIS'] ?? '')), 0, 300),
                    'responsavel' => trim((string)($l['RESPONSAVEL'] ?? '')), 'data' => self::data($l['DATA_VALIDADE'] ?? $l['DATA_MEDICAO'] ?? ''), 'abrir' => $janela($pag)]);
                if (trim((string)($l['DSCSTATUS'] ?? '')) !== '') $x['situacao'] = trim((string)$l['DSCSTATUS']);
                elseif (($l['EMPROTOCOLO'] ?? '') === 'S') $x['situacao'] = $t('em_protocolo', 'Em protocolo', 'Filed for renewal', 'En protocolo');
                elseif ($chave === 'homologacao') $x['situacao'] = (string)($l['ATIVADOFOR'] ?? '') === 'N' ? $t('inativo', 'Inativo', 'Inactive', 'Inactivo') : $t('ativo', 'Ativo', 'Active', 'Activo');
                if (preg_match('/^([a-z_]+);(\d+)$/', trim((string)($l['ARQUIVOS'] ?? '')), $m)) $x['arquivos'] = '/principal/gestao_arquivos.php?' . http_build_query(['tipo' => $m[1], 'chave' => 'CODLICENCA', 'valor' => (int)$m[2]]);
                $itens[] = $x;
            }
            usort($itens, static fn($a, $b) => strnatcasecmp($a['nome'], $b['nome']));
            $add($chave, self::L([$pt, $en, $es]), $icone, $itens);
        }

        // Grupos de leis
        $itens = []; $ids = [];
        foreach (self::view($pdo, 'vw_legislacao_grupoxlei', $leg, null, 500) as $r) $ids[(int)$r['CODGRUPO']] = true;
        foreach (array_keys($ids) as $g) {
            try { $s = $pdo->prepare('SELECT * FROM vw_legislacao_grupos WHERE CODGRUPO = ?'); $s->execute([$g]); $gr = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor(); } catch (Throwable) { $gr = null; }
            if (!$gr) continue;
            $itens[] = $it(['nome' => (string)$gr['NOME'], 'detalhe' => (string)($gr['PALAVRAS_CHAVE'] ?? ''), 'situacao' => str_replace('{n}', (string)(int)($gr['QTD_LEIS'] ?? 0), $t('n_leis', '{n} leis', '{n} laws', '{n} leyes')) . (((string)($gr['ORIGEM'] ?? '')) === 'IA' ? ' · IA' : ''),
                'abrir' => '/principal/modulolegal_legislacao_grupos.php?' . http_build_query(['leg' => $leg, 'unid' => $unid, 'codigo' => $codigo, 'unidade' => $unidade])]);
        }
        $add('grupos', $t('sec_grupos', 'Grupos de leis', 'Law groups', 'Grupos de leyes'), 'bi-diagram-2', $itens);

        // Categorias (as da empresa; sem elas, as da base central)
        $nomes = [];
        try { foreach ($pdo->query('SELECT CODCATEGORIALEGISLACAO, NOME FROM vw_legislacao_categorias')->fetchAll(PDO::FETCH_NUM) as $r) $nomes[(int)$r[0]] = (string)$r[1]; } catch (Throwable) {}
        $cat = self::view($pdo, 'vw_legislacao_categorias_empresa', $leg, null, 200);
        $emp = array_filter($cat, static fn($c) => (string)($c['ORIGEM'] ?? '') !== 'CENTRAL'); $cen = array_filter($cat, static fn($c) => (string)($c['ORIGEM'] ?? '') === 'CENTRAL');
        $usar = $emp ?: $cen; $itens = [];
        foreach ($usar as $c) { $id = (int)($c['CODCATEGORIALEGISLACAO'] ?? 0); if ($id > 0 && isset($nomes[$id])) $itens[$id] = $it(['nome' => $nomes[$id], 'detalhe' => $t('cat_d', 'Usada nas regras de Responsáveis e avisos do Legal', 'Used by the Legal responsibility rules', 'Usada en las reglas de Responsables del Legal'), 'situacao' => $emp ? $t('cat_emp', 'Definida pela empresa', 'Set by the company', 'Definida por la empresa') : $t('cat_cen', 'Base central', 'Central base', 'Base central')]); }
        $add('categorias', $t('sec_cat', 'Categorias da lei', 'Law categories', 'Categorías de la ley'), 'bi-tags', array_values($itens));

        // Checklist e itens não aplicáveis
        $itens = [];
        foreach (self::view($pdo, 'vw_modulolegal_requisitos_checklist_grid', $leg, $unid, 300) as $l) $itens[] = $it(['nome' => trim((string)($l['PERGUNTA'] ?? '')), 'detalhe' => trim((string)($l['OBS'] ?? '')), 'situacao' => trim((string)($l['ATENDIMENTO'] ?? $l['ATENDE'] ?? '')), 'abrir' => $janela('manutencaolegalrequisitoslegais_checklist.php')]);
        $add('checklist', $t('sec_check', 'Checklist', 'Checklist', 'Checklist'), 'bi-ui-checks', $itens);
        $itens = [];
        foreach (self::view($pdo, 'vw_ml_requisito_item_na', $leg, $unid, 300) as $l) $itens[] = $it(['nome' => trim((string)($l['AREA'] ?? '')) . ' #' . ($l['ITEM_ID'] ?? ''), 'detalhe' => trim((string)($l['JUSTIFICATIVA'] ?? '')), 'situacao' => 'N/A', 'data' => self::data($l['MARCADO_EM'] ?? ''), 'responsavel' => trim((string)($l['NOME_USUARIO'] ?? ''))]);
        $add('na', $t('sec_na', 'Itens marcados como não aplicáveis', 'Items marked not applicable', 'Ítems marcados como no aplicables'), 'bi-slash-circle', $itens);

        // Correlacionamentos
        $itens = [];
        foreach (self::CORREL as [$view, $col, $grupo, $tipo, $pag]) {
            foreach (self::view($pdo, $view, $leg, $unid, 200, 'CODLEGISLACAO', 'codunidade') as $l) {
                $nome = self::nome($l, $col !== '' ? [$col] : ['DSCLICENCA', 'TITULO', 'DSCASPECTOSOCIAL', 'DSCIMPACTOSOCIAL', 'DESCRICAO']);
                // 08/12/2026: as telas filhas de correlacionamento recebem o contexto em "filtros" (como o botão da tela de
                // Correlacionamento); só com CODLEGISLACAO/codunidade na URL elas abriam sem filtro (todas as linhas, sem nomes)
                $itens[] = $it(['nome' => $nome !== '' ? $nome : '#', 'detalhe' => self::L($grupo) . ' · ' . self::L($tipo), 'situacao' => self::L($grupo),
                    'titulo' => $t('t_corr', 'Correlacionamento', 'Correlation', 'Correlación') . ' ' . mb_strtolower(self::L($grupo)) . ' · ' . self::L($tipo) . ' — ' . ($codigo !== '' ? $codigo . ' · ' : '') . $unidade,
                    'abrir' => '/principal/' . $pag . '?' . http_build_query(['CODLEGISLACAO' => $leg, 'CODUNIDADE' => $unid, 'filtros' => json_encode(['CODLEGISLACAO' => (string)$leg, 'CODUNIDADE' => (string)$unid])])]);
            }
        }
        $add('correlacionamentos', $t('sec_corr', 'Correlacionamentos', 'Correlations', 'Correlaciones'), 'bi-bezier2', $itens);

        // Alterações da lei e reavaliações
        $itens = [];
        foreach (self::view($pdo, 'vw_lei_alteracoes', $leg, null, 100) as $l) $itens[] = $it(['nome' => trim((string)($l['TIPO'] ?? '')) . (trim((string)($l['LEI'] ?? '')) !== '' ? ' · ' . trim((string)$l['LEI']) : ''), 'detalhe' => trim((string)($l['DESCRICAO'] ?? $l['EMENTA'] ?? '')), 'situacao' => (string)($l['EH_REQUISITO'] ?? '') === '1' ? $t('gera_req', 'Afeta o requisito', 'Affects the requirement', 'Afecta el requisito') : '', 'data' => self::data($l['DATA_ALTERACAO'] ?? ''), 'abrir' => $janela('manutencaolegalrequisitoslegais_alteracoes.php')]);
        foreach (self::view($pdo, 'vw_lei_reavaliacao', $leg, null, 100) as $l) $itens[] = $it(['nome' => $t('reav', 'Reavaliação', 'Reassessment', 'Reevaluación') . ': ' . trim((string)($l['TIPO'] ?? '')), 'detalhe' => trim((string)($l['DESCRICAO'] ?? '')) . (trim((string)($l['MOTIVO'] ?? '')) !== '' ? ' · ' . trim((string)$l['MOTIVO']) : ''), 'situacao' => trim((string)($l['SITUACAO'] ?? $l['STATUS_TAREFA'] ?? '')), 'data' => self::data($l['CRIADO_EM'] ?? $l['DATA_ALTERACAO'] ?? ''), 'responsavel' => trim((string)($l['RESPONSAVEL'] ?? ''))]);
        usort($itens, static fn($a, $b) => strcmp($b['data'], $a['data']));
        $add('alteracoes', $t('sec_alt', 'Alterações da lei e reavaliações', 'Law changes and reassessments', 'Cambios de la ley y reevaluaciones'), 'bi-pencil-square', $itens);

        return ['leg' => $leg, 'unid' => $unid, 'codigo' => $codigo, 'unidade' => $unidade, 'assunto' => trim((string)($req['DSCASSUNTO'] ?? '')), 'encontrado' => (bool)$req, 'secoes' => $secoes];
    }
}
