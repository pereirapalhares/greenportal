<?php
declare(strict_types=1);

/*
 * Migração 497 (13/12/2026) — Fase 3 dos requisitos: perguntas de aplicabilidade POR TEMA (decisões do usuário de 13/12:
 * temas novos Social/ESG e Cidade e urbanismo; texto escrito pelo Claude; aprovação do ADMINISTRADOR em lote na tela
 * Manutenção Legal › Perguntas de aplicabilidade, botão "Aprovar os rascunhos").
 * Catálogo central glegislacao_dbp (aplicab_pergunta / aplicab_pergunta_lei, migração 468):
 *   1. uma pergunta por tema que não é base (database/497_perguntas_tema.json, PT/EN/ES + ajuda), GRUPO "Tema: <nome>",
 *      ORIGEM TEMA, situação RASCUNHO. Pergunta já APROVADA ou RECUSADA não muda; rascunho é atualizado;
 *   2. as leis de cada tema (tema principal da classificação da Fase 2, database/497_temas_leis.json), só as do catálogo e não
 *      revogadas (leis revogadas ficam nos requisitos, mas não entram nas sugestões), ORIGEM TEMA;
 *   3. anexos: as leis dos temas Máquinas e espaços confinados → perguntas NR 12 e NR 33; Vasos de pressão → NR 13;
 *      Andaimes e acesso por corda → NR 35 (ORIGEM TEMA, com dica "Complemento por tema"). As perguntas NR não mudam de situação;
 *   4. o mapa de temas (database/480_temas_rascunho.json) ganha SOCIAL_ESG e CIDADE_URB (base), se ainda não tiver.
 * Nada é apagado. Pode ser executada mais de uma vez (só inclui o que falta).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-497-perguntas-tema.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/AplicabilidadePerguntas.php';
use AplicabilidadePerguntas as AP;

set_time_limit(0); ini_set('memory_limit', '1024M');
$simular = in_array('--simular', $argv ?? [], true);
$raiz = dirname(__DIR__);
$rel = ['ok' => true, 'migracao' => '497', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'perguntas' => [], 'anexos' => [], 'resumo' => []];
try {
    $perg = json_decode((string)file_get_contents($raiz . '/database/497_perguntas_tema.json'), true, 512, JSON_THROW_ON_ERROR);
    $mapa = json_decode((string)file_get_contents($raiz . '/database/497_temas_leis.json'), true, 512, JSON_THROW_ON_ERROR);
    $temasArq = $raiz . '/database/480_temas_rascunho.json';
    $temas = json_decode((string)file_get_contents($temasArq), true, 512, JSON_THROW_ON_ERROR);
    $novos = [
        ['codigo' => 'SOCIAL_ESG', 'nome' => 'Social/ESG (diversidade, assédio, integridade, relatórios)', 'pergunta' => 'A empresa mantém, ou precisa cumprir, compromissos sociais e de ESG?', 'regex' => 'diversidade|inclus[aã]o|ass[eé]dio|integridade|compliance|\\besg\\b|\\basg\\b|sustentabilidade corporativa|responsabilidade social', 'prefixos' => [], 'base' => false, 'criado' => '2026-12-13'],
        ['codigo' => 'CIDADE_URB', 'nome' => 'Cidade e urbanismo (mobilidade, cidade inteligente, áreas verdes urbanas)', 'pergunta' => '(base) regras de cidade e urbanismo do município', 'regex' => 'mobilidade urbana|cidade inteligente|cidade esponja|telhados? verdes?|zeladoria|ciclovia|ciclista|arquitetura e urbanismo', 'prefixos' => [], 'base' => true, 'criado' => '2026-12-13'],
    ];
    $temNomes = []; foreach ($temas as $t) $temNomes[$t['codigo']] = $t['nome'];
    $faltamTemas = array_values(array_filter($novos, static fn($t) => !isset($temNomes[$t['codigo']])));
    foreach ($novos as $t) $temNomes[$t['codigo']] = $temNomes[$t['codigo']] ?? $t['nome'];
    $rel['mapa_temas'] = $faltamTemas ? ($simular ? 'ganharia ' : 'ganhou ') . implode(', ', array_column($faltamTemas, 'codigo')) : 'já tinha os temas novos';
    if (!$simular && $faltamTemas) file_put_contents($temasArq, json_encode(array_merge($temas, $faltamTemas), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $leg = AP::legislacao();
    // situação de cada lei citada (uma leitura por lei pelo sp_crud_select; filtro do glegislacao é LIKE: confere o código exato)
    $todas = []; foreach ($mapa['tema_principal'] as $ls) foreach ($ls as $c) $todas[(int)$c] = true;
    $sit = [];
    foreach (array_keys($todas) as $c) {
        $l = null;
        foreach (MigracaoCrud::selecionar($leg, 'legislacao', ['CODLEGISLACAO' => $c], 5) as $x) { $x = array_change_key_case($x, CASE_LOWER); if ((int)$x['codlegislacao'] === $c) { $l = $x; break; } }
        $sit[$c] = $l === null ? 'NAO_ACHADA' : (stripos((string)($l['situacao_da_lei'] ?? ''), 'revogad') !== false ? 'REVOGADA' : 'OK');
    }
    $rel['resumo']['leis_citadas'] = count($sit);
    $rel['resumo']['revogadas_fora'] = count(array_filter($sit, static fn($s) => $s === 'REVOGADA'));
    $rel['resumo']['nao_achadas'] = count(array_filter($sit, static fn($s) => $s === 'NAO_ACHADA'));
    $porGrupo = []; foreach (AP::lista() as $q) $porGrupo[mb_strtolower((string)$q['GRUPO'])] = $q;
    $ligar = static function (int $id, array $leis, string $dica) use ($simular): array {
        // todas as ligações da pergunta (AP::leis lê no máximo 500; o filtro do glegislacao é LIKE: confere o código exato)
        $ja = []; if ($id > 0) foreach (MigracaoCrud::selecionar(AP::legislacao(), 'aplicab_pergunta_lei', ['CODAPLICABPERGUNTA' => $id]) as $l) { $l = array_change_key_case($l, CASE_UPPER); if ((int)$l['CODAPLICABPERGUNTA'] === $id) $ja[(int)$l['CODLEGISLACAO']] = true; }
        $n = 0; foreach ($leis as $c) { if (isset($ja[$c])) continue; if (!$simular) AP::incluirLei($id, $c, 'TEMA', 0, $dica); $n++; }
        return ['novas' => $n, 'ja_ligadas' => count($ja)];
    };
    $ordem = 200; $totLeis = 0;
    foreach ($perg['perguntas'] as $cod => $tx) {
        $ordem++;
        $grupo = mb_substr('Tema: ' . ($temNomes[$cod] ?? $cod), 0, 80);
        $leis = array_values(array_filter(array_map('intval', $mapa['tema_principal'][$cod] ?? []), static fn($c) => ($sit[$c] ?? '') === 'OK'));
        $dados = ['TEXTO_PT' => $tx['pt'][0], 'AJUDA_PT' => $tx['pt'][1], 'TEXTO_EN' => $tx['en'][0], 'AJUDA_EN' => $tx['en'][1], 'TEXTO_ES' => $tx['es'][0], 'AJUDA_ES' => $tx['es'][1]];
        $q = $porGrupo[mb_strtolower($grupo)] ?? null;
        $info = ['grupo' => $grupo, 'leis_do_tema' => count($mapa['tema_principal'][$cod] ?? []), 'leis_vigentes' => count($leis)];
        if ($q && in_array((string)$q['SITUACAO'], ['APROVADA', 'RECUSADA'], true)) { $info['acao'] = 'já ' . strtolower((string)$q['SITUACAO']) . ': texto mantido'; $id = (int)$q['CODAPLICABPERGUNTA']; }
        elseif ($simular) { $info['acao'] = $q ? 'rascunho seria atualizado' : 'seria criada (rascunho)'; $id = $q ? (int)$q['CODAPLICABPERGUNTA'] : 0; }
        elseif ($q) { $id = (int)$q['CODAPLICABPERGUNTA']; AP::atualizar($id, $dados + ['SITUACAO' => 'RASCUNHO', 'TEXTO_ORIGEM' => 'IA', 'ORDEM' => $ordem, 'ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => 'migração 497']); $info['acao'] = 'rascunho atualizado'; }
        else { $id = AP::incluir($grupo, $dados + ['SITUACAO' => 'RASCUNHO', 'ORIGEM' => 'TEMA', 'TEXTO_ORIGEM' => 'IA', 'ORDEM' => $ordem, 'ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => 'migração 497']); $info['acao'] = 'criada (rascunho)'; }
        $info += $ligar($id, $leis, '');
        $totLeis += $info['novas'];
        $rel['perguntas'][$cod] = $info;
    }
    foreach ($perg['anexos'] as $cod => $nrs) {
        $leis = array_values(array_filter(array_map('intval', $mapa['tema_principal'][$cod] ?? []), static fn($c) => ($sit[$c] ?? '') === 'OK'));
        foreach ($nrs as $nr) {
            $q = $porGrupo[mb_strtolower($nr)] ?? null;
            if (!$q) { $rel['anexos'][$cod . ' → ' . $nr] = 'pergunta ' . $nr . ' não encontrada'; continue; }
            $r = $ligar((int)$q['CODAPLICABPERGUNTA'], $leis, 'Complemento por tema: ' . ($temNomes[$cod] ?? $cod));
            $totLeis += $r['novas'];
            $rel['anexos'][$cod . ' → ' . $nr] = ['situacao_da_pergunta' => $q['SITUACAO'], 'leis_vigentes' => count($leis)] + $r;
        }
    }
    $rel['resumo']['perguntas'] = count($perg['perguntas']);
    $rel['resumo']['ligacoes_novas'] = $totLeis;
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
