<?php
declare(strict_types=1);

/*
 * Segurança › Login (principal/setup_login.php): como os textos de components/textos_login.php aparecem na tela de edição.
 * Seção => título (PT/EN/ES) e, para cada chave, onde o texto aparece no login.
 * Chave do catálogo que não estiver aqui entra na seção "Outros textos" (nada fica sem edição).
 */

// Função anônima: as variáveis daqui não vazam para quem faz o require (index.php, main.php, setup_login.php).
return (static function (): array {

$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];
$nome = $L('Nome no cartão', 'Name on the card', 'Nombre en la tarjeta');
$resumo = $L('Resumo no cartão', 'Summary on the card', 'Resumen en la tarjeta');
$detalhe = $L('Detalhe do balão', 'Balloon detail', 'Detalle del globo');

$secoes = [
    'acesso' => ['titulo' => $L('Acesso (lado esquerdo)', 'Sign-in (left side)', 'Acceso (lado izquierdo)'), 'chaves' => [
        'login.titulo_pagina' => $L('Título da aba do navegador', 'Browser tab title', 'Título de la pestaña del navegador'),
        'login.marca' => $L('Nome da marca', 'Brand name', 'Nombre de la marca'),
        'login.boas_vindas' => $L('Título', 'Title', 'Título'),
        'login.chamada' => $L('Texto abaixo do título', 'Text below the title', 'Texto debajo del título'),
        'login.label_empresa' => $L('Rótulo Empresa', 'Company label', 'Etiqueta Empresa'),
        'login.selecione_empresa' => $L('Lista de empresas vazia', 'Empty company list', 'Lista de empresas vacía'),
        'login.label_usuario' => $L('Rótulo Usuário', 'User label', 'Etiqueta Usuario'),
        'login.placeholder_usuario' => $L('Dica dentro do campo Usuário', 'Hint inside the User field', 'Sugerencia dentro del campo Usuario'),
        'login.label_senha' => $L('Rótulo Senha', 'Password label', 'Etiqueta Contraseña'),
        'login.placeholder_senha' => $L('Dica dentro do campo Senha', 'Hint inside the Password field', 'Sugerencia dentro del campo Contraseña'),
        'login.mostrar' => $L('Botão Mostrar', 'Show button', 'Botón Mostrar'),
        'login.ocultar' => $L('Botão Ocultar', 'Hide button', 'Botón Ocultar'),
        'login.mostrar_senha' => $L('Leitor de tela: mostrar senha', 'Screen reader: show password', 'Lector de pantalla: mostrar contraseña'),
        'login.ocultar_senha' => $L('Leitor de tela: ocultar senha', 'Screen reader: hide password', 'Lector de pantalla: ocultar contraseña'),
        'login.label_idioma' => $L('Rótulo Idioma', 'Language label', 'Etiqueta Idioma'),
        'login.dica_idioma' => $L('Leitor de tela: idioma', 'Screen reader: language', 'Lector de pantalla: idioma'),
        'login.lembrar' => $L('Lembrar meu acesso', 'Remember me', 'Recordar mi acceso'),
        'login.esqueci' => $L('Link Esqueci minha senha', 'Forgot password link', 'Enlace Olvidé mi contraseña'),
        'login.botao_entrar' => $L('Botão Entrar', 'Sign-in button', 'Botón Entrar'),
        'login.conhecer_pergunta' => $L('Pergunta acima dos botões', 'Question above the buttons', 'Pregunta encima de los botones'),
        'login.conhecer_modulos' => $L('Botão Conheça os módulos', 'Explore the modules button', 'Botón Conozca los módulos'),
        'login.demo_texto' => $L('Botão de demonstração', 'Demo button', 'Botón de demostración'),
        'login.demo_link' => $L('Endereço do botão de demonstração (https://… ou mailto:…; - esconde o botão)', 'Demo button address (https://… or mailto:…; - hides the button)', 'Dirección del botón de demostración (https://… o mailto:…; - oculta el botón)'),
        'login.direitos' => $L('Rodapé', 'Footer', 'Pie de página'),
    ]],
    'avisos' => ['titulo' => $L('Avisos e erros', 'Notices and errors', 'Avisos y errores'), 'chaves' => [
        'login.alerta_entrar' => $L('Link de alerta do e-mail', 'Alert link from the e-mail', 'Enlace de alerta del correo'),
        'login.alerta_outra_empresa' => $L('Alerta de outra empresa', 'Alert from another company', 'Alerta de otra empresa'),
        'login.erro' => $L('Erro geral', 'General error', 'Error general'),
        'login.erro_dados_obrigatorios' => $L('Faltam dados', 'Missing data', 'Faltan datos'),
        'login.erro_empresa_invalida' => $L('Empresa indisponível', 'Company unavailable', 'Empresa no disponible'),
        'login.erro_usuario_nao_encontrado' => $L('Usuário não encontrado', 'User not found', 'Usuario no encontrado'),
        'login.erro_usuario_inativo' => $L('Usuário inativo', 'Inactive user', 'Usuario inactivo'),
        'login.erro_senha_incorreta' => $L('Senha incorreta', 'Wrong password', 'Contraseña incorrecta'),
        'login.erro_banco_indisponivel' => $L('Banco da empresa indisponível', 'Company database unavailable', 'Base de la empresa no disponible'),
        'login.erro_indisponivel' => $L('Autenticação indisponível', 'Authentication unavailable', 'Autenticación no disponible'),
        'login.erro_sessao' => $L('Sessão expirada', 'Session expired', 'Sesión expirada'),
    ]],
    'vitrine' => ['titulo' => $L('Vitrine (lado direito)', 'Showcase (right side)', 'Vitrina (lado derecho)'), 'chaves' => [
        'login.novo_selo' => $L('Selo das novidades', 'News badge', 'Sello de novedades'),
        'login.novo_texto' => $L('Novidades (separe com ·)', 'News (separate with ·)', 'Novedades (separe con ·)'),
        'login.manchete' => $L('Manchete', 'Headline', 'Titular'),
        'login.manchete_sub' => $L('Texto abaixo da manchete', 'Text below the headline', 'Texto debajo del titular'),
        'login.mapa_titulo' => $L('Leitor de tela: nome do mapa', 'Screen reader: map name', 'Lector de pantalla: nombre del mapa'),
        'login.mapa_dica' => $L('Dica acima do mapa', 'Hint above the map', 'Sugerencia encima del mapa'),
        'login.seta_auditoria_nc' => $L('Seta Auditorias → Não Conformidades', 'Arrow Audits → Nonconformities', 'Flecha Auditorías → No Conformidades'),
        'login.seta_fornecedor_nc' => $L('Seta Fornecedores → Não Conformidades', 'Arrow Suppliers → Nonconformities', 'Flecha Proveedores → No Conformidades'),
        'login.servicos_titulo' => $L('Título dos serviços comuns', 'Shared services title', 'Título de los servicios comunes'),
        'login.servicos_texto' => $L('Serviços comuns (separe com ·)', 'Shared services (separate with ·)', 'Servicios comunes (separe con ·)'),
        'login.mapa_legenda' => $L('Texto abaixo do mapa (**texto** sai em negrito)', 'Text below the map (**text** is bold)', 'Texto debajo del mapa (**texto** sale en negrita)'),
    ]],
];

$secoes['ia'] = ['titulo' => $L('Agentes de IA (vitrine)', 'AI agents (showcase)', 'Agentes de IA (vitrina)'), 'chaves' => [
    'login.ia_selo' => $L('Selo do bloco', 'Block badge', 'Sello del bloque'),
    'login.ia_titulo' => $L('Título do bloco', 'Block title', 'Título del bloque'),
    'login.ia_sub' => $L('Texto abaixo do título', 'Text below the title', 'Texto debajo del título'),
    'login.ia_governanca' => $L('Linha de controle da IA (- esconde)', 'AI control line (- hides it)', 'Línea de control de la IA (- la oculta)'),
    'login.ia_tag' => $L('Etiqueta IA nos cartões do mapa (- esconde)', 'AI tag on the map cards (- hides it)', 'Etiqueta IA en las tarjetas del mapa (- la oculta)'),
    'login.ia_tag_dica' => $L('Título do balão do selo IA', 'AI badge balloon title', 'Título del globo del sello IA'),
]];
$agentesSec = ['requisitos' => 'Agente de requisitos', 'mudanca' => 'Agente de mudança de lei', 'documentos' => 'Agente de leitura de documentos', 'fornecedores' => 'Agente de homologação',
    'risco' => 'Agente de risco', 'nc' => 'Agente de não conformidades', 'plano' => 'Agente do plano da semana', 'assistente' => 'Assistente e busca pelo sentido'];
$n = 0;
foreach ($agentesSec as $a => $nomeAg) {
    $n++;
    $secoes['ia']['chaves']["login.ag_{$a}_nome"] = $L("Agente $n: nome (- esconde o agente)", "Agent $n: name (- hides the agent)", "Agente $n: nombre (- oculta el agente)");
    $secoes['ia']['chaves']["login.ag_{$a}_onde"] = $L("Agente $n: onde atua", "Agent $n: where it works", "Agente $n: dónde actúa");
    $secoes['ia']['chaves']["login.ag_{$a}_texto"] = $L("Agente $n: o que faz", "Agent $n: what it does", "Agente $n: qué hace");
}

$modulos = [
    'requisito' => $L('Mapa: Requisito legal (centro)', 'Map: Legal requirement (center)', 'Mapa: Requisito legal (centro)'),
    'laia' => $L('Mapa: Aspectos e impactos', 'Map: Aspects and impacts', 'Mapa: Aspectos e impactos'),
    'licencas' => $L('Mapa: Licenças', 'Map: Licenses', 'Mapa: Licencias'),
    'lpro' => $L('Mapa: Perigos e riscos', 'Map: Hazards and risks', 'Mapa: Peligros y riesgos'),
    'monitoramento' => $L('Mapa: Monitoramento', 'Map: Monitoring', 'Mapa: Monitoreo'),
    'treinamentos' => $L('Mapa: Treinamentos', 'Map: Training', 'Mapa: Capacitaciones'),
    'infraestrutura' => $L('Mapa: Infraestrutura', 'Map: Infrastructure', 'Mapa: Infraestructura'),
    'documentos' => $L('Mapa: Documentos', 'Map: Documents', 'Mapa: Documentos'),
    'fornecedores' => $L('Mapa: Fornecedores', 'Map: Suppliers', 'Mapa: Proveedores'),
    'auditorias' => $L('Mapa: Auditorias', 'Map: Audits', 'Mapa: Auditorías'),
    'nc' => $L('Mapa: Não Conformidades', 'Map: Nonconformities', 'Mapa: No Conformidades'),
    'esg' => $L('Mapa: ESG', 'Map: ESG', 'Mapa: ESG'),
    'gde' => $L('Mapa: GDE (documentos de engenharia)', 'Map: GDE (engineering documents)', 'Mapa: GDE (documentos de ingeniería)'),
];
foreach ($modulos as $m => $titulo) {
    $secoes['mod_' . $m] = ['titulo' => $titulo, 'chaves' => ["login.mod_{$m}_nome" => $nome, "login.mod_{$m}_resumo" => $resumo, "login.mod_{$m}_detalhe" => $detalhe,
        "login.mod_{$m}_ia" => $L('Balão do selo IA (- tira o selo deste módulo)', 'AI badge balloon (- removes the badge from this module)', 'Globo del sello IA (- quita el sello de este módulo)')]];
}

$secoes['numeros'] = ['titulo' => $L('Números e selos (rodapé da vitrine)', 'Numbers and seals (showcase footer)', 'Números y sellos (pie de la vitrina)'), 'chaves' => []];
for ($i = 1; $i <= 4; $i++) {
    $secoes['numeros']['chaves']["login.num_{$i}_valor"] = $L("Número $i (- esconde)", "Number $i (- hides it)", "Número $i (- lo oculta)");
    $secoes['numeros']['chaves']["login.num_{$i}_texto"] = $L("Texto do número $i", "Text of number $i", "Texto del número $i");
}
$secoes['numeros']['chaves']['login.selos_titulo'] = $L('Título dos selos', 'Seals title', 'Título de los sellos');
$secoes['numeros']['chaves']['login.selos'] = $L('Selos (separe com ·)', 'Seals (separate with ·)', 'Sellos (separe con ·)');

return $secoes;
})();
