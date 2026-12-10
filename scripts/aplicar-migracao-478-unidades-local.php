<?php
declare(strict_types=1);

/*
 * Migração 478 (10/12/2026) — local e dados da unidade (pedido do usuário: "incluir no cadastro das unidades a Cidade e o
 * Estado e mais algumas informações relevantes"). Base para propor as leis pelo âmbito (federal + estado + município) nas
 * perguntas de aplicabilidade por tema.
 *  1. unidades: PAIS, UF, CIDADE, ENDERECO, CEP, CNPJ, CNAE (principal), GRAU_RISCO (NR 4, 1 a 4), NUM_FUNCIONARIOS,
 *     TIPO_UNIDADE, AREA_CONSTRUIDA_M2 (todas opcionais; nada existente é alterado).
 *  2. vw_unidades_grid refeita (todas as colunas + AMBITO_ESTADUAL / AMBITO_MUNICIPAL e os códigos, achados por nome em
 *     glegislacao_dbp.ambitos: "Estadual - <estado>" e "Municipal - <cidade>"); vw_unidades_admin (migração 403) refeita com a
 *     mesma expressão do NOME_MDB.
 *  3. --preencher: UF e CIDADE das unidades que estão vazias: pelas leis que a unidade já tem (o âmbito com mais leis, mínimo 10;
 *     se o 2º tiver 30% ou mais das leis do 1º, fica "duvidoso") ou, sem isso, pelo nome da unidade (contém o nome de um
 *     município do catálogo; o estado vem de outra unidade já identificada com a mesma cidade).
 *  4. Ajuda da transação ADMINISTRACAO_UNIDADES: trecho "ajuda-478-local" (PT/EN/ES).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-478-unidades-local.php [--simular] [--preencher] [--banco=gmodelo_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$preencher = in_array('--preencher', $args, true);
$bancosFiltro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $bancosFiltro = array_merge($bancosFiltro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$LEG = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
$coleta = [];
$rel = ['ok' => true, 'migracao' => '478', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'preencher' => $preencher, 'bancos' => []];

const M478_COLUNAS = [
    'PAIS' => "VARCHAR(60) NULL DEFAULT 'Brasil'",
    'UF' => 'CHAR(2) NULL',
    'CIDADE' => 'VARCHAR(120) NULL',
    'ENDERECO' => 'VARCHAR(250) NULL',
    'CEP' => 'VARCHAR(9) NULL',
    'CNPJ' => 'VARCHAR(18) NULL',
    'CNAE' => 'VARCHAR(10) NULL',
    'GRAU_RISCO' => 'TINYINT NULL',
    'NUM_FUNCIONARIOS' => 'INT NULL',
    'TIPO_UNIDADE' => 'VARCHAR(40) NULL',
    'AREA_CONSTRUIDA_M2' => 'DECIMAL(12,2) NULL',
];
const M478_UF = ['AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal',
    'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará',
    'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte',
    'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe', 'TO' => 'Tocantins'];

/** Divide a lista do SELECT de uma view no nível de cima (respeita parênteses, aspas e crases). */
function m478_itens(string $lista): array
{
    $itens = []; $nivel = 0; $q = ''; $atual = '';
    for ($i = 0, $n = strlen($lista); $i < $n; $i++) {
        $c = $lista[$i];
        if ($q !== '') { $atual .= $c; if ($c === $q) $q = ''; continue; }
        if ($c === "'" || $c === '`' || $c === '"') { $q = $c; $atual .= $c; continue; }
        if ($c === '(') $nivel++; elseif ($c === ')') $nivel--;
        if ($c === ',' && $nivel === 0) { $itens[] = trim($atual); $atual = ''; continue; }
        $atual .= $c;
    }
    if (trim($atual) !== '') $itens[] = trim($atual);
    return $itens;
}

$casoUf = "CASE UPPER(TRIM(u.`UF`))";
foreach (M478_UF as $sigla => $nome) $casoUf .= " WHEN '" . $sigla . "' THEN '" . $nome . "'";
$casoUf .= ' ELSE NULL END';
$viewGrid = "CREATE OR REPLACE VIEW `vw_unidades_grid` AS SELECT u.*,"
    . " (SELECT a.`CODAMBITO` FROM `$LEG`.`ambitos` a WHERE CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(CONCAT('Estadual - ', $casoUf) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS `CODAMBITO_ESTADUAL`,"
    . " (SELECT CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci FROM `$LEG`.`ambitos` a WHERE CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(CONCAT('Estadual - ', $casoUf) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS `AMBITO_ESTADUAL`,"
    . " (SELECT a.`CODAMBITO` FROM `$LEG`.`ambitos` a WHERE CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(CONCAT('Municipal - ', TRIM(u.`CIDADE`)) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS `CODAMBITO_MUNICIPAL`,"
    . " (SELECT CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci FROM `$LEG`.`ambitos` a WHERE CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(CONCAT('Municipal - ', TRIM(u.`CIDADE`)) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS `AMBITO_MUNICIPAL`"
    . " FROM `unidades` u";

