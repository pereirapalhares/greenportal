<?php
declare(strict_types=1);

/*
 * 17/12/2026 (lote lg856) — pedido do usuário: o Questionário de aplicabilidade legal não aparecia em Módulo Legal na Atlas
 * simulação; "isso deve estar setado para todas as empresas".
 * O ADMINISTRADOR vê todos os menus; os perfis da empresa só veem o que têm permissão. Regra adotada: quem vê Requisitos legais
 * vê o questionário, com as mesmas permissões (consultar, incluir, editar…) — é ele que monta os requisitos da unidade.
 *  - universal: catálogo dos perfis padrão (PADRAO_ADM_EMPRESA, PADRAO_GESTOR, PADRAO_USUARIO) recebe o questionário com as
 *    permissões de Requisitos legais, para empresas novas já nascerem com ele;
 *  - cada empresa: copia o menu se faltar; todo perfil (fora ADMINISTRADOR) que vê Requisitos legais e não tem nenhuma
 *    permissão no questionário passa a ter as mesmas de Requisitos legais. Quem já tem permissão no questionário fica como está.
 * Uso: php scripts\questionario-aplicabilidade-acesso.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/PerfisPadrao.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
const Q = 'QUESTIONARIO_APLICABILIDADE_LEGAL';
const REF_ARQUIVO = 'modulolegal_requisitoslegais.php';
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'referencia' => '', 'perfis_padrao' => [], 'empresas' => []];

try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env()); $u = $cat->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $menus = PerfisPadrao::menus($u);
    if (!isset($menus[Q])) throw new RuntimeException('menu ' . Q . ' não existe no catálogo universal');
    $ref = null;
    foreach ($menus as $cod => $m) if (strtolower(basename(parse_url($m['url'], PHP_URL_PATH) ?: '')) === REF_ARQUIVO) { $ref = $cod; break; }
    if (!$ref) throw new RuntimeException('menu de Requisitos legais (' . REF_ARQUIVO . ') não encontrado');
    $rel['referencia'] = 'Requisitos legais = ' . $ref . '; questionário = ' . Q . ' (' . $menus[Q]['caminho'] . ')';

    // 1. catálogo dos perfis padrão
    if (MigracaoCrud::existe($u, 'perfil_padrao_permissao')) {
        $catPad = PerfisPadrao::catalogo($u);
        foreach (PerfisPadrao::NIVEIS as $n => [$codPerfil]) {
            $fr = $catPad[$n][$ref] ?? null; $fq = $catPad[$n][Q] ?? null;
            $vRef = $fr && ((int)$fr['pode_visualizar'] || (int)$fr['pode_visualizar_total']);
            $vQ = $fq && array_sum(array_intersect_key($fq, array_flip(PerfisPadrao::FLAGS))) > 0;
            if (!$vRef) { $rel['perfis_padrao'][$codPerfil] = 'não vê Requisitos legais: nada a fazer'; continue; }
            if ($vQ) { $rel['perfis_padrao'][$codPerfil] = 'já tem o questionário'; continue; }
            $novo = array_intersect_key($fr, array_flip(PerfisPadrao::FLAGS));
            $rel['perfis_padrao'][$codPerfil] = ($simular ? 'vai receber' : 'recebeu') . ' o questionário com as permissões de Requisitos legais';
            if ($simular) continue;
            if ($fq) MigracaoCrud::atualizar($u, 'perfil_padrao_permissao', ['codpadraopermissao' => $fq['_id']], $novo);
            else MigracaoCrud::inserir($u, 'perfil_padrao_permissao', ['codigo_perfil' => $codPerfil, 'codigo_menu' => Q] + $novo);
        }
    } else $rel['perfis_padrao'] = 'catálogo dos perfis padrão não instalado (migração 470)';

    // 2. empresas
    foreach ($cat->empresas() as $banco => $p) {
        $e = ['menu' => '', 'perfis' => []];
        try {
            $menusEmp = [];
            foreach (MigracaoCrud::selecionar($p, 'menus') as $m) if (trim((string)($m['codigo'] ?? '')) !== '') $menusEmp[strtoupper((string)$m['codigo'])] = (int)$m['codmenu'];
            if (!isset($menusEmp[$ref])) { $e['menu'] = 'sem o menu de Requisitos legais: empresa ignorada'; $rel['empresas'][$banco] = $e; continue; }
            if (!isset($menusEmp[Q])) {
                if ($simular) $e['menu'] = 'faltava o menu do questionário: será copiado';
                else {
                    $r = $cat->replicar(Q);
                    $e['menu'] = 'faltava o menu do questionário: ' . (string)($r[$banco] ?? 'copiado');
                    $menusEmp = [];
                    foreach (MigracaoCrud::selecionar($p, 'menus') as $m) if (trim((string)($m['codigo'] ?? '')) !== '') $menusEmp[strtoupper((string)$m['codigo'])] = (int)$m['codmenu'];
                }
            } else $e['menu'] = 'ok';
            $codRef = $menusEmp[$ref]; $codQ = $menusEmp[Q] ?? 0;
            $flags = array_values(array_intersect(PerfisPadrao::FLAGS, MigracaoCrud::colunas($p, 'permissoes')));
            $perm = [];
            foreach (MigracaoCrud::selecionar($p, 'permissoes') as $x) $perm[(int)$x['codperfil']][(int)$x['codmenu']] = $x;
            $dar = 0; $ja = 0; $nao = 0;
            foreach (MigracaoCrud::selecionar($p, 'perfis') as $pf) {
                $cp = (int)$pf['codperfil']; $nome = trim((string)($pf['nome'] ?? $pf['codigo'] ?? $cp));
                if (strtoupper((string)($pf['codigo'] ?? '')) === 'ADMINISTRADOR') continue;
                $r = $perm[$cp][$codRef] ?? null; $q = $codQ ? ($perm[$cp][$codQ] ?? null) : null;
                if (!$r || (!(int)($r['pode_visualizar'] ?? 0) && !(int)($r['pode_visualizar_total'] ?? 0))) { $nao++; continue; }
                if ($q && array_sum(array_map(static fn($f) => (int)($q[$f] ?? 0), $flags)) > 0) { $ja++; continue; }
                $novo = []; foreach ($flags as $f) $novo[$f] = (int)($r[$f] ?? 0);
                $e['perfis'][] = $nome . ' (' . ((int)$novo['pode_incluir'] || (int)$novo['pode_editar'] ? 'responde' : 'só consulta') . ')';
                $dar++;
                if ($simular || !$codQ) continue;
                if ($q) MigracaoCrud::atualizar($p, 'permissoes', ['codpermissao' => (int)$q['codpermissao']], $novo);
                else MigracaoCrud::inserir($p, 'permissoes', ['codperfil' => $cp, 'codmenu' => $codQ] + $novo);
            }
            $e['resumo'] = $dar . ' perfil(is) ' . ($simular ? 'vão receber' : 'receberam') . ' o questionário; ' . $ja . ' já tinham; ' . $nao . ' não veem Requisitos legais';
            if (!$e['perfis']) unset($e['perfis']);
        } catch (Throwable $x) { $rel['ok'] = false; $e['erro'] = 'ERRO: ' . $x->getMessage(); }
        $rel['empresas'][$banco] = $e;
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
