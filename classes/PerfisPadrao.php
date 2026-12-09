<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/MigracaoCrud.php';
require_once __DIR__ . '/MenuCatalogoService.php';

/*
 * Perfis padrão em 3 níveis (migração 470, 09/12/2026; reunião com o Ricardo de 07/12: "perfis padrão em 3 níveis e
 * separação entre perfil e grupo"). O usuário pediu para seguir sem definir os níveis; adotado:
 *   1. Administrador da empresa (PADRAO_ADM_EMPRESA): tudo nos módulos de negócio, inclusive excluir; em Segurança e
 *      Administração só o que é da empresa (usuários, grupos, perfis e permissões, validade, unidades, áreas, atividades,
 *      perfis de atribuições, substituições e solicitações). Nunca Configurações, Gestão de e-mail nem Manutenção Legal.
 *   2. Gestor (PADRAO_GESTOR): módulos de negócio com ver tudo (visualizar total), incluir, editar, exportar, PDF e arquivos;
 *      não exclui; nada de Segurança, Administração e Configurações.
 *   3. Usuário (PADRAO_USUARIO): módulos de negócio vendo o que é dele (sem visualizar total), incluir, editar, exportar,
 *      PDF e arquivos; não exclui; fora os cadastros e a administração dos módulos (itens com "Administração", "Cadastros",
 *      "Configuração", "Tipos" ou "Regras" no caminho do menu).
 * Perfil = o que a pessoa pode fazer (permissões, um por usuário). Grupo = equipe (responsabilidades, regras de responsáveis,
 * vários por usuário). Os perfis padrão não mexem em grupos.
 *
 * Catálogo no universal: perfil_padrao (nível, código, nomes) e perfil_padrao_permissao (código do perfil × código do menu ×
 * permissões). A tela Segurança › Perfis padrão (só ADMINISTRADOR) ajusta o catálogo e aplica numa empresa: cria o perfil
 * PADRAO_* se faltar e iguala as permissões dele ao catálogo (inclui, altera e tira só as desse perfil). Os perfis que a
 * empresa já tem e os usuários não mudam: quem decide o perfil de cada usuário é a tela Segurança › Usuários.
 */
final class PerfisPadrao
{
    public const FLAGS = ['pode_visualizar', 'pode_visualizar_total', 'pode_incluir', 'pode_editar', 'pode_excluir', 'pode_exportar_excel', 'pode_gerar_pdf',
        'pode_importar_arquivos', 'pode_visualizar_arquivos', 'pode_baixar_arquivos'];
    public const NIVEIS = [
        1 => ['PADRAO_ADM_EMPRESA', ['Administrador da empresa (padrão)', 'Company administrator (standard)', 'Administrador de la empresa (estándar)']],
        2 => ['PADRAO_GESTOR', ['Gestor (padrão)', 'Manager (standard)', 'Gestor (estándar)']],
        3 => ['PADRAO_USUARIO', ['Usuário (padrão)', 'User (standard)', 'Usuario (estándar)']],
    ];
    /** Raízes técnicas (pelo rótulo, sem acento e em minúsculas) */
    private const RAIZES_TECNICAS = ['administracao', 'configuracoes', 'seguranca', 'manutencao legal', 'gestao de e-mail', 'gestao de emails', 'gestao de e-mails'];
    /** Itens técnicos que o Administrador da empresa recebe (pelo arquivo da URL) */
    private const TECNICOS_ADM_EMPRESA = ['seguranca_usuarios.php', 'seguranca_grupos.php', 'seguranca_perfis_permissoes.php', 'seguranca_validade_usuarios.php',
        'administracao_unidades.php', 'administracao_areas.php', 'administracao_atividades.php', 'perfil_atribuicoes_gestao.php', 'perfil_atribuicoes.php',
        'responsabilidade_substituicao.php', 'administracao_solicitacoes.php'];
    /** Partes do caminho do menu que o Usuário (nível 3) não recebe */
    private const FORA_USUARIO = ['administracao', 'cadastros', 'configuracao', 'tipos', 'regras'];

    private static function sem(string $t): string
    {
        $t = mb_strtolower(trim($t));
        return strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
    }

