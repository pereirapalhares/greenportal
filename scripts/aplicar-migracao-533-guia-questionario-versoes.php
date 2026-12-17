<?php
declare(strict_types=1);

/*
 * Migração 533 (17/12/2026, lote lg860) — Guia do usuário: "Sobre esta tela" do Questionário de aplicabilidade legal com as versões
 * (migração 532). Acrescenta, sem apagar o que já existe: uma frase em "O que é", os itens Baixar em Excel / Enviar planilha /
 * Versões em "O que você pode fazer" (com Mostre-me) e 4 dúvidas. Se a tela não estiver no Guia, cria no assunto "legal".
 * Limites do Guia: 15 itens em "pode" e 20 dúvidas por tela (o que passar fica de fora e aparece no relatório).
 * Uso: php scripts\aplicar-migracao-533-guia-questionario-versoes.php [--simular]. Pode rodar de novo (não repete itens).
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '533', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'guia' => []];
$T = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$CHAVES = ['QUESTIONARIO_APLICABILIDADE_LEGAL', 'arquivo:modulolegal_questionario_aplicabilidade.php', 'modulolegal_questionario_aplicabilidade'];

$FRASE = $T(' Cada empresa tem a sua versão das perguntas (Excel, com histórico).', ' Each company has its own version of the questions (Excel, with history).', ' Cada empresa tiene su versión de las preguntas (Excel, con historial).');
$PODE = [
    ['texto' => $T('Baixar as perguntas em Excel', 'Download the questions in Excel', 'Descargar las preguntas en Excel'), 'alvo' => 'css:[data-qa-v-baixar]'],
    ['texto' => $T('Enviar a planilha alterada e criar uma nova versão (só ADMINISTRADOR)', 'Upload the changed spreadsheet and create a new version (ADMINISTRATOR only)', 'Enviar la planilla modificada y crear una nueva versión (solo ADMINISTRADOR)'), 'alvo' => 'css:[data-qa-v-enviar]'],
    ['texto' => $T('Ver e baixar as versões do questionário', 'See and download the questionnaire versions', 'Ver y descargar las versiones del cuestionario'), 'alvo' => 'css:[data-qa-v-versoes]'],
];
$DUV = [
    ['p' => $T('Como incluo, altero ou excluo uma pergunta?', 'How do I add, change or remove a question?', '¿Cómo incluyo, cambio o excluyo una pregunta?'),
     'r' => $T('Baixe em Excel, edite e use Enviar planilha (só ADMINISTRADOR). Para incluir, deixe o Código vazio; para excluir, marque S em Excluir ou apague a linha; as leis vão pelos códigos, separados por ;. A prévia mostra o que entra, muda e sai, e só Confirmar grava.',
        'Download in Excel, edit and use Upload spreadsheet (ADMINISTRATOR only). To add, leave the Code empty; to remove, mark S in Excluir or delete the row; laws go by their codes, separated by ;. The preview shows what is added, changed and removed, and only Confirm saves.',
        'Descargue en Excel, edite y use Enviar planilla (solo ADMINISTRADOR). Para incluir, deje el Código vacío; para excluir, marque S en Excluir o borre la fila; las leyes van por sus códigos, separados por ;. La vista previa muestra lo que entra, cambia y sale, y solo Confirmar graba.')],
    ['p' => $T('O que acontece com a versão anterior?', 'What happens to the previous version?', '¿Qué pasa con la versión anterior?'),
     'r' => $T('Fica guardada em Versões e pode ser baixada. Para voltar a ela, baixe a planilha dessa versão e envie de novo: as perguntas que tinham saído voltam com o mesmo código e as mesmas respostas.',
        'It stays in Versions and can be downloaded. To go back to it, download that version spreadsheet and upload it again: removed questions come back with the same code and the same answers.',
        'Queda guardada en Versiones y se puede descargar. Para volver a ella, descargue la planilla de esa versión y envíela de nuevo: las preguntas que habían salido vuelven con el mismo código y las mismas respuestas.')],
    ['p' => $T('E as respostas de uma pergunta que saiu?', 'And the answers to a removed question?', '¿Y las respuestas de una pregunta que salió?'),
     'r' => $T('Ficam guardadas na versão anterior; os requisitos já montados não mudam. A pergunta só some do questionário em uso.',
        'They stay in the previous version; requirements already built do not change. The question only leaves the questionnaire in use.',
        'Quedan guardadas en la versión anterior; los requisitos ya armados no cambian. La pregunta solo sale del cuestionario en uso.')],
    ['p' => $T('Quem pode baixar e quem pode enviar?', 'Who can download and who can upload?', '¿Quién puede descargar y quién puede enviar?'),
     'r' => $T('Baixar: ADMINISTRADOR, ADM DA EMPRESA e GESTOR. Enviar a planilha e criar versão: só o ADMINISTRADOR.',
        'Download: ADMINISTRATOR, company administrator and manager. Upload and create a version: ADMINISTRATOR only.',
        'Descargar: ADMINISTRADOR, administrador de la empresa y gestor. Enviar la planilla y crear versión: solo el ADMINISTRADOR.')],
];

try {
    $env = GreenPortalDatabase::env();
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $lower = array_map('strtolower', $CHAVES); $achou = null;
    foreach ($doc['modulos'] as $i => $m) foreach ($m['telas'] as $k => $t) if (!$achou && array_intersect($lower, array_map('strtolower', $t['chaves']))) $achou = [$i, $k];
    if (!$achou) {
        $nova = ['chaves' => $CHAVES,
            'oque' => $T('Por unidade, as perguntas-chave (Sim/Não) que montam a proposta de requisitos legais da unidade na Prévia do requisito legal por IA.' . $FRASE['pt'], 'Per unit, the key questions (Yes/No) that build the unit legal requirements proposal in the AI legal requirement preview.' . $FRASE['en'], 'Por unidad, las preguntas clave (Sí/No) que arman la propuesta de requisitos legales de la unidad en la vista previa del requisito legal por IA.' . $FRASE['es']),
            'antes' => $T('Escolha a unidade. Para mudar as perguntas da empresa, o ADMINISTRADOR usa o Excel (Baixar / Enviar planilha).', 'Choose the unit. To change the company questions, the ADMINISTRATOR uses Excel (Download / Upload spreadsheet).', 'Elija la unidad. Para cambiar las preguntas de la empresa, el ADMINISTRADOR usa el Excel (Descargar / Enviar planilla).'),
            'depois' => $T('Ao salvar, as respostas viram propostas que o ADMINISTRADOR confirma na Prévia do requisito legal por IA.', 'On saving, the answers become proposals the ADMINISTRATOR confirms in the AI legal requirement preview.', 'Al guardar, las respuestas se vuelven propuestas que el ADMINISTRADOR confirma en la vista previa del requisito legal por IA.'),
            'pode' => $PODE, 'duvidas' => $DUV];
        $alvo = null; foreach ($doc['modulos'] as $i => $m) if (!$alvo && in_array($m['id'], ['legal', 'requisitos'], true)) $alvo = $i;
        if ($alvo === null) throw new RuntimeException('assunto "legal" não encontrado no Guia');
        $doc['modulos'][$alvo]['telas'][] = $nova;
        $rel['guia']['tela'] = 'criada em "' . $doc['modulos'][$alvo]['id'] . '"';
    } else {
        [$i, $k] = $achou; $t = $doc['modulos'][$i]['telas'][$k];
        $rel['guia']['tela'] = 'encontrada em "' . $doc['modulos'][$i]['id'] . '" (' . count($t['pode']) . ' itens em pode, ' . count($t['duvidas']) . ' dúvidas)';
        if (!str_contains((string)($t['oque']['pt'] ?? ''), 'sua versão')) {
            foreach (['pt', 'en', 'es'] as $lg) { $n = rtrim((string)($t['oque'][$lg] ?? '')) . $FRASE[$lg]; if (mb_strlen($n) <= 400) $t['oque'][$lg] = $n; }
            $rel['guia']['oque'] = 'frase das versões incluída';
        }
        $alvos = array_map(static fn($x) => (string)($x['alvo'] ?? ''), $t['pode']); $fora = [];
        foreach ($PODE as $x) { if (in_array($x['alvo'], $alvos, true)) continue; if (count($t['pode']) >= 15) { $fora[] = $x['texto']['pt']; continue; } $t['pode'][] = $x; }
        $ps = array_map(static fn($x) => mb_strtolower((string)($x['p']['pt'] ?? '')), $t['duvidas']);
        foreach ($DUV as $x) { if (in_array(mb_strtolower($x['p']['pt']), $ps, true)) continue; if (count($t['duvidas']) >= 20) { $fora[] = $x['p']['pt']; continue; } $t['duvidas'][] = $x; }
        if ($fora) $rel['guia']['ficaram_de_fora'] = $fora;
        $doc['modulos'][$i]['telas'][$k] = $t;
    }
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 533', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 533: versões do Questionário de aplicabilidade legal (Excel).', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $e) { $rel['ok'] = false; $rel['guia']['erro'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
