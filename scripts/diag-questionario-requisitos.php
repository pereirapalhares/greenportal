<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (15/12/2026): revisão do processo Questionário de aplicabilidade → requisitos legais (pedido do usuário:
 * "avaliar se o processo está certo ou tem erros"). Em cada banco de empresa que tem o questionário ou o levantamento:
 *   1. Leis REVOGADAS inativadas ou trocadas pelo Levantamento (regra de 10/12: leis revogadas são mantidas) — aplicadas e pendentes;
 *   2. Propostas INCLUIR/TROCAR repetidas depois de RECUSADAS num levantamento anterior (mesma unidade e lei);
 *   3. Respostas das perguntas-chave por origem (USUARIO, IA, PLANILHA) e unidades que responderam pelo Questionário sem nenhum
 *      levantamento (as respostas não geram atualização: só "Leis sugeridas");
 *   4. Leis incluídas pelo Questionário (ml_aplicab_lei INCLUIDA) que também estão nos Requisitos inativados da mesma unidade
 *      (incluir pelo Questionário cria vínculo novo em vez de reativar);
 *   5. Unidades sem requisitos (o Questionário só usa Federal) e unidades com o estado/cidade no cadastro que ficam fora dos âmbitos
 *      automáticos do Questionário;
 *   6. Leis do Questionário recusadas (ml_aplicab_lei RECUSADA) — não voltam mais.
 * Nada é gravado.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-questionario-requisitos.php [--banco=gmodelo_dbp,gatlas_dbp] > C:\Temp\diagq.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
