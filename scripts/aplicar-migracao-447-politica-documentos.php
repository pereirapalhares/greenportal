<?php
declare(strict_types=1);

/*
 * Migração 447 (06/12/2026) — Política de documentos: assinatura obrigatória e classificação (LGPD) por tipo de controle.
 *
 * Em cada empresa com a assinatura interna (doc_assinatura_envelopes, migração 444):
 *   1. colunas origem e classificacao em doc_assinatura_envelopes (se faltarem);
 *   2. database/447_politica_documentos.sql — doc_politica, doc_politica_aplicacao, views, procedures sp_doc_politica_* e
 *      sp_doc_assinatura_origem; vw_doc_assinatura_envelopes passa a mostrar origem e classificacao.
 *   Nenhuma regra é criada: sem regra, nada muda (todos os documentos ficam Interna e sem assinatura obrigatória). As regras são
 *   feitas em Configurações › Visualizador › Política de documentos, só por ADMINISTRADOR e ADM DA EMPRESA.
 * Universal:
 *   3. serviço DOC_POLITICA no orquestrador (trilha 2, a cada 60 min): scripts/documentos-politica-worker.php (revisões periódicas e
 *      garantia de aplicar os pedidos da política que terminaram);
 *   4. Ajuda de SETUP_VISUALIZADOR: um parágrafo sobre a aba Política de documentos (só se ainda não tiver).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-447-politica-documentos.php [--simular] [--banco=gcrown_dbp]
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
$rel = ['ok' => true, 'migracao' => '447', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'universal' => [], 'bancos' => []];

// ---------------------------------------------------------------- universal: serviço e Ajuda
try {
    $u = (new MenuCatalogoService($env))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $servico = ['codigo' => 'DOC_POLITICA', 'nome' => 'Política de documentos: revisões e aprovações', 'trilha' => 2, 'ordem' => 40, 'ativo' => 1,
        'script' => 'scripts/documentos-politica-worker.php', 'argumentos' => null, 'intervalo_min' => 60, 'horario' => null, 'dias_semana' => null,
        'janela_inicio' => null, 'janela_fim' => null, 'limite_seg' => 900,
        'descricao' => 'Pede as assinaturas de revisão periódica dos documentos do Controle (regras da Política de documentos) e garante que as novas versões aprovadas ou reprovadas sejam aplicadas. Migração 447.'];
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['universal']['servico'] = 'AVISO: orq_servicos não existe (migração 352): DOC_POLITICA não cadastrado';
    elseif (MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'DOC_POLITICA'])) $rel['universal']['servico'] = 'DOC_POLITICA já cadastrado (mantido)';
    elseif ($simular) $rel['universal']['servico'] = 'DOC_POLITICA será cadastrado (trilha 2, a cada 60 min)';
    else { MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip(MigracaoCrud::colunas($u, 'orq_servicos')))); $rel['universal']['servico'] = 'DOC_POLITICA cadastrado (trilha 2, a cada 60 min)'; }

    $marca = 'ajuda-447-politica';
    $extra = [
        'pt' => '<p><strong>Política de documentos</strong> (aba visível só para ADMINISTRADOR e ADM DA EMPRESA): uma regra por tipo de controle do Controle de documentos — e a regra Padrão para os demais. Cada regra tem a <em>classificação</em> (Pública, Interna, Confidencial ou Restrita — dados pessoais, LGPD), a <em>assinatura obrigatória</em> na nova versão (o arquivo novo fica "Em aprovação" e a versão atual continua vigente até todos assinarem) e/ou na revisão periódica (perto da Data de vencimento), os signatários (quem enviou, emitente, revisor, aprovador, responsáveis ou uma pessoa), o fluxo e o prazo. Confidencial e Restrita: leitura até o fim para assinar, marca d\'água com o nome de quem abre e o original só para ver; Restrita: só os responsáveis, signatários e a administração abrem o arquivo. Embaixo, o que a política fez por último.</p>',
        'en' => '<p><strong>Document policy</strong> (tab visible only to ADMINISTRATOR and COMPANY ADMIN): one rule per control type of Document control — and the Default rule for the others. Each rule has the <em>classification</em> (Public, Internal, Confidential or Restricted — personal data, LGPD), <em>mandatory signature</em> on a new version (the new file is "Awaiting approval" and the current version stays in force until everyone signs) and/or on periodic review (close to the Expiry date), the signers (uploader, issuer, reviewer, approver, owners or a person), flow and due days. Confidential and Restricted: reading to the end to sign, watermark with the viewer\'s name and the original view-only; Restricted: only owners, signers and administrators open the file. Below, what the policy did lately.</p>',
        'es' => '<p><strong>Política de documentos</strong> (pestaña visible solo para ADMINISTRADOR y ADM DE LA EMPRESA): una regla por tipo de control del Control de documentos — y la regla Predeterminada para los demás. Cada regla tiene la <em>clasificación</em> (Pública, Interna, Confidencial o Restringida — datos personales, LGPD), la <em>firma obligatoria</em> en la nueva versión (el archivo nuevo queda "En aprobación" y la versión actual sigue vigente hasta que todos firmen) y/o en la revisión periódica (cerca de la Fecha de vencimiento), los firmantes (quien subió, emisor, revisor, aprobador, responsables o una persona), el flujo y el plazo. Confidencial y Restringida: lectura hasta el final para firmar, marca de agua con el nombre de quien abre y el original solo para ver; Restringida: solo responsables, firmantes y la administración abren el archivo. Abajo, lo que hizo la política últimamente.</p>',
    ];
    $a = null;
    if (MigracaoCrud::existe($u, 'ajuda_transacoes'))
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'SETUP_VISUALIZADOR']) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), 'SETUP_VISUALIZADOR') === 0) { $a = $x; break; }
    if ($a === null) $rel['universal']['ajuda'] = 'sem Ajuda de SETUP_VISUALIZADOR: nada a acrescentar';
    elseif (str_contains((string)($a['texto_pt'] ?? ''), $marca)) $rel['universal']['ajuda'] = 'já tem o parágrafo';
    elseif ($simular) $rel['universal']['ajuda'] = 'o parágrafo da Política de documentos será acrescentado';
    else {
        $dados = [];
        foreach (['pt', 'en', 'es'] as $lg) $dados['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . "\n<!-- $marca -->" . $extra[$lg] . "<!-- /$marca -->";
        $chave = ['transacao' => (string)$a['transacao']];
        foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $chave = [$pk => $a[$pk]]; break; }
        MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave, $dados);
        $rel['universal']['ajuda'] = 'parágrafo da Política de documentos acrescentado';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// ---------------------------------------------------------------- empresas
$geral = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
$bancos = $geral->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME = 'doc_assinatura_envelopes' AND TABLE_SCHEMA LIKE 'g%\\_dbp' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$bancos = array_values(array_filter($bancos, static fn($b) => $b !== $bancoUniversal && ($soBanco === null || strtolower((string)$b) === $soBanco)));
if (!$bancos) $rel['bancos'] = ['aviso' => 'nenhuma empresa com a assinatura interna (rode antes a migração 444)'];
$sql = (string)file_get_contents(dirname(__DIR__) . '/database/447_politica_documentos.sql');
$blocos = [];
foreach (preg_split('/^-- @@\s*$/m', $sql) as $b) { $cmd = trim((string)preg_replace('/^--(?! @@).*$/m', '', $b)); if ($cmd !== '') $blocos[] = $cmd; }
foreach ($bancos as $banco) {
    $info = [];
    try {
        $pdo = GreenPortalDatabase::connect($env, $banco, 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $cols = array_map('strtolower', MigracaoCrud::colunas($pdo, 'doc_assinatura_envelopes'));
        $faltam = array_values(array_diff(['origem', 'classificacao'], $cols));
        $existia = MigracaoCrud::existe($pdo, 'doc_politica');
        if ($simular) {
            $info['colunas'] = $faltam ? 'serão criadas: ' . implode(', ', $faltam) : 'já existem';
            $info['objetos'] = ($existia ? 'doc_politica já existe; views e procedures serão regravadas' : 'serão criados') . ' (' . count($blocos) . ' comandos)';
            $rel['bancos'][$banco] = $info; continue;
        }
        if (in_array('origem', $faltam, true)) $pdo->exec('ALTER TABLE `doc_assinatura_envelopes` ADD COLUMN `origem` TEXT NULL');
        if (in_array('classificacao', $faltam, true)) $pdo->exec('ALTER TABLE `doc_assinatura_envelopes` ADD COLUMN `classificacao` VARCHAR(14) NULL');
        $info['colunas'] = $faltam ? 'criadas: ' . implode(', ', $faltam) : 'já existiam';
        foreach ($blocos as $b) $pdo->exec($b);
        $info['objetos'] = $existia ? 'regras mantidas; views e procedures regravadas' : 'criados';
        $s = $pdo->query('SELECT COUNT(*) FROM `doc_politica`'); $info['regras'] = (int)$s->fetchColumn(); $s->closeCursor();
        // teste: a view dos envelopes com as colunas novas
        $s = $pdo->prepare('CALL sp_crud_select(:t,NULL,NULL,1,0)'); $s->execute(['t' => 'vw_doc_assinatura_envelopes']); $r = $s->fetch(PDO::FETCH_ASSOC) ?: []; $s->closeCursor();
        $info['teste'] = $r === [] || array_key_exists('origem', $r) ? 'vw_doc_assinatura_envelopes ok' : 'AVISO: a view não trouxe a coluna origem';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
