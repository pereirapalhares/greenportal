<?php
declare(strict_types=1);

/*
 * Migração 500 (13/12/2026) — Acompanhamento das leis: descarte em lote das normas da Argentina (fonte AR_INFOLEG) que entraram
 * na fila antes do filtro de 13/12 e são de órgãos do Poder Judicial (Consejo de la Magistratura, Poder Judicial, Corte Suprema,
 * Ministerio Público Fiscal, Defensoría General). Decisão do usuário de 13/12.
 * Só PENDENTES; vira DESCARTADO, como o botão Descartar da tela (pode ser reaberto pela tela). Usuário da decisão = admin (1).
 * É exclusão lógica em lote: rodar --simular primeiro e mandar o resultado.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-500-descartar-ar-judiciario.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$TERMOS = ['CONSEJO DE LA MAGISTRATURA', 'PODER JUDICIAL', 'CORTE SUPREMA DE JUSTICIA', 'MINISTERIO PUBLICO FISCAL', 'DEFENSORIA GENERAL'];
$norm = static function (string $s): string { $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s); return strtoupper(preg_replace('/\s+/', ' ', (string)($t !== false ? $t : $s))); };
$env = GreenPortalDatabase::env();
$leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
$leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$rel = ['ok' => true, 'migracao' => '500', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'termos' => $TERMOS];
try {
    $lista = array_values(array_filter(array_map(static fn($x) => array_change_key_case($x, CASE_UPPER), MigracaoCrud::selecionar($leg, 'lei_monitor_achado', ['FONTE' => 'AR_INFOLEG', 'SITUACAO' => 'PENDENTE'])),
        static fn($x) => strtoupper((string)$x['FONTE']) === 'AR_INFOLEG' && (string)$x['SITUACAO'] === 'PENDENTE'));
    $rel['pendentes_ar'] = count($lista);
    $alvo = []; $porOrgao = [];
    foreach ($lista as $x) {
        $o = $norm((string)$x['ORGAO']);
        foreach ($TERMOS as $t) if (str_contains($o, $t)) { $alvo[] = $x; $porOrgao[(string)$x['ORGAO']] = ($porOrgao[(string)$x['ORGAO']] ?? 0) + 1; break; }
    }
    arsort($porOrgao);
    $rel['a_descartar'] = count($alvo);
    $rel['por_orgao'] = $porOrgao;
    $rel['exemplos'] = array_map(static fn($x) => $x['CODACHADO'] . ' · ' . $x['ATO'] . ' · ' . mb_substr((string)$x['ORGAO'], 0, 60), array_slice($alvo, 0, 10));
    if (!$simular) {
        $s = $leg->prepare('CALL sp_crud_update(?, ?, ?)'); $n = 0;
        $dados = json_encode(['SITUACAO' => 'DESCARTADO', 'USUARIO_DECISAO' => 'admin (lote 13/12/2026)', 'CODUSUARIO_DECISAO' => 1, 'DECIDIDO_EM' => date('Y-m-d H:i:s'),
            'OBSERVACAO' => 'Descarte em lote: órgão do Poder Judicial (filtro da Argentina de 13/12/2026, migração 500).'], JSON_UNESCAPED_UNICODE);
        foreach ($alvo as $x) { $s->execute(['lei_monitor_achado', json_encode(['CODACHADO' => (int)$x['CODACHADO']]), $dados]); while ($s->nextRowset()) {} $s->closeCursor(); $n++; }
        $rel['descartados'] = $n;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
