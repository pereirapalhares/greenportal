<?php
declare(strict_types=1);

/*
 * Migração 498 (13/12/2026) — Acompanhamento das leis: diários oficiais de Goiânia, Fortaleza e Curitiba como fontes
 * (decisão do usuário de 13/12: cidades com unidade de cliente e sem leis municipais no catálogo entram no acompanhamento).
 * Entram como as outras fontes estaduais/municipais da migração 481: INATIVAS, leitor A_DESENVOLVER, sem cadastro. Enquanto o
 * leitor desses diários não existir, servem de cadastro e endereço para a consulta manual.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-498-fontes-municipais.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sem = 'Acesso público, sem cadastro. Leitor automático a desenvolver. Incluída em 13/12/2026: cidade com unidade de cliente (Atlas) e sem leis municipais no catálogo.';
$F = static fn(string $cod, string $nome, string $orgao, string $amb, string $uf, string $site, string $obs) =>
    ['CODIGO' => $cod, 'NOME' => $nome, 'ORGAO' => $orgao, 'AMBITO' => $amb, 'UF' => $uf, 'URL_SITE' => $site, 'REQUER_CADASTRO' => 0,
     'TIPO_ACESSO' => 'PAGINA', 'LEITOR' => 'A_DESENVOLVER', 'ATIVA' => 0, 'OBSERVACAO' => $obs];
$fontes = [
    $F('DOM_GOIANIA', 'Diário Oficial do Município de Goiânia (DOM-e)', 'Prefeitura de Goiânia — Casa Civil', 'Municipal - Goiânia', 'GO', 'https://www.goiania.go.gov.br', 'Edições em PDF em www.goiania.go.gov.br/Download/legislacao/diariooficial/<ano>/. ' . $sem),
    $F('DOM_FORTALEZA', 'Diário Oficial do Município de Fortaleza', 'Prefeitura de Fortaleza — Secretaria Municipal de Governo', 'Municipal - Fortaleza', 'CE', 'https://www.fortaleza.ce.gov.br', 'Endereço da consulta às edições a confirmar no site da prefeitura. ' . $sem),
    $F('DOM_CURITIBA', 'Diário Oficial Eletrônico — Atos do Município de Curitiba', 'Prefeitura de Curitiba', 'Municipal - Curitiba', 'PR', 'https://www.curitiba.pr.gov.br', 'Serviço "Diário Oficial Eletrônico Municipal" no portal da prefeitura; edições em PDF em mid.curitiba.pr.gov.br. ' . $sem),
];
$rel = ['ok' => true, 'migracao' => '498', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => []];
try {
    foreach ($fontes as $f) {
        $ja = false;
        foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_fonte', ['CODIGO' => $f['CODIGO']]) as $x) if (strtoupper((string)array_change_key_case($x, CASE_UPPER)['CODIGO']) === $f['CODIGO']) $ja = true;
        if ($ja) { $rel['fontes'][$f['CODIGO']] = 'já existe (mantida)'; continue; }
        if (!$simular) MigracaoCrud::inserir($leg, 'lei_monitor_fonte', $f + ['ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => 'migração 498']);
        $rel['fontes'][$f['CODIGO']] = ($simular ? 'será incluída (inativa): ' : 'incluída (inativa): ') . $f['NOME'];
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
