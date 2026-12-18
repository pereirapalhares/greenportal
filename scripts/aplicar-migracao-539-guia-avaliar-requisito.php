<?php
declare(strict_types=1);

/*
 * Migração 539 (18/12/2026) — Guia do usuário: o guia passo a passo "Avaliar se um requisito legal está sendo atendido"
 * (ml-avaliar-requisito) ainda mandava preencher Atendido / Responsável / Data de Avaliação na linha do grid. Desde o lg903/lg908
 * a janela Situação tem "Nova situação" em um passo (Atendido? Sim / Parcialmente / Não, Descrição da situação, Data de Vencimento
 * +12 meses, Observação, Salvar). A bateria do assistente (rodada 2) mostrou que o assistente repetia os passos antigos do guia.
 * Troca os passos a partir do 5º (índice 4) e publica nova versão. Os 4 primeiros (menu, busca, linha, Situação) continuam.
 * Uso: php scripts\aplicar-migracao-539-guia-avaliar-requisito.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '539', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'guia' => []];
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];

$NOVOS = [
    ['texto' => $L('Na janela, clique em **Nova situação**.', 'In the window, click **New status**.', 'En la ventana, haga clic en **Nueva situación**.'),
     'ver' => $L('Abre a janela Nova situação, com a Data de Vencimento já preenchida (+12 meses).', 'The New status window opens, with the Due Date already filled in (+12 months).', 'Se abre la ventana Nueva situación, con la Fecha de vencimiento ya completada (+12 meses).'),
     'alvo' => 'texto:Nova situação'],
    ['texto' => $L('Em **Atendido?**, escolha **Sim**, **Parcialmente** ou **Não**.', 'In **Attended?**, choose **Yes**, **Partially** or **No**.', 'En **¿Atendido?**, elija **Sí**, **Parcialmente** o **No**.'),
     'ver' => $L('A opção escolhida fica marcada.', 'The chosen option is selected.', 'La opción elegida queda marcada.'),
     'alvo' => 'texto:Atendido?'],
    ['texto' => $L('Escreva a **Descrição da situação** (o que foi verificado e as evidências). Confira a **Data de Vencimento** e, se quiser, preencha a **Observação**.', 'Write the **Situation description** (what was checked and the evidence). Check the **Due Date** and, if you want, fill in **Notes**.', 'Escriba la **Descripción de la situación** (lo que se verificó y las evidencias). Revise la **Fecha de vencimiento** y, si quiere, complete la **Observación**.'),
     'ver' => $L('A descrição é obrigatória; sem ela o Salvar avisa.', 'The description is required; without it Save warns you.', 'La descripción es obligatoria; sin ella Guardar avisa.'),
     'alvo' => 'texto:Descrição da situação'],
    ['texto' => $L('Clique em **Salvar**.', 'Click **Save**.', 'Haga clic en **Guardar**.'),
     'ver' => $L('A janela fecha; no alto aparece a situação com "definida pela avaliação do responsável" e o grid mostra a nova situação.', 'The window closes; the status appears at the top with "set by the owner assessment" and the grid shows the new status.', 'La ventana se cierra; arriba aparece la situación con "definida por la evaluación del responsable" y la grilla muestra la nueva situación.'),
     'alvo' => 'texto:Salvar'],
];

try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $achou = false;
    foreach ($doc['modulos'] as $mi => $m) foreach (($m['guias'] ?? []) as $gi => $g) {
        if ((string)($g['id'] ?? '') !== 'ml-avaliar-requisito') continue;
        $achou = true;
        $passos = array_values((array)($g['passos'] ?? []));
        $rel['guia']['assunto'] = (string)$m['id'];
        $rel['guia']['passos_antes'] = count($passos);
        if (count($passos) < 4) throw new RuntimeException('o guia ml-avaliar-requisito tem menos de 4 passos; nada foi mudado');
        $modelo = $passos[4] ?? $passos[3];
        $novos = array_slice($passos, 0, 4);
        foreach ($NOVOS as $n) $novos[] = array_merge($modelo, $n, ['auto' => $modelo['auto'] ?? false]);
        $doc['modulos'][$mi]['guias'][$gi]['passos'] = $novos;
        $rel['guia']['passos_depois'] = count($novos);
    }
    if (!$achou) throw new RuntimeException('guia ml-avaliar-requisito não encontrado no rascunho');
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 539', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 539: guia Avaliar requisito com Nova situação.', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
