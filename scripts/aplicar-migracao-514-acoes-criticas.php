<?php
declare(strict_types=1);

/*
 * Migração 514 (15/12/2026): autorização de ações críticas (classes/AcaoCritica.php, principal/seguranca_liberacoes.php).
 * 1. Banco de cada empresa: tabelas acao_critica_config e acao_critica_pedido e as views (database/514_acoes_criticas.sql).
 *    Nada é ligado: cada empresa liga as ações em Segurança › Liberações.
 * 2. Menu SEGURANCA_LIBERACOES no grupo Segurança (mesmo grupo de Usuários), em todas as empresas.
 * 3. Ajuda da tela (ajuda_transacoes) em pt/en/es.
 * 4. Chave do selo dos pedidos (storage/chaves/acao_critica.key), criada se não existir.
 * Pode ser executada mais de uma vez.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-514-acoes-criticas.php [--simular] [--banco=a,b]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '514', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
$sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/514_acoes_criticas.sql'));
$blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
if (count($blocos) !== 4) { echo json_encode(['ok' => false, 'erro' => 'Esperados 4 comandos na 514, achados ' . count($blocos)]), PHP_EOL; exit(1); }
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $tem = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'acao_critica_pedido'")->fetchColumn();
        if ($simular) { $rel['bancos'][$banco] = $tem ? 'já tem as tabelas (views refeitas)' : 'tabelas serão criadas'; continue; }
        foreach ($blocos as $b) $pdo->exec($b);
        $rel['bancos'][$banco] = $tem ? 'já tinha; views refeitas' : 'tabelas criadas';
    } catch (Throwable $e) { $rel['ok'] = false; $rel['bancos'][$banco] = 'ERRO: ' . $e->getMessage(); }
}
$tit = ['Liberações (ações críticas)', 'Releases (critical actions)', 'Liberaciones (acciones críticas)'];
$txt = [
    '<p>Ações críticas para as quais a empresa pode exigir <strong>liberação de um aprovador</strong>: <strong>Baixar arquivo original</strong> (arquivos do GED — Baixar do visualizador e da lista de arquivos, inclusive documentos de fornecedores — e o PDF do documento assinado), <strong>Mudar permissões</strong> (Segurança › Permissões e Perfil) e <strong>Excluir em massa</strong> (5 ou mais linhas de uma vez).</p>'
    . '<ul><li><strong>Configuração</strong>: ligue cada ação e escolha o aprovador (um por ação). Tudo começa desligado. Quem tem Editar nesta tela (ou o ADMINISTRADOR) configura.</li>'
    . '<li>Com a ação ligada, quem tenta fazê-la vê a janela <strong>Liberação necessária</strong>, escreve o motivo e envia o pedido. O aprovador recebe um alerta.</li>'
    . '<li><strong>Pedidos pendentes</strong>: o aprovador (ou o ADMINISTRADOR) abre o pedido (duplo clique ou o botão da barra) e aprova ou recusa (a recusa pede uma observação). Quem pediu recebe um alerta com a decisão.</li>'
    . '<li>A liberação vale <strong>uma vez</strong>, para aquela pessoa e aquele item, por <strong>24 horas</strong>. Depois de usada, fica no <strong>Histórico</strong> como Usado.</li>'
    . '<li>O perfil ADMINISTRADOR e o próprio aprovador da ação não precisam pedir. O aprovador abre esta tela mesmo sem o menu no perfil.</li>'
    . '<li>Pedidos, decisões e configurações ficam na auditoria.</li></ul>',
    '<p>Critical actions for which the company may require an <strong>approver release</strong>: <strong>Download original file</strong> (document manager files — Download in the viewer and file list, supplier documents included — and the signed document PDF), <strong>Change permissions</strong> (Security › Permissions and Profile) and <strong>Bulk delete</strong> (5 or more rows at once).</p>'
    . '<ul><li><strong>Configuration</strong>: turn each action on and choose the approver (one per action). Everything starts off.</li>'
    . '<li>With the action on, whoever tries it sees the <strong>Release required</strong> window, writes the reason and sends the request. The approver gets an alert.</li>'
    . '<li><strong>Pending requests</strong>: the approver (or the ADMINISTRADOR) opens the request and approves or rejects it (rejecting requires a note). The requester gets an alert.</li>'
    . '<li>The release is valid <strong>once</strong>, for that person and item, for <strong>24 hours</strong>; once used it goes to the <strong>History</strong> as Used.</li>'
    . '<li>The ADMINISTRADOR profile and the approver do not need to request. The approver opens this screen even without the menu in the profile.</li>'
    . '<li>Requests, decisions and settings are audited.</li></ul>',
    '<p>Acciones críticas para las que la empresa puede exigir <strong>liberación de un aprobador</strong>: <strong>Descargar archivo original</strong> (archivos del GED — Descargar del visor y de la lista, incluso documentos de proveedores — y el PDF del documento firmado), <strong>Cambiar permisos</strong> (Seguridad › Permisos y Perfil) y <strong>Eliminar en masa</strong> (5 o más filas a la vez).</p>'
    . '<ul><li><strong>Configuración</strong>: active cada acción y elija el aprobador (uno por acción). Todo empieza desactivado.</li>'
    . '<li>Con la acción activada, quien intenta hacerla ve la ventana <strong>Liberación necesaria</strong>, escribe el motivo y envía el pedido. El aprobador recibe una alerta.</li>'
    . '<li><strong>Pedidos pendientes</strong>: el aprobador (o el ADMINISTRADOR) abre el pedido y aprueba o rechaza (el rechazo pide una observación). Quien pidió recibe una alerta.</li>'
    . '<li>La liberación vale <strong>una vez</strong>, para esa persona y ese ítem, por <strong>24 horas</strong>; usada, queda en el <strong>Historial</strong> como Usado.</li>'
    . '<li>El perfil ADMINISTRADOR y el propio aprobador no necesitan pedir. El aprobador abre esta pantalla aunque no tenga el menú en el perfil.</li>'
    . '<li>Pedidos, decisiones y configuraciones quedan en la auditoría.</li></ul>',
];
try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $ref = null;
    foreach (MigracaoCrud::selecionar($u, 'menus') as $m) if (str_ends_with(strtolower((string)($m['url'] ?? '')), 'seguranca_usuarios.php')) { $ref = $m; break; }
    if (!$ref) throw new RuntimeException('menu de Usuários (seguranca_usuarios.php) não achado no universal, para saber o grupo Segurança');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'PRINCIPAL', 'codigo' => 'SEGURANCA_LIBERACOES', 'label' => $tit[0], 'label_pt' => $tit[0], 'label_en' => $tit[1], 'label_es' => $tit[2],
        'url' => '/principal/seguranca_liberacoes.php', 'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => 90, 'icone' => 'bi-shield-check', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'SEGURANCA_LIBERACOES']);
    if ($simular) $rel['menu'] = ($existe ? 'já existe' : 'será criado') . ' no grupo do menu Usuários (codmenu pai ' . $ref['codmenu_pai'] . ')';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'SEGURANCA_LIBERACOES']) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === 'SEGURANCA_LIBERACOES') { $a = $r; break; } }
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'será atualizada' : 'será incluída';
        elseif (!$a) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'SEGURANCA_LIBERACOES'] + $d); $rel['ajuda'] = 'incluída'; }
        else { $k = ['transacao' => 'SEGURANCA_LIBERACOES']; foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $k = [$pk => $a[$pk]]; break; } MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $d); $rel['ajuda'] = 'atualizada'; }
    }
    $arq = dirname(__DIR__) . '/storage/chaves/acao_critica.key';
    if ($simular) $rel['chave'] = is_file($arq) ? 'já existe' : 'será criada';
    elseif (!is_file($arq)) { if (!is_dir(dirname($arq))) mkdir(dirname($arq), 0770, true); file_put_contents($arq, bin2hex(random_bytes(32))); $rel['chave'] = 'criada'; }
    else $rel['chave'] = 'já existe';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
