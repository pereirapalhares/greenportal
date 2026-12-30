<?php
declare(strict_types=1);

/*
 * Migração 579 (30/12/2026) — Gestão de Fornecedores igual ao legado (decisão do usuário: "volto todos os nomes de colunas, da tela
 * e das sub-telas, aos do legado"). O código já tem os nomes do legado; aqui os rótulos já cadastrados em Textos e idiomas
 * (guniversal_dbp, chave <transacao>.coluna.<CAMPO>), que valem mais que o código, recebem os mesmos nomes (rascunho + publicação,
 * como as migrações 561 e 577; se houver rascunhos de outras pessoas sem publicar, não publica e avisa).
 * Rótulos sem cadastro: vale o código. Pode rodar de novo.
 * Uso: php scripts\aplicar-migracao-579-fornecedores-rotulos-legado.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '579', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'rotulos' => [], 'sem_cadastro' => []];

$NOMES = [
    'homologacaofornecedor_fornecedor' => ['TRABALHA_INSTALACAO_FORNECEDOR' => 'Trabalhando nas Instalações da Empresa?', 'DATA_DA_AVALIACAO' => 'Data da Avaliação do Serviço',
        'DATA_DA_PROXIMA_AVALIACAO' => 'Data da Próxima Avaliação do Serviço', 'EMAILS' => 'Emails'],
    'homologacaofornecedores_fornecedoresdesativados' => ['TRABALHA_INSTALACAO_FORNECEDOR' => 'Trabalhando nas Instalações da Empresa?', 'DATA_DA_AVALIACAO' => 'Data da Avaliação do Serviço',
        'DATA_DA_PROXIMA_AVALIACAO' => 'Data da Próxima Avaliação do Serviço', 'EMAILS' => 'Emails'],
    'homologacaofornecedor_fornecedorxcertificados' => ['ARQUIVOS' => 'Arquivo'],
    'homologacaofornecedor_fornecedorxauditoria' => ['CODTIPOFORNECEDOR' => 'Tipos', 'NECESSITA_AUDITORIA' => 'Necessário Auditoria?', 'DATAVALIDADE' => 'Data Validade Auditoria',
        'DATAREACAO' => 'Nº de dias para Reação Auditoria', 'FORNECEDORAPROVADOAUDITORIA' => 'Fornecedor Aprovado em Auditoria?', 'ARQUIVOS' => 'Evidência'],
    'homologacaofornecedor_fornecedorxprodutosquimicos' => ['NRDIAS_REACAO' => 'Nº Dias Antes da Validade', 'ARQUIVOS' => 'FDS'],
    'homologacaofornecedor_fornecedorxequipamentos' => ['NRIDENTIFICACAO' => 'Nº de Identificação do Equipamento', 'NRDIAS_REACAO' => 'Nº Dias Antes da Validade', 'ARQUIVOS' => 'Anexo'],
];

try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $q = static function (string $sql, array $a = []) use ($u): array { $s = $u->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
    $quer = [];
    foreach ($NOMES as $g => $campos) foreach ($campos as $c => $texto) $quer[strtolower($g . '.coluna.' . $c)] = $texto;
    $lista = implode(',', array_fill(0, count($quer), '?'));
    $linhas = $q("SELECT t.codtexto, t.chave, r.texto, r.revisao, p.texto publicado FROM idioma_textos t
        JOIN idioma_traducoes_rascunho r ON r.codtexto = t.codtexto AND r.codidioma = 'pt'
        LEFT JOIN idioma_traducoes p ON p.codtexto = t.codtexto AND p.codidioma = 'pt'
        WHERE t.ativo = 1 AND LOWER(t.chave) IN ($lista)", array_keys($quer));
    $itens = []; $nossos = []; $achadas = [];
    foreach ($linhas as $l) {
        $k = strtolower((string)$l['chave']); $texto = $quer[$k] ?? null;
        if ($texto === null) continue;
        $achadas[$k] = true; $nossos[] = (int)$l['codtexto'];
        if ((string)$l['texto'] === $texto && (string)$l['publicado'] === $texto) { $rel['rotulos'][$l['chave']] = 'já está "' . $texto . '"'; continue; }
        $rel['rotulos'][$l['chave']] = '"' . $l['publicado'] . '" → "' . $texto . '"';
        if ((string)$l['texto'] !== $texto) $itens[] = ['codtexto' => (int)$l['codtexto'], 'idioma' => 'pt', 'texto' => $texto, 'revisao' => (int)$l['revisao']];
    }
    foreach ($quer as $k => $texto) if (!isset($achadas[$k])) $rel['sem_cadastro'][] = $k . ' (vale o código: "' . $texto . '")';
    $pendentes = array_filter($rel['rotulos'], static fn($v) => !str_starts_with((string)$v, 'já está'));
    if ($pendentes) {
        $outros = (int)$q("SELECT COUNT(*) n FROM idioma_traducoes_rascunho r JOIN idioma_textos t ON t.codtexto = r.codtexto AND t.ativo = 1
            LEFT JOIN idioma_traducoes p ON p.codtexto = r.codtexto AND p.codidioma = r.codidioma
            WHERE (p.codtexto IS NULL OR NOT (r.texto <=> p.texto))" . ($nossos ? ' AND r.codtexto NOT IN (' . implode(',', array_map('intval', $nossos)) . ')' : ''))[0]['n'];
        if ($outros > 0) { $rel['aviso'] = "há $outros rascunho(s) de outras pessoas sem publicar em Textos e idiomas: os rótulos não foram publicados; peça para publicar ou descartar e rode de novo"; }
        elseif ($simular) $rel['acao'] = count($pendentes) . ' rótulo(s) serão gravados e publicados';
        else {
            if ($itens) $q('CALL sp_idioma_salvar_rascunho(?, ?, NULL, ?)', [json_encode($itens, JSON_UNESCAPED_UNICODE), 'Migração 579', 'guniversal_dbp']);
            $q('CALL sp_idioma_publicar(?, ?, NULL, ?)', ['Gestão de Fornecedores e abas: nomes das colunas iguais ao legado — decisão do usuário em 30/12/2026', 'Migração 579', 'guniversal_dbp']);
            $rel['acao'] = count($pendentes) . ' rótulo(s) gravados e publicados';
        }
    } else $rel['acao'] = 'nada a fazer';
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
