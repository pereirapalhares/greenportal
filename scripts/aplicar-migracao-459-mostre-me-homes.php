<?php
declare(strict_types=1);

/*
 * Migração 459 (08/12/2026) — ajuste da 458 nas Homes de módulo: "Abrir o registro com duplo clique na lista" apontava para
 * a linha da lista, mas a lista só aparece depois de clicar num cartão. Agora aponta a linha quando a lista está aberta e,
 * antes disso, os cartões (o que a pessoa precisa clicar primeiro). Publica uma versão nova do Guia do usuário.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-459-mostre-me-homes.php [--simular]
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/AdministracaoTextos.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '459', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'sobre' => []];
$novo = 'css:[data-grid-local] tbody tr, [data-grid-filtro], .hm-barra.hm-clica';
try {
    $env = GreenPortalDatabase::env();
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = new GuiaUsuarioService($u);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('Guia do usuário sem rascunho inicializado.');
    if (!empty($ras['pendente'])) throw new RuntimeException('Há um rascunho do Guia do usuário ainda não publicado. Publique ou descarte antes.');
    $doc = $s->normalizar($ras['conteudo']);
    foreach ($doc['modulos'] as &$m) foreach ($m['telas'] as &$t) {
        $k = strtoupper((string)($t['chaves'][0] ?? ''));
        if (!str_starts_with($k, 'HOME_')) continue;
        foreach ($t['pode'] as &$p) if ($p['alvo'] === 'linha' && str_contains(mb_strtolower($p['texto']['pt']), 'duplo clique')) { $p['alvo'] = $novo; $rel['sobre'][] = "$k: \"{$p['texto']['pt']}\""; }
        unset($p);
    }
    unset($t, $m);
    if (!$simular && $rel['sobre']) {
        $autor = ['nome' => 'Migração 459', 'codusuario' => 0, 'banco' => ''];
        $rel['publicado'] = $s->publicar($s->salvarRascunho($doc, (int)$ras['revisao'], $autor), 'Migração 459: Mostre-me das Homes de módulo aponta os cartões enquanto a lista não está aberta.', $autor);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
