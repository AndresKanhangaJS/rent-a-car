# ADR 006 — Dinheiro e moeda

- **Estado:** Aceite · 2026-12-14

## Problema

Erros de arredondamento com `float` são inaceitáveis em facturação e cauções.

## Decisão

- Valores monetários em `BIGINT` (unidade mínima: cêntimos) + coluna `currency` (ISO 4217, `AOA` por defeito).
- Cálculos com `brick/money`; cast Eloquent dedicado.
- Regras de arredondamento definidas uma vez (por linha vs total) conforme exigências fiscais AGT (ADR 007).
- Taxas de IVA parametrizadas por data de vigência — nunca hardcoded.
- Multi-moeda (ex.: USD) preparada: câmbio registado na transacção, nunca recalculado retroactivamente.

## Riscos

Regras de arredondamento fiscais a confirmar com a especificação de Billing.
