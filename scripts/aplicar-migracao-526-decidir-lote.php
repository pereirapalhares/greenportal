<?php
declare(strict_types=1);

/*
 * Migração 526 (17/12/2026, lote lg833) — Acompanhamento das leis: descarte/acompanhamento com motivo, "Decidir em lote" e descarte automático.
 *  1. lei_monitor_achado: SITUACAO passa a VARCHAR(20) (cabe ACOMPANHAMENTO) e ganha MOTIVO VARCHAR(30); vw_lei_monitor_achado refeita
 *     (todas as colunas menos TEXTO_HTML e RASCUNHO, como na 484). Cria storage/lei_monitor/achado_motivo.ok: o leitor passa a gravar o MOTIVO
 *     do descarte automático (antes da coluna existir ele só grava a observação).
 *  2. Ajuda LEGISLACAO_MONITOR_PENDENCIAS (seção data-ajuda-526) e ajuda da janela modal_lpLote (PT/EN/ES).
 *  3. Guia do usuário: "Sobre esta tela" do Acompanhamento das leis (só se ainda for a da 525) e publicação.
 * Uso: php scripts\aplicar-migracao-526-decidir-lote.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '526', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'banco' => [], 'ajuda' => [], 'guia' => []];
$def = require dirname(__DIR__) . '/database/526_decidir_lote.php';

// 1. banco
try {
    $leg = GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!MigracaoCrud::existe($leg, 'lei_monitor_achado')) throw new RuntimeException('lei_monitor_achado não existe (aplicar a 481)');
    $tam = (int)$leg->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lei_monitor_achado' AND COLUMN_NAME = 'SITUACAO'")->fetchColumn();
    if ($tam >= 20) $rel['banco']['SITUACAO'] = 'já tem ' . $tam . ' caracteres';
    elseif ($simular) $rel['banco']['SITUACAO'] = 'passa de ' . $tam . ' para 20 caracteres';
    else { $leg->exec("ALTER TABLE `lei_monitor_achado` MODIFY `SITUACAO` VARCHAR(20) NOT NULL DEFAULT 'PENDENTE'"); $rel['banco']['SITUACAO'] = 'agora 20 caracteres'; }
    $cols = array_map('strtoupper', MigracaoCrud::colunas($leg, 'lei_monitor_achado'));
    if (in_array('MOTIVO', $cols, true)) $rel['banco']['MOTIVO'] = 'já existe';
    elseif ($simular) $rel['banco']['MOTIVO'] = 'será criada';
    else { $leg->exec("ALTER TABLE `lei_monitor_achado` ADD COLUMN `MOTIVO` VARCHAR(30) NULL AFTER `SITUACAO`"); $rel['banco']['MOTIVO'] = 'criada'; }
    $lista = array_values(array_diff($simular ? array_unique(array_merge($cols, ['MOTIVO'])) : array_map('strtoupper', MigracaoCrud::colunas($leg, 'lei_monitor_achado')), ['TEXTO_HTML', 'RASCUNHO']));
    if ($simular) $rel['banco']['view'] = 'vw_lei_monitor_achado será refeita (' . count($lista) . ' colunas, sem os textos)';
    else { $leg->exec('CREATE OR REPLACE VIEW `vw_lei_monitor_achado` AS SELECT ' . implode(', ', array_map(static fn($c) => '`' . $c . '`', $lista)) . ' FROM `lei_monitor_achado`'); $rel['banco']['view'] = 'vw_lei_monitor_achado refeita (' . count($lista) . ' colunas)'; }
    $flag = dirname(__DIR__) . '/storage/lei_monitor/achado_motivo.ok';
    if (is_file($flag)) $rel['banco']['leitor'] = 'o leitor já grava o motivo do descarte automático';
    elseif ($simular) $rel['banco']['leitor'] = 'o leitor passará a gravar o motivo do descarte automático';
    else { @mkdir(dirname($flag), 0775, true); file_put_contents($flag, date('c') . " migração 526\n"); $rel['banco']['leitor'] = 'o leitor passa a gravar o motivo do descarte automático'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['banco']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 2. ajuda
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $achar = static function (string $tr) use ($u): ?array { foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $r) { $r = array_change_key_case($r); if (strcasecmp((string)$r['transacao'], $tr) === 0) return $r; } return null; };
    $ax = $def['ajuda']; $tr = $ax['transacao']; $a = $achar($tr);
    if (!$a) { $rel['ok'] = false; $rel['ajuda'][$tr] = 'ERRO: a transação não tem Ajuda cadastrada'; }
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $ax['marca'])) $rel['ajuda'][$tr] = 'já tem a seção (nada a fazer)';
    elseif ($simular) $rel['ajuda'][$tr] = 'a seção será acrescentada no fim da Ajuda (PT/EN/ES)';
    else { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], ['texto_pt' => (string)$a['texto_pt'] . $ax['pt'], 'texto_en' => (string)($a['texto_en'] ?? '') . $ax['en'], 'texto_es' => (string)($a['texto_es'] ?? '') . $ax['es']]); $rel['ajuda'][$tr] = 'seção acrescentada'; }
    $j = $def['janela']; $a = $achar($j['transacao']);
    if ($a) $rel['ajuda'][$j['transacao']] = 'já existe (nada a fazer)';
    elseif ($simular) $rel['ajuda'][$j['transacao']] = 'ajuda da janela será criada';
    else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $j['transacao'], 'titulo_pt' => $j['titulo'][0], 'titulo_en' => $j['titulo'][1], 'titulo_es' => $j['titulo'][2], 'texto_pt' => $j['pt'], 'texto_en' => $j['en'], 'texto_es' => $j['es'], 'ativo' => 1]); $rel['ajuda'][$j['transacao']] = 'ajuda da janela criada'; }
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $e->getMessage(); }

// 3. Guia do usuário
try {
    $g = GreenPortalDatabase::connect($env, $uni, 'GUNIVERSAL');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($g);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia do usuário tem alterações não publicadas (' . ($ras['alterado_por'] ?? '?') . '). Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $idx = null; foreach ($doc['modulos'] as $i => $m) if ($m['id'] === 'legal') $idx = $i;
    if ($idx === null) throw new RuntimeException('assunto "legal" não existe no Guia');
    $norm = static fn(array $t) => $s->normalizar(['perfis' => $doc['perfis'], 'modulos' => [['id' => 'tmp', 'nome' => 'tmp', 'telas' => [$t]]]])['modulos'][0]['telas'][0] ?? null;
    $nova = $norm($def['guia_tela']); $velha = $norm($def['guia_anterior']);
    if (!$nova) throw new RuntimeException('Sobre esta tela inválida (limites do Guia)');
    $achou = null; foreach ($doc['modulos'][$idx]['telas'] as $k => $t) if (array_intersect(array_map('strtolower', $nova['chaves']), array_map('strtolower', $t['chaves']))) { $achou = $k; break; }
    if ($achou === null) { $doc['modulos'][$idx]['telas'][] = $nova; $rel['guia']['sobre_esta_tela'] = 'incluída'; }
    elseif ($js($doc['modulos'][$idx]['telas'][$achou]) === $js($nova)) $rel['guia']['sobre_esta_tela'] = 'igual (nada a fazer)';
    elseif ($velha && $js($doc['modulos'][$idx]['telas'][$achou]) === $js($velha)) { $doc['modulos'][$idx]['telas'][$achou] = $nova; $rel['guia']['sobre_esta_tela'] = 'refeita'; }
    else $rel['guia']['sobre_esta_tela'] = 'mantida: foi editada no Guia do usuário (confira em Administração › Guia do usuário)';
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será salvo no rascunho e publicado como nova versão';
    else {
        $autor = ['nome' => 'Migração 526', 'codusuario' => 0, 'banco' => 'guniversal_dbp'];
        $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 526: Acompanhamento das leis — descarte com motivo, Decidir em lote e descarte automático.', $autor);
        $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?');
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
