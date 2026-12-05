<?php
declare(strict_types=1);

/*
 * Migração 440 (04/12/2026) — Visualizador único, ENTREGA 3: carimbos e marcas d'água configuráveis
 * (Requisitos do visualizador v1.5: CAR-01 a 04, 06 a 08, 12; MAG-01 a 05, 07, 08, 10).
 *
 * Universal:
 *   1. menu SETUP_VISUALIZADOR ("Visualizador", /principal/setup_visualizador.php) em Segurança › Setup, replicado em todas as
 *      empresas (MenuCatalogoService). Permissões: Visualizar = consultar; Incluir = criar carimbos/marcas; Editar = alterar e
 *      mudar as configurações gerais (novo visualizador, alerta no sino);
 *   2. Ajudas: SETUP_VISUALIZADOR (nova) e VISUALIZADOR (trocada, agora com carimbo e marca d'água).
 * Em cada empresa (banco g*_dbp com usuários):
 *   3. database/440_visualizador_carimbos_marcas.sql — doc_carimbos, doc_marcas_dagua, doc_config_versoes, views e procedures;
 *   4. carimbos modelo no nível da empresa (APROVADO, APROVADO_COM_COMENTARIOS, REPROVADO, PARA_INFORMACAO, COPIA_CONTROLADA,
 *      COPIA_NAO_CONTROLADA, RECEBIDO, CANCELADO, OBSOLETO), só os que ainda não existem; nenhuma marca d'água (a empresa cria);
 *   5. permissão completa da transação para ADM_DA_EMPRESA (ADMINISTRADOR tem tudo por regra).
 * Os carimbos aparecem no visualizador para quem pode comentar (transação COMENTARIOS_DOCUMENTOS, Incluir).
 * Os usuários veem o menu e as permissões novas no próximo login.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-440-visualizador-carimbos.php [--simular] [--banco=gcrown_dbp] [--sem-modelos]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/VisualizadorCarimbos.php';

const M440_MENU = 'SETUP_VISUALIZADOR';
const M440_URL = '/principal/setup_visualizador.php';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$semModelos = in_array('--sem-modelos', $args, true);
$lista = static function (string $nome) use ($args): ?array {
    foreach ($args as $a) if (str_starts_with($a, '--' . $nome . '=')) return array_values(array_filter(array_map('trim', explode(',', substr($a, strlen($nome) + 3)))));
    return null;
};
$soBancos = ($b = $lista('banco')) ? array_map('strtolower', $b) : null;
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '440', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// ---------------------------------------------------------------- universal: menu e ajudas
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal();
    $pai = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'SETUP']);
    $irmao = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'SETUP_IA_PROMPT']) ?? MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'SETUP_LOGIN']);
    $atual = MigracaoCrud::primeiro($u, 'menus', ['codigo' => M440_MENU]);
    $ordem = $pai ? MigracaoCrud::maximo($u, 'menus', 'ordem', ['codmenu_pai' => (int)$pai['codmenu']]) + 1 : 1;
    $linha = ['codigo' => M440_MENU, 'label' => 'Visualizador', 'label_pt' => 'Visualizador', 'label_en' => 'Viewer', 'label_es' => 'Visualizador',
        'url' => M440_URL, 'icone' => 'bi-file-earmark-richtext', 'ativo' => 1,
        'codmenu_pai' => $pai['codmenu'] ?? ($irmao['codmenu_pai'] ?? null), 'modulo' => $pai['modulo'] ?? ($irmao['modulo'] ?? null), 'nivel' => (int)($irmao['nivel'] ?? 2), 'ordem' => $ordem];
    if ($atual) $rel['universal']['menu'] = M440_MENU . ' já existe (codmenu ' . $atual['codmenu'] . '; mantido e replicado)';
    elseif ($simular) $rel['universal']['menu'] = M440_MENU . ' será criado em ' . ($pai ? 'Setup (SETUP), ordem ' . $ordem : '(sem SETUP: na raiz)');
    if (!$simular) {
        $r = $atual ? ['codmenu' => (int)$atual['codmenu'], 'empresas' => $cat->replicar(M440_MENU, null, false)] : $cat->gravar($linha);
        $rel['universal']['menu'] = ($atual ? 'mantido' : 'criado') . ' (codmenu ' . $r['codmenu'] . ')';
        $rel['universal']['menu_empresas'] = $r['empresas'];
    }
    $def = require dirname(__DIR__) . '/database/440_ajuda_visualizador.php';
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) $rel['avisos'][] = 'sem ajuda_transacoes: ajudas não gravadas';
    else foreach ($def['telas'] as $transacao => $tela) {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) { $dados['titulo_' . $lg] = $tela['titulo'][$lg]; $dados['texto_' . $lg] = '<!-- ' . $def['marca'] . " -->\n" . $tela[$lg] . "\n<!-- /" . $def['marca'] . ' -->'; }
        $a = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $transacao]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $transacao) === 0) { $a = $x; break; }
        $igual = $a !== null;
        if ($a !== null) foreach ($dados as $k => $v) if ((string)($a[$k] ?? '') !== $v) $igual = false;
        if ($igual) { $rel['universal']['ajuda'][$transacao] = 'igual'; continue; }
        $acao = $a === null ? 'incluída' : 'trocada';
        if ($simular) { $rel['universal']['ajuda'][$transacao] = 'será ' . $acao; continue; }
        if ($a === null) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $transacao] + $dados + ['ativo' => 1]);
        else {
            $chave = ['transacao' => (string)$a['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        }
        $rel['universal']['ajuda'][$transacao] = $acao;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$universalNome = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE 'g%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $universalNome && $b !== 'glegislacao_dbp' && ($soBancos === null || in_array(strtolower((string)$b), $soBancos, true))));
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/440_visualizador_carimbos_marcas.sql');
$blocos = [];
foreach (preg_split('/^-- @@\s*$/m', $sql) ?: [] as $b) { $c = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($c !== '') $blocos[] = $c; }

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $existia = MigracaoCrud::existe($pdo, 'doc_carimbos');
        if ($simular) $info['objetos'] = $existia ? 'já instalados (views e procedures serão regravadas)' : 'serão criados (' . count($blocos) . ' comandos)';
        else { foreach ($blocos as $b) $pdo->exec($b); $info['objetos'] = $existia ? 'regravados (cadastros mantidos)' : 'criados'; }
        // permissões
        $menu = MigracaoCrud::primeiro($pdo, 'menus', ['codigo' => M440_MENU]);
        if (!$menu) $info['permissoes'] = $simular ? 'o menu será replicado e ADM_DA_EMPRESA receberá a permissão completa' : 'AVISO: menu não replicado neste banco';
        else {
            $perfis = MigracaoCrud::selecionar($pdo, 'perfis');
            $dados = [];
            foreach (['permissoes', 'perfil_menus'] as $t) {
                if (!MigracaoCrud::existe($pdo, $t)) continue;
                $cols = MigracaoCrud::colunas($pdo, $t);
                foreach ($perfis as $pf) {
                    $codigo = strtoupper((string)($pf['codigo'] ?? ''));
                    $flags = $codigo === 'ADM_DA_EMPRESA' ? ['pode_visualizar', 'pode_incluir', 'pode_editar', 'pode_excluir'] : [];
                    $flags = array_values(array_intersect($flags, $cols));
                    if (!$flags) continue;
                    if (!$simular) MigracaoCrud::salvar($pdo, $t, ['codperfil' => (int)$pf['codperfil'], 'codmenu' => (int)$menu['codmenu']], array_fill_keys($flags, 1));
                    if ($t === 'permissoes') $dados[] = $codigo . ' (' . implode(', ', $flags) . ')';
                }
            }
            $info['permissoes'] = $dados ? ($simular ? 'receberão: ' : 'liberadas: ') . implode('; ', $dados) : 'nenhum perfil (só ADMINISTRADOR, por regra)';
        }
        // carimbos modelo (só os que faltam, no nível da empresa)
        if ($semModelos) $info['modelos'] = 'não criados (--sem-modelos)';
        elseif (!$existia && $simular) $info['modelos'] = 'serão criados: ' . count(VisualizadorCarimbos::MODELOS);
        else {
            $tem = [];
            foreach (MigracaoCrud::selecionar($pdo, 'doc_carimbos') as $c) if ((int)($c['codunidade'] ?? 0) === 0) $tem[strtoupper((string)$c['codigo'])] = 1;
            $novos = [];
            foreach (VisualizadorCarimbos::MODELOS as $i => [$codigo, $nome, $pt, $en, $es, $cor]) {
                if (isset($tem[$codigo])) continue;
                $novos[] = $codigo;
                if ($simular) continue;
                $dados = VisualizadorCarimbos::normalizar('CARIMBO', ['codunidade' => 0, 'codigo' => $codigo, 'nome' => $nome, 'titulo_pt' => $pt, 'titulo_en' => $en, 'titulo_es' => $es,
                    'formato' => 'RETANGULO', 'cor' => $cor, 'campos' => 'USUARIO,DATA,HORA', 'ordem' => ($i + 1) * 10, 'ativo' => 1]);
                VisualizadorCarimbos::salvar($pdo, 'CARIMBO', 0, $dados, 0);
            }
            $info['modelos'] = $novos ? ($simular ? 'serão criados: ' : 'criados: ') . implode(', ', $novos) : 'já existem (mantidos)';
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_440_carimbos' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
