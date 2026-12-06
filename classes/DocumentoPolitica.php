<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/VisualizadorAssinatura.php';

/**
 * Política de documentos (migração 447, 06/12/2026): assinatura obrigatória e classificação (LGPD) por tipo de controle.
 * Configurada em Configurações › Visualizador › Política de documentos, só por ADMINISTRADOR e ADM DA EMPRESA.
 *
 * Gatilho 1 — NOVA VERSÃO (api/gestao_arquivos.php): com a regra ligada, o arquivo enviado como nova versão no Controle não vira a
 *   versão vigente na hora: a política cria o pedido de assinatura (signatários da regra) e guarda no envelope (origem) o que fazer
 *   ao concluir. Concluído: a versão do documento sobe e a distribuição de sempre acontece (ControleVersaoDistribuicao: obsoletos,
 *   avisos, leitura). Recusado ou cancelado: o arquivo novo fica marcado como obsoleto "reprovada" e a versão anterior continua.
 * Gatilho 2 — REVISÃO PERIÓDICA (serviço DOC_POLITICA, scripts/documentos-politica-worker.php): perto da Data de vencimento
 *   (dias_antes ou os Dias de reação do documento), pede a assinatura de revisão do arquivo vigente; concluída, a Data de vencimento
 *   passa a hoje + meses_validade (se informado).
 * Classificação: PUBLICA, INTERNA, CONFIDENCIAL, RESTRITA. CONFIDENCIAL e RESTRITA: leitura até o fim obrigatória, marca d'água com o
 *   nome de quem abre e download só do PDF assinado (o original fica só para ver, salvo ADMINISTRADOR / ADM DA EMPRESA). RESTRITA
 *   (dados pessoais): só veem o arquivo os responsáveis pelo documento, os signatários e ADMINISTRADOR / ADM DA EMPRESA; o manifesto
 *   sai sem o IP; o conteúdo do arquivo não entra na Pesquisa de documentos.
 * O que a política já fez fica em doc_politica_aplicacao (chave única: rodar de novo não repete). Leitura por views
 * (sp_crud_select); gravação por procedures. Sem a migração 447, nada muda.
 */
final class DocumentoPolitica
{
    public const CLASSES = ['PUBLICA', 'INTERNA', 'CONFIDENCIAL', 'RESTRITA'];
    public const ORIGENS = ['QUEM_ENVIOU', 'EMITENTE', 'REVISOR', 'APROVADOR', 'RESPONSAVEIS', 'USUARIO'];
    private static array $cache = [];

    private static function call(PDO $pdo, string $sql, array $p = []): array
    {
        $s = $pdo->prepare($sql); $s->execute($p);
        $r = $s->fetchAll(PDO::FETCH_ASSOC);
        while ($s->nextRowset()) {}
        $s->closeCursor();
        return $r;
    }

