<?php
declare(strict_types=1);

/*
 * Migração 577 (29/12/2026) — barra de etapas do Requisito legal revisada com o usuário:
 *   - "Padrão analisado": tabela requisito_padrao_analisado em cada empresa (uma linha por lei × unidade; quem marcou e quando),
 *     gravada pelo popup do Padrão (principal/api/requisito_padrao.php). Marca a etapa "Analisa o padrão de desempenho".
 *   - Situação: a coluna "Data de Vencimento" passa a se chamar "Próxima avaliação" (Textos e idiomas, como a migração 561:
 *     rascunho + publicação; se houver rascunhos de outras pessoas sem publicar, não publica e avisa).
 *   - Ajuda de Requisitos legais: trecho sobre a barra de etapas (dois cliques, motivos e Padrão analisado).
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-577-requisito-etapas.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '577', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => [], 'rotulos' => [], 'ajuda' => ''];
$cat = new MenuCatalogoService(GreenPortalDatabase::env());

// ---------------------------------------------------------------- tabela em cada empresa
$DDL = "CREATE TABLE IF NOT EXISTS requisito_padrao_analisado (
    CODPADRAOANALISADO INT NOT NULL AUTO_INCREMENT,
    CODLEGISLACAO INT NOT NULL,
    CODUNIDADE INT NOT NULL,
    CODUSUARIO INT NULL,
    DATA DATETIME NOT NULL,
    PRIMARY KEY (CODPADRAOANALISADO),
    UNIQUE KEY uk_requisito_padrao (CODLEGISLACAO, CODUNIDADE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Padrão analisado (migração 577)'";
foreach ($cat->empresas() as $banco => $p) {
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if (MigracaoCrud::existe($p, 'requisito_padrao_analisado')) { $rel['empresas'][$banco] = 'tabela já existe'; continue; }
        if ($simular) { $rel['empresas'][$banco] = 'tabela será criada'; continue; }
        $p->exec($DDL);
        $rel['empresas'][$banco] = MigracaoCrud::existe($p, 'requisito_padrao_analisado') ? 'tabela criada' : 'falha: tabela não criada';
        if (!MigracaoCrud::existe($p, 'requisito_padrao_analisado')) $rel['ok'] = false;
    } catch (Throwable $e) { $rel['ok'] = false; $rel['empresas'][$banco] = 'falha: ' . $e->getMessage(); }
}

// ---------------------------------------------------------------- rótulo "Próxima avaliação" (universal)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($u): array { $s = $u->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
    $texto = 'Próxima avaliação';
    $linhas = $q("SELECT t.codtexto, t.chave, r.texto, r.revisao, p.texto publicado FROM idioma_textos t
        JOIN idioma_traducoes_rascunho r ON r.codtexto = t.codtexto AND r.codidioma = 'pt'
        LEFT JOIN idioma_traducoes p ON p.codtexto = t.codtexto AND p.codidioma = 'pt'
        WHERE t.ativo = 1 AND t.chave = 'manutencaolegalrequisitoslegais_situacao.coluna.data_de_vencimento_avaliacao'");
    $itens = []; $nossos = [];
    if (!$linhas) $rel['rotulos']['data_de_vencimento_avaliacao'] = 'sem texto cadastrado: vale o rótulo do código (Próxima avaliação)';
    foreach ($linhas as $l) {
        $nossos[] = (int)$l['codtexto'];
        if ((string)$l['texto'] === $texto && (string)$l['publicado'] === $texto) { $rel['rotulos'][$l['chave']] = 'já está "' . $texto . '"'; continue; }
        $rel['rotulos'][$l['chave']] = '"' . $l['publicado'] . '" → "' . $texto . '"';
        if ((string)$l['texto'] !== $texto) $itens[] = ['codtexto' => (int)$l['codtexto'], 'idioma' => 'pt', 'texto' => $texto, 'revisao' => (int)$l['revisao']];
    }
    if ($linhas) {
        $outros = (int)$q("SELECT COUNT(*) n FROM idioma_traducoes_rascunho r JOIN idioma_textos t ON t.codtexto = r.codtexto AND t.ativo = 1
            LEFT JOIN idioma_traducoes p ON p.codtexto = r.codtexto AND p.codidioma = r.codidioma
            WHERE (p.codtexto IS NULL OR NOT (r.texto <=> p.texto))" . ($nossos ? ' AND r.codtexto NOT IN (' . implode(',', array_map('intval', $nossos)) . ')' : ''))[0]['n'];
        if ($outros > 0) $rel['aviso'] = "há $outros rascunho(s) de outras pessoas sem publicar em Textos e idiomas: o rótulo não foi publicado; peça para publicar ou descartar e rode de novo";
        elseif ($simular) $rel['rotulos']['acao'] = $itens ? 'será gravado e publicado' : 'nada a fazer';
        elseif ($itens) {
            $q('CALL sp_idioma_salvar_rascunho(?, ?, NULL, ?)', [json_encode($itens, JSON_UNESCAPED_UNICODE), 'Migração 577', 'guniversal_dbp']);
            $q('CALL sp_idioma_publicar(?, ?, NULL, ?)', ['Requisitos legais › Situação: "Data de Vencimento" passa a "Próxima avaliação" — decisão do usuário em 29/12/2026', 'Migração 577', 'guniversal_dbp']);
            $rel['rotulos']['acao'] = 'gravado e publicado';
        }
    }

    // ------------------------------------------------------------ ajuda de Requisitos legais
    $H = [
        'pt' => '<h6>Barra de etapas</h6><p>Selecione uma linha: a barra mostra em que etapa o requisito está (verde = feita, azul = a próxima a fazer, tracejada = facultativa, cinza = não se aplica). Passe o mouse na etapa para ver o motivo (ex.: "atendimento declarado, falta vincular a evidência"). <b>Dois cliques</b> na etapa abrem a tela dela: a lei, a Situação já com o campo da etapa destacado (Responsável, Atendido? ou Próxima avaliação), o Padrão ou as Licenças vinculadas.</p><p><b>Padrão analisado:</b> no popup do Padrão, depois de ler, marque "Padrão analisado" para concluir a etapa "Analisa o padrão de desempenho" (fica registrado quem marcou e quando).</p>',
        'en' => '<h6>Stage bar</h6><p>Select a row: the bar shows the requirement stage (green = done, blue = next, dashed = optional, grey = not applicable). Hover a stage to see why. <b>Double-click</b> a stage to open its screen: the law, the Status with the stage field highlighted, the Standard or the linked Licenses.</p><p><b>Standard reviewed:</b> in the Standard popup, after reading, tick "Standard reviewed" to complete the stage.</p>',
        'es' => '<h6>Barra de etapas</h6><p>Seleccione una fila: la barra muestra la etapa del requisito (verde = hecha, azul = la próxima, punteada = opcional, gris = no aplica). Pase el mouse para ver el motivo. <b>Doble clic</b> en la etapa abre su pantalla: la ley, la Situación con el campo destacado, el Patrón o las Licencias vinculadas.</p><p><b>Patrón analizado:</b> en el popup del Patrón, después de leer, marque "Patrón analizado" para concluir la etapa.</p>',
    ];
    $x = null;
    foreach (['modulolegal_requisitoslegais', 'MODULOLEGAL_REQUISITOSLEGAIS'] as $cand) foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) $x = $l; }
    if (!$x) $rel['ajuda'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $t = (string)($x['texto_' . $lg] ?? '');
            $nv = rtrim((string)preg_replace('/\s*<!-- ajuda-577 -->.*?<!-- \/ajuda-577 -->/s', '', $t)) . "\n<!-- ajuda-577 -->" . $H[$lg] . '<!-- /ajuda-577 -->';
            if ($nv !== $t) $d['texto_' . $lg] = $nv;
        }
        $rel['ajuda'] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
