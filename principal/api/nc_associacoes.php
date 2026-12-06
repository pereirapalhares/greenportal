<?php
declare(strict_types=1);
/*
 * Associações de uma não conformidade (06/12/2026) — a seta das telas Minhas não conformidades e Lista geral de ocorrências
 * (assets/js/grid-associacoes.js com cfg.endpoint). GET chave=CODOCORRENCIA → {ok, grupos:[grupo]} no mesmo formato da Pesquisa de
 * documentos: seções por contexto — Anexos da ocorrência, Evidências da análise, Plano de ação (cada ação com os seus arquivos) e o
 * Fornecedor da NC. Cada pasta mostra se dá para anexar agora (fase da NC e quem age nela: GedPermissaoTipo::anexoNcBloqueio).
 * Só quem pode ver a NC (NaoConformidadeWorkflow::podeVer). Leitura por views; nada é gravado.
 */
require_once dirname(__DIR__, 2) . '/classes/NaoConformidadeWorkflow.php';
require_once dirname(__DIR__, 2) . '/classes/GedPermissaoTipo.php';
require_once dirname(__DIR__, 2) . '/classes/GedStorageService.php';
require_once dirname(__DIR__, 2) . '/classes/GedTipos.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
header('Cache-Control: no-store');
$_GET['acao'] = 'associacoes'; // NaoConformidadeWorkflow::falhar responde em JSON
[$pdo, $uid, $permissoes] = NaoConformidadeWorkflow::iniciar();
$json = static function (array $d, int $s = 200): never { http_response_code($s); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('nc.assoc.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$cod = (int)($_GET['chave'] ?? 0);
if ($cod < 1) $json(['ok' => false, 'message' => $x('invalida', 'Ocorrência inválida.', 'Invalid occurrence.', 'Ocurrencia inválida.')], 400);
if (!NaoConformidadeWorkflow::podeVer($pdo, $uid, $cod, $permissoes)) $json(['ok' => false, 'message' => $x('sem_acesso', 'Você não participa desta ocorrência.', 'You are not involved in this occurrence.', 'Usted no participa en esta ocurrencia.')], 403);
$nc = NaoConformidadeWorkflow::ocorrencia($pdo, $cod);
if (!$nc) $json(['ok' => false, 'message' => $x('nao_encontrada', 'Ocorrência não encontrada.', 'Occurrence not found.', 'Ocurrencia no encontrada.')], 404);
$nc = array_change_key_case($nc, CASE_UPPER);
session_write_close();

$storage = new GedStorageService($pdo, GreenPortalDatabase::env(), $_SESSION);
$sem = static fn(string $n): string => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', $n);
$etapa = NaoConformidadeWorkflow::etapa((string)($nc['ETAPA'] ?? ''));
$unidade = (string)($nc['DSCUNIDADE'] ?? '');
$nrano = trim((string)($nc['NRANO'] ?? '')) ?: (string)$cod;
// Arquivos de uma pasta do GED da NC (tipo ncocorrencia | ncanalise | ncplano, valor = CODOCORRENCIA ou CODPLANOACAO)
$arquivos = static function (string $tipo, int $valor, string $contexto) use ($storage, $sem, $unidade): array {
    $cfg = GedTipos::config($tipo);
    if ($cfg === null) return [];
    $podeBaixar = !empty(GedPermissaoTipo::obter($tipo)['pode_baixar_arquivos']);
    $out = [];
    foreach ($storage->list((string)$cfg['folder'], $valor, '') as $f) {
        $api = 'api/gestao_arquivos.php?' . http_build_query(['tipo' => $tipo, 'valor' => $valor, 'arquivo' => (string)$f['name']]);
        $out[] = ['item' => 'ARQUIVO', 'tipo' => $tipo, 'nome' => $sem((string)$f['name']), 'arquivo' => (string)$f['name'],
            'formato' => strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)), 'titulo' => $contexto, 'unidade' => $unidade,
            'modificado' => (string)($f['created_at'] ?? ''), 'ver' => '/principal/visualizador_arquivo.php?u=' . rawurlencode($api . '&action=visualizar'),
            'baixar' => $podeBaixar ? '/principal/' . $api . '&action=download' : null];
    }
    usort($out, static fn($a, $b) => strcmp((string)$b['modificado'], (string)$a['modificado']));
    return $out;
};
// Linha da pasta: abre a janela de Arquivos (anexar ou só consultar) e diz se a fase permite anexar agora
$pasta = static function (string $tipo, string $chave, int $valor, string $nome, string $titulo) use ($pdo, $x, $unidade): array {
    $bloqueio = GedPermissaoTipo::anexoNcBloqueio($pdo, $tipo, $valor);
    $podeIncluir = !empty(GedPermissaoTipo::obter($tipo)['pode_incluir']);
    $pode = $bloqueio === null && $podeIncluir;
    return ['item' => 'REGISTRO', 'tipo' => $tipo, 'nome' => $nome, 'arquivo' => '', 'descricao' => $pode ? $titulo : ($bloqueio ?? $x('sem_perm', 'Seu perfil não tem permissão de anexar arquivos.', 'Your profile cannot attach files.', 'Su perfil no tiene permiso para adjuntar archivos.')),
        'situacao' => $pode ? $x('pode_anexar', 'Pode anexar agora', 'You can attach now', 'Puede adjuntar ahora') : $x('so_consulta', 'Só consulta', 'View only', 'Solo consulta'),
        'cor' => $pode ? 'aprovado' : 'sem-situacao', 'unidade' => $unidade,
        'arquivos' => '/principal/gestao_arquivos.php?' . http_build_query(['tipo' => $tipo, 'chave' => $chave, 'valor' => $valor]),
        'abrir' => '/principal/gestao_arquivos.php?' . http_build_query(['tipo' => $tipo, 'chave' => $chave, 'valor' => $valor])];   // clique na pasta: janela de Arquivos
};

