<?php
declare(strict_types=1);

/*
 * Migração 435 (02/12/2026) — Configuração de IA por empresa e "Meu plano da semana" na Home.
 * Em cada empresa (banco g*_dbp com usuários):
 *   1. database/435_ia_config_plano_semana.sql — ia_config (IA ligada, modelo, plano ligado, e-mail do plano, piloto), histórico,
 *      plano_semana (+ feedback e preferência de e-mail), views e procedures;
 *   2. prompt PLANO_SEMANA em ia_prompts (Setup › Prompts de IA; se já existir, é mantido: pode ter sido editado);
 *   2b. sp_alertas_email_novos (343) regravada com a exceção do alerta do plano da semana (nunca vira e-mail);
 *   3. --piloto=admin,usuario2: o plano fica só para estes logins (PLANO_USUARIOS); sem --piloto a lista não é mexida.
 * Universal: serviço PLANO_SEMANA no orquestrador (trilha 3, a cada 10 min, de segunda a sexta, das 05:30 às 20:00).
 * Nada muda no comportamento da IA: a empresa continua com a IA ligada e o modelo padrão do sistema até o ADMINISTRADOR mudar em
 * Administração › Consumo de IA › Configuração. O e-mail do plano começa desligado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-435-ia-config-plano.php [--simular] [--banco=gcrown_dbp[,outro]] [--piloto=admin]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$soBancos = null; $piloto = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--banco=')) $soBancos = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
    if (str_starts_with($a, '--piloto=')) $piloto = array_values(array_filter(array_map('trim', explode(',', substr($a, 9)))));
}
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '435', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// prompt PLANO_SEMANA (versão atual e a v1) em database/435_prompt_plano_semana.php
$prompts = require dirname(__DIR__) . '/database/435_prompt_plano_semana.php';
$prompt = $prompts['atual'];

// ---------------------------------------------------------------- universal: serviço do orquestrador
try {
    $u = GreenPortalDatabase::connect($env, $bancoUniversal, 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $servico = ['codigo' => 'PLANO_SEMANA', 'nome' => 'Meu plano da semana (Home)', 'trilha' => 3, 'ordem' => 35, 'ativo' => 1, 'script' => 'scripts/plano-semana-worker.php',
        'argumentos' => null, 'intervalo_min' => 10, 'horario' => null, 'dias_semana' => '1,2,3,4,5', 'janela_inicio' => '05:30:00', 'janela_fim' => '20:00:00', 'limite_seg' => 900,
        'descricao' => 'Monta o plano da semana de cada usuário (segunda) e atualiza de terça a sexta quando as pendências mudam; com a IA da empresa (migração 435).'];
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe (migração 352): o serviço PLANO_SEMANA não foi cadastrado.';
    elseif (MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'PLANO_SEMANA'])) $rel['universal']['orq_servicos'] = 'PLANO_SEMANA já cadastrado (mantido)';
    elseif ($simular) $rel['universal']['orq_servicos'] = 'PLANO_SEMANA será cadastrado (trilha 3, ordem 35, a cada 10 min, segunda a sexta, 05:30 às 20:00)';
    else {
        $cols = MigracaoCrud::colunas($u, 'orq_servicos');
        MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip($cols)));
        $rel['universal']['orq_servicos'] = 'PLANO_SEMANA cadastrado (trilha 3, ordem 35, a cada 10 min, segunda a sexta, 05:30 às 20:00)';
    }
    if (!is_file(dirname(__DIR__) . '/scripts/plano-semana-worker.php')) $rel['avisos'][] = 'scripts/plano-semana-worker.php não encontrado';
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios') AND TABLE_SCHEMA LIKE 'g%\\_dbp'
    GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4 ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && $b !== 'glegislacao_dbp' && ($soBancos === null || in_array(strtolower((string)$b), $soBancos, true))));
if ($soBancos !== null && count($bancos) !== count($soBancos)) $rel['avisos'][] = 'banco(s) não encontrado(s): ' . implode(', ', array_diff($soBancos, array_map('strtolower', $bancos)));
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/435_ia_config_plano_semana.sql');
$blocos = array_values(array_filter(array_map('trim', preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== '' && !preg_match('/^(--[^\n]*\n?)+$/', $b)));

foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $existia = MigracaoCrud::existe($pdo, 'ia_config');
        if ($simular) $info['objetos'] = $existia ? 'já instalados (serão regravados: views e procedures)' : 'serão criados (' . count($blocos) . ' comandos)';
        else {
            $tem343 = MigracaoCrud::existe($pdo, 'alertas_email_controle');
            foreach ($blocos as $b) {
                // tira os comentários de cabeçalho do primeiro bloco
                $b = trim((string)preg_replace('/^(--[^\n]*\n)+/', '', $b));
                if ($b === '') continue;
                if (!$tem343 && str_contains($b, 'sp_alertas_email_novos')) continue; // sem a 343, não há alertas por e-mail
                $pdo->exec($b);
            }
            $info['alertas_email'] = $tem343 ? 'alerta do plano da semana nunca vira e-mail (sp_alertas_email_novos regravada)' : 'banco sem a 343 (sem alertas por e-mail)';
            $info['objetos'] = $existia ? 'regravados (views e procedures; tabelas e configuração mantidas)' : 'criados';
        }
        // prompt
        if (!MigracaoCrud::existe($pdo, 'ia_prompts')) $info['prompt'] = 'AVISO: o banco não tem ia_prompts (migração 142): o plano sai sem o texto da IA';
        else {
            $s = $pdo->prepare('SELECT COUNT(*) FROM ia_prompts WHERE codigo = ?'); $s->execute([$prompt['codigo']]); $tem = (int)$s->fetchColumn() > 0; $s->closeCursor();
            if ($tem) $info['prompt'] = 'PLANO_SEMANA já existia (mantido, pode ter sido editado)';
            elseif ($simular) $info['prompt'] = 'PLANO_SEMANA será incluído';
            else {
                $pdo->prepare('INSERT INTO ia_prompts (codigo, nome_pt, nome_en, nome_es, prompt_pt, prompt_en, prompt_es) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$prompt['codigo'], $prompt['nome'][0], $prompt['nome'][1], $prompt['nome'][2], $prompt['pt'], $prompt['en'], $prompt['es']]);
                $info['prompt'] = 'PLANO_SEMANA incluído';
            }
        }
        // usuários que o serviço vai atender (ativos, que entraram no portal nos últimos 30 dias)
        $colsU = MigracaoCrud::colunas($pdo, 'usuarios');
        if (in_array('ultimo_acesso', $colsU, true)) {
            $s = $pdo->query('SELECT COUNT(*) AS ativos, SUM(ultimo_acesso >= NOW() - INTERVAL 30 DAY) AS recentes FROM usuarios WHERE ativo = 1');
            $c = $s->fetch(PDO::FETCH_ASSOC) ?: []; $s->closeCursor();
            $info['usuarios'] = (int)($c['ativos'] ?? 0) . ' ativos; ' . (int)($c['recentes'] ?? 0) . ' entraram no portal nos últimos 30 dias (o serviço só monta o plano para estes)';
        }
        // piloto
        if ($piloto !== null) {
            $ids = []; $nomes = [];
            foreach ($piloto as $login) {
                $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1, 0)'); $s->execute(['usuarios', json_encode(['userid' => $login], JSON_UNESCAPED_UNICODE)]);
                $r = $s->fetch(PDO::FETCH_ASSOC) ?: null; while ($s->nextRowset()) {} $s->closeCursor();
                if ($r && strcasecmp((string)$r['userid'], $login) === 0) { $ids[] = (int)$r['codusuario']; $nomes[] = $login . ' (' . (int)$r['codusuario'] . ')'; }
                else $rel['avisos'][] = "$banco: login $login não encontrado (fica fora do piloto)";
            }
            if (!$ids) $info['piloto'] = 'nenhum login do piloto encontrado: lista não alterada';
            elseif ($simular) $info['piloto'] = 'plano só para: ' . implode(', ', $nomes);
            else {
                $s = $pdo->prepare('CALL sp_ia_config_salvar(?, ?, ?, ?, ?)');
                $s->execute(['PLANO_USUARIOS', implode(',', $ids), 'Piloto da migração 435', $ids[0], 'migração 435']);
                while ($s->nextRowset()) {} $s->closeCursor();
                $info['piloto'] = 'plano só para: ' . implode(', ', $nomes);
            }
        } elseif (!$simular || $existia) {
            try { $c = $pdo->query('SELECT * FROM vw_ia_config')->fetch(PDO::FETCH_ASSOC) ?: []; $info['configuracao'] = $c; } catch (Throwable) {}
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
$rel['depois'] = [
    'Administração › Consumo de IA › Configuração: IA ligada, modelo e plano da semana (só o ADMINISTRADOR altera).',
    'Home › Meu plano da semana: aparece para os usuários do plano no próximo carregamento da Home.',
    'Serviço PLANO_SEMANA: roda pelo orquestrador (trilha 3); para testar já: php scripts\\plano-semana-worker.php --banco=gcrown_dbp --forcar',
];
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($rel['ok'] ? 0 : 1);
