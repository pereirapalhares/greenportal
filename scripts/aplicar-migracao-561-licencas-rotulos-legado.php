<?php
declare(strict_types=1);

/*
 * Migração 561 (23/12/2026) — Licenças com os rótulos do legado (decisão do usuário): "Unidade" (estava "Código da Unidade"),
 * "Protocolado em?" e "Frequencia". Esses rótulos vêm de Administração › Textos e idiomas (chave <transação>.coluna.<CAMPO>),
 * que vale sobre o texto do código; por isso o rascunho é gravado e publicado pelas procedures de idiomas (sp_idioma_salvar_rascunho
 * e sp_idioma_publicar). Só português (EN/ES ficam como estão). Se houver outros rascunhos não publicados, não publica e avisa.
 * Universal (guniversal_dbp). Pode rodar de novo. Uso: php scripts\aplicar-migracao-561-licencas-rotulos-legado.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '561', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'rotulos' => []];
$novos = ['CODUNIDADE' => 'Unidade', 'PROTOCOLADO_EM' => 'Protocolado em?', 'CODFREQUENCIA' => 'Frequencia'];
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($u): array { $s = $u->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
    $itens = []; $nossos = [];
    foreach ($novos as $campo => $texto) {
        $linhas = $q("SELECT t.codtexto, t.chave, r.texto, r.revisao, p.texto publicado FROM idioma_textos t
            JOIN idioma_traducoes_rascunho r ON r.codtexto = t.codtexto AND r.codidioma = 'pt'
            LEFT JOIN idioma_traducoes p ON p.codtexto = t.codtexto AND p.codidioma = 'pt'
            WHERE t.ativo = 1 AND t.chave LIKE ? AND t.chave LIKE 'manutencaolegal%licenc%'", ['%.coluna.' . $campo]);
        if (!$linhas) { $rel['rotulos'][$campo] = 'sem texto cadastrado: vale o rótulo do código (' . $texto . ')'; continue; }
        foreach ($linhas as $l) {
            $nossos[] = (int)$l['codtexto'];
            if ((string)$l['texto'] === $texto && (string)$l['publicado'] === $texto) { $rel['rotulos'][$l['chave']] = 'já está "' . $texto . '"'; continue; }
            $rel['rotulos'][$l['chave']] = '"' . $l['publicado'] . '" → "' . $texto . '"';
            if ((string)$l['texto'] !== $texto) $itens[] = ['codtexto' => (int)$l['codtexto'], 'idioma' => 'pt', 'texto' => $texto, 'revisao' => (int)$l['revisao']];
        }
    }
    $outros = $q("SELECT COUNT(*) n FROM idioma_traducoes_rascunho r JOIN idioma_textos t ON t.codtexto = r.codtexto AND t.ativo = 1
        LEFT JOIN idioma_traducoes p ON p.codtexto = r.codtexto AND p.codidioma = r.codidioma
        WHERE (p.codtexto IS NULL OR NOT (r.texto <=> p.texto))" . ($nossos ? ' AND r.codtexto NOT IN (' . implode(',', array_map('intval', $nossos)) . ')' : ''));
    $rel['outros_rascunhos_pendentes'] = (int)$outros[0]['n'];
    if ($rel['outros_rascunhos_pendentes'] > 0) {
        $rel['aviso'] = 'há rascunhos de outras pessoas ainda não publicados em Textos e idiomas: nada foi publicado; peça para publicar ou descartar e rode de novo';
    } elseif ($simular) {
        $rel['acao'] = $itens ? count($itens) . ' rótulo(s) serão gravados e publicados' : 'nada a fazer';
    } else {
        if ($itens) $q('CALL sp_idioma_salvar_rascunho(?, ?, NULL, ?)', [json_encode($itens, JSON_UNESCAPED_UNICODE), 'Migração 561', 'guniversal_dbp']);
        $pendentes = (int)$q("SELECT COUNT(*) n FROM idioma_traducoes_rascunho r JOIN idioma_textos t ON t.codtexto = r.codtexto AND t.ativo = 1
            LEFT JOIN idioma_traducoes p ON p.codtexto = r.codtexto AND p.codidioma = r.codidioma WHERE p.codtexto IS NULL OR NOT (r.texto <=> p.texto)")[0]['n'];
        if ($pendentes > 0) { $pub = $q('CALL sp_idioma_publicar(?, ?, NULL, ?)', ['Licenças: rótulos do legado (Unidade, Protocolado em?, Frequencia) — decisão do usuário em 23/12/2026', 'Migração 561', 'guniversal_dbp']); $rel['publicacao'] = $pub[0] ?? null; }
        $rel['acao'] = $itens ? count($itens) . ' rótulo(s) gravados e publicados' : 'nada a fazer';
        foreach ($novos as $campo => $texto) {
            foreach ($q("SELECT t.chave, p.texto FROM idioma_textos t LEFT JOIN idioma_traducoes p ON p.codtexto = t.codtexto AND p.codidioma = 'pt' WHERE t.chave LIKE ? AND t.chave LIKE 'manutencaolegal%licenc%'", ['%.coluna.' . $campo]) as $l)
                if ((string)$l['texto'] !== $texto) { $rel['ok'] = false; $rel['conferencia'][$l['chave']] = 'falha: ficou "' . $l['texto'] . '"'; }
        }
    }
    // ajuda da tela (PT/EN/ES): colunas do legado por padrão
    $H = [
        'pt' => '<h6>Colunas do grid</h6><p>O grid abre com as mesmas colunas do sistema anterior (Unidade, Descrição, datas, Responsável, Arquivos, Lista de distribuição, protocolo, Classificação, Frequencia e dias). As colunas novas do greenportal (Situação da licença, Motivo da situação, Tipo documental, validade recorrente, Número da licença, risco e outras) continuam disponíveis no botão <b>Colunas</b>.</p>',
        'en' => '<h6>Grid columns</h6><p>The grid opens with the same columns as the previous system (Unit, Description, dates, Responsible, Files, Distribution list, protocol, Classification, Frequency and days). The new greenportal columns (License status, Status reason, Document type, recurring validity, License number, risk and others) are still available in the <b>Columns</b> button.</p>',
        'es' => '<h6>Columnas de la grilla</h6><p>La grilla abre con las mismas columnas del sistema anterior (Unidad, Descripción, fechas, Responsable, Archivos, Lista de distribución, protocolo, Clasificación, Frecuencia y días). Las columnas nuevas del greenportal (Situación de la licencia, Motivo de la situación, Tipo documental, validez recurrente, Número de licencia, riesgo y otras) siguen disponibles en el botón <b>Columnas</b>.</p>',
    ];
    $x = null;
    foreach (['manutencaolegal_licencas', 'MANUTENCAOLEGAL_LICENCAS'] as $cand) foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $cand]) as $l) { $l = array_change_key_case($l); if (!$x && strcasecmp((string)$l['transacao'], $cand) === 0) $x = $l; }
    if (!$x) $rel['ajuda'] = 'sem ajuda cadastrada: nada feito';
    else {
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) { $t = (string)($x['texto_' . $lg] ?? ''); $nv = rtrim((string)preg_replace('/\s*<!-- ajuda-561 -->.*?<!-- \/ajuda-561 -->/s', '', $t)) . "\n<!-- ajuda-561 -->" . $H[$lg] . '<!-- /ajuda-561 -->'; if ($nv !== $t) $d['texto_' . $lg] = $nv; }
        $rel['ajuda'] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
