<?php
declare(strict_types=1);

/*
 * Migração 511 (15/12/2026): catálogo de funcionalidades do assistente "Como posso ajudar?" (classes/AssistenteAplicacaoService.php).
 * 1. Universal: tabela assistente_funcionalidade e a view (database/511_assistente_funcionalidades.sql).
 * 2. Itens de database/511_assistente_funcionalidades.php: inclui os códigos novos; com --atualizar regrava também os existentes.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-511-assistente-funcionalidades.php [--simular] [--atualizar]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$atualizar = in_array('--atualizar', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '511', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $u = (new MenuCatalogoService($env))->universal();
    $sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/511_assistente_funcionalidades.sql'));
    $blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
    if (count($blocos) !== 2) throw new RuntimeException('Esperados 2 comandos na 511, achados ' . count($blocos));
    $rel['universal'] = MigracaoCrud::existe($u, 'assistente_funcionalidade') ? 'já tem a tabela' : 'sem a tabela (será criada)';
    if (!$simular) foreach ($blocos as $b) $u->exec($b);
    $itens = require dirname(__DIR__) . '/database/511_assistente_funcionalidades.php';
    $atuais = [];
    if (MigracaoCrud::existe($u, 'assistente_funcionalidade')) foreach (MigracaoCrud::selecionar($u, 'assistente_funcionalidade') as $r) { $r = array_change_key_case($r); $atuais[strtoupper((string)$r['codigo'])] = $r; }
    $inc = $alt = $mant = 0;
    foreach ($itens as $i => [$cod, $mod, $tit, $sin, $txt, $tr]) {
        $d = ['modulo' => $mod, 'titulo' => $tit, 'sinonimos' => $sin, 'texto' => $txt, 'transacao' => $tr, 'ordem' => ($i + 1) * 10, 'ativo' => 1, 'alterado_em' => date('Y-m-d H:i:s')];
        if (!isset($atuais[$cod])) { $inc++; if (!$simular) MigracaoCrud::inserir($u, 'assistente_funcionalidade', ['codigo' => $cod] + $d); }
        elseif ($atualizar) { $alt++; if (!$simular) MigracaoCrud::atualizar($u, 'assistente_funcionalidade', ['codfuncionalidade' => (int)$atuais[$cod]['codfuncionalidade']], $d); }
        else $mant++;
    }
    $rel['itens'] = ['no_arquivo' => count($itens), 'incluidos' => $inc, 'atualizados' => $alt, 'mantidos' => $mant];
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
