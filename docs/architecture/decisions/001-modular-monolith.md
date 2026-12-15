# ADR 001 — Monólito modular

- **Estado:** Aceite · 2026-12-14

## Problema

Sistema com ~15 domínios, equipa pequena, crescimento previsto. Escolher a arquitectura de base.

## Alternativas

1. **Microserviços** — escalabilidade independente; custo operacional alto (rede, observabilidade, transacções distribuídas), prematuro.
2. **Monólito tradicional Laravel** (MVC por tipo de ficheiro) — simples, mas degrada para acoplamento forte com 15 domínios.
3. **Monólito modular** — um deploy, módulos com fronteiras explícitas.

## Decisão

Monólito modular em `app/Modules/<Module>`, com camadas Domain/Application/Infrastructure/Http. Comunicação entre módulos via Actions públicas e Events.

## Justificação

Equilíbrio entre simplicidade operacional (crítica em hosting on-premise, ADR 008) e manutenção a longo prazo. Transacções ACID entre módulos (ex.: contrato + pagamento + factura) continuam simples.

## Riscos

Erosão das fronteiras com o tempo. Mitigação: regras em CLAUDE.md, revisão de código e, se necessário, testes de arquitectura (Pest `arch()`).

## Impacto

Escala horizontalmente (app stateless, sessões/cache em Redis). Um módulo pode ser extraído no futuro se a carga o justificar.
