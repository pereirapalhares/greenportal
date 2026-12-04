<?php
declare(strict_types=1);

/*
 * Migração 439 (04/12/2026) — Visualizador único, ENTREGA 2: comentários e marcações
 * (Requisitos do visualizador v1.5: COM-01 a 07, 12, 13; MKP-01 a 03, 06, 07; comentário com responsável e prazo vira pendência).
 *
 * Universal:
 *   1. menu COMENTARIOS_DOCUMENTOS ("Comentários dos documentos", /principal/comentarios_documentos.php) ao lado da Pesquisa de
 *      documentos, replicado em todas as empresas (MenuCatalogoService). As permissões dessa transação valem no visualizador:
 *      Visualizar = ver comentários da equipe; Incluir = comentar; Editar = resolver de outros; Excluir = cancelar de outros;
 *   2. Ajudas: COMENTARIOS_DOCUMENTOS (nova) e VISUALIZADOR (trocada, agora com os comentários).
 * Em cada empresa (banco g*_dbp com usuários):
 *   3. database/439_visualizador_comentarios.sql — doc_comentarios, respostas, histórico, views (inclusive vw_doc_comentarios_pendentes,
 *      lida por Minhas pendências) e procedures;
 *   4. permissão completa da transação para ADM_DA_EMPRESA (ADMINISTRADOR tem tudo por regra). --perfis=COD1,COD2 dá também
 *      Visualizar e Incluir (ver e comentar) a esses perfis. Os demais começam sem: o administrador libera em Segurança › Permissões;
 *   5. visualizador_config ALERTA_COMENTARIO = 0 (sem alerta no sino para o responsável; ligar depois, com as regras de e-mail).
 * Os usuários veem o menu e as permissões novas no próximo login.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-439-visualizador-comentarios.php [--simular] [--banco=gcrown_dbp] [--perfis=COD1,COD2]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

const M439_MENU = 'COMENTARIOS_DOCUMENTOS';
const M439_URL = '/principal/comentarios_documentos.php';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$lista = static function (string $nome) use ($args): ?array {
    foreach ($args as $a) if (str_starts_with($a, '--' . $nome . '=')) return array_values(array_filter(array_map('trim', explode(',', substr($a, strlen($nome) + 3)))));
    return null;
};
$soBancos = ($b = $lista('banco')) ? array_map('strtolower', $b) : null;
$perfisExtra = array_map('strtoupper', $lista('perfis') ?? []);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '439', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// ---------------------------------------------------------------- universal: menu e ajudas
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal();
    $irmao = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'BUSCA_DOCUMENTOS']);
    $atual = MigracaoCrud::primeiro($u, 'menus', ['codigo' => M439_MENU]);
    $linha = ['codigo' => M439_MENU, 'label' => 'Comentários dos documentos', 'label_pt' => 'Comentários dos documentos', 'label_en' => 'Document comments',
        'label_es' => 'Comentarios de los documentos', 'url' => M439_URL, 'icone' => 'bi-chat-square-text', 'ativo' => 1,
        'codmenu_pai' => $irmao['codmenu_pai'] ?? null, 'modulo' => $irmao['modulo'] ?? null, 'nivel' => (int)($irmao['nivel'] ?? 1), 'ordem' => (int)($irmao['ordem'] ?? 1) + 1];
    if ($atual) $rel['universal']['menu'] = M439_MENU . ' já existe (codmenu ' . $atual['codmenu'] . '; mantido e replicado)';
    elseif ($simular) $rel['universal']['menu'] = M439_MENU . ' será criado ao lado de ' . ($irmao ? 'BUSCA_DOCUMENTOS' : '(sem BUSCA_DOCUMENTOS: na raiz)');
    if (!$simular) {
        $r = $atual ? ['codmenu' => (int)$atual['codmenu'], 'empresas' => $cat->replicar(M439_MENU, null, false)] : $cat->gravar($linha);
        $rel['universal']['menu'] = ($atual ? 'mantido' : 'criado') . ' (codmenu ' . $r['codmenu'] . ')';
        $rel['universal']['menu_empresas'] = $r['empresas'];
    }
    $def = require dirname(__DIR__) . '/database/439_ajuda_comentarios.php';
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
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/439_visualizador_comentarios.sql');
$blocos = [];
foreach (preg_split('/^-- @@\s*$/m', $sql) ?: [] as $b) { $c = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($c !== '') $blocos[] = $c; }

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $existia = MigracaoCrud::existe($pdo, 'doc_comentarios');
        if ($simular) $info['objetos'] = $existia ? 'já instalados (views e procedures serão regravadas)' : 'serão criados (' . count($blocos) . ' comandos)';
        else { foreach ($blocos as $b) $pdo->exec($b); $info['objetos'] = $existia ? 'regravados (comentários mantidos)' : 'criados'; }
        // permissões
        $menu = MigracaoCrud::primeiro($pdo, 'menus', ['codigo' => M439_MENU]);
        if (!$menu) $info['permissoes'] = $simular ? 'o menu será replicado e ADM_DA_EMPRESA receberá a permissão completa' : 'AVISO: menu não replicado neste banco';
        else {
            $perfis = MigracaoCrud::selecionar($pdo, 'perfis');
            $dados = [];
            foreach (['permissoes', 'perfil_menus'] as $t) {
                if (!MigracaoCrud::existe($pdo, $t)) continue;
                $cols = MigracaoCrud::colunas($pdo, $t);
                foreach ($perfis as $pf) {
                    $codigo = strtoupper((string)($pf['codigo'] ?? ''));
                    $flags = $codigo === 'ADM_DA_EMPRESA' ? ['pode_visualizar', 'pode_incluir', 'pode_editar', 'pode_excluir'] : (in_array($codigo, $perfisExtra, true) ? ['pode_visualizar', 'pode_incluir'] : []);
                    $flags = array_values(array_intersect($flags, $cols));
                    if (!$flags) continue;
                    if (!$simular) MigracaoCrud::salvar($pdo, $t, ['codperfil' => (int)$pf['codperfil'], 'codmenu' => (int)$menu['codmenu']], array_fill_keys($flags, 1));
                    if ($t === 'permissoes') $dados[] = $codigo . ' (' . implode(', ', $flags) . ')';
                }
            }
            $info['permissoes'] = $dados ? ($simular ? 'receberão: ' : 'liberadas: ') . implode('; ', $dados) : 'nenhum perfil (só ADMINISTRADOR, por regra)';
        }
        foreach ($perfisExtra as $pe) if (!MigracaoCrud::primeiro($pdo, 'perfis', ['codigo' => $pe])) $info['avisos'][] = "perfil $pe não existe neste banco";
        // alerta no sino desligado por padrão
        if (MigracaoCrud::existe($pdo, 'visualizador_config')) {
            $tem = MigracaoCrud::primeiro($pdo, 'visualizador_config', ['chave' => 'ALERTA_COMENTARIO']);
            if (!$tem && !$simular) { $q = $pdo->prepare('CALL sp_visualizador_config_salvar(?,?,?,?)'); $q->execute(['ALERTA_COMENTARIO', '0', null, 'migracao-439']); $q->closeCursor(); }
            $info['alerta_comentario'] = $tem ? 'mantido (' . $tem['valor'] . ')' : 'desligado (0)';
        } else $info['avisos'][] = 'sem visualizador_config (rode a migração 438)';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_439_comentarios' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
