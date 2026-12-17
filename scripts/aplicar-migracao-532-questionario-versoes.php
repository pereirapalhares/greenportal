<?php
declare(strict_types=1);

/*
 * Migração 532 (17/12/2026, lote lg858) — versões do Questionário de aplicabilidade legal por empresa (classes/AplicabVersoes.php).
 * Em cada empresa:
 *  - tabelas ml_aplicab_versao, ml_aplicab_versao_pergunta (leis em LEIS_JSON) e ml_aplicab_versao_envio;
 *  - views vw_aplicab_pergunta_chave e vw_aplicab_pergunta_chave_lei refeitas: sem versão VIGENTE = lista padrão (igual a hoje, com as
 *    colunas novas ORIGEM, CODVERSAO e, nas leis, DSCTIPO, NR, ANO); com versão VIGENTE = perguntas e leis da versão da empresa.
 *    Conferência: o nº de linhas das duas views antes e depois tem de ser igual; se não for, a definição antiga volta e dá ERRO.
 * Universal: ajuda PT/EN/ES (trecho ajuda-532 na ajuda do questionário; janelas qaVersoes e qaPrevia).
 * Uso: php scripts\aplicar-migracao-532-questionario-versoes.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$L = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
if (!preg_match('/^[A-Za-z0-9_]+$/', $L)) exit("nome do banco de legislação inválido\n");
$rel = ['ok' => true, 'migracao' => '532', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => [], 'ajuda' => []];

$C = 'CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
$TABELAS = [
    'ml_aplicab_versao' => "CREATE TABLE IF NOT EXISTS ml_aplicab_versao (CODVERSAO INT NOT NULL AUTO_INCREMENT PRIMARY KEY, NUMERO INT NOT NULL,
        SITUACAO VARCHAR(12) NOT NULL DEFAULT 'PREPARANDO', ORIGEM VARCHAR(20) NOT NULL DEFAULT 'PLANILHA', ARQUIVO VARCHAR(255) NULL, RESUMO VARCHAR(1000) NULL,
        QTD_PERGUNTAS INT NOT NULL DEFAULT 0, CODUSUARIO INT NULL, NOME_USUARIO VARCHAR(150) NULL, CRIADO_EM DATETIME NOT NULL, KEY ix_aplicab_versao_sit (SITUACAO)) ENGINE=InnoDB DEFAULT $C",
    'ml_aplicab_versao_pergunta' => "CREATE TABLE IF NOT EXISTS ml_aplicab_versao_pergunta (CODVPERGUNTA INT NOT NULL AUTO_INCREMENT PRIMARY KEY, CODVERSAO INT NOT NULL,
        CODAPLICABPERGUNTA BIGINT UNSIGNED NOT NULL, GRUPO VARCHAR(80) NOT NULL, ORDEM INT NOT NULL DEFAULT 0, TEXTO_PT MEDIUMTEXT NULL, TEXTO_EN MEDIUMTEXT NULL, TEXTO_ES MEDIUMTEXT NULL,
        AJUDA_PT MEDIUMTEXT NULL, AJUDA_EN MEDIUMTEXT NULL, AJUDA_ES MEDIUMTEXT NULL, ORIGEM VARCHAR(20) NULL, LEIS_JSON MEDIUMTEXT NULL,
        KEY ix_aplicab_vperg (CODVERSAO, CODAPLICABPERGUNTA)) ENGINE=InnoDB DEFAULT $C",
    'ml_aplicab_versao_envio' => "CREATE TABLE IF NOT EXISTS ml_aplicab_versao_envio (CODENVIO INT NOT NULL AUTO_INCREMENT PRIMARY KEY, SITUACAO VARCHAR(12) NOT NULL DEFAULT 'PENDENTE',
        ARQUIVO VARCHAR(255) NULL, BASE_CODVERSAO INT NOT NULL DEFAULT 0, CONTEUDO LONGTEXT NULL, RESUMO LONGTEXT NULL, INCLUIDAS INT NOT NULL DEFAULT 0, ALTERADAS INT NOT NULL DEFAULT 0,
        EXCLUIDAS INT NOT NULL DEFAULT 0, MANTIDAS INT NOT NULL DEFAULT 0, CODUSUARIO INT NULL, NOME_USUARIO VARCHAR(150) NULL, CRIADO_EM DATETIME NOT NULL, DECIDIDO_EM DATETIME NULL,
        CODVERSAO INT NULL, KEY ix_aplicab_envio_sit (SITUACAO)) ENGINE=InnoDB DEFAULT $C",
];
$u8 = static fn(string $x): string => "(convert($x using utf8mb4) collate utf8mb4_unicode_ci)";
$semVig = "not exists (select 1 from ml_aplicab_versao v0 where v0.SITUACAO = 'VIGENTE')";
$VIEWS = [
    'vw_aplicab_pergunta_chave' => "select p.CODAPLICABPERGUNTA AS CODAPLICABPERGUNTA, {$u8('p.GRUPO')} AS GRUPO, {$u8('p.TEXTO_PT')} AS TEXTO_PT, {$u8('p.TEXTO_EN')} AS TEXTO_EN,
        {$u8('p.TEXTO_ES')} AS TEXTO_ES, {$u8('p.AJUDA_PT')} AS AJUDA_PT, {$u8('p.AJUDA_EN')} AS AJUDA_EN, {$u8('p.AJUDA_ES')} AS AJUDA_ES, p.ORDEM AS ORDEM,
        (select count(0) from `$L`.aplicab_pergunta_lei x where x.CODAPLICABPERGUNTA = p.CODAPLICABPERGUNTA) AS QTD_LEIS, {$u8("coalesce(p.ORIGEM, '')")} AS ORIGEM, 0 AS CODVERSAO
        from `$L`.aplicab_pergunta p where (p.SITUACAO collate utf8mb4_unicode_ci) = ('APROVADA' collate utf8mb4_unicode_ci) and $semVig
        union all
        select vp.CODAPLICABPERGUNTA, vp.GRUPO, vp.TEXTO_PT, vp.TEXTO_EN, vp.TEXTO_ES, vp.AJUDA_PT, vp.AJUDA_EN, vp.AJUDA_ES, vp.ORDEM, coalesce(json_length(vp.LEIS_JSON), 0),
        coalesce(vp.ORIGEM, ''), vp.CODVERSAO
        from ml_aplicab_versao_pergunta vp join ml_aplicab_versao v on v.CODVERSAO = vp.CODVERSAO and v.SITUACAO = 'VIGENTE'",
    'vw_aplicab_pergunta_chave_lei' => "select pl.CODAPLICABPERGUNTA AS CODAPLICABPERGUNTA, {$u8('p.GRUPO')} AS GRUPO, pl.CODLEGISLACAO AS CODLEGISLACAO, {$u8('pl.DICA')} AS DICA,
        l.CODIGO AS CODIGO, l.CODAMBITO AS CODAMBITO, {$u8('a.DSCAMBITO')} AS DSCAMBITO, {$u8('left(l.PADRAO, 400)')} AS PADRAO, {$u8("coalesce(l.situacao_da_lei, '')")} AS SITUACAO_LEI,
        {$u8('t.DSCTIPO')} AS DSCTIPO, l.NR AS NR, l.ANO AS ANO, 0 AS CODVERSAO
        from `$L`.aplicab_pergunta_lei pl join `$L`.aplicab_pergunta p on p.CODAPLICABPERGUNTA = pl.CODAPLICABPERGUNTA and (p.SITUACAO collate utf8mb4_unicode_ci) = ('APROVADA' collate utf8mb4_unicode_ci)
        join `$L`.legislacao l on l.CODLEGISLACAO = pl.CODLEGISLACAO left join `$L`.ambitos a on a.CODAMBITO = l.CODAMBITO left join `$L`.tipos t on t.CODTIPO = l.CODTIPO
        where $semVig
        union all
        select vp.CODAPLICABPERGUNTA, vp.GRUPO, j.CODLEGISLACAO, {$u8('j.DICA')}, l.CODIGO, l.CODAMBITO, {$u8('a.DSCAMBITO')}, {$u8('left(l.PADRAO, 400)')},
        {$u8("coalesce(l.situacao_da_lei, '')")}, {$u8('t.DSCTIPO')}, l.NR, l.ANO, vp.CODVERSAO
        from ml_aplicab_versao_pergunta vp join ml_aplicab_versao v on v.CODVERSAO = vp.CODVERSAO and v.SITUACAO = 'VIGENTE'
        cross join json_table(coalesce(vp.LEIS_JSON, '[]'), '$[*]' columns (CODLEGISLACAO bigint path '$.l', DICA varchar(500) path '$.d')) j
        join `$L`.legislacao l on l.CODLEGISLACAO = j.CODLEGISLACAO left join `$L`.ambitos a on a.CODAMBITO = l.CODAMBITO left join `$L`.tipos t on t.CODTIPO = l.CODTIPO",
];

$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $existe = static function (string $t) use ($p): bool { $s = $p->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'); $s->execute([$t]); return (int)$s->fetchColumn() > 0; };
        if (!$existe('ml_aplicab_resposta_chave') || !$existe('vw_aplicab_pergunta_chave')) { $rel['empresas'][$banco] = 'sem o questionário de perguntas-chave (migração 469): ignorada'; continue; }
        foreach ($TABELAS as $t => $ddl) { $e[$t] = $existe($t) ? 'já existe' : ($simular ? 'será criada' : 'criada'); if (!$simular) $p->exec($ddl); }
        $antes = []; $defs = [];
        foreach ($VIEWS as $v => $sql) {
            $antes[$v] = (int)$p->query("SELECT COUNT(*) FROM `$v`")->fetchColumn();
            $s = $p->prepare('SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'); $s->execute([$v]); $defs[$v] = (string)$s->fetchColumn();
        }
        $temCol = (int)$p->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_aplicab_pergunta_chave' AND COLUMN_NAME = 'CODVERSAO'")->fetchColumn() > 0;
        if ($simular) { foreach ($VIEWS as $v => $sql) $e[$v] = ($temCol ? 'já refeita' : 'será refeita') . ' (' . $antes[$v] . ' linhas hoje)'; $rel['empresas'][$banco] = $e; continue; }
        foreach ($VIEWS as $v => $sql) $p->exec("CREATE OR REPLACE VIEW `$v` AS $sql");
        $vig = (int)$p->query("SELECT COUNT(*) FROM ml_aplicab_versao WHERE SITUACAO = 'VIGENTE'")->fetchColumn();
        foreach ($VIEWS as $v => $sql) {
            $depois = (int)$p->query("SELECT COUNT(*) FROM `$v`")->fetchColumn();
            if ($vig === 0 && $depois !== $antes[$v] && !$temCol) {
                foreach ($defs as $vv => $d) if ($d !== '') $p->exec("CREATE OR REPLACE VIEW `$vv` AS $d");
                throw new RuntimeException("$v: $antes[$v] linhas antes e $depois depois; definição antiga restaurada");
            }
            $e[$v] = 'refeita (' . $antes[$v] . ' → ' . $depois . ' linhas' . ($vig ? ', versão vigente da empresa' : '') . ')';
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['erro'] = 'ERRO: ' . $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ajuda
$H = [
    'pt' => '<h6>Versões do questionário (Excel)</h6><p>Cada empresa tem a <strong>sua versão</strong> das perguntas-chave. Enquanto não houver planilha enviada, vale a <strong>lista padrão</strong> (versão 0). O selo <em>Versão N</em> / <em>Lista padrão</em> na barra mostra qual está em uso.</p><ul><li><i class="bi bi-file-earmark-arrow-down"></i> <strong>Baixar em Excel</strong> (ADMINISTRADOR, ADM DA EMPRESA e GESTOR): código, norma, ordem, pergunta e explicação em PT/EN/ES e os códigos das leis de cada pergunta.</li><li><i class="bi bi-upload"></i> <strong>Enviar planilha</strong> (só o ADMINISTRADOR): altere o texto ou as leis; para <strong>incluir</strong> deixe o Código vazio; para <strong>excluir</strong> marque S em Excluir (ou apague a linha). O sistema confere cada linha (lei que não existe, pergunta sem texto, código repetido) e, com erro, não grava nada.</li><li><strong>Prévia</strong>: antes de gravar, a tela mostra o que <strong>entra</strong>, o que <strong>muda</strong> (com as leis a mais e a menos) e o que <strong>sai</strong>. Só <em>Confirmar</em> cria a nova versão; a anterior fica guardada. <em>Descartar</em> não grava nada.</li><li><i class="bi bi-clock-history"></i> <strong>Versões</strong>: lista todas, com o que mudou, quem enviou e quando, e baixa qualquer uma.</li></ul><p>Pergunta que sai: as respostas já dadas ficam na versão anterior e os requisitos já montados não mudam. Pergunta nova entra no questionário e na Prévia do requisito legal por IA: um Sim propõe as leis dela.</p>',
    'en' => '<h6>Questionnaire versions (Excel)</h6><p>Each company has <strong>its own version</strong> of the key questions. Until a spreadsheet is uploaded, the <strong>standard list</strong> (version 0) applies. The <em>Version N</em> / <em>Standard list</em> badge on the bar shows which one is in use.</p><ul><li><i class="bi bi-file-earmark-arrow-down"></i> <strong>Download in Excel</strong> (ADMINISTRATOR, company administrator and manager): code, standard, order, question and explanation in PT/EN/ES and the law codes of each question.</li><li><i class="bi bi-upload"></i> <strong>Upload spreadsheet</strong> (ADMINISTRATOR only): change the text or the laws; to <strong>add</strong> leave the Code empty; to <strong>remove</strong> mark S in Excluir (or delete the row). The system checks every row (unknown law, question without text, repeated code) and, with any error, saves nothing.</li><li><strong>Preview</strong>: before saving, the screen shows what is <strong>added</strong>, <strong>changed</strong> (with laws added and removed) and <strong>removed</strong>. Only <em>Confirm</em> creates the new version; the previous one is kept. <em>Discard</em> saves nothing.</li><li><i class="bi bi-clock-history"></i> <strong>Versions</strong>: lists all of them, with what changed, who uploaded and when, and downloads any of them.</li></ul><p>Removed question: answers already given stay in the previous version and requirements already built do not change. A new question enters the questionnaire and the AI legal requirement preview: a Yes proposes its laws.</p>',
    'es' => '<h6>Versiones del cuestionario (Excel)</h6><p>Cada empresa tiene <strong>su versión</strong> de las preguntas clave. Mientras no se envíe ninguna planilla, vale la <strong>lista estándar</strong> (versión 0). El sello <em>Versión N</em> / <em>Lista estándar</em> en la barra muestra cuál está en uso.</p><ul><li><i class="bi bi-file-earmark-arrow-down"></i> <strong>Descargar en Excel</strong> (ADMINISTRADOR, administrador de la empresa y gestor): código, norma, orden, pregunta y explicación en PT/EN/ES y los códigos de las leyes de cada pregunta.</li><li><i class="bi bi-upload"></i> <strong>Enviar planilla</strong> (solo el ADMINISTRADOR): cambie el texto o las leyes; para <strong>incluir</strong> deje el Código vacío; para <strong>excluir</strong> marque S en Excluir (o borre la fila). El sistema revisa cada fila (ley inexistente, pregunta sin texto, código repetido) y, con error, no graba nada.</li><li><strong>Vista previa</strong>: antes de grabar, la pantalla muestra lo que <strong>entra</strong>, lo que <strong>cambia</strong> (con las leyes de más y de menos) y lo que <strong>sale</strong>. Solo <em>Confirmar</em> crea la nueva versión; la anterior queda guardada. <em>Descartar</em> no graba nada.</li><li><i class="bi bi-clock-history"></i> <strong>Versiones</strong>: lista todas, con lo que cambió, quién envió y cuándo, y descarga cualquiera.</li></ul><p>Pregunta que sale: las respuestas ya dadas quedan en la versión anterior y los requisitos ya armados no cambian. Una pregunta nueva entra en el cuestionario y en la vista previa del requisito legal por IA: un Sí propone sus leyes.</p>',
];
$JANELAS = [
    'modal_qaVersoes' => [['Versões do questionário', 'Questionnaire versions', 'Versiones del cuestionario'], [
        '<p>Todas as versões do questionário desta empresa: número, situação (<strong>Em uso</strong> ou <strong>Anterior</strong>), nº de perguntas, o que mudou, o arquivo enviado, quem enviou e quando. O botão de cada linha baixa aquela versão em Excel. A versão 0 é a lista padrão usada antes da primeira planilha.</p>',
        '<p>All questionnaire versions of this company: number, status (<strong>In use</strong> or <strong>Previous</strong>), number of questions, what changed, the uploaded file, who uploaded it and when. The button on each row downloads that version in Excel. Version 0 is the standard list used before the first spreadsheet.</p>',
        '<p>Todas las versiones del cuestionario de esta empresa: número, situación (<strong>En uso</strong> o <strong>Anterior</strong>), nº de preguntas, qué cambió, el archivo enviado, quién lo envió y cuándo. El botón de cada fila descarga esa versión en Excel. La versión 0 es la lista estándar usada antes de la primera planilla.</p>']],
    'modal_qaPrevia' => [['Prévia da nova versão', 'Preview of the new version', 'Vista previa de la nueva versión'], [
        '<p>O resultado da conferência da planilha. Com erro, a lista mostra cada linha a corrigir e nada é gravado. Sem erro, mostra o que <strong>entra</strong>, o que <strong>muda</strong> (campos e leis a mais/a menos) e o que <strong>sai</strong>. <strong>Confirmar</strong> cria a nova versão e guarda a atual; <strong>Descartar</strong> não grava nada.</p>',
        '<p>The result of checking the spreadsheet. With errors, the list shows each row to fix and nothing is saved. Without errors, it shows what is <strong>added</strong>, <strong>changed</strong> (fields and laws added/removed) and <strong>removed</strong>. <strong>Confirm</strong> creates the new version and keeps the current one; <strong>Discard</strong> saves nothing.</p>',
        '<p>El resultado de la revisión de la planilla. Con error, la lista muestra cada fila a corregir y no se graba nada. Sin error, muestra lo que <strong>entra</strong>, lo que <strong>cambia</strong> (campos y leyes de más/de menos) y lo que <strong>sale</strong>. <strong>Confirmar</strong> crea la nueva versión y guarda la actual; <strong>Descartar</strong> no graba nada.</p>']],
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $aj = static function (string $tr) use ($u): ?array { foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $x) { $x = array_change_key_case($x); if (strcasecmp((string)$x['transacao'], $tr) === 0) return $x; } return null; };
    $x = $aj('QUESTIONARIO_APLICABILIDADE_LEGAL');
    if (!$x) $rel['ajuda']['QUESTIONARIO_APLICABILIDADE_LEGAL'] = 'não existe (ignorada)';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? ''); $trecho = '<!-- ajuda-532 -->' . $H[$lg] . '<!-- /ajuda-532 -->';
            $n = preg_match('/<!-- ajuda-532 -->.*?<!-- \/ajuda-532 -->/s', $t) ? preg_replace('/<!-- ajuda-532 -->.*?<!-- \/ajuda-532 -->/s', $trecho, $t) : $t . $trecho;
            if ($n !== $t) $d['texto_' . $lg] = $n;
        }
        $rel['ajuda']['QUESTIONARIO_APLICABILIDADE_LEGAL'] = $d ? ($simular ? 'trecho será incluído/atualizado' : 'trecho incluído/atualizado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'QUESTIONARIO_APLICABILIDADE_LEGAL'], $d);
    }
    foreach ($JANELAS as $tr => [$tit, $txt]) {
        $x = $aj($tr); $d = ['ativo' => 1];
        foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        $rel['ajuda'][$tr] = $x ? ($simular ? 'será atualizada' : 'atualizada') : ($simular ? 'será incluída' : 'incluída');
        if ($simular) continue;
        if ($x) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => $tr], $d); else MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr] + $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['erro'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
