<?php
declare(strict_types=1);

/*
 * DESATIVADA na migração 442 (visualizador único, entrega 5; 05/12/2026).
 * Esta era a API antiga de arquivos do Controle de documentos (pasta E:\projetoGreen\GED\<banco>\documentos\<código>), que
 * entregava o arquivo original sem conferir a permissão "Baixar/imprimir arquivos" nem a cópia controlada. Nenhuma tela usa
 * mais este endereço: os arquivos de todos os módulos passam por api/gestao_arquivos.php (permissões por tipo e unidade,
 * auditoria, visualizador e cópia controlada). Mantida só para responder de forma clara a algum link antigo.
 */

http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['ok' => false, 'message' => 'Endereço desativado. Abra o arquivo pela tela de Arquivos do registro.'], JSON_UNESCAPED_UNICODE);
