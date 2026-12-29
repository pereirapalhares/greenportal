<?php
declare(strict_types=1);

/*
 * Migração 572 (29/12/2026) — menu de Não Conformidades organizado como no legado (decisões do usuário: "Igual ao legado" e, nas
 * duplicidades, "ficar só com o nome do legado").
 *   Raiz: Home de Não Conformidades · Minhas Ocorrências NC · pasta Nova Ocorrência (da Empresa, do Fornecedor, do Cliente,
 *         Planejamento, Acidente/Incidente) · Lista Geral de Ocorrências · Lista de Ocorrências · Ocorrencias por etapa ·
 *         por fornecedor · por cliente · Estatísticas · Consolidação · Relatório de pendencias · Indicadores ·
 *         pastas Planejamentos, Assistência Técnica e Clientes não conformidades · Administração.
 *   "Minhas ocorrências" e "Lista geral de ocorrências" passam a se chamar como no legado (Minhas Ocorrências NC, Lista Geral de
 *   Ocorrências); as "Nova ocorrência …" vão para a pasta Nova Ocorrência com os nomes do legado. A "Nova ocorrência de assistência
 *   técnica" sai do menu (MenuService::OCULTOS_NO_MENU), porque no legado ela é a "Nova ocorrência AT" da pasta Assistência
 *   Técnica — a tela e as permissões continuam.
 *   Administração: os 11 "Alterar …" saem de Ocorrências para a pasta própria "Alterações do sistema anterior".
 * Só o catálogo de menus (universal, replicado nas empresas); os códigos não mudam, então as permissões continuam.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-572-nc-menu-legado.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '572', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => []];
// código => [pai, ordem, rótulos [pt, en, es] (null = mantém), ícone (null = mantém), url (só para pastas novas: null)]
$PASTA_NOVA = 'NAO_CONFORMIDADES_PASTA_NOVA';
$PASTA_ALT = 'NAO_CONFORMIDADES_ADM_ALTERACOES';
$NOVAS = [
    $PASTA_NOVA => ['NAO_CONFORMIDADES', 6, ['Nova Ocorrência', 'New Occurrence', 'Nueva Ocurrencia'], 'bi-plus-circle'],
    $PASTA_ALT => ['NAO_CONFORMIDADES_CADASTROS', 6, ['Alterações do sistema anterior', 'Previous system changes', 'Cambios del sistema anterior'], 'bi-pencil-square'],
];
$MOVER = [
    'HOME_NAO_CONFORMIDADES' => ['NAO_CONFORMIDADES', 1, null, null],
    'NAO_CONFORMIDADES_MINHAS_OCORRENCIAS' => ['NAO_CONFORMIDADES', 5, ['Minhas Ocorrências NC', 'My NC Occurrences', 'Mis Ocurrencias NC'], null],
    'NAO_CONFORMIDADES_NOVA_OCORRENCIA_EMPRESA' => [$PASTA_NOVA, 1, ['da Empresa', 'Company', 'De la Empresa'], null],
    'NAO_CONFORMIDADES_NOVA_OCORRENCIA_FORNECEDOR' => [$PASTA_NOVA, 2, ['do Fornecedor', 'Supplier', 'Del Proveedor'], null],
    'NAO_CONFORMIDADES_NOVA_OCORRENCIA_CLIENTE' => [$PASTA_NOVA, 3, ['do Cliente', 'Customer', 'Del Cliente'], null],
    'NAO_CONFORMIDADES_NOVA_OCORRENCIA_PLANEJAMENTO' => [$PASTA_NOVA, 4, ['Planejamento', 'Planning', 'Planificación'], null],
    'NAO_CONFORMIDADES_NOVA_OCORRENCIA_ACIDENTE' => [$PASTA_NOVA, 5, ['Acidente/Incidente', 'Accident/Incident', 'Accidente/Incidente'], null],
    'NAO_CONFORMIDADES_NOVA_OCORRENCIA_ASSISTENCIA' => [$PASTA_NOVA, 6, null, null], // fora do menu (MenuService::OCULTOS_NO_MENU)
    'NAO_CONFORMIDADES_LISTA_OCORRENCIAS' => ['NAO_CONFORMIDADES', 10, ['Lista Geral de Ocorrências', 'General Occurrence List', 'Lista General de Ocurrencias'], null],
];
foreach (['DATA', 'RESPONSAVEL', 'GESTOR', 'EMITENTE', 'ETAPA', 'OCORRENCIA', 'ACAO_IMEDIATA', 'LISTA_UNIDADES', 'CLIENTE', 'FORNECEDOR', 'QUANTIDADE'] as $i => $s)
    $MOVER['NAO_CONFORMIDADES_ALT_' . $s] = [$PASTA_ALT, $i + 1, null, null];

$cat = new MenuCatalogoService(GreenPortalDatabase::env());
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $menu = static function (string $codigo) use ($u): ?array { $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $codigo]); return $m ? array_change_key_case($m) : null; };
    $falhas = static function (array $g, string $codigo) use (&$rel): void { foreach ($g['empresas'] ?? [] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menus_empresas'][$b][] = "$codigo: falha: " . substr((string)$r, 6); } };
    foreach ($NOVAS as $codigo => [$pai, $ordem, $rot, $icone]) {
        $mp = $menu($pai); if (!$mp) throw new RuntimeException("pai $pai não existe");
        $atual = $menu($codigo);
        if ($simular) { $rel['menus'][$codigo] = $atual ? 'pasta já existe' : 'pasta será criada: ' . $rot[0]; continue; }
        $g = $cat->gravar(['codmenu_pai' => (int)$mp['codmenu'], 'modulo' => 'NAO_CONFORMIDADES', 'codigo' => $codigo, 'label' => $rot[0], 'label_pt' => $rot[0], 'label_en' => $rot[1], 'label_es' => $rot[2],
            'url' => null, 'nivel' => (int)$mp['nivel'] + 1, 'ordem' => $ordem, 'icone' => $icone, 'ativo' => 1], $atual ? (int)$atual['codmenu'] : null);
        $falhas($g, $codigo);
        $rel['menus'][$codigo] = ($atual ? 'pasta atualizada' : 'pasta criada') . ' (codmenu ' . $g['codmenu'] . ')';
    }
    foreach ($MOVER as $codigo => [$pai, $ordem, $rot]) {
        $atual = $menu($codigo);
        if (!$atual) { $rel['menus'][$codigo] = 'não existe no universal'; continue; }
        $mp = $menu($pai);
        if (!$mp) { if ($simular) { $rel['menus'][$codigo] = "irá para $pai (pasta nova), ordem $ordem" . ($rot ? ', nome "' . $rot[0] . '"' : ''); continue; } throw new RuntimeException("pai $pai não existe"); }
        $dados = ['codigo' => $codigo, 'codmenu_pai' => (int)$mp['codmenu'], 'nivel' => (int)$mp['nivel'] + 1, 'ordem' => $ordem];
        if ($rot) $dados += ['label' => $rot[0], 'label_pt' => $rot[0], 'label_en' => $rot[1], 'label_es' => $rot[2]];
        $igual = (int)$atual['codmenu_pai'] === (int)$mp['codmenu'] && (int)$atual['ordem'] === $ordem && (!$rot || (string)$atual['label_pt'] === $rot[0]);
        if ($igual) { $rel['menus'][$codigo] = 'já no lugar'; continue; }
        $desc = 'pasta ' . $mp['label'] . ", ordem $ordem" . ($rot ? ', nome "' . $atual['label_pt'] . '" → "' . $rot[0] . '"' : '');
        if ($simular) { $rel['menus'][$codigo] = "irá para $desc"; continue; }
        $g = $cat->gravar($dados, (int)$atual['codmenu']);
        $falhas($g, $codigo);
        $rel['menus'][$codigo] = "movido: $desc";
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
