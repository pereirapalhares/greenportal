<?php
declare(strict_types=1);

/*
 * Migração 507 (14/12/2026) — acompanhamento das leis: DF (cobre Brasília) e as duas cidades sem fonte pública.
 * glegislacao_dbp.lei_monitor_fonte:
 *   DODF → LEITOR = SINJ_DF (SINJ-DF, Sistema Integrado de Normas Jurídicas do DF: leis, leis complementares, decretos e emendas à
 *          Lei Orgânica; âmbito "Estadual - Distrito Federal", o mesmo das unidades de Brasília). Não ativa.
 *   DOM_EMBU (Embu das Artes) e DOM_SBO (Santa Bárbara d'Oeste) — NOVAS, inativas, LEITOR = MANUAL_AVISO.
 *          Decisão de 14/12: as duas cidades só têm a legislação no leismunicipais.com.br (Leis Ltda), cujos termos de uso proíbem
 *          robôs (item 8.5.1) e acesso que não seja pelo site sem autorização escrita (item 2.3). Por isso: aviso "SEGUIR Município"
 *          da assinatura (e-mail ao responsável, que cadastra a norma na tela Acompanhamento das leis) e pedido de licença em paralelo.
 * Confere os âmbitos "Municipal - Embu das Artes" e "Municipal - Santa Bárbara d'Oeste" e cria o que faltar.
 * Pode rodar de novo (só muda o que falta).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-507-df-embu-sbo.php [--simular] > C:\Temp\m507.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '507', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'fontes' => [], 'ambitos' => []];
$tem = static fn(array $cols, string $c): bool => in_array(strtolower($c), array_map('strtolower', $cols), true);
$semAcento = static fn(string $s): string => mb_strtolower(trim(strtr($s, ['â' => 'a', 'ã' => 'a', 'á' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c', '’' => "'"])));
$manual = 'Sem fonte pública: a legislação da cidade só está no leismunicipais.com.br (Leis Ltda), cujos termos de uso proíbem leitura automática '
    . 'sem autorização escrita. Acompanhamento pelo aviso "SEGUIR Município" da assinatura (e-mail ao responsável, que cadastra a norma nova '
    . 'na tela Acompanhamento das leis). Pedido de licença de dados em andamento (14/12/2026). Não ativar: não há leitor automático.';
$NOVAS = [
    ['CODIGO' => 'DOM_EMBU', 'NOME' => 'Legislação municipal de Embu das Artes', 'ORGAO' => 'Câmara Municipal da Estância Turística de Embu das Artes', 'AMBITO' => 'Municipal - Embu das Artes',
     'UF' => 'SP', 'URL_SITE' => 'https://leismunicipais.com.br/camara/sp/embu-das-artes', 'REQUER_CADASTRO' => 1, 'TIPO_ACESSO' => 'PAGINA', 'LEITOR' => 'MANUAL_AVISO', 'ATIVA' => 0, 'OBSERVACAO' => $manual],
    ['CODIGO' => 'DOM_SBO', 'NOME' => "Legislação municipal de Santa Bárbara d'Oeste", 'ORGAO' => "Prefeitura e Câmara Municipal de Santa Bárbara d'Oeste", 'AMBITO' => "Municipal - Santa Bárbara d'Oeste",
     'UF' => 'SP', 'URL_SITE' => 'https://leismunicipais.com.br', 'REQUER_CADASTRO' => 1, 'TIPO_ACESSO' => 'PAGINA', 'LEITOR' => 'MANUAL_AVISO', 'ATIVA' => 0, 'OBSERVACAO' => $manual],
];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_fonte')) throw new RuntimeException('lei_monitor_fonte não existe (migração 481).');
    $cols = MigracaoCrud::colunas($leg, 'lei_monitor_fonte');
    $fonte = static function (string $cod) use ($leg): ?array {
        foreach (MigracaoCrud::selecionar($leg, 'lei_monitor_fonte', ['CODIGO' => $cod]) as $x) { $x = array_change_key_case($x, CASE_UPPER); if ((string)$x['CODIGO'] === $cod) return $x; }
        return null;
    };

    // âmbitos municipais das duas cidades
    $ambs = [];
    foreach (MigracaoCrud::selecionar($leg, 'ambitos') as $a) { $a = array_change_key_case($a, CASE_UPPER); $ambs[$semAcento((string)$a['DSCAMBITO'])] = $a; }
    $colsAmb = MigracaoCrud::colunas($leg, 'ambitos');
    foreach ($NOVAS as $n) {
        $k = $semAcento($n['AMBITO']);
        // o catálogo pode ter "Santa Barbara d Oeste" ou "Santa Bárbara D'Oeste": compara sem acento, sem apóstrofo e sem espaços
        $k2 = preg_replace("/[^a-z0-9]/", '', $k);
        $achou = null; foreach ($ambs as $ka => $a) if (preg_replace("/[^a-z0-9]/", '', $ka) === $k2) $achou = $a;
        if ($achou) { $rel['ambitos'][$n['AMBITO']] = 'já existe: ' . $achou['DSCAMBITO'] . ' (CODAMBITO ' . (int)$achou['CODAMBITO'] . ')'; continue; }
        $d = ['DSCAMBITO' => $n['AMBITO']]; foreach (['ATIVO' => 1, 'ATIVA' => 1] as $c => $v) if ($tem($colsAmb, $c)) $d[$c] = $v;
        $rel['ambitos'][$n['AMBITO']] = $simular ? 'será criado' : 'criado';
        if (!$simular) MigracaoCrud::inserir($leg, 'ambitos', $d);
    }

    // DODF → SINJ_DF
    $f = $fonte('DODF');
    if (!$f) { $rel['fontes']['DODF'] = 'ERRO: fonte não cadastrada (migração 481)'; $rel['ok'] = false; }
    else {
        $d = ['LEITOR' => 'SINJ_DF'];
        if ($tem($cols, 'TIPO_ACESSO')) $d['TIPO_ACESSO'] = 'API';
        if ($tem($cols, 'DIAS_LEITURA') && (int)($f['DIAS_LEITURA'] ?? 0) < 1) $d['DIAS_LEITURA'] = 7;
        if ($tem($cols, 'OBSERVACAO')) {
            $obs = trim(str_replace(['Leitor automático a desenvolver. ', 'Leitor automático a desenvolver.'], '', (string)($f['OBSERVACAO'] ?? '')));
            if (!str_contains($obs, 'Leitor SINJ-DF')) $obs = trim('Leitor SINJ-DF (14/12/2026): leis, leis complementares, decretos e emendas à Lei Orgânica pela busca do Sistema Integrado de Normas Jurídicas do DF (sinj.df.gov.br); cobre Brasília. ' . $obs);
            $d['OBSERVACAO'] = mb_substr($obs, 0, 1000);
        }
        $mud = array_filter($d, static fn($v, $k) => (string)($f[$k] ?? '') !== (string)$v, ARRAY_FILTER_USE_BOTH);
        $rel['fontes']['DODF'] = ['ativa' => (int)$f['ATIVA'], 'ambito' => (string)($f['AMBITO'] ?? ''), 'leitor_atual' => (string)($f['LEITOR'] ?? ''), 'muda' => array_keys($mud) ?: 'nada (já aplicada)'];
        if (!$simular && $mud) MigracaoCrud::atualizar($leg, 'lei_monitor_fonte', ['CODFONTE' => (int)$f['CODFONTE']], $mud);
    }

    // Embu e Santa Bárbara: fontes de acompanhamento manual
    foreach ($NOVAS as $n) {
        if ($fonte($n['CODIGO'])) { $rel['fontes'][$n['CODIGO']] = 'já existe (mantida)'; continue; }
        $d = array_filter($n, static fn($k) => $tem($cols, $k), ARRAY_FILTER_USE_KEY);
        foreach (['ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => 'migração 507'] as $c => $v) if ($tem($cols, $c)) $d[$c] = $v;
        $rel['fontes'][$n['CODIGO']] = ($simular ? 'será incluída (inativa, acompanhamento manual): ' : 'incluída (inativa, acompanhamento manual): ') . $n['NOME'];
        if (!$simular) MigracaoCrud::inserir($leg, 'lei_monitor_fonte', $d);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage() . ' @' . $e->getLine(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
