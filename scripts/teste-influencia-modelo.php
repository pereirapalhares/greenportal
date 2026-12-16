<?php
declare(strict_types=1);

/*
 * TESTE (15/12/2026) — cria no MODELO uma sugestão de INFLUÊNCIA para testar a janela "Aprovar influência" (lg770).
 * A IA não gerou nenhuma Influência na análise do MODELO (solicitação 33, Decreto SP 8.468/76), então este script copia a
 * sugestão dessa análise como uma Influência de teste: "Exigir do transportador de resíduos a licença de transporte (CADRI)".
 * Só roda no banco do MODELO. Gravação por sp_crud_insert (MigracaoCrud). Também lista os tipos de fornecedor do MODELO com
 * quantos fornecedores ativos cada um tem, para escolher no teste.
 * --extra: cria mais duas Influências de teste (para testar os caminhos Tarefa e Só registrar), mesmo que já exista uma.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\teste-influencia-modelo.php [--simular] [--banco=gmodelo_dbp] [--solicitacao=33]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$extra = in_array('--extra', $args, true);
$banco = 'gmodelo_dbp'; $sol = 33;
foreach ($args as $a) {
    if (str_starts_with($a, '--banco=')) $banco = substr($a, 8);
    if (str_starts_with($a, '--solicitacao=')) $sol = (int)substr($a, 14);
}
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'banco' => $banco, 'solicitacao' => $sol];
try {
    if (!preg_match('/modelo/i', $banco)) throw new RuntimeException('Este teste só roda no banco do MODELO.');
    $p = GreenPortalDatabase::connect(GreenPortalDatabase::env(), $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $up = static fn(array $r): array => array_change_key_case($r, CASE_UPPER);
    $linhas = array_map($up, MigracaoCrud::selecionar($p, 'ml_potenciais', ['codsolicitacao' => $sol]));
    $linhas = array_values(array_filter($linhas, static fn($r) => (int)$r['CODSOLICITACAO'] === $sol));
    if (!$linhas) throw new RuntimeException("Solicitação $sol sem potenciais.");
    $titulo = 'Exigir do transportador de resíduos a licença de transporte (CADRI)';
    $ja = array_values(array_filter($linhas, static fn($r) => strtoupper((string)($r['TIPO_POTENCIAL'] ?? '')) === 'INFLUENCIA'));
    $rel['potenciais_da_solicitacao'] = array_map(static fn($r) => ($r['CODPOTENCIAL'] ?? '') . ' ' . ($r['TIPO_POTENCIAL'] ?? '') . ' ' . ($r['STATUS'] ?? '') . ' ' . ($r['TITULO'] ?? ''), $linhas);
    // tipos de fornecedor com fornecedores ativos
    $forn = [];
    foreach (MigracaoCrud::selecionar($p, 'vw_homologacao_fornecedores_grid') as $f) { $f = $up($f); $forn[(int)$f['CODFORNECEDOR']] = in_array(mb_strtoupper(trim((string)($f['ATIVADOFOR'] ?? ''))), ['SIM', 'S', '1', 'ATIVO', 'YES'], true) ? (string)($f['DSCUNIDADE'] ?? '') : null; }
    $nomes = []; foreach (MigracaoCrud::selecionar($p, 'vw_homologacao_tipos_fornecedores_grid') as $t) { $t = $up($t); $nomes[(int)$t['CODTIPOFORNECEDOR']] = (string)$t['DSCTIPO']; }
    $porTipo = [];
    foreach (MigracaoCrud::selecionar($p, 'fo_fornecedoresxtipofornecedores') as $x) { $x = $up($x); $f = (int)$x['CODFORNECEDOR']; $t = (int)$x['CODTIPOFORNECEDOR']; if (isset($forn[$f]) && $forn[$f] !== null) $porTipo[$t][$f] = $forn[$f]; }
    $rel['tipos_fornecedor'] = ['total' => count($nomes), 'com_fornecedores_ativos' => array_map(static fn($t) => ($nomes[$t] ?? "#$t") . ': ' . count($porTipo[$t]) . ' (' . implode(', ', array_unique(array_values($porTipo[$t]))) . ')', array_keys($porTipo))];
    $novos = $ja && !$extra ? [] : ($extra ? [['TESTE - Contestar prazo de licenciamento (caminho Tarefa)', 'TESTE: ação fora do sistema, para testar o caminho Criar tarefa.'], ['TESTE - Participar de consulta pública (caminho Só registrar)', 'TESTE: para testar o caminho Só registrar.']] : [[$titulo, '']]);
    if (!$novos) { $rel['acao'] = 'já existe Influência nesta solicitação: ' . $ja[0]['CODPOTENCIAL']; }
    else foreach ($novos as [$tituloN, $descN]) {
        $base = $linhas[0];
        $novo = [];
        foreach ($base as $k => $v) {
            if (in_array($k, ['CODPOTENCIAL', 'CODREGISTRO_DESTINO', 'VALIDADO_POR', 'VALIDADO_EM', 'CODUSUARIO_VALIDACAO', 'DATA_VALIDACAO', 'DATAVALIDACAO'], true)) continue;
            $novo[strtolower($k)] = $v;
        }
        $novo['tipo_potencial'] = 'INFLUENCIA';
        $novo['titulo'] = $tituloN;
        $novo['descricao'] = $descN !== '' ? $descN : 'TESTE: o Decreto 8.468/76 exige que o transporte de resíduos seja feito por transportador licenciado. Exigir do fornecedor de transporte/destinação de resíduos a licença de transporte (CADRI) válida.';
        if (array_key_exists('justificativa', $novo)) $novo['justificativa'] = 'TESTE (criado pelo script teste-influencia-modelo.php para validar a aprovação da Influência).';
        if (array_key_exists('status', $novo)) $novo['status'] = 'SUGERIDO';
        $rel['colunas_copiadas'] = array_keys($novo);
        if ($simular) $rel['acao'][] = 'será criada: ' . $tituloN;
        else { $id = MigracaoCrud::inserir($p, 'ml_potenciais', $novo); $rel['acao'][] = 'criada #' . $id . ': ' . $tituloN; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
