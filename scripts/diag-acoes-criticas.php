<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (15/12/2026): inventário dos pontos do código que fazem as três ações críticas decididas pelo usuário
 * (autorização de ação crítica): BAIXAR ORIGINAL (arquivo enviado sai do servidor), MUDAR PERMISSÕES (perfis, permissões, grupos,
 * perfil do usuário) e EXCLUIR EM MASSA (exclusão de várias linhas de uma vez). Lê os .php e .js de principal/, api/, classes/,
 * components/ e assets/js/ e lista arquivo, linha e trecho de cada ocorrência. Não lê banco e não grava nada além da saída.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-acoes-criticas.php > C:\Temp\acoes.json
 */

set_time_limit(0);
$raiz = dirname(__DIR__);
$pastas = ['principal', 'api', 'principal/api', 'classes', 'components', 'assets/js', 'integracao.php'];
$regras = [
    'BAIXAR_ORIGINAL' => [
        '/\breadfile\s*\(/i', '/\bfpassthru\s*\(/i', '/Content-Disposition:\s*attachment/i', '/X-Sendfile/i', '/stream_copy_to_stream\s*\(/i',
    ],
    'MUDAR_PERMISSOES' => [
        '/sp_crud_(insert|update|delete)[^;]{0,200}[\'"](permissoes|perfis?|perfil_permissoes|perfis_permissoes|grupos?_usuarios?|usuario_grupos?|usuarios_grupos?|perfil_menu|permissoes_perfil|usuarios)[\'"]/i',
        '/[\'"](permissoes|perfis_permissoes|perfil_permissoes|usuario_grupos|grupos_usuarios)[\'"]\s*,/i',
        '/CALL\s+sp_[a-z_]*(permiss|perfil|grupo)[a-z_]*\s*\(/i',
        '/codigo_perfil[\'"]\s*=>/i',
    ],
    'EXCLUIR_EM_MASSA' => [
        '/foreach\s*\([^)]*\)[^;{]{0,80}\{?[^}]{0,300}sp_crud_delete/is',
        '/data-delete-cadastro|data-grid-acao-linha="excluir"|excluir_lote|excluir_marcad|excluir_selecionad|delete_selected|deleteSelected|excluirSelecionados|delete_rows|rows_to_delete/i',
        '/DELETE\s+FROM\s+[`\w]+\s+WHERE\s+[^;]{0,120}\bIN\s*\(/i',
        '/CALL\s+sp_[a-z_]*(excluir|delete|limpar)[a-z_]*_(lote|massa|todos)\s*\(/i',
    ],
];
$arquivos = [];
foreach ($pastas as $pp) {
    $c = $raiz . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pp);
    if (is_file($c)) { $arquivos[] = $c; continue; }
    if (!is_dir($c)) continue;
    $it = in_array($pp, ['principal', 'classes', 'assets/js'], true) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($c, FilesystemIterator::SKIP_DOTS)) : new IteratorIterator(new DirectoryIterator($c));
    foreach ($it as $f) {
        if (!$f instanceof SplFileInfo || !$f->isFile()) continue;
        $n = $f->getFilename();
        if (!preg_match('/\.(php|js)$/i', $n) || preg_match('/\.min\.js$|_tmp\.php$|temporario\.php$|^diag/i', $n) || str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) continue;
        $arquivos[] = $f->getPathname();
    }
}
$arquivos = array_values(array_unique($arquivos));
$rel = ['ok' => true, 'somente_leitura' => true, 'arquivos_lidos' => count($arquivos), 'acoes' => []];
foreach ($regras as $acao => $pads) {
    $achados = [];
    foreach ($arquivos as $arq) {
        $txt = (string)@file_get_contents($arq);
        if ($txt === '' || filesize($arq) < 60) continue;
        foreach ($pads as $pad) {
            if (!preg_match_all($pad, $txt, $m, PREG_OFFSET_CAPTURE)) continue;
            foreach ($m[0] as [$trecho, $pos]) {
                $linha = substr_count($txt, "\n", 0, $pos) + 1;
                $rel_ = str_replace('\\', '/', substr($arq, strlen($raiz) + 1));
                $k = $rel_ . ':' . $linha;
                if (isset($achados[$k])) continue;
                $achados[$k] = ['arquivo' => $rel_, 'linha' => $linha, 'trecho' => mb_substr(preg_replace('/\s+/', ' ', $trecho), 0, 160)];
            }
        }
    }
    $porArquivo = [];
    foreach ($achados as $a) $porArquivo[$a['arquivo']][] = $a['linha'] . ': ' . $a['trecho'];
    ksort($porArquivo);
    $rel['acoes'][$acao] = ['ocorrencias' => count($achados), 'arquivos' => count($porArquivo), 'por_arquivo' => $porArquivo];
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
