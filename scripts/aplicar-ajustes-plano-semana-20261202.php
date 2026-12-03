<?php
declare(strict_types=1);

/*
 * Ajustes de 02/12/2026 (11h26), pedidos pelo usuário depois do teste do plano da semana com a Nathalia (ambiente de teste):
 *   1. Prompt PLANO_SEMANA → versão 2 (a IA cita em uma frase os grupos grandes de pendências parecidas sem prazo). Só troca nos
 *      bancos em que o prompt ainda é a versão 1 original; prompt editado em Setup › Prompts de IA fica como está (--substituir troca).
 *   3. Alertas do plano gravados com o link sem a barra inicial (abriam "Not Found"): link corrigido para /principal/home_plano.php.
 *   2. Segunda trava contra e-mail no ambiente de teste: serviço "E-mails" (EMAIL_WORKER) do orquestrador desligado, mantendo
 *      frequência, horário e tempo máximo. Para religar: --religar-email.
 * Uso: php scripts\aplicar-ajustes-plano-semana-20261202.php [--simular] [--banco=gcrown_dbp[,outro]] [--substituir] [--religar-email]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$substituir = in_array('--substituir', $args, true);
$religar = in_array('--religar-email', $args, true);
$soBancos = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBancos = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
$env = GreenPortalDatabase::env();
$prompts = require dirname(__DIR__) . '/database/435_prompt_plano_semana.php';
$norm = static fn($t): string => trim(str_replace("\r\n", "\n", (string)$t));
$rel = ['modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'prompt' => [], 'email' => null];

// 1. prompt nos bancos com a migração 435
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'ia_config' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
foreach ($bancos as $b) {
    if ($soBancos !== null && !in_array(strtolower((string)$b), $soBancos, true)) continue;
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$b, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $s = $pdo->prepare('SELECT codprompt, prompt_pt, prompt_en, prompt_es FROM ia_prompts WHERE codigo = ?'); $s->execute(['PLANO_SEMANA']);
        $p = $s->fetch(PDO::FETCH_ASSOC) ?: null; $s->closeCursor();
        if (!$p) { $rel['prompt'][$b] = 'sem o prompt PLANO_SEMANA (aplicar a 435)'; continue; }
        $ja = $norm($p['prompt_pt']) === $norm($prompts['atual']['pt']) && $norm($p['prompt_en']) === $norm($prompts['atual']['en']) && $norm($p['prompt_es']) === $norm($prompts['atual']['es']);
        $v1 = $norm($p['prompt_pt']) === $norm($prompts['v1']['pt']) && $norm($p['prompt_en']) === $norm($prompts['v1']['en']) && $norm($p['prompt_es']) === $norm($prompts['v1']['es']);
        // 3. alertas do plano gravados com o link sem a barra inicial (abriam "Not Found" no portal): corrige para /principal/home_plano.php
        $s = $pdo->prepare("SELECT codalerta, link FROM vw_alertas_grid WHERE link LIKE 'principal/home\\_plano.php%'"); $s->execute();
        $errados = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        if ($errados && $simular) $rel['alertas'][$b] = count($errados) . ' alerta(s) do plano com link a corrigir';
        elseif ($errados) {
            foreach ($errados as $al) {
                $s = $pdo->prepare('CALL sp_crud_update(?, ?, ?)');
                $s->execute(['alertas', json_encode(['codalerta' => (int)$al['codalerta']]), json_encode(['link' => '/' . (string)$al['link']], JSON_UNESCAPED_SLASHES)]);
                while ($s->nextRowset()) {} $s->closeCursor();
            }
            $rel['alertas'][$b] = count($errados) . ' alerta(s) do plano com o link corrigido';
        }
        if ($ja) { $rel['prompt'][$b] = 'já está na versão 2'; continue; }
        if (!$v1 && !$substituir) { $rel['prompt'][$b] = 'editado em Setup › Prompts de IA: mantido (use --substituir para trocar)'; continue; }
        if ($simular) { $rel['prompt'][$b] = 'será trocado para a versão 2'; continue; }
        $s = $pdo->prepare('CALL sp_ia_prompt_atualizar(?, ?, ?, ?, ?)');
        $s->execute([(int)$p['codprompt'], $prompts['atual']['pt'], $prompts['atual']['en'], $prompts['atual']['es'], 1]);
        while ($s->nextRowset()) {} $s->closeCursor();
        $rel['prompt'][$b] = 'trocado para a versão 2' . ($v1 ? '' : ' (substituiu uma edição)');
    } catch (Throwable $e) { $rel['prompt'][$b] = 'ERRO: ' . $e->getMessage(); }
}

// 2. serviço de e-mails do orquestrador
try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = $u->prepare('SELECT codigo, ativo, trilha, ordem, intervalo_min, horario, dias_semana, limite_seg FROM vw_orq_servicos WHERE codigo = ?'); $s->execute(['EMAIL_WORKER']);
    $sv = $s->fetch(PDO::FETCH_ASSOC) ?: null; $s->closeCursor();
    $quer = $religar ? 1 : 0;
    if (!$sv) $rel['email'] = 'EMAIL_WORKER não cadastrado';
    elseif ((int)$sv['ativo'] === $quer) $rel['email'] = 'EMAIL_WORKER já está ' . ($quer ? 'ligado' : 'desligado');
    elseif ($simular) $rel['email'] = 'EMAIL_WORKER será ' . ($quer ? 'ligado' : 'desligado');
    else {
        $s = $u->prepare('CALL sp_orq_servico_alterar(?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $s->execute(['EMAIL_WORKER', $quer, (int)$sv['trilha'], (int)$sv['ordem'], (int)$sv['intervalo_min'], (string)($sv['horario'] ?? ''), (string)($sv['dias_semana'] ?? ''), (int)$sv['limite_seg'], 1]);
        while ($s->nextRowset()) {} $s->closeCursor();
        $rel['email'] = 'EMAIL_WORKER ' . ($quer ? 'ligado' : 'desligado') . ' (frequência, horário e tempo máximo mantidos)';
    }
} catch (Throwable $e) { $rel['email'] = 'ERRO: ' . $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
