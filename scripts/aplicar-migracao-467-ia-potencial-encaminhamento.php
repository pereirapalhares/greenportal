<?php
declare(strict_types=1);

/*
 * Migração 467 (09/12/2026): potenciais da IA encaminhados a quem APROVA o pilar no perfil de atribuições (reunião com o
 * Ricardo, 07/12: "direcionamento dos potenciais pelo perfil de atribuição").
 *
 * 1. Em cada banco de empresa com os potenciais da IA (138) e os responsáveis automáticos (345): tabela
 *    ml_potenciais_encaminhamentos, view vw_ml_potenciais_encaminhamentos e procedure sp_ia_potencial_encaminhar
 *    (database/467_ia_potencial_encaminhamento.sql). Nenhum dado existente muda; pedidos já concluídos não são encaminhados.
 *    O relatório mostra, por pilar, quantas pessoas aprovam (sem ninguém, nada muda: fica com quem pediu a análise).
 * 2. Ajuda (universal, ajuda_transacoes): trecho entre <!-- ajuda-467-<alvo> --> e <!-- /ajuda-467-<alvo> --> no fim da ajuda
 *    do resultado da análise de IA e dos Perfis de atribuições (rodar de novo troca o trecho, não duplica).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-467-ia-potencial-encaminhamento.php [--simular] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/467_ia_potencial_encaminhamento.sql'));
$blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
if (count($blocos) !== 4) { fwrite(STDERR, 'Esperados 4 comandos na 467, achados ' . count($blocos) . ".\n"); exit(1); }
$pilares = ['LICENCAS' => 'Licenças', 'MONITORAMENTO' => 'Medição e monitoramento', 'TREINAMENTOS' => 'Treinamentos', 'INFRAESTRUTURA' => 'Infraestrutura', 'CONTROLES' => 'Controles', 'HOMOLOGACAO' => 'Homologação (influências)'];

$rel = ['ok' => true, 'migracao' => '467', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => [], 'ajuda' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $tem = static fn(string $t): bool => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t))->fetchColumn();
        if (!$tem('ml_potenciais_solicitacoes') || !$tem('ml_potenciais')) { $rel['bancos'][$banco] = ['ignorado' => 'sem os potenciais da IA (migração 138)']; continue; }
        if (!$tem('vw_resp_auto_candidatos')) { $rel['bancos'][$banco] = ['ignorado' => 'sem os responsáveis automáticos (migração 345)']; continue; }
        $info['antes'] = $tem('ml_potenciais_encaminhamentos') ? 'já tem a tabela (regrava view e procedure)' : 'sem a tabela';
        $aprov = [];
        foreach ($pdo->query("SELECT PILAR, COUNT(DISTINCT CODUSUARIO) AS N FROM vw_resp_auto_candidatos WHERE PAPEL = 'APROVA' GROUP BY PILAR")->fetchAll(PDO::FETCH_ASSOC) as $r) $aprov[strtoupper((string)$r['PILAR'])] = (int)$r['N'];
        foreach ($pilares as $k => $rot) $info['quem_aprova'][$rot] = ($aprov[$k] ?? 0) . ' pessoa(s)' . (($aprov[$k] ?? 0) === 0 ? ' — fica com quem pediu' : '');
        if ($simular) $info['faria'] = 'tabela ml_potenciais_encaminhamentos, view vw_ml_potenciais_encaminhamentos e procedure sp_ia_potencial_encaminhar';
        else {
            foreach ($blocos as $b) $pdo->exec($b);
            $info['depois'] = 'encaminhamentos gravados: ' . (int)$pdo->query('SELECT COUNT(*) FROM vw_ml_potenciais_encaminhamentos')->fetchColumn();
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

// Ajuda (mesmo mecanismo da 466)
try {
    $u = (new MenuCatalogoService($env))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem ajuda_transacoes no universal');
    $menus = MigracaoCrud::selecionar($u, 'menus', [], 5000);
    foreach (require dirname(__DIR__) . '/database/467_ajuda_ia_potencial_encaminhamento.php' as $alvo => $d) {
        $chaves = [];
        foreach ($menus as $m) { $m = array_change_key_case($m); foreach ($d['urls'] as $trecho) if ($trecho !== '' && str_contains(strtolower((string)($m['url'] ?? '')), strtolower($trecho))) $chaves[] = (string)$m['codigo']; }
        $principal = $chaves[0] ?? null;
        $chaves = array_values(array_unique(array_merge($chaves, $d['extra'])));
        $marca = 'ajuda-467-' . $alvo;
        $achou = 0; $info = [];
        foreach ($chaves as $chave) {
            $linha = null;
            foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $chave]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $chave) === 0) { $linha = $x; break; }
            if ($linha === null) continue;
            $achou++;
            $dados = [];
            foreach (['pt', 'en', 'es'] as $lg) {
                $velho = trim((string)preg_replace('/\s*<!-- ' . preg_quote($marca, '/') . ' -->.*?<!-- \/' . preg_quote($marca, '/') . ' -->/s', '', (string)($linha['texto_' . $lg] ?? '')));
                $dados['texto_' . $lg] = ($velho === '' ? '' : $velho . "\n") . "<!-- $marca -->" . $d['texto'][$lg] . "<!-- /$marca -->";
            }
            if ($simular) { $info[$chave] = str_contains((string)($linha['texto_pt'] ?? ''), $marca) ? 'já tem o trecho (será regravado)' : 'o trecho será acrescentado'; continue; }
            $chave2 = ['transacao' => (string)$linha['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($linha[$pk]) && $linha[$pk] !== '') { $chave2 = [$pk => $linha[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave2, $dados);
            $info[$chave] = 'trecho gravado';
        }
        if ($achou === 0) {
            $nova = $principal ?? ($d['extra'][0] ?? null);
            if ($d['titulo'] === null || $nova === null) { $info['aviso'] = 'nenhuma ajuda encontrada para ' . implode(', ', $chaves) . ' (nada gravado)'; }
            elseif ($simular) $info[$nova] = 'ajuda será criada';
            else {
                $dados = ['transacao' => $nova, 'ativo' => 1];
                foreach (['pt', 'en', 'es'] as $i => $lg) { $dados['titulo_' . $lg] = $d['titulo'][$i]; $dados['texto_' . $lg] = "<!-- $marca -->" . $d['texto'][$lg] . "<!-- /$marca -->"; }
                MigracaoCrud::inserir($u, 'ajuda_transacoes', $dados);
                $info[$nova] = 'ajuda criada';
            }
        }
        $rel['ajuda'][$alvo] = $info;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['ajuda']['erro'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
