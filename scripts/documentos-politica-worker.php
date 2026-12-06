<?php
declare(strict_types=1);
/*
 * Serviço da POLÍTICA DE DOCUMENTOS (migração 447). Roda SÓ pelo Agendador de Tarefas do Windows, pelo orquestrador
 * (serviço DOC_POLITICA, trilha 2, a cada 60 minutos). Em cada empresa com a política (doc_politica):
 *   1. reconciliar: pedidos de assinatura criados pela política que terminaram (concluído, recusado, cancelado) e ainda não foram
 *      aplicados — nova versão aprovada (sobe a versão e distribui) ou reprovada; revisão concluída (nova Data de vencimento).
 *      Normalmente isso já acontece na hora (retorno do serviço de PDFs e API); aqui é a garantia;
 *   2. revisões periódicas: documentos com regra de revisão cuja Data de vencimento chegou ao aviso → pedido de assinatura de revisão
 *      da versão vigente (uma vez por data de vencimento).
 * Nenhum e-mail é enviado: os pedidos aparecem em Minhas pendências de quem assina. Uma execução por vez (trava em storage/runtime).
 *
 * Uso:
 *   php scripts\documentos-politica-worker.php                 o que o orquestrador executa
 *   php scripts\documentos-politica-worker.php --simular       só confere as regras e o endereço do portal, sem criar nada
 *   php scripts\documentos-politica-worker.php --banco=gcrown_dbp
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/DocumentoPolitica.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$soBanco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = strtolower(substr($a, 8));
$raiz = dirname(__DIR__);
$runtime = $raiz . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime';
if (!is_dir($runtime)) @mkdir($runtime, 0770, true);
$logDir = is_dir($raiz . '/storage/logs') ? $raiz . '/storage/logs' : $runtime;
$log = static function (string $t) use ($logDir): void {
    $linha = date('Y-m-d H:i:s') . ' ' . $t;
    echo $linha, PHP_EOL;
    @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'documentos-politica-' . date('Ym') . '.log', $linha . PHP_EOL, FILE_APPEND);
};
$trava = @fopen($runtime . DIRECTORY_SEPARATOR . 'green-documentos-politica.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) { $log('outra execução em andamento; saindo'); exit(0); }

$env = GreenPortalDatabase::env();
$universal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'doc_politica' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $universal && ($soBanco === null || strtolower((string)$b) === $soBanco)));
$totais = ['bancos' => 0, 'aplicados' => 0, 'revisoes' => 0, 'erros' => 0];
foreach ($bancos as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        DocumentoPolitica::limparCache();
        if (!DocumentoPolitica::regras($pdo)) continue;
        $totais['bancos']++;
        // endereço do portal para o QR / verificação: GREENPORTAL_URL; sem ele, o do último pedido criado pela tela
        $base = rtrim(trim((string)($env['GREENPORTAL_URL'] ?? '')), '/');
        if ($base === '') {
            $s = $pdo->prepare('CALL sp_crud_select(:t,NULL,NULL,1000,0)'); $s->execute(['t' => 'vw_doc_assinatura_envelopes']); $envs = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
            usort($envs, static fn($a, $b) => (int)$b['codenvelope'] <=> (int)$a['codenvelope']);
            foreach ($envs as $e) if (trim((string)($e['base_url'] ?? '')) !== '') { $base = rtrim((string)$e['base_url'], '/'); break; }
        }
        if ($simular) {
            $log("$banco: simulação — regras: " . count(DocumentoPolitica::regras($pdo)) . '; endereço: ' . ($base ?: '(nenhum)'));
            continue;
        }
        $ap = DocumentoPolitica::reconciliar($pdo, $banco);
        foreach ($ap as $cod => $r) $log("$banco: aplicado $cod " . json_encode($r, JSON_UNESCAPED_UNICODE));
        $totais['aplicados'] += count($ap);
        $rev = DocumentoPolitica::revisoes($pdo, $banco, $base, static fn($t) => $log("$banco: $t"));
        $totais['revisoes'] += count($rev);
    } catch (Throwable $e) {
        $totais['erros']++;
        $log("$banco: ERRO " . $e->getMessage());
    }
}
$log('fim: ' . json_encode($totais, JSON_UNESCAPED_UNICODE));
flock($trava, LOCK_UN);
exit($totais['erros'] > 0 ? 1 : 0);
