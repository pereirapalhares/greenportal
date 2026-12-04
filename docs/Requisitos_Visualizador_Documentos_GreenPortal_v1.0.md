# Visualizador de documentos do GreenPortal — documento de requisitos (v1.1, 04/12/2026)

Arquivo vigente: `Requisitos_Visualizador_Documentos_GreenPortal_v1.1.docx` (23 páginas, A4). Versão anterior: v1.0 (21 páginas). **Somente requisitos — nada foi desenvolvido** (decisão do usuário). Pensado para todos os módulos e principalmente para a **GDE** (Gestão de Documentos de Engenharia), que precisa de comentários e marcações.

## O que mudou na v1.1
- **3.1 Diretrizes do GreenPortal aplicadas ao visualizador (DIR-01..15):**
  - isolamento de transações;
  - views/procedures;
  - multitenant/idiomas (grupo VISUALIZADOR em Textos e idiomas);
  - catálogo de menus/permissões por perfil;
  - diretriz do visualizador de PDF (mantida e ampliada);
  - GED (o original nunca muda);
  - serviços no Agendador;
  - serviço de IA/taxímetro;
  - cache e bibliotecas locais;
  - popups sem diálogos nativos;
  - alertas/regras de e-mail;
  - exportação pelo serviço;
  - ajuda das transações;
  - design-system/telas 14";
  - logs/histórico.
- **Novas funções:**
  - VIS-11: sumário/bookmarks e links do PDF.
  - VIS-12: confirmar leitura ("Li e entendi" após percorrer o documento; quem não leu vira pendência).
  - VIS-13: impressão controlada (motivo, contagem, marca d'água de cópia impressa).
  - VIS-14: busca nos comentários.
  - COM-14: retenção/LGPD dos comentários.
- **Capítulo 9 reescrito — "IA e agentes no visualizador":**
  - O painel lateral **Assistente do documento** responde com página e trecho clicáveis, resume, traduz e executa pedidos.
  - Agentes:
    - **revisor** (lista de verificação/modelo 347/norma, com comentários sugeridos nas páginas);
    - **de revisões** (o que mudou, impacto em lei/licença/controle);
    - **de conformidade legal** (vínculos e lacunas lei × documento, condicionantes);
    - **de extração e validação** (o que já existe, incluindo adulteração 349);
    - **consolidador GDE** (duplicados/conflitos, texto consolidado e código A/B/C/D);
    - **de desenho GDE** (carimbo × lista mestra).
  - Regras IA-01..10:
    - camada "Sugestões da IA" separada, com Aceitar / Editar e aceitar / Descartar — a IA sugere, o usuário grava;
    - sempre com origem; responde "não encontrei" quando não acha;
    - roda a pedido, com disparo automático opcional por tipo de documento;
    - fila assíncrona com aviso no sino;
    - prompts em Configurações › Prompts de IA;
    - retirada de dados pessoais; confidenciais só se o tipo de documento permitir;
    - taxímetro, com botões desativados quando a IA está bloqueada;
    - indicadores de aceitação.
  - Tabela proposta: doc_sugestoes_ia.
- **10.1 Configuração e permissões:**
  - **Configurações › Visualizador** (nova, ADMINISTRADOR): marca d'água, categorias/severidades, códigos de devolução/carimbos, formatos/limites, impressão controlada, agentes ligados/disparo automático, retenção.
  - **Perfis e Permissões:**
    - novas: Comentar documentos; Resolver comentários de outros; Aprovar (GDE); Usar agentes de IA; Ver comentários da equipe de análise;
    - continua valendo Baixar/imprimir (266).
- **Ajustes em outros capítulos:**
  - fases e aceite ajustados (aceite da IA: "não encontrei", aceitar/descartar sugestão, IA bloqueada);
  - tabela de módulos (GDE com agentes);
  - arquitetura (IA).
- **Pontos em aberto:** novos 9 (disparo automático, desligado por padrão) e 10 (listas de verificação: começar pelos modelos 347 e 2–3 procedimentos); a GDE passou a 11.

## O que existe hoje (levantado no código)
- **Dois visualizadores:**
  - principal/visualizador_pdf.php: legislação;
  - principal/visualizador_arquivo.php + assets/js/visualizador-arquivo.js: universal do GED.
- **Conversão:**
  - fila visualizador_conversao (287) + scripts/visualizador-worker.php no Agendador (LibreOffice; ODA + ezdxf);
  - cache storage/runtime/visualizador;
  - classes/VisualizadorPrevia.php.
- **Proteção:** "Baixar/imprimir arquivos" (scripts/aplicar-migracao-266-permissao-baixar-arquivos.php).
- **Auditoria:** VISUALIZAR/DOWNLOAD na API do GED.
- **IA existente:** AssistenteAplicacaoService, InteligenciaArtificialAssistente, BuscaSemantica (346), modelos (347), adulteração (349).

## Capítulos
1. Objetivo
2. Situação atual e lacunas
3. Proposta, princípios e **3.1 Diretrizes**
4. Formatos FMT-01..12
5. VIS-01..14
6. Comentários COM-01..14
7. Revisões REV-01..06
8. GDE-01..07
9. **IA e agentes** (9.1 Agentes, 9.2 IA-01..10)
10. Segurança SEG-01..07 + **10.1 Configuração e permissões**
11. Uso por módulo
12. RNF
13. Arquitetura
14. Fases
15. Aceite
16. Pontos em aberto (11)
- Anexo A

## Fases
1. Visualizador único, formatos atuais, comentários básicos (comentário vira pendência), marca d'água, impressão controlada, auditoria, sumário/links, Configurações › Visualizador e permissões, agente de extração e taxímetro.
2. Revisões e comparação, CAD vetorial, Assistente do documento, agente revisor, agente de revisões, confirmar leitura, busca nos comentários, retenção, celular.
3. Fluxo GDE, 3D/BIM, agentes de conformidade legal, consolidador e de desenho, indicadores dos agentes, compartilhamento externo, tempo real.

Gerador: /tmp/viz/gerar_viz.js (head.js + body.js + tail.js; backup da v1.0 em body_v10.js), sessão de 04/12/2026.
