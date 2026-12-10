<?php
declare(strict_types=1);

/*
 * Manutenção Legal › Acompanhamento das leis (pendências) — migração 482, 10/12/2026; Fase 7 do plano de requisitos.
 * Achados do serviço diário LEI_MONITOR (glegislacao_dbp.lei_monitor_achado: alteração, revogação, regulamentação, citação na
 * ementa, norma nova) para o ADMINISTRADOR decidir, num popup:
 *  - Confirmar (lei do catálogo): grava a alteração da lei pelo mesmo caminho da tela Legislação (LegislacaoAssociacoes::salvarAlteracao,
 *    legislacaoxalteracao; opcionalmente a situação da lei) — o que dispara a Reavaliação por mudança de lei (migração 346).
 *  - Confirmar (norma nova): marca "a incluir no catálogo" (a inclusão é feita na tela Legislação).
 *  - Descartar (com observação) e Reabrir um descartado. Nada muda sozinho no catálogo.
 *  - 10/12 (pedido do usuário): avisa quando o GreenPortal JÁ TEM a alteração (cadastrada à mão nas alterações da lei) ou a norma nova
 *    (já no catálogo) — colunas "Lei no GreenPortal" e "Alteração já registrada" (10/12: separadas), aviso no popup e botão "Marcar como já cadastrada" (sem gravar outra alteração).
 *  - 10/12: coluna Empresas/unidades com os NOMES (empresa: unidades) e, na norma nova, CÓDIGO DO CATÁLOGO obrigatório para confirmar
 *    (migração 483, lei_monitor_achado.CODIGO_CATALOGO; sugestão pelo prefixo do tema e o próximo número livre; não pode repetir).
 *  - 10/12 (migração 484): norma nova em 3 abas — Dados básicos (código, tipo, número, ano, âmbito, áreas), Padrão (PADRAO do
 *    catálogo) e Texto e PDF (texto do ato no DOU, editável comparando com o link do órgão; PDF gerado pelo serviço — fila pdf_html).
 *    Salvar rascunho (RASCUNHO). Confirmar CADASTRA a norma no catálogo (legislacao) e grava o PDF em GED\legislacao\<código>.pdf
 *    (nunca substitui um PDF existente); se a gravação do PDF falhar, o cadastro é desfeito.
 *  - 10/12: ícones de Padrão e Texto da lei SEMPRE à esquerda do código da lei (diretriz).
 *  - 10/12: os MESMOS campos do cadastro de Legislação (manutencaolegal_legislacao.php, mesmos rótulos de LegislacaoTextos): código,
 *    âmbito, tipo, número, ano, artigos, meio ambiente, segurança, qualidade, responsabilidade, Padrão, data atualização, situação e
 *    devido da lei, razão para inclusão (migração 416, se a coluna existe), assuntos (legislacaoxassunto) e, opcional, o vínculo com
 *    empresa + unidade (LegislacaoEmpresas::vincular, como no cadastro da Legislação). Qualquer falha desfaz o cadastro.
 * Só o ADMINISTRADOR. Leitura por sp_crud_select; gravação por sp_crud_update e pela classe da Legislação. Auditoria.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/LegislacaoAssociacoes.php';
require_once dirname(__DIR__) . '/classes/LeiMonitor.php';
require_once dirname(__DIR__) . '/classes/LegislacaoEmpresas.php';
require_once dirname(__DIR__) . '/classes/FilaServico.php';
require_once dirname(__DIR__) . '/classes/GedStorageService.php';
require_once dirname(__DIR__) . '/classes/LegislacaoTextos.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
use PaginaSimples as P;
use LegislacaoAssociacoes as LA;

$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
P::abrir('LEGISLACAO_MONITOR_PENDENCIAS', $ajax);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), $ajax);
$env = GreenPortalDatabase::env();
$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$instalada = false;
try { $instalada = (int)$leg->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lei_monitor_achado'")->fetchColumn() > 0; } catch (Throwable) {}
$csrf = P::csrf('lei_pend_csrf');
$quem = trim((string)($_SESSION['usuario']['nome'] ?? '')) ?: (string)($_SESSION['usuario']['userid'] ?? ('#' . P::$uid));
$json = static function (array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$audit = static function (string $acao, string $res, int $id, array $det) { try { AuditService::record(P::$pdo, 'manutencaolegal_lei_monitor_pendencias', $acao, $res, 'lei_monitor_achado', (string)$id, $det); } catch (Throwable) {} };
// glegislacao_dbp: sp_crud_select com valor simples (texto compara com LIKE); o resultado é conferido aqui
$selLeg = static function (string $view, array $filtros = [], int $max = 5000) use ($leg): array {
    $out = [];
    for ($off = 0; $off < $max; $off += 1000) {
        $s = $leg->prepare('CALL sp_crud_select(?, ?, NULL, 1000, ?)');
        $s->bindValue(1, $view); $s->bindValue(2, json_encode($filtros ?: new stdClass(), JSON_UNESCAPED_UNICODE)); $s->bindValue(3, $off, PDO::PARAM_INT);
        $s->execute(); $lote = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        foreach ($lote as $l) $out[] = array_change_key_case($l, CASE_UPPER);
        if (count($lote) < 1000) break;
    }
    return array_values(array_filter($out, static function ($l) use ($filtros) { foreach ($filtros as $k => $v) if ((string)($l[strtoupper($k)] ?? '') !== (string)$v) return false; return true; }));
};
$upd = static function (int $id, array $d) use ($leg): void { $s = $leg->prepare('CALL sp_crud_update(?, ?, ?)'); $s->execute(['lei_monitor_achado', json_encode(['CODACHADO' => $id]), json_encode($d, JSON_UNESCAPED_UNICODE)]); while ($s->nextRowset()) {} $s->closeCursor(); };
// Já cadastrado no GreenPortal? (alterações da lei ou catálogo), calculado na hora: pega também o que foi cadastrado à mão depois do achado
$cacheAlt = [];
$ja = static function (array $a) use (&$cacheAlt, $selLeg): ?array {
    $lei = (int)($a['CODLEGISLACAO'] ?? 0);
    if ($lei > 0) {
        if (!isset($cacheAlt[$lei])) { try { $cacheAlt[$lei] = LA::alteracoes($lei); } catch (Throwable) { $cacheAlt[$lei] = []; } }
        return LeiMonitorJaCadastrado::alteracao($a, $cacheAlt[$lei]);
    }
    if (!preg_match('/n[º°o.]*\s*(\d{1,3}(?:\.\d{3})+|\d+)/iu', (string)$a['ATO'], $m)) return null;
    $nums = array_unique([$m[1], str_replace('.', '', $m[1])]);
    $leis = []; foreach ($nums as $n) foreach ($selLeg('vw_lei_monitor_indice', ['NR' => $n]) ?: [] as $l) $leis[] = $l;
    $n = LeiMonitorJaCadastrado::norma((string)$a['ATO'], $leis);
    return $n ? ['nivel' => 'CADASTRADA', 'cod' => 0, 'data' => '', 'tipo' => 'catálogo', 'descricao' => 'Norma já no catálogo: ' . $n['codigo'], 'codigo' => $n['codigo']] : null;
};
// Empresas e unidades que usam a lei (nomes), lido na hora nos bancos das empresas migradas
$unidadesEmp = []; $cacheUso = [];
$usoLei = static function (int $lei) use (&$unidadesEmp, &$cacheUso): array {
    if ($lei < 1) return [];
    if (isset($cacheUso[$lei])) return $cacheUso[$lei];
    $out = [];
    foreach (LegislacaoEmpresas::migradas() as $cod => $e) {
        try {
            $pdo = LegislacaoEmpresas::pdo((int)$cod);
            $us = [];
            foreach (LegislacaoEmpresas::ler($pdo, 'legislacaoxempresa', ['CODLEGISLACAO' => $lei]) as $r) { $r = array_change_key_case($r, CASE_UPPER); if ((int)($r['CODLEGISLACAO'] ?? 0) === $lei) $us[(int)($r['CODUNIDADE'] ?? 0)] = true; }
            if (!$us) continue;
            if (!isset($unidadesEmp[$cod])) { $unidadesEmp[$cod] = []; foreach (LegislacaoEmpresas::ler($pdo, 'unidades') as $u) { $u = array_change_key_case($u, CASE_UPPER); $unidadesEmp[$cod][(int)$u['CODUNIDADE']] = trim((string)($u['DSCUNIDADE'] ?? $u['CODUNIDADE'])); } }
            $nomes = []; foreach (array_keys($us) as $cu) $nomes[] = $unidadesEmp[$cod][$cu] ?? ('#' . $cu);
            natcasesort($nomes);
            $out[(string)$e['nome']] = array_values($nomes);
        } catch (Throwable) {}
    }
    ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $cacheUso[$lei] = $out;
};
$usoTexto = static fn(array $u): string => implode(' · ', array_map(static fn($e, $us) => $e . ': ' . implode(', ', $us), array_keys($u), $u));
// Códigos do catálogo (para validar e sugerir o código da norma nova)
$codigosCat = null;
$codigos = static function () use (&$codigosCat, $selLeg): array {
    if ($codigosCat !== null) return $codigosCat;
    $codigosCat = [];
    foreach ($selLeg('vw_lei_monitor_indice', [], 100000) as $l) $codigosCat[strtoupper(trim((string)$l['CODIGO']))] = true;
    return $codigosCat;
};
$temasMapa = [];
foreach ((array)json_decode((string)@file_get_contents(dirname(__DIR__) . '/database/480_temas_rascunho.json'), true) as $t) if (!empty($t['codigo'])) $temasMapa[(string)$t['codigo']] = (array)($t['prefixos'] ?? []);
$sugerirCodigo = static function (string $temas) use ($temasMapa, $codigos): string {
    $pref = 'LB';
    foreach (array_map('trim', explode(',', $temas)) as $t) if (!empty($temasMapa[$t][0])) { $pref = strtoupper((string)$temasMapa[$t][0]); break; }
    $max = 0;
    foreach (array_keys($codigos()) as $c) if (preg_match('/^' . preg_quote($pref, '/') . '(\d+)[A-Z]*$/', $c, $m)) $max = max($max, (int)$m[1]);
    return $pref . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
};
// Tipos e âmbitos do catálogo (combos da norma nova)
$tiposCat = []; $ambitosCat = [];
if ($instalada) {
    foreach ($selLeg('tipos', [], 20000) as $t) $tiposCat[(int)$t['CODTIPO']] = trim((string)$t['DSCTIPO']);
    foreach ($selLeg('ambitos', [], 20000) as $t) $ambitosCat[(int)$t['CODAMBITO']] = trim((string)$t['DSCAMBITO']);
    natcasesort($tiposCat); natcasesort($ambitosCat);
}
$assuntosCat = [];
if ($instalada) { foreach ($selLeg('assuntos', [], 50000) as $t) $assuntosCat[(int)$t['CODASSUNTO']] = trim((string)$t['DSCASSUNTO']); natcasesort($assuntosCat); }
$temRazao = false;
try { $temRazao = (int)$leg->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'legislacao' AND COLUMN_NAME = 'RAZAO_INCLUSAO'")->fetchColumn() > 0; } catch (Throwable) {}
$C = static fn(string $k): string => LegislacaoTextos::t('grid.col_' . $k); // mesmos rótulos da tela Legislação
$empresasMig = [];
try { foreach (LegislacaoEmpresas::migradas() as $cod => $e) $empresasMig[(int)$cod] = (string)$e['nome']; } catch (Throwable) {}
$AREAS = ['MEIO_AMBIENTE' => LegislacaoTextos::t('grid.col_meio_ambiente'), 'SEGURANCA' => LegislacaoTextos::t('grid.col_seguranca'),
    'QUALIDADE' => LegislacaoTextos::t('grid.col_qualidade'), 'RESPOSABILIDADE' => LegislacaoTextos::t('grid.col_responsabilidade')];
// sugestão de tipo e âmbito para a norma nova (pelo título do ato e pelo órgão)
$sugerirNova = static function (array $a) use ($tiposCat, $ambitosCat): array {
    [$base, $num, $ano] = LeiMonitorJaCadastrado::ato((string)$a['ATO']);
    $txt = LeiMonitorTexto::semAcento((string)$a['ATO'] . ' ' . (string)$a['ORGAO']);
    $tipo = 0; $melhor = -1;
    foreach ($tiposCat as $cod => $d) {
        [$b2, $resto] = LeiMonitorTexto::tipoBase($d);
        if ($b2 !== $base) continue;
        $sig = LeiMonitorTexto::siglas($resto);
        $pts = $sig ? (count(array_filter($sig, static fn($x) => preg_match('/\b' . strtolower($x) . '\b/u', $txt) || (isset(LeiMonitorTexto::ORGAOS[$x]) && str_contains($txt, LeiMonitorTexto::ORGAOS[$x])))) === count($sig) ? 10 + count($sig) : -1) : (trim($resto) === '' ? 6 : 5);
        if ($pts > $melhor) { $melhor = $pts; $tipo = $cod; }
    }
    $amb = (int)(array_search('Federal', $ambitosCat, true) ?: 0);
    return ['codtipo' => $tipo, 'nr' => $num === '' ? '' : number_format((int)$num, 0, ',', '.'), 'ano' => $ano, 'codambito' => $amb];
};
$TIPO = ['ALTERACAO' => P::L('Alteração', 'Amendment', 'Modificación'), 'REVOGACAO' => P::L('Revogação', 'Repeal', 'Derogación'), 'REGULAMENTACAO' => P::L('Regulamentação', 'Regulation', 'Reglamentación'),
    'CITACAO' => P::L('Citada na ementa', 'Cited in summary', 'Citada en la ementa'), 'NOVA_NORMA' => P::L('Norma nova', 'New rule', 'Norma nueva')];
$COR = ['ALTERACAO' => 'warning', 'REVOGACAO' => 'danger', 'REGULAMENTACAO' => 'info', 'CITACAO' => 'secondary', 'NOVA_NORMA' => 'primary'];
$SIT = ['PENDENTE' => P::L('Pendente', 'Pending', 'Pendiente'), 'CONFIRMADO' => P::L('Confirmado', 'Confirmed', 'Confirmado'), 'DESCARTADO' => P::L('Descartado', 'Discarded', 'Descartado')];
$tiposAlt = [];
try { $tiposAlt = LA::tiposAlteracao(); } catch (Throwable) {}

if ($ajax) {
    P::conferirCsrf('lei_pend_csrf', true);
    if (!$instalada) $json(['ok' => false, 'message' => P::L('Falta aplicar a migração 481.', 'Migration 481 is not applied.', 'Falta aplicar la migración 481.')], 503);
    $acao = (string)($_POST['acao'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $a = $selLeg('lei_monitor_achado', ['CODACHADO' => $id])[0] ?? null;
    if (!$a) $json(['ok' => false, 'message' => P::L('Achado não encontrado.', 'Item not found.', 'Hallazgo no encontrado.')], 404);
    $obs = mb_substr(trim((string)($_POST['observacao'] ?? '')), 0, 1000);
    $decisao = ['USUARIO_DECISAO' => mb_substr($quem, 0, 150), 'CODUSUARIO_DECISAO' => P::$uid ?: null, 'DECIDIDO_EM' => date('Y-m-d H:i:s'), 'OBSERVACAO' => $obs !== '' ? $obs : null];
    try {
        if ($acao === 'descartar') {
            if ((string)$a['SITUACAO'] !== 'PENDENTE') $json(['ok' => false, 'message' => P::L('Só pendências podem ser descartadas.', 'Only pending items can be discarded.', 'Solo pendientes pueden descartarse.')], 422);
            $upd($id, ['SITUACAO' => 'DESCARTADO'] + $decisao);
            $audit('DESCARTAR', 'SUCESSO', $id, ['ato' => (string)$a['ATO'], 'lei' => (string)$a['LEI_CITADA'], 'observacao' => $obs]);
            $json(['ok' => true, 'message' => P::L('Descartado.', 'Discarded.', 'Descartado.'), 'recarregar' => true]);
        }
        if ($acao === 'reabrir') {
            if ((string)$a['SITUACAO'] !== 'DESCARTADO') $json(['ok' => false, 'message' => P::L('Só um descartado pode ser reaberto (um confirmado já gravou a alteração na lei: corrija na tela Legislação).', 'Only a discarded item can be reopened (a confirmed one already saved the change on the law: fix it in the Legislation screen).', 'Solo un descartado puede reabrirse (uno confirmado ya grabó la modificación en la ley: corríjala en la pantalla Legislación).')], 422);
            $upd($id, ['SITUACAO' => 'PENDENTE', 'USUARIO_DECISAO' => null, 'CODUSUARIO_DECISAO' => null, 'DECIDIDO_EM' => null]);
            $audit('REABRIR', 'SUCESSO', $id, ['ato' => (string)$a['ATO']]);
            $json(['ok' => true, 'message' => P::L('Reaberto como pendente.', 'Reopened as pending.', 'Reabierto como pendiente.'), 'recarregar' => true]);
        }
        $textoPost = static fn(): string => LeiMonitorDou::htmlSeguro((string)($_POST['texto'] ?? ''));
        $dadosNova = static function () use ($textoPost): array {
            $areas = []; foreach (['MEIO_AMBIENTE', 'SEGURANCA', 'QUALIDADE', 'RESPOSABILIDADE'] as $k) $areas[$k] = ($_POST['area_' . $k] ?? '') === 'Sim' ? 'Sim' : 'Não';
            return ['codigo' => strtoupper(trim((string)($_POST['codigo_catalogo'] ?? ''))), 'codtipo' => (int)($_POST['codtipo'] ?? 0), 'nr' => mb_substr(trim((string)($_POST['nr'] ?? '')), 0, 30),
                'ano' => preg_replace('/\D/', '', (string)($_POST['ano'] ?? '')), 'codambito' => (int)($_POST['codambito'] ?? 0), 'areas' => $areas,
                'padrao' => mb_substr(trim((string)($_POST['padrao'] ?? '')), 0, 60000), 'texto' => $textoPost(),
                'artigos' => mb_substr(trim((string)($_POST['artigos'] ?? '')), 0, 2000), 'data_atualizacao' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['data_atualizacao'] ?? '')) ? (string)$_POST['data_atualizacao'] : date('Y-m-d'),
                'situacao' => in_array((string)($_POST['situacao_lei'] ?? ''), LA::SITUACOES, true) ? (string)$_POST['situacao_lei'] : 'Lei Inclusa',
                'devido' => in_array((string)($_POST['devido_lei'] ?? ''), LA::DEVIDOS, true) ? (string)$_POST['devido_lei'] : 'Devido à Atualização',
                'razao' => mb_substr(trim((string)($_POST['razao_inclusao'] ?? '')), 0, 4000),
                'assuntos' => array_values(array_unique(array_filter(array_map('intval', (array)($_POST['assuntos'] ?? []))))),
                'empresa' => (int)($_POST['vinc_empresa'] ?? 0), 'unidade' => (int)($_POST['vinc_unidade'] ?? 0)];
        };
        if ($acao === 'unidades') {
            $cod = (int)($_POST['empresa'] ?? 0); $u = [];
            try { if (isset($empresasMig[$cod])) foreach (LegislacaoEmpresas::unidades($cod) as $k => $v) $u[] = ['id' => (int)$k, 'nome' => (string)$v]; } catch (Throwable) {}
            $json(['ok' => true, 'unidades' => $u]);
        }
        if ($acao === 'padrao') { // 10/12: popup do Padrão da lei do catálogo (ícone ao lado do código)
            $cod = (string)($a['CODIGO_CATALOGO'] ?? '');
            if ((int)($a['CODLEGISLACAO'] ?? 0) > 0) $cod = (string)(preg_split('/\s+/', trim((string)$a['LEI_CITADA']))[0] ?? '');
            $l = null; foreach ($cod !== '' ? $selLeg('legislacao', ['CODIGO' => $cod], 50) : [] as $r) if (strcasecmp((string)$r['CODIGO'], $cod) === 0) { $l = $r; break; }
            if (!$l) $json(['ok' => false, 'message' => P::L('Lei não encontrada no catálogo.', 'Law not found in the catalog.', 'Ley no encontrada en el catálogo.')], 404);
            $json(['ok' => true, 'codigo' => (string)$l['CODIGO'], 'padrao' => (string)($l['PADRAO'] ?? '')]);
        }
        if ($acao === 'detalhe') {
            $t = $selLeg('lei_monitor_achado', ['CODACHADO' => $id])[0] ?? [];
            $r = json_decode((string)($t['RASCUNHO'] ?? ''), true);
            $json(['ok' => true, 'texto' => (string)($t['TEXTO_HTML'] ?? ''), 'rascunho' => is_array($r) ? $r : null, 'sugestao' => (string)$a['TIPO'] === 'NOVA_NORMA' ? $sugerirNova($a) : null,
                'tem_coluna' => array_key_exists('TEXTO_HTML', $t)]);
        }
        if ($acao === 'salvar_rascunho') {
            if ((string)$a['SITUACAO'] !== 'PENDENTE' || (string)$a['TIPO'] !== 'NOVA_NORMA') $json(['ok' => false, 'message' => P::L('Rascunho só para norma nova pendente.', 'Draft only for a pending new rule.', 'Borrador solo para norma nueva pendiente.')], 422);
            $upd($id, ['RASCUNHO' => json_encode($dadosNova() + ['salvo_em' => date('Y-m-d H:i:s'), 'salvo_por' => $quem], JSON_UNESCAPED_UNICODE)]);
            $json(['ok' => true, 'message' => P::L('Rascunho salvo.', 'Draft saved.', 'Borrador guardado.')]);
        }
        if ($acao === 'gerar_pdf') {
            $d = $dadosNova();
            if ($d['texto'] === '') $json(['ok' => false, 'message' => P::L('O texto da norma está vazio.', 'The rule text is empty.', 'El texto de la norma está vacío.')], 422);
            $titulo = trim((string)$a['ATO']) ?: ((string)($tiposCat[$d['codtipo']] ?? '') . ' ' . $d['nr'] . '/' . $d['ano']);
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:Arial,sans-serif;font-size:11pt;line-height:1.4}h1{font-size:13pt;text-align:center;margin:0 0 4px}'
                . '.org{text-align:center;font-size:9pt;color:#444;margin-bottom:10px}.rod{font-size:8pt;color:#666;border-top:1px solid #ccc;margin-top:14px;padding-top:4px}table{border-collapse:collapse}td,th{border:1px solid #999;padding:2px 4px;font-size:9pt}</style></head><body>'
                . '<h1>' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '</h1><div class="org">' . htmlspecialchars((string)$a['ORGAO'], ENT_QUOTES, 'UTF-8') . '</div>'
                . $d['texto']
                . '<div class="rod">Fonte: Diário Oficial da União, ' . htmlspecialchars(date('d/m/Y', strtotime((string)$a['DATA_PUBLICACAO'])), ENT_QUOTES, 'UTF-8') . ($a['URL'] ? ' — ' . htmlspecialchars((string)$a['URL'], ENT_QUOTES, 'UTF-8') : '') . '</div></body></html>';
            FilaServico::responderPdf($html, ($d['codigo'] !== '' ? $d['codigo'] : 'norma_' . $id) . '.pdf');
        }
        if ($acao === 'ja_cadastrada') {
            if ((string)$a['SITUACAO'] !== 'PENDENTE') $json(['ok' => false, 'message' => P::L('Este achado já foi decidido.', 'This item was already decided.', 'Este hallazgo ya fue decidido.')], 422);
            $j = $ja($a);
            if (!$j) $json(['ok' => false, 'message' => P::L('O GreenPortal não tem esta alteração cadastrada.', 'GreenPortal does not have this change registered.', 'GreenPortal no tiene esta modificación registrada.')], 422);
            $txt = $j['cod'] ? sprintf('Já cadastrada no GreenPortal (alteração nº %d de %s).', $j['cod'], $j['data'] ? date('d/m/Y', strtotime($j['data'])) : '?') : (string)$j['descricao'] . '.';
            $upd($id, ['SITUACAO' => 'CONFIRMADO', 'CODALTERACAO' => $j['cod'] ?: null] + $decisao + ['OBSERVACAO' => mb_substr(trim($txt . ' ' . $obs), 0, 1000)]);
            $audit('JA_CADASTRADA', 'SUCESSO', $id, ['ato' => (string)$a['ATO'], 'lei' => (string)$a['LEI_CITADA'], 'existente' => $j]);
            $json(['ok' => true, 'message' => P::L('Marcado como já cadastrado (nenhuma alteração nova gravada).', 'Marked as already registered (no new change saved).', 'Marcado como ya registrado (ninguna modificación nueva grabada).'), 'recarregar' => true]);
        }
        if ($acao === 'confirmar') {
            if ((string)$a['SITUACAO'] !== 'PENDENTE') $json(['ok' => false, 'message' => P::L('Este achado já foi decidido.', 'This item was already decided.', 'Este hallazgo ya fue decidido.')], 422);
            $lei = (int)($a['CODLEGISLACAO'] ?? 0);
            if ($lei < 1) {
                $d = $dadosNova(); $codigo = $d['codigo'];
                $erros = [];
                if ($codigo === '') $erros[] = P::L('Informe o código da norma no catálogo (ex.: LB0444B).', 'Enter the catalog code (e.g. LB0444B).', 'Informe el código en el catálogo (ej.: LB0444B).');
                elseif (!preg_match('/^[A-Z]{1,8}[0-9]{2,6}[A-Z]{0,2}$/', $codigo)) $erros[] = P::L('Código inválido: letras do prefixo + números + até 2 letras (ex.: LB0444B, LIC5630).', 'Invalid code: prefix letters + digits + up to 2 letters (e.g. LB0444B, LIC5630).', 'Código inválido: letras del prefijo + números + hasta 2 letras (ej.: LB0444B, LIC5630).');
                elseif (isset($codigos()[$codigo])) $erros[] = sprintf(P::L('O código %s já existe no catálogo.', 'Code %s already exists in the catalog.', 'El código %s ya existe en el catálogo.'), $codigo);
                else foreach ($selLeg('lei_monitor_achado', ['CODIGO_CATALOGO' => $codigo]) as $o) if ((int)$o['CODACHADO'] !== $id) $erros[] = sprintf(P::L('O código %s já foi usado em outra norma nova (%s).', 'Code %s was already used for another new rule (%s).', 'El código %s ya se usó en otra norma nueva (%s).'), $codigo, (string)$o['ATO']);
                if (!isset($tiposCat[$d['codtipo']])) $erros[] = P::L('Escolha o tipo da norma.', 'Choose the rule type.', 'Elija el tipo de la norma.');
                if ($d['nr'] === '') $erros[] = P::L('Informe o número.', 'Enter the number.', 'Informe el número.');
                if (!preg_match('/^(19|20)\d{2}$/', $d['ano'])) $erros[] = P::L('Informe o ano (4 dígitos).', 'Enter the year (4 digits).', 'Informe el año (4 dígitos).');
                if (!isset($ambitosCat[$d['codambito']])) $erros[] = P::L('Escolha o âmbito.', 'Choose the scope.', 'Elija el ámbito.');
                foreach ($d['assuntos'] as $as) if (!isset($assuntosCat[$as])) { $erros[] = P::L('Assunto inválido.', 'Invalid subject.', 'Asunto inválido.'); break; }
                if (($d['empresa'] > 0) xor ($d['unidade'] > 0)) $erros[] = LegislacaoTextos::t('grid.empresa_unidade');
                elseif ($d['empresa'] > 0 && (!isset($empresasMig[$d['empresa']]) || !isset(LegislacaoEmpresas::unidades($d['empresa'])[$d['unidade']]))) $erros[] = LegislacaoTextos::t('grid.empresa_unidade_invalida');
                if ($d['padrao'] === '') $erros[] = P::L('Aba Padrão: escreva o Padrão da norma.', 'Standard tab: write the rule standard.', 'Pestaña Padrón: escriba el padrón de la norma.');
                if ($d['texto'] === '') $erros[] = P::L('Aba Texto e PDF: o texto da norma está vazio.', 'Text and PDF tab: the rule text is empty.', 'Pestaña Texto y PDF: el texto está vacío.');
                $pdfId = (string)($_POST['pdf_id'] ?? '');
                $pdf = $pdfId !== '' ? FilaServico::estado($pdfId, 'pdf_html') : null;
                if (!$pdf || empty($pdf['pronto'])) $erros[] = P::L('Aba Texto e PDF: gere o PDF do texto (botão Gerar PDF) antes de confirmar.', 'Text and PDF tab: generate the PDF (Generate PDF button) before confirming.', 'Pestaña Texto y PDF: genere el PDF (botón Generar PDF) antes de confirmar.');
                if ($erros) $json(['ok' => false, 'message' => implode(' ', $erros)], 422);
                // 1. cadastra no catálogo
                $lei = ['CODIGO' => $codigo, 'CODAMBITO' => $d['codambito'], 'CODTIPO' => $d['codtipo'], 'NR' => $d['nr'], 'ANO' => $d['ano'], 'ARTIGOS' => $d['artigos'] !== '' ? $d['artigos'] : null,
                    'PADRAO' => $d['padrao'], 'data_atualizacao' => $d['data_atualizacao'] . ' 00:00:00', 'situacao_da_lei' => $d['situacao'], 'devido_da_lei' => $d['devido']] + $d['areas'];
                if ($temRazao && $d['razao'] !== '') $lei['RAZAO_INCLUSAO'] = $d['razao'];
                $lei = array_filter($lei, static fn($v) => $v !== null);
                $s = $leg->prepare('CALL sp_crud_insert(?, ?)'); $s->execute(['legislacao', json_encode($lei, JSON_UNESCAPED_UNICODE)]); while ($s->nextRowset()) {} $s->closeCursor();
                $nova = (int)($selLeg('vw_lei_monitor_indice', ['CODIGO' => $codigo])[0]['CODLEGISLACAO'] ?? 0);
                if ($nova < 1) $json(['ok' => false, 'message' => P::L('A norma não foi localizada depois do cadastro.', 'The rule was not found after saving.', 'La norma no se localizó después del registro.')], 500);
                // 2. grava o PDF na pasta das normas (sem substituir); falhou → desfaz o cadastro
                $pdfMsg = '';
                try {
                    $pasta = (new GedStorageService(P::$pdo, $env, $_SESSION))->pastaLegislacao();
                    $destino = $pasta . DIRECTORY_SEPARATOR . GedStorageService::arquivoLegislacao($codigo);
                    if (is_file($destino)) $pdfMsg = ' PDF ' . basename($destino) . ' já existia na pasta das normas e foi mantido.';
                    else {
                        if (!is_dir($pasta) && !@mkdir($pasta, 0775, true)) throw new RuntimeException('pasta das normas indisponível');
                        if (!@copy((string)$pdf['saida'], $destino)) throw new RuntimeException('não foi possível gravar ' . basename($destino));
                        $pdfMsg = ' PDF gravado: ' . basename($destino) . '.';
                    }
                } catch (Throwable $e) {
                    $s = $leg->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['legislacao', json_encode(['CODLEGISLACAO' => $nova])]); while ($s->nextRowset()) {} $s->closeCursor();
                    $json(['ok' => false, 'message' => P::L('O PDF não pôde ser gravado e o cadastro foi desfeito: ', 'The PDF could not be saved and the record was undone: ', 'El PDF no pudo grabarse y el registro se deshizo: ') . $e->getMessage()], 500);
                }
                // 3. assuntos e vínculo com empresa/unidade (como no cadastro da Legislação); falhou → desfaz (o PDF novo também sai)
                try {
                    foreach ($d['assuntos'] as $as) { $s = $leg->prepare('CALL sp_crud_insert(?, ?)'); $s->execute(['legislacaoxassunto', json_encode(['CODLEGISLACAO' => $nova, 'CODASSUNTO' => $as])]); while ($s->nextRowset()) {} $s->closeCursor(); }
                    if ($d['empresa'] > 0) LegislacaoEmpresas::vincular($nova, $d['empresa'], $d['unidade']);
                } catch (Throwable $e) {
                    foreach (['legislacaoxassunto', 'legislacao'] as $tab) { $s = $leg->prepare('CALL sp_crud_delete(?, ?)'); $s->execute([$tab, json_encode(['CODLEGISLACAO' => $nova])]); while ($s->nextRowset()) {} $s->closeCursor(); }
                    if (str_starts_with($pdfMsg, ' PDF gravado') && isset($destino) && is_file($destino)) @unlink($destino);
                    $json(['ok' => false, 'message' => P::L('Assuntos/vínculo não puderam ser gravados e o cadastro foi desfeito: ', 'Subjects/link could not be saved and the record was undone: ', 'Asuntos/vínculo no pudieron grabarse y el registro se deshizo: ') . $e->getMessage()], 500);
                }
                if ($d['empresa'] > 0) $pdfMsg .= ' ' . sprintf(P::L('Vinculada a %s.', 'Linked to %s.', 'Vinculada a %s.'), $empresasMig[$d['empresa']]);
                $upd($id, ['SITUACAO' => 'CONFIRMADO', 'CODIGO_CATALOGO' => $codigo, 'RASCUNHO' => json_encode($d + ['codlegislacao' => $nova], JSON_UNESCAPED_UNICODE)] + $decisao
                    + ['OBSERVACAO' => mb_substr(trim('Incluída no catálogo: ' . $codigo . ' (CODLEGISLACAO ' . $nova . ').' . $pdfMsg . ' ' . $obs), 0, 1000)]);
                $audit('CONFIRMAR_NOVA', 'SUCESSO', $id, ['ato' => (string)$a['ATO'], 'codigo' => $codigo, 'codlegislacao' => $nova, 'pdf' => trim($pdfMsg)]);
                $json(['ok' => true, 'message' => sprintf(P::L('Norma cadastrada no catálogo com o código %s.', 'Rule added to the catalog with code %s.', 'Norma registrada en el catálogo con el código %s.'), $codigo) . $pdfMsg, 'recarregar' => true]);
            }
            $situacaoLei = null;
            if (!empty($_POST['atualizar_lei'])) $situacaoLei = ['situacao' => (string)($_POST['situacao'] ?? ''), 'devido' => (string)($_POST['devido'] ?? ''), 'data' => (string)($_POST['data'] ?? '')];
            LA::salvarAlteracao($lei, 0, (string)($_POST['data'] ?? ''), (string)($_POST['tipo_alteracao'] ?? ''), (string)($_POST['descricao'] ?? ''), $situacaoLei);
            $cod = 0; foreach (LA::alteracoes($lei) as $r) $cod = max($cod, (int)($r['codalteracao'] ?? $r['CODALTERACAO'] ?? 0));
            $upd($id, ['SITUACAO' => 'CONFIRMADO', 'CODALTERACAO' => $cod ?: null] + $decisao);
            $audit('CONFIRMAR', 'SUCESSO', $id, ['lei' => (string)$a['LEI_CITADA'], 'ato' => (string)$a['ATO'], 'tipo' => (string)($_POST['tipo_alteracao'] ?? ''), 'codalteracao' => $cod, 'situacao_lei' => $situacaoLei]);
            $json(['ok' => true, 'message' => P::L('Alteração gravada na lei. A reavaliação das empresas que usam esta lei é criada pelo serviço.', 'Change saved on the law. The review for the companies using this law is created by the service.', 'Modificación grabada en la ley. La reevaluación de las empresas que usan esta ley la crea el servicio.'), 'recarregar' => true]);
        }
        $json(['ok' => false, 'message' => P::L('Ação inválida.', 'Invalid action.', 'Acción inválida.')], 400);
    } catch (InvalidArgumentException $e) {
        $json(['ok' => false, 'message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('manutencaolegal_lei_monitor_pendencias: ' . $e->getMessage());
        $json(['ok' => false, 'message' => P::L('Não foi possível concluir: ', 'Could not complete: ', 'No se pudo concluir: ') . mb_substr($e->getMessage(), 0, 300)], 500);
    }
}

$lista = $instalada ? $selLeg('vw_lei_monitor_achado') : [];
usort($lista, static fn($x, $y) => [(string)$y['DATA_PUBLICACAO'], (int)$y['CODACHADO']] <=> [(string)$x['DATA_PUBLICACAO'], (int)$x['CODACHADO']]);
$ultima = $instalada ? $selLeg('vw_lei_monitor_execucao') : [];
usort($ultima, static fn($x, $y) => strcmp((string)$y['EXECUTADO_EM'], (string)$x['EXECUTADO_EM']));
$ultima = $ultima[0] ?? null;
session_write_close();
$fmt = static fn(?string $d, bool $h = false): string => $d && ($t = strtotime($d)) ? date((P::$idioma === 'en' ? 'm/d/Y' : 'd/m/Y') . ($h ? ' H:i' : ''), $t) : '';
P::cabecalho(P::L('Acompanhamento das leis', 'Law monitoring', 'Seguimiento de leyes'), 'bi-bell', 'manutencaolegal_lei_monitor_pendencias',
    '.lp-form .form-label{margin-bottom:0;font-size:12px}.lp-form .form-control,.lp-form .form-select{font-size:12px}.lp-trecho{white-space:pre-wrap;background:#f6f7f4;border:1px solid #e1e1d8;border-radius:6px;padding:8px;font-size:12px;max-height:220px;overflow:auto}');
?>
<p class="ps-ajuda small mb-2"><?= P::e(P::L('O serviço diário lê o Diário Oficial da União e lista aqui o que pode ter mudado nas leis do catálogo (alteração, revogação, regulamentação) e as normas novas dos temas acompanhados. Abra cada item, confira o trecho e o link do DOU e confirme (grava a alteração na lei e dispara a reavaliação das empresas) ou descarte.', 'The daily service reads the Federal Official Gazette and lists here what may have changed in the catalog laws (amendment, repeal, regulation) and new rules on the monitored topics. Open each item, check the excerpt and the DOU link and confirm (saves the change on the law and triggers the companies review) or discard.', 'El servicio diario lee el Diario Oficial de la Unión y lista aquí lo que puede haber cambiado en las leyes del catálogo (modificación, derogación, reglamentación) y las normas nuevas de los temas seguidos. Abra cada ítem, verifique el fragmento y el enlace del DOU y confirme (graba la modificación en la ley y dispara la reevaluación de las empresas) o descarte.')) ?>
<?php if ($ultima): ?><br><b><?= P::e(P::L('Última leitura', 'Last reading', 'Última lectura')) ?>:</b> <?= P::e($fmt((string)$ultima['EXECUTADO_EM'], true) . ' · ' . $ultima['SITUACAO'] . ($ultima['MENSAGEM'] ? ' · ' . $ultima['MENSAGEM'] : '')) ?><?php endif; ?></p>
<?php if (!$instalada): ?><div class="alert alert-warning py-2"><?= P::e(P::L('Falta aplicar a migração 481.', 'Migration 481 is not applied yet.', 'Falta aplicar la migración 481.')) ?></div><?php endif; ?>
<div id="lpMsg" role="status"></div>
<div class="modal fade" id="lpModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form id="lpForm" class="modal-content lp-form" autocomplete="off">
  <div class="modal-header py-2"><h5 class="modal-title"><i class="bi bi-bell me-1"></i><span id="lpTitulo"></span> <span class="badge" id="lpTipo"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= P::e(P::L('Fechar', 'Close', 'Cerrar')) ?>"></button></div>
  <div class="modal-body">
    <input type="hidden" name="id" value="0"><input type="hidden" name="pdf_id" value="">
    <div id="lpModalMsg" role="status"></div>
    <ul class="nav nav-tabs mb-2" id="lpAbas" role="tablist">
      <li class="nav-item"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#lpAba1"><i class="bi bi-card-text me-1"></i><?= P::e(P::L('Dados básicos', 'Basic data', 'Datos básicos')) ?></button></li>
      <li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#lpAba2"><i class="bi bi-list-check me-1"></i><?= P::e(P::L('Padrão', 'Standard', 'Padrón')) ?></button></li>
      <li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#lpAba3"><i class="bi bi-file-earmark-pdf me-1"></i><?= P::e(P::L('Texto e PDF', 'Text and PDF', 'Texto y PDF')) ?></button></li>
    </ul>
    <div class="tab-content"><div class="tab-pane fade show active" id="lpAba1">
    <div class="row g-2 small mb-2">
      <div class="col-md-6"><b><?= P::e(P::L('Ato publicado', 'Published act', 'Acto publicado')) ?>:</b> <span id="lpAto"></span></div>
      <div class="col-md-6"><b><?= P::e(P::L('Órgão', 'Agency', 'Órgano')) ?>:</b> <span id="lpOrgao"></span></div>
      <div class="col-md-6"><b><?= P::e(P::L('Lei do catálogo', 'Catalog law', 'Ley del catálogo')) ?>:</b> <span id="lpLei"></span></div>
      <div class="col-md-6"><b><?= P::e(P::L('Publicado em', 'Published on', 'Publicado el')) ?>:</b> <span id="lpData"></span> · <a id="lpUrl" href="#" data-popup-url="<?= P::e(P::L('Diário Oficial da União', 'Federal Official Gazette', 'Diario Oficial de la Unión')) ?>"><?= P::e(P::L('abrir no DOU', 'open in DOU', 'abrir en el DOU')) ?> <i class="bi bi-box-arrow-up-right"></i></a></div>
      <div class="col-12"><b><?= P::e(P::L('Ementa', 'Summary', 'Ementa')) ?>:</b> <span id="lpEmenta"></span></div>
      <div class="col-12"><b><?= P::e(P::L('Trecho', 'Excerpt', 'Fragmento')) ?>:</b><div class="lp-trecho" id="lpTrecho"></div></div>
      <div class="col-12 text-muted" id="lpInfo"></div>
    </div>
    <div id="lpJa" class="alert py-2 small" hidden></div>
    <div id="lpNova" class="row g-2 border-top pt-2">
      <div class="col-md-2"><label class="form-label"><?= P::e($C('codigo')) ?> *</label><input class="form-control form-control-sm text-uppercase" name="codigo_catalogo" maxlength="20" placeholder="LB0444B" data-sem-memoria></div>
      <div class="col-md-4"><label class="form-label"><?= P::e($C('ambito')) ?></label><select class="form-select form-select-sm" name="codambito"><?= P::opcoes($ambitosCat, '', ' ') ?></select></div>
      <div class="col-md-4"><label class="form-label"><?= P::e($C('tipo')) ?></label><select class="form-select form-select-sm" name="codtipo"><?= P::opcoes($tiposCat, '', ' ') ?></select></div>
      <div class="col-md-1"><label class="form-label"><?= P::e($C('numero')) ?></label><input class="form-control form-control-sm" name="nr" maxlength="30" data-sem-memoria></div>
      <div class="col-md-1"><label class="form-label"><?= P::e($C('ano')) ?></label><input class="form-control form-control-sm" name="ano" maxlength="4" data-sem-memoria></div>
      <div class="col-md-6"><label class="form-label"><?= P::e($C('artigos')) ?></label><input class="form-control form-control-sm" name="artigos" maxlength="2000" data-sem-memoria></div>
      <?php foreach ($AREAS as $k => $r): ?><div class="col-md-1 col-6"><label class="form-label"><?= P::e($r) ?></label><select class="form-select form-select-sm" name="area_<?= $k ?>"><?= P::opcoes(['Sim' => P::L('Sim', 'Yes', 'Sí'), 'Não' => P::L('Não', 'No', 'No')], 'Não') ?></select></div><?php endforeach; ?>
      <div class="col-md-2"><label class="form-label"><?= P::e($C('data_atualizacao')) ?></label><input class="form-control form-control-sm" type="date" name="data_atualizacao"></div>
      <div class="col-md-2"><label class="form-label"><?= P::e($C('situacao')) ?></label><select class="form-select form-select-sm" name="situacao_lei"><?= P::opcoes(array_combine(LA::SITUACOES, LA::SITUACOES), 'Lei Inclusa') ?></select></div>
      <div class="col-md-2"><label class="form-label"><?= P::e($C('devido')) ?></label><select class="form-select form-select-sm" name="devido_lei"><?= P::opcoes(array_combine(LA::DEVIDOS, LA::DEVIDOS), 'Devido à Atualização') ?></select></div>
      <?php if ($temRazao): ?><div class="col-md-12"><label class="form-label"><?= P::e(P::L('Razão para inclusão', 'Reason for inclusion', 'Razón para inclusión')) ?></label><input class="form-control form-control-sm" name="razao_inclusao" maxlength="4000" data-sem-memoria></div><?php endif; ?>
      <div class="col-md-6"><label class="form-label"><?= P::e($C('assuntos')) ?> <span class="text-muted" id="lpAssCont"></span></label>
        <input class="form-control form-control-sm mb-1" id="lpAssBusca" placeholder="<?= P::e(P::L('Filtrar assuntos…', 'Filter subjects…', 'Filtrar asuntos…')) ?>" data-sem-memoria>
        <div id="lpAssuntos" class="border rounded p-1" style="max-height:160px;overflow:auto;font-size:12px"><?php foreach ($assuntosCat as $k => $v): ?><label class="d-block" data-ass="<?= P::e(mb_strtolower($v)) ?>"><input type="checkbox" class="form-check-input me-1" name="assuntos[]" value="<?= (int)$k ?>"><?= P::e($v) ?></label><?php endforeach; ?></div></div>
      <div class="col-md-6"><label class="form-label"><?= P::e(P::L('Vincular a empresa e unidade (opcional, como no cadastro da Legislação)', 'Link to company and unit (optional, as in the Legislation register)', 'Vincular a empresa y unidad (opcional, como en el registro de Legislación)')) ?></label>
        <select class="form-select form-select-sm mb-1" name="vinc_empresa"><?= P::opcoes($empresasMig, '', P::L('— não vincular —', '— do not link —', '— no vincular —')) ?></select>
        <select class="form-select form-select-sm" name="vinc_unidade"><option value=""></option></select>
        <div class="small text-muted mt-1"><?= P::e(P::L('Vincular cria o requisito legal na unidade escolhida.', 'Linking creates the legal requirement in the chosen unit.', 'Vincular crea el requisito legal en la unidad elegida.')) ?></div></div>
      <div class="col-12 small text-muted"><?= P::e(P::L('Ex.: LB0444B é o código da Lei 10.406/2002. A sugestão usa o prefixo do tema e o próximo número livre; o código não pode existir no catálogo.', 'E.g. LB0444B is the code of Law 10.406/2002. The suggestion uses the topic prefix and the next free number; the code cannot exist in the catalog.', 'Ej.: LB0444B es el código de la Ley 10.406/2002. La sugerencia usa el prefijo del tema y el próximo número libre; el código no puede existir en el catálogo.')) ?></div>
    </div>
    <div id="lpAlteracao" class="row g-2 border-top pt-2">
      <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Data da alteração', 'Change date', 'Fecha de la modificación')) ?></label><input class="form-control form-control-sm" type="date" name="data"></div>
      <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Tipo de alteração', 'Change type', 'Tipo de modificación')) ?></label><select class="form-select form-select-sm" name="tipo_alteracao"><?= P::opcoes(array_combine($tiposAlt, $tiposAlt) ?: [], '', ' ') ?></select></div>
      <div class="col-md-7"><label class="form-label"><?= P::e(P::L('Descrição (vai para as alterações da lei)', 'Description (goes to the law changes)', 'Descripción (va a las modificaciones de la ley)')) ?></label><textarea class="form-control form-control-sm" name="descricao" rows="3" maxlength="5000"></textarea></div>
      <div class="col-md-3 small d-flex align-items-end"><label><input type="checkbox" class="form-check-input me-1" name="atualizar_lei" value="1"><?= P::e(P::L('Atualizar a situação da lei', 'Update the law status', 'Actualizar la situación de la ley')) ?></label></div>
      <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Situação', 'Status', 'Situación')) ?></label><select class="form-select form-select-sm" name="situacao"><?= P::opcoes(array_combine(LA::SITUACOES, LA::SITUACOES), 'Lei Alterada') ?></select></div>
      <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Devido', 'Due to', 'Debido')) ?></label><select class="form-select form-select-sm" name="devido"><?= P::opcoes(array_combine(LA::DEVIDOS, LA::DEVIDOS), 'Devido à Atualização') ?></select></div>
    </div>
    <div class="mt-2"><label class="form-label"><?= P::e(P::L('Observação', 'Note', 'Observación')) ?></label><input class="form-control form-control-sm" name="observacao" maxlength="1000" data-sem-memoria></div>
    </div>
    <div class="tab-pane fade" id="lpAba2">
      <label class="form-label"><?= P::e(P::L('Padrão da norma (o que a empresa precisa atender; vai para o campo Padrão do catálogo)', 'Rule standard (what the company must meet; goes to the catalog Standard field)', 'Padrón de la norma (lo que la empresa debe cumplir; va al campo Padrón del catálogo)')) ?></label>
      <textarea class="form-control form-control-sm" name="padrao" rows="16" maxlength="60000"></textarea>
    </div>
    <div class="tab-pane fade" id="lpAba3">
      <div class="d-flex align-items-center gap-2 mb-1 small"><span><?= P::e(P::L('Texto da norma, como publicado pelo órgão (edite para corrigir, comparando com o original):', 'Rule text as published by the agency (edit to fix it, comparing with the original):', 'Texto de la norma como lo publicó el órgano (edite para corregir, comparando con el original):')) ?></span>
        <a id="lpUrl2" href="#" data-popup-url="<?= P::e(P::L('Diário Oficial da União', 'Federal Official Gazette', 'Diario Oficial de la Unión')) ?>"><?= P::e(P::L('abrir o original no órgão', 'open the original at the agency', 'abrir el original en el órgano')) ?> <i class="bi bi-box-arrow-up-right"></i></a>
        <span class="ms-auto"><button class="btn btn-sm btn-outline-secondary" type="button" data-lp-fmt="bold" title="B"><i class="bi bi-type-bold"></i></button>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-lp-fmt="italic" title="I"><i class="bi bi-type-italic"></i></button>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-lp-fmt="removeFormat" title="Limpar"><i class="bi bi-eraser"></i></button></span></div>
      <div id="lpTexto" class="form-control" contenteditable="true" style="min-height:260px;max-height:42vh;overflow:auto;font-size:12px;background:#fff"></div>
      <div class="d-flex align-items-center gap-2 mt-2"><button class="btn btn-sm btn-outline-primary" type="button" data-lp-pdf><i class="bi bi-file-earmark-pdf me-1"></i><?= P::e(P::L('Gerar PDF do texto', 'Generate PDF from the text', 'Generar PDF del texto')) ?></button><span class="small text-muted" id="lpPdfSit"></span></div>
      <iframe id="lpPdf" title="PDF" style="width:100%;height:46vh;border:1px solid #e1e1d8;border-radius:6px;margin-top:6px" hidden></iframe>
    </div></div>
  </div>
  <div class="modal-footer py-2">
    <button class="btn btn-sm btn-outline-danger me-auto" type="button" data-lp-acao="descartar"><i class="bi bi-x-lg me-1"></i><?= P::e(P::L('Descartar', 'Discard', 'Descartar')) ?></button>
    <button class="btn btn-sm btn-outline-success" type="button" data-lp-acao="ja_cadastrada"><i class="bi bi-check2-all me-1"></i><?= P::e(P::L('Marcar como já cadastrada', 'Mark as already registered', 'Marcar como ya registrada')) ?></button>
    <button class="btn btn-sm btn-outline-secondary" type="button" data-lp-acao="reabrir"><i class="bi bi-arrow-counterclockwise me-1"></i><?= P::e(P::L('Reabrir', 'Reopen', 'Reabrir')) ?></button>
    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal"><?= P::e(P::L('Fechar', 'Close', 'Cerrar')) ?></button>
    <button class="btn btn-sm btn-outline-primary" type="button" data-lp-acao="salvar_rascunho"><i class="bi bi-save me-1"></i><?= P::e(P::L('Salvar rascunho', 'Save draft', 'Guardar borrador')) ?></button>
    <button class="btn btn-sm btn-success" type="button" data-lp-acao="confirmar"><i class="bi bi-check2 me-1"></i><span id="lpConfirmarTxt"></span></button>
  </div></form></div></div>
<?php
$rows = []; $mapa = []; $nJa = 0;
$JA = ['CADASTRADA' => P::L('Já cadastrada', 'Already registered', 'Ya registrada'), 'POSSIVEL' => P::L('Possivelmente', 'Possibly', 'Posiblemente')];
// 10/12: ícones de Padrão e de Texto da lei ao lado do código do catálogo, cada um abre o seu popup
$celLei = static function (array $x, int $id): string {
    $cod = (int)($x['CODLEGISLACAO'] ?? 0) > 0 ? (string)(preg_split('/\s+/', trim((string)$x['LEI_CITADA']))[0] ?? '') : (string)($x['CODIGO_CATALOGO'] ?? '');
    $txt = (string)($x['LEI_CITADA'] ?: $x['TEMAS']);
    if ($cod === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $cod)) return P::e($txt);
    $resto = (int)($x['CODLEGISLACAO'] ?? 0) > 0 ? trim(mb_substr($txt, mb_strlen($cod))) : $txt;
    return '<span class="text-nowrap">'
        . '<button type="button" class="btn btn-link btn-sm p-0 me-1 align-baseline" data-lp-padrao="' . $id . '" data-lp-codigo="' . P::e($cod) . '" title="' . P::e(P::L('Padrão da lei', 'Law standard', 'Estándar de la ley')) . '"><i class="bi bi-card-text"></i></button>'
        . '<button type="button" class="btn btn-link btn-sm p-0 me-1 align-baseline" data-lp-leipdf="' . P::e($cod) . '" title="' . P::e(P::L('Texto da lei (íntegra)', 'Law text (full)', 'Texto de la ley (íntegro)')) . '"><i class="bi bi-file-earmark-pdf"></i></button> ' . P::e($cod) . '</span> '
        . ($resto !== '' && $resto !== $cod ? P::e($resto) : '');
};
$simNao = static fn(bool $sim, bool $possivel): string => $sim ? '<span class="badge text-bg-success">' . P::e(P::L('Sim', 'Yes', 'Sí')) . '</span>'
    : '<span class="badge text-bg-light border">' . P::e(P::L('Não', 'No', 'No')) . '</span>' . ($possivel ? ' <i class="bi bi-exclamation-triangle text-warning" title="' . P::e(P::L('Há registro semelhante; confira ao abrir.', 'There is a similar record; check when opening.', 'Hay un registro similar; verifique al abrir.')) . '"></i>' : '');
foreach ($lista as $x) {
    $id = (int)$x['CODACHADO']; $tp = (string)$x['TIPO']; $sit = (string)$x['SITUACAO'];
    $j = $sit === 'CONFIRMADO' ? null : $ja($x);
    // 10/12: duas perguntas separadas, sempre Sim ou Não:
    //  JA  = a lei/norma existe no GreenPortal? (alteração/revogação/citação: a lei citada é do catálogo → Sim; norma nova: o ato já está no catálogo ou foi confirmado)
    //  ALT = a alteração/revogação publicada já está registrada na lei? (só para achados de lei; norma nova = —)
    $ehLei = (int)($x['CODLEGISLACAO'] ?? 0) > 0;
    $altSim = $sit === 'CONFIRMADO' || ($j && $j['nivel'] === 'CADASTRADA');
    $jaSim = $ehLei || $altSim;
    $jaTit = $sit === 'CONFIRMADO' ? P::L('Confirmado e gravado no GreenPortal.', 'Confirmed and saved in GreenPortal.', 'Confirmado y grabado en GreenPortal.') . ' ' . (string)$x['OBSERVACAO']
        : ($j ? ($j['nivel'] === 'POSSIVEL' ? P::L('Há registro semelhante: ', 'Similar record: ', 'Hay registro similar: ') : '') . trim($j['tipo'] . ' ' . $j['data'] . ' · ' . $j['descricao']) : '');
    if ($sit === 'PENDENTE' && $j && $j['nivel'] === 'CADASTRADA') $nJa++;
    $mapa[$id] = ['id' => $id, 'tipo' => $tp, 'tipo_txt' => $TIPO[$tp] ?? $tp, 'cor' => $COR[$tp] ?? 'secondary', 'situacao' => $sit, 'lei' => (int)($x['CODLEGISLACAO'] ?? 0),
        'lei_citada' => (string)$x['LEI_CITADA'], 'ato' => (string)$x['ATO'], 'orgao' => (string)$x['ORGAO'], 'ementa' => (string)$x['EMENTA'], 'trecho' => (string)$x['TRECHO'],
        'url' => (string)$x['URL'], 'data' => substr((string)$x['DATA_PUBLICACAO'], 0, 10), 'data_txt' => $fmt((string)$x['DATA_PUBLICACAO']), 'temas' => (string)$x['TEMAS'],
        'empresas' => (int)$x['EMPRESAS'], 'unidades' => (int)$x['UNIDADES'], 'uso' => $usoTexto($uso = $usoLei((int)($x['CODLEGISLACAO'] ?? 0))),
        'codigo_catalogo' => (string)($x['CODIGO_CATALOGO'] ?? ''), 'sugestao' => ($tp === 'NOVA_NORMA' && $sit === 'PENDENTE') ? $sugerirCodigo((string)$x['TEMAS']) : '', 'observacao' => (string)$x['OBSERVACAO'],
        'ja' => $j ? ['nivel' => $j['nivel'], 'txt' => $JA[$j['nivel']], 'cod' => (int)$j['cod'], 'data' => $j['data'] ? $fmt($j['data']) : '', 'tipo' => (string)$j['tipo'], 'descricao' => (string)$j['descricao']] : null,
        'decisao' => $sit !== 'PENDENTE' ? trim(($SIT[$sit] ?? $sit) . ' · ' . $fmt((string)$x['DECIDIDO_EM'], true) . ' · ' . $x['USUARIO_DECISAO']) : ''];
    $acoes = '<button type="button" data-linha-acao="analisar" data-lp-id="' . $id . '"></button>';
    $rows[] = ['attrs' => 'data-grupo="' . P::e($sit) . '"', 'cells' => [
        'DATA' => P::celData((string)$x['DATA_PUBLICACAO'], false),
        'TIPO' => ['text' => $TIPO[$tp] ?? $tp, 'html' => '<span class="badge text-bg-' . ($COR[$tp] ?? 'secondary') . '">' . P::e($TIPO[$tp] ?? $tp) . '</span>' . greenPortalGridLocalLinha($acoes)],
        'JA' => ['text' => $jaSim ? P::L('Sim', 'Yes', 'Sí') : P::L('Não', 'No', 'No'), 'title' => $ehLei ? P::L('A lei citada já está no catálogo: ', 'The cited law is in the catalog: ', 'La ley citada ya está en el catálogo: ') . (string)$x['LEI_CITADA'] : trim($jaTit),
            'html' => $simNao($jaSim, false)],
        'ALT' => $ehLei ? ['text' => $altSim ? P::L('Sim', 'Yes', 'Sí') : P::L('Não', 'No', 'No'), 'title' => $altSim ? trim($jaTit) : ($j ? trim($jaTit) : P::L('A lei ainda não tem esta alteração registrada.', 'The law does not have this change registered yet.', 'La ley aún no tiene esta modificación registrada.')),
            'html' => $simNao($altSim, $j && $j['nivel'] === 'POSSIVEL')] : ['text' => '—', 'title' => P::L('Norma nova: não se aplica.', 'New rule: not applicable.', 'Norma nueva: no se aplica.')],
        'LEI' => ['text' => (string)($x['LEI_CITADA'] ?: $x['TEMAS']), 'title' => (string)$x['LEI_CITADA'], 'html' => $celLei($x, $id)],
        'ATO' => ['text' => (string)$x['ATO'], 'title' => (string)$x['EMENTA']],
        'ORGAO' => ['text' => (string)$x['ORGAO'], 'title' => (string)$x['ORGAO']],
        'USO' => ['text' => $mapa[$id]['uso'] !== '' ? $mapa[$id]['uso'] : ((int)($x['CODLEGISLACAO'] ?? 0) ? P::L('nenhuma', 'none', 'ninguna') : (($x['CODIGO_CATALOGO'] ?? '') !== '' ? P::L('código', 'code', 'código') . ' ' . $x['CODIGO_CATALOGO'] : '—')), 'title' => $mapa[$id]['uso']],
        'SITUACAO' => ['text' => $SIT[$sit] ?? $sit],
        'DECISAO' => ['text' => $mapa[$id]['decisao'], 'title' => (string)$x['OBSERVACAO']],
    ]];
}
if ($nJa) echo '<div class="alert alert-success py-2 small"><i class="bi bi-check2-all me-1"></i>' . P::e(sprintf(P::L('%d pendência(s) já estão cadastradas no GreenPortal (colunas "Lei no GreenPortal" e "Alteração já registrada"). Confira e use "Marcar como já cadastrada", sem gravar outra alteração.', '%d pending item(s) are already registered in GreenPortal ("Law in GreenPortal" and "Change already registered" columns). Check and use "Mark as already registered", without saving another change.', '%d pendiente(s) ya están registrados en GreenPortal (columnas "Ley en GreenPortal" y "Modificación ya registrada"). Verifique y use "Marcar como ya registrado", sin grabar otra modificación.'), $nJa)) . '</div>';
$btn = static fn(string $acao, string $icone, string $cor, string $tit) => '<button type="button" class="btn btn-sm btn-outline-' . $cor . ' grid-crud-button" data-grid-acao-linha="' . $acao . '" disabled title="' . P::e($tit) . '" aria-label="' . P::e($tit) . '"><i class="bi ' . $icone . '"></i></button>';
P::grid([
    'transaction' => 'LEGISLACAO_MONITOR_PENDENCIAS', 'fragment_class' => 'lp-grid', 'id' => 'leiPendGrid',
    'columns' => [
        'DATA' => ['label' => P::L('Publicação', 'Published', 'Publicación'), 'filter' => 'none', 'width' => '95px'],
        'TIPO' => ['label' => P::L('Tipo', 'Type', 'Tipo'), 'filter' => 'select', 'width' => '130px'],
        'JA' => ['label' => P::L('Lei no GreenPortal', 'Law in GreenPortal', 'Ley en GreenPortal'), 'filter' => 'select', 'width' => '120px'],
        'ALT' => ['label' => P::L('Alteração já registrada', 'Change already registered', 'Modificación ya registrada'), 'filter' => 'select', 'width' => '140px'],
        'LEI' => ['label' => P::L('Lei do catálogo / temas', 'Catalog law / topics', 'Ley del catálogo / temas')],
        'ATO' => ['label' => P::L('Ato publicado', 'Published act', 'Acto publicado')],
        'ORGAO' => ['label' => P::L('Órgão', 'Agency', 'Órgano')],
        'USO' => ['label' => P::L('Empresas / unidades', 'Companies / units', 'Empresas / unidades'), 'width' => '260px'],
        'SITUACAO' => ['label' => P::L('Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '100px'],
        'DECISAO' => ['label' => P::L('Decisão', 'Decision', 'Decisión'), 'filter' => 'none'],
    ],
    'rows' => $rows, 'default_sort' => ['DATA', 'desc'], 'buttons' => ['columns' => true], 'double_click_action' => 'analisar',
    'initial_group' => ['PENDENTE', P::L('Só pendentes', 'Pending only', 'Solo pendientes')],
    'extras' => $btn('analisar', 'bi-search', 'primary', P::L('Analisar o item selecionado', 'Review the selected item', 'Analizar el ítem seleccionado')),
    'empty' => P::L('Nenhum achado.', 'No items.', 'Ningún hallazgo.'),
]);
$T = ['aguarde' => P::L('Aguarde…', 'Please wait…', 'Espere…'), 'falha' => P::L('Falha de comunicação com o servidor.', 'Communication failure with the server.', 'Falla de comunicación con el servidor.'),
    'confirmar_lei' => P::L('Confirmar e gravar na lei', 'Confirm and save on the law', 'Confirmar y grabar en la ley'), 'confirmar_nova' => P::L('Confirmar (incluir no catálogo)', 'Confirm (add to catalog)', 'Confirmar (incluir en el catálogo)'),
    'descartar' => P::L('Descartar este achado?', 'Discard this item?', '¿Descartar este hallazgo?'), 'nova' => P::L('Norma nova — temas: ', 'New rule — topics: ', 'Norma nueva — temas: '),
    'ja_cad' => P::L('O GreenPortal JÁ TEM esta alteração cadastrada', 'GreenPortal ALREADY HAS this change registered', 'GreenPortal YA TIENE esta modificación registrada'),
    'ja_pos' => P::L('Possivelmente já cadastrada (alteração da lei com data próxima — confira)', 'Possibly already registered (law change with a close date — check)', 'Posiblemente ya registrada (modificación de la ley con fecha cercana — verifique)'),
    'ja_dup' => P::L('O GreenPortal já tem esta alteração cadastrada. Gravar outra alteração mesmo assim?', 'GreenPortal already has this change registered. Save another change anyway?', 'GreenPortal ya tiene esta modificación registrada. ¿Grabar otra igualmente?'),
    'uso_nomes' => P::L('Usada por: ', 'Used by: ', 'Usada por: '), 'codigo' => P::L('Código no catálogo: ', 'Catalog code: ', 'Código en el catálogo: '),
    'falta_codigo' => P::L('Informe o código da norma no catálogo para confirmar (ex.: LB0444B).', 'Enter the catalog code of the rule to confirm (e.g. LB0444B).', 'Informe el código de la norma en el catálogo para confirmar (ej.: LB0444B).'),
    'pdf_pedindo' => P::L('Pedindo o PDF ao serviço…', 'Requesting the PDF from the service…', 'Pidiendo el PDF al servicio…'),
    'pdf_gerando' => P::L('Gerando o PDF pelo serviço…', 'The service is generating the PDF…', 'El servicio está generando el PDF…'),
    'pdf_pronto' => P::L('PDF pronto (prévia abaixo). Ao confirmar, ele vai para a pasta das normas.', 'PDF ready (preview below). On confirm, it goes to the rules folder.', 'PDF listo (vista previa abajo). Al confirmar, va a la carpeta de normas.'),
    'pdf_erro' => P::L('Não foi possível gerar o PDF:', 'Could not generate the PDF:', 'No fue posible generar el PDF:'),
    'pdf_demora' => P::L('O serviço está demorando; confira Administração › Serviços e tente de novo.', 'The service is taking long; check Administration › Services and try again.', 'El servicio está demorando; verifique Administración › Servicios e intente de nuevo.'),
    'pdf_refazer' => P::L('O texto mudou: gere o PDF de novo antes de confirmar.', 'The text changed: generate the PDF again before confirming.', 'El texto cambió: genere el PDF de nuevo antes de confirmar.'),
    'sem_texto' => P::L('Sem texto do DOU para este ato: cole o texto do original (link acima).', 'No DOU text for this act: paste the original text (link above).', 'Sin texto del DOU para este acto: pegue el texto del original (enlace arriba).'),
    'sem_migracao' => P::L('Falta a migração 484 (texto da norma).', 'Migration 484 (rule text) is missing.', 'Falta la migración 484 (texto de la norma).'),
    'uso' => P::L('Lei usada por %e empresa(s), %u unidade(s).', 'Law used by %e company(ies), %u unit(s).', 'Ley usada por %e empresa(s), %u unidad(es).'), 'sem_uso' => P::L('Lei do catálogo sem uso nas empresas.', 'Catalog law not used by companies.', 'Ley del catálogo sin uso en las empresas.')];
?>
<script>
document.addEventListener('DOMContentLoaded', function () {

  // 10/12: links externos (DOU, sites dos órgãos) abrem no popup do portal, como as demais telas; fora do portal, nova aba
  document.addEventListener('click', function (ev) {
    var l = ev.target.closest('a[data-popup-url]'); if (!l) return;
    ev.preventDefault();
    var host = window.top || window, url = l.href, titulo = l.getAttribute('data-popup-url') || l.textContent.trim();
    if (host.GreenPortalPopups && host.jQuery) {
      var frame = host.jQuery('<iframe>', { title: titulo, style: 'width:100%;height:100%;border:0;display:block;' }).attr('src', url);
      var op = { id: 'lmPop' + Date.now(), titulo: titulo, conteudo: frame, amplo: true, redimensionavel: true };
      if (typeof host.GreenPortalPopups.transacaoIndependente === 'function') host.GreenPortalPopups.transacaoIndependente(op); else host.GreenPortalPopups.transacao(op);
    } else window.open(url, '_blank', 'noopener');
  });
  // 10/12: ícones ao lado do código da lei: Padrão (texto) e Texto da lei (PDF do catálogo), cada um no popup do portal
  function popupPortal(titulo, conteudoHost) {
    var host = window.top || window;
    var op = { id: 'lmPop' + Date.now(), titulo: titulo, conteudo: conteudoHost, amplo: true, redimensionavel: true };
    if (typeof host.GreenPortalPopups.transacaoIndependente === 'function') host.GreenPortalPopups.transacaoIndependente(op); else host.GreenPortalPopups.transacao(op);
  }
  document.addEventListener('click', function (ev) {
    var bp = ev.target.closest('[data-lp-padrao]'), bf = ev.target.closest('[data-lp-leipdf]');
    if (!bp && !bf) return;
    ev.preventDefault(); ev.stopPropagation();
    var host = window.top || window, temPopup = !!(host.GreenPortalPopups && host.jQuery);
    if (bf) {
      var cod = bf.getAttribute('data-lp-leipdf'), tit = <?= json_encode(P::L('Texto da lei', 'Law text', 'Texto de la ley')) ?> + ': ' + cod;
      var src = new URL('visualizador_pdf.php?src=' + encodeURIComponent('legislacao_pdf.php?codigo=' + encodeURIComponent(cod)) + '&nome=' + encodeURIComponent(cod), window.location.href).toString();
      if (temPopup) popupPortal(tit, host.jQuery('<iframe>', { src: src, title: tit, style: 'width:100%;height:100%;border:0;display:block;' })); else window.open(src, '_blank', 'noopener');
      return;
    }
    var d = new FormData(); d.append('csrf', csrf); d.append('acao', 'padrao'); d.append('id', bp.getAttribute('data-lp-padrao'));
    fetch(window.location.pathname, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      var tit = <?= json_encode(P::L('Padrão da lei', 'Law standard', 'Estándar de la ley')) ?> + ': ' + (j.codigo || bp.getAttribute('data-lp-codigo'));
      var txt = j.ok ? (j.padrao || <?= json_encode(P::L('(lei sem Padrão cadastrado)', '(law without a registered standard)', '(ley sin estándar registrado)')) ?>) : (j.message || T.falha);
      if (!temPopup) { alertBox(txt); return; }
      var div = host.jQuery('<div>', { style: 'white-space:pre-wrap;padding:16px;overflow:auto;height:100%;font-size:13px;line-height:1.5' }).text(txt);
      popupPortal(tit, div);
    }).catch(function () { if (msg) msg.textContent = T.falha; });
  }, true);
  function alertBox(t) { if (msg) { msg.textContent = t; msg.hidden = false; } }
  var A = <?= json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, T = <?= json_encode($T, JSON_UNESCAPED_UNICODE) ?>, csrf = <?= json_encode($csrf) ?>;
  var form = document.getElementById('lpForm'), modalEl = document.getElementById('lpModal'), msg = document.getElementById('lpMsg'), mmsg = document.getElementById('lpModalMsg');
  var MAPA_TIPO = { ALTERACAO: /alter/i, REVOGACAO: /revog/i, REGULAMENTACAO: /regulam/i, CITACAO: /alter/i };
  var SIT_PADRAO = { ALTERACAO: 'Lei Alterada', REGULAMENTACAO: 'Lei Alterada', CITACAO: 'Lei Alterada', REVOGACAO: 'Lei Revogada' };
  function $(id) { return document.getElementById(id); }
  function aberto() { return modalEl.classList.contains('show'); }
  function aviso(t, ok) { var el = aberto() ? mmsg : msg; el.className = 'alert py-2 ' + (ok === null ? 'alert-secondary' : ok ? 'alert-success' : 'alert-danger'); el.textContent = t; el.scrollIntoView({ block: 'nearest' }); }
  function dados(acao) { var d = new FormData(form); d.append('csrf', csrf); d.append('acao', acao); d.append('texto', $('lpTexto').innerHTML); return d; }
  function enviar(acao) {
    var d = dados(acao);
    aviso(T.aguarde, null);
    fetch(window.location.pathname, { method: 'POST', body: d, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: T.falha }; }); })
      .then(function (j) { aviso(j.message || '', !!j.ok); if (j.ok && j.recarregar) setTimeout(function () { window.location.reload(); }, 1200); })
      .catch(function () { aviso(T.falha, false); });
  }
  // Texto e PDF (norma nova): PDF pelo serviço (fila pdf_html): pede, acompanha e mostra a prévia
  function gerarPdf() {
    var sit = $('lpPdfSit'), fr = $('lpPdf');
    form.elements.pdf_id.value = ''; sit.textContent = T.pdf_pedindo; fr.hidden = true;
    fetch(window.location.pathname, { method: 'POST', body: dados('gerar_pdf'), credentials: 'same-origin', headers: { 'X-Fila': '1', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: T.falha }; }); })
      .then(function (j) {
        if (!j.ok || !j.fila) { sit.textContent = j.message || T.falha; return; }
        var tentativas = 0;
        (function ver() {
          fetch(j.estado, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (e) {
            if (e.pronto) { form.elements.pdf_id.value = j.id; sit.textContent = T.pdf_pronto; fr.src = j.pronto; fr.hidden = false; return; }
            if (e.status === 'ERRO') { sit.textContent = T.pdf_erro + ' ' + (e.erro || ''); return; }
            sit.textContent = T.pdf_gerando + (e.na_frente ? ' (' + e.na_frente + ')' : '');
            if (++tentativas < 150) setTimeout(ver, 2000); else sit.textContent = T.pdf_demora;
          }).catch(function () { setTimeout(ver, 3000); });
        }());
      }).catch(function () { sit.textContent = T.falha; });
  }
  $('lpTexto').addEventListener('input', function () { if (form.elements.pdf_id.value) { form.elements.pdf_id.value = ''; $('lpPdfSit').textContent = T.pdf_refazer; } });
  form.addEventListener('click', function (ev) {
    var f = ev.target.closest('[data-lp-fmt]'); if (f) { ev.preventDefault(); $('lpTexto').focus(); document.execCommand(f.getAttribute('data-lp-fmt'), false, null); return; }
    if (ev.target.closest('[data-lp-pdf]')) { ev.preventDefault(); gerarPdf(); }
  });
  function preencherNova(a) {
    $('lpTexto').innerHTML = ''; $('lpPdf').hidden = true; $('lpPdf').removeAttribute('src'); $('lpPdfSit').textContent = '';
    var d = new FormData(); d.append('csrf', csrf); d.append('acao', 'detalhe'); d.append('id', a.id);
    fetch(window.location.pathname, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) return;
      var r = j.rascunho, sg = j.sugestao || {};
      form.elements.codigo_catalogo.value = (r && r.codigo) || a.sugestao || '';
      form.elements.codtipo.value = String((r && r.codtipo) || sg.codtipo || '');
      form.elements.nr.value = (r && r.nr) || sg.nr || '';
      form.elements.ano.value = (r && r.ano) || sg.ano || '';
      form.elements.codambito.value = String((r && r.codambito) || sg.codambito || '');
      ['MEIO_AMBIENTE', 'SEGURANCA', 'QUALIDADE', 'RESPOSABILIDADE'].forEach(function (k) { form.elements['area_' + k].value = (r && r.areas && r.areas[k]) || 'Não'; });
      form.elements.padrao.value = (r && r.padrao) || a.ementa || '';
      form.elements.artigos.value = (r && r.artigos) || '';
      form.elements.data_atualizacao.value = (r && r.data_atualizacao) || new Date().toISOString().slice(0, 10);
      form.elements.situacao_lei.value = (r && r.situacao) || 'Lei Inclusa';
      form.elements.devido_lei.value = (r && r.devido) || 'Devido à Atualização';
      if (form.elements.razao_inclusao) form.elements.razao_inclusao.value = (r && r.razao) || '';
      var marc = (r && r.assuntos) || [];
      form.querySelectorAll('#lpAssuntos input').forEach(function (c) { c.checked = marc.indexOf(parseInt(c.value, 10)) >= 0; });
      contarAss();
      form.elements.vinc_empresa.value = r && r.empresa ? String(r.empresa) : '';
      carregarUnidades(r && r.unidade ? r.unidade : 0);
      $('lpTexto').innerHTML = (r && r.texto) || j.texto || '';
      if (!$('lpTexto').innerHTML) $('lpPdfSit').textContent = j.tem_coluna ? T.sem_texto : T.sem_migracao;
    });
  }
  function contarAss() { var n = form.querySelectorAll('#lpAssuntos input:checked').length; $('lpAssCont').textContent = n ? '(' + n + ')' : ''; }
  $('lpAssuntos').addEventListener('change', contarAss);
  $('lpAssBusca').addEventListener('input', function () { var q = this.value.trim().toLowerCase(); form.querySelectorAll('#lpAssuntos [data-ass]').forEach(function (l) { l.hidden = q !== '' && l.getAttribute('data-ass').indexOf(q) < 0 && !l.querySelector('input').checked; }); });
  function carregarUnidades(sel) {
    var u = form.elements.vinc_unidade, e = form.elements.vinc_empresa.value; u.innerHTML = '<option value=""></option>';
    if (!e) return;
    var d = new FormData(); d.append('csrf', csrf); d.append('acao', 'unidades'); d.append('id', form.elements.id.value); d.append('empresa', e);
    fetch(window.location.pathname, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      (j.unidades || []).forEach(function (x) { var o = document.createElement('option'); o.value = x.id; o.textContent = x.nome; if (String(x.id) === String(sel)) o.selected = true; u.appendChild(o); });
    });
  }
  form.elements.vinc_empresa.addEventListener('change', function () { carregarUnidades(0); });
  var atual = null;
  function abrir(a) {
    form.reset(); mmsg.className = ''; mmsg.textContent = ''; form.elements.pdf_id.value = '';
    form.elements.id.value = a.id;
    $('lpTitulo').textContent = a.lei_citada || (T.nova + (a.temas || ''));
    $('lpTipo').className = 'badge text-bg-' + a.cor; $('lpTipo').textContent = a.tipo_txt;
    $('lpAto').textContent = a.ato; $('lpOrgao').textContent = a.orgao; $('lpLei').textContent = a.lei_citada || '—';
    $('lpData').textContent = a.data_txt; $('lpEmenta').textContent = a.ementa || '—'; $('lpTrecho').textContent = a.trecho;
    $('lpUrl').hidden = !a.url; if (a.url) $('lpUrl').href = a.url;
    $('lpUrl2').hidden = !a.url; if (a.url) $('lpUrl2').href = a.url;
    $('lpInfo').textContent = (a.lei ? (a.uso ? T.uso_nomes + a.uso : T.sem_uso) : (a.codigo_catalogo ? T.codigo + a.codigo_catalogo : '')) + (a.decisao ? ' · ' + a.decisao : '');
    var pend = a.situacao === 'PENDENTE', comLei = a.lei > 0;
    var nova = pend && !comLei;
    $('lpNova').hidden = !nova;
    $('lpAbas').hidden = !nova;
    bootstrap.Tab.getOrCreateInstance(document.querySelector('#lpAbas [data-bs-target="#lpAba1"]')).show();
    form.querySelector('[data-lp-acao="salvar_rascunho"]').hidden = !nova;
    if (nova) preencherNova(a);
    $('lpAlteracao').hidden = !(pend && comLei);
    if (pend && comLei) {
      form.elements.data.value = a.data;
      var sel = form.elements.tipo_alteracao, re = MAPA_TIPO[a.tipo];
      for (var i = 0; i < sel.options.length; i++) if (re && re.test(sel.options[i].text)) { sel.selectedIndex = i; break; }
      form.elements.descricao.value = (a.ato ? a.ato + ' — ' : '') + (a.trecho || a.ementa || '').slice(0, 1500);
      form.elements.situacao.value = SIT_PADRAO[a.tipo] || 'Lei Alterada';
      form.elements.atualizar_lei.checked = a.tipo === 'REVOGACAO';
    }
    form.elements.observacao.value = a.observacao || '';
    var ja = $('lpJa');
    ja.hidden = !(pend && a.ja);
    if (pend && a.ja) {
      ja.className = 'alert py-2 small ' + (a.ja.nivel === 'CADASTRADA' ? 'alert-success' : 'alert-warning');
      ja.textContent = (a.ja.nivel === 'CADASTRADA' ? T.ja_cad : T.ja_pos) + ': ' + [a.ja.cod ? '#' + a.ja.cod : '', a.ja.data, a.ja.tipo, a.ja.descricao].filter(Boolean).join(' · ');
    }
    form.querySelector('[data-lp-acao="ja_cadastrada"]').hidden = !(pend && a.ja);
    atual = a;
    form.querySelector('[data-lp-acao="confirmar"]').hidden = !pend;
    form.querySelector('[data-lp-acao="descartar"]').hidden = !pend;
    form.querySelector('[data-lp-acao="reabrir"]').hidden = a.situacao !== 'DESCARTADO';
    $('lpConfirmarTxt').textContent = comLei ? T.confirmar_lei : T.confirmar_nova;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-linha-acao="analisar"][data-lp-id]');
    if (b) { var a = A[b.getAttribute('data-lp-id')]; if (a) abrir(a); return; }
    var x = ev.target.closest('[data-lp-acao]'); if (!x) return;
    var acao = x.getAttribute('data-lp-acao');
    if (acao === 'descartar') return window.GPDialogo.confirmar(T.descartar, function () { enviar('descartar'); });
    if (acao === 'confirmar' && atual && !atual.lei && !form.elements.codigo_catalogo.value.trim()) { aviso(T.falta_codigo, false); form.elements.codigo_catalogo.focus(); return; }
    if (acao === 'confirmar' && atual && atual.ja && atual.ja.nivel === 'CADASTRADA' && atual.lei) return window.GPDialogo.confirmar(T.ja_dup, function () { enviar('confirmar'); });
    enviar(acao);
  });
});
</script>
<?php P::rodape(); ?>
