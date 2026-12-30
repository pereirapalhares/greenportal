<?php
declare(strict_types=1);

/*
 * Migração 581 (30/12/2026) — continuação da 580 (decisão do usuário: "ver qual é o item e onde colocá-lo").
 * A pasta Cadastros antiga (HOMOLOGACAO_CADASTROS) ainda tinha "Tipos de veículo e equipamento" (HOM_TIPOS_ATIVOS, migração 421),
 * tela que só existe no greenportal. Ela vai para o fim da pasta Cadastro de Fornecedor (depois dos itens do legado e de Pesos do
 * ranking) e a pasta Cadastros, vazia, sai do menu. Permissões não mudam (o código da tela é o mesmo).
 * Menus procurados pelo código EXATO (sp_crud_select compara texto com LIKE) e gravados pelo codmenu, no universal e nas empresas.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-581-homologacao-pasta-cadastros.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '581', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => []];
$ITEM = 'HOM_TIPOS_ATIVOS'; $PASTA = 'HOMOLOGACAO_PASTA_CAD_FORNECEDOR'; $VELHA = 'HOMOLOGACAO_CADASTROS'; $ORDEM = 50;

$menusDe = static function (PDO $p): array {
    $out = [];
    foreach (MigracaoCrud::selecionar($p, 'menus') as $l) { $l = array_change_key_case($l); $out[strtoupper((string)$l['codigo'])] = $l; }
    return $out;
};
try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach (['universal' => $u] + $cat->empresas() as $banco => $p) {
        $r = [];
        try {
            $m = $menusDe($p);
            $item = $m[$ITEM] ?? null; $pasta = $m[$PASTA] ?? null; $velha = $m[$VELHA] ?? null;
            if (!$pasta) { $rel['menus'][$banco] = 'sem a pasta Cadastro de Fornecedor (migração 580): ignorado'; continue; }
            if (!$item) $r[$ITEM] = 'não existe neste banco';
            elseif ((int)$item['codmenu_pai'] === (int)$pasta['codmenu'] && (int)$item['ordem'] === $ORDEM) $r[$ITEM] = 'já no lugar';
            else {
                if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$item['codmenu']], ['codmenu_pai' => (int)$pasta['codmenu'], 'nivel' => (int)$pasta['nivel'] + 1, 'ordem' => $ORDEM]);
                $r[$ITEM] = ($simular ? 'irá' : 'foi') . ' para Cadastro de Fornecedor, ordem ' . $ORDEM . ' (' . $item['label_pt'] . ')';
                $m = $simular ? $m : $menusDe($p);
            }
            if (!$velha) $r[$VELHA] = 'não existe';
            elseif ((int)$velha['ativo'] === 0) $r[$VELHA] = 'já fora do menu';
            else {
                $filhos = [];
                foreach ($m as $l) if ((int)($l['codmenu_pai'] ?? 0) === (int)$velha['codmenu'] && (int)($l['ativo'] ?? 1) === 1 && strtoupper((string)$l['codigo']) !== ($simular ? $ITEM : '')) $filhos[] = $l['codigo'];
                if ($filhos) $r[$VELHA] = 'mantida: ainda tem ' . implode(', ', $filhos);
                else {
                    if (!$simular) MigracaoCrud::atualizar($p, 'menus', ['codmenu' => (int)$velha['codmenu']], ['ativo' => 0]);
                    $r[$VELHA] = ($simular ? 'sairá do menu' : 'fora do menu') . ' (pasta vazia)';
                }
            }
        } catch (Throwable $x) { $rel['ok'] = false; $r['falha'] = $x->getMessage(); }
        $rel['menus'][$banco] = $r;
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
