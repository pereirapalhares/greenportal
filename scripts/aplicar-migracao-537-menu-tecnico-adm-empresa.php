<?php
declare(strict_types=1);

/*
 * Migração 537 (18/12/2026, lote lg895) — teste de usabilidade da Crown, item 11 (menu com telas técnicas).
 * Decisão do usuário: tirar do perfil ADM DA EMPRESA, em todas as empresas, as telas técnicas Logs do sistema, Tokens da API e
 * Caixa de e-mails (o ADMINISTRADOR continua com todas; Layout, Visualizador, Consumo de IA, Regras de e-mail e Pesos do ranking ficam).
 * Em cada empresa: perfis com código ADM_DA_EMPRESA (ou "ADM DA EMPRESA"); apaga as permissões deles nos menus cujas URLs são
 * administracao_logs.php, seguranca_api_tokens.php, administracao_emailsenviados.php e administracao_emails_detalhe.php
 * (sp_crud_delete). Antes de apagar, guarda as linhas em storage/backups/m537-permissoes-AAAAMMDD-HHMMSS.json (para voltar).
 * O perfil padrão PADRAO_ADM_EMPRESA (migração 470) já não recebe essas telas.
 * Uso: php scripts\aplicar-migracao-537-menu-tecnico-adm-empresa.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '537', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'empresas' => []];
const M537_ARQUIVOS = ['administracao_logs.php', 'seguranca_api_tokens.php', 'administracao_emailsenviados.php', 'administracao_emails_detalhe.php'];
const M537_PERFIS = ['ADM_DA_EMPRESA', 'ADM DA EMPRESA'];
$backup = [];

$cat = new MenuCatalogoService($env);
foreach ($cat->empresas() as $banco => $p) {
    $e = ['perfis' => [], 'menus' => [], 'permissoes' => 0];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $perfis = [];
        foreach (MigracaoCrud::selecionar($p, 'perfis') as $x) {
            $x = array_change_key_case($x);
            if (in_array(strtoupper(trim((string)($x['codigo'] ?? ''))), M537_PERFIS, true)) $perfis[(int)$x['codperfil']] = (string)$x['codigo'];
        }
        if (!$perfis) { $rel['empresas'][$banco] = 'sem perfil ADM DA EMPRESA: nada a fazer'; continue; }
        $menus = [];
        foreach (MigracaoCrud::selecionar($p, 'menus') as $m) {
            $m = array_change_key_case($m);
            $arq = strtolower(basename((string)(parse_url((string)($m['url'] ?? ''), PHP_URL_PATH) ?: '')));
            if (in_array($arq, M537_ARQUIVOS, true)) $menus[(int)$m['codmenu']] = trim((string)($m['label_pt'] ?? '') ?: (string)($m['label'] ?? $m['codigo'] ?? ''));
        }
        $e['perfis'] = array_values($perfis); $e['menus'] = array_values($menus);
        if (!$menus) { $e['resultado'] = 'nenhuma das telas no menu desta empresa'; $rel['empresas'][$banco] = $e; continue; }
        foreach (array_keys($perfis) as $cp) {
            foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codperfil' => $cp]) as $perm) {
                $perm = array_change_key_case($perm);
                if (!isset($menus[(int)$perm['codmenu']])) continue;
                $e['permissoes']++;
                $backup[$banco][] = $perm;
                if ($simular) continue;
                $s = $p->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['permissoes', json_encode(['codpermissao' => (int)$perm['codpermissao']])]);
                do { try { $s->fetchAll(); } catch (Throwable) {} } while ($s->nextRowset()); $s->closeCursor();
            }
        }
        $e['resultado'] = $e['permissoes'] === 0 ? 'o perfil já não tinha essas telas' : ($simular ? $e['permissoes'] . ' permissão(ões) serão retiradas' : $e['permissoes'] . ' permissão(ões) retiradas');
        $rel['empresas'][$banco] = $e;
    } catch (Throwable $x) { $rel['ok'] = false; $e['erro'] = 'ERRO: ' . $x->getMessage(); $rel['empresas'][$banco] = $e; }
}
if (!$simular && $backup) {
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $arq = $dir . DIRECTORY_SEPARATOR . 'm537-permissoes-' . date('Ymd-His') . '.json';
    $rel['copia_das_permissoes'] = @file_put_contents($arq, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ? 'storage/backups/' . basename($arq) : 'não gravada';
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
