<?php
declare(strict_types=1);

/*
 * Migração 481 (10/12/2026) — Fase 7 do plano de requisitos: acompanhamento diário das leis (Diário Oficial da União).
 *  glegislacao_dbp (catálogo):
 *   - lei_monitor_achado: o que o serviço encontrou (alteração, revogação, regulamentação, citação na ementa, norma nova),
 *     PENDENTE até o ADMINISTRADOR confirmar (vira alteração da lei em legislacaoxalteracao e dispara a Reavaliação, migração 346)
 *     ou descartar. Nada muda sozinho no catálogo.
 *   - lei_monitor_execucao: uma linha por edição/seção lida (OK, SEM_EDICAO, SEM_CREDENCIAL, ERRO).
 *   - views vw_lei_monitor_achado, vw_lei_monitor_execucao e vw_lei_monitor_indice (índice leve das leis, sem o texto).
 *  guniversal_dbp: serviço LEI_MONITOR no orquestrador (trilha 3 = tarefa \GreenSolutions\GreenPortal-Orquestrador-T3 do Agendador
 *   do Windows), 1 vez ao dia às 07:35 (o DOU sai de madrugada; lê o dia e o anterior, para pegar a edição extra).
 *   - lei_monitor_fonte (10/12, pedido do usuário): cadastro das fontes/órgãos — site, ENDEREÇO DO CADASTRO no órgão, se exige
 *     cadastro, usuário e senha (cifrada; a tela nunca mostra), responsável, validade, leitor, situação da última leitura.
 *     Já vem com as fontes importantes (DOU/INLABS, LexML, Portal da Legislação, NRs, CONAMA, ABNT e os diários oficiais dos
 *     estados com unidades), SEM credenciais; só o DOU/INLABS fica ativo (é o único com leitor pronto).
 *   - vw_lei_monitor_fonte: a mesma tabela sem a senha (TEM_SENHA = 1/0), para a tela.
 *  guniversal_dbp: menu Manutenção Legal › Fontes de acompanhamento das leis (LEGISLACAO_MONITOR_FONTES, só o ADMINISTRADOR) e ajuda.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-481-lei-monitor.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$LEG = (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp');
$UNI = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
$rel = ['ok' => true, 'migracao' => '481', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'legislacao' => [], 'universal' => []];

$ddl = [
    'lei_monitor_achado' => "CREATE TABLE IF NOT EXISTS `lei_monitor_achado` (
  `CODACHADO` BIGINT NOT NULL AUTO_INCREMENT,
  `CHAVE` VARCHAR(160) NOT NULL,
  `FONTE` VARCHAR(20) NOT NULL DEFAULT 'DOU',
  `TIPO` VARCHAR(20) NOT NULL,
  `CODLEGISLACAO` INT NULL,
  `LEI_CITADA` VARCHAR(250) NULL,
  `CONFIANCA` VARCHAR(10) NOT NULL DEFAULT 'ALTA',
  `DATA_PUBLICACAO` DATE NOT NULL,
  `SECAO` VARCHAR(10) NULL,
  `ORGAO` VARCHAR(400) NULL,
  `ATO` VARCHAR(400) NULL,
  `EMENTA` TEXT NULL,
  `TRECHO` TEXT NULL,
  `URL` VARCHAR(600) NULL,
  `TEMAS` VARCHAR(400) NULL,
  `EMPRESAS` INT NOT NULL DEFAULT 0,
  `UNIDADES` INT NOT NULL DEFAULT 0,
  `SITUACAO` VARCHAR(12) NOT NULL DEFAULT 'PENDENTE',
  `OBSERVACAO` VARCHAR(1000) NULL,
  `CODUSUARIO_DECISAO` INT NULL,
  `USUARIO_DECISAO` VARCHAR(150) NULL,
  `DECIDIDO_EM` DATETIME NULL,
  `CODALTERACAO` INT NULL,
  `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODACHADO`),
  UNIQUE KEY `ux_lei_monitor_chave` (`CHAVE`),
  KEY `ix_lei_monitor_situacao` (`SITUACAO`, `DATA_PUBLICACAO`),
  KEY `ix_lei_monitor_lei` (`CODLEGISLACAO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'lei_monitor_execucao' => "CREATE TABLE IF NOT EXISTS `lei_monitor_execucao` (
  `CODEXECUCAO` BIGINT NOT NULL AUTO_INCREMENT,
  `DATA_EDICAO` DATE NOT NULL,
  `FONTE` VARCHAR(20) NOT NULL DEFAULT 'DOU',
  `SECAO` VARCHAR(10) NULL,
  `SITUACAO` VARCHAR(20) NOT NULL,
  `ARTIGOS` INT NOT NULL DEFAULT 0,
  `ACHADOS` INT NOT NULL DEFAULT 0,
  `MENSAGEM` VARCHAR(1000) NULL,
  `EXECUTADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODEXECUCAO`),
  KEY `ix_lei_monitor_exec_data` (`DATA_EDICAO`, `SECAO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'vw_lei_monitor_achado' => "CREATE OR REPLACE VIEW `vw_lei_monitor_achado` AS SELECT * FROM `lei_monitor_achado`",
    'vw_lei_monitor_execucao' => "CREATE OR REPLACE VIEW `vw_lei_monitor_execucao` AS SELECT * FROM `lei_monitor_execucao`",
    'lei_monitor_fonte' => "CREATE TABLE IF NOT EXISTS `lei_monitor_fonte` (
  `CODFONTE` INT NOT NULL AUTO_INCREMENT,
  `CODIGO` VARCHAR(40) NOT NULL,
  `NOME` VARCHAR(150) NOT NULL,
  `ORGAO` VARCHAR(200) NULL,
  `AMBITO` VARCHAR(100) NULL,
  `UF` CHAR(2) NULL,
  `URL_SITE` VARCHAR(400) NULL,
  `URL_CADASTRO` VARCHAR(400) NULL,
  `REQUER_CADASTRO` TINYINT(1) NOT NULL DEFAULT 0,
  `TIPO_ACESSO` VARCHAR(20) NOT NULL DEFAULT 'PAGINA',
  `LEITOR` VARCHAR(30) NOT NULL DEFAULT 'A_DESENVOLVER',
  `USUARIO` VARCHAR(200) NULL,
  `SENHA_CIFRADA` VARCHAR(600) NULL,
  `RESPONSAVEL_CADASTRO` VARCHAR(150) NULL,
  `CADASTRADO_EM` DATE NULL,
  `VALIDADE_SENHA` DATE NULL,
  `SECOES` VARCHAR(100) NULL,
  `DIAS_LEITURA` TINYINT NOT NULL DEFAULT 2,
  `ATIVA` TINYINT(1) NOT NULL DEFAULT 0,
  `OBSERVACAO` VARCHAR(1000) NULL,
  `ULTIMA_LEITURA_EM` DATETIME NULL,
  `ULTIMO_RESULTADO` VARCHAR(1000) NULL,
  `ULTIMOS_ACHADOS` INT NULL,
  `ULTIMO_TESTE_EM` DATETIME NULL,
  `ULTIMO_TESTE_RESULTADO` VARCHAR(500) NULL,
  `ALTERADO_EM` DATETIME NULL,
  `ALTERADO_POR` VARCHAR(150) NULL,
  `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`CODFONTE`),
  UNIQUE KEY `ux_lei_monitor_fonte_codigo` (`CODIGO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'vw_lei_monitor_fonte' => "CREATE OR REPLACE VIEW `vw_lei_monitor_fonte` AS
SELECT `CODFONTE`, `CODIGO`, `NOME`, `ORGAO`, `AMBITO`, `UF`, `URL_SITE`, `URL_CADASTRO`, `REQUER_CADASTRO`, `TIPO_ACESSO`, `LEITOR`, `USUARIO`,
       CASE WHEN COALESCE(`SENHA_CIFRADA`, '') <> '' THEN 1 ELSE 0 END AS `TEM_SENHA`, `RESPONSAVEL_CADASTRO`, `CADASTRADO_EM`, `VALIDADE_SENHA`,
       `SECOES`, `DIAS_LEITURA`, `ATIVA`, `OBSERVACAO`, `ULTIMA_LEITURA_EM`, `ULTIMO_RESULTADO`, `ULTIMOS_ACHADOS`, `ULTIMO_TESTE_EM`, `ULTIMO_TESTE_RESULTADO`,
       `ALTERADO_EM`, `ALTERADO_POR`, `CRIADO_EM`
  FROM `lei_monitor_fonte`",
    // índice leve das leis para o serviço (sem o texto PADRAO, que é pesado)
    'vw_lei_monitor_indice' => "CREATE OR REPLACE VIEW `vw_lei_monitor_indice` AS
SELECT l.`CODLEGISLACAO`, l.`CODIGO`, l.`CODTIPO`, t.`DSCTIPO`, l.`NR`, l.`ANO`, l.`CODAMBITO`, a.`DSCAMBITO`, l.`situacao_da_lei` AS `SITUACAO_LEI`
  FROM `legislacao` l LEFT JOIN `tipos` t ON t.`CODTIPO` = l.`CODTIPO` LEFT JOIN `ambitos` a ON a.`CODAMBITO` = l.`CODAMBITO`",
];

try {
    $leg = GreenPortalDatabase::connect($env, $LEG, 'GLEGISLACAO');
    $leg->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ($ddl as $nome => $sql) {
        $existe = str_starts_with($nome, 'vw_') ? null : MigracaoCrud::existe($leg, $nome);
        if ($simular) { $rel['legislacao'][$nome] = $existe ? 'já existe (mantida)' : ($existe === null ? 'view será (re)criada' : 'será criada'); continue; }
        $leg->exec($sql);
        $rel['legislacao'][$nome] = $existe ? 'já existia (mantida)' : ($existe === null ? 'view (re)criada' : 'criada');
    }
    // fontes iniciais (sem credenciais; endereços conferidos em 10/12/2026)
    $F = static fn(string $cod, string $nome, string $orgao, string $amb, ?string $uf, string $site, string $cad, int $req, string $tipo, string $leitor, int $ativa, ?string $secoes, string $obs) =>
        ['CODIGO' => $cod, 'NOME' => $nome, 'ORGAO' => $orgao, 'AMBITO' => $amb, 'UF' => $uf, 'URL_SITE' => $site, 'URL_CADASTRO' => $cad, 'REQUER_CADASTRO' => $req,
         'TIPO_ACESSO' => $tipo, 'LEITOR' => $leitor, 'ATIVA' => $ativa, 'SECOES' => $secoes, 'OBSERVACAO' => $obs];
    $sem = 'Acesso público, sem cadastro. Leitor automático a desenvolver.';
    $fontes = [
        $F('DOU_INLABS', 'Diário Oficial da União (INLABS)', 'Imprensa Nacional', 'Federal', null, 'https://www.in.gov.br', 'https://inlabs.in.gov.br/', 1, 'INLABS', 'INLABS', 1, 'DO1,DO1E',
            'Edições completas do DOU em XML, gratuitas, mediante cadastro no INLABS. Cadastre o e-mail e a senha da conta aqui; sem eles o serviço registra SEM_CREDENCIAL.'),
        $F('LEXML', 'LexML Brasil', 'Senado Federal', 'Federal', null, 'https://www.lexml.gov.br', '', 0, 'API', 'A_DESENVOLVER', 0, null, 'Metadados de normas federais, estaduais e municipais (sem o texto). ' . $sem),
        $F('PLANALTO', 'Portal da Legislação (Planalto)', 'Presidência da República', 'Federal', null, 'https://www.planalto.gov.br/ccivil_03', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, 'Texto compilado de leis e decretos federais. ' . $sem),
        $F('MTE_NR', 'Normas Regulamentadoras (NR)', 'Ministério do Trabalho e Emprego', 'Federal', null, 'https://www.gov.br/trabalho-e-emprego/pt-br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, 'Texto vigente das NRs. As portarias que alteram as NRs já saem no DOU. ' . $sem),
        $F('CONAMA', 'Resoluções do CONAMA', 'Ministério do Meio Ambiente', 'Federal', null, 'https://conama.mma.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, 'As resoluções novas já saem no DOU. ' . $sem),
        $F('ABNT', 'ABNT Coleção (normas NBR)', 'ABNT', 'Federal', null, 'https://www.abntcolecao.com.br', 'https://www.abntcolecao.com.br', 1, 'ASSINATURA', 'A_DESENVOLVER', 0, null,
            'Normas técnicas NBR não saem no DOU. Acesso por assinatura paga (empresa, usuário e senha).'),
        $F('DOE_SP', 'Diário Oficial do Estado de São Paulo', 'Governo do Estado de São Paulo', 'Estadual - São Paulo', 'SP', 'https://www.doe.sp.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOC_SAO_PAULO', 'Diário Oficial da Cidade de São Paulo', 'Prefeitura de São Paulo', 'Municipal - São Paulo', 'SP', 'https://diariooficial.prefeitura.sp.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_PR', 'Diário Oficial do Estado do Paraná (DIOE)', 'Departamento de Imprensa Oficial do Estado', 'Estadual - Paraná', 'PR', 'https://www.parana.pr.gov.br/servicos/Administracao/Transparencia/Consultar-o-Diario-Oficial-do-Estado-DIOE-Epol8QoB', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, 'Endereço: página do serviço de consulta do Governo do Paraná. ' . $sem),
        $F('DOE_RJ', 'Diário Oficial do Estado do Rio de Janeiro', 'Imprensa Oficial do Estado do Rio de Janeiro (IOERJ)', 'Estadual - Rio de Janeiro', 'RJ', 'https://www.ioerj.com.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_MG', 'Diário Oficial de Minas Gerais (Jornal Minas Gerais)', 'Governo do Estado de Minas Gerais', 'Estadual - Minas Gerais', 'MG', 'https://www.jornalminasgerais.mg.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_BA', 'Diário Oficial do Estado da Bahia', 'Empresa Gráfica da Bahia (EGBA)', 'Estadual - Bahia', 'BA', 'https://dool.egba.ba.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_PE', 'Diário Oficial do Estado de Pernambuco', 'Companhia Editora de Pernambuco (CEPE)', 'Estadual - Pernambuco', 'PE', 'https://www.cepe.com.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_SC', 'Diário Oficial do Estado de Santa Catarina', 'Secretaria de Estado da Administração', 'Estadual - Santa Catarina', 'SC', 'https://www.doe.sea.sc.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_RS', 'Diário Oficial do Estado do Rio Grande do Sul', 'Governo do Estado do Rio Grande do Sul', 'Estadual - Rio Grande do Sul', 'RS', 'https://www.diariooficial.rs.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_GO', 'Diário Oficial do Estado de Goiás', 'Agência Brasil Central (ABC)', 'Estadual - Goiás', 'GO', 'https://diariooficial.abc.go.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_CE', 'Diário Oficial do Estado do Ceará', 'Governo do Estado do Ceará', 'Estadual - Ceará', 'CE', '', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, 'Endereço a confirmar. ' . $sem),
        $F('DODF', 'Diário Oficial do Distrito Federal (DODF)', 'Governo do Distrito Federal', 'Estadual - Distrito Federal', 'DF', 'https://www.dodf.df.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_AM', 'Diário Oficial do Estado do Amazonas', 'Imprensa Oficial do Estado do Amazonas (IOA)', 'Estadual - Amazonas', 'AM', 'https://imprensaoficial.am.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
        $F('DOE_SE', 'Diário Oficial do Estado de Sergipe', 'Imprensa Oficial de Sergipe (IOSE)', 'Estadual - Sergipe', 'SE', 'https://www.iose.se.gov.br', '', 0, 'PAGINA', 'A_DESENVOLVER', 0, null, $sem),
    ];
    $tabFonte = $simular ? MigracaoCrud::existe($leg, 'lei_monitor_fonte') : true;
    foreach ($fontes as $f) {
        $ja = $tabFonte && MigracaoCrud::primeiro($leg, 'lei_monitor_fonte', ['CODIGO' => $f['CODIGO']]);
        $txt = $f['NOME'] . ($f['ATIVA'] ? ' (ativa)' : '');
        if ($ja) { $rel['fontes'][$f['CODIGO']] = 'já existe (mantida)'; continue; }
        $rel['fontes'][$f['CODIGO']] = ($simular ? 'será incluída: ' : 'incluída: ') . $txt;
        if (!$simular) MigracaoCrud::inserir($leg, 'lei_monitor_fonte', array_filter($f + ['ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => 'migração 481'], static fn($v) => $v !== null && $v !== ''));
    }
    foreach (['sp_crud_insert', 'sp_crud_update', 'sp_crud_select'] as $sp) {
        $n = (int)$leg->query("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = " . $leg->quote($sp))->fetchColumn();
        if ($n === 0) $rel['avisos'][] = "$sp não existe em $LEG (o serviço grava por ela)";
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['legislacao']['erro'] = $e->getMessage(); }

try {
    $u = GreenPortalDatabase::connect($env, $UNI, 'GUNIVERSAL');
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $servico = ['codigo' => 'LEI_MONITOR', 'nome' => 'Acompanhamento das leis (DOU)', 'trilha' => 3, 'ordem' => 50, 'ativo' => 1, 'script' => 'scripts/lei-monitor-worker.php',
        'argumentos' => null, 'intervalo_min' => 1440, 'horario' => '07:35:00', 'dias_semana' => null, 'janela_inicio' => null, 'janela_fim' => null, 'limite_seg' => 3600,
        'descricao' => 'Lê o Diário Oficial da União do dia e do anterior (INLABS) e registra alterações, revogações e normas novas das leis do catálogo para o ADMINISTRADOR confirmar (migração 481).'];
    $txt = 'trilha 3, 1 vez ao dia às 07:35';
    if (!MigracaoCrud::existe($u, 'orq_servicos')) $rel['avisos'][] = 'orq_servicos não existe (migração 352): o serviço LEI_MONITOR não foi cadastrado.';
    elseif (MigracaoCrud::primeiro($u, 'orq_servicos', ['codigo' => 'LEI_MONITOR'])) $rel['universal']['orq_servicos'] = 'LEI_MONITOR já cadastrado (mantido)';
    elseif ($simular) $rel['universal']['orq_servicos'] = "LEI_MONITOR será cadastrado ($txt)";
    else {
        MigracaoCrud::inserir($u, 'orq_servicos', array_intersect_key($servico, array_flip(MigracaoCrud::colunas($u, 'orq_servicos'))));
        $rel['universal']['orq_servicos'] = "LEI_MONITOR cadastrado ($txt)";
    }
    if (!is_file(dirname(__DIR__) . '/scripts/lei-monitor-worker.php')) $rel['avisos'][] = 'scripts/lei-monitor-worker.php não encontrado';
} catch (Throwable $e) { $rel['ok'] = false; $rel['universal']['erro'] = $e->getMessage(); }

// menu Manutenção Legal › Fontes de acompanhamento das leis (depois de Levantamento por planilha) e ajuda
try {
    $cat = new MenuCatalogoService($env); $um = $cat->universal();
    $ref = MigracaoCrud::primeiro($um, 'menus', ['codigo' => 'LEGISLACAO_LEVANTAMENTO_PLANILHA']) ?? MigracaoCrud::primeiro($um, 'menus', ['codigo' => 'LEGISLACAO_PERGUNTAS_APLICAB']);
    if (!$ref) throw new RuntimeException('menu de referência (LEGISLACAO_LEVANTAMENTO_PLANILHA) não existe no universal');
    $dados = ['codmenu_pai' => (int)$ref['codmenu_pai'], 'modulo' => $ref['modulo'] ?? 'MANUTENCAO_LEGAL', 'codigo' => 'LEGISLACAO_MONITOR_FONTES', 'label' => 'Fontes de acompanhamento das leis',
        'label_pt' => 'Fontes de acompanhamento das leis', 'label_en' => 'Law monitoring sources', 'label_es' => 'Fuentes de seguimiento de leyes', 'url' => '/principal/manutencaolegal_lei_monitor_fontes.php',
        'nivel' => (int)($ref['nivel'] ?? 2), 'ordem' => (int)($ref['ordem'] ?? 68) + 1, 'icone' => 'bi-broadcast', 'ativo' => 1];
    $existe = MigracaoCrud::primeiro($um, 'menus', ['codigo' => 'LEGISLACAO_MONITOR_FONTES']);
    if ($simular) $rel['menu'] = $existe ? 'já existe' : 'será criado em Manutenção Legal, depois de Levantamento por planilha';
    else { $g = $cat->gravar($dados, $existe ? (int)$existe['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)'; }
    $tit = ['Fontes de acompanhamento das leis', 'Law monitoring sources', 'Fuentes de seguimiento de leyes'];
    $txt = [
        '<p>Cadastro dos <strong>órgãos e canais</strong> que o GreenPortal consulta para saber se uma lei mudou, foi revogada ou se saiu norma nova (Diário Oficial da União, diários oficiais dos estados, LexML, ABNT...). Só o administrador usa.</p><ul><li><strong>Endereço do cadastro</strong>: onde se cria a conta no órgão (ex.: <em>https://inlabs.in.gov.br/</em> para o DOU). Crie a conta lá e informe aqui o usuário/e-mail e a senha.</li><li><strong>Senha</strong>: gravada cifrada; a tela nunca mostra. Em branco ao salvar mantém a atual.</li><li><strong>Testar acesso</strong>: faz o login no órgão (hoje, no INLABS) e mostra o resultado.</li><li><strong>Ativa</strong>: o serviço diário (Agendador do Windows, 07:35) só lê fontes ativas com leitor pronto. O que ele encontra vira pendência para o administrador confirmar.</li><li><strong>Leitor</strong>: INLABS está pronto; as demais fontes ficam cadastradas para consulta e ganham leitor nas próximas etapas.</li></ul>',
        '<p>Register of the <strong>agencies and channels</strong> GreenPortal checks to know whether a law changed, was revoked or a new rule was issued (Federal Official Gazette, state gazettes, LexML, ABNT...). Administrator only.</p><ul><li><strong>Registration address</strong>: where the account is created at the agency (e.g. <em>https://inlabs.in.gov.br/</em> for the DOU). Create the account there and enter the user/e-mail and password here.</li><li><strong>Password</strong>: stored encrypted; never shown. Blank on save keeps the current one.</li><li><strong>Test access</strong>: logs in at the agency (today, INLABS) and shows the result.</li><li><strong>Active</strong>: the daily service (Windows Task Scheduler, 07:35) only reads active sources with a ready reader. What it finds becomes a pending item for the administrator to confirm.</li><li><strong>Reader</strong>: INLABS is ready; the other sources are registered for reference and get a reader in the next steps.</li></ul>',
        '<p>Registro de los <strong>órganos y canales</strong> que GreenPortal consulta para saber si una ley cambió, fue derogada o salió una norma nueva (Diario Oficial de la Unión, diarios oficiales de los estados, LexML, ABNT...). Solo el administrador.</p><ul><li><strong>Dirección del registro</strong>: donde se crea la cuenta en el órgano (ej.: <em>https://inlabs.in.gov.br/</em> para el DOU). Cree la cuenta allí e informe aquí el usuario/e-mail y la contraseña.</li><li><strong>Contraseña</strong>: grabada cifrada; nunca se muestra. En blanco al guardar mantiene la actual.</li><li><strong>Probar acceso</strong>: hace el login en el órgano (hoy, INLABS) y muestra el resultado.</li><li><strong>Activa</strong>: el servicio diario (Programador de tareas de Windows, 07:35) solo lee fuentes activas con lector listo. Lo que encuentra queda pendiente para que el administrador confirme.</li><li><strong>Lector</strong>: INLABS está listo; las demás fuentes quedan registradas para consulta y tendrán lector en las próximas etapas.</li></ul>',
    ];
    if (MigracaoCrud::existe($um, 'ajuda_transacoes')) {
        $a = MigracaoCrud::primeiro($um, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_FONTES']);
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'já existe (será atualizada)' : 'será incluída';
        elseif ($a) { MigracaoCrud::atualizar($um, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_FONTES'], $d); $rel['ajuda'] = 'atualizada'; }
        else { MigracaoCrud::inserir($um, 'ajuda_transacoes', ['transacao' => 'LEGISLACAO_MONITOR_FONTES'] + $d); $rel['ajuda'] = 'incluída'; }
    }
    if (!is_file(dirname(__DIR__) . '/principal/manutencaolegal_lei_monitor_fontes.php')) $rel['avisos'][] = 'principal/manutencaolegal_lei_monitor_fontes.php não encontrado';
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro_menu'] = $e->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
