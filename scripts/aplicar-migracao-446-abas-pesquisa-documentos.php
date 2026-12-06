<?php
declare(strict_types=1);

/*
 * Migração 446 (06/12/2026) — Comentários, Confirmações de leitura e Assinaturas de documentos viram abas da Pesquisa de documentos.
 *
 * Universal (replicado em todas as empresas):
 *   1. menus COMENTARIOS_DOCUMENTOS, LEITURA_DOCUMENTOS e ASSINATURAS_DOCUMENTOS com ativo = 0: saem da navegação, mas as transações
 *      continuam em Segurança › Permissões ("fora do menu"), com as mesmas permissões (Visualizar = ver todos; Incluir; Excluir);
 *   2. Ajuda de BUSCA_DOCUMENTOS: um parágrafo sobre as abas (só se ainda não tiver).
 * As telas (principal/comentarios_documentos.php, leituras_documentos.php, assinaturas_documentos.php) abertas direto vão para a aba
 * correspondente (busca_documentos.php?aba=...). Nenhum e-mail ou aviso é enviado. Os usuários veem o menu novo no próximo login.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-446-abas-pesquisa-documentos.php [--simular] [--reverter]
 *      --reverter: os três menus voltam (ativo = 1).
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$reverter = in_array('--reverter', $args, true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '446', 'modo' => ($simular ? 'SIMULACAO' : 'APLICAR') . ($reverter ? ' (reverter)' : ''), 'menus' => [], 'ajuda' => null];
$ativo = $reverter ? 1 : 0;

try {
    $cat = new MenuCatalogoService($env);
    $u = $cat->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach (['COMENTARIOS_DOCUMENTOS', 'LEITURA_DOCUMENTOS', 'ASSINATURAS_DOCUMENTOS'] as $codigo) {
        $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $codigo]);
        if (!$m) { $rel['menus'][$codigo] = 'não existe no universal (migração 439 / 443 / 444 não aplicada)'; continue; }
        $atual = (int)($m['ativo'] ?? 1);
        $txt = $ativo ? 'volta ao menu' : 'sai do menu (fica como aba da Pesquisa de documentos)';
        if ($simular) { $rel['menus'][$codigo] = ($atual === $ativo ? 'já está assim; será replicado' : 'será: ' . $txt) . ' (codmenu ' . $m['codmenu'] . ')'; continue; }
        $r = $cat->gravar(['codigo' => $codigo, 'ativo' => $ativo], (int)$m['codmenu']);
        $rel['menus'][$codigo] = $txt . ' (codmenu ' . $r['codmenu'] . ')';
        $rel['menus'][$codigo . '_empresas'] = $r['empresas'];
    }

    // Ajuda da Pesquisa de documentos
    $marca = 'ajuda-446-abas';
    $extra = [
        'pt' => '<p><strong>Abas</strong>: além de <em>Pesquisar</em>, esta tela reúne <em>Comentários</em> (marcações e comentários nos documentos), <em>Confirmações de leitura</em> e <em>Assinaturas</em> (assinatura eletrônica interna). Cada aba mostra o que é seu (para responder, ler ou assinar, e o que você pediu); com a permissão Visualizar da transação correspondente, também todos os da empresa.</p>',
        'en' => '<p><strong>Tabs</strong>: besides <em>Search</em>, this screen brings together <em>Comments</em> (markups and comments on documents), <em>Read confirmations</em> and <em>Signatures</em> (internal electronic signature). Each tab shows what is yours (to answer, read or sign, and what you requested); with the View permission of the corresponding transaction, also all of the company\'s.</p>',
        'es' => '<p><strong>Pestañas</strong>: además de <em>Buscar</em>, esta pantalla reúne <em>Comentarios</em> (marcas y comentarios en los documentos), <em>Confirmaciones de lectura</em> y <em>Firmas</em> (firma electrónica interna). Cada pestaña muestra lo suyo (para responder, leer o firmar, y lo que usted pidió); con el permiso Visualizar de la transacción correspondiente, también todos los de la empresa.</p>',
    ];
    $a = null;
    if (MigracaoCrud::existe($u, 'ajuda_transacoes'))
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'BUSCA_DOCUMENTOS']) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), 'BUSCA_DOCUMENTOS') === 0) { $a = $x; break; }
    if ($a === null) $rel['ajuda'] = 'sem Ajuda de BUSCA_DOCUMENTOS: nada a acrescentar';
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $marca)) $rel['ajuda'] = 'já tem o parágrafo das abas';
    elseif ($simular) $rel['ajuda'] = 'o parágrafo das abas será acrescentado';
    else {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) $dados['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . "\n<!-- $marca -->" . $extra[$lg] . "<!-- /$marca -->";
        $chave = ['transacao' => (string)$a['transacao']];
        foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        $rel['ajuda'] = 'parágrafo das abas acrescentado';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