    private static function sel(PDO $pdo, string $view, array $filtros, int $limite = 1000): array
    {
        $f = [];
        foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
        $out = [];
        for ($o = 0; $o < $limite; $o += 1000) {
            $lote = self::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,:n,:o)', ['t' => $view, 'f' => json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE), 'n' => min(1000, $limite - $o), 'o' => $o]);
            array_push($out, ...$lote);
            if (count($lote) < 1000) break;
        }
        return $out;
    }

    public static function disponivel(PDO $pdo): bool
    {
        $k = spl_object_id($pdo) . ':disp';
        if (!isset(self::$cache[$k])) { try { self::sel($pdo, 'vw_doc_politica', [], 1); self::$cache[$k] = true; } catch (Throwable) { self::$cache[$k] = false; } }
        return self::$cache[$k];
    }

    // ------------------------------------------------------------------ regras
    /** Regras da empresa por codtipocontrole (0 = padrão), com os signatários já decodificados. */
    public static function regras(PDO $pdo): array
    {
        $k = spl_object_id($pdo) . ':regras';
        if (isset(self::$cache[$k])) return self::$cache[$k];
        $out = [];
        if (self::disponivel($pdo)) foreach (self::sel($pdo, 'vw_doc_politica', [], 2000) as $r) {
            $r['signatarios'] = json_decode((string)($r['signatarios'] ?? ''), true) ?: [];
            $r['gatilhos'] = json_decode((string)($r['gatilhos'] ?? ''), true) ?: [];
            $out[(int)$r['codtipocontrole']] = $r;
        }
        return self::$cache[$k] = $out;
    }

    public static function limparCache(): void { self::$cache = []; }

    /** Linha de documentos (chaves em maiúsculas). */
    public static function documento(PDO $pdo, int $coddoc): ?array
    {
        if ($coddoc < 1) return null;
        $k = spl_object_id($pdo) . ':doc:' . $coddoc;
        if (array_key_exists($k, self::$cache)) return self::$cache[$k];
        foreach (self::sel($pdo, 'documentos', ['CODDOCUMENTO' => $coddoc], 5) as $r) {
            $r = array_change_key_case($r, CASE_UPPER);
            if ((int)$r['CODDOCUMENTO'] === $coddoc) return self::$cache[$k] = $r;
        }
        return self::$cache[$k] = null;
    }

    /** Regra que vale para o documento: a do tipo de controle dele, senão a padrão (0). Só regras ativas. */
    public static function regraDoDocumento(PDO $pdo, int $coddoc): ?array
    {
        $doc = self::documento($pdo, $coddoc);
        if ($doc === null) return null;
        $regras = self::regras($pdo);
        $r = $regras[(int)($doc['CODTIPOCONTROLE'] ?? 0)] ?? $regras[0] ?? null;
        return $r !== null && (int)$r['ativo'] === 1 ? $r : null;
    }

    /** Classificação do arquivo de um registro do GED (só o Controle de documentos tem; os demais: INTERNA). */
    public static function classificacao(PDO $pdo, string $tipo, int $valor): string
    {
        if (!in_array(strtolower($tipo), ['controles', 'documentos'], true) || !self::disponivel($pdo)) return 'INTERNA';
        try { $r = self::regraDoDocumento($pdo, $valor); } catch (Throwable) { $r = null; }
        $c = strtoupper((string)($r['classificacao'] ?? 'INTERNA'));
        return in_array($c, self::CLASSES, true) ? $c : 'INTERNA';
    }

    public static function sigilosa(string $classe): bool { return in_array($classe, ['CONFIDENCIAL', 'RESTRITA'], true); }

    /**
     * RESTRITA: pode ver o arquivo? ADMINISTRADOR / ADM DA EMPRESA, os responsáveis pelo documento (vw_resp_acesso, área CONTROLES:
     * responsável, atribuições e regras), quem está como emitente / revisor / aprovador e os signatários dos pedidos do arquivo.
     */
    public static function podeVerRestrito(PDO $pdo, int $coddoc, int $uid, string $nome = ''): bool
    {
        if (VisualizadorAssinatura::administrador()) return true;
        if ($uid < 1) return false;
        try {
            foreach (self::sel($pdo, 'vw_resp_acesso', ['AREA' => 'CONTROLES', 'REGISTRO_ID' => $coddoc], 2000) as $r)
                if ((int)(array_change_key_case($r, CASE_UPPER)['CODUSUARIO_ACESSO'] ?? 0) === $uid) return true;
        } catch (Throwable) {}
        $doc = self::documento($pdo, $coddoc) ?? [];
        if ($nome !== '') foreach (['EMITENTE', 'REVISOR', 'APROVADOR'] as $c) if (mb_strtolower(trim((string)($doc[$c] ?? ''))) === mb_strtolower(trim($nome))) return true;
        try {
            foreach (self::sel($pdo, 'vw_doc_assinatura_signatarios', ['codusuario' => $uid], 5000) as $s)
                if ((string)($s['tipo'] ?? 'controles') === 'controles' && (int)($s['valor'] ?? 0) === $coddoc) return true;
        } catch (Throwable) {}
        return false;
    }

    // ------------------------------------------------------------------ signatários
    /** Usuários ativos internos, para achar pelo nome ou login (os campos Emitente, Revisor e Aprovador guardam o nome). */
    private static function usuarios(PDO $pdo, string $banco): array
    {
        $k = spl_object_id($pdo) . ':usuarios';
        if (isset(self::$cache[$k])) return self::$cache[$k];
        $porNome = [];
        foreach ((new VisualizadorAssinatura($pdo, $banco))->usuarios() as $u) $porNome[mb_strtolower(trim($u['nome']))][] = (int)$u['codusuario'];
        try {
            foreach (self::sel($pdo, 'vw_usuarios_grid', ['ativo' => 1], 20000) as $u) {
                $login = mb_strtolower(trim((string)($u['userid'] ?? '')));
                if ($login !== '' && !isset($porNome[$login])) $porNome[$login] = [(int)$u['codusuario']];
            }
        } catch (Throwable) {}
        return self::$cache[$k] = $porNome;
    }

    /**
     * Signatários da regra para o documento, na ordem da regra, sem repetir pessoa: [[codusuario, papel, origem]].
     * $quemEnviou: QUEM_ENVIOU (gatilho 1); na revisão periódica QUEM_ENVIOU vira o Emitente.
     * Devolve também 'faltando' com as origens que não acharam ninguém (ex.: Revisor em branco no documento).
     */
    public static function signatarios(PDO $pdo, string $banco, array $regra, int $coddoc, int $quemEnviou): array
    {
        $doc = self::documento($pdo, $coddoc) ?? [];
        $porNome = self::usuarios($pdo, $banco);
        $ativos = (new VisualizadorAssinatura($pdo, $banco))->usuarios();
        $doNome = static function (string $nome) use ($porNome): array { $n = mb_strtolower(trim($nome)); return $n === '' ? [] : array_slice($porNome[$n] ?? [], 0, 1); };
        $sigs = []; $vistos = []; $faltando = [];
        foreach ((array)$regra['signatarios'] as $item) {
            $origem = strtoupper((string)($item['origem'] ?? ''));
            $papel = strtoupper((string)($item['papel'] ?? 'APROVOU'));
            if (!in_array($papel, VisualizadorAssinatura::PAPEIS, true)) $papel = 'APROVOU';
            $us = match ($origem) {
                'QUEM_ENVIOU' => $quemEnviou > 0 ? [$quemEnviou] : $doNome((string)($doc['EMITENTE'] ?? '')),
                'EMITENTE', 'REVISOR', 'APROVADOR' => $doNome((string)($doc[$origem] ?? '')),
                'USUARIO' => [(int)($item['codusuario'] ?? 0)],
                'RESPONSAVEIS' => (static function () use ($pdo, $coddoc): array {
                    $o = [];
                    try { foreach (self::sel($pdo, 'vw_resp_acesso', ['AREA' => 'CONTROLES', 'REGISTRO_ID' => $coddoc], 2000) as $r) { $u = (int)(array_change_key_case($r, CASE_UPPER)['CODUSUARIO_ACESSO'] ?? 0); if ($u > 0) $o[$u] = $u; } } catch (Throwable) {}
                    return array_values($o);
                })(),
                default => [],
            };
            $achou = false;
            foreach ($us as $u) {
                if ($u < 1 || !isset($ativos[$u])) continue;
                $achou = true;
                if (isset($vistos[$u])) continue;
                $vistos[$u] = true;
                $sigs[] = ['codusuario' => $u, 'papel' => $papel, 'origem' => $origem];
            }
            if (!$achou) $faltando[] = $origem;
        }
        return ['signatarios' => array_slice($sigs, 0, VisualizadorAssinatura::MAX_SIGNATARIOS), 'faltando' => $faltando];
    }

    // ------------------------------------------------------------------ gatilho 1: nova versão
    /**
     * Chamado pela API do GED no envio de NOVA VERSÃO (tipo controles), antes de subir a versão e distribuir.
     * Sem regra (ou regra sem nova_versao): devolve null — o envio segue como sempre.
     * Com regra: cria o pedido de assinatura do arquivo novo e devolve ['envelope' => ..., 'faltando' => [...]]; a versão e a
     * distribuição ficam para quando o pedido for concluído (aplicar()). Se a regra não achar nenhum signatário, devolve
     * ['erro' => 'sem_signatarios'] e o envio segue como sempre (fica registrado em doc_politica_aplicacao).
     * $ctx: uid, nome, arquivo, caminho, versao_anterior, versao_nova, antes (arquivos que já estavam), link, ip, base_url.
     */
    public static function novaVersao(PDO $pdo, string $banco, int $coddoc, array $ctx): ?array
    {
        if (!self::disponivel($pdo)) return null;
        $regra = self::regraDoDocumento($pdo, $coddoc);
        if ($regra === null || (int)$regra['nova_versao'] !== 1) return null;
        $uid = (int)($ctx['uid'] ?? 0);
        $r = self::signatarios($pdo, $banco, $regra, $coddoc, $uid);
        $arquivo = basename((string)$ctx['arquivo']);
        if (!$r['signatarios']) {
            self::call($pdo, 'CALL sp_doc_politica_aplicar(?,?,?,?,?)', ['NV:' . $coddoc . ':' . $arquivo, null, $coddoc, 'SEM_SIGNATARIOS',
                json_encode(['faltando' => $r['faltando']], JSON_UNESCAPED_UNICODE)]);
            return ['erro' => 'sem_signatarios', 'faltando' => $r['faltando']];
        }
        $doc = self::documento($pdo, $coddoc) ?? [];
        $codigo = trim((string)($doc['CODIGO'] ?? '')) ?: ('#' . $coddoc);
        $classe = in_array((string)$regra['classificacao'], self::CLASSES, true) ? (string)$regra['classificacao'] : 'INTERNA';
        $prazo = (int)($regra['prazo_dias'] ?? 0) > 0 ? date('Y-m-d', strtotime('+' . (int)$regra['prazo_dias'] . ' days')) : null;
        $svc = new VisualizadorAssinatura($pdo, $banco, $uid, (string)($ctx['nome'] ?? ''));
        $env = $svc->criar('controles', $coddoc, $arquivo, (string)$ctx['caminho'], [
            'signatarios' => array_map(static fn($s) => ['codusuario' => $s['codusuario'], 'papel' => $s['papel']], $r['signatarios']),
            'modo' => (string)$regra['modo'], 'exige_leitura' => self::sigilosa($classe) ? 1 : (int)$regra['exige_leitura'], 'prazo' => $prazo,
            'titulo' => mb_substr($codigo . ' — versão ' . $ctx['versao_nova'] . (trim((string)($doc['TITULO'] ?? '')) !== '' ? ' — ' . trim((string)$doc['TITULO']) : ''), 0, 255),
            'mensagem' => 'Aprovação da nova versão ' . $ctx['versao_nova'] . ' do documento ' . $codigo . ' (política de documentos). Até a conclusão, a versão '
                . ($ctx['versao_anterior'] !== '' ? $ctx['versao_anterior'] : '00') . ' continua vigente.',
        ], ['ip' => (string)($ctx['ip'] ?? ''), 'base_url' => (string)($ctx['base_url'] ?? ''), 'rotulos' => (array)($ctx['rotulos'] ?? [])]);
        $origem = ['gatilho' => 'NOVA_VERSAO', 'coddocumento' => $coddoc, 'arquivo' => $arquivo, 'versao_anterior' => (string)$ctx['versao_anterior'],
            'versao_nova' => (string)$ctx['versao_nova'], 'antes' => array_values(array_map('basename', (array)($ctx['antes'] ?? []))), 'uid' => $uid,
            'nome' => (string)($ctx['nome'] ?? ''), 'link' => (string)($ctx['link'] ?? '')];
        $env = self::call($pdo, 'CALL sp_doc_assinatura_origem(?,?,?)', [(int)$env['codenvelope'], json_encode($origem, JSON_UNESCAPED_UNICODE), $classe])[0] ?? $env;
        return ['envelope' => $env, 'faltando' => $r['faltando']];
    }

    /** Arquivos do Controle com pedido de aprovação da política em andamento: [arquivo => código do pedido]. */
    public static function emAprovacao(PDO $pdo, int $coddoc): array
    {
        $out = [];
        try {
            foreach (self::sel($pdo, 'vw_doc_assinatura_envelopes', ['tipo' => 'controles', 'valor' => $coddoc], 2000) as $e) {
                if ((int)$e['valor'] !== $coddoc || !in_array($e['situacao'], ['PREPARANDO', 'EM_ANDAMENTO', 'FINALIZANDO', 'ERRO'], true)) continue;
                $o = json_decode((string)($e['origem'] ?? ''), true);
                if (($o['gatilho'] ?? '') === 'NOVA_VERSAO') $out[(string)$e['arquivo']] = (string)$e['codigo'];
            }
        } catch (Throwable) {}
        return $out;
    }

    // ------------------------------------------------------------------ fim dos pedidos da política
    /**
     * Aplica o resultado de um envelope criado pela política (uma vez só): NOVA_VERSAO concluída → sobe a versão e distribui;
     * recusada/cancelada → o arquivo novo fica obsoleto "reprovada". REVISAO concluída → nova Data de vencimento.
     */
    public static function aplicar(PDO $pdo, string $banco, array $env): ?array
    {
        $o = json_decode((string)($env['origem'] ?? ''), true);
        if (!is_array($o) || empty($o['gatilho'])) return null;
        $sit = (string)$env['situacao'];
        if (!in_array($sit, ['CONCLUIDO', 'RECUSADO', 'CANCELADO'], true)) return null;
        $cod = (int)$env['codenvelope'];
        $coddoc = (int)($o['coddocumento'] ?? 0);
        $chave = 'ENV:' . $cod;
        $primeira = (int)(self::call($pdo, 'CALL sp_doc_politica_aplicar(?,?,?,?,?)', [$chave, $cod, $coddoc, $o['gatilho'] . '_' . $sit, null])[0]['inserido'] ?? 0) === 1;
        if (!$primeira) return null;
        $res = ['gatilho' => $o['gatilho'], 'situacao' => $sit, 'codigo' => (string)$env['codigo']] + (($o['gatilho'] === 'NOVA_VERSAO') ? ['versao' => (string)($o['versao_nova'] ?? '')] : []);
        try {
            if ($o['gatilho'] === 'NOVA_VERSAO') {
                require_once __DIR__ . '/ControleVersaoDistribuicao.php';
                if ($sit === 'CONCLUIDO') {
                    self::call($pdo, 'CALL sp_crud_update(:t,:c,:d)', ['t' => 'documentos', 'c' => json_encode(['CODDOCUMENTO' => $coddoc]), 'd' => json_encode(['VERSAO' => $o['versao_nova']], JSON_UNESCAPED_UNICODE)]);
                    $res['distribuicao'] = ControleVersaoDistribuicao::distribuir($pdo, $coddoc, (string)$o['versao_anterior'], (string)$o['versao_nova'], (string)$o['arquivo'],
                        array_merge((array)($o['antes'] ?? []), [(string)$o['arquivo']]), (int)($o['uid'] ?? 0), (string)($o['link'] ?? ''));
                    self::auditar($pdo, (int)($o['uid'] ?? 0), 'POLITICA_VERSAO_APROVADA', $coddoc, $res + ['codigo' => $env['codigo'], 'versao' => $o['versao_nova']]);
                } else {
                    // reprovada: o arquivo novo não vale (obsoleto "reprovada"); a versão anterior continua
                    $s = $pdo->prepare('CALL sp_crud_insert(:t, :d)');
                    $s->execute(['t' => 'ctrl_documento_obsoleto', 'd' => json_encode(['CODDOCUMENTO' => $coddoc, 'ARQUIVO' => mb_substr((string)$o['arquivo'], 0, 255),
                        'VERSAO' => 'reprovada', 'CODUSUARIO' => (int)($o['uid'] ?? 0) ?: null], JSON_UNESCAPED_UNICODE)]);
                    $s->closeCursor();
                    self::avisar($pdo, (int)($o['uid'] ?? 0), 'Nova versão não aprovada: ' . $env['titulo'],
                        'O pedido ' . $env['codigo'] . ' foi ' . ($sit === 'RECUSADO' ? 'recusado' : 'cancelado') . ($env['motivo'] ? ' (' . $env['motivo'] . ')' : '')
                        . '. A versão ' . ($o['versao_anterior'] !== '' ? $o['versao_anterior'] : '00') . ' continua vigente; o arquivo enviado ficou marcado como reprovado.', (string)($o['link'] ?? ''));
                    self::auditar($pdo, (int)($o['uid'] ?? 0), 'POLITICA_VERSAO_REPROVADA', $coddoc, $res + ['codigo' => $env['codigo']]);
                }
            } elseif ($o['gatilho'] === 'REVISAO' && $sit === 'CONCLUIDO') {
                $meses = (int)($o['meses_validade'] ?? 0);
                if ($meses > 0) {
                    $nova = date('Y-m-d', strtotime('+' . $meses . ' months'));
                    self::call($pdo, 'CALL sp_crud_update(:t,:c,:d)', ['t' => 'documentos', 'c' => json_encode(['CODDOCUMENTO' => $coddoc]), 'd' => json_encode(['DATA_VENCIMENTO' => $nova])]);
                    $res['nova_data_vencimento'] = $nova;
                }
                self::auditar($pdo, 0, 'POLITICA_REVISAO_CONCLUIDA', $coddoc, $res + ['codigo' => $env['codigo']]);
            }
        } catch (Throwable $e) { $res['erro'] = $e->getMessage(); error_log('DocumentoPolitica aplicar ' . $cod . ': ' . $e->getMessage()); }
        self::call($pdo, 'CALL sp_doc_politica_resultado(?,?,?)', [$chave, $cod, json_encode($res, JSON_UNESCAPED_UNICODE)]);
        return $res;
    }

    /** Envelopes da política terminados que ainda não foram aplicados (o serviço chama; o retorno da fila e a API também). */
    public static function reconciliar(PDO $pdo, string $banco): array
    {
        if (!self::disponivel($pdo)) return [];
        $feitos = [];
        foreach (self::sel($pdo, 'vw_doc_politica_aplicacao', [], 50000) as $a) if ($a['codenvelope'] !== null) $feitos[(int)$a['codenvelope']] = true;
        $out = [];
        foreach (['CONCLUIDO', 'RECUSADO', 'CANCELADO'] as $sit) foreach (self::sel($pdo, 'vw_doc_assinatura_envelopes', ['situacao' => $sit], 20000) as $e) {
            if (isset($feitos[(int)$e['codenvelope']]) || trim((string)($e['origem'] ?? '')) === '') continue;
            $r = self::aplicar($pdo, $banco, $e);
            if ($r !== null) $out[$e['codigo']] = $r;
        }
        return $out;
    }

    // ------------------------------------------------------------------ gatilho 2: revisão periódica
    /**
     * Documentos com regra de revisão cuja Data de vencimento chegou ao aviso (dias_antes ou Dias de reação; padrão 30): pede a
     * assinatura de revisão do arquivo vigente (o mais novo que não está obsoleto nem em aprovação), uma vez por data de vencimento.
     */
    public static function revisoes(PDO $pdo, string $banco, string $baseUrl, ?callable $log = null): array
    {
        if (!self::disponivel($pdo)) return [];
        $todas = self::regras($pdo);
        if (!array_filter($todas, static fn($r) => (int)$r['ativo'] === 1 && (int)$r['revisao'] === 1)) return [];
        require_once __DIR__ . '/ControleVersaoDistribuicao.php';
        require_once __DIR__ . '/GedStorageService.php';
        require_once __DIR__ . '/GedTipos.php';
        $feitos = [];
        foreach (self::sel($pdo, 'vw_doc_politica_aplicacao', [], 50000) as $a) $feitos[(string)$a['chave']] = true;
        $storage = new GedStorageService($pdo, GreenPortalDatabase::env(), ['tenant' => ['banco_dados' => $banco]]);
        $hoje = date('Y-m-d'); $out = [];
        foreach (self::sel($pdo, 'documentos', [], 50000) as $doc) {
            $doc = array_change_key_case($doc, CASE_UPPER);
            $coddoc = (int)$doc['CODDOCUMENTO'];
            $venc = substr((string)($doc['DATA_VENCIMENTO'] ?? ''), 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc) || $venc < '2000-01-01') continue;
            $regra = $todas[(int)($doc['CODTIPOCONTROLE'] ?? 0)] ?? $todas[0] ?? null;   // a do tipo (mesmo desligada) vale mais que a padrão
            if ($regra === null || (int)$regra['ativo'] !== 1 || (int)$regra['revisao'] !== 1) continue;
            $dias = (int)($regra['dias_antes'] ?? 0) ?: ((int)($doc['DIAS_REACAO'] ?? 0) ?: 30);
            if (date('Y-m-d', strtotime($venc . ' -' . $dias . ' days')) > $hoje) continue;
            $chave = 'REV:' . $coddoc . ':' . $venc;
            if (isset($feitos[$chave])) continue;
            self::$cache[spl_object_id($pdo) . ':doc:' . $coddoc] = $doc;
            // arquivo vigente: o mais novo que não está obsoleto nem em aprovação
            $obs = ControleVersaoDistribuicao::obsoletos($pdo, $coddoc);
            $aprov = self::emAprovacao($pdo, $coddoc);
            $arqs = array_values(array_filter($storage->list('documentos', $coddoc, ''), static fn($f) => !isset($obs[$f['name']]) && !isset($aprov[$f['name']])
                && in_array(strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)), ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'jpg', 'jpeg', 'png'], true)));
            usort($arqs, static fn($a, $b) => strcmp($b['created_at'] . $b['name'], $a['created_at'] . $a['name']));
            if (!$arqs) { self::call($pdo, 'CALL sp_doc_politica_aplicar(?,?,?,?,?)', [$chave, null, $coddoc, 'REVISAO_SEM_ARQUIVO', null]); continue; }
            $arquivo = (string)$arqs[0]['name'];
            $caminho = $storage->resolve('documentos', $coddoc, $arquivo);
            $r = self::signatarios($pdo, $banco, $regra, $coddoc, 0);
            if (!$r['signatarios'] || $caminho === null) {
                self::call($pdo, 'CALL sp_doc_politica_aplicar(?,?,?,?,?)', [$chave, null, $coddoc, 'REVISAO_SEM_SIGNATARIOS', json_encode(['faltando' => $r['faltando']], JSON_UNESCAPED_UNICODE)]);
                continue;
            }
            // marca antes de criar (duas execuções ao mesmo tempo não pedem duas vezes)
            if ((int)(self::call($pdo, 'CALL sp_doc_politica_aplicar(?,?,?,?,?)', [$chave, null, $coddoc, 'REVISAO_PEDIDA', null])[0]['inserido'] ?? 0) !== 1) continue;
            $codigo = trim((string)($doc['CODIGO'] ?? '')) ?: ('#' . $coddoc);
            $classe = in_array((string)$regra['classificacao'], self::CLASSES, true) ? (string)$regra['classificacao'] : 'INTERNA';
            try {
                $svc = new VisualizadorAssinatura($pdo, $banco, 0, 'Política de documentos');
                $env = $svc->criar('controles', $coddoc, $arquivo, $caminho, [
                    'signatarios' => array_map(static fn($s) => ['codusuario' => $s['codusuario'], 'papel' => $s['papel'] === 'ELABOROU' ? 'REVISOU' : $s['papel']], $r['signatarios']),
                    'modo' => (string)$regra['modo'], 'exige_leitura' => self::sigilosa($classe) ? 1 : (int)$regra['exige_leitura'],
                    'prazo' => max($hoje, $venc),
                    'titulo' => mb_substr($codigo . ' — revisão periódica (vence em ' . date('d/m/Y', strtotime($venc)) . ')', 0, 255),
                    'mensagem' => 'Revisão periódica do documento ' . $codigo . ' (política de documentos): leia a versão vigente e assine se ela continua adequada. Se precisar mudar, recuse com o motivo e envie uma nova versão.',
                ], ['ip' => '', 'base_url' => $baseUrl]);
                $origem = ['gatilho' => 'REVISAO', 'coddocumento' => $coddoc, 'arquivo' => $arquivo, 'data_vencimento' => $venc, 'meses_validade' => (int)($regra['meses_validade'] ?? 0)];
                self::call($pdo, 'CALL sp_doc_assinatura_origem(?,?,?)', [(int)$env['codenvelope'], json_encode($origem, JSON_UNESCAPED_UNICODE), $classe]);
                self::call($pdo, 'CALL sp_doc_politica_resultado(?,?,?)', [$chave, (int)$env['codenvelope'], json_encode(['codigo' => $env['codigo'], 'signatarios' => count($r['signatarios'])])]);
                $out[$codigo] = $env['codigo'];
                if ($log) $log("revisão pedida: $codigo ($arquivo) → " . $env['codigo']);
            } catch (Throwable $e) {
                self::call($pdo, 'CALL sp_doc_politica_resultado(?,?,?)', [$chave, null, json_encode(['erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE)]);
                if ($log) $log("revisão de $codigo: erro " . $e->getMessage());
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ apoio
    private static function avisar(PDO $pdo, int $uid, string $titulo, string $msg, string $link): void
    {
        if ($uid < 1) return;
        try { $s = $pdo->prepare('CALL sp_alerta_criar(?, ?, ?, ?, ?)'); $s->execute([$uid, mb_substr($titulo, 0, 200), mb_substr($msg, 0, 1000), $link, 'NAO']); $s->closeCursor(); }
        catch (Throwable $e) { error_log('DocumentoPolitica aviso: ' . $e->getMessage()); }
    }

    private static function auditar(PDO $pdo, int $uid, string $acao, int $coddoc, array $det): void
    {
        try {
            $q = $pdo->prepare('CALL sp_auditoria_registrar(:u,:t,:a,:e,:r,:s,:d)');
            $q->execute(['u' => $uid, 't' => 'POLITICA_DOCUMENTOS', 'a' => $acao, 'e' => 'GED', 'r' => (string)$coddoc, 's' => 'SUCESSO', 'd' => json_encode($det, JSON_UNESCAPED_UNICODE)]);
            $q->closeCursor();
        } catch (Throwable) {}
    }
}
