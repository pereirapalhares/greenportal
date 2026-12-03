<?php
declare(strict_types=1);

/*
 * Fase 2 da Luxottica Sumaré (02/12/2026): o banco gluxotticasumare_dbp existe VAZIO (0 tabelas, views, rotinas, gatilhos e eventos),
 * e o worker da migração só cria a estrutura (cópia do gmodelo) quando o banco NÃO existe. Este script apaga o banco
 * somente se ele continuar totalmente vazio; com qualquer objeto dentro, não faz nada.
 * Mesma conexão do worker (GPT_DB_* do .env).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\sumare-remover-banco-vazio.php            (só confere)
 *      ... --aplicar                                                                        (apaga, se vazio)
 *      ... --aplicar --sem-dados   apaga também se o banco só tiver estrutura e NENHUMA linha em nenhuma tabela
 *                                  (sobra de uma cópia do gmodelo que parou no meio, ex.: solicitação 12)
 *      ... --aplicar --solicitacao=13   apaga se o banco foi criado pela solicitação informada e ela terminou em ERRO
 *                                  na criação da estrutura (PROVISIONAR_DESTINO): a tabela mais antiga do banco é de
 *                                  depois do início da solicitação e nenhuma solicitação para este banco terminou bem.
 *                                  As tabelas com linhas (gravadas pelos serviços do portal depois da falha) são listadas.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

const BANCO = 'gluxotticasumare_dbp';
$aplicar = in_array('--aplicar', $argv ?? [], true);
$semDados = in_array('--sem-dados', $argv ?? [], true);
$sol = 0;
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--solicitacao=')) $sol = (int)substr($a, 14);
$env = GreenPortalDatabase::env();
$rel = ['banco' => BANCO, 'modo' => $aplicar ? 'APLICAR' : 'CONFERIR (nada é apagado)'];
try {
    $pdo = new PDO('mysql:host=' . ($env['GPT_DB_HOST'] ?? '127.0.0.1') . ';port=' . ($env['GPT_DB_PORT'] ?? '3306') . ';charset=utf8mb4',
        (string)($env['GPT_DB_USERNAME'] ?? ''), (string)($env['GPT_DB_PASSWORD'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'); $q->execute([BANCO]);
    if (!(int)$q->fetchColumn()) { $rel['resultado'] = 'o banco não existe (ok: o worker vai criá-lo)'; }
    else {
        $q = $pdo->prepare("SELECT
            (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = :b) +
            (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = :b) +
            (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = :b) +
            (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = :b) AS objetos");
        $q->execute([':b' => BANCO]);
        $obj = (int)$q->fetchColumn();
        $rel['objetos_no_banco'] = $obj;
        $linhas = 0; $comLinhas = [];
        if ($obj > 0) {
            $q = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"); $q->execute([BANCO]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $t) {
                $c = (int)$pdo->query('SELECT COUNT(*) FROM `' . BANCO . '`.`' . str_replace('`', '``', (string)$t) . '`')->fetchColumn();
                $linhas += $c; if ($c > 0) $comLinhas[(string)$t] = $c;
            }
            $rel['linhas_nas_tabelas'] = $linhas;
            if ($comLinhas) $rel['tabelas_com_linhas'] = $comLinhas;
        }
        $daSolicitacao = false;
        if ($sol > 0 && $obj > 0) {
            $uni = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
            $q = $pdo->prepare('SELECT status, banco_destino, iniciado_em, erro FROM `' . $uni . '`.migracao_solicitacoes WHERE codsolicitacao = ?'); $q->execute([$sol]);
            $s1 = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            $q = $pdo->prepare('SELECT status FROM `' . $uni . "`.migracao_etapas WHERE codsolicitacao = ? AND codigo = 'PROVISIONAR_DESTINO'"); $q->execute([$sol]);
            $etapa = (string)($q->fetchColumn() ?: '');
            $q = $pdo->prepare('SELECT COUNT(*) FROM `' . $uni . "`.migracao_solicitacoes WHERE banco_destino = ? AND status NOT IN ('ERRO', 'EM_CONSTRUCAO')"); $q->execute([BANCO]);
            $outras = (int)$q->fetchColumn();
            $q = $pdo->prepare("SELECT MIN(CREATE_TIME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"); $q->execute([BANCO]);
            $criado = (string)($q->fetchColumn() ?: '');
            $rel['solicitacao'] = ['codigo' => $sol, 'status' => $s1['status'] ?? null, 'etapa_estrutura' => $etapa, 'iniciada_em' => $s1['iniciado_em'] ?? null,
                'tabela_mais_antiga_criada_em' => $criado, 'outras_solicitacoes_em_andamento_ou_concluidas' => $outras];
            $daSolicitacao = $s1 && strcasecmp((string)$s1['banco_destino'], BANCO) === 0 && $s1['status'] === 'ERRO' && $etapa === 'ERRO'
                && $outras === 0 && $criado !== '' && $criado >= (string)$s1['iniciado_em'];
            $rel['solicitacao']['banco_criado_por_ela'] = $daSolicitacao ? 'sim' : 'não';
        }
        if ($obj > 0 && !($semDados && $linhas === 0) && !$daSolicitacao) $rel['resultado'] = 'NÃO apagado: o banco tem ' . $obj . ' objeto(s) e ' . $linhas . ' linha(s)' . ($linhas === 0 ? ' (só estrutura: use --aplicar --sem-dados)' : '') . '.';
        elseif (!$aplicar) $rel['resultado'] = ($daSolicitacao ? 'criado pela solicitação ' . $sol . ' que falhou' : ($obj ? 'só estrutura, sem dados' : 'vazio')) . ': rode de novo com --aplicar' . ($daSolicitacao ? ' --solicitacao=' . $sol : ($obj ? ' --sem-dados' : '')) . ' para apagar';
        else { $pdo->exec('DROP DATABASE `' . BANCO . '`'); $rel['resultado'] = 'banco apagado (' . ($daSolicitacao ? 'criado pela solicitação ' . $sol . ' que falhou' : ($obj ? 'só estrutura, sem dados' : 'vazio')) . '); agora crie a nova solicitação na Migração geral'; }
    }
} catch (Throwable $e) { $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
