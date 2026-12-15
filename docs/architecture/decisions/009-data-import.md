# ADR 009 — Importação de dados (Excel/CSV)

- **Estado:** Aceite · 2026-12-15

## Contexto

O product owner pediu possibilidade de importação em todos os domínios (spec Frota, D10). A entrada em produção exige carregar +1.000 viaturas e respectivos catálogos; módulos futuros (clientes, tarifários…) terão a mesma necessidade.

## Decisão

- Mecanismo comum no módulo `Shared` (`imports` + job em fila + relatório de erros). Cada módulo regista um **importador** (`Shared\Import\Importer`) com: tipo, permissão, colunas, validação por linha e persistência.
- Formatos: `.xlsx` e `.csv` (UTF-8, separador `;` ou `,`). Leitura em streaming com **`openspout/openspout`** (sem carregar o ficheiro inteiro em memória). Modelo `.xlsx` gerado pela aplicação.
- **Tudo-ou-nada por ficheiro**: todas as linhas são validadas com as mesmas regras do registo manual; havendo um erro, nada é gravado e é devolvido o relatório (linha, coluna, mensagem). Sem erros, grava numa transacção.
- Limites: 5 MB, 5.000 linhas por ficheiro. Ficheiros em disco local privado, eliminados após 30 dias (scheduler). Não depende do ADR 008.
- Protecções: `.xlsx` até 50 MB descomprimido e 500 entradas zip; no máximo 2×5.000 linhas físicas (incluindo vazias); células até 2.000 caracteres.
- Fila própria `imports` (ligação `redis-imports`, `retry_after` 660 s; supervisor Horizon `supervisor-imports`, timeout 600 s), para não atrasar emails/MFA. Transição `pending→processing` atómica; `failed()` marca a importação como falhada.
- Validação por linha sem queries à BD (catálogos e duplicados pré-carregados); gravação em blocos de 500 numa transacção curta. Medido: 5.000 viaturas em ~6 s.
- Auditoria: `import-uploaded`, `import-completed`, `import-failed`.
- Autorização: permissão de importação do tipo + isolamento por delegação aplicado linha a linha (uma linha de delegação não acessível é erro).
- Auditoria: evento `import` com tipo, autor, nome do ficheiro e contagens.

## Consequências

- Nova dependência `openspout/openspout` (MIT, sem extensões nativas além de `zip`/`xml`).
- Importações grandes correm no Horizon; a página mostra o estado até concluir.
- Actualização de registos existentes por importação (upsert) fica fora desta decisão — só criação.
