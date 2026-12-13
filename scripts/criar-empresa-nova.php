<?php
declare(strict_types=1);

/*
 * Gestão das Empresas › Nova empresa — "Criar empresa" (10/12/2026). Roda pelo terminal (regra: scripts que gravam são
 * rodados pelo usuário, --simular antes). Lê o processo em guniversal_dbp.empresa_nova (CODNOVA) e cria:
 *   1. o banco da empresa com a estrutura do gmodelo_dbp (mysqldump --no-data, como a Migração/PROVISIONAR_DESTINO faz);
 *   2. os catálogos de configuração copiados do gmodelo_dbp (lista fixa abaixo: setup, IA, workflow, formulários, NC, e-mail,
 *      responsabilidades, licenças, LPRO, ESG… — nada de dados de cliente);
 *   3. os menus do catálogo universal (mesmos codmenu), o perfil ADMINISTRADOR com as permissões e os usuários administradores do
 *      Green (do gmodelo_dbp), e os 3 perfis padrão pelo catálogo (PerfisPadrao::aplicar);
 *   4. as unidades e os usuários do processo (senha aleatória, trocar_senha = 1; NENHUM e-mail/convite é enviado);
 *   5. no universal: empresa (status PENDENTE_VALIDACAO, ou ATIVA com --ativa), empresa_migracao_config (banco novo) e
 *      empresa_modulos (os módulos do MODELO, para a implantação ajustar); marca da Reavaliação de leis (como a Migração).
 *   6. o processo fica CRIADA (ou ERRO, com o log). Se falhar antes do universal, o banco criado nesta rodada é apagado.
 * Uso: php scripts\criar-empresa-nova.php --id=N --simular     (mostra o plano)
 *      php scripts\criar-empresa-nova.php --id=N [--ativa]     (cria)
 */
date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/PerfisPadrao.php';
require_once dirname(__DIR__) . '/classes/ResponsavelAutomatico.php';
require_once dirname(__DIR__) . '/classes/EmailsRegras.php';
set_time_limit(0);
function corrigirAliasLongos(string $arq):int{/* 02/12/2026: em views com UNION, as colunas sem apelido dos SELECTs seguintes ao primeiro saem do SHOW CREATE VIEW com o texto da expressao como nome (mais de 64 caracteres, com quebras de linha) e a importacao recusa (ERROR 1166 Incorrect column name; ex.: vw_homologacao_painel_itens). Esses nomes nao valem nada (a view usa os do primeiro SELECT): aqui viram gp_col_N. */$s=(string)file_get_contents($arq);$n=0;$s=(string)preg_replace_callback('/ AS `((?:[^`]|``)*)`/s',static function(array $m)use(&$n):string{$nome=$m[1];if(mb_strlen($nome)<=64&&!str_contains($nome,"\n")&&!str_contains($nome,"\r")&&$nome===rtrim($nome))return $m[0];$n++;return ' AS `gp_col_'.$n.'`';},$s);if($n>0&&file_put_contents($arq,$s)===false)throw new RuntimeException('Nao foi possivel gravar o arquivo de estrutura ajustado.');return $n;}
function corrigirFimComComentario(string $arq):int{/* 02/12/2026: gatilho/rotina cujo corpo termina num comentario de linha (-- ou #) faz o mysqldump escrever o fim do objeto (;;) dentro do comentario e a importacao quebra (ERROR 1064 perto de DELIMITER). Aqui o fim vai para a linha seguinte. */$in=fopen($arq,'rb');$tmp=$arq.'.fix';$out=fopen($tmp,'wb');if(!$in||!$out)throw new RuntimeException('Nao foi possivel ajustar o arquivo de estrutura.');$n=0;while(($l=fgets($in))!==false){$eol=str_ends_with($l,"\r\n")?"\r\n":(str_ends_with($l,"\n")?"\n":'');$c=substr($l,0,strlen($l)-strlen($eol));if(preg_match('/;;\s*$/',$c)&&preg_match('/(--\s|#)/',$c)&&preg_match('/^(.*?)\s*(\*\/\s*;;|;;)\s*$/s',$c,$m)&&trim($m[1])!==''){fwrite($out,$m[1]."\n".$m[2].($eol!==''?$eol:"\n"));$n++;}else fwrite($out,$l);}fclose($in);fclose($out);if(!@rename($tmp,$arq)){@unlink($arq);if(!@rename($tmp,$arq))throw new RuntimeException('Nao foi possivel substituir o arquivo de estrutura ajustado.');}return $n;}
function executarComando(string $cmd,string $saida):void{$h=fopen($saida,'wb');$erro=$saida.'.stderr.log';$eh=fopen($erro,'wb');if(!$h||!$eh){if(is_resource($h))fclose($h);if(is_resource($eh))fclose($eh);throw new RuntimeException('Nao foi possivel criar arquivos temporarios para o comando externo.');}$p=proc_open($cmd,[1=>$h,2=>$eh],$pipes);fclose($h);fclose($eh);$exit=is_resource($p)?proc_close($p):1;$stderr=is_file($erro)?trim((string)file_get_contents($erro)):'';if($exit!==0){@unlink($erro);throw new RuntimeException('Comando externo falhou (codigo '.$exit.'): '.($stderr?:'sem saida de erro; consulte '.$saida));}@unlink($erro);}

