<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, só leitura): valores gravados nas colunas Sim/Não da Homologação que ganharam a opção vazia no lg1099,
 * aqui (gcrown_dbp) e no legado (green_crown). O lg1102 achou 0 "Sim" em treinamentorealizado: confere se o legado grava outro
 * texto (ex.: "S"), que a lista Sim/Não não mostraria.
 * Uso: php scripts\diagnostico-valores-sim-nao-homologacao.php
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$rel = ['ok' => true, 'diagnostico' => 'valores-sim-nao-homologacao'];
const CAMPOS = [
    ['fo_funcionarioxtiposxcriterios', 'atendeaocriterio'],
    ['fo_funcionarioxtiposxtreinamentos', 'treinamentorealizado'],
    ['fo_fornecedorxcriterios', 'enviadoodocumento'],
    ['fo_produtoquimico', 'produto_controlado'],
    ['fo_produtoquimico', 'aprovado'],
    ['fo_equipamentos', 'aprovado'],
];
try {
    $emp = (new MenuCatalogoService(GreenPortalDatabase::env()))->empresas();
    $p = $emp['gcrown_dbp'] ?? reset($emp);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    foreach (CAMPOS as [$t, $c]) {
        foreach (['gcrown_dbp', 'green_crown'] as $b) {
            try {
                $s = $p->query("SELECT COALESCE(`$c`, '(NULL)') v, COUNT(*) n FROM `$b`.`$t` GROUP BY 1 ORDER BY 2 DESC LIMIT 12");
                $rel["$t.$c"][$b] = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Throwable $e) { $rel["$t.$c"][$b] = 'falha: ' . $e->getMessage(); }
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['falha'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
