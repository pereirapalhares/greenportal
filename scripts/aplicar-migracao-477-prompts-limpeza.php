<?php
declare(strict_types=1);

/*
 * Migração 477 (10/12/2026) — limpeza dos prompts de IA (pedido do usuário: "pode eliminar os 5 ML_REQUISITO_*").
 *  - EXCLUI os prompts ML_REQUISITO_LICENCA, _MONITORAMENTO, _TREINAMENTO, _INFRAESTRUTURA e _DOCUMENTOS (migração 175, um tipo
 *    de potencial por vez). Nenhuma tela, API, classe ou o serviço de IA os usa: a análise de potenciais usa só ML_REQUISITO_LEGAL
 *    (IaPotencialFila). Conferido no servidor em 10/12.
 *    Antes de excluir, grava uma cópia (prompt + histórico) em storage/backups/477_prompts_excluidos_<banco>.json, para recriar se
 *    preciso. A exclusão é feita pela procedure nova sp_ia_prompt_excluir (histórico do prompt e depois o prompt).
 *    Se alguma OUTRA tabela apontar para ia_prompts (chave estrangeira), a empresa não é alterada e o relatório mostra qual.
 *  - LI_PLANOACAO_DOCUMENTO (evidências do plano de ação da condicionante, api/planodeacao_ia.php; ficou fora da 476 por engano):
 *    acrescenta a frase de proteção contra instrução escondida no documento, só se o texto ainda for o de 09/12 (personalizado fica).
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-477-prompts-limpeza.php [--simular] [--banco=gmodelo_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$bancosFiltro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $bancosFiltro = array_merge($bancosFiltro, explode(',', substr($a, 8)));
$dados = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/477_prompts_limpeza.json'), true);
if (!is_array($dados)) { fwrite(STDERR, "database/477_prompts_limpeza.json não encontrado ou inválido.\n"); exit(1); }
$dirBackup = dirname(__DIR__) . '/storage/backups';
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '477', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'resumo' => ['excluidos' => 0, 'atualizados' => 0, 'mantidos' => 0, 'erros' => 0], 'bancos' => []];

$SP = <<<'PROC477'
CREATE PROCEDURE `sp_ia_prompt_excluir`(IN p_codigo VARCHAR(80), IN p_usuario BIGINT)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_cod BIGINT; DECLARE v_hist INT DEFAULT 0;
    SELECT codprompt INTO v_cod FROM ia_prompts WHERE codigo = p_codigo COLLATE utf8mb4_unicode_ci LIMIT 1;
    IF v_cod IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prompt nao encontrado.'; END IF;
    SELECT COUNT(*) INTO v_hist FROM ia_prompts_historico WHERE codprompt = v_cod;
    DELETE FROM ia_prompts_historico WHERE codprompt = v_cod;
    DELETE FROM ia_prompts WHERE codprompt = v_cod;
    SELECT v_cod AS codprompt, v_hist AS historico_excluido, p_usuario AS excluido_por;
END
PROC477;

foreach (EmpresasBancos::lista($env, $bancosFiltro) as $banco) {
    $info = ['excluir' => [], 'atualizar' => []];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4');
        $q = static function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
        $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1000, 0)'); $s->execute(['vw_ia_prompts_grid', '{}']);
        $atuais = []; foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $atuais[(string)$r['codigo']] = $r; $s->closeCursor();
        $usuario = (int)$pdo->query('SELECT COALESCE(MIN(codusuario), 1) FROM usuarios')->fetchColumn();

        // Impacto: outras tabelas que apontam para ia_prompts (além do histórico)
        $fks = $q("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'ia_prompts' AND TABLE_NAME <> 'ia_prompts_historico'");
        $info['outras_tabelas_que_apontam'] = array_map(static fn($r) => $r['TABLE_NAME'] . '.' . $r['COLUMN_NAME'], $fks);

        // 1. Exclusões
        $backup = [];
        foreach ($dados['excluir'] as $cod) {
            $a = $atuais[$cod] ?? null;
            if (!$a) { $info['excluir'][$cod] = 'não existe nesta empresa'; continue; }
            $hist = $q('SELECT * FROM ia_prompts_historico WHERE codprompt = ?', [(int)$a['codprompt']]);
            $desc = 'versão ' . $a['versao'] . ', ' . ((int)$a['ativo'] ? 'ativo' : 'inativo') . ', histórico ' . count($hist);
            if ($fks) { $info['excluir'][$cod] = 'NÃO excluído (' . $desc . '): outra tabela aponta para ia_prompts'; $rel['resumo']['mantidos']++; continue; }
            if ($simular) { $info['excluir'][$cod] = 'será excluído (' . $desc . ')'; $rel['resumo']['excluidos']++; continue; }
            $backup[$cod] = ['prompt' => $a, 'historico' => $hist];
        }
        if (!$simular && $backup) {
            if (!is_dir($dirBackup)) mkdir($dirBackup, 0775, true);
            $arq = $dirBackup . '/477_prompts_excluidos_' . $banco . '.json';
            if (file_put_contents($arq, json_encode(['banco' => $banco, 'em' => date('Y-m-d H:i:s'), 'prompts' => $backup], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false)
                throw new RuntimeException('não consegui gravar a cópia em ' . $arq . ' (nada foi excluído)');
            $info['copia'] = 'storage/backups/477_prompts_excluidos_' . $banco . '.json';
            $pdo->exec('DROP PROCEDURE IF EXISTS `sp_ia_prompt_excluir`');
            $pdo->exec($SP);
            foreach ($backup as $cod => $b) {
                try {
                    $x = $pdo->prepare('CALL sp_ia_prompt_excluir(?, ?)'); $x->execute([$cod, $usuario]);
                    $r = $x->fetch(PDO::FETCH_ASSOC) ?: []; $x->closeCursor();
                    $info['excluir'][$cod] = 'excluído (histórico: ' . (int)($r['historico_excluido'] ?? 0) . ')'; $rel['resumo']['excluidos']++;
                } catch (Throwable $e) { $info['excluir'][$cod] = 'ERRO: ' . $e->getMessage(); $rel['resumo']['erros']++; $rel['ok'] = false; }
            }
        }

        // 2. Proteção no LI_PLANOACAO_DOCUMENTO
        foreach ($dados['atualizar'] as $cod => $n) {
            $a = $atuais[$cod] ?? null;
            if (!$a) { $info['atualizar'][$cod] = 'não existe nesta empresa'; continue; }
            if ($a['prompt_pt'] === $n['pt'] && $a['prompt_en'] === $n['en'] && $a['prompt_es'] === $n['es']) { $info['atualizar'][$cod] = 'já está com o texto novo'; continue; }
            if (md5($a['prompt_pt'] . "\0" . $a['prompt_en'] . "\0" . $a['prompt_es']) !== $n['base_md5']) { $info['atualizar'][$cod] = 'personalizado nesta empresa (versão ' . $a['versao'] . '): mantido'; $rel['resumo']['mantidos']++; continue; }
            if ($simular) { $info['atualizar'][$cod] = 'será atualizado (versão ' . $a['versao'] . ' → ' . ((int)$a['versao'] + 1) . ')'; $rel['resumo']['atualizados']++; continue; }
            try {
                $u = $pdo->prepare('CALL sp_ia_prompt_atualizar(?, ?, ?, ?, ?)');
                $u->execute([(int)$a['codprompt'], $n['pt'], $n['en'], $n['es'], $usuario]);
                $v = (int)($u->fetch(PDO::FETCH_ASSOC)['versao'] ?? 0); $u->closeCursor();
                $info['atualizar'][$cod] = 'atualizado (versão ' . $v . ')'; $rel['resumo']['atualizados']++;
            } catch (Throwable $e) { $info['atualizar'][$cod] = 'ERRO: ' . $e->getMessage(); $rel['resumo']['erros']++; $rel['ok'] = false; }
        }
    } catch (Throwable $e) { $info['erro'] = $e->getMessage(); $rel['ok'] = false; $rel['resumo']['erros']++; }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
