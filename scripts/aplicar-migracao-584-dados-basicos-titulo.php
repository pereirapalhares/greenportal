<?php
declare(strict_types=1);

/*
 * Migração 584 (30/12/2026) — decisão do usuário: "Dados Básicos e Gestão de Fornecedores caem na mesma tela, mudar o título de
 * Dados Básicos para também Gestão de Fornecedores". O atalho HOMOLOGACAO_DADOS_BASICOS (migração 580, pasta Cadastro de Fornecedor)
 * passa a se chamar Gestão de Fornecedores (PT/EN/ES), no universal e nas empresas. Código, endereço e permissões não mudam.
 * Menu procurado pelo código EXATO (sp_crud_select compara texto com LIKE) e gravado pelo codmenu.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-584-dados-basicos-titulo.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '584', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => []];
$COD = 'HOMOLOGACAO_DADOS_BASICOS';
$NOVO = ['label' => 'Gestão de Fornecedores', 'label_pt' => 'Gestão de Fornecedores', 'label_en' => 'Supplier Management', 'label_es' => 'Gestión de Proveedores'];
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach (['universal' => $u] + $cat->empresas() as $banco => $p) {
        try {
            $m = null;
            foreach (MigracaoCrud::selecionar($p, 'menus', ['codigo' => $COD]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['codigo'], $COD) === 0) $m = $l; }
            if (!$m) { $rel['menus'][$banco] = 'não existe'; continue; }
            $cols = MigracaoCrud::colunas($p, 'menus');
            $d = [];
            foreach ($NOVO as $k => $v) if (in_array($k, $cols, true) && (string)($m[$k] ?? '') !== $v) $d[$k] = $v;
            if (!$d) { $rel['menus'][$banco] = 'já se chama Gestão de Fornecedores'; continue; }
            if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$m['codmenu']], $d);
            $rel['menus'][$banco] = '"' . ($m['label_pt'] ?? '') . '" ' . ($simular ? 'passará a' : 'passou a') . ' "Gestão de Fornecedores"';
        } catch (Throwable $x) { $rel['ok'] = false; $rel['menus'][$banco] = 'falha: ' . $x->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
