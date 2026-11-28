<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/EmailsRegras.php';
require_once __DIR__ . '/EmailFilaService.php';
require_once __DIR__ . '/SmtpCliente.php';
require_once __DIR__ . '/SmtpConfiguracao.php';

/**
 * Motor do resumo diário de e-mails (migração 428.5, 28/11/2026) — Administração › Regras de e-mail.
 *
 * Em cada empresa, uma vez por dia (scripts/emails-resumo-worker.php, Agendador \GreenSolutions\GreenPortal-EmailsResumo):
 *  1. lê as regras ligadas com o evento disponível (vw_email_regras);
 *  2. para cada regra, quem recebe hoje e o quê (sp_email_regra_previa — a mesma lista da Prévia da tela; na simulação,
 *     sp_email_regra_previa_sim, que controla a repetição em email_regra_envios_sim e não gasta o "Uma vez" de verdade);
 *  3. junta tudo por pessoa: um e-mail por dia, uma seção por regra (assunto e texto de abertura da regra, como no legado) e cada
 *     item com o detalhe do registro (Unidade, Razão social, Documento, Validade, Situação, Responsáveis…). O mesmo item vindo de duas
 *     regras do mesmo evento sai uma vez. Depois de N avisos sem solução (regra), o superior recebe o item numa seção "da sua equipe";
 *  4. SIMULAÇÃO (sempre que o servidor de e-mail não está configurado, ou com --simular): nada é enviado; o resumo é gravado na
 *     Caixa de e-mails (emails_enviados, origem GREENPORTAL, módulo "Resumo diário", situação SIMULADO) para conferência;
 *     ENVIO: o resumo vai para a fila (sp_email_enfileirar, enviada pelo serviço de e-mail) e fica na Caixa como NA_FILA;
 *  5. marca o que saiu por regra × registro × prazo × pessoa (sp_email_regra_envios_marcar), para a repetição da regra valer.
 * Pessoa sem e-mail não recebe (fica contada no relatório). Leitura por views e procedures; gravação só por procedures.
 */
final class EmailsResumo
{
    public const ORIGEM = 'RESUMO_DIARIO';
    public const LIMITE_POR_REGRA = 50000;

