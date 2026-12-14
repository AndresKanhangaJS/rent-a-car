---
name: done-check
description: Verifica a Definition of Done de uma tarefa no Rent-a-Car — executa lint, análise estática, testes e build, e confronta a implementação com os critérios de aceitação da especificação. Usar antes de declarar qualquer tarefa concluída.
argument-hint: [caminho da especificação]
---

Executar e reportar **resultados reais** (nunca presumir que algo passou):

1. `make lint` — Pint + ESLint
2. `make analyse` — Larastan
3. `make test` — Pest
4. `make test-js` — Vitest (se houve alterações em `resources/js`)
5. `make build` — build frontend (se houve alterações em `resources/js`)

Se algum comando ainda não existir (antes da Fase 0), dizê-lo explicitamente.

Depois, para a especificação indicada (ou a do módulo alterado):

- Confirmar cada critério de aceitação (secção 12) → coberto por teste? qual?
- Permissões (secção 9) → Policies implementadas e testadas, incluindo isolamento por delegação?
- Migrations novas → sugerir `database-reviewer` se houver alterações de schema relevantes.
- Auth, permissões, dados pessoais, pagamentos, billing ou API → sugerir `security-reviewer`.
- Documentação (spec, ADR, docs/api) actualizada se o comportamento mudou?

Resposta:

```
| Verificação | Resultado |
|---|---|
| lint | ✅/❌ (detalhe) |
...
CAs: n/n cobertos — em falta: ...
Veredicto: CONCLUÍDO | PENDENTE (motivos)
```
