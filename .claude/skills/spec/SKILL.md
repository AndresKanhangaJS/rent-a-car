---
name: spec
description: Cria ou actualiza a especificação de um módulo/funcionalidade do Rent-a-Car em docs/specifications/<module>/ usando o template de 13 secções. Usar antes de implementar qualquer funcionalidade de negócio.
argument-hint: <module> <funcionalidade>
---

Objectivo: produzir a especificação que será a fonte de verdade da implementação de `$ARGUMENTS`.

1. Ler `docs/specifications/_template.md`, `docs/architecture/overview.md` e especificações existentes do mesmo módulo (se houver). Não ler outros módulos salvo dependência directa.
2. Criar/actualizar `docs/specifications/<module>/<funcionalidade>.md` (kebab-case) seguindo **todas** as 13 secções do template.
3. **Não inventar regras de negócio.** Cada regra em "Regras de negócio" indica a fonte. O que não for conhecido vai para "Dúvidas em aberto"; marca com ⛔ as que bloqueiam a implementação.
4. Modelo de dados: respeitar ADR 003 (MySQL), 004 (`branch_id`), 006 (dinheiro em cêntimos).
5. Permissões no formato `<module>.<recurso>.<acção>` com âmbito (delegação/global).
6. Critérios de aceitação no formato Dado/Quando/Então, verificáveis por teste.
7. No fim, apresentar ao utilizador apenas: resumo (≤10 linhas) + lista de dúvidas em aberto. Estado da spec = "Rascunho" até aprovação explícita.
