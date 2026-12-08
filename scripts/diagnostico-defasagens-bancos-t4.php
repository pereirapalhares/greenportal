<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (08/12/2026, Tarefa 4 do relatório de alinhamento dos bancos).
 * Compara cada view, procedure, função e gatilho de cada banco de empresa com o gmodelo_dbp (referência), sem o nome do
 * banco e sem diferenças de espaço. Para cada diferença: tipo (difere / só no banco / falta no banco), tamanho e nº de
 * partes UNION (ajuda a ver quem está "à frente"), e os arquivos de migração/script que citam o objeto (o último é o
 * candidato mais provável). Nada é gravado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-defasagens-bancos-t4.php [--banco=gcrown_dbp] [--com-faltas]
 *   --com-faltas inclui os objetos que existem só na MODELO ou só no banco (por padrão: só os que existem nos dois e diferem).
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

const T4_MODELO = 'gmodelo_dbp';
const T4_ESPERADAS = ['VIEW vw_unidades_admin', 'VIEW vw_migracao_orfaos_integridade', 'PROCEDURE sp_migracao_orfao_decidir',
    'PROCEDURE sp_migracao_orfaos_deduplicar', 'TRIGGER trg_fo_tipotreinamentos_antes_excluir'];

$args = $argv ?? [];
$soBanco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = substr($a, 8);
$comFaltas = in_array('--com-faltas', $args, true);
$raiz = dirname(__DIR__);
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');

$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$geral->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE '%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY TABLE_SCHEMA")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && !str_ends_with((string)$b, '_seguranca_dbp')
    && preg_match('/^g[a-z0-9_]+_dbp$/', (string)$b)));

$objetos = static function (string $banco) use ($geral): array {
    $o = [];
    $st = $geral->prepare("SELECT CONCAT('VIEW ', TABLE_NAME), VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?");
    $st->execute([$banco]); foreach ($st->fetchAll(PDO::FETCH_NUM) as [$k, $d]) $o[$k] = (string)$d;
    $st = $geral->prepare("SELECT CONCAT(ROUTINE_TYPE, ' ', ROUTINE_NAME), ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?");
    $st->execute([$banco]); foreach ($st->fetchAll(PDO::FETCH_NUM) as [$k, $d]) $o[$k] = (string)$d;
    $st = $geral->prepare("SELECT CONCAT('TRIGGER ', TRIGGER_NAME), ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?");
    $st->execute([$banco]); foreach ($st->fetchAll(PDO::FETCH_NUM) as [$k, $d]) $o[$k] = (string)$d;
    return $o;
};
$normal = static fn(string $def, string $banco): string => strtolower((string)preg_replace('/\s+/', ' ', str_ireplace('`' . $banco . '`.', '', $def)));
$partes = static fn(string $def): int => substr_count(strtolower($def), ' union ') + 1;

// arquivos de migração/script que citam cada nome (cache)
$arquivos = [];
foreach (array_merge(glob($raiz . '/database/*.{sql,php}', GLOB_BRACE) ?: [], glob($raiz . '/scripts/aplicar-*.php') ?: [], glob($raiz . '/scripts/fase*.php') ?: []) as $f)
    $arquivos[basename($f)] = (string)@file_get_contents($f);
uksort($arquivos, 'strnatcasecmp');
$ondeCriado = static function (string $nome) use (&$arquivos): array {
    static $cache = [];
    if (isset($cache[$nome])) return $cache[$nome];
    $r = [];
    foreach ($arquivos as $arq => $txt) if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($nome, '/') . '(?![A-Za-z0-9_])/i', $txt)) $r[] = $arq;
    return $cache[$nome] = $r;
};

$modelo = $objetos(T4_MODELO);
$relatorio = ['ok' => true, 'modo' => 'SO_LEITURA', 'referencia' => T4_MODELO, 'objetos_modelo' => count($modelo), 'bancos' => [], 'resumo_por_objeto' => []];
foreach ($bancos as $banco) {
    if ($banco === T4_MODELO || ($soBanco !== null && $banco !== $soBanco)) continue;
    $obj = $objetos($banco);
    $info = ['objetos' => count($obj), 'difere' => [], 'falta_no_banco' => [], 'so_no_banco' => []];
    foreach ($modelo as $k => $defM) {
        if (in_array($k, T4_ESPERADAS, true)) continue;
        if (!isset($obj[$k])) { if ($comFaltas) $info['falta_no_banco'][] = $k; continue; }
        if ($normal($obj[$k], $banco) === $normal($defM, T4_MODELO)) continue;
        [$tipo, $nome] = explode(' ', $k, 2);
        $tamB = strlen($normal($obj[$k], $banco)); $tamM = strlen($normal($defM, T4_MODELO));
        $pB = $partes($obj[$k]); $pM = $partes($defM);
        $info['difere'][$k] = [
            'tamanho_banco_x_modelo' => [$tamB, $tamM],
            'partes_union_banco_x_modelo' => [$pB, $pM],
            'cita_outro_banco' => (bool)preg_match('/`g[a-z0-9_]+_dbp`\./i', str_ireplace(['`' . $banco . '`.', '`guniversal_dbp`.', '`glegislacao_dbp`.'], '', $obj[$k])),
            'migracoes' => array_slice($ondeCriado($nome), -4),
            'primeira_diferenca' => (static function (string $x, string $y): array {
                $n = min(strlen($x), strlen($y)); $i = 0;
                while ($i < $n && $x[$i] === $y[$i]) $i++;
                $ini = max(0, $i - 60);
                return ['posicao' => $i, 'banco' => mb_strcut($x, $ini, 220), 'modelo' => mb_strcut($y, $ini, 220)];
            })($normal($obj[$k], $banco), $normal($defM, T4_MODELO)),
        ];
        $relatorio['resumo_por_objeto'][$k][] = $banco;
    }
    if ($comFaltas) foreach ($obj as $k => $d) if (!isset($modelo[$k]) && !in_array($k, T4_ESPERADAS, true)) $info['so_no_banco'][] = $k;
    $info['total_difere'] = count($info['difere']);
    $relatorio['bancos'][$banco] = array_filter($info, static fn($x) => $x !== []);
}
ksort($relatorio['resumo_por_objeto']);
echo json_encode($relatorio, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
