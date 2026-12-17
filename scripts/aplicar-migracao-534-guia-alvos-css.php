<?php
declare(strict_types=1);

/*
 * Migração 534 (17/12/2026, lote lg861) — Guia do usuário: o "mostrar onde" / Mostre-me só usa um seletor da tela quando o alvo
 * começa com "css:" (assets/js/ajuda.js, especificacoes()); sem o prefixo, procura o TEXTO literal e responde "—".
 * As migrações 529, 530 e 533 gravaram alvos como "[data-qa-v-baixar]" sem o prefixo. Esta migração percorre o Guia inteiro e põe
 * "css:" em todo alvo que é seletor (começa com "[", "#" ou ".") e ainda não tem um tipo (menu:, acao:, texto:, campo:, coluna:,
 * filtro:, aba:, css:). Publica uma nova versão. Uso: php scripts\aplicar-migracao-534-guia-alvos-css.php [--simular].
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '534', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'corrigidos' => [], 'guia' => ''];

try {
    $env = GreenPortalDatabase::env();
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']);
    $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
    $antes = $js($doc);
    $corr = [];
    $andar = static function (&$no, string $onde) use (&$andar, &$corr): void {
        if (!is_array($no)) return;
        foreach ($no as $k => &$v) {
            if ($k === 'alvo' && is_string($v)) {
                $t = trim($v);
                if ($t !== '' && preg_match('/^[\[#.]/', $t) && !preg_match('/^(menu|acao|texto|campo|coluna|filtro|aba|css):/', $t)) { $corr[] = $onde . ': ' . $t; $v = 'css:' . $t; }
                continue;
            }
            $aqui = $onde;
            if (is_array($v) && isset($v['chaves']) && is_array($v['chaves'])) $aqui = (string)($v['chaves'][0] ?? $onde);
            elseif (is_array($v) && isset($v['id']) && is_string($v['id'])) $aqui = $onde . '/' . $v['id'];
            $andar($v, $aqui);
        }
        unset($v);
    };
    $andar($doc, 'guia');
    $rel['corrigidos'] = $corr ?: 'nenhum alvo sem o prefixo';
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia'] = 'nada a fazer';
    elseif ($simular) $rel['guia'] = count($corr) . ' alvo(s); será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 534', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 534: alvos do Mostre-me com o prefixo css:.', $autor); $rel['guia'] = count($corr) . ' alvo(s); publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
