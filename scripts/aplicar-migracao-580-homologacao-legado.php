<?php
declare(strict_types=1);

/*
 * Migração 580 (30/12/2026) — Homologação de Fornecedores igual ao legado, como a Nathalia o usa (decisões do usuário em 30/12):
 * 1. Permissões: as telas Fornecedores desativados, Histórico de alterações de documentos, Tipos de fornecedores e Critérios dos
 *    fornecedores passam para os perfis que, no legado (green_<empresa>_seguranca.vgruposxmenus), têm o item correspondente
 *    ("Liberar as 4"). As permissões copiam as que o perfil tem em Gestão de Fornecedores (o Histórico, só as de leitura); sem
 *    permissão lá, só visualizar e exportar.
 * 2. Menu com a estrutura e os nomes do legado ("Sim, igual ao legado"), com atalhos para as telas que já existem:
 *      Painel de Homologação (só do greenportal, no topo, como a Home de Não Conformidades)
 *      📁 Cadastro de Critérios de Funcionários: Critérios dos Funcionários · Tipos de Treinamentos · Tipos de Funcionários
 *      📁 Cadastro de Fornecedor: Critérios dos Fornecedores · Tipos de Fornecedores · Dados Básicos (atalho da Gestão de
 *         Fornecedores) · Pesos do ranking (só do greenportal)
 *      Gestão de Fornecedores · Gestão de Funcionários · Gestão de Fornecedores desativados
 *      📁 Relatórios Gerenciais Homologação: os 8 relatórios do legado (atalhos que abrem a tela Relatórios de Homologação já no
 *         relatório) · Histórico de alterações de documentos · Relatórios de Homologação (a tela inteira, só do greenportal)
 *      Estatísticas (atalho do Painel de Homologação, que substitui a árvore de estatísticas do legado)
 *      depois, os só do greenportal: Responsáveis e avisos · Integração de funcionários · Portaria · Ranking de fornecedores
 *    A pasta Cadastros fica vazia e sai do menu. Os códigos das telas não mudam, então as permissões continuam; os atalhos
 *    começam com as permissões da tela de destino (que continua conferindo a própria permissão).
 *    Os menus são procurados pelo código EXATO (o sp_crud_select compara texto com LIKE: HOMOLOGACAO_RELATORIOS acharia
 *    também HOMOLOGACAO_RELATORIOS_GERENCIAIS), por isso a gravação no universal e nas empresas é feita aqui, pelo codmenu.
 * 3. Gestão de Funcionários › Critérios e Treinamentos com as colunas do legado: views vw_homologacao_funcionario_criterios_legado
 *    (+ Nr de dias antes da data de validade, Tipo de Documento, Evidência) e vw_homologacao_funcionario_treinamentos_legado
 *    (+ ARQUIVO). Rótulos já cadastrados em Textos e idiomas recebem os nomes do legado (como a 579) e a ajuda PT/EN/ES das três
 *    telas é atualizada.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-580-homologacao-legado.php [--simular] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$soBanco = '';
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $soBanco = strtolower(trim(substr($a, 8)));
$rel = ['ok' => true, 'migracao' => '580', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => [], 'empresas' => [], 'rotulos' => [], 'ajuda' => []];

const H = 'HOMOLOGACAO_FORNECEDORES';
$R = '/principal/homologacaofornecedores_relatorios.php?relatorio=';
// código => [pai, ordem, pt, en, es, url (null = pasta; false = mantém), ícone (null = mantém), permissões copiadas de (só atalhos novos)]
$MENU = [
    'HOMOLOGACAO_PAINEL' => [H, 10, null, null, null, false, null, null],
    'HOMOLOGACAO_PASTA_CAD_FUNCIONARIOS' => [H, 20, 'Cadastro de Critérios de Funcionários', 'Employee Criteria Registers', 'Registro de Criterios de Empleados', null, 'bi-person-badge', null],
    'HOMOLOGACAO_CRITERIOS_FUNCIONARIOS' => ['HOMOLOGACAO_PASTA_CAD_FUNCIONARIOS', 10, 'Critérios dos Funcionários', 'Employee Criteria', 'Criterios de los Empleados', false, null, null],
    'HOMOLOGACAO_TIPOS_TREINAMENTOS' => ['HOMOLOGACAO_PASTA_CAD_FUNCIONARIOS', 20, 'Tipos de Treinamentos', 'Training Types', 'Tipos de Capacitaciones', false, null, null],
    'HOMOLOGACAO_TIPOS_FUNCIONARIOS' => ['HOMOLOGACAO_PASTA_CAD_FUNCIONARIOS', 30, 'Tipos de Funcionários', 'Employee Types', 'Tipos de Empleados', false, null, null],
    'HOMOLOGACAO_PASTA_CAD_FORNECEDOR' => [H, 30, 'Cadastro de Fornecedor', 'Supplier Registers', 'Registro de Proveedor', null, 'bi-building', null],
    'HOMOLOGACAO_CRITERIOS_FORNECEDORES' => ['HOMOLOGACAO_PASTA_CAD_FORNECEDOR', 10, 'Critérios dos Fornecedores', 'Supplier Criteria', 'Criterios de los Proveedores', false, null, null],
    'HOMOLOGACAO_TIPOS_FORNECEDORES' => ['HOMOLOGACAO_PASTA_CAD_FORNECEDOR', 20, 'Tipos de Fornecedores', 'Supplier Types', 'Tipos de Proveedores', false, null, null],
    'HOMOLOGACAO_DADOS_BASICOS' => ['HOMOLOGACAO_PASTA_CAD_FORNECEDOR', 30, 'Dados Básicos', 'Basic Data', 'Datos Básicos', '/principal/homologacaofornecedor_fornecedor.php', 'bi-building-check', 'HOMOLOGACAO_FORNECEDOR_FORNECEDOR'],
    'ADMINISTRACAO_PESOS' => ['HOMOLOGACAO_PASTA_CAD_FORNECEDOR', 40, null, null, null, false, null, null],
    'HOMOLOGACAO_FORNECEDOR_FORNECEDOR' => [H, 40, null, null, null, false, null, null],
    'HOMOLOGACAO_FORNECEDOR_FUNCIONARIO' => [H, 50, null, null, null, false, null, null],
    'HOMOLOGACAO_FORNECEDORES_DESATIVADOS' => [H, 60, 'Gestão de Fornecedores desativados', 'Deactivated Supplier Management', 'Gestión de Proveedores desactivados', false, null, null],
    'HOMOLOGACAO_RELATORIOS' => [H, 70, 'Relatórios Gerenciais Homologação', 'Supplier Approval Management Reports', 'Informes Gerenciales de Homologación', false, null, null],
    'HOMOLOGACAO_REL_INTEGRACAO' => ['HOMOLOGACAO_RELATORIOS', 10, 'Gerenciamento de Integração', 'Induction Management', 'Gestión de Integración', $R . 'integracao', 'bi-person-check', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_DOC_FUNC' => ['HOMOLOGACAO_RELATORIOS', 20, 'Gerenciamento de Documentos Exigidos Funcionários', 'Required Employee Documents Management', 'Gestión de Documentos Exigidos de Empleados', $R . 'docfunc', 'bi-file-earmark-person', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_TREINAMENTO' => ['HOMOLOGACAO_RELATORIOS', 30, 'Gerenciamento de Treinamento', 'Training Management', 'Gestión de Capacitación', $R . 'treinamento', 'bi-mortarboard', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_AUDITORIA' => ['HOMOLOGACAO_RELATORIOS', 40, 'Gerenciamento de Auditoria', 'Audit Management', 'Gestión de Auditoría', $R . 'auditoria', 'bi-clipboard-check', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_DOC_FORN' => ['HOMOLOGACAO_RELATORIOS', 50, 'Gerenciamento de Documentos Exigidos Fornecedor', 'Required Supplier Documents Management', 'Gestión de Documentos Exigidos del Proveedor', $R . 'docfor', 'bi-file-earmark-check', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_QUIMICOS' => ['HOMOLOGACAO_RELATORIOS', 60, 'Gerenciamento de Produtos Químicos', 'Chemical Products Management', 'Gestión de Productos Químicos', $R . 'quimicos', 'bi-droplet', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_EQUIPAMENTOS' => ['HOMOLOGACAO_RELATORIOS', 70, 'Gerenciamento de Equipamentos', 'Equipment Management', 'Gestión de Equipos', $R . 'equipamentos', 'bi-tools', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_REL_UNIFICADO' => ['HOMOLOGACAO_RELATORIOS', 80, 'Relatorio unificado de funcionarios', 'Unified employee report', 'Informe unificado de empleados', $R . 'unificado', 'bi-table', 'HOMOLOGACAO_RELATORIOS_GERENCIAIS'],
    'HOMOLOGACAO_HISTORICO_DOCUMENTOS' => ['HOMOLOGACAO_RELATORIOS', 90, 'Histórico de alterações de documentos', 'Document change history', 'Historial de cambios de documentos', false, null, null],
    'HOMOLOGACAO_RELATORIOS_GERENCIAIS' => ['HOMOLOGACAO_RELATORIOS', 100, null, null, null, false, null, null],
    'HOMOLOGACAO_ESTATISTICAS' => [H, 80, 'Estatísticas', 'Statistics', 'Estadísticas', '/principal/homologacaofornecedores_painel.php', 'bi-bar-chart-line', 'HOMOLOGACAO_PAINEL'],
    'PORTARIA' => [H, 110, null, null, null, false, null, null],
    'HOMOLOGACAO_FORNECEDOR_RANKING' => [H, 120, null, null, null, false, null, null],
];
// só do greenportal, depois de Estatísticas (achados pela tela, porque o código não está nesta migração)
$POR_URL = ['responsaveis_regras_homologacao.php' => 90, 'homologacaofornecedores_integracao.php' => 100];
$DESATIVAR = ['HOMOLOGACAO_CADASTROS'];
// telas liberadas pelo legado: código => [nomes do item no legado (fim do caminho), só leitura?]
$LIBERAR = [
    'HOMOLOGACAO_FORNECEDORES_DESATIVADOS' => [['Gestão de Fornecedores desativados'], false],
    'HOMOLOGACAO_HISTORICO_DOCUMENTOS' => [['Histórico de alterações de documentos'], true],
    'HOMOLOGACAO_TIPOS_FORNECEDORES' => [['Tipos de Fornecedores'], false],
    'HOMOLOGACAO_CRITERIOS_FORNECEDORES' => [['Critérios dos Fornecedores'], false],
];
$LEITURA = ['pode_visualizar', 'pode_visualizar_total', 'pode_exportar_excel', 'pode_gerar_pdf', 'pode_visualizar_arquivos', 'pode_baixar_arquivos'];

$norm = static function (string $s): string {
    $s = function_exists('iconv') ? (string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s;
    return preg_replace('/[^a-z0-9]+/', '', strtolower($s)) ?? '';
};
$linhaMenu = static fn(array $l): array => array_change_key_case($l);
// todos os menus do banco, pelo código exato (maiúsculas)
$menusDe = static function (PDO $p) use ($linhaMenu): array {
    $out = [];
    foreach (MigracaoCrud::selecionar($p, 'menus') as $l) { $l = $linhaMenu($l); $out[strtoupper((string)$l['codigo'])] = $l; }
    return $out;
};

$cat = new MenuCatalogoService(GreenPortalDatabase::env());
$empresas = $cat->empresas();
if ($soBanco !== '') $empresas = array_intersect_key($empresas, [$soBanco => true]);

// ---------------------------------------------------------------- 2. menu (universal e empresas, pelo código exato)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $bancos = ['universal' => $u] + $empresas;
    $campos = ['codmenu_pai', 'modulo', 'codigo', 'label', 'label_pt', 'label_en', 'label_es', 'url', 'nivel', 'ordem', 'icone', 'ativo'];
    $proximo = $simular ? 0 : $cat->proximoCodmenu();
    $mu = $menusDe($u);
    if (!isset($mu[H])) throw new RuntimeException('o universal não tem o menu ' . H);
    foreach ($bancos as $banco => $p) {
        $m = $banco === 'universal' ? $mu : $menusDe($p);
        if (!isset($m[H])) { $rel['menus'][$banco] = 'sem o módulo Homologação de Fornecedores: ignorado'; continue; }
        $cols = MigracaoCrud::colunas($p, 'menus');
        $r = [];
        foreach ($MENU as $codigo => [$pai, $ordem, $pt, $en, $es, $url, $icone]) {
            $atual = $m[$codigo] ?? null;
            $mp = $m[$pai] ?? null;
            if (!$mp) { $r[$codigo] = $simular ? "pasta $pai será criada antes" : "falha: pai $pai não existe"; if (!$simular) $rel['ok'] = false; continue; }
            if (!$atual && $url === false) { $r[$codigo] = 'não existe neste banco'; continue; }
            $d = ['codmenu_pai' => (int)$mp['codmenu'], 'nivel' => (int)$mp['nivel'] + 1, 'ordem' => $ordem, 'ativo' => 1];
            if ($pt !== null) $d += ['label' => $pt, 'label_pt' => $pt, 'label_en' => $en, 'label_es' => $es];
            if ($url !== false) $d['url'] = $url;
            if ($icone !== null && !$atual) $d['icone'] = $icone;
            $d = array_intersect_key($d, array_flip($cols));
            $muda = [];
            foreach ($d as $k => $v) if (!$atual || (string)($atual[$k] ?? '') !== (string)($v ?? '')) $muda[$k] = $v;
            if ($atual && !$muda) { $r[$codigo] = 'já no lugar'; continue; }
            $desc = ($atual ? 'alterado' : 'criado') . ': ' . ($pt ?? $atual['label_pt'] ?? $codigo) . ' (' . ($mp['label_pt'] ?? $pai) . ", ordem $ordem)";
            if ($simular) { $r[$codigo] = 'será ' . $desc; continue; }
            if ($atual) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$atual['codmenu']], $muda);
            else {
                $cod = $banco === 'universal' ? $proximo++ : (int)($mu[$codigo]['codmenu'] ?? 0);
                $ocupado = $cod > 0 ? MigracaoCrud::primeiro($p, 'menus', ['codmenu' => $cod]) : null;
                if ($cod < 1 || $ocupado) $cod = MigracaoCrud::maximo($p, 'menus', 'codmenu') + 1;
                MigracaoCrud::inserir($p, 'menus', array_intersect_key(['codmenu' => $cod, 'modulo' => (string)($m[H]['modulo'] ?? H), 'codigo' => $codigo] + $d, array_flip($cols)));
                $desc .= " codmenu $cod";
            }
            $r[$codigo] = $desc;
            $m = $menusDe($p);
            if ($banco === 'universal') $mu = $m;
        }
        foreach ($POR_URL as $arq => $ordem) {
            $achado = null;
            foreach ($m as $l) if (str_ends_with(strtolower((string)($l['url'] ?? '')), '/' . $arq) && (int)($l['codmenu_pai'] ?? 0) === (int)$m[H]['codmenu']) $achado = $l;
            if (!$achado) { $r[$arq] = 'não está na raiz do módulo'; continue; }
            if ((int)$achado['ordem'] === $ordem) { $r[$arq] = 'já no lugar'; continue; }
            if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$achado['codmenu']], ['ordem' => $ordem]);
            $r[$arq] = ($simular ? 'irá para' : 'foi para') . " a ordem $ordem";
        }
        foreach ($DESATIVAR as $codigo) {
            $atual = $m[$codigo] ?? null;
            if (!$atual) { $r[$codigo] = 'não existe'; continue; }
            if ((int)$atual['ativo'] === 0) { $r[$codigo] = 'já fora do menu'; continue; }
            $filhos = 0;
            foreach ($m as $l) if ((int)($l['codmenu_pai'] ?? 0) === (int)$atual['codmenu'] && (int)($l['ativo'] ?? 1) === 1) $filhos++;
            if ($filhos > 0 && !$simular) { $r[$codigo] = "mantida: ainda tem $filhos item(ns)"; continue; }
            if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$atual['codmenu']], ['ativo' => 0]);
            $r[$codigo] = ($simular ? 'sairá do menu' : 'fora do menu') . ' (pasta vazia: ' . $atual['label_pt'] . ')';
        }
        $rel['menus'][$banco] = $r;
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['menus']['falha'] = $x->getMessage(); }

// ---------------------------------------------------------------- 1 e 3. cada empresa: permissões e views
foreach ($empresas as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $m = $menusDe($p);
        $colsPerm = array_map('strtolower', MigracaoCrud::colunas($p, 'permissoes'));

        // atalhos novos: permissões da tela de destino
        foreach ($MENU as $codigo => $def) {
            $origem = $def[7];
            if ($origem === null) continue;
            if (!isset($m[$codigo]) || !isset($m[$origem])) { $e['atalhos'][$codigo] = isset($m[$codigo]) ? "sem $origem: nenhuma" : ($simular ? 'menu será criado; permissões na aplicação' : 'menu não existe neste banco'); continue; }
            $n = 0; $ja = 0;
            foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codmenu' => (int)$m[$origem]['codmenu']]) as $pe) {
                $pe = array_change_key_case($pe);
                if ((int)($pe['pode_visualizar'] ?? 0) !== 1 && (int)($pe['pode_visualizar_total'] ?? 0) !== 1) continue;
                if (MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pe['codperfil'], 'codmenu' => (int)$m[$codigo]['codmenu']])) { $ja++; continue; }
                $nova = ['codperfil' => (int)$pe['codperfil'], 'codmenu' => (int)$m[$codigo]['codmenu']];
                foreach ($colsPerm as $cp) if (str_starts_with($cp, 'pode_')) $nova[$cp] = (int)($pe[$cp] ?? 0);
                if (!$simular) MigracaoCrud::inserir($p, 'permissoes', $nova);
                $n++;
            }
            $e['atalhos'][$codigo] = ($simular ? "serão dadas a $n perfil(is)" : "dadas a $n perfil(is)") . ($ja ? " ($ja já tinham)" : '');
        }

        // 1. as 4 telas, para os perfis que têm o item no legado
        $sec = 'green_' . preg_replace('/^g(.*)_dbp$/', '$1', $banco) . '_seguranca';
        $temSec = (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$sec, 'vgruposxmenus'])[0]['n'] > 0
            && (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$sec, 'grupos'])[0]['n'] > 0;
        if (!$temSec) $e['liberar'] = "sem $sec.vgruposxmenus: nada liberado";
        else {
            $grupos = [];
            foreach ($q("SELECT CODGRUPO, DSCGRUPO FROM `$sec`.grupos") as $g) $grupos[(int)$g['CODGRUPO']] = (string)$g['DSCGRUPO'];
            $perfis = [];
            foreach (MigracaoCrud::selecionar($p, 'perfis') as $pf) { $pf = array_change_key_case($pf); $perfis[] = $pf; }
            $perfilDoGrupo = static function (string $nome) use ($perfis, $norm): ?array {
                $n = $norm($nome);
                foreach ($perfis as $pf) if ($norm((string)($pf['nome'] ?? '')) === $n) return $pf;
                foreach ($perfis as $pf) if ($norm((string)($pf['codigo'] ?? '')) === $n || $norm((string)($pf['codigo'] ?? '')) === 'legado' . $n) return $pf;
                return null;
            };
            $legado = $q("SELECT DISTINCT codgrupo, dscmenu FROM `$sec`.vgruposxmenus WHERE dscmenu IS NOT NULL");
            $fonte = $m['HOMOLOGACAO_FORNECEDOR_FORNECEDOR'] ?? null;
            foreach ($LIBERAR as $codigo => [$nomes, $soLeitura]) {
                if (!isset($m[$codigo])) { $e['liberar'][$codigo] = 'tela não existe neste banco'; continue; }
                $alvos = array_map($norm, $nomes);
                $gs = [];
                foreach ($legado as $l) { $d = $norm((string)$l['dscmenu']); foreach ($alvos as $a) if ($a !== '' && str_ends_with($d, $a)) $gs[(int)$l['codgrupo']] = true; }
                $out = [];
                foreach (array_keys($gs) as $gid) {
                    $nomeG = $grupos[$gid] ?? ('grupo ' . $gid);
                    $pf = $perfilDoGrupo($nomeG);
                    if (!$pf) { $out[] = "$nomeG: sem perfil no greenportal"; continue; }
                    $base = $fonte ? MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pf['codperfil'], 'codmenu' => (int)$fonte['codmenu']]) : null;
                    $base = $base ? array_change_key_case($base) : [];
                    $flags = [];
                    foreach ($colsPerm as $cp) {
                        if (!str_starts_with($cp, 'pode_')) continue;
                        $v = $base ? (int)($base[$cp] ?? 0) : (in_array($cp, ['pode_visualizar', 'pode_exportar_excel'], true) ? 1 : 0);
                        if ($soLeitura && !in_array($cp, $LEITURA, true)) $v = 0;
                        $flags[$cp] = $v;
                    }
                    $flags['pode_visualizar'] = 1;
                    $atual = MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pf['codperfil'], 'codmenu' => (int)$m[$codigo]['codmenu']]);
                    if ($atual) {
                        $atual = array_change_key_case($atual);
                        $muda = [];
                        foreach ($flags as $k => $v) if ($v === 1 && (int)($atual[$k] ?? 0) !== 1) $muda[$k] = 1;
                        if (!$muda) { $out[] = "$nomeG: já tinha"; continue; }
                        if (!$simular) MigracaoCrud::atualizar($p, 'permissoes', ['codperfil' => (int)$pf['codperfil'], 'codmenu' => (int)$m[$codigo]['codmenu']], $muda);
                        $out[] = "$nomeG: " . ($simular ? 'será completada' : 'completada') . ' (' . implode(', ', array_keys($muda)) . ')';
                        continue;
                    }
                    if (!$simular) MigracaoCrud::inserir($p, 'permissoes', ['codperfil' => (int)$pf['codperfil'], 'codmenu' => (int)$m[$codigo]['codmenu']] + $flags);
                    $out[] = "$nomeG: " . ($simular ? 'será liberada' : 'liberada') . ($base ? ' (como em Gestão de Fornecedores)' : ' (visualizar e exportar)') . ($soLeitura ? ', só leitura' : '');
                }
                $e['liberar'][$codigo] = $out ?: ['nenhum grupo do legado tem este item'];
            }
        }

        // 3. views das sub-telas do funcionário com as colunas do legado
        $colunasDe = static fn(string $t): array => array_map('strtolower', MigracaoCrud::colunas($p, $t));
        $vc = $colunasDe('vw_homologacao_funcionario_criterios_grid');
        $vt = $colunasDe('vw_homologacao_funcionario_treinamentos_grid');
        $tc = $colunasDe('fo_funcionarioxtiposxcriterios');
        $cc = $colunasDe('fo_criteriofuncionarios');
        if (!$vc || !$vt) $e['views'] = 'sem as views das sub-telas do funcionário: ignorada';
        else {
            $extra = [];
            $join = '';
            if (!in_array('datadereacao', $vc, true)) {
                if (in_array('datadereacao', $tc, true)) { $extra[] = 't.datadereacao AS DATADEREACAO'; $join = ' LEFT JOIN fo_funcionarioxtiposxcriterios t ON t.codigo = v.CODIGO'; }
                else $extra[] = 'CAST(NULL AS CHAR) AS DATADEREACAO';
            }
            if (!in_array('tipo_de_documento', $vc, true)) {
                if (in_array('tipo_de_documento', $cc, true) && in_array('codcriteriofuncionario', $tc, true)) {
                    if ($join === '') $join = ' LEFT JOIN fo_funcionarioxtiposxcriterios t ON t.codigo = v.CODIGO';
                    $join .= ' LEFT JOIN fo_criteriofuncionarios c ON c.codcriteriofuncionario = t.codcriteriofuncionario';
                    $extra[] = 'c.TIPO_DE_DOCUMENTO AS TIPO_DE_DOCUMENTO';
                } else $extra[] = 'CAST(NULL AS CHAR) AS TIPO_DE_DOCUMENTO';
            }
            if (!in_array('arquivos', $vc, true)) $extra[] = "CAST('' AS CHAR(1)) AS ARQUIVOS";
            $sqlC = 'SELECT v.*' . ($extra ? ', ' . implode(', ', $extra) : '') . ' FROM vw_homologacao_funcionario_criterios_grid v' . $join;
            $sqlT = 'SELECT v.*' . (in_array('arquivos', $vt, true) ? '' : ", CAST('' AS CHAR(1)) AS ARQUIVOS") . ' FROM vw_homologacao_funcionario_treinamentos_grid v';
            foreach (['vw_homologacao_funcionario_criterios_legado' => $sqlC, 'vw_homologacao_funcionario_treinamentos_legado' => $sqlT] as $nome => $sql) {
                $n = (int)$q("SELECT COUNT(*) n FROM ($sql) z")[0]['n'];
                if ($simular) { $e['views'][$nome] = "$n linhas; será criada"; continue; }
                $p->exec("CREATE OR REPLACE VIEW `$nome` AS $sql");
                $e['views'][$nome] = "criada: $n linhas";
            }
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- 3. rótulos (Textos e idiomas) e ajuda
$NOMES = [
    'homologacaofornecedor_funcionario' => ['NRIDENTIFICACAO' => 'Nº Registro', 'DATA_DE_INICIO' => 'Data de inicio', 'DSCUNIDADE' => 'Unidade', 'RAZAOSOCIAL' => 'Razão Social'],
    'homologacaofornecedor_funcionarioxcriterios' => ['DSCTIPO' => 'Tipo de Funcionário', 'DSCRITERIO' => 'Documentação Exigida do Funcionário', 'CODUSUARIO' => 'Responsável',
        'ATENDEAOCRITERIO' => 'Atende o critério?', 'RESPONSAVELDOCUMENTACAOFORNECEDOR' => 'Responsável do Fornecedor', 'DATADEVALIDADE' => 'Data Validade Documento',
        'DATADEREACAO' => 'Nr de dias antes da data de validade', 'TIPO_DE_DOCUMENTO' => 'Tipo de Documento', 'ARQUIVOS' => 'Evidência', 'OBSERVACAO' => 'Obs'],
    'homologacaofornecedor_funcionarioxtreinamentos' => ['DSCTIPO' => 'Tipo de Funcionário', 'DSCTIPOTREINAMENTO' => 'Treinamento', 'CODUSUARIO' => 'Usuario Responsavel',
        'TREINAMENTOREALIZADO' => 'Treinamento Realizado?', 'RESPONSAVELTREINAMENTO' => 'Email do responsável pelo Treinamento', 'DATADEVALIDADETREINAMENTO' => 'Data Validade do Treinamento',
        'DATADE_REACAO' => 'Nº Dias Antes da Validade do Treinamento', 'ARQUIVOS' => 'ARQUIVO'],
];
$AJUDA = [
    'homologacaofornecedor_funcionario' => [
        'pt' => '<p>Os funcionários dos fornecedores, com as colunas do sistema anterior: Unidade, Razão Social, Nome, Nº Registro, Função, Setor, Anexo, Data de Realização da Integração e Data de inicio. Use <b>Unidade</b> e <b>Fornecedor</b> ao lado da busca para ver só os funcionários de um fornecedor (como a árvore Unidades/Fornecedores do sistema anterior).</p>'
            . '<p>Altere os dados direto na linha e clique em <b>Salvar</b>; dois cliques numa linha abrem a ficha do funcionário. Unidade, Razão Social e Fornecedor não se alteram aqui. Para incluir ou excluir funcionários, use <b>Gestão de Fornecedores › Funcionários</b>, como no sistema anterior.</p>'
            . '<p>Com um funcionário selecionado: <b>Critérios</b> (documentos exigidos pela função, com a Evidência), <b>Treinamentos</b> (com o ARQUIVO) e <b>Responsabilidades</b>. A coluna Anexo abre os arquivos do funcionário.</p>',
        'en' => '<p>The suppliers\' employees, with the columns of the previous system: Unit, Corporate Name, Name, Registration No., Role, Department, Attachment, Induction Date and Start Date. Use <b>Unit</b> and <b>Supplier</b> next to the search to see only one supplier\'s employees.</p>'
            . '<p>Edit the data in the row and click <b>Save</b>; double-click a row to open the employee form. Unit, Corporate Name and Supplier are not changed here. To add or delete employees, use <b>Supplier Management › Employees</b>, as in the previous system.</p>'
            . '<p>With an employee selected: <b>Criteria</b> (documents required by the role, with the Evidence), <b>Training</b> (with the FILE) and <b>Responsibilities</b>. The Attachment column opens the employee files.</p>',
        'es' => '<p>Los empleados de los proveedores, con las columnas del sistema anterior: Unidad, Razón Social, Nombre, N.º Registro, Función, Sector, Anexo, Fecha de Integración y Fecha de inicio. Use <b>Unidad</b> y <b>Proveedor</b> junto a la búsqueda para ver solo los empleados de un proveedor.</p>'
            . '<p>Cambie los datos en la fila y haga clic en <b>Guardar</b>; doble clic en una fila abre la ficha del empleado. Unidad, Razón Social y Proveedor no se cambian aquí. Para incluir o excluir empleados, use <b>Gestión de Proveedores › Empleados</b>, como en el sistema anterior.</p>'
            . '<p>Con un empleado seleccionado: <b>Criterios</b> (documentos exigidos por la función, con la Evidencia), <b>Capacitaciones</b> (con el ARCHIVO) y <b>Responsabilidades</b>. La columna Anexo abre los archivos del empleado.</p>',
    ],
    'homologacaofornecedor_funcionarioxcriterios' => [
        'pt' => '<p>Os documentos exigidos do funcionário pela função dele, como a aba Critério do sistema anterior: Tipo de Funcionário, Documentação Exigida do Funcionário, Responsável, Atende o critério?, Responsável do Fornecedor, Data Validade Documento, Nr de dias antes da data de validade, Tipo de Documento, Evidência e Obs.</p>'
            . '<p>Os itens vêm da função (Cadastro de Critérios de Funcionários); por isso não há incluir nem excluir aqui. Altere na linha e clique em <b>Salvar</b>. O botão da coluna <b>Evidência</b> abre e envia os arquivos do documento.</p>',
        'en' => '<p>The documents required from the employee by their role, as in the Criterion tab of the previous system: Employee Type, Required Documentation, Responsible, Meets the criterion?, Supplier Responsible, Document Validity Date, Days before the validity date, Document Type, Evidence and Notes.</p>'
            . '<p>The items come from the role (Employee Criteria Registers), so there is no add or delete here. Edit in the row and click <b>Save</b>. The <b>Evidence</b> button opens and uploads the document files.</p>',
        'es' => '<p>Los documentos exigidos al empleado por su función, como la pestaña Criterio del sistema anterior: Tipo de Empleado, Documentación Exigida, Responsable, ¿Cumple el criterio?, Responsable del Proveedor, Fecha de Validez del Documento, N.º de días antes de la fecha de validez, Tipo de Documento, Evidencia y Obs.</p>'
            . '<p>Los ítems vienen de la función (Registro de Criterios de Empleados); por eso no hay incluir ni excluir aquí. Cambie en la fila y haga clic en <b>Guardar</b>. El botón de la columna <b>Evidencia</b> abre y envía los archivos del documento.</p>',
    ],
    'homologacaofornecedor_funcionarioxtreinamentos' => [
        'pt' => '<p>Os treinamentos exigidos do funcionário pela função dele, como a aba Treinamento do sistema anterior: Tipo de Funcionário, Treinamento, Usuario Responsavel, Treinamento Realizado?, Email do responsável pelo Treinamento, Data Validade do Treinamento, Nº Dias Antes da Validade do Treinamento (calculado) e ARQUIVO.</p>'
            . '<p>Os itens vêm da função; por isso não há incluir nem excluir aqui. Altere na linha e clique em <b>Salvar</b>. O botão da coluna <b>ARQUIVO</b> abre e envia os certificados do treinamento.</p>',
        'en' => '<p>The training required from the employee by their role, as in the Training tab of the previous system: Employee Type, Training, Responsible User, Training Completed?, Training Responsible Email, Training Validity Date, Days Before the Training Validity (calculated) and FILE.</p>'
            . '<p>The items come from the role, so there is no add or delete here. Edit in the row and click <b>Save</b>. The <b>FILE</b> button opens and uploads the training certificates.</p>',
        'es' => '<p>Las capacitaciones exigidas al empleado por su función, como la pestaña Capacitación del sistema anterior: Tipo de Empleado, Capacitación, Usuario Responsable, ¿Capacitación Realizada?, Correo del responsable, Fecha de Validez de la Capacitación, N.º de Días Antes de la Validez (calculado) y ARCHIVO.</p>'
            . '<p>Los ítems vienen de la función; por eso no hay incluir ni excluir aquí. Cambie en la fila y haga clic en <b>Guardar</b>. El botón de la columna <b>ARCHIVO</b> abre y envía los certificados de la capacitación.</p>',
    ],
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($u): array { $s = $u->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
    $quer = [];
    foreach ($NOMES as $g => $cs) foreach ($cs as $c => $texto) $quer[strtolower($g . '.coluna.' . $c)] = $texto;
    $lista = implode(',', array_fill(0, count($quer), '?'));
    $linhas = $q("SELECT t.codtexto, t.chave, r.texto, r.revisao, p.texto publicado FROM idioma_textos t
        JOIN idioma_traducoes_rascunho r ON r.codtexto = t.codtexto AND r.codidioma = 'pt'
        LEFT JOIN idioma_traducoes p ON p.codtexto = t.codtexto AND p.codidioma = 'pt'
        WHERE t.ativo = 1 AND LOWER(t.chave) IN ($lista)", array_keys($quer));
    $itens = []; $nossos = []; $pend = 0;
    foreach ($linhas as $l) {
        $k = strtolower((string)$l['chave']); $texto = $quer[$k] ?? null;
        if ($texto === null) continue;
        $nossos[] = (int)$l['codtexto'];
        if ((string)$l['texto'] === $texto && (string)$l['publicado'] === $texto) { $rel['rotulos'][$l['chave']] = 'já está "' . $texto . '"'; continue; }
        $rel['rotulos'][$l['chave']] = '"' . $l['publicado'] . '" → "' . $texto . '"'; $pend++;
        if ((string)$l['texto'] !== $texto) $itens[] = ['codtexto' => (int)$l['codtexto'], 'idioma' => 'pt', 'texto' => $texto, 'revisao' => (int)$l['revisao']];
    }
    if (!$linhas) $rel['rotulos'] = 'nenhum rótulo cadastrado em Textos e idiomas: vale o código';
    if ($pend > 0) {
        $outros = (int)$q("SELECT COUNT(*) n FROM idioma_traducoes_rascunho r JOIN idioma_textos t ON t.codtexto = r.codtexto AND t.ativo = 1
            LEFT JOIN idioma_traducoes p ON p.codtexto = r.codtexto AND p.codidioma = r.codidioma
            WHERE (p.codtexto IS NULL OR NOT (r.texto <=> p.texto))" . ($nossos ? ' AND r.codtexto NOT IN (' . implode(',', array_map('intval', $nossos)) . ')' : ''))[0]['n'];
        if ($outros > 0) $rel['aviso'] = "há $outros rascunho(s) de outras pessoas sem publicar em Textos e idiomas: os rótulos não foram publicados; peça para publicar ou descartar e rode de novo";
        elseif (!$simular) {
            if ($itens) $q('CALL sp_idioma_salvar_rascunho(?, ?, NULL, ?)', [json_encode($itens, JSON_UNESCAPED_UNICODE), 'Migração 580', 'guniversal_dbp']);
            $q('CALL sp_idioma_publicar(?, ?, NULL, ?)', ['Gestão de Funcionários, Critérios e Treinamentos: nomes das colunas iguais ao legado — decisão do usuário em 30/12/2026', 'Migração 580', 'guniversal_dbp']);
        }
    }
    foreach ($AJUDA as $tr => $txt) {
        $x = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) if ((string)($x['texto_' . $lg] ?? '') !== $txt[$lg]) $d['texto_' . $lg] = $txt[$lg];
        if (!$x) { $rel['ajuda'][$tr] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); continue; }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
