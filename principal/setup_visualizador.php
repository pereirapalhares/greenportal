<?php
declare(strict_types=1);

/*
 * Transação: Configurações › Visualizador (SETUP_VISUALIZADOR) — migração 440, visualizador único, entrega 3.
 * Abas: Geral (novo visualizador ligado na empresa; alerta no sino para o responsável do comentário),
 *       Carimbos (por empresa ou unidade, com tipos de documento, perfis, campos automáticos e campo digitado) e
 *       Marcas d'água (texto com campos, cor, opacidade, tamanho, rotação e posição; na tela e nas cópias) e
 *       Cópias emitidas (migração 441: cópias controladas baixadas/impressas, com o código do QR).
 * Cada alteração de carimbo/marca guarda a versão anterior (doc_config_versoes). Dados: api/setup_visualizador.php.
 */

require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) { header('Location: ../index.php?erro=sessao_expirada'); exit; }
$perm = PermissaoTransacao::obter('SETUP_VISUALIZADOR');
// Migração 447: aba Política de documentos — só ADMINISTRADOR e ADM DA EMPRESA
$perfilSv = (string)preg_replace('/[\s\-]+/', '_', strtoupper(trim((string)($_SESSION['usuario']['codigo_perfil'] ?? ''))));
$abaPolitica = in_array($perfilSv, ['ADMINISTRADOR', 'ADM_DA_EMPRESA'], true) && is_file(__DIR__ . '/politica_documentos.php');
$idioma = IdiomaService::idioma();
if (empty($_SESSION['setup_visualizador_csrf'])) $_SESSION['setup_visualizador_csrf'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['setup_visualizador_csrf'];
session_write_close();
$x = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('setup_visualizador.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
if (empty($perm['pode_visualizar'])) { http_response_code(403); exit($h($x('sem_permissao', 'Perfil sem permissão de acesso!', 'Profile without access permission!', '¡Perfil sin permiso de acceso!'))); }
$T = [
    'titulo' => $x('titulo', 'Visualizador', 'Viewer', 'Visualizador'),
    'subtitulo' => $x('subtitulo', 'Configurações do visualizador de documentos: carimbos e marcas d\'água por empresa ou unidade.', 'Document viewer settings: stamps and watermarks per company or unit.', 'Configuración del visualizador de documentos: sellos y marcas de agua por empresa o unidad.'),
    'ajuda' => $x('ajuda', 'Ajuda', 'Help', 'Ayuda'),
    'aba_geral' => $x('aba_geral', 'Geral', 'General', 'General'),
    'aba_carimbos' => $x('aba_carimbos', 'Carimbos', 'Stamps', 'Sellos'),
    'aba_marcas' => $x('aba_marcas', 'Marcas d\'água', 'Watermarks', 'Marcas de agua'),
    'g_novo' => $x('g_novo', 'Usar o novo visualizador nesta empresa', 'Use the new viewer in this company', 'Usar el nuevo visualizador en esta empresa'),
    'g_novo_d' => $x('g_novo_d', 'Desligado, os documentos abrem no visualizador antigo (sem comentários, carimbos e marcas d\'água).', 'When off, documents open in the old viewer (no comments, stamps or watermarks).', 'Apagado, los documentos se abren en el visualizador antiguo (sin comentarios, sellos ni marcas de agua).'),
    'g_alerta' => $x('g_alerta', 'Avisar no sino o responsável por um comentário', 'Notify the comment assignee in the bell', 'Avisar en la campana al responsable de un comentario'),
    'g_alerta_d' => $x('g_alerta_d', 'O comentário com responsável sempre aparece em Minhas pendências. Ligue o aviso no sino junto com as regras de e-mail.', 'A comment with an assignee always shows in My pending items. Turn the bell notice on together with the e-mail rules.', 'El comentario con responsable siempre aparece en Mis pendientes. Active el aviso junto con las reglas de correo.'),
    'g_copia' => $x('g_copia', 'Baixar e imprimir geram cópia controlada', 'Download and print create a controlled copy', 'Descargar e imprimir generan copia controlada'),
    'g_copia_d' => $x('g_copia_d', 'O PDF sai do servidor com a marca d\'água das cópias, os carimbos, um rodapé com quem emitiu, a data e o código, e fica registrado. Desligado, Baixar entrega o arquivo original.', 'The PDF comes from the server with the copy watermark, the stamps, a footer with who issued it, the date and the code, and is logged. When off, Download delivers the original file.', 'El PDF sale del servidor con la marca de agua de las copias, los sellos, un pie con quién la emitió, la fecha y el código, y queda registrado. Apagado, Descargar entrega el archivo original.'),
    'g_qr' => $x('g_qr', 'QR de verificação nas cópias', 'Verification QR on copies', 'QR de verificación en las copias'),
    'g_qr_d' => $x('g_qr_d', 'Quem lê o QR (com login na empresa) vê quem emitiu a cópia e se o arquivo de origem continua o mesmo ou ficou obsoleto.', 'Whoever scans the QR (signed in to the company) sees who issued the copy and whether the source file is unchanged or obsolete.', 'Quien lee el QR (con sesión en la empresa) ve quién emitió la copia y si el archivo de origen sigue igual o quedó obsoleto.'),
    'g_leitura_fim' => $x('g_leitura_fim', 'Confirmar leitura só depois da última página', 'Confirm reading only after the last page', 'Confirmar lectura solo después de la última página'),
    'g_leitura_fim_d' => $x('g_leitura_fim_d', 'O botão "Li e entendi" só libera quando a pessoa chega ao fim do documento. Desligado, libera ao abrir.', 'The "I have read and understood" button only unlocks when the person reaches the end of the document. When off, it unlocks on opening.', 'El botón "Leí y entendí" solo se habilita cuando la persona llega al final del documento. Desactivado, se habilita al abrir.'),
    'g_leitura_versao' => $x('g_leitura_versao', 'Nova versão no Controle pede a leitura', 'A new version in Document control requests reading', 'Nueva versión en el Control pide la lectura'),
    'g_leitura_versao_d' => $x('g_leitura_versao_d', 'Quando um documento do Controle ganha nova versão com "Notificar alteração", quem é avisado também recebe o pedido de leitura do arquivo novo (Minhas pendências, sem e-mail).', 'When a Document control document gets a new version with "Notify change", whoever is notified also gets a reading request for the new file (My pending items, no e-mail).', 'Cuando un documento del Control recibe nueva versión con "Notificar cambio", quien es avisado también recibe el pedido de lectura del archivo nuevo (Mis pendientes, sin correo).'),
    'g_assin_leitura' => $x('g_assin_leitura', 'Assinatura: exigir chegar à última página (padrão dos pedidos novos)', 'Signature: require reaching the last page (default for new requests)', 'Firma: exigir llegar a la última página (estándar de los pedidos nuevos)'),
    'g_assin_leitura_d' => $x('g_assin_leitura_d', 'Ao solicitar assinaturas, a opção "Só assinar depois de chegar à última página" já vem marcada. Quem solicita pode desmarcar em cada pedido.', 'When requesting signatures, the option "Sign only after reaching the last page" comes ticked. The requester can untick it per request.', 'Al solicitar firmas, la opción "Firmar solo después de llegar a la última página" ya viene marcada. Quien solicita puede desmarcarla en cada pedido.'),
    'g_qr_tipos' => $x('g_qr_tipos', 'Tipos de documento que levam o QR', 'Document types that get the QR', 'Tipos de documento que llevan el QR'),
    'g_qr_tipos_d' => $x('g_qr_tipos_d', 'Com o QR ligado, só as cópias destes tipos de documento saem com o QR. Nenhum marcado = todos os tipos. O rodapé com quem emitiu, a data e o código sai sempre.', 'With the QR on, only copies of these document types get the QR. None checked = all types. The footer with issuer, date and code is always printed.', 'Con el QR encendido, solo las copias de estos tipos de documento salen con el QR. Ninguno marcado = todos los tipos. El pie con quién emitió, la fecha y el código sale siempre.'),
    'g_qr_tipos_salvar' => $x('g_qr_tipos_salvar', 'Salvar tipos do QR', 'Save QR types', 'Guardar tipos del QR'),
    'g_original' => $x('g_original', 'Perfis que podem baixar o arquivo original', 'Profiles that can download the original file', 'Perfiles que pueden descargar el archivo original'),
    'g_original_d' => $x('g_original_d', 'Com a cópia controlada ligada, só estes perfis (e quem enviou o arquivo) baixam o original, sem marca d\'água; o download fica na auditoria. Os demais recebem a cópia controlada; planilhas, textos e mídia ficam só para ver na tela.', 'With controlled copies on, only these profiles (and whoever uploaded the file) download the original, with no watermark; the download is logged. Others get the controlled copy; spreadsheets, text and media are view-only.', 'Con la copia controlada activada, solo estos perfiles (y quien subió el archivo) descargan el original, sin marca de agua; la descarga queda en la auditoría. Los demás reciben la copia controlada; hojas de cálculo, textos y medios quedan solo para ver en pantalla.'),
    'g_original_salvar' => $x('g_original_salvar', 'Salvar perfis', 'Save profiles', 'Guardar perfiles'),
    'aba_copias' => $x('aba_copias', 'Cópias emitidas', 'Issued copies', 'Copias emitidas'),
    // migração 451: aba Manutenção (resultado do serviço noturno VISUALIZADOR_MANUTENCAO)
    'aba_manut' => $x('aba_manut', 'Manutenção', 'Maintenance', 'Mantenimiento'),
    'mt_nunca' => $x('mt_nunca', 'O serviço de manutenção ainda não rodou (Administração › Serviços, VISUALIZADOR_MANUTENCAO, todo dia às 02:40).', 'The maintenance service has not run yet (Administration › Services, VISUALIZADOR_MANUTENCAO, every day at 02:40).', 'El servicio de mantenimiento aún no se ejecutó (Administración › Servicios, VISUALIZADOR_MANUTENCAO, todos los días a las 02:40).'),
    'mt_ultima' => $x('mt_ultima', 'Última execução', 'Last run', 'Última ejecución'),
    'mt_cache' => $x('mt_cache', 'Cache do visualizador (todas as empresas)', 'Viewer cache (all companies)', 'Caché del visor (todas las empresas)'),
    'mt_cache_d' => $x('mt_cache_d', 'O que não é aberto há muito tempo sai sozinho e é refeito quando alguém abrir o documento de novo. O arquivo do GED nunca é tocado.', 'Anything not opened for a long time is removed automatically and rebuilt when someone opens the document again. The GED file is never touched.', 'Lo que no se abre hace mucho tiempo sale solo y se rehace cuando alguien abre el documento de nuevo. El archivo del GED nunca se toca.'),
    'mt_uso' => $x('mt_uso', 'Em uso', 'In use', 'En uso'),
    'mt_limite' => $x('mt_limite', 'limite', 'limit', 'límite'),
    'mt_area' => $x('mt_area', 'Área', 'Area', 'Área'),
    'mt_itens' => $x('mt_itens', 'Itens', 'Items', 'Ítems'),
    'mt_apagados' => $x('mt_apagados', 'Apagados na última execução', 'Deleted in the last run', 'Borrados en la última ejecución'),
    'mt_previas' => $x('mt_previas', 'Prévias convertidas (Office, desenhos)', 'Converted previews (Office, drawings)', 'Vistas previas convertidas (Office, dibujos)'),
    'mt_imagens' => $x('mt_imagens', 'Fotos em PDF', 'Photos as PDF', 'Fotos en PDF'),
    'mt_indices' => $x('mt_indices', 'Índices de páginas e busca', 'Page and search indexes', 'Índices de páginas y búsqueda'),
    'mt_comparacoes' => $x('mt_comparacoes', 'Comparações de revisões', 'Revision comparisons', 'Comparaciones de revisiones'),
    'mt_copias_temporarias' => $x('mt_copias_temp', 'Cópias temporárias', 'Temporary copies', 'Copias temporales'),
    'mt_diagnostico' => $x('mt_diagnostico', 'Diagnóstico e testes', 'Diagnostics and tests', 'Diagnóstico y pruebas'),
    'mt_assin' => $x('mt_assin', 'Assinaturas desta empresa', 'Signatures of this company', 'Firmas de esta empresa'),
    'mt_assin_ok' => $x('mt_assin_ok', 'assinaturas concluídas verificadas: todas conferem.', 'completed signatures verified: all match.', 'firmas concluidas verificadas: todas coinciden.'),
    'mt_assin_falha' => $x('mt_assin_falha', 'Não conferem (o PDF guardado ou uma assinatura foi alterado). Cada caso fica no histórico do pedido.', 'Do not match (the stored PDF or a signature was changed). Each case is logged in the request history.', 'No coinciden (el PDF guardado o una firma fue alterado). Cada caso queda en el historial de la solicitud.'),
    'mt_parados' => $x('mt_parados', 'Pedidos parados há mais de 2 horas (preparando ou finalizando o PDF)', 'Requests stuck for more than 2 hours (preparing or finalizing the PDF)', 'Solicitudes detenidas hace más de 2 horas (preparando o finalizando el PDF)'),
    'mt_copias' => $x('mt_copias', 'Cópias controladas de revisões obsoletas (a recolher)', 'Controlled copies of obsolete revisions (to recall)', 'Copias controladas de revisiones obsoletas (para recoger)'),
    'mt_copias_d' => $x('mt_copias_d', 'Emitidas no último ano a partir de arquivos que hoje estão obsoletos no Controle de documentos.', 'Issued in the last year from files that are now obsolete in Document control.', 'Emitidas en el último año a partir de archivos que hoy están obsoletos en el Control de documentos.'),
    'mt_versao' => $x('mt_versao', 'Obsoleto na versão', 'Obsolete in version', 'Obsoleto en la versión'),
    'mt_leituras' => $x('mt_leituras', 'Confirmações de leitura', 'Read confirmations', 'Confirmaciones de lectura'),
    'mt_pendentes' => $x('mt_pendentes', 'pendentes', 'pending', 'pendientes'),
    'mt_atrasadas' => $x('mt_atrasadas', 'com o prazo vencido', 'overdue', 'con el plazo vencido'),
    'mt_nada' => $x('mt_nada', 'Nenhum.', 'None.', 'Ninguno.'),
    'mt_erros' => $x('mt_erros', 'Problemas na última execução', 'Problems in the last run', 'Problemas en la última ejecución'),
    'cp_buscar' => $x('cp_buscar', 'Código, documento ou usuário…', 'Code, document or user…', 'Código, documento o usuario…'),
    'cp_quando' => $x('cp_quando', 'Quando', 'When', 'Cuándo'),
    'cp_usuario' => $x('cp_usuario', 'Usuário', 'User', 'Usuario'),
    'cp_acao' => $x('cp_acao', 'Ação', 'Action', 'Acción'),
    'cp_documento' => $x('cp_documento', 'Documento', 'Document', 'Documento'),
    'cp_detalhes' => $x('cp_detalhes', 'Conteúdo', 'Content', 'Contenido'),
    'cp_BAIXAR' => $x('cp_baixar', 'Baixada', 'Downloaded', 'Descargada'),
    'cp_IMPRIMIR' => $x('cp_imprimir', 'Impressa', 'Printed', 'Impresa'),
    'cp_marcacoes' => $x('cp_marcacoes', 'com marcações', 'with markups', 'con marcaciones'),
    'cp_vazio' => $x('cp_vazio', 'Nenhuma cópia emitida.', 'No copies issued.', 'Ninguna copia emitida.'),
    'cp_verificar' => $x('cp_verificar', 'Verificar', 'Verify', 'Verificar'),
    'novo' => $x('novo', 'Novo', 'New', 'Nuevo'),
    'salvar' => $x('salvar', 'Salvar', 'Save', 'Guardar'),
    'cancelar' => $x('cancelar', 'Cancelar', 'Cancel', 'Cancelar'),
    'buscar' => $x('buscar', 'Filtrar…', 'Filter…', 'Filtrar…'),
    'codigo' => $x('codigo', 'Código', 'Code', 'Código'),
    'nome' => $x('nome', 'Nome', 'Name', 'Nombre'),
    'nivel' => $x('nivel', 'Vale para', 'Applies to', 'Vale para'),
    'empresa' => $x('empresa', 'Toda a empresa', 'Whole company', 'Toda la empresa'),
    'ativo' => $x('ativo', 'Ativo', 'Active', 'Activo'),
    'inativo' => $x('inativo', 'Inativo', 'Inactive', 'Inactivo'),
    'versao' => $x('versao', 'Versão', 'Version', 'Versión'),
    'ordem' => $x('ordem', 'Ordem', 'Order', 'Orden'),
    'titulo_c' => $x('titulo_c', 'Título do carimbo', 'Stamp title', 'Título del sello'),
    'texto_m' => $x('texto_m', 'Texto', 'Text', 'Texto'),
    'texto_m_d' => $x('texto_m_d', 'Pode usar {usuario}, {login}, {perfil}, {data}, {hora}, {empresa}, {unidade} e {documento}.', 'You can use {usuario}, {login}, {perfil}, {data}, {hora}, {empresa}, {unidade} and {documento}.', 'Puede usar {usuario}, {login}, {perfil}, {data}, {hora}, {empresa}, {unidade} y {documento}.'),
    'formato' => $x('formato', 'Formato', 'Shape', 'Formato'),
    'f_RETANGULO' => $x('f_retangulo', 'Retângulo', 'Rectangle', 'Rectángulo'),
    'f_ARREDONDADO' => $x('f_arredondado', 'Arredondado', 'Rounded', 'Redondeado'),
    'f_CIRCULO' => $x('f_circulo', 'Círculo', 'Circle', 'Círculo'),
    'cor' => $x('cor', 'Cor', 'Color', 'Color'),
    'campos' => $x('campos', 'Campos preenchidos automaticamente', 'Fields filled in automatically', 'Campos completados automáticamente'),
    'campo_digitado' => $x('campo_digitado', 'Campo digitado (opcional)', 'Typed field (optional)', 'Campo digitado (opcional)'),
    'campo_digitado_d' => $x('campo_digitado_d', 'Ex.: Nº da RNC, Observação. Quem aplica o carimbo preenche.', 'E.g. NCR no., Note. Whoever applies the stamp fills it in.', 'Ej.: Nº de la NC, Observación. Quien aplica el sello lo completa.'),
    'obrigatorio' => $x('obrigatorio', 'Obrigatório', 'Required', 'Obligatorio'),
    'tipos' => $x('tipos', 'Tipos de documento', 'Document types', 'Tipos de documento'),
    'tipos_d' => $x('tipos_d', 'Nenhum marcado = todos.', 'None checked = all.', 'Ninguno marcado = todos.'),
    'perfis' => $x('perfis', 'Perfis que podem aplicar', 'Profiles that can apply', 'Perfiles que pueden aplicar'),
    'perfis_d' => $x('perfis_d', 'Nenhum marcado = todos que podem comentar.', 'None checked = everyone who can comment.', 'Ninguno marcado = todos los que pueden comentar.'),
    'opacidade' => $x('opacidade', 'Opacidade', 'Opacity', 'Opacidad'),
    'tamanho' => $x('tamanho', 'Tamanho (pt)', 'Size (pt)', 'Tamaño (pt)'),
    'rotacao' => $x('rotacao', 'Rotação (graus)', 'Rotation (degrees)', 'Rotación (grados)'),
    'posicao' => $x('posicao', 'Posição', 'Position', 'Posición'),
    'p_CENTRO' => $x('p_centro', 'Centro', 'Center', 'Centro'),
    'p_MOSAICO' => $x('p_mosaico', 'Mosaico (repetida)', 'Tiled (repeated)', 'Mosaico (repetida)'),
    'p_CABECALHO' => $x('p_cabecalho', 'Cabeçalho', 'Header', 'Encabezado'),
    'p_RODAPE' => $x('p_rodape', 'Rodapé', 'Footer', 'Pie de página'),
    'aplicar_tela' => $x('aplicar_tela', 'Mostrar na tela', 'Show on screen', 'Mostrar en pantalla'),
    'aplicar_copias' => $x('aplicar_copias_v2', 'Aplicar nas cópias baixadas e impressas', 'Apply to downloaded and printed copies', 'Aplicar en las copias descargadas e impresas'),
    'previa' => $x('previa', 'Prévia', 'Preview', 'Vista previa'),
    'historico' => $x('historico', 'Versões anteriores', 'Previous versions', 'Versiones anteriores'),
    'sem_historico' => $x('sem_historico', 'Nenhuma alteração ainda.', 'No changes yet.', 'Ningún cambio todavía.'),
    'vazio' => $x('vazio', 'Nenhum item cadastrado.', 'No items yet.', 'Ningún ítem registrado.'),
    'escolha' => $x('escolha', 'Escolha um item na lista ou clique em Novo.', 'Pick an item in the list or click New.', 'Elija un ítem de la lista o haga clic en Nuevo.'),
    'salvo' => $x('salvo', 'Salvo.', 'Saved.', 'Guardado.'),
    'erro' => $x('erro', 'Não foi possível concluir agora.', 'Could not complete right now.', 'No fue posible concluir ahora.'),
    'carregando' => $x('carregando', 'Carregando...', 'Loading...', 'Cargando...'),
    'sem_editar' => $x('sem_editar', 'Seu perfil pode só consultar esta tela.', 'Your profile can only view this screen.', 'Su perfil solo puede consultar esta pantalla.'),
    'unidade_prevalece' => $x('unidade_prevalece', 'Um item da unidade com o mesmo código de um da empresa substitui o da empresa nessa unidade.', 'A unit item with the same code as a company item replaces it in that unit.', 'Un ítem de la unidad con el mismo código que uno de la empresa lo sustituye en esa unidad.'),
    'imutavel' => $x('imutavel', 'Carimbos já aplicados não mudam quando o cadastro muda: cada um guarda a versão usada.', 'Stamps already applied do not change when the setup changes: each keeps the version used.', 'Los sellos ya aplicados no cambian cuando cambia el registro: cada uno guarda la versión usada.'),
    'alterado' => $x('alterado', 'Alterado em', 'Changed at', 'Modificado en'),
    'por' => $x('por', 'por', 'by', 'por'),
    'campo_USUARIO' => $x('campo_usuario', 'Usuário', 'User', 'Usuario'),
    'campo_LOGIN' => $x('campo_login', 'Login', 'Login', 'Usuario'),
    'campo_PERFIL' => $x('campo_perfil', 'Perfil', 'Profile', 'Perfil'),
    'campo_DATA' => $x('campo_data', 'Data', 'Date', 'Fecha'),
    'campo_HORA' => $x('campo_hora', 'Hora', 'Time', 'Hora'),
    'campo_EMPRESA' => $x('campo_empresa', 'Empresa', 'Company', 'Empresa'),
    'campo_UNIDADE' => $x('campo_unidade', 'Unidade', 'Unit', 'Unidad'),
    'campo_DOCUMENTO' => $x('campo_documento', 'Documento', 'Document', 'Documento'),
    'campo_PAGINA' => $x('campo_pagina', 'Página', 'Page', 'Página'),
];
?><!doctype html>
<html lang="<?= $idioma === 'pt' ? 'pt-BR' : $h($idioma) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($T['titulo']) ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">
<link rel="stylesheet" href="../assets/css/design-system.css?v=3">
<link rel="stylesheet" href="../assets/css/setup-visualizador.css?v=2">
</head>
<body>
<div class="sv">
    <header class="sv-topo">
        <div class="sv-titulo"><span class="sv-icone" aria-hidden="true"><i class="bi bi-file-earmark-richtext"></i></span><div><h1><?= $h($T['titulo']) ?></h1><p><?= $h($T['subtitulo']) ?></p></div></div>
        <button type="button" class="btn btn-sm btn-outline-info" data-open-transacao-ajuda data-help-transaction="SETUP_VISUALIZADOR" title="<?= $h($T['ajuda']) ?>" aria-label="<?= $h($T['ajuda']) ?>"><i class="bi bi-question-circle" aria-hidden="true"></i></button>
    </header>
    <ul class="nav nav-tabs sv-abas" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" type="button" role="tab" data-sv-aba="geral"><i class="bi bi-sliders"></i> <?= $h($T['aba_geral']) ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-sv-aba="CARIMBO"><i class="bi bi-patch-check"></i> <?= $h($T['aba_carimbos']) ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-sv-aba="MARCA"><i class="bi bi-droplet-half"></i> <?= $h($T['aba_marcas']) ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-sv-aba="COPIAS"><i class="bi bi-qr-code"></i> <?= $h($T['aba_copias']) ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-sv-aba="MANUTENCAO"><i class="bi bi-tools"></i> <?= $h($T['aba_manut']) ?></button></li>
        <?php if ($abaPolitica): ?><li class="nav-item" role="presentation"><button class="nav-link" type="button" role="tab" data-sv-aba="POLITICA"><i class="bi bi-shield-lock"></i> <?= $h($x('aba_politica', 'Política de documentos', 'Document policy', 'Política de documentos')) ?></button></li><?php endif; ?>
    </ul>
    <div class="sv-msg" data-sv-msg hidden></div>
    <section class="sv-painel" data-sv-painel="geral">
        <div class="sv-geral" data-sv-geral><?= $h($T['carregando']) ?></div>
    </section>
<?php if ($abaPolitica): ?>    <section class="sv-painel" data-sv-painel="politica" hidden><iframe data-sv-politica title="<?= $h($x('aba_politica', 'Política de documentos', 'Document policy', 'Política de documentos')) ?>" style="width:100%;border:0;min-height:calc(100vh - 140px)"></iframe></section>
<?php endif; ?>    <section class="sv-painel" data-sv-painel="copias" hidden>
        <div class="sv-lista">
            <div class="sv-lista-barra"><input type="search" class="form-control form-control-sm" data-sv-cp-busca placeholder="<?= $h($T['cp_buscar']) ?>" aria-label="<?= $h($T['cp_buscar']) ?>" style="max-width:340px"></div>
            <div class="sv-tabela-caixa"><table class="sv-tabela"><thead><tr><th><?= $h($T['codigo']) ?></th><th><?= $h($T['cp_quando']) ?></th><th><?= $h($T['cp_usuario']) ?></th><th><?= $h($T['cp_acao']) ?></th><th><?= $h($T['cp_documento']) ?></th><th><?= $h($T['cp_detalhes']) ?></th><th></th></tr></thead><tbody data-sv-cp-linhas></tbody></table></div>
        </div>
    </section>
    <section class="sv-painel" data-sv-painel="manutencao" hidden><div class="sv-geral" data-sv-mt><?= $h($T['carregando']) ?></div></section>
    <section class="sv-painel" data-sv-painel="itens" hidden>
        <div class="sv-dupla">
            <div class="sv-lista">
                <div class="sv-lista-barra">
                    <button type="button" class="btn btn-sm btn-success" data-sv-novo><i class="bi bi-plus-lg"></i> <?= $h($T['novo']) ?></button>
                    <input type="search" class="form-control form-control-sm" data-sv-busca placeholder="<?= $h($T['buscar']) ?>" aria-label="<?= $h($T['buscar']) ?>">
                </div>
                <div class="sv-tabela-caixa"><table class="sv-tabela"><thead><tr><th><?= $h($T['codigo']) ?></th><th><?= $h($T['nome']) ?></th><th><?= $h($T['nivel']) ?></th><th><?= $h($T['versao']) ?></th></tr></thead><tbody data-sv-linhas></tbody></table></div>
            </div>
            <div class="sv-editor" data-sv-editor><p class="sv-vazio"><?= $h($T['escolha']) ?></p></div>
        </div>
    </section>
</div>
<script>window.SV = <?= json_encode(['api' => 'api/setup_visualizador.php', 'csrf' => $csrf, 'textos' => $T], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="../assets/js/setup-visualizador.js?v=8"></script>
<script src="../assets/js/ajuda-transacao.js?v=2"></script>
</body>
</html>