$secoes = [];
// 1. Anexos da ocorrência
$itens = array_merge([$pasta('ncocorrencia', 'CODOCORRENCIA', $cod, $x('pasta_oc', 'Anexos da ocorrência', 'Occurrence attachments', 'Adjuntos de la ocurrencia'), $x('pasta_oc_d', 'Fotos e documentos do problema (emitente)', 'Photos and documents of the problem (issuer)', 'Fotos y documentos del problema (emisor)'))],
    $arquivos('ncocorrencia', $cod, $x('ctx_oc', 'Anexo da ocorrência', 'Occurrence attachment', 'Adjunto de la ocurrencia')));
$secoes[] = ['relacao' => 'ncocorrencia', 'lado' => 'a', 'rotulo' => $x('sec_oc', 'Ocorrência', 'Occurrence', 'Ocurrencia'), 'icone' => 'bi-exclamation-octagon', 'total' => count($itens) - 1, 'itens' => $itens];
// 2. Evidências da análise
$itens = array_merge([$pasta('ncanalise', 'CODOCORRENCIA', $cod, $x('pasta_an', 'Evidências da análise', 'Analysis evidence', 'Evidencias del análisis'), $x('pasta_an_d', 'Material da investigação da causa (responsável)', 'Material from the cause investigation (person responsible)', 'Material de la investigación de la causa (responsable)'))],
    $arquivos('ncanalise', $cod, $x('ctx_an', 'Evidência da análise', 'Analysis evidence', 'Evidencia del análisis')));
$secoes[] = ['relacao' => 'ncanalise', 'lado' => 'a', 'rotulo' => $x('sec_an', 'Análise da causa', 'Cause analysis', 'Análisis de la causa'), 'icone' => 'bi-search', 'total' => count($itens) - 1, 'itens' => $itens];
// 3. Plano de ação: cada ação (pasta própria) com os seus arquivos
$acoes = NaoConformidadeWorkflow::listar($pdo, 'vw_nc_planodeacao', $cod, 'CODPLANOACAO');
if ($acoes) {
    $itens = []; $nArq = 0;
    foreach ($acoes as $a) {
        $a = array_change_key_case($a, CASE_UPPER);
        $p = $pasta('ncplano', 'CODPLANOACAO', (int)$a['CODPLANOACAO'], mb_substr($x('acao', 'Ação', 'Action', 'Acción') . ': ' . trim((string)$a['ACAO']), 0, 120), trim((string)($a['OBS'] ?? '')));
        $p['responsavel'] = (string)($a['RESPONSAVEL'] ?? ''); $p['validade'] = substr((string)($a['DATAFINAL'] ?? ''), 0, 10);
        $p['situacao'] = (int)($a['STATUS'] ?? 0) . '% · ' . $p['situacao'];
        $itens[] = $p;
        $fs = $arquivos('ncplano', (int)$a['CODPLANOACAO'], $x('ctx_acao', 'Evidência da ação', 'Action evidence', 'Evidencia de la acción') . ': ' . mb_substr(trim((string)$a['ACAO']), 0, 60));
        $nArq += count($fs);
        array_push($itens, ...$fs);
    }
    $secoes[] = ['relacao' => 'ncplano', 'lado' => 'a', 'rotulo' => $x('sec_plano', 'Plano de ação', 'Action plan', 'Plan de acción') . ' · ' . count($acoes) . ' ' . $x('acoes', 'ação(ões)', 'action(s)', 'acción(es)'), 'icone' => 'bi-list-check', 'total' => $nArq, 'itens' => $itens];
}
// 4. Fornecedor da NC
if ((int)($nc['CODFORNECEDOR'] ?? 0) > 0 && !NaoConformidadeWorkflow::fornecedorExterno()) {
    $secoes[] = ['relacao' => 'fornecedor', 'lado' => 'a', 'rotulo' => $x('sec_forn', 'Fornecedor', 'Supplier', 'Proveedor'), 'icone' => 'bi-truck', 'total' => 1, 'itens' => [[
        'item' => 'REGISTRO', 'tipo' => 'fornecedor', 'nome' => (string)($nc['RAZAOSOCIAL'] ?? ('#' . $nc['CODFORNECEDOR'])), 'arquivo' => '', 'descricao' => $x('forn_d', 'Documentos e homologação do fornecedor', 'Supplier documents and approval', 'Documentos y homologación del proveedor'),
        'abrir' => '/principal/portaria_documentacaofornecedor.php?filtros=' . rawurlencode((string)json_encode(['CODFORNECEDOR' => ['value' => (string)(int)$nc['CODFORNECEDOR'], 'exact' => true]]))]]];
}
$json(['ok' => true, 'grupos' => [[
    'id' => 'naoconformidade:' . $cod, 'tipo' => 'naoconformidade', 'chave' => (string)$cod, 'nome' => 'RNC ' . $nrano, 'detalhe' => $etapa,
    'itens' => [], 'secoes' => $secoes,
]]]);
