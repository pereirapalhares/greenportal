<?php
declare(strict_types=1);

/*
 * Fase 3 da Luxottica (03/12/2026): leva ao gluxottica_dbp as migrações que a Crown recebeu, pelos scripts oficiais de cada
 * uma (com os acertos de dados, menus, perfis e ajudas de cada migração), na ordem:
 *   1. cadeia da Homologação 216 → 303 (scripts\aplicar-homologacao-bancos.php; a Luxottica entrou em classes/HomologacaoBancos.php
 *      como banco novo: regras automáticas DESLIGADAS na 301 e nada convertido na 302, como na Crown);
 *   2. migrações seguintes: 310–319 (pendências, relatórios, restrição por unidade, cronograma, perfil), 321–339 (Não Conformidades),
 *      340 (Consumo de IA), 345–350 (responsáveis automáticos, busca, modelo do documento, integração, adulteração, decisões),
 *      366 (dashboards de NC e fornecedores) — cada uma com --banco=gluxottica_dbp.
 * Depois rode de novo scripts\fase3-luxottica-estrutura.php (simulação) para ver o que ainda difere do modelo.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\fase3-luxottica-migracoes.php            (simulação de cada migração)
 *      ... --aplicar                    (backup do banco e aplicação; PARA na primeira que falhar)
 *      ... --aplicar --de=321           (continua a partir de uma migração, sem novo backup)
 * Saída de cada migração: E:\backup\fase3_migracoes_<data>\<migração>.txt
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/HomologacaoBancos.php';

const F3_BANCO = 'gluxottica_dbp';
const F3_SEGUINTES = [
    '310' => 'aplicar-migracao-310-pendencias-homologacao-home.php', '311' => 'aplicar-migracao-311-pendencias-home-views.php',
    '312' => 'aplicar-migracao-312-agenda-alertas-views.php', '313' => 'aplicar-migracao-313-indices-ficha-fornecedor.php',
    '314' => 'aplicar-migracao-314-relatorios-homologacao.php', '315' => 'aplicar-migracao-315-documentos-funcionario-tipo-atual.php',
    '316' => 'aplicar-migracao-316-restricao-unidade-homologacao.php', '317' => 'aplicar-migracao-317-cronograma-auditoria-homologacao.php',
    '318' => 'aplicar-migracao-318-data-auditoria.php', '319' => 'aplicar-migracao-319-perfil-fornecedores.php',
    '321' => 'aplicar-migracao-321-nao-conformidades-base.php', '324' => 'aplicar-migracao-324-nc-desempenho.php',
    '333' => 'aplicar-migracao-333-nc-administracao.php', '336' => 'aplicar-migracao-336-nc-analise-ia.php',
    '337' => 'aplicar-migracao-337-nc-eficacia-ia.php', '338' => 'aplicar-migracao-338-nc-eficacia-evidencias.php',
    '339' => 'aplicar-migracao-339-nc-configuracao.php', '340' => 'aplicar-migracao-340-ia-consumo.php',
    '345' => 'aplicar-migracao-345-responsaveis-automaticos.php', '346' => 'aplicar-migracao-346-busca-semantica.php',
    '347' => 'aplicar-migracao-347-documento-modelos.php', '348' => 'aplicar-migracao-348-integracao-funcionarios.php',
    '349' => 'aplicar-migracao-349-documento-adulteracao.php', '350' => 'aplicar-migracao-350-decisoes-homologacao.php',
    '366' => 'aplicar-migracao-366-dashboards-nc-fornecedores.php',
];

$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$de = null; foreach ($args as $a) if (preg_match('/^--de=(\d{3})$/', $a, $m)) $de = $m[1];
$raiz = dirname(__DIR__);
$dir = 'E:\\backup\\fase3_migracoes_' . date('Ymd_Hi');
if (!is_dir($dir)) @mkdir($dir, 0775, true);
$rel = ['modo' => $aplicar ? 'APLICAR' : 'SIMULAR (cada migração em simulação; nada é gravado)', 'banco' => F3_BANCO, 'saidas' => $dir, 'inicio' => date('d/m/Y H:i:s'), 'migracoes' => []];

$roda = static function (array $cmd, string $nome) use ($raiz, $dir): array {
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $raiz);
    if (!is_resource($proc)) return [false, 'não foi possível executar'];
    $saida = (string)stream_get_contents($pipes[1]); $erro = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $cod = proc_close($proc);
    @file_put_contents($dir . DIRECTORY_SEPARATOR . $nome . '.txt', $saida . ($erro !== '' ? PHP_EOL . '--- stderr ---' . PHP_EOL . $erro : ''));
    $json = preg_match('/^\{.*?^\}\s*$/ms', $saida, $mj) ? json_decode($mj[0], true) : null;
    $ok = $cod === 0 && is_array($json) && (($json['ok'] ?? true) !== false);
    $msg = '';
    if (is_array($json)) {
        $achados = [];
        $walk = static function ($no) use (&$walk, &$achados): void {
            if (!is_array($no)) return;
            foreach ($no as $k => $v) { if (in_array($k, ['erro', 'aviso'], true) && is_scalar($v) && count($achados) < 4) $achados[] = "$k: " . mb_substr((string)$v, 0, 220); $walk($v); }
        };
        $walk($json); $msg = implode(' | ', $achados);
    }
    if (!$ok && $msg === '') $msg = mb_substr(trim($erro !== '' ? $erro : $saida), 0, 400);
    return [$ok, $msg, $json];
};

try {
    if (!isset(HomologacaoBancos::BANCOS[F3_BANCO])) throw new RuntimeException('gluxottica_dbp não está em classes/HomologacaoBancos.php');
    if ($aplicar && $de === null) {
        // backup completo antes de gravar
        $env = GreenPortalDatabase::env();
        $arq = $dir . DIRECTORY_SEPARATOR . F3_BANCO . '.sql';
        $cmd = '"' . ($env['MYSQLDUMP_PATH'] ?? 'E:\\wamp\\bin\\mysql\\mysql8.4.7\\bin\\mysqldump.exe') . '" --host=' . escapeshellarg((string)($env['GPT_DB_HOST'] ?? '127.0.0.1'))
            . ' --port=' . escapeshellarg((string)($env['GPT_DB_PORT'] ?? '3306')) . ' --user=' . escapeshellarg((string)($env['GPT_DB_USERNAME'] ?? ''))
            . ' --password=' . escapeshellarg((string)($env['GPT_DB_PASSWORD'] ?? '')) . ' --default-character-set=utf8mb4'
            . ' --init-command=' . escapeshellarg("SET SESSION collation_connection = '" . ($env['BACKUP_COLLATION'] ?? 'utf8mb4_general_ci') . "'")
            . ' --single-transaction --routines --triggers --events --hex-blob --result-file=' . escapeshellarg($arq) . ' ' . F3_BANCO . ' 2>&1';
        $out = []; $cod = 0; exec($cmd, $out, $cod);
        $tam = is_file($arq) ? (int)filesize($arq) : 0;
        $fim = $tam > 0 ? (string)file_get_contents($arq, false, null, max(0, $tam - 200)) : '';
        if ($cod !== 0 || $tam < 1000000 || !str_contains($fim, 'Dump completed')) throw new RuntimeException('Backup falhou (código ' . $cod . ', ' . $tam . ' bytes): ' . mb_substr(implode(' ', $out), 0, 300) . ' — nada foi aplicado.');
        $rel['backup'] = $arq . ' (' . number_format($tam / 1048576, 1, ',', '.') . ' MB)';
    }
    $sim = $aplicar ? [] : ['--simular'];
    $ativo = $de === null;
    // 1. cadeia 216 → 303
    if ($ativo || (int)$de <= 303) {
        $cad = array_merge([PHP_BINARY, 'scripts' . DIRECTORY_SEPARATOR . 'aplicar-homologacao-bancos.php', '--banco=' . F3_BANCO], $sim, $de !== null && (int)$de <= 303 ? ['--de=' . $de] : []);
        [$ok, $msg, $json] = $roda($cad, 'cadeia_216_303');
        $rel['migracoes']['216-303'] = is_array($json['migracoes'] ?? null) ? $json['migracoes'] : (($ok ? 'ok' : 'ERRO') . ($msg !== '' ? ' — ' . $msg : ''));
        if (!$ok && $aplicar) { $rel['parou_em'] = ($json['parou_em'] ?? '216-303'); $rel['continuar'] = 'corrija e rode de novo com --aplicar --de=' . ($json['parou_em'] ?? '216'); throw new RuntimeException('parou na cadeia da homologação'); }
        $ativo = true;
    }
    // 2. seguintes
    foreach (F3_SEGUINTES as $num => $script) {
        $num = (string)$num;
        if (!$ativo && $num === $de) $ativo = true;
        if (!$ativo) continue;
        [$ok, $msg] = $roda(array_merge([PHP_BINARY, 'scripts' . DIRECTORY_SEPARATOR . $script, '--banco=' . F3_BANCO], $sim), $num);
        $rel['migracoes'][$num] = ($ok ? 'ok' : 'ERRO') . ($msg !== '' ? ' — ' . $msg : '');
        if (!$ok && $aplicar) { $rel['parou_em'] = $num; $rel['continuar'] = "corrija e rode de novo com --aplicar --de=$num"; break; }
    }
} catch (Throwable $e) { $rel['erro'] = $e->getMessage(); }
$rel['fim'] = date('d/m/Y H:i:s');
@file_put_contents($dir . DIRECTORY_SEPARATOR . 'resumo.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
exit(isset($rel['parou_em']) || isset($rel['erro']) ? 1 : 0);
