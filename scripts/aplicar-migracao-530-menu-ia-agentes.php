<?php
declare(strict_types=1);

/*
 * Migração 530 (17/12/2026, lote lg853) — menu "IA e agentes" e ajudas dos agentes.
 *  Universal: cria o grupo IA_AGENTES (logo depois de Administração) e MOVE para ele Consumo de IA, Agentes auditores, Agente ISO 14001,
 *  Agente de Homologação, Sugestões de risco (IA) e Prompts de IA (o codmenu e o código não mudam: as permissões continuam valendo;
 *  replicado nas empresas). O relatório guarda o pai anterior de cada tela (para desfazer, se preciso).
 *  Ajuda PT/EN/ES reescrita (AGENTE_ISO14001, AGENTE_HOMOLOGACAO, AGENTES_AUDITORES, modal_isoDetalhe); descrição dos serviços com o
 *  caminho novo; "Sobre esta tela" do Guia das 3 telas substituída (nova versão publicada).
 * Uso: php scripts\aplicar-migracao-530-menu-ia-agentes.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/530_menu_ia_agentes.php';
$rel = ['ok' => true, 'migracao' => '530', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menu' => [], 'ajuda' => [], 'servicos' => [], 'guia' => []];

$cat = new MenuCatalogoService($env); $u = $cat->universal();
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// menu pelo código exato (o filtro do CRUD pode comparar com LIKE)
$menu = static function (string $codigo) use ($u): ?array {
    foreach (MigracaoCrud::selecionar($u, 'menus', ['codigo' => $codigo]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['codigo'], $codigo) === 0) return $x; }
    return null;
};
$porId = static function (int $cod) use ($u): ?array { $x = MigracaoCrud::primeiro($u, 'menus', ['codmenu' => $cod]); return $x ? array_change_key_case($x) : null; };

// 1. menu
try {
    $g = $def['grupo'];
    $ref = $menu($g['depois_de']);
    if (!$ref) throw new RuntimeException('menu ' . $g['depois_de'] . ' não existe');
    $grupo = $menu($g['codigo']);
    $dadosG = ['codmenu_pai' => $ref['codmenu_pai'] ?? null, 'modulo' => (string)($ref['modulo'] ?? ''), 'codigo' => $g['codigo'], 'label' => $g['label'], 'label_pt' => $g['label_pt'], 'label_en' => $g['label_en'],
        'label_es' => $g['label_es'], 'url' => '', 'nivel' => (int)($ref['nivel'] ?? 1), 'ordem' => (int)($ref['ordem'] ?? 0), 'icone' => $g['icone'], 'ativo' => 1];
    if ($simular) { $rel['menu']['grupo'] = ($grupo ? 'já existe' : 'será criado') . ' "' . $g['label_pt'] . '" logo depois de ' . $g['depois_de'] . ' (ordem ' . $dadosG['ordem'] . ')'; $codGrupo = $grupo ? (int)$grupo['codmenu'] : 0; }
    else { $r = $cat->gravar($dadosG, $grupo ? (int)$grupo['codmenu'] : null); $codGrupo = (int)$r['codmenu'];
        $err = array_filter($r['empresas'], static fn($x) => str_starts_with((string)$x, 'ERRO'));
        $rel['menu']['grupo'] = 'codmenu ' . $codGrupo . ', replicado em ' . count($r['empresas']) . ' empresa(s)' . ($err ? '; ERROS: ' . json_encode($err, JSON_UNESCAPED_UNICODE) : ''); if ($err) $rel['ok'] = false; }
    foreach ($def['itens'] as $codigo => $ordem) {
        $m = $menu($codigo);
        if (!$m) { $rel['menu']['itens'][$codigo] = 'não existe no catálogo (ignorado)'; continue; }
        $pai = (int)($m['codmenu_pai'] ?? 0) > 0 ? $porId((int)$m['codmenu_pai']) : null;
        $antes = ($pai['codigo'] ?? '(raiz)') . ' / ordem ' . (int)$m['ordem'];
        if ($codGrupo && (int)($m['codmenu_pai'] ?? 0) === $codGrupo && (int)$m['ordem'] === $ordem) { $rel['menu']['itens'][$codigo] = 'já está em ' . $g['codigo']; continue; }
        if ($simular) { $rel['menu']['itens'][$codigo] = 'sai de ' . $antes . ' → ' . $g['codigo'] . ' / ordem ' . $ordem; continue; }
        $d = $m; $d['codmenu_pai'] = $codGrupo; $d['nivel'] = $dadosG['nivel'] + 1; $d['ordem'] = $ordem; unset($d['codmenu']);
        $r = $cat->gravar($d, (int)$m['codmenu']);
        $err = array_filter($r['empresas'], static fn($x) => str_starts_with((string)$x, 'ERRO'));
        if ($err) $rel['ok'] = false;
        $rel['menu']['itens'][$codigo] = 'movido (antes: ' . $antes . ')' . ($err ? '; ERROS: ' . json_encode($err, JSON_UNESCAPED_UNICODE) : '');
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['menu']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 2. ajuda
try {
    foreach ($def['ajuda'] as $a) {
        $tr = $a['transacao'];
        $atual = null; foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['transacao'], $tr) === 0) $atual = $x; }
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $a['titulo'][$i]; $d['texto_' . $lg] = $a['texto'][$lg]; }
        if ($simular) { $rel['ajuda'][$tr] = ($atual ? 'será reescrita' : 'será incluída') . ' (' . mb_strlen(strip_tags($a['texto']['pt'])) . ' caracteres em PT)'; continue; }
        if ($atual) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d); else MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr] + $d);
        $rel['ajuda'][$tr] = $atual ? 'reescrita' : 'incluída';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 3. descrição dos serviços
try {
    foreach ($def['servicos'] as $sv) {
        $x = null; foreach (MigracaoCrud::selecionar($u, 'orq_servicos', ['codigo' => $sv]) as $y) { $y = array_change_key_case($y); if (strcasecmp((string)$y['codigo'], $sv) === 0) $x = $y; }
        if (!$x) { $rel['servicos'][$sv] = 'não cadastrado (ignorado)'; continue; }
        $nova = strtr((string)($x['descricao'] ?? ''), $def['caminhos']);
        if ($nova === (string)($x['descricao'] ?? '')) { $rel['servicos'][$sv] = 'nada a mudar'; continue; }
        if ($simular) { $rel['servicos'][$sv] = 'descrição com o caminho novo'; continue; }
        MigracaoCrud::atualizar($u, 'orq_servicos', ['codigo' => $sv], ['descricao' => $nova]); $rel['servicos'][$sv] = 'descrição atualizada';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['servicos']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 4. Guia — substitui o "Sobre esta tela" das 3 telas
try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    foreach ($def['guia'] as $gd) {
        $nova = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$gd['tela']]]]])['modulos'][0]['telas'][0] ?? null;
        if (!$nova) throw new RuntimeException('Sobre esta tela inválida: ' . $gd['tela']['chaves'][0]);
        $chav = array_map('strtolower', $nova['chaves']); $feito = false;
        foreach ($doc['modulos'] as $i => $mm) foreach ($mm['telas'] as $k => $t) {
            if ($feito || !array_intersect($chav, array_map('strtolower', $t['chaves']))) continue;
            $doc['modulos'][$i]['telas'][$k] = $nova; $feito = true; $rel['guia'][$gd['tela']['chaves'][0]] = 'substituída em "' . $mm['id'] . '"';
        }
        if (!$feito) {
            foreach ($gd['modulos'] as $cand) foreach ($doc['modulos'] as $i => $mm) if (!$feito && $mm['id'] === $cand) { $doc['modulos'][$i]['telas'][] = $nova; $feito = true; $rel['guia'][$gd['tela']['chaves'][0]] = 'incluída em "' . $cand . '"'; }
            if (!$feito) throw new RuntimeException('assunto do Guia não encontrado para ' . $gd['tela']['chaves'][0]);
        }
    }
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 530', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 530: menu IA e agentes; ajudas dos agentes auditores.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
