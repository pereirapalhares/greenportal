<?php
declare(strict_types=1);

/*
 * Migração 445 (06/12/2026) — Pesquisa de documentos: filtro "Assinatura" (Assinado, Em assinatura, Sem assinatura) na pesquisa
 * Avançada e selo "Assinado" / "Em assinatura" nos arquivos do resultado (assinatura eletrônica interna, migração 444).
 *
 * Em cada empresa com a Pesquisa de documentos (busca_indice, migração 264) e a assinatura interna (doc_assinatura_envelopes, 444):
 *   1. sp_busca_pesquisar e sp_busca_pesquisar_negocios regravadas (database/264_busca_documentos.sql, filtro "assinatura"; a
 *      exportação para o Excel usa sp_busca_pesquisar e respeita o mesmo filtro);
 *   2. teste: a pesquisa com cada opção do filtro (como administrador, só contagens).
 * Universal: um parágrafo sobre o filtro na Ajuda de BUSCA_DOCUMENTOS (só se ainda não tiver).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-445-busca-assinatura.php [--simular] [--banco=gcrown_dbp]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$soBanco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = strtolower(substr($a, 8));
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '445', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// ---------------------------------------------------------------- universal: Ajuda da Pesquisa de documentos
$marca = 'ajuda-445-assinatura';
$extra = [
    'pt' => '<p><strong>Assinatura</strong> (pesquisa Avançada): mostra só os arquivos <em>Assinados</em> (assinatura eletrônica interna concluída), <em>Em assinatura</em> (pedido aguardando assinaturas) ou <em>Sem assinatura</em>. Nos resultados, o selo <em>Assinado</em> ao lado do formato abre a verificação da assinatura pelo código.</p>',
    'en' => '<p><strong>Signature</strong> (Advanced search): shows only files that are <em>Signed</em> (internal electronic signature completed), <em>Being signed</em> (request awaiting signatures) or <em>Not signed</em>. In the results, the <em>Signed</em> badge next to the format opens the signature verification by code.</p>',
    'es' => '<p><strong>Firma</strong> (búsqueda Avanzada): muestra solo los archivos <em>Firmados</em> (firma electrónica interna concluida), <em>En firma</em> (pedido esperando firmas) o <em>Sin firma</em>. En los resultados, el sello <em>Firmado</em> junto al formato abre la verificación de la firma por el código.</p>',
];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $a = null;
    if (MigracaoCrud::existe($u, 'ajuda_transacoes'))
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'BUSCA_DOCUMENTOS']) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), 'BUSCA_DOCUMENTOS') === 0) { $a = $x; break; }
    if ($a === null) $rel['universal']['ajuda'] = 'sem Ajuda de BUSCA_DOCUMENTOS: nada a acrescentar';
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $marca)) $rel['universal']['ajuda'] = 'já tem o parágrafo';
    elseif ($simular) $rel['universal']['ajuda'] = 'o parágrafo do filtro Assinatura será acrescentado';
    else {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) $dados['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . "\n<!-- $marca -->" . $extra[$lg] . "<!-- /$marca -->";
        $chave = ['transacao' => (string)$a['transacao']];
        foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        $rel['universal']['ajuda'] = 'parágrafo do filtro Assinatura acrescentado';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'busca_indice' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && !str_ends_with((string)$b, '_seguranca_dbp') && ($soBanco === null || strtolower((string)$b) === $soBanco)));
if (!$bancos) $rel['bancos'] = ['aviso' => 'nenhuma empresa com a Pesquisa de documentos (migração 264)'];
$sql264 = (string)file_get_contents(dirname(__DIR__) . '/database/264_busca_documentos.sql');
$blocos = array_values(array_filter(preg_split('/^-- @@\s*$/m', $sql264), static fn($b) => (bool)preg_match('/PROCEDURE (IF EXISTS )?`sp_busca_pesquisar(_negocios)?`/', $b)));
if (count($blocos) !== 4) { $rel['ok'] = false; $rel['erro'] = 'esperados 4 blocos (DROP + CREATE de sp_busca_pesquisar e sp_busca_pesquisar_negocios) em 264_busca_documentos.sql; achados ' . count($blocos); }
else foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (!MigracaoCrud::existe($pdo, 'doc_assinatura_envelopes')) { $info['aviso'] = 'sem doc_assinatura_envelopes: rode antes a migração 444'; $rel['bancos'][$banco] = $info; continue; }
        $s = $pdo->query("SELECT COUNT(*) FROM `doc_assinatura_envelopes` WHERE `situacao` = 'CONCLUIDO'"); $info['arquivos_assinados'] = (int)$s->fetchColumn(); $s->closeCursor();
        if ($simular) { $info['pesquisa'] = 'sp_busca_pesquisar e sp_busca_pesquisar_negocios serão regravadas (filtro assinatura)'; $rel['bancos'][$banco] = $info; continue; }
        foreach ($blocos as $b) { $cmd = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($cmd !== '') $pdo->exec($cmd); }
        $info['pesquisa'] = 'sp_busca_pesquisar e sp_busca_pesquisar_negocios regravadas (filtro assinatura)';
        // Teste: contagens de grupos com cada opção (administrador, sem texto)
        foreach (['ASSINADO', 'EM_ASSINATURA', 'SEM_ASSINATURA'] as $op) {
            $s = $pdo->prepare('CALL sp_busca_pesquisar_negocios(?, ?, ?, ?, ?, ?, ?, ?)');
            $s->execute(['', json_encode(['assinatura' => $op]), '[]', 1, 0, 'relevancia', 1, 0]);
            $tot = (int)($s->fetchAll(PDO::FETCH_ASSOC)[0]['total'] ?? 0);
            while ($s->nextRowset()) {} $s->closeCursor();
            $info['teste'][$op] = $tot . ' negócio(s)';
        }
        $s = $pdo->prepare('CALL sp_busca_pesquisar(?, ?, ?, ?, ?, ?, ?, ?)');
        $s->execute(['', json_encode(['assinatura' => 'ASSINADO']), '[]', 1, 0, 'relevancia', 100, 0]);
        $n = 0; do { $n += count($s->fetchAll(PDO::FETCH_ASSOC)) > 0 ? 1 : 0; } while ($s->nextRowset()); $s->closeCursor();
        $info['teste']['exportacao'] = 'sp_busca_pesquisar ok';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
