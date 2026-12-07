<?php
declare(strict_types=1);

/*
 * Administração › Regras de e-mail (migração 428.1, 28/11/2026). Menu ADMINISTRACAO_EMAILS_REGRAS.
 * Catálogo único dos avisos por e-mail (classes/EmailsRegras.php): lembretes de NC (339), regras migradas do legado
 * (politicaemails de cada empresa, com a frequência corrigida) e regras novas.
 *  - Aba Regras: grid por módulo; Novo, Editar (duplo clique), Ligar / Desligar, Prévia (quem receberia hoje, sem enviar nada) e
 *    Excluir (só regras novas). No editar: quando avisar, repetição, superior, para quem (destinatário do próprio registro, lista ou
 *    grupo do registro e destinatários extras: usuários, grupos e listas) e, nas regras do legado, o original (antes) e o que mudou.
 *    Regras iguais (mesmo evento, dias e destinatários) ficam marcadas: o resumo diário junta o mesmo item da mesma pessoa, mas o
 *    melhor é deixar uma só ligada.
 *  - Aba Eventos: o catálogo, com o destinatário padrão e se o evento está disponível nesta empresa.
 *  - Aba Histórico: inclusões, alterações, ligar / desligar e exclusões (antes / depois).
 * Leitura por views (vw_email_regras, vw_email_eventos, vw_email_regra_destinos, vw_email_regras_historico); gravação pela
 * api/email_regras.php (procedures sp_email_regra_*). O envio (resumo diário por pessoa) vem no motor; até lá nada é enviado.
 */

require_once dirname(__DIR__) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__) . '/classes/NaoConformidadeAdministracao.php';
require_once dirname(__DIR__) . '/classes/EmailsRegras.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
require_once dirname(__DIR__) . '/components/toolbar_grupos.php';

