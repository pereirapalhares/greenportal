<?php
declare(strict_types=1);

/*
 * Migração 546 (20/12/2026) — continuação da 545 (decisão do usuário: limpar os dados de teste do plano da Nathalia, sem apagar).
 * Na 545 o fornecedor "Teste Nathalia Cabreúva" não foi achado com esse nome; os cadastros de teste são "teste.nathalia Cab" (#65)
 * e "teste.nathalia Corp" (#66). Aqui ficam INATIVOS (ativadofor = 'Não'), só se o nome ainda começar por "teste.nathalia".
 * Uso: php scripts\aplicar-migracao-546-fornecedores-teste-nathalia.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '546', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fornecedores' => []];
try {
    $p = null;
    foreach ((new MenuCatalogoService($env))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ([65, 66] as $cod) {
        $s = $p->prepare('SELECT codfornecedor, RAZAOSOCIAL, ativadofor FROM fo_fornecedores WHERE codfornecedor = ?'); $s->execute([$cod]);
        $f = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
        if (!$f) { $rel['fornecedores']['#' . $cod] = 'não encontrado'; continue; }
        $nome = trim((string)$f['RAZAOSOCIAL']); $k = $nome . ' #' . $cod;
        if (stripos($nome, 'teste.nathalia') !== 0) { $rel['fornecedores'][$k] = 'nome não é de teste: nada feito'; continue; }
        if (!in_array(strtolower(trim((string)$f['ativadofor'])), ['sim', 's', '1'], true)) { $rel['fornecedores'][$k] = 'já inativo'; continue; }
        if ($simular) { $rel['fornecedores'][$k] = 'será inativado'; continue; }
        MigracaoCrud::atualizar($p, 'fo_fornecedores', ['codfornecedor' => $cod], ['ativadofor' => 'Não']);
        $rel['fornecedores'][$k] = 'inativado';
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = 'ERRO: ' . $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