    /**
     * Executa o resumo de uma empresa. $opc: simular (bool), forcar (bool: roda mesmo se já rodou hoje), usuario (int: só esta pessoa,
     * sem gravar nada — teste), gravar (bool, padrão true). Devolve o relatório.
     */
    public static function executar(PDO $pdo, string $banco, array $env, array $opc = []): array
    {
        $t0 = microtime(true);
        $smtp = SmtpCliente::configurado($env);
        $sim = !empty($opc['simular']) || !$smtp;
        $soUsuario = (int)($opc['usuario'] ?? 0);
        $gravar = ($opc['gravar'] ?? true) && $soUsuario === 0;
        $modo = $sim ? 'SIMULACAO' : 'ENVIO';
        $rel = ['modo' => $modo, 'smtp_configurado' => $smtp, 'regras' => 0, 'pessoas' => 0, 'emails' => 0, 'itens' => 0, 'sem_email' => 0, 'avisos_superior' => 0, 'por_regra' => []];

        if ($gravar && empty($opc['forcar'])) {
            $s = $pdo->prepare('SELECT COUNT(*) FROM vw_email_resumo_execucoes WHERE data = CURDATE() AND modo = ? AND situacao = ?');
            $s->execute([$modo, 'CONCLUIDA']); $ja = (int)$s->fetchColumn(); $s->closeCursor();
            if ($ja) return $rel + ['status' => 'JA_EXECUTADO_HOJE'];
        }
        $exec = $gravar ? (int)(self::call($pdo, 'CALL sp_email_resumo_execucao(?, ?, ?, ?)', [0, $modo, 'INICIADA', null])[0]['CODEXECUCAO'] ?? 0) : 0;

        try {
            $regras = $pdo->query("SELECT codregra, evento, modulo, evento_nome, nome, assunto, texto FROM vw_email_regras WHERE ativo = 1 AND disponivel = 1 ORDER BY modulo, codregra")->fetchAll(PDO::FETCH_ASSOC);
            $rel['regras'] = count($regras);
            $proc = $sim ? 'sp_email_regra_previa_sim' : 'sp_email_regra_previa';
            $pessoas = []; $vistos = []; $marcas = []; $sup = [];
            foreach ($regras as $r) {
                $cod = (int)$r['codregra'];
                $linhas = self::call($pdo, "CALL $proc(?, ?)", [$cod, self::LIMITE_POR_REGRA]);
                $n = 0;
                $secao = ['assunto' => trim((string)$r['assunto']) ?: ($r['evento'] === 'PERSONALIZADA' ? (string)$r['nome'] : (string)$r['evento_nome']), 'texto' => (string)$r['texto']];
                $evtChave = $r['evento'] === 'PERSONALIZADA' ? 'P' . $cod : (string)$r['evento'];   // personalizadas: cada regra é um "evento" (fontes diferentes)
                foreach ($linhas as $l) {
                    $u = (int)$l['CODUSUARIO'];
                    if ($soUsuario && $u !== $soUsuario && (int)$l['SUPERIOR'] !== $soUsuario) continue;
                    $item = ['titulo' => (string)$l['TITULO'], 'texto' => (string)$l['TEXTO'], 'link' => (string)$l['LINK'], 'detalhe' => (string)($l['DETALHE'] ?? '')];
                    $chave = $u . '|' . $evtChave . '|' . $l['REGISTRO'] . '|' . $l['CHAVE'];
                    if (!isset($vistos[$chave])) {
                        $vistos[$chave] = true;
                        $pessoas[$u] ??= ['nome' => (string)$l['NOME'], 'email' => trim((string)$l['EMAIL']), 'externo' => (int)$l['EXTERNO'], 'secoes' => []];
                        $pessoas[$u]['secoes'][$cod] ??= $secao + ['itens' => []];
                        $pessoas[$u]['secoes'][$cod]['itens'][] = $item;
                        $n++;
                    }
                    $marcas[$cod][$u][] = ['r' => (string)$l['REGISTRO'], 'c' => (string)$l['CHAVE'], 'u' => $u];
                    // depois de N avisos sem solução: cópia ao superior (seção da equipe)
                    $s = (int)$l['SUPERIOR'];
                    if ($s > 0 && $s !== $u && (!$soUsuario || $s === $soUsuario)) {
                        $sup[$s][$cod][] = ['titulo' => trim((string)$l['NOME']) . ': ' . $item['titulo'], 'texto' => $item['texto'] . ' (' . (int)$l['VEZ'] . 'º aviso)', 'link' => $item['link'], 'detalhe' => $item['detalhe']];
                        $rel['avisos_superior']++;
                    }
                }
                $rel['por_regra'][] = ['regra' => $cod, 'evento' => (string)$r['evento'], 'itens' => $n];
            }
            // superiores: nome e e-mail (usuários ativos)
            if ($sup) {
                $ids = array_map('intval', array_keys($sup));
                $s = $pdo->query("SELECT codigo, nome, email, externo FROM vw_email_destinos_opcoes WHERE tipo = 'USUARIO' AND codigo IN (" . implode(',', $ids) . ')');
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $x) {
                    $c = (int)$x['codigo'];
                    $pessoas[$c] ??= ['nome' => (string)$x['nome'], 'email' => trim((string)$x['email']), 'externo' => (int)$x['externo'], 'secoes' => []];
                    foreach ($sup[$c] as $cod => $itens) {
                        $r = array_values(array_filter($regras, static fn($q) => (int)$q['codregra'] === $cod))[0];
                        $pessoas[$c]['secoes']['sup' . $cod] = ['assunto' => 'Da sua equipe — ' . (trim((string)$r['assunto']) ?: (string)$r['evento_nome']),
                            'texto' => 'Estes avisos já foram enviados várias vezes ao responsável e continuam pendentes.', 'itens' => $itens];
                    }
                }
                $s->closeCursor();
            }

            $base = rtrim(trim((string)(SmtpConfiguracao::aplicar($env)['GREENPORTAL_URL'] ?? '')), '/');
            if (!preg_match('#^https?://#i', $base)) $base = '';
            $empresa = self::nomeEmpresa($env, $banco);
            $semEmail = [];
            foreach ($pessoas as $u => $p) {
                $qtd = array_sum(array_map(static fn($x) => count($x['itens']), $p['secoes']));
                if (!$qtd) continue;
                $rel['pessoas']++; $rel['itens'] += $qtd;
                if ($p['email'] === '' || !filter_var(explode(';', $p['email'])[0], FILTER_VALIDATE_EMAIL)) { $rel['sem_email']++; $semEmail[$u] = true; continue; }
                [$assunto, $texto] = EmailsRegras::resumo($p['nome'], array_values($p['secoes']), $base);
                $transacao = sprintf('Resumo diário%s — %d item(ns) de %d regra(s)', $sim ? ' (simulação)' : '', $qtd, count($p['secoes']));
                if ($soUsuario) { $rel['amostra'] = ['para' => $p['nome'], 'email' => $p['email'], 'assunto' => $assunto, 'texto' => $texto, 'html' => EmailFilaService::html($empresa, $assunto, $texto)]; $rel['emails']++; continue; }
                if (!$gravar) { $rel['emails']++; continue; }
                $fila = 0;
                if (!$sim) {
                    $q = self::call($pdo, 'CALL sp_email_enfileirar(?, ?, ?, ?, ?, ?)', [$p['email'], $p['nome'], mb_substr($assunto, 0, 255), $texto, self::ORIGEM, 'RESUMO:' . date('Y-m-d') . ':' . $u]);
                    $fila = (int)($q[0]['codemail'] ?? $q[0]['CODEMAIL'] ?? 0);
                }
                self::call($pdo, 'CALL sp_email_resumo_registrar(?, ?, ?, ?, ?, ?, ?)', [$p['email'], $p['nome'], mb_substr($assunto, 0, 500),
                    EmailFilaService::html($empresa, $assunto, $texto), $sim ? 'SIMULADO' : 'NA_FILA', $fila, $transacao]);
                $rel['emails']++;
            }
            // marca o que saiu (quem não tem e-mail não conta: recebe quando o cadastro for corrigido)
            if ($gravar) foreach ($marcas as $cod => $porUsuario) {
                $lista = [];
                foreach ($porUsuario as $u => $itens) if (!isset($semEmail[$u])) array_push($lista, ...$itens);
                foreach (array_chunk($lista, 2000) as $lote) self::call($pdo, 'CALL sp_email_regra_envios_marcar(?, ?, ?)', [$cod, $sim ? 1 : 0, json_encode($lote, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
            }
            $rel['tempo_seg'] = round(microtime(true) - $t0, 1);
            if ($exec) self::call($pdo, 'CALL sp_email_resumo_execucao(?, ?, ?, ?)', [$exec, $modo, 'CONCLUIDA', json_encode(array_diff_key($rel, ['por_regra' => 1, 'amostra' => 1]), JSON_UNESCAPED_UNICODE)]);
            return $rel + ['status' => 'CONCLUIDA'];
        } catch (Throwable $e) {
            if ($exec) { try { self::call($pdo, 'CALL sp_email_resumo_execucao(?, ?, ?, ?)', [$exec, $modo, 'ERRO', json_encode(['erro' => mb_substr($e->getMessage(), 0, 500)], JSON_UNESCAPED_UNICODE)]); } catch (Throwable) {} }
            throw $e;
        }
    }

    public static function nomeEmpresa(array $env, string $banco): string
    {
        try {
            $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
            $s = $u->prepare('SELECT nome FROM empresa WHERE banco_dados = ? ORDER BY codempresa LIMIT 1');
            $s->execute([$banco]); $n = trim((string)($s->fetchColumn() ?: '')); $s->closeCursor();
            return $n;
        } catch (Throwable) { return ''; }
    }

    private static function call(PDO $pdo, string $sql, array $p): array
    {
        $s = $pdo->prepare($sql); $s->execute($p);
        $r = $s->columnCount() > 0 ? $s->fetchAll(PDO::FETCH_ASSOC) : [];
        while ($s->nextRowset()) { }
        $s->closeCursor();
        return $r;
    }
}
