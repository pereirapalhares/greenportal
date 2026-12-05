<?php
declare(strict_types=1);

/*
 * Visualizador único do GreenPortal — entrega 1 (migração 438; requisitos do visualizador v1.5: VIS-01 a 05, 07, 10 e PERF-01 a 08,
 * 10 a 12, 15 a 17). Abre PDFs do GED e documentos convertidos para PDF (Word, PowerPoint, DWG...) sem carregar o arquivo inteiro:
 *   - o PDF é lido por faixas (HTTP Range) pela API do GED, que confere sessão, permissão e unidade a cada pedido;
 *   - só as páginas visíveis (e as vizinhas) são desenhadas; as distantes saem da memória (paginação virtual);
 *   - o serviço do orquestrador prepara o PDF uma vez por revisão (tamanho das páginas, miniaturas, texto por página) e a busca é
 *     feita no servidor, no índice; enquanto o preparo não termina, a busca corre aqui, página a página, e pode ser cancelada.
 * Ligado por empresa (visualizador_config NOVO_VISUALIZADOR = 1): principal/visualizador_arquivo.php redireciona para cá.
 * Parâmetros: u = endereço do arquivo em api/gestao_arquivos.php (como no visualizador atual); p = página; zoom = %.
 */

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/GedPermissaoTipo.php';
require_once dirname(__DIR__) . '/classes/VisualizadorPrevia.php';
$t = static fn(string $k, array $p): string => IdiomaService::t('visualizador.novo.' . $k, $p);
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit($h($t('sessao', ['pt' => 'Sua sessão expirou. Entre novamente no portal.', 'en' => 'Your session has expired. Please sign in again.', 'es' => 'Su sesión expiró. Vuelva a entrar al portal.']))); }

// Endereço do arquivo: só api/gestao_arquivos.php, remontado aqui (a API confere tudo de novo a cada pedido)
$u = (string)($_GET['u'] ?? '');
$partes = parse_url($u);
parse_str((string)($partes['query'] ?? ''), $q);
if (basename((string)($partes['path'] ?? '')) !== 'gestao_arquivos.php' || empty($q['tipo']) || empty($q['valor']) || (string)($q['arquivo'] ?? '') === '') {
    http_response_code(400); exit($h($t('invalido', ['pt' => 'Arquivo inválido.', 'en' => 'Invalid file.', 'es' => 'Archivo inválido.'])));
}
unset($q['action']);
$q = array_intersect_key($q, array_flip(['tipo', 'valor', 'arquivo', 'chave', 'CODUNIDADE', 'CODLEGISLACAO']));
$tipo = strtolower(trim((string)$q['tipo']));
$valor = (int)$q['valor'];
$arquivo = basename((string)$q['arquivo']);
$permissao = GedPermissaoTipo::obter($tipo);
if (empty($permissao['pode_visualizar'])) { http_response_code(403); exit($h($t('sem_permissao', ['pt' => 'Sem permissão para visualizar arquivos.', 'en' => 'Not allowed to view files.', 'es' => 'Sin permiso para ver archivos.']))); }
$ext = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
$formato = VisualizadorPrevia::formato($ext);
$alvo = VisualizadorPrevia::alvo($ext);
// Este visualizador trata PDF, o que vira PDF e, desde a migração 442, as fotos (JPG, PNG, GIF, BMP, WEBP: embrulhadas em PDF
// no servidor); os demais formatos continuam no visualizador atual
$fotoPdf = $formato === 'imagem' && is_file(dirname(__DIR__) . '/classes/VisualizadorImagem.php') && (require_once dirname(__DIR__) . '/classes/VisualizadorImagem.php') && VisualizadorImagem::suportada($ext);
if (!($formato === 'pdf' || ($formato === 'previa' && $alvo === 'pdf') || $fotoPdf)) {
    header('Location: visualizador_arquivo.php?' . http_build_query(['u' => $u, 'classico' => 1]), true, 302);
    exit;
}

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/TenantContext.php';
$podeBaixar = !empty($permissao['pode_baixar_arquivos']);
$obsoleto = null;
try {
    $tenant = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
    // Dono do arquivo (quem enviou) pode baixar e imprimir o que enviou (a API confere de novo)
    if (!$podeBaixar) $podeBaixar = isset(GedPermissaoTipo::arquivosDoUsuario($tenant, $tipo, $valor)[$arquivo]);
    // Revisão que não é mais a vigente (Controles: versões anteriores do documento, migração 421)
    if ($tipo === 'controles' && is_file(dirname(__DIR__) . '/classes/ControleVersaoDistribuicao.php')) {
        require_once dirname(__DIR__) . '/classes/ControleVersaoDistribuicao.php';
        $obs = ControleVersaoDistribuicao::obsoletos($tenant, $valor);
        if (isset($obs[$arquivo])) $obsoleto = (string)$obs[$arquivo];
    }
} catch (Throwable) { /* sem banco: segue sem o dono e sem a faixa */ }
// Comentários e marcações (migração 439): token das gravações e permissões da transação COMENTARIOS_DOCUMENTOS
require_once dirname(__DIR__) . '/classes/VisualizadorComentarios.php';
if (empty($_SESSION['visualizador_csrf'])) $_SESSION['visualizador_csrf'] = bin2hex(random_bytes(32));
$csrfVisualizador = (string)$_SESSION['visualizador_csrf'];
$permComentarios = VisualizadorComentarios::permissoes();
// Carimbos e marcas d'água (migração 440): os que valem para a unidade do registro, o tipo do documento e o perfil
$carimbosTela = []; $marcasTela = [];
try {
    if (isset($tenant)) {
        require_once dirname(__DIR__) . '/classes/VisualizadorCarimbos.php';
        require_once dirname(__DIR__) . '/classes/GedTipos.php';
        $unidadeRegistro = GedTipos::unidade($tenant, $tipo, $valor);
        $ctxMarca = ['usuario' => (string)($_SESSION['usuario']['nome'] ?? ''), 'login' => (string)($_SESSION['usuario']['login'] ?? $_SESSION['usuario']['userid'] ?? ''),
            'perfil' => (string)($_SESSION['usuario']['codigo_perfil'] ?? ''), 'empresa' => (string)($_SESSION['tenant']['nome'] ?? $_SESSION['tenant']['empresa_nome'] ?? ''),
            'unidade' => $unidadeRegistro > 0 ? (VisualizadorCarimbos::unidades($tenant)[$unidadeRegistro] ?? '') : '',
            'documento' => (string)preg_replace('/^\d{8}_\d{6}_[0-9a-f]{8}_/', '', $arquivo), 'idioma' => IdiomaService::idioma()];
        $marcasTela = VisualizadorCarimbos::marcasTela($tenant, $tipo, $unidadeRegistro, $ctxMarca);
        if ($permComentarios['comentar']) $carimbosTela = VisualizadorCarimbos::carimbosTela($tenant, $tipo, $unidadeRegistro, $ctxMarca['perfil'], $ctxMarca['idioma']);
    }
} catch (Throwable) { /* sem a migração 440: sem carimbos e sem marca d'água */ }
// Cópia controlada (migração 441): Baixar e Imprimir geram no servidor o PDF com marca d'água, carimbos, rodapé e QR
$copiaLigada = false; $podeOriginal = true;
try {
    if ($podeBaixar && isset($tenant)) {
        require_once dirname(__DIR__) . '/classes/VisualizadorCopia.php';
        $copiaLigada = VisualizadorCopia::ligada($tenant) && GreenPortalDatabase::call($tenant, 'CALL sp_crud_select(:t,NULL,NULL,1,0)', ['t' => 'vw_doc_copias']) !== null;
        // migração 442: com a cópia ligada, o original (sem marca d'água) só para os perfis de ORIGINAL_PERFIS ou quem enviou o arquivo
        if ($copiaLigada) $podeOriginal = VisualizadorCopia::podeOriginal($tenant, (string)($_SESSION['usuario']['codigo_perfil'] ?? '')) || isset(GedPermissaoTipo::arquivosDoUsuario($tenant, $tipo, $valor)[$arquivo]);
    }
}
catch (Throwable) { $copiaLigada = false; /* sem a migração 441 */ }
session_write_close();

