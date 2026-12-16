<?php
declare(strict_types=1);

/*
 * 16/12/2026 — Acompanhamento das leis: achados PENDENTES marcados como "Revogação" que na verdade revogam só dispositivos da lei
 * (ex.: Lei 15.587/2026, art. 2º "Revogam-se o inciso III do § 1º e o § 2º do art. 29 e o art. 31 da Lei nº 9.605" — a Lei de Crimes
 * Ambientais continua em vigor). Confirmados como estão, marcariam a lei como REVOGADA. Passam a "Alteração" (revogação parcial),
 * a mesma regra que o detector (classes/LeiMonitor.php, RE_REVOGACAO_PARCIAL) usa a partir de agora.
 * Só mexe no TIPO de achados PENDENTES; nada no catálogo. Uso: php scripts\corrigir-revogacoes-parciais.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/LeiMonitor.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'revogacoes_pendentes' => 0, 'parciais' => [], 'mantidas' => []];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach (MigracaoCrud::selecionar($leg, 'vw_lei_monitor_achado', ['TIPO' => 'REVOGACAO']) as $a) {
        $a = array_change_key_case($a, CASE_UPPER);
        if ((string)$a['TIPO'] !== 'REVOGACAO' || (string)$a['SITUACAO'] !== 'PENDENTE') continue;
        $rel['revogacoes_pendentes']++;
        $t = LeiMonitorTexto::semAcento((string)$a['TRECHO']);
        $lei = (string)$a['LEI_CITADA'];
        // número da lei do achado (ex.: "Lei 9.605/1998" → 9.605 / 9605)
        // (16/12 lg824: "04/2017" → 4; "Portaria ... nº 4" também conta)
        $num = preg_match('/(\d{1,3}(?:\.\d{3})+|\d{1,6})\s*\/\s*\d{2,4}/u', $lei, $m) ? $m[1] : (preg_match('/(\d{1,3}(?:\.\d{3})+|\d{2,6})/u', $lei, $m) ? $m[1] : '');
        $num = ltrim($num, '0');
        $parcial = 0; $total = 0;
        if ($num !== '') {
            $alvo = '/(?:lei|decreto|resolucao|portaria|instrucao normativa|deliberacao|lei complementar|medida provisoria)[^0-9]{0,45}0*(?:' . preg_quote($num, '/') . '|' . preg_quote(str_replace('.', '', $num), '/') . ')\b/u';
            if (preg_match_all($alvo, $t, $mm, PREG_OFFSET_CAPTURE)) foreach ($mm[0] as [, $off]) {
                $pre = mb_substr(substr($t, 0, $off), -220);
                if (preg_match(LeiMonitorDetector::RE_REVOGACAO_PARCIAL, $pre)) $parcial++; else $total++;
            }
        }
        $item = ['codachado' => (int)$a['CODACHADO'], 'lei' => $lei, 'ato' => (string)$a['ATO'], 'trecho' => mb_substr((string)$a['TRECHO'], 0, 260)];
        if ($parcial > 0 && $total === 0) {
            $rel['parciais'][] = $item;
            if (!$simular) MigracaoCrud::atualizar($leg, 'lei_monitor_achado', ['CODACHADO' => (int)$a['CODACHADO']], ['TIPO' => 'ALTERACAO']);
        } else $rel['mantidas'][] = $item + ['citacoes_parciais' => $parcial, 'citacoes_inteiras' => $total];
    }
    $rel['resumo'] = count($rel['parciais']) . ' revogação(ões) parcial(is) ' . ($simular ? 'passariam' : 'passaram') . ' para Alteração; ' . count($rel['mantidas']) . ' continuam como Revogação.';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
