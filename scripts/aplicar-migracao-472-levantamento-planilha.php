<?php
declare(strict_types=1);

/*
 * Migração 472 (09/12/2026): Manutenção Legal › Levantamento por planilha (classes/LevantamentoPlanilha.php).
 * 1. Em cada banco de empresa: tabelas ml_levant, ml_levant_resposta, ml_levant_unidade, ml_levant_proposta e as views
 *    vw_ml_levant* (a de propostas traz o código e o começo do texto da lei do glegislacao_dbp).
 * 2. Em cada banco de empresa: os prompts LEG_LEVANTAMENTO_PROPOR e LEG_LEVANTAMENTO_AJUSTAR em ia_prompts (Configurações ›
 *    Prompts de IA), só se ainda não existirem (prompt editado na tela fica como está; --substituir troca).
 * 3. Menu Manutenção Legal › Levantamento por planilha (LEGISLACAO_LEVANTAMENTO_PLANILHA, depois de Perguntas de aplicabilidade;
 *    só o ADMINISTRADOR) e a ajuda da tela.
 * Nenhum requisito é alterado aqui. Pode ser executada mais de uma vez.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-472-levantamento-planilha.php [--simular] [--substituir] [--banco=gcrown_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$substituir = in_array('--substituir', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_merge($filtro, explode(',', substr($a, 8)));
$env = GreenPortalDatabase::env();
$leg = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
$prompts = require dirname(__DIR__) . '/database/472_prompts_levantamento.php';
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
$ddl = [
    "CREATE TABLE IF NOT EXISTS `ml_levant` (`CODLEVANT` INT NOT NULL AUTO_INCREMENT, `ARQUIVO` VARCHAR(255) NULL, `USUARIO` VARCHAR(150) NULL, `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `SITUACAO` VARCHAR(20) NOT NULL DEFAULT 'EM_ANALISE', `UNIDADES` INT NOT NULL DEFAULT 0, `RESPOSTAS` INT NOT NULL DEFAULT 0, PRIMARY KEY (`CODLEVANT`)) $t",
    "CREATE TABLE IF NOT EXISTS `ml_levant_resposta` (`CODLEVANTRESP` INT NOT NULL AUTO_INCREMENT, `CODLEVANT` INT NOT NULL, `CODUNIDADE` INT NOT NULL, `CODAPLICABPERGUNTA` BIGINT NOT NULL,
      `GRUPO` VARCHAR(80) NULL, `RESPOSTA` CHAR(1) NOT NULL, `OBSERVACAO` VARCHAR(2000) NULL, PRIMARY KEY (`CODLEVANTRESP`), UNIQUE KEY `ux_mlr` (`CODLEVANT`, `CODUNIDADE`, `CODAPLICABPERGUNTA`)) $t",
    "CREATE TABLE IF NOT EXISTS `ml_levant_unidade` (`CODLEVANTUN` INT NOT NULL AUTO_INCREMENT, `CODLEVANT` INT NOT NULL, `CODUNIDADE` INT NOT NULL, `SITUACAO` VARCHAR(20) NOT NULL DEFAULT 'PENDENTE',
      `PROMPT` VARCHAR(40) NULL, `RESUMO` TEXT NULL, `ERRO` VARCHAR(1000) NULL, `ANALISADO_EM` DATETIME NULL, PRIMARY KEY (`CODLEVANTUN`), UNIQUE KEY `ux_mlu` (`CODLEVANT`, `CODUNIDADE`)) $t",
    "CREATE TABLE IF NOT EXISTS `ml_levant_proposta` (`CODLEVANTPROP` INT NOT NULL AUTO_INCREMENT, `CODLEVANT` INT NOT NULL, `CODUNIDADE` INT NOT NULL, `ACAO` VARCHAR(10) NOT NULL,
      `CODLEGISLACAO` INT NOT NULL, `SUBSTITUI` INT NULL, `NORMA` VARCHAR(80) NULL, `MOTIVO` VARCHAR(1000) NULL, `DECISAO` VARCHAR(12) NOT NULL DEFAULT 'PENDENTE',
      `DECIDIDO_POR` VARCHAR(150) NULL, `DECIDIDO_EM` DATETIME NULL, `RESULTADO` VARCHAR(500) NULL, PRIMARY KEY (`CODLEVANTPROP`), KEY `ix_mlp` (`CODLEVANT`, `CODUNIDADE`)) $t",
    "CREATE OR REPLACE VIEW `vw_ml_levant` AS SELECT * FROM `ml_levant`",
    "CREATE OR REPLACE VIEW `vw_ml_levant_resposta` AS SELECT * FROM `ml_levant_resposta`",
    "CREATE OR REPLACE VIEW `vw_ml_levant_unidade` AS SELECT x.*, u.`DSCUNIDADE`,
       (SELECT COUNT(*) FROM `ml_levant_proposta` p WHERE p.`CODLEVANT` = x.`CODLEVANT` AND p.`CODUNIDADE` = x.`CODUNIDADE` AND p.`DECISAO` = 'PENDENTE') AS `PENDENTES`
       FROM `ml_levant_unidade` x LEFT JOIN `unidades` u ON u.`CODUNIDADE` = x.`CODUNIDADE`",
    "CREATE OR REPLACE VIEW `vw_ml_levant_proposta` AS SELECT p.*, CONVERT(l.`CODIGO` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `CODIGO`,
       CONVERT(LEFT(l.`PADRAO`, 300) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `PADRAO`, CONVERT(s.`CODIGO` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `SUBSTITUI_CODIGO`
       FROM `ml_levant_proposta` p LEFT JOIN `$leg`.`legislacao` l ON l.`CODLEGISLACAO` = p.`CODLEGISLACAO` LEFT JOIN `$leg`.`legislacao` s ON s.`CODLEGISLACAO` = p.`SUBSTITUI`",
];
$rel = ['ok' => true, 'migracao' => '472', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
foreach (EmpresasBancos::lista($env, $filtro) as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $tem = static fn(string $x): bool => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($x))->fetchColumn();
        foreach (['legislacaoxempresa', 'legislacaoxempresa_inativos', 'ia_prompts'] as $x) if (!$tem($x)) { $info['ignorado'] = "sem a tabela $x"; break; }
        if (isset($info['ignorado'])) { $rel['bancos'][$banco] = $info; continue; }
        $info['tabelas'] = $tem('ml_levant_proposta') ? 'já existem (regrava as views)' : ($simular ? 'serão criadas' : 'criadas');
        if (!$simular) foreach ($ddl as $sql) $pdo->exec($sql);
        foreach ($prompts as $codigo => $pr) {
            $s = $pdo->prepare('SELECT codprompt FROM ia_prompts WHERE codigo = ?'); $s->execute([$codigo]); $cod = (int)$s->fetchColumn(); $s->closeCursor();
            if ($cod && !$substituir) { $info['prompts'][$codigo] = 'já existe (mantido)'; continue; }
            if ($simular) { $info['prompts'][$codigo] = $cod ? 'será substituído' : 'será incluído'; continue; }
            if ($cod) { $s = $pdo->prepare('CALL sp_ia_prompt_atualizar(?, ?, ?, ?, ?)'); $s->execute([$cod, $pr['pt'], $pr['en'], $pr['es'], 1]); $s->closeCursor(); $info['prompts'][$codigo] = 'substituído'; }
            else { MigracaoCrud::inserir($pdo, 'ia_prompts', ['codigo' => $codigo, 'nome_pt' => $pr['nome'][0], 'nome_en' => $pr['nome'][1], 'nome_es' => $pr['nome'][2], 'prompt_pt' => $pr['pt'], 'prompt_en' => $pr['en'], 'prompt_es' => $pr['es'], 'versao' => 1, 'ativo' => 1]); $info['prompts'][$codigo] = 'incluído'; }
        }
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}

try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $ref = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'LEGISLACAO_PERGUNTAS_APLICAB']);
    if (!$ref) throw new RuntimeException('LEGISLACAO_PERGUNTAS_APLICAB não existe no universal (aplicar a 468)');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'MANUTENCAO_LEGAL', 'codigo' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA', 'label' => 'Levantamento por planilha',
        'label_pt' => 'Levantamento por planilha', 'label_en' => 'Spreadsheet survey', 'label_es' => 'Levantamiento por planilla', 'url' => '/principal/manutencaolegal_levantamento_planilha.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 67) + 1, 'icone' => 'bi-file-earmark-spreadsheet', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA']);
    if ($simular) $rel['menu'] = $existe ? 'já existe' : 'será criado em Manutenção Legal, depois de Perguntas de aplicabilidade';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    $tit = ['Levantamento por planilha', 'Spreadsheet survey', 'Levantamiento por planilla'];
    $txt = [
        '<p>Levantamento dos requisitos legais de uma empresa a partir de uma <strong>planilha</strong> com as perguntas-chave respondidas por unidade. Só o administrador do Green usa.</p><ol><li><strong>Baixar modelo</strong>: escolha a empresa; o Excel vem com uma linha por unidade e pergunta-chave aprovada (Manutenção Legal › Perguntas de aplicabilidade), já com as respostas do Questionário de aplicabilidade, se houver. Preencha <em>Resposta</em> (Sim, Não ou Não sei) e, se quiser, a <em>Observação</em> (ex.: "2 prensas e 1 caldeira"), que ajuda a IA a escolher a versão da norma. Não mude as colunas.</li><li><strong>Enviar planilha</strong>: o sistema confere linha a linha (unidade, pergunta, resposta) e aponta os erros; nada é gravado enquanto houver erro, e nada de IA é usado.</li><li><strong>Analisar com IA</strong>: uma unidade por vez, com o limite de IA da empresa. Se a unidade ainda não tem requisitos destas normas, a IA propõe (prompt <em>Levantamento por planilha: propor requisitos</em>); se já tem, propõe só os ajustes (prompt <em>ajustar requisitos existentes</em>). Os dois ficam em Configurações › Prompts de IA da empresa. A IA só pode escolher entre as versões das normas do catálogo e os requisitos que a unidade já tem dessas normas.</li><li><strong>Revisar e aplicar</strong>: cada proposta mostra a ação (<em>Incluir</em>, <em>Trocar versão</em>, <em>Inativar</em> ou <em>Manter</em>), a lei, a norma e o motivo. Marque as que concorda e clique em <em>Aplicar marcadas</em>; <em>Recusar marcadas</em> guarda a recusa (a IA recebe as recusas na próxima análise). Inativar usa os Requisitos inativados (histórico e evidências preservados; dá para reativar). Uma lei que estava inativada é reativada em vez de incluída de novo.</li></ol><p>Quando não sobra proposta pendente numa unidade, as respostas Sim/Não vão para o Questionário de aplicabilidade dela.</p>',
        '<p>Survey of a company\'s legal requirements from a <strong>spreadsheet</strong> with the key questions answered per unit. Only the Green administrator uses it.</p><ol><li><strong>Download template</strong>: choose the company; the Excel has one row per unit and approved key question, already with the Applicability questionnaire answers, if any. Fill in <em>Answer</em> (Yes, No or Don\'t know) and, optionally, the <em>Note</em> (e.g. "2 presses and 1 boiler"), which helps the AI choose the version of the standard. Do not change the columns.</li><li><strong>Upload spreadsheet</strong>: the system checks each row (unit, question, answer) and lists the errors; nothing is saved while there are errors, and no AI is used.</li><li><strong>Analyze with AI</strong>: one unit at a time, with the company\'s AI limit. If the unit has no requirements from these standards yet, the AI proposes them; if it does, it proposes only the adjustments. Both prompts are in the company\'s Settings › AI prompts. The AI can only choose among the catalog versions of the standards and the requirements the unit already has from them.</li><li><strong>Review and apply</strong>: each proposal shows the action (<em>Add</em>, <em>Replace version</em>, <em>Deactivate</em> or <em>Keep</em>), the law, the standard and the reason. Check the ones you agree with and click <em>Apply checked</em>; <em>Reject checked</em> keeps the rejection (the AI receives it in the next analysis). Deactivating uses Deactivated requirements (history and evidence kept; it can be reactivated). A law that was deactivated is reactivated instead of added again.</li></ol><p>When a unit has no pending proposal left, its Yes/No answers go to its Applicability questionnaire.</p>',
        '<p>Levantamiento de los requisitos legales de una empresa a partir de una <strong>planilla</strong> con las preguntas clave respondidas por unidad. Solo el administrador de Green la usa.</p><ol><li><strong>Bajar modelo</strong>: elija la empresa; el Excel trae una fila por unidad y pregunta clave aprobada, ya con las respuestas del Cuestionario de aplicabilidad, si las hay. Complete <em>Respuesta</em> (Sí, No o No sé) y, si quiere, la <em>Observación</em> (ej.: "2 prensas y 1 caldera"), que ayuda a la IA a elegir la versión de la norma. No cambie las columnas.</li><li><strong>Enviar planilla</strong>: el sistema verifica fila por fila (unidad, pregunta, respuesta) e indica los errores; nada se guarda mientras haya errores, y no se usa IA.</li><li><strong>Analizar con IA</strong>: una unidad por vez, con el límite de IA de la empresa. Si la unidad aún no tiene requisitos de estas normas, la IA los propone; si ya tiene, propone solo los ajustes. Los dos prompts están en Configuraciones › Prompts de IA de la empresa. La IA solo puede elegir entre las versiones de las normas del catálogo y los requisitos que la unidad ya tiene de ellas.</li><li><strong>Revisar y aplicar</strong>: cada propuesta muestra la acción (<em>Incluir</em>, <em>Cambiar versión</em>, <em>Inactivar</em> o <em>Mantener</em>), la ley, la norma y el motivo. Marque las que acepta y haga clic en <em>Aplicar marcadas</em>; <em>Rechazar marcadas</em> guarda el rechazo (la IA lo recibe en el próximo análisis). Inactivar usa los Requisitos inactivados (historial y evidencias preservados; se puede reactivar). Una ley que estaba inactivada se reactiva en vez de incluirse de nuevo.</li></ol><p>Cuando una unidad no tiene más propuestas pendientes, sus respuestas Sí/No van a su Cuestionario de aplicabilidad.</p>',
    ];
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA']);
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'já existe (mantida; o texto completo é da migração 473)' : 'será incluída';
        elseif (!$a) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA'] + $d); $rel['ajuda'] = 'incluída'; }
        else $rel['ajuda'] = 'já existe (mantida; o texto completo é da migração 473)';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro_menu'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
