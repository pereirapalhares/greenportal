<?php
declare(strict_types=1);

/*
 * Crown (17/12/2026, teste de usabilidade, pedido do usuário "pode apagar da crown os registros de testes"): apaga os registros
 * de TESTE achados pelo diagnóstico (scripts/diag-registros-teste.php, lote lg864). Lista fechada, escolhida à mão — as NCs e
 * causas com "teste" são ensaios reais (teste hidrostático, Fit Test, verniz...) e NÃO entram.
 * Grupos (cada um numa transação; se um falhar, só ele volta):
 *   1. Fornecedores de teste 65, 66, 483, 666 e funcionários de teste (os desses fornecedores e os de nome de teste listados),
 *      com tudo o que aponta para eles (tabelas com a coluna codfuncionario / codfornecedor e chaves estrangeiras);
 *   2. Eventos da agenda dos testes do Claude / IA / GREENPORTAL (24; o "Teste de Isolação Epis da subestação" é real e fica);
 *   3. Controle de documentos "TESTE GREENPORTAL - Controle de transportadores" (documentos 190, content_documents 67), análises
 *      da IA de teste (ged_analises_ia 3 a 8), envelopes de assinatura de teste (1 e 2) e o item da reavaliação que aponta para o controle;
 *   4. Gestão de pendências "Teste Nathalia Corporativo" (2) e listas de distribuição de NC "EMPRESA TESTE FORNECEDORES" (18) e "teste...." (19);
 *   5. Usuários de teste (10580, 12586, 12590) e os logins dos fornecedores de teste: DESATIVADOS (não apagados: têm histórico e auditoria);
 *      roda primeiro; depois o vínculo do login com o fornecedor apagado fica vazio.
 * lg866: as NCs ligadas aos fornecedores de teste (nc_*) NÃO são apagadas aqui (têm plano, eficácia e anexos em outras tabelas):
 *   o relatório lista os códigos para excluir pela tela de Não conformidades.
 * Antes de apagar, cada linha vai para storage/backups/crown-registros-teste-AAAAMMDD-HHMMSS.json (dá para restaurar).
 * Uso: php scripts\crown-apagar-registros-teste.php [--simular] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$banco = 'gcrown_dbp';
foreach ($argv ?? [] as $a) if (str_starts_with($a, '--banco=')) $banco = strtolower(substr($a, 8));
$rel = ['ok' => true, 'banco' => $banco, 'modo' => $simular ? 'SIMULACAO (nada é gravado)' : 'APLICAR', 'grupos' => []];

const FORNECEDORES = [65, 66, 483, 666];
const FUNCIONARIOS_NOME = [7, 8, 380, 381, 382, 383, 384, 385, 1233];
const AGENDA = [633409, 2068924, 4801914, 4801915, 4801916, 4801917, 4801918, 4945289, 4945291, 4945296, 4945297, 4945299, 4945326, 4945327, 4945329,
    4945331, 4945332, 4945333, 4945345, 4945346, 4945347, 4945348, 4945350, 4945351];
const USUARIOS = [10580, 12586, 12590];
const NUNCA = ['usuarios', 'logs_auditoria', 'alertas', 'green_tasks', 'green_task_history', 'lei_reavaliacao', 'nc_indicacao_ocorrencia', 'nc_causas'];

try {
    $p = GreenPortalDatabase::connect(GreenPortalDatabase::env(), $banco, 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if ($banco !== 'gcrown_dbp') throw new RuntimeException('a lista é da Crown (gcrown_dbp)');
    $tabelasCom = static function (string $col) use ($p): array {
        $s = $p->prepare("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' AND LOWER(c.COLUMN_NAME) = ?");
        $s->execute([strtolower($col)]); return $s->fetchAll(PDO::FETCH_KEY_PAIR);
    };
    $fks = [];
    foreach ($p->query('SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $f)
        $fks[strtolower($f['REFERENCED_TABLE_NAME'])][] = $f;
    $backup = [];
    $conta = [];
    // Apaga as linhas de $t com $col IN ($ids), antes as filhas pelas chaves estrangeiras (recursivo), guardando tudo no backup
    $apagar = static function (string $t, string $col, array $ids, int $nivel = 0) use (&$apagar, $p, $fks, &$backup, &$conta, $simular): void {
        $ids = array_values(array_unique(array_filter($ids, static fn($v) => $v !== null && $v !== '')));
        if (!$ids) return;
        if (strtolower($t) === 'usuarios') {   // login de fornecedor de teste: só tira o vínculo (o usuário é desativado no grupo 5)
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $s = $p->prepare("SELECT codusuario, `$col` FROM usuarios WHERE `$col` IN ($ph)"); $s->execute($ids); $l = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            if ($l) { $backup['usuarios_vinculo_' . $col] = $l; $conta['usuarios (vínculo ' . $col . ' limpo)'] = count($l); if (!$simular) { $u = $p->prepare("UPDATE usuarios SET `$col` = NULL WHERE `$col` IN ($ph)"); $u->execute($ids); } }
            return;
        }
        if (in_array(strtolower($t), NUNCA, true)) throw new RuntimeException("chegou em $t.$col (" . implode(',', array_slice($ids, 0, 5)) . '): não apago essa tabela; grupo cancelado');
        if ($nivel > 6) throw new RuntimeException("cadeia de chaves muito longa em $t");
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $s = $p->prepare("SELECT * FROM `$t` WHERE `$col` IN ($ph)"); $s->execute($ids); $linhas = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!$linhas) return;
        foreach ($fks[strtolower($t)] ?? [] as $f) {
            if (strcasecmp($f['TABLE_NAME'], $t) === 0) continue;
            $vals = array_map(static fn($l) => $l[$f['REFERENCED_COLUMN_NAME']] ?? null, $linhas);
            $apagar($f['TABLE_NAME'], $f['COLUMN_NAME'], $vals, $nivel + 1);
        }
        foreach ($linhas as $l) $backup[$t][] = $l;
        $conta[$t] = ($conta[$t] ?? 0) + count($linhas);
        if (!$simular) { $d = $p->prepare("DELETE FROM `$t` WHERE `$col` IN ($ph)"); $d->execute($ids); }
    };
    $col = static function (string $t, string $c) use ($p): ?string {
        $s = $p->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND LOWER(COLUMN_NAME) = ?'); $s->execute([$t, strtolower($c)]);
        $r = $s->fetchColumn(); return $r === false ? null : (string)$r;
    };
    $grupo = static function (string $nome, callable $fn) use (&$rel, &$conta, $p, $simular): void {
        $conta = [];
        $p->beginTransaction();
        try { $extra = $fn(); if ($simular) $p->rollBack(); else $p->commit(); $rel['grupos'][$nome] = ['linhas' => $conta] + ($extra ?: []); }
        catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); $rel['ok'] = false; $rel['grupos'][$nome] = ['erro' => $e->getMessage(), 'nada_gravado' => true]; }
    };

    // 5. Usuários de teste e logins dos fornecedores de teste: desativar
    $grupo('5_usuarios_desativar', static function () use ($p, $col, $simular) {
        $ids = USUARIOS;
        $cf = $col('usuarios', 'codfornecedor');
        if ($cf) { $s = $p->prepare("SELECT codusuario FROM usuarios WHERE `$cf` IN (" . implode(',', FORNECEDORES) . ')'); $s->execute(); $ids = array_merge($ids, array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN))); }
        $ids = array_values(array_unique($ids));
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $s = $p->prepare("SELECT codusuario, nome FROM usuarios WHERE ativo = 1 AND codusuario IN ($ph)"); $s->execute($ids); $at = $s->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!$simular && $at) { $u = $p->prepare('UPDATE usuarios SET ativo = 0 WHERE codusuario IN (' . implode(',', array_fill(0, count($at), '?')) . ')'); $u->execute(array_keys($at)); }
        return ['desativados' => $at];
    });

    // 1. Fornecedores e funcionários de teste
    $grupo('1_fornecedores_funcionarios', static function () use ($p, $apagar, $tabelasCom, $col) {
        $ph = implode(',', array_fill(0, count(FORNECEDORES), '?'));
        $cf = $col('fo_funcionarios', 'codfornecedor');
        $func = FUNCIONARIOS_NOME;
        if ($cf) { $s = $p->prepare("SELECT CODFUNCIONARIO FROM fo_funcionarios WHERE `$cf` IN ($ph)"); $s->execute(FORNECEDORES); $func = array_merge($func, array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN))); }
        $func = array_values(array_unique($func));
        $s = $p->prepare('SELECT codfornecedor, razaosocial FROM fo_fornecedores WHERE codfornecedor IN (' . $ph . ')'); $s->execute(FORNECEDORES);
        $nomes = $s->fetchAll(PDO::FETCH_KEY_PAIR);
        $fn = []; if ($func) { $s = $p->prepare('SELECT CODFUNCIONARIO, NOME FROM fo_funcionarios WHERE CODFUNCIONARIO IN (' . implode(',', array_fill(0, count($func), '?')) . ')'); $s->execute($func); $fn = $s->fetchAll(PDO::FETCH_KEY_PAIR); }
        foreach ($tabelasCom('codfuncionario') as $t => $c) if (!in_array(strtolower($t), ['fo_funcionarios', ...NUNCA], true)) $apagar($t, $c, $func);
        $apagar('fo_funcionarios', 'CODFUNCIONARIO', $func);
        $ncs = [];
        foreach ($tabelasCom('codfornecedor') as $t => $c) {
            if (str_starts_with(strtolower($t), 'nc_')) {   // NC: não apaga; lista para a tela de NC
                if (strtolower($t) === 'nc_indicacao_ocorrencia') { $s = $p->prepare("SELECT CODOCORRENCIA, IDENTIFICACAO FROM nc_indicacao_ocorrencia WHERE `$c` IN ($ph)"); $s->execute(FORNECEDORES); $ncs = $s->fetchAll(PDO::FETCH_KEY_PAIR); }
                continue;
            }
            if (!in_array(strtolower($t), ['fo_fornecedores', 'fo_funcionarios', ...NUNCA], true)) $apagar($t, $c, FORNECEDORES);
        }
        $apagar('fo_fornecedores', 'codfornecedor', FORNECEDORES);
        return ['fornecedores' => $nomes, 'funcionarios' => $fn, 'ncs_mantidas_para_decidir' => $ncs];
    });
    // 2. Agenda
    $grupo('2_agenda', static function () use ($apagar) { $apagar('agenda_eventos', 'codeventoagenda', AGENDA); return []; });
    // 3. Controle de documentos, análises da IA, envelopes e item da reavaliação
    $grupo('3_documentos', static function () use ($p, $apagar, $tabelasCom, $col) {
        $apagar('content_documents', 'coddocumento', [67]);
        $apagar('documentos', 'CODDOCUMENTO', [190]);
        $apagar('ged_analises_ia', 'codanalise', [3, 4, 5, 6, 7, 8]);
        foreach ($tabelasCom('codenvelope') as $t => $c) if (strtolower($t) !== 'doc_assinatura_envelopes') $apagar($t, $c, [1, 2]);
        $apagar('doc_assinatura_envelopes', 'codenvelope', [1, 2]);
        $apagar('lei_reavaliacao_itens', 'codbusca', [94503]);
        return [];
    });
    // 4. Gestão de pendências e listas de distribuição de NC
    $grupo('4_pendencias_listas', static function () use ($apagar) {
        $apagar('pendencias_gestao', 'CODGESTAO', [2]);
        $apagar('nc_listadistribuicao', 'CODLISTA', [18, 19]);
        return [];
    });
    $rel['total_linhas_apagadas'] = array_sum(array_map(static fn($g) => array_sum($g['linhas'] ?? []), $rel['grupos']));
    if (!$simular && $backup) {
        $dir = dirname(__DIR__) . '/storage/backups'; if (!is_dir($dir)) mkdir($dir, 0775, true);
        $arq = $dir . '/crown-registros-teste-' . date('Ymd-His') . '.json';
        file_put_contents($arq, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $rel['backup'] = 'storage/backups/' . basename($arq);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
