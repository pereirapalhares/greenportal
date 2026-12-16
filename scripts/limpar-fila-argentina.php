<?php
declare(strict_types=1);

/*
 * Limpeza da fila de "norma nova" da Argentina (15/12/2026, pedido do usuário). Só a faixa MÉDIA (a ALTA — Dec. 351/79, Ley 24.557,
 * Ley 24.051... — fica toda para revisão). Descarta (SITUACAO DESCARTADO, motivo na OBSERVACAO, pode ser reaberto na tela) as médias
 * que caem numa destas regras, tiradas do diagnóstico diag-fila-argentina.php:
 *   R1 fauna: os únicos termos fortes são de fauna silvestre (comércio/exportação de espécies, caça) — não criam dever para a empresa;
 *   R2 seguradoras: só "RIESGOS DEL TRABAJO" e a ementa trata do regime das ART (afiliação, alíquotas, fundos, autoseguro, prestações,
 *      comissões médicas), sem dever do empregador nem prevenção;
 *   R3 administrativo: taxas e prazos de pagamento, isenções, orçamento, contratos, licitações, estrutura e pessoal de órgãos;
 *   R4 acordo bilateral: aprova acordo entre a Argentina e um país (os convênios multilaterais — OIT, Basileia, Montreal — ficam);
 *   R5 combustível comercial: só GLP/bocas de expendio e a ementa trata de preço, abastecimento, subsídio, cupo, informação comercial.
 * 15/12 (2ª versão, depois da 1ª simulação): R2 poupa também obrigações e avisos do empregador, notificação de accidentes, ruído, aviso de obra,
 *   relevamento de riscos, infrações e planos de melhoria (11 normas que a 1ª versão descartava).
 * --simular mostra tudo (contagem e lista completa por regra) sem gravar. Aplicar confere depois que só os da lista mudaram.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\limpar-fila-argentina.php --simular > C:\Temp\limpaar_s.json
 *      E:\wamp\bin\php\php8.4.15\php.exe scripts\limpar-fila-argentina.php > C:\Temp\limpaar.json
 */

require_once dirname(__DIR__) . '/classes/LeiMonitorEstadual.php';
ini_set('memory_limit', '1024M');
date_default_timezone_set('America/Sao_Paulo');

