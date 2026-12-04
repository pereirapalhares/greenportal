# Visualizador de documentos do GreenPortal — documento de requisitos (v1.4, 04/12/2026)

Arquivo vigente: `Requisitos_Visualizador_Documentos_GreenPortal_v1.4.docx` (29 páginas, A4). Versões anteriores: v1.0 (21), v1.1 (23), v1.2 (25) e v1.3 (27 páginas). **Somente requisitos — nada foi desenvolvido** (decisão do usuário). Pensado para todos os módulos e principalmente para a **GDE** (Gestão de Documentos de Engenharia).

## O que mudou na v1.4 (pedido: PDF de 1.000 páginas não pode comprometer a performance; cache de paginação e busca)
- **Nova seção 12.1, "Documentos grandes: desempenho e cache" (PERF-01..19).** Regra: o navegador nunca carrega o documento inteiro, e o trabalho pesado é feito no servidor uma vez por revisão.
- **Preparação:**
  - pré-processamento no GED ou na primeira abertura: estrutura, PDF linearizado, miniaturas, **índice de texto por página** (palavras e posições, do PDF ou do OCR) e tiles;
  - chave de cache = empresa + arquivo + revisão + hash + versão do conversor;
  - prioridade na fila para quem está abrindo.
- **Abertura:**
  - popup imediato, leitura em faixas (HTTP Range) pela API do GED, conferindo a permissão a cada pedido;
  - **paginação virtual** (só a página visível e as vizinhas; ir à página 850 não carrega as anteriores);
  - miniaturas sob demanda; PDF.js em Web Worker;
  - tiles para desenhos e celular;
  - comentários carregados por página.
- **Busca:**
  - no servidor, pelo índice, em lotes de 50 e cancelável;
  - destaque pelas posições do índice;
  - cache das buscas;
  - a IA trabalha por trechos e nunca envia o documento inteiro.
- **Cache e servidor:**
  - cache em camadas: servidor por empresa, com limite e limpeza dos menos usados; navegador sem cache local para confidenciais;
  - marca d'água, carimbos e marcações ficam por cima (o cache é único e compartilhado);
  - o PHP libera a sessão (session_write_close), envia o arquivo em partes e limita as conversões simultâneas;
  - impressão e exportação grandes em segundo plano;
  - indicadores em Administração › Serviços.
- **Metas:**
  - 1.000 páginas, já preparado: primeira página em até 2 s, ir a uma página em até 1 s, busca em até 2 s;
  - ainda não preparado: popup imediato e primeira página em até 5 s;
  - memória estável; o portal sem lentidão.
- **Ajustes:**
  - RNF-01 remete à 12.1;
  - arquitetura: componente "Cache e índice" (proposta: doc_paginas_texto);
  - fases (Fase 1: PERF-01..08, 10..12, 15..17; Fase 2: o restante);
  - teste de aceite com 1.000 páginas;
  - ponto em aberto 12 (espaço do cache e testes com PDF de 1.000 páginas, escaneado de 500 páginas e desenho A0); a GDE passou a 13.

## O que mudou na v1.3 (pedido: marcas d'água configuráveis e tudo o que a GDE e os outros módulos precisam)
- **6.4 Marcas d'água configuráveis (MAG-01..12):**
  - mesmos níveis dos carimbos (modelos universais → empresa → unidade), em Configurações › Visualizador › Marcas d'água;
  - texto em PT/EN/ES, fonte, cor, opacidade, rotação, posição ou mosaico, logo e prévia;
  - campos automáticos: usuário, login, empresa, unidade, data/hora, IP, documento/revisão, situação, classificação, destinatário, nº da cópia;
  - regras por módulo, tipo de documento e ação (tela, imprimir, baixar, exportar, compartilhar);
  - por situação (PRELIMINAR, EM ANÁLISE, OBSOLETO, CANCELADO, SUBSTITUÍDO — muda sozinha), por classificação (CONFIDENCIAL etc.) e por tipo de usuário (externos, auditores);
  - várias marcas por página com prioridade; ajuste à folha A4–A0 sem cobrir o selo;
  - ocultar só na tela, com permissão e registro;
  - versão da marca; achatada no PDF da cópia; também em imagens, planilhas e vídeos.
- **5.1 Controle de documentos e engenharia (ENG-01..14):**
  - impressão em escala e plotagem (A0–A4, escala, lote);
  - CAD avançado (modelo/layouts, xrefs pelo GED, blocos/atributos, propriedades);
  - documentos relacionados;
  - folha de comentários (CRS) no modelo da empresa, com retorno das respostas do projetista;
  - verificação de assinaturas digitais do PDF;
  - **QR code de validação** na cópia (mostra se a revisão ainda é a vigente);
  - distribuição controlada e recolhimento de cópias obsoletas;
  - recorte da tela para comentário, NC ou ação;
  - tarja LGPD na cópia;
  - capa automática;
  - pacote de documentos;
  - comparação de listas e planilhas;
  - situação e classificação na barra;
  - revisão vigente.
- **FMT-13:** DWF/DWFx, HPGL/PLT, DGN, PDF 3D e GeoTIFF (a avaliar com amostras reais).
- **Arquitetura:** tabelas propostas doc_marcas_dagua, doc_marca_dagua_regras, doc_copias e doc_distribuicao.
- **Configuração, fases e aceite ajustados;** novo ponto em aberto 11 (formatos extras); a GDE passou a 12.

