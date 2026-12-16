# Arquitectura — Visão Geral

## Contexto

Plataforma única para a operação Rent-a-Car em Angola: back-office (sede + delegações), portal público de reservas e API de integrações. Escala alvo: +1.000 viaturas, +20 delegações, crescimento contínuo.

## Estilo arquitectural

Monólito modular Laravel (ADR 001). Um deploy, uma base de dados, fronteiras de módulo explícitas no código — preparado para extrair módulos se um dia for justificado.

```
Browser (back-office / portal)  ──Inertia──┐
Sistemas externos / apps        ──/api/v1──┤
                                           ▼
                              Laravel (HTTP layer por módulo)
                                           │
                          Application (Actions, DTOs, Events)
                                           │
                          Domain (Models, Enums, regras, Policies)
                                           │
              MySQL · Redis (cache/filas/sessões) · Object storage S3 · AGT · Gateways
```

## Estrutura de um módulo

```
app/Modules/<Module>/
├── Domain/           Models, Enums, Value Objects, regras puras
├── Application/      Actions (casos de uso), DTOs, Events, Listeners, Jobs
├── Infrastructure/   Integrações externas, repositórios específicos (só se necessário)
├── Http/             Controllers, FormRequests, Resources, rotas
├── Policies/
└── <Module>ServiceProvider.php
database/migrations/  (migrations globais, prefixadas pelo módulo no nome)
resources/js/pages/<module>/   páginas Inertia
tests/Feature/<Module>/ · tests/Unit/<Module>/
```

Excepção pragmática: `App\Models\User` mantém-se em `app/Models` (âncora do Fortify/Laravel); pertence conceptualmente ao módulo Identity.

Módulos implementados: `Organization`, `Identity`, `Audit`, `Shared` (Fase 0); `Fleet` (Fase 1); `Customers` (Fase 2); `Pricing` (Fase 3); `Reservations` (Fase 4); `Rentals` (Fase 5).

Regras:

- Controllers finos: validar (FormRequest) → autorizar (Policy) → chamar Action → devolver Resource/Inertia.
- Actions são a API pública do módulo. Outros módulos chamam Actions ou reagem a Events.
- Não criar Repository/Interface se Eloquent directo for suficiente; abstrair apenas integrações externas (AGT, pagamentos, SMS).

## Módulos (bounded contexts)

| Módulo         | Responsabilidade                                                            |
| -------------- | --------------------------------------------------------------------------- |
| `Identity`     | Utilizadores, autenticação, MFA, papéis e permissões                        |
| `Organization` | Delegações, colaboradores, horários                                         |
| `Fleet`        | Viaturas, categorias, estados, transferências entre delegações              |
| `Compliance`   | Seguros, inspecções, licenças, documentos, alertas de expiração             |
| `Maintenance`  | Planos preventivos, ordens de trabalho, oficinas                            |
| `Customers`    | Particulares, empresas, condutores, documentos (BI, passaporte, carta, NIF) |
| `Pricing`      | Tarifários por categoria/época, extras, franquias, acordos corporativos     |
| `Reservations` | Disponibilidade, reservas, confirmações, cancelamentos                      |
| `Rentals`      | Contratos, check-out/check-in, km, combustível, danos, longa duração        |
| `Payments`     | Pagamentos, cauções, pré-autorizações, reembolsos                           |
| `Billing`      | Facturação electrónica AGT, séries, notas de crédito, SAF-T (AO)            |
| `Suppliers`    | Fornecedores, oficinas, seguradoras, compras                                |
| `Reporting`    | KPIs, relatórios, dashboards, exportações                                   |
| `PublicPortal` | Pesquisa, reserva e área de cliente públicas                                |
| `Shared`       | Auditoria, notificações, dinheiro, utilitários transversais                 |

## Estratégias transversais

| Tema            | Estratégia                                                             | Referência      |
| --------------- | ---------------------------------------------------------------------- | --------------- |
| Multi-delegação | `branch_id` + global scope + Policies                                  | ADR 004         |
| Auth / RBAC     | Fortify + MFA TOTP, spatie/permission (sem teams; um papel/utilizador) | ADR 005         |
| Dinheiro        | Inteiros (cêntimos) + moeda, `brick/money`                             | ADR 006         |
| Facturação      | Módulo próprio, activação só após certificação AGT                     | ADR 007         |
| Filas           | Redis + Horizon: PDFs, notificações, AGT, relatórios                   | —               |
| Cache           | Redis: tarifários, permissões, catálogos; invalidação por Event        | —               |
| Ficheiros       | Object storage S3-compatível self-hosted (a decidir), URLs assinadas   | ADR 008         |
| Importação      | Excel/CSV, mecanismo comum em `Shared`, tudo-ou-nada, em fila          | ADR 009         |
| Auditoria       | `spatie/laravel-activitylog` + log de eventos de segurança             | —               |
| Concorrência    | Reservas/disponibilidade em transacção com `SELECT … FOR UPDATE`       | —               |
| Testes          | Pest (unit/feature), Vitest, Playwright (fluxos críticos)              | `docs/testing/` |
| Deploy          | Docker Compose em servidores próprios, CI no GitHub Actions            | ADR 008         |