    /** Menus ativos do universal com o caminho (rótulos dos pais) e a raiz. codigo => [...] */
    public static function menus(PDO $u): array
    {
        $todos = [];
        foreach (MigracaoCrud::selecionar($u, 'menus') as $m) $todos[(int)$m['codmenu']] = $m;
        $o = [];
        foreach ($todos as $cod => $m) {
            if ((int)($m['ativo'] ?? 1) !== 1 || trim((string)($m['codigo'] ?? '')) === '') continue;
            $cam = []; $p = $m; $seg = 0; $ativo = true;
            while ($p && $seg++ < 10) { array_unshift($cam, (string)($p['label_pt'] ?: $p['label'])); if ((int)($p['ativo'] ?? 1) !== 1) $ativo = false; $p = $todos[(int)($p['codmenu_pai'] ?? 0)] ?? null; }
            if (!$ativo) continue;
            $o[(string)$m['codigo']] = ['codmenu' => $cod, 'codigo' => (string)$m['codigo'], 'caminho' => implode(' / ', $cam), 'raiz' => $cam[0] ?? '', 'url' => (string)($m['url'] ?? ''),
                'nivel' => (int)($m['nivel'] ?? 0), 'ordem' => (int)($m['ordem'] ?? 0), 'pai' => (int)($m['codmenu_pai'] ?? 0)];
        }
        uasort($o, static fn($a, $b) => strnatcasecmp($a['caminho'], $b['caminho']));
        return $o;
    }

    /** Permissões do nível pelas regras (ponto de partida do catálogo). codigo_menu => [flag => 0/1] */
    public static function regras(array $menus, int $nivel): array
    {
        $o = [];
        foreach ($menus as $cod => $m) {
            $tecnico = in_array(self::sem($m['raiz']), self::RAIZES_TECNICAS, true);
            $arq = strtolower(basename(parse_url($m['url'], PHP_URL_PATH) ?: ''));
            $f = array_fill_keys(self::FLAGS, 0);
            if ($tecnico) {
                if ($nivel !== 1 || !in_array($arq, self::TECNICOS_ADM_EMPRESA, true)) continue;
                $f = array_fill_keys(self::FLAGS, 1);
            } elseif ($nivel === 1) $f = array_fill_keys(self::FLAGS, 1);
            else {
                if ($nivel === 3) { $c = self::sem($m['caminho']); foreach (self::FORA_USUARIO as $x) if (str_contains($c, $x)) continue 2; }
                $f = array_fill_keys(self::FLAGS, 1);
                $f['pode_excluir'] = 0;
                if ($nivel === 3) $f['pode_visualizar_total'] = 0;
            }
            $o[$cod] = $f;
        }
        // os pais dos itens liberados precisam ser vistos para o item aparecer no menu
        $porCodmenu = []; foreach ($menus as $cod => $m) $porCodmenu[$m['codmenu']] = $cod;
        foreach (array_keys($o) as $cod) {
            $p = $menus[$cod]['pai'] ?? 0; $seg = 0;
            while ($p && isset($porCodmenu[$p]) && $seg++ < 10) { $pc = $porCodmenu[$p]; $o[$pc] ??= array_fill_keys(self::FLAGS, 0); $o[$pc]['pode_visualizar'] = 1; $p = $menus[$pc]['pai'] ?? 0; }
        }
        return $o;
    }

    /** Catálogo gravado: nivel => codigo_menu => flags */
    public static function catalogo(PDO $u): array
    {
        $o = [1 => [], 2 => [], 3 => []];
        $nivelDe = []; foreach (self::NIVEIS as $n => [$c]) $nivelDe[$c] = $n;
        foreach (MigracaoCrud::selecionar($u, 'vw_perfil_padrao_permissao') as $r) {
            $n = $nivelDe[(string)$r['codigo_perfil']] ?? 0; if (!$n) continue;
            $o[$n][(string)$r['codigo_menu']] = array_map('intval', array_intersect_key($r, array_flip(self::FLAGS))) + ['_id' => (int)$r['codpadraopermissao']];
        }
        return $o;
    }

