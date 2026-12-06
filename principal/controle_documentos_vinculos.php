<?php
declare(strict_types=1);
// Vínculos de documentos do Controle a um aspecto ou impacto social (LAIS) numa unidade.
// 06/12/2026: LISTA DUPLA no padrão do projeto (components/lista_dupla.php): à esquerda os documentos disponíveis, à direita os
// vinculados; › vincula, ‹ retira o vínculo (o documento não é excluído). Textos em PT/EN/ES.
if(session_status()!==PHP_SESSION_ACTIVE)session_start();require_once dirname(__DIR__).'/classes/GreenPortalDatabase.php';require_once dirname(__DIR__).'/classes/UsuarioSessao.php';require_once dirname(__DIR__).'/classes/IdiomaService.php';
$X=static fn(string $k,string $pt,string $en,string $es):string=>IdiomaService::t('controle_documentos_vinculos.'.$k,['pt'=>$pt,'en'=>$en,'es'=>$es]);
if(empty($_SESSION['autenticado'])||empty($_SESSION['tenant']['banco_dados'])){http_response_code(401);exit($X('sessao','Sessão expirada.','Your session has expired.','Su sesión expiró.'));}$pdo=GreenPortalDatabase::connect(GreenPortalDatabase::env(),(string)$_SESSION['tenant']['banco_dados'],'GPT');if(!UsuarioSessao::atualizar($pdo,$_SESSION)){http_response_code(401);exit($X('sessao','Sessão expirada.','Your session has expired.','Su sesión expiró.'));}
$uid=(int)($_SESSION['usuario']['codusuario']??0);$unit=max(0,(int)($_GET['codunidade']??$_POST['codunidade']??0));$aspect=max(0,(int)($_GET['codaspecto']??$_POST['codaspecto']??0));$impact=max(0,(int)($_GET['codimpacto']??$_POST['codimpacto']??0));$csrf=(string)($_SESSION['controle_documentos_links_csrf']??'');if($csrf===''){$csrf=bin2hex(random_bytes(24));$_SESSION['controle_documentos_links_csrf']=$csrf;}
$clean=static function(mixed $v):string{$v=trim((string)$v);if($v===''||in_array(strtolower($v),['null','^null','\\null'],true))return '';for($i=0;$i<2;$i++){$d=html_entity_decode($v,ENT_QUOTES|ENT_HTML5,'UTF-8');if($d===$v)break;$v=$d;}return $v;};
$rt=$aspect>0?'lais_documentosxaspectos':'lais_documentosximpactos';$rc=$aspect>0?'CODASPECTOSOCIAL':'CODIMPACTOSOCIAL';$rv=$aspect>0?$aspect:$impact;
$jsonOut=static function(array $d,int $st=200):never{http_response_code($st);header('Content-Type: application/json; charset=utf-8');echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;};
$vincular=static function(int $doc,bool $ligar)use($pdo,$rt,$rc,$rv,$unit,$uid,$aspect):void{
    $check=$pdo->prepare("SELECT COUNT(*) FROM `$rt` WHERE CODDOCUMENTO=? AND `$rc`=? AND codunidade=?");$check->execute([$doc,$rv,$unit]);$exists=(int)$check->fetchColumn()>0;
    $type=$aspect>0?'CONTROLE_LAIS_ASPECTO':'CONTROLE_LAIS_IMPACTO';
    if($ligar&&!$exists){$q=$pdo->prepare("INSERT INTO `$rt` (CODDOCUMENTO,`$rc`,codunidade) VALUES (?,?,?)");$q->execute([$doc,$rv,$unit]);$q=$pdo->prepare('SELECT coddocumento FROM content_documents WHERE chave_idempotencia=?');$q->execute(['CONTROLE_DOCUMENTO_'.$doc]);$content=(int)$q->fetchColumn();if(!$content){$q=$pdo->prepare("INSERT INTO content_documents(chave_idempotencia,codigo,titulo,descricao,tipo_documento,codusuario_criador,codunidade,origem_entidade,origem_id,status) SELECT ?,CONCAT('CONTROLE_DOCUMENTO_',CODDOCUMENTO),COALESCE(NULLIF(TITULO,''),CONCAT('Documento de controle ',CODDOCUMENTO)),NULLIF(ARQUIVO,''),'CONTROLE',?,?,'documentos',CAST(CODDOCUMENTO AS CHAR),'RASCUNHO' FROM documentos WHERE CODDOCUMENTO=?");$q->execute(['CONTROLE_DOCUMENTO_'.$doc,$uid,$unit,$doc]);$content=(int)$pdo->lastInsertId();}$q=$pdo->prepare("INSERT IGNORE INTO content_document_links(coddocumento,tipo_entidade,entidade_id,codunidade,papel,origem_vinculo,status,codusuario) VALUES(?,?,?,?,'EVIDENCIA','USUARIO','ATIVO',?)");$q->execute([$content,$type,$rv,$unit,$uid]);}
    elseif(!$ligar&&$exists){$q=$pdo->prepare("DELETE FROM `$rt` WHERE CODDOCUMENTO=? AND `$rc`=? AND codunidade=?");$q->execute([$doc,$rv,$unit]);$q=$pdo->prepare('DELETE FROM content_document_links WHERE coddocumento=(SELECT coddocumento FROM content_documents WHERE chave_idempotencia=?) AND tipo_entidade=? AND entidade_id=? AND codunidade=?');$q->execute(['CONTROLE_DOCUMENTO_'.$doc,$type,$rv,$unit]);}
};
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException($X('token','Token de segurança inválido.','Invalid security token.','Token de seguridad inválido.'));
        if($unit<1||($aspect<1&&$impact<1))throw new RuntimeException($X('contexto','Contexto do controle inválido.','Invalid control context.','Contexto del control inválido.'));
        $acao=(string)($_POST['action']??'');
        if($acao==='ld_listar'){
            $lado=(string)($_POST['lado']??'');$busca=mb_strtolower(trim((string)($_POST['busca']??'')));$pagina=max(1,(int)($_POST['pagina']??1));
            $q=$pdo->prepare("SELECT d.CODDOCUMENTO,d.CODIGO,d.TITULO,d.ARQUIVO,CASE WHEN r.CODDOCUMENTO IS NULL THEN 0 ELSE 1 END vinculado FROM documentos d LEFT JOIN `$rt` r ON r.CODDOCUMENTO=d.CODDOCUMENTO AND r.`$rc`=? AND r.codunidade=? ORDER BY d.TITULO,d.CODDOCUMENTO");$q->execute([$rv,$unit]);
            $itens=[];
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $d){
                if(((int)$d['vinculado']===1)!==($lado==='direita'))continue;
                $cells=['CODIGO'=>$clean($d['CODIGO']),'TITULO'=>$clean($d['TITULO']),'ARQUIVO'=>$clean($d['ARQUIVO'])?:'—'];
                if($busca!==''&&!str_contains(mb_strtolower(implode(' ',$cells)),$busca))continue;
                $itens[]=['id'=>(int)$d['CODDOCUMENTO'],'cells'=>$cells];
            }
            $jsonOut(['ok'=>true,'itens'=>array_slice($itens,($pagina-1)*25,25),'total'=>count($itens),'por_pagina'=>25]);
        }
        if($acao==='ld_mover'){
            $ids=array_values(array_unique(array_filter(array_map('intval',(array)json_decode((string)($_POST['ids']??'[]'),true)))));
            if(!$ids||count($ids)>200)$jsonOut(['ok'=>false,'message'=>$X('marque','Marque os documentos.','Mark the documents.','Marque los documentos.')],422);
            $ligar=(string)($_POST['para']??'')==='direita';
            foreach($ids as $doc)$vincular($doc,$ligar);
            $jsonOut(['ok'=>true,'message'=>str_replace('{n}',(string)count($ids),$ligar?$X('vinculados_msg','{n} documento(s) vinculado(s) ao contexto.','{n} document(s) linked to the context.','{n} documento(s) vinculado(s) al contexto.'):$X('retirados_msg','{n} vínculo(s) removido(s). Os documentos não foram excluídos.','{n} link(s) removed. The documents were not deleted.','{n} vínculo(s) eliminado(s). Los documentos no fueron eliminados.'))]);
        }
        $jsonOut(['ok'=>false,'message'=>$X('acao','Ação inválida.','Invalid action.','Acción inválida.')],400);
    }catch(Throwable $x){error_log('controle_documentos_vinculos: '.$x->getMessage());$jsonOut(['ok'=>false,'message'=>$x instanceof RuntimeException?$x->getMessage():$X('erro','Não foi possível concluir agora.','Could not complete now.','No fue posible concluir ahora.')],422);}
}
require_once dirname(__DIR__).'/components/grid_local.php';require_once dirname(__DIR__).'/components/lista_dupla.php';
$idioma=IdiomaService::idioma();$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
?><!doctype html><html lang="<?=$idioma==='pt'?'pt-BR':$h($idioma)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$h($X('titulo','Vínculos de documentos','Document links','Vínculos de documentos'))?></title><link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2"><link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2"><?php greenPortalGridLocalHead(); greenPortalListaDuplaHead(); ?><style>main.cdv{display:flex;flex-direction:column;height:100vh;padding:8px 12px;box-sizing:border-box}</style></head>
<body data-transacao="moduloleglais_controlesdocumentos"><main class="cdv"><div class="small text-muted mb-1"><?=$h($X('explica','Selecione documentos existentes para este contexto: › vincula, ‹ retira o vínculo (o documento não é excluído).','Choose existing documents for this context: › links, ‹ removes the link (the document is not deleted).','Elija documentos existentes para este contexto: › vincula, ‹ quita el vínculo (el documento no se elimina).'))?></div>
<?php greenPortalListaDupla(['id'=>'ldVinculosControle','transaction'=>'moduloleglais_controlesdocumentos','editavel'=>true,'csrf'=>$csrf,
    'url'=>'controle_documentos_vinculos.php?'.http_build_query(['codunidade'=>$unit,'codaspecto'=>$aspect,'codimpacto'=>$impact]),
    'colunas'=>['CODIGO'=>['label'=>$X('col_codigo','Código','Code','Código'),'width'=>'22%'],'TITULO'=>['label'=>$X('col_titulo','Título','Title','Título'),'width'=>'48%'],'ARQUIVO'=>['label'=>$X('col_arquivo','Arquivo','File','Archivo')]],
    'titulo_esquerda'=>$X('disponiveis','Documentos disponíveis','Available documents','Documentos disponibles'),'titulo_direita'=>$X('vinculados','Documentos vinculados','Linked documents','Documentos vinculados'),
    'vazio_esquerda'=>$X('vazio_esquerda','Nenhum documento disponível.','No document available.','Ningún documento disponible.'),'vazio_direita'=>$X('vazio_direita','Nenhum documento vinculado.','No linked document.','Ningún documento vinculado.')]); ?>
</main><?php greenPortalGridLocalScripts(); greenPortalListaDuplaScripts(); ?></body></html>
