<?php
declare(strict_types=1);

/*
 * Migração 494 (12/12/2026) — empresas criadas pela Nova empresa (scripts/criar-empresa-nova.php): o diagnóstico
 * scripts/diag-empresas-novas.php achou cadastros de configuração que a criação não copiou do gmodelo_dbp. Em cada banco criado
 * (empresa_nova SITUACAO = CRIADA, ou --banco=):
 *   1. fo_regras_documentos (regras automáticas da Homologação, migração 301): copiadas da MODELO, todas DESLIGADAS (como nos
 *      bancos novos da 301; ligar pela tela depois de conferir), só se o banco não tiver nenhuma;
 *   2. busca_relacao e busca_dicionario (Pesquisa de documentos, migração 264): copiados da MODELO, só se estiverem vazios;
 *   3. resp_auto_controle (responsáveis automáticos, migração 345): sem a marca de cada área, sp_resp_auto_pendentes não acha nada
 *      (JOIN com o controle) e NENHUM item novo recebe responsável automático. Grava a marca como a 345: o que já existe fica como
 *      está; área vazia = 0 (todos os itens novos);
 *   4. email_regras: converte os lembretes de NC (nc_lembrete_regras, copiados na criação) em regras de e-mail INATIVAS, como a 428
 *      fez nas outras empresas (EmailsRegras::migrar, sem banco do legado).
 * Também mostra a diferença da view vw_situacao_legal_itens em relação à MODELO (só informa; nada muda nela).
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-494-empresas-novas-catalogos.php [--simular] [--banco=garno_dbp]
 * Pode ser executada mais de uma vez (nada é duplicado).
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/ResponsavelAutomatico.php';
require_once dirname(__DIR__) . '/classes/EmailsRegras.php';

const M494_MODELO = 'gmodelo_dbp';
$args = $argv ?? [];
$simular = in_array('--simular', $args, true);
$filtro = [];
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $filtro = array_filter(array_map('trim', explode(',', strtolower(substr($a, 8)))));
$env = GreenPortalDatabase::env();
$univ = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$u = GreenPortalDatabase::connect($env, $univ, 'GUNIVERSAL'); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$criados = [];
foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); if ((string)$l['SITUACAO'] === 'CRIADA' && trim((string)$l['BANCO']) !== '') $criados[] = strtolower(trim((string)$l['BANCO'])); }
$bancos = $filtro ? array_values(array_intersect($filtro, $criados)) : $criados;
$rel = ['ok' => true, 'migracao' => '494', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'bancos' => []];
if ($filtro && array_diff($filtro, $criados)) $rel['ignorados'] = ['nao_criados_pela_nova_empresa' => array_values(array_diff($filtro, $criados))];
$q = static fn(string $x): string => '`' . str_replace('`', '', $x) . '`';
$norm = static fn(string $d): string => (string)preg_replace(['/`?\bg[a-z0-9_]+_dbp\b`?\./i', '/\s+/'], ['', ' '], strtolower(trim($d)));

foreach ($bancos as $banco) {
    $info = [];
    try {
        $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
        $conta = static fn(string $b, string $t): int => (int)$p->query('SELECT COUNT(*) FROM ' . $q($b) . '.' . $q($t))->fetchColumn();
        // 1 e 2. catálogos da MODELO
        foreach (['fo_regras_documentos' => true, 'busca_relacao' => false, 'busca_dicionario' => false] as $t => $desligar) {
            $n = $conta($banco, $t); $m = $conta(M494_MODELO, $t);
            if ($n > 0) { $info[$t] = "já tem $n linha(s)"; continue; }
            if ($simular) { $info[$t] = "copiaria $m linha(s) da MODELO" . ($desligar ? ' (desligadas)' : ''); continue; }
            $p->exec('SET FOREIGN_KEY_CHECKS = 0');
            try { $c = (int)$p->exec('INSERT INTO ' . $q($banco) . '.' . $q($t) . ' SELECT * FROM ' . $q(M494_MODELO) . '.' . $q($t)); } finally { $p->exec('SET FOREIGN_KEY_CHECKS = 1'); }
            if ($desligar) $p->exec('UPDATE ' . $q($t) . ' SET ativo = 0');
            $info[$t] = "$c linha(s) copiada(s)" . ($desligar ? ', todas desligadas' : '');
        }
        // 3. marca dos responsáveis automáticos
        $marcas = [];
        $atual = []; foreach ($p->query('SELECT AREA, MAX(ITEM_ID) AS ULTIMO FROM vw_resp_auto_itens GROUP BY AREA')->fetchAll(PDO::FETCH_ASSOC) as $r) $atual[(string)$r['AREA']] = (int)$r['ULTIMO'];
        foreach (array_keys(ResponsavelAutomatico::AREAS) as $a) {
            if (MigracaoCrud::primeiro($p, 'resp_auto_controle', ['AREA' => $a])) { $marcas[$a] = 'já tinha a marca'; continue; }
            $ult = $atual[$a] ?? 0;
            if (!$simular) MigracaoCrud::inserir($p, 'resp_auto_controle', ['AREA' => $a, 'ULTIMO_ID' => $ult]);
            $marcas[$a] = ($simular ? 'gravaria' : 'gravada') . ': itens a partir do nº ' . ($ult + 1);
        }
        $info['resp_auto_controle'] = $marcas;
        // 4. regras de e-mail a partir dos lembretes de NC
        $info['email_regras_antes'] = $conta($banco, 'email_regras');
        $mig = EmailsRegras::migrar($p, $banco, '', !$simular);
        $info['email_regras'] = ['lembretes_nc' => $mig['nc_lembretes'] ?? null, 'ja_existiam' => $mig['ja_existiam'] ?? null, 'migradas' => count($mig['migradas'] ?? [])];
        // informativo: vw_situacao_legal_itens × MODELO
        $def = static function (string $b) use ($p): string { $s = $p->prepare('SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'); $s->execute([$b, 'vw_situacao_legal_itens']); return (string)$s->fetchColumn(); };
        $a = $norm($def($banco)); $b = $norm($def(M494_MODELO));
        if ($a !== $b) { $i = 0; $lim = min(strlen($a), strlen($b)); while ($i < $lim && $a[$i] === $b[$i]) $i++;
            $info['vw_situacao_legal_itens'] = ['tamanho_banco' => strlen($a), 'tamanho_modelo' => strlen($b), 'banco' => substr($a, max(0, $i - 80), 260), 'modelo' => substr($b, max(0, $i - 80), 260)]; }
        else $info['vw_situacao_legal_itens'] = 'igual à MODELO';
    } catch (Throwable $e) { $rel['ok'] = false; $info['erro'] = $e->getMessage(); }
    $rel['bancos'][$banco] = $info;
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