    /**
     * Iguala o perfil PADRAO_* do nível na empresa ao catálogo. $simular = só conta. Devolve o resumo.
     */
    public static function aplicar(PDO $empresa, array $catalogoNivel, int $nivel, bool $simular): array
    {
        [$codigo, $nomes] = self::NIVEIS[$nivel];
        $perfil = MigracaoCrud::primeiro($empresa, 'perfis', ['codigo' => $codigo]);
        $r = ['perfil' => $codigo, 'perfil_existe' => (bool)$perfil, 'incluir' => 0, 'alterar' => 0, 'tirar' => 0, 'menus_ausentes' => []];
        $menusEmp = [];
        foreach (MigracaoCrud::selecionar($empresa, 'menus') as $m) if (trim((string)($m['codigo'] ?? '')) !== '') $menusEmp[(string)$m['codigo']] = (int)$m['codmenu'];
        $atuais = [];
        if ($perfil) foreach (MigracaoCrud::selecionar($empresa, 'permissoes', ['codperfil' => (int)$perfil['codperfil']]) as $p) $atuais[(int)$p['codmenu']] = $p;
        $colsPerm = MigracaoCrud::colunas($empresa, 'permissoes');
        $flags = array_values(array_intersect(self::FLAGS, $colsPerm));
        $alvo = [];
        foreach ($catalogoNivel as $codMenu => $f) {
            if (!isset($menusEmp[$codMenu])) { $r['menus_ausentes'][] = $codMenu; continue; }
            if (array_sum(array_intersect_key($f, array_flip($flags))) === 0) continue;
            $alvo[$menusEmp[$codMenu]] = array_intersect_key($f, array_flip($flags));
        }
        foreach ($alvo as $codmenu => $f) {
            $a = $atuais[$codmenu] ?? null;
            if (!$a) $r['incluir']++;
            else foreach ($flags as $x) if ((int)($a[$x] ?? 0) !== (int)$f[$x]) { $r['alterar']++; break; }
        }
        foreach ($atuais as $codmenu => $a) if (!isset($alvo[$codmenu])) $r['tirar']++;
        if ($simular) return $r;
        if (!$perfil) {
            $dados = ['codigo' => $codigo, 'nome' => $nomes[0], 'ativo' => 1];
            $cols = MigracaoCrud::colunas($empresa, 'perfis');
            foreach (['acesso_total' => 0, 'aplicar_questionario' => 0] as $c => $v) if (in_array($c, $cols, true)) $dados[$c] = $v;
            MigracaoCrud::inserir($empresa, 'perfis', $dados);
            $perfil = MigracaoCrud::primeiro($empresa, 'perfis', ['codigo' => $codigo]);
            if (!$perfil) throw new RuntimeException("não foi possível criar o perfil $codigo");
        }
        $cp = (int)$perfil['codperfil'];
        foreach ($alvo as $codmenu => $f) {
            $a = $atuais[$codmenu] ?? null;
            if (!$a) MigracaoCrud::inserir($empresa, 'permissoes', ['codperfil' => $cp, 'codmenu' => $codmenu] + $f);
            else {
                $muda = false; foreach ($flags as $x) if ((int)($a[$x] ?? 0) !== (int)$f[$x]) $muda = true;
                if ($muda) MigracaoCrud::atualizar($empresa, 'permissoes', ['codpermissao' => (int)$a['codpermissao']], $f);
            }
        }
        foreach ($atuais as $codmenu => $a) if (!isset($alvo[$codmenu])) {
            $s = $empresa->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['permissoes', json_encode(['codpermissao' => (int)$a['codpermissao']])]); $s->fetchAll(); $s->closeCursor();
        }
        $r['codperfil'] = $cp;
        return $r;
    }

    /** Usuários que usam cada perfil padrão na empresa (só contagem). */
    public static function usuarios(PDO $empresa): array
    {
        $o = [];
        foreach (self::NIVEIS as $n => [$codigo]) {
            $p = MigracaoCrud::primeiro($empresa, 'perfis', ['codigo' => $codigo]);
            $o[$n] = $p ? count(MigracaoCrud::selecionar($empresa, 'usuarios', ['codperfil' => (int)$p['codperfil']], 5000)) : null;
        }
        return $o;
    }
}
