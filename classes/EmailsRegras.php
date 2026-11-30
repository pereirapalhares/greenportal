<?php
declare(strict_types=1);

/**
 * Regras de e-mail — catálogo único de eventos (migração 428, 28/11/2026; decisões do usuário: catálogo único incluindo os lembretes
 * de NC, cobranças direto para os usuários dos fornecedores, resumo diário por pessoa, frequências exageradas corrigidas).
 *
 * Em cada banco de empresa (g*_dbp):
 *   email_eventos ........ catálogo (gravado daqui): módulo, nome, destinatário padrão e secundário, o que os "dias" medem
 *                          (LE = até N dias para vencer; GE = N dias ou mais de atraso / parado), padrões e se está disponível no banco;
 *   email_regras ......... regras da empresa: evento, ativo, dias, repetir a cada N dias (0 = uma vez por registro e prazo), aviso ao
 *                          superior depois de N avisos, para quem (padrão, secundário, lista ou grupo do próprio registro), tipos de NC,
 *                          origem (legado / lembrete de NC / nova) com o original guardado (legado_json) e o que foi ajustado;
 *   email_regra_destinos . destinos extras (usuário, grupo do portal, lista de distribuição);
 *   email_regra_envios ... controle por regra × registro × prazo × pessoa (última vez e quantas): só repete quando a regra manda;
 *   vw_email_candidatos .. pendências de todos os eventos (uma linha por registro e destinatário padrão), montada daqui conforme as
 *                          colunas de cada banco (evento sem as colunas fica indisponível);
 *   sp_email_regra_previa  "quem receberia hoje" de uma regra (não grava nada; o motor do envio usa a mesma lista).
 * Leitura por views / procedures; gravação por procedures.
 */
require_once __DIR__ . '/EmailsFontes.php';

final class EmailsRegras
{
    public const MENU = 'ADMINISTRACAO_EMAILS_REGRAS';
    public const VERSAO = '428.7';   // 428.1: tela; 428.2: todas as regras do legado; 428.3: assunto e texto por regra e modelo do e-mail; 428.4: ligada como no legado; 428.5: itens detalhados e motor; 428.6: regras personalizadas; 428.7: toda regra pelo construtor (modelos dos eventos)
    private const U = 'COLLATE utf8mb4_unicode_ci';

    /**
     * Eventos: código => [módulo, ordem, nome pt, en, es, destinatário padrão, secundário, medida (LE | GE), dias, repetir, escalar].
     * Os 7 primeiros são os lembretes de NC da migração 339 (mesmas situações).
     */
    public const EVENTOS = [
        // Não Conformidades (339)
        'GESTOR_PENDENTE' => ['NC', 10, 'NC aguardando o gestor', 'NC waiting for the manager', 'NC esperando al gestor', 'Gestor', '', 'GE', 5, 7, 2],
        'EMITENTE_RECUSADA' => ['NC', 11, 'NC devolvida ao emitente', 'NC returned to the issuer', 'NC devuelta al emisor', 'Emitente', '', 'GE', 5, 7, 0],
        'ANALISE_PARADA' => ['NC', 12, 'Análise da causa parada', 'Cause analysis stalled', 'Análisis de la causa detenido', 'Responsável pela análise', '', 'GE', 10, 7, 2],
        'CONCLUSAO_VENCIDA' => ['NC', 13, 'Data prevista de conclusão vencida', 'Planned completion date overdue', 'Fecha prevista de conclusión vencida', 'Responsável pela análise', '', 'GE', 1, 7, 2],
        'ACAO_VENCENDO' => ['NC', 14, 'Ação vencendo', 'Action due soon', 'Acción por vencer', 'Responsável pela ação', '', 'LE', 3, 0, 0],
        'ACAO_VENCIDA' => ['NC', 15, 'Ação vencida', 'Action overdue', 'Acción vencida', 'Responsável pela ação', '', 'GE', 1, 7, 2],
        'EFICACIA_PENDENTE' => ['NC', 16, 'Eficácia aguardando o gestor', 'Effectiveness waiting for the manager', 'Eficacia esperando al gestor', 'Gestor', '', 'GE', 10, 7, 2],
        // Não Conformidades (428)
        'NC_ACAO_ANDAMENTO' => ['NC', 17, 'Ação em andamento (lembrete periódico)', 'Action in progress (periodic reminder)', 'Acción en curso (recordatorio periódico)', 'Responsável pela ação', '', 'GE', 0, 30, 0],
        'NC_CONCLUSAO_VENCENDO' => ['NC', 18, 'Data prevista de conclusão chegando', 'Planned completion date approaching', 'Fecha prevista de conclusión próxima', 'Responsáveis pelas ações em aberto', '', 'LE', 7, 0, 0],
        'NC_CAUSA_SEM_PLANO' => ['NC', 19, 'Causa sem plano de ação', 'Cause without an action plan', 'Causa sin plan de acción', 'Responsável pela análise', '', 'GE', 0, 7, 0],
        'NC_PLANO_CONCLUIDO' => ['NC', 20, 'Todas as ações concluídas', 'All actions completed', 'Todas las acciones concluidas', 'Responsável pela análise', '', 'GE', 0, 0, 0],
        'NC_FORNECEDOR_SEM_PLANO' => ['NC', 21, 'NC de fornecedor sem plano de ação', 'Supplier NC without an action plan', 'NC de proveedor sin plan de acción', 'Responsável pela análise', '', 'GE', 0, 7, 0],
        // Licenças
        'LIC_VENCENDO' => ['LICENCAS', 30, 'Licença vencendo', 'License expiring', 'Licencia por vencer', 'Responsável pela licença', '', 'LE', 30, 0, 0],
        'LIC_VENCIDA' => ['LICENCAS', 31, 'Licença vencida (fora de protocolo)', 'License expired (no renewal filed)', 'Licencia vencida (sin protocolo)', 'Responsável pela licença', '', 'GE', 1, 7, 2],
        'LIC_REACAO' => ['LICENCAS', 32, 'Data de reação da licença atingida', 'License reaction date reached', 'Fecha de reacción de la licencia alcanzada', 'Responsável pela licença', '', 'GE', 0, 7, 0],
        'LIC_DATA_PROTOCOLO' => ['LICENCAS', 33, 'Data de protocolo da licença atingida', 'License filing date reached', 'Fecha de protocolo de la licencia alcanzada', 'Responsável pela licença', '', 'GE', 0, 30, 0],
        'LIC_PROTOCOLO_VENCENDO' => ['LICENCAS', 34, 'Licença em protocolo vencendo', 'License under renewal expiring', 'Licencia en protocolo por vencer', 'Responsável pela licença', '', 'LE', 15, 7, 0],
        'LIC_PROTOCOLO_VENCIDO' => ['LICENCAS', 35, 'Licença em protocolo vencida', 'License under renewal expired', 'Licencia en protocolo vencida', 'Responsável pela licença', '', 'GE', 1, 7, 0],
        'LIC_PLANO_ABERTO' => ['LICENCAS', 36, 'Plano de ação de condicionante em aberto', 'Condition action plan open', 'Plan de acción de condicionante abierto', 'Responsável pela ação', '', 'GE', 0, 30, 0],
        'LIC_PLANO_INICIO' => ['LICENCAS', 37, 'Ação de condicionante: data inicial atingida', 'Condition action: start date reached', 'Acción de condicionante: fecha inicial alcanzada', 'Responsável pela ação', '', 'GE', 0, 0, 0],
        'LIC_PLANO_VENCIDO' => ['LICENCAS', 38, 'Ação de condicionante vencida', 'Condition action overdue', 'Acción de condicionante vencida', 'Responsável pela ação', '', 'GE', 1, 7, 2],
        // Homologação de Fornecedores
        'FO_DOC_PENDENTE_EMPRESA' => ['HOMOLOGACAO', 50, 'Documento do fornecedor pendente com a empresa', 'Supplier document pending with the company', 'Documento del proveedor pendiente con la empresa', 'Responsável interno', '', 'GE', 0, 7, 0],
        'FO_DOC_PENDENTE_FORNECEDOR' => ['HOMOLOGACAO', 51, 'Documento pendente com o fornecedor', 'Document pending with the supplier', 'Documento pendiente con el proveedor', 'Usuário do fornecedor', 'Responsável interno', 'GE', 0, 7, 0],
        'FO_DOC_VENCENDO' => ['HOMOLOGACAO', 52, 'Documento do fornecedor vencendo', 'Supplier document expiring', 'Documento del proveedor por vencer', 'Usuário do fornecedor', 'Responsável interno', 'LE', 30, 0, 0],
        'FO_DOC_VENCIDO' => ['HOMOLOGACAO', 53, 'Documento do fornecedor vencido', 'Supplier document expired', 'Documento del proveedor vencido', 'Usuário do fornecedor', 'Responsável interno', 'GE', 1, 7, 0],
        'FO_DOC_REACAO' => ['HOMOLOGACAO', 54, 'Documento do fornecedor: reação atingida', 'Supplier document: reaction date reached', 'Documento del proveedor: reacción alcanzada', 'Usuário do fornecedor', 'Responsável interno', 'GE', 0, 30, 0],
        'FO_FUNC_DOC_PENDENTE' => ['HOMOLOGACAO', 55, 'Documento de funcionário pendente com o fornecedor', 'Employee document pending with the supplier', 'Documento de empleado pendiente con el proveedor', 'Responsável do fornecedor', 'Responsável interno', 'GE', 0, 7, 0],
        'FO_FUNC_DOC_VENCIDO' => ['HOMOLOGACAO', 56, 'Documento de funcionário vencido', 'Employee document expired', 'Documento de empleado vencido', 'Responsável do fornecedor', 'Responsável interno', 'GE', 1, 7, 0],
        'FO_FUNC_DOC_REACAO' => ['HOMOLOGACAO', 57, 'Documento de funcionário: reação atingida', 'Employee document: reaction date reached', 'Documento de empleado: reacción alcanzada', 'Responsável do fornecedor', 'Responsável interno', 'GE', 0, 7, 0],
        // Requisitos Legais
        'LEG_SEM_SITUACAO' => ['LEGAL', 70, 'Requisito sem situação de cumprimento', 'Requirement without compliance status', 'Requisito sin situación de cumplimiento', 'Responsável pela situação', '', 'GE', 0, 30, 0],
        'LEG_NAO_ATENDIDO' => ['LEGAL', 71, 'Requisito não atendido', 'Requirement not met', 'Requisito no atendido', 'Responsável pela situação', '', 'GE', 0, 30, 0],
        'LEG_AVALIACAO_VENCIDA' => ['LEGAL', 72, 'Avaliação do requisito vencida', 'Requirement assessment overdue', 'Evaluación del requisito vencida', 'Responsável pela situação', '', 'GE', 1, 30, 0],
        'LEG_PLANO_ABERTO' => ['LEGAL', 73, 'Plano de ação do requisito em aberto', 'Requirement action plan open', 'Plan de acción del requisito abierto', 'Responsável pela ação', '', 'GE', 0, 30, 0],
        'LEG_PLANO_CONCLUIDO' => ['LEGAL', 74, 'Plano de ação do requisito concluído', 'Requirement action plan completed', 'Plan de acción del requisito concluido', 'Responsável pela ação', '', 'GE', 0, 0, 0],
        'LEG_AVALIACAO_VENCENDO' => ['LEGAL', 76, 'Avaliação do requisito vencendo', 'Requirement assessment due soon', 'Evaluación del requisito por vencer', 'Responsável pela situação', '', 'LE', 10, 0, 0],
        'LEG_SEM_DATA_AVALIACAO' => ['LEGAL', 75, 'Requisito sem data de vencimento da avaliação', 'Requirement without assessment due date', 'Requisito sin fecha de vencimiento de la evaluación', 'Responsável pela situação', '', 'GE', 0, 30, 0],
        // Medição e Monitoramento (calibração)
        'MM_CALIBRACAO_VENCIDA' => ['MEDICAO', 80, 'Calibração / intervenção vencida', 'Calibration / service overdue', 'Calibración / intervención vencida', 'Responsável pelo equipamento', '', 'GE', 1, 7, 0],
        'MM_CALIBRACAO_REACAO' => ['MEDICAO', 81, 'Calibração: data de reação atingida', 'Calibration: reaction date reached', 'Calibración: fecha de reacción alcanzada', 'Responsável pelo equipamento', '', 'GE', 0, 7, 0],
        // Eventos do sistema anterior ainda sem equivalente no greenportal (ficam indisponíveis; as regras migradas aparecem desligadas)
        'MM_PLANO_ABERTO' => ['MEDICAO', 82, 'Medição com plano de ação em andamento', 'Measurement with action plan in progress', 'Medición con plan de acción en curso', 'Responsável pela ação', '', 'GE', 0, 30, 0],
        'MM_MEDICAO_VENCIDA' => ['MEDICAO', 83, 'Medição vencida', 'Measurement overdue', 'Medición vencida', 'Responsável pela medição', '', 'GE', 1, 7, 0],
        'MM_MEDICAO_REACAO' => ['MEDICAO', 84, 'Medição com data de reação vencida', 'Measurement reaction date overdue', 'Medición con fecha de reacción vencida', 'Responsável pela medição', '', 'GE', 0, 7, 0],
        'FO_FUNC_PENDENTE_EMPRESA' => ['HOMOLOGACAO', 58, 'Funcionário cadastrado pelo fornecedor pendente com a empresa', 'Employee added by the supplier pending with the company', 'Empleado registrado por el proveedor pendiente con la empresa', 'Responsável interno', '', 'GE', 0, 7, 0],
        'NC_FORNECEDOR_CRIADA' => ['NC', 22, 'NC de fornecedor criada (aviso ao fornecedor)', 'Supplier NC created (notice to the supplier)', 'NC de proveedor creada (aviso al proveedor)', 'Lista de distribuição da NC', '', 'GE', 0, 0, 0],
        'GED_DOC_VENCIDO' => ['DOCUMENTOS', 100, 'Documento vencido', 'Document expired', 'Documento vencido', 'Responsável pelo documento', '', 'GE', 1, 7, 0],
        'GED_DOC_REACAO' => ['DOCUMENTOS', 101, 'Documento precisando de reaprovação', 'Document needing re-approval', 'Documento que necesita reaprobación', 'Responsável pelo documento', '', 'GE', 0, 7, 0],
        'EV_EVENTO' => ['EVENTOS', 110, 'Aviso de evento (data inicial)', 'Event notice (start date)', 'Aviso de evento (fecha inicial)', 'Participantes do evento', '', 'LE', 0, 0, 0],
        'OM_SEM_PLANO' => ['OBJETIVOS', 120, 'Programa de gestão sem plano de ação', 'Management program without action plan', 'Programa de gestión sin plan de acción', 'Líder do objetivo', '', 'GE', 0, 30, 0],
        'OM_ACAO_ATRASADA' => ['OBJETIVOS', 121, 'Ação do programa de gestão em atraso', 'Management program action overdue', 'Acción del programa de gestión atrasada', 'Responsável pela ação', '', 'GE', 1, 7, 0],
        'PERSONALIZADA' => ['PERSONALIZADAS', 300, 'Regra personalizada', 'Custom rule', 'Regla personalizada', 'Escolhido na regra', '', 'GE', 0, 7, 0],
        'SEM_EQUIVALENTE' => ['OUTROS', 200, 'Regra do sistema anterior sem equivalente', 'Previous system rule without equivalent', 'Regla del sistema anterior sin equivalente', '—', '', 'GE', 0, 0, 0],
        // Help Desk (ainda no sistema anterior)
        'HD_PENDENTE_CLIENTE' => ['HELPDESK', 90, 'Chamado pendente com o solicitante', 'Ticket pending with the requester', 'Ticket pendiente con el solicitante', 'Solicitante', '', 'GE', 0, 7, 0],
    ];
    public const MODULOS = ['NC' => ['Não Conformidades', 'Nonconformities', 'No Conformidades'], 'LICENCAS' => ['Licenças', 'Licenses', 'Licencias'],
        'HOMOLOGACAO' => ['Homologação de Fornecedores', 'Supplier Approval', 'Homologación de Proveedores'], 'LEGAL' => ['Requisitos Legais', 'Legal Requirements', 'Requisitos Legales'],
        'MEDICAO' => ['Medição e Monitoramento', 'Measurement and Monitoring', 'Medición y Monitoreo'], 'HELPDESK' => ['Help Desk', 'Help Desk', 'Mesa de ayuda'],
        'DOCUMENTOS' => ['Documentos', 'Documents', 'Documentos'], 'EVENTOS' => ['Eventos', 'Events', 'Eventos'], 'OBJETIVOS' => ['Objetivos e Metas', 'Objectives and Targets', 'Objetivos y Metas'],
        'PERSONALIZADAS' => ['Personalizadas', 'Custom', 'Personalizadas'], 'OUTROS' => ['Outros', 'Others', 'Otros']];
    /** Repetição em dias → nome do sistema anterior (a tela mostra como no legado). */
    public const REPETICAO_NOME = [0 => 'Uma vez', 1 => 'Diário', 7 => 'Semanal', 15 => 'Quinzenal', 30 => 'Mensal', 60 => 'Bimestral'];
    /** Tela do legado (configuracoes/politicaemails.php): "Regras de envio" — tabela.campo → rótulo mostrado. */
    public const LEGADO_CAMPOS = [
        'regras_seguranca_arquivo.dtvencimento' => 'Documentos,Data de Vencimento', 'regras_seguranca_arquivo.dtreacao' => 'Documentos,Data de reação', 'ged_documentos.dtvencimento' => 'GED,Data de Vencimento',
        'ged_documentos.NRDIAS_REACAO' => 'GED,Reação', 'li_planodeacao.STATUS' => 'Documentos Licenciatorios, status plano de ação', 'li_licencas.DATA_VALIDADE<Now() and li_planodeacao.STATUS' => 'Documentos Licenciatorios, com data de validade vencida e status do plano de ação',
        'li_licencas.DATA_VALIDADE' => 'Documentos Licenciatorios, data de validade', 'li_licencas.DATA_VALIDADE_15DIAS_E_EM_PROTOCOLO' => 'Documentos Licenciatorios, data de validade a 15 dias do vencimento e Em protocolo', 'li_licencas.DATA_VALIDADE_VENCIDA_E_EM_PROTOCOLO' => 'Documentos Licenciatorios, data de validade vencida e Em protocolo',
        'li_licencas.DATA_REACAO2' => 'Documentos Licenciatorios, data de reação SLC', 'li_licencas.DATA_REACAO' => 'Documentos Licenciatorios, data de reação', 'li_licencas.DATA_PROTOCOLO' => 'Documentos Licenciatorios, data de protocolo',
        'li_planodeacao.DATAINICIAL' => 'Documentos Licenciatorios, Data inicial da ação', 'li_planodeacao.DATAFINAL' => 'Documentos Licenciatorios, Data final da ação', 'li_planodeacao.CODGRUPO' => 'Documentos Licenciatorios, Grupo Responsável',
        'ev_eventos.datainicial' => 'Lembrar conforme a regra estipulada no evento.', 'legislacaoxsituacao.DSCSITUACAO' => 'Requisito legal,Situação do requisito legal', 'legislacaoxsituacao.ATENDIDO' => 'Requisito legal,Atendido do requisito legal',
        'legislacaoxsituacao.DATA_DE_AVALIACAO' => 'Requisito legal,Data de avaliação da situação', 'legislacaoxsituacao.DATA_DE_VENCIMENTO_AVALIACAO' => 'Requisito legal,Data de vencimento da avaliação da situação', 'planodeacao.status' => 'Status do plano de ação do requisito legal',
        'HD_OCORRENCIAS.STATUS' => 'Help Desk, status', 'nc_indicacao_ocorrencia.ETAPA' => 'Não Conformidade, Etapa', 'nc_indicacao_ocorrencia.DATA_DE_CONCLUSAO_PREVISTA' => 'Não Conformidade, Data de conclusão prevista.',
        'nc_indicacao_ocorrencia.LISTA' => 'Não Conformidade, Enviar a comunicação da exitencia da Não Conformidade', 'nc_indicacao_ocorrencia.PLANODEACAOFECHADO' => 'Não Conformidade, Avisar o responsavel pela analise da causa raiz que os planos de ação foram completados.', 'nc_indicacao_ocorrencia.CAUSASEMPLANODEACAO' => 'Não Conformidade, Avisar o responsavel pela analise da causa raiz que necessitar criar um plano de ação para uma causa.',
        'nc_indicacao_ocorrencia.data_de_envia_analise_eficacia' => 'Não Conformidade, Analise da eficácia acima de 90 dias sem ação.', 'nc_indicacao_ocorrencia.FORNECEDOR_CRIACAO_NC' => 'Não Conformidade, Criação de NC para fornecedor.', 'nc_planodeacao.STATUS' => 'Não Conformidade, Status do plano de ação.',
        'nc_planodeacao.DATAINICIAL' => 'Não Conformidade, Data Inicial do plano de ação.', 'nc_planodeacao.DATAFINAL' => 'Não Conformidade, Data Final do plano de ação.', 'nc_planodeacao.MODIFICADO' => 'Não Conformidade, Plano de Ação modificado',
        'nc_planodeacao.FORNECEDOR.SEMPREENCHIMENTO' => 'Não Conformidade, Plano de Ação não preenchido pelo fornecedor', 'nearmiss_nc_indicacao_ocorrencia.ETAPA' => 'Near Miss, Etapa', 'nearmiss_nc_indicacao_ocorrencia.DATA_DE_CONCLUSAO_PREVISTA' => 'Near Miss, Data de conclusão prevista.',
        'nearmiss_nc_planodeacao.STATUS' => 'Near Miss, Status do plano de ação.', 'mm_planodeacao.status' => 'Medição e Monitoramento, status do plano de ação', 'mm_monitoramento.DATA_MEDICAO' => 'Medição e Monitoramento, data de medição',
        'mm_monitoramento.DATA_REACAO' => 'Medição e Monitoramento, data de reação', 'MM_CONTROLEEQUIPAMENTO.VALIDADE_INTERVENCAO1' => 'Controle Calibração; Validade da Intervenção', 'MM_CONTROLEEQUIPAMENTO.VALIDADE_INTERVENCAO2' => 'Controle Reagente,Validade da Intervenção',
        'MM_CONTROLEEQUIPAMENTO.VALIDADE_INTERVENCAO3' => 'Controle Padrões; Validade da Intervenção', 'MM_CONTROLEEQUIPAMENTO.VALIDADE_FABRICANTE2' => 'Controle Reagente, Solução e Indicador; Validade do Fabricante', 'MM_CONTROLEEQUIPAMENTO.VALIDADE_FABRICANTE3' => 'Controle Padrões; Validade do Fabricante',
        'MM_CONTROLEEQUIPAMENTO.DATA_REACAO' => 'Controle Calibração, data de reação', 'MM_CONTROLEEQUIPAMENTO.DATA_REACAO2' => 'Controle Reagente, data de reação', 'MM_CONTROLEEQUIPAMENTO.DATA_REACAO3' => 'Controle Padrões, data de reação',
        'MM_CONTROLEEQUIPAMENTO.VENCIDO1' => 'Controle Calibração, VENCIDO', 'MM_CONTROLEEQUIPAMENTO.VENCIDO2' => 'Controle Reagente, VENCIDO', 'MM_CONTROLEEQUIPAMENTO.VENCIDO3' => 'Controle Padrões, VENCIDO',
        'objetivosmetas_acoes.ACAO' => 'Objetivos e metas,sem plano de ação', 'objetivosmetas_acoes.DATA_TERMINO' => 'Objetivos e metas,data de termino', 'objetivosmetas_acoes.DATA_INICIO' => 'Objetivos e metas,data de inicio',
        'objetivosmetas_acoes.STATUS' => 'Objetivos e metas Plano de acao Status', 'fo_planodeacao.datainicial' => 'Homologação de Fornecedores, data inicial da ação do plano de ação.', 'fo_planodeacao.datafinal' => 'Homologação de Fornecedores, data final da ação do plano de ação.',
        'fo_planodeacao.status' => 'Homologação de Fornecedores, status da ação do plano de ação.', 'fo_fornecedorxcriterios.datadevalidade' => 'Homologação de Fornecedores, Critérios do fornecedor data de validade.', 'fo_fornecedorxcriterios.datadevalidade_semprotocolo' => 'Homologação de Fornecedores, Critérios do fornecedor data de validade sem protocolo.',
        'fo_fornecedorxcriterios.datadereacao' => 'Homologação de Fornecedores, Critérios do fornecedor nr de dias antes da validade.', 'fo_fornecedorxcriterios.situacao' => 'Homologação de Fornecedores, Situação dos documentos do fornecedor.', 'fo_fornecedorxcriterios.enviadoodocumento' => 'Homologação de Fornecedores, Envio de documentos em critérios.',
        'fo_fornecedorxcriterios.criardocumento' => 'Homologação de Fornecedores, Criação de registro de documento do fornecedor.', 'fo_funcionarioxtiposxcriterios.situacao' => 'Homologação de Fornecedores, Situação dos documentos do funcionário.', 'fo_funcionarios.situacao' => 'Homologação de Fornecedores, Situação do funcionario.',
        'fo_fornecedoresxtipofornecedores.datavalidade' => 'Homologação de Fornecedores, Data validade auditoria.', 'fo_fornecedoresxtipofornecedores.datareacao' => 'Homologação de Fornecedores, Dias reação auditoria.', 'fo_funcionarioxtiposxcriterios.datadevalidade' => 'Homologação de Fornecedores, Critérios do funcionario data de validade..',
        'fo_funcionarioxtiposxcriterios.datadereacao' => 'Homologação de Fornecedores, Critérios do funcionario data de reação..',
    ];
    /** Tela do legado: "Enviar para usuario" — tabela.campo → rótulo mostrado. */
    public const LEGADO_USUARIOS = [
        'regras_seguranca_arquivo.r_object_id' => 'Documentos, usuario responsavel', 'ged_documentos.CODUSUARIO_CRIADOR' => 'GED, usuario responsavel', 'li_planodeacao.CODUSUARIO' => 'Documentos licenciatórios, responsavel pelo plano de ação',
        'li_licencas.CODUSUARIO' => 'Documentos licenciatórios, responsavel pela licença.', 'li_licencas.CODGRUPO_VALIDADE' => 'Documentos licenciatórios, Grupo Validade.', 'li_licencas.CODGRUPO_REACAO' => 'Documentos licenciatórios, Grupo Reação.',
        'li_licencas.CODGRUPO_PROTOCOLO' => 'Documentos licenciatórios, Grupo Protocolo.', 'li_condicionantes.codusuario' => 'Documentos licenciatórios, responsavel pela condicionante.', 'legislacaoxsituacao.CODUSUARIO' => 'Requisito legal,Responsavel pela situação',
        'planodeacao.codusuario' => 'Requisito legal, Responsavel pela ação do plano de ação.', 'HD_OCORRENCIAS.CODUSUARIO' => 'Help Desk, responsável pela ocorrencia.', 'nearmiss_nc_planodeacao.CODUSUARIO' => 'Near Miss, reponsável pela ação do plano de ação.',
        'nearmiss_nc_indicacao_ocorrencia.CODUSUARIO_RESPONSAVEL' => 'Near Miss, reponsável não conformidade.', 'nearmiss_nc_indicacao_ocorrencia.listadedistribuicao' => 'Near Miss, lista de distribuição.', 'nc_planodeacao.CODUSUARIO' => 'Não Conformidade, reponsável pela ação do plano de ação.',
        'nc_indicacao_ocorrencia.CODUSUARIO_EMISSOR' => 'Não Conformidade, emissor.', 'nc_indicacao_ocorrencia.CODUSUARIO_RESPONSAVEL' => 'Não Conformidade, reponsável pela Analise da causa raiz.', 'nc_indicacao_ocorrencia.CODUSUARIO_GESTOR' => 'Não Conformidade, gestor.',
        'MM_CONTROLEEQUIPAMENTO.CODUSUARIO_RESPONSAVEL' => 'Controles Responsavel', 'nc_indicacao_ocorrencia.listadedistribuicao' => 'Não Conformidade, lista de distribuição.', 'mm_planodeacao.codusuario' => 'Medição e Monitoramento Plano de ação, Resposavel',
        'mm_monitoramento.CODUSUARIO' => 'Medição e Monitoramento, Resposavel', 'objetivosmetas.LIDER' => 'Objetivos e metas,Lider', 'objetivosmetas_acoes.RESPONSAVEL' => 'Objetivos e metas,responsável pela ação',
        'fo_planodeacao.codusuario' => 'Homologação de Fornecedores, Responsavel Plano de ação.', 'fo_fornecedores.codusuario_responsavel_fornecedor' => 'Homologação de Fornecedores, Responsavel pelo fornecedor.', 'fo_fornecedorxcriterios.codusuario' => 'Homologação de Fornecedores, Documentos do fornecedor, usuario responsavel da empresa.',
        'fo_fornecedorxcriterios.codusuario_fornecedor' => 'Homologação de Fornecedores, Documentos do fornecedor, usuario responsavel do fornecedor.', 'fo_funcionarioxtiposxcriterios.codusuario' => 'Homologação de Fornecedores, Documentos do funcionario, usuario responsavel da empresa.', 'fo_funcionarioxtiposxcriterios.codusuario_responsavel_fornecedor' => 'Homologação de Fornecedores, Documentos do funcionario, usuario responsavel do fornecedor.',
        'usuarios.codfornecedor' => 'Usuário do fornecedor.',
    ];
    /** Tela do legado: "Comparação" — expressão → rótulo (NOW()-30 etc.). */
    public const LEGADO_COMPARACAO = [
        'DATE_ADD(CURDATE(), INTERVAL -1 YEAR)' => '1 ANO ATRAS', 'DATE_ADD(CURDATE(), INTERVAL -30 DAY)' => 'NOW()-30', 'DATE_ADD(CURDATE(), INTERVAL -15 DAY)' => 'NOW()-15',
        'DATE_ADD(CURDATE(), INTERVAL -10 DAY)' => 'NOW()-10', 'DATE_ADD(CURDATE(), INTERVAL -7 DAY)' => 'NOW()-7', 'DATE_ADD(CURDATE(), INTERVAL 30 DAY)' => 'NOW()+30',
        'DATE_ADD(CURDATE(), INTERVAL 15 DAY)' => 'NOW()+15', 'DATE_ADD(CURDATE(), INTERVAL 10 DAY)' => 'NOW()+10', 'DATE_ADD(CURDATE(), INTERVAL 7 DAY)' => 'NOW()+7',
        'Em criacao' => 'Em criação',
    ];

