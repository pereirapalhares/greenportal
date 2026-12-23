<?php
declare(strict_types=1);

/*
 * Diagnóstico (21/12/2026, só leitura) — Minhas ocorrências da luisa.alencar (Crown): por que aparecem NCs em que gestor e
 * responsável são outras pessoas. Mostra a definição de vminhasocorrenciasnc e, para a usuária, por qual papel cada NC entra.
 * Uso: php scripts\diagnostico-minhas-ocorrencias-luisa.php [--login=luisa.alencar]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$login = 'luisa.alencar';
foreach ($argv ?? [] as $a) if (preg_match('/^--login=([A-Za-z0-9._@-]+)$/', $a, $m)) $login = $m[1];
$rel = ['ok' => true, 'diagnostico' => 'minhas-ocorrencias', 'login' => $login];
try {
    $p = null;
    foreach ((new MenuCatalogoService(GreenPortalDatabase::env()))->empresas() as $banco => $c) if ($banco === 'gcrown_dbp') $p = $c;
    if (!$p) throw new RuntimeException('banco gcrown_dbp não encontrado');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor(); return $r; };
    // 2ª versão (lg970): a coluna do login muda de nome; procura pelas colunas que existem e, por fim, pelo nome
    $colsU = array_map('strtolower', array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios'"), 'COLUMN_NAME'));
    $conds = []; $args = [];
    foreach (['login', 'usuario', 'loginusuario', 'nomeusuario', 'dsclogin', 'userlogin'] as $c) if (in_array($c, $colsU, true)) { $conds[] = "LOWER(`$c`) = LOWER(?)"; $args[] = $login; }
    foreach (['email', 'dscemail', 'e_mail'] as $c) if (in_array($c, $colsU, true)) { $conds[] = "LOWER(`$c`) LIKE ?"; $args[] = strtolower($login) . '@%'; }
    $conds[] = "nome LIKE ?"; $args[] = '%Luisa Lopes Alencar%';
    $u = $q('SELECT codusuario, nome, ativo FROM usuarios WHERE ' . implode(' OR ', $conds) . ' LIMIT 3', $args);
    if (!$u) throw new RuntimeException('usuária não encontrada');
    $uid = (int)$u[0]['codusuario'];
    $rel['usuario'] = ['codusuario' => $uid, 'nome' => $u[0]['nome'], 'ativo' => $u[0]['ativo']];
    $def = $q("SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vminhasocorrenciasnc'");
    $d = (string)($def[0]['VIEW_DEFINITION'] ?? '');
    $d = preg_replace('/`[a-z0-9_]+`\./i', '', $d);
    $rel['view_tamanho'] = strlen($d);
    $rel['view_definicao_partes'] = str_split($d, 900);
    $cods = array_map(static fn($r) => (int)$r['CODOCORRENCIA'], $q('SELECT DISTINCT CODOCORRENCIA FROM vminhasocorrenciasnc WHERE CODUSUARIO_ENVOLVIDO = ?', [$uid]));
    $rel['ncs_na_tela'] = count($cods);
    // papel: colunas de vw_nc_ocorrencia que guardam usuários
    $cols = array_column($q("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vw_nc_ocorrencia' AND COLUMN_NAME LIKE 'CODUSUARIO%'"), 'COLUMN_NAME');
    $rel['colunas_usuario_vw_nc_ocorrencia'] = $cols;
    $papeis = []; $semPapel = [];
    if ($cods && $cols) {
        $rows = $q('SELECT CODOCORRENCIA, ' . implode(', ', array_map(static fn($c) => '`' . $c . '`', $cols)) . ' FROM vw_nc_ocorrencia WHERE CODOCORRENCIA IN (' . implode(',', $cods) . ')');
        foreach ($rows as $r) {
            $tem = [];
            foreach ($cols as $c) if ((int)$r[$c] === $uid) $tem[] = $c;
            if ($tem) foreach ($tem as $c) $papeis[$c] = ($papeis[$c] ?? 0) + 1; else $semPapel[] = (int)$r['CODOCORRENCIA'];
        }
    }
    $rel['ncs_por_papel_direto'] = $papeis;
    $rel['ncs_sem_papel_direto'] = count($semPapel);
    // Das sem papel direto: ações do plano, lista de distribuição, participantes
    $extra = [];
    if ($semPapel) {
        $in = implode(',', array_slice($semPapel, 0, 2000));
        foreach ([
            'responsavel_de_acao' => "SELECT COUNT(DISTINCT codocorrencia) n FROM nc_planodeacao WHERE codocorrencia IN ($in) AND codusuario_responsavel = ?",
            'lista_distribuicao' => "SELECT COUNT(DISTINCT o.codocorrencia) n FROM nc_ocorrencia o JOIN nc_listadistribuicaoxusuarios l ON l.codlista = o.codlista WHERE o.codocorrencia IN ($in) AND l.codusuario = ?",
        ] as $k => $sql) { try { $extra[$k] = (int)($q($sql, [$uid])[0]['n'] ?? 0); } catch (Throwable $x) { $extra[$k] = 'não consultado: ' . mb_substr($x->getMessage(), 0, 160); } }
        $amostra = $q("SELECT CODOCORRENCIA, NRANO, DSCUNIDADE, ETAPA, NOME_GESTOR, NOME_RESPONSAVEL, NOME_EMISSOR, DSCLISTA FROM vminhasocorrenciasnc WHERE CODUSUARIO_ENVOLVIDO = ? AND CODOCORRENCIA IN ($in) LIMIT 8", [$uid]);
        $extra['amostra'] = $amostra;
    }
    $rel['sem_papel_direto_detalhe'] = $extra;
} catch (Throwable $x) { $rel['ok'] = false; $rel['falha'] = $x->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