## O que mudou na v1.2 (pedido: markups e carimbos configuráveis por empresa/unidade)
- O capítulo 6 passou a se chamar "Comentários, marcações (markups) e carimbos".
- **6.1 Ferramentas:**
  - nota;
  - destaque, sublinhado e tachado;
  - retângulo, elipse, linha, seta, polígono e polilinha (com cor, espessura, preenchimento e transparência);
  - nuvem de revisão;
  - texto e callout;
  - mão livre;
  - carimbos;
  - medição;
  - **contagem**;
  - **link e anexo**;
  - marcação em foto.
- **6.1.1 MKP-01..08:**
  - barra de marcações só para quem tem a permissão "Comentar";
  - estilos padrão por categoria;
  - editar, desfazer e refazer; após a análise, somente leitura;
  - **camadas por disciplina, revisor ou etapa**;
  - **marcações favoritas** (do usuário e da empresa);
  - lista clicável;
  - marcações ligadas às coordenadas do desenho;
  - exportar e importar (XFDF).
- **6.3 Carimbos configuráveis:**
  - Três níveis: modelos universais (a empresa copia; o universal nunca é editado) → empresa → **unidade**, que prevalece quando existe.
  - **CAR-01..12:**
    - cadastro em Configurações › Visualizador › Carimbos: formato, cores, logo PNG/SVG, idioma, prévia;
    - campos automáticos (usuário, cargo, data/hora, empresa, unidade, número/revisão, código de devolução, disciplina, GRD) e campos digitados;
    - uso limitado por módulo e tipo de documento, e por perfil;
    - carimbo de aprovação com senha, ligado ao código de devolução da GDE;
    - posição livre ou fixa por regra;
    - carimbo aplicado não se edita (só é cancelado, com motivo);
    - versão do carimbo (os já aplicados não mudam);
    - carimbo de cópia automático ao imprimir ou baixar;
    - carimbos no PDF gerado e no celular;
    - relatório de carimbos;
    - textos em PT/EN/ES.
- **Arquitetura:** tabelas propostas doc_carimbos, doc_carimbo_versoes e doc_carimbos_aplicados; doc_marcacoes ganhou estilo e camada.
- **Aceite:** o carimbo da unidade prevalece; o perfil sem permissão não vê "APROVADO"; alterar um carimbo não muda os já aplicados.
- **Fases:**
  - Fase 1: marcações básicas e carimbos configuráveis.
  - Fase 2: contagem, link, camadas, favoritas, carimbo de aprovação e relatório.

## O que mudou na v1.1
- **3.1 Diretrizes do GreenPortal (DIR-01..15):**
  - isolamento de transações;
  - views/procedures;
  - multitenant/idiomas (grupo VISUALIZADOR);
  - permissões por perfil;
  - diretriz do PDF ampliada;
  - GED (o original nunca muda);
  - Agendador;
  - serviço de IA/taxímetro;
  - cache e bibliotecas locais;
  - popups;
  - alertas;
  - exportação;
  - ajuda;
  - design-system;
  - logs.
- **Novas funções:** VIS-11 (sumário/links do PDF), VIS-12 (confirmar leitura), VIS-13 (impressão controlada), VIS-14 (busca nos comentários), COM-14 (retenção/LGPD).
- **Capítulo 9 "IA e agentes":**
  - Assistente do documento (respostas com página e trecho);
  - agentes revisor, de revisões, de conformidade legal, de extração e validação, consolidador GDE e de desenho GDE;
  - IA-01..10: camada "Sugestões da IA" (a IA sugere, o usuário grava), sempre com origem, fila assíncrona, prompts em Configurações, taxímetro;
  - tabela proposta doc_sugestoes_ia.
- **10.1 Configuração e permissões:**
  - Configurações › Visualizador;
  - novas permissões: Comentar, Resolver, Aprovar, Usar agentes de IA, Ver comentários da equipe;
  - continua valendo Baixar/imprimir (266).

## O que existe hoje (levantado no código)
- **Dois visualizadores:**
  - visualizador_pdf.php: legislação;
  - visualizador_arquivo.php + visualizador-arquivo.js: GED.
- **Conversão:** fila visualizador_conversao (287) + scripts/visualizador-worker.php; VisualizadorPrevia.php.
- **Proteção:** permissão 266.
- **Auditoria:** VISUALIZAR/DOWNLOAD.
- **IA existente:** AssistenteAplicacaoService, InteligenciaArtificialAssistente, BuscaSemantica (346), modelos (347), adulteração (349).

## Capítulos
1. Objetivo
2. Situação atual
3. Proposta + 3.1 Diretrizes
4. FMT-01..13
5. VIS-01..14 + 5.1 ENG-01..14
6. Comentários, marcações, carimbos e marcas d'água (6.1 + 6.1.1 MKP, 6.2 COM-01..14, 6.3 CAR-01..12, 6.4 MAG-01..12)
7. REV
8. GDE
9. IA e agentes
10. Segurança + 10.1 Configuração
11. Uso por módulo
12. RNF + 12.1 Documentos grandes (PERF-01..19)
13. Arquitetura
14. Fases
15. Aceite
16. Pontos em aberto (13)
- Anexo A

Gerador: /tmp/viz/gerar_viz.js (head.js + body.js + tail.js; backups body_v10.js, body_v11.js, body_v12.js e body_v13.js), sessão de 04/12/2026.
