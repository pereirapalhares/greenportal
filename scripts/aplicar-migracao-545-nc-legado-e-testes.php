<?php
declare(strict_types=1);

/*
 * Migração 545 (19/12/2026) — decisões do usuário no reteste da Nathalia (Crown):
 * 1. NCs antigas: "só tirá-las da visão de urgências" (sem mexer nelas). NC parada há mais de 1 ano (DIAS_PARADA > 365: sem passar
 *    de etapa nem ser criada há mais de 365 dias) é LEGADO e sai das telas de urgência: Home de Não Conformidades, Dashboard da
 *    empresa (aba Não conformidades, Visão geral, Indicadores) e Dashboard pessoal (Minhas não conformidades). Elas continuam abertas
 *    e aparecem na Lista geral de ocorrências, em Minhas ocorrências e no Saneamento; o Agente ISO 14001 continua vendo todas.
 *    Como: em cada empresa, as views atuais são copiadas para *_todas (vw_dash_nc_abertas_todas, vw_nc_acoes_vencidas_todas,
 *    vw_dash_nc_resumo_todas) e as originais passam a filtrar o legado; nova vw_dash_nc_legado (as paradas há mais de 1 ano).
 *    Rodar de novo não copia duas vezes. Para voltar atrás: recriar as originais a partir das *_todas.
 * 2. Dados de teste (Crown): os fornecedores de teste "Teste Nathalia Cabreúva" e "Fornecedor Teste" ficam INATIVOS (ativadofor = 'Não')
 *    — saem das pendências e do plano da semana; nada é apagado.
 * Uso: php scripts\aplicar-migracao-545-nc-legado-e-testes.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '545', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'nc_legado' => [], 'fornecedores_teste' => []];
const DIAS_LEGADO = 365;
$TESTES = ['gcrown_dbp' => ['Teste Nathalia Cabreúva', 'Fornecedor Teste']];

$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $col = (string)$p->query('SELECT @@collation_database')->fetchColumn();
        if (str_starts_with($col, 'utf8mb4')) $p->exec("SET NAMES utf8mb4 COLLATE $col");
        $um = static function (string $sql, array $a = []) use ($p) { $s = $p->prepare($sql); $s->execute($a); $v = $s->fetchColumn(); $s->closeCursor(); return $v; };
        $existe = static fn(string $v): bool => (int)$um('SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$v]) > 0;
        $def = static fn(string $v): string => (string)$um('SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$v]);

        // ------------------------------------------------ 1. NC legado
        if (!$existe('vw_dash_nc_abertas')) { $e['nc'] = 'sem os indicadores de NC (migração 366): ignorada'; }
        else {
            $fonte = $existe('vw_dash_nc_abertas_todas') ? 'vw_dash_nc_abertas_todas' : 'vw_dash_nc_abertas';
            $e['nc_abertas'] = (int)$um("SELECT COUNT(*) FROM `$fonte`");
            $e['nc_legado_paradas_mais_1_ano'] = (int)$um("SELECT COUNT(*) FROM `$fonte` WHERE DIAS_PARADA > " . DIAS_LEGADO);
            $e['ja_aplicada'] = $fonte === 'vw_dash_nc_abertas_todas' ? 'sim' : 'não';
            if (!$simular) {
                $copias = ['vw_dash_nc_abertas', 'vw_nc_acoes_vencidas', 'vw_dash_nc_resumo'];
                foreach ($copias as $v) {
                    if (!$existe($v) || $existe($v . '_todas')) continue;
                    $p->exec('CREATE SQL SECURITY INVOKER VIEW `' . $v . '_todas` AS ' . $def($v));
                }
                $p->exec('CREATE OR REPLACE SQL SECURITY INVOKER VIEW `vw_dash_nc_abertas` AS SELECT * FROM `vw_dash_nc_abertas_todas` WHERE `DIAS_PARADA` <= ' . DIAS_LEGADO);
                $p->exec('CREATE OR REPLACE SQL SECURITY INVOKER VIEW `vw_dash_nc_legado` AS SELECT * FROM `vw_dash_nc_abertas_todas` WHERE `DIAS_PARADA` > ' . DIAS_LEGADO);
                if ($existe('vw_nc_acoes_vencidas_todas'))
                    $p->exec('CREATE OR REPLACE SQL SECURITY INVOKER VIEW `vw_nc_acoes_vencidas` AS SELECT a.* FROM `vw_nc_acoes_vencidas_todas` a
                        LEFT JOIN (SELECT `CODOCORRENCIA` FROM `vw_dash_nc_abertas_todas` WHERE `DIAS_PARADA` > ' . DIAS_LEGADO . ') l ON l.`CODOCORRENCIA` = a.`CODOCORRENCIA`
                        WHERE l.`CODOCORRENCIA` IS NULL');
                if ($existe('vw_dash_nc_resumo_todas'))
                    $p->exec("CREATE OR REPLACE SQL SECURITY INVOKER VIEW `vw_dash_nc_resumo` AS
                        SELECT COUNT(*) AS ABERTAS,
                               COALESCE(SUM(`FASE` = 'CRIACAO'), 0) AS CRIACAO, COALESCE(SUM(`FASE` = 'GESTOR'), 0) AS GESTOR,
                               COALESCE(SUM(`FASE` = 'ANALISE'), 0) AS ANALISE, COALESCE(SUM(`FASE` = 'EFICACIA'), 0) AS EFICACIA,
                               COALESCE(SUM(`IDADE_DIAS` > 365), 0) AS MAIS_1_ANO, COALESCE(SUM(`ATRASADA` = 1), 0) AS ATRASADAS,
                               COALESCE(SUM(`IDADE_DIAS` <= 30), 0) AS NOVAS_30
                          FROM `vw_dash_nc_abertas`");
                $e['nc_na_visao_de_urgencias'] = (int)$um('SELECT COUNT(*) FROM `vw_dash_nc_abertas`');
                $e['acoes_vencidas'] = $existe('vw_nc_acoes_vencidas_todas') ? (int)$um('SELECT COUNT(*) FROM `vw_nc_acoes_vencidas_todas`') . ' → ' . (int)$um('SELECT COUNT(*) FROM `vw_nc_acoes_vencidas`') : 'sem a view';
                $e['conferencia'] = $e['nc_na_visao_de_urgencias'] + (int)$um('SELECT COUNT(*) FROM `vw_dash_nc_legado`') === (int)$um('SELECT COUNT(*) FROM `vw_dash_nc_abertas_todas`') ? 'OK' : 'ERRO: as contagens não fecham';
                if ($e['conferencia'] !== 'OK') $rel['ok'] = false;
            }
        }
        $rel['nc_legado'][$banco] = $e;

        // ------------------------------------------------ 2. fornecedores de teste
        if (isset($TESTES[$banco])) {
            $f = [];
            foreach ($TESTES[$banco] as $nome) {
                $s = $p->prepare('SELECT codfornecedor, RAZAOSOCIAL, ativadofor FROM fo_fornecedores WHERE TRIM(RAZAOSOCIAL) = ?'); $s->execute([$nome]);
                $achados = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
                if (!$achados) {
                    $s = $p->prepare('SELECT codfornecedor, RAZAOSOCIAL FROM fo_fornecedores WHERE RAZAOSOCIAL LIKE ? LIMIT 5'); $s->execute(['%' . explode(' ', $nome)[0] . '%' . (explode(' ', $nome)[1] ?? '') . '%']);
                    $parecidos = array_map(static fn($r) => trim((string)$r['RAZAOSOCIAL']) . ' #' . (int)$r['codfornecedor'], $s->fetchAll(PDO::FETCH_ASSOC)); $s->closeCursor();
                    $f[$nome] = 'não encontrado com esse nome exato: nada feito' . ($parecidos ? ' (parecidos: ' . implode('; ', $parecidos) . ')' : '');
                    continue;
                }
                foreach ($achados as $a) {
                    $ativo = in_array(strtolower(trim((string)$a['ativadofor'])), ['sim', 's', '1'], true);
                    $chave = $nome . ' #' . (int)$a['codfornecedor'];
                    if (!$ativo) { $f[$chave] = 'já inativo'; continue; }
                    if ($simular) { $f[$chave] = 'será inativado'; continue; }
                    MigracaoCrud::atualizar($p, 'fo_fornecedores', ['codfornecedor' => (int)$a['codfornecedor']], ['ativadofor' => 'Não']);
                    $f[$chave] = 'inativado';
                }
            }
            $rel['fornecedores_teste'][$banco] = $f;
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = 'ERRO: ' . $x->getMessage(); $rel['nc_legado'][$banco] = $e; }
}

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