$api = 'api/gestao_arquivos.php?';
$urls = [
    'ver' => $formato === 'pdf' ? $api . http_build_query($q + ['action' => 'visualizar']) : '',
    'estado_previa' => $formato !== 'pdf' ? $api . http_build_query($q + ['action' => 'previa_estado']) : '',
    'indice' => $api . http_build_query($q + ['action' => 'indice_estado']),
    'buscar' => $api . http_build_query($q + ['action' => 'buscar']),
    'miniatura' => $api . http_build_query($q + ['action' => 'miniatura']),
    'ocr' => $api . http_build_query($q + ['action' => 'ocr_pagina']),
    // entrega 6: comparar com outro arquivo do mesmo registro (lista dos arquivos, base da API e diferenças de texto)
    'lista' => $api . http_build_query(array_diff_key($q, ['arquivo' => 1]) + ['action' => 'list']),
    'api_base' => $api . http_build_query(array_diff_key($q, ['arquivo' => 1])),
    'comparar' => $api . http_build_query($q + ['action' => 'comparar']),
    'baixar' => $podeBaixar ? $api . http_build_query($q + ['action' => 'download']) : '',
    'original' => $podeBaixar && $podeOriginal ? $api . http_build_query($q + ['action' => 'download', 'original' => 1]) : '',
    'copia' => $podeBaixar ? $api . http_build_query($q + ['action' => 'copia']) : '',
    'classico' => $copiaLigada && !$podeOriginal ? '' : 'visualizador_arquivo.php?' . http_build_query(['u' => $u, 'classico' => 1]),
    'proprio' => 'visualizador.php?' . http_build_query(['u' => $u]),
    'ajuda' => 'api/ajuda.php?action=transacao&chaves=VISUALIZADOR',
];
$pagina = max(1, (int)($_GET['p'] ?? 1));
$comentarios = ['api' => 'api/visualizador_comentarios.php', 'csrf' => $csrfVisualizador, 'tipo' => $tipo, 'valor' => $valor, 'arquivo' => $arquivo, 'carimbos' => $carimbosTela,
    'permissoes' => $permComentarios, 'cores' => VisualizadorComentarios::CORES, 'foco' => max(0, (int)($_GET['c'] ?? 0))];
