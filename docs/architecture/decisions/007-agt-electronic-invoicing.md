# ADR 007 — Facturação electrónica AGT

- **Estado:** Aceite · 2026-12-14 (decisão do product owner)

## Problema

Em Angola, o software de facturação tem de cumprir os requisitos da AGT e o regime de facturação electrónica. Usar facturação não certificada em produção é um risco legal.

## Alternativas

1. Integrar com software de facturação já certificado.
2. Construir módulo próprio e certificá-lo junto da AGT.

## Decisão

Opção 2: construir o módulo `Billing` com facturação electrónica, desenhado desde o início para os requisitos AGT. **A activação em produção só acontece após certificação do módulo/serviço pela AGT.**

## Implicações

- Billing isolado atrás de uma interface (`InvoicingService`) e de uma feature flag `billing.agt_enabled` (desligada por defeito).
- Até à certificação, o sistema emite apenas documentos não fiscais (ex.: pró-formas / orçamentos), claramente identificados.
- Requisitos técnicos (imutabilidade, numeração sequencial por série, assinatura/hash, SAF-T (AO), comunicação electrónica com a AGT) documentados na Skill `agt-invoicing` e na especificação `docs/specifications/billing/`.
- Os requisitos legais concretos são **validados com a documentação oficial da AGT / consultor fiscal** antes da implementação.

## Riscos

- Requisitos e prazos legais podem mudar → isolar em módulo próprio.
- Processo de certificação longo → Billing é planeado cedo (Fase 4), sem bloquear os restantes módulos.