$pdo = TransactionSecurity::connect(EmailsRegras::MENU);
$perm = PermissaoTransacao::obter(EmailsRegras::MENU);
$podeEditar = !empty($perm['pode_editar']); $podeIncluir = !empty($perm['pode_incluir']); $podeExcluir = !empty($perm['pode_excluir']);
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$T = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('emails.regras.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$A = NaoConformidadeAdministracao::class;
$idioma = IdiomaService::idioma();
$li = $idioma === 'en' ? 1 : ($idioma === 'es' ? 2 : 0);
$aba = in_array($_GET['aba'] ?? '', ['regras', 'eventos', 'historico'], true) ? (string)$_GET['aba'] : 'regras';

$erro = ''; $ultimaExec = null;
// 428.6: regras personalizadas (só o ADMINISTRADOR cria e altera) e o catálogo de fontes de dados
$admin = strtoupper(trim((string)($_SESSION['usuario']['codigo_perfil'] ?? ''))) === 'ADMINISTRADOR';
$fontes = []; $camposDisp = [];
$regras = []; $eventos = []; $destinos = []; $hist = []; $tiposNc = [];
try {
    $regras = $A::ler($pdo, 'vw_email_regras', [], 5000);
    foreach ($A::ler($pdo, 'vw_email_eventos') as $ev) $eventos[(string)$ev['codigo']] = $ev;
    foreach ($A::ler($pdo, 'vw_email_regra_destinos', [], 20000) as $x) $destinos[(int)$x['codregra']][] = $x;
    try {
        foreach ($A::ler($pdo, 'vw_email_fontes') as $f) if ((int)$f['disponivel']) $fontes[(string)$f['codigo']] = ['rotulo' => (string)$f['rotulo'], 'modulo' => (string)$f['modulo'], 'ordem' => (int)$f['ordem'], 'campos' => []];
        $cs = $A::ler($pdo, 'vw_email_fontes_campos', [], 2000); usort($cs, static fn($a, $b) => (int)$a['ordem'] <=> (int)$b['ordem']);
        foreach ($cs as $c) if (isset($fontes[(string)$c['fonte']])) $fontes[(string)$c['fonte']]['campos'][(string)$c['coluna']] = ['r' => (string)$c['rotulo'], 't' => (string)$c['tipo'], 'd' => (int)$c['detalhe']];
        uasort($fontes, static fn($a, $b) => $a['ordem'] <=> $b['ordem']);
    } catch (Throwable) { $fontes = []; }
    // 428.7: [fonte => [campo => tipo]] para os modelos (toda regra de evento abre no construtor, já com as condições equivalentes)
    foreach ($fontes as $cf => $f) foreach ($f['campos'] as $cc => $x) $camposDisp[$cf][$cc] = $x['t'];
    // 428.5: última execução do motor do resumo diário
    try { $ult = $A::ler($pdo, 'vw_email_resumo_execucoes', [], 500); usort($ult, static fn($a, $b) => (int)$b['codexecucao'] <=> (int)$a['codexecucao']); $ultimaExec = $ult[0] ?? null; } catch (Throwable) { $ultimaExec = null; }
    if ($aba === 'historico') { $hist = $A::ler($pdo, 'vw_email_regras_historico', [], 5000); usort($hist, static fn($a, $b) => (int)$b['codhistorico'] <=> (int)$a['codhistorico']); }
} catch (Throwable $ex) {
    $erro = $T('sem_428', 'As regras de e-mail ainda não estão disponíveis nesta empresa: aplique a migração 428 (scripts\\aplicar-migracao-428-emails-regras.php).',
        'E-mail rules are not available for this company yet: apply migration 428.', 'Las reglas de correo aún no están disponibles en esta empresa: aplique la migración 428.');
    error_log('[regras de e-mail] ' . $ex->getMessage());
}
try { if (class_exists('NaoConformidadeWorkflow') || is_file(dirname(__DIR__) . '/classes/NaoConformidadeWorkflow.php')) { require_once dirname(__DIR__) . '/classes/NaoConformidadeWorkflow.php';
    foreach (NaoConformidadeWorkflow::opcoes($pdo, true)['TIPONC'] ?? [] as $c => $n) $tiposNc[(int)$c] = (string)$n; } } catch (Throwable) {}

$modulos = array_map(static fn($m) => $m[$li], EmailsRegras::MODULOS);
$evNome = static function (array $ev) use ($li): string { $n = [(string)$ev['nome_pt'], (string)($ev['nome_en'] ?? ''), (string)($ev['nome_es'] ?? '')][$li]; return $n !== '' ? $n : (string)$ev['nome_pt']; };
$sim = $T('sim', 'Sim', 'Yes', 'Sí'); $nao = $T('nao', 'Não', 'No', 'No');
$origens = ['LEGADO' => $T('origem.legado', 'Legado', 'Legacy', 'Legado'), 'NC_LEMBRETE' => $T('origem.nc', 'Lembrete de NC', 'NC reminder', 'Recordatorio de NC'), 'NOVA' => $T('origem.nova', 'Nova', 'New', 'Nueva')];
$quando = static function (string $med, int $dias) use ($T): string {
    if ($med === 'LE') return $dias === 0 ? $T('q.no_dia', 'no dia', 'on the day', 'en el día') : sprintf($T('q.ate', 'até %d dia(s) antes', 'up to %d day(s) before', 'hasta %d día(s) antes'), $dias);
    return $dias <= 0 ? $T('q.ja', 'assim que acontecer', 'as soon as it happens', 'en cuanto ocurra') : sprintf($T('q.depois', '%d dia(s) ou mais', '%d day(s) or more', '%d día(s) o más'), $dias);
};
$repNomes = [0 => $T('r.uma2', 'Uma vez', 'Once', 'Una vez'), 1 => $T('r.diario', 'Diário', 'Daily', 'Diario'), 7 => $T('r.semanal', 'Semanal', 'Weekly', 'Semanal'),
    15 => $T('r.quinzenal', 'Quinzenal', 'Every 15 days', 'Quincenal'), 30 => $T('r.mensal', 'Mensal', 'Monthly', 'Mensual'), 60 => $T('r.bimestral', 'Bimestral', 'Every 2 months', 'Bimestral')];
$desativado = $T('l.desativado', 'Envio desativado', 'Sending disabled', 'Envío desactivado');
$repetir = static fn(int $d): string => $repNomes[$d] ?? sprintf($T('r.cada', 'a cada %d dia(s)', 'every %d day(s)', 'cada %d día(s)'), $d);
$tipoDest = ['USUARIO' => $T('d.usuario', 'Usuário', 'User', 'Usuario'), 'GRUPO' => $T('d.grupo', 'Grupo', 'Group', 'Grupo'), 'LISTA' => $T('d.lista', 'Lista', 'List', 'Lista')];

// regras iguais: mesmo evento, dias, destinatários e tipos
$assin = [];
foreach ($regras as $r) {
    $ds = array_map(static fn($x) => $x['tipo'] . ':' . $x['codigo'], $destinos[(int)$r['codregra']] ?? []); sort($ds);
    $k = implode('|', [$r['evento'], (string)($r['definicao'] ?? ''), (int)$r['dias'], (int)$r['para_padrao'], (int)$r['para_secundario'], (int)$r['para_lista_registro'], (int)$r['para_grupo_registro'], (string)$r['tipos_nc'], implode(',', $ds)]);
    $assin[$k][] = (int)$r['codregra'];
}
$iguais = []; foreach ($assin as $l) if (count($l) > 1) foreach ($l as $c) $iguais[$c] = array_values(array_diff($l, [$c]));

// resumo legível da regra personalizada: "Licenças: Data de validade ≤ hoje + 30 dia(s) E Em protocolo = Não"
$opTxt = ['EQ' => '=', 'NE' => '≠', 'LT' => '<', 'LE' => '≤', 'GT' => '>', 'GE' => '≥', 'CONTEM' => $T('op.contem', 'contém', 'contains', 'contiene'), 'COMECA' => $T('op.comeca', 'começa com', 'starts with', 'empieza con'),
    'LISTA' => $T('op.lista', 'está em', 'is one of', 'está en'), 'NAO_LISTA' => $T('op.nao_lista', 'não está em', 'is not one of', 'no está en'), 'VAZIO' => $T('op.vazio', 'está vazio', 'is empty', 'está vacío'), 'NAO_VAZIO' => $T('op.nao_vazio', 'não está vazio', 'is not empty', 'no está vacío')];
$resumoDef = static function (?array $d) use ($fontes, $opTxt, $T): array {
    if (!$d) return ['', '', ''];
    $f = $fontes[(string)($d['fonte'] ?? '')] ?? null; $rc = static fn($c) => $f['campos'][$c]['r'] ?? $c;
    $dias = static fn(int $n): string => $n === 0 ? '' : ($n > 0 ? ' + ' : ' − ') . abs($n) . ' ' . $T('dias', 'dia(s)', 'day(s)', 'día(s)');
    $p = [];
    foreach ((array)($d['condicoes'] ?? []) as $c) {
        $v = (array)($c['valor'] ?? []); $op = (string)($c['op'] ?? '');
        $val = match (true) {
            in_array($op, ['VAZIO', 'NAO_VAZIO'], true) => '',
            in_array($op, ['LISTA', 'NAO_LISTA'], true) => ' (' . implode('; ', (array)($v['lista'] ?? [])) . ')',
            ($v['tipo'] ?? '') === 'HOJE' => ' ' . $T('hoje', 'hoje', 'today', 'hoy') . $dias((int)($v['dias'] ?? 0)),
            ($v['tipo'] ?? '') === 'CAMPO' => ' ' . $rc((string)($v['campo'] ?? '')) . $dias((int)($v['dias'] ?? 0)),
            default => ' "' . (string)($v['v'] ?? '') . '"',
        };
        $p[] = $rc((string)($c['campo'] ?? '')) . ' ' . ($opTxt[$op] ?? $op) . $val;
    }
    $para = implode('; ', array_map($rc, (array)($d['para'] ?? [])));
    return [($f['rotulo'] ?? (string)($d['fonte'] ?? '')), implode(($d['logica'] ?? 'E') === 'OU' ? ' ' . $T('ou', 'OU', 'OR', 'O') . ' ' : ' ' . $T('e', 'E', 'AND', 'Y') . ' ', $p), $para];
};
$rows = [];
foreach ($regras as $r) {
    $pers = (string)$r['evento'] === 'PERSONALIZADA';
    // 428.7: regra de evento com condições alteradas no construtor também tem definição (e roda por ela)
    $def = json_decode((string)($r['definicao'] ?? ''), true) ?: null;
    $porDef = $pers || $def !== null;
    $modelo = !$pers && $admin && $camposDisp ? EmailsFontes::modelo((string)$r['evento'], (int)$r['dias'], $camposDisp, (int)$r['para_padrao'], (int)$r['para_secundario'], (int)$r['para_lista_registro'], (int)$r['para_grupo_registro']) : null;
    $cod = (int)$r['codregra']; $ev = $eventos[(string)$r['evento']] ?? ['nome_pt' => $r['evento'], 'destinatario' => '', 'destinatario2' => '', 'medida' => 'GE', 'disponivel' => 0, 'modulo' => $r['modulo']];
    $para = [];
    if ((int)$r['para_padrao']) $para[] = (string)$ev['destinatario'];
    if ((int)$r['para_secundario'] && (string)($ev['destinatario2'] ?? '') !== '') $para[] = (string)$ev['destinatario2'];
    if ((int)$r['para_lista_registro']) $para[] = $T('p.lista', 'lista do registro', 'record list', 'lista del registro');
    if ((int)$r['para_grupo_registro']) $para[] = $T('p.grupo', 'grupo do registro', 'record group', 'grupo del registro');
    foreach ($destinos[$cod] ?? [] as $x) $para[] = $tipoDest[$x['tipo']] . ' ' . $x['nome'];
    $leg = $r['legado_json'] ? json_decode((string)$r['legado_json'], true) : null;
    $origemTxt = $origens[(string)$r['origem']] ?? (string)$r['origem'];
    if ($r['origem'] === 'LEGADO' && preg_match('/^green_(.+):(\d+)$/', (string)$r['origem_codigo'], $m)) $origemTxt .= ' #' . $m[2];
    $obs = [];
    if (!(int)$ev['disponivel']) $obs[] = $T('o.indisp', 'evento indisponível nesta empresa', 'event not available for this company', 'evento no disponible en esta empresa');
    if (isset($iguais[$cod])) $obs[] = $T('o.igual', 'igual à regra', 'same as rule', 'igual a la regla') . ' ' . implode(', ', array_map(static fn($c) => '#' . $c, $iguais[$cod]));
    $aj = trim((string)preg_replace('/;?\s*evento indisponível neste banco/u', '', (string)$r['ajuste']), '; ');
    if ($aj !== '') $obs[] = $aj;
    $obsTxt = implode('; ', $obs);
    $json = ['codigo' => $cod, 'evento' => (string)$r['evento'], 'nome' => (string)$r['nome'], 'assunto' => (string)($r['assunto'] ?? ''), 'texto' => (string)($r['texto'] ?? ''), 'ativo' => (int)$r['ativo'], 'dias' => (int)$r['dias'], 'repetir' => (int)$r['repetir_dias'],
        'escalar' => (int)$r['escalar_apos'], 'para_padrao' => (int)$r['para_padrao'], 'para_secundario' => (int)$r['para_secundario'], 'para_lista' => (int)$r['para_lista_registro'],
        'para_grupo' => (int)$r['para_grupo_registro'], 'tipos' => array_values(array_filter(explode(',', (string)$r['tipos_nc']))), 'origem' => (string)$r['origem'], 'origem_txt' => $origemTxt,
        'ajuste' => (string)$r['ajuste'], 'iguais' => $iguais[$cod] ?? [], 'disponivel' => (int)$ev['disponivel'],
        'destinos' => array_map(static fn($x) => ['tipo' => (string)$x['tipo'], 'codigo' => (int)$x['codigo'], 'nome' => (string)$x['nome'], 'existe' => (int)$x['existe']], $destinos[$cod] ?? []),
        'legado' => null, 'definicao' => $def, 'modelo' => $modelo, 'resumo_def' => ''];
    if (is_array($leg) && isset($leg['regra'])) {
        $g = $leg['regra'];
        $json['legado'] = ['descricao' => (string)($g['descricao'] ?? ''), 'repeticao' => (string)($g['repeticao'] ?? ''),
            'condicao' => trim(EmailsRegras::rotuloLegado(EmailsRegras::LEGADO_CAMPOS, (string)($g['tabela_campo_enviar'] ?? '')) . ' — ' . ($g['operador_enviar'] ?? '') . ' ' . EmailsRegras::rotuloLegado(EmailsRegras::LEGADO_COMPARACAO, (string)($g['comparacao_enviar'] ?? '')), ' —'),
            'para' => EmailsRegras::rotuloLegado(EmailsRegras::LEGADO_USUARIOS, (string)($g['enviar_para_usuario'] ?? '')), 'grupo' => trim((string)($g['enviar_para_grupo'] ?? '')), 'superior' => (int)($g['qtd_envio_superior'] ?? 0),
            'enviados' => (int)($g['qtd_enviado'] ?? 0), 'ultimo' => $A::data($g['data_ultimo_envio'] ?? '', true)];
    } elseif (is_array($leg) && isset($leg['lembrete_nc'])) {
        $g = $leg['lembrete_nc'];
        $json['legado'] = ['descricao' => (string)($g['NOME'] ?? ''), 'repeticao' => $repetir((int)($g['REPETIR_DIAS'] ?? 0)), 'condicao' => sprintf('%s · %d', (string)($g['EVENTO'] ?? ''), (int)($g['DIAS'] ?? 0)),
            'para' => '', 'grupo' => '', 'superior' => (int)($g['ESCALAR_APOS'] ?? 0), 'enviados' => (int)($g['QTD_ENVIADOS'] ?? 0), 'ultimo' => '', 'estava_ativo' => (int)($leg['estava_ativo'] ?? 0)];
    }
    // como na tela do legado (Políticas de Envio de E-mails): módulo, regras de envio, último envio e envios
    $g = is_array($leg) ? ($leg['regra'] ?? null) : null;
    $modTxt = $modulos[(string)$ev['modulo']] ?? (string)$ev['modulo'];
    if ($r['evento'] === 'SEM_EQUIVALENTE' && $g) $modTxt = EmailsRegras::txtLegado((string)($g['modulo'] ?? '')) ?: $modTxt;
    // como na tela do legado: "Regras de envio" com o rótulo do campo, "Condição" (operador + comparação), "Enviar para usuario" e "Enviar para Grupo"
    $condTxt = $g ? EmailsRegras::rotuloLegado(EmailsRegras::LEGADO_CAMPOS, (string)($g['tabela_campo_enviar'] ?? '')) : $evNome($ev);
    $condicao = $g ? trim(($g['operador_enviar'] ?? '') . ' ' . EmailsRegras::rotuloLegado(EmailsRegras::LEGADO_COMPARACAO, (string)($g['comparacao_enviar'] ?? ''))) : $quando((string)$ev['medida'], (int)$r['dias']);
    $paraUsu = $g ? EmailsRegras::rotuloLegado(EmailsRegras::LEGADO_USUARIOS, (string)($g['enviar_para_usuario'] ?? '')) : '';
    $paraGrp = $g ? trim((string)($g['enviar_para_grupo'] ?? '')) : '';
    $campoOrig = $g ? trim(($g['tabela_campo_enviar'] ?? '') . ' ' . ($g['operador_enviar'] ?? '') . ' ' . ($g['comparacao_enviar'] ?? '')) : '';
    $ultLeg = $g && !empty($g['data_ultimo_envio']) && !str_starts_with((string)$g['data_ultimo_envio'], '0000') ? (string)$g['data_ultimo_envio'] : '';
    $ult = max($ultLeg, (string)($r['ultima_execucao'] ?? ''));
    $envios = (int)($g['qtd_enviado'] ?? 0) + (int)$r['qtd_envios'];
    $noLegado = $g ? ((int)($leg['estava_ativa'] ?? 1) ? trim((string)($g['repeticao'] ?? '')) : $T('l.desativado', 'Envio desativado', 'Sending disabled', 'Envío desactivado')) : '';
    if ($porDef) {
        [$fRot, $condTxt, $paraDef] = $resumoDef($def);
        $json['resumo_def'] = ($fRot !== '' ? $fRot . ': ' : '') . $condTxt;
        if ($pers) $modTxt = $T('pers', 'Personalizada', 'Custom', 'Personalizada') . ($fRot !== '' ? ' — ' . $fRot : '');
        $condicao = ''; $paraUsu = $paraDef; $paraGrp = ''; $campoOrig = '';
        $para = array_merge($paraDef !== '' ? [$paraDef] : [], array_map(static fn($x) => $tipoDest[$x['tipo']] . ' ' . $x['nome'], $destinos[$cod] ?? []));
    }
    $podeEsta = $podeEditar && (!$pers || $admin);
    $ligada = (int)$r['ativo'] === 1;
    $acoes = greenPortalGridLocalLinha(($podeEsta ? '<button type="button" data-linha-acao="editar" data-regra-editar></button><button type="button" data-linha-acao="ligar" data-regra-ligar="' . ($ligada ? 0 : 1) . '"></button>' : '')
        . '<button type="button" data-linha-acao="previa" data-regra-previa></button>' . ($podeExcluir && $r['origem'] === 'NOVA' && (!$pers || $admin) ? '<button type="button" data-linha-acao="excluir" data-regra-excluir></button>' : ''));
    // 28/11/2026 (layout): Situação, Regra (nome + evento) e Condições numa coluna só; Observação vira o ⚠ ao lado do Nº
    $condCol = $porDef ? $condTxt : $quando((string)$ev['medida'], (int)$r['dias']);
    $sitTxt = $ligada ? $T('s.ligada', 'Ligada', 'On', 'Activa') : $T('s.desligada', 'Desligada', 'Off', 'Desactivada');
    $rows[] = ['attrs' => 'data-regra="' . $e(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '" data-grupo="' . ($ligada ? 'LIGADA' : 'DESLIGADA') . '"', 'cells' => [
        'CODREGRA' => ['text' => (string)$cod, 'sort' => str_pad((string)$cod, 6, '0', STR_PAD_LEFT), 'title' => $obsTxt !== '' ? '#' . $cod . ': ' . $obsTxt : '#' . $cod,
            'html' => $e($cod) . ($obsTxt !== '' ? ' <i class="bi bi-exclamation-triangle-fill text-warning" aria-label="' . $e($obsTxt) . '"></i>' : '') . $acoes],
        'SITUACAO' => ['text' => $sitTxt, 'sort' => $ligada ? '0' : '1', 'html' => '<span class="badge ' . ($ligada ? 'text-bg-success' : 'text-bg-light border') . '">' . $e($sitTxt) . '</span>'],
        'MODULO' => ['text' => $modTxt],
        'EVENTO' => ['text' => $evNome($ev), 'title' => $evNome($ev)],
        'NOME' => ['text' => (string)$r['nome'] . ' — ' . $evNome($ev), 'title' => (string)$r['nome'] . ' (' . $evNome($ev) . ')',
            'html' => '<span class="rg-nome">' . $e((string)$r['nome']) . '</span><span class="rg-evento">' . $e($evNome($ev)) . '</span>'],
        'QUANDO' => ['text' => $condCol, 'title' => $condCol],
        'REPETIR' => ['text' => $ligada ? $repetir((int)$r['repetir_dias']) : $desativado, 'sort' => $ligada ? str_pad((string)(int)$r['repetir_dias'], 4, '0', STR_PAD_LEFT) : 'zzz',
            'html' => $ligada ? $e($repetir((int)$r['repetir_dias'])) : '<span class="text-muted">' . $e($desativado) . '</span>'],
        'PARA' => ['text' => implode('; ', $para), 'title' => implode('; ', $para)],
        'SUPERIOR' => ['text' => (int)$r['escalar_apos'] ? sprintf($T('s.depois', 'depois de %d aviso(s)', 'after %d notice(s)', 'después de %d aviso(s)'), (int)$r['escalar_apos']) : $nao],
        'ULTIMO' => ['text' => $A::data($ult, true), 'sort' => $A::ordenacao($ult)],
        'ENVIOS' => ['text' => number_format($envios, 0, ',', '.'), 'sort' => str_pad((string)$envios, 12, '0', STR_PAD_LEFT)],
        'COND' => ['text' => $condTxt, 'title' => $campoOrig !== '' ? $condTxt . ' (' . $campoOrig . ')' : $condTxt],
        'CONDICAO' => ['text' => $condicao, 'title' => $condicao],
        'PARA_USU' => ['text' => $paraUsu, 'title' => $paraUsu . ($g ? ' (' . ($g['enviar_para_usuario'] ?? '') . ')' : '')],
        'PARA_GRP' => ['text' => $paraGrp, 'title' => $paraGrp],
        'LEGADO' => ['text' => $noLegado],
        'ORIGEM' => ['text' => $origemTxt, 'title' => (string)$r['origem_codigo']],
        'OBS' => ['text' => $obsTxt, 'title' => $obsTxt, 'html' => $obsTxt === '' ? '' : (isset($iguais[$cod]) ? '<i class="bi bi-files text-warning me-1"></i>' : '') . $e($obsTxt)],
    ]];
}
$columns = [
    'CODREGRA' => ['label' => 'Nº', 'filter' => 'none', 'width' => '64px'],
    'SITUACAO' => ['label' => $T('c.situacao', 'Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '92px'],
    'MODULO' => ['label' => $T('c.modulo', 'Módulo', 'Module', 'Módulo'), 'filter' => 'select', 'width' => '125px'],
    'NOME' => ['label' => $T('c.nome', 'Regra', 'Rule', 'Regla'), 'width' => '19%'],
    'QUANDO' => ['label' => $T('c.condicoes', 'Condições', 'Conditions', 'Condiciones'), 'width' => '22%'],
    'PARA' => ['label' => $T('c.para', 'Para', 'To', 'Para'), 'width' => '14%'],
    'REPETIR' => ['label' => $T('c.repeticao', 'Repetição', 'Repetition', 'Repetición'), 'filter' => 'select', 'width' => '120px'],
    'ULTIMO' => ['label' => $T('c.ultimo', 'Último envio', 'Last sending', 'Último envío'), 'filter' => 'none', 'width' => '118px'],
    'EVENTO' => ['label' => $T('c.evento', 'Evento', 'Event', 'Evento'), 'filter' => 'select', 'width' => '200px'],
    'SUPERIOR' => ['label' => $T('c.superior2', 'E-mail ao superior', 'E-mail to manager', 'Correo al superior'), 'filter' => 'select', 'width' => '120px'],
    'ENVIOS' => ['label' => $T('c.envios', 'Envios', 'Sendings', 'Envíos'), 'filter' => 'none', 'width' => '90px'],
    'COND' => ['label' => $T('c.cond', 'Regras de envio', 'Sending rules', 'Reglas de envío'), 'filter' => 'select', 'width' => '300px'],
    'CONDICAO' => ['label' => $T('c.condicao', 'Condição', 'Condition', 'Condición'), 'width' => '150px'],
    'PARA_USU' => ['label' => $T('c.para_usu', 'Enviar para usuário', 'Send to user', 'Enviar al usuario'), 'filter' => 'select', 'width' => '260px'],
    'PARA_GRP' => ['label' => $T('c.para_grp', 'Enviar para grupo', 'Send to group', 'Enviar al grupo'), 'filter' => 'select', 'width' => '180px'],
    'LEGADO' => ['label' => $T('c.legado', 'No legado', 'In legacy', 'En el legado'), 'filter' => 'select', 'width' => '120px'],
    'ORIGEM' => ['label' => $T('c.origem', 'Origem', 'Source', 'Origen'), 'width' => '110px'],
    'OBS' => ['label' => $T('c.obs', 'Observação', 'Note', 'Observación'), 'width' => '220px'],
];

// eventos (aba)
$rowsEv = []; $qtdPorEvento = array_count_values(array_map(static fn($r) => (string)$r['evento'], $regras));
$ligPorEvento = array_count_values(array_map(static fn($r) => (string)$r['evento'], array_filter($regras, static fn($r) => (int)$r['ativo'] === 1)));
uasort($eventos, static fn($a, $b) => (int)$a['ordem'] <=> (int)$b['ordem']);
foreach ($eventos as $cod => $ev) {
    $disp = (int)$ev['disponivel'] === 1;
    $rowsEv[] = ['cells' => [
        'MODULO' => ['text' => $modulos[(string)$ev['modulo']] ?? (string)$ev['modulo'], 'sort' => str_pad((string)(int)$ev['ordem'], 4, '0', STR_PAD_LEFT)],
        'EVENTO' => ['text' => $evNome($ev), 'title' => $cod], 'DEST' => ['text' => trim($ev['destinatario'] . ((string)($ev['destinatario2'] ?? '') !== '' ? ' / ' . $ev['destinatario2'] : ''))],
        'QUANDO' => ['text' => $quando((string)$ev['medida'], (int)$ev['dias_padrao'])], 'REPETIR' => ['text' => $repetir((int)$ev['repetir_padrao'])],
        'DISP' => ['text' => $disp ? $sim : $nao, 'html' => '<span class="badge ' . ($disp ? 'text-bg-success' : 'text-bg-light') . '">' . $e($disp ? $sim : $nao) . '</span>'],
        'REGRAS' => ['text' => (string)($qtdPorEvento[$cod] ?? 0) . ((int)($ligPorEvento[$cod] ?? 0) ? ' (' . (int)$ligPorEvento[$cod] . ' ' . $T('ligadas', 'ligada(s)', 'on', 'activa(s)') . ')' : ''), 'sort' => str_pad((string)($qtdPorEvento[$cod] ?? 0), 4, '0', STR_PAD_LEFT)],
    ]];
}
// histórico (aba)
$acoesHist = ['INCLUIDA' => $T('h.incluida', 'Incluída', 'Added', 'Incluida'), 'ALTERADA' => $T('h.alterada', 'Alterada', 'Changed', 'Modificada'), 'LIGADA' => $T('h.ligada', 'Ligada', 'Turned on', 'Activada'),
    'DESLIGADA' => $T('h.desligada', 'Desligada', 'Turned off', 'Desactivada'), 'EXCLUIDA' => $T('h.excluida', 'Excluída', 'Deleted', 'Eliminada')];
$resumo = static function (?string $j) use ($repetir, $T): string {
    if (!$j) return '';
    $x = json_decode($j, true); if (!is_array($x)) return '';
    $p = array_filter([(int)$x['para_padrao'] ? $T('h.p_padrao', 'padrão', 'default', 'estándar') : '', (int)$x['para_secundario'] ? $T('h.p_sec', 'secundário', 'secondary', 'secundario') : '',
        (int)$x['para_lista_registro'] ? $T('p.lista', 'lista do registro', 'record list', 'lista del registro') : '', (int)$x['para_grupo_registro'] ? $T('p.grupo', 'grupo do registro', 'record group', 'grupo del registro') : '']);
    return sprintf('%s · %s · %s %d · %s · %s: %s%s', (int)$x['ativo'] ? $T('c.ligada', 'Ligada', 'On', 'Activa') : $T('h.desl', 'Desligada', 'Off', 'Desactivada'), (string)$x['nome'],
        $T('h.dias', 'dias', 'days', 'días'), (int)$x['dias'], $repetir((int)$x['repetir_dias']), $T('c.para', 'Para', 'To', 'Para'), implode(', ', $p),
        !empty($x['destinos']) ? ' + ' . implode(', ', (array)$x['destinos']) : '') . ((int)$x['escalar_apos'] ? ' · ' . $T('c.superior', 'Superior', 'Manager', 'Superior') . ' ' . (int)$x['escalar_apos'] : '');
};
$rowsHist = [];
foreach ($hist as $h) $rowsHist[] = ['cells' => [
    'CRIADO_EM' => ['text' => $A::data($h['criado_em'], true), 'sort' => $A::ordenacao($h['criado_em'])], 'USUARIO' => ['text' => (string)$h['usuario']],
    'ACAO' => ['text' => $acoesHist[(string)$h['acao']] ?? (string)$h['acao']], 'REGRA' => ['text' => '#' . (int)$h['codregra'] . ' ' . (string)$h['regra'], 'title' => (string)$h['regra']],
    'ANTES' => ['text' => $resumo($h['antes']), 'title' => $resumo($h['antes'])], 'DEPOIS' => ['text' => $resumo($h['depois']), 'title' => $resumo($h['depois'])],
]];

$ligadas = count(array_filter($regras, static fn($r) => (int)$r['ativo'] === 1));
$abas = ['regras' => [$T('aba.regras', 'Regras', 'Rules', 'Reglas'), 'bi-envelope-paper', count($regras)], 'eventos' => [$T('aba.eventos', 'Eventos', 'Events', 'Eventos'), 'bi-list-check', count($eventos)],
    'historico' => [$T('aba.historico', 'Histórico', 'History', 'Historial'), 'bi-clock-history', null]];
$eventosJs = [];
foreach ($eventos as $cod => $ev) $eventosJs[$cod] = ['nome' => $evNome($ev), 'modulo' => (string)$ev['modulo'], 'dest' => (string)$ev['destinatario'], 'dest2' => (string)($ev['destinatario2'] ?? ''),
    'medida' => (string)$ev['medida'], 'dias' => (int)$ev['dias_padrao'], 'repetir' => (int)$ev['repetir_padrao'], 'escalar' => (int)$ev['escalar_padrao'], 'disponivel' => (int)$ev['disponivel']];
$modelosNovos = [];
if ($admin && $camposDisp) foreach ($eventos as $cod => $ev) if ($cod !== 'PERSONALIZADA' && (int)$ev['disponivel'])
    if ($m = EmailsFontes::modelo((string)$cod, (int)$ev['dias_padrao'], $camposDisp, 1, (string)($ev['destinatario2'] ?? '') !== '' ? 1 : 0, 0, 0)) $modelosNovos[$cod] = $m;
$extras = '';
if ($podeEditar) $extras .= '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-grid-acao-linha="editar" disabled title="' . $e($T('b.editar', 'Editar a regra selecionada', 'Edit the selected rule', 'Editar la regla seleccionada')) . '" aria-label="' . $e($T('b.editar', 'Editar a regra selecionada', 'Edit the selected rule', 'Editar la regla seleccionada')) . '"><i class="bi bi-pencil"></i></button>'
    . '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" data-grid-acao-linha="ligar" disabled title="' . $e($T('b.ligar', 'Ligar / desligar a regra selecionada (desligar = "Envio desativado")', 'Turn the selected rule on / off', 'Activar / desactivar la regla seleccionada')) . '" aria-label="' . $e($T('b.ligar', 'Ligar / desligar a regra selecionada (desligar = "Envio desativado")', 'Turn the selected rule on / off', 'Activar / desactivar la regla seleccionada')) . '"><i class="bi bi-toggle-on"></i></button>';
if ($admin && $fontes) $extras .= '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" data-regra-nova-pers title="' . $e($T('b.nova_pers', 'Nova regra personalizada (campo × condição × valor)', 'New custom rule', 'Nueva regla personalizada')) . '" aria-label="' . $e($T('b.nova_pers', 'Nova regra personalizada (campo × condição × valor)', 'New custom rule', 'Nueva regla personalizada')) . '"><i class="bi bi-sliders"></i></button>';
$extras .= '<button type="button" class="btn btn-sm btn-outline-secondary grid-crud-button" data-grid-acao-linha="previa" disabled title="' . $e($T('b.previa', 'Prévia: quem receberia hoje (não envia nada)', 'Preview: who would receive it today (sends nothing)', 'Vista previa: quién recibiría hoy (no envía nada)')) . '" aria-label="' . $e($T('b.previa', 'Prévia: quem receberia hoje (não envia nada)', 'Preview: who would receive it today (sends nothing)', 'Vista previa: quién recibiría hoy (no envía nada)')) . '"><i class="bi bi-eye"></i></button>';
?>
<!doctype html><html lang="<?= $idioma === 'pt' ? 'pt-BR' : $e($idioma) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $e($T('titulo', 'Regras de e-mail', 'E-mail rules', 'Reglas de correo')) ?></title>
<script>// 28/11/2026: o menu abre sem ?aba e as abas com ?aba=X — a mesma tela fica com o mesmo endereço (a memória dos filtros usa o endereço)
try { if (!/[?&]aba=/.test(location.search)) history.replaceState(null, '', location.pathname + (location.search ? location.search + '&' : '?') + 'aba=regras' + location.hash); } catch (e) {}</script>

<link href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2" rel="stylesheet"><link href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2" rel="stylesheet">
<?php greenPortalGridLocalHead(); ?>
<script>// 28/11/2026 (layout): as colunas de detalhe e do legado começam ocultas (botão Colunas mostra); a escolha do usuário continua valendo depois
try { if (!localStorage.getItem('rgColunasPadrao:v1')) { localStorage.setItem('gridLocalColunas:administracao_emails_regras', JSON.stringify(['EVENTO', 'SUPERIOR', 'ENVIOS', 'COND', 'CONDICAO', 'PARA_USU', 'PARA_GRP', 'LEGADO', 'ORIGEM', 'OBS'])); localStorage.setItem('rgColunasPadrao:v1', '1'); } } catch (e) {}</script>
<style>
.rg-abas{font-size:12px}.rg-abas .nav-link{padding:.35rem .8rem;color:var(--gp-text, #062143)}.rg-abas .nav-link.active{font-weight:600}
.rg-info{font-size:12px}
.rg-topo{font-size:12px;background:var(--gp-surface, #ffffff);border:1px solid var(--gp-border, #e1e1d8);border-radius:8px;padding:6px 10px}.rg-topo .badge{font-weight:500}
.rg-mostrar .btn{font-size:11px;padding:1px 10px}
.rg-grid-fragment td[data-column="NOME"] .grid-local-campo,.rg-grid-fragment td[data-column="QUANDO"] .grid-local-campo{white-space:normal;line-height:15px;max-height:36px;overflow:hidden}
.rg-grid-fragment .rg-nome{display:block;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.rg-grid-fragment .rg-evento{display:block;color:var(--gp-muted, #5f6878);font-size:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#rgModal .form-label,#rgPrevia .small{font-size:12px}#rgModal .form-control,#rgModal .form-select{font-size:12px}
.rg-chip{display:inline-flex;align-items:center;gap:4px;background:var(--gp-page, #f0f0e8);border:1px solid var(--gp-border, #e1e1d8);border-radius:12px;padding:1px 8px;font-size:11px;margin:2px}
.rg-chip button{border:0;background:none;padding:0;line-height:1;color:#7a2d2d}
.rg-busca{position:relative}.rg-sug{position:absolute;z-index:1060;left:0;right:0;top:100%;max-height:220px;overflow:auto;background:#fff;border:1px solid #ccd;border-radius:4px;font-size:12px}
.rg-sug div{padding:3px 8px;cursor:pointer}.rg-sug div:hover,.rg-sug div.ativo{background:var(--gp-border, #e1e1d8)}
.rg-legado{background:#fbf8ef;border:1px solid #eadfb8;border-radius:6px;font-size:12px}
.rg-previa-num{font-size:18px;font-weight:600;line-height:1.1}
</style>
</head><body data-transacao="administracao_emails_regras" data-csrf="<?= $e($A::csrf()) ?>" data-api="api/email_regras.php">
<div class="px-2 pt-2">
<ul class="nav nav-tabs rg-abas mb-2">
<?php foreach ($abas as $k => [$rot, $ic, $n]): ?>
  <li class="nav-item"><a class="nav-link<?= $k === $aba ? ' active' : '' ?>" href="?aba=<?= $e($k) ?>"><i class="bi <?= $e($ic) ?> me-1"></i><?= $e($rot) ?><?php if ($n !== null): ?> <span class="badge rounded-pill text-bg-light"><?= (int)$n ?></span><?php endif; ?></a></li>
<?php endforeach; ?>
</ul>
<div data-nc-aviso hidden></div>
<?php if ($aba === 'regras' && !$erro): ?>
<div class="rg-topo d-flex flex-wrap align-items-center gap-2 mb-2">
  <span><b><?= count($regras) ?></b> <?= $e($T('t.regras', 'regras', 'rules', 'reglas')) ?> · <b class="text-success"><?= (int)$ligadas ?></b> <?= $e($T('t.ligadas', 'ligadas', 'on', 'activas')) ?></span>
  <?php if ($ultimaExec): $rx = json_decode((string)$ultimaExec['relatorio'], true) ?: []; $simul = $ultimaExec['modo'] === 'SIMULACAO'; ?>
  <span class="text-muted">·</span>
  <span class="<?= $ultimaExec['situacao'] === 'ERRO' ? 'text-danger' : '' ?>" title="<?= $e(sprintf($T('ult_exec_t', '%d e-mail(s) com %d item(ns) para %d pessoa(s); %d sem e-mail cadastrado.', '%d e-mail(s), %d item(s), %d people; %d without e-mail.', '%d correo(s), %d ítem(s), %d persona(s); %d sin correo.'), (int)($rx['emails'] ?? 0), (int)($rx['itens'] ?? 0), (int)($rx['pessoas'] ?? 0), (int)($rx['sem_email'] ?? 0))) ?>"><i class="bi bi-envelope-check me-1"></i><?= $e($T('t.ultimo', 'Último resumo', 'Last digest', 'Último resumen')) ?>: <?= $e($A::data($ultimaExec['inicio'], true)) ?><?= $simul ? ' <span class="badge text-bg-warning">' . $e($T('t.simulacao', 'simulação', 'simulation', 'simulación')) . '</span>' : '' ?><?= $ultimaExec['situacao'] === 'ERRO' ? ' <span class="badge text-bg-danger">' . $e($T('t.erro', 'erro', 'error', 'error')) . '</span>' : '' ?></span>
  <a href="administracao_emailsenviados.php?aba=enviados&amp;f=1&amp;modulo=<?= rawurlencode('Resumo diário') ?>&amp;valido="><?= $e($T('ver_caixa', 'Ver na Caixa de e-mails', 'See in the e-mail box', 'Ver en la bandeja')) ?></a>
  <?php endif; ?>
  <span class="ms-auto small text-muted"><?= $e($T('t.mostrar', 'Mostrar', 'Show', 'Mostrar')) ?>:</span>
  <div class="btn-group btn-group-sm rg-mostrar" role="group" aria-label="<?= $e($T('t.mostrar', 'Mostrar', 'Show', 'Mostrar')) ?>">
    <button type="button" class="btn btn-outline-secondary active" data-rg-mostrar=""><?= $e($T('t.todas', 'Todas', 'All', 'Todas')) ?></button>
    <button type="button" class="btn btn-outline-secondary" data-rg-mostrar="LIGADA"><?= $e($T('t.so_ligadas', 'Ligadas', 'On', 'Activas')) ?></button>
    <button type="button" class="btn btn-outline-secondary" data-rg-mostrar="DESLIGADA"><?= $e($T('t.so_desligadas', 'Desligadas', 'Off', 'Desactivadas')) ?></button>
  </div>
</div>
<?php endif; ?>
</div>
<?php
if ($aba === 'regras') greenPortalGridLocal([
    'transaction' => 'administracao_emails_regras', 'fragment_class' => 'rg-grid-fragment', 'id' => 'rgGrid',
    'columns' => $columns, 'cell_boxes' => true, 'rows' => $rows, 'default_sort' => ['MODULO', 'asc'], 'page_size' => 50,
    'buttons' => ['columns' => true, 'reload' => false, 'new' => $podeIncluir, 'new_attribute' => 'data-regra-nova', 'delete' => $podeExcluir, 'delete_attribute' => 'data-grid-acao-linha="excluir"'],
    'extras' => $extras, 'double_click_action' => $podeEditar ? 'editar' : 'previa',
    'empty' => $T('vazio', 'Nenhuma regra. Aplique a migração 428 para trazer as regras do legado e os lembretes de NC.', 'No rules. Apply migration 428.', 'Ninguna regla. Aplique la migración 428.'), 'notice' => $erro,
]);
elseif ($aba === 'eventos') greenPortalGridLocal([
    'transaction' => 'administracao_emails_regras_eventos', 'fragment_class' => 'rg-ev-fragment', 'id' => 'rgEventos',
    'columns' => ['MODULO' => ['label' => $T('c.modulo', 'Módulo', 'Module', 'Módulo'), 'filter' => 'select', 'width' => '170px'], 'EVENTO' => ['label' => $T('c.evento', 'Evento', 'Event', 'Evento')],
        'DEST' => ['label' => $T('c.dest', 'Quem recebe', 'Recipient', 'Quién recibe'), 'filter' => 'select'], 'QUANDO' => ['label' => $T('c.quando_p', 'Quando (padrão)', 'When (default)', 'Cuándo (estándar)'), 'width' => '150px'],
        'REPETIR' => ['label' => $T('c.repetir_p', 'Repetir (padrão)', 'Repeat (default)', 'Repetir (estándar)'), 'width' => '130px'],
        'DISP' => ['label' => $T('c.disp', 'Disponível', 'Available', 'Disponible'), 'filter' => 'select', 'width' => '90px'], 'REGRAS' => ['label' => $T('aba.regras', 'Regras', 'Rules', 'Reglas'), 'filter' => 'none', 'width' => '120px']],
    'cell_boxes' => true, 'rows' => $rowsEv, 'default_sort' => ['MODULO', 'asc'], 'buttons' => ['columns' => true, 'reload' => false], 'page_size' => 50, 'notice' => $erro,
    'empty' => $T('vazio.ev', 'Nenhum evento.', 'No events.', 'Ningún evento.'),
]);
else greenPortalGridLocal([
    'transaction' => 'administracao_emails_regras_historico', 'fragment_class' => 'rg-hist-fragment', 'id' => 'rgHist',
    'columns' => ['CRIADO_EM' => ['label' => $T('c.data', 'Data', 'Date', 'Fecha'), 'filter' => 'none', 'width' => '130px'], 'USUARIO' => ['label' => $T('c.usuario', 'Usuário', 'User', 'Usuario'), 'filter' => 'select', 'width' => '160px'],
        'ACAO' => ['label' => $T('c.alteracao', 'Alteração', 'Change', 'Cambio'), 'filter' => 'select', 'width' => '110px'], 'REGRA' => ['label' => $T('c.nome', 'Regra', 'Rule', 'Regla'), 'width' => '220px'],
        'ANTES' => ['label' => $T('c.antes', 'Antes', 'Before', 'Antes')], 'DEPOIS' => ['label' => $T('c.depois', 'Depois', 'After', 'Después')]],
    'cell_boxes' => true, 'rows' => $rowsHist, 'default_sort' => ['CRIADO_EM', 'desc'], 'buttons' => ['columns' => true, 'reload' => false], 'page_size' => 50, 'notice' => $erro,
    'empty' => $T('vazio.hist', 'Nenhuma alteração registrada.', 'No changes recorded.', 'Ningún cambio registrado.'),
]);
?>
<?php if ($aba === 'regras'): greenPortalToolbarGrupos('.rg-grid-fragment', ['operacoes' => ['[data-regra-nova-pers]', '[data-grid-acao-linha="editar"]', '[data-grid-acao-linha="ligar"]', '[data-grid-acao-linha="previa"]']]); ?>
<!-- Editar / nova regra -->
<div class="modal fade" id="rgModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form class="modal-content" data-rg-form>
  <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-envelope-paper me-1"></i><span data-rg-titulo></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $e($T('fechar', 'Fechar', 'Close', 'Cerrar')) ?>"></button></div>
  <div class="modal-body"><input type="hidden" name="codigo">
    <ul class="nav nav-tabs rg-modal-abas mb-2" role="tablist">
      <li class="nav-item"><button type="button" class="nav-link active" data-rg-aba="regra"><i class="bi bi-envelope-paper me-1"></i><?= $e($T('m.aba_regra', 'Regra', 'Rule', 'Regla')) ?></button></li>
      <li class="nav-item"><button type="button" class="nav-link" data-rg-aba="cond"><i class="bi bi-sliders me-1"></i><?= $e($T('m.aba_cond', 'Condições e destinatários', 'Conditions and recipients', 'Condiciones y destinatarios')) ?></button></li>
      <li class="nav-item" data-rg-aba-legado hidden><button type="button" class="nav-link" data-rg-aba="legado"><i class="bi bi-arrow-left-right me-1"></i><?= $e($T('m.aba_origem', 'Origem e observações', 'Source and notes', 'Origen y observaciones')) ?></button></li>
    </ul>
    <div class="row g-2" data-rg-painel="regra">
      <div class="col-md-6"><label class="form-label fw-semibold mb-0"><?= $e($T('c.evento', 'Evento', 'Event', 'Evento')) ?></label>
        <select class="form-select form-select-sm" name="evento" required>
        <?php foreach (EmailsRegras::MODULOS as $mod => $nm): if ($mod === 'PERSONALIZADAS' && !$admin) continue; ?><optgroup label="<?= $e($nm[$li]) ?>">
          <?php foreach ($eventos as $cod => $ev) if ((string)$ev['modulo'] === $mod && ($cod !== 'PERSONALIZADA' || $admin)): ?><option value="<?= $e($cod) ?>"<?= (int)$ev['disponivel'] ? '' : ' data-indisp="1"' ?>><?= $e($evNome($ev)) ?><?= (int)$ev['disponivel'] ? '' : ' (' . $e($T('indisp', 'indisponível', 'unavailable', 'no disponible')) . ')' ?></option><?php endif; ?>
        </optgroup><?php endforeach; ?>
        </select><div class="small text-muted" data-rg-evento-dica></div></div>
      <div class="col-md-6"><label class="form-label fw-semibold mb-0"><?= $e($T('c.nome', 'Regra', 'Rule', 'Regla')) ?></label><input class="form-control form-control-sm" name="nome" maxlength="200" required></div>
      <div class="col-md-6"><label class="form-label fw-semibold mb-0"><?= $e($T('f.assunto', 'Assunto do e-mail', 'E-mail subject', 'Asunto del correo')) ?></label><input class="form-control form-control-sm" name="assunto" maxlength="300" placeholder="<?= $e($T('f.assunto_d', 'em branco = nome do evento', 'blank = event name', 'en blanco = nombre del evento')) ?>"></div>
      <div class="col-md-6"><label class="form-label fw-semibold mb-0"><?= $e($T('f.texto', 'Texto de abertura', 'Opening text', 'Texto de apertura')) ?></label><textarea class="form-control form-control-sm" name="texto" rows="2" maxlength="4000" placeholder="<?= $e($T('f.texto_d', 'mensagem antes da lista de itens (como o "corpo do e-mail" do legado)', 'message before the list of items', 'mensaje antes de la lista de ítems')) ?>"></textarea></div>
      <div class="col-md-3"><label class="form-label fw-semibold mb-0"><?= $e($T('c.repeticao', 'Repetição', 'Repetition', 'Repetición')) ?></label>
        <select class="form-select form-select-sm" name="repeticao"><option value="D"><?= $e($desativado) ?></option><?php foreach ($repNomes as $dd => $nn): ?><option value="<?= (int)$dd ?>"><?= $e($nn) ?></option><?php endforeach; ?><option value="N"><?= $e($T('r.outro', 'A cada N dias', 'Every N days', 'Cada N días')) ?></option></select>
        <input type="number" class="form-control form-control-sm mt-1" name="repetir" min="1" max="365" hidden aria-label="<?= $e($T('f.repetir', 'Repetir a cada (dias)', 'Repeat every (days)', 'Repetir cada (días)')) ?>">
        <div class="small text-muted"><?= $e($T('f.repeticao_d', '"Envio desativado" desliga a regra, como no legado. "Uma vez" = uma vez por registro e prazo.', '"Sending disabled" turns the rule off, as in the legacy system.', '"Envío desactivado" desactiva la regla, como en el legado.')) ?></div></div>
      <div class="col-md-3"><label class="form-label fw-semibold mb-0"><?= $e($T('f.superior', 'Avisar o superior depois de', 'Notify the manager after', 'Avisar al superior después de')) ?></label><input type="number" class="form-control form-control-sm" name="escalar" min="0" max="20"><div class="small text-muted"><?= $e($T('f.superior_d', 'avisos sem solução (0 = nunca)', 'unsolved notices (0 = never)', 'avisos sin solución (0 = nunca)')) ?></div></div>
    </div>
    <div class="row g-2" data-rg-painel="cond" hidden>
      <div class="col-md-3" data-rg-dias-box><label class="form-label fw-semibold mb-0" data-rg-rotulo-dias></label><input type="number" class="form-control form-control-sm" name="dias" min="0" max="3650" required><div class="small text-muted" data-rg-dica-dias></div></div>
      <div class="col-12 small" data-rg-def-resumo hidden><i class="bi bi-funnel me-1"></i><b><?= $e($T('m.def_resumo', 'Condições definidas pelo ADMINISTRADOR (só ele altera)', 'Conditions set by the ADMINISTRATOR (only they can change them)', 'Condiciones definidas por el ADMINISTRADOR')) ?>:</b> <span></span></div>
      <div class="col-12" data-rg-pers hidden><?php include __DIR__ . '/administracao_emails_regras_construtor.inc.php'; ?></div>
      <div class="col-12" data-rg-para-box><label class="form-label fw-semibold mb-0"><?= $e($T('c.para', 'Para', 'To', 'Para')) ?></label>
        <div class="d-flex flex-wrap gap-3 small">
          <label class="form-check-label"><input type="checkbox" class="form-check-input me-1" name="para_padrao"><span data-rg-dest1></span></label>
          <label class="form-check-label" data-rg-dest2-box><input type="checkbox" class="form-check-input me-1" name="para_secundario"><span data-rg-dest2></span></label>
          <label class="form-check-label" title="<?= $e($T('f.lista_t', 'Lista de distribuição gravada no próprio registro (NC ou licença)', 'Distribution list stored in the record', 'Lista de distribución del propio registro')) ?>"><input type="checkbox" class="form-check-input me-1" name="para_lista"><?= $e($T('p.lista_l', 'Lista do registro', 'Record list', 'Lista del registro')) ?></label>
          <label class="form-check-label" title="<?= $e($T('f.grupo_t', 'Grupo gravado no próprio registro (ex.: grupos da licença)', 'Group stored in the record', 'Grupo del propio registro')) ?>"><input type="checkbox" class="form-check-input me-1" name="para_grupo"><?= $e($T('p.grupo_l', 'Grupo do registro', 'Record group', 'Grupo del registro')) ?></label>
        </div></div>
      <div class="col-12" data-rg-tipos-box><label class="form-label fw-semibold mb-0"><?= $e($T('f.tipos', 'Tipos de NC', 'NC types', 'Tipos de NC')) ?></label><div class="d-flex flex-wrap gap-3 small">
        <?php foreach ($tiposNc as $c => $n): ?><label class="form-check-label"><input type="checkbox" class="form-check-input me-1" name="tipos" value="<?= (int)$c ?>"><?= $e($n) ?></label><?php endforeach; ?></div>
        <div class="small text-muted"><?= $e($T('f.tipos_d', 'Nenhum marcado = todos os tipos.', 'None checked = all types.', 'Ninguno marcado = todos los tipos.')) ?></div></div>
      <div class="col-12"><label class="form-label fw-semibold mb-0"><?= $e($T('f.extras', 'Destinatários extras', 'Extra recipients', 'Destinatarios extras')) ?></label>
        <div data-rg-chips class="mb-1"></div>
        <div class="d-flex gap-1" style="max-width:640px"><select class="form-select form-select-sm" style="width:120px" data-rg-dest-tipo aria-label="<?= $e($T('f.tipo', 'Tipo', 'Type', 'Tipo')) ?>">
          <?php foreach ($tipoDest as $k => $v): ?><option value="<?= $e($k) ?>"><?= $e($v) ?></option><?php endforeach; ?></select>
          <div class="rg-busca flex-grow-1"><input type="search" class="form-control form-control-sm" data-rg-dest-busca autocomplete="off" placeholder="<?= $e($T('f.buscar', 'digite 2 letras do nome (ou o e-mail)', 'type 2 letters of the name (or the e-mail)', 'escriba 2 letras del nombre (o el correo)')) ?>"><div class="rg-sug" data-rg-sug hidden></div></div></div></div>
    </div>
    <div class="row g-2" data-rg-painel="legado" hidden>
      <div class="col-12" data-rg-legado-box><div class="rg-legado p-2">
        <div class="fw-semibold mb-1"><i class="bi bi-arrow-left-right me-1"></i><?= $e($T('l.titulo', 'Antes (origem) e depois', 'Before (source) and after', 'Antes (origen) y después')) ?> · <span data-rg-origem></span></div>
        <div class="row g-1"><div class="col-md-6"><div class="text-muted small"><?= $e($T('l.antes', 'Antes', 'Before', 'Antes')) ?></div><div data-rg-antes></div></div>
          <div class="col-md-6"><div class="text-muted small"><?= $e($T('l.depois', 'Depois (o que foi ajustado)', 'After (what was adjusted)', 'Después (lo ajustado)')) ?></div><div data-rg-ajuste></div></div></div>
      </div></div>
    </div>
  </div>
  <div class="modal-footer py-2"><span class="small text-muted me-auto" data-rg-rodape></span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-rg-modelo><i class="bi bi-envelope-open me-1"></i><?= $e($T('b.modelo', 'Modelo do e-mail', 'E-mail preview', 'Modelo del correo')) ?></button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-rg-previa-form><i class="bi bi-eye me-1"></i><?= $e($T('b.previa_c', 'Prévia', 'Preview', 'Vista previa')) ?></button>
    <?php if ($podeEditar || $podeIncluir): ?><button class="btn btn-sm btn-success" type="submit"><i class="bi bi-floppy me-1"></i><?= $e($T('salvar', 'Salvar', 'Save', 'Guardar')) ?></button><?php endif; ?></div>
</form></div></div>
<!-- Modelo do e-mail -->
<div class="modal fade" id="rgModelo" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-envelope-open me-1"></i><?= $e($T('md.titulo', 'Modelo do e-mail (nada é enviado)', 'E-mail preview (nothing is sent)', 'Modelo del correo (no se envía nada)')) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $e($T('fechar', 'Fechar', 'Close', 'Cerrar')) ?>"></button></div>
  <div class="modal-body p-2"><div class="small text-muted mb-1" data-md-info></div><iframe data-md-frame title="<?= $e($T('b.modelo', 'Modelo do e-mail', 'E-mail preview', 'Modelo del correo')) ?>" sandbox="" style="width:100%;height:60vh;border:1px solid var(--gp-border, #e1e1d8);border-radius:6px;background:#fff"></iframe></div>
</div></div></div>
<!-- Prévia -->
<div class="modal fade" id="rgPrevia" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-eye me-1"></i><?= $e($T('pv.titulo', 'Prévia — quem receberia hoje', 'Preview — who would receive it today', 'Vista previa — quién recibiría hoy')) ?>: <span data-pv-regra></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= $e($T('fechar', 'Fechar', 'Close', 'Cerrar')) ?>"></button></div>
  <div class="modal-body" data-pv-corpo></div>
</div></div></div>
<?php endif; ?>
<?php greenPortalGridLocalScripts(); ?>
<script src="../assets/js/nc-administracao.js?v=2"></script>
<script src="../assets/js/grid-altura.js?v=2"></script>
<script>['.rg-grid-fragment', '.rg-ev-fragment', '.rg-hist-fragment'].forEach(function (s) { greenPortalGridAltura(s); });   // o grid rola sozinho, não a página</script>
<?php if ($aba === 'regras'): ?>
<script>
(function () {
  'use strict';
  var EV = <?= json_encode($eventosJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var MOD = <?= json_encode($modelosNovos ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, ADMIN = <?= $admin ? 'true' : 'false' ?>;
  var baseModelo = null, construtorLigado = false;   // 428.7: a definição igual ao modelo do evento = roda pelo evento (como hoje)
  var TX = <?= json_encode([
      'nova' => $T('m.nova', 'Nova regra de e-mail', 'New e-mail rule', 'Nueva regla de correo'), 'editar' => $T('m.editar', 'Regra de e-mail', 'E-mail rule', 'Regla de correo'),
      'dias_le' => $T('m.dias_le', 'Avisar a partir de quantos dias antes', 'Notify from how many days before', 'Avisar desde cuántos días antes'),
      'dias_ge' => $T('m.dias_ge', 'Avisar depois de quantos dias', 'Notify after how many days', 'Avisar después de cuántos días'),
      'dica_le' => $T('m.dica_le', 'a pessoa recebe quando faltar este número de dias ou menos', 'sent when this many days or fewer are left', 'se envía cuando falten estos días o menos'),
      'dica_ge' => $T('m.dica_ge', 'a pessoa recebe quando passar este número de dias (0 = assim que acontecer)', 'sent once this many days have passed (0 = right away)', 'se envía cuando pasen estos días (0 = enseguida)'),
      'recebe' => $T('m.recebe', 'Quem recebe por padrão', 'Default recipient', 'Quién recibe por defecto'),
      'indisp' => $T('m.indisp', 'Evento indisponível nesta empresa (faltam as tabelas ou colunas): a regra fica desligada.', 'Event not available for this company: the rule stays off.', 'Evento no disponible en esta empresa: la regla queda desactivada.'),
      'evento_fixo' => $T('m.evento_fixo', 'O evento de uma regra gravada não muda: para outro evento, crie uma regra nova.', 'The event of a saved rule cannot change: create a new rule.', 'El evento de una regla guardada no cambia: cree una regla nueva.'),
      'gravada' => $T('m.gravada', 'Regra gravada.', 'Rule saved.', 'Regla guardada.'), 'ligada' => $T('m.ligada', 'Regra ligada.', 'Rule turned on.', 'Regla activada.'), 'desligada' => $T('m.desligada', 'Regra desligada.', 'Rule turned off.', 'Regla desactivada.'),
      'excluir_t' => $T('m.excluir_t', 'Excluir regra', 'Delete rule', 'Eliminar regla'), 'excluir_q' => $T('m.excluir_q', 'Excluir a regra "%s"? O histórico fica guardado.', 'Delete the rule "%s"? The history is kept.', '¿Eliminar la regla "%s"? El historial se conserva.'),
      'excluir_leg' => $T('m.excluir_leg', 'Regras vindas do legado ou dos lembretes de NC não são excluídas: desligue a regra.', 'Rules from the legacy system or NC reminders are not deleted: turn them off.', 'Las reglas del legado o de los recordatorios de NC no se eliminan: desactívelas.'),
      'excluida' => $T('m.excluida', 'Regra excluída.', 'Rule deleted.', 'Regla eliminada.'), 'calculando' => $T('m.calc', 'Calculando...', 'Calculating...', 'Calculando...'),
      'salvar_antes' => $T('m.salvar_antes', 'Salve a regra antes de ver a prévia.', 'Save the rule before previewing.', 'Guarde la regla antes de la vista previa.'),
      'nada' => $T('pv.nada', 'Ninguém receberia este aviso hoje.', 'Nobody would receive this notice today.', 'Nadie recibiría este aviso hoy.'),
      'itens' => $T('pv.itens', 'itens', 'items', 'ítems'), 'avisos' => $T('pv.avisos', 'avisos', 'notices', 'avisos'), 'pessoas' => $T('pv.pessoas', 'pessoas', 'people', 'personas'),
      'sem_email' => $T('pv.sem_email', 'sem e-mail', 'without e-mail', 'sin correo'), 'externos' => $T('pv.externos', 'de fornecedores', 'from suppliers', 'de proveedores'), 'superior' => $T('pv.superior', 'com cópia ao superior', 'copied to manager', 'con copia al superior'),
      'limite' => $T('pv.limite', 'Mostrando os primeiros 5.000 avisos.', 'Showing the first 5,000 notices.', 'Mostrando los primeros 5.000 avisos.'),
      'por_pessoa' => $T('pv.por_pessoa', 'Por pessoa (é o que vai no resumo diário de cada um)', 'Per person (what goes in each daily digest)', 'Por persona (lo que va en cada resumen diario)'),
      'exemplos' => $T('pv.exemplos', 'Primeiros avisos', 'First notices', 'Primeros avisos'), 'pessoa' => $T('pv.pessoa', 'Pessoa', 'Person', 'Persona'), 'email' => 'E-mail',
      'fornecedor' => $T('pv.fornecedor', 'fornecedor', 'supplier', 'proveedor'), 'aviso' => $T('pv.aviso', 'Aviso', 'Notice', 'Aviso'), 'via' => $T('pv.via', 'Por quê', 'Why', 'Por qué'), 'vez' => $T('pv.vez', 'Vez', 'Time', 'Vez'),
      'via_PADRAO' => $T('pv.v_padrao', 'responsável', 'responsible', 'responsable'), 'via_SECUNDARIO' => $T('pv.v_sec', 'secundário', 'secondary', 'secundario'), 'via_LISTA' => $T('p.lista', 'lista do registro', 'record list', 'lista del registro'),
      'via_GRUPO' => $T('p.grupo', 'grupo do registro', 'record group', 'grupo del registro'), 'via_EXTRA' => $T('pv.v_extra', 'extra', 'extra', 'extra'),
      'legado' => $T('l.legado', 'Legado', 'Legacy', 'Legado'), 'repeticao' => $T('l.repeticao', 'repetição', 'repetition', 'repetición'), 'condicao' => $T('l.condicao', 'condição', 'condition', 'condición'),
      'para_usuario' => $T('l.para', 'para', 'to', 'para'), 'grupo' => $T('l.grupo', 'grupo', 'group', 'grupo'), 'enviados' => $T('l.enviados', 'envios registrados no legado', 'sendings recorded in legacy', 'envíos registrados en el legado'),
      'ultimo' => $T('l.ultimo', 'último', 'last', 'último'), 'sem_ajuste' => $T('l.sem_ajuste', 'Mesma regra, no novo formato (resumo diário).', 'Same rule, in the new format (daily digest).', 'Misma regla, en el nuevo formato.'),
      'estava_ativo' => $T('l.estava', 'estava ligada nos lembretes de NC', 'was on in NC reminders', 'estaba activa en los recordatorios de NC'),
      'iguais' => $T('l.iguais', 'Igual à(s) regra(s)', 'Same as rule(s)', 'Igual a la(s) regla(s)'), 'iguais_d' => $T('l.iguais_d', 'deixe só uma ligada', 'keep only one on', 'deje solo una activa'),
      'remover' => $T('m.remover', 'Remover', 'Remove', 'Quitar'), 'nao_existe' => $T('m.nao_existe', 'não existe mais', 'no longer exists', 'ya no existe'), 'nada_encontrado' => $T('m.nada', 'Nada encontrado.', 'Nothing found.', 'Nada encontrado.'),
      'origem' => $T('c.origem', 'Origem', 'Source', 'Origen'),
      'k_evento' => $T('m.k_evento', 'Condições equivalentes ao evento "%e". Enquanto não forem alteradas, a regra continua rodando como hoje; alteradas, passa a rodar por elas.', 'Conditions equivalent to the event "%e". While unchanged, the rule runs as today; once changed, it runs by them.', 'Condiciones equivalentes al evento "%e". Mientras no cambien, la regla sigue igual; si cambian, pasa a usarlas.'),
      'k_alterada' => $T('m.k_alterada', 'Esta regra roda pelas condições abaixo (alteradas no construtor). "Restaurar" volta às condições do evento "%e".', 'This rule runs by the conditions below. "Restore" goes back to the event "%e".', 'Esta regla usa las condiciones de abajo. "Restaurar" vuelve al evento "%e".'),
      'k_nova' => $T('m.k_nova', 'Condições do evento "%e", já preenchidas: ajuste o que quiser e use Testar antes de salvar.', 'Conditions of the event "%e", already filled in: adjust and use Test before saving.', 'Condiciones del evento "%e", ya completas: ajuste y use Probar antes de guardar.'),
      'def_resumo' => $T('m.def_resumo', 'Condições definidas pelo ADMINISTRADOR (só ele altera)', 'Conditions set by the ADMINISTRATOR (only they can change them)', 'Condiciones definidas por el ADMINISTRADOR'),
      'md_info' => $T('md.info', 'Assunto: %a · Para: %p (%i item(ns) hoje; %n pessoa(s) recebem esta regra). Cada pessoa recebe um resumo por dia com todas as regras ligadas.', 'Subject: %a · To: %p (%i item(s) today; %n people). Each person receives one daily digest.', 'Asunto: %a · Para: %p (%i ítem(s) hoy; %n persona(s)). Cada persona recibe un resumen diario.'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var recarregar = function () { window.setTimeout(function () { window.location.reload(); }, 900); };
  var modalEl = document.getElementById('rgModal'), form = document.querySelector('[data-rg-form]'), destinos = [], atual = null;
  function regraDe(el) { var tr = el.closest('tr[data-regra]'); return tr ? JSON.parse(tr.getAttribute('data-regra')) : null; }

  function chips() {
    var h = destinos.map(function (d, i) {
      return '<span class="rg-chip">' + esc((d.tipoNome || d.tipo) + ': ' + d.nome) + (d.existe === 0 ? ' <i class="text-danger">(' + esc(TX.nao_existe) + ')</i>' : '')
        + ' <button type="button" data-rg-remover="' + i + '" title="' + esc(TX.remover) + '" aria-label="' + esc(TX.remover) + '">&times;</button></span>';
    }).join('');
    form.querySelector('[data-rg-chips]').innerHTML = h;
  }
  function ajustarEvento(novo) {
    var ev = EV[form.elements.evento.value] || {};
    form.querySelector('[data-rg-rotulo-dias]').textContent = ev.medida === 'LE' ? TX.dias_le : TX.dias_ge;
    form.querySelector('[data-rg-dica-dias]').textContent = ev.medida === 'LE' ? TX.dica_le : TX.dica_ge;
    form.querySelector('[data-rg-dest1]').textContent = ev.dest || '';
    form.querySelector('[data-rg-dest2]').textContent = ev.dest2 || '';
    form.querySelector('[data-rg-dest2-box]').hidden = !ev.dest2;
    form.querySelector('[data-rg-tipos-box]').hidden = ev.modulo !== 'NC' || !form.querySelectorAll('[name="tipos"]').length;
    var pers = form.elements.evento.value === 'PERSONALIZADA', cod = Number(form.elements.codigo.value) || 0;
    // 428.7: o ADMINISTRADOR vê toda regra de evento no construtor (modelo do evento, ou a definição já alterada)
    var modelo = pers ? null : (cod ? (atual && atual.modelo) : MOD[form.elements.evento.value]);
    var temDef = !pers && cod && atual && atual.definicao;
    construtorLigado = !!window.RGConstrutor && (pers || (ADMIN && !!(modelo || temDef)));
    if (novo && construtorLigado) { window.RGConstrutor.carregar(pers ? null : (modelo || null)); baseModelo = null; }
    var ocultar = construtorLigado || (!!temDef && !ADMIN);
    form.querySelector('[data-rg-pers]').hidden = !construtorLigado; form.querySelector('[data-rg-para-box]').hidden = ocultar; form.querySelector('[data-rg-dias-box]').hidden = ocultar;
    form.elements.dias.required = !ocultar;
    if (ocultar) form.querySelector('[data-rg-tipos-box]').hidden = true;
    var faixa = form.querySelector('[data-k-evento]');
    if (faixa) {
      faixa.hidden = !construtorLigado || pers;
      form.querySelector('[data-k-evento-txt]').textContent = (!cod ? TX.k_nova : (temDef ? TX.k_alterada : TX.k_evento)).replace('%e', ev.nome || '');
      form.querySelector('[data-k-restaurar]').hidden = !modelo;
    }
    var rd = form.querySelector('[data-rg-def-resumo]');
    if (rd) { rd.hidden = !(temDef && !ADMIN); rd.querySelector('span').textContent = (atual && atual.resumo_def) || ''; }
    if (construtorLigado) window.RGConstrutor.mostrar();
    var dica = TX.recebe + ': ' + (ev.dest || '') + (ev.dest2 ? ' / ' + ev.dest2 : '');
    if (!ev.disponivel) dica += '. ' + TX.indisp;
    if (Number(form.elements.codigo.value)) dica += '. ' + TX.evento_fixo;
    form.querySelector('[data-rg-evento-dica]').textContent = dica;
    Array.prototype.forEach.call(form.elements.repeticao.options, function (o) { o.disabled = !ev.disponivel && o.value !== 'D'; });
    if (!ev.disponivel) form.elements.repeticao.value = 'D';
    if (novo) { form.elements.nome.value = ev.nome || ''; form.elements.dias.value = ev.dias || 0; setRep(0, ev.repetir || 0); form.elements.escalar.value = ev.escalar || 0; }
    mostrarDias();
  }
  // Repetição como no legado: "Envio desativado" (D) desliga; os nomes valem dias; "A cada N dias" (N) mostra o campo
  function setRep(ativo, dias) {
    var sel = form.elements.repeticao, ok = Array.prototype.some.call(sel.options, function (o) { return o.value === String(dias); });
    sel.value = !ativo ? 'D' : (ok ? String(dias) : 'N'); form.elements.repetir.value = dias || ''; mostrarDias();
  }
  function mostrarDias() { form.elements.repetir.hidden = form.elements.repeticao.value !== 'N'; }
  function abrir(r) {
    atual = r; form.reset();
    var f = form.elements, novo = !r.codigo;
    form.querySelector('[data-rg-titulo]').textContent = novo ? TX.nova : TX.editar + ' #' + r.codigo;
    f.codigo.value = r.codigo || 0; f.evento.value = r.evento; f.evento.disabled = !novo;
    if (!novo) { f.nome.value = r.nome; f.dias.value = r.dias; f.escalar.value = r.escalar; }
    f.assunto.value = r.assunto || ''; f.texto.value = r.texto || '';
    f.para_padrao.checked = novo ? true : !!r.para_padrao; f.para_secundario.checked = !!r.para_secundario; f.para_lista.checked = !!r.para_lista; f.para_grupo.checked = !!r.para_grupo;
    Array.prototype.forEach.call(form.querySelectorAll('[name="tipos"]'), function (c) { c.checked = (r.tipos || []).indexOf(c.value) >= 0; });
    destinos = (r.destinos || []).map(function (d) { return { tipo: d.tipo, codigo: d.codigo, nome: d.nome, existe: d.existe, tipoNome: (form.querySelector('[data-rg-dest-tipo] option[value="' + d.tipo + '"]') || {}).textContent }; });
    baseModelo = null;
    if (window.RGConstrutor) {
      // a "assinatura" do modelo (do jeito que o construtor o devolve) separa "não mexeu" (roda pelo evento) de "alterou" (roda pela definição)
      if (r.modelo && r.evento !== 'PERSONALIZADA') { window.RGConstrutor.carregar(r.modelo); baseModelo = JSON.stringify(window.RGConstrutor.definicao()); }
      window.RGConstrutor.carregar(r.definicao || (r.evento !== 'PERSONALIZADA' ? r.modelo : null) || null);
    }
    chips(); ajustarEvento(novo);
    if (!novo) setRep(r.ativo && r.disponivel ? 1 : 0, r.repetir); else setRep(0, (EV[r.evento] || {}).repetir || 0);
    // antes / depois
    var box = form.querySelector('[data-rg-legado-box]'), lg = r.legado;
    // 28/11/2026 (layout): o antes/depois e as observações ficam na aba "Origem e observações" (só aparece quando há o que mostrar)
    form.querySelector('[data-rg-aba-legado]').hidden = !lg && !(r.iguais || []).length && !r.ajuste;
    form.querySelector('[data-rg-origem]').textContent = TX.origem + ': ' + (r.origem_txt || '');
    var antes = '';
    if (lg) {
      antes = '<div><b>' + esc(lg.descricao) + '</b></div><div>' + esc(TX.repeticao) + ': ' + esc(lg.repeticao) + (lg.condicao ? ' · ' + esc(TX.condicao) + ': <code>' + esc(lg.condicao) + '</code>' : '') + '</div>'
        + (lg.para ? '<div>' + esc(TX.para_usuario) + ': <code>' + esc(lg.para) + '</code></div>' : '') + (lg.grupo ? '<div>' + esc(TX.grupo) + ': ' + esc(lg.grupo) + '</div>' : '')
        + (lg.enviados ? '<div class="text-muted">' + Number(lg.enviados).toLocaleString() + ' ' + esc(TX.enviados) + (lg.ultimo ? ' · ' + esc(TX.ultimo) + ' ' + esc(lg.ultimo) : '') + '</div>' : '')
        + (lg.estava_ativo ? '<div class="text-muted">' + esc(TX.estava_ativo) + '</div>' : '');
    }
    form.querySelector('[data-rg-antes]').innerHTML = antes || '—';
    var aj = r.ajuste ? r.ajuste.split('; ').map(function (x) { return '<div>• ' + esc(x) + '</div>'; }).join('') : (lg ? '<div>' + esc(TX.sem_ajuste) + '</div>' : '');
    if ((r.iguais || []).length) aj += '<div class="text-warning-emphasis"><i class="bi bi-files me-1"></i>' + esc(TX.iguais) + ' ' + r.iguais.map(function (c) { return '#' + c; }).join(', ') + ': ' + esc(TX.iguais_d) + '</div>';
    form.querySelector('[data-rg-ajuste]').innerHTML = aj || '—';
    // regra personalizada nova: o trabalho começa nas condições (o nome fica na aba Regra; se faltar, o popup volta para lá ao salvar)
    abaModal(novo && r.evento === 'PERSONALIZADA' ? 'cond' : 'regra');
    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
  }
  // abas do popup: Regra / Condições e destinatários / Origem e observações
  function abaModal(n) {
    Array.prototype.forEach.call(form.querySelectorAll('[data-rg-aba]'), function (b) { b.classList.toggle('active', b.getAttribute('data-rg-aba') === n); });
    Array.prototype.forEach.call(form.querySelectorAll('[data-rg-painel]'), function (p) { p.hidden = p.getAttribute('data-rg-painel') !== n; });
  }
  if (form) {
    form.addEventListener('click', function (ev) { var b = ev.target.closest('[data-rg-aba]'); if (b) abaModal(b.getAttribute('data-rg-aba')); });
    // campo obrigatório numa aba escondida: abre a aba antes de o navegador avisar
    form.addEventListener('invalid', function (ev) { var p = ev.target.closest('[data-rg-painel]'); if (p && p.hidden) abaModal(p.getAttribute('data-rg-painel')); }, true);
    form.elements.evento.addEventListener('change', function () { ajustarEvento(true); });
    form.elements.repeticao.addEventListener('change', mostrarDias);
    form.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-rg-remover]'); if (b) { destinos.splice(Number(b.getAttribute('data-rg-remover')), 1); chips(); }
    });
    // busca de destinatários extras (usuários ativos, grupos, listas)
    var busca = form.querySelector('[data-rg-dest-busca]'), sug = form.querySelector('[data-rg-sug]'), tipoSel = form.querySelector('[data-rg-dest-tipo]'), tm = null, achados = [];
    var mostrar = function (l) {
      achados = l;
      sug.innerHTML = l.length ? l.map(function (x, i) { return '<div data-i="' + i + '">' + esc(x.nome) + (x.email ? ' <span class="text-muted">&lt;' + esc(x.email) + '&gt;</span>' : '') + (x.externo ? ' <span class="badge text-bg-light">' + esc(TX.fornecedor) + '</span>' : '') + '</div>'; }).join('')
        : '<div class="text-muted">' + esc(TX.nada_encontrado) + '</div>';
      sug.hidden = false;
    };
    var pesquisar = function () {
      var t = busca.value.trim(); if (t.length < 2) { sug.hidden = true; return; }
      GPNcAdmin.gravar('destinos', { termo: t, tipo: tipoSel.value }).then(function (l) { if (busca.value.trim() === t) mostrar(Array.isArray(l) ? l : []); }).catch(function (e) { GPNcAdmin.aviso(e.message, 'danger'); });
    };
    busca.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(pesquisar, 300); });
    tipoSel.addEventListener('change', function () { busca.value = ''; sug.hidden = true; busca.focus(); });
    busca.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); if (achados.length === 1) sug.querySelector('[data-i]').click(); } if (ev.key === 'Escape') sug.hidden = true; });
    sug.addEventListener('mousedown', function (ev) {
      var d = ev.target.closest('[data-i]'); if (!d) return; ev.preventDefault();
      var x = achados[Number(d.getAttribute('data-i'))];
      if (!destinos.some(function (y) { return y.tipo === x.tipo && Number(y.codigo) === Number(x.codigo); })) destinos.push({ tipo: x.tipo, codigo: x.codigo, nome: x.nome, existe: 1, tipoNome: tipoSel.selectedOptions[0].textContent });
      chips(); busca.value = ''; sug.hidden = true; busca.focus();
    });
    busca.addEventListener('blur', function () { setTimeout(function () { sug.hidden = true; }, 150); });

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var f = form.elements, tipos = Array.prototype.filter.call(form.querySelectorAll('[name="tipos"]'), function (c) { return c.checked; }).map(function (c) { return c.value; });
      var defPers;   // undefined = não mexe na definição gravada (quem não é ADMINISTRADOR)
      if (construtorLigado) {
        defPers = window.RGConstrutor.definicao(); var errD = window.RGConstrutor.validar(); if (errD) { abaModal('cond'); alert_(errD); return; }
        // regra de evento gravada com as condições iguais às do evento: volta a rodar pelo evento (definição vazia)
        if (f.evento.value !== 'PERSONALIZADA' && Number(f.codigo.value) && baseModelo !== null && JSON.stringify(defPers) === baseModelo) defPers = null;
      }
      var bt = form.querySelector('[type="submit"]'); if (bt) bt.disabled = true;
      GPNcAdmin.gravar('salvar', { codigo: Number(f.codigo.value) || 0, evento: f.evento.value, nome: f.nome.value.trim(), ativo: f.repeticao.value === 'D' ? 0 : 1, dias: Number(f.dias.value) || 0,
        repetir: f.repeticao.value === 'N' ? (Number(f.repetir.value) || 0) : (f.repeticao.value === 'D' ? (atual && atual.repetir || 0) : Number(f.repeticao.value)), escalar: Number(f.escalar.value) || 0, para_padrao: f.para_padrao.checked ? 1 : 0, para_secundario: f.para_secundario.checked && !form.querySelector('[data-rg-dest2-box]').hidden ? 1 : 0,
        para_lista: f.para_lista.checked ? 1 : 0, para_grupo: f.para_grupo.checked ? 1 : 0, tipos: tipos.join(','), assunto: f.assunto.value.trim(), texto: f.texto.value.trim(), definicao: defPers, destinos: destinos.map(function (d) { return { tipo: d.tipo, codigo: d.codigo }; }) })
        .then(function () { window.bootstrap.Modal.getInstance(modalEl).hide(); GPNcAdmin.aviso(TX.gravada, 'success'); recarregar(); })
        .catch(function (e) { if (bt) bt.disabled = false; GPNcAdmin.aviso('', ''); if (/destinat|condi|fonte|campo/i.test(e.message)) abaModal('cond'); alert_(e.message); });
    });
    form.querySelector('[data-rg-modelo]').addEventListener('click', function () {
      var c = Number(form.elements.codigo.value); if (!c) { alert_(TX.salvar_antes); return; }
      var md = document.getElementById('rgModelo'), info = md.querySelector('[data-md-info]'), fr = md.querySelector('[data-md-frame]');
      info.textContent = TX.calculando; fr.srcdoc = '';
      window.bootstrap.Modal.getOrCreateInstance(md).show();
      GPNcAdmin.gravar('modelo', { codigo: c, assunto: form.elements.assunto.value.trim(), texto: form.elements.texto.value.trim() }).then(function (x) {
        info.textContent = TX.md_info.replace('%a', x.assunto).replace('%p', x.para).replace('%i', x.itens).replace('%n', x.pessoas);
        fr.srcdoc = x.html;
      }).catch(function (e) { info.textContent = e.message; });
    });
    form.querySelector('[data-rg-previa-form]').addEventListener('click', function () {
      var c = Number(form.elements.codigo.value); if (!c) { alert_(TX.salvar_antes); return; } previa(atual);
    });
  }
  // mensagem dentro do modal de edição (o aviso do topo fica atrás do modal)
  function alert_(msg) {
    var r = form.querySelector('[data-rg-rodape]'); r.className = 'small me-auto text-danger'; r.textContent = msg;
    // não gravou (validação ou erro): o rodapé do portal sai de "Salvando" e volta para "Alterações não salvas"
    // (depois do "Salvando" que o portal marca no mesmo envio do formulário)
    setTimeout(function () { try { if (window.top.greenPortalFooterStatus) window.top.greenPortalFooterStatus('editing'); } catch (e) { /* outro endereço */ } }, 50);
    setTimeout(function () { r.className = 'small text-muted me-auto'; r.textContent = ''; }, 6000);
  }

  // Prévia
  var pvEl = document.getElementById('rgPrevia');
  function previa(r) {
    if (!r) return;
    pvEl.querySelector('[data-pv-regra]').textContent = '#' + r.codigo + ' ' + r.nome;
    var corpo = pvEl.querySelector('[data-pv-corpo]');
    corpo.innerHTML = '<div class="small text-muted"><span class="spinner-border spinner-border-sm me-1"></span>' + esc(TX.calculando) + '</div>';
    window.bootstrap.Modal.getOrCreateInstance(pvEl).show();
    GPNcAdmin.gravar('previa', { codigo: r.codigo }).then(function (x) {
      var s = x.resumo || {};
      if (!s.avisos) { corpo.innerHTML = '<div class="alert alert-info py-2 small mb-0">' + esc(TX.nada) + '</div>'; return; }
      var num = function (v, rot, cls) { return '<div class="col-auto pe-4"><div class="rg-previa-num ' + (cls || '') + '">' + Number(v).toLocaleString() + '</div><div class="small text-muted">' + esc(rot) + '</div></div>'; };
      var h = '<div class="row g-2 mb-2">' + num(s.itens, TX.itens) + num(s.avisos, TX.avisos) + num(s.pessoas, TX.pessoas) + (s.externos ? num(s.externos, TX.externos) : '')
        + (s.sem_email ? num(s.sem_email, TX.sem_email, 'text-danger') : '') + (s.superior ? num(s.superior, TX.superior) : '') + '</div>' + (x.limite ? '<div class="small text-warning-emphasis mb-2">' + esc(TX.limite) + '</div>' : '');
      h += '<div class="row g-3"><div class="col-lg-5"><div class="fw-semibold small mb-1">' + esc(TX.por_pessoa) + '</div><table class="table table-sm small mb-0"><thead><tr><th>' + esc(TX.pessoa) + '</th><th>' + esc(TX.email) + '</th><th class="text-end">' + esc(TX.itens) + '</th></tr></thead><tbody>';
      (x.pessoas || []).forEach(function (p) { h += '<tr><td>' + esc(p.nome) + (p.externo ? ' <span class="badge text-bg-light">' + esc(TX.fornecedor) + '</span>' : '') + '</td><td' + (p.email ? '' : ' class="text-danger"') + '>' + esc(p.email || TX.sem_email) + '</td><td class="text-end">' + Number(p.itens) + '</td></tr>'; });
      h += '</tbody></table></div><div class="col-lg-7"><div class="fw-semibold small mb-1">' + esc(TX.exemplos) + '</div><table class="table table-sm small mb-0"><thead><tr><th>' + esc(TX.pessoa) + '</th><th>' + esc(TX.aviso) + '</th><th>' + esc(TX.via) + '</th><th>' + esc(TX.vez) + '</th></tr></thead><tbody>';
      (x.linhas || []).forEach(function (l) { h += '<tr><td>' + esc(l.nome) + '</td><td><div>' + esc(l.titulo) + '</div><div class="text-muted">' + esc(l.texto) + '</div></td><td>' + esc(TX['via_' + l.via] || l.via) + '</td><td>' + Number(l.vez) + 'ª</td></tr>'; });
      corpo.innerHTML = h + '</tbody></table></div></div>';
    }).catch(function (e) { corpo.innerHTML = '<div class="alert alert-danger py-2 small mb-0">' + esc(e.message) + '</div>'; });
  }

  // ações da linha (botões da barra → botões escondidos da linha selecionada)
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-regra-editar],[data-regra-ligar],[data-regra-previa],[data-regra-excluir]'); if (!b) return;
    var r = regraDe(b); if (!r) return;
    if (b.hasAttribute('data-regra-editar')) abrir(r);
    else if (b.hasAttribute('data-regra-previa')) previa(r);
    else if (b.hasAttribute('data-regra-ligar')) {
      var lig = Number(b.getAttribute('data-regra-ligar'));
      GPNcAdmin.gravar('ativar', { codigo: r.codigo, ativo: lig }).then(function () { GPNcAdmin.aviso(lig ? TX.ligada : TX.desligada, 'success'); recarregar(); }).catch(function (e) { GPNcAdmin.aviso(e.message, 'danger'); });
    } else if (b.hasAttribute('data-regra-excluir')) {
      GPNcAdmin.confirmar(TX.excluir_t, TX.excluir_q.replace('%s', r.nome), function () {
        GPNcAdmin.gravar('excluir', { codigo: r.codigo }).then(function () { GPNcAdmin.aviso(TX.excluida, 'success'); recarregar(); }).catch(function (e) { GPNcAdmin.aviso(e.message, 'danger'); });
      });
    }
  });
  // Excluir na barra com uma regra do legado selecionada: a linha não tem o botão escondido → explica
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-grid-acao-linha="excluir"]'); if (!b) return;
    var tr = document.querySelector('tr[data-regra].selected'); if (tr && !tr.querySelector('[data-regra-excluir]')) GPNcAdmin.aviso(TX.excluir_leg, 'warning');
  }, true);
  var rest = document.querySelector('[data-k-restaurar]');
  if (rest) rest.addEventListener('click', function () {
    var m = Number(form.elements.codigo.value) ? (atual && atual.modelo) : MOD[form.elements.evento.value];
    if (m && window.RGConstrutor) { window.RGConstrutor.carregar(m); window.RGConstrutor.mostrar(); }
  });
  // 28/11/2026: Mostrar Todas / Ligadas / Desligadas (filtro por grupo do grid; o × do selo na barra também limpa)
  var secGrid = document.querySelector('.rg-grid-fragment'), botoesMostrar = document.querySelectorAll('[data-rg-mostrar]');
  var marcarMostrar = function (v) { Array.prototype.forEach.call(botoesMostrar, function (b) { b.classList.toggle('active', b.getAttribute('data-rg-mostrar') === v); }); };
  Array.prototype.forEach.call(botoesMostrar, function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-rg-mostrar');
      if (secGrid) secGrid.dispatchEvent(new CustomEvent('grid-local-grupo', { detail: { valor: v, rotulo: v ? b.textContent.trim() : '' } }));
      marcarMostrar(v);
    });
  });
  if (secGrid) secGrid.addEventListener('click', function (ev) { if (ev.target.closest('.grid-local-grupo-aviso')) marcarMostrar(''); });
  var novaP = document.querySelector('[data-regra-nova-pers]');
  if (novaP) novaP.addEventListener('click', function () { abrir({ codigo: 0, evento: 'PERSONALIZADA', ativo: 0, destinos: [], definicao: null }); });
  var nova = document.querySelector('[data-regra-nova]');
  if (nova) nova.addEventListener('click', function (ev) { ev.preventDefault(); abrir({ codigo: 0, evento: Object.keys(EV).filter(function (k) { return EV[k].disponivel; })[0] || Object.keys(EV)[0], ativo: 0, destinos: [] }); });
}());
</script>
<?php endif; ?>
</body></html>