$zoom = max(0, min(400, (int)($_GET['zoom'] ?? 0)));
$x = static fn(string $k, string $pt, string $en, string $es): string => $t($k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$T = [
    'carregando' => $x('carregando', 'Abrindo o documento...', 'Opening the document...', 'Abriendo el documento...'),
    'convertendo' => $x('convertendo', 'Preparando a visualização (conversão para PDF)...', 'Preparing the preview (conversion to PDF)...', 'Preparando la vista (conversión a PDF)...'),
    'fila' => $x('fila', 'Arquivos na frente na fila: {n}', 'Files ahead in the queue: {n}', 'Archivos por delante en la cola: {n}'),
    'parado' => $x('parado', 'A conversão está demorando mais que o normal. O serviço do Agendador do Windows pode estar parado: avise o administrador do sistema.', 'The conversion is taking longer than usual. The Windows Task Scheduler service may be stopped: tell the system administrator.', 'La conversión está tardando más de lo normal. El servicio del Programador de tareas de Windows puede estar detenido: avise al administrador del sistema.'),
    'erro' => $x('erro', 'Não foi possível exibir o documento.', 'Could not display the document.', 'No fue posible mostrar el documento.'),
    'erro_conversao' => $x('erro_conversao', 'Não foi possível converter o arquivo para visualização.', 'The file could not be converted for preview.', 'No fue posible convertir el archivo para la vista.'),
    'pagina' => $x('pagina', 'Página', 'Page', 'Página'),
    'de' => $x('de', 'de', 'of', 'de'),
    'anterior' => $x('anterior', 'Página anterior', 'Previous page', 'Página anterior'),
    'proxima' => $x('proxima', 'Próxima página', 'Next page', 'Página siguiente'),
    'menos' => $x('menos', 'Diminuir', 'Zoom out', 'Reducir'),
    'mais' => $x('mais', 'Aumentar', 'Zoom in', 'Aumentar'),
    'largura' => $x('largura', 'Ajustar à largura', 'Fit width', 'Ajustar al ancho'),
    'inteira' => $x('inteira', 'Página inteira', 'Whole page', 'Página entera'),
    'girar' => $x('girar', 'Girar (só na tela)', 'Rotate (on screen only)', 'Girar (solo en pantalla)'),
    'tela_cheia' => $x('tela_cheia', 'Tela cheia', 'Full screen', 'Pantalla completa'),
    'miniaturas' => $x('miniaturas', 'Miniaturas', 'Thumbnails', 'Miniaturas'),
    'buscar' => $x('buscar', 'Buscar no documento', 'Search the document', 'Buscar en el documento'),
    'resultados' => $x('resultados', 'Resultados da busca', 'Search results', 'Resultados de la búsqueda'),
    'nenhum' => $x('nenhum', 'Nenhuma ocorrência.', 'No matches.', 'Ninguna coincidencia.'),
    'total' => $x('total', '{n} ocorrências em {p} páginas', '{n} matches on {p} pages', '{n} coincidencias en {p} páginas'),
    'total1' => $x('total1', '1 ocorrência', '1 match', '1 coincidencia'),
    'mais_resultados' => $x('mais_resultados', 'Carregar mais resultados', 'Load more results', 'Cargar más resultados'),
    'ocorrencias' => $x('ocorrencias', '{n} na página', '{n} on the page', '{n} en la página'),
    'procurando' => $x('procurando', 'Procurando... página {i} de {n}', 'Searching... page {i} of {n}', 'Buscando... página {i} de {n}'),
    'cancelar' => $x('cancelar', 'Cancelar', 'Cancel', 'Cancelar'),
    'cancelada' => $x('cancelada', 'Busca cancelada.', 'Search cancelled.', 'Búsqueda cancelada.'),
    'busca_local' => $x('busca_local', 'O índice do documento ainda está sendo preparado; a busca está sendo feita aqui, página a página.', 'The document index is still being prepared; the search is running here, page by page.', 'El índice del documento aún se está preparando; la búsqueda se hace aquí, página por página.'),
    'sem_texto' => $x('sem_texto', 'Documento escaneado ({n} páginas sem texto): a busca encontra só o que tem texto.', 'Scanned document ({n} pages without text): search only finds text pages.', 'Documento escaneado ({n} páginas sin texto): la búsqueda solo encuentra lo que tiene texto.'),
    'preparando_indice' => $x('preparando_indice', 'Preparando o documento para busca rápida: {f} de {t} páginas.', 'Preparing the document for fast search: {f} of {t} pages.', 'Preparando el documento para búsqueda rápida: {f} de {t} páginas.'),
    'ocr_lendo' => $x('ocr_lendo', 'Lendo o texto das páginas escaneadas (OCR): {f} de {t}. A busca já encontra o que foi lido.', 'Reading the scanned pages (OCR): {f} of {t}. Search already finds what has been read.', 'Leyendo las páginas escaneadas (OCR): {f} de {t}. La búsqueda ya encuentra lo leído.'),
    'ocr_pronto' => $x('ocr_pronto', '{n} página(s) escaneada(s) lida(s) por OCR: a busca encontra o texto delas.', '{n} scanned page(s) read by OCR: search finds their text.', '{n} página(s) escaneada(s) leída(s) por OCR: la búsqueda encuentra su texto.'),
    'cp_fila' => $x('cp_fila', '{n} pedido(s) na frente', '{n} request(s) ahead', '{n} pedido(s) adelante'),
    'cp_parado' => $x('cp_parado', 'O serviço do servidor ainda não começou; se demorar, confira Administração › Serviços.', 'The server service has not started yet; if it takes long, check Administration › Services.', 'El servicio del servidor aún no empezó; si tarda, revise Administración › Servicios.'),
    'cmp_botao' => $x('cmp_botao', 'Comparar com outra revisão', 'Compare with another revision', 'Comparar con otra revisión'),
    'cmp_titulo' => $x('cmp_titulo', 'Comparação de revisões', 'Revision comparison', 'Comparación de revisiones'),
    'cmp_escolher' => $x('cmp_escolher', 'Comparar com', 'Compare with', 'Comparar con'),
    'cmp_explica' => $x('cmp_explica', 'Escolha outro arquivo deste registro (por exemplo, a revisão anterior).', 'Pick another file of this record (for example, the previous revision).', 'Elija otro archivo de este registro (por ejemplo, la revisión anterior).'),
    'cmp_nenhum' => $x('cmp_nenhum', 'Não há outro arquivo deste registro que possa ser comparado.', 'There is no other file in this record that can be compared.', 'No hay otro archivo de este registro que pueda compararse.'),
    'cmp_revisao' => $x('cmp_revisao', 'Revisão {v} (anterior)', 'Revision {v} (previous)', 'Revisión {v} (anterior)'),
    'cmp_aberto' => $x('cmp_aberto', 'Aberto', 'Open', 'Abierto'),
    'cmp_outro' => $x('cmp_outro', 'Comparado', 'Compared', 'Comparado'),
    'cmp_trocar' => $x('cmp_trocar', 'Escolher outro arquivo', 'Pick another file', 'Elegir otro archivo'),
    'cmp_lado' => $x('cmp_lado', 'Lado a lado', 'Side by side', 'Lado a lado'),
    'cmp_sobrepor' => $x('cmp_sobrepor', 'Sobrepor', 'Overlay', 'Superponer'),
    'cmp_diferencas' => $x('cmp_diferencas', 'Diferenças', 'Differences', 'Diferencias'),
    'cmp_igual' => $x('cmp_igual', 'Igual nos dois', 'Same in both', 'Igual en ambos'),
    'cmp_so_a' => $x('cmp_so_a', 'Só no aberto', 'Only in the open one', 'Solo en el abierto'),
    'cmp_so_b' => $x('cmp_so_b', 'Só no comparado', 'Only in the compared one', 'Solo en el comparado'),
    'cmp_so_no_aberto' => $x('cmp_so_no_aberto', 'Página só no aberto', 'Page only in the open one', 'Página solo en el abierto'),
    'cmp_so_no_outro' => $x('cmp_so_no_outro', 'Página só no comparado', 'Page only in the compared one', 'Página solo en el comparado'),
    'cmp_calculando' => $x('cmp_calculando', 'Comparando o texto...', 'Comparing the text...', 'Comparando el texto...'),
    'cmp_preparando' => $x('cmp_preparando', 'Preparando os documentos para comparar o texto (serviço do orquestrador)...', 'Preparing the documents to compare the text (orchestrator service)...', 'Preparando los documentos para comparar el texto (servicio del orquestador)...'),
    'cmp_resumo' => $x('cmp_resumo', '{n} página(s) com diferença de texto; {i} igual(is).', '{n} page(s) with text differences; {i} identical.', '{n} página(s) con diferencias de texto; {i} igual(es).'),
    'cmp_sem_diferencas' => $x('cmp_sem_diferencas', 'O texto dos dois documentos é igual. Use "Sobrepor" para ver diferenças de desenho.', 'The text of both documents is the same. Use "Overlay" to see drawing differences.', 'El texto de ambos documentos es igual. Use "Superponer" para ver diferencias de dibujo.'),
    'cmp_ocr_pendente' => $x('cmp_ocr_pendente', 'O texto das páginas escaneadas ainda está sendo lido (OCR); a lista se completa sozinha.', 'The scanned pages are still being read (OCR); the list completes itself.', 'Las páginas escaneadas aún se están leyendo (OCR); la lista se completa sola.'),
    'cmp_pag_alterada' => $x('cmp_pag_alterada', 'Página {a} × {b}: {n} alteração(ões)', 'Page {a} × {b}: {n} change(s)', 'Página {a} × {b}: {n} cambio(s)'),
    'cmp_pag_incluida' => $x('cmp_pag_incluida', 'Página {b} só no comparado', 'Page {b} only in the compared one', 'Página {b} solo en el comparado'),
    'cmp_pag_retirada' => $x('cmp_pag_retirada', 'Página {a} só no aberto', 'Page {a} only in the open one', 'Página {a} solo en el abierto'),
    'cmp_alteracoes' => $x('cmp_alteracoes', '{n} alteração(ões)', '{n} change(s)', '{n} cambio(s)'),
    'cmp_erro' => $x('cmp_erro', 'Não foi possível comparar agora.', 'Could not compare right now.', 'No fue posible comparar ahora.'),
    'link' => $x('link', 'Copiar link desta página', 'Copy link to this page', 'Copiar enlace de esta página'),
    'link_copiado' => $x('link_copiado', 'Link da página {n} copiado.', 'Link to page {n} copied.', 'Enlace de la página {n} copiado.'),
    'baixar' => $x('baixar', 'Baixar', 'Download', 'Descargar'),
    'imprimir' => $x('imprimir', 'Imprimir', 'Print', 'Imprimir'),
    'bloqueado' => $x('bloqueado', 'O seu perfil não tem permissão para salvar ou imprimir arquivos.', 'Your profile is not allowed to save or print files.', 'Su perfil no tiene permiso para guardar o imprimir archivos.'),
    'classico' => $x('classico', 'Abrir no visualizador anterior', 'Open in the previous viewer', 'Abrir en el visualizador anterior'),
    'ajuda' => $x('ajuda', 'Ajuda', 'Help', 'Ayuda'),
    'fechar' => $x('fechar', 'Fechar', 'Close', 'Cerrar'),
    'obsoleto' => $x('obsoleto', 'Esta é a revisão {v}, que não é mais a vigente. Consulte a revisão atual na pasta do documento.', 'This is revision {v}, which is no longer current. See the current revision in the document folder.', 'Esta es la revisión {v}, que ya no es la vigente. Consulte la revisión actual en la carpeta del documento.'),
    'previa_office' => $x('previa_office', 'Prévia convertida pelo sistema; a formatação pode ter pequenas diferenças do original.', 'Preview converted by the system; formatting may differ slightly from the original.', 'Vista previa convertida por el sistema; el formato puede tener pequeñas diferencias con el original.'),
    'sem_ajuda' => $x('sem_ajuda', 'Ajuda ainda não cadastrada para esta tela.', 'Help not yet available for this screen.', 'Ayuda aún no registrada para esta pantalla.'),
    // comentários e marcações (migração 439)
    'c_titulo' => $x('c_titulo', 'Comentários', 'Comments', 'Comentarios'),
    'c_marcar' => $x('c_marcar', 'Comentar e marcar', 'Comment and mark up', 'Comentar y marcar'),
    'c_novo' => $x('c_novo', 'Novo comentário', 'New comment', 'Nuevo comentario'),
    'c_placeholder' => $x('c_placeholder', 'Escreva o comentário (Ctrl+Enter salva)', 'Write the comment (Ctrl+Enter saves)', 'Escriba el comentario (Ctrl+Enter guarda)'),
    'c_categoria' => $x('c_categoria', 'Tipo', 'Type', 'Tipo'),
    'c_cat_GERAL' => $x('c_cat_geral', 'Comentário', 'Comment', 'Comentario'),
    'c_cat_CORRECAO' => $x('c_cat_correcao', 'Correção', 'Correction', 'Corrección'),
    'c_cat_DUVIDA' => $x('c_cat_duvida', 'Dúvida', 'Question', 'Duda'),
    'c_cat_SUGESTAO' => $x('c_cat_sugestao', 'Sugestão', 'Suggestion', 'Sugerencia'),
    'c_cat_APROVACAO' => $x('c_cat_aprovacao', 'De acordo', 'Agreed', 'De acuerdo'),
    'c_privado' => $x('c_privado', 'Só eu (privado)', 'Only me (private)', 'Solo yo (privado)'),
    'c_responsavel' => $x('c_responsavel', 'Responsável', 'Assigned to', 'Responsable'),
    'c_sem_responsavel' => $x('c_sem_responsavel', '— ninguém —', '— nobody —', '— nadie —'),
    'c_prazo' => $x('c_prazo', 'Prazo', 'Due', 'Plazo'),
    'c_textos' => $x('c_textos', 'Mostrar os textos na página', 'Show the texts on the page', 'Mostrar los textos en la página'),
    'c_rotulo' => $x('c_rotulo', 'Texto na página', 'Text on the page', 'Texto en la página'),
    'c_rot_AUTO' => $x('c_rot_auto', 'Automático', 'Automatic', 'Automático'),
    'c_rot_DENTRO' => $x('c_rot_dentro', 'Dentro da marcação', 'Inside the markup', 'Dentro de la marcación'),
    'c_rot_DIREITA' => $x('c_rot_direita', 'À direita', 'On the right', 'A la derecha'),
    'c_rot_ESQUERDA' => $x('c_rot_esquerda', 'À esquerda', 'On the left', 'A la izquierda'),
    'c_rot_ACIMA' => $x('c_rot_acima', 'Acima', 'Above', 'Arriba'),
    'c_rot_ABAIXO' => $x('c_rot_abaixo', 'Abaixo', 'Below', 'Abajo'),
    'c_rot_OCULTO' => $x('c_rot_oculto', 'Não mostrar', 'Do not show', 'No mostrar'),
    'c_digite_nome' => $x('c_digite_nome', 'Digite o nome e escolha', 'Type the name and pick', 'Escriba el nombre y elija'),
    'c_escolha_resp' => $x('c_escolha_resp', 'Escolha o responsável na lista (ou deixe em branco).', 'Pick the person from the list (or leave it blank).', 'Elija el responsable en la lista (o déjelo en blanco).'),
    'c_salvar' => $x('c_salvar', 'Salvar', 'Save', 'Guardar'),
    'c_cancelar' => $x('c_cancelar', 'Cancelar', 'Cancel', 'Cancelar'),
    'c_voltar' => $x('c_voltar', 'Voltar', 'Back', 'Volver'),
    'c_escreva' => $x('c_escreva', 'Escreva o comentário.', 'Write the comment.', 'Escriba el comentario.'),
    'c_salvo' => $x('c_salvo', 'Comentário salvo.', 'Comment saved.', 'Comentario guardado.'),
    'c_erro' => $x('c_erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.'),
    'c_sit_ABERTO' => $x('c_sit_aberto', 'Aberto', 'Open', 'Abierto'),
    'c_sit_RESOLVIDO' => $x('c_sit_resolvido', 'Resolvido', 'Resolved', 'Resuelto'),
    'c_sit_CANCELADO' => $x('c_sit_cancelado', 'Cancelado', 'Cancelled', 'Cancelado'),
    'c_ok_RESOLVIDO' => $x('c_ok_resolvido', 'Comentário resolvido.', 'Comment resolved.', 'Comentario resuelto.'),
    'c_ok_ABERTO' => $x('c_ok_aberto', 'Comentário reaberto.', 'Comment reopened.', 'Comentario reabierto.'),
    'c_ok_CANCELADO' => $x('c_ok_cancelado', 'Comentário cancelado (fica no histórico).', 'Comment cancelled (kept in the history).', 'Comentario cancelado (queda en el historial).'),
    'c_resolvido_por' => $x('c_resolvido_por', 'Resolvido por {n} em {d}', 'Resolved by {n} on {d}', 'Resuelto por {n} el {d}'),
    'c_motivo' => $x('c_motivo', 'Motivo', 'Reason', 'Motivo'),
    'c_respostas' => $x('c_respostas', 'Respostas ({n})', 'Replies ({n})', 'Respuestas ({n})'),
    'c_responder' => $x('c_responder', 'Responder', 'Reply', 'Responder'),
    'c_responder_ph' => $x('c_responder_ph', 'Escreva a resposta', 'Write the reply', 'Escriba la respuesta'),
    'c_editar' => $x('c_editar', 'Editar', 'Edit', 'Editar'),
    'c_resolver' => $x('c_resolver', 'Resolver', 'Resolve', 'Resolver'),
    'c_reabrir' => $x('c_reabrir', 'Reabrir', 'Reopen', 'Reabrir'),
    'c_cancelar_com' => $x('c_cancelar_com', 'Cancelar comentário', 'Cancel comment', 'Cancelar comentario'),
    'c_total' => $x('c_total', '{n} comentário(s)', '{n} comment(s)', '{n} comentario(s)'),
    'c_vazio' => $x('c_vazio', 'Nenhum comentário neste documento.', 'No comments on this document.', 'Ningún comentario en este documento.'),
    'c_vazio_pode' => $x('c_vazio_pode', 'Nenhum comentário ainda. Use "Comentar e marcar" para incluir.', 'No comments yet. Use "Comment and mark up" to add one.', 'Ningún comentario aún. Use "Comentar y marcar" para incluir.'),
    'c_abertos' => $x('c_abertos', 'Em aberto', 'Open', 'Abiertos'),
    'c_todos' => $x('c_todos', 'Todos', 'All', 'Todos'),
    'c_dica' => $x('c_dica', 'Desenhe na página. Esc cancela.', 'Draw on the page. Esc cancels.', 'Dibuje en la página. Esc cancela.'),
    'c_dica_NOTA' => $x('c_dica_nota', 'Clique no ponto da página onde vai o comentário. Esc cancela.', 'Click the spot on the page for the comment. Esc cancels.', 'Haga clic en el punto de la página del comentario. Esc cancela.'),
    'c_dica_POLIGONO' => $x('c_dica_poligono', 'Clique em cada canto; duplo clique ou Enter termina. Esc cancela.', 'Click each corner; double-click or Enter finishes. Esc cancels.', 'Haga clic en cada esquina; doble clic o Enter termina. Esc cancela.'),
    'f_NOTA' => $x('f_nota', 'Nota', 'Note', 'Nota'),
    'f_DESTAQUE' => $x('f_destaque', 'Destaque', 'Highlight', 'Resaltado'),
    'f_RETANGULO' => $x('f_retangulo', 'Retângulo', 'Rectangle', 'Rectángulo'),
    'f_ELIPSE' => $x('f_elipse', 'Elipse', 'Ellipse', 'Elipse'),
    'f_LINHA' => $x('f_linha', 'Linha', 'Line', 'Línea'),
    'f_SETA' => $x('f_seta', 'Seta', 'Arrow', 'Flecha'),
    'f_POLIGONO' => $x('f_poligono', 'Polígono', 'Polygon', 'Polígono'),
    'f_NUVEM' => $x('f_nuvem', 'Nuvem de revisão', 'Revision cloud', 'Nube de revisión'),
    'f_MAO_LIVRE' => $x('f_mao_livre', 'Mão livre', 'Freehand', 'Mano alzada'),
    'f_cor' => $x('f_cor', 'Cor', 'Color', 'Color'),
    'f_CARIMBO' => $x('f_carimbo', 'Carimbo', 'Stamp', 'Sello'),
    'cp_titulo_BAIXAR' => $x('cp_titulo_baixar', 'Baixar cópia controlada', 'Download controlled copy', 'Descargar copia controlada'),
    'cp_titulo_IMPRIMIR' => $x('cp_titulo_imprimir', 'Imprimir cópia controlada', 'Print controlled copy', 'Imprimir copia controlada'),
    'cp_explica' => $x('cp_explica', 'A cópia sai com a marca d\'água da empresa, os carimbos aplicados, um rodapé com o seu nome, a data e o código da cópia e o QR de verificação. Fica registrada.', 'The copy carries the company watermark, the stamps applied, a footer with your name, the date and the copy code, and the verification QR. It is logged.', 'La copia sale con la marca de agua de la empresa, los sellos aplicados, un pie con su nombre, la fecha y el código de la copia y el QR de verificación. Queda registrada.'),
    'cp_original' => $x('cp_original', 'Baixar o arquivo original (sem marca d\'água)', 'Download the original file (no watermark)', 'Descargar el archivo original (sin marca de agua)'),
    'cp_original_aviso' => $x('cp_original_aviso', 'O seu perfil pode baixar o original. O download fica registrado na auditoria.', 'Your profile can download the original. The download is logged.', 'Su perfil puede descargar el original. La descarga queda registrada.'),
    'cp_marcacoes' => $x('cp_marcacoes', 'Incluir as marcações e, no fim, a lista dos comentários', 'Include the markups and, at the end, the list of comments', 'Incluir las marcaciones y, al final, la lista de comentarios'),
    'cp_gerar_BAIXAR' => $x('cp_gerar_baixar', 'Baixar', 'Download', 'Descargar'),
    'cp_gerar_IMPRIMIR' => $x('cp_gerar_imprimir', 'Imprimir', 'Print', 'Imprimir'),
    'cp_gerando' => $x('cp_gerando', 'Gerando a cópia controlada…', 'Creating the controlled copy…', 'Generando la copia controlada…'),
    'cp_pronta' => $x('cp_pronta', 'Cópia controlada gerada: código', 'Controlled copy created: code', 'Copia controlada generada: código'),
    'cp_erro' => $x('cp_erro', 'Não foi possível gerar a cópia controlada agora.', 'Could not create the controlled copy right now.', 'No fue posible generar la copia controlada ahora.'),
    'c_dica_CARIMBO' => $x('c_dica_carimbo', 'Escolha o carimbo e clique no lugar da página onde ele vai. Esc cancela.', 'Pick the stamp and click where it goes on the page. Esc cancels.', 'Elija el sello y haga clic donde va en la página. Esc cancela.'),
    'c_aplicar_carimbo' => $x('c_aplicar_carimbo', 'Aplicar carimbo', 'Apply stamp', 'Aplicar sello'),
    'c_carimbo_aviso' => $x('c_carimbo_aviso', 'Depois de aplicado, o carimbo não pode ser alterado; só cancelado, com motivo.', 'Once applied, the stamp cannot be changed; only cancelled, with a reason.', 'Una vez aplicado, el sello no puede modificarse; solo cancelarse, con motivo.'),
    'c_obs_carimbo' => $x('c_obs_carimbo', 'Comentário (opcional)', 'Comment (optional)', 'Comentario (opcional)'),
    'campo_USUARIO' => $x('campo_usuario', 'Por', 'By', 'Por'),
    'campo_LOGIN' => $x('campo_login', 'Login', 'Login', 'Usuario'),
    'campo_PERFIL' => $x('campo_perfil', 'Perfil', 'Profile', 'Perfil'),
    'campo_DATA' => $x('campo_data', 'Data', 'Date', 'Fecha'),
    'campo_HORA' => $x('campo_hora', 'Hora', 'Time', 'Hora'),
    'campo_EMPRESA' => $x('campo_empresa', 'Empresa', 'Company', 'Empresa'),
    'campo_UNIDADE' => $x('campo_unidade', 'Unidade', 'Unit', 'Unidad'),
    'campo_DOCUMENTO' => $x('campo_documento', 'Documento', 'Document', 'Documento'),
    'campo_PAGINA' => $x('campo_pagina', 'Página', 'Page', 'Página'),
];
$idioma = IdiomaService::idioma();
?><!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $h($arquivo) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<link rel="stylesheet" href="../assets/css/visualizador.css?v=8">
</head>
<body class="vz<?= $podeBaixar ? '' : ' vz-protegido' ?>">
<header class="vz-barra" role="toolbar">
    <div class="vz-grupo vz-nome-grupo">
        <button type="button" class="vz-btn" data-vz="miniaturas" title="<?= $h($T['miniaturas']) ?>" aria-label="<?= $h($T['miniaturas']) ?>" aria-pressed="false"><i class="bi bi-layout-sidebar"></i></button>
        <span class="vz-nome" title="<?= $h($arquivo) ?>"><i class="bi <?= $formato === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-richtext' ?>" aria-hidden="true"></i> <?= $h($arquivo) ?></span>
    </div>
    <div class="vz-grupo">
        <button type="button" class="vz-btn" data-vz="anterior" title="<?= $h($T['anterior']) ?>" aria-label="<?= $h($T['anterior']) ?>"><i class="bi bi-chevron-up"></i></button>
        <span class="vz-pagina"><input type="text" inputmode="numeric" data-vz-pagina value="1" aria-label="<?= $h($T['pagina']) ?>"> <span><?= $h($T['de']) ?> <b data-vz-total>–</b></span></span>
        <button type="button" class="vz-btn" data-vz="proxima" title="<?= $h($T['proxima']) ?>" aria-label="<?= $h($T['proxima']) ?>"><i class="bi bi-chevron-down"></i></button>
    </div>
    <div class="vz-grupo">
        <button type="button" class="vz-btn" data-vz="menos" title="<?= $h($T['menos']) ?>" aria-label="<?= $h($T['menos']) ?>"><i class="bi bi-zoom-out"></i></button>
        <span class="vz-zoom" data-vz-zoom>100%</span>
        <button type="button" class="vz-btn" data-vz="mais" title="<?= $h($T['mais']) ?>" aria-label="<?= $h($T['mais']) ?>"><i class="bi bi-zoom-in"></i></button>
        <button type="button" class="vz-btn" data-vz="largura" title="<?= $h($T['largura']) ?>" aria-label="<?= $h($T['largura']) ?>"><i class="bi bi-arrows-expand-vertical"></i></button>
        <button type="button" class="vz-btn" data-vz="inteira" title="<?= $h($T['inteira']) ?>" aria-label="<?= $h($T['inteira']) ?>"><i class="bi bi-file-earmark"></i></button>
        <button type="button" class="vz-btn" data-vz="girar" title="<?= $h($T['girar']) ?>" aria-label="<?= $h($T['girar']) ?>"><i class="bi bi-arrow-clockwise"></i></button>
    </div>
    <form class="vz-grupo vz-busca" data-vz-busca-form role="search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" data-vz-busca placeholder="<?= $h($T['buscar']) ?>" aria-label="<?= $h($T['buscar']) ?>" maxlength="120">
        <span class="vz-info" data-vz-busca-info aria-live="polite"></span>
        <button type="button" class="vz-btn" data-vz="ocorrencia-anterior" title="<?= $h($T['anterior']) ?>" aria-label="<?= $h($T['anterior']) ?>" disabled><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="vz-btn" data-vz="ocorrencia-proxima" title="<?= $h($T['proxima']) ?>" aria-label="<?= $h($T['proxima']) ?>" disabled><i class="bi bi-chevron-right"></i></button>
    </form>
    <div class="vz-grupo vz-direita">
        <?php if ($permComentarios['comentar']): ?>
        <button type="button" class="vz-btn" data-vz="marcar" aria-pressed="false" title="<?= $h($T['c_marcar']) ?>"><i class="bi bi-pencil-square" aria-hidden="true"></i> <span class="vz-rotulo"><?= $h($T['c_marcar']) ?></span></button>
        <?php endif; ?>
        <button type="button" class="vz-btn" data-vz="comentarios" title="<?= $h($T['c_titulo']) ?>" aria-label="<?= $h($T['c_titulo']) ?>"><i class="bi bi-chat-square-text"></i><span class="vz-contador" data-vz-com-contador hidden></span></button>
        <button type="button" class="vz-btn" data-vz="comparar" title="<?= $h($T['cmp_botao']) ?>" aria-label="<?= $h($T['cmp_botao']) ?>"><i class="bi bi-layout-split"></i></button>
        <button type="button" class="vz-btn" data-vz="link" title="<?= $h($T['link']) ?>" aria-label="<?= $h($T['link']) ?>"><i class="bi bi-link-45deg"></i></button>
        <button type="button" class="vz-btn" data-vz="tela-cheia" title="<?= $h($T['tela_cheia']) ?>" aria-label="<?= $h($T['tela_cheia']) ?>"><i class="bi bi-arrows-fullscreen"></i></button>
        <?php if ($podeBaixar): ?>
        <a class="vz-btn vz-primario" data-vz-baixar href="<?= $h($urls['baixar']) ?>" download="<?= $h($arquivo) ?>" title="<?= $h($T['baixar']) ?>"><i class="bi bi-download" aria-hidden="true"></i> <span class="vz-rotulo"><?= $h($T['baixar']) ?></span></a>
        <button type="button" class="vz-btn" data-vz="imprimir" title="<?= $h($T['imprimir']) ?>" aria-label="<?= $h($T['imprimir']) ?>"><i class="bi bi-printer"></i></button>
        <?php endif; ?>
        <?php if ($urls['classico'] !== ''): ?><a class="vz-btn" href="<?= $h($urls['classico']) ?>" title="<?= $h($T['classico']) ?>" aria-label="<?= $h($T['classico']) ?>"><i class="bi bi-window-stack"></i></a><?php endif; ?>
        <button type="button" class="vz-btn" data-vz="ajuda" title="<?= $h($T['ajuda']) ?>" aria-label="<?= $h($T['ajuda']) ?>"><i class="bi bi-question-circle"></i></button>
    </div>
</header>
<?php if ($permComentarios['comentar']): ?>
<div class="vz-ferramentas" data-vz-ferramentas hidden role="toolbar" aria-label="<?= $h($T['c_marcar']) ?>">
    <?php foreach (['NOTA' => 'bi-pin-angle', 'DESTAQUE' => 'bi-highlighter', 'RETANGULO' => 'bi-square', 'ELIPSE' => 'bi-circle', 'LINHA' => 'bi-slash-lg', 'SETA' => 'bi-arrow-up-right', 'POLIGONO' => 'bi-pentagon', 'NUVEM' => 'bi-cloud', 'MAO_LIVRE' => 'bi-pencil'] as $f => $ic): ?>
    <button type="button" class="vz-btn" data-ferr="<?= $f ?>" aria-pressed="false" title="<?= $h($T['f_' . $f]) ?>"><i class="bi <?= $ic ?>" aria-hidden="true"></i> <span class="vz-rotulo"><?= $h($T['f_' . $f]) ?></span></button>
    <?php endforeach; ?>
    <?php if ($carimbosTela): ?>
    <span class="vz-carimbo-escolha"><button type="button" class="vz-btn" data-ferr="CARIMBO" aria-pressed="false" title="<?= $h($T['f_CARIMBO']) ?>"><i class="bi bi-patch-check" aria-hidden="true"></i> <span class="vz-rotulo"><?= $h($T['f_CARIMBO']) ?></span></button>
        <select class="vz-filtro" data-vz-carimbo aria-label="<?= $h($T['f_CARIMBO']) ?>"><?php foreach ($carimbosTela as $cb): ?><option value="<?= (int)$cb['codcarimbo'] ?>"><?= $h($cb['titulo']) ?></option><?php endforeach; ?></select></span>
    <?php endif; ?>
    <span class="vz-sep"></span>
    <span class="vz-cores" aria-label="<?= $h($T['f_cor']) ?>"><?php foreach (VisualizadorComentarios::CORES as $i => $c): ?><button type="button" class="vz-cor" data-cor="<?= $h($c) ?>" style="background:<?= $h($c) ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>" aria-label="<?= $h($T['f_cor'] . ' ' . $c) ?>"></button><?php endforeach; ?></span>
</div>
<?php endif; ?>
<div class="vz-faixa" data-vz-faixa<?= $obsoleto === null ? ' hidden' : '' ?>><?= $obsoleto === null ? '' : $h(str_replace('{v}', $obsoleto, $T['obsoleto'])) ?></div>
<div class="vz-aviso" data-vz-aviso role="status" hidden></div>
<div class="vz-corpo">
    <aside class="vz-lateral" data-vz-lateral hidden aria-label="<?= $h($T['miniaturas']) ?>"><div class="vz-miniaturas" data-vz-miniaturas></div></aside>
    <main class="vz-area" data-vz-area tabindex="0">
        <div class="vz-folhas" data-vz-folhas></div>
        <div class="vz-mensagem" data-vz-mensagem><span class="vz-girando" aria-hidden="true"></span> <?= $h($formato === 'pdf' ? $T['carregando'] : $T['convertendo']) ?></div>
    </main>
    <aside class="vz-resultados" data-vz-resultados hidden aria-label="<?= $h($T['resultados']) ?>">
        <div class="vz-resultados-topo"><b><?= $h($T['resultados']) ?></b> <button type="button" class="vz-btn vz-btn-sm" data-vz="fechar-resultados" aria-label="<?= $h($T['fechar']) ?>"><i class="bi bi-x-lg"></i></button></div>
        <div class="vz-resultados-info" data-vz-resultados-info></div>
        <ol class="vz-resultados-lista" data-vz-resultados-lista></ol>
        <button type="button" class="vz-btn vz-mais" data-vz="mais-resultados" hidden><?= $h($T['mais_resultados']) ?></button>
    </aside>
    <aside class="vz-comentarios" data-vz-comentarios hidden aria-label="<?= $h($T['c_titulo']) ?>">
        <div class="vz-resultados-topo"><b><?= $h($T['c_titulo']) ?></b>
            <select class="vz-filtro" data-vz-com-filtro aria-label="<?= $h($T['c_titulo']) ?>"><option value="ABERTO"><?= $h($T['c_abertos']) ?></option><option value="TODOS"><?= $h($T['c_todos']) ?></option></select>
            <button type="button" class="vz-btn vz-btn-sm" data-vz="fechar-comentarios" aria-label="<?= $h($T['fechar']) ?>"><i class="bi bi-x-lg"></i></button></div>
        <label class="vz-com-opcoes"><input type="checkbox" data-vz-com-textos checked> <?= $h($T['c_textos']) ?></label>
        <div class="vz-resultados-info" data-vz-com-info></div>
        <ol class="vz-com-lista" data-vz-com-lista></ol>
    </aside>
    <aside class="vz-ajuda" data-vz-ajuda hidden aria-label="<?= $h($T['ajuda']) ?>">
        <div class="vz-resultados-topo"><b data-vz-ajuda-titulo><?= $h($T['ajuda']) ?></b> <button type="button" class="vz-btn vz-btn-sm" data-vz="fechar-ajuda" aria-label="<?= $h($T['fechar']) ?>"><i class="bi bi-x-lg"></i></button></div>
        <div class="vz-ajuda-texto" data-vz-ajuda-texto></div>
    </aside>
</div>
<div class="vz-impressao-bloqueada"><?= $h($T['bloqueado']) ?></div>
<script>window.VZ = <?= json_encode(['urls' => $urls, 'formato' => $formato, 'arquivo' => $arquivo, 'baixar' => $podeBaixar, 'pagina' => $pagina, 'zoom' => $zoom, 'idioma' => $idioma, 'marcas' => $marcasTela, 'comparaveis' => array_values(array_merge(['pdf', 'jpg', 'jpeg', 'jfif', 'pjpeg', 'png', 'gif', 'bmp', 'webp'], VisualizadorPrevia::OFFICE_PDF, VisualizadorPrevia::CAD)), 'copia' => $copiaLigada, 'comentarios' => $comentarios, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/vendor/pdfjs/pdf.min.js?v=2"></script>
<script src="../assets/js/visualizador/visualizador.js?v=7"></script>
<script src="../assets/js/visualizador/comentarios.js?v=5"></script>
<script src="../assets/js/visualizador/marcas.js?v=1"></script>
<script src="../assets/js/visualizador/copias.js?v=3"></script>
<script src="../assets/js/visualizador/comparar.js?v=1"></script>
</body>
</html>
