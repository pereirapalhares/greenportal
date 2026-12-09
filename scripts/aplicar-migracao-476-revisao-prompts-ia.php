<?php
declare(strict_types=1);

/*
 * Migração 476 (09/12/2026) — revisão dos prompts de IA (pedido do usuário: "avaliar todos os prompts e torná-los mais
 * eficientes"). Textos em database/476_prompts_revisao.json (gerados da leitura de 09/12, scripts/diagnostico-prompts-ia.php).
 *  Grupo A (10 prompts reescritos): EN/ES completos e iguais ao PT, um formato JSON só (sem os remendos "[migração 413]"),
 *    regras de cada campo, nulos e datas, confianca definida, proteção contra instrução escondida no documento; as chaves do
 *    JSON que o sistema lê não mudam. ML_REQUISITO_LEGAL ganha a definição de cada tipo de potencial e o limite de 8.
 *  Grupo B (11 prompts): o texto atual fica; só acrescenta no fim a proteção contra instrução no conteúdo recebido.
 * Gravação por sp_ia_prompt_atualizar: versão nova e a anterior no histórico (Configurações › Prompts de IA › Histórico).
 * Um prompt só é trocado se ainda estiver igual ao texto lido em 09/12 (base_md5); se alguém o personalizou numa empresa,
 * fica como está e aparece no relatório ("personalizado") — a não ser com --substituir.
 *
 * 09/12 (2ª versão): nos 6 prompts de extração, o que vem do documento fica sem tradução (só os alertas no idioma do usuário) e a
 * NC usa a data de detecção/comunicação quando não há outra; aceita também o texto da 1ª versão da 476 (já aplicada na MODELO).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-476-revisao-prompts-ia.php [--simular] [--substituir] [--banco=gmodelo_dbp] [--codigo=ML_REQUISITO_LEGAL]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$substituir = in_array('--substituir', $args, true);
$bancosFiltro = []; $codigos = [];
foreach ($args as $a) {
    if (str_starts_with($a, '--banco=')) $bancosFiltro = array_merge($bancosFiltro, explode(',', substr($a, 8)));
    if (str_starts_with($a, '--codigo=')) $codigos = array_merge($codigos, array_map('strtoupper', explode(',', substr($a, 9))));
}
$novos = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/476_prompts_revisao.json'), true);
if (!is_array($novos) || !$novos) { fwrite(STDERR, "database/476_prompts_revisao.json não encontrado ou inválido.\n"); exit(1); }
if ($codigos) $novos = array_intersect_key($novos, array_flip($codigos));
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '476', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'prompts' => count($novos), 'resumo' => [], 'bancos' => []];
$conta = ['trocado' => 0, 'igual' => 0, 'personalizado' => 0, 'ausente' => 0, 'erro' => 0];

foreach (EmpresasBancos::lista($env, $bancosFiltro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4');
        $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1000, 0)'); $s->execute(['vw_ia_prompts_grid', '{}']);
        $atuais = []; foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $atuais[(string)$r['codigo']] = $r; $s->closeCursor();
        $usuario = (int)$pdo->query('SELECT COALESCE(MIN(codusuario), 1) FROM usuarios')->fetchColumn();
        foreach ($novos as $cod => $n) {
            $a = $atuais[$cod] ?? null;
            if (!$a) { $info[$cod] = 'não existe nesta empresa'; $conta['ausente']++; continue; }
            if ($a['prompt_pt'] === $n['pt'] && $a['prompt_en'] === $n['en'] && $a['prompt_es'] === $n['es']) { $info[$cod] = 'já está com o texto novo'; $conta['igual']++; continue; }
            $md5 = md5($a['prompt_pt'] . "\0" . $a['prompt_en'] . "\0" . $a['prompt_es']);
            if (!in_array($md5, array_merge([$n['base_md5']], (array)($n['base_md5_476a'] ?? [])), true) && !$substituir) { $info[$cod] = 'personalizado nesta empresa (versão ' . $a['versao'] . '): mantido'; $conta['personalizado']++; continue; }
            if ($simular) { $info[$cod] = 'será trocado (versão ' . $a['versao'] . ' → ' . ((int)$a['versao'] + 1) . ')'; $conta['trocado']++; continue; }
            try {
                $u = $pdo->prepare('CALL sp_ia_prompt_atualizar(?, ?, ?, ?, ?)');
                $u->execute([(int)$a['codprompt'], $n['pt'], $n['en'], $n['es'], $usuario]);
                $v = (int)($u->fetch(PDO::FETCH_ASSOC)['versao'] ?? 0); $u->closeCursor();
                $info[$cod] = 'trocado (versão ' . $v . ')'; $conta['trocado']++;
            } catch (Throwable $e) { $info[$cod] = 'ERRO: ' . $e->getMessage(); $conta['erro']++; $rel['ok'] = false; }
        }
    } catch (Throwable $e) { $info = ['erro' => $e->getMessage()]; $rel['ok'] = false; }
    $rel['bancos'][$banco] = $info;
}
$rel['resumo'] = $conta;
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
