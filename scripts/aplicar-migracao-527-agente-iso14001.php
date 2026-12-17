<?php
declare(strict_types=1);

/*
 * Migração 527 (17/12/2026, lote lg840) — Agente Auditor ISO 14001.
 *  Banco de cada empresa: tabelas iso_auditor_achado / iso_auditor_execucao (+ views); permissão da tela nova (visualizar total e
 *  editar) para os perfis ADM DA EMPRESA; o agente (tipo AUDITOR_ISO14001 do quadro Agentes de IA) começa DESLIGADO em todas as
 *  empresas menos a MODELO (decisão: nenhum alerta a pessoas reais sem combinar; o ADMINISTRADOR liga por empresa em Consumo de IA).
 *  Universal: menu Administração › Agente ISO 14001 (depois de Consumo de IA), serviço AUDITOR_ISO14001 no orquestrador
 *  (trilha 3 = Agendador do Windows, todo dia às 06:40), ajuda da tela e das janelas (PT/EN/ES) e "Sobre esta tela" no Guia.
 *  Os alertas só saem depois do arquivo storage/auditor_iso14001/alertas.ok (criado num lote seguinte, depois da conferência).
 * Uso: php scripts\aplicar-migracao-527-agente-iso14001.php [--simular] [--banco=gmodelo_dbp]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/AuditorIso14001.php';

date_default_timezone_set('America/Sao_Paulo');
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = []; foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/527_agente_iso14001.php';
$rel = ['ok' => true, 'migracao' => '527', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => [], 'guia' => []];
$LIGADO = ['gmodelo_dbp'];

// 1. universal: menu (replica nas empresas), serviço e ajuda
try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $m = $def['menu'];
    $ref = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $m['ref']]);
    if (!$ref) throw new RuntimeException('menu ' . $m['ref'] . ' não existe no universal');
    $ref = array_change_key_case($ref);
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $m['codigo']]);
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? null, 'codigo' => $m['codigo'], 'label' => $m['label'], 'label_pt' => $m['label_pt'],
        'label_en' => $m['label_en'], 'label_es' => $m['label_es'], 'url' => $m['url'], 'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 0) + 1, 'icone' => $m['icone'], 'ativo' => 1];
    if ($simular) $rel['universal']['menu'] = $existe ? 'já existe (será atualizado)' : 'será criado em Administração, depois de Consumo de IA';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['universal']['menu'] = 'codmenu ' . $g['codmenu'] . ', replicado em ' . count($g['empresas']) . ' empresa(s)';
        $err = array_filter($g['empresas'], static fn($x) => is_string($x) && str_starts_with($x, 'ERRO')); if ($err) $rel['avisos'][] = 'menu: ' . json_encode($err, JSON_UNESCAPED_UNICODE); }

    $s = $def['servico'];
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe (migração 352): serviço não cadastrado';
    else {
        $ja = null; foreach (MigracaoCrud::selecionar($u, 'orq_servicos', ['codigo' => $s['codigo']]) as $x) if (strtoupper((string)(array_change_key_case($x)['codigo'] ?? '')) === $s['codigo']) $ja = $x;
        if ($ja) $rel['universal']['servico'] = $s['codigo'] . ' já cadastrado (mantido)';
        elseif ($simular) $rel['universal']['servico'] = $s['codigo'] . ' será cadastrado (trilha 3, todo dia às 06:40)';
        else { MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($s, array_flip(MigracaoCrud::colunas($u, 'orq_servicos')))); $rel['universal']['servico'] = $s['codigo'] . ' cadastrado (trilha 3, todo dia às 06:40)'; }
    }

    $grava = static function (array $a) use ($u, $simular, &$rel): void {
        $tr = $a['transacao'];
        $atual = null; foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['transacao'], $tr) === 0) $atual = $x; }
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $a['titulo'][$i]; $d['texto_' . $lg] = $a[$lg]; }
        if ($simular) { $rel['universal']['ajuda'][$tr] = $atual ? 'será atualizada' : 'será incluída'; return; }
        if ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d); $rel['universal']['ajuda'][$tr] = 'atualizada'; }
        else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr] + $d); $rel['universal']['ajuda'][$tr] = 'incluída'; }
    };
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['avisos'][] = 'ajuda_transacoes não existe';
    else { $grava($def['ajuda']); foreach ($def['janelas'] as $j) $grava($j); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 2. bancos das empresas
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $nova = !MigracaoCrud::existe($pdo, 'iso_auditor_achado');
        foreach ($def['ddl'] as $t => $ddl) {
            if (MigracaoCrud::existe($pdo, $t)) $info[$t] = 'já existe';
            elseif ($simular) $info[$t] = 'será criada';
            else { $pdo->exec($ddl); $info[$t] = 'criada'; }
        }
        if (!$simular) foreach ($def['views'] as $v => $sql) $pdo->exec($sql);
        $info['views'] = $simular ? 'serão criadas' : 'criadas/recriadas';

        // permissão dos ADM DA EMPRESA na tela nova (só inclui; não mexe em permissão que já exista)
        $menu = $simular ? null : MigracaoCrud::primeiro($pdo, 'menus', ['codigo' => $def['menu']['codigo']]);
        $perfis = array_values(array_filter(MigracaoCrud::selecionar($pdo, 'perfis'), static function ($p) use ($def) {
            $c = strtoupper(trim((string)preg_replace('/[\s_-]+/', ' ', (string)(array_change_key_case($p)['codigo'] ?? ''))));
            return in_array($c, array_map(static fn($x) => strtoupper(str_replace('_', ' ', $x)), $def['perfis_adm']), true);
        }));
        $info['perfis_adm'] = count($perfis);
        if ($simular) $info['permissao'] = count($perfis) . ' perfil(is) ADM DA EMPRESA recebem a tela (visualizar total, editar)';
        elseif (!$menu) $info['permissao'] = 'AVISO: menu ainda não replicado neste banco';
        else {
            $cm = (int)array_change_key_case($menu)['codmenu']; $cols = MigracaoCrud::colunas($pdo, 'permissoes'); $n = 0;
            foreach ($perfis as $p) {
                $cp = (int)array_change_key_case($p)['codperfil'];
                $tem = false; foreach (MigracaoCrud::selecionar($pdo, 'permissoes', ['codperfil' => $cp]) as $x) if ((int)array_change_key_case($x)['codmenu'] === $cm) $tem = true;
                if ($tem) continue;
                $f = array_intersect_key(['pode_visualizar' => 1, 'pode_visualizar_total' => 1, 'pode_editar' => 1, 'pode_exportar_excel' => 1], array_flip($cols));
                MigracaoCrud::inserir($pdo, 'permissoes', ['codperfil' => $cp, 'codmenu' => $cm] + $f); $n++;
            }
            $info['permissao'] = $n . ' perfil(is) ADM DA EMPRESA receberam a tela';
        }

        // agente desligado nas empresas reais enquanto ele nunca rodou nelas (depois vale o que o ADMINISTRADOR escolher).
        // lg841: a 1ª aplicação (lg840) criou as tabelas mas não desligou (sp_ia_config_salvar exige usuário): por isso o critério é
        // "nenhuma execução registrada", não "tabela nova".
        $cfg = IaConfiguracao::ler($pdo);
        // lg842: o orquestrador rodou o serviço logo após o cadastro (06:40 de hoje já tinha passado) e gravou achados nas empresas
        // reais. Enquanto não existir storage/auditor_iso14001/desligado_inicial.ok, o agente é desligado em toda empresa fora de
        // $LIGADO e os achados/execuções gravados nela são apagados (são só saída do agente, criados hoje). Depois do arquivo, vale a escolha do ADMINISTRADOR.
        $marca = dirname(__DIR__) . '/storage/auditor_iso14001/desligado_inicial.ok';
        $nAch = MigracaoCrud::existe($pdo, 'iso_auditor_achado') ? (int)$pdo->query('SELECT COUNT(*) FROM `iso_auditor_achado`')->fetchColumn() : 0;
        $nExe = MigracaoCrud::existe($pdo, 'iso_auditor_execucao') ? (int)$pdo->query('SELECT COUNT(*) FROM `iso_auditor_execucao`')->fetchColumn() : 0;
        $info['gravados_antes'] = $nAch . ' achado(s), ' . $nExe . ' execução(ões)';
        if (!$cfg['INSTALADA']) $info['agente'] = 'sem ia_config (migração 435): o serviço trata como desligado';
        elseif (in_array($banco, $LIGADO, true)) $info['agente'] = 'ligado (empresa de teste)';
        elseif (is_file($marca)) $info['agente'] = in_array(AuditorIso14001::TIPO, $cfg['AGENTES_DESLIGADOS'], true) ? 'desligado (mantido)' : 'ligado (escolha do ADMINISTRADOR, mantida)';
        elseif ($simular) $info['agente'] = 'será desligado' . ($nAch + $nExe ? ' e os ' . $nAch . ' achado(s) / ' . $nExe . ' execução(ões) gravados hoje serão apagados' : '');
        else {
            if ($nAch + $nExe) { $pdo->exec('TRUNCATE TABLE `iso_auditor_achado`'); $pdo->exec('TRUNCATE TABLE `iso_auditor_execucao`'); $info['limpeza'] = 'apagados ' . $nAch . ' achado(s) e ' . $nExe . ' execução(ões) gravados hoje antes do desligamento'; }
            if (in_array(AuditorIso14001::TIPO, $cfg['AGENTES_DESLIGADOS'], true)) { $info['agente'] = 'desligado (já estava)'; goto fimAgente; }
            $off = array_values(array_unique(array_merge($cfg['AGENTES_DESLIGADOS'], [AuditorIso14001::TIPO]))); sort($off);
            IaConfiguracao::salvar($pdo, 'AGENTES_DESLIGADOS', implode(',', $off), 'Migração 527: o Agente ISO 14001 começa desligado; ligar em Consumo de IA › Agentes de IA quando combinado com a empresa', 1, 'Migração 527 (ADMINISTRADOR)');
            $info['agente'] = 'desligado (ligar em Consumo de IA › Agentes de IA)';
            fimAgente:
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['falha'] = 'ERRO: ' . $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

if (!$simular && $rel['ok']) { $m = dirname(__DIR__) . '/storage/auditor_iso14001/desligado_inicial.ok'; @mkdir(dirname($m), 0775, true); if (!is_file($m)) { file_put_contents($m, date('c') . " migração 527 (lg842): agente desligado nas empresas fora da MODELO\n"); $rel['marca'] = 'desligamento inicial feito (storage/auditor_iso14001/desligado_inicial.ok)'; } }

// 3. Guia do usuário
try {
    $g = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($g);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas (' . ($ras['alterado_por'] ?? '?') . '). Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $idx = null; $mod = '';
    foreach ($def['guia_modulos'] as $cand) { foreach ($doc['modulos'] as $i => $mm) if ($mm['id'] === $cand) { $idx = $i; $mod = $cand; break 2; } }
    if ($idx === null) throw new RuntimeException('assunto do Guia não encontrado (' . implode(', ', $def['guia_modulos']) . ')');
    $tela = $def['guia_tela']; $tela['assunto'] = $mod;
    $nova = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$tela]]]])['modulos'][0]['telas'][0] ?? null;
    if (!$nova) throw new RuntimeException('Sobre esta tela inválida (limites do Guia)');
    $achou = null; foreach ($doc['modulos'][$idx]['telas'] as $k => $t) if (array_intersect(array_map('strtolower', $nova['chaves']), array_map('strtolower', $t['chaves']))) { $achou = $k; break; }
    if ($achou === null) { $doc['modulos'][$idx]['telas'][] = $nova; $rel['guia']['sobre_esta_tela'] = 'incluída em "' . $mod . '"'; }
    else $rel['guia']['sobre_esta_tela'] = 'já existe (mantida)';
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será salvo no rascunho e publicado como nova versão';
    else {
        $autor = ['nome' => 'Migração 527', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
        $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 527: Agente ISO 14001 (achados de auditoria).', $autor);
        $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?');
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $e->getMessage(); }

if (!is_file(dirname(__DIR__) . '/principal/agente_iso14001.php')) $rel['avisos'][] = 'principal/agente_iso14001.php não encontrado';
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
