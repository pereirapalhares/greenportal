# GreenCRM (Módulo CRM do GreenPortal) — documento de requisitos (v1.0 a v2.6, 08/12/2026)

Arquivos entregues: `Requisitos_GreenCRM_v1.0.docx` (16 p.) … `_v2.5` (61 p.) e `_v2.6.docx` (73 p., A4, Figura 0 com selos IA + 3 fluxogramas, Anexos A–G; sumário já preenchido). **Somente requisitos — o GreenCRM não foi desenvolvido** (as correções de banco do D.4 foram feitas no portal).
Whiteboard "Green CRM — bancos e fluxo": https://claude.ai/artifact/AXgieniWE8DrymjysZEejR (slug 4d2b09c7-ef00-4d3b-94b3-862950870618).
O módulo faz (1) a gestão do ciclo de venda das licenças do GreenPortal, (2) a gestão das empresas que usam o portal e (3) o provisionamento da empresa nova.

## Decisões do usuário (08/12/2026)
- D-01 (v1.0): aplicação própria — **substituída pela D-06**.
- D-02: licenciamento flexível (módulo, unidade, usuário, fixo ou combinação).
- D-03: equipe interna e parceiros/revendas, com comissão.
- D-04: CRM **libera e bloqueia** módulos e usuários, com avisos ao **ADM DA EMPRESA**.
- D-05: cobrança e **NFS-e pelo Sistema Nacional (Sefin, A1)**.
- D-06 (v1.1): **Módulo CRM do GreenPortal** em E:\wamp\apps\greenportal.
- D-07 (v1.2): empresa interna **"Green CRM"**, banco **`gcrm_dbp` do zero**; direitos no `guniversal_dbp`.
- D-08 (v1.2): gestão das empresas clientes **por links às transações existentes**.
- D-09 (v1.3): key users com **ADM DA EMPRESA ou perfil escolhido**.
- D-10 (v1.3): **g<nome>_dbp com todos os módulos** e cadastros básicos padrão.
- D-11 (v1.3): provisionamento pelo botão **"Criar empresa"**.
- D-12 (v1.7): **limite padrão por empresa**. D-13 (v1.7): conta **usuário cadastrado e ativo**; externos e portaria não contam. D-14 (v1.7): **apagar as 19 views do legado da Atlas** após conferência.
- D-15/16/17 (v1.9): **WhatsApp** só pela Cloud API, ligação direta com adaptador, número dedicado.
- D-18 (v2.0): **agente de prospecção** (sugestões com prova; só sugere).
- D-19 (v2.1): **agentes de IA em todo o ciclo**, regras comuns; prioridade A: legislação → adoção → dossiê → implantação.
- D-20 (v2.3): **diretrizes de projeto do GreenPortal (Anexo F) obrigatórias** (AC-44).
- D-21 (v2.3): **prompt obrigatório em Prompts de IA** (AGC-12, AC-45).
- D-22 (v2.4): **LGPD pelos dois papéis da Green** (controladora × operadora).
- D-23 (v2.5): **encarregado (DPO) interno** (a Green não tinha).
- D-24 (v2.5): **Anexo de Tratamento de Dados + Política de privacidade + Termos de uso**; virada só com o anexo aceito (o contrato atual não tinha cláusulas).
- D-25 (v2.5, ajustada na v2.6): transferência internacional ainda não tratada → cláusulas-padrão da ANPD com provedores dos EUA ou processamento na UE (Res. CD/ANPD 32/2026); **até registrar, nenhum dado pessoal vai à IA** (pseudonimização não basta) e WhatsApp fora da produção.
- Formato: Word (.docx).

## v2.6 — revisão a partir do relatório externo (REV-001 a REV-064)
O usuário recebeu um "Relatório de revisão funcional e arquitetural" (64 achados P0/P1/P2, 12 decisões D-N, 15 testes T01–T15) e pediu a v2.6 incorporando o que vale. **Decisões propostas DP-01..12 (3.1.1), aguardando aprovação** (viram D-26+ quando aprovadas):
- DP-01 política de limite por componente (BLOQUEIO, TOLERÂNCIA, COBRANÇA DE EXCEDENTE, SÓ AVISO; usuários = tolerância 10% por 30 dias; unidades = bloqueio).
- DP-02 precedência: o motivo mais restritivo vale (legal/segurança > manual > inadimplência > fim de contrato); pagamento só remove inadimplência.
- DP-03 acesso entre empresas: leitura por padrão; gravação por elevação temporária de 4 h; MFA.
- DP-04 catálogo de capacidades por empresa (EST-17); escopos de migração UNIVERSAL/CRM/CLIENTE/TESTE.
- DP-05 estrutura de referência = snapshot da MODELO sem dados + manifesto com hashes no Git.
- DP-06 faixa com preço único; pró-rata por dias do mês real; ordem preço → faixa → desconto → mínimo → pró-rata → impostos.
- DP-07 aceite com link único + código no e-mail + hash do PDF; renovação automática sem nova assinatura salvo mudança.
- DP-08 matriz LGPD por operação; banco e Sistema Nacional como controladores independentes na cobrança da Green.
- DP-09 fluxos no WorkflowService e documentos no GED.
- DP-10 direitos em 1 min, recuperação em 15 min; RPO 1 h (gcrm_dbp) / 24 h; RTO 4 h.
- DP-11 telemetria comercial × arquivos autorizados para implantação.
- DP-12 Fase 1 com termos simples, anexo por aditivo assinado, exportação final manual registrada.