set_time_limit(0);
$t0 = microtime(true);
$filtro = [];
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $filtro = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'somente_leitura' => true, 'bancos' => []];
$q = static function (PDO $p, string $sql, array $par = []): array { $s = $p->prepare($sql); $s->execute($par); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
try {
    $is = GreenPortalDatabase::connect($env, 'information_schema', 'GPT'); $is->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $legDb = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
    $leg = GreenPortalDatabase::connect($env, $legDb, 'GLEGISLACAO'); $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // situação das leis do catálogo
    $rev = []; $cod = [];
    foreach ($q($leg, 'SELECT CODLEGISLACAO, CODIGO, SITUACAO_DA_LEI FROM legislacao') as $l) {
        $l = array_change_key_case($l, CASE_UPPER); $c = (int)$l['CODLEGISLACAO'];
        $cod[$c] = (string)$l['CODIGO']; if (stripos((string)$l['SITUACAO_DA_LEI'], 'revogad') !== false) $rev[$c] = true;
    }
    $rel['catalogo'] = ['leis' => count($cod), 'revogadas' => count($rev)];
    $bancos = array_map(static fn($r) => (string)array_values($r)[0], $q($is, "SELECT DISTINCT TABLE_SCHEMA FROM TABLES WHERE TABLE_NAME IN ('ml_levant_proposta','ml_aplicab_resposta_chave') AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1"));
    foreach ($bancos as $b) {
        if ($filtro && !in_array(strtolower($b), $filtro, true)) continue;
        $r = [];
        try {
            $p = GreenPortalDatabase::connect($env, $b, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $tem = array_flip(array_map(static fn($x) => strtolower((string)array_values($x)[0]), $q($is, 'SELECT TABLE_NAME FROM TABLES WHERE TABLE_SCHEMA = ?', [$b])));
            $uns = [];
            foreach ($q($p, 'SELECT * FROM vw_unidades_grid') as $u) { $u = array_change_key_case($u, CASE_UPPER); $uns[(int)$u['CODUNIDADE']] = ['nome' => (string)($u['DSCUNIDADE'] ?? ''), 'est' => (int)($u['CODAMBITO_ESTADUAL'] ?? 0), 'mun' => (int)($u['CODAMBITO_MUNICIPAL'] ?? 0), 'legal' => strtoupper(trim((string)($u['USADO_EM_MANUTENCAO_LEGAL'] ?? ''))) === 'SIM']; }
            $nomeU = static fn(int $c): string => $uns[$c]['nome'] ?? ('#' . $c);
            // requisitos ativos por unidade e âmbitos das leis
            $req = []; $ambLeis = [];
            foreach ($q($p, 'SELECT CODUNIDADE, CODLEGISLACAO, CODAMBITO FROM vw_modulolegal_requisitos_grid') as $x) { $x = array_change_key_case($x, CASE_UPPER); $req[(int)$x['CODUNIDADE']][(int)$x['CODLEGISLACAO']] = true; $ambLeis[(int)$x['CODUNIDADE']][(int)($x['CODAMBITO'] ?? 0)] = true; }
            $inat = [];
            if (isset($tem['vw_requisitos_inativados_grid'])) foreach ($q($p, 'SELECT CODUNIDADE, CODLEGISLACAO FROM vw_requisitos_inativados_grid') as $x) { $x = array_change_key_case($x, CASE_UPPER); $inat[(int)$x['CODUNIDADE']][(int)$x['CODLEGISLACAO']] = true; }
            // 1 e 2: levantamento
            if (isset($tem['ml_levant_proposta'])) {
                $props = array_map(static fn($x) => array_change_key_case($x, CASE_UPPER), $q($p, 'SELECT CODLEVANTPROP, CODLEVANT, CODUNIDADE, ACAO, CODLEGISLACAO, SUBSTITUI, DECISAO, NORMA FROM ml_levant_proposta ORDER BY CODLEVANT, CODLEVANTPROP'));
                $revAfet = ['APLICADA' => 0, 'PENDENTE' => 0, 'RECUSADA' => 0]; $amRev = [];
                $recus = []; $repet = 0; $amRep = []; $porLev = [];
                foreach ($props as $x) {
                    $alvo = (string)$x['ACAO'] === 'INATIVAR' ? (int)$x['CODLEGISLACAO'] : ((string)$x['ACAO'] === 'TROCAR' ? (int)$x['SUBSTITUI'] : 0);
                    $porLev[(int)$x['CODLEVANT']][(string)$x['ACAO'] . '/' . (string)$x['DECISAO']] = ($porLev[(int)$x['CODLEVANT']][(string)$x['ACAO'] . '/' . (string)$x['DECISAO']] ?? 0) + 1;
                    if ($alvo && isset($rev[$alvo]) && isset($revAfet[(string)$x['DECISAO']])) {
                        $revAfet[(string)$x['DECISAO']]++;
                        if (count($amRev) < 15) $amRev[] = 'lev ' . $x['CODLEVANT'] . ' · ' . $nomeU((int)$x['CODUNIDADE']) . ' · ' . $x['ACAO'] . ' ' . ($cod[$alvo] ?? $alvo) . ' (revogada) · ' . $x['DECISAO'];
                    }
                    $k = (int)$x['CODUNIDADE'] . ':' . (int)$x['CODLEGISLACAO'];
                    if (in_array((string)$x['ACAO'], ['INCLUIR', 'TROCAR'], true)) {
                        if (isset($recus[$k]) && $recus[$k] < (int)$x['CODLEVANT']) { $repet++; if (count($amRep) < 10) $amRep[] = 'lev ' . $x['CODLEVANT'] . ' · ' . $nomeU((int)$x['CODUNIDADE']) . ' · ' . ($cod[(int)$x['CODLEGISLACAO']] ?? $x['CODLEGISLACAO']) . ' recusada no lev ' . $recus[$k] . ' · agora ' . $x['DECISAO']; }
                        if ((string)$x['DECISAO'] === 'RECUSADA') $recus[$k] ??= (int)$x['CODLEVANT'];
                    }
                }
                $levs = [];
                if (isset($tem['ml_levant'])) foreach ($q($p, 'SELECT * FROM ml_levant ORDER BY CODLEVANT') as $l) { $l = array_change_key_case($l, CASE_UPPER); $levs[(int)$l['CODLEVANT']] = ['origem' => (string)($l['ORIGEM'] ?? 'PLANILHA'), 'situacao' => (string)($l['SITUACAO'] ?? ''), 'propostas' => $porLev[(int)$l['CODLEVANT']] ?? []]; }
                $r['levantamentos'] = $levs;
                $r['revogadas_inativadas_ou_trocadas'] = $revAfet + ['amostra' => $amRev];
                $r['reproposta_depois_de_recusada'] = ['qtd' => $repet, 'amostra' => $amRep];
            }
            // 3: respostas
            $levUn = [];
            if (isset($tem['ml_levant_unidade'])) foreach ($q($p, 'SELECT DISTINCT CODUNIDADE FROM ml_levant_unidade') as $x) $levUn[(int)array_values($x)[0]] = true;
            if (isset($tem['ml_aplicab_resposta_chave'])) {
                $orig = []; $unResp = [];
                foreach ($q($p, 'SELECT CODUNIDADE, ORIGEM, RESPOSTA FROM ml_aplicab_resposta_chave') as $x) { $x = array_change_key_case($x, CASE_UPPER); $orig[(string)$x['ORIGEM']] = ($orig[(string)$x['ORIGEM']] ?? 0) + 1; if ((string)$x['ORIGEM'] !== 'PLANILHA') $unResp[(int)$x['CODUNIDADE']] = true; }
                $semLev = array_values(array_map($nomeU, array_keys(array_diff_key($unResp, $levUn))));
                $r['respostas_chave'] = ['por_origem' => $orig, 'unidades_que_responderam_na_tela' => count($unResp), 'sem_levantamento' => $semLev];
            }
            // 4 e 6: decisões do Questionário
            if (isset($tem['ml_aplicab_lei'])) {
                $dup = []; $dec = [];
                foreach ($q($p, 'SELECT CODUNIDADE, CODLEGISLACAO, DECISAO FROM ml_aplicab_lei') as $x) { $x = array_change_key_case($x, CASE_UPPER); $dec[(string)$x['DECISAO']] = ($dec[(string)$x['DECISAO']] ?? 0) + 1;
                    if ((string)$x['DECISAO'] === 'INCLUIDA' && isset($inat[(int)$x['CODUNIDADE']][(int)$x['CODLEGISLACAO']])) $dup[] = $nomeU((int)$x['CODUNIDADE']) . ' · ' . ($cod[(int)$x['CODLEGISLACAO']] ?? $x['CODLEGISLACAO']) . (isset($req[(int)$x['CODUNIDADE']][(int)$x['CODLEGISLACAO']]) ? ' (ativa e inativada ao mesmo tempo)' : ''); }
                $r['questionario_decisoes'] = $dec;
                $r['incluida_e_tambem_inativada'] = ['qtd' => count($dup), 'amostra' => array_slice($dup, 0, 10)];
            }
            // 5: âmbitos automáticos do Questionário × local da unidade
            $sem = []; $fora = [];
            foreach ($uns as $c => $u) {
                if (!$u['legal'] && array_filter($uns, static fn($x) => $x['legal'])) continue;
                if (empty($req[$c])) $sem[] = $u['nome'];
                $auto = $ambLeis[$c] ?? [];
                $falta = array_filter([$u['est'], $u['mun']], static fn($a) => $a > 0 && !isset($auto[$a]));
                if ($falta) $fora[] = $u['nome'] . ' (falta: ' . implode(', ', array_map(static fn($a) => $a === $u['est'] ? 'estado' : 'cidade', $falta)) . ')';
            }
            $r['unidades'] = ['total' => count($uns), 'sem_requisitos' => $sem, 'local_fora_dos_ambitos_automaticos' => $fora];
            $r['requisitos_ativos'] = array_sum(array_map('count', $req));
            $r['requisitos_inativados'] = array_sum(array_map('count', $inat));
            $r['requisitos_revogados_ativos'] = array_sum(array_map(static fn($ls) => count(array_intersect_key($ls, $rev)), $req));
        } catch (Throwable $e) { $r['erro'] = $e->getMessage(); }
        $rel['bancos'][$b] = $r;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
$rel['segundos'] = round(microtime(true) - $t0, 1);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
