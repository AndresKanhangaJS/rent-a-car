# Enterprise Rent-a-Car Management System

Sistema empresarial de gestão de Rent-a-Car para Angola: +1.000 viaturas, +20 delegações, clientes particulares e empresariais, curta e longa duração.

Comunicação com o utilizador: **português**, terminologia técnica (termos em inglês quando necessário). Código, nomes de classes, tabelas e commits: **inglês**.

## Stack

- **Backend:** PHP 8.4 · Laravel 13 · MySQL 8.4 · Redis (cache, filas, sessões) · Horizon · spatie/laravel-activitylog
- **Frontend:** Inertia 3 · React 19 · TypeScript · Tailwind 4 · Radix/shadcn em `resources/js/components/ui` · Wayfinder (rotas tipadas, geradas — não editar `resources/js/{routes,actions,wayfinder}`) · Vite+ (`vp`: dev, build, check, test)
- **Auth:** Fortify (sessão, MFA TOTP, passkeys; **sem registo público**) · Sanctum (API `/api/v1`, quando necessária) · spatie/laravel-permission (teams = `branch_id`)
- **Infra:** Docker Compose (nginx, php-fpm + node, vite, mysql, redis, mailpit) · servidores on-premise em Angola
- **Qualidade:** Pest 4 (+ arch tests) · Larastan nível 7 · Pint · Vite+ check/test (Vitest) · GitHub Actions
- Base: `laravel/react-starter-kit` @ `528c23b`

Nada (PHP, Composer, MySQL) está instalado no host: **tudo corre em Docker** (o contentor `app` tem PHP + Node). Testes correm em MySQL (`rentacar_testing`), não SQLite.

## Comandos

```
make up / make down        # ambiente (app http://localhost:8080, mailpit :8025)
make workers               # Horizon + scheduler
make sh                    # shell no contentor app
make test                  # Pest (paralelo)
make test-js               # Vite+ test (Vitest)
make lint / make lint-fix  # Pint + vp check (format, lint, tipos)
make analyse               # Larastan
make ci                    # tudo o que o CI corre
```

Sem `make`: `docker compose exec app <comando>` (ver `Makefile`).

## Dados de desenvolvimento e bootstrap

- `make fresh` recria a BD com dados de demonstração (password `password`): `admin@`, `direccao@`, `auditor@`, `gestor@`, `balcao@`, `frota@`, `central@`, `financeiro@rentacar.test`. Papéis com MFA obrigatório (admin, direcção, financeiro, gestor) são encaminhados no 1.º login para configurar o TOTP, excepto com `MFA_ENFORCED=false` no `.env` local (só desenvolvimento; testes e produção usam `true`). A prova de email (RN-12) está suspensa (`MFA_ENROLMENT_EMAIL_PROOF=false`). Emails e importações saem pela fila → `make workers` + Mailpit (:8025). O seed inclui frota de demonstração (3 delegações, 36 viaturas), preços, algumas reservas e contratos em todos os estados (aberto, em curso, atrasado, devolvido por avaliar, fechado), com valores de combustível e de referência fictícios; as cauções dos contratos entregues aparecem em Pagamentos e os contratos fechados saem facturados em homologação (emitente e séries fictícios, chave de assinatura local gerada pelo seed).
- Produção: `php artisan db:seed --class=RolesAndPermissionsSeeder --force` em cada deploy; primeiro administrador com `php artisan identity:create-admin`.

## Arquitectura (resumo — detalhes em docs/architecture/overview.md)

- Monólito modular: `app/Modules/<Module>/{Domain,Application,Infrastructure,Http}`.
- Lógica de negócio em **Actions** (`Application/Actions`), nunca em Controllers ou Models.
- Módulos comunicam por Actions públicas e Events; **não** importar Models internos de outro módulo.
- Todo o dado operacional tem `branch_id` e usa o trait `BelongsToBranch` (global scope); Policies verificam também a delegação (`BranchAccess`).
- Permissões/papéis: catálogo em `app/Modules/Identity/Domain/Enums/{Permission,Role}.php` → sincronizar com `RolesAndPermissionsSeeder`. Rotas da aplicação levam `['auth', 'verified', 'mfa']`.
- Listagens: `App\Modules\Shared\Http\ListQuery` (whitelist de ordenação, pesquisa, paginação) + componentes `resources/js/components/data-table/*`. Resources sem invólucro `data` (`JsonResource::withoutWrapping()`); colecções paginadas mantêm `data/links/meta`.
- Importação (ADR 009): implementar `App\Modules\Shared\Import\Importer` com as mesmas regras do formulário e registar no `ImportRegistry` do ServiceProvider do módulo.
- Auditoria: modelos com `LogsActivity`; acções sensíveis com `activity('administration')`; registos imutáveis (`AuditEntry`).
- Dinheiro: inteiros em cêntimos + `currency` (AOA por defeito). Nunca `float`.
- Datas: UTC na BD, `Africa/Luanda` na apresentação.

## Regras obrigatórias

- Especificação primeiro: `docs/specifications/<module>/` é a fonte de verdade. Usar `/spec`.
- Não inventar regras de negócio — perguntar quando bloqueante.
- Validação sempre em FormRequest; autorização sempre em Policy/Gate.
- Paginação obrigatória em listagens; evitar N+1 (`Model::shouldBeStrict()` activo fora de produção).
- Sem segredos no código ou logs. Sem dados reais de clientes em testes (factories apenas).
- Não modificar migrations já integradas em `main`; criar nova migration.
- Facturação: documentos emitidos são imutáveis. Ler a Skill `agt-invoicing` antes de tocar no módulo Billing.
- Nunca afirmar que testes passaram sem os executar.

## Definition of Done

Correr `/done-check`. Requisito + critérios de aceitação cumpridos, permissões verificadas, testes executados e a passar, documentação actualizada.

## Agentes e Skills

- Agentes: `security-reviewer`, `database-reviewer`, `test-engineer` (`.claude/agents/`). Usar só quando a tarefa o justifica.
- Skills: `/spec`, `/new-module`, `/done-check`, `agt-invoicing` (`.claude/skills/`).

## Documentação

- `docs/architecture/overview.md` — arquitectura e domínios
- `docs/architecture/decisions/` — ADRs
- `docs/specifications/_template.md` — template de especificação
- `docs/README.md` — índice
