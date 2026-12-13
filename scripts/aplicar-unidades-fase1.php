<?php
declare(strict_types=1);

/*
 * Fase 1 do plano de requisitos (10/12/2026) — grava nas unidades os dados públicos achados na web
 * (storage/fase1/dados_publicos_unidades.json: CNPJ, endereço, CEP, CNAE, grau de risco NR 4, tipo, UF/cidade).
 * Só preenche campo VAZIO (nunca troca o que já está gravado) e só grava se o nome da unidade contém o trecho esperado.
 * O usuário confere e corrige na tela Administração › Unidades.
 * 13/12/2026: também lê a planilha da Fase 1 preenchida pelo usuário (Claude converte a Sheet em storage/fase1/planilha_fase1.json, mesmo
 *   formato) com --arquivo=planilha_fase1.json; aceita ainda Nº de funcionários e Área construída (só números).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-unidades-fase1.php --simular   (mostra o que seria gravado)
 *      E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-unidades-fase1.php             (grava)
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$arq = dirname(__DIR__) . '/storage/fase1/dados_publicos_unidades.json';
foreach ($argv ?? [] as $a) if (preg_match('/^--arquivo=([A-Za-z0-9_.-]+\.json)$/', $a, $m)) $arq = dirname(__DIR__) . '/storage/fase1/' . $m[1];
$dados = json_decode((string)@file_get_contents($arq), true);
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'gravadas' => 0, 'campos' => 0, 'unidades' => []];
if (!is_array($dados) || empty($dados['unidades'])) { echo json_encode(['ok' => false, 'erro' => "Arquivo $arq não encontrado ou vazio."], JSON_UNESCAPED_UNICODE), PHP_EOL; exit(1); }
$PERMITIDOS = ['UF', 'CIDADE', 'CNPJ', 'CNAE', 'ENDERECO', 'CEP', 'GRAU_RISCO', 'TIPO_UNIDADE', 'NUM_FUNCIONARIOS', 'AREA_CONSTRUIDA_M2'];
$TIPOS = ['Fábrica', 'Escritório', 'Centro de distribuição', 'Laboratório', 'Loja', 'Obra', 'Fazenda', 'Outro'];
$con = [];
foreach ($dados['unidades'] as $u) {
    $banco = strtolower((string)$u['banco']); $cod = (int)$u['codunidade']; $chave = "$banco #$cod";
    try {
        if (!preg_match('/^g[a-z0-9]+_dbp$/', $banco)) throw new RuntimeException('banco inválido');
        if (!isset($con[$banco])) { $con[$banco] = GreenPortalDatabase::connect($env, $banco, 'GPT'); $con[$banco]->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
        $p = $con[$banco];
        $atual = MigracaoCrud::primeiro($p, 'unidades', ['CODUNIDADE' => $cod]);
        if (!$atual) { $rel['unidades'][$chave] = 'unidade não encontrada'; continue; }
        $atual = array_change_key_case($atual, CASE_UPPER);
        $nome = trim((string)$atual['DSCUNIDADE']);
        if (mb_stripos($nome, (string)$u['nome_contem']) === false) { $rel['unidades'][$chave] = "nome '$nome' não contém '{$u['nome_contem']}' — não gravado"; continue; }
        $d = []; $ignorados = [];
        foreach ((array)$u['campos'] as $c => $v) {
            $v = trim((string)$v);
            if (!in_array($c, $PERMITIDOS, true) || $v === '' || !array_key_exists($c, $atual)) continue;
            if ($c === 'TIPO_UNIDADE' && !in_array($v, $TIPOS, true)) continue;
            if ($c === 'GRAU_RISCO' && !in_array($v, ['1', '2', '3', '4'], true)) continue;
            if ($c === 'NUM_FUNCIONARIOS') { $v = preg_replace('/[^\d]/', '', $v) ?? ''; if ($v === '') continue; }
            if ($c === 'AREA_CONSTRUIDA_M2') { $v = str_replace(',', '.', str_replace(['.', ' '], '', $v)); if (!is_numeric($v)) continue; }   // 1.234,5 → 1234.5
            if (trim((string)($atual[$c] ?? '')) !== '') { $ignorados[] = $c; continue; }   // já preenchido: mantém
            $d[$c] = $c === 'UF' ? strtoupper($v) : $v;
        }
        $rel['unidades'][$chave . ' ' . $nome] = ($d ? ($simular ? 'será gravado: ' : 'gravado: ') . json_encode($d, JSON_UNESCAPED_UNICODE) : 'nada a gravar') . ($ignorados ? ' · mantidos (já preenchidos): ' . implode(', ', $ignorados) : '');
        if ($d) { $rel['gravadas']++; $rel['campos'] += count($d); if (!$simular) MigracaoCrud::atualizar($p, 'unidades', ['CODUNIDADE' => $cod], $d); }
    } catch (Throwable $e) { $rel['unidades'][$chave] = 'ERRO: ' . $e->getMessage(); $rel['ok'] = false; }
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
