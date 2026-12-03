<?php
declare(strict_types=1);

/**
 * Regras de e-mail personalizadas — catálogo de fontes de dados (migração 428.6, 28/11/2026; decisões do usuário: só o ADMINISTRADOR
 * cria; 11 fontes na primeira versão; comparar com outro campo já na primeira versão).
 *
 * O administrador monta a regra escolhendo uma FONTE e linhas de condição "campo × operador × valor"; o valor pode ser fixo, uma data
 * relativa a hoje (hoje ± N dias) ou outro campo da mesma fonte (± N dias). O usuário nunca escreve SQL:
 *   vw_email_fonte_<codigo> ... uma view por fonte, com REGISTRO, TITULO, LINK e os campos com nome amigável (só os que existem no banco);
 *   email_fontes / email_fontes_campos ... o catálogo (rótulo, tipo e ordem de cada campo) — a "lista branca" da procedure;
 *   sp_email_personalizada_cand(regra) ... monta a consulta da regra a partir da definição gravada (JSON), só com campos do catálogo,
 *                                          operadores conhecidos e valores entre aspas (QUOTE), e cria tmp_email_cand como a prévia usa.
 * Tipos de campo: T texto, N número, D data, L texto com lista de valores, U usuário (destinatário), G grupo do portal, P lista de distribuição.
 */
final class EmailsFontes
{
    public const TIPOS = ['T' => 'Texto', 'N' => 'Número', 'D' => 'Data', 'L' => 'Lista', 'U' => 'Usuário', 'G' => 'Grupo', 'P' => 'Lista de distribuição'];
    public const OPERADORES = ['EQ' => 'igual a', 'NE' => 'diferente de', 'LT' => 'menor que', 'LE' => 'menor ou igual a', 'GT' => 'maior que', 'GE' => 'maior ou igual a',
        'CONTEM' => 'contém', 'COMECA' => 'começa com', 'LISTA' => 'está na lista', 'NAO_LISTA' => 'não está na lista', 'VAZIO' => 'está vazio', 'NAO_VAZIO' => 'não está vazio'];

    private static function q(string $n): string { return '`' . str_replace('`', '``', $n) . '`'; }

