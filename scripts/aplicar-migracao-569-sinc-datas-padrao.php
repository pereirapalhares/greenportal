<?php
declare(strict_types=1);

/*
 * Migração 569 (29/12/2026, decisão do usuário: "Corrigir") — o sincronismo legado → greenportal deixava de fora as colunas com
 * padrão CURRENT_TIMESTAMP (o MySQL 8 as marca DEFAULT_GENERATED; sincronizar-fo-legado.php › colunas() só devia pular as colunas
 * calculadas). Na Crown isso deixou nc_planodeacao.data_de_criacao (42.825 ações) e li_licencas.data_de_alteracao (14 licenças)
 * diferentes do legado; nas outras empresas não há diferença (lg1046).
 * Com a correção, roda o sincronismo da Crown (--empresa=crown): na simulação mostra o que seria trazido; na aplicação grava
 * (o legado prevalece; o valor anterior de cada linha alterada fica em fo_sinc_alteracoes) e confere que as datas ficaram iguais.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-569-sinc-datas-padrao.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '569', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
/** Copia o relatório trocando a chave "erro" por "falha" (o implantar trata "erro" como falha do lote). */
$limpa = static function ($v) use (&$limpa) {
    if (!is_array($v)) return $v;
    $o = [];
    foreach ($v as $k => $x) $o[$k === 'erro' ? 'falha' : $k] = $limpa($x);
    return $o;
};
try {
    $cmd = [PHP_BINARY, '-d', 'memory_limit=1024M', __DIR__ . '/sincronizar-fo-legado.php', '--empresa=crown'];
    if (!$simular) $cmd[] = '--aplicar';
    $dir = dirname(__DIR__) . '/storage/implantacao'; $fo = tempnam($dir, 's569'); $fe = tempnam($dir, 'e569');
    $t = microtime(true);
    $p = proc_open($cmd, [1 => ['file', $fo, 'w'], 2 => ['file', $fe, 'w']], $pipes, dirname(__DIR__));
    if (!is_resource($p)) throw new RuntimeException('o sincronismo não iniciou');
    $cod = proc_close($p);
    $saida = (string)file_get_contents($fo); $err = trim((string)file_get_contents($fe)); @unlink($fo); @unlink($fe);
    $rel['sincronismo_segundos'] = round(microtime(true) - $t, 1);
    $i = strpos($saida, '{'); $j = $i === false ? null : json_decode(substr($saida, $i), true);
    if (!is_array($j)) throw new RuntimeException('o sincronismo não devolveu o relatório: ' . mb_substr($saida . ' ' . $err, 0, 600));
    $rel['sincronismo_ok'] = (bool)($j['ok'] ?? false);
    if ($cod !== 0 || empty($j['ok'])) $rel['ok'] = false;
    if (!isset($j['bancos']['gcrown_dbp'])) { $rel['ok'] = false; $rel['falha'] = 'o sincronismo não processou a Crown (filtro --empresa=crown)'; }
    $b = $j['bancos']['gcrown_dbp'] ?? [];
    $rel['totais'] = $limpa($b['totais'] ?? null);
    $rel['nc_planodeacao'] = $limpa($b['tabelas']['nc_planodeacao'] ?? 'sem diferenças');
    $rel['outras_tabelas_com_mudanca'] = array_map(static fn($r) => is_array($r) ? array_intersect_key($r, array_flip(['incluidos', 'alterados', 'excluidos', 'colunas_alteradas'])) : $r,
        array_diff_key((array)($b['tabelas'] ?? []), ['nc_planodeacao' => 1]));
    $legal = $j['legal_empresas']['gcrown_dbp'] ?? [];
    $rel['legal_totais'] = $limpa($legal['totais'] ?? null);
    $rel['li_licencas'] = $limpa($legal['tabelas']['li_licencas'] ?? 'sem diferenças');
    if (!$simular) $rel['validacao'] = $limpa($j['validacao']['gcrown_dbp'] ?? null);
    if (isset($b['erro'])) $rel['falha_banco'] = $b['erro'];
    // conferência
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $pdo = $emp['gcrown_dbp'];
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $um = static function (string $sql) use ($pdo) { try { return $pdo->query($sql)->fetch(PDO::FETCH_ASSOC); } catch (Throwable $x) { return ['n' => 'falha: ' . mb_substr($x->getMessage(), 0, 160)]; } };
    $rel['conferencia'] = [
        'nc_planodeacao_data_de_criacao_diferentes' => $um('SELECT COUNT(*) n FROM gcrown_dbp.nc_planodeacao g JOIN green_crown.nc_planodeacao l ON l.CODPLANOACAO = g.CODPLANOACAO WHERE NOT (g.data_de_criacao <=> l.data_de_criacao)')['n'],
        'li_licencas_data_de_alteracao_diferentes' => $um('SELECT COUNT(*) n FROM gcrown_dbp.li_licencas g JOIN green_crown.li_licencas l ON l.CODLICENCA = g.CODLICENCA WHERE NOT (g.data_de_alteracao <=> l.data_de_alteracao)')['n'],
        'fornecedor_prazo_e_resposta_diferentes_do_legado' => $um("SELECT COUNT(*) n FROM (SELECT v.PRAZO_ANALISE p, v.DATA_RESPOSTA_FORNECEDOR d, IF(green_crown.getNCPrazo(v.CODOCORRENCIA) IS NULL, 'Não definido', CAST(green_crown.getNCPrazo(v.CODOCORRENCIA) * -1 AS CHAR)) lp,"
            . " DATE_FORMAT(green_crown.getNCDtaPlano(v.CODOCORRENCIA), '%d/%m/%Y') ld FROM gcrown_dbp.vw_nc_ocorrencias_por_fornecedor v WHERE v.CODOCORRENCIA < 50001 ORDER BY v.CODOCORRENCIA DESC LIMIT 300) z WHERE NOT (z.p <=> z.lp) OR NOT (z.d <=> z.ld)")['n'],
    ];
    if (!$simular && ((int)$rel['conferencia']['nc_planodeacao_data_de_criacao_diferentes'] > 0)) $rel['aviso'] = 'ainda há ações com data diferente do legado (ver nc_planodeacao)';
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
