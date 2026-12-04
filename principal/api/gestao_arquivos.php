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
$types = ['controles'=>['table'=>'documentos','field'=>'CODDOCUMENTO','folder'=>'documentos'],'documentos'=>['table'=>'documentos','field'=>'CODDOCUMENTO','folder'=>'documentos'],'licencas'=>['table'=>'li_licencas','field'=>'CODLICENCA','folder'=>'licencas'],'treinamentos'=>['table'=>'ml_treinamentos','field'=>'CODTREINAMENTO','folder'=>'treinamentos'],'infraestrutura'=>['table'=>'ml_infraestrutura','field'=>'CODINFRAESTRUTURA','folder'=>'infraestrutura'],'planodeacao'=>['table'=>'li_planodeacao','field'=>'CODPLANOACAO','folder'=>'li_planodeacao'],'infraestruturamanutencoes'=>['table'=>'ml_infraestrutura_manutencoes','field'=>'CODMANUTENCAO','folder'=>'ml_infraestrutura_manutencoes'],'treinamentoparticipantes'=>['table'=>'ml_treinamentos_participantes','field'=>'CODPARTICIPANTE','folder'=>'ml_treinamentos_participantes'],'licencataxas'=>['table'=>'li_taxas','field'=>'CODTAXA','folder'=>'li_taxas'],'medicao'=>['table'=>'mm_monitoramento','field'=>'CODMONITORAMENTO','folder'=>'mm_monitoramento'],'homativo'=>['table'=>'hom_ativo_doc','field'=>'CODATIVODOC','folder'=>'hom_ativo_doc'],'auditoria'=>['table'=>'auditoria_planejamento','field'=>'CODAUDITORIA','folder'=>'auditoria'],'funcionarios'=>['table'=>'fo_funcionarios','field'=>'CODFUNCIONARIO','folder'=>'fo_funcionarios'],'fornecedorcriterios'=>['table'=>'fo_fornecedorxcriterios','field'=>'CODFORNECEDORXCRITERIOS','folder'=>'fo_fornecedorxcriterios'],'funcionariocriterios'=>['table'=>'fo_funcionarioxtiposxcriterios','field'=>'CODIGO','folder'=>'fo_funcionarioxtiposxcriterios'],'funcionariotreinamentos'=>['table'=>'fo_funcionarioxtiposxtreinamentos','field'=>'CODIGO','folder'=>'fo_funcionarioxtiposxtreinamentos'],'fornecedorcertificados'=>['table'=>'fo_certificados','field'=>'CODCERTIFICADO','folder'=>'fo_certificados'],'fornecedorquimicos'=>['table'=>'fo_produtoquimico','field'=>'CODPRODUTO','folder'=>'fo_produtoquimico'],'fornecedorequipamentos'=>['table'=>'fo_equipamentos','field'=>'CODEQUIPAMENTO','folder'=>'fo_equipamentos'],'fornecedorplanos'=>['table'=>'fo_planodeacao','field'=>'CODPLANOACAO','folder'=>'fo_planodeacao'],'fornecedorauditoria'=>['table'=>'fo_fornecedoresxtipofornecedores','field'=>'CODFORNECEDORXTIPOFORNECEDORES','folder'=>'fo_fornecedorxauditoria'],'ncocorrencia'=>['table'=>'vw_nc_ocorrencia','field'=>'CODOCORRENCIA','folder'=>'nc_indicacao_ocorrencia'],'ncanalise'=>['table'=>'vw_nc_ocorrencia','field'=>'CODOCORRENCIA','folder'=>'nc_analise_ocorrencia'],'ncplano'=>['table'=>'vw_nc_planodeacao','field'=>'CODPLANOACAO','folder'=>'nc_planodeacao']];
$type = strtolower(trim((string)($_POST['tipo'] ?? $_GET['tipo'] ?? ''))); $cfg = $types[$type] ?? null; if (!$cfg) $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.tipo_invalido', ['pt' => IdiomaService::t('api.arquivos.tipo_invalido', ['pt' => 'Tipo de arquivo inválido.', 'en' => 'Invalid file type.', 'es' => 'Tipo de archivo inválido.']), 'en' => 'Invalid file type.', 'es' => 'Tipo de archivo inválido.'])],400);
$id = max(0,(int)($_POST['valor'] ?? $_GET['valor'] ?? 0)); if ($id < 1) $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.chave_invalida', ['pt' => 'Chave do registro inválida.', 'en' => 'Invalid record key.', 'es' => 'Clave del registro inválida.'])],400);
$env=GreenPortalDatabase::env(); $tenant=TenantContext::connect($env,$_SESSION); if(!UsuarioSessao::atualizar($tenant,$_SESSION))$json(['ok'=>false,'message'=>IdiomaService::t('comum.erro.sessao', ['pt' => 'Sua sessão expirou. Entre novamente no portal.', 'en' => 'Your session has expired. Please sign in again.', 'es' => 'Su sesión expiró. Vuelva a entrar al portal.'])],401);
require_once dirname(__DIR__, 2) . '/classes/GedPermissaoTipo.php'; $permission=GedPermissaoTipo::obter($type); if(!$permission['pode_visualizar'])$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_ver', ['pt' => 'Sem permissão para visualizar arquivos.', 'en' => 'Not allowed to view files.', 'es' => 'Sin permiso para ver archivos.'])],403);
$csrf=(string)($_SESSION['gestao_arquivos_csrf']??''); if($csrf===''){$csrf=bin2hex(random_bytes(32));$_SESSION['gestao_arquivos_csrf']=$csrf;}
$action=strtolower(trim((string)($_POST['action']??$_GET['action']??'list'))); if(in_array($action,['upload','delete'],true)&&!hash_equals($csrf,(string)($_POST['csrf']??'')))$json(['ok'=>false,'message'=>IdiomaService::t('api.token_invalido', ['pt' => 'Token de segurança inválido. Recarregue a página e tente novamente.', 'en' => 'Invalid security token. Reload the page and try again.', 'es' => 'Token de seguridad inválido. Recargue la página e inténtelo nuevamente.'])],419);
// Migração 438 (visualizador único): leituras liberam a sessão já aqui, para as faixas do PDF (Range), as miniaturas e a busca
// correrem em paralelo sem travar as outras telas do mesmo usuário (o PHP trava a sessão até o fim do pedido).
if(in_array($action,['visualizar','download','previa','previa_estado','indice_estado','buscar','miniatura'],true))session_write_close();
// Pedido de uma faixa do arquivo que não é o começo (PDF.js lendo por partes, player de vídeo): não repete a auditoria.
$faixaSeguinte=(bool)preg_match('/^bytes=(\d+)-/',(string)($_SERVER['HTTP_RANGE']??''),$mFaixa)&&(int)$mFaixa[1]>0;
if($action==='upload'&&!$permission['pode_incluir'])$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_enviar', ['pt' => 'Sem permissão para enviar arquivos.', 'en' => 'Not allowed to upload files.', 'es' => 'Sin permiso para enviar archivos.'])],403);
$key=strtoupper(trim((string)($_POST['chave']??$_GET['chave']??''))); if($key!==''&&$key!==strtoupper($cfg['field']))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.chave_incompativel', ['pt' => 'Chave incompatível com o tipo de arquivo.', 'en' => 'Key does not match the file type.', 'es' => 'Clave incompatible con el tipo de archivo.'])],400);
$call=static fn(string $sql,array $params=[]):array=>GreenPortalDatabase::call($tenant,$sql,$params); $rows=$call('CALL sp_crud_select(:tabela,:filtros,NULL,1,0)',['tabela'=>$cfg['table'],'filtros'=>json_encode([$cfg['field']=>$id])]); if(!$rows)$json(['ok'=>false,'message'=>IdiomaService::t('api.registro_nao_localizado', ['pt' => IdiomaService::t('api.registro_nao_localizado', ['pt' => 'Registro não localizado.', 'en' => 'Record not found.', 'es' => 'Registro no encontrado.']), 'en' => 'Record not found.', 'es' => 'Registro no encontrado.'])],404);
if(!GedPermissaoTipo::registroPermitido($tenant,$type,$id))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.unidade_usuario', ['pt' => 'Registro de uma unidade sem acesso para o seu usuário.', 'en' => 'This record belongs to a unit your user cannot access.', 'es' => 'Registro de una unidad sin acceso para su usuario.'])],403);
// Registro encerrado (ex.: não conformidade finalizada): os arquivos ficam só para consulta, como no legado.
$editavel=GedPermissaoTipo::registroEditavel($tenant,$type,$id);
if(!$editavel){if(in_array($action,['upload','delete'],true))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.somente_consulta', ['pt' => 'Registro encerrado: os arquivos ficam só para consulta.', 'en' => 'Closed record: files are read-only.', 'es' => 'Registro cerrado: los archivos son solo de consulta.'])],403);$permission['pode_incluir']=false;$permission['pode_excluir']=false;}
$unit=max(0,(int)($_POST['CODUNIDADE']??$_GET['CODUNIDADE']??0)); $recordUnit=max(0,(int)($rows[0]['CODUNIDADE']??$rows[0]['codunidade']??0)); if($unit>0&&$recordUnit>0&&$unit!==$recordUnit)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.unidade', ['pt' => 'O registro não pertence à unidade informada.', 'en' => 'The record does not belong to the given unit.', 'es' => 'El registro no pertenece a la unidad informada.'])],403);
$folderId=$id; if($type==='licencas'){$folderId=max(1,(int)($rows[0]['CODLICENCA_BASE']??0)?:$id);$law=max(0,(int)($_POST['CODLEGISLACAO']??$_GET['CODLEGISLACAO']??0));if($law>0){$q=$tenant->prepare('CALL sp_ged_licenca_requisito_contar(:lei,:unidade,:id,:base)');$q->execute(['lei'=>$law,'unidade'=>$unit,'id'=>$id,'base'=>$folderId]);$vinculos=(int)$q->fetchColumn();$q->closeCursor();if($vinculos===0)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.licenca_requisito', ['pt' => 'A licença não está associada ao requisito legal informado.', 'en' => 'The license is not linked to the given legal requirement.', 'es' => 'La licencia no está asociada al requisito legal informado.'])],403);}}
$storage=new GedStorageService($tenant,$env,$_SESSION); $base='api/gestao_arquivos.php?tipo='.rawurlencode($type).'&valor='.$id;
$versionRows=[];if($type==='licencas'){$q=$tenant->prepare('CALL sp_ged_licenca_versoes(:base)');$q->execute(['base'=>$folderId]);$versionRows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();}
// Dono do arquivo (quem enviou): acesso total ao arquivo — ver, baixar/imprimir e excluir —, mesmo sem a permissão no perfil.
$donos=GedPermissaoTipo::arquivosDoUsuario($tenant,$type,$id);
$ehDono=static function(string $nome)use(&$donos):bool{return isset($donos[basename($nome)]);};
// Arquivos: url = visualização (action=visualizar, para o visualizador do sistema); download = só com "Baixar/imprimir arquivos" (migração 266).
$podeBaixar=!empty($permission['pode_baixar_arquivos']);
$respond=static function(array $files,array $extra=[])use($json,$permission,$csrf,$versionRows,$podeBaixar,$ehDono,$editavel):never{$files=array_map(static function(array $f)use($podeBaixar,$ehDono,$permission,$editavel):array{$u=(string)($f['url']??'');$dono=$ehDono((string)($f['name']??''));$f['url']=str_replace('&action=download&','&action=visualizar&',$u);$f['dono']=$dono;$f['download']=($podeBaixar||$dono)?$u:null;$f['pode_excluir']=$editavel&&(!empty($permission['pode_excluir'])||$dono);return $f;},$files);$json(array_merge(['ok'=>true,'files'=>$files,'can_upload'=>(bool)$permission['pode_incluir'],'can_delete'=>(bool)$permission['pode_excluir'],'can_download'=>$podeBaixar,'csrf'=>$csrf,'versions'=>$versionRows],$extra));}; // Histórico das análises de IA do registro (aba "Análises de IA"): do arquivo informado ou de todos, mais recentes primeiro.
if($action==='analises'){$arquivoFiltro=basename((string)($_GET['arquivo']??$_POST['arquivo']??''));try{$qa=$tenant->prepare('CALL sp_ged_analises_ia_listar(?,?,?)');$qa->execute([$type,$id,$arquivoFiltro]);$analises=$qa->fetchAll(PDO::FETCH_ASSOC);$qa->closeCursor();foreach($analises as &$an){$an['dados_ia']=json_decode((string)($an['dados_ia']??''),true);}unset($an);}catch(Throwable $e){$analises=[];}$json(['ok'=>true,'analises'=>$analises]);}
// Situação da última análise de IA de cada arquivo (sinal "já analisado" na Lista de arquivos).
$analisados=[];if($action==='list')try{$qs=$tenant->prepare('CALL sp_ged_analises_ia_situacao(?,?)');$qs->execute([$type,$id]);$situacoesIa=$qs->fetchAll(PDO::FETCH_ASSOC);$qs->closeCursor();foreach($situacoesIa as $l)$analisados[(string)$l['arquivo']]=(string)$l['status'];}catch(Throwable $e){$analisados=[];}
// Revisão G item 88 (migração 421): arquivos de versões anteriores do documento do Controle aparecem como obsoletos
$obsoletos=[];if($type==='controles'&&is_file(dirname(__DIR__,2).'/classes/ControleVersaoDistribuicao.php')){require_once dirname(__DIR__,2).'/classes/ControleVersaoDistribuicao.php';$obsoletos=ControleVersaoDistribuicao::obsoletos($tenant,(int)$id);}
if($action==='list')$respond($storage->list($cfg['folder'],$folderId,$base),['analisados'=>$analisados,'obsoletos'=>(object)$obsoletos]);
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
    if($alvo===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_previa', ['pt' => 'Este formato não tem prévia no sistema.', 'en' => 'This format has no preview.', 'es' => 'Este formato no tiene vista previa.'])],400);
    $chavePrevia=VisualizadorPrevia::chave($file,$alvo); $pronto=VisualizadorPrevia::cachePronto($chavePrevia,$alvo);
    if($action==='previa'){
        if($pronto===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.previa_pendente', ['pt' => 'A prévia ainda não está pronta.', 'en' => 'The preview is not ready yet.', 'es' => 'La vista previa aún no está lista.'])],404);
        $destino=strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST']??''));
        if(!$podeBaixar&&in_array($destino,['document','iframe','frame','embed','object'],true)){$q=$_GET;$q['action']='visualizar';header('Location: ../visualizador_arquivo.php?u='.rawurlencode('api/gestao_arquivos.php?'.http_build_query($q)),true,302);exit;}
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
if($action==='indice_estado'||$action==='buscar'||$action==='miniatura'){
    $nomeArquivo=basename((string)($_GET['arquivo']??''));
    $file=$storage->resolve($cfg['folder'],$folderId,$nomeArquivo);
    if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    $pdf=null;
    if($ext==='pdf')$pdf=$file;
    elseif(VisualizadorPrevia::alvo($ext)==='pdf')$pdf=VisualizadorPrevia::cachePronto(VisualizadorPrevia::chave($file,'pdf'),'pdf');
    else $json(['ok'=>false,'message'=>IdiomaService::t('api.visualizador.sem_indice', ['pt' => 'Este formato não tem busca no servidor.', 'en' => 'This format has no server-side search.', 'es' => 'Este formato no tiene búsqueda en el servidor.'])],400);
    if($pdf===null)$json(['ok'=>true,'pronto'=>false,'status'=>'CONVERSAO']);
    $chaveIndice=VisualizadorIndice::chave($pdf);
    $meta=VisualizadorIndice::meta($chaveIndice);
    if($action==='miniatura'){
        $mini=$meta?VisualizadorIndice::miniatura($chaveIndice,(int)($_GET['pagina']??0)):null;
        if($mini===null){http_response_code(404);exit;}
        VisualizadorPrevia::enviar($mini,'image/jpeg','inline','pagina.jpg');
    }
    if($action==='buscar'){
        if($meta===null)$json(['ok'=>true,'pronto'=>false]);
        try{$json(['pronto'=>true]+VisualizadorIndice::buscar($chaveIndice,(string)($_GET['q']??''),(int)($_GET['inicio']??0),(int)($_GET['limite']??50)));}
        catch(Throwable $e){error_log('visualizador buscar: '.$e->getMessage());$json(['ok'=>false,'pronto'=>false,'message'=>IdiomaService::t('api.visualizador.busca_erro', ['pt' => 'Não foi possível buscar no documento agora.', 'en' => 'Could not search the document right now.', 'es' => 'No fue posible buscar en el documento ahora.'])],500);}
    }
    if($meta!==null)$json(['ok'=>true,'pronto'=>true,'paginas'=>(int)$meta['paginas'],'tamanhos'=>$meta['tamanhos']??[],'sem_texto'=>(int)($meta['sem_texto']??0),'miniaturas'=>!empty($meta['miniaturas'])]);
    try{
        $universal=GreenPortalDatabase::connect($env,(string)($env['GUNIVERSAL_DB_DATABASE']??'guniversal_dbp'),'GUNIVERSAL');
        $pedido=GreenPortalDatabase::call($universal,'CALL sp_visualizador_preparo_pedir(?,?,?,?,?)',[$chaveIndice,realpath($pdf)?:$pdf,(string)($_SESSION['tenant']['banco_dados']??''),(int)($_SESSION['usuario']['codusuario']??0),1])[0]??[];
    }catch(Throwable $e){error_log('visualizador preparo: '.$e->getMessage());$json(['ok'=>true,'pronto'=>false,'status'=>'INDISPONIVEL']);}
    if(($pedido['status']??'')==='CONCLUIDO'&&($meta=VisualizadorIndice::meta($chaveIndice))!==null)$json(['ok'=>true,'pronto'=>true,'paginas'=>(int)$meta['paginas'],'tamanhos'=>$meta['tamanhos']??[],'sem_texto'=>(int)($meta['sem_texto']??0),'miniaturas'=>!empty($meta['miniaturas'])]);
    $json(['ok'=>true,'pronto'=>false,'status'=>(string)($pedido['status']??'PENDENTE'),'erro'=>($pedido['status']??'')==='ERRO'?(string)($pedido['erro']??''):null,'na_frente'=>(int)($pedido['na_frente']??0),'espera'=>(int)($pedido['espera_segundos']??0),'progresso'=>VisualizadorIndice::progresso($chaveIndice)]);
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
    if(!$podeBaixar&&($navegacao||$action==='download')){
        if($navegacao){$q=$_GET;unset($q['action']);$q['action']='visualizar';header('Location: ../visualizador_arquivo.php?u='.rawurlencode('api/gestao_arquivos.php?'.http_build_query($q)),true,302);exit;}
        $json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_baixar', ['pt' => 'Seu perfil não tem permissão para baixar ou imprimir arquivos.', 'en' => 'Your profile is not allowed to download or print files.', 'es' => 'Su perfil no tiene permiso para descargar o imprimir archivos.'])],403);
    }
    if(!$podeBaixar&&!$visual)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_visualizacao', ['pt' => 'Este formato não tem visualização no sistema e o seu perfil não tem permissão para baixar arquivos.', 'en' => 'This format has no in-app preview and your profile is not allowed to download files.', 'es' => 'Este formato no tiene vista previa en el sistema y su perfil no tiene permiso para descargar archivos.'])],403);
    if(!$faixaSeguinte||$action==='download')$audit($action==='download'?'DOWNLOAD':'VISUALIZAR',['arquivo'=>basename($file),'pasta_codlicenca'=>$folderId]);
    // Range (áudio/vídeo); HTML/SVG/XML aberto direto não executa nada na origem do portal (CSP sandbox)
    VisualizadorPrevia::enviar($file,$action==='download'?(mime_content_type($file)?:'application/octet-stream'):VisualizadorPrevia::mime($ext,$file),$action==='download'?'attachment':'inline',basename($file),$action!=='download'&&VisualizadorPrevia::conteudoAtivo($ext));
}
if($action==='upload'){$upload=$_FILES['arquivo']??null;if(!is_array($upload)||($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.selecione', ['pt' => 'Selecione um arquivo válido.', 'en' => 'Select a valid file.', 'es' => 'Seleccione un archivo válido.'])],400);if((int)$upload['size']>50*1024*1024)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.limite', ['pt' => 'O arquivo excede o limite de 50 MB.', 'en' => 'The file exceeds the 50 MB limit.', 'es' => 'El archivo supera el límite de 50 MB.'])],400);try{if($type==='licencas'){$mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$upload['tmp_name'])?:'';$allowed=['application/pdf','image/jpeg','image/png','image/tiff','image/bmp','image/x-ms-bmp','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'];$extension=strtolower(pathinfo((string)$upload['name'],PATHINFO_EXTENSION));if(!in_array($mime,$allowed,true)||!in_array($extension,['pdf','jpg','jpeg','png','tif','tiff','bmp','doc','docx'],true))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.formatos_licenca', ['pt' => 'Para licenças, envie PDF, imagem JPG/PNG/TIFF/BMP ou Word DOC/DOCX.', 'en' => 'For licenses, upload a PDF, a JPG/PNG/TIFF/BMP image or a Word DOC/DOCX file.', 'es' => 'Para licencias, envíe PDF, imagen JPG/PNG/TIFF/BMP o Word DOC/DOCX.'])],422);$version=(new LicenseVersionService($tenant,$env,$_SESSION))->createFromUpload($id,$upload,(int)$_SESSION['usuario']['codusuario']);$audit('NOVA_VERSAO',['arquivo'=>$version['arquivo'],'versao'=>$version['versao'],'codlicenca'=>$version['codlicenca']]);$respond($storage->list($cfg['folder'],$folderId,$base),['version'=>$version]);}else{$stored=$storage->store($cfg['folder'],$id,$upload,strtoupper($type),(int)$_SESSION['usuario']['codusuario']);$audit('UPLOAD',['arquivo'=>$stored['name'],'hash'=>$stored['hash']]);$donos=GedPermissaoTipo::arquivosDoUsuario($tenant,$type,$id);
// 25/11/2026: versão do documento do Controle é do sistema (00 na criação). Arquivo enviado como NOVA VERSÃO sobe o número
// (00→01→02…; mantém os dígitos e o prefixo de uma versão antiga, ex.: "Rev. 3" → "Rev. 4"; sem número → 01).
$versaoDocumento=null;
if($type==='controles'&&(string)($_POST['nova_versao']??'')==='1'){
    $qv=$tenant->prepare('CALL sp_crud_select(:tabela,:filtros,NULL,1,0)');$qv->execute(['tabela'=>'documentos','filtros'=>json_encode(['CODDOCUMENTO'=>(int)$id])]);$docAtual=$qv->fetch(PDO::FETCH_ASSOC)?:[];$qv->closeCursor();
    $atualVersao=trim((string)($docAtual['VERSAO']??$docAtual['versao']??''));
    if(preg_match('/^(.*?)(\d+)\s*$/',$atualVersao,$mv))$versaoDocumento=$mv[1].str_pad((string)((int)$mv[2]+1),max(2,strlen($mv[2])),'0',STR_PAD_LEFT);else $versaoDocumento='01';
    $uv=$tenant->prepare('CALL sp_crud_update(:tabela,:chave,:dados)');$uv->execute(['tabela'=>'documentos','chave'=>json_encode(['CODDOCUMENTO'=>(int)$id]),'dados'=>json_encode(['VERSAO'=>$versaoDocumento],JSON_UNESCAPED_UNICODE)]);$uv->closeCursor();
    $audit('NOVA_VERSAO',['arquivo'=>$stored['name'],'versao_anterior'=>$atualVersao,'versao'=>$versaoDocumento]);
    // Revisão G item 88: distribui a nova versão (obsoletos, aviso a quem responde pelo documento, pedido de treinamento)
    if(class_exists('ControleVersaoDistribuicao')){try{$antes=array_map(static fn($f)=>(string)($f['name']??''),$storage->list($cfg['folder'],$id,$base));$distribuicao=ControleVersaoDistribuicao::distribuir($tenant,(int)$id,$atualVersao,$versaoDocumento,(string)$stored['name'],$antes,(int)($_SESSION['usuario']['codusuario']??0),'/principal/gestao_arquivos.php?'.http_build_query(['tipo'=>'controles','chave'=>'CODDOCUMENTO','valor'=>(int)$id]));$audit('DISTRIBUIR_VERSAO',$distribuicao+['versao'=>$versaoDocumento]);$obsoletos=ControleVersaoDistribuicao::obsoletos($tenant,(int)$id);}catch(Throwable $e){error_log('distribuir versao: '.$e->getMessage());}}
}
$respond($storage->list($cfg['folder'],$id,$base),($versaoDocumento!==null?['versao_documento'=>$versaoDocumento,'distribuicao'=>$distribuicao??null]:[])+['obsoletos'=>(object)$obsoletos]);}}catch(Throwable $e){$json(['ok'=>false,'message'=>$e->getMessage()],500);}}
if($action==='delete'){$name=basename((string)($_POST['arquivo']??''));if(empty($permission['pode_excluir'])&&!$ehDono($name))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.sem_permissao_excluir', ['pt' => 'Sem permissão para excluir arquivos.', 'en' => 'Not allowed to delete files.', 'es' => 'Sin permiso para eliminar archivos.'])],403);$file=$storage->resolve($cfg['folder'],$folderId,$name);if($file===null)$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.nao_encontrado', ['pt' => 'Arquivo não encontrado.', 'en' => 'File not found.', 'es' => 'Archivo no encontrado.'])],404);if(!@unlink($file))$json(['ok'=>false,'message'=>IdiomaService::t('api.arquivos.erro_excluir', ['pt' => 'Não foi possível excluir o arquivo.', 'en' => 'Could not delete the file.', 'es' => 'No fue posible eliminar el archivo.'])],500);$audit('DELETE',['arquivo'=>$name]);if(in_array($type,['fornecedorcriterios','funcionariocriterios'],true))try{$qd=$tenant->prepare('CALL sp_doc_adult_arquivo_excluido(?,?,?)');$qd->execute([$type==='fornecedorcriterios'?'FORNECEDOR':'FUNCIONARIO',$id,$name]);$qd->closeCursor();}catch(Throwable $e){/* sem a migração 349 */}$respond($storage->list($cfg['folder'],$folderId,$base));}
$json(['ok'=>false,'message'=>IdiomaService::t('comum.erro.acao_invalida', ['pt' => IdiomaService::t('comum.erro.acao_invalida', ['pt' => 'Ação inválida.', 'en' => 'Invalid action.', 'es' => 'Acción inválida.']), 'en' => 'Invalid action.', 'es' => 'Acción inválida.'])],400);