foreach (EmpresasBancos::lista($env, $bancosFiltro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4');
        $q = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
        if (!MigracaoCrud::existe($pdo, 'unidades')) { $rel['bancos'][$banco] = 'sem tabela unidades'; continue; }

        // 1. colunas
        $tem = array_change_key_case(array_flip(array_map('strval', array_column($q('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['unidades']), 'COLUMN_NAME'))), CASE_UPPER);
        $novas = array_diff_key(M478_COLUNAS, $tem);
        $info['colunas_novas'] = array_keys($novas) ?: 'já tem todas';
        if (!$simular && $novas) $pdo->exec('ALTER TABLE `unidades` ' . implode(', ', array_map(static fn($c, $d) => 'ADD COLUMN `' . $c . '` ' . $d, array_keys($novas), $novas)));

        // 2. views (vw_unidades_admin guarda a expressão do NOME_MDB)
        $adm = $q("SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_unidades_admin'");
        $exprMdb = null;
        if ($adm) {
            $def = (string)$adm[0]['VIEW_DEFINITION'];
            if (preg_match('/^\s*select\s+(.*)\s+from\s+`[^`]+`\.`vw_unidades_grid`/is', $def, $m))
                foreach (m478_itens($m[1]) as $it) if (preg_match('/^(.*)\s+AS\s+`NOME_MDB`$/is', $it, $mm)) { $exprMdb = $mm[1]; break; }
            $info['vw_unidades_admin'] = $exprMdb !== null ? 'será refeita (NOME_MDB preservado)' : 'NÃO achei a expressão do NOME_MDB: fica como está (sem as colunas novas)';
        } else $info['vw_unidades_admin'] = 'não existe nesta empresa';
        $info['vw_unidades_grid'] = 'refeita com as colunas novas e os âmbitos';
        if (!$simular) {
            $pdo->exec($viewGrid);
            if ($exprMdb !== null) $pdo->exec('CREATE OR REPLACE VIEW `vw_unidades_admin` AS SELECT u.*, ' . str_replace('`u`.', 'u.', $exprMdb) . ' AS `NOME_MDB` FROM `vw_unidades_grid` u');
        }

        // 3. coleta para preencher UF / CIDADE (decisão depois de ler todas as empresas)
        if ($preencher) {
            $unids = $q('SELECT * FROM `unidades`');
            $cont = $q("SELECT x.`codunidade` AS U, CONVERT(a.`DSCAMBITO` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS AMB, COUNT(*) AS N
                          FROM `legislacaoxempresa` x JOIN `$LEG`.`legislacao` l ON l.`CODLEGISLACAO` = x.`CODLEGISLACAO` JOIN `$LEG`.`ambitos` a ON a.`CODAMBITO` = l.`CODAMBITO`
                         WHERE a.`DSCAMBITO` LIKE 'Estadual - %' OR a.`DSCAMBITO` LIKE 'Municipal - %' GROUP BY x.`codunidade`, a.`DSCAMBITO`");
            $porU = []; foreach ($cont as $c) $porU[(int)$c['U']][str_starts_with((string)$c['AMB'], 'Estadual') ? 'E' : 'M'][(string)$c['AMB']] = (int)$c['N'];
            $coleta[$banco] = ['pdo' => $pdo, 'unids' => $unids, 'porU' => $porU];
        }
    } catch (Throwable $e) { $info['erro'] = $e->getMessage(); $rel['ok'] = false; }
    $rel['bancos'][$banco] = $info;
}

// 3b. decide UF / CIDADE: (1) pelas leis da unidade (mínimo M478_MIN leis no âmbito; 2º colocado < 30% do 1º);
//     (2) pelo nome da unidade, quando contém o nome de um município do catálogo; o estado vem de outra unidade (de qualquer
//     empresa) já identificada com a mesma cidade.
const M478_MIN = 10;
if ($preencher && $coleta) {
    $sem = static function (string $t): string { $t = mb_strtolower($t); return strtr($t, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ü'=>'u','ç'=>'c','–'=>'-']); };
    $ufPorNome = array_flip(M478_UF);
    $decisao = []; $cidadeUf = [];
    foreach ($coleta as $banco => $c) foreach ($c['unids'] as $un) {
        $un = array_change_key_case($un, CASE_UPPER); $cod = (int)$un['CODUNIDADE'];
        $e = $c['porU'][$cod]['E'] ?? []; $m = $c['porU'][$cod]['M'] ?? []; arsort($e); arsort($m);
        $d = ['unidade' => (string)$un['DSCUNIDADE'], 'UF_atual' => trim((string)($un['UF'] ?? '')), 'CIDADE_atual' => trim((string)($un['CIDADE'] ?? '')), 'uf' => null, 'cidade' => null, 'motivo_uf' => '', 'motivo_cidade' => ''];
        $k = array_keys($e);
        if (!$k) $d['motivo_uf'] = 'sem leis estaduais';
        elseif ($e[$k[0]] < M478_MIN) $d['motivo_uf'] = 'poucas leis estaduais (' . $e[$k[0]] . ')';
        elseif (count($k) > 1 && $e[$k[1]] >= 0.3 * $e[$k[0]]) $d['motivo_uf'] = 'duvidoso (' . $k[0] . ' ' . $e[$k[0]] . ' × ' . $k[1] . ' ' . $e[$k[1]] . ')';
        elseif ($sig = $ufPorNome[substr($k[0], strlen('Estadual - '))] ?? null) { $d['uf'] = $sig; $d['motivo_uf'] = 'pelas leis (' . $e[$k[0]] . ')'; }
        $k = array_keys($m);
        if (!$k) $d['motivo_cidade'] = 'sem leis municipais';
        elseif ($m[$k[0]] < M478_MIN) $d['motivo_cidade'] = 'poucas leis municipais (' . $m[$k[0]] . ')';
        elseif (count($k) > 1 && $m[$k[1]] >= 0.3 * $m[$k[0]]) $d['motivo_cidade'] = 'duvidosa (' . $k[0] . ' ' . $m[$k[0]] . ' × ' . $k[1] . ' ' . $m[$k[1]] . ')';
        else { $d['cidade'] = substr($k[0], strlen('Municipal - ')); $d['motivo_cidade'] = 'pelas leis (' . $m[$k[0]] . ')'; }
        $uf = $d['UF_atual'] ?: $d['uf']; $cid = $d['CIDADE_atual'] ?: $d['cidade'];
        if ($uf && $cid) $cidadeUf[$sem($cid)][$uf] = ($cidadeUf[$sem($cid)][$uf] ?? 0) + 1;
        $decisao[$banco][$cod] = $d;
    }
    $municipios = array_map(static fn($r) => substr((string)$r['N'], strlen('Municipal - ')),
        (function () use ($coleta, $LEG) { $p = reset($coleta)['pdo']; $s = $p->query("SELECT CONVERT(`DSCAMBITO` USING utf8mb4) AS N FROM `$LEG`.`ambitos` WHERE `DSCAMBITO` LIKE 'Municipal - %'"); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; })());
    usort($municipios, static fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    foreach ($decisao as $banco => &$us) foreach ($us as $cod => &$d) {
        if (($d['CIDADE_atual'] || $d['cidade']) && ($d['UF_atual'] || $d['uf'])) continue;
        $nome = ' ' . preg_replace('/[^a-z0-9]+/', ' ', $sem($d['unidade'])) . ' ';
        $achados = [];
        foreach ($municipios as $mun) { $mn = trim(preg_replace('/[^a-z0-9]+/', ' ', $sem($mun))); if ($mn !== '' && str_contains($nome, ' ' . $mn . ' ')) { $achados[] = $mun; $nome = str_replace(' ' . $mn . ' ', ' ', $nome); } }
        if (count($achados) > 1) { if (!$d['CIDADE_atual'] && !$d['cidade']) $d['motivo_cidade'] .= '; o nome cita várias cidades (' . implode(', ', $achados) . ')'; continue; }
        foreach ($achados as $mun) {
            if (!$d['CIDADE_atual'] && !$d['cidade']) { $d['cidade'] = $mun; $d['motivo_cidade'] = 'pelo nome da unidade'; }
            if (!$d['UF_atual'] && !$d['uf'] && !empty($cidadeUf[$sem($mun)])) { arsort($cidadeUf[$sem($mun)]); $d['uf'] = array_key_first($cidadeUf[$sem($mun)]); $d['motivo_uf'] = 'pela cidade ' . $mun . ' (de outra unidade)'; }
            break;
        }
    }
    unset($us, $d);
    foreach ($decisao as $banco => $us) foreach ($us as $cod => $d) {
        $dados = [];
        if (!$d['UF_atual'] && $d['uf']) $dados['UF'] = $d['uf'];
        if (!$d['CIDADE_atual'] && $d['cidade']) $dados['CIDADE'] = $d['cidade'];
        $rel['bancos'][$banco]['unidades'][$cod] = ['unidade' => $d['unidade'],
            'uf' => $d['UF_atual'] ? 'já preenchida: ' . $d['UF_atual'] : ($d['uf'] ? $d['uf'] . ' — ' . $d['motivo_uf'] : 'preencher à mão — ' . $d['motivo_uf']),
            'cidade' => $d['CIDADE_atual'] ? 'já preenchida: ' . $d['CIDADE_atual'] : ($d['cidade'] ? $d['cidade'] . ' — ' . $d['motivo_cidade'] : 'preencher à mão — ' . $d['motivo_cidade'])];
        if ($dados && !$simular) {
            try { MigracaoCrud::atualizar($coleta[$banco]['pdo'], 'unidades', ['CODUNIDADE' => $cod], $dados); }
            catch (Throwable $e) { $rel['bancos'][$banco]['unidades'][$cod]['erro'] = $e->getMessage(); $rel['ok'] = false; }
        }
    }
}

// 4. ajuda
try {
    $u = (new MenuCatalogoService($env))->universal();
    $marca = 'ajuda-478-local';
    $trecho = [
        'pt' => '<h3>Local e dados da unidade</h3><p>Informe o <b>estado (UF)</b> e a <b>cidade</b> de cada unidade: é por eles que o sistema propõe as leis estaduais e municipais nas perguntas de aplicabilidade e no levantamento. As colunas <b>Âmbito estadual</b> e <b>Âmbito municipal</b> mostram o âmbito de leis do catálogo que corresponde ao que foi digitado; se o município ficar vazio, ainda não há leis municipais dessa cidade no catálogo.</p><p>Os outros campos ajudam a definir os requisitos: <b>CNAE</b> e <b>grau de risco</b> (NR 4) definem SESMT e CIPA; o <b>número de funcionários</b> define CIPA, SESMT e a cota de pessoas com deficiência; o <b>tipo de unidade</b> e a <b>área construída</b> pesam no licenciamento ambiental e no AVCB.</p>',
        'en' => '<h3>Unit location and data</h3><p>Enter each unit\'s <b>state</b> and <b>city</b>: the system uses them to propose state and municipal laws in the applicability questions and in the survey. The <b>State scope</b> and <b>Municipal scope</b> columns show the catalog law scope that matches what was typed; an empty municipal scope means the catalog has no municipal laws for that city yet.</p><p>The other fields help define requirements: <b>CNAE</b> and <b>risk degree</b> (NR 4) set SESMT and CIPA; the <b>number of employees</b> sets CIPA, SESMT and the disability quota; the <b>unit type</b> and <b>built area</b> matter for environmental licensing and the fire department certificate (AVCB).</p>',
        'es' => '<h3>Ubicación y datos de la unidad</h3><p>Informe el <b>estado (UF)</b> y la <b>ciudad</b> de cada unidad: con ellos el sistema propone las leyes estatales y municipales en las preguntas de aplicabilidad y en el relevamiento. Las columnas <b>Ámbito estatal</b> y <b>Ámbito municipal</b> muestran el ámbito de leyes del catálogo que corresponde a lo digitado; si el municipal queda vacío, el catálogo aún no tiene leyes municipales de esa ciudad.</p><p>Los demás campos ayudan a definir los requisitos: <b>CNAE</b> y <b>grado de riesgo</b> (NR 4) definen SESMT y CIPA; el <b>número de empleados</b> define CIPA, SESMT y el cupo de personas con discapacidad; el <b>tipo de unidad</b> y el <b>área construida</b> influyen en el licenciamiento ambiental y en el AVCB.</p>',
    ];
    $chave = 'ADMINISTRACAO_UNIDADES';
    $linha = null;
    foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $chave]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $chave) === 0) { $linha = $x; break; }
    $dados = [];
    foreach (['pt', 'en', 'es'] as $lg) {
        $base = trim((string)preg_replace('/\s*<!-- ' . $marca . ' -->.*?<!-- \/' . $marca . ' -->/s', '', (string)($linha['texto_' . $lg] ?? '')));
        $dados['texto_' . $lg] = ($base !== '' ? $base . "\n" : '') . "<!-- $marca -->" . $trecho[$lg] . "<!-- /$marca -->";
        if (!$linha) $dados['titulo_' . $lg] = ['pt' => 'Unidades', 'en' => 'Units', 'es' => 'Unidades'][$lg];
    }
    $rel['ajuda'] = $linha ? 'trecho gravado na ajuda existente' : 'ajuda criada';
    if (!$simular) {
        if (!$linha) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $chave, 'ativo' => 1] + $dados);
        else {
            $k = ['transacao' => (string)$linha['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($linha[$pk]) && $linha[$pk] !== '') { $k = [$pk => $linha[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $dados);
        }
    }
} catch (Throwable $e) { $rel['ajuda'] = 'ERRO: ' . $e->getMessage(); $rel['ok'] = false; }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
