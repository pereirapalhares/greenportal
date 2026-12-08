<?php
declare(strict_types=1);

/*
 * Migração 457 (08/12/2026) — Ajuda das telas mudadas a partir da reunião de 07/12/2026 (Ricardo):
 * Requisitos legais, Questionário de aplicabilidade, Perfis e Permissões, Serviços, Pesquisa de documentos/Visualizador (QR da cópia)
 * e Setup › Layout. Textos em database/457_ajuda_reuniao_ricardo.php (PT/EN/ES).
 * Universal (ajuda_transacoes): o texto entra no fim da ajuda existente da tela, entre <!-- ajuda-457-<alvo> --> e
 * <!-- /ajuda-457-<alvo> --> (rodar de novo troca o trecho, não duplica). A chave é o código do menu (achado pela URL) e as
 * chaves extras do arquivo; sem nenhuma ajuda, cria a do código do menu (quando o arquivo traz título).
 * Nenhum e-mail ou aviso é enviado.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-457-ajuda-reuniao-ricardo.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '457', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => []];
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('sem ajuda_transacoes no universal');
    $menus = MigracaoCrud::selecionar($u, 'menus', [], 5000);
    foreach (require dirname(__DIR__) . '/database/457_ajuda_reuniao_ricardo.php' as $alvo => $d) {
        $chaves = [];
        foreach ($menus as $m) { $m = array_change_key_case($m); foreach ($d['urls'] as $trecho) if ($trecho !== '' && str_contains(strtolower((string)($m['url'] ?? '')), strtolower($trecho))) $chaves[] = (string)$m['codigo']; }
        $principal = $chaves[0] ?? null;
        $chaves = array_values(array_unique(array_merge($chaves, $d['extra'])));
        $marca = 'ajuda-457-' . $alvo;
        $achou = 0; $info = [];
        foreach ($chaves as $chave) {
            $linha = null;
            foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $chave]) as $x) if (strcasecmp((string)($x['transacao'] ?? ''), $chave) === 0) { $linha = $x; break; }
            if ($linha === null) continue;
            $achou++;
            $dados = [];
            foreach (['pt', 'en', 'es'] as $lg) {
                $velho = trim((string)preg_replace('/\s*<!-- ' . preg_quote($marca, '/') . ' -->.*?<!-- \/' . preg_quote($marca, '/') . ' -->/s', '', (string)($linha['texto_' . $lg] ?? '')));
                $dados['texto_' . $lg] = ($velho === '' ? '' : $velho . "\n") . "<!-- $marca -->" . $d['texto'][$lg] . "<!-- /$marca -->";
            }
            if ($simular) { $info[$chave] = str_contains((string)($linha['texto_pt'] ?? ''), $marca) ? 'já tem o trecho (será regravado)' : 'o trecho será acrescentado'; continue; }
            $chave2 = ['transacao' => (string)$linha['transacao']];
            foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($linha[$pk]) && $linha[$pk] !== '') { $chave2 = [$pk => $linha[$pk]]; break; }
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave2, $dados);
            $info[$chave] = 'trecho gravado';
        }
        if ($achou === 0) {
            $nova = $principal ?? ($d['extra'][0] ?? null);
            if ($d['titulo'] === null || $nova === null) { $info['aviso'] = 'nenhuma ajuda encontrada para ' . implode(', ', $chaves) . ' (nada gravado)'; }
            elseif ($simular) $info[$nova] = 'ajuda será criada';
            else {
                $dados = ['transacao' => $nova, 'ativo' => 1];
                foreach (['pt', 'en', 'es'] as $i => $lg) { $dados['titulo_' . $lg] = $d['titulo'][$i]; $dados['texto_' . $lg] = "<!-- $marca -->" . $d['texto'][$lg] . "<!-- /$marca -->"; }
                MigracaoCrud::inserir($u, 'ajuda_transacoes', $dados);
                $info[$nova] = 'ajuda criada';
            }
        }
        $rel['ajuda'][$alvo] = $info;
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
