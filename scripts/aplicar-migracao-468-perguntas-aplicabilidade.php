<?php
declare(strict_types=1);

/*
 * Migração 468 (09/12/2026): perguntas-chave de aplicabilidade das leis (reunião com o Ricardo, 07/12; decisões de 09/12:
 * base = questionário 20 como está, uma pergunta-chave por lei/norma, quem aprova = usuários com perfil ADMINISTRADOR).
 *
 * 1. glegislacao_dbp: tabelas aplicab_pergunta e aplicab_pergunta_lei e as views vw_aplicab_pergunta_grid,
 *    vw_aplicab_pergunta_lei e vw_aplicab_pergunta_amostra (database/468_aplicab_perguntas.sql).
 * 2. Grupos: as leis vigentes do questionário 20 (universal) agrupadas por norma (AplicabilidadePerguntas::gruposDoQuestionario);
 *    cada grupo novo entra SEM_TEXTO, com as leis e a amostra dos itens. Grupo que já existe: só entram as leis que faltam
 *    (nada é apagado nem reescrito). Revogadas e leis fora do catálogo ficam de fora (listadas).
 * 3. Menu Manutenção Legal › Perguntas de aplicabilidade (LEGISLACAO_PERGUNTAS_APLICAB, depois de Categorias de leis;
 *    só o ADMINISTRADOR) e a ajuda da tela.
 * Nenhuma chamada de IA (o texto é gerado pela tela) e nenhum e-mail ou aviso.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-468-perguntas-aplicabilidade.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/AplicabilidadePerguntas.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '468', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'grupos' => [], 'fora' => [], 'menu' => null, 'ajuda' => null];
$cat = new MenuCatalogoService($env);

// ---------------------------------------------------------------- 1) estrutura em glegislacao_dbp
try {
    $leg = AplicabilidadePerguntas::legislacao();
    $leg->exec('SET NAMES utf8mb4');
    $sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/468_aplicab_perguntas.sql'));
    $blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
    if (count($blocos) !== 5) throw new RuntimeException('Esperados 5 comandos na 468, achados ' . count($blocos));
    $rel['legislacao']['antes'] = MigracaoCrud::existe($leg, 'aplicab_pergunta') ? 'já tem as tabelas (regrava as views)' : 'sem as tabelas';
    if (!$simular) { foreach ($blocos as $b) $leg->exec($b); $rel['legislacao']['depois'] = 'tabelas e views ok'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['legislacao']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- 2) grupos do questionário 20
try {
    $u = $cat->universal();
    [$grupos, $fora] = AplicabilidadePerguntas::gruposDoQuestionario($u);
    $rel['fora'] = ['revogadas (' . count($fora['revogadas']) . ')' => implode(', ', $fora['revogadas']), 'nao_achadas_no_catalogo' => $fora['nao_achadas']];
    $existentes = [];
    if (!$simular || MigracaoCrud::existe(AplicabilidadePerguntas::legislacao(), 'aplicab_pergunta'))
        foreach (AplicabilidadePerguntas::lista() as $p) $existentes[(string)$p['GRUPO']] = (int)$p['CODAPLICABPERGUNTA'];
    $ordem = 0; $novos = 0; $leisNovas = 0;
    foreach ($grupos as $g => $d) {
        $ordem += 10;
        $linha = count($d['leis']) . ' lei(s): ' . implode(', ', array_map(static fn($l) => $l['codigo'], $d['leis'])) . ' · ' . $d['total_itens'] . ' itens';
        $id = $existentes[$g] ?? 0;
        if ($simular) { $rel['grupos'][$g] = ($id ? 'já existe · ' : 'novo · ') . $linha; continue; }
        if (!$id) {
            $id = AplicabilidadePerguntas::incluir($g, ['SITUACAO' => 'SEM_TEXTO', 'ORIGEM' => 'Q20', 'ORDEM' => $ordem, 'AMOSTRA_ITENS' => json_encode($d['amostra'], JSON_UNESCAPED_UNICODE)]);
            if (!$id) throw new RuntimeException("não foi possível incluir o grupo $g");
            $novos++;
        }
        $ja = [];
        foreach (AplicabilidadePerguntas::leis($id) as $l) $ja[(int)$l['CODLEGISLACAO']] = true;
        $n = 0;
        foreach ($d['leis'] as $cod => $l) if (!isset($ja[$cod])) { AplicabilidadePerguntas::incluirLei($id, (int)$cod, 'Q20', (int)$l['itens']); $n++; }
        $leisNovas += $n;
        $rel['grupos'][$g] = ($existentes[$g] ?? 0 ? 'já existia' : 'incluído') . ' (#' . $id . ') · ' . $linha . ($n ? " · $n lei(s) ligada(s)" : '');
    }
    $rel['resumo'] = count($grupos) . ' grupo(s)' . ($simular ? '' : " · $novos novo(s) · $leisNovas lei(s) ligada(s)");
} catch (Throwable $e) { $rel['ok'] = false; $rel['grupos']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- 3) menu e ajuda
try {
    $u = $cat->universal();
    $menu = static fn(string $c): ?array => ($r = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $c])) ? array_change_key_case($r) : null;
    $mnt = $menu('MANUTENCAO_LEGAL'); $ref = $menu('LEGISLACAO_CATEGORIAS') ?? $menu('ASSUNTOS');
    if (!$mnt) throw new RuntimeException('MANUTENCAO_LEGAL não existe no universal');
    $dados = ['codmenu_pai' => (int)$mnt['codmenu'], 'modulo' => $mnt['modulo'] ?? 'MANUTENCAO_LEGAL', 'codigo' => 'LEGISLACAO_PERGUNTAS_APLICAB', 'label' => 'Perguntas de aplicabilidade',
        'label_pt' => 'Perguntas de aplicabilidade', 'label_en' => 'Applicability questions', 'label_es' => 'Preguntas de aplicabilidad', 'url' => '/principal/manutencaolegal_perguntas_aplicabilidade.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 65) + 2, 'icone' => 'bi-patch-question', 'ativo' => 1];
    if ($simular) $rel['menu'] = $menu('LEGISLACAO_PERGUNTAS_APLICAB') ? 'já existe (será conferido)' : 'será criado em Manutenção Legal, depois de Categorias de leis';
    else {
        $g = $cat->gravar($dados);
        $erros = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO'));
        if ($erros) $rel['ok'] = false;
        $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)' . ($erros ? ', ERRO em: ' . implode(', ', array_keys($erros)) : '');
    }
    $tit = ['pt' => 'Perguntas de aplicabilidade', 'en' => 'Applicability questions', 'es' => 'Preguntas de aplicabilidad'];
    $txt = [
        'pt' => '<p>Catálogo central das <strong>perguntas-chave de aplicabilidade</strong>: uma pergunta por norma (NR 12, NR 13, RDC 216/2004...), em linguagem simples, cujo "Sim" quer dizer que a norma vale para a unidade. Só o administrador do Green vê esta tela, e qualquer usuário com perfil ADMINISTRADOR pode aprovar.</p>'
            . '<p><strong>De onde vêm</strong>: as normas e as leis de cada uma vêm do questionário 20 (Avaliação de Requisitos Legais), que é o checklist de cumprimento. As leis revogadas ficam de fora. Cada lei de um grupo é uma variante da norma (por exemplo: a própria empresa, prestador de serviço, condomínio) e tem uma dica de quando escolhê-la.</p>'
            . '<p><strong>Como usar</strong>: <em>Gerar com IA</em> escreve a pergunta (português, inglês e espanhol), a ajuda e as dicas, lendo o texto das variantes e uma amostra dos itens do checklist; usa o limite de IA da empresa em que você está. Abra a pergunta, ajuste o texto e as dicas, inclua ou tire leis pelo código e clique em <em>Salvar e aprovar</em>. Só as perguntas <strong>aprovadas</strong> entram no Questionário de aplicabilidade das unidades. <em>Recusar</em> tira a pergunta do questionário (com o motivo). Editar uma pergunta aprovada a volta para rascunho até alguém aprovar de novo.</p>',
        'en' => '<p>Central catalog of <strong>key applicability questions</strong>: one question per standard (NR 12, NR 13, RDC 216/2004...), in plain language, where "Yes" means the standard applies to the unit. Only the Green administrator sees this screen, and any user with the ADMINISTRADOR profile can approve.</p>'
            . '<p><strong>Where they come from</strong>: the standards and their laws come from questionnaire 20 (Legal Requirements Assessment), the compliance checklist. Revoked laws are left out. Each law in a group is a variant of the standard (e.g. the company itself, service provider, condominium) and has a hint on when to choose it.</p>'
            . '<p><strong>How to use</strong>: <em>Generate with AI</em> writes the question (Portuguese, English and Spanish), the help and the hints, reading the variant texts and a sample of the checklist items; it uses the AI limit of the company you are in. Open the question, adjust the text and hints, add or remove laws by code and click <em>Save and approve</em>. Only <strong>approved</strong> questions go into the units\' Applicability questionnaire. <em>Reject</em> removes the question from the questionnaire (with a reason). Editing an approved question puts it back to draft until someone approves it again.</p>',
        'es' => '<p>Catálogo central de las <strong>preguntas clave de aplicabilidad</strong>: una pregunta por norma (NR 12, NR 13, RDC 216/2004...), en lenguaje simple, cuyo "Sí" significa que la norma vale para la unidad. Solo el administrador de Green ve esta pantalla, y cualquier usuario con perfil ADMINISTRADOR puede aprobar.</p>'
            . '<p><strong>De dónde vienen</strong>: las normas y sus leyes vienen del cuestionario 20 (Evaluación de Requisitos Legales), que es el checklist de cumplimiento. Las leyes revocadas quedan fuera. Cada ley de un grupo es una variante de la norma (por ejemplo: la propia empresa, prestador de servicios, condominio) y tiene una sugerencia de cuándo elegirla.</p>'
            . '<p><strong>Cómo usar</strong>: <em>Generar con IA</em> escribe la pregunta (portugués, inglés y español), la ayuda y las sugerencias, leyendo el texto de las variantes y una muestra de los ítems del checklist; usa el límite de IA de la empresa en la que usted está. Abra la pregunta, ajuste el texto y las sugerencias, incluya o quite leyes por el código y haga clic en <em>Guardar y aprobar</em>. Solo las preguntas <strong>aprobadas</strong> entran en el Cuestionario de aplicabilidad de las unidades. <em>Rechazar</em> quita la pregunta del cuestionario (con el motivo). Editar una pregunta aprobada la vuelve a borrador hasta que alguien la apruebe de nuevo.</p>',
    ];
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['ajuda'] = 'sem ajuda_transacoes no universal';
    else {
        $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_PERGUNTAS_APLICAB']);
        $d = ['ativo' => 1];
        foreach (['pt', 'en', 'es'] as $lg) { $d['titulo_' . $lg] = $tit[$lg]; $d['texto_' . $lg] = $txt[$lg]; }
        if ($simular) $rel['ajuda'] = $atual ? 'será atualizada' : 'será incluída';
        elseif (!$atual) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_PERGUNTAS_APLICAB'] + $d); $rel['ajuda'] = 'incluída'; }
        else {
            $chave = ['transacao' => (string)$atual['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($atual[$pk]) && $atual[$pk] !== '') { $chave = [$pk => $atual[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $d); $rel['ajuda'] = 'atualizada';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['menu'] ??= 'ERRO: ' . $e->getMessage(); $rel['erro_menu_ajuda'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
