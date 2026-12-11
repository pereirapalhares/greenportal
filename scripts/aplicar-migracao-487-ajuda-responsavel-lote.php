<?php
declare(strict_types=1);

/*
 * Migração 487 (11/12/2026) — Ajuda do Responsável dos requisitos (teste da Arno, lg665).
 * Universal (ajuda_transacoes), PT/EN/ES. Não mexe nos bancos das empresas. Pode ser executada mais de uma vez.
 *   1. modal_gpRespLote — Ajuda da janela "Responsável em lote" (botão de pessoa com ✓ em Requisitos legais).
 *   2. modulolegal_requisitoslegais — ACRESCENTA a seção "Responsável em lote" no fim da Ajuda da tela (se ainda não tem).
 *   3. LEGISLACAO_LEVANTAMENTO_PLANILHA (Levantamento por planilha) — ACRESCENTA a seção "Responsável ao aplicar" (se ainda não tem).
 * Nos itens 2 e 3 o texto atual é mantido; sem Ajuda cadastrada para a transação, a seção vira a Ajuda dela.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-487-ajuda-responsavel-lote.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '487', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => []];

$janela = [
    'titulo_pt' => 'Ajuda — Responsável em lote',
    'titulo_en' => 'Help — Batch owner',
    'titulo_es' => 'Ayuda — Responsable en lote',
    'texto_pt' => '<p><strong>Para que serve:</strong> definir de uma vez quem responde por vários requisitos legais (lei × unidade): um <strong>usuário</strong> ou uma <strong>equipe</strong> (grupo de usuários).</p>'
        . '<p><strong>Quais requisitos:</strong> os que estão nos <strong>filtros atuais</strong> do grid (unidade, lei, grupo, atendimento, busca), até 500 por vez. Desmarque os que não devem receber o responsável; <em>Todos</em> marca ou desmarca a lista.</p>'
        . '<p><strong>Responsável:</strong> já vem o <strong>Gestor</strong> da empresa (usuário com o perfil Gestor). Troque por outra pessoa ou por uma equipe, se for o caso. Com equipe, todos os usuários dela respondem.</p>'
        . '<p><strong>Substituir os responsáveis atuais:</strong> desmarcado, o responsável escolhido <em>se soma</em> a quem já responde; marcado, os responsáveis anteriores destes requisitos deixam de valer (ficam inativos, com histórico).</p>'
        . '<p><strong>O que acontece:</strong> o responsável vale para o requisito em todas as avaliações, aparece em <em>Meus requisitos</em> e nas pendências dele e recebe o <strong>aviso de atribuição</strong> em Alertas (e por e-mail quando o servidor de e-mail estiver configurado), além dos avisos de prazo. Gravar de novo não duplica: a mensagem mostra quantos já tinham.</p>'
        . '<p><strong>Ajustar um requisito só:</strong> use <em>Responsáveis e avisos</em> do requisito. A ação fica na auditoria (RESPONSAVEL_EM_LOTE) e exige poder editar Requisitos legais.</p>',
    'texto_en' => '<p><strong>Purpose:</strong> set at once who is responsible for several legal requirements (law × unit): a <strong>user</strong> or a <strong>team</strong> (user group).</p>'
        . '<p><strong>Which requirements:</strong> those in the grid <strong>current filters</strong> (unit, law, group, compliance, search), up to 500 at a time. Uncheck the ones that should not get the owner; <em>All</em> checks or unchecks the list.</p>'
        . '<p><strong>Owner:</strong> the company <strong>Manager</strong> (user with the Manager profile) comes preselected. Change it to another person or a team if needed. With a team, all its users are responsible.</p>'
        . '<p><strong>Replace current owners:</strong> unchecked, the chosen owner is <em>added</em> to the existing ones; checked, previous owners of these requirements stop applying (kept inactive, with history).</p>'
        . '<p><strong>What happens:</strong> the owner applies to the requirement in every assessment, shows in <em>My requirements</em> and their pending items, and gets the <strong>assignment notice</strong> in Alerts (and by e-mail once the mail server is configured), plus deadline notices. Saving again does not duplicate: the message shows how many already had it.</p>'
        . '<p><strong>Adjust a single requirement:</strong> use the requirement <em>Owners and notices</em>. The action is audited (RESPONSAVEL_EM_LOTE) and requires edit permission in Legal requirements.</p>',
    'texto_es' => '<p><strong>Para qué sirve:</strong> definir de una vez quién responde por varios requisitos legales (ley × unidad): un <strong>usuario</strong> o un <strong>equipo</strong> (grupo de usuarios).</p>'
        . '<p><strong>Qué requisitos:</strong> los de los <strong>filtros actuales</strong> de la cuadrícula (unidad, ley, grupo, cumplimiento, búsqueda), hasta 500 por vez. Desmarque los que no deben recibir el responsable; <em>Todos</em> marca o desmarca la lista.</p>'
        . '<p><strong>Responsable:</strong> viene el <strong>Gestor</strong> de la empresa (usuario con el perfil Gestor). Cámbielo por otra persona o un equipo si es el caso. Con un equipo, todos sus usuarios responden.</p>'
        . '<p><strong>Sustituir los responsables actuales:</strong> desmarcado, el responsable elegido <em>se suma</em> a quien ya responde; marcado, los responsables anteriores de estos requisitos dejan de valer (quedan inactivos, con historial).</p>'
        . '<p><strong>Qué ocurre:</strong> el responsable vale para el requisito en todas las evaluaciones, aparece en <em>Mis requisitos</em> y en sus pendientes y recibe el <strong>aviso de asignación</strong> en Alertas (y por correo cuando el servidor de correo esté configurado), además de los avisos de plazo. Guardar de nuevo no duplica: el mensaje muestra cuántos ya lo tenían.</p>'
        . '<p><strong>Ajustar un solo requisito:</strong> use <em>Responsables y avisos</em> del requisito. La acción queda en la auditoría (RESPONSAVEL_EM_LOTE) y exige permiso de edición en Requisitos legales.</p>',
];

$secoes = [
    'modulolegal_requisitoslegais' => [
        'marca' => 'data-ajuda-487="resp-lote"',
        'titulo' => ['Ajuda — Requisitos legais', 'Help — Legal requirements', 'Ayuda — Requisitos legales'],
        'pt' => '<p data-ajuda-487="resp-lote"><strong>Responsável em lote</strong> (pessoa com ✓, grupo Avaliação): define o usuário ou a equipe responsável pelos requisitos dos filtros atuais (até 500), já com o Gestor da empresa escolhido. O responsável recebe o aviso de atribuição em Alertas e passa a ver os requisitos em Meus requisitos. A janela tem a própria Ajuda.</p>',
        'en' => '<p data-ajuda-487="resp-lote"><strong>Batch owner</strong> (person with ✓, Assessment group): sets the user or team responsible for the requirements in the current filters (up to 500), with the company Manager preselected. The owner gets the assignment notice in Alerts and sees the requirements in My requirements. The window has its own Help.</p>',
        'es' => '<p data-ajuda-487="resp-lote"><strong>Responsable en lote</strong> (persona con ✓, grupo Evaluación): define el usuario o el equipo responsable de los requisitos de los filtros actuales (hasta 500), con el Gestor de la empresa ya elegido. El responsable recibe el aviso de asignación en Alertas y ve los requisitos en Mis requisitos. La ventana tiene su propia Ayuda.</p>',
    ],
    'LEGISLACAO_LEVANTAMENTO_PLANILHA' => [
        'marca' => 'data-ajuda-487="resp-aplicar"',
        'titulo' => ['Ajuda — Levantamento por planilha', 'Help — Spreadsheet survey', 'Ayuda — Relevamiento por planilla'],
        'pt' => '<p data-ajuda-487="resp-aplicar"><strong>Responsável ao aplicar:</strong> quando as propostas marcadas incluem requisitos, a confirmação de <em>Aplicar</em> pede o responsável dos requisitos incluídos. Vem o Gestor da empresa; troque por outro usuário ou por uma equipe, ou escolha "(sem responsável agora)". Quem já respondia por um requisito continua. Depois, ajuste em Requisitos legais › Responsável em lote.</p>',
        'en' => '<p data-ajuda-487="resp-aplicar"><strong>Owner when applying:</strong> when the checked proposals add requirements, the <em>Apply</em> confirmation asks for the owner of the added requirements. The company Manager comes preselected; change it to another user or a team, or choose "(no owner for now)". Existing owners stay. Adjust later in Legal requirements › Batch owner.</p>',
        'es' => '<p data-ajuda-487="resp-aplicar"><strong>Responsable al aplicar:</strong> cuando las propuestas marcadas incluyen requisitos, la confirmación de <em>Aplicar</em> pide el responsable de los requisitos incluidos. Viene el Gestor de la empresa; cámbielo por otro usuario o un equipo, o elija "(sin responsable por ahora)". Quien ya respondía sigue. Después, ajuste en Requisitos legales › Responsable en lote.</p>',
    ],
];

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('ajuda_transacoes não existe no universal (migração 066).');
    // 1. janela
    $atual = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'modal_gpRespLote']);
    if ($simular) $rel['universal']['modal_gpRespLote'] = $atual ? 'será atualizada' : 'será criada';
    elseif ($atual) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'modal_gpRespLote'], $janela + ['ativo' => 1]); $rel['universal']['modal_gpRespLote'] = 'atualizada'; }
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'modal_gpRespLote'] + $janela + ['ativo' => 1]); $rel['universal']['modal_gpRespLote'] = 'criada'; }
    // 2 e 3. seções acrescentadas
    foreach ($secoes as $tr => $s) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => $tr]);
        $a = $a ? array_change_key_case($a, CASE_LOWER) : null;
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), $s['marca'])) { $rel['universal'][$tr] = 'já tem a seção (nada a fazer)'; continue; }
        if ($simular) { $rel['universal'][$tr] = $a ? 'a seção será acrescentada no fim da Ajuda atual' : 'sem Ajuda cadastrada: a seção será a Ajuda da transação'; continue; }
        if ($a) {
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $s['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $s['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $s['es']]);
            $rel['universal'][$tr] = 'seção acrescentada';
        } else {
            MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => $s['titulo'][0], 'titulo_en' => $s['titulo'][1], 'titulo_es' => $s['titulo'][2],
                'texto_pt' => $s['pt'], 'texto_en' => $s['en'], 'texto_es' => $s['es'], 'ativo' => 1]);
            $rel['universal'][$tr] = 'Ajuda criada com a seção';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
