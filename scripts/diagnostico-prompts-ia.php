<?php
declare(strict_types=1);

/*
 * Diagnóstico (somente leitura, 09/12/2026): prompts de IA de todas as empresas (vw_ia_prompts_grid via sp_crud_select),
 * para a avaliação e melhoria dos prompts. Para cada código: versão, ativo e tamanho por empresa, e cada texto distinto
 * (PT/EN/ES) com as empresas que o usam. Nada é gravado.
 *
 * Uso: cmd /c "E:\wamp\bin\php\php8.4.15\php.exe scripts\diagnostico-prompts-ia.php > C:\Temp\prompts.json"
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$env = GreenPortalDatabase::env();
$out = ['gerado_em' => date('Y-m-d H:i:s'), 'bancos' => [], 'prompts' => []];
foreach (EmpresasBancos::lista($env) as $banco) {
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4');
        $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1000, 0)');
        $s->execute(['vw_ia_prompts_grid', '{}']);
        $linhas = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        $out['bancos'][$banco] = count($linhas);
        foreach ($linhas as $r) {
            $cod = (string)$r['codigo'];
            $p = &$out['prompts'][$cod];
            $p['nome_pt'] ??= (string)$r['nome_pt'];
            $p['por_banco'][$banco] = ['versao' => (int)$r['versao'], 'ativo' => (int)$r['ativo'], 'alterado_em' => (string)$r['alterado_em'],
                'tam' => [mb_strlen((string)$r['prompt_pt']), mb_strlen((string)$r['prompt_en']), mb_strlen((string)$r['prompt_es'])]];
            $h = md5($r['prompt_pt'] . "\0" . $r['prompt_en'] . "\0" . $r['prompt_es'] . "\0" . $r['nome_pt'] . "\0" . $r['nome_en'] . "\0" . $r['nome_es']);
            if (!isset($p['textos'][$h])) $p['textos'][$h] = ['bancos' => [], 'nome' => [(string)$r['nome_pt'], (string)$r['nome_en'], (string)$r['nome_es']],
                'pt' => (string)$r['prompt_pt'], 'en' => (string)$r['prompt_en'], 'es' => (string)$r['prompt_es']];
            $p['textos'][$h]['bancos'][] = $banco;
            unset($p);
        }
    } catch (Throwable $e) { $out['bancos'][$banco] = 'ERRO: ' . $e->getMessage(); }
}
ksort($out['prompts']);
foreach ($out['prompts'] as &$p) { $p['variantes'] = count($p['textos']); $p['textos'] = array_values($p['textos']); }
unset($p);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