const MODELO = 'gmodelo_dbp';
const CATALOGOS = ['setup_empresa', 'ia_config', 'ia_prompts', 'ia_assistente_config', 'ia_limite_config', 'visualizador_config',
    'workflow_definicoes', 'workflow_etapas', 'workflow_transicoes', 'formularios_campos', 'formulario_lista', 'formulario_lista_itens', 'permissoes_campos',
    'nc_config_parametros', 'nc_tipo_de_naoconformidade', 'nc_tipo_de_naoconformidadexcampos', 'nc_lembrete_regras', 'nc_categorias', 'nc_tipos_causas',
    'nc_tipoacao', 'nc_tipoocorrencia', 'nc_origemacao', 'nc_siglagestao', 'nc_tipodedocumento',
    'email_eventos', 'email_fontes', 'email_fontes_campos', 'emails_saneamento_tipos',
    'responsabilidade_categorias', 'responsabilidade_modulos', 'responsabilidade_tipos', 'fo_ranking_config',
    'li_frequencia', 'li_tipos_documentos', 'lpro_abrangencia', 'lpro_natureza_do_perigo', 'lpro_situacao', 'lpro_tipo_de_atividade', 'ml_risco_criterios', 'doc_carimbos',
    'esg_eixo', 'esg_framework', 'esg_ods', 'esg_gri_item', 'esg_sasb_item', 'esg_tcfd_item', 'esg_pacto_global_item', 'esg_wef_principio', 'esg_estagio_maturidade',
    'esg_tipo_agregacao', 'esg_relatorio_status', 'esg_relatorio_papel',
    // 12/12/2026 (diag-empresas-novas): regras automáticas da Homologação (ficam desligadas) e catálogos da Pesquisa de documentos
    'fo_regras_documentos', 'busca_relacao', 'busca_dicionario'];

