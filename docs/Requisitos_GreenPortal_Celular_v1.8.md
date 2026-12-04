# GreenPortal no celular — documento de requisitos (v1.0 a v1.8, 04/12/2026)

Arquivos entregues: `Requisitos_GreenPortal_Celular_v1.0.docx` a `_v1.8.docx` (v1.8: 37 páginas, A4). **Somente requisitos — nada foi desenvolvido** (decisão do usuário).
Rascunho das telas (canvas de design): "GreenPortal no celular — rascunho" (slug eb3f74d2-9e51-4312-b04d-3206861ace04): 1 Entrar (PIN/biometria), 2 Início, 3 Não conformidade (NC de cliente no aceite do gestor), 0a Portal (senha + QR Code), 0b Celular (confirmar o vínculo). Dados entre colchetes são exemplos.
(v1.8) O mesmo rascunho entrou no documento como **Anexo D** (figuras D.1 a D.5, com os requisitos que cada tela mostra). Imagens geradas de /tmp/cel/telas/*.png a partir dos .dc.html.

## Decisões do usuário
- PWA (aplicativo web instalado pelo navegador), sem loja; configurado no celular por **QR Code**.
- "Envio das pendências" = receber (notificação) e responder (evidência, comentário, concluir, encaminhar).
- Perfis: usuários internos, portaria, fornecedores externos e auditores em campo.
- Formato: Word (.docx).
- Produção: https://greensolutions.com.br/greenportal/mobile; desenvolvimento e testes: http://187.191.99.180/greenportal/mobile; diretório **greenportal/mobile** para toda a aplicação do celular.
- (v1.2) Todas as transações do portal classificadas para o celular (Anexo C).
- (v1.3) NC de cliente, assistência técnica e planejamento: abertura só no portal, mas todas as pendências chegam ao celular. Gestão de Auditorias no celular só aprova/recusa etapas; ESG e GDE "só consulta", fase futura.
- (v1.4) Anexo C numerado TRN-001…; fases, aceite e anexos alinhados; várias empresas; SEG-10.
- (v1.5) Recomendações no capítulo 15 e tabela de ações por módulo (6.2.1).
- (v1.6) O celular segue todas as diretrizes do GreenPortal (3.2, DIR-01..16); configuração em quatro níveis (capítulo 11).
- (v1.7) Vínculo mais seguro: QR gerado dentro da sessão do usuário (VIN-01); senha confirmada no portal antes do QR (VIN-20); "Este celular é de [Nome] — [Empresa]?" com "Não sou eu" (VIN-05); aviso no sino e por e-mail a cada novo celular (VIN-21); QR liga ao usuário, celular mostra as empresas permitidas (VIN-03); senhas com hash antes da produção (PRE-08, risco 14).
- (v1.8) Anexo D com o rascunho das telas.

## Configuração e permissões (capítulo 11)
1. Empresa: Segurança › Módulos por empresa — módulo "Celular" (ADM-01).
2. Regras: Configurações › Celular (SETUP_MOBILE, setup_mobile.php) (ADM-02, 06, 07).
3. Perfil: Segurança › Perfis e Permissões — permissão "Uso no celular" (MOBILE_ACESSO) (ADM-03); o resto vem das permissões do portal (ADM-04).
4. Usuário: Segurança › Usuários (ADM-05) e Minha conta › Meus celulares.

## Recomendações (capítulo 15)
1 https de testes cedo · 2 iPhone: e-mail em paralelo · 3 PEN-07 + tabela 6.2.1 · 4 fornecedor: link por e-mail; senha opcional · 5 aparelho da portaria · 6 QR no crachá na Fase 3 · 7 servidor decide conflitos · 8 GPS desligado por padrão · 9 IA só a pedido · 10 nativo após Fase 2 · 11 antecipar NC em Minhas pendências · 12 estimativa após definir equipe · 13 coluna "Celular" só se pedida · 14 hash das senhas antes da produção.

## Lacuna encontrada (PEN-12)
As etapas de NC não entram hoje em Home › Minhas pendências (classes/MinhasPendencias.php); ficam em Minhas ocorrências, nos lembretes da NC (nc_lembrete_regras/envios, 339) e em getNCPendentes.

Gerador: /tmp/cel/gerar.js + catalogo.js (docx-js) na sessão de 04/12/2026.