Correções: capa (versão estava "1.8") e sumário preenchido via LibreOffice (atualiza_sumario.py); renovação no desenho (volta à fase 2 pela conta, não à prospecção; processos paralelos); LIC-07/08, INT-10, AC-04; ISO-06/NFS-07 (certificado só Admin do CRM; Financeiro emite sem ler); ISO-08, EST-01, EST-17, DPG-03/05; fases (GOV-01, LGP-17, INT-16/17 → Fase 1; REL-08 → 3; ATV-03; GEM-02 "não habilitado"); AGC-01/06, AGI-03/14/25/26, AGP-08 (só sugestões; implantação lê só arquivos enviados); LGP-11 pseudonimização; Anexo A pró-rata.
Novos: PRV-21..24 (reserva, manifesto, estados PROVISIONANDO…ATIVA, referência com DEFINER); OPE-07/08 (reversão da virada, comparação de uso); **12.11 DRT-01..08** (componente → direito → cota → consumo → exceção; reserva atômica; desejado × aplicado; bloqueio por motivo; autorização central; reversão); **12.12 ACE-01..06** (empresa pela sessão, elevação temporária, MFA, segregação, logs protegidos, HTTPS em todos os ambientes); PRO-08/09, CON-11 (estados e prova do aceite); CAD-10, OPO-09; **13.3 FEV-01..06** (livro de eventos, alocação, idempotência de DPS/cobrança, motor de cálculo, comissão); **18.1 dicionário de indicadores** (MRR, ARR, churn, NRR, GRR…); AGC-13..18 (prompt injection, sem SQL gerado, execução idempotente, qualidade, telemetria desconhecida, fontes); WPP-22..24; LGP-18..22 (matriz por operação, mapa de dados incl. índices/backups, bloqueio de sensível, plano independente, legal hold); GOV-05/06 (backup coordenado, feature flags); PA-12 (avaliar efeito histórico da getNCPendentes com o encarregado) e PA-13 (HTTPS/VPN no ambiente de testes — hoje por IP com dados reais); 23.3 distribuição nas trilhas T1/T2/T3; **23.4 fluxos WF-CRM-001..016 no WorkflowService**; 23.5 documentos no GED; **24.1 subdivisão proposta** (Fase 0, 1A, 1B, 2A, 2B, 3); AC-55..70 (T01–T15 + telemetria); 26 dividido em abertos × resolvidos; **DPG-24 + F.5 avaliação de reaproveitamento REU-01..07**; **Anexo G matriz de rastreabilidade** por grupo (CAD, OPO, PAR, CS, REL, RNF sem aceite → v2.7).
Ressalvas registradas: REV-064 CI adaptado aos scripts de teste existentes; REV-046 preços/coexistência do WhatsApp a confirmar; modelo de dados (REV-063) e matriz requisito a requisito ficam para a **v2.7**, depois da avaliação de reaproveitamento.

## Visão geral (páginas 2–4)
Figura 0 (figura0.py → fig0_ciclo.png, 680×752): nove fases, renovação volta por fora do anel à fase 2; contrato e Ficha no centro; atalhos e saídas; selos "IA n". visao.js.

## Prefixos (v2.6)
3 D-01..25, DP-01..12, DIR-01..13, ISO-01..10 · 5 CAD-01..10 · 6 LEA + AGP-01..17 · 7 OPO-01..09 · 8 ATV · 9 LIC-01..11 · 10 PRO-01..09 · 11 CON-01..11 · 12 INT-01..18 + ALE + GEM + PRV-01..24 + EST-01..17 + OPE-01..08 + DRT-01..08 + ACE-01..06 · 13 FAT + NFS + FEV-01..06 · 14 COM · 15 PAR · 16 CS-01..08 · 17 REN · 18 REL + 18.1 · 19 IA + AGC-01..18 + AGI-01..26 · 20 EML + WPP-01..24 · 21 SEG + LGP-01..22 + GOV-01..06 + PA-01..13 · 22 RNF-01..08 · 23.4 WF-CRM-001..016 · 25 AC-01..70 · Anexo F DPG-01..24 + REU-01..07 · Anexo G. Referências XXX-NN conferidas por script (nenhuma quebrada).

## Pontos em aberto (v2.6)
26.1 abertos: 1 NFS-e município/regime · 2 certificado A1 · 3 banco boleto/PIX · 4 assinatura eletrônica · 5 transações da 12.6 · 7 prazos do bloqueio · 8 contabilidade · 9 suporte · 10 carga dos contratos atuais · 11 estrutura de referência (proposta DP-05) · 12 perfis padrão · 13 migrações do projeto · 16–18 WhatsApp · 19–21 prospecção · 22–25 IA · 29 bases legais e prazos · 30 continuidade. 26.2 resolvidos/decididos: 6, 14, 15, 26, 27, 28. **Mais as decisões DP-01..12 para aprovar e a PA-01 (nomear o encarregado).**

Gerador: /home/claude/crm/gerar.js (versão por `VER=2.6`) + conteudo.js + visao.js + figuras.py + figura0.py + v12..v26.py + v26b.py; pós-processamento `atualiza_sumario.py` (LibreOffice UNO: atualiza o sumário e salva .docx e .pdf). Backups conteudo_v10..v25, gerar_v10..v25, figura0_v20/v25, visao_v25. Sessão de 08/12/2026. Fontes LGPD: Resoluções CD/ANPD 2/2022, 15/2024, 18/2024, 19/2024, 32/2026.
