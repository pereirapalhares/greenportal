<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado']) || empty($_SESSION['tenant']['banco_dados'])) { http_response_code(401); exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.'])); }
$env=GreenPortalDatabase::env();$pdo=GreenPortalDatabase::connect($env,(string)$_SESSION['tenant']['banco_dados'],'GPT');if(!UsuarioSessao::atualizar($pdo,$_SESSION)){http_response_code(401);exit(IdiomaService::t('responsabilidades.erro.sessao', ['pt' => 'Sessão expirada.', 'en' => 'Your session has expired.', 'es' => 'Su sesión expiró.']));}
if(!PermissaoTransacao::obter('HOMOLOGACAO_FORNECEDOR_FUNCIONARIO')['pode_visualizar']){http_response_code(403);exit(IdiomaService::t('responsabilidades.erro.sem_permissao', ['pt' => 'Sem permissão para consultar responsabilidades.', 'en' => 'Not allowed to view responsibilities.', 'es' => 'Sin permiso para consultar responsabilidades.']));}
$filters=json_decode((string)($_GET['filtros']??'{}'),true);if(!is_array($filters))$filters=[];$id=filter_input(INPUT_GET,'CODIGO',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id&&isset($filters['CODIGO']))$id=filter_var($filters['CODIGO'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id){http_response_code(400);exit(IdiomaService::t('responsabilidades.erro.treinamento', ['pt' => 'Treinamento inválido.', 'en' => 'Invalid training.', 'es' => 'Capacitación no válida.']));}
$json=static fn(array $v):string=>json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$row=GreenPortalDatabase::call($pdo,'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)',['tabela'=>'vw_homologacao_funcionario_treinamentos_grid','filtros'=>$json(['CODIGO'=>$id])])[0]??[];if(!$row){http_response_code(404);exit(IdiomaService::t('responsabilidades.erro.treinamento_nao_localizado', ['pt' => 'Treinamento não localizado.', 'en' => 'Training not found.', 'es' => 'Capacitación no encontrada.']));}$rows=GreenPortalDatabase::call($pdo,'CALL sp_crud_select(:tabela,:filtros,NULL,1000,0)',['tabela'=>'vw_responsabilidade_treinamentos','filtros'=>$json(['CODIGO'=>$id])]);
// 06/12/2026: consulta no grid padrão do portal, em PT/EN/ES (components/responsabilidades_consulta.php)
require_once dirname(__DIR__) . '/components/responsabilidades_consulta.php';
$RT = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
greenPortalRespConsulta(['titulo' => $RT('titulo_treinamento', 'Responsabilidades do treinamento', 'Training responsibilities', 'Responsabilidades de la capacitación'),
    'contexto' => $RT('treinamento', 'Treinamento', 'Training', 'Capacitación') . ' ' . $id . ' — ' . ($row['DSCTIPOTREINAMENTO'] ?? ''),
    'linhas' => $rows, 'padrao' => $RT('treinamento', 'Treinamento', 'Training', 'Capacitación'), 'manter_url' => 'treinamento_responsabilidades_edicao.php?CODIGO=' . (int)$id,
    'vazio' => $RT('vazio_treinamento', 'Não há responsabilidades cadastradas para este treinamento.', 'There are no responsibilities registered for this training.', 'No hay responsabilidades registradas para esta capacitación.'),
    'transaction' => 'HOMOLOGACAO_FORNECEDOR_FUNCIONARIO']);
