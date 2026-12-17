<?php
declare(strict_types=1);

/*
 * Migração 528 (17/12/2026, lote lg848) — Agente de Homologação de Fornecedores.
 *  Banco de cada empresa: coluna AGENTE (ISO14001 | HOMOLOGACAO) em iso_auditor_achado e iso_auditor_execucao (os achados atuais ficam
 *  ISO14001) e views refeitas; permissão da tela nova aos perfis ADM DA EMPRESA; o agente AUDITOR_HOMOLOGACAO começa DESLIGADO em
 *  toda empresa fora da MODELO (uma vez: storage/auditor_iso14001/desligado_inicial_hom.ok; depois vale a escolha do ADMINISTRADOR).
 *  Universal: menu Homologação de Fornecedores › Agente de Homologação (agente_iso14001.php?agente=HOM), ajuda PT/EN/ES, Guia e,
 *  POR ÚLTIMO (depois de desligar nas empresas — o orquestrador roda logo após o cadastro), o serviço AUDITOR_HOMOLOGACAO às 06:50.
 * Uso: php scripts\aplicar-migracao-528-agente-homologacao.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/AuditorHomologacao.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$def = require dirname(__DIR__) . '/database/528_agente_homologacao.php';
$rel = ['ok' => true, 'migracao' => '528', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => [], 'guia' => []];
$LIGADO = ['gmodelo_dbp'];
$marca = dirname(__DIR__) . '/storage/auditor_iso14001/desligado_inicial_hom.ok';
$TIPO = AuditorHomologacao::TIPO;

// 1. menu (replica nas empresas; precisa existir antes da permissão)
try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $m = $def['menu']; $ref = null;
    foreach (MigracaoCrud::selecionar($u, 'menus') as $x) { $x = array_change_key_case($x); if (str_ends_with(strtolower((string)($x['url'] ?? '')), $m['ref_url'])) { $ref = $x; break; } }
    if (!$ref) throw new RuntimeException('menu do painel da homologação (' . $m['ref_url'] . ') não encontrado no universal');
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $m['codigo']]);
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? null, 'codigo' => $m['codigo'], 'label' => $m['label'], 'label_pt' => $m['label_pt'],
        'label_en' => $m['label_en'], 'label_es' => $m['label_es'], 'url' => $m['url'], 'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 0) + 1, 'icone' => $m['icone'], 'ativo' => 1];
    if ($simular) $rel['universal']['menu'] = $existe ? 'já existe (será atualizado)' : 'será criado em ' . ($ref['modulo'] ?? '?') . ', depois de ' . ($ref['label'] ?? $ref['codigo'] ?? '?');
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['universal']['menu'] = 'codmenu ' . $g['codmenu'] . ', replicado em ' . count($g['empresas']) . ' empresa(s)';
        $err = array_filter($g['empresas'], static fn($x) => is_string($x) && str_starts_with($x, 'ERRO')); if ($err) $rel['avisos'][] = 'menu: ' . json_encode($err, JSON_UNESCAPED_UNICODE); }
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = $def['ajuda']; $tr = $a['transacao'];
        $atual = null; foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['transacao'], $tr) === 0) $atual = $x; }
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $a['titulo'][$i]; $d['texto_' . $lg] = $a[$lg]; }
        if ($simular) $rel['universal']['ajuda'] = $atual ? 'será atualizada' : 'será incluída';
        elseif ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d); $rel['universal']['ajuda'] = 'atualizada'; }
        else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr] + $d); $rel['universal']['ajuda'] = 'incluída'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 2. bancos das empresas
$jaFeito = is_file($marca);
foreach (EmpresasBancos::lista($env) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!MigracaoCrud::existe($pdo, 'iso_auditor_achado')) { $rel['bancos'][$banco] = ['aviso' => 'sem a migração 527']; continue; }
        foreach (['iso_auditor_achado' => 'CODACHADO', 'iso_auditor_execucao' => 'CODEXEC'] as $t => $pk) {
            if (in_array('agente', MigracaoCrud::colunas($pdo, $t), true)) $info[$t] = 'já tem AGENTE';
            elseif ($simular) $info[$t] = 'ganha a coluna AGENTE (atuais = ISO14001)';
            else { $pdo->exec("ALTER TABLE `$t` ADD COLUMN `AGENTE` VARCHAR(20) NOT NULL DEFAULT 'ISO14001' AFTER `$pk`, ADD KEY `ix_{$t}_agente` (`AGENTE`)"); $info[$t] = 'coluna AGENTE criada'; }
        }
        if (!$simular) { $pdo->exec('CREATE OR REPLACE VIEW `vw_iso_auditor_achado` AS SELECT * FROM `iso_auditor_achado`'); $pdo->exec('CREATE OR REPLACE VIEW `vw_iso_auditor_execucao` AS SELECT * FROM `iso_auditor_execucao`'); }
        $info['views'] = $simular ? 'serão refeitas' : 'refeitas';

        $menu = $simular ? null : MigracaoCrud::primeiro($pdo, 'menus', ['codigo' => $def['menu']['codigo']]);
        $alvos = array_map(static fn($x) => strtoupper(str_replace('_', ' ', $x)), $def['perfis_adm']);
        $perfis = array_values(array_filter(MigracaoCrud::selecionar($pdo, 'perfis'), static fn($p) => in_array(strtoupper(trim((string)preg_replace('/[\s_-]+/', ' ', (string)(array_change_key_case($p)['codigo'] ?? '')))), $alvos, true)));
        if ($simular) $info['permissao'] = count($perfis) . ' perfil(is) ADM DA EMPRESA recebem a tela';
        elseif (!$menu) $info['permissao'] = 'AVISO: menu ainda não replicado neste banco';
        else {
            $cm = (int)array_change_key_case($menu)['codmenu']; $cols = MigracaoCrud::colunas($pdo, 'permissoes'); $n = 0;
            foreach ($perfis as $p) {
                $cp = (int)array_change_key_case($p)['codperfil']; $tem = false;
                foreach (MigracaoCrud::selecionar($pdo, 'permissoes', ['codperfil' => $cp]) as $x) if ((int)array_change_key_case($x)['codmenu'] === $cm) $tem = true;
                if ($tem) continue;
                MigracaoCrud::inserir($pdo, 'permissoes', ['codperfil' => $cp, 'codmenu' => $cm] + array_intersect_key(['pode_visualizar' => 1, 'pode_visualizar_total' => 1, 'pode_editar' => 1, 'pode_exportar_excel' => 1], array_flip($cols))); $n++;
            }
            $info['permissao'] = $n . ' perfil(is) ADM DA EMPRESA receberam a tela';
        }

        $cfg = IaConfiguracao::ler($pdo);
        if (!$cfg['INSTALADA']) $info['agente'] = 'sem ia_config: o serviço trata como desligado';
        elseif (in_array($banco, $LIGADO, true)) $info['agente'] = 'ligado (empresa de teste)';
        elseif (in_array($TIPO, $cfg['AGENTES_DESLIGADOS'], true)) $info['agente'] = 'desligado (mantido)';
        elseif ($jaFeito) $info['agente'] = 'ligado (escolha do ADMINISTRADOR, mantida)';
        elseif ($simular) $info['agente'] = 'será desligado';
        else {
            $off = array_values(array_unique(array_merge($cfg['AGENTES_DESLIGADOS'], [$TIPO]))); sort($off);
            IaConfiguracao::salvar($pdo, 'AGENTES_DESLIGADOS', implode(',', $off), 'Migração 528: o Agente de Homologação começa desligado; ligar em Consumo de IA › Agentes de IA quando combinado com a empresa', 1, 'Migração 528 (ADMINISTRADOR)');
            $info['agente'] = 'desligado (ligar em Consumo de IA › Agentes de IA)';
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['falha'] = 'ERRO: ' . $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
if (!$simular && $rel['ok'] && !$jaFeito) { @mkdir(dirname($marca), 0775, true); file_put_contents($marca, date('c') . " migração 528: agente de homologação desligado fora da MODELO\n"); $rel['marca'] = 'desligamento inicial feito'; }

// 3. Guia do usuário
try {
    $g = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($g);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $idx = null; $mod = ''; $ids = array_map(static fn($mm) => $mm['id'], $doc['modulos']);
    foreach ($def['guia_modulos'] as $cand) { foreach ($doc['modulos'] as $i => $mm) if ($mm['id'] === $cand) { $idx = $i; $mod = $cand; break 2; } }
    if ($idx === null) throw new RuntimeException('assunto do Guia não encontrado; existentes: ' . implode(', ', $ids));
    $tela = $def['guia_tela']; $tela['assunto'] = $mod;
    $nova = $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$tela]]]])['modulos'][0]['telas'][0] ?? null;
    if (!$nova) throw new RuntimeException('Sobre esta tela inválida (limites do Guia)');
    $achou = null; foreach ($doc['modulos'][$idx]['telas'] as $k => $t) if (array_intersect(array_map('strtolower', $nova['chaves']), array_map('strtolower', $t['chaves']))) { $achou = $k; break; }
    if ($achou === null) { $doc['modulos'][$idx]['telas'][] = $nova; $rel['guia']['sobre_esta_tela'] = 'incluída em "' . $mod . '"'; } else $rel['guia']['sobre_esta_tela'] = 'já existe (mantida)';
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 528', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 528: Agente de Homologação de Fornecedores.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 4. serviço por último (o orquestrador roda logo após o cadastro: as empresas já estão desligadas)
try {
    $u = (new MenuCatalogoService($env))->universal(); $s = $def['servico'];
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe: serviço não cadastrado';
    elseif (!$rel['ok']) $rel['universal']['servico'] = 'não cadastrado: houve erro antes (rode o lote de novo depois de corrigir)';
    else {
        $ja = null; foreach (MigracaoCrud::selecionar($u, 'orq_servicos', ['codigo' => $s['codigo']]) as $x) if (strtoupper((string)(array_change_key_case($x)['codigo'] ?? '')) === $s['codigo']) $ja = $x;
        if ($ja) $rel['universal']['servico'] = $s['codigo'] . ' já cadastrado (mantido)';
        elseif ($simular) $rel['universal']['servico'] = $s['codigo'] . ' será cadastrado (trilha 3, todo dia às 06:50, --agente=HOM)';
        else { MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($s, array_flip(MigracaoCrud::colunas($u, 'orq_servicos')))); $rel['universal']['servico'] = $s['codigo'] . ' cadastrado (trilha 3, todo dia às 06:50)'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['servico'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
