<?php
declare(strict_types=1);

/*
 * Migração 451 (07/12/2026) — Serviço noturno de manutenção do visualizador.
 *
 * Universal (não mexe nos bancos das empresas):
 *   1. serviço VISUALIZADOR_MANUTENCAO no orquestrador (trilha 3, todo dia às 02:40, até 30 min):
 *      scripts/visualizador-manutencao-worker.php — limpa o cache do visualizador (sem uso há muito tempo e limite de espaço
 *      VISUALIZADOR_CACHE_MAX_GB, padrão 20 GB), revalida as assinaturas concluídas, aponta pedidos de assinatura parados, cópias
 *      controladas de revisões obsoletas (a recolher) e leituras atrasadas. Indicadores em Configurações › Visualizador › Manutenção;
 *   2. Ajuda de SETUP_VISUALIZADOR: um parágrafo sobre a aba Manutenção (só se ainda não tiver).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-451-visualizador-manutencao.php [--simular]
 * Pode ser executada mais de uma vez. Depois de aplicar, dá para rodar o serviço na hora:
 *   php scripts\orquestrador.php --trilha=3 --servico=VISUALIZADOR_MANUTENCAO
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '451', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => []];

try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $servico = ['codigo' => 'VISUALIZADOR_MANUTENCAO', 'nome' => 'Visualizador: manutenção noturna (cache, assinaturas e cópias)', 'trilha' => 3, 'ordem' => 60, 'ativo' => 1,
        'script' => 'scripts/visualizador-manutencao-worker.php', 'argumentos' => null, 'intervalo_min' => 1440, 'horario' => '02:40:00', 'dias_semana' => null,
        'janela_inicio' => null, 'janela_fim' => null, 'limite_seg' => 1800,
        'descricao' => 'Limpa o cache do visualizador (prévias, fotos, índices e comparações sem uso; limite VISUALIZADOR_CACHE_MAX_GB), revalida as assinaturas concluídas e levanta pedidos parados, cópias de revisões obsoletas e leituras atrasadas. Indicadores em Configurações › Visualizador › Manutenção. Migração 451.'];
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['universal']['servico'] = 'AVISO: orq_servicos não existe (migração 352): VISUALIZADOR_MANUTENCAO não cadastrado';
    elseif (MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'VISUALIZADOR_MANUTENCAO'])) $rel['universal']['servico'] = 'VISUALIZADOR_MANUTENCAO já cadastrado (mantido)';
    elseif ($simular) $rel['universal']['servico'] = 'VISUALIZADOR_MANUTENCAO será cadastrado (trilha 3, todo dia às 02:40)';
    else {
        MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip(MigracaoCrud::colunas($u, 'orq_servicos'))));
        $rel['universal']['servico'] = 'VISUALIZADOR_MANUTENCAO cadastrado (trilha 3, todo dia às 02:40)';
    }

    $marca = 'ajuda-451-manutencao';
    $extra = [
        'pt' => '<p><strong>Manutenção</strong>: resultado do serviço noturno do visualizador (Administração › Serviços, VISUALIZADOR_MANUTENCAO, todo dia às 02:40). Mostra o espaço usado pelo cache (prévias convertidas, fotos, índices de páginas e comparações) e o que foi apagado — o que não é aberto há muito tempo sai sozinho e é refeito quando alguém abrir o documento de novo; o arquivo do GED nunca é tocado. Mostra também as <em>assinaturas que não conferem</em> (PDF guardado ou assinatura alterados — cada caso fica registrado no histórico do pedido), os <em>pedidos de assinatura parados</em>, as <em>cópias controladas de revisões que ficaram obsoletas</em> (para recolher) e as <em>confirmações de leitura atrasadas</em>.</p>',
        'en' => '<p><strong>Maintenance</strong>: result of the viewer nightly service (Administration › Services, VISUALIZADOR_MANUTENCAO, every day at 02:40). Shows the space used by the cache (converted previews, photos, page indexes and comparisons) and what was deleted — anything not opened for a long time is removed automatically and rebuilt when someone opens the document again; the GED file is never touched. It also shows <em>signatures that no longer verify</em> (stored PDF or signature changed — each case is logged in the request history), <em>stuck signature requests</em>, <em>controlled copies of revisions that became obsolete</em> (to be recalled) and <em>overdue read confirmations</em>.</p>',
        'es' => '<p><strong>Mantenimiento</strong>: resultado del servicio nocturno del visor (Administración › Servicios, VISUALIZADOR_MANUTENCAO, todos los días a las 02:40). Muestra el espacio usado por la caché (vistas previas convertidas, fotos, índices de páginas y comparaciones) y lo que se borró — lo que no se abre hace mucho tiempo sale solo y se rehace cuando alguien abre el documento de nuevo; el archivo del GED nunca se toca. Muestra también las <em>firmas que no coinciden</em> (PDF guardado o firma alterados — cada caso queda registrado en el historial de la solicitud), las <em>solicitudes de firma detenidas</em>, las <em>copias controladas de revisiones que quedaron obsoletas</em> (para recoger) y las <em>confirmaciones de lectura atrasadas</em>.</p>',
    ];
    $a = null;
    if (MigracaoCrud::existe($u, 'ajuda_transacoes'))
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'SETUP_VISUALIZADOR']) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), 'SETUP_VISUALIZADOR') === 0) { $a = $x; break; }
    if ($a === null) $rel['universal']['ajuda'] = 'sem Ajuda de SETUP_VISUALIZADOR: nada a acrescentar';
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $marca)) $rel['universal']['ajuda'] = 'já tem o parágrafo';
    elseif ($simular) $rel['universal']['ajuda'] = 'o parágrafo da aba Manutenção será acrescentado';
    else {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) $dados['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . "\n<!-- $marca -->" . $extra[$lg] . "<!-- /$marca -->";
        $chave = ['transacao' => (string)$a['transacao']];
        foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        $rel['universal']['ajuda'] = 'parágrafo da aba Manutenção acrescentado';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// Pasta dos indicadores e teste do serviço em modo simulação (não apaga nada)
$pasta = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'visualizador' . DIRECTORY_SEPARATOR . 'manutencao';
if (!$simular && !is_dir($pasta)) @mkdir($pasta, 0770, true);
$rel['universal']['pasta_indicadores'] = is_dir($pasta) ? 'ok' : ($simular ? 'será criada' : 'AVISO: não foi possível criar ' . $pasta);
$rel['universal']['limite_cache_gb'] = isset($env['VISUALIZADOR_CACHE_MAX_GB']) && is_numeric($env['VISUALIZADOR_CACHE_MAX_GB']) ? (float)$env['VISUALIZADOR_CACHE_MAX_GB'] : '20 (padrão; para mudar, VISUALIZADOR_CACHE_MAX_GB no .env)';

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
