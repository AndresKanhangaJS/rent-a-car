# ADR 004 — Isolamento multi-delegação

- **Estado:** Aceite · 2026-12-14

## Problema

**Empresa única** (um NIF) com vários polos/delegações — decisão do product owner, 2026-12-14. Não existe multi-empresa nem `company_id`.

20+ delegações com gestão centralizada (sede) e descentralizada. Colaboradores de uma delegação não devem aceder a dados de outras, salvo permissão.

## Alternativas

1. Base de dados por delegação — isolamento forte; relatórios globais e transferências de frota tornam-se complexos.
2. Schema único com `branch_id` + scoping na aplicação.

## Decisão

Opção 2.

- Tabelas operacionais têm `branch_id` (FK, indexado).
- Trait `BelongsToBranch` aplica global scope com as delegações acessíveis ao utilizador.
- Papéis com âmbito por delegação (spatie/permission teams, ADR 005); perfis de sede com âmbito global explícito.
- Policies verificam sempre a delegação, além do global scope (defesa em profundidade).
- Recursos partilhados (clientes, viaturas em transferência) têm regras definidas na especificação do módulo.

## Riscos

Esquecer o scope numa query (`withoutGlobalScopes`, raw SQL). Mitigação: testes de feature de isolamento por módulo; revisão pelo `security-reviewer`.
