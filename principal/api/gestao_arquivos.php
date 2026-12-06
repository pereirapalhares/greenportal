<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__, 2) . '/classes/IdiomaService.php';
require_once dirname(__DIR__, 2) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__, 2) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__, 2) . '/classes/TenantContext.php';
require_once dirname(__DIR__, 2) . '/classes/GedStorageService.php';
require_once dirname(__DIR__, 2) . '/classes/LicenseVersionService.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorPrevia.php';
require_once dirname(__DIR__, 2) . '/classes/VisualizadorIndice.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$json = static function (array $data, int $status = 200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) $json(['ok'=>false,'message'=>IdiomaService::t('comum.erro.sessao', ['pt' => 'Sua sessão expirou. Entre novamente no portal.', 'en' => 'Your session has expired. Please sign in again.', 'es' => 'Su sesión expiró. Vuelva a entrar al portal.'])], 401);
require_once dirname(__DIR__, 2) . '/classes/GedTipos.php';
$types = GedTipos::MAPA; // migração 440: o mapa passou para classes/GedTipos.php (o visualizador usa a mesma regra)
$type = strtolower(trim((string)($_POST['tipo'] ?? $_GET['tipo'] ?? ''))); $cfg = $types[$type] ?? null; if (!$cfg) $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.tipo_invalido', ['pt' => IdiomaService::t('api.arquivos.tipo_invalido', ['pt' => 'Tipo de arquivo inválido.', 'en' => 'Invalid file type.', 'es' => 'Tipo de archivo inválido.']), 'en' => 'Invalid file type.', 'es' => 'Tipo de archivo inválido.'])],400);
$id = max(0,(int)($_POST['valor'] ?? $_GET['valor'] ?? 0)); if ($id < 1) $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.chave_invalida', ['pt' => 'Chave do registro inválida.', 'en' => 'Invalid record key.', 'es' => 'Clave del registro inválida.'])],400);
$env=GreenPortalDatabase::env(); $tenant=TenantContext::connect($env,$_SESSION); if(!UsuarioSessao::atualizar($tenant,$_SESSION))$json(['ok'=>false,'message'=>IdiomaService::t('comum.erro.sessao', ['pt' => 'Sua sessão expirou. Entre novamente no portal.', 'en' => 'Your session has expired. Please sign in again.', 'es' => 'Su sesión expiró. Vuelva a entrar al portal.'])],401);
require_once dirname(__DIR__, 2) . '/classes/GedPermissaoTipo.php'; $permission=GedPermissaoTipo::obter($type); if(!$permission['pode_visualizar'])$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_ver', ['pt' => 'Sem permissão para visualizar arquivos.', 'en' => 'Not allowed to view files.', 'es' => 'Sin permiso para ver archivos.'])],403);
$csrf=(string)($_SESSION['gestao_arquivos_csrf']??''); if($csrf===''){$csrf=bin2hex(random_bytes(32));$_SESSION['gestao_arquivos_csrf']=$csrf;}
$action=strtolower(trim((string)($_POST['action']??$_GET['action']??'list'))); if(in_array($action,['upload','delete'],true)&&!hash_equals($csrf,(string)($_POST['csrf']??'')))$json(['ok'=>false,'message'=>IdiomaService::t('api.token_invalido', ['pt' => 'Token de segurança inválido. Recarregue a página e tente novamente.', 'en' => 'Invalid security token. Reload the page and try again.', 'es' => 'Token de seguridad inválido. Recargue la página e inténtelo nuevamente.'])],419);
// Migração 438 (visualizador único): leituras liberam a sessão já aqui, para as faixas do PDF (Range), as miniaturas e a busca
// correrem em paralelo sem travar as outras telas do mesmo usuário (o PHP trava a sessão até o fim do pedido).
$sessaoCopia=in_array($action,['copia','download'],true)?['usuario'=>$_SESSION['usuario']??[],'tenant'=>$_SESSION['tenant']??[]]:[];
if(in_array($action,['visualizar','download','previa','previa_estado','indice_estado','buscar','miniatura','copia','ocr_pagina','comparar'],true))session_write_close();
// Pedido de uma faixa do arquivo que não é o começo (PDF.js lendo por partes, player de vídeo): não repete a auditoria.
$faixaSeguinte=(bool)preg_match('/^bytes=(\d+)-/',(string)($_SERVER['HTTP_RANGE']??''),$mFaixa)&&(int)$mFaixa[1]>0;
if($action==='upload'&&!$permission['pode_incluir'])$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_enviar', ['pt' => 'Sem permissão para enviar arquivos.', 'en' => 'Not allowed to upload files.', 'es' => 'Sin permiso para enviar archivos.'])],403);
$key=strtoupper(trim((string)($_POST['chave']??$_GET['chave']??''))); if($key!==''&&$key!==strtoupper($cfg['field']))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.chave_incompativel', ['pt' => 'Chave incompatível com o tipo de arquivo.', 'en' => 'Key does not match the file type.', 'es' => 'Clave incompatible con el tipo de archivo.'])],400);
$call=static fn(string $sql,array $params=[]):array=>GreenPortalDatabase::call($tenant,$sql,$params); $rows=GreenPortalDatabase::call($type==='legislacao'?GedTipos::bancoLegislacao($env):$tenant,'CALL sp_crud_select(:tabela,:filtros,NULL,'.($type==='legislacao'?500:1).',0)',['tabela'=>$cfg['table'],'filtros'=>json_encode([$cfg['field']=>$id])]); /* migração 443: a legislação fica no banco comum (glegislacao_dbp), cujo sp_crud_select pode comparar com LIKE: fica só a linha exata */ if($type==='legislacao')$rows=array_values(array_filter($rows,static fn($r)=>(int)($r['CODLEGISLACAO']??$r['codlegislacao']??0)===$id)); if(!$rows)$json(['ok'=>false,'message'=>IdiomaService::t('api.registro_nao_localizado', ['pt' => IdiomaService::t('api.registro_nao_localizado', ['pt' => 'Registro não localizado.', 'en' => 'Record not found.', 'es' => 'Registro no encontrado.']), 'en' => 'Record not found.', 'es' => 'Registro no encontrado.'])],404);
if(!GedPermissaoTipo::registroPermitido($tenant,$type,$id))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.unidade_usuario', ['pt' => 'Registro de uma unidade sem acesso para o seu usuário.', 'en' => 'This record belongs to a unit your user cannot access.', 'es' => 'Registro de una unidad sin acceso para su usuario.'])],403);
// Registro encerrado (ex.: não conformidade finalizada): os arquivos ficam só para consulta, como no legado.
$editavel=GedPermissaoTipo::registroEditavel($tenant,$type,$id);
// 06/12/2026: anexos de NC só na fase certa e por quem age nela (GedPermissaoTipo::anexoNcBloqueio); fora dela, só consulta com o motivo
$avisoAnexo=null;if($editavel&&in_array($type,['ncocorrencia','ncanalise','ncplano'],true)){$avisoAnexo=GedPermissaoTipo::anexoNcBloqueio($tenant,$type,$id);if($avisoAnexo!==null){if(in_array($action,['upload','delete'],true))$json(['ok'=>false,'message'=>$avisoAnexo],403);$editavel=false;$permission['pode_incluir']=false;$permission['pode_excluir']=false;}}
if(!$editavel){if(in_array($action,['upload','delete'],true))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.somente_consulta', ['pt' => 'Registro encerrado: os arquivos ficam só para consulta.', 'en' => 'Closed record: files are read-only.', 'es' => 'Registro cerrado: los archivos son solo de consulta.'])],403);$permission['pode_incluir']=false;$permission['pode_excluir']=false;}
$unit=max(0,(int)($_POST['CODUNIDADE']??$_GET['CODUNIDADE']??0)); $recordUnit=max(0,(int)($rows[0]['CODUNIDADE']??$rows[0]['codunidade']??0)); if($unit>0&&$recordUnit>0&&$unit!==$recordUnit)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.unidade', ['pt' => 'O registro não pertence à unidade informada.', 'en' => 'The record does not belong to the given unit.', 'es' => 'El registro no pertenece a la unidad informada.'])],403);
$folderId=$id; if($type==='licencas'){$folderId=max(1,(int)($rows[0]['CODLICENCA_BASE']??0)?:$id);$law=max(0,(int)($_POST['CODLEGISLACAO']??$_GET['CODLEGISLACAO']??0));if($law>0){$q=$tenant->prepare('CALL sp_ged_licenca_requisito_contar(:lei,:unidade,:id,:base)');$q->execute(['lei'=>$law,'unidade'=>$unit,'id'=>$id,'base'=>$folderId]);$vinculos=(int)$q->fetchColumn();$q->closeCursor();if($vinculos===0)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.licenca_requisito', ['pt' => 'A licença não está associada ao requisito legal informado.', 'en' => 'The license is not linked to the given legal requirement.', 'es' => 'La licencia no está asociada al requisito legal informado.'])],403);}}
$storage=new GedStorageService($tenant,$env,$_SESSION); $base='api/gestao_arquivos.php?tipo='.rawurlencode($type).'&valor='.$id;
// Migração 443 (visualizador, entrega 7): o PDF da norma (texto íntegro) abre no visualizador único. O registro é a legislação
// (CODLEGISLACAO) e tem um único arquivo, <código>.pdf, na pasta comum das normas; nenhum outro nome é aceito e nada é enviado ou excluído.
if($type==='legislacao'){
    $leiCaminho=$storage->resolve('legislacao',$id,GedStorageService::arquivoLegislacao((string)($rows[0]['CODIGO']??$rows[0]['codigo']??'')));
    if(in_array($action,['upload','delete'],true))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.somente_consulta', ['pt' => 'Registro encerrado: os arquivos ficam só para consulta.', 'en' => 'Closed record: files are read-only.', 'es' => 'Registro cerrado: los archivos son solo de consulta.'])],403);
    $leiPedido=basename((string)($_POST['arquivo']??$_GET['arquivo']??''));
    if($leiPedido!==''&&($leiCaminho===null||strcasecmp($leiPedido,basename($leiCaminho))!==0))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
    $leiLista=$leiCaminho===null?[]:[['name'=>basename($leiCaminho),'size'=>filesize($leiCaminho),'created_at'=>date('Y-m-d H:i:s',(int)filectime($leiCaminho)),'url'=>$base.'&action=download&arquivo='.rawurlencode(basename($leiCaminho))]];
}
$versionRows=[];if($type==='licencas'){$q=$tenant->prepare('CALL sp_ged_licenca_versoes(:base)');$q->execute(['base'=>$folderId]);$versionRows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();}
// Dono do arquivo (quem enviou): acesso total ao arquivo — ver, baixar/imprimir e excluir —, mesmo sem a permissão no perfil.
$donos=GedPermissaoTipo::arquivosDoUsuario($tenant,$type,$id);
$ehDono=static function(string $nome)use(&$donos):bool{return isset($donos[basename($nome)]);};
// Arquivos: url = visualização (action=visualizar, para o visualizador do sistema); download = só com "Baixar/imprimir arquivos" (migração 266).
$podeBaixar=!empty($permission['pode_baixar_arquivos']);
// Migração 447 (política de documentos): classificação do documento do Controle. CONFIDENCIAL e RESTRITA: o original fica só para ver
// (o PDF assinado sai pelo painel de assinaturas), salvo ADMINISTRADOR / ADM DA EMPRESA e quem enviou o arquivo; RESTRITA (dados
// pessoais): só abrem o conteúdo os responsáveis pelo documento, os signatários e ADMINISTRADOR / ADM DA EMPRESA.
$classeDoc='INTERNA';
if(in_array($type,['controles','documentos'],true)&&is_file(dirname(__DIR__,2).'/classes/DocumentoPolitica.php')){try{require_once dirname(__DIR__,2).'/classes/DocumentoPolitica.php';$classeDoc=DocumentoPolitica::classificacao($tenant,'controles',(int)$id);}catch(Throwable $e){$classeDoc='INTERNA';}}
if($classeDoc==='RESTRITA'&&in_array($action,['visualizar','download','previa','previa_estado','indice_estado','buscar','miniatura','copia','ocr_pagina','comparar'],true)&&!DocumentoPolitica::podeVerRestrito($tenant,(int)$id,(int)($_SESSION['usuario']['codusuario']??0),(string)($_SESSION['usuario']['nome']??'')))
    $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.restrito',['pt'=>'Documento RESTRITO (contém dados pessoais): só os responsáveis pelo documento, os signatários e a administração da empresa podem abrir.','en'=>'RESTRICTED document (contains personal data): only the document owners, signers and company administrators can open it.','es'=>'Documento RESTRINGIDO (contiene datos personales): solo los responsables del documento, los firmantes y la administración de la empresa pueden abrirlo.'])],403);
if(in_array($classeDoc,['CONFIDENCIAL','RESTRITA'],true)&&!VisualizadorAssinatura::administrador())$podeBaixar=false;
// Migração 442 (visualizador, entrega 5): com a cópia controlada ligada, o ARQUIVO ORIGINAL só sai para os perfis de
// Configurações › Visualizador › "Perfis que podem baixar o original" (ORIGINAL_PERFIS), pedindo &original=1, ou para quem
// enviou o arquivo. Os demais (mesmo com "Baixar/imprimir arquivos") recebem a cópia controlada (PDF, fotos, Office/desenho
// convertidos); planilhas, textos e mídia ficam só para ver na tela. Abrir o arquivo direto no navegador leva ao visualizador.
$copiaAtiva=null;$perfilOriginal=false;
$copiaLigada=static function()use(&$copiaAtiva,&$perfilOriginal,$tenant):bool{if($copiaAtiva===null){$copiaAtiva=false;try{if(is_file(dirname(__DIR__,2).'/classes/VisualizadorCopia.php')){require_once dirname(__DIR__,2).'/classes/VisualizadorCopia.php';$copiaAtiva=VisualizadorCopia::ligada($tenant)&&GreenPortalDatabase::call($tenant,'CALL sp_crud_select(:t,NULL,NULL,1,0)',['t'=>'vw_doc_copias'])!==null;$perfilOriginal=$copiaAtiva&&VisualizadorCopia::podeOriginal($tenant,(string)($_SESSION['usuario']['codigo_perfil']??''));}}catch(Throwable $e){$copiaAtiva=false;}}return $copiaAtiva;};
$originalLivre=static function(string $nome)use($copiaLigada,&$perfilOriginal,$ehDono):bool{return !$copiaLigada()||$ehDono($nome)||$perfilOriginal;};
$respond=static function(array $files,array $extra=[])use($json,$permission,$csrf,$versionRows,$podeBaixar,$ehDono,$editavel,$copiaLigada,$originalLivre):never{$files=array_map(static function(array $f)use($podeBaixar,$ehDono,$permission,$editavel,$copiaLigada,$originalLivre):array{$u=(string)($f['url']??'');$dono=$ehDono((string)($f['name']??''));$f['url']=str_replace('&action=download&','&action=visualizar&',$u);$f['dono']=$dono;$f['download']=($podeBaixar||$dono)?$u:null;if($f['download']!==null&&$copiaLigada()){$f['copia']=VisualizadorCopia::temCopia((string)($f['name']??''));$f['original']=$originalLivre((string)($f['name']??''))?$u.'&original=1':null;if(!$f['copia'])$f['download']=$f['original'];}$f['pode_excluir']=$editavel&&(!empty($permission['pode_excluir'])||$dono);return $f;},$files);$json(array_merge(['ok'=>true,'files'=>$files,'can_upload'=>(bool)$permission['pode_incluir'],'can_delete'=>(bool)$permission['pode_excluir'],'can_download'=>$podeBaixar,'csrf'=>$csrf,'versions'=>$versionRows],$extra));}; // Histórico das análises de IA do registro (aba "Análises de IA"): do arquivo informado ou de todos, mais recentes primeiro.
if($action==='analises'){$arquivoFiltro=basename((string)($_GET['arquivo']??$_POST['arquivo']??''));try{$qa=$tenant->prepare('CALL sp_ged_analises_ia_listar(?,?,?)');$qa->execute([$type,$id,$arquivoFiltro]);$analises=$qa->fetchAll(PDO::FETCH_ASSOC);$qa->closeCursor();foreach($analises as &$an){$an['dados_ia']=json_decode((string)($an['dados_ia']??''),true);}unset($an);}catch(Throwable $e){$analises=[];}$json(['ok'=>true,'analises'=>$analises]);}
// Situação da última análise de IA de cada arquivo (sinal "já analisado" na Lista de arquivos).
$analisados=[];if($action==='list')try{$qs=$tenant->prepare('CALL sp_ged_analises_ia_situacao(?,?)');$qs->execute([$type,$id]);$situacoesIa=$qs->fetchAll(PDO::FETCH_ASSOC);$qs->closeCursor();foreach($situacoesIa as $l)$analisados[(string)$l['arquivo']]=(string)$l['status'];}catch(Throwable $e){$analisados=[];}
// Revisão G item 88 (migração 421): arquivos de versões anteriores do documento do Controle aparecem como obsoletos
$obsoletos=[];if($type==='controles'&&is_file(dirname(__DIR__,2).'/classes/ControleVersaoDistribuicao.php')){require_once dirname(__DIR__,2).'/classes/ControleVersaoDistribuicao.php';$obsoletos=ControleVersaoDistribuicao::obsoletos($tenant,(int)$id);}
// Migração 447: arquivos do Controle com pedido de aprovação da política em andamento (nova versão ainda não vigente)
$emAprovacao=[];if($type==='controles'&&is_file(dirname(__DIR__,2).'/classes/DocumentoPolitica.php')){try{require_once dirname(__DIR__,2).'/classes/DocumentoPolitica.php';$emAprovacao=DocumentoPolitica::emAprovacao($tenant,(int)$id);}catch(Throwable $e){$emAprovacao=[];}}
if($action==='list')$respond($type==='legislacao'?$leiLista:$storage->list($cfg['folder'],$folderId,$base),['analisados'=>$analisados,'obsoletos'=>(object)$obsoletos,'em_aprovacao'=>(object)$emAprovacao,'aviso_anexo'=>$avisoAnexo]);
$audit=static function(string $actionName,array $details=[])use($tenant,$type,$id):void{try{$q=$tenant->prepare('CALL sp_auditoria_registrar(:u,:t,:a,:e,:r,:s,:d)');$q->execute(['u'=>(int)($_SESSION['usuario']['codusuario']??0),'t'=>'GESTAO_ARQUIVOS','a'=>strtoupper($actionName),'e'=>'GED','r'=>(string)$id,'s'=>'SUCESSO','d'=>json_encode(array_merge(['tipo'=>$type],$details),JSON_UNESCAPED_UNICODE)]);$q->closeCursor();}catch(Throwable $e){error_log($e->getMessage());}};
// Migração 349: análise de adulteração dos arquivos dos documentos da homologação (aba Adulteração da Gestão de Arquivos).
// adulteracao = lista do registro; adulteracao_analisar = pede a análise de um arquivo; adulteracao_ciente = ciência com o motivo
// (libera a aprovação do documento com risco alto). Pedir e registrar ciência exigem Editar na Portaria ou na Gestão de Fornecedores/
// Funcionários. Fornecedor externo não vê a análise.
if(in_array($action,['adulteracao','adulteracao_analisar','adulteracao_ciente'],true)){
    require_once dirname(__DIR__, 2) . '/classes/HomologacaoDocumentoAdulteracao.php';
    require_once dirname(__DIR__, 2) . '/classes/HomologacaoFornecedorAcesso.php';
    $tAd=static fn(string $c,array $p):string=>IdiomaService::t('api.arquivos.adulteracao.'.$c,$p);
    $escopoAd=HomologacaoDocumentoAdulteracao::TIPO_GED[$type]??null;
    if($escopoAd===null||!HomologacaoDocumentoAdulteracao::disponivel($tenant))$json(['ok'=>true,'disponivel'=>false,'analises'=>[]]);
    if(HomologacaoFornecedorAcesso::externo())$json(['ok'=>false,'message'=>$tAd('externo',['pt'=>'A análise de adulteração é só da empresa.','en'=>'The tampering analysis is for the company only.','es'=>'El análisis de adulteración es solo de la empresa.'])],403);
    $podeAd=false;foreach($type==='fornecedorcriterios'?['PORTARIA_DOCUMENTACAO_FORNECEDOR','HOMOLOGACAO_FORNECEDOR_FORNECEDOR']:['PORTARIA_DOCUMENTACAO_FUNCIONARIO','HOMOLOGACAO_FORNECEDOR_FUNCIONARIO'] as $telaAd)if(!empty(PermissaoTransacao::obter($telaAd)['pode_editar']))$podeAd=true;
    $usuarioAd=(int)($_SESSION['usuario']['codusuario']??0);
    $listarAd=static function()use($tenant,$escopoAd,$id):array{$q=$tenant->prepare('CALL sp_doc_adult_listar(?,?)');$q->execute([$escopoAd,$id]);$l=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();foreach($l as &$r){$r['INDICIOS']=json_decode((string)($r['INDICIOS']??''),true)?:[];$locais=json_decode((string)($r['LOCAIS']??''),true)?:[];$r['TECNICO']=$locais['tecnico']??[];unset($r['LOCAIS'],$r['HASH']);}unset($r);return $l;};
    if($action!=='adulteracao'){
        if(!hash_equals($csrf,(string)($_POST['csrf']??'')))$json(['ok'=>false,'message'=>IdiomaService::t('api.token_invalido',['pt'=>'Token de segurança inválido. Recarregue a página e tente novamente.','en'=>'Invalid security token. Reload the page and try again.','es'=>'Token de seguridad inválido. Recargue la página e inténtelo nuevamente.'])],419);
        if(!$podeAd)$json(['ok'=>false,'message'=>$tAd('sem_permissao',['pt'=>'Seu perfil não pode pedir a análise nem registrar ciência (Segurança › Permissões › Documentação de Fornecedor/Funcionário › Editar).','en'=>'Your profile cannot request the analysis or record acknowledgment (Security › Permissions › Supplier/Employee Documentation › Edit).','es'=>'Su perfil no puede pedir el análisis ni registrar conocimiento (Seguridad › Permisos › Documentación de Proveedor/Empleado › Editar).'])],403);
        if($action==='adulteracao_analisar'){
            $nomeAd=basename((string)($_POST['arquivo']??''));$fileAd=$storage->resolve($cfg['folder'],$folderId,$nomeAd);
            if($fileAd===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado',['pt'=>'Arquivo não encontrado.','en'=>'File not found.','es'=>'Archivo no encontrado.'])],404);
            try{$rAd=HomologacaoDocumentoAdulteracao::pedirManual($tenant,$env,(string)($_SESSION['tenant']['banco_dados']??''),$escopoAd,$id,$fileAd,$usuarioAd);}catch(Throwable $e){$json(['ok'=>false,'message'=>$e->getMessage()],400);}
            $audit('ADULTERACAO_ANALISAR',['arquivo'=>$nomeAd,'codanalise'=>$rAd['codanalise']]);
            $json(['ok'=>true,'novo'=>$rAd['novo'],'codanalise'=>$rAd['codanalise'],'analises'=>$listarAd(),'message'=>$rAd['novo']?$tAd('pedido',['pt'=>'Pedido registrado: o serviço lê o arquivo e faz a análise em alguns minutos.','en'=>'Request recorded: the service reads the file and runs the analysis in a few minutes.','es'=>'Pedido registrado: el servicio lee el archivo y hace el análisis en algunos minutos.']):$tAd('ja_existe',['pt'=>'Este arquivo já foi analisado (ou está na fila).','en'=>'This file was already analyzed (or is queued).','es'=>'Este archivo ya fue analizado (o está en la cola).'])]);
        }
        $codAd=(int)($_POST['codanalise']??0);$doRegistro=false;foreach($listarAd() as $rAd)if((int)$rAd['CODANALISE']===$codAd)$doRegistro=true;
        if(!$doRegistro)$json(['ok'=>false,'message'=>$tAd('nao_localizada',['pt'=>'Análise não localizada neste documento.','en'=>'Analysis not found for this document.','es'=>'Análisis no encontrado en este documento.'])],404);
        try{$q=$tenant->prepare('CALL sp_doc_adult_ciente(?,?,?)');$q->execute([$codAd,$usuarioAd,(string)($_POST['motivo']??'')]);$q->fetchAll();$q->closeCursor();}catch(PDOException $e){$msgAd=(string)($e->errorInfo[2]??$e->getMessage());$json(['ok'=>false,'message'=>$msgAd],400);}
        $audit('ADULTERACAO_CIENCIA',['codanalise'=>$codAd]);
        $json(['ok'=>true,'analises'=>$listarAd(),'message'=>$tAd('ciente',['pt'=>'Ciência registrada: o documento pode ser aprovado.','en'=>'Acknowledgment recorded: the document can be approved.','es'=>'Conocimiento registrado: el documento puede ser aprobado.'])]);
    }
    $json(['ok'=>true,'disponivel'=>true,'pode_ciencia'=>$podeAd,'analises'=>$listarAd()]);
}
// Prévia do visualizador (Office, TIFF, planilhas, DWG/DXF). A tela não converte nada: previa_estado consulta o cache e,
// se ainda não houver, pede a conversão na fila do banco universal (sp_visualizador_pedir); o serviço
// scripts/visualizador-worker.php (Agendador do Windows, a cada minuto) converte. previa entrega o resultado do cache.
if($action==='previa_estado'||$action==='previa'){
    $nomeArquivo=basename((string)($_GET['arquivo']??''));
    if($ehDono($nomeArquivo))$podeBaixar=true;
    $file=$storage->resolve($cfg['folder'],$folderId,$nomeArquivo);
    if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION)); $alvo=VisualizadorPrevia::alvo($ext);
    // Migração 442: fotos (JPG, PNG, GIF, BMP, WEBP) no visualizador novo: embrulhadas em PDF na hora (cache por arquivo)
    if(is_file(dirname(__DIR__,2).'/classes/VisualizadorImagem.php')){require_once dirname(__DIR__,2).'/classes/VisualizadorImagem.php';if(VisualizadorImagem::suportada($ext)){
        $pdfFoto=VisualizadorImagem::pdf($file);
        if($pdfFoto===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.visualizador.foto_erro',['pt'=>'Não foi possível preparar a imagem para o visualizador.','en'=>'Could not prepare the image for the viewer.','es'=>'No fue posible preparar la imagen para el visualizador.'])],500);
        if($action==='previa'){$destino=strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST']??''));if(in_array($destino,['document','iframe','frame','embed','object'],true)){$q=$_GET;$q['action']='visualizar';header('Location: ../visualizador_arquivo.php?u='.rawurlencode('api/gestao_arquivos.php?'.http_build_query($q)),true,302);exit;}
            if(!$faixaSeguinte)$audit('VISUALIZAR',['arquivo'=>basename($file),'previa'=>'foto']);VisualizadorPrevia::enviar($pdfFoto,'application/pdf','inline',pathinfo($file,PATHINFO_FILENAME).'.pdf');}
        $json(['ok'=>true,'pronto'=>true,'alvo'=>'pdf','original'=>true,'url'=>$base.'&arquivo='.rawurlencode($nomeArquivo).'&action=previa'.($type==='licencas'&&$unit>0?'&CODUNIDADE='.$unit:'')]);
    }}
    if($alvo===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_previa', ['pt' => 'Este formato não tem prévia no sistema.', 'en' => 'This format has no preview.', 'es' => 'Este formato no tiene vista previa.'])],400);
    $chavePrevia=VisualizadorPrevia::chave($file,$alvo); $pronto=VisualizadorPrevia::cachePronto($chavePrevia,$alvo);
    if($action==='previa'){
        if($pronto===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.previa_pendente', ['pt' => 'A prévia ainda não está pronta.', 'en' => 'The preview is not ready yet.', 'es' => 'La vista previa aún no está lista.'])],404);
        $destino=strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST']??''));
        if((!$podeBaixar||!$originalLivre($nomeArquivo))&&in_array($destino,['document','iframe','frame','embed','object'],true)){$q=$_GET;$q['action']='visualizar';header('Location: ../visualizador_arquivo.php?u='.rawurlencode('api/gestao_arquivos.php?'.http_build_query($q)),true,302);exit;}
        if(!$faixaSeguinte)$audit('VISUALIZAR',['arquivo'=>basename($file),'previa'=>$alvo,'pasta_codlicenca'=>$folderId]);
        VisualizadorPrevia::enviar($pronto,$alvo==='pdf'?'application/pdf':'text/html','inline',pathinfo($file,PATHINFO_FILENAME).'.'.$alvo,$alvo==='html');
    }
    $urlPrevia=$base.'&arquivo='.rawurlencode($nomeArquivo).'&action=previa'.($type==='licencas'&&$unit>0?'&CODUNIDADE='.$unit:'');
    if($pronto!==null)$json(['ok'=>true,'pronto'=>true,'alvo'=>$alvo,'url'=>$urlPrevia]);
    // Desenho com PDF de mesmo nome no GED (o PDF "oficial" do projeto): mostra esse PDF em vez da prévia gerada
    if(in_array($ext,VisualizadorPrevia::CAD,true)){
        $nomeBase=pathinfo($nomeArquivo,PATHINFO_FILENAME);
        foreach([$nomeBase.'.pdf',$nomeBase.'.PDF'] as $pdfIrmao){if($storage->resolve($cfg['folder'],$folderId,$pdfIrmao)!==null)$json(['ok'=>true,'pronto'=>true,'alvo'=>'pdf','original'=>true,'arquivo_pdf'=>$pdfIrmao,'url'=>$base.'&arquivo='.rawurlencode($pdfIrmao).'&action=visualizar'.($type==='licencas'&&$unit>0?'&CODUNIDADE='.$unit:'')]);}
    }
    try{
        $universal=GreenPortalDatabase::connect($env,(string)($env['GUNIVERSAL_DB_DATABASE']??'guniversal_dbp'),'GUNIVERSAL');
        $pedido=GreenPortalDatabase::call($universal,'CALL sp_visualizador_pedir(?,?,?,?,?,?)',[$chavePrevia,realpath($file)?:$file,$ext,$alvo,(string)($_SESSION['tenant']['banco_dados']??''),(int)($_SESSION['usuario']['codusuario']??0)])[0]??[];
    }catch(Throwable $e){error_log('visualizador: '.$e->getMessage());$json(['ok'=>false,'pronto'=>false,'message'=>IdiomaService::t('api.arquivos.previa_indisponivel', ['pt' => 'A conversão de arquivos ainda não está disponível (migração 287).', 'en' => 'File conversion is not available yet (migration 287).', 'es' => 'La conversión de archivos aún no está disponible (migración 287).'])],503);}
    // O serviço pode ter terminado entre a consulta ao cache e o pedido
    if(($pedido['status']??'')==='CONCLUIDO'&&VisualizadorPrevia::cachePronto($chavePrevia,$alvo)!==null)$json(['ok'=>true,'pronto'=>true,'alvo'=>$alvo,'url'=>$urlPrevia]);
    $json(['ok'=>true,'pronto'=>false,'alvo'=>$alvo,'status'=>(string)($pedido['status']??'PENDENTE'),'erro'=>($pedido['status']??'')==='ERRO'?(string)($pedido['erro']??''):null,'tentativas'=>(int)($pedido['tentativas']??0),'espera'=>(int)($pedido['espera_segundos']??0),'na_frente'=>(int)($pedido['na_frente']??0)]);
}
// Visualizador único (migração 438, entrega 1 — documentos grandes): preparo do PDF no servidor, busca no índice e miniaturas.
// O PDF é o próprio arquivo (.pdf) ou a prévia em PDF já convertida (Word, PowerPoint, DWG...). Tudo só leitura do cache
// storage/runtime/visualizador/indice; o preparo é pedido na fila do universal e feito pelo serviço do orquestrador.
if($action==='indice_estado'||$action==='buscar'||$action==='miniatura'||$action==='ocr_pagina'||$action==='comparar'){
    $nomeArquivo=basename((string)($_GET['arquivo']??''));
    $file=$storage->resolve($cfg['folder'],$folderId,$nomeArquivo);
    if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    $pdf=null;
    if($ext==='pdf')$pdf=$file;
    elseif(VisualizadorPrevia::alvo($ext)==='pdf')$pdf=VisualizadorPrevia::cachePronto(VisualizadorPrevia::chave($file,'pdf'),'pdf');
    elseif(is_file(dirname(__DIR__,2).'/classes/VisualizadorImagem.php')&&(require_once dirname(__DIR__,2).'/classes/VisualizadorImagem.php')&&VisualizadorImagem::suportada($ext))$pdf=VisualizadorImagem::pdf($file); // migração 442
    else $json(['ok'=>false,'message'=>IdiomaService::t('api.visualizador.sem_indice', ['pt' => 'Este formato não tem busca no servidor.', 'en' => 'This format has no server-side search.', 'es' => 'Este formato no tiene búsqueda en el servidor.'])],400);
    if($pdf===null)$json(['ok'=>true,'pronto'=>false,'status'=>'CONVERSAO']);
    $chaveIndice=VisualizadorIndice::chave($pdf);
    $meta=VisualizadorIndice::meta($chaveIndice);
    if($action==='miniatura'){
        $mini=$meta?VisualizadorIndice::miniatura($chaveIndice,(int)($_GET['pagina']??0)):null;
        if($mini===null){http_response_code(404);exit;}
        VisualizadorPrevia::enviar($mini,'image/jpeg','inline','pagina.jpg');
    }
    // Entrega 6 (05/12/2026): comparar com outro arquivo do MESMO registro (arquivo2): diferenças de texto página a página.
    // Os dois precisam estar preparados (índice); o que faltar é pedido na fila e a resposta volta com pronto=false.
    if($action==='comparar'){
        require_once dirname(__DIR__,2).'/classes/VisualizadorCopia.php';
        $nome2=basename((string)($_GET['arquivo2']??''));$file2=$nome2!==''?$storage->resolve($cfg['folder'],$folderId,$nome2):null;
        if($file2===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
        $pdf2=VisualizadorCopia::pdfDe($file2);
        if($pdf2===null)$json(['ok'=>true,'pronto'=>false,'status'=>'CONVERSAO']);
        $chave2=VisualizadorIndice::chave($pdf2);$meta2=VisualizadorIndice::meta($chave2);
        $faltam=[];if($meta===null)$faltam[$chaveIndice]=$pdf;if($meta2===null)$faltam[$chave2]=$pdf2;
        if($faltam){try{$universal=GreenPortalDatabase::connect($env,(string)($env['GUNIVERSAL_DB_DATABASE']??'guniversal_dbp'),'GUNIVERSAL');foreach($faltam as $ck=>$cp)GreenPortalDatabase::call($universal,'CALL sp_visualizador_preparo_pedir(?,?,?,?,?)',[$ck,realpath($cp)?:$cp,(string)($_SESSION['tenant']['banco_dados']??''),(int)($_SESSION['usuario']['codusuario']??0),1]);}catch(Throwable $e){error_log('visualizador comparar preparo: '.$e->getMessage());}$json(['ok'=>true,'pronto'=>false,'status'=>'PREPARO']);}
        if($meta2!==null)VisualizadorIndice::ocrPedir($chave2,$pdf2,$meta2);
        try{$d=VisualizadorIndice::comparar($chaveIndice,$chave2);}
        catch(Throwable $e){error_log('visualizador comparar: '.$e->getMessage());$json(['ok'=>false,'message'=>IdiomaService::t('api.visualizador.comparar_erro', ['pt' => 'Não foi possível comparar os documentos agora.', 'en' => 'Could not compare the documents right now.', 'es' => 'No fue posible comparar los documentos ahora.'])],500);}
        if(empty($d['pronto']))$json(['ok'=>true,'pronto'=>false,'status'=>'FILA','na_frente'=>(int)($d['na_frente']??0)]); // serviço da trilha 2 comparando (FilaServico)
        $ocrPend=static fn(?array $o):bool=>$o!==null&&!empty($o['pendente']);
        $json(['ok'=>true,'ocr_pendente'=>$ocrPend(VisualizadorIndice::ocrEstado($chaveIndice,$meta))||$ocrPend(VisualizadorIndice::ocrEstado($chave2,$meta2))]+$d);
    }
    // Entrega 6 (05/12/2026): palavras lidas por OCR numa página escaneada (posição para o destaque da busca)
    if($action==='ocr_pagina'){if($meta===null)$json(['ok'=>true,'palavras'=>[]]);$json(['ok'=>true,'palavras'=>VisualizadorIndice::ocrPalavras($chaveIndice,(int)($_GET['pagina']??0))]);}
    if($action==='buscar'){
        if($meta===null)$json(['ok'=>true,'pronto'=>false]);
        try{$json(['pronto'=>true]+VisualizadorIndice::buscar($chaveIndice,(string)($_GET['q']??''),(int)($_GET['inicio']??0),(int)($_GET['limite']??50)));}
        catch(Throwable $e){error_log('visualizador buscar: '.$e->getMessage());$json(['ok'=>false,'pronto'=>false,'message'=>IdiomaService::t('api.visualizador.busca_erro', ['pt' => 'Não foi possível buscar no documento agora.', 'en' => 'Could not search the document right now.', 'es' => 'No fue posible buscar en el documento ahora.'])],500);}
    }
    if($meta!==null){VisualizadorIndice::ocrPedir($chaveIndice,$pdf,$meta);$json(['ok'=>true,'pronto'=>true,'paginas'=>(int)$meta['paginas'],'tamanhos'=>$meta['tamanhos']??[],'sem_texto'=>(int)($meta['sem_texto']??0),'miniaturas'=>!empty($meta['miniaturas']),'ocr'=>VisualizadorIndice::ocrEstado($chaveIndice,$meta)]);}
    try{
        $universal=GreenPortalDatabase::connect($env,(string)($env['GUNIVERSAL_DB_DATABASE']??'guniversal_dbp'),'GUNIVERSAL');
        $pedido=GreenPortalDatabase::call($universal,'CALL sp_visualizador_preparo_pedir(?,?,?,?,?)',[$chaveIndice,realpath($pdf)?:$pdf,(string)($_SESSION['tenant']['banco_dados']??''),(int)($_SESSION['usuario']['codusuario']??0),1])[0]??[];
    }catch(Throwable $e){error_log('visualizador preparo: '.$e->getMessage());$json(['ok'=>true,'pronto'=>false,'status'=>'INDISPONIVEL']);}
    if(($pedido['status']??'')==='CONCLUIDO'&&($meta=VisualizadorIndice::meta($chaveIndice))!==null){VisualizadorIndice::ocrPedir($chaveIndice,$pdf,$meta);$json(['ok'=>true,'pronto'=>true,'paginas'=>(int)$meta['paginas'],'tamanhos'=>$meta['tamanhos']??[],'sem_texto'=>(int)($meta['sem_texto']??0),'miniaturas'=>!empty($meta['miniaturas']),'ocr'=>VisualizadorIndice::ocrEstado($chaveIndice,$meta)]);}
    $json(['ok'=>true,'pronto'=>false,'status'=>(string)($pedido['status']??'PENDENTE'),'erro'=>($pedido['status']??'')==='ERRO'?(string)($pedido['erro']??''):null,'na_frente'=>(int)($pedido['na_frente']??0),'espera'=>(int)($pedido['espera_segundos']??0),'progresso'=>VisualizadorIndice::progresso($chaveIndice)]);
}
// Migração 442: "Baixar" do arquivo com a cópia controlada ligada. Sem &original=1 (ou sem direito ao original), PDF, fotos e
// Office/desenho convertidos saem como cópia controlada; os demais formatos só com direito ao original.
if($action==='download'){
    $nomeDl=basename((string)($_GET['arquivo']??''));
    $querOriginal=!empty($_GET['original'])&&$originalLivre($nomeDl);
    if($copiaLigada()&&!$querOriginal){
        if(VisualizadorCopia::temCopia($nomeDl)){$action='copia';$_GET['modo']='BAIXAR';unset($_GET['marcacoes']);}
        elseif(!$originalLivre($nomeDl))$json(['ok'=>false,'message'=>IdiomaService::t('api.visualizador.original_restrito',['pt'=>'Este formato não tem cópia controlada e o download do original é restrito a perfis autorizados. Consulte o arquivo na tela.','en'=>'This format has no controlled copy and downloading the original is restricted to authorized profiles. View the file on screen.','es'=>'Este formato no tiene copia controlada y la descarga del original está restringida a perfiles autorizados. Consulte el archivo en pantalla.'])],403);
    }
}
// Visualizador único, entrega 4 (migração 441): cópia controlada para baixar ou imprimir — o PDF (ou a prévia em PDF) com as
// marcas d'água das cópias, os carimbos aplicados, as marcações e o resumo dos comentários (se pedido), o rodapé de controle e
// o QR de verificação. Exige "Baixar/imprimir arquivos" (ou ser quem enviou o arquivo). Fica registrada em doc_copias.
if($action==='copia'){
    require_once dirname(__DIR__,2).'/classes/VisualizadorCopia.php';
    $nomeArquivo=basename((string)($_GET['arquivo']??''));
    if($ehDono($nomeArquivo))$podeBaixar=true;
    if(!$podeBaixar)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_baixar', ['pt' => 'Seu perfil não tem permissão para baixar ou imprimir arquivos.', 'en' => 'Your profile is not allowed to download or print files.', 'es' => 'Su perfil no tiene permiso para descargar o imprimir archivos.'])],403);
    $file=$storage->resolve($cfg['folder'],$folderId,$nomeArquivo);
    if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
    require_once dirname(__DIR__,2).'/classes/FilaServico.php';
    // Pedido já feito (?job=): situação (&estado=1) ou entrega da cópia pronta — registrada em doc_copias e auditada na entrega
    if(($jobId=(string)($_GET['job']??''))!==''){
        $pj=FilaServico::estado($jobId,'copia');
        if($pj===null||(string)($pj['extra']['registro']['arquivo']??'')!==$nomeArquivo)$json(['ok'=>false,'message'=>IdiomaService::t('comum.fila.nao_encontrado',['pt'=>'Pedido não encontrado (pode ter expirado). Gere de novo.','en'=>'Request not found (it may have expired). Generate it again.','es'=>'Pedido no encontrado (puede haber expirado). Genérelo de nuevo.'])],404);
        if(!empty($_GET['estado']))$json(['ok'=>true,'status'=>$pj['status'],'pronto'=>$pj['pronto'],'na_frente'=>(int)($pj['na_frente']??0),'erro'=>$pj['status']==='ERRO'?IdiomaService::t('api.visualizador.copia.erro',['pt'=>'Não foi possível gerar a cópia controlada agora. Tente de novo em instantes.','en'=>'Could not create the controlled copy right now. Try again shortly.','es'=>'No fue posible generar la copia controlada ahora. Inténtelo de nuevo en unos instantes.']):null]);
        if(!$pj['pronto'])$json(['ok'=>false,'message'=>'A cópia ainda não está pronta.'],409);
        $reg=(array)$pj['extra']['registro'];$res=(array)($pj['resultado']??[]);
        if(FilaServico::marcarEntregue($jobId,'copia')){
            try{VisualizadorCopia::registrar($tenant,$reg,$res);}catch(Throwable $e){error_log('copia registrar: '.$e->getMessage());}
            $audit(($pj['extra']['modo']??'')==='IMPRIMIR'?'IMPRIMIR_COPIA':'BAIXAR_COPIA',['arquivo'=>basename($file),'codigo'=>$reg['codigo']??'','paginas'=>(int)($res['paginas']??0),'marcacoes'=>!empty($pj['extra']['marcacoes']),'servico'=>true]);
        }
        $arqCopia=(string)$pj['saida'];$spec=(string)($pj['extra']['spec']??'');register_shutdown_function(static function()use($arqCopia,$spec){@unlink($arqCopia);if($spec!=='')@unlink($spec);}); // a cópia não fica guardada no servidor
        header('X-Copia-Codigo: '.($reg['codigo']??''));
        header('Access-Control-Expose-Headers: X-Copia-Codigo');
        VisualizadorPrevia::enviar($arqCopia,'application/pdf',($pj['extra']['modo']??'')==='IMPRIMIR'?'inline':'attachment',(string)($pj['extra']['nome']??'copia.pdf'));
    }
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    $pdf=VisualizadorCopia::pdfDe($file); // PDF, foto embrulhada em PDF (migração 442) ou prévia em PDF
    if($pdf===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.visualizador.copia_sem_pdf', ['pt' => 'A cópia controlada é feita sobre o PDF do documento, que ainda não está pronto.', 'en' => 'The controlled copy is made from the document PDF, which is not ready yet.', 'es' => 'La copia controlada se hace sobre el PDF del documento, que aún no está listo.'])],409);
    $modo=strtoupper((string)($_GET['modo']??'BAIXAR'))==='IMPRIMIR'?'IMPRIMIR':'BAIXAR';
    $u=$sessaoCopia['usuario']; $tn=$sessaoCopia['tenant'];
    $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))==='https';
    $raiz=rtrim(str_replace('\\','/',dirname((string)($_SERVER['SCRIPT_NAME']??''),3)),'/');
    $ctx=['usuario'=>(string)($u['nome']??$u['userid']??''),'codusuario'=>(int)($u['codusuario']??0),'login'=>(string)($u['login']??$u['userid']??''),'perfil'=>(string)($u['codigo_perfil']??''),
        'empresa'=>(string)($tn['nome']??$tn['empresa_nome']??''),'idioma'=>IdiomaService::idioma(),'ip'=>(string)($_SERVER['REMOTE_ADDR']??''),
        'base_url'=>($https?'https':'http').'://'.(string)($_SERVER['HTTP_HOST']??'localhost').$raiz];
    $tx=static fn(string $k,string $pt,string $en,string $es):string=>IdiomaService::t('api.visualizador.copia.'.$k,['pt'=>$pt,'en'=>$en,'es'=>$es]);
    $textos=['rodape'=>$tx('rodape','Cópia controlada emitida por {usuario} em {data} · código {codigo} · confira pelo QR ou em Verificar cópia','Controlled copy issued by {usuario} on {data} · code {codigo} · check it with the QR or in Verify copy','Copia controlada emitida por {usuario} el {data} · código {codigo} · verifíquela con el QR o en Verificar copia'),
        'resumo_titulo'=>$tx('resumo_titulo','Comentários do documento','Document comments','Comentarios del documento'),'resumo_vazio'=>$tx('resumo_vazio','Nenhum comentário.','No comments.','Ningún comentario.'),'comentarios'=>$tx('comentarios','comentário(s)','comment(s)','comentario(s)'),
        'pagina'=>$tx('pagina','Página','Page','Página'),'responsavel'=>$tx('responsavel','Responsável','Assignee','Responsable'),'prazo'=>$tx('prazo','prazo','due','plazo'),
        'sit_ABERTO'=>$tx('sit_aberto','Aberto','Open','Abierto'),'sit_RESOLVIDO'=>$tx('sit_resolvido','Resolvido','Resolved','Resuelto'),
        'campo_USUARIO'=>$tx('campo_usuario','Por','By','Por'),'campo_LOGIN'=>'Login','campo_PERFIL'=>$tx('campo_perfil','Perfil','Profile','Perfil'),'campo_DATA'=>$tx('campo_data','Data','Date','Fecha'),
        'campo_HORA'=>$tx('campo_hora','Hora','Time','Hora'),'campo_EMPRESA'=>$tx('campo_empresa','Empresa','Company','Empresa'),'campo_UNIDADE'=>$tx('campo_unidade','Unidade','Unit','Unidad'),
        'campo_DOCUMENTO'=>$tx('campo_documento','Documento','Document','Documento'),'campo_PAGINA'=>$tx('campo_pagina','Página','Page','Página')];
    // 05/12/2026: a cópia é gerada pelo serviço da trilha 1 (FilaServico, tipo "copia"); aqui só se prepara e acompanha.
    try{$prep=VisualizadorCopia::preparar($tenant,$pdf,$type,$id,$nomeArquivo,$modo,!empty($_GET['marcacoes']),$ctx,$textos,$file);}
    catch(Throwable $e){error_log('copia: '.$e->getMessage());$json(['ok'=>false,'message'=>$tx('erro','Não foi possível gerar a cópia controlada agora. Tente de novo em instantes.','Could not create the controlled copy right now. Try again shortly.','No fue posible generar la copia controlada ahora. Inténtelo de nuevo en unos instantes.')],500);}
    $jobId=FilaServico::pedir('copia',[$pdf,$prep['saida'],$prep['spec']],$prep['saida'],null,['registro'=>$prep['registro'],'nome'=>$prep['nome'],'modo'=>$modo,'marcacoes'=>!empty($_GET['marcacoes']),'spec'=>$prep['spec']]);
    $qj=$_GET;$qj['action']='copia';$qj['modo']=$modo;$qj['job']=$jobId;unset($qj['estado']);
    $aqui=rtrim(str_replace('\\','/',dirname((string)($_SERVER['SCRIPT_NAME']??''))),'/').'/gestao_arquivos.php?';
    FilaServico::responderFila($jobId,$aqui.http_build_query($qj+['estado'=>1]),$aqui.http_build_query($qj),$prep['nome']);
}
// Visualizar / baixar um arquivo. Sem "Baixar/imprimir arquivos": abrir o arquivo direto no navegador (aba, iframe) leva ao
// visualizador do sistema, sem Salvar nem Imprimir; o conteúdo só é entregue ao visualizador (PDF.js) e às imagens da tela;
// formatos sem visualização e o download ficam bloqueados.
if($action==='visualizar'||$action==='download'){
    $nomeArquivo=basename((string)($_GET['arquivo']??''));
    if($ehDono($nomeArquivo))$podeBaixar=true;
    $file=$storage->resolve($cfg['folder'],$folderId,$nomeArquivo);
    if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    $visual=VisualizadorPrevia::exibivelDireto($ext); // PDF, imagem, texto, áudio e vídeo: entregues ao visualizador do sistema
    $destino=strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST']??''));
    $navegacao=in_array($destino,['document','iframe','frame','embed','object'],true);
    if((!$podeBaixar||!$originalLivre($nomeArquivo))&&$navegacao&&$action==='visualizar'){$q=$_GET;unset($q['action']);$q['action']='visualizar';header('Location: ../visualizador_arquivo.php?u='.rawurlencode('api/gestao_arquivos.php?'.http_build_query($q)),true,302);exit;}
    if(!$podeBaixar&&($navegacao||$action==='download')){
        if($navegacao){$q=$_GET;unset($q['action']);$q['action']='visualizar';header('Location: ../visualizador_arquivo.php?u='.rawurlencode('api/gestao_arquivos.php?'.http_build_query($q)),true,302);exit;}
        $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_baixar', ['pt' => 'Seu perfil não tem permissão para baixar ou imprimir arquivos.', 'en' => 'Your profile is not allowed to download or print files.', 'es' => 'Su perfil no tiene permiso para descargar o imprimir archivos.'])],403);
    }
    if((!$podeBaixar||!$originalLivre($nomeArquivo))&&!$visual)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_visualizacao', ['pt' => 'Este formato não tem visualização no sistema e o seu perfil não tem permissão para baixar arquivos.', 'en' => 'This format has no in-app preview and your profile is not allowed to download files.', 'es' => 'Este formato no tiene vista previa en el sistema y su perfil no tiene permiso para descargar archivos.'])],403);
    if(!$faixaSeguinte||$action==='download')$audit($action==='download'?'DOWNLOAD':'VISUALIZAR',['arquivo'=>basename($file),'pasta_codlicenca'=>$folderId]);
    // Range (áudio/vídeo); HTML/SVG/XML aberto direto não executa nada na origem do portal (CSP sandbox)
    VisualizadorPrevia::enviar($file,$action==='download'?(mime_content_type($file)?:'application/octet-stream'):VisualizadorPrevia::mime($ext,$file),$action==='download'?'attachment':'inline',basename($file),$action!=='download'&&VisualizadorPrevia::conteudoAtivo($ext));
}
// Migração 448 (política de documentos, etapa 3): licença nova/renovada e arquivo de treinamento pedem assinatura/ciência
$politicaPedido=static function(string $metodo,int $valor,string $arquivo,string $caminho)use($tenant):?string{if(!is_file(dirname(__DIR__,2).'/classes/DocumentoPolitica.php'))return null;try{require_once dirname(__DIR__,2).'/classes/DocumentoPolitica.php';$https=!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off';$raizP=rtrim(str_replace('\\','/',dirname((string)($_SERVER['SCRIPT_NAME']??'/principal/api/x.php'),3)),'/');$r=DocumentoPolitica::$metodo($tenant,(string)($_SESSION['tenant']['banco_dados']??''),$valor,['uid'=>(int)($_SESSION['usuario']['codusuario']??0),'nome'=>(string)($_SESSION['usuario']['nome']??''),'arquivo'=>$arquivo,'caminho'=>$caminho,'ip'=>(string)($_SERVER['REMOTE_ADDR']??''),'base_url'=>($https?'https':'http').'://'.(string)($_SERVER['HTTP_HOST']??'localhost').$raizP,'rotulos'=>['USUARIO'=>'Por','DATA'=>'Data','HORA'=>'Hora','DOCUMENTO'=>'Documento']]);if(isset($r['envelope']))return strtr(IdiomaService::t('api.arquivos.politica_pedido',['pt'=>' Pedido de assinatura {c} criado pela política de documentos (aparece em Minhas pendências de quem assina).','en'=>' Signature request {c} created by the document policy (shows in the signers\' My pending items).','es'=>' Pedido de firma {c} creado por la política de documentos (aparece en Mis pendientes de quien firma).']),['{c}'=>(string)$r['envelope']['codigo']]);return null;}catch(Throwable $e){error_log('politica '.$metodo.': '.$e->getMessage());return null;}};
if($action==='upload'){$upload=$_FILES['arquivo']??null;if(!is_array($upload)||($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.selecione', ['pt' => 'Selecione um arquivo válido.', 'en' => 'Select a valid file.', 'es' => 'Seleccione un archivo válido.'])],400);if((int)$upload['size']>50*1024*1024)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.limite', ['pt' => 'O arquivo excede o limite de 50 MB.', 'en' => 'The file exceeds the 50 MB limit.', 'es' => 'El archivo supera el límite de 50 MB.'])],400);try{if($type==='licencas'){$mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$upload['tmp_name'])?:'';$allowed=['application/pdf','image/jpeg','image/png','image/tiff','image/bmp','image/x-ms-bmp','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'];$extension=strtolower(pathinfo((string)$upload['name'],PATHINFO_EXTENSION));if(!in_array($mime,$allowed,true)||!in_array($extension,['pdf','jpg','jpeg','png','tif','tiff','bmp','doc','docx'],true))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.formatos_licenca', ['pt' => 'Para licenças, envie PDF, imagem JPG/PNG/TIFF/BMP ou Word DOC/DOCX.', 'en' => 'For licenses, upload a PDF, a JPG/PNG/TIFF/BMP image or a Word DOC/DOCX file.', 'es' => 'Para licencias, envíe PDF, imagen JPG/PNG/TIFF/BMP o Word DOC/DOCX.'])],422);$version=(new LicenseVersionService($tenant,$env,$_SESSION))->createFromUpload($id,$upload,(int)$_SESSION['usuario']['codusuario']);$audit('NOVA_VERSAO',['arquivo'=>$version['arquivo'],'versao'=>$version['versao'],'codlicenca'=>$version['codlicenca']]);$caminhoLic=$storage->resolve('licencas',(int)$version['codlicenca_base'],(string)$version['arquivo']);$politicaMsg=$caminhoLic!==null?$politicaPedido('licencaNova',(int)$version['codlicenca'],(string)$version['arquivo'],$caminhoLic):null;$respond($storage->list($cfg['folder'],$folderId,$base),['version'=>$version,'politica_msg'=>$politicaMsg]);}else{$stored=$storage->store($cfg['folder'],$id,$upload,strtoupper($type),(int)$_SESSION['usuario']['codusuario']);$audit('UPLOAD',['arquivo'=>$stored['name'],'hash'=>$stored['hash']]);$politicaMsg=null;if($type==='treinamentos'){$caminhoTr=$storage->resolve($cfg['folder'],$id,(string)$stored['name']);if($caminhoTr!==null)$politicaMsg=$politicaPedido('treinamentoArquivo',(int)$id,(string)$stored['name'],$caminhoTr);}$donos=GedPermissaoTipo::arquivosDoUsuario($tenant,$type,$id);
// 25/11/2026: versão do documento do Controle é do sistema (00 na criação). Arquivo enviado como NOVA VERSÃO sobe o número
// (00→01→02…; mantém os dígitos e o prefixo de uma versão antiga, ex.: "Rev. 3" → "Rev. 4"; sem número → 01).
$versaoDocumento=null;
if($type==='controles'&&(string)($_POST['nova_versao']??'')==='1'){
    $qv=$tenant->prepare('CALL sp_crud_select(:tabela,:filtros,NULL,1,0)');$qv->execute(['tabela'=>'documentos','filtros'=>json_encode(['CODDOCUMENTO'=>(int)$id])]);$docAtual=$qv->fetch(PDO::FETCH_ASSOC)?:[];$qv->closeCursor();
    $atualVersao=trim((string)($docAtual['VERSAO']??$docAtual['versao']??''));
    if(preg_match('/^(.*?)(\d+)\s*$/',$atualVersao,$mv))$versaoDocumento=$mv[1].str_pad((string)((int)$mv[2]+1),max(2,strlen($mv[2])),'0',STR_PAD_LEFT);else $versaoDocumento='01';
    // Migração 447 (política de documentos, gatilho 1): com a regra do tipo de controle ligada, a nova versão só vale depois de
    // assinada — cria o pedido de assinatura agora; a versão e a distribuição ficam para quando o pedido for concluído
    $aprovacao=null;
    if(is_file(dirname(__DIR__,2).'/classes/DocumentoPolitica.php')){try{require_once dirname(__DIR__,2).'/classes/DocumentoPolitica.php';
        $https=!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off';$raizPortal=rtrim(str_replace('\\','/',dirname((string)($_SERVER['SCRIPT_NAME']??'/principal/api/x.php'),3)),'/');
        $caminhoNovo=$storage->resolve($cfg['folder'],$id,(string)$stored['name']);
        if($caminhoNovo!==null)$aprovacao=DocumentoPolitica::novaVersao($tenant,(string)($_SESSION['tenant']['banco_dados']??''),(int)$id,['uid'=>(int)($_SESSION['usuario']['codusuario']??0),'nome'=>(string)($_SESSION['usuario']['nome']??''),
            'arquivo'=>(string)$stored['name'],'caminho'=>$caminhoNovo,'versao_anterior'=>$atualVersao,'versao_nova'=>$versaoDocumento,
            'antes'=>array_values(array_filter(array_map(static fn($f)=>(string)($f['name']??''),$storage->list($cfg['folder'],$id,$base)),static fn($n)=>$n!==(string)$stored['name'])),
            'link'=>'/principal/gestao_arquivos.php?'.http_build_query(['tipo'=>'controles','chave'=>'CODDOCUMENTO','valor'=>(int)$id]),'ip'=>(string)($_SERVER['REMOTE_ADDR']??''),
            'base_url'=>($https?'https':'http').'://'.(string)($_SERVER['HTTP_HOST']??'localhost').$raizPortal,
            'rotulos'=>['USUARIO'=>'Por','LOGIN'=>'Login','PERFIL'=>'Perfil','DATA'=>'Data','HORA'=>'Hora','EMPRESA'=>'Empresa','UNIDADE'=>'Unidade','DOCUMENTO'=>'Documento','PAGINA'=>'Página']]);
    }catch(Throwable $e){error_log('politica nova versao: '.$e->getMessage());$aprovacao=['erro'=>'falha','mensagem'=>$e->getMessage()];}}
    if(isset($aprovacao['envelope'])){
        $audit('NOVA_VERSAO_EM_APROVACAO',['arquivo'=>$stored['name'],'versao_anterior'=>$atualVersao,'versao'=>$versaoDocumento,'pedido'=>$aprovacao['envelope']['codigo']??null]);
        $respond($storage->list($cfg['folder'],$id,$base),['versao_documento'=>$atualVersao,'aprovacao'=>['codigo'=>$aprovacao['envelope']['codigo']??'','versao'=>$versaoDocumento,'faltando'=>$aprovacao['faltando']??[],
            'mensagem'=>strtr(IdiomaService::t('api.arquivos.em_aprovacao',['pt'=>'A versão {v} foi enviada para aprovação (pedido de assinatura {c}). Até ser assinada, a versão atual continua vigente.','en'=>'Version {v} was sent for approval (signature request {c}). Until it is signed, the current version stays in force.','es'=>'La versión {v} fue enviada para aprobación (pedido de firma {c}). Hasta que se firme, la versión actual sigue vigente.']),['{v}'=>$versaoDocumento,'{c}'=>$aprovacao['envelope']['codigo']??''])],
            'obsoletos'=>(object)$obsoletos,'em_aprovacao'=>(object)DocumentoPolitica::emAprovacao($tenant,(int)$id)]);
    }
    $uv=$tenant->prepare('CALL sp_crud_update(:tabela,:chave,:dados)');$uv->execute(['tabela'=>'documentos','chave'=>json_encode(['CODDOCUMENTO'=>(int)$id]),'dados'=>json_encode(['VERSAO'=>$versaoDocumento],JSON_UNESCAPED_UNICODE)]);$uv->closeCursor();
    $audit('NOVA_VERSAO',['arquivo'=>$stored['name'],'versao_anterior'=>$atualVersao,'versao'=>$versaoDocumento]);
    // Revisão G item 88: distribui a nova versão (obsoletos, aviso a quem responde pelo documento, pedido de treinamento)
    if(class_exists('ControleVersaoDistribuicao')){try{$antes=array_map(static fn($f)=>(string)($f['name']??''),$storage->list($cfg['folder'],$id,$base));$distribuicao=ControleVersaoDistribuicao::distribuir($tenant,(int)$id,$atualVersao,$versaoDocumento,(string)$stored['name'],$antes,(int)($_SESSION['usuario']['codusuario']??0),'/principal/gestao_arquivos.php?'.http_build_query(['tipo'=>'controles','chave'=>'CODDOCUMENTO','valor'=>(int)$id]));$audit('DISTRIBUIR_VERSAO',$distribuicao+['versao'=>$versaoDocumento]);$obsoletos=ControleVersaoDistribuicao::obsoletos($tenant,(int)$id);}catch(Throwable $e){error_log('distribuir versao: '.$e->getMessage());}}
}
$respond($storage->list($cfg['folder'],$id,$base),($versaoDocumento!==null?['versao_documento'=>$versaoDocumento,'distribuicao'=>$distribuicao??null]:[])+['obsoletos'=>(object)$obsoletos,'politica_msg'=>$politicaMsg??null]);}}catch(Throwable $e){$json(['ok'=>false,'message'=>$e->getMessage()],500);}}
if($action==='delete'){$name=basename((string)($_POST['arquivo']??''));if(empty($permission['pode_excluir'])&&!$ehDono($name))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_excluir', ['pt' => 'Sem permissão para excluir arquivos.', 'en' => 'Not allowed to delete files.', 'es' => 'Sin permiso para eliminar archivos.'])],403);$file=$storage->resolve($cfg['folder'],$folderId,$name);if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);if(!@unlink($file))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.erro_excluir', ['pt' => 'Não foi possível excluir o arquivo.', 'en' => 'Could not delete the file.', 'es' => 'No fue posible eliminar el archivo.'])],500);$audit('DELETE',['arquivo'=>$name]);if(in_array($type,['fornecedorcriterios','funcionariocriterios'],true))try{$qd=$tenant->prepare('CALL sp_doc_adult_arquivo_excluido(?,?,?)');$qd->execute([$type==='fornecedorcriterios'?'FORNECEDOR':'FUNCIONARIO',$id,$name]);$qd->closeCursor();}catch(Throwable $e){/* sem a migração 349 */}$respond($storage->list($cfg['folder'],$folderId,$base));}
$json(['ok'=>false,'message'=>IdiomaService::t('comum.erro.acao_invalida', ['pt' => IdiomaService::t('comum.erro.acao_invalida', ['pt' => 'Ação inválida.', 'en' => 'Invalid action.', 'es' => 'Acción inválida.']), 'en' => 'Invalid action.', 'es' => 'Acción inválida.'])],400);
