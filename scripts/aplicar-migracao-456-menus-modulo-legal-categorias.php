<?php
declare(strict_types=1);

/*
 * Migração 456 (08/12/2026) — pedidos da reunião de 07/12/2026 com o Ricardo:
 *   1. Manutenção Legal › Categorias de leis: tela para o ADMINISTRADOR manter o catálogo central de categorias
 *      (glegislacao_dbp.legislacao_categoria, migração 407). Cria a view vw_legislacao_categoria_grid e o menu LEGISLACAO_CATEGORIAS.
 *   2. Módulo Legal: um grupo de menu por assunto, como já é em Licenças. "Controles e evidências" passa a ser "Controles"
 *      e os itens de Treinamentos, Infraestrutura e Medição e Monitoramento vão para grupos próprios no mesmo nível:
 *        Requisitos · Licenças · Levantamentos · Controles · Treinamentos · Infraestrutura · Medição e Monitoramento · Meu espaço
 *      Só muda o lugar dos itens (mesmos códigos e codmenu): as permissões continuam as mesmas.
 *   3. Ajuda da tela nova (universal, ajuda_transacoes LEGISLACAO_CATEGORIAS).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-456-menus-modulo-legal-categorias.php [--simular]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$bancoLeg = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
$rel = ['ok' => true, 'migracao' => '456', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'menus' => [], 'ajuda' => []];

// ---------------------------------------------------------------- 1) glegislacao_dbp: view da tela
try {
    $leg = GreenPortalDatabase::connect($env, $bancoLeg, 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $leg->exec('SET NAMES utf8mb4');
    $rel['legislacao']['categorias'] = (int)$leg->query('SELECT COUNT(*) FROM legislacao_categoria')->fetchColumn();
    if ($simular) $rel['legislacao']['view'] = 'vw_legislacao_categoria_grid será criada/regravada';
    else {
        $leg->exec('CREATE OR REPLACE VIEW `vw_legislacao_categoria_grid` AS SELECT `CODCATEGORIALEGISLACAO`, `NOME` FROM `legislacao_categoria`');
        $s = $leg->prepare('CALL sp_crud_select(:t,NULL,NULL,1000,0)'); $s->execute(['t' => 'vw_legislacao_categoria_grid']); $n = count($s->fetchAll(PDO::FETCH_ASSOC)); $s->closeCursor();
        $rel['legislacao']['view'] = "vw_legislacao_categoria_grid ok ($n categoria(s))";
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['legislacao']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- 2) menus (universal + réplica nas empresas)
$cat = new MenuCatalogoService($env);
$resultado = static function (array $g) use (&$rel): string {
    $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
    if ($erros) $rel['ok'] = false;
    return 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)' . ($erros ? ', ERRO em: ' . implode(', ', array_keys($erros)) : '');
};
try {
    $u = $cat->universal();
    $menu = static fn(string $c): ?array => ($r = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $c])) ? array_change_key_case($r) : null;
    $ml = $menu('MODULO_LEGAL'); $mnt = $menu('MANUTENCAO_LEGAL');
    if (!$ml || !$mnt) throw new RuntimeException('MODULO_LEGAL ou MANUTENCAO_LEGAL não existe no universal');

    // 2a) Categorias de leis em Manutenção Legal (depois de Assuntos)
    $ass = $menu('ASSUNTOS');
    $dados = ['codmenu_pai' => (int)$mnt['codmenu'], 'modulo' => $mnt['modulo'] ?? 'MANUTENCAO_LEGAL', 'codigo' => 'LEGISLACAO_CATEGORIAS', 'label' => 'Categorias de leis',
        'label_pt' => 'Categorias de leis', 'label_en' => 'Law categories', 'label_es' => 'Categorías de leyes', 'url' => '/principal/manutencaolegal_categorias.php',
        'nivel' => (int)($ass['nivel'] ?? 2), 'ordem' => (int)($ass['ordem'] ?? 60) + 5, 'icone' => 'bi-tags', 'ativo' => 1];
    $rel['menus']['LEGISLACAO_CATEGORIAS'] = $simular ? ($menu('LEGISLACAO_CATEGORIAS') ? 'já existe (será conferido)' : 'será criado em Manutenção Legal, depois de Assuntos') : $resultado($cat->gravar($dados));

    // 2b) grupos do Módulo Legal
    $grupos = [
        'ML_GRUPO_CONTROLES' => ['Controles', 'Controls', 'Controles', 40, 'bi-shield-check'],
        'ML_GRUPO_TREINAMENTOS' => ['Treinamentos', 'Trainings', 'Capacitaciones', 42, 'bi-mortarboard'],
        'ML_GRUPO_INFRAESTRUTURA' => ['Infraestrutura', 'Infrastructure', 'Infraestructura', 44, 'bi-building-gear'],
    ];
    foreach ($grupos as $codigo => [$pt, $en, $es, $ordem, $icone]) {
        $d = ['codmenu_pai' => (int)$ml['codmenu'], 'modulo' => $ml['modulo'] ?? 'MODULO_LEGAL', 'codigo' => $codigo, 'label' => $pt, 'label_pt' => $pt, 'label_en' => $en, 'label_es' => $es,
            'url' => null, 'nivel' => 2, 'ordem' => $ordem, 'icone' => $icone, 'ativo' => 1];
        $rel['menus'][$codigo] = $simular ? ($menu($codigo) ? "existe: passa a se chamar \"$pt\"" : "será criado: \"$pt\" (ordem $ordem)") : $resultado($cat->gravar($d));
    }
    // 2c) itens que mudam de grupo (só o pai; mesmos códigos, mesmas permissões)
    $mover = [
        'HOME_TREINAMENTOS' => ['ML_GRUPO_TREINAMENTOS', 1], 'MODULOLEGAL_TREINAMENTOS' => ['ML_GRUPO_TREINAMENTOS', 10], 'RESP_REGRAS_TREINAMENTOS' => ['ML_GRUPO_TREINAMENTOS', 20], 'ML_TIPOS_TREINAMENTO' => ['ML_GRUPO_TREINAMENTOS', 30],
        'HOME_INFRAESTRUTURA' => ['ML_GRUPO_INFRAESTRUTURA', 1], 'MODULOLEGAL_INFRAESTRUTURA' => ['ML_GRUPO_INFRAESTRUTURA', 10], 'RESP_REGRAS_INFRAESTRUTURA' => ['ML_GRUPO_INFRAESTRUTURA', 20], 'ML_TIPOS_INFRAESTRUTURA' => ['ML_GRUPO_INFRAESTRUTURA', 30],
        'MEDICAO_MONITORAMENTO' => ['MODULO_LEGAL', 46],
    ];
    foreach ($mover as $codigo => [$pai, $ordem]) {
        $item = $menu($codigo);
        if (!$item) { $rel['menus'][$codigo] = 'não existe no universal (nada a mover)'; continue; }
        if ($simular) { $rel['menus'][$codigo] = 'vai para ' . $pai . ' (ordem ' . $ordem . ')'; continue; }
        $p = $menu($pai);
        if (!$p) { $rel['ok'] = false; $rel['menus'][$codigo] = "ERRO: grupo $pai não existe"; continue; }
        $d = ['codigo' => $codigo, 'codmenu_pai' => (int)$p['codmenu'], 'ordem' => $ordem];
        if ($codigo === 'MEDICAO_MONITORAMENTO') { $d['nivel'] = 2; $d['icone'] = 'bi-speedometer2'; }
        $rel['menus'][$codigo] = 'movido para ' . $pai . ' (' . $resultado($cat->gravar($d, (int)$item['codmenu'])) . ')';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['menus']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- 3) Ajuda da tela nova
try {
    $u = $cat->universal();
    $textos = [
        'titulo' => ['pt' => 'Categorias de leis', 'en' => 'Law categories', 'es' => 'Categorías de leyes'],
        'texto' => [
            'pt' => '<p>Catálogo central das <strong>categorias de leis</strong>, mantido só pelo administrador do Green. A categoria agrupa leis por assunto de trabalho (por exemplo: Segurança de Alimentos, Folha de pagamento, Saúde Ocupacional).</p><p><strong>Onde a categoria é usada</strong>: em Requisitos legais, botão <em>Categorias</em>, a empresa liga a lei a uma ou mais categorias (vale só para ela; sem ligação própria, vale a ligação central); em <em>Responsáveis e avisos (Requisitos legais)</em>, cada categoria recebe o seu responsável, e as leis da categoria vão para ele.</p><p><strong>Como usar</strong>: inclua uma linha e digite o nome; o código é gerado pelo sistema. O nome não pode repetir. Antes de excluir uma categoria, confira se ela não está em uso, porque as leis e os responsáveis ligados a ela deixam de aparecer por ela.</p>',
            'en' => '<p>Central catalog of <strong>law categories</strong>, maintained only by the Green administrator. A category groups laws by work subject (e.g. Food safety, Payroll, Occupational health).</p><p><strong>Where it is used</strong>: in Legal requirements, <em>Categories</em> button, the company links a law to one or more categories (valid only for that company; without its own link, the central link applies); in <em>Owners and notices (Legal requirements)</em>, each category gets its owner, and the category laws go to that owner.</p><p><strong>How to use</strong>: add a row and type the name; the code is generated by the system. Names cannot repeat. Before deleting a category, check that it is not in use, because the laws and owners linked to it stop showing under it.</p>',
            'es' => '<p>Catálogo central de las <strong>categorías de leyes</strong>, mantenido solo por el administrador de Green. La categoría agrupa leyes por tema de trabajo (por ejemplo: Seguridad alimentaria, Nómina, Salud ocupacional).</p><p><strong>Dónde se usa</strong>: en Requisitos legales, botón <em>Categorías</em>, la empresa vincula la ley a una o más categorías (vale solo para ella; sin vínculo propio, vale el vínculo central); en <em>Responsables y avisos (Requisitos legales)</em>, cada categoría recibe su responsable, y las leyes de la categoría van a él.</p><p><strong>Cómo usar</strong>: incluya una fila y escriba el nombre; el código lo genera el sistema. El nombre no puede repetirse. Antes de eliminar una categoría, verifique que no esté en uso, porque las leyes y los responsables vinculados dejan de aparecer por ella.</p>',
        ],
    ];
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['ajuda'] = 'sem ajuda_transacoes no universal';
    else {
        $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_CATEGORIAS']);
        $dados = ['ativo' => 1];
        foreach (['pt', 'en', 'es'] as $lg) { $dados['titulo_' . $lg] = $textos['titulo'][$lg]; $dados['texto_' . $lg] = $textos['texto'][$lg]; }
        if ($simular) $rel['ajuda'] = $atual ? 'será atualizada' : 'será incluída';
        elseif (!$atual) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_CATEGORIAS'] + $dados); $rel['ajuda'] = 'incluída'; }
        else {
            $chave = ['transacao' => (string)$atual['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($atual[$pk]) && $atual[$pk] !== '') { $chave = [$pk => $atual[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados); $rel['ajuda'] = 'atualizada';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
