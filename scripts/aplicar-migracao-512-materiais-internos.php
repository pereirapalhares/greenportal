<?php
declare(strict_types=1);

/*
 * Migração 512 (15/12/2026): Administração › Materiais internos (só o ADMINISTRADOR). Ver principal/administracao_materiais.php.
 * 1. Universal: tabela material_interno e view vw_material_interno (database/512_materiais_internos.sql).
 * 2. Menu ADMINISTRACAO_MATERIAIS no grupo Administração (mesmo grupo de Unidades), em todas as empresas; a tela também está em
 *    PermissaoTransacao::MENUS_SO_ADMIN, então só o perfil ADMINISTRADOR abre, mesmo que algum perfil receba o menu.
 * 3. Ajuda da tela (ajuda_transacoes) em pt/en/es.
 * 4. Pasta storage/materiais_internos (com .htaccess "Require all denied").
 * Pode ser executada mais de uma vez.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-512-materiais-internos.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$cat = new MenuCatalogoService(GreenPortalDatabase::env());
$rel = ['ok' => true, 'migracao' => '512', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$tit = ['Materiais internos', 'Internal materials', 'Materiales internos'];
$txt = [
    '<p>Área <strong>só do perfil ADMINISTRADOR</strong> para guardar materiais restritos: material de vendas, apresentações comerciais, propostas, contratos-modelo e outros documentos que não devem ser vistos pelos clientes.</p>'
    . '<ul><li><strong>Novo</strong>: abre um popup com título, categoria, descrição, um <strong>link</strong> (ex.: um documento do Claude ou de outro sistema) e/ou um <strong>arquivo</strong> (até 50 MB: PDF, Word, Excel, PowerPoint, imagem, ZIP, texto).</li>'
    . '<li><strong>Editar</strong> (ou duplo clique na linha): muda os dados; enviar outro arquivo substitui o anterior.</li>'
    . '<li><strong>Baixar</strong>: o arquivo sai só por esta tela; cada download fica registrado na auditoria (quem e quando).</li>'
    . '<li><strong>Inativar</strong>: tira o material da lista sem apagar o arquivo; o filtro Situação mostra os inativos e permite reativar.</li></ul>'
    . '<p>Os arquivos ficam numa pasta do servidor que não é acessível pelo navegador. Nenhum outro perfil (nem o ADM DA EMPRESA) abre esta tela, e o assistente "Como posso ajudar?" não fala desta área para outros perfis.</p>',
    '<p>Area <strong>for the ADMINISTRADOR profile only</strong> to keep restricted materials: sales material, commercial presentations, proposals, template contracts and other documents customers must not see.</p>'
    . '<ul><li><strong>New</strong>: opens a popup with title, category, description, a <strong>link</strong> (e.g., a Claude document) and/or a <strong>file</strong> (up to 50 MB: PDF, Word, Excel, PowerPoint, image, ZIP, text).</li>'
    . '<li><strong>Edit</strong> (or double-click the row): changes the data; sending another file replaces the previous one.</li>'
    . '<li><strong>Download</strong>: the file only leaves through this screen; each download is recorded in the audit log (who and when).</li>'
    . '<li><strong>Deactivate</strong>: removes the material from the list without deleting the file; the Status filter shows inactive ones and lets you reactivate.</li></ul>'
    . '<p>Files are kept in a server folder not reachable from the browser. No other profile opens this screen, and the assistant does not mention it to other profiles.</p>',
    '<p>Área <strong>solo del perfil ADMINISTRADOR</strong> para guardar materiales restringidos: material de ventas, presentaciones comerciales, propuestas, contratos modelo y otros documentos que los clientes no deben ver.</p>'
    . '<ul><li><strong>Nuevo</strong>: abre un popup con título, categoría, descripción, un <strong>enlace</strong> (ej.: un documento de Claude) y/o un <strong>archivo</strong> (hasta 50 MB: PDF, Word, Excel, PowerPoint, imagen, ZIP, texto).</li>'
    . '<li><strong>Editar</strong> (o doble clic en la fila): cambia los datos; enviar otro archivo reemplaza el anterior.</li>'
    . '<li><strong>Descargar</strong>: el archivo solo sale por esta pantalla; cada descarga queda en la auditoría (quién y cuándo).</li>'
    . '<li><strong>Inactivar</strong>: quita el material de la lista sin borrar el archivo; el filtro Situación muestra los inactivos y permite reactivar.</li></ul>'
    . '<p>Los archivos quedan en una carpeta del servidor no accesible por el navegador. Ningún otro perfil abre esta pantalla y el asistente no la menciona a otros perfiles.</p>',
];
try {
    $u = $cat->universal();
    // 1. tabela e view
    $sql = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/database/512_materiais_internos.sql'));
    $blocos = array_values(array_filter(array_map(static fn($b) => trim((string)preg_replace('/^\s*--.*$/m', '', $b)), preg_split('/^-- @@\s*$/m', $sql) ?: []), static fn($b) => $b !== ''));
    if (count($blocos) !== 2) throw new RuntimeException('Esperados 2 comandos na 512, achados ' . count($blocos));
    $rel['universal'] = MigracaoCrud::existe($u, 'material_interno') ? 'já tem a tabela' : 'sem a tabela (será criada)';
    if (!$simular) foreach ($blocos as $b) $u->exec($b);
    // 2. menu
    $ref = null;
    foreach (MigracaoCrud::selecionar($u, 'menus') as $m) if (str_ends_with(strtolower((string)($m['url'] ?? '')), 'administracao_unidades.php')) { $ref = $m; break; }
    if (!$ref) throw new RuntimeException('menu de Unidades (administracao_unidades.php) não achado no universal, para saber o grupo Administração');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'PRINCIPAL', 'codigo' => 'ADMINISTRACAO_MATERIAIS', 'label' => $tit[0],
        'label_pt' => $tit[0], 'label_en' => $tit[1], 'label_es' => $tit[2], 'url' => '/principal/administracao_materiais.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => 2, 'icone' => 'bi-briefcase', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'ADMINISTRACAO_MATERIAIS']);
    if ($simular) $rel['menu'] = ($existe ? 'já existe' : 'será criado') . ' no grupo do menu Unidades (codmenu pai ' . $ref['codmenu_pai'] . ')';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    // 3. ajuda
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => 'ADMINISTRACAO_MATERIAIS']) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === 'ADMINISTRACAO_MATERIAIS') { $a = $r; break; } }
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'será atualizada' : 'será incluída';
        elseif (!$a) { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'ADMINISTRACAO_MATERIAIS'] + $d); $rel['ajuda'] = 'incluída'; }
        else { $k = ['transacao' => 'ADMINISTRACAO_MATERIAIS']; foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') { $k = [$pk => $a[$pk]]; break; } MigracaoCrud::atualizar($u, 'ajuda_transacoes', $k, $d); $rel['ajuda'] = 'atualizada'; }
    } else $rel['ajuda'] = 'tabela ajuda_transacoes não existe (nada feito)';
    // 4. pasta
    $pasta = dirname(__DIR__) . '/storage/materiais_internos';
    if ($simular) $rel['pasta'] = is_dir($pasta) ? 'já existe' : 'será criada';
    else {
        if (!is_dir($pasta) && !mkdir($pasta, 0770, true) && !is_dir($pasta)) throw new RuntimeException('não foi possível criar storage/materiais_internos');
        if (!is_file($pasta . '/.htaccess')) file_put_contents($pasta . '/.htaccess', "Require all denied\n");
        $rel['pasta'] = 'ok';
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
