<?php
declare(strict_types=1);

/*
 * Migração 471 (09/12/2026): Administração › Implantação de clientes (reunião com o Ricardo, 07/12: checklist de implantação de
 * cliente novo). Só cria o menu ADMINISTRACAO_IMPLANTACAO (no grupo Administração; só o ADMINISTRADOR) e a ajuda da tela.
 * A tela é somente leitura (classes/ImplantacaoChecklist.php). Pode ser executada mais de uma vez.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-471-implantacao.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$cat = new MenuCatalogoService(GreenPortalDatabase::env());
$rel = ['ok' => true, 'migracao' => '471', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $u = $cat->universal();
    $ref = null;
    foreach (MigracaoCrud::selecionar($u, 'menus') as $m) if (str_ends_with(strtolower((string)($m['url'] ?? '')), 'administracao_unidades.php')) { $ref = $m; break; }
    if (!$ref) throw new RuntimeException('menu de Unidades (administracao_unidades.php) não achado no universal, para saber o grupo Administração');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'PRINCIPAL', 'codigo' => 'ADMINISTRACAO_IMPLANTACAO', 'label' => 'Implantação de clientes',
        'label_pt' => 'Implantação de clientes', 'label_en' => 'Customer onboarding', 'label_es' => 'Implantación de clientes', 'url' => '/principal/administracao_implantacao.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => 1, 'icone' => 'bi-list-check', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'ADMINISTRACAO_IMPLANTACAO']);
    if ($simular) $rel['menu'] = ($existe ? 'já existe' : 'será criado') . ' no grupo do menu Unidades (codmenu pai ' . $ref['codmenu_pai'] . ')';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    $tit = ['Implantação de clientes', 'Customer onboarding', 'Implantación de clientes'];
    $txt = [
        '<p>Checklist de implantação de cliente novo, <strong>conferido pelo sistema</strong>: em vez de marcar à mão, a tela olha os cadastros de cada empresa e diz se o passo está <strong>OK</strong>, <strong>parcial</strong> ou <strong>pendente</strong>, com o número que comprova.</p><p><strong>Passos</strong>: 1. empresa ativa no cadastro central; 2. módulos contratados ligados; 3. unidades (e marcadas para o Módulo Legal); 4. usuários com perfil; 5. perfis padrão dos 3 níveis; 6. usuários nos grupos (equipes); 7. questionário de aplicabilidade respondido; 8. levantamento de leis por unidade; 9. responsáveis atribuídos; 10. perfis de atribuições aprovados (e quem aprova cada pilar, para o encaminhamento dos potenciais da IA); 11. inteligência artificial; 12. alertas por e-mail (SMTP).</p><p><strong>Como usar</strong>: sem empresa escolhida, a tela mostra todas as empresas lado a lado (passe o mouse no símbolo para ver o detalhe). Escolha uma empresa para ver o detalhe e o botão que abre a tela de cada passo. Os links abrem a tela na empresa em que você está logado. Só o administrador do Green vê esta tela; nada é gravado.</p>',
        '<p>New customer onboarding checklist, <strong>checked by the system</strong>: instead of ticking by hand, the screen looks at each company\'s records and says whether the step is <strong>OK</strong>, <strong>partial</strong> or <strong>pending</strong>, with the number that proves it.</p><p><strong>Steps</strong>: 1. company active in the central register; 2. contracted modules enabled; 3. units (and marked for the Legal Module); 4. users with a profile; 5. standard profiles of the 3 levels; 6. users in groups (teams); 7. applicability questionnaire answered; 8. legal survey per unit; 9. responsibles assigned; 10. responsibility profiles approved (and who approves each pillar, for AI potentials routing); 11. artificial intelligence; 12. e-mail alerts (SMTP).</p><p><strong>How to use</strong>: with no company chosen, the screen shows all companies side by side (hover the symbol for details). Choose a company to see the details and the button that opens each step\'s screen. Links open the screen in the company you are logged into. Only the Green administrator sees this screen; nothing is saved.</p>',
        '<p>Checklist de implantación de cliente nuevo, <strong>verificado por el sistema</strong>: en lugar de marcar a mano, la pantalla mira los registros de cada empresa y dice si el paso está <strong>OK</strong>, <strong>parcial</strong> o <strong>pendiente</strong>, con el número que lo comprueba.</p><p><strong>Pasos</strong>: 1. empresa activa en el registro central; 2. módulos contratados activados; 3. unidades (y marcadas para el Módulo Legal); 4. usuarios con perfil; 5. perfiles estándar de los 3 niveles; 6. usuarios en grupos (equipos); 7. cuestionario de aplicabilidad respondido; 8. levantamiento de leyes por unidad; 9. responsables asignados; 10. perfiles de atribuciones aprobados (y quién aprueba cada pilar, para el envío de los potenciales de IA); 11. inteligencia artificial; 12. alertas por e-mail (SMTP).</p><p><strong>Cómo usar</strong>: sin empresa elegida, la pantalla muestra todas las empresas lado a lado (pase el mouse por el símbolo para ver el detalle). Elija una empresa para ver el detalle y el botón que abre la pantalla de cada paso. Los enlaces abren la pantalla en la empresa en la que usted está conectado. Solo el administrador de Green ve esta pantalla; nada se guarda.</p>',
    ];
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'ADMINISTRACAO_IMPLANTACAO']);
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'será atualizada' : 'será incluída';
        elseif (!$a) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'ADMINISTRACAO_IMPLANTACAO'] + $d); $rel['ajuda'] = 'incluída'; }
        else { $k = ['transacao' => 'ADMINISTRACAO_IMPLANTACAO']; foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $k = [$pk => $a[$pk]]; break; } MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $d); $rel['ajuda'] = 'atualizada'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