$op = ['simular' => false, 'ativa' => false, 'id' => 0];
foreach ($argv ?? [] as $a) { if ($a === '--simular') $op['simular'] = true; elseif ($a === '--ativa') $op['ativa'] = true; elseif (preg_match('/^--id=(\d+)$/', $a, $m)) $op['id'] = (int)$m[1]; }
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'modo' => $op['simular'] ? 'SIMULACAO' : 'APLICAR', 'id' => $op['id']];
$log = [];
$passo = static function (string $t) use (&$log, &$rel) { $log[] = date('H:i:s') . ' ' . $t; $rel['passos'][] = $t; };
$q = static fn(string $s): string => '`' . str_replace('`', '``', $s) . '`';
$criouBanco = false; $banco = ''; $u = null; $server = null;
try {
    if ($op['id'] < 1) throw new RuntimeException('informe --id=N (código do processo na tela Nova empresa)');
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $proc = null; foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); if ((int)$l['CODNOVA'] === $op['id']) $proc = $l; }
    if (!$proc) throw new RuntimeException('processo ' . $op['id'] . ' não encontrado');
    if ($proc['SITUACAO'] !== 'RASCUNHO' && $proc['SITUACAO'] !== 'ERRO') throw new RuntimeException('o processo está ' . $proc['SITUACAO'] . ' (só RASCUNHO ou ERRO podem ser criados)');
    $d = json_decode((string)$proc['DADOS'], true) ?: [];
    $b = (array)($d['basicos'] ?? []); $unidades = array_values((array)($d['unidades'] ?? [])); $usuarios = array_values((array)($d['usuarios'] ?? []));
    $banco = strtolower(trim((string)($b['banco'] ?? '')));
    // conferências (as mesmas da Revisão)
    $erros = [];
    if (trim((string)($b['nome'] ?? '')) === '') $erros[] = 'falta o nome';
    if (!preg_match('/^g[a-z0-9]{2,40}_dbp$/', $banco)) $erros[] = 'banco inválido';
    if (!$unidades) $erros[] = 'sem unidades';
    foreach ($unidades as $x) if (trim((string)($x['nome'] ?? '')) === '' || trim((string)($x['uf'] ?? '')) === '' || trim((string)($x['cidade'] ?? '')) === '') $erros[] = 'unidade sem nome/UF/cidade: ' . ($x['nome'] ?? '?');
    $adm = 0; foreach ($usuarios as $x) { if (!filter_var(trim((string)($x['email'] ?? '')), FILTER_VALIDATE_EMAIL)) $erros[] = 'usuário com e-mail inválido: ' . ($x['nome'] ?? '?'); if (($x['perfil'] ?? '') === 'PADRAO_ADM_EMPRESA') $adm++; }
    if (!$adm) $erros[] = 'falta o administrador da empresa';
    if ($erros) throw new RuntimeException('pendências: ' . implode('; ', $erros));
    $dbHost = (string)($env['GPT_DB_HOST'] ?? '127.0.0.1'); $dbPort = (string)($env['GPT_DB_PORT'] ?? '3306'); $dbUser = (string)($env['GPT_DB_USERNAME'] ?? ''); $dbPass = (string)($env['GPT_DB_PASSWORD'] ?? '');
    $server = new PDO('mysql:host=' . $dbHost . ';port=' . $dbPort . ';charset=utf8mb4', $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $s = $server->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'); $s->execute([$banco]);
    if ((int)$s->fetchColumn() > 0) throw new RuntimeException("o banco $banco já existe no servidor");
    $empresas = array_map(static fn($e) => array_change_key_case($e), MigracaoCrud::selecionar($u, 'empresa'));
    foreach ($empresas as $e) if (strcasecmp((string)$e['banco_dados'], $banco) === 0) throw new RuntimeException("o banco $banco já está no cadastro de empresas");
    $codempresa = max(array_map(static fn($e) => (int)$e['codempresa'], $empresas) ?: [0]) + 1;
    $codigo = strtoupper(substr((string)preg_replace('/^g|_dbp$/', '', $banco), 0, 50));
    foreach ($empresas as $e) if (strcasecmp((string)$e['codigo'], $codigo) === 0) $codigo = substr($codigo, 0, 45) . '_' . $codempresa;
    $existeModelo = static function (string $t) use ($server): int { $s = $server->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND TABLE_TYPE = 'BASE TABLE'"); $s->execute([MODELO, $t]); return (int)$s->fetchColumn(); };
    $cat = []; foreach (CATALOGOS as $t) if ($existeModelo($t)) $cat[] = $t;
    $menusU = array_map(static fn($m) => array_change_key_case($m), MigracaoCrud::selecionar($u, 'menus'));
    $modulosModelo = array_values(array_filter(array_map(static fn($m) => array_change_key_case($m), MigracaoCrud::selecionar($u, 'empresa_modulos')), static fn($m) => (int)$m['codempresa'] === 4));
    $rel['plano'] = ['banco' => $banco, 'codempresa' => $codempresa, 'codigo' => $codigo, 'nome' => $b['nome'], 'status' => $op['ativa'] ? 'ATIVA' : 'PENDENTE_VALIDACAO',
        'estrutura' => 'gmodelo_dbp (sem dados)', 'catalogos_copiados' => $cat, 'menus' => count($menusU), 'modulos' => array_map(static fn($m) => $m['codigo_modulo'] . ((int)$m['ativo'] ? '' : ' (desligado)'), $modulosModelo),
        'unidades' => array_map(static fn($x) => $x['nome'] . ' (' . $x['cidade'] . '/' . $x['uf'] . ')', $unidades), 'usuarios' => array_map(static fn($x) => $x['nome'] . ' · ' . $x['perfil'], $usuarios), 'convites' => 'nenhum (não envia e-mail)'];
    if ($op['simular']) { echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL; exit(0); }

    MigracaoCrud::atualizar($u, 'empresa_nova', ['CODNOVA' => $op['id']], ['SITUACAO' => 'CRIANDO', 'BANCO' => $banco, 'ALTERADO_EM' => date('Y-m-d H:i:s')]);
    // 1. banco + estrutura
    $passo("criando o banco $banco");
    $server->exec('CREATE DATABASE ' . $q($banco) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci'); $criouBanco = true;
    $dump = $env['MYSQLDUMP_PATH'] ?? 'E:\\wamp\\bin\\mysql\\mysql8.4.7\\bin\\mysqldump.exe'; $mysql = $env['MYSQL_PATH'] ?? 'E:\\wamp\\bin\\mysql\\mysql8.4.7\\bin\\mysql.exe';
    $dir = dirname(__DIR__) . '/runtime'; if (!is_dir($dir)) @mkdir($dir, 0770, true);
    $tmp = $dir . '/empresa_nova_' . $op['id'] . '_estrutura.sql';
    $cred = ' --host=' . escapeshellarg($dbHost) . ' --port=' . escapeshellarg($dbPort) . ' --user=' . escapeshellarg($dbUser) . ' --password=' . escapeshellarg($dbPass);
    executarComando('"' . $dump . '"' . $cred . ' --default-character-set=utf8mb4 --init-command=' . escapeshellarg("SET SESSION collation_connection = '" . ($env['BACKUP_COLLATION'] ?? 'utf8mb4_general_ci') . "'") . ' --no-data --routines --triggers --events --hex-blob ' . MODELO, $tmp);
    $aj = corrigirFimComComentario($tmp) + corrigirAliasLongos($tmp);
    try { executarComando('"' . $mysql . '"' . $cred . ' ' . escapeshellarg($banco) . ' < ' . escapeshellarg($tmp), $tmp . '.import.log'); } finally { @unlink($tmp); @unlink($tmp . '.import.log'); }
    $passo("estrutura importada do " . MODELO . " ($aj ajuste(s) no arquivo)");
    // 2. catálogos
    $copiar = static function (string $t, string $where = '') use ($server, $q, $banco): int { return (int)$server->exec('INSERT INTO ' . $q($banco) . '.' . $q($t) . ' SELECT * FROM ' . $q(MODELO) . '.' . $q($t) . $where); };
    // 10/12: os catálogos citam usuários do modelo (ex.: ia_prompts.alterado_por → usuarios): a cópia em bloco roda sem conferir
    // as chaves estrangeiras (como a importação do mysqldump), e as referências a usuários que não vêm junto ficam sem efeito.
    $server->exec('SET FOREIGN_KEY_CHECKS = 0');
    $nCat = []; try { foreach ($cat as $t) $nCat[$t] = $copiar($t); } finally { $server->exec('SET FOREIGN_KEY_CHECKS = 1'); }
    $passo('catálogos copiados: ' . array_sum($nCat) . ' linha(s) em ' . count($nCat) . ' tabela(s)'); $rel['catalogos'] = $nCat;
    // 12/12/2026: as regras automáticas da Homologação começam desligadas (como nos bancos novos da migração 301)
    if (in_array('fo_regras_documentos', $cat, true)) $server->exec('UPDATE ' . $q($banco) . '.`fo_regras_documentos` SET `ativo` = 0');
    // 3. menus do universal, perfil ADMINISTRADOR, admins do Green, perfis padrão
    $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $colsMenu = MigracaoCrud::colunas($p, 'menus'); $nm = 0;
    // 10/12: pai antes do filho (o nível do catálogo nem sempre bate com a árvore); pai que não existe no catálogo → raiz
    $ids = []; foreach ($menusU as $m) $ids[(int)$m['codmenu']] = true;
    $falta = []; foreach ($menusU as $m) { if (!empty($m['codmenu_pai']) && !isset($ids[(int)$m['codmenu_pai']])) $m['codmenu_pai'] = null; $falta[(int)$m['codmenu']] = $m; }
    $feitos = []; $orfaos = 0;
    while ($falta) {
        $andou = false;
        foreach ($falta as $cm => $m) {
            $pai = (int)($m['codmenu_pai'] ?? 0);
            if ($pai && !isset($feitos[$pai])) continue;
            MigracaoCrud::inserir($p, 'menus', array_intersect_key($m, array_flip($colsMenu))); $feitos[$cm] = true; unset($falta[$cm]); $nm++; $andou = true;
        }
        if (!$andou) { foreach ($falta as $cm => $m) { $m['codmenu_pai'] = null; MigracaoCrud::inserir($p, 'menus', array_intersect_key($m, array_flip($colsMenu))); $nm++; $orfaos++; } $falta = []; }   // ciclo: vai para a raiz
    }
    if ($orfaos) $passo("$orfaos menu(s) em ciclo foram para a raiz");
    $passo("$nm menu(s) do catálogo universal");
    $server->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
    $nAdm = $copiar('perfis', " WHERE UPPER(`codigo`) = 'ADMINISTRADOR'");
    $nPerm = (int)$server->exec('INSERT INTO ' . $q($banco) . '.`permissoes` SELECT pe.* FROM ' . $q(MODELO) . '.`permissoes` pe JOIN ' . $q(MODELO) . ".`perfis` pf ON pf.codperfil = pe.codperfil WHERE UPPER(pf.codigo) = 'ADMINISTRADOR' AND pe.codmenu IN (SELECT codmenu FROM " . $q($banco) . '.`menus`)');
    $nUsuAdm = (int)$server->exec('INSERT INTO ' . $q($banco) . '.`usuarios` SELECT us.* FROM ' . $q(MODELO) . '.`usuarios` us JOIN ' . $q(MODELO) . ".`perfis` pf ON pf.codperfil = us.codperfil WHERE UPPER(pf.codigo) = 'ADMINISTRADOR' AND us.ativo = 1");
    } finally { $server->exec('SET FOREIGN_KEY_CHECKS = 1'); }
    $passo("perfil ADMINISTRADOR ($nAdm), $nPerm permissão(ões) e $nUsuAdm administrador(es) do Green");
    $catPadrao = PerfisPadrao::catalogo($u); $cp = [];
    foreach ([1, 2, 3] as $n) { $r = PerfisPadrao::aplicar($p, $catPadrao[$n], $n, false); $cp[$r['perfil']] = (int)$r['codperfil']; $rel['perfis_padrao'][$r['perfil']] = $r['incluir'] . ' permissão(ões)'; }
    $passo('3 perfis padrão aplicados');
    // 4. unidades e usuários
    foreach ($unidades as $i => $x) {
        $num = static fn($v) => trim((string)$v) === '' ? null : $v;
        MigracaoCrud::inserir($p, 'unidades', array_filter(['CODUNIDADE' => $i + 1, 'DSCUNIDADE' => mb_substr((string)$x['nome'], 0, 500), 'usado_em_manutencao_legal' => 'Sim',
            // 10/12/2026 (teste Arno): sem tipo de RCL a unidade não entra no levantamento/questionário (LegislacaoEmpresas::unidadesRcl)
            'tipo_de_rcl' => preg_match('/f[áa]brica|ind[úu]stria|planta/iu', (string)($x['tipo'] ?? '')) ? 'RCL Completa' : 'RCL Padrão', 'PAIS' => 'Brasil',
            'UF' => strtoupper((string)$x['uf']), 'CIDADE' => (string)$x['cidade'], 'ENDERECO' => $num(mb_substr((string)($x['endereco'] ?? ''), 0, 250)), 'CEP' => $num($x['cep'] ?? ''), 'CNPJ' => $num($x['cnpj'] ?? ''),
            'CNAE' => $num($x['cnae'] ?? ''), 'GRAU_RISCO' => $num($x['grau'] ?? ''), 'NUM_FUNCIONARIOS' => $num($x['funcionarios'] ?? ''), 'TIPO_UNIDADE' => $num($x['tipo'] ?? ''), 'AREA_CONSTRUIDA_M2' => $num($x['area'] ?? '')], static fn($v) => $v !== null));
    }
    $passo(count($unidades) . ' unidade(s)');
    $colsUsu = MigracaoCrud::colunas($p, 'usuarios');
    foreach ($usuarios as $x) {
        $email = mb_strtolower(trim((string)$x['email']));
        $dados = ['userid' => $email, 'nome' => mb_substr(trim((string)$x['nome']), 0, 150), 'email' => $email, 'senha' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'senha_usa_hash' => 1,
            'codperfil' => $cp[(string)$x['perfil']] ?? null, 'ativo' => 1, 'trocar_senha' => 1, 'dtinclusao' => date('Y-m-d'), 'ativado' => 'S'];
        MigracaoCrud::inserir($p, 'usuarios', array_intersect_key($dados, array_flip($colsUsu)));
    }
    $passo(count($usuarios) . ' usuário(s) (senha aleatória; trocar no primeiro acesso; nenhum e-mail enviado)');
    // 12/12/2026 (diag-empresas-novas): marca dos responsáveis automáticos (sem ela sp_resp_auto_pendentes não acha nada) — empresa
    // nova: todos os itens são novos (0); e os lembretes de NC viram regras de e-mail INATIVAS (como a migração 428 fez nas outras)
    foreach (array_keys(ResponsavelAutomatico::AREAS) as $a) MigracaoCrud::inserir($p, 'resp_auto_controle', ['AREA' => $a, 'ULTIMO_ID' => 0]);
    $mig = EmailsRegras::migrar($p, $banco, '', true);
    $passo('responsáveis automáticos: marca de ' . count(ResponsavelAutomatico::AREAS) . ' área(s); regras de e-mail (inativas) dos lembretes de NC: ' . (int)($mig['nc_lembretes'] ?? 0));
    // 5. universal
    $colsE = MigracaoCrud::colunas($u, 'empresa');
    $emp = ['codempresa' => $codempresa, 'codigo' => $codigo, 'nome' => mb_substr((string)$b['nome'], 0, 150), 'banco_dados' => $banco, 'status' => $op['ativa'] ? 'ATIVA' : 'PENDENTE_VALIDACAO',
        'endereco' => mb_substr((string)($b['endereco'] ?? ''), 0, 100), 'cidade' => trim((string)($b['cidade'] ?? '') . (($b['uf'] ?? '') !== '' ? ' - ' . $b['uf'] : '')), 'cep' => (string)($b['cep'] ?? ''),
        'email' => (string)($b['contato_email'] ?? ''), 'cnpj' => (string)($b['cnpj'] ?? ''), 'contatos' => (string)($b['contato_nome'] ?? ''), 'ged' => 'GREEN', 'multempresa' => strtolower($codigo), 'bloqueada' => 'N',
        'observacoes' => 'Criada pela Nova empresa (processo ' . $op['id'] . ') em ' . date('d/m/Y H:i')];
    MigracaoCrud::inserir($u, 'empresa', array_intersect_key($emp, array_flip($colsE)));
    $colsC = MigracaoCrud::colunas($u, 'empresa_migracao_config');
    MigracaoCrud::inserir($u, 'empresa_migracao_config', array_intersect_key(['codempresa' => $codempresa, 'codigo_legado' => null, 'banco_legado' => '', 'banco_legado_seguranca' => '', 'banco_novo' => $banco,
        'banco_novo_seguranca' => '', 'status_migracao' => 'CONCLUIDA', 'sincronismo_ativo' => 0], array_flip($colsC)));
    foreach ($modulosModelo as $m) MigracaoCrud::inserir($u, 'empresa_modulos', ['codempresa' => $codempresa, 'codigo_modulo' => (string)$m['codigo_modulo'], 'ativo' => (int)$m['ativo']]);
    $passo("universal: empresa $codempresa ($codigo), configuração do banco e " . count($modulosModelo) . ' módulo(s)');
    try { $ult = (int)$server->query('SELECT COALESCE(MAX(CODALTERACAO),0) FROM ' . $q($banco) . '.`vw_lei_alteracoes`')->fetchColumn(); $st = $server->prepare('CALL ' . $q($banco) . '.`sp_lei_reav_marca`(?)'); $st->execute([(string)$ult]); while ($st->nextRowset()) {} $st->closeCursor(); $passo("marca da Reavaliação de leis: $ult"); }
    catch (Throwable $e) { $passo('marca da Reavaliação não gravada: ' . $e->getMessage()); }
    $criouBanco = false;   // daqui em diante não apaga
    MigracaoCrud::atualizar($u, 'empresa_nova', ['CODNOVA' => $op['id']], ['SITUACAO' => 'CRIADA', 'CODEMPRESA' => $codempresa, 'BANCO' => $banco, 'LOG' => implode("\n", $log), 'ALTERADO_EM' => date('Y-m-d H:i:s')]);
    $rel['resultado'] = "empresa criada: $codigo (codempresa $codempresa, banco $banco)";
} catch (Throwable $e) {
    $rel['ok'] = false; $rel['erro'] = $e->getMessage();
    if ($criouBanco && $server && $banco !== '') { try { $server->exec('DROP DATABASE ' . $q($banco)); $rel['desfeito'] = "banco $banco criado nesta rodada foi apagado"; } catch (Throwable $e2) { $rel['desfeito'] = 'não consegui apagar o banco: ' . $e2->getMessage(); } }
    if (!$op['simular'] && $u && $op['id'] > 0) { try { MigracaoCrud::atualizar($u, 'empresa_nova', ['CODNOVA' => $op['id']], ['SITUACAO' => 'ERRO', 'LOG' => implode("\n", array_merge($log, ['ERRO: ' . $e->getMessage()])), 'ALTERADO_EM' => date('Y-m-d H:i:s')]); } catch (Throwable) {} }
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