    private static function colunas(PDO $pdo, string $banco, string $tabela): array
    {
        $s = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND LOWER(TABLE_NAME) = LOWER(?)');
        $s->execute([$banco, $tabela]); $c = []; foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $x) $c[strtolower((string)$x)] = (string)$x; $s->closeCursor();
        return $c;
    }

    /**
     * Definição das fontes: codigo => [rótulo, módulo, tabelas (alias => tabela), FROM, registro, título, link, campos].
     * Campo: [nome, rótulo, tipo, expressão, colunas exigidas ("alias.coluna"), no detalhe por padrão?]. Expressão com {alias.coluna}
     * vira a coluna real; campo cuja coluna não existe no banco fica de fora.
     */
    public static function definicoes(): array
    {
        $U = static fn(string $c): string => "(SELECT COALESCE(NULLIF(TRIM(uu.nome), ''), uu.userid) FROM usuarios uu WHERE uu.codusuario = $c LIMIT 1)";
        $UN = static fn(string $c): string => "(SELECT un.DSCUNIDADE FROM unidades un WHERE un.CODUNIDADE = $c LIMIT 1)";
        return [
            'LICENCAS' => ['Licenças', 'LICENCAS', ['l' => 'li_licencas'], 'li_licencas l', '{l.CODLICENCA}', "COALESCE(NULLIF(TRIM({l.DSCLICENCA}), ''), CONCAT('Licença ', {l.CODLICENCA}))", "'/principal/manutencaolegal_licencas.php'", [
                ['LICENCA', 'Licença', 'T', '{l.DSCLICENCA}', ['l.DSCLICENCA'], 0],
                ['UNIDADE', 'Unidade', 'T', $UN('{l.codunidade}'), ['l.codunidade'], 1],
                ['NUMERO', 'Número da licença', 'T', '{l.NUMERO_LICENCA}', ['l.NUMERO_LICENCA'], 1],
                ['ORGAO', 'Órgão emissor', 'T', '{l.ORGAO_EMISSOR}', ['l.ORGAO_EMISSOR'], 1],
                ['DATA_VALIDADE', 'Data de validade', 'D', '{l.DATA_VALIDADE}', ['l.DATA_VALIDADE'], 1],
                ['DATA_REACAO', 'Data de reação', 'D', '{l.DATA_REACAO}', ['l.DATA_REACAO'], 1],
                ['DATA_PROTOCOLO', 'Data de protocolo', 'D', '{l.data_protocolo}', ['l.data_protocolo'], 0],
                ['EM_PROTOCOLO', 'Em protocolo', 'L', "IF({l.emprotocolo} = 'S', 'Sim', 'Não')", ['l.emprotocolo'], 1],
                ['NUMERO_PROTOCOLO', 'Número do protocolo', 'T', '{l.NUMERO_PROTOCOLO}', ['l.NUMERO_PROTOCOLO'], 0],
                ['ARQUIVADA', 'Arquivada', 'L', "IF({l.ARQUIVADA} = 'S', 'Sim', 'Não')", ['l.ARQUIVADA'], 0],
                ['SEM_VALIDADE', 'Validade inexistente', 'L', "IF({l.VALIDADE_INEXISTENTE} = 'S', 'Sim', 'Não')", ['l.VALIDADE_INEXISTENTE'], 0],
                ['OBSERVACAO', 'Observação', 'T', 'LEFT({l.observacao}, 500)', ['l.observacao'], 0],
                ['RESPONSAVEL_NOME', 'Responsável', 'T', $U('{l.codusuario}'), ['l.codusuario'], 1],
                ['RESPONSAVEL', 'Responsável pela licença', 'U', '{l.codusuario}', ['l.codusuario'], 0],
                ['GRUPO_VALIDADE', 'Grupo da validade', 'G', '{l.codgrupo_validade}', ['l.codgrupo_validade'], 0],
                ['GRUPO_REACAO', 'Grupo da reação', 'G', '{l.codgrupo_reacao}', ['l.codgrupo_reacao'], 0],
                ['GRUPO_PROTOCOLO', 'Grupo do protocolo', 'G', '{l.codgrupo_protocolo}', ['l.codgrupo_protocolo'], 0],
                ['LISTA', 'Lista de distribuição da licença', 'P', '{l.codlista}', ['l.codlista'], 0],
            ]],
            'LIC_ACOES' => ['Ações de condicionantes', 'LICENCAS', ['a' => 'li_planodeacao', 'k' => 'li_condicionantes', 'l' => 'li_licencas'],
                'li_planodeacao a JOIN li_condicionantes k ON k.CODCONDICIONANTE = a.CODCONDICIONANTE JOIN li_licencas l ON l.CODLICENCA = k.CODLICENCA',
                "CONCAT({l.CODLICENCA}, ':', {a.CODPLANOACAO})", "CONCAT(COALESCE(NULLIF(TRIM({l.DSCLICENCA}), ''), 'Licença'), ' — ', LEFT(COALESCE({a.ACAO}, ''), 80))", "'/principal/manutencaolegal_licencas.php'", [
                ['ACAO', 'Ação', 'T', 'LEFT({a.ACAO}, 500)', ['a.ACAO'], 1],
                ['CONDICIONANTE', 'Condicionante', 'T', 'LEFT({k.DSCCONDICIONANTE}, 500)', ['k.DSCCONDICIONANTE'], 1],
                ['LICENCA', 'Licença', 'T', '{l.DSCLICENCA}', ['l.DSCLICENCA'], 0],
                ['DATA_INICIAL', 'Data inicial', 'D', '{a.DATAINICIAL}', ['a.DATAINICIAL'], 1],
                ['DATA_FINAL', 'Data final', 'D', '{a.DATAFINAL}', ['a.DATAFINAL'], 1],
                ['STATUS', 'Status (%)', 'N', 'COALESCE({a.STATUS}, 0)', ['a.STATUS'], 1],
                ['DATA_VALIDADE', 'Data de validade da licença', 'D', '{l.DATA_VALIDADE}', ['l.DATA_VALIDADE'], 0],
                ['LIC_ARQUIVADA', 'Licença arquivada', 'L', "IF({l.ARQUIVADA} = 'S', 'Sim', 'Não')", ['l.ARQUIVADA'], 0],
                ['LIC_SEM_VALIDADE', 'Licença com validade inexistente', 'L', "IF({l.VALIDADE_INEXISTENTE} = 'S', 'Sim', 'Não')", ['l.VALIDADE_INEXISTENTE'], 0],
                ['RESPONSAVEL_NOME', 'Responsável pela ação', 'T', $U('{a.CODUSUARIO}'), ['a.CODUSUARIO'], 1],
                ['RESPONSAVEL', 'Responsável pela ação', 'U', '{a.CODUSUARIO}', ['a.CODUSUARIO'], 0],
                ['RESPONSAVEL_LICENCA', 'Responsável pela licença', 'U', '{l.codusuario}', ['l.codusuario'], 0],
                ['RESPONSAVEL_CONDICIONANTE', 'Responsável pela condicionante', 'U', '{k.CODUSUARIO}', ['k.CODUSUARIO'], 0],
                ['LISTA', 'Lista de distribuição da licença', 'P', '{l.codlista}', ['l.codlista'], 0],
            ]],
            'FO_DOCUMENTOS' => ['Documentos do fornecedor', 'HOMOLOGACAO', ['k' => 'fo_fornecedorxcriterios', 'f' => 'fo_fornecedores', 'c' => 'fo_criteriofornecedores'],
                'fo_fornecedorxcriterios k JOIN fo_fornecedores f ON f.codfornecedor = k.codfornecedor LEFT JOIN fo_criteriofornecedores c ON c.codcriteriofornecedor = k.codcriterio',
                '{k.codfornecedorxcriterios}', "CONCAT(COALESCE(NULLIF(TRIM({f.nomefantasia}), ''), NULLIF(TRIM({f.razaosocial}), ''), 'Fornecedor'), ' — ', COALESCE(NULLIF(TRIM({c.DSCRITERIO}), ''), 'documento'))",
                "CONCAT('/principal/homologacaofornecedor_fornecedor.php?codigo=', {f.codfornecedor})", [
                ['FORNECEDOR', 'Fornecedor (nome fantasia)', 'T', '{f.nomefantasia}', ['f.nomefantasia'], 0],
                ['RAZAO_SOCIAL', 'Razão social', 'T', '{f.razaosocial}', ['f.razaosocial'], 1],
                ['UNIDADE', 'Unidade', 'T', $UN('{f.codunidade}'), ['f.codunidade'], 1],
                ['DOCUMENTO', 'Documento', 'T', '{c.DSCRITERIO}', ['c.DSCRITERIO'], 1],
                ['DATA_VALIDADE', 'Data de validade', 'D', '{k.datadevalidade}', ['k.datadevalidade'], 1],
                ['DIAS_REACAO', 'Reação (dias antes da validade)', 'N', 'COALESCE({k.datadereacao}, 0)', ['k.datadereacao'], 1],
                ['DATA_REACAO_CALC', 'Data de reação (validade − dias de reação)', 'D', 'IF(COALESCE({k.datadereacao}, 0) > 0, {k.datadevalidade} - INTERVAL {k.datadereacao} DAY, NULL)', ['k.datadevalidade', 'k.datadereacao'], 0],
                ['SITUACAO', 'Situação da documentação', 'L', '{k.situacao}', ['k.situacao'], 1],
                ['INCLUIDO_CONTRATO', 'Incluído no contrato', 'L', '{k.incluidocontrato}', ['k.incluidocontrato'], 1],
                ['EM_PROTOCOLO', 'Em protocolo', 'L', "IF({k.emprotocolo} = 'S', 'Sim', 'Não')", ['k.emprotocolo'], 0],
                ['OBSERVACAO', 'Observação', 'T', 'LEFT({k.observacao}, 500)', ['k.observacao'], 1],
                ['FORNECEDOR_ATIVO', 'Fornecedor ativo', 'L', "COALESCE({f.ativadofor}, 'Sim')", ['f.ativadofor'], 0],
                ['RESPONSAVEL_EMPRESA_NOME', 'Responsável pelo critério', 'T', $U('{k.codusuario}'), ['k.codusuario'], 1],
                ['RESPONSAVEL_FORNECEDOR_NOME', 'Responsável do fornecedor', 'T', $U('{k.codusuario_fornecedor}'), ['k.codusuario_fornecedor'], 1],
                ['RESPONSAVEL_EMPRESA', 'Responsável da empresa pelo documento', 'U', '{k.codusuario}', ['k.codusuario'], 0],
                ['USUARIO_FORNECEDOR', 'Usuário do fornecedor pelo documento', 'U', '{k.codusuario_fornecedor}', ['k.codusuario_fornecedor'], 0],
                ['RESPONSAVEL_FORNECEDOR', 'Responsável pelo fornecedor', 'U', '{f.codusuario_responsavel_fornecedor}', ['f.codusuario_responsavel_fornecedor'], 0],
            ]],
            'FO_FUNC_DOCUMENTOS' => ['Documentos do funcionário', 'HOMOLOGACAO', ['k' => 'fo_funcionarioxtiposxcriterios', 'n' => 'fo_funcionarios', 'c' => 'fo_criteriofuncionarios', 'f' => 'fo_fornecedores'],
                'fo_funcionarioxtiposxcriterios k JOIN fo_funcionarios n ON n.CODFUNCIONARIO = k.codfuncionario LEFT JOIN fo_criteriofuncionarios c ON c.codcriteriofuncionario = k.codcriteriofuncionario LEFT JOIN fo_fornecedores f ON f.codfornecedor = n.CODFORNECEDOR',
                '{k.codigo}', "CONCAT(COALESCE(NULLIF(TRIM({n.NOME}), ''), 'Funcionário'), ' — ', COALESCE(NULLIF(TRIM({c.DSCRITERIO}), ''), 'documento'))",
                "CONCAT('/principal/homologacaofornecedor_funcionario.php?codigo=', {n.CODFUNCIONARIO})", [
                ['FUNCIONARIO', 'Funcionário', 'T', '{n.NOME}', ['n.NOME'], 1],
                ['RAZAO_SOCIAL', 'Razão social do fornecedor', 'T', '{f.razaosocial}', ['f.razaosocial'], 1],
                ['DOCUMENTO', 'Documento', 'T', '{c.DSCRITERIO}', ['c.DSCRITERIO'], 1],
                ['ATENDE', 'Atende ao critério', 'L', '{k.atendeaocriterio}', ['k.atendeaocriterio'], 1],
                ['DATA_VALIDADE', 'Data de validade', 'D', '{k.datadevalidade}', ['k.datadevalidade'], 1],
                ['DIAS_REACAO', 'Reação (dias antes da validade)', 'N', 'COALESCE({k.datadereacao}, 0)', ['k.datadereacao'], 0],
                ['DATA_REACAO_CALC', 'Data de reação (validade − dias de reação)', 'D', 'IF(COALESCE({k.datadereacao}, 0) > 0, {k.datadevalidade} - INTERVAL {k.datadereacao} DAY, NULL)', ['k.datadevalidade', 'k.datadereacao'], 0],
                ['SITUACAO', 'Situação da documentação', 'L', '{k.situacao}', ['k.situacao'], 1],
                ['OBSERVACAO', 'Observação', 'T', 'LEFT({k.observacao}, 500)', ['k.observacao'], 0],
                ['FUNCIONARIO_ATIVO', 'Funcionário ativo', 'L', "IF(COALESCE({n.ativo}, 1) <> 0, 'Sim', 'Não')", ['n.ativo'], 0],
                ['RESPONSAVEL_FORNECEDOR_NOME', 'Responsável do fornecedor', 'T', $U('{k.codusuario_responsavel_fornecedor}'), ['k.codusuario_responsavel_fornecedor'], 1],
                ['RESPONSAVEL_EMPRESA', 'Responsável da empresa pelo documento', 'U', '{k.codusuario}', ['k.codusuario'], 0],
                ['RESPONSAVEL_FORNECEDOR', 'Responsável do fornecedor pelo documento', 'U', '{k.codusuario_responsavel_fornecedor}', ['k.codusuario_responsavel_fornecedor'], 0],
            ]],
            'FORNECEDORES' => ['Fornecedores', 'HOMOLOGACAO', ['f' => 'fo_fornecedores'], 'fo_fornecedores f', '{f.codfornecedor}',
                "COALESCE(NULLIF(TRIM({f.nomefantasia}), ''), NULLIF(TRIM({f.razaosocial}), ''), CONCAT('Fornecedor ', {f.codfornecedor}))", "CONCAT('/principal/homologacaofornecedor_fornecedor.php?codigo=', {f.codfornecedor})", [
                ['RAZAO_SOCIAL', 'Razão social', 'T', '{f.razaosocial}', ['f.razaosocial'], 1],
                ['NOME_FANTASIA', 'Nome fantasia', 'T', '{f.nomefantasia}', ['f.nomefantasia'], 0],
                ['CNPJ', 'CNPJ/CPF', 'T', '{f.cnpj_cpf}', ['f.cnpj_cpf'], 1],
                ['UNIDADE', 'Unidade', 'T', $UN('{f.codunidade}'), ['f.codunidade'], 1],
                ['ATIVO', 'Ativo', 'L', '{f.ativadofor}', ['f.ativadofor'], 0],
                ['DATA_AVALIACAO', 'Data da avaliação', 'D', '{f.data_da_avaliacao}', ['f.data_da_avaliacao'], 1],
                ['DATA_PROXIMA_AVALIACAO', 'Data da próxima avaliação', 'D', '{f.data_da_proxima_avaliacao}', ['f.data_da_proxima_avaliacao'], 1],
                ['NIVEL_SERVICO', 'Nível de serviço', 'L', '{f.nivel_de_servicao}', ['f.nivel_de_servicao'], 0],
                ['CIDADE', 'Cidade', 'T', '{f.cidade}', ['f.cidade'], 0],
                ['ESTADO', 'Estado', 'L', '{f.estado}', ['f.estado'], 0],
                ['TRABALHA_INSTALACAO', 'Trabalha nas instalações', 'L', '{f.trabalha_instalacao_fornecedor}', ['f.trabalha_instalacao_fornecedor'], 0],
                ['RESPONSAVEL_NOME', 'Responsável pelo fornecedor', 'T', $U('{f.codusuario_responsavel_fornecedor}'), ['f.codusuario_responsavel_fornecedor'], 1],
                ['RESPONSAVEL', 'Responsável pelo fornecedor', 'U', '{f.codusuario_responsavel_fornecedor}', ['f.codusuario_responsavel_fornecedor'], 0],
                ['RESPONSAVEL_INTEGRACAO', 'Responsável pela integração', 'U', '{f.codusuario_responsavel_integracao}', ['f.codusuario_responsavel_integracao'], 0],
            ]],
            'FUNCIONARIOS' => ['Funcionários de fornecedores', 'HOMOLOGACAO', ['n' => 'fo_funcionarios', 'f' => 'fo_fornecedores'], 'fo_funcionarios n LEFT JOIN fo_fornecedores f ON f.codfornecedor = n.CODFORNECEDOR',
                '{n.CODFUNCIONARIO}', "COALESCE(NULLIF(TRIM({n.NOME}), ''), CONCAT('Funcionário ', {n.CODFUNCIONARIO}))", "CONCAT('/principal/homologacaofornecedor_funcionario.php?codigo=', {n.CODFUNCIONARIO})", [
                ['FUNCIONARIO', 'Funcionário', 'T', '{n.NOME}', ['n.NOME'], 0],
                ['RAZAO_SOCIAL', 'Razão social do fornecedor', 'T', '{f.razaosocial}', ['f.razaosocial'], 1],
                ['DATA_VALIDADE', 'Data de validade', 'D', '{n.DATA_VALIDADE}', ['n.DATA_VALIDADE'], 1],
                ['DATA_INICIO', 'Data de início', 'D', '{n.data_de_inicio}', ['n.data_de_inicio'], 0],
                ['INTEGRACAO', 'Integração', 'L', '{n.INTEGRACAO}', ['n.INTEGRACAO'], 1],
                ['SITUACAO', 'Situação', 'L', '{n.status}', ['n.status'], 1],
                ['SETOR', 'Setor', 'T', '{n.setor}', ['n.setor'], 0],
                ['ATIVO', 'Ativo', 'L', '{n.ativo}', ['n.ativo'], 0],
                ['RESPONSAVEL_FORNECEDOR', 'Responsável pelo fornecedor', 'U', '{f.codusuario_responsavel_fornecedor}', ['f.codusuario_responsavel_fornecedor'], 0],
                ['RESPONSAVEL_INTEGRACAO', 'Responsável pela integração', 'U', '{f.codusuario_responsavel_integracao}', ['f.codusuario_responsavel_integracao'], 0],
            ]],
            'LEGAL_SITUACAO' => ['Requisitos legais (situação)', 'LEGAL', ['s' => 'legislacaoxsituacao'], 'legislacaoxsituacao s', '{s.codsituacao}',
                "CONCAT('Requisito legal ', {s.codlegislacao})", "'/principal/modulolegal_requisitoslegais.php'", [
                ['REQUISITO', 'Requisito (código)', 'N', '{s.codlegislacao}', ['s.codlegislacao'], 0],
                ['SITUACAO', 'Situação quanto ao cumprimento', 'L', '{s.dscsituacao}', ['s.dscsituacao'], 1],
                ['SITUACAO_PREENCHIDA', 'Situação preenchida', 'L', "IF(COALESCE(TRIM({s.dscsituacao}), '') IN ('', '-'), 'Não', 'Sim')", ['s.dscsituacao'], 0],
                ['ATENDIDO', 'Atendido', 'L', '{s.atendido}', ['s.atendido'], 1],
                ['DATA_AVALIACAO', 'Data da avaliação', 'D', '{s.data_de_avaliacao}', ['s.data_de_avaliacao'], 1],
                ['DATA_VENCIMENTO_AVALIACAO', 'Vencimento da avaliação', 'D', '{s.data_de_vencimento_avaliacao}', ['s.data_de_vencimento_avaliacao'], 1],
                ['UNIDADE', 'Unidade', 'T', $UN('{s.codunidade}'), ['s.codunidade'], 1],
                ['RESPONSAVEL_NOME', 'Responsável pela situação', 'T', $U('{s.codusuario}'), ['s.codusuario'], 1],
                ['RESPONSAVEL', 'Responsável pela situação', 'U', '{s.codusuario}', ['s.codusuario'], 0],
            ]],
            'LEGAL_PLANOS' => ['Planos de ação dos requisitos legais', 'LEGAL', ['a' => 'planodeacao'], 'planodeacao a', '{a.codplanoacao}',
                "CONCAT('Plano de ação do requisito — ', LEFT(COALESCE({a.acao}, ''), 80))", "'/principal/modulolegal_requisitoslegais.php'", [
                ['ACAO', 'Ação', 'T', 'LEFT({a.acao}, 500)', ['a.acao'], 1],
                ['DATA_INICIAL', 'Data inicial', 'D', '{a.datainicial}', ['a.datainicial'], 1],
                ['DATA_FINAL', 'Data final', 'D', '{a.datafinal}', ['a.datafinal'], 1],
                ['STATUS', 'Status (%)', 'N', 'COALESCE({a.status}, 0)', ['a.status'], 1],
                ['RESPONSAVEL_NOME', 'Responsável pela ação', 'T', $U('{a.codusuario}'), ['a.codusuario'], 1],
                ['RESPONSAVEL', 'Responsável pela ação', 'U', '{a.codusuario}', ['a.codusuario'], 0],
            ]],
            'NC_OCORRENCIAS' => ['Não conformidades', 'NC', ['o' => 'nc_indicacao_ocorrencia'], 'nc_indicacao_ocorrencia o', '{o.CODOCORRENCIA}',
                "CONCAT('NC ', COALESCE(NULLIF(TRIM({o.NRANO}), ''), {o.CODOCORRENCIA}), IF(COALESCE({o.IDENTIFICACAO}, '') = '', '', CONCAT(' — ', LEFT({o.IDENTIFICACAO}, 80))))",
                "CONCAT('/principal/naoconformidades_ocorrencia.php?codigo=', {o.CODOCORRENCIA})", [
                ['IDENTIFICACAO', 'Identificação', 'T', 'LEFT({o.IDENTIFICACAO}, 500)', ['o.IDENTIFICACAO'], 1],
                ['ETAPA', 'Etapa', 'L', '{o.ETAPA}', ['o.ETAPA'], 1],
                ['SITUACAO', 'Situação', 'L', '{o.SITUACAO}', ['o.SITUACAO'], 0],
                ['TIPO', 'Tipo de NC', 'L', '(SELECT t.DSCTIPONAOCONFORMIDADE FROM nc_tipo_de_naoconformidade t WHERE t.CODTIPONAOCONFORMIDADE = {o.CODTIPONAOCONFORMIDADE} LIMIT 1)', ['o.CODTIPONAOCONFORMIDADE'], 1],
                ['DATA_OCORRENCIA', 'Data da ocorrência', 'D', '{o.DATA_OCORRENCIA}', ['o.DATA_OCORRENCIA'], 1],
                ['DATA_CONCLUSAO_PREVISTA', 'Data de conclusão prevista', 'D', '{o.DATA_DE_CONCLUSAO_PREVISTA}', ['o.DATA_DE_CONCLUSAO_PREVISTA'], 1],
                ['DATA_CRIACAO', 'Data de criação', 'D', '{o.data_de_criacao}', ['o.data_de_criacao'], 0],
                ['DATA_ENVIO_EFICACIA', 'Data do envio à eficácia', 'D', '{o.data_de_envia_analise_eficacia}', ['o.data_de_envia_analise_eficacia'], 0],
                ['UNIDADE', 'Unidade', 'T', $UN('{o.codunidade}'), ['o.codunidade'], 1],
                ['FORNECEDOR', 'Fornecedor', 'T', '(SELECT ff.razaosocial FROM fo_fornecedores ff WHERE ff.codfornecedor = {o.CODFORNECEDOR} LIMIT 1)', ['o.CODFORNECEDOR'], 0],
                ['GESTOR_NOME', 'Gestor', 'T', $U('{o.CODUSUARIO_GESTOR}'), ['o.CODUSUARIO_GESTOR'], 1],
                ['RESPONSAVEL_NOME', 'Responsável pela análise', 'T', $U('{o.CODUSUARIO_RESPONSAVEL}'), ['o.CODUSUARIO_RESPONSAVEL'], 1],
                ['EMITENTE', 'Emitente', 'U', '{o.CODUSUARIO_EMISSOR}', ['o.CODUSUARIO_EMISSOR'], 0],
                ['GESTOR', 'Gestor', 'U', '{o.CODUSUARIO_GESTOR}', ['o.CODUSUARIO_GESTOR'], 0],
                ['RESPONSAVEL', 'Responsável pela análise', 'U', '{o.CODUSUARIO_RESPONSAVEL}', ['o.CODUSUARIO_RESPONSAVEL'], 0],
                ['LISTA', 'Lista de distribuição da NC', 'P', '{o.listadedistribuicao}', ['o.listadedistribuicao'], 0],
            ]],
            'NC_ACOES' => ['Ações das não conformidades', 'NC', ['p' => 'nc_planodeacao', 'c' => 'nc_causas', 'o' => 'nc_indicacao_ocorrencia'],
                'nc_planodeacao p LEFT JOIN nc_causas c ON c.CODCAUSA = p.CODCAUSA JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = COALESCE(p.CODOCORRENCIA, c.CODOCORRENCIA)',
                "CONCAT({o.CODOCORRENCIA}, ':', {p.CODPLANOACAO})", "CONCAT('NC ', COALESCE(NULLIF(TRIM({o.NRANO}), ''), {o.CODOCORRENCIA}), ' — ', LEFT(COALESCE({p.ACAO}, ''), 80))",
                "CONCAT('/principal/naoconformidades_ocorrencia.php?codigo=', {o.CODOCORRENCIA}, '&aba=analise')", [
                ['ACAO', 'Ação', 'T', 'LEFT({p.ACAO}, 500)', ['p.ACAO'], 1],
                ['DATA_INICIAL', 'Data inicial', 'D', '{p.DATAINICIAL}', ['p.DATAINICIAL'], 1],
                ['DATA_FINAL', 'Data final', 'D', '{p.DATAFINAL}', ['p.DATAFINAL'], 1],
                ['STATUS', 'Status (%)', 'N', 'COALESCE({p.STATUS}, 0)', ['p.STATUS'], 1],
                ['IDENTIFICACAO', 'Identificação da NC', 'T', 'LEFT({o.IDENTIFICACAO}, 500)', ['o.IDENTIFICACAO'], 1],
                ['ETAPA', 'Etapa da NC', 'L', '{o.ETAPA}', ['o.ETAPA'], 1],
                ['DATA_CONCLUSAO_PREVISTA', 'Conclusão prevista da NC', 'D', '{o.DATA_DE_CONCLUSAO_PREVISTA}', ['o.DATA_DE_CONCLUSAO_PREVISTA'], 0],
                ['RESPONSAVEL_NOME', 'Responsável pela ação', 'T', $U('{p.CODUSUARIO}'), ['p.CODUSUARIO'], 1],
                ['RESPONSAVEL', 'Responsável pela ação', 'U', '{p.CODUSUARIO}', ['p.CODUSUARIO'], 0],
                ['RESPONSAVEL_ANALISE', 'Responsável pela análise da NC', 'U', '{o.CODUSUARIO_RESPONSAVEL}', ['o.CODUSUARIO_RESPONSAVEL'], 0],
                ['GESTOR', 'Gestor da NC', 'U', '{o.CODUSUARIO_GESTOR}', ['o.CODUSUARIO_GESTOR'], 0],
                ['LISTA', 'Lista de distribuição da NC', 'P', '{o.listadedistribuicao}', ['o.listadedistribuicao'], 0],
            ]],
            'EQUIPAMENTOS' => ['Equipamentos (calibração e intervenção)', 'MEDICAO', ['m' => 'mm_controleequipamento'], 'mm_controleequipamento m', '{m.codcontroleequipamento}',
                "COALESCE(NULLIF(TRIM({m.dscequipamento}), ''), CONCAT('Equipamento ', {m.codcontroleequipamento}))", "'/principal/medicaoemonitoramento_mm_controle_calibracao.php'", [
                ['EQUIPAMENTO', 'Equipamento', 'T', '{m.dscequipamento}', ['m.dscequipamento'], 0],
                ['VALIDADE_INTERVENCAO', 'Validade da intervenção', 'D', '{m.validade_intervencao}', ['m.validade_intervencao'], 1],
                ['VALIDADE_FABRICANTE', 'Validade do fabricante', 'D', '{m.validade_fabricante}', ['m.validade_fabricante'], 1],
                ['DATA_REACAO', 'Data de reação', 'D', '{m.data_reacao}', ['m.data_reacao'], 1],
                ['SITUACAO', 'Situação', 'L', '{m.status_valor}', ['m.status_valor'], 1],
                ['RESPONSAVEL_NOME', 'Responsável', 'T', $U('{m.codusuario_responsavel}'), ['m.codusuario_responsavel'], 1],
                ['RESPONSAVEL', 'Responsável pelo equipamento', 'U', '{m.codusuario_responsavel}', ['m.codusuario_responsavel'], 0],
            ]],
        ];
    }

    /**
     * 428.7 — modelo do construtor para uma regra de evento pronto (pedido do usuário: toda regra abre no construtor, como no legado).
     * Devolve a definição (fonte, condições, destinatários, prazo) que pega os mesmos registros que o evento, com os dias da regra,
     * ou null quando o evento ainda não tem modelo (NC: etapa 2; eventos sem fonte). $campos = [fonte => [campo => tipo]] disponíveis
     * nesta empresa: condição de campo opcional que não existe sai (como o evento, que só filtra pelas colunas existentes); campo
     * obrigatório que não existe → null. Flags = para_padrao, para_secundario, para_lista_registro, para_grupo_registro da regra.
     * O "Uma vez" continua valendo: REGISTRO e CHAVE (prazo) saem iguais aos do evento.
     */
    public static function modelo(string $evento, int $dias, array $campos, int $pp = 1, int $ps = 0, int $pl = 0, int $pg = 0): ?array
    {
        $dias = max(0, $dias);
        $C = static fn(string $campo, string $op, array $valor = [], bool $req = true): array => ['campo' => $campo, 'op' => $op, 'valor' => $valor + ['tipo' => 'FIXO'], '_req' => $req];
        $H = static fn(int $d): array => ['tipo' => 'HOJE', 'dias' => $d];
        $F = static fn(string $v): array => ['tipo' => 'FIXO', 'v' => $v];
        $opt = static fn(array $c): array => ['_req' => false] + $c;
        // "vencida há N dias ou mais": N ≥ 1 → data ≤ hoje − N; N = 0 → data < hoje
        $vencida = static fn(string $campo): array => $dias >= 1 ? $C($campo, 'LE', $H(-$dias)) : $C($campo, 'LT', $H(0));
        $vencendo = static fn(string $campo): array => [$C($campo, 'GE', $H(0)), $C($campo, 'LE', $H($dias))];
        $atingida = static fn(string $campo): array => $C($campo, 'LE', $H(-$dias));
        $nao = $F('Não'); $sim = $F('Sim');
        $licBase = [$opt($C('ARQUIVADA', 'EQ', $nao)), $opt($C('SEM_VALIDADE', 'EQ', $nao))];
        $acoesLic = [$C('STATUS', 'LT', $F('100')), $C('RESPONSAVEL', 'NAO_VAZIO'), $opt($C('LIC_ARQUIVADA', 'EQ', $nao)), $opt($C('LIC_SEM_VALIDADE', 'EQ', $nao))];
        $docOk = $C('SITUACAO', 'NAO_LISTA', ['lista' => ['NA', 'Não enviar ao fornecedor', 'Aprovado sem validade']]);
        $desde2000 = $C('DATA_VALIDADE', 'GT', $F('1999-12-31'));
        $semProt = $opt($C('EM_PROTOCOLO', 'EQ', $nao));
        // evento => [fonte, condições, [padrão, secundário, lista, grupo] (campos da fonte), prazo]
        $m = match ($evento) {
            'LIC_VENCENDO' => ['LICENCAS', [...$vencendo('DATA_VALIDADE'), $semProt, ...$licBase], ['RESPONSAVEL', null, 'LISTA', 'GRUPO_VALIDADE'], 'DATA_VALIDADE'],
            'LIC_VENCIDA' => ['LICENCAS', [$vencida('DATA_VALIDADE'), $semProt, ...$licBase], ['RESPONSAVEL', null, 'LISTA', 'GRUPO_VALIDADE'], 'DATA_VALIDADE'],
            'LIC_REACAO' => ['LICENCAS', [$atingida('DATA_REACAO'), $C('DATA_VALIDADE', 'GE', $H(0)), ...$licBase], ['RESPONSAVEL', null, 'LISTA', 'GRUPO_REACAO'], 'DATA_REACAO'],
            'LIC_DATA_PROTOCOLO' => ['LICENCAS', [$atingida('DATA_PROTOCOLO'), $semProt, ...$licBase], ['RESPONSAVEL', null, 'LISTA', 'GRUPO_PROTOCOLO'], 'DATA_PROTOCOLO'],
            'LIC_PROTOCOLO_VENCENDO' => ['LICENCAS', [...$vencendo('DATA_VALIDADE'), $C('EM_PROTOCOLO', 'EQ', $sim), ...$licBase], ['RESPONSAVEL', null, 'LISTA', 'GRUPO_PROTOCOLO'], 'DATA_VALIDADE'],
            'LIC_PROTOCOLO_VENCIDO' => ['LICENCAS', [$vencida('DATA_VALIDADE'), $C('EM_PROTOCOLO', 'EQ', $sim), ...$licBase], ['RESPONSAVEL', null, 'LISTA', 'GRUPO_PROTOCOLO'], 'DATA_VALIDADE'],
            'LIC_PLANO_ABERTO' => ['LIC_ACOES', $acoesLic, ['RESPONSAVEL', null, 'LISTA', null], ''],
            'LIC_PLANO_INICIO' => ['LIC_ACOES', [$atingida('DATA_INICIAL'), ...$acoesLic], ['RESPONSAVEL', null, 'LISTA', null], ''],
            'LIC_PLANO_VENCIDO' => ['LIC_ACOES', [$vencida('DATA_FINAL'), ...$acoesLic], ['RESPONSAVEL', null, 'LISTA', null], ''],
            'FO_DOC_PENDENTE_EMPRESA' => ['FO_DOCUMENTOS', [$C('SITUACAO', 'EQ', $F('Pendente com a empresa')), $opt($C('FORNECEDOR_ATIVO', 'EQ', $sim))], ['RESPONSAVEL_EMPRESA', null, null, null], ''],
            'FO_DOC_PENDENTE_FORNECEDOR' => ['FO_DOCUMENTOS', [$C('SITUACAO', 'EQ', $F('Pendente com o fornecedor')), $opt($C('FORNECEDOR_ATIVO', 'EQ', $sim))], ['USUARIO_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], ''],
            'FO_DOC_VENCENDO' => ['FO_DOCUMENTOS', [...$vencendo('DATA_VALIDADE'), $docOk, $opt($C('FORNECEDOR_ATIVO', 'EQ', $sim))], ['USUARIO_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], 'DATA_VALIDADE'],
            'FO_DOC_VENCIDO' => ['FO_DOCUMENTOS', [$vencida('DATA_VALIDADE'), $desde2000, $docOk, $opt($C('FORNECEDOR_ATIVO', 'EQ', $sim))], ['USUARIO_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], 'DATA_VALIDADE'],
            'FO_DOC_REACAO' => ['FO_DOCUMENTOS', [$atingida('DATA_REACAO_CALC'), $C('DATA_VALIDADE', 'GE', $H(0)), $docOk, $opt($C('FORNECEDOR_ATIVO', 'EQ', $sim))], ['USUARIO_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], 'DATA_VALIDADE'],
            'FO_FUNC_DOC_PENDENTE' => ['FO_FUNC_DOCUMENTOS', [$C('SITUACAO', 'EQ', $F('Pendente com o fornecedor')), $opt($C('FUNCIONARIO_ATIVO', 'EQ', $sim))], ['RESPONSAVEL_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], ''],
            'FO_FUNC_DOC_VENCIDO' => ['FO_FUNC_DOCUMENTOS', [$vencida('DATA_VALIDADE'), $desde2000, $opt($C('FUNCIONARIO_ATIVO', 'EQ', $sim))], ['RESPONSAVEL_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], 'DATA_VALIDADE'],
            'FO_FUNC_DOC_REACAO' => ['FO_FUNC_DOCUMENTOS', [$atingida('DATA_REACAO_CALC'), $C('DATA_VALIDADE', 'GE', $H(0)), $opt($C('FUNCIONARIO_ATIVO', 'EQ', $sim))], ['RESPONSAVEL_FORNECEDOR', 'RESPONSAVEL_EMPRESA', null, null], 'DATA_VALIDADE'],
            'LEG_SEM_SITUACAO' => ['LEGAL_SITUACAO', [$C('SITUACAO_PREENCHIDA', 'EQ', $nao)], ['RESPONSAVEL', null, null, null], ''],
            'LEG_NAO_ATENDIDO' => ['LEGAL_SITUACAO', [$C('ATENDIDO', 'EQ', $F('N'))], ['RESPONSAVEL', null, null, null], ''],
            'LEG_AVALIACAO_VENCENDO' => ['LEGAL_SITUACAO', $vencendo('DATA_VENCIMENTO_AVALIACAO'), ['RESPONSAVEL', null, null, null], 'DATA_VENCIMENTO_AVALIACAO'],
            'LEG_SEM_DATA_AVALIACAO' => ['LEGAL_SITUACAO', [$C('DATA_VENCIMENTO_AVALIACAO', 'VAZIO')], ['RESPONSAVEL', null, null, null], ''],
            'LEG_AVALIACAO_VENCIDA' => ['LEGAL_SITUACAO', [$vencida('DATA_VENCIMENTO_AVALIACAO')], ['RESPONSAVEL', null, null, null], 'DATA_VENCIMENTO_AVALIACAO'],
            'LEG_PLANO_ABERTO' => ['LEGAL_PLANOS', [$C('STATUS', 'LT', $F('100')), $C('RESPONSAVEL', 'NAO_VAZIO')], ['RESPONSAVEL', null, null, null], ''],
            'LEG_PLANO_CONCLUIDO' => ['LEGAL_PLANOS', [$C('STATUS', 'EQ', $F('100')), $C('RESPONSAVEL', 'NAO_VAZIO')], ['RESPONSAVEL', null, null, null], ''],
            'MM_CALIBRACAO_VENCIDA' => ['EQUIPAMENTOS', [$vencida('VALIDADE_INTERVENCAO')], ['RESPONSAVEL', null, null, null], 'VALIDADE_INTERVENCAO'],
            'MM_CALIBRACAO_REACAO' => ['EQUIPAMENTOS', [$atingida('DATA_REACAO')], ['RESPONSAVEL', null, null, null], 'DATA_REACAO'],
            default => null,
        };
        if ($m === null) return null;
        [$fonte, $conds, [$cPad, $cSec, $cLis, $cGru], $prazo] = $m;
        $disp = $campos[$fonte] ?? null;
        if (!$disp) return null;
        $out = [];
        foreach ($conds as $c) {
            $ok = isset($disp[$c['campo']]) && (($c['valor']['tipo'] ?? '') !== 'CAMPO' || isset($disp[$c['valor']['campo'] ?? '']));
            if (!$ok) { if ($c['_req']) return null; continue; }
            unset($c['_req']);
            $out[] = $c;
        }
        $para = [];
        foreach ([[$pp, $cPad], [$ps, $cSec], [$pl, $cLis], [$pg, $cGru]] as [$liga, $campo]) if ($liga && $campo && isset($disp[$campo])) $para[] = $campo;
        return ['fonte' => $fonte, 'logica' => 'E', 'condicoes' => $out, 'para' => $para, 'prazo' => isset($disp[$prazo]) ? $prazo : '', 'detalhe' => []];
    }

    /** Campos disponíveis por fonte nesta empresa: [fonte => [campo => tipo]] (para os modelos). */
    public static function camposDisponiveis(PDO $pdo): array
    {
        $r = [];
        $s = $pdo->prepare('CALL sp_crud_select(?, NULL, NULL, 5000, 0)');
        foreach (['vw_email_fontes', 'vw_email_fontes_campos'] as $v) { $s->execute([$v]); $l[$v] = $s->fetchAll(PDO::FETCH_ASSOC); while ($s->nextRowset()) { } $s->closeCursor(); }
        $ok = []; foreach ($l['vw_email_fontes'] as $f) if ((int)$f['disponivel'] === 1) $ok[(string)$f['codigo']] = true;
        foreach ($l['vw_email_fontes_campos'] as $c) if (isset($ok[(string)$c['fonte']])) $r[(string)$c['fonte']][(string)$c['coluna']] = (string)$c['tipo'];
        return $r;
    }

    /**
     * Cria as views das fontes e o catálogo no banco da empresa. Fonte sem as tabelas/colunas básicas fica indisponível; campo sem a
     * coluna fica de fora. Devolve [fonte => qtd de campos | 'indisponível'].
     */
    public static function estrutura(PDO $pdo, string $banco): array
    {
        $b = self::q($banco); $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'; $U = 'COLLATE utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_fontes` (
          `codigo` VARCHAR(30) NOT NULL, `rotulo` VARCHAR(150) NOT NULL, `modulo` VARCHAR(20) NOT NULL, `ordem` INT NOT NULL DEFAULT 0, `disponivel` TINYINT NOT NULL DEFAULT 0,
          PRIMARY KEY (`codigo`)) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_fontes_campos` (
          `fonte` VARCHAR(30) NOT NULL, `coluna` VARCHAR(40) NOT NULL, `rotulo` VARCHAR(150) NOT NULL, `tipo` CHAR(1) NOT NULL, `ordem` INT NOT NULL DEFAULT 0,
          `detalhe` TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (`fonte`, `coluna`)) $cs");
        $pdo->exec("USE $b");
        $temU = (bool)self::colunas($pdo, $banco, 'usuarios'); $temUn = (bool)self::colunas($pdo, $banco, 'unidades');
        $res = []; $ord = 0;
        $insF = $pdo->prepare("INSERT INTO email_fontes (codigo, rotulo, modulo, ordem, disponivel) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE rotulo = VALUES(rotulo), modulo = VALUES(modulo), ordem = VALUES(ordem), disponivel = VALUES(disponivel)");
        $insC = $pdo->prepare("INSERT INTO email_fontes_campos (fonte, coluna, rotulo, tipo, ordem, detalhe) VALUES (?, ?, ?, ?, ?, ?)");
        foreach (self::definicoes() as $cod => [$rot, $mod, $tabs, $from, $reg, $tit, $link, $campos]) {
            $ord += 10;
            $cols = []; foreach ($tabs as $al => $t) $cols[$al] = self::colunas($pdo, $banco, $t);
            // colunas citadas em {alias.coluna} → nome real; null se não existe
            $res1 = static function (string $expr) use ($cols): ?string {
                $ok = true;
                $r = preg_replace_callback('/\{([a-z])\.([A-Za-z0-9_]+)\}/', static function ($m) use ($cols, &$ok) {
                    $real = $cols[$m[1]][strtolower($m[2])] ?? null; if ($real === null) { $ok = false; return 'NULL'; }
                    return $m[1] . '.`' . $real . '`';
                }, $expr);
                return $ok ? $r : null;
            };
            $base = [$res1($reg), $res1($tit), $res1($link)];
            $disp = !in_array(null, $base, true) && !in_array([], $cols, true);
            $pdo->prepare('DELETE FROM email_fontes_campos WHERE fonte = ?')->execute([$cod]);
            if (!$disp) { $insF->execute([$cod, $rot, $mod, $ord, 0]); $pdo->exec('DROP VIEW IF EXISTS `vw_email_fonte_' . strtolower($cod) . '`'); $res[$cod] = 'indisponível'; continue; }
            $sel = ["CAST({$base[0]} AS CHAR(60)) $U AS REGISTRO", "CONVERT(LEFT(COALESCE({$base[1]}, ''), 300) USING utf8mb4) $U AS TITULO", "CONVERT(LEFT(COALESCE({$base[2]}, ''), 300) USING utf8mb4) $U AS LINK"];
            $n = 0;
            foreach ($campos as $i => [$nome, $rc, $tipo, $expr, $req, $det]) {
                if ((str_contains($expr, 'FROM usuarios') && !$temU) || (str_contains($expr, 'FROM unidades') && !$temUn)) continue;
                $okReq = true; foreach ($req as $r) { [$al, $c] = explode('.', $r); if (!isset($cols[$al][strtolower($c)])) $okReq = false; }
                $e = $okReq ? $res1($expr) : null;
                if ($e === null) continue;
                // tabelas citadas em subconsultas (ex.: nc_tipo_de_naoconformidade) precisam existir; e a expressão precisa rodar neste banco
                $faltaTab = false;
                if (preg_match_all('/\bFROM\s+([a-z0-9_]+)/i', $e, $mt)) foreach ($mt[1] as $tb) if (!self::colunas($pdo, $banco, $tb)) $faltaTab = true;
                if ($faltaTab) continue;
                try { $pdo->query("SELECT $e FROM $from LIMIT 0")->closeCursor(); } catch (Throwable) { continue; }
                $sel[] = match ($tipo) {
                    'D' => "CAST(IF(YEAR($e) > 1900, $e, NULL) AS DATE) AS `$nome`",
                    'N', 'U', 'G', 'P' => "CAST($e AS SIGNED) AS `$nome`",
                    default => "CONVERT(CAST($e AS CHAR(500)) USING utf8mb4) $U AS `$nome`",
                };
                $insC->execute([$cod, $nome, $rc, $tipo, $i * 10, $det]);
                $n++;
            }
            // 29/11/2026: fonte Licenças só com a versão ATIVA de cada licença (as versões substituídas ficam no Histórico de versões e não avisam)
            $onde = ($cod === 'LICENCAS' && isset($cols['l']['status_versao'])) ? "\n WHERE COALESCE(NULLIF(TRIM(l.`{$cols['l']['status_versao']}`), ''), 'ATIVA') = 'ATIVA'" : '';
            try { $pdo->exec('CREATE OR REPLACE VIEW `vw_email_fonte_' . strtolower($cod) . '` AS SELECT ' . implode(",\n  ", $sel) . "\n FROM $from" . $onde); }
            catch (Throwable $ex) {
                $pdo->prepare('DELETE FROM email_fontes_campos WHERE fonte = ?')->execute([$cod]);
                $insF->execute([$cod, $rot, $mod, $ord, 0]); $res[$cod] = 'indisponível: ' . mb_substr($ex->getMessage(), 0, 150); continue;
            }
            $insF->execute([$cod, $rot, $mod, $ord, 1]);
            $res[$cod] = $n;
        }
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_fontes` AS SELECT codigo, rotulo, modulo, ordem, disponivel FROM email_fontes");
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_fontes_campos` AS SELECT fonte, coluna, rotulo, tipo, ordem, detalhe FROM email_fontes_campos");
        self::procedure($pdo);
        return $res;
    }

    /**
     * sp_email_personalizada_cand_def(definição) / sp_email_personalizada_cand(regra): a definição ({fonte, logica E|OU, condicoes:[{campo, op, valor:{tipo FIXO|HOJE|CAMPO|VAZIO,
     * v, dias, campo}}], para:[campos U/G/P], prazo: campo D, detalhe:[campos]}) e cria tmp_email_cand (as mesmas colunas de vw_email_candidatos).
     * Só campos do catálogo da fonte; operadores da lista; valores com QUOTE; data fixa validada (AAAA-MM-DD); número validado.
     */
    private static function procedure(PDO $pdo): void
    {
        $U = 'COLLATE utf8mb4_unicode_ci';
        $UD = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';   // MySQL: em DECLARE / parâmetros o COLLATE exige o CHARACTER SET
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_personalizada_cand_def`');
        $sql = <<<PROCSQL
CREATE PROCEDURE `sp_email_personalizada_cand_def`(IN p_def JSON)
BEGIN
  DECLARE v_def JSON; DECLARE v_fonte VARCHAR(30) $UD; DECLARE v_view VARCHAR(80) $UD;
  DECLARE v_logica VARCHAR(3) $UD DEFAULT 'E'; DECLARE v_n INT DEFAULT 0; DECLARE i INT DEFAULT 0;
  DECLARE v_where LONGTEXT $UD DEFAULT ''; DECLARE v_cond LONGTEXT $UD; DECLARE v_c JSON;
  DECLARE v_campo VARCHAR(40) $UD; DECLARE v_col VARCHAR(40) $UD; DECLARE v_tipo CHAR(1) $UD;
  DECLARE v_op VARCHAR(10) $UD; DECLARE v_vt VARCHAR(10) $UD; DECLARE v_v TEXT $UD; DECLARE v_dias INT;
  DECLARE v_campo2 VARCHAR(40) $UD; DECLARE v_col2 VARCHAR(40) $UD; DECLARE v_tipo2 CHAR(1) $UD; DECLARE v_rhs LONGTEXT $UD; DECLARE v_lhs LONGTEXT $UD;
  DECLARE v_sel LONGTEXT $UD DEFAULT ''; DECLARE v_det LONGTEXT $UD DEFAULT ''; DECLARE v_prazo VARCHAR(40) $UD; DECLARE v_chave LONGTEXT $UD DEFAULT ''''''; DECLARE v_diasx LONGTEXT $UD DEFAULT '0';
  DECLARE v_lista LONGTEXT $UD DEFAULT '0'; DECLARE v_grupo LONGTEXT $UD DEFAULT '0'; DECLARE v_rot VARCHAR(150) $UD;
  DECLARE v_k INT; DECLARE v_item TEXT $UD; DECLARE v_in LONGTEXT $UD;

  SET SESSION group_concat_max_len = 1000000;
  SET v_def = p_def;
  IF v_def IS NULL OR NOT JSON_VALID(v_def) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regra personalizada sem definição.'; END IF;
  SET v_fonte = JSON_UNQUOTE(JSON_EXTRACT(v_def, '$.fonte'));
  IF NOT EXISTS (SELECT 1 FROM email_fontes WHERE codigo = v_fonte AND disponivel = 1) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fonte de dados inválida ou indisponível nesta empresa.'; END IF;
  SET v_view = CONCAT('vw_email_fonte_', LOWER(v_fonte));
  IF JSON_UNQUOTE(JSON_EXTRACT(v_def, '$.logica')) = 'OU' THEN SET v_logica = 'OU'; END IF;
  SET v_n = COALESCE(JSON_LENGTH(JSON_EXTRACT(v_def, '$.condicoes')), 0);
  IF v_n = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inclua pelo menos uma condição.'; END IF;

  WHILE i < v_n DO
    SET v_c = JSON_EXTRACT(v_def, CONCAT('$.condicoes[', i, ']'));
    SET v_campo = JSON_UNQUOTE(JSON_EXTRACT(v_c, '$.campo')); SET v_op = JSON_UNQUOTE(JSON_EXTRACT(v_c, '$.op'));
    SET v_vt = COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v_c, '$.valor.tipo')), 'FIXO'); SET v_v = JSON_UNQUOTE(JSON_EXTRACT(v_c, '$.valor.v'));
    SET v_dias = CAST(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(v_c, '$.valor.dias')), 'null'), '0') AS SIGNED);
    SET v_col = NULL; SET v_tipo = NULL;
    SELECT coluna, tipo INTO v_col, v_tipo FROM email_fontes_campos WHERE fonte = v_fonte AND coluna = v_campo AND tipo IN ('T', 'N', 'D', 'L', 'U', 'G', 'P');
    IF v_col IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Campo da condição inválido para esta fonte.'; END IF;
    SET v_lhs = CONCAT('`', v_col, '`');
    IF v_tipo IN ('U', 'G', 'P') THEN   -- 428.7: usuário / grupo / lista: só "está vazio" ou "não está vazio" (código 0 = vazio, como nos eventos)
      IF v_op NOT IN ('VAZIO', 'NAO_VAZIO') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Em campo de usuário, grupo ou lista use "está vazio" ou "não está vazio".'; END IF;
      SET v_cond = CONCAT(IF(v_op = 'NAO_VAZIO', 'NOT ', ''), '(', v_lhs, ' IS NULL OR ', v_lhs, ' = 0)');
    ELSEIF v_op IN ('VAZIO', 'NAO_VAZIO') THEN
      SET v_cond = CONCAT(IF(v_op = 'NAO_VAZIO', 'NOT ', ''), '(', v_lhs, ' IS NULL OR CAST(', v_lhs, ' AS CHAR) = '''')');
    ELSEIF v_op IN ('CONTEM', 'COMECA') THEN
      IF v_tipo NOT IN ('T', 'L') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Contém / começa com só valem para texto.'; END IF;
      SET v_cond = CONCAT(v_lhs, ' LIKE ', QUOTE(CONCAT(IF(v_op = 'CONTEM', '%', ''), REPLACE(REPLACE(COALESCE(v_v, ''), '%', '\\\\%'), '_', '\\\\_'), '%')));
    ELSEIF v_op IN ('LISTA', 'NAO_LISTA') THEN
      SET v_in = ''; SET v_k = 0;
      WHILE v_k < COALESCE(JSON_LENGTH(JSON_EXTRACT(v_c, '$.valor.lista')), 0) DO
        SET v_item = JSON_UNQUOTE(JSON_EXTRACT(v_c, CONCAT('$.valor.lista[', v_k, ']')));
        SET v_in = CONCAT(v_in, IF(v_in = '', '', ', '), QUOTE(v_item)); SET v_k = v_k + 1;
      END WHILE;
      IF v_in = '' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Escolha pelo menos um valor da lista.'; END IF;
      SET v_cond = IF(v_op = 'LISTA', CONCAT(v_lhs, ' IN (', v_in, ')'), CONCAT('(', v_lhs, ' IS NULL OR ', v_lhs, ' NOT IN (', v_in, '))'));
    ELSEIF v_op IN ('EQ', 'NE', 'LT', 'LE', 'GT', 'GE') THEN
      IF v_vt = 'HOJE' THEN
        IF v_tipo <> 'D' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hoje ± dias só vale para campos de data.'; END IF;
        SET v_rhs = CONCAT('(CURDATE() + INTERVAL ', v_dias, ' DAY)');
      ELSEIF v_vt = 'CAMPO' THEN
        SET v_campo2 = JSON_UNQUOTE(JSON_EXTRACT(v_c, '$.valor.campo')); SET v_col2 = NULL; SET v_tipo2 = NULL;
        SELECT coluna, tipo INTO v_col2, v_tipo2 FROM email_fontes_campos WHERE fonte = v_fonte AND coluna = v_campo2 AND tipo IN ('T', 'N', 'D', 'L');
        IF v_col2 IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Campo de comparação inválido para esta fonte.'; END IF;
        IF (v_tipo = 'D') <> (v_tipo2 = 'D') OR (v_tipo = 'N') <> (v_tipo2 = 'N') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Só dá para comparar campos do mesmo tipo (data com data, número com número).'; END IF;
        SET v_rhs = CASE WHEN v_tipo = 'D' THEN CONCAT('(`', v_col2, '` + INTERVAL ', v_dias, ' DAY)') WHEN v_tipo = 'N' THEN CONCAT('(`', v_col2, '` + ', v_dias, ')') ELSE CONCAT('`', v_col2, '`') END;
        IF v_tipo = 'D' THEN SET v_lhs = CONCAT(v_lhs, ' IS NOT NULL AND `', v_col2, '` IS NOT NULL AND ', v_lhs); END IF;
      ELSE
        IF v_tipo = 'D' THEN
          IF v_v IS NULL OR STR_TO_DATE(v_v, '%Y-%m-%d') IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Data fixa inválida (use AAAA-MM-DD).'; END IF;
          SET v_rhs = CONCAT('DATE(', QUOTE(DATE_FORMAT(STR_TO_DATE(v_v, '%Y-%m-%d'), '%Y-%m-%d')), ')');
        ELSEIF v_tipo = 'N' THEN
          IF v_v IS NULL OR v_v NOT REGEXP '^-?[0-9]+([.,][0-9]+)?$' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Número inválido na condição.'; END IF;
          SET v_rhs = REPLACE(v_v, ',', '.');
        ELSE
          SET v_rhs = QUOTE(COALESCE(v_v, ''));
        END IF;
      END IF;
      SET v_cond = CONCAT(IF(v_tipo = 'D' AND v_vt <> 'CAMPO', CONCAT(v_lhs, ' IS NOT NULL AND '), ''), v_lhs, ' ',
                          CASE v_op WHEN 'EQ' THEN '=' WHEN 'NE' THEN '<>' WHEN 'LT' THEN '<' WHEN 'LE' THEN '<=' WHEN 'GT' THEN '>' ELSE '>=' END, ' ', v_rhs);
      -- texto "diferente de": o vazio também conta como diferente (como o COALESCE dos eventos prontos)
      IF v_op = 'NE' AND v_tipo IN ('T', 'L') AND v_vt <> 'CAMPO' THEN SET v_cond = CONCAT('(', v_lhs, ' IS NULL OR ', v_cond, ')'); END IF;
    ELSE
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Operador inválido.';
    END IF;
    SET v_where = CONCAT(v_where, IF(i = 0, '', IF(v_logica = 'OU', ' OR ', ' AND ')), '(', v_cond, ')');
    SET i = i + 1;
  END WHILE;

  -- prazo (chave do "Uma vez": um aviso por registro e por data) e dias passados desde ele
  SET v_campo2 = JSON_UNQUOTE(JSON_EXTRACT(v_def, '$.prazo')); SET v_prazo = NULL;
  SELECT coluna INTO v_prazo FROM email_fontes_campos WHERE fonte = v_fonte AND tipo = 'D' AND coluna = v_campo2;
  IF v_prazo IS NOT NULL THEN SET v_chave = CONCAT('COALESCE(DATE_FORMAT(`', v_prazo, '`, ''%Y-%m-%d''), '''')'); SET v_diasx = CONCAT('COALESCE(DATEDIFF(CURDATE(), `', v_prazo, '`), 0)'); END IF;
  -- lista e grupo do registro (o primeiro escolhido de cada tipo)
  SELECT CONCAT('`', MIN(coluna), '`') INTO v_lista FROM email_fontes_campos WHERE fonte = v_fonte AND tipo = 'P' AND JSON_CONTAINS(JSON_EXTRACT(v_def, '$.para'), JSON_QUOTE(coluna));
  SELECT CONCAT('`', MIN(coluna), '`') INTO v_grupo FROM email_fontes_campos WHERE fonte = v_fonte AND tipo = 'G' AND JSON_CONTAINS(JSON_EXTRACT(v_def, '$.para'), JSON_QUOTE(coluna));
  -- detalhe: os campos escolhidos (ou os marcados como padrão), "Rótulo: valor" um por linha
  SELECT GROUP_CONCAT(CONCAT('IF(`', coluna, '` IS NULL OR CAST(`', coluna, '` AS CHAR) = '''', NULL, CONCAT(', QUOTE(CONCAT(rotulo, ': ')), ', ',
           IF(tipo = 'D', CONCAT('DATE_FORMAT(`', coluna, '`, ''%d/%m/%Y'')'), CONCAT('`', coluna, '`')), '))') ORDER BY ordem SEPARATOR ', ')
    INTO v_det FROM email_fontes_campos
   WHERE fonte = v_fonte AND tipo IN ('T', 'N', 'D', 'L')
     AND IF(COALESCE(JSON_LENGTH(JSON_EXTRACT(v_def, '$.detalhe')), 0) > 0, JSON_CONTAINS(JSON_EXTRACT(v_def, '$.detalhe'), JSON_QUOTE(coluna)), detalhe = 1);
  -- uma parte por usuário destinatário (UNION ALL); lista e grupo só na primeira
  SELECT GROUP_CONCAT(CONCAT('SELECT CONVERT(''PERSONALIZADA'' USING utf8mb4) $U AS EVENTO, REGISTRO, CAST(', v_chave, ' AS CHAR(40)) $U AS CHAVE, CAST(COALESCE(`', coluna,
           '`, 0) AS SIGNED) AS CODUSUARIO, 0 AS CODUSUARIO2, CAST(COALESCE(', IF(ordem = (SELECT MIN(f2.ordem) FROM email_fontes_campos f2 WHERE f2.fonte = v_fonte AND f2.tipo = 'U' AND JSON_CONTAINS(JSON_EXTRACT(v_def, '$.para'), JSON_QUOTE(f2.coluna))), COALESCE(v_lista, '0'), '0'),
           ', 0) AS SIGNED) AS CODLISTA, CAST(COALESCE(', IF(ordem = (SELECT MIN(f3.ordem) FROM email_fontes_campos f3 WHERE f3.fonte = v_fonte AND f3.tipo = 'U' AND JSON_CONTAINS(JSON_EXTRACT(v_def, '$.para'), JSON_QUOTE(f3.coluna))), COALESCE(v_grupo, '0'), '0'),
           ', 0) AS SIGNED) AS CODGRUPO, CAST(', v_diasx, ' AS SIGNED) AS DIAS, CONVERT('''' USING utf8mb4) $U AS FILTRO, TITULO, CONVERT('''' USING utf8mb4) $U AS TEXTO, LINK, CONVERT('''' USING utf8mb4) $U AS ORIGEM_REG, CAST(NULL AS DATETIME) AS CRIADA_EM, ',
           'CAST(CONCAT_WS(''\\n'', ', COALESCE(v_det, 'NULL'), ') AS CHAR(2000)) $U AS DETALHE FROM `', v_view, '` WHERE ', v_where) ORDER BY ordem SEPARATOR ' UNION ALL ')
    INTO v_sel FROM email_fontes_campos WHERE fonte = v_fonte AND tipo = 'U' AND JSON_CONTAINS(JSON_EXTRACT(v_def, '$.para'), JSON_QUOTE(coluna));
  IF v_sel IS NULL THEN   -- sem usuário: só lista / grupo do registro, ou nenhum (só os destinatários extras da regra recebem)
    SET v_sel = CONCAT('SELECT CONVERT(''PERSONALIZADA'' USING utf8mb4) $U AS EVENTO, REGISTRO, CAST(', v_chave, ' AS CHAR(40)) $U AS CHAVE, 0 AS CODUSUARIO, 0 AS CODUSUARIO2, CAST(COALESCE(',
      COALESCE(v_lista, '0'), ', 0) AS SIGNED) AS CODLISTA, CAST(COALESCE(', COALESCE(v_grupo, '0'), ', 0) AS SIGNED) AS CODGRUPO, CAST(', v_diasx, ' AS SIGNED) AS DIAS, CONVERT('''' USING utf8mb4) $U AS FILTRO, TITULO, ',
      'CONVERT('''' USING utf8mb4) $U AS TEXTO, LINK, CONVERT('''' USING utf8mb4) $U AS ORIGEM_REG, CAST(NULL AS DATETIME) AS CRIADA_EM, CAST(CONCAT_WS(''\\n'', ', COALESCE(v_det, 'NULL'), ') AS CHAR(2000)) $U AS DETALHE FROM `', v_view, '` WHERE ', v_where);
  END IF;
  DROP TEMPORARY TABLE IF EXISTS tmp_email_cand;
  SET @email_pers_sql = CONCAT('CREATE TEMPORARY TABLE tmp_email_cand AS ', v_sel);
  PREPARE st FROM @email_pers_sql; EXECUTE st; DEALLOCATE PREPARE st;
  SET @email_pers_sql = NULL;
END
PROCSQL;
        $pdo->exec($sql);
        // pela regra gravada (a prévia e o motor usam esta)
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_personalizada_cand`');
        $pdo->exec("CREATE PROCEDURE `sp_email_personalizada_cand`(IN p_codregra INT)
          BEGIN
            DECLARE v_def JSON;
            SELECT definicao INTO v_def FROM email_regras WHERE codregra = p_codregra;
            CALL sp_email_personalizada_cand_def(v_def);
          END");
    }
}
