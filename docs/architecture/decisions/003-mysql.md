# ADR 003 — MySQL 8.4

- **Estado:** Aceite · 2026-12-14 (decisão do product owner)

## Problema

Escolher o SGBD relacional.

## Alternativas

PostgreSQL (tipos ricos, exclusion constraints para intervalos de datas) vs MySQL (familiaridade da equipa, ecossistema amplo, fácil operação on-premise).

## Decisão

MySQL 8.4 LTS, InnoDB, `utf8mb4_unicode_ci`, `sql_mode` estrito.

## Consequências técnicas

- Sem exclusion constraints: a prevenção de sobreposição de reservas é feita na aplicação, dentro de transacção com `SELECT … FOR UPDATE` sobre a viatura/categoria, e coberta por testes de concorrência.
- Chaves estrangeiras obrigatórias; índices compostos começando por `branch_id` nas tabelas operacionais.
- JSON apenas para dados sem necessidade de pesquisa/integridade.

## Riscos

Contenção de locks em picos de reservas — monitorizar e, se necessário, granularidade por categoria/dia.
