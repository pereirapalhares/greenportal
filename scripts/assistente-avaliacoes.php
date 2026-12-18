<?php
declare(strict_types=1);

/*
 * Relatório das avaliações do assistente "Como posso ajudar?" (18/12/2026, passo 4 da melhoria do assistente). Só leitura.
 * Em cada empresa: quantas perguntas, quantas respostas avaliadas como útil / não útil, as marcadas "funcionalidade inexistente"
 * e a lista das respostas "não útil" (pergunta + resposta, curtas), que viram correções no catálogo e na Ajuda.
 * Uso: php scripts\assistente-avaliacoes.php [--dias=90] [--banco=gxxx_dbp]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

date_default_timezone_set('America/Sao_Paulo');
$opt = []; foreach (array_slice($argv ?? [], 1) as $a) if (preg_match('/^--([a-z_]+)=(.*)$/', $a, $m)) $opt[$m[1]] = $m[2];
$dias = max(1, (int)($opt['dias'] ?? 90)); $desde = date('Y-m-d', strtotime('-' . $dias . ' days'));
$so = trim((string)($opt['banco'] ?? ''));
$rel = ['ok' => true, 'relatorio' => 'avaliacoes do assistente', 'desde' => $desde, 'empresas' => [], 'nao_uteis' => [], 'inexistentes' => []];
$v = static function (array $l, array $nomes) { foreach ($nomes as $n) foreach ($l as $k => $x) if (strcasecmp((string)$k, $n) === 0) return $x; return null; };
$curto = static fn($t, int $n) => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$t)), 0, $n);

try {
    $cat = new MenuCatalogoService(GreenPortalDatabase::env());
    foreach ($cat->empresas() as $banco => $pdo) {
        if ($so !== '' && strcasecmp($so, (string)$banco) !== 0) continue;
        try {
            if (!MigracaoCrud::existe($pdo, 'ia_assistente_mensagens')) continue;
            $linhas = MigracaoCrud::selecionar($pdo, 'ia_assistente_mensagens');
            $porConversa = [];
            foreach ($linhas as $l) {
                $quando = (string)($v($l, ['criado_em', 'criadoem', 'data', 'dthr', 'cadastrado_em']) ?? '');
                if ($quando !== '' && substr($quando, 0, 10) < $desde) continue;
                $porConversa[(int)$v($l, ['codconversa'])][(int)$v($l, ['codmensagem'])] = $l;
            }
            $c = ['perguntas' => 0, 'respostas' => 0, 'util' => 0, 'nao_util' => 0, 'sem_avaliacao' => 0, 'inexistente' => 0];
            foreach ($porConversa as $conv => $msgs) {
                ksort($msgs); $ultimaPergunta = '';
                foreach ($msgs as $cod => $l) {
                    $papel = strtoupper((string)$v($l, ['papel']));
                    if ($papel === 'USUARIO') { $c['perguntas']++; $ultimaPergunta = (string)$v($l, ['texto']);
                        if ((int)($v($l, ['funcionalidade_inexistente']) ?? 0) === 1) { $c['inexistente']++; if (count($rel['inexistentes']) < 60) $rel['inexistentes'][] = ['empresa' => $banco, 'pergunta' => $curto($ultimaPergunta, 200), 'necessidade' => $curto($v($l, ['necessidade']) ?? '', 200)]; }
                        continue; }
                    if ($papel !== 'ASSISTENTE' || trim((string)$v($l, ['texto'])) === '') continue;
                    $c['respostas']++;
                    $av = $v($l, ['avaliacao']);
                    if ($av === null || $av === '') { $c['sem_avaliacao']++; continue; }
                    if ((int)$av > 0) { $c['util']++; continue; }
                    $c['nao_util']++;
                    if (count($rel['nao_uteis']) < 100) $rel['nao_uteis'][] = ['empresa' => $banco, 'codmensagem' => $cod, 'tela' => (string)($v($l, ['transacao']) ?? ''),
                        'pergunta' => $curto($ultimaPergunta, 250), 'resposta' => $curto($v($l, ['texto']), 400)];
                }
            }
            if ($c['perguntas'] > 0) $rel['empresas'][$banco] = $c;
        } catch (Throwable $x) { $rel['empresas'][$banco] = ['leitura' => 'não lida: ' . $x->getMessage()]; }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
