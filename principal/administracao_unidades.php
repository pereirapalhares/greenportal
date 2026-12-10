<?php
require_once dirname(__DIR__) . '/classes/ManutencaoLegalCadastroGrid.php';
// 10/12/2026 migração 478: local (país, UF, cidade e os âmbitos de lei que correspondem) e dados da unidade.
ManutencaoLegalCadastroGrid::render(['menu' => 'ADMINISTRACAO_UNIDADES', 'title' => ['pt' => 'Unidades', 'en' => 'Units', 'es' => 'Unidades'], 'transaction' => 'administracao_unidades', 'multi_empresa' => true, 'database' => 'gmodelo_dbp', 'prefix' => 'GPT', 'table' => 'unidades', 'view' => 'vw_unidades_grid', 'view_preferida' => 'vw_unidades_admin', 'primary' => 'CODUNIDADE', 'default_sort' => ['column' => 'DSCUNIDADE', 'direction' => 'asc'], 'fields' => [
    'CODUNIDADE' => ['label' => ['pt' => 'Código', 'en' => 'Code', 'es' => 'Código'], 'readonly' => true],
    'DSCUNIDADE' => ['label' => ['pt' => 'Descrição', 'en' => 'Description', 'es' => 'Descripción']],
    'usado_em_manutencao_legal' => ['label' => ['pt' => 'Usado em Manutenção Legal', 'en' => 'Used in Legal Maintenance', 'es' => 'Usado en Mantenimiento Legal'], 'options' => ['' => ['pt' => '', 'en' => '', 'es' => ''], 'Sim' => ['pt' => 'Sim', 'en' => 'Yes', 'es' => 'Sí'], 'Não' => ['pt' => 'Não', 'en' => 'No', 'es' => 'No']]],
    'tipo_de_rcl' => ['label' => ['pt' => 'Tipo de RCL', 'en' => 'RCL Type', 'es' => 'Tipo de RCL'], 'options' => ['' => ['pt' => '', 'en' => '', 'es' => ''], 'RCL Completa' => ['pt' => 'RCL Completa', 'en' => 'Complete RCL', 'es' => 'RCL Completa'], 'RCL Padrão' => ['pt' => 'RCL Padrão', 'en' => 'Standard RCL', 'es' => 'RCL Estándar']]],
    'PAIS' => ['label' => ['pt' => 'País', 'en' => 'Country', 'es' => 'País']],
    'UF' => ['label' => ['pt' => 'Estado (UF)', 'en' => 'State', 'es' => 'Estado (UF)'], 'options' => ['' => '', 'AC' => 'AC', 'AL' => 'AL', 'AP' => 'AP', 'AM' => 'AM', 'BA' => 'BA', 'CE' => 'CE', 'DF' => 'DF', 'ES' => 'ES', 'GO' => 'GO', 'MA' => 'MA', 'MT' => 'MT', 'MS' => 'MS', 'MG' => 'MG', 'PA' => 'PA', 'PB' => 'PB', 'PR' => 'PR', 'PE' => 'PE', 'PI' => 'PI', 'RJ' => 'RJ', 'RN' => 'RN', 'RS' => 'RS', 'RO' => 'RO', 'RR' => 'RR', 'SC' => 'SC', 'SP' => 'SP', 'SE' => 'SE', 'TO' => 'TO'], 'width' => 90],
    'CIDADE' => ['label' => ['pt' => 'Cidade', 'en' => 'City', 'es' => 'Ciudad']],
    'AMBITO_ESTADUAL' => ['label' => ['pt' => 'Âmbito estadual (leis)', 'en' => 'State scope (laws)', 'es' => 'Ámbito estatal (leyes)'], 'readonly' => true],
    'AMBITO_MUNICIPAL' => ['label' => ['pt' => 'Âmbito municipal (leis)', 'en' => 'Municipal scope (laws)', 'es' => 'Ámbito municipal (leyes)'], 'readonly' => true],
    'ENDERECO' => ['label' => ['pt' => 'Endereço', 'en' => 'Address', 'es' => 'Dirección'], 'width' => 260],
    'CEP' => ['label' => ['pt' => 'CEP', 'en' => 'ZIP code', 'es' => 'Código postal'], 'width' => 100],
    'CNPJ' => ['label' => ['pt' => 'CNPJ', 'en' => 'Tax ID (CNPJ)', 'es' => 'CNPJ'], 'width' => 150],
    'CNAE' => ['label' => ['pt' => 'CNAE principal', 'en' => 'Main CNAE', 'es' => 'CNAE principal'], 'width' => 110],
    'GRAU_RISCO' => ['label' => ['pt' => 'Grau de risco (NR 4)', 'en' => 'Risk degree (NR 4)', 'es' => 'Grado de riesgo (NR 4)'], 'options' => ['' => ['pt' => '', 'en' => '', 'es' => ''], '1' => '1', '2' => '2', '3' => '3', '4' => '4'], 'width' => 110],
    'NUM_FUNCIONARIOS' => ['label' => ['pt' => 'Nº de funcionários', 'en' => 'Employees', 'es' => 'Nº de empleados'], 'type' => 'number', 'width' => 120],
    'TIPO_UNIDADE' => ['label' => ['pt' => 'Tipo de unidade', 'en' => 'Unit type', 'es' => 'Tipo de unidad'], 'options' => ['' => ['pt' => '', 'en' => '', 'es' => ''], 'Fábrica' => ['pt' => 'Fábrica', 'en' => 'Factory', 'es' => 'Fábrica'], 'Escritório' => ['pt' => 'Escritório', 'en' => 'Office', 'es' => 'Oficina'], 'Centro de distribuição' => ['pt' => 'Centro de distribuição', 'en' => 'Distribution center', 'es' => 'Centro de distribución'], 'Laboratório' => ['pt' => 'Laboratório', 'en' => 'Laboratory', 'es' => 'Laboratorio'], 'Loja' => ['pt' => 'Loja', 'en' => 'Store', 'es' => 'Tienda'], 'Obra' => ['pt' => 'Obra', 'en' => 'Construction site', 'es' => 'Obra'], 'Fazenda' => ['pt' => 'Fazenda', 'en' => 'Farm', 'es' => 'Hacienda'], 'Outro' => ['pt' => 'Outro', 'en' => 'Other', 'es' => 'Otro']]],
    'AREA_CONSTRUIDA_M2' => ['label' => ['pt' => 'Área construída (m²)', 'en' => 'Built area (m²)', 'es' => 'Área construida (m²)'], 'type' => 'number', 'width' => 130],
    'NOME_MDB' => ['label' => ['pt' => 'Nome MDB', 'en' => 'MDB name', 'es' => 'Nombre MDB'], 'readonly' => true, 'requer_view_preferida' => true],
]]);
