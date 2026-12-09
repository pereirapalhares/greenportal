<?php
declare(strict_types=1);

/*
 * Migração 475 (09/12/2026): coluna Assunto em Manutenção Legal › Perguntas de aplicabilidade.
 * glegislacao_dbp: view vw_aplicab_pergunta_assuntos (database/475_aplicab_pergunta_assuntos.sql) — os assuntos de todas as leis
 * de cada pergunta-chave, numa leitura só. Nenhuma tabela muda. --simular mostra quantas perguntas têm assunto e um exemplo.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-475-aplicab-assuntos.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/AplicabilidadePerguntas.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '475', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $leg = AplicabilidadePerguntas::legislacao();
    $leg->exec('SET NAMES utf8mb4');
    $sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/475_aplicab_pergunta_assuntos.sql'));
    $blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
    if (count($blocos) !== 1) throw new RuntimeException('Esperado 1 comando na 475, achados ' . count($blocos));
    // prévia (somente leitura): o SELECT da view
    $sel = substr($blocos[0], (int)stripos($blocos[0], 'SELECT'));
    $linhas = $leg->query($sel)->fetchAll(PDO::FETCH_ASSOC);
    $rel['perguntas_com_assunto'] = count($linhas);
    $rel['assuntos_por_pergunta'] = $linhas ? ['menor' => min(array_column($linhas, 'QTD_ASSUNTOS')), 'maior' => max(array_column($linhas, 'QTD_ASSUNTOS'))] : null;
    $rel['exemplo'] = $linhas ? mb_strimwidth((string)$linhas[0]['ASSUNTOS'], 0, 300, '…') : null;
    if ($simular) $rel['acao'] = 'a view vw_aplicab_pergunta_assuntos será criada';
    else { $leg->exec($blocos[0]); $rel['acao'] = 'view vw_aplicab_pergunta_assuntos criada'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
