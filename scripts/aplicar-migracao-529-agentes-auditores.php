<?php
declare(strict_types=1);

/*
 * Migração 529 (17/12/2026, lote lg852) — Administração › Agentes auditores (o ADMINISTRADOR aplica os agentes pela tela).
 *  Banco de cada empresa: iso_auditor_config (alerta por agente + quem fica de fora), iso_auditor_config_hist, iso_auditor_pedido
 *  (Simular / Rodar agora da tela) e views. A configuração de alerta que estava em arquivo (alertas.ok + alertas_bancos.json) vira
 *  linha da tabela nas empresas com o agente ligado (MODELO: com alerta; Crown: sem alerta, sem o #1).
 *  Universal: menu (só ADMINISTRADOR, PermissaoTransacao::MENUS_SO_ADMIN), ajuda da tela e das 3 janelas PT/EN/ES, Guia e o serviço
 *  AUDITOR_PEDIDOS (trilha 2, a cada minuto) — cadastrado por último.
 * Uso: php scripts\aplicar-migracao-529-agentes-auditores.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/AuditorIso14001.php';
require_once dirname(__DIR__) . '/classes/AuditorHomologacao.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/529_agentes_auditores.php';
$rel = ['ok' => true, 'migracao' => '529', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => [], 'guia' => []];
$raiz = dirname(__DIR__);
$geral = is_file($raiz . '/storage/auditor_iso14001/alertas.ok');
$json = is_file($raiz . '/storage/auditor_iso14001/alertas_bancos.json') ? (json_decode((string)file_get_contents($raiz . '/storage/auditor_iso14001/alertas_bancos.json'), true) ?: []) : [];
$AGS = ['ISO14001' => AuditorIso14001::TIPO, 'HOMOLOGACAO' => AuditorHomologacao::TIPO];

// 1. menu e ajuda
try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $m = $def['menu'];
    $ref = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $m['ref']]);
    if (!$ref) throw new RuntimeException('menu ' . $m['ref'] . ' não existe');
    $ref = array_change_key_case($ref);
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $m['codigo']]);
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? null, 'codigo' => $m['codigo'], 'label' => $m['label'], 'label_pt' => $m['label_pt'],
        'label_en' => $m['label_en'], 'label_es' => $m['label_es'], 'url' => $m['url'], 'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 0) + $m['ordem_extra'], 'icone' => $m['icone'], 'ativo' => 1];
    if ($simular) $rel['universal']['menu'] = $existe ? 'já existe (será atualizado)' : 'será criado em Administração (só ADMINISTRADOR)';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['universal']['menu'] = 'codmenu ' . $g['codmenu'] . ', replicado em ' . count($g['empresas']) . ' empresa(s)'; }
    foreach ($def['ajuda'] as $a) {
        $tr = $a['transacao'];
        $atual = null; foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['transacao'], $tr) === 0) $atual = $x; }
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $a['titulo'][$i]; $d['texto_' . $lg] = $a[$lg]; }
        if ($simular) $rel['universal']['ajuda'][$tr] = $atual ? 'será atualizada' : 'será incluída';
        elseif ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d); $rel['universal']['ajuda'][$tr] = 'atualizada'; }
        else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr] + $d); $rel['universal']['ajuda'][$tr] = 'incluída'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 2. bancos das empresas
foreach (EmpresasBancos::lista($env) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        if (!MigracaoCrud::existe($pdo, 'iso_auditor_achado')) { $rel['bancos'][$banco] = ['aviso' => 'sem a migração 527']; continue; }
        foreach ($def['ddl'] as $t => $ddl) {
            if (MigracaoCrud::existe($pdo, $t)) $info[$t] = 'já existe';
            elseif ($simular) $info[$t] = 'será criada';
            else { $pdo->exec($ddl); $info[$t] = 'criada'; }
        }
        if (!$simular) foreach ($def['views'] as $sql) $pdo->exec($sql);
        $cfg = IaConfiguracao::ler($pdo);
        $temCfg = MigracaoCrud::existe($pdo, 'iso_auditor_config');
        foreach ($AGS as $cod => $tipo) {
            $ligado = $cfg['INSTALADA'] && !in_array($tipo, $cfg['AGENTES_DESLIGADOS'], true);
            $ja = $temCfg ? array_values(array_filter(MigracaoCrud::selecionar($pdo, 'vw_iso_auditor_config', ['AGENTE' => $cod]), static fn($x) => strtoupper((string)array_change_key_case($x, CASE_UPPER)['AGENTE']) === $cod)) : [];
            if ($ja) { $x = array_change_key_case($ja[0], CASE_UPPER); $info[$cod] = ($ligado ? 'ligado' : 'desligado') . ', alerta ' . ((int)$x['ALERTAS'] ? 'sim' : 'não') . ' (mantido)'; continue; }
            if (!$ligado) { $info[$cod] = 'desligado (sem configuração: alerta não)'; continue; }
            $e = is_array($json[$banco] ?? null) ? $json[$banco] : [];
            $al = $geral && ($e['alertas'] ?? true) !== false ? 1 : 0;
            $exc = implode(',', array_map('intval', (array)($e['excluir'] ?? [])));
            $info[$cod] = 'ligado, alerta ' . ($al ? 'sim' : 'não') . ($exc !== '' ? ', fora: #' . str_replace(',', ', #', $exc) : '') . ($simular ? ' (será gravado)' : ' (gravado do arquivo)');
            if (!$simular) {
                MigracaoCrud::inserir($pdo, 'iso_auditor_config', ['AGENTE' => $cod, 'ALERTAS' => $al, 'EXCLUIR' => $exc, 'ALTERADO_POR' => 1, 'ALTERADO_POR_NOME' => 'Migração 529', 'ALTERADO_EM' => date('Y-m-d H:i:s')]);
                MigracaoCrud::inserir($pdo, 'iso_auditor_config_hist', ['AGENTE' => $cod, 'ACAO' => 'MIGRACAO', 'ANTES' => 'arquivo alertas.ok / alertas_bancos.json', 'DEPOIS' => 'alerta ' . ($al ? 'sim' : 'não') . ($exc !== '' ? '; fora ' . $exc : ''), 'CODUSUARIO' => 1, 'NOME_USUARIO' => 'Migração 529', 'EM' => date('Y-m-d H:i:s')]);
            }
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['falha'] = 'ERRO: ' . $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

// 3. Guia
try {
    $g = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($g);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $idx = null; $mod = '';
    foreach ($def['guia_modulos'] as $cand) { foreach ($doc['modulos'] as $i => $mm) if ($mm['id'] === $cand) { $idx = $i; $mod = $cand; break 2; } }
    if ($idx === null) throw new RuntimeException('assunto do Guia não encontrado');
    $tela = $def['guia_tela']; $tela['assunto'] = $mod;
    $nova = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$tela]]]])['modulos'][0]['telas'][0] ?? null;
    if (!$nova) throw new RuntimeException('Sobre esta tela inválida (limites do Guia)');
    $achou = null; foreach ($doc['modulos'][$idx]['telas'] as $k => $t) if (array_intersect(array_map('strtolower', $nova['chaves']), array_map('strtolower', $t['chaves']))) { $achou = $k; break; }
    if ($achou === null) { $doc['modulos'][$idx]['telas'][] = $nova; $rel['guia']['sobre_esta_tela'] = 'incluída em "' . $mod . '"'; } else $rel['guia']['sobre_esta_tela'] = 'já existe (mantida)';
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 529', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 529: Administração › Agentes auditores.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 4. serviço dos pedidos, por último
try {
    $u = (new MenuCatalogoService($env))->universal(); $s = $def['servico'];
    if (!$rel['ok']) $rel['universal']['servico'] = 'não cadastrado: houve erro antes (rode de novo depois de corrigir)';
    else {
        $ja = null; foreach (MigracaoCrud::selecionar($u, 'orq_servicos', ['codigo' => $s['codigo']]) as $x) if (strtoupper((string)(array_change_key_case($x)['codigo'] ?? '')) === $s['codigo']) $ja = $x;
        if ($ja) $rel['universal']['servico'] = $s['codigo'] . ' já cadastrado (mantido)';
        elseif ($simular) $rel['universal']['servico'] = $s['codigo'] . ' será cadastrado (trilha 2, a cada minuto)';
        else { MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($s, array_flip(MigracaoCrud::colunas($u, 'orq_servicos')))); $rel['universal']['servico'] = $s['codigo'] . ' cadastrado (trilha 2, a cada minuto)'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['servico'] = 'ERRO: ' . $e->getMessage(); }

if (!is_file($raiz . '/principal/agentes_auditores.php')) $rel['avisos'][] = 'principal/agentes_auditores.php não encontrado';
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
