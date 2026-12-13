<?php
declare(strict_types=1);

/*
 * Fase 1 do plano de requisitos (10/12/2026) — SOMENTE LEITURA no banco.
 * Gera a planilha de preenchimento das unidades de todas as empresas (storage/fase1/unidades_fase1.csv) com o que já está
 * gravado (UF, cidade, CNPJ, CNAE, tipo, nº de funcionários, grau de risco, área) e nº de leis da unidade, e um resumo
 * (storage/fase1/resumo.json) com: unidades sem UF/cidade, campos vazios por empresa e as leis do catálogo por âmbito
 * (estado e município de cada unidade), para decidir as cidades sem leis no catálogo.
 * Depois do preenchimento, scripts/aplicar-unidades-fase1.php grava (com --simular antes).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\exportar-unidades-fase1.php > C:\Temp\f1e.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

set_time_limit(0);
$env = GreenPortalDatabase::env();
$lc = static fn(array $l): array => array_change_key_case($l, CASE_UPPER);
$pasta = dirname(__DIR__) . '/storage/fase1';
if (!is_dir($pasta)) mkdir($pasta, 0775, true);
$rel = ['ok' => true, 'arquivo' => $pasta . DIRECTORY_SEPARATOR . 'unidades_fase1.csv', 'empresas' => [], 'ambitos' => []];

// Catálogo: âmbitos (nome → código) e nº de leis vigentes/total por âmbito (glegislacao_dbp, somente leitura)
$ambNome = []; $leisAmb = [];
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($leg->query('CALL sp_crud_select(\'ambitos\', NULL, NULL, 100000, 0)')->fetchAll(PDO::FETCH_ASSOC) as $a) { $a = $lc($a); $ambNome[mb_strtolower(trim((string)$a['DSCAMBITO']))] = (int)$a['CODAMBITO']; }
    // 13/12/2026: sp_crud_select devolve no máximo 1000 linhas por chamada — antes só as 1000 primeiras leis eram contadas
    // (Paraná/Londrina e outros saíam com 0). Agora lê de 1000 em 1000.
    $st = $leg->prepare('CALL sp_crud_select(\'legislacao\', NULL, NULL, 1000, ?)'); $off = 0; $lidas = 0;
    do {
        $st->execute([$off]); $pag = $st->fetchAll(PDO::FETCH_ASSOC); while ($st->nextRowset()) {} $st->closeCursor();
        foreach ($pag as $l) {
            $l = $lc($l); $c = (int)$l['CODAMBITO'];
            $leisAmb[$c]['total'] = ($leisAmb[$c]['total'] ?? 0) + 1;
            if (stripos((string)($l['SITUACAO_DA_LEI'] ?? ''), 'revog') === false) $leisAmb[$c]['nao_revogadas'] = ($leisAmb[$c]['nao_revogadas'] ?? 0) + 1;
        }
        $off += 1000; $lidas += count($pag);
    } while (count($pag) === 1000);
    $rel['leis_lidas_do_catalogo'] = $lidas;
} catch (Throwable $e) { $rel['catalogo_erro'] = $e->getMessage(); }
$UF = ['AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo',
    'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná',
    'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima',
    'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe', 'TO' => 'Tocantins'];
$amb = static function (string $nome) use ($ambNome, $leisAmb): string {
    $c = $ambNome[mb_strtolower($nome)] ?? 0;
    return $c ? sprintf('%s: %d leis (%d não revogadas)', $nome, $leisAmb[$c]['total'] ?? 0, $leisAmb[$c]['nao_revogadas'] ?? 0) : $nome . ': SEM âmbito no catálogo';
};

$campos = ['UF', 'CIDADE', 'CNPJ', 'CNAE', 'TIPO_UNIDADE', 'NUM_FUNCIONARIOS', 'GRAU_RISCO', 'AREA_CONSTRUIDA_M2'];
$f = fopen($rel['arquivo'], 'wb');
fwrite($f, "\xEF\xBB\xBF");
fputcsv($f, ['Banco', 'Empresa', 'CODUNIDADE', 'Unidade', 'Leis na unidade', 'UF', 'Cidade', 'CNPJ', 'CNAE principal', 'Tipo de unidade', 'Nº de funcionários', 'Grau de risco (NR 4)', 'Área construída (m²)', 'Leis do catálogo no estado / município', 'Observação'], ';', '"', '');
$nomes = [];
try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    foreach (MigracaoCrud::selecionar($u, 'empresa') as $em) { $em = array_change_key_case($em); $b = strtolower(trim((string)($em['banco_dados'] ?? ''))); if ($b !== '' && !isset($nomes[$b])) $nomes[$b] = (string)($em['nome'] ?? $b); }
} catch (Throwable) {}
foreach (EmpresasBancos::lista($env) as $banco) {
    try {
        $p = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $nomeEmp = $nomes[$banco] ?? $banco;
        $leis = MigracaoCrud::existe($p, 'legislacaoxempresa') ? MigracaoCrud::contarPor($p, 'legislacaoxempresa', 'CODUNIDADE') : [];
        $e = ['empresa' => $nomeEmp, 'unidades' => 0, 'vazios' => array_fill_keys($campos, 0), 'sem_uf_ou_cidade' => []];
        foreach (MigracaoCrud::selecionar($p, 'unidades') as $un) {
            $un = $lc($un); $cod = (int)$un['CODUNIDADE']; $e['unidades']++;
            foreach ($campos as $c) if (trim((string)($un[$c] ?? '')) === '') $e['vazios'][$c]++;
            $uf = strtoupper(trim((string)($un['UF'] ?? ''))); $cid = trim((string)($un['CIDADE'] ?? ''));
            if ($uf === '' || $cid === '') $e['sem_uf_ou_cidade'][] = $cod . ' ' . trim((string)$un['DSCUNIDADE']) . ' (' . (int)($leis[(string)$cod] ?? 0) . ' leis)';
            $ambs = [];
            if ($uf !== '' && isset($UF[$uf])) $ambs[] = $amb('Estadual - ' . $UF[$uf]);
            if ($cid !== '') { $ambs[] = $amb('Municipal - ' . $cid); $rel['ambitos'][$uf . ' / ' . $cid] = end($ambs); }
            fputcsv($f, [$banco, $nomeEmp, $cod, trim((string)$un['DSCUNIDADE']), (int)($leis[(string)$cod] ?? 0), $uf, $cid, (string)($un['CNPJ'] ?? ''), (string)($un['CNAE'] ?? ''),
                (string)($un['TIPO_UNIDADE'] ?? ''), (string)($un['NUM_FUNCIONARIOS'] ?? ''), (string)($un['GRAU_RISCO'] ?? ''), (string)($un['AREA_CONSTRUIDA_M2'] ?? ''), implode(' | ', $ambs), ''], ';', '"', '');
        }
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $ex) { $rel['empresas'][$banco] = 'ERRO: ' . $ex->getMessage(); $rel['ok'] = false; }
}
fclose($f);
ksort($rel['ambitos']);
file_put_contents($pasta . DIRECTORY_SEPARATOR . 'resumo.json', json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
