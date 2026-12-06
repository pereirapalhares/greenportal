<?php
declare(strict_types=1);

/*
 * Migração 448 (06/12/2026) — Política de documentos, etapa 3: regras também para Licenças, Treinamentos e Não conformidades.
 *
 * Em cada empresa com a política de documentos (doc_politica, migração 447):
 *   1. coluna area em doc_politica (CONTROLES | LICENCAS | TREINAMENTOS | NC; as regras existentes ficam CONTROLES);
 *   2. a chave única passa de (codtipocontrole) para (area, codtipocontrole);
 *   3. database/448_politica_areas.sql — vw_doc_politica com a área; sp_doc_politica_salvar e sp_doc_politica_excluir com p_area.
 *   Nenhuma regra nova é criada: sem regra na área, nada muda. As regras são feitas em Configurações › Visualizador ›
 *   Política de documentos (abas por área), só por ADMINISTRADOR e ADM DA EMPRESA.
 * Universal:
 *   4. Ajuda de SETUP_VISUALIZADOR: um parágrafo sobre as áreas (só se ainda não tiver).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-448-politica-areas.php [--simular] [--banco=gcrown_dbp]
 * Pode ser executada mais de uma vez.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$soBanco = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBanco = strtolower(substr($a, 8));
$env = GreenPortalDatabase::env();
$bancoUniversal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '448', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// ---------------------------------------------------------------- universal: Ajuda
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $marca = 'ajuda-448-politica-areas';
    $extra = [
        'pt' => '<p><strong>Política de documentos — áreas</strong>: além do Controle de documentos, há abas para <em>Licenças</em> (licença nova ou renovada: os responsáveis da licença assinam como Ciente), <em>Treinamentos</em> (arquivo enviado no treinamento, como a lista de presença: quem enviou assina como Elaborou; os responsáveis do treinamento e os responsáveis dos participantes que são usuários assinam como Ciente) e <em>Não conformidades</em> (ao finalizar a NC, o relatório final em PDF vai para os anexos da ocorrência e o gestor assina como Aprovou). Cada aba tem regras por tipo (tipo documental da licença, tipo de treinamento, tipo de NC) e a regra Padrão. Os pedidos aparecem em Minhas pendências de quem assina; nenhum e-mail é enviado.</p>',
        'en' => '<p><strong>Document policy — areas</strong>: besides Document control, there are tabs for <em>Licenses</em> (new or renewed license: the license owners sign as Acknowledged), <em>Trainings</em> (file uploaded to a training, such as the attendance list: the uploader signs as Prepared; the training owners and the participants\' responsible users sign as Acknowledged) and <em>Nonconformities</em> (when the NC is finalized, the final PDF report goes to the occurrence attachments and the manager signs as Approved). Each tab has rules per type (license document type, training type, NC type) and the Default rule. Requests show in the signers\' My pending items; no e-mail is sent.</p>',
        'es' => '<p><strong>Política de documentos — áreas</strong>: además del Control de documentos, hay pestañas para <em>Licencias</em> (licencia nueva o renovada: los responsables de la licencia firman como Enterado), <em>Capacitaciones</em> (archivo subido a la capacitación, como la lista de asistencia: quien subió firma como Elaboró; los responsables de la capacitación y los responsables de los participantes que son usuarios firman como Enterado) y <em>No conformidades</em> (al finalizar la NC, el informe final en PDF va a los adjuntos de la ocurrencia y el gestor firma como Aprobó). Cada pestaña tiene reglas por tipo y la regla Predeterminada. Los pedidos aparecen en Mis pendientes de quien firma; no se envía ningún correo.</p>',
    ];
    $a = null;
    if (MigracaoCrud::existe($u, 'ajuda_transacoes'))
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'SETUP_VISUALIZADOR']) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), 'SETUP_VISUALIZADOR') === 0) { $a = $x; break; }
    if ($a === null) $rel['universal']['ajuda'] = 'sem Ajuda de SETUP_VISUALIZADOR: nada a acrescentar';
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $marca)) $rel['universal']['ajuda'] = 'já tem o parágrafo';
    elseif ($simular) $rel['universal']['ajuda'] = 'o parágrafo das áreas da política será acrescentado';
    else {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) $dados['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . "\n<!-- $marca -->" . $extra[$lg] . "<!-- /$marca -->";
        $chave = ['transacao' => (string)$a['transacao']];
        foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        $rel['universal']['ajuda'] = 'parágrafo das áreas da política acrescentado';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'doc_politica' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && ($soBanco === null || strtolower((string)$b) === $soBanco)));
if (!$bancos) $rel['bancos'] = ['aviso' => 'nenhuma empresa com a política de documentos (rode antes a migração 447)'];
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/448_politica_areas.sql');
$blocos = [];
foreach (preg_split('/^-- @@\s*$/m', $sql) as $b) { $cmd = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($cmd !== '') $blocos[] = $cmd; }
foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $temArea = in_array('area', array_map('strtolower', MigracaoCrud::colunas($pdo, 'doc_politica')), true);
        $q = $geral->prepare('SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND NON_UNIQUE = 0 AND INDEX_NAME <> \'PRIMARY\' GROUP BY INDEX_NAME');
        $q->execute([$banco, 'doc_politica']);
        $unicas = $q->fetchAll(PDO::FETCH_KEY_PAIR); $q->closeCursor();
        $velha = array_search('codtipocontrole', array_map('strtolower', $unicas), true);
        $nova = array_search('area,codtipocontrole', array_map('strtolower', $unicas), true);
        $s = $pdo->query('SELECT COUNT(*) FROM `doc_politica`'); $regras = (int)$s->fetchColumn(); $s->closeCursor();
        if ($simular) {
            $info['coluna_area'] = $temArea ? 'já existe' : 'será criada (as ' . $regras . ' regra(s) atuais ficam CONTROLES)';
            $info['chave_unica'] = ($velha !== false ? "$velha (codtipocontrole) será trocada por " : '') . ($nova !== false ? "já existe $nova (area, codtipocontrole)" : 'ux_doc_politica_area_tipo (area, codtipocontrole) será criada');
            $info['objetos'] = 'vw_doc_politica, sp_doc_politica_salvar e sp_doc_politica_excluir serão regravadas (' . count($blocos) . ' comandos)';
            $rel['bancos'][$banco] = $info; continue;
        }
        if (!$temArea) $pdo->exec("ALTER TABLE `doc_politica` ADD COLUMN `area` VARCHAR(20) NOT NULL DEFAULT 'CONTROLES' AFTER `codpolitica`");
        $info['coluna_area'] = $temArea ? 'já existia' : 'criada';
        if ($nova === false) { $pdo->exec('ALTER TABLE `doc_politica` ADD UNIQUE KEY `ux_doc_politica_area_tipo` (`area`, `codtipocontrole`)'); $info['chave_unica'] = 'ux_doc_politica_area_tipo criada'; }
        else $info['chave_unica'] = "$nova já existia";
        if ($velha !== false) { $pdo->exec('ALTER TABLE `doc_politica` DROP INDEX `' . str_replace('`', '', (string)$velha) . '`'); $info['chave_unica'] .= "; $velha removida"; }
        foreach ($blocos as $b) $pdo->exec($b);
        $info['objetos'] = 'vw_doc_politica, sp_doc_politica_salvar e sp_doc_politica_excluir regravadas';
        // teste: a view com a área
        $s = $pdo->prepare('CALL sp_crud_select(:t,NULL,NULL,1000,0)'); $s->execute(['t' => 'vw_doc_politica']); $rows = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        $porArea = [];
        foreach ($rows as $r) { $ar = (string)($r['area'] ?? '?'); $porArea[$ar] = ($porArea[$ar] ?? 0) + 1; }
        $info['regras'] = $porArea ?: 'nenhuma';
        $info['teste'] = $rows === [] || array_key_exists('area', $rows[0]) ? 'vw_doc_politica ok' : 'AVISO: a view não trouxe a coluna area';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
