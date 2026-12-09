<?php
declare(strict_types=1);

/*
 * Migração 470 (09/12/2026): perfis padrão em 3 níveis (reunião com o Ricardo, 07/12). Ver classes/PerfisPadrao.php.
 * 1. Universal: tabelas perfil_padrao e perfil_padrao_permissao e views (database/470_perfis_padrao.sql).
 * 2. Os 3 perfis no catálogo e as permissões de cada um pelas regras — só no nível que ainda não tem nenhuma permissão
 *    (os ajustes feitos na tela ficam). --recriar refaz as permissões dos 3 níveis pelas regras.
 * 3. Menu Segurança › Perfis padrão (SEGURANCA_PERFIS_PADRAO, depois de Perfis e Permissões; só o ADMINISTRADOR) e a ajuda.
 * 4. Mostra, por empresa, o que "Aplicar" faria (nada é aplicado nas empresas aqui: a aplicação é pela tela, empresa a empresa).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-470-perfis-padrao.php [--simular] [--recriar]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/PerfisPadrao.php';

$simular = in_array('--simular', $argv ?? [], true);
$recriar = in_array('--recriar', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$cat = new MenuCatalogoService($env);
$rel = ['ok' => true, 'migracao' => '470', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$descr = [
    1 => ['Tudo nos módulos de negócio, inclusive excluir; em Segurança e Administração só o que é da empresa (usuários, grupos, perfis e permissões, unidades, áreas, atividades, perfis de atribuições).',
          'Everything in the business modules, including delete; in Security and Administration only company items (users, groups, profiles and permissions, units, areas, activities, responsibility profiles).',
          'Todo en los módulos de negocio, incluso eliminar; en Seguridad y Administración solo lo de la empresa (usuarios, grupos, perfiles y permisos, unidades, áreas, actividades, perfiles de atribuciones).'],
    2 => ['Módulos de negócio vendo tudo da empresa: incluir, editar, exportar, PDF e arquivos; não exclui. Sem Segurança, Administração e Configurações.',
          'Business modules seeing everything in the company: add, edit, export, PDF and files; no delete. No Security, Administration or Settings.',
          'Módulos de negocio viendo todo de la empresa: incluir, editar, exportar, PDF y archivos; no elimina. Sin Seguridad, Administración ni Configuraciones.'],
    3 => ['Módulos de negócio vendo o que é dele (responsável/atribuído): incluir, editar, exportar, PDF e arquivos; não exclui; sem cadastros e administração dos módulos.',
          'Business modules seeing what is theirs (responsible/assigned): add, edit, export, PDF and files; no delete; no module registers or administration.',
          'Módulos de negocio viendo lo suyo (responsable/asignado): incluir, editar, exportar, PDF y archivos; no elimina; sin catastros ni administración de los módulos.'],
];
try {
    $u = $cat->universal();
    $sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/470_perfis_padrao.sql'));
    $blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
    if (count($blocos) !== 4) throw new RuntimeException('Esperados 4 comandos na 470, achados ' . count($blocos));
    $rel['universal'] = MigracaoCrud::existe($u, 'perfil_padrao') ? 'já tem as tabelas' : 'sem as tabelas';
    if (!$simular) foreach ($blocos as $b) $u->exec($b);
    $menus = PerfisPadrao::menus($u);
    $rel['menus_ativos'] = count($menus);
    $atual = MigracaoCrud::existe($u, 'perfil_padrao_permissao') ? PerfisPadrao::catalogo($u) : [1 => [], 2 => [], 3 => []];
    foreach (PerfisPadrao::NIVEIS as $n => [$codigo, $nomes]) {
        $regras = PerfisPadrao::regras($menus, $n);
        $vazio = !$atual[$n];
        $info = ['perfil' => $codigo . ' — ' . $nomes[0], 'pelas_regras' => count($regras) . ' menu(s)', 'catalogo_atual' => count($atual[$n]) . ' menu(s)'];
        if ($simular) { $info['faria'] = $vazio || $recriar ? 'grava as permissões pelas regras' : 'mantém o catálogo (já ajustado)'; $rel['niveis'][$n] = $info; continue; }
        if (!MigracaoCrud::primeiro($u, 'perfil_padrao', ['codigo' => $codigo]))
            MigracaoCrud::inserir($u, 'perfil_padrao', ['codigo' => $codigo, 'nivel' => $n, 'nome_pt' => $nomes[0], 'nome_en' => $nomes[1], 'nome_es' => $nomes[2],
                'descricao_pt' => $descr[$n][0], 'descricao_en' => $descr[$n][1], 'descricao_es' => $descr[$n][2], 'alterado_em' => date('Y-m-d H:i:s'), 'alterado_por' => 'migração 470']);
        if ($vazio || $recriar) {
            foreach ($atual[$n] as $cm => $f) { $s = $u->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['perfil_padrao_permissao', json_encode(['codpadraopermissao' => $f['_id']])]); $s->fetchAll(); $s->closeCursor(); }
            foreach ($regras as $cm => $f) MigracaoCrud::inserir($u, 'perfil_padrao_permissao', ['codigo_perfil' => $codigo, 'codigo_menu' => $cm] + $f);
            $info['gravado'] = count($regras) . ' menu(s) pelas regras';
        } else $info['gravado'] = 'catálogo mantido';
        $rel['niveis'][$n] = $info;
    }

    // menu e ajuda
    $ref = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'SEGURANCA_PERFIS_PERMISSOES']);
    if (!$ref) throw new RuntimeException('SEGURANCA_PERFIS_PERMISSOES não existe no universal');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'SEGURANCA', 'codigo' => 'SEGURANCA_PERFIS_PADRAO', 'label' => 'Perfis padrão',
        'label_pt' => 'Perfis padrão', 'label_en' => 'Standard profiles', 'label_es' => 'Perfiles estándar', 'url' => '/principal/seguranca_perfis_padrao.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 5) + 1, 'icone' => 'bi-layers', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'SEGURANCA_PERFIS_PADRAO']);
    if ($simular) $rel['menu'] = $existe ? 'já existe' : 'será criado em Segurança, depois de Perfis e Permissões';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    $tit = ['Perfis padrão', 'Standard profiles', 'Perfiles estándar'];
    $txt = [
        '<p>Três perfis-modelo que valem para todas as empresas: <strong>1. Administrador da empresa</strong>, <strong>2. Gestor</strong> e <strong>3. Usuário</strong>. O catálogo fica no banco central; esta tela é só do administrador do Green.</p><p><strong>Perfil × grupo</strong>: o <em>perfil</em> diz o que a pessoa pode fazer (permissões; um por usuário). O <em>grupo</em> diz de que equipe ela faz parte (responsabilidades e regras de responsáveis; vários por usuário). Os perfis padrão não mexem em grupos.</p><p><strong>Como usar</strong>: escolha o nível, ajuste as permissões de cada transação (Ver, Ver tudo, Incluir, Editar, Excluir, Excel, PDF e arquivos) e salve. Em <em>Aplicar na empresa</em>, escolha a empresa e clique em <em>Simular</em>: aparece quantas permissões serão incluídas, alteradas e tiradas. <em>Aplicar</em> cria o perfil (PADRAO_ADM_EMPRESA, PADRAO_GESTOR ou PADRAO_USUARIO) se faltar e iguala as permissões dele ao catálogo. Os outros perfis da empresa e os usuários não mudam: o perfil de cada usuário continua sendo escolhido em Segurança › Usuários.</p>',
        '<p>Three template profiles for all companies: <strong>1. Company administrator</strong>, <strong>2. Manager</strong> and <strong>3. User</strong>. The catalog lives in the central database; only the Green administrator sees this screen.</p><p><strong>Profile × group</strong>: the <em>profile</em> says what the person can do (permissions; one per user). The <em>group</em> says which team they belong to (responsibilities and responsible rules; several per user). Standard profiles do not change groups.</p><p><strong>How to use</strong>: pick the level, adjust the permissions of each transaction and save. In <em>Apply to company</em>, pick the company and click <em>Simulate</em> to see how many permissions will be added, changed and removed. <em>Apply</em> creates the profile (PADRAO_ADM_EMPRESA, PADRAO_GESTOR or PADRAO_USUARIO) if missing and makes its permissions equal to the catalog. Other company profiles and users do not change: each user\'s profile is still chosen in Security › Users.</p>',
        '<p>Tres perfiles modelo para todas las empresas: <strong>1. Administrador de la empresa</strong>, <strong>2. Gestor</strong> y <strong>3. Usuario</strong>. El catálogo está en la base central; solo el administrador de Green ve esta pantalla.</p><p><strong>Perfil × grupo</strong>: el <em>perfil</em> dice lo que la persona puede hacer (permisos; uno por usuario). El <em>grupo</em> dice de qué equipo forma parte (responsabilidades y reglas de responsables; varios por usuario). Los perfiles estándar no cambian grupos.</p><p><strong>Cómo usar</strong>: elija el nivel, ajuste los permisos de cada transacción y guarde. En <em>Aplicar en la empresa</em>, elija la empresa y haga clic en <em>Simular</em> para ver cuántos permisos se incluirán, cambiarán y quitarán. <em>Aplicar</em> crea el perfil (PADRAO_ADM_EMPRESA, PADRAO_GESTOR o PADRAO_USUARIO) si falta e iguala sus permisos al catálogo. Los demás perfiles y los usuarios no cambian: el perfil de cada usuario se sigue eligiendo en Seguridad › Usuarios.</p>',
    ];
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'SEGURANCA_PERFIS_PADRAO']);
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'será atualizada' : 'será incluída';
        elseif (!$a) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'SEGURANCA_PERFIS_PADRAO'] + $d); $rel['ajuda'] = 'incluída'; }
        else { $k = ['transacao' => 'SEGURANCA_PERFIS_PADRAO']; foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $k = [$pk => $a[$pk]]; break; } MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $d); $rel['ajuda'] = 'atualizada'; }
    }

    // o que "Aplicar" faria em cada empresa (somente leitura)
    $catalogo = $simular ? null : PerfisPadrao::catalogo($u);
    foreach (EmpresasBancos::lista($env) as $banco) {
        try {
            $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
            $linha = [];
            foreach (PerfisPadrao::NIVEIS as $n => [$codigo]) {
                $c = $catalogo[$n] ?? PerfisPadrao::regras($menus, $n);
                $s = PerfisPadrao::aplicar($p, $c, $n, true);
                $linha[] = $codigo . ': ' . ($s['perfil_existe'] ? 'existe' : 'novo') . " +{$s['incluir']} ~{$s['alterar']} -{$s['tirar']}" . ($s['menus_ausentes'] ? ' (' . count($s['menus_ausentes']) . ' menu(s) sem cadastro na empresa)' : '');
            }
            $rel['empresas_simulacao'][$banco] = implode(' · ', $linha);
        } catch (Throwable $e) { $rel['empresas_simulacao'][$banco] = 'ERRO: ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
