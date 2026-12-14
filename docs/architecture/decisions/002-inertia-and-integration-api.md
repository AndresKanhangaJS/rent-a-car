# ADR 002 — Inertia + React; API REST apenas para integrações

- **Estado:** Aceite · 2026-12-14

## Problema

Definir a ligação entre frontend React/TypeScript e backend Laravel.

## Alternativas

1. **SPA + API REST pura** — desacoplada; duplica validação/routing/autorização, tokens no browser, mais código.
2. **Inertia.js** — React com routing e controllers Laravel; sessão por cookie, CSRF nativo, SSR para SEO.
3. **Híbrido** — Inertia para UI + API versionada para terceiros.

## Decisão

Opção 3. Back-office e portal público em Inertia (SSR no portal). API `/api/v1` com Sanctum para integrações, parceiros e eventual app móvel, criada à medida das necessidades.

## Justificação

Menos superfície de ataque e menos código de "cola". A lógica vive em Actions, reutilizadas por controllers Inertia e API.

## Riscos

Se surgir app móvel completa, a API terá de crescer — mitigado porque as Actions já são independentes da camada HTTP.

## Impacto

Um só deploy e um só pipeline de build; API documentada em `docs/api/` (OpenAPI).