    /** Rótulo do legado (busca sem diferenciar maiúsculas); sem rótulo, devolve o próprio valor. */
    public static function rotuloLegado(array $mapa, ?string $valor): string
    {
        $v = trim((string)$valor);
        if ($v === '') return '';
        foreach ($mapa as $k => $r) if (strcasecmp((string)$k, $v) === 0) return $r;
        return $v;
    }
    /** Repetição do legado → dias (frequências exageradas corrigidas, decisão do usuário). */
    public const REPETICAO = ['Uma vez' => [0, ''], 'Minutos' => [7, 'a cada 100 minutos no legado → semanal'], 'Horas' => [7, 'a cada 100 horas no legado → semanal'],
        'Diario' => [1, ''], 'Semanal' => [7, ''], 'Quinzenal' => [15, ''], 'Mensal' => [30, ''], 'Bimestral' => [60, '']];

    /** Texto dos parâmetros e variáveis das procedures em utf8mb4_unicode_ci (o padrão do banco pode ser utf8mb4_0900_ai_ci: "Illegal mix of collations"). */
    private static function proc(string $sql): string
    {
        return (string)preg_replace('/\b((?:VAR)?CHAR\(\d+\)|TEXT)(?!\s*(?:CHARACTER|COLLATE))(?=[\s,);])/', '$1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $sql);
    }

    private static function q(string $n): string { return '`' . str_replace('`', '``', $n) . '`'; }
    private static function s(string $expr, int $len = 300): string { return "CONVERT(LEFT(COALESCE($expr, ''), $len) USING utf8mb4) " . self::U; }

    /** Colunas (minúsculas => nome real) de uma tabela/view do banco; [] se não existe. Nome da tabela sem diferenciar maiúsculas. */
    private static function tabela(PDO $pdo, string $banco, string $tabela): array
    {
        $s = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND LOWER(TABLE_NAME) = LOWER(?) ORDER BY ORDINAL_POSITION');
        $s->execute([$banco, $tabela]); $r = $s->fetchAll(PDO::FETCH_NUM); $s->closeCursor();
        $c = []; foreach ($r as [$t, $col]) { $c['@'] = $t; $c[strtolower($col)] = $col; }
        return $c;
    }

    // ------------------------------------------------------------------ candidatos (uma parte por evento)

    /**
     * Partes da view: evento => SELECT com as colunas EVENTO, REGISTRO, CHAVE, CODUSUARIO, CODUSUARIO2, CODLISTA, CODGRUPO, DIAS, FILTRO,
     * TITULO, TEXTO, LINK, ORIGEM_REG, CRIADA_EM. Evento sem as tabelas/colunas no banco não entra (indisponível).
     */
    public static function partes(PDO $pdo, string $banco): array
    {
        $p = [];
        $S = [self::class, 's'];
        $linha = static function (string $evt, string $reg, string $chave, string $u, string $u2, string $lista, string $grupo, string $dias, string $filtro,
                                   string $titulo, string $texto, string $link, string $origem, string $criada, string $resto, string $detalhe = "''") use ($S): string {
            return "SELECT CONVERT('$evt' USING utf8mb4) " . self::U . " AS EVENTO, " . $S("CAST($reg AS CHAR)", 60) . " AS REGISTRO, " . $S($chave, 40) . " AS CHAVE,
       CAST(COALESCE($u, 0) AS SIGNED) AS CODUSUARIO, CAST(COALESCE($u2, 0) AS SIGNED) AS CODUSUARIO2, CAST(COALESCE($lista, 0) AS SIGNED) AS CODLISTA,
       CAST(COALESCE($grupo, 0) AS SIGNED) AS CODGRUPO, CAST(COALESCE($dias, 0) AS SIGNED) AS DIAS, " . $S("CAST($filtro AS CHAR)", 40) . " AS FILTRO,
       " . $S($titulo, 300) . " AS TITULO, " . $S($texto, 500) . " AS TEXTO, " . $S($link, 300) . " AS LINK, " . $S($origem, 12) . " AS ORIGEM_REG, $criada AS CRIADA_EM,
       " . $S($detalhe, 2000) . " AS DETALHE
  $resto";
        };
        // 428.5: detalhe do item como no legado ("Campo: valor" um por linha; campo vazio não aparece)
        $us = self::tabela($pdo, $banco, 'usuarios');
        $nomeU = static fn(string $expr): string => isset($us['nome'], $us['codusuario'])
            ? "(SELECT COALESCE(NULLIF(TRIM(uu.nome), '')" . (isset($us['userid']) ? ', uu.userid' : '') . ") FROM usuarios uu WHERE uu.codusuario = $expr LIMIT 1)" : 'NULL';
        $un = self::tabela($pdo, $banco, 'unidades');
        $nomeUn = static fn(string $expr): string => isset($un['codunidade'], $un['dscunidade']) ? "(SELECT un.DSCUNIDADE FROM unidades un WHERE un.CODUNIDADE = $expr LIMIT 1)" : 'NULL';
        $dt = static fn(string $e): string => "IF(YEAR($e) > 1900, DATE_FORMAT($e, '%d/%m/%Y'), NULL)";
        $det = static function (array $pares): string {
            $p = [];
            foreach ($pares as $rot => $v) if ($v !== null && $v !== 'NULL') $p[] = "IF(NULLIF(TRIM(CAST($v AS CHAR)), '') IS NULL, NULL, CONCAT('$rot: ', LEFT(TRIM(CAST($v AS CHAR)), 300)))";
            return $p ? "CONCAT_WS('\\n', " . implode(', ', $p) . ')' : "''";
        };
        // ---------- NC
        $nc = self::tabela($pdo, $banco, 'vw_nc_lembrete_candidatos');
        $base = self::tabela($pdo, $banco, 'vw_nc_lembrete_base');
        $oc = self::tabela($pdo, $banco, 'nc_indicacao_ocorrencia');
        $pl = self::tabela($pdo, $banco, 'nc_planodeacao');
        $listaNc = isset($oc['listadedistribuicao']) ? 'o.`' . $oc['listadedistribuicao'] . '`' : '0';
        $ocC = static fn(string $k, string $al = 'o'): ?string => isset($oc[strtolower($k)]) ? "$al.`" . $oc[strtolower($k)] . '`' : null;
        $detNc = $det(['Identificação' => $ocC('IDENTIFICACAO'), 'Etapa' => $ocC('ETAPA'), 'Data da ocorrência' => ($x = $ocC('DATA_OCORRENCIA')) ? $dt($x) : null,
            'Conclusão prevista' => ($x = $ocC('DATA_DE_CONCLUSAO_PREVISTA')) ? $dt($x) : null, 'Gestor' => ($x = $ocC('CODUSUARIO_GESTOR')) ? $nomeU($x) : null,
            'Responsável pela análise' => ($x = $ocC('CODUSUARIO_RESPONSAVEL')) ? $nomeU($x) : null]);
        $detAcao = static fn(string $pa): string => $det(['Ação' => "LEFT(COALESCE($pa.ACAO, ''), 200)", 'Responsável pela ação' => $nomeU("$pa.CODUSUARIO"), 'Data final' => $dt("$pa.DATAFINAL"),
            'Status' => "CONCAT(COALESCE($pa.STATUS, 0), '%')"]);
        $linkNc = static fn(string $cod, string $aba): string => "CONCAT('/principal/naoconformidades_ocorrencia.php?codigo=', $cod, '&aba=', $aba)";
        if ($nc) foreach (['GESTOR_PENDENTE', 'EMITENTE_RECUSADA', 'ANALISE_PARADA', 'CONCLUSAO_VENCIDA', 'ACAO_VENCENDO', 'ACAO_VENCIDA', 'EFICACIA_PENDENTE'] as $e)
            $p[$e] = $linha($e, "CONCAT(x.CODOCORRENCIA, IF(x.CODPLANOACAO > 0, CONCAT(':', x.CODPLANOACAO), ''))", "''", 'x.CODUSUARIO', '0', $listaNc, '0', 'x.DIAS',
                'x.CODTIPONAOCONFORMIDADE', "CONCAT('NC ', x.NUMERO, IF(x.SUMARIO = '', '', CONCAT(' — ', x.SUMARIO)))", 'x.TEXTO', $linkNc('x.CODOCORRENCIA', 'x.ABA'), 'x.ORIGEM', 'x.CRIADA_EM',
                "FROM `vw_nc_lembrete_candidatos` x LEFT JOIN `nc_indicacao_ocorrencia` o ON o.CODOCORRENCIA = x.CODOCORRENCIA WHERE x.EVENTO = '$e'", $detNc);
        if ($base && $pl && isset($pl['codcausa'])) {
            $acoes = "nc_planodeacao p LEFT JOIN nc_causas c ON c.CODCAUSA = p.CODCAUSA";
            $ocDe = 'COALESCE(p.CODOCORRENCIA, c.CODOCORRENCIA)';
            $tit = "CONCAT('NC ', b.NUMERO, IF(b.SUMARIO = '', '', CONCAT(' — ', b.SUMARIO)))";
            $criadaAcao = isset($pl['data_de_criacao']) ? 'COALESCE(p.data_de_criacao, b.CRIADA_EM)' : 'b.CRIADA_EM';
            $p['NC_ACAO_ANDAMENTO'] = $linha('NC_ACAO_ANDAMENTO', "CONCAT(b.CODOCORRENCIA, ':', p.CODPLANOACAO)", "''", 'p.CODUSUARIO', '0', $listaNc, '0', "DATEDIFF(CURDATE(), $criadaAcao)",
                'b.CODTIPONAOCONFORMIDADE', $tit, "CONCAT('a ação \"', LEFT(COALESCE(p.ACAO, ''), 80), '\" está em andamento (', COALESCE(p.STATUS, 0), '%)')", $linkNc('b.CODOCORRENCIA', "'analise'"), 'b.ORIGEM', 'b.CRIADA_EM',
                "FROM $acoes JOIN vw_nc_lembrete_base b ON b.CODOCORRENCIA = $ocDe LEFT JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = b.CODOCORRENCIA WHERE COALESCE(p.STATUS, 0) < 100 AND p.CODUSUARIO > 0",
                "CONCAT_WS('\\n', " . $detNc . ", " . $detAcao('p') . ")");
            $p['NC_CONCLUSAO_VENCENDO'] = $linha('NC_CONCLUSAO_VENCENDO', 'b.CODOCORRENCIA', "DATE_FORMAT(b.DATA_DE_CONCLUSAO_PREVISTA, '%Y-%m-%d')", 'a.CODUSUARIO', '0', $listaNc, '0', 'DATEDIFF(b.DATA_DE_CONCLUSAO_PREVISTA, CURDATE())',
                'b.CODTIPONAOCONFORMIDADE', $tit, "CONCAT('a data prevista de conclusão é ', DATE_FORMAT(b.DATA_DE_CONCLUSAO_PREVISTA, '%d/%m/%Y'), ' e você tem ações em aberto')", $linkNc('b.CODOCORRENCIA', "'analise'"), 'b.ORIGEM', 'b.CRIADA_EM',
                "FROM vw_nc_lembrete_base b JOIN (SELECT DISTINCT $ocDe AS OC, p.CODUSUARIO FROM $acoes WHERE COALESCE(p.STATUS, 0) < 100 AND p.CODUSUARIO > 0) a ON a.OC = b.CODOCORRENCIA
  LEFT JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = b.CODOCORRENCIA WHERE b.DATA_DE_CONCLUSAO_PREVISTA >= CURDATE()", $detNc);
            $etapasAbertas = "(b.ETAPA IN ('Com o Gestor', 'Recusado pelo Gestor', 'Em Analise da Causa Raiz', 'Recusado pela Avaliacao da Eficacia') OR b.ETAPA LIKE 'Plano de A%' OR b.ETAPA LIKE 'Avalia%Eficacia')";
            $p['NC_CAUSA_SEM_PLANO'] = $linha('NC_CAUSA_SEM_PLANO', 'b.CODOCORRENCIA', "''", 'b.CODUSUARIO_RESPONSAVEL', '0', $listaNc, '0', 'b.DIAS_PARADA', 'b.CODTIPONAOCONFORMIDADE', $tit,
                "'tem causa sem plano de ação'", $linkNc('b.CODOCORRENCIA', "'analise'"), 'b.ORIGEM', 'b.CRIADA_EM',
                "FROM vw_nc_lembrete_base b LEFT JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = b.CODOCORRENCIA
 WHERE b.CODUSUARIO_RESPONSAVEL > 0 AND $etapasAbertas
   AND EXISTS (SELECT 1 FROM nc_causas c WHERE c.CODOCORRENCIA = b.CODOCORRENCIA AND NOT EXISTS (SELECT 1 FROM nc_planodeacao p WHERE p.CODCAUSA = c.CODCAUSA))", $detNc);
            $temAcao = "SELECT 1 FROM $acoes WHERE $ocDe = b.CODOCORRENCIA";
            $p['NC_PLANO_CONCLUIDO'] = $linha('NC_PLANO_CONCLUIDO', 'b.CODOCORRENCIA', "''", 'b.CODUSUARIO_RESPONSAVEL', '0', $listaNc, '0', '0', 'b.CODTIPONAOCONFORMIDADE', $tit,
                "'todas as ações do plano estão concluídas: siga para a próxima etapa'", $linkNc('b.CODOCORRENCIA', "'analise'"), 'b.ORIGEM', 'b.CRIADA_EM',
                "FROM vw_nc_lembrete_base b LEFT JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = b.CODOCORRENCIA
 WHERE b.CODUSUARIO_RESPONSAVEL > 0 AND (b.ETAPA = 'Em Analise da Causa Raiz' OR b.ETAPA LIKE 'Plano de A%')
   AND EXISTS ($temAcao) AND NOT EXISTS ($temAcao AND COALESCE(p.STATUS, 0) < 100)", $detNc);
            $p['NC_FORNECEDOR_SEM_PLANO'] = $linha('NC_FORNECEDOR_SEM_PLANO', 'b.CODOCORRENCIA', "''", 'b.CODUSUARIO_RESPONSAVEL', '0', $listaNc, '0', 'b.DIAS_PARADA', 'b.CODTIPONAOCONFORMIDADE', $tit,
                "'NC de fornecedor ainda sem plano de ação preenchido'", $linkNc('b.CODOCORRENCIA', "'analise'"), 'b.ORIGEM', 'b.CRIADA_EM',
                "FROM vw_nc_lembrete_base b LEFT JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = b.CODOCORRENCIA
 WHERE b.CODTIPONAOCONFORMIDADE = 1 AND b.CODUSUARIO_RESPONSAVEL > 0 AND b.ETAPA = 'Em Analise da Causa Raiz' AND NOT EXISTS ($temAcao)", $detNc);
        }
        // ---------- Licenças
        $li = self::tabela($pdo, $banco, 'li_licencas');
        if (isset($li['codlicenca'], $li['data_validade'], $li['codusuario'])) {
            $c = static fn(string $k, string $alt = 'NULL'): string => isset($li[$k]) ? 'l.`' . $li[$k] . '`' : $alt;
            $ok = ' AND ' . (isset($li['arquivada']) ? "COALESCE(l.`{$li['arquivada']}`, 'N') <> 'S'" : '1') . (isset($li['validade_inexistente']) ? " AND COALESCE(l.`{$li['validade_inexistente']}`, 'N') <> 'S'" : '');
            // 29/11/2026: só a versão ATIVA de cada licença gera aviso; versões substituídas, em processamento ou canceladas (Arquivos ›
            // Histórico de versões) avisavam de novo pela validade antiga.
            if (isset($li['status_versao'])) $ok .= " AND COALESCE(NULLIF(TRIM(l.`{$li['status_versao']}`), ''), 'ATIVA') = 'ATIVA'";
            $prot = isset($li['emprotocolo']) ? "COALESCE(l.`{$li['emprotocolo']}`, '') = 'S'" : '0';
            $tit = "COALESCE(NULLIF(TRIM(" . $c('dsclicenca', "''") . "), ''), CONCAT('Licença ', l.CODLICENCA))";
            $link = "'/principal/manutencaolegal_licencas.php'";
            $val = "l.`{$li['data_validade']}`";
            $detLic = $det(['Unidade' => isset($li['codunidade']) ? $nomeUn($c('codunidade')) : null, 'Número' => $c('numero_licenca'), 'Órgão emissor' => $c('orgao_emissor'),
                'Data de validade' => $dt($val), 'Data de reação' => isset($li['data_reacao']) ? $dt($c('data_reacao')) : null,
                'Em protocolo' => isset($li['emprotocolo']) ? "IF($prot, CONCAT('Sim', IF(YEAR(" . $c('protocolado_em', 'NULL') . ") > 1900, CONCAT(' (', DATE_FORMAT(" . $c('protocolado_em', 'NULL') . ", '%d/%m/%Y'), ')'), '')), 'Não')" : null,
                'Nº do protocolo' => $c('numero_protocolo'), 'Responsável' => $nomeU($c('codusuario', '0')), 'Observação' => isset($li['observacao']) ? "LEFT(" . $c('observacao') . ", 300)" : null]);
            $mk = static fn(string $evt, string $chave, string $grupo, string $dias, string $texto, string $onde) => $linha($evt, 'l.CODLICENCA', $chave, $c('codusuario', '0'), '0', $c('codlista', '0'), $grupo, $dias, "''", $tit, $texto, $link, "''", 'NULL', "FROM li_licencas l WHERE $onde$ok", $detLic);
            $p['LIC_VENCENDO'] = $mk('LIC_VENCENDO', "DATE_FORMAT($val, '%Y-%m-%d')", $c('codgrupo_validade', '0'), "DATEDIFF($val, CURDATE())", "CONCAT('vence em ', DATE_FORMAT($val, '%d/%m/%Y'))", "$val >= CURDATE() AND NOT $prot");
            $p['LIC_VENCIDA'] = $mk('LIC_VENCIDA', "DATE_FORMAT($val, '%Y-%m-%d')", $c('codgrupo_validade', '0'), "DATEDIFF(CURDATE(), $val)", "CONCAT('venceu em ', DATE_FORMAT($val, '%d/%m/%Y'), ' e não está em protocolo')", "$val > '1900-01-01' AND $val < CURDATE() AND NOT $prot");
            if (isset($li['data_reacao'])) {
                $re = "l.`{$li['data_reacao']}`";
                $p['LIC_REACAO'] = $mk('LIC_REACAO', "DATE_FORMAT($re, '%Y-%m-%d')", $c('codgrupo_reacao', '0'), "DATEDIFF(CURDATE(), $re)", "CONCAT('data de reação ', DATE_FORMAT($re, '%d/%m/%Y'), ' (vence em ', DATE_FORMAT($val, '%d/%m/%Y'), ')')", "$re > '1900-01-01' AND $re <= CURDATE() AND $val >= CURDATE()");
            }
            if (isset($li['data_protocolo'])) {
                $dp = "l.`{$li['data_protocolo']}`";
                $p['LIC_DATA_PROTOCOLO'] = $mk('LIC_DATA_PROTOCOLO', "DATE_FORMAT($dp, '%Y-%m-%d')", $c('codgrupo_protocolo', '0'), "DATEDIFF(CURDATE(), $dp)", "CONCAT('data de protocolo ', DATE_FORMAT($dp, '%d/%m/%Y'), ' atingida')", "$dp > '1900-01-01' AND $dp <= CURDATE() AND NOT $prot");
            }
            if ($prot !== '0') {
                $p['LIC_PROTOCOLO_VENCENDO'] = $mk('LIC_PROTOCOLO_VENCENDO', "DATE_FORMAT($val, '%Y-%m-%d')", $c('codgrupo_protocolo', '0'), "DATEDIFF($val, CURDATE())", "CONCAT('está em protocolo e vence em ', DATE_FORMAT($val, '%d/%m/%Y'))", "$val >= CURDATE() AND $prot");
                $p['LIC_PROTOCOLO_VENCIDO'] = $mk('LIC_PROTOCOLO_VENCIDO', "DATE_FORMAT($val, '%Y-%m-%d')", $c('codgrupo_protocolo', '0'), "DATEDIFF(CURDATE(), $val)", "CONCAT('está em protocolo e venceu em ', DATE_FORMAT($val, '%d/%m/%Y'))", "$val > '1900-01-01' AND $val < CURDATE() AND $prot");
            }
            $lp = self::tabela($pdo, $banco, 'li_planodeacao'); $lc = self::tabela($pdo, $banco, 'li_condicionantes');
            if (isset($lp['codplanoacao'], $lp['codcondicionante'], $lp['codusuario'], $lp['status'], $lc['codlicenca'])) {
                $mkP = static fn(string $evt, string $dias, string $texto, string $onde) => $linha($evt, "CONCAT(l.CODLICENCA, ':', a.CODPLANOACAO)", "''", 'a.CODUSUARIO', '0', $c('codlista', '0'), '0', $dias, "''", $tit, $texto, $link, "''", 'NULL',
                    "FROM li_planodeacao a JOIN li_condicionantes k ON k.CODCONDICIONANTE = a.CODCONDICIONANTE JOIN li_licencas l ON l.CODLICENCA = k.CODLICENCA WHERE COALESCE(a.STATUS, 0) < 100 AND a.CODUSUARIO > 0 AND $onde$ok",
                    $det(['Condicionante' => isset($lc['dsccondicionante']) ? 'LEFT(k.DSCCONDICIONANTE, 300)' : null, 'Ação' => 'LEFT(a.ACAO, 300)', 'Responsável' => $nomeU('a.CODUSUARIO'),
                        'Data inicial' => isset($lp['datainicial']) ? $dt('a.DATAINICIAL') : null, 'Data final' => isset($lp['datafinal']) ? $dt('a.DATAFINAL') : null, 'Status' => "CONCAT(COALESCE(a.STATUS, 0), '%')"]));
                $acao = "LEFT(COALESCE(a.ACAO, ''), 80)";
                $p['LIC_PLANO_ABERTO'] = $mkP('LIC_PLANO_ABERTO', '0', "CONCAT('a ação \"', $acao, '\" da condicionante está em aberto (', COALESCE(a.STATUS, 0), '%)')", '1');
                if (isset($lp['datainicial'])) $p['LIC_PLANO_INICIO'] = $mkP('LIC_PLANO_INICIO', 'DATEDIFF(CURDATE(), a.DATAINICIAL)', "CONCAT('a ação \"', $acao, '\" começa em ', DATE_FORMAT(a.DATAINICIAL, '%d/%m/%Y'))", "a.DATAINICIAL > '1900-01-01' AND a.DATAINICIAL <= CURDATE()");
                if (isset($lp['datafinal'])) $p['LIC_PLANO_VENCIDO'] = $mkP('LIC_PLANO_VENCIDO', 'DATEDIFF(CURDATE(), a.DATAFINAL)', "CONCAT('a ação \"', $acao, '\" venceu em ', DATE_FORMAT(a.DATAFINAL, '%d/%m/%Y'))", "a.DATAFINAL > '1900-01-01' AND a.DATAFINAL < CURDATE()");
            }
        }
        // ---------- Homologação
        $fk = self::tabela($pdo, $banco, 'fo_fornecedorxcriterios'); $ff = self::tabela($pdo, $banco, 'fo_fornecedores');
        if (isset($fk['codfornecedorxcriterios'], $fk['codfornecedor'], $fk['situacao'], $ff['codfornecedor'])) {
            $cr = self::tabela($pdo, $banco, 'fo_criteriofornecedores');
            $forn = "COALESCE(NULLIF(TRIM(f.nomefantasia), ''), NULLIF(TRIM(f.razaosocial), ''), CONCAT('Fornecedor ', f.codfornecedor))";
            $doc = isset($cr['dscriterio']) ? "COALESCE(NULLIF(TRIM(cf.DSCRITERIO), ''), CONCAT('documento ', k.codcriterio))" : "CONCAT('documento ', k.codcriterio)";
            $joinCr = isset($cr['dscriterio']) && isset($fk['codcriterio']) ? 'LEFT JOIN fo_criteriofornecedores cf ON cf.codcriteriofornecedor = k.codcriterio' : '';
            if ($joinCr === '') $doc = "CONCAT('documento ', k.codfornecedorxcriterios)";
            $ativo = isset($ff['ativadofor']) ? " AND COALESCE(f.ativadofor, 'Sim') = 'Sim'" : '';
            $u1 = isset($fk['codusuario_fornecedor']) ? 'k.codusuario_fornecedor' : '0'; $u2 = isset($fk['codusuario']) ? 'k.codusuario' : '0';
            $link = "CONCAT('/principal/homologacaofornecedor_fornecedor.php?codigo=', f.codfornecedor)";
            $docOk = "COALESCE(k.situacao, '') NOT IN ('NA', 'Não enviar ao fornecedor', 'Aprovado sem validade')";
            $kc = static fn(string $col): ?string => isset($fk[$col]) ? 'k.`' . $fk[$col] . '`' : null;
            $detFo = $det(['Unidade' => isset($ff['codunidade']) ? $nomeUn('f.codunidade') : null, 'Razão social' => isset($ff['razaosocial']) ? 'f.razaosocial' : null, 'Documento' => $doc,
                'Data de validade' => ($x = $kc('datadevalidade')) ? $dt($x) : null, 'Reação (dias antes da validade)' => ($x = $kc('datadereacao')) ? "IF($x > 0, $x, NULL)" : null,
                'Situação da documentação' => 'k.situacao', 'Incluído no contrato' => $kc('incluidocontrato'),
                'Responsável pelo critério' => ($x = $kc('codusuario')) ? $nomeU($x) : null, 'Responsável do fornecedor' => ($x = $kc('codusuario_fornecedor')) ? $nomeU($x) : null,
                'Observação' => ($x = $kc('observacao')) ? "LEFT($x, 300)" : null]);
            $mk = static fn(string $evt, string $ua, string $ub, string $chave, string $dias, string $texto, string $onde) => $linha($evt, 'k.codfornecedorxcriterios', $chave, $ua, $ub, '0', '0', $dias, "''",
                "CONCAT($forn, ' — ', $doc)", $texto, $link, "''", 'NULL', "FROM fo_fornecedorxcriterios k JOIN fo_fornecedores f ON f.codfornecedor = k.codfornecedor $joinCr WHERE $onde$ativo", $detFo);
            $p['FO_DOC_PENDENTE_EMPRESA'] = $mk('FO_DOC_PENDENTE_EMPRESA', $u2, '0', "''", '0', "'documento pendente de análise pela empresa'", "k.situacao = 'Pendente com a empresa'");
            $p['FO_DOC_PENDENTE_FORNECEDOR'] = $mk('FO_DOC_PENDENTE_FORNECEDOR', $u1, $u2, "''", '0', "'documento pendente de envio pelo fornecedor'", "k.situacao = 'Pendente com o fornecedor'");
            if (isset($fk['datadevalidade'])) {
                $v = 'k.datadevalidade';
                $p['FO_DOC_VENCENDO'] = $mk('FO_DOC_VENCENDO', $u1, $u2, "DATE_FORMAT($v, '%Y-%m-%d')", "DATEDIFF($v, CURDATE())", "CONCAT('o documento vence em ', DATE_FORMAT($v, '%d/%m/%Y'))", "$v >= CURDATE() AND YEAR($v) > 1999 AND $docOk");
                $p['FO_DOC_VENCIDO'] = $mk('FO_DOC_VENCIDO', $u1, $u2, "DATE_FORMAT($v, '%Y-%m-%d')", "DATEDIFF(CURDATE(), $v)", "CONCAT('o documento venceu em ', DATE_FORMAT($v, '%d/%m/%Y'))", "$v < CURDATE() AND YEAR($v) > 1999 AND $docOk");
                if (isset($fk['datadereacao'])) $p['FO_DOC_REACAO'] = $mk('FO_DOC_REACAO', $u1, $u2, "DATE_FORMAT($v, '%Y-%m-%d')", "DATEDIFF(CURDATE(), $v - INTERVAL k.datadereacao DAY)",
                    "CONCAT('o documento vence em ', DATE_FORMAT($v, '%d/%m/%Y'), ': providencie a renovação')", "k.datadereacao > 0 AND YEAR($v) > 1999 AND $v >= CURDATE() AND $v - INTERVAL k.datadereacao DAY <= CURDATE() AND $docOk");
            }
        }
        $fu = self::tabela($pdo, $banco, 'fo_funcionarioxtiposxcriterios'); $fn = self::tabela($pdo, $banco, 'fo_funcionarios');
        if (isset($fu['codigo'], $fu['codfuncionario'], $fu['situacao'], $fn['codfuncionario'])) {
            $cr = self::tabela($pdo, $banco, 'fo_criteriofuncionarios');
            $joinCr = isset($cr['dscriterio'], $fu['codcriteriofuncionario']) ? 'LEFT JOIN fo_criteriofuncionarios cf ON cf.codcriteriofuncionario = k.codcriteriofuncionario' : '';
            $doc = $joinCr !== '' ? "COALESCE(NULLIF(TRIM(cf.DSCRITERIO), ''), 'documento')" : "'documento'";
            $u1 = isset($fu['codusuario_responsavel_fornecedor']) ? 'k.codusuario_responsavel_fornecedor' : '0'; $u2 = isset($fu['codusuario']) ? 'k.codusuario' : '0';
            $tit = "CONCAT(COALESCE(NULLIF(TRIM(fn.NOME), ''), CONCAT('Funcionário ', fn.CODFUNCIONARIO)), ' — ', $doc)";
            $link = "CONCAT('/principal/homologacaofornecedor_funcionario.php?codigo=', fn.CODFUNCIONARIO)";
            $uc = static fn(string $col): ?string => isset($fu[$col]) ? 'k.`' . $fu[$col] . '`' : null;
            $detFu = $det(['Razão social' => isset($fn['codfornecedor']) && isset($ff['razaosocial']) ? '(SELECT ff.razaosocial FROM fo_fornecedores ff WHERE ff.codfornecedor = fn.CODFORNECEDOR LIMIT 1)' : null,
                'Funcionário' => 'fn.NOME', 'Documento' => $doc, 'Atende ao critério' => $uc('atendeaocriterio'), 'Data de validade' => ($x = $uc('datadevalidade')) ? $dt($x) : null,
                'Situação da documentação' => 'k.situacao', 'Responsável do fornecedor' => ($x = $uc('codusuario_responsavel_fornecedor')) ? $nomeU($x) : null, 'Observação' => ($x = $uc('observacao')) ? "LEFT($x, 300)" : null]);
            $mk = static fn(string $evt, string $chave, string $dias, string $texto, string $onde) => $linha($evt, 'k.codigo', $chave, $u1, $u2, '0', '0', $dias, "''", $tit, $texto, $link, "''", 'NULL',
                "FROM fo_funcionarioxtiposxcriterios k JOIN fo_funcionarios fn ON fn.CODFUNCIONARIO = k.codfuncionario $joinCr WHERE $onde" . (isset($fn['ativo']) ? " AND COALESCE(fn.ativo, 1) <> 0" : ''), $detFu);
            $p['FO_FUNC_DOC_PENDENTE'] = $mk('FO_FUNC_DOC_PENDENTE', "''", '0', "'documento do funcionário pendente de envio pelo fornecedor'", "k.situacao = 'Pendente com o fornecedor'");
            if (isset($fu['datadevalidade'])) {
                $v = 'k.datadevalidade';
                $p['FO_FUNC_DOC_VENCIDO'] = $mk('FO_FUNC_DOC_VENCIDO', "DATE_FORMAT($v, '%Y-%m-%d')", "DATEDIFF(CURDATE(), $v)", "CONCAT('o documento do funcionário venceu em ', DATE_FORMAT($v, '%d/%m/%Y'))", "$v < CURDATE() AND YEAR($v) > 1999");
                if (isset($fu['datadereacao'])) $p['FO_FUNC_DOC_REACAO'] = $mk('FO_FUNC_DOC_REACAO', "DATE_FORMAT($v, '%Y-%m-%d')", "DATEDIFF(CURDATE(), $v - INTERVAL k.datadereacao DAY)",
                    "CONCAT('o documento do funcionário vence em ', DATE_FORMAT($v, '%d/%m/%Y'))", "k.datadereacao > 0 AND YEAR($v) > 1999 AND $v >= CURDATE() AND $v - INTERVAL k.datadereacao DAY <= CURDATE()");
            }
        }
        // ---------- Requisitos Legais (situação de cumprimento e plano de ação)
        $ls = self::tabela($pdo, $banco, 'legislacaoxsituacao');
        $kSit = $ls['codsituacao'] ?? null;
        if ($kSit && isset($ls['codusuario'])) {
            $t = self::q($ls['@']);
            $tit = isset($ls['codlegislacao']) ? "CONCAT('Requisito legal ', s.`{$ls['codlegislacao']}`)" : "CONCAT('Situação ', s.`$kSit`)";
            $link = "'/principal/modulolegal_requisitoslegais.php'";
            $sc = static fn(string $col): ?string => isset($ls[$col]) ? 's.`' . $ls[$col] . '`' : null;
            $detLeg = $det(['Situação' => $sc('dscsituacao'), 'Atendido' => $sc('atendido'), 'Data da avaliação' => ($x = $sc('data_de_avaliacao')) ? $dt($x) : null,
                'Vencimento da avaliação' => ($x = $sc('data_de_vencimento_avaliacao')) ? $dt($x) : null, 'Responsável' => $nomeU("s.`{$ls['codusuario']}`")]);
            $mk = static fn(string $evt, string $chave, string $dias, string $texto, string $onde) => $linha($evt, "s.`$kSit`", $chave, "s.`{$ls['codusuario']}`", '0', '0', '0', $dias, "''", $tit, $texto, $link, "''", 'NULL', "FROM $t s WHERE $onde", $detLeg);
            if (isset($ls['dscsituacao'])) $p['LEG_SEM_SITUACAO'] = $mk('LEG_SEM_SITUACAO', "''", '0', "'sem situação quanto ao cumprimento'", "COALESCE(TRIM(s.`{$ls['dscsituacao']}`), '') IN ('', '-')");
            if (isset($ls['atendido'])) $p['LEG_NAO_ATENDIDO'] = $mk('LEG_NAO_ATENDIDO', "''", '0', "'requisito não atendido'", "s.`{$ls['atendido']}` = 'N'");
            if (isset($ls['data_de_vencimento_avaliacao'])) {
                $d = "s.`{$ls['data_de_vencimento_avaliacao']}`";
                $p['LEG_AVALIACAO_VENCENDO'] = $mk('LEG_AVALIACAO_VENCENDO', "DATE_FORMAT($d, '%Y-%m-%d')", "DATEDIFF($d, CURDATE())", "CONCAT('avaliação vence em ', DATE_FORMAT($d, '%d/%m/%Y'))", "$d >= CURDATE()");
                $p['LEG_SEM_DATA_AVALIACAO'] = $mk('LEG_SEM_DATA_AVALIACAO', "''", '0', "'sem data de vencimento da avaliação'", "($d IS NULL OR $d <= '1900-01-01')");
                $p['LEG_AVALIACAO_VENCIDA'] = $mk('LEG_AVALIACAO_VENCIDA', "DATE_FORMAT($d, '%Y-%m-%d')", "DATEDIFF(CURDATE(), $d)", "CONCAT('avaliação vencida em ', DATE_FORMAT($d, '%d/%m/%Y'))", "$d > '1900-01-01' AND $d < CURDATE()");
            }
        }
        $lpa = self::tabela($pdo, $banco, 'planodeacao');
        $kPl = $lpa['codplanoacao'] ?? $lpa['codplanodeacao'] ?? null;
        if ($kPl && isset($lpa['codusuario'], $lpa['status'])) {
            $t = self::q($lpa['@']);
            $acao = isset($lpa['acao']) ? "LEFT(COALESCE(a.`{$lpa['acao']}`, ''), 80)" : "''";
            $mk = static fn(string $evt, string $texto, string $onde) => $linha($evt, "a.`$kPl`", "''", "a.`{$lpa['codusuario']}`", '0', '0', '0', '0', "''", "CONCAT('Plano de ação do requisito ', a.`$kPl`)", $texto, "'/principal/modulolegal_requisitoslegais.php'", "''", 'NULL', "FROM $t a WHERE $onde");
            $p['LEG_PLANO_ABERTO'] = $mk('LEG_PLANO_ABERTO', "CONCAT('a ação \"', $acao, '\" está em aberto')", "COALESCE(a.`{$lpa['status']}`, 0) < 100 AND a.`{$lpa['codusuario']}` > 0");
            $p['LEG_PLANO_CONCLUIDO'] = $mk('LEG_PLANO_CONCLUIDO', "CONCAT('a ação \"', $acao, '\" foi concluída')", "a.`{$lpa['status']}` = 100 AND a.`{$lpa['codusuario']}` > 0");
        }
        // ---------- Medição: controle de equipamentos (calibração / intervenção)
        $mm = self::tabela($pdo, $banco, 'mm_controleequipamento');
        $kMm = $mm['codcontroleequipamento'] ?? $mm['codigo'] ?? null;
        if ($kMm && isset($mm['codusuario_responsavel'])) {
            $t = self::q($mm['@']);
            $tit = isset($mm['dscequipamento']) ? "COALESCE(NULLIF(TRIM(m.`{$mm['dscequipamento']}`), ''), CONCAT('Equipamento ', m.`$kMm`))" : "CONCAT('Equipamento ', m.`$kMm`)";
            $link = "'/principal/medicaoemonitoramento_mm_controle_calibracao.php'";
            $detMm = $det(['Validade' => isset($mm['validade_intervencao']) ? $dt("m.`{$mm['validade_intervencao']}`") : null,
                'Data de reação' => isset($mm['data_reacao']) ? $dt("m.`{$mm['data_reacao']}`") : null, 'Responsável' => $nomeU("m.`{$mm['codusuario_responsavel']}`")]);
            $mk = static fn(string $evt, string $col, string $texto, string $onde) => $linha($evt, "m.`$kMm`", "DATE_FORMAT($col, '%Y-%m-%d')", "m.`{$mm['codusuario_responsavel']}`", '0', '0', '0', "DATEDIFF(CURDATE(), $col)", "''", $tit, $texto, $link, "''", 'NULL', "FROM $t m WHERE $onde", $detMm);
            if (isset($mm['validade_intervencao'])) { $c = "m.`{$mm['validade_intervencao']}`"; $p['MM_CALIBRACAO_VENCIDA'] = $mk('MM_CALIBRACAO_VENCIDA', $c, "CONCAT('venceu em ', DATE_FORMAT($c, '%d/%m/%Y'))", "$c > '1900-01-01' AND $c < CURDATE()"); }
            if (isset($mm['data_reacao'])) { $c = "m.`{$mm['data_reacao']}`"; $p['MM_CALIBRACAO_REACAO'] = $mk('MM_CALIBRACAO_REACAO', $c, "CONCAT('data de reação ', DATE_FORMAT($c, '%d/%m/%Y'))", "$c > '1900-01-01' AND $c <= CURDATE()"); }
        }
        return $p;
    }

    // ------------------------------------------------------------------ estrutura

    /** Cria/atualiza as tabelas, o catálogo, a view de candidatos e as procedures. Retorna [evento => disponível?]. */
    public static function estrutura(PDO $pdo, string $banco): array
    {
        if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $banco)) throw new InvalidArgumentException('banco inválido');
        $b = self::q($banco); $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'; $U = self::U;
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_eventos` (
          `codigo` VARCHAR(40) NOT NULL, `modulo` VARCHAR(20) NOT NULL, `ordem` INT NOT NULL DEFAULT 0,
          `nome_pt` VARCHAR(200) NOT NULL, `nome_en` VARCHAR(200) NULL, `nome_es` VARCHAR(200) NULL,
          `destinatario` VARCHAR(100) NOT NULL, `destinatario2` VARCHAR(100) NULL, `medida` CHAR(2) NOT NULL DEFAULT 'GE',
          `dias_padrao` INT NOT NULL DEFAULT 0, `repetir_padrao` INT NOT NULL DEFAULT 0, `escalar_padrao` INT NOT NULL DEFAULT 0,
          `disponivel` TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (`codigo`)
        ) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_regras` (
          `codregra` INT NOT NULL AUTO_INCREMENT, `evento` VARCHAR(40) NOT NULL, `nome` VARCHAR(200) NOT NULL, `ativo` TINYINT NOT NULL DEFAULT 0,
          `dias` INT NOT NULL DEFAULT 0, `repetir_dias` INT NOT NULL DEFAULT 0, `escalar_apos` INT NOT NULL DEFAULT 0,
          `para_padrao` TINYINT NOT NULL DEFAULT 1, `para_secundario` TINYINT NOT NULL DEFAULT 0, `para_lista_registro` TINYINT NOT NULL DEFAULT 0, `para_grupo_registro` TINYINT NOT NULL DEFAULT 0,
          `tipos_nc` VARCHAR(100) NULL, `origem` VARCHAR(12) NOT NULL DEFAULT 'NOVA', `origem_codigo` VARCHAR(80) NULL, `legado_json` JSON NULL, `ajuste` VARCHAR(500) NULL,
          `ultima_execucao` DATETIME NULL, `qtd_envios` INT NOT NULL DEFAULT 0, `alterado_por` INT NULL,
          `alterado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`codregra`), UNIQUE KEY `ux_email_regras_origem` (`origem_codigo`), KEY `ix_email_regras_evento` (`evento`, `ativo`),
          CONSTRAINT `fk_email_regras_evento` FOREIGN KEY (`evento`) REFERENCES `email_eventos` (`codigo`)
        ) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_regra_destinos` (
          `codregra` INT NOT NULL, `tipo` VARCHAR(10) NOT NULL, `codigo` BIGINT NOT NULL, `descricao` VARCHAR(200) NULL,
          PRIMARY KEY (`codregra`, `tipo`, `codigo`),
          CONSTRAINT `fk_email_destinos_regra` FOREIGN KEY (`codregra`) REFERENCES `email_regras` (`codregra`) ON DELETE CASCADE
        ) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_regra_envios` (
          `codregra` INT NOT NULL, `registro` VARCHAR(60) NOT NULL, `chave` VARCHAR(40) NOT NULL DEFAULT '', `codusuario` BIGINT NOT NULL,
          `qtd` INT NOT NULL DEFAULT 1, `primeiro_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `ultimo_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`codregra`, `registro`, `chave`, `codusuario`), KEY `ix_email_envios_data` (`ultimo_em`),
          CONSTRAINT `fk_email_envios_regra` FOREIGN KEY (`codregra`) REFERENCES `email_regras` (`codregra`) ON DELETE CASCADE
        ) $cs");

        // view de candidatos (só os eventos com as colunas neste banco)
        $partes = self::partes($pdo, $banco);
        $vazia = "SELECT CAST(NULL AS CHAR(40)) $U AS EVENTO, CAST(NULL AS CHAR(60)) $U AS REGISTRO, CAST('' AS CHAR(40)) $U AS CHAVE, 0 AS CODUSUARIO, 0 AS CODUSUARIO2, 0 AS CODLISTA,
          0 AS CODGRUPO, 0 AS DIAS, CAST('' AS CHAR(40)) $U AS FILTRO, CAST('' AS CHAR(300)) $U AS TITULO, CAST('' AS CHAR(500)) $U AS TEXTO, CAST('' AS CHAR(300)) $U AS LINK,
          CAST('' AS CHAR(12)) $U AS ORIGEM_REG, NULL AS CRIADA_EM, CAST('' AS CHAR(2000)) $U AS DETALHE FROM DUAL WHERE 1 = 0";
        $pdo->exec("USE $b");
        $pdo->exec('CREATE OR REPLACE VIEW `vw_email_candidatos` AS ' . ($partes ? implode("\nUNION ALL\n", $partes) : $vazia));

        // catálogo
        $ins = $pdo->prepare("INSERT INTO $b.`email_eventos` (codigo, modulo, ordem, nome_pt, nome_en, nome_es, destinatario, destinatario2, medida, dias_padrao, repetir_padrao, escalar_padrao, disponivel)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE modulo = VALUES(modulo), ordem = VALUES(ordem), nome_pt = VALUES(nome_pt), nome_en = VALUES(nome_en),
            nome_es = VALUES(nome_es), destinatario = VALUES(destinatario), destinatario2 = VALUES(destinatario2), medida = VALUES(medida), dias_padrao = VALUES(dias_padrao),
            repetir_padrao = VALUES(repetir_padrao), escalar_padrao = VALUES(escalar_padrao), disponivel = VALUES(disponivel)");
        $disp = [];
        foreach (self::EVENTOS as $cod => [$mod, $ord, $pt, $en, $es, $d1, $d2, $med, $dias, $rep, $esc]) {
            $disp[$cod] = isset($partes[$cod]) || $cod === 'PERSONALIZADA';   // a personalizada depende da fonte escolhida (catálogo da 428.6)
            $ins->execute([$cod, $mod, $ord, $pt, $en, $es, $d1, $d2 ?: null, $med, $dias, $rep, $esc, $disp[$cod] ? 1 : 0]);
        }

        // views da tela
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_regras` AS
          SELECT r.codregra, r.evento, e.modulo, e.nome_pt AS evento_nome, e.destinatario, e.destinatario2, e.medida, e.disponivel, r.nome, r.ativo, r.dias, r.repetir_dias, r.escalar_apos,
                 r.para_padrao, r.para_secundario, r.para_lista_registro, r.para_grupo_registro, r.tipos_nc, r.origem, r.origem_codigo, r.legado_json, r.ajuste,
                 (SELECT COUNT(*) FROM email_regra_destinos d WHERE d.codregra = r.codregra) AS destinos_extras,
                 r.ultima_execucao, r.qtd_envios, r.alterado_por, r.alterado_em
            FROM email_regras r JOIN email_eventos e ON e.codigo = r.evento");
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_eventos` AS SELECT * FROM email_eventos");

        // prévia: quem receberia hoje (mesma lista que o motor do envio vai usar)
        $nc = self::tabela($pdo, $banco, 'nc_config_parametros') ? 1 : 0;
        $us = self::tabela($pdo, $banco, 'usuarios');
        $uNome = isset($us['nome']) ? (isset($us['userid']) ? "COALESCE(NULLIF(TRIM(u.nome), ''), u.userid, '')" : "COALESCE(u.nome, '')") : "CAST(u.codusuario AS CHAR)";
        $uEmail = isset($us['email']) ? (isset($us['emails']) ? "COALESCE(NULLIF(TRIM(u.email), ''), NULLIF(TRIM(u.emails), ''), '')" : "COALESCE(TRIM(u.email), '')") : (isset($us['emails']) ? "COALESCE(TRIM(u.emails), '')" : "''");
        $uExt = isset($us['codfornecedor']) ? 'IF(COALESCE(u.codfornecedor, 0) > 0, 1, 0)' : '0';
        $uSup = isset($us['codusuario_superior']) ? 'COALESCE(u.codusuario_superior, 0)' : '0';
        $uAtivo = isset($us['ativo']) ? ' AND u.ativo = 1' : '';
        $grupoG = array_values(array_filter(['u.nome', 'u.userid', 'u.email', 'u.emails', 'u.codfornecedor', 'u.codusuario_superior'], static fn($c) => isset($us[substr($c, 2)])));
        $temGrupo = (bool)self::tabela($pdo, $banco, 'responsabilidade_grupoxusuario');
        $temLista = (bool)self::tabela($pdo, $banco, 'nc_listadistribuicaoxusuarios');
        $gx = 'g.CODGRUPO = %s AND COALESCE(g.ATIVO, 1) = 1 AND (g.VALIDO_ATE IS NULL OR g.VALIDO_ATE >= CURDATE())';
        
        $sqlPrevia = self::proc("CREATE PROCEDURE `sp_email_regra_previa`(IN p_codregra INT, IN p_limite INT)
         BEGIN
           DECLARE v_evento VARCHAR(40); DECLARE v_mod VARCHAR(20); DECLARE v_med CHAR(2); DECLARE v_dias INT; DECLARE v_rep INT; DECLARE v_esc INT;
           DECLARE v_pp TINYINT; DECLARE v_ps TINYINT; DECLARE v_pl TINYINT; DECLARE v_pg TINYINT; DECLARE v_tipos VARCHAR(100);
           DECLARE v_legado VARCHAR(5) DEFAULT 'S'; DECLARE v_desde DATE DEFAULT NULL; DECLARE v_def TINYINT DEFAULT 0;
           SELECT r.evento, e.modulo, e.medida, r.dias, r.repetir_dias, r.escalar_apos, r.para_padrao, r.para_secundario, r.para_lista_registro, r.para_grupo_registro, r.tipos_nc,
                  IF(r.definicao IS NULL, 0, 1)
             INTO v_evento, v_mod, v_med, v_dias, v_rep, v_esc, v_pp, v_ps, v_pl, v_pg, v_tipos, v_def
             FROM email_regras r JOIN email_eventos e ON e.codigo = r.evento WHERE r.codregra = p_codregra;
           IF v_evento IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regra não encontrada.'; END IF;
           " . ($nc ? "IF v_mod = 'NC' THEN
             SELECT COALESCE(MAX(IF(CHAVE = 'LEMBRETES_INCLUIR_LEGADO', VALOR, NULL)), 'N'), STR_TO_DATE(NULLIF(MAX(IF(CHAVE = 'LEMBRETES_DESDE', VALOR, NULL)), ''), '%Y-%m-%d')
               INTO v_legado, v_desde FROM nc_config_parametros;
           END IF;" : '') . "
           DROP TEMPORARY TABLE IF EXISTS tmp_email_cand;
           IF v_evento = 'PERSONALIZADA' OR v_def = 1 THEN
             -- 428.6: regra montada pelo administrador (fonte × condições); 428.7: também a regra de evento cujas condições foram alteradas
             -- no construtor (os destinatários vêm da definição: os campos de usuário, a lista e o grupo escolhidos)
             CALL sp_email_personalizada_cand(p_codregra);
             SET v_pp = 1; SET v_ps = 0; SET v_pl = 1; SET v_pg = 1;
           ELSE
           CREATE TEMPORARY TABLE tmp_email_cand AS
             SELECT x.* FROM vw_email_candidatos x
              WHERE x.EVENTO = v_evento
                AND IF(v_med = 'LE', x.DIAS <= v_dias, x.DIAS >= v_dias)
                AND (COALESCE(v_tipos, '') = '' OR FIND_IN_SET(x.FILTRO, v_tipos) > 0)
                AND (v_mod <> 'NC' OR v_legado = 'S' OR x.ORIGEM_REG = 'GREENPORTAL')
                AND (v_desde IS NULL OR x.CRIADA_EM IS NULL OR x.CRIADA_EM >= v_desde);
           END IF;
           DROP TEMPORARY TABLE IF EXISTS tmp_email_dest;
           CREATE TEMPORARY TABLE tmp_email_dest (REGISTRO VARCHAR(60) $U, CHAVE VARCHAR(40) $U, CODUSUARIO BIGINT, VIA VARCHAR(12) $U, TITULO VARCHAR(300) $U, TEXTO VARCHAR(500) $U, LINK VARCHAR(300) $U, DIAS INT, DETALHE TEXT $U,
                                                     KEY (CODUSUARIO));
           IF v_pp = 1 THEN INSERT INTO tmp_email_dest SELECT REGISTRO, CHAVE, CODUSUARIO, 'PADRAO', TITULO, TEXTO, LINK, DIAS, DETALHE FROM tmp_email_cand WHERE CODUSUARIO > 0; END IF;
           IF v_ps = 1 THEN INSERT INTO tmp_email_dest SELECT REGISTRO, CHAVE, CODUSUARIO2, 'SECUNDARIO', TITULO, TEXTO, LINK, DIAS, DETALHE FROM tmp_email_cand WHERE CODUSUARIO2 > 0; END IF;
           " . ($temLista ? "IF v_pl = 1 THEN INSERT INTO tmp_email_dest SELECT c.REGISTRO, c.CHAVE, l.CODUSUARIO, 'LISTA', c.TITULO, c.TEXTO, c.LINK, c.DIAS, c.DETALHE FROM tmp_email_cand c JOIN nc_listadistribuicaoxusuarios l ON l.CODLISTA = c.CODLISTA WHERE c.CODLISTA > 0; END IF;" : '') . "
           " . ($temGrupo ? "IF v_pg = 1 THEN INSERT INTO tmp_email_dest SELECT c.REGISTRO, c.CHAVE, g.CODUSUARIO, 'GRUPO', c.TITULO, c.TEXTO, c.LINK, c.DIAS, c.DETALHE FROM tmp_email_cand c
                              JOIN responsabilidade_grupoxusuario g ON " . sprintf($gx, 'c.CODGRUPO') . " WHERE c.CODGRUPO > 0; END IF;" : '') . "
           INSERT INTO tmp_email_dest SELECT c.REGISTRO, c.CHAVE, d.codigo, 'EXTRA', c.TITULO, c.TEXTO, c.LINK, c.DIAS, c.DETALHE FROM tmp_email_cand c JOIN email_regra_destinos d ON d.codregra = p_codregra AND d.tipo = 'USUARIO';
           " . ($temGrupo ? "INSERT INTO tmp_email_dest SELECT c.REGISTRO, c.CHAVE, g.CODUSUARIO, 'EXTRA', c.TITULO, c.TEXTO, c.LINK, c.DIAS, c.DETALHE FROM tmp_email_cand c JOIN email_regra_destinos d ON d.codregra = p_codregra AND d.tipo = 'GRUPO'
             JOIN responsabilidade_grupoxusuario g ON " . sprintf($gx, 'd.codigo') . ";" : '') . "
           " . ($temLista ? "INSERT INTO tmp_email_dest SELECT c.REGISTRO, c.CHAVE, l.CODUSUARIO, 'EXTRA', c.TITULO, c.TEXTO, c.LINK, c.DIAS, c.DETALHE FROM tmp_email_cand c JOIN email_regra_destinos d ON d.codregra = p_codregra AND d.tipo = 'LISTA'
             JOIN nc_listadistribuicaoxusuarios l ON l.CODLISTA = d.codigo;" : '') . "
           -- uma linha por registro, prazo e pessoa (ativa e com e-mail); só o que a repetição deixa sair hoje; aviso ao superior depois de N
           SELECT t.REGISTRO, t.CHAVE, t.CODUSUARIO, CONVERT($uNome USING utf8mb4) $U AS NOME,
                  CONVERT($uEmail USING utf8mb4) $U AS EMAIL, $uExt AS EXTERNO,
                  MIN(t.VIA) AS VIA, MAX(t.TITULO) AS TITULO, MAX(t.TEXTO) AS TEXTO, MAX(t.LINK) AS LINK, MAX(t.DIAS) AS DIAS, MAX(t.DETALHE) AS DETALHE,
                  COALESCE(MAX(e.qtd), 0) + 1 AS VEZ, IF(v_esc > 0 AND COALESCE(MAX(e.qtd), 0) + 1 > v_esc, $uSup, 0) AS SUPERIOR
             FROM tmp_email_dest t
             JOIN usuarios u ON u.codusuario = t.CODUSUARIO$uAtivo
             LEFT JOIN email_regra_envios e ON e.codregra = p_codregra AND e.registro = t.REGISTRO AND e.chave = t.CHAVE AND e.codusuario = t.CODUSUARIO
            WHERE (e.codregra IS NULL OR (v_rep > 0 AND e.ultimo_em <= NOW() - INTERVAL v_rep DAY))
            GROUP BY t.REGISTRO, t.CHAVE, t.CODUSUARIO" . ($grupoG ? ', ' . implode(', ', $grupoG) : '') . "
            ORDER BY MAX(t.DIAS) DESC, t.CODUSUARIO
            LIMIT p_limite;
           DROP TEMPORARY TABLE IF EXISTS tmp_email_cand; DROP TEMPORARY TABLE IF EXISTS tmp_email_dest;
         END");
        // 428.5: a prévia (envios reais) e a simulação do motor (envios simulados, email_regra_envios_sim: não gasta o "Uma vez" de verdade)
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_regra_envios_sim` LIKE $b.`email_regra_envios`");
        foreach (['sp_email_regra_previa' => 'email_regra_envios', 'sp_email_regra_previa_sim' => 'email_regra_envios_sim'] as $nomeP => $tabEnv) {
            $pdo->exec("DROP PROCEDURE IF EXISTS `$nomeP`");
            $pdo->exec(str_replace(['`sp_email_regra_previa`(', 'LEFT JOIN email_regra_envios e ON'], ["`$nomeP`(", "LEFT JOIN $tabEnv e ON"], $sqlPrevia));
        }
        self::estruturaTela($pdo, $banco, $us, $uNome, $uEmail, $uExt, $uAtivo);
        return $disp;
    }

    /**
     * 428.1 — tela Administração › Regras de e-mail: histórico (antes/depois), opções de destino (usuários ativos, grupos, listas),
     * destinos com o nome atual e as procedures de gravação (salvar, ligar/desligar, excluir — só regras novas; as do legado e dos
     * lembretes de NC só se desligam, para não perder a origem).
     */
    private static function estruturaTela(PDO $pdo, string $banco, array $us, string $uNome, string $uEmail, string $uExt, string $uAtivo): void
    {
        $b = self::q($banco); $U = self::U; $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_regras_historico` (
          `codhistorico` INT NOT NULL AUTO_INCREMENT, `codregra` INT NOT NULL, `acao` VARCHAR(20) NOT NULL, `antes` JSON NULL, `depois` JSON NULL,
          `codusuario` INT NULL, `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`codhistorico`), KEY `ix_email_regras_hist` (`codregra`, `criado_em`)
        ) $cs");
        // 428.3: assunto e texto de abertura de cada regra (no legado: politicaemails.assunto e corpoemail)
        $cr = self::tabela($pdo, $banco, 'email_regras');
        if (!isset($cr['assunto'])) $pdo->exec("ALTER TABLE $b.`email_regras` ADD COLUMN `assunto` VARCHAR(300) NULL AFTER `nome`, ADD COLUMN `texto` TEXT NULL AFTER `assunto`");
        // 428.6: definição da regra personalizada (fonte, condições, destinatários, prazo, detalhe) e o catálogo de fontes
        if (!isset($cr['definicao'])) $pdo->exec("ALTER TABLE $b.`email_regras` ADD COLUMN `definicao` JSON NULL AFTER `tipos_nc`");
        EmailsFontes::estrutura($pdo, $banco);
        $pdo->exec("USE $b");
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_regras` AS
          SELECT r.codregra, r.evento, e.modulo, e.nome_pt AS evento_nome, e.destinatario, e.destinatario2, e.medida, e.disponivel, r.nome, r.assunto, r.texto, r.ativo, r.dias, r.repetir_dias, r.escalar_apos,
                 r.para_padrao, r.para_secundario, r.para_lista_registro, r.para_grupo_registro, r.tipos_nc, r.origem, r.origem_codigo, r.legado_json, r.ajuste, r.definicao,
                 (SELECT COUNT(*) FROM email_regra_destinos d WHERE d.codregra = r.codregra) AS destinos_extras,
                 r.ultima_execucao, r.qtd_envios, r.alterado_por, r.alterado_em
            FROM email_regras r JOIN email_eventos e ON e.codigo = r.evento");
        $temGrupos = (bool)self::tabela($pdo, $banco, 'grupos');
        $temListas = (bool)self::tabela($pdo, $banco, 'nc_listadistribuicao');
        $wAtivo = $uAtivo !== '' ? 'WHERE u.ativo = 1' : '';
        $op = ["SELECT CONVERT('USUARIO' USING utf8mb4) $U AS tipo, CAST(u.codusuario AS SIGNED) AS codigo, CONVERT($uNome USING utf8mb4) $U AS nome,
                       CONVERT($uEmail USING utf8mb4) $U AS email, $uExt AS externo FROM usuarios u $wAtivo"];
        if ($temGrupos) $op[] = "SELECT CONVERT('GRUPO' USING utf8mb4) $U, CAST(g.codgrupo AS SIGNED), CONVERT(COALESCE(g.nome, '') USING utf8mb4) $U, CONVERT('' USING utf8mb4) $U, 0 FROM grupos g";
        if ($temListas) $op[] = "SELECT CONVERT('LISTA' USING utf8mb4) $U, CAST(l.CODLISTA AS SIGNED), CONVERT(COALESCE(l.DSCLISTA, '') USING utf8mb4) $U, CONVERT('' USING utf8mb4) $U, 0 FROM nc_listadistribuicao l";
        $pdo->exec('CREATE OR REPLACE VIEW `vw_email_destinos_opcoes` AS ' . implode("\nUNION ALL\n", $op));
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_regra_destinos` AS
          SELECT d.codregra, d.tipo, d.codigo, COALESCE(NULLIF(o.nome, ''), d.descricao, CONCAT('#', d.codigo)) AS nome, o.email, IF(o.codigo IS NULL, 0, 1) AS existe
            FROM email_regra_destinos d LEFT JOIN vw_email_destinos_opcoes o ON o.tipo = d.tipo $U AND o.codigo = d.codigo");
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_regras_historico` AS
          SELECT h.codhistorico, h.codregra, h.acao, h.antes, h.depois, h.codusuario, CONVERT(" . str_replace('u.', 'u.', $uNome) . " USING utf8mb4) $U AS usuario, h.criado_em,
                 COALESCE(r.nome, JSON_UNQUOTE(JSON_EXTRACT(h.antes, '$.nome')), JSON_UNQUOTE(JSON_EXTRACT(h.depois, '$.nome'))) AS regra
            FROM email_regras_historico h LEFT JOIN usuarios u ON u.codusuario = h.codusuario LEFT JOIN email_regras r ON r.codregra = h.codregra");

        // retrato da regra (antes / depois), com os destinos extras
        $retrato = "SELECT JSON_OBJECT('evento', r.evento, 'nome', r.nome, 'ativo', r.ativo, 'dias', r.dias, 'repetir_dias', r.repetir_dias, 'escalar_apos', r.escalar_apos,
              'para_padrao', r.para_padrao, 'para_secundario', r.para_secundario, 'para_lista_registro', r.para_lista_registro, 'para_grupo_registro', r.para_grupo_registro,
              'tipos_nc', r.tipos_nc, 'assunto', r.assunto, 'texto', LEFT(r.texto, 2000), 'definicao', r.definicao, 'destinos', (SELECT JSON_ARRAYAGG(CONCAT(d.tipo, ':', d.codigo)) FROM email_regra_destinos d WHERE d.codregra = r.codregra))
            FROM email_regras r WHERE r.codregra = %s";
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_regra_salvar`');
        $pdo->exec(self::proc("CREATE PROCEDURE `sp_email_regra_salvar`(IN p_codregra INT, IN p_evento VARCHAR(40), IN p_nome VARCHAR(200), IN p_ativo TINYINT, IN p_dias INT, IN p_repetir INT,
            IN p_escalar INT, IN p_pp TINYINT, IN p_ps TINYINT, IN p_pl TINYINT, IN p_pg TINYINT, IN p_tipos VARCHAR(100), IN p_destinos JSON, IN p_usuario INT, IN p_assunto VARCHAR(300), IN p_texto TEXT, IN p_definicao JSON)
         BEGIN
           DECLARE v_antes JSON DEFAULT NULL; DECLARE v_evento VARCHAR(40); DECLARE v_disp TINYINT; DECLARE v_d2 VARCHAR(100); DECLARE v_mod VARCHAR(20);
           DECLARE v_cod INT DEFAULT p_codregra; DECLARE v_dest INT DEFAULT 0;
           SET p_nome = TRIM(COALESCE(p_nome, ''));
           IF p_codregra > 0 THEN
             SELECT evento INTO v_evento FROM email_regras WHERE codregra = p_codregra;
             IF v_evento IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regra não encontrada.'; END IF;
             SET p_evento = v_evento;   -- o evento de uma regra gravada não muda (crie outra regra)
             SET v_antes = (" . sprintf($retrato, 'p_codregra') . ");
           END IF;
           SELECT disponivel, destinatario2, modulo INTO v_disp, v_d2, v_mod FROM email_eventos WHERE codigo = p_evento;
           IF v_disp IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Evento inválido.'; END IF;
           IF p_nome = '' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Informe o nome da regra.'; END IF;
           IF p_dias < 0 OR p_dias > 3650 OR p_repetir < 0 OR p_repetir > 365 OR p_escalar < 0 OR p_escalar > 20 THEN
             SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Dias entre 0 e 3650, repetir entre 0 e 365 e superior entre 0 e 20.'; END IF;
           IF p_ativo = 1 AND v_disp = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Este evento não está disponível nesta empresa: a regra não pode ser ligada.'; END IF;
           IF COALESCE(v_d2, '') = '' THEN SET p_ps = 0; END IF;
           IF v_mod <> 'NC' THEN SET p_tipos = NULL; END IF;
           IF p_evento = 'PERSONALIZADA' THEN   -- os destinatários vêm da definição (campos da fonte) e dos extras
             IF p_definicao IS NULL OR NOT JSON_VALID(p_definicao) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regra personalizada sem definição.'; END IF;
             SET p_pp = 1; SET p_ps = 0; SET p_pl = 1; SET p_pg = 1;
           ELSEIF p_definicao IS NOT NULL AND NOT JSON_VALID(p_definicao) THEN SET p_definicao = NULL;
           END IF;   -- 428.7: regra de evento com condições alteradas no construtor guarda a definição (null = roda pelo evento, como antes)
           IF p_destinos IS NOT NULL AND JSON_VALID(p_destinos) THEN SET v_dest = JSON_LENGTH(p_destinos); END IF;
           IF COALESCE(p_pp, 0) + COALESCE(p_ps, 0) + COALESCE(p_pl, 0) + COALESCE(p_pg, 0) + v_dest = 0 THEN
             SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Escolha pelo menos um destinatário.'; END IF;
           IF p_codregra > 0 THEN
             UPDATE email_regras SET nome = LEFT(p_nome, 200), ativo = IF(p_ativo = 1, 1, 0), dias = p_dias, repetir_dias = p_repetir, escalar_apos = p_escalar,
                    para_padrao = IF(p_pp = 1, 1, 0), para_secundario = IF(p_ps = 1, 1, 0), para_lista_registro = IF(p_pl = 1, 1, 0), para_grupo_registro = IF(p_pg = 1, 1, 0),
                    tipos_nc = NULLIF(p_tipos, ''), definicao = p_definicao, assunto = NULLIF(TRIM(p_assunto), ''), texto = NULLIF(TRIM(p_texto), ''), alterado_por = p_usuario
              WHERE codregra = p_codregra;
           ELSE
             INSERT INTO email_regras (evento, nome, assunto, texto, ativo, dias, repetir_dias, escalar_apos, para_padrao, para_secundario, para_lista_registro, para_grupo_registro, tipos_nc, definicao, origem, alterado_por)
             VALUES (p_evento, LEFT(p_nome, 200), NULLIF(TRIM(p_assunto), ''), NULLIF(TRIM(p_texto), ''), IF(p_ativo = 1, 1, 0), p_dias, p_repetir, p_escalar, IF(p_pp = 1, 1, 0), IF(p_ps = 1, 1, 0), IF(p_pl = 1, 1, 0), IF(p_pg = 1, 1, 0),
                     NULLIF(p_tipos, ''), p_definicao, 'NOVA', p_usuario);
             SET v_cod = LAST_INSERT_ID();
           END IF;
           DELETE FROM email_regra_destinos WHERE codregra = v_cod;
           IF v_dest > 0 THEN
             INSERT IGNORE INTO email_regra_destinos (codregra, tipo, codigo, descricao)
             SELECT v_cod, j.tipo, j.codigo, LEFT(o.nome, 200)
               FROM JSON_TABLE(p_destinos, '$[*]' COLUMNS (tipo VARCHAR(10) PATH '$.tipo', codigo BIGINT PATH '$.codigo')) j
               JOIN vw_email_destinos_opcoes o ON o.tipo = j.tipo $U AND o.codigo = j.codigo
              WHERE j.tipo IN ('USUARIO', 'GRUPO', 'LISTA');
           END IF;
           INSERT INTO email_regras_historico (codregra, acao, antes, depois, codusuario)
           VALUES (v_cod, IF(p_codregra > 0, 'ALTERADA', 'INCLUIDA'), v_antes, (" . sprintf($retrato, 'v_cod') . "), p_usuario);
           SELECT v_cod AS CODREGRA, IF(p_codregra > 0, 'ALTERADA', 'INCLUIDA') AS ACAO;
         END"));
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_regra_ativar`');
        $pdo->exec(self::proc("CREATE PROCEDURE `sp_email_regra_ativar`(IN p_codregra INT, IN p_ativo TINYINT, IN p_usuario INT)
         BEGIN
           DECLARE v_antes JSON DEFAULT NULL; DECLARE v_disp TINYINT;
           SELECT e.disponivel INTO v_disp FROM email_regras r JOIN email_eventos e ON e.codigo = r.evento WHERE r.codregra = p_codregra;
           IF v_disp IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regra não encontrada.'; END IF;
           IF p_ativo = 1 AND v_disp = 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Este evento não está disponível nesta empresa: a regra não pode ser ligada.'; END IF;
           SET v_antes = (" . sprintf($retrato, 'p_codregra') . ");
           UPDATE email_regras SET ativo = IF(p_ativo = 1, 1, 0), alterado_por = p_usuario WHERE codregra = p_codregra;
           INSERT INTO email_regras_historico (codregra, acao, antes, depois, codusuario)
           VALUES (p_codregra, IF(p_ativo = 1, 'LIGADA', 'DESLIGADA'), v_antes, (" . sprintf($retrato, 'p_codregra') . "), p_usuario);
           SELECT p_codregra AS CODREGRA, IF(p_ativo = 1, 'LIGADA', 'DESLIGADA') AS ACAO;
         END"));
        // 428.5: execuções do motor (uma por dia e modo; a tela mostra a última)
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`email_resumo_execucoes` (
          `codexecucao` INT NOT NULL AUTO_INCREMENT, `data` DATE NOT NULL, `modo` VARCHAR(12) NOT NULL, `situacao` VARCHAR(12) NOT NULL,
          `inicio` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `fim` DATETIME NULL, `relatorio` JSON NULL,
          PRIMARY KEY (`codexecucao`), KEY `ix_email_resumo_exec` (`data`, `modo`)
        ) $cs");
        $pdo->exec("CREATE OR REPLACE VIEW `vw_email_resumo_execucoes` AS SELECT codexecucao, data, modo, situacao, inicio, fim, relatorio FROM email_resumo_execucoes");
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_resumo_execucao`');
        $pdo->exec(self::proc("CREATE PROCEDURE `sp_email_resumo_execucao`(IN p_cod INT, IN p_modo VARCHAR(12), IN p_situacao VARCHAR(12), IN p_relatorio JSON)
         BEGIN
           IF p_cod > 0 THEN
             UPDATE email_resumo_execucoes SET situacao = p_situacao, fim = NOW(), relatorio = p_relatorio WHERE codexecucao = p_cod;
             SELECT p_cod AS CODEXECUCAO;
           ELSE
             INSERT INTO email_resumo_execucoes (data, modo, situacao) VALUES (CURDATE(), p_modo, p_situacao);
             SELECT LAST_INSERT_ID() AS CODEXECUCAO;
           END IF;
         END"));
        // 428.5: motor do resumo diário — marca o que saiu (real ou simulado) e registra o resumo na Caixa de e-mails
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_regra_envios_marcar`');
        $ins = static fn(string $t): string => "INSERT INTO $t (codregra, registro, chave, codusuario)
               SELECT p_codregra, LEFT(j.r, 60), COALESCE(LEFT(j.c, 40), ''), j.u FROM JSON_TABLE(p_itens, '\$[*]' COLUMNS (r VARCHAR(60) PATH '\$.r', c VARCHAR(40) PATH '\$.c', u BIGINT PATH '\$.u')) j
                WHERE j.r IS NOT NULL AND j.u > 0
               ON DUPLICATE KEY UPDATE qtd = qtd + 1, ultimo_em = NOW()";
        $pdo->exec(self::proc("CREATE PROCEDURE `sp_email_regra_envios_marcar`(IN p_codregra INT, IN p_sim TINYINT, IN p_itens JSON)
         BEGIN
           IF p_sim = 1 THEN " . $ins('email_regra_envios_sim') . ";
           ELSE " . $ins('email_regra_envios') . ";
             UPDATE email_regras SET ultima_execucao = NOW(), qtd_envios = qtd_envios + JSON_LENGTH(p_itens) WHERE codregra = p_codregra;
           END IF;
         END"));
        if (self::tabela($pdo, $banco, 'emails_enviados')) {
            $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_resumo_registrar`');
            $pdo->exec(self::proc("CREATE PROCEDURE `sp_email_resumo_registrar`(IN p_para VARCHAR(500), IN p_nome VARCHAR(255), IN p_assunto VARCHAR(500), IN p_corpo MEDIUMTEXT,
                IN p_situacao VARCHAR(12), IN p_fila BIGINT, IN p_transacao VARCHAR(1000))
             BEGIN
               DECLARE v_ass CHAR(40); DECLARE v_cod BIGINT; DECLARE v_para VARCHAR(500);
               SET v_para = LOWER(TRIM(p_para));
               SET v_ass = SHA1(CONCAT('GP|', CURDATE(), '|', p_situacao, '|', v_para, '|', COALESCE(p_assunto, '')));
               INSERT INTO emails_enviados (assinatura, origem, codemail_fila, de, de_nome, para, para_nome, transacao, modulo, assunto, corpo, repeticao, situacao,
                                            qtd_envios, primeiro_envio, ultimo_envio, valido)
               VALUES (v_ass, 'GREENPORTAL', NULLIF(p_fila, 0), NULL, 'GreenSolutions', v_para, p_nome, p_transacao, 'Resumo diário', p_assunto, p_corpo, 'Diário', p_situacao,
                       1, NOW(), NOW(), 1)
               ON DUPLICATE KEY UPDATE corpo = VALUES(corpo), ultimo_envio = NOW(), para_nome = VALUES(para_nome), codemail_fila = COALESCE(VALUES(codemail_fila), codemail_fila);
               SELECT codemail INTO v_cod FROM emails_enviados WHERE assinatura = v_ass;
               DELETE FROM emails_enviados_envios WHERE codemail = v_cod AND enviado_em >= CURDATE();
               INSERT INTO emails_enviados_envios (codemail, empresa_legado, codemail_legado, enviado_em, situacao) VALUES (v_cod, 'greenportal', 0, NOW(), p_situacao);
               INSERT IGNORE INTO emails_enviados_destinatarios (codemail, email, dominio) VALUES (v_cod, LEFT(v_para, 255), LEFT(SUBSTRING_INDEX(v_para, '@', -1), 150));
               SELECT v_cod AS CODEMAIL;
             END"));
        }
        $pdo->exec('DROP PROCEDURE IF EXISTS `sp_email_regra_excluir`');
        $pdo->exec(self::proc("CREATE PROCEDURE `sp_email_regra_excluir`(IN p_codregra INT, IN p_usuario INT)
         BEGIN
           DECLARE v_origem VARCHAR(12); DECLARE v_antes JSON;
           SELECT origem INTO v_origem FROM email_regras WHERE codregra = p_codregra;
           IF v_origem IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regra não encontrada.'; END IF;
           IF v_origem <> 'NOVA' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Regras vindas do legado ou dos lembretes de NC não são excluídas: desligue a regra.'; END IF;
           SET v_antes = (" . sprintf($retrato, 'p_codregra') . ");
           DELETE FROM email_regras WHERE codregra = p_codregra;
           INSERT INTO email_regras_historico (codregra, acao, antes, depois, codusuario) VALUES (p_codregra, 'EXCLUIDA', v_antes, NULL, p_usuario);
           SELECT p_codregra AS CODREGRA, 'EXCLUIDA' AS ACAO;
         END"));
    }

    // ------------------------------------------------------------------ migração das regras

    /**
     * Regra do legado → [evento, dias, repetir, flags, observação] ou null (sem evento correspondente). $r = linha de politicaemails.
     * Destino: o campo de usuário decide padrão/secundário; os grupos especiais do legado viram a lista/grupo do próprio registro.
     */
    public static function mapearLegado(array $r): ?array
    {
        $campo = strtolower(trim((string)$r['tabela_campo_enviar']));
        $op = strtolower(trim((string)$r['operador_enviar'])); $cmp = trim((string)$r['comparacao_enviar']);
        $usu = strtolower(trim((string)$r['enviar_para_usuario'])); $grp = trim((string)$r['enviar_para_grupo']);
        $mais = preg_match('/INTERVAL\s+(\d+)\s+DAY/i', $cmp, $m) ? (int)$m[1] : null;
        $menos = preg_match('/INTERVAL\s+-(\d+)\s+DAY/i', $cmp, $m2) ? (int)$m2[1] : null;
        $ev = null; $dias = 0; $obs = [];
        $f = ['para_padrao' => 1, 'para_secundario' => 0, 'para_lista_registro' => 0, 'para_grupo_registro' => 0];
        switch (true) {
            case $campo === 'li_licencas.data_validade': $ev = 'LIC_VENCIDA'; $dias = 1; break;
            case $campo === 'li_licencas.data_reacao': $ev = 'LIC_REACAO'; break;
            case $campo === 'li_licencas.data_protocolo': $ev = 'LIC_DATA_PROTOCOLO'; break;
            case $campo === 'li_licencas.data_validade_15dias_e_em_protocolo': $ev = 'LIC_PROTOCOLO_VENCENDO'; $dias = 15; break;
            case $campo === 'li_licencas.data_validade_vencida_e_em_protocolo': $ev = 'LIC_PROTOCOLO_VENCIDO'; $dias = 1; break;
            case $campo === 'li_planodeacao.status': $ev = 'LIC_PLANO_ABERTO'; break;
            case $campo === 'li_planodeacao.datainicial': $ev = 'LIC_PLANO_INICIO'; break;
            case $campo === 'li_planodeacao.datafinal': $ev = 'LIC_PLANO_VENCIDO'; $dias = str_contains($op, 'igual') ? 0 : 1; break;
            case $campo === 'fo_fornecedorxcriterios.situacao': $ev = stripos($cmp, 'empresa') !== false ? 'FO_DOC_PENDENTE_EMPRESA' : 'FO_DOC_PENDENTE_FORNECEDOR'; break;
            case $campo === 'fo_fornecedorxcriterios.datadevalidade': if ($mais !== null) { $ev = 'FO_DOC_VENCENDO'; $dias = $mais; } else { $ev = 'FO_DOC_VENCIDO'; $dias = 1; } break;
            case $campo === 'fo_fornecedorxcriterios.datadereacao': $ev = 'FO_DOC_REACAO'; break;
            case $campo === 'fo_funcionarioxtiposxcriterios.situacao': $ev = 'FO_FUNC_DOC_PENDENTE'; break;
            case $campo === 'fo_funcionarioxtiposxcriterios.datadevalidade': $ev = 'FO_FUNC_DOC_VENCIDO'; $dias = 1; break;
            case $campo === 'fo_funcionarioxtiposxcriterios.datadereacao': $ev = 'FO_FUNC_DOC_REACAO'; break;
            case $campo === 'legislacaoxsituacao.dscsituacao' && $cmp === '': $ev = 'LEG_SEM_SITUACAO'; break;
            case $campo === 'legislacaoxsituacao.atendido':
            case $campo === 'legislacaoxsituacao.dscsituacao' && strtoupper($cmp) === 'N': $ev = 'LEG_NAO_ATENDIDO'; break;
            case $campo === 'legislacaoxsituacao.data_de_vencimento_avaliacao' && str_contains($op, 'menor'): $ev = 'LEG_AVALIACAO_VENCIDA'; $dias = 1; break;
            case $campo === 'legislacaoxsituacao.data_de_vencimento_avaliacao' && ($mais !== null || preg_match('/(\d+)\s*dias/u', (string)$r['descricao'], $md)):
                // "quando a data de avaliação estiver a 10 dias de ser atingida" (no legado a comparação ficou em branco)
                $ev = 'LEG_AVALIACAO_VENCENDO'; $dias = $mais ?? (int)$md[1];
                if ($mais === null) $obs[] = 'dias tirados da descrição (a comparação do legado está em branco)';
                break;
            case $campo === 'legislacaoxsituacao.data_de_vencimento_avaliacao' && $cmp === '': $ev = 'LEG_SEM_DATA_AVALIACAO'; break;
            case $campo === 'regras_seguranca_arquivo.dtvencimento': $ev = 'GED_DOC_VENCIDO'; $dias = 1; break;
            case $campo === 'regras_seguranca_arquivo.dtreacao': $ev = 'GED_DOC_REACAO'; break;
            case str_starts_with($campo, 'ev_eventos.'): $ev = 'EV_EVENTO'; break;
            case $campo === 'mm_planodeacao.status': $ev = 'MM_PLANO_ABERTO'; break;
            case $campo === 'mm_monitoramento.data_medicao': $ev = 'MM_MEDICAO_VENCIDA'; $dias = 1; break;
            case $campo === 'mm_monitoramento.data_reacao': $ev = 'MM_MEDICAO_REACAO'; break;
            case $campo === 'objetivosmetas_acoes.acao': $ev = 'OM_SEM_PLANO'; break;
            case $campo === 'objetivosmetas_acoes.data_termino': $ev = 'OM_ACAO_ATRASADA'; $dias = 1; break;
            case $campo === 'nc_indicacao_ocorrencia.fornecedor_criacao_nc': $ev = 'NC_FORNECEDOR_CRIADA'; break;
            case $campo === 'fo_funcionarios.situacao': $ev = 'FO_FUNC_PENDENTE_EMPRESA'; break;
            case $campo === 'planodeacao.status': $ev = $cmp === '100' && str_contains($op, 'igual') ? 'LEG_PLANO_CONCLUIDO' : 'LEG_PLANO_ABERTO'; break;
            case str_starts_with($campo, 'mm_controleequipamento.validade_'): $ev = 'MM_CALIBRACAO_VENCIDA'; $dias = 1; break;
            case str_starts_with($campo, 'mm_controleequipamento.data_reacao'): $ev = 'MM_CALIBRACAO_REACAO'; break;
            case $campo === 'hd_ocorrencias.status': $ev = 'HD_PENDENTE_CLIENTE'; break;
            case $campo === 'nc_planodeacao.status': $ev = 'NC_ACAO_ANDAMENTO'; break;
            case $campo === 'nc_planodeacao.datafinal':
                if ($mais !== null) { $ev = 'ACAO_VENCENDO'; $dias = $mais; }
                elseif ($menos !== null) { $ev = 'ACAO_VENCIDA'; $dias = $menos; }
                elseif (str_contains($op, 'igual')) { $ev = 'ACAO_VENCENDO'; $dias = 0; }   // "Igual a NOW()": no dia do prazo
                else { $ev = 'ACAO_VENCIDA'; $dias = 1; }
                break;
            case $campo === 'nc_indicacao_ocorrencia.data_de_conclusao_prevista':
                if ($menos !== null) { $ev = 'CONCLUSAO_VENCIDA'; $dias = $menos; } else { $ev = 'NC_CONCLUSAO_VENCENDO'; $dias = $mais ?? 0; }
                break;
            case $campo === 'nc_indicacao_ocorrencia.planodeacaofechado': $ev = 'NC_PLANO_CONCLUIDO'; break;
            case $campo === 'nc_indicacao_ocorrencia.causasemplanodeacao': $ev = 'NC_CAUSA_SEM_PLANO'; break;
            case $campo === 'nc_indicacao_ocorrencia.data_de_envia_analise_eficacia': $ev = 'EFICACIA_PENDENTE'; $dias = preg_match('/(\d+)\s*dias/u', (string)$r['descricao'], $mdE) ? (int)$mdE[1] : 90; $obs[] = 'eficácia medida em dias sem movimento (o legado contava desde o envio à eficácia)'; break;
            case $campo === 'nc_planodeacao.fornecedor.sempreenchimento': $ev = 'NC_FORNECEDOR_SEM_PLANO'; break;
        }
        if ($ev === null) return null;
        if ($menos !== null && preg_match('/\bantes\b/iu', (string)$r['descricao']))
            $obs[] = "a descrição diz \"antes\", mas o legado comparava com a data de $menos dia(s) atrás (atraso): mantido o que o legado fazia";
        // destinatário
        $sec = ['fo_fornecedorxcriterios.codusuario', 'fo_funcionarioxtiposxcriterios.codusuario'];
        if (in_array($usu, $sec, true)) { $f['para_padrao'] = str_starts_with($ev, 'FO_DOC_PENDENTE_EMPRESA') ? 1 : 0; $f['para_secundario'] = $ev === 'FO_DOC_PENDENTE_EMPRESA' ? 0 : 1; }
        if (preg_match('/li_licencas\.codgrupo_(validade|reacao|protocolo)/', $usu)) { $f['para_padrao'] = 0; $f['para_grupo_registro'] = 1; }
        if ($usu === 'li_licencas.codlista' || $usu === 'nc_indicacao_ocorrencia.listadedistribuicao') { $f['para_padrao'] = 0; $f['para_lista_registro'] = 1; }
        $especial = null;
        if (strcasecmp($grp, 'LISTA DE DISTRIBUICAO NC') === 0 || strcasecmp($grp, 'LISTA DE DISTRIBUICAO LICENCAS') === 0) { $f['para_lista_registro'] = 1; $especial = $grp; }
        if ($usu === '' && $grp !== '') $f['para_padrao'] = 0;
        return ['evento' => $ev, 'dias' => $dias, 'flags' => $f, 'grupo' => ($especial === null && $grp !== '') ? $grp : null, 'obs' => $obs];
    }

    /**
     * Migra as regras ativas do legado ($legado = green_x) e os lembretes de NC (nc_lembrete_regras) para email_regras.
     * Todas entram INATIVAS (o greenportal ainda não envia; a ativação é na virada, depois da prévia). Não duplica (origem_codigo).
     */
    public static function migrar(PDO $pdo, string $banco, string $legado, bool $aplicar, ?array $disponiveis = null): array
    {
        $b = self::q($banco);
        $res = ['nc_lembretes' => 0, 'legado_ativas' => 0, 'migradas' => [], 'sem_evento' => [], 'desativadas_no_legado' => 0, 'ja_existiam' => 0];
        $temTabela = (bool)self::tabela($pdo, $banco, 'email_regras');
        $existe = static function (string $origem) use ($pdo, $b, $temTabela): bool {
            if (!$temTabela) return false;
            $s = $pdo->prepare("SELECT 1 FROM $b.email_regras WHERE origem_codigo = ?"); $s->execute([$origem]); $x = (bool)$s->fetchColumn(); $s->closeCursor(); return $x;
        };
        $ins = !$aplicar ? null : $pdo->prepare("INSERT INTO $b.email_regras (evento, nome, ativo, dias, repetir_dias, escalar_apos, para_padrao, para_secundario, para_lista_registro, para_grupo_registro, tipos_nc,
                              origem, origem_codigo, legado_json, ajuste) VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        // 428.3: assunto e texto de abertura do legado (só preenche se ainda vazios: não apaga o que foi editado na tela)
        $insTxt = !$aplicar || !isset(self::tabela($pdo, $banco, 'email_regras')['assunto']) ? null
            : $pdo->prepare("UPDATE $b.email_regras SET assunto = COALESCE(assunto, ?), texto = COALESCE(texto, ?) WHERE origem_codigo = ?");
        $insDest = !$aplicar ? null : $pdo->prepare("INSERT IGNORE INTO $b.email_regra_destinos (codregra, tipo, codigo, descricao) VALUES (?, ?, ?, ?)");
        // grupos do portal e listas de NC (para os grupos citados pelo nome no legado)
        $grupos = []; $listas = [];
        if (self::tabela($pdo, $banco, 'grupos')) foreach ($pdo->query("SELECT codgrupo, nome FROM $b.grupos")->fetchAll(PDO::FETCH_NUM) as [$c, $n]) $grupos[mb_strtolower(trim((string)$n))] = (int)$c;
        if (self::tabela($pdo, $banco, 'nc_listadistribuicao')) foreach ($pdo->query("SELECT CODLISTA, DSCLISTA FROM $b.nc_listadistribuicao")->fetchAll(PDO::FETCH_NUM) as [$c, $n]) $listas[mb_strtolower(trim((string)$n))] = (int)$c;
        $temHist = (bool)self::tabela($pdo, $banco, 'email_regras_historico');
        $evDisp = [];
        if ($disponiveis !== null) foreach ($disponiveis as $c => $d) $evDisp[$c] = $d ? 1 : 0;
        else foreach ($pdo->query("SELECT codigo, disponivel FROM $b.email_eventos")->fetchAll(PDO::FETCH_NUM) as [$c, $d]) $evDisp[$c] = (int)$d;

        // 1) lembretes de NC (339)
        if (self::tabela($pdo, $banco, 'nc_lembrete_regras')) {
            foreach ($pdo->query("SELECT * FROM $b.nc_lembrete_regras ORDER BY CODREGRA")->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $orig = 'nc_lembrete:' . $l['CODREGRA'];
                if (!isset(self::EVENTOS[$l['EVENTO']])) continue;
                if ($existe($orig)) { $res['ja_existiam']++; continue; }
                $res['nc_lembretes']++;
                if ($aplicar && $ins) $ins->execute([$l['EVENTO'], $l['NOME'], (int)$l['DIAS'], (int)$l['REPETIR_DIAS'], (int)$l['ESCALAR_APOS'], 1, 0, 0, 0, $l['TIPOS'] ?: null, 'NC_LEMBRETE', $orig,
                    json_encode(['lembrete_nc' => $l, 'estava_ativo' => (int)$l['ATIVO']], JSON_UNESCAPED_UNICODE), (int)$l['ATIVO'] === 1 ? 'estava ativo nos lembretes de NC: reative depois da prévia' : null]);
            }
        }
        // 2) legado
        if ($legado !== '' && preg_match('/^[A-Za-z0-9_]+$/', $legado)) {
            $pe = self::q($legado . '_seguranca');
            try { $regras = $pdo->query("SELECT codpolitica, modulo, descricao, repeticao, frequencia, corpoemail, tabela_campo_enviar, operador_enviar, comparacao_enviar, enviar_para_usuario, enviar_para_grupo,
                                                assunto, qtd_envio_superior, qtd_enviado, data_ultimo_envio FROM $pe.politicaemails ORDER BY codpolitica")->fetchAll(PDO::FETCH_ASSOC); }
            catch (Throwable) { $regras = []; $res['aviso'] = 'sem a tabela de regras no legado'; }
            // 428.2: todas as regras do legado (como na tela Políticas de Envio de E-mails), as desativadas lá entram desligadas;
            // regra já migrada: só atualiza o retrato do legado (último envio, contagem, situação), sem mexer na configuração
            $upd = !$aplicar ? null : $pdo->prepare("UPDATE $b.email_regras SET legado_json = ? WHERE origem_codigo = ?");
            foreach ($regras as $r) {
                $rep = trim((string)$r['repeticao']);
                $desat = $rep === '' || $rep === 'Envio desativado';
                $res[$desat ? 'desativadas_no_legado' : 'legado_ativas']++;
                $orig = $legado . ':' . $r['codpolitica'];
                $txtLeg = $r['codpolitica'] . ' — ' . self::txt((string)$r['descricao'], 120);
                $retrato = json_encode(['regra' => $r, 'estava_ativa' => $desat ? 0 : 1, 'lido_em' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                [$assLeg, $txtLeg2] = [self::txt((string)($r['assunto'] ?? ''), 300) ?: null, self::textoLegado((string)($r['corpoemail'] ?? '')) ?: null];
                if ($existe($orig)) {
                    $res['ja_existiam']++;
                    if ($upd) $upd->execute([$retrato, $orig]);
                    if ($insTxt) $insTxt->execute([$assLeg, $txtLeg2, $orig]);
                    // 428.3: regra nunca alterada na tela e mapeada de outro jeito agora (correções do mapeamento) → atualiza evento e dias
                    $m2 = self::mapearLegado($r);
                    if ($aplicar && $m2 && $temHist) {
                        $s2 = $pdo->prepare("UPDATE $b.email_regras r SET r.evento = ?, r.dias = ?, r.ajuste = ? WHERE r.origem_codigo = ? AND r.origem = 'LEGADO' AND (r.evento <> ? OR r.dias <> ?)
                                               AND NOT EXISTS (SELECT 1 FROM $b.email_regras_historico h WHERE h.codregra = r.codregra)");
                        $rObs = $desat ? '' : ((self::REPETICAO[$rep] ?? [7, "repetição \"$rep\" → semanal"])[1]);
                        $aj2 = array_merge($desat ? ['desativada no legado ("Envio desativado"): migrada desligada'] : [], $rObs !== '' ? [$rObs] : [], $m2['obs'],
                            $rep === 'Uma vez' ? ['"Uma vez" agora é uma vez por registro e prazo (no legado repetia sempre que o texto mudava)'] : []);
                        $s2->execute([$m2['evento'], $m2['dias'], $aj2 ? mb_substr(implode('; ', $aj2), 0, 500) : null, $orig, $m2['evento'], $m2['dias']]);
                        if ($s2->rowCount()) $res['remapeadas'][] = $txtLeg . ' → ' . $m2['evento'] . ' (' . $m2['dias'] . ' dia(s))';
                        $s2->closeCursor();
                    }
                    continue;
                }
                $m = self::mapearLegado($r);
                if (!$m) {
                    $res['sem_evento'][] = $txtLeg . ' (' . $r['tabela_campo_enviar'] . ')';
                    $m = ['evento' => 'SEM_EQUIVALENTE', 'dias' => 0, 'flags' => ['para_padrao' => 1, 'para_secundario' => 0, 'para_lista_registro' => 0, 'para_grupo_registro' => 0], 'grupo' => null,
                          'obs' => ['condição do legado sem equivalente no greenportal: ' . trim($r['tabela_campo_enviar'] . ' ' . $r['operador_enviar'] . ' ' . $r['comparacao_enviar'])]];
                }
                [$repDias, $repObs] = $desat ? [(int)self::EVENTOS[$m['evento']][9], ''] : (self::REPETICAO[$rep] ?? [7, "repetição \"$rep\" → semanal"]);
                $ajuste = array_merge($desat ? ['desativada no legado ("Envio desativado"): migrada desligada'] : [], $repObs !== '' ? [$repObs] : [], $m['obs']);
                if ($rep === 'Uma vez') $ajuste[] = '"Uma vez" agora é uma vez por registro e prazo (no legado repetia sempre que o texto mudava)';
                if (empty($evDisp[$m['evento']])) $ajuste[] = 'evento indisponível neste banco';
                $esc = (int)$r['qtd_envio_superior'] > 0 ? (int)$r['qtd_envio_superior'] : 0;
                $nome = self::txt((string)$r['descricao'], 190) ?: self::EVENTOS[$m['evento']][2];
                $destExtra = null;
                if ($m['grupo'] !== null) {
                    $k = mb_strtolower($m['grupo']);
                    if (isset($grupos[$k])) $destExtra = ['GRUPO', $grupos[$k], $m['grupo']];
                    elseif (isset($listas[$k])) $destExtra = ['LISTA', $listas[$k], $m['grupo']];
                    else {
                        // "RH (lista de pessoas ...)": procura lista/grupo que comece com o nome antes do parêntese
                        $curto = mb_strtolower(trim((string)preg_replace('/\s*\(.*$/', '', $m['grupo'])));
                        foreach ($listas as $n => $c) if ($curto !== '' && str_starts_with($n, $curto)) { $destExtra = ['LISTA', $c, $m['grupo']]; break; }
                        if (!$destExtra) foreach ($grupos as $n => $c) if ($curto !== '' && str_starts_with($n, $curto)) { $destExtra = ['GRUPO', $c, $m['grupo']]; break; }
                        if (!$destExtra) $ajuste[] = 'grupo "' . $m['grupo'] . '" do legado não encontrado: escolha o destino';
                    }
                }
                $res['migradas'][] = ['legado' => $txtLeg, 'evento' => $m['evento'], 'dias' => $m['dias'], 'repetir' => $repDias, 'ajuste' => implode('; ', $ajuste) ?: null,
                    'destino_extra' => $destExtra ? $destExtra[0] . ' ' . $destExtra[2] : null];
                if (!$aplicar) continue;
                $ins->execute([$m['evento'], $nome, $m['dias'], $repDias, $esc, $m['flags']['para_padrao'], $m['flags']['para_secundario'], $m['flags']['para_lista_registro'], $m['flags']['para_grupo_registro'],
                    null, 'LEGADO', $orig, $retrato, $ajuste ? mb_substr(implode('; ', $ajuste), 0, 500) : null]);
                $cod = (int)$pdo->lastInsertId();
                if ($insTxt) $insTxt->execute([$assLeg, $txtLeg2, $orig]);
                if ($destExtra) $insDest->execute([$cod, $destExtra[0], $destExtra[1], $destExtra[2]]);
            }
        }
        // 428.4: como no legado, quem liga e desliga é a Repetição ("Envio desativado" = desligada). Enquanto a regra não for alterada na
        // tela, ela segue o legado (e o lembrete de NC segue nc_lembrete_regras.ATIVO). Evento indisponível nesta empresa nunca fica ligado.
        // Nada é enviado: o motor do resumo diário ainda não existe e o SMTP não está configurado.
        if ($aplicar && $temHist) {
            $semHist = "NOT EXISTS (SELECT 1 FROM $b.email_regras_historico h WHERE h.codregra = r.codregra)";
            $n = $pdo->exec("UPDATE $b.email_regras r JOIN $b.email_eventos e ON e.codigo = r.evento
                                SET r.ativo = IF(e.disponivel = 1 AND COALESCE(JSON_EXTRACT(r.legado_json, '$.estava_ativa'), 0) = 1, 1, 0)
                              WHERE r.origem = 'LEGADO' AND $semHist
                                AND r.ativo <> IF(e.disponivel = 1 AND COALESCE(JSON_EXTRACT(r.legado_json, '$.estava_ativa'), 0) = 1, 1, 0)");
            if (self::tabela($pdo, $banco, 'nc_lembrete_regras'))
                $n += $pdo->exec("UPDATE $b.email_regras r JOIN $b.email_eventos e ON e.codigo = r.evento
                                     JOIN $b.nc_lembrete_regras l ON CONCAT('nc_lembrete:', l.CODREGRA) = r.origem_codigo " . self::U . "
                                    SET r.ativo = IF(e.disponivel = 1 AND l.ATIVO = 1, 1, 0)
                                  WHERE r.origem = 'NC_LEMBRETE' AND $semHist AND r.ativo <> IF(e.disponivel = 1 AND l.ATIVO = 1, 1, 0)");
            $res['ligadas_como_no_legado'] = (int)$pdo->query("SELECT COUNT(*) FROM $b.email_regras WHERE ativo = 1")->fetchColumn();
            $res['situacao_ajustada'] = (int)$n;
        }
        return $res;
    }

    /** Texto do legado (latin1 com dupla codificação às vezes) → UTF-8 limpo. */
    public static function txtLegado(string $s, int $max = 200): string { return self::txt($s, $max); }

    /** Texto de abertura do legado (corpoemail, HTML em latin1): quebras de linha preservadas, sem marcação. */
    public static function textoLegado(string $html): string
    {
        $c = false;
        $t = class_exists('EmailsLegadoSincronismo') ? EmailsLegadoSincronismo::texto($html, $c) : $html;
        $t = (string)preg_replace('#<\s*br\s*/?\s*>|</\s*p\s*>|</\s*div\s*>|</\s*li\s*>#i', "\n", $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = trim((string)preg_replace(["/[ \t]+/", "/ *\n */", "/\n{3,}/"], [' ', "\n", "\n\n"], str_replace("\r", '', $t)));
        return mb_substr($t, 0, 4000);
    }

    /**
     * Resumo diário de uma pessoa (o motor usa o mesmo): uma seção por regra com o assunto, o texto de abertura e os itens.
     * $secoes = [['assunto' => , 'texto' => , 'itens' => [['titulo' => , 'texto' => , 'link' => ], ...]], ...]. Devolve [assunto, texto]
     * no formato da fila (EmailFilaService::html: parágrafos e {{botao:Texto|url}}). $base = GREENPORTAL_URL.
     * O link de acesso leva ao login do portal (o legado mandava a senha cifrada no endereço: não repetimos isso).
     */
    public static function resumo(string $nome, array $secoes, string $base, int $maxItens = 20): array
    {
        $qtd = array_sum(array_map(static fn($x) => count($x['itens']), $secoes));
        $assunto = count($secoes) === 1 && trim((string)$secoes[0]['assunto']) !== '' ? trim((string)$secoes[0]['assunto'])
            : sprintf('GreenSolutions: %d aviso(s) de hoje', $qtd);
        $t = 'Olá' . (trim($nome) !== '' ? ', ' . trim($nome) : '') . ".\n\n";   // nome completo: contas de fornecedor são "EMPRESA.DOCUMENTOS"
        if (count($secoes) > 1) $t .= "Estes são os seus avisos de hoje no GreenSolutions:\n\n";
        foreach ($secoes as $s) {
            if (count($secoes) > 1) $t .= '■ ' . trim((string)$s['assunto']) . "\n";
            if (trim((string)$s['texto']) !== '') $t .= trim((string)$s['texto']) . "\n\n";
            $n = count($s['itens']);
            foreach (array_slice($s['itens'], 0, $maxItens) as $i) {
                $t .= '• ' . trim((string)$i['titulo']) . (trim((string)$i['texto']) !== '' ? ' — ' . trim((string)$i['texto']) : '') . "\n";
                // detalhe como no legado (Unidade, Razão social, Documento, Validade, Situação, Responsáveis…), um campo por linha
                foreach (array_filter(explode("\n", trim((string)($i['detalhe'] ?? '')))) as $d) $t .= '    ' . trim($d) . "\n";
            }
            if ($n > $maxItens) $t .= sprintf("… e mais %d item(ns): veja todos no portal.\n", $n - $maxItens);
            $t .= "\n";
        }
        if ($base !== '') $t .= '{{botao:Acessar o GreenSolutions|' . rtrim($base, '/') . "/principal/main.php}}\n\n";
        $t .= 'Você recebe um resumo por dia com as pendências em que é responsável no GreenSolutions.';
        return [mb_substr($assunto, 0, 255), $t];
    }

    private static function txt(string $s, int $max): string
    {
        $c = false;
        $t = class_exists('EmailsLegadoSincronismo') ? EmailsLegadoSincronismo::texto($s, $c) : trim($s);
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $t)), 0, $max);
    }

    /** Prévia de uma regra: [linhas (até $limite), total]. */
    public static function previa(PDO $pdo, string $banco, int $codregra, int $limite = 200): array
    {
        $s = $pdo->prepare('CALL ' . self::q($banco) . '.`sp_email_regra_previa`(?, ?)');
        $s->execute([$codregra, $limite]); $r = $s->fetchAll(PDO::FETCH_ASSOC);
        while ($s->nextRowset()) { }
        $s->closeCursor();
        return $r;
    }
}
