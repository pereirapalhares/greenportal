<?php
declare(strict_types=1);

/*
 * Migração 443 (05/12/2026) — Visualizador único, ENTREGA 7 (requisitos do visualizador v1.5: VIS-11 sumário e links do PDF,
 * VIS-12 confirmação de leitura, VIS-14 busca nos comentários) e o texto da norma (legislação) no visualizador único.
 *
 * Universal:
 *   1. menu LEITURA_DOCUMENTOS ("Confirmações de leitura", /principal/leituras_documentos.php) ao lado de Comentários dos documentos,
 *      replicado em todas as empresas (MenuCatalogoService). Permissões dessa transação: Visualizar = ver todas as leituras (e o
 *      quadro de qualquer documento); Incluir = pedir leitura; Excluir = cancelar pedidos de outras pessoas. Todos confirmam as
 *      próprias leituras e veem os próprios pedidos;
 *   2. Ajudas: VISUALIZADOR e SETUP_VISUALIZADOR trocadas (OCR, comparar, sumário, busca nos comentários, leitura, norma) e
 *      LEITURA_DOCUMENTOS (nova).
 * Em cada empresa (banco g*_dbp com usuários):
 *   3. database/443_visualizador_leitura.sql — doc_leituras, vw_doc_leituras, vw_doc_leituras_pendentes (lida por Minhas
 *      pendências), procedures sp_doc_leitura_pedir / _confirmar / _cancelar; vw_doc_comentarios ganha o texto das respostas
 *      (busca nos comentários);
 *   4. permissão completa da transação para ADM_DA_EMPRESA (ADMINISTRADOR tem tudo por regra). --perfis=COD1,COD2 dá também
 *      Visualizar e Incluir (acompanhar e pedir leitura) a esses perfis;
 *   5. visualizador_config: LEITURA_EXIGE_FIM = 1 e LEITURA_NOVA_VERSAO = 0, se ainda não existirem.
 * O texto da norma não muda nada no banco: com NOVO_VISUALIZADOR = 1, o PDF da legislação (E:\projetoGreen\GED\legislacao) abre
 * no visualizador único (tipo do GED "legislacao"). O relatório mostra quantos PDFs de normas existem nessa pasta.
 * Nenhum e-mail ou aviso é enviado. Os usuários veem o menu e as permissões novas no próximo login.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-443-visualizador-leitura.php [--simular] [--banco=gcrown_dbp] [--perfis=COD1,COD2]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

const M443_MENU = 'LEITURA_DOCUMENTOS';
const M443_URL = '/principal/leituras_documentos.php';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$lista = static function (string $nome) use ($args): ?array {
    foreach ($args as $a) if (str_starts_with($a, '--' . $nome . '=')) return array_values(array_filter(array_map('trim', explode(',', substr($a, strlen($nome) + 3)))));
    return null;
};
$soBancos = ($b = $lista('banco')) ? array_map('strtolower', $b) : null;
$perfisExtra = array_map('strtoupper', $lista('perfis') ?? []);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '443', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// ---------------------------------------------------------------- universal: menu e ajudas
try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal();
    $irmao = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'COMENTARIOS_DOCUMENTOS']) ?: MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'BUSCA_DOCUMENTOS']);
    $atual = MigracaoCrud::primeiro($u, 'menus', ['codigo' => M443_MENU]);
    $linha = ['codigo' => M443_MENU, 'label' => 'Confirmações de leitura', 'label_pt' => 'Confirmações de leitura', 'label_en' => 'Read confirmations',
        'label_es' => 'Confirmaciones de lectura', 'url' => M443_URL, 'icone' => 'bi-person-check', 'ativo' => 1,
        'codmenu_pai' => $irmao['codmenu_pai'] ?? null, 'modulo' => $irmao['modulo'] ?? null, 'nivel' => (int)($irmao['nivel'] ?? 1), 'ordem' => (int)($irmao['ordem'] ?? 1) + 1];
    if ($atual) $rel['universal']['menu'] = M443_MENU . ' já existe (codmenu ' . $atual['codmenu'] . '; mantido e replicado)';
    elseif ($simular) $rel['universal']['menu'] = M443_MENU . ' será criado ao lado de ' . ($irmao ? (string)$irmao['codigo'] : '(sem COMENTARIOS_DOCUMENTOS: na raiz)');
    if (!$simular) {
        $r = $atual ? ['codmenu' => (int)$atual['codmenu'], 'empresas' => $cat->replicar(M443_MENU, null, false)] : $cat->gravar($linha);
        $rel['universal']['menu'] = ($atual ? 'mantido' : 'criado') . ' (codmenu ' . $r['codmenu'] . ')';
        $rel['universal']['menu_empresas'] = $r['empresas'];
    }
    $def = require dirname(__DIR__) . '/database/443_ajuda_visualizador.php';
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

// ---------------------------------------------------------------- PDFs das normas (texto íntegro), só para conferência
$pastaLeis = rtrim((string)($env['GGED_LEGACY_ROOT'] ?? ('E:' . DIRECTORY_SEPARATOR . 'projetoGreen' . DIRECTORY_SEPARATOR . 'GED')), '\\/') . DIRECTORY_SEPARATOR . 'legislacao';
$rel['universal']['pdfs_normas'] = is_dir($pastaLeis) ? count(glob($pastaLeis . DIRECTORY_SEPARATOR . '*.{pdf,PDF}', GLOB_BRACE) ?: []) . ' PDF(s) em ' . $pastaLeis : 'AVISO: pasta ' . $pastaLeis . ' não encontrada';

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$universalNome = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE 'g%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $universalNome && $b !== 'glegislacao_dbp' && ($soBancos === null || in_array(strtolower((string)$b), $soBancos, true))));
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/443_visualizador_leitura.sql');
$blocos = [];
foreach (preg_split('/^-- @@\s*$/m', $sql) ?: [] as $b) { $c = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($c !== '') $blocos[] = $c; }

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $existia = MigracaoCrud::existe($pdo, 'doc_leituras');
        if (!MigracaoCrud::existe($pdo, 'doc_comentarios')) { $info['avisos'][] = 'sem doc_comentarios: rode antes a migração 439'; $rel['bancos'][$banco] = $info; continue; }
        if ($simular) $info['objetos'] = $existia ? 'já instalados (views e procedures serão regravadas)' : 'serão criados (' . count($blocos) . ' comandos)';
        else { foreach ($blocos as $b) $pdo->exec($b); $info['objetos'] = $existia ? 'regravados (leituras mantidas)' : 'criados'; }
        // permissões
        $menu = MigracaoCrud::primeiro($pdo, 'menus', ['codigo' => M443_MENU]);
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
        // configuração da leitura (Configurações › Visualizador › Geral)
        if (MigracaoCrud::existe($pdo, 'visualizador_config')) {
            foreach (['LEITURA_EXIGE_FIM' => '1', 'LEITURA_NOVA_VERSAO' => '0'] as $ch => $padrao) {
                $tem = MigracaoCrud::primeiro($pdo, 'visualizador_config', ['chave' => $ch]);
                if (!$tem && !$simular) { $q = $pdo->prepare('CALL sp_visualizador_config_salvar(?,?,?,?)'); $q->execute([$ch, $padrao, null, 'migracao-443']); $q->closeCursor(); }
                $info['config'][$ch] = $tem ? 'mantido (' . $tem['valor'] . ')' : ($simular ? 'será ' : '') . $padrao;
            }
            $novo = MigracaoCrud::primeiro($pdo, 'visualizador_config', ['chave' => 'NOVO_VISUALIZADOR']);
            $info['norma_no_visualizador_novo'] = ($novo['valor'] ?? '0') === '1' ? 'sim (NOVO_VISUALIZADOR = 1)' : 'não (empresa no visualizador antigo)';
        } else $info['avisos'][] = 'sem visualizador_config (rode a migração 438)';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (is_dir($logDir)) @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'migracao_443_leitura' . ($simular ? '_simulacao' : '') . '.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