$simular = in_array('--simular', $argv, true);
$out = ['ok' => true, 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'quando' => date('Y-m-d H:i:s')];
$norm = static fn(string $s): string => mb_strtoupper(LeiMonitorTexto::semAcento($s));
$FAUNA = ['CONSERVACION DE LA FAUNA', 'FAUNA SILVESTRE', 'ESPECIES AMENAZADAS'];
$COMB = ['GAS LICUADO DE PETROLEO', 'BOCAS DE EXPENDIO'];
$REGRAS = [
    'R1' => 'fauna silvestre (comércio, exportação ou caça de espécies) — não cria dever para a empresa',
    'R2' => 'regime das seguradoras de riscos do trabalho (ART), sem dever do empregador',
    'R3' => 'ato administrativo (taxa, prazo de pagamento, isenção, orçamento, contrato, licitação, estrutura ou pessoal de órgão)',
    'R4' => 'acordo bilateral entre a Argentina e outro país',
    'R5' => 'comercialização de combustível (preço, abastecimento, subsídio, cupo, informação comercial)',
];
try {
    $env = GreenPortalDatabase::env();
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $ler = static function () use ($leg): array {
        $lst = []; $leg->exec('SET SESSION group_concat_max_len = 16777216');
        for ($off = 0; ; $off += 500) {
            $s = $leg->prepare('CALL sp_crud_select(?, ?, NULL, 500, ?)'); $s->execute(['lei_monitor_achado', json_encode(['TIPO' => 'NOVA_NORMA']), $off]);
            $n = 0; while ($a = $s->fetch(PDO::FETCH_ASSOC)) { $n++; $a = array_change_key_case($a, CASE_UPPER); if ((string)($a['TIPO'] ?? '') === 'NOVA_NORMA') $lst[(int)$a['CODACHADO']] = $a; }
            $s->closeCursor(); $s = null; if ($n < 500) break;
        }
        return $lst;
    };
    $antes = $ler();
    $alvo = []; $R = ['medias_argentinas' => 0, 'altas_mantidas' => 0, 'descartar' => 0, 'continuam_medias' => 0, 'por_regra' => [], 'lista' => []];
    foreach ($antes as $id => $a) {
        if ((string)($a['SITUACAO'] ?? '') !== 'PENDENTE' || !str_starts_with((string)($a['FONTE'] ?? ''), 'AR_')) continue;
        if ((string)($a['CONFIANCA'] ?? '') !== 'MEDIA') { $R['altas_mantidas']++; continue; }
        $R['medias_argentinas']++;
        $tr = (string)($a['TRECHO'] ?? '');
        $termos = preg_match('/termos: ([^·]*)/u', $tr, $m) ? array_values(array_filter(array_map('trim', explode(',', $m[1])))) : [];
        $e = $norm((string)($a['EMENTA'] ?? ''));
        $regra = null;
        if ($termos && !array_diff($termos, $FAUNA)) $regra = 'R1';
        elseif ($termos === ['RIESGOS DEL TRABAJO'] && preg_match('/ASEGURADORA|AFILIACION|ALICUOTA|FONDO DE (GARANTIA|RESERVA)|AUTOSEGURO|PRESTACIONES DINERARIAS|COMISION(ES)? MEDICA|SOLVENCIA|CUOTA|TARIFA/u', $e)
            && !preg_match('/EMPLEADOR(ES)? (DEBER|RESPONSABLES|NO ASEGURADOS)|OBLIGACION|PREVENCION|HIGIENE|SEGURIDAD EN EL TRABAJO|RIESGOS? (QUIMIC|FISIC|BIOLOG)|EXPOSICION|CAPACITACION|NOTIFICACION DE ACCIDENTES|ACCIDENTES (MORTALES|DE TRABAJO)|RUIDO|AVISOS? DE OBRA|ESTABLECIMIENTOS|RELEVAMIENTO|INFRACCIONES|PLANES DE MEJORAMIENTO/u', $e)) $regra = 'R2';
        elseif (preg_match('/TASA DE (EVALUACION|FISCALIZACION)|PRORROGASE EL PLAZO DE VENCIMIENTO|EXIMASE DE INTIMAR|ARANCEL|PRESUPUESTO (DE GASTOS|ANUAL)|APRUEBASE (EL|UN) CONTRATO|CONTRATACION (DIRECTA|POR TRAMITE)|LICITACION|ESTRUCTURA ORGANIZATIVA|PLANTA PERMANENTE|ORDEN DE MERITO|DESIGNASE AL|ASIGNASE LA FUNCION|TRANSFERENCIA DE FONDOS/u', $e)) $regra = 'R3';
        elseif (preg_match('/ACUERDO[^.]{0,80}ENTRE LA REPUBLICA ARGENTINA Y (LA|EL) [A-Z ]{3,60}(PARA|SOBRE|EN MATERIA|RELATIVO)/u', $e) && !preg_match('/CONVENIO N|ORGANIZACION INTERNACIONAL DEL TRABAJO|OIT/u', $e)) $regra = 'R4';
        elseif ($termos && !array_diff($termos, $COMB) && preg_match('/PRECIO|ABASTECIMIENTO|SUBSIDIO|CUPO|INFORMACION QUE DEBERAN SUMINISTRAR|REGISTRO DE CONTRATOS|COMPENSACION|FIDEICOMISO|EXPORTACION/u', $e)) $regra = 'R5';
        if ($regra === null) { $R['continuam_medias']++; continue; }
        $alvo[$id] = $regra; $R['descartar']++; $R['por_regra'][$regra . ' · ' . $REGRAS[$regra]] = ($R['por_regra'][$regra . ' · ' . $REGRAS[$regra]] ?? 0) + 1;
        $R['lista'][$regra][] = "#$id · " . mb_substr((string)($a['ATO'] ?? ''), 0, 40) . ' · ' . implode(',', $termos) . ' · ' . mb_substr((string)($a['EMENTA'] ?? ''), 0, 160);
    }
    if (!$simular && $alvo) {
        $quando = date('Y-m-d H:i:s');
        foreach ($alvo as $id => $regra) {
            $obs = mb_substr("Limpeza automática da fila argentina – regras de 15/12/2026 ($regra): " . $REGRAS[$regra] . '. Reabra se a norma interessar.', 0, 250);
            $s = $leg->prepare('CALL sp_crud_update(?, ?, ?)');
            $s->execute(['lei_monitor_achado', json_encode(['CODACHADO' => $id]), json_encode(['SITUACAO' => 'DESCARTADO', 'USUARIO_DECISAO' => 'Limpeza automática (regras de 15/12/2026)', 'DECIDIDO_EM' => $quando, 'OBSERVACAO' => $obs], JSON_UNESCAPED_UNICODE)]);
            while ($s->nextRowset()) {} $s->closeCursor();
        }
        $depois = $ler(); $erros = [];
        foreach ($antes as $id => $a) {
            $sitA = (string)($a['SITUACAO'] ?? ''); $sitD = (string)($depois[$id]['SITUACAO'] ?? '?');
            if (isset($alvo[$id]) && $sitD !== 'DESCARTADO') $erros[] = "#$id não ficou DESCARTADO ($sitD)";
            if (!isset($alvo[$id]) && $sitA !== $sitD) $erros[] = "#$id mudou sem ser alvo ($sitA → $sitD)";
        }
        $R['conferencia'] = $erros ? array_slice($erros, 0, 50) : 'OK: só os ' . count($alvo) . ' achados da lista mudaram';
        if ($erros) $out['ok'] = false;
    }
    $out['limpeza'] = $R;
} catch (Throwable $e) { $out['ok'] = false; $out['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
