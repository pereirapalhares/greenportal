<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/AdministracaoTextos.php';
session_start();
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/ModuloEmpresaService.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';

if (empty($_SESSION['autenticado'])) { http_response_code(401); exit(adm_t('Sessão expirada.')); }
if (strtoupper((string)($_SESSION['usuario']['codigo_perfil'] ?? '')) !== 'ADMINISTRADOR') { http_response_code(403); exit(adm_t('Acesso restrito ao perfil ADMINISTRADOR.')); }
$env = GreenPortalDatabase::env();
$pdo = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
// Todas as empresas cadastradas (antes só ATLAS, MODELO e MODELO2: as demais, como CROWN e Goodyear, ficavam sem como ligar os módulos)
$empresas = $pdo->query("SELECT codempresa,codigo,nome,banco_dados,status FROM empresa ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
$modulos = $pdo->query('SELECT codigo_modulo,nome_pt,nome_en,nome_es,ativo FROM modulos_sistema ORDER BY ordem,codigo_modulo')->fetchAll(PDO::FETCH_ASSOC);
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $empresa = (int)($_POST['codempresa'] ?? 0);
        $modulo = strtoupper(trim((string)($_POST['codigo_modulo'] ?? '')));
        $ativo = !empty($_POST['ativo']) ? 1 : 0;
        $validEmpresas = array_map(static fn(array $x): int => (int)$x['codempresa'], $empresas);
        $validModulos = array_map(static fn(array $x): string => strtoupper((string)$x['codigo_modulo']), $modulos);
        if (!in_array($empresa, $validEmpresas, true) || !in_array($modulo, $validModulos, true)) throw new RuntimeException(adm_t('Empresa ou módulo inválido.'));
        $s = $pdo->prepare('UPDATE empresa_modulos SET ativo=:ativo,atualizado_por=:usuario WHERE codempresa=:empresa AND codigo_modulo=:modulo');
        $s->execute(['ativo'=>$ativo,'usuario'=>(int)($_SESSION['usuario']['codusuario'] ?? 0),'empresa'=>$empresa,'modulo'=>$modulo]);
        if ($s->rowCount() === 0) { $i=$pdo->prepare('INSERT INTO empresa_modulos (codempresa,codigo_modulo,ativo,atualizado_por) VALUES (?,?,?,?)'); $i->execute([$empresa,$modulo,$ativo,(int)($_SESSION['usuario']['codusuario'] ?? 0)]); }
        header('Location: seguranca_modulos_empresa.php?ok=1'); exit;
    } catch (Throwable $e) { $erro = $e->getMessage(); }
}
$estado = [];
$q = $pdo->query('SELECT codempresa,codigo_modulo,ativo FROM empresa_modulos');
foreach ($q as $r) $estado[(int)$r['codempresa']][strtoupper((string)$r['codigo_modulo'])] = (int)$r['ativo'] === 1;
$idioma = IdiomaService::idioma();
require_once dirname(__DIR__) . '/components/pagina_padrao.php';
$label = static function(array $m, string $idioma): string { return (string)($m['nome_' . $idioma] ?? $m['nome_pt']); };
// 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação); cada
// célula de módulo é a chave liga/desliga de sempre (grava na hora)
require_once dirname(__DIR__) . '/components/grid_local.php';
$hx = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$colsMe = ['EMPRESA' => ['label' => adm_t('Empresa')]];
foreach ($modulos as $m) $colsMe['M_' . strtoupper((string)$m['codigo_modulo'])] = ['label' => $label($m, $idioma), 'filter' => 'none', 'width' => '110px'];
$rowsMe = [];
foreach ($empresas as $empresa) {
    $cells = ['EMPRESA' => ['text' => $empresa['nome'] . ' ' . $empresa['codigo'], 'html' => '<strong>' . $hx($empresa['nome']) . '</strong><div class="small text-muted">' . $hx($empresa['codigo']) . '</div>', 'sort' => (string)$empresa['nome']]];
    foreach ($modulos as $m) {
        $code = strtoupper((string)$m['codigo_modulo']); $enabled = !empty($estado[(int)$empresa['codempresa']][$code]);
        $cells['M_' . $code] = ['text' => $enabled ? '1' : '0', 'sort' => $enabled ? '1' : '0', 'html' => '<form method="post" class="d-inline"><input type="hidden" name="codempresa" value="' . (int)$empresa['codempresa'] . '"><input type="hidden" name="codigo_modulo" value="' . $hx($code) . '"><input type="hidden" name="ativo" value="0"><div class="form-check form-switch d-flex justify-content-center m-0"><input class="form-check-input" type="checkbox" name="ativo" value="1"' . ($enabled ? ' checked' : '') . ' onchange="this.form.submit()" aria-label="' . $hx($label($m, $idioma) . ' - ' . $empresa['nome']) . '"></div></form>'];
    }
    $rowsMe[] = ['cells' => $cells];
}
?><!doctype html><html lang="<?= $hx($idioma === 'en' ? 'en' : ($idioma === 'es' ? 'es' : 'pt-BR')) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= adm_h('Módulos por empresa') ?></title><link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2"><link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2"><?php greenPortalGridLocalHead(); ?><style>.page{padding:10px 12px;display:flex;flex-direction:column;height:100vh;box-sizing:border-box}.page .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}.hint{color:var(--gp-muted)}.me-grid td:not([data-column="EMPRESA"]){text-align:center}</style></head>
<body data-transacao="SEGURANCA_MODULOS_EMPRESA"><main class="page"><div class="d-flex justify-content-between align-items-center mb-2"><div class="hint small"><?= adm_h('Controle comercial dos módulos. Administração, Segurança e Configurações continuam sujeitas às permissões do usuário.') ?> <?= adm_h('O perfil') ?> <strong>ADMINISTRADOR</strong> <?= adm_h('mantém acesso a todos os módulos. A desativação impede o menu e o acesso direto para os demais perfis.') ?></div><span class="badge text-bg-dark">ADMINISTRADOR</span></div>
<?php if (isset($_GET['ok'])): ?><div class="alert alert-success py-1 mb-2"><?= adm_h('Configuração atualizada.') ?></div><?php endif; ?><?php if ($erro !== ''): ?><div class="alert alert-danger py-1 mb-2"><?= $hx($erro) ?></div><?php endif; ?>
<?php greenPortalGridLocal([
    'transaction' => 'SEGURANCA_MODULOS_EMPRESA', 'fragment_class' => 'me-grid', 'id' => 'modulosEmpresaGrid',
    'columns' => $colsMe, 'rows' => $rowsMe, 'default_sort' => ['EMPRESA', 'asc'], 'buttons' => ['columns' => true],
    'empty' => adm_t('Nenhuma empresa cadastrada.'),
]); ?>
</main><?php greenPortalGridLocalScripts(); ?></body></html>
