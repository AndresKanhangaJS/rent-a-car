# Frota — Viaturas, Categorias, Estados, Transferências e Importação

- **Estado:** Aprovada
- **Versão / data:** 1.1 · 2026-12-15 (aprovada pelo product owner; 1.1: modelo de dados ajustado após revisões de segurança e BD)
- **Módulos:** `Fleet` (novo); depende de `Organization` (delegações), `Identity` (permissões), `Audit`, `Shared` (importação)
- **Dúvidas em aberto:**
    - ✅ D1 — Categorias registadas pelo utilizador (sem lista fixa), com código próprio e código ACRISS opcional. Reserva por categoria **ou** por modelo concreto (a tratar no módulo `Reservations`) — product owner, 2026-12-15.
    - ✅ D2 — Estados propostos aceites, incluindo "Em preparação/limpeza" e "Sinistrada", e possibilidade de registar outros estados — product owner, 2026-12-15. Interpretação técnica: secção 6.
    - ✅ D3 — Campos obrigatórios: matrícula, VIN, marca/modelo, ano, cor, combustível, caixa, lugares, km. Outros campos serão indicados mais tarde — product owner, 2026-12-15.
    - ✅ D4 — Aceitar matrículas estrangeiras — product owner, 2026-12-15.
    - ✅ D5 — Transferências pedidas e aprovadas pela sede — product owner, 2026-12-15.
    - ✅ D6 — Viaturas geridas pela sede e pelo Técnico de Frota (na sua delegação) — product owner, 2026-12-15.
    - ✅ D7 — Marcas e modelos em lista controlada — product owner, 2026-12-15.
    - ✅ D8 — Abate simples (estado + data + motivo); venda fica para quando for necessária — product owner, 2026-12-15.
    - ✅ D9 — Propriedade: própria / leasing (+ entidade), sem gestão de contratos de leasing — product owner, 2026-12-15.
    - ✅ D10 — Importação (Excel/CSV) disponível **em todos os domínios** — product owner, 2026-12-15. Nesta fase: viaturas, categorias e marcas/modelos; mecanismo reutilizável (secção 6).
    - D11 — Formato da matrícula angolana: não definido → validação genérica (secção 10). Se houver formato oficial a impor, indicar mais tarde. (não bloqueante)
    - D12 — Na expedição/recepção regista-se km e combustível; motorista como texto opcional. (proposta técnica, não bloqueante)
    - D13 — Fotos e documentos da viatura dependem do armazenamento de ficheiros (ADR 008, por decidir) → fora de âmbito.

## 1. Objectivo

Ter o registo único e fiável da frota (+1.000 viaturas em +20 delegações): que viaturas existem, de que categoria são, onde estão, em que estado se encontram e o histórico das suas mudanças de estado, quilometragem e delegação. Permitir carregar a frota existente por importação de ficheiro. É a base para Reservas, Contratos, Manutenção e Compliance.

## 2. Contexto de negócio

- Uma empresa, várias delegações (spec Administração, ADR 004). Cada viatura pertence, num dado momento, a **uma** delegação (`branch_id`).
- As viaturas circulam entre delegações por **transferências decididas pela sede** (D5).
- A frota é gerida pela sede e pelos Técnicos de Frota, cada um na sua delegação (D6).
- A disponibilidade por período (reservas) pertence a `Reservations`; aqui trata-se do **estado operacional** da viatura.
- Fora de âmbito: tarifas (Pricing), seguros/inspecções/documentos (Compliance), planos de manutenção (Maintenance), contratos e danos (Rentals), fotos/ficheiros (ADR 008), venda de viaturas (D8).

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                |
| ----- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Gerir **categorias**: código próprio, nome, código ACRISS opcional, descrição; activar/desactivar (sem eliminação)                                       |
| RF-02 | Gerir catálogo controlado de **marcas e modelos**; activar/desactivar                                                                                    |
| RF-03 | Gerir **estados configuráveis** de indisponibilidade (além dos estados de sistema) — secção 6                                                            |
| RF-04 | Listar viaturas com pesquisa (matrícula, VIN, marca/modelo), filtros (delegação, categoria, estado, combustível), ordenação e paginação                  |
| RF-05 | Registar e editar viatura (secção 7); matrícula e VIN únicos                                                                                             |
| RF-06 | Ficha da viatura: dados, estado, delegação, históricos de estado, km e transferências                                                                    |
| RF-07 | Alterar estado segundo as transições permitidas, com motivo quando exigido; histórico imutável                                                           |
| RF-08 | Registar quilometragem manualmente (nunca inferior à anterior), com histórico                                                                            |
| RF-09 | Sede pede transferência (viatura, destino, data prevista, observações); pode cancelar antes da expedição                                                 |
| RF-10 | Delegação de origem expede (km, combustível, motorista opcional); delegação de destino recebe (km, combustível)                                          |
| RF-11 | Listar transferências: pedidas, em trânsito, concluídas, canceladas — filtradas por delegação                                                            |
| RF-12 | **Importar** viaturas, categorias e marcas/modelos a partir de `.xlsx` ou `.csv`, com modelo para download, pré-validação e relatório de erros por linha |
| RF-13 | Resumo da frota por delegação e estado (contagens) no dashboard                                                                                          |

## 4. Requisitos não funcionais

- Volume: +1.000 viaturas, +20 delegações; históricos crescem continuamente → índices `(vehicle_id, created_at)`.
- Listagens paginadas no servidor (25 por defeito, máx. 100); sem N+1.
- Isolamento por delegação (ADR 004): utilizadores locais só vêem viaturas das suas delegações; transferências visíveis à origem **e** ao destino.
- Concorrência: mudanças de estado e transferências em transacção com `SELECT … FOR UPDATE` na viatura.
- Importação: processada em fila (Horizon), ficheiro até 5 MB / 5.000 linhas, tudo-ou-nada por ficheiro (uma linha inválida → nada é importado, relatório completo de erros). Proteção contra fórmulas CSV injection na exportação de erros.
- Auditoria: viaturas, categorias, catálogo e estados configuráveis (`LogsActivity`); mudanças de estado, transferências e importações (eventos `fleet`).
- Datas em UTC na BD, `Africa/Luanda` na apresentação.

## 5. Regras de negócio

| ID    | Regra                                                                                                                                               | Fonte (quem confirmou)                                              |
| ----- | --------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| RN-01 | Cada viatura pertence a exactamente uma delegação em cada momento                                                                                   | ADR 004 / contexto do projecto                                      |
| RN-02 | Matrícula (+ país) e VIN são únicos em toda a empresa                                                                                               | D3/D4 — product owner, 2026-12-15                                   |
| RN-03 | Viaturas não são eliminadas; saem da frota pelo estado "Abatida" com data e motivo                                                                  | D8 — product owner, 2026-12-15                                      |
| RN-04 | Só são permitidas as transições da secção 6                                                                                                         | D2 — product owner, 2026-12-15 (interpretação técnica)              |
| RN-05 | A quilometragem nunca diminui                                                                                                                       | Proposta técnica — aceite com a spec                                |
| RN-06 | Uma viatura só pode ter **uma** transferência activa (pedida ou em trânsito)                                                                        | Proposta técnica — aceite com a spec                                |
| RN-07 | Transferências são pedidas pela sede; só viaturas "Disponível"; ao expedir → "Em transferência"; ao receber → muda de delegação e fica "Disponível" | D5 — product owner, 2026-12-15                                      |
| RN-08 | "Alugada" e "Em transferência" não se alteram manualmente (geridos pelos fluxos de Contratos e Transferências)                                      | Proposta técnica                                                    |
| RN-09 | Categorias, marcas, modelos e estados configuráveis não se eliminam se estiverem em uso — só se desactivam; inactivos não aceitam novas viaturas    | Proposta técnica                                                    |
| RN-10 | Históricos de estado, km e transferências são imutáveis                                                                                             | Spec Administração D6 (auditoria)                                   |
| RN-11 | O Técnico de Frota só regista/edita viaturas das suas delegações; a sede em todas                                                                   | D6 — product owner, 2026-12-15                                      |
| RN-12 | Importação é tudo-ou-nada por ficheiro e aplica exactamente as mesmas validações do registo manual                                                  | D10 — product owner, 2026-12-15 (proposta técnica de comportamento) |

## 6. Fluxos operacionais

**Estados da viatura (D2)**

Dois tipos:

- **Estados de sistema** (fixos, com comportamento próprio): `Disponível`, `Alugada`, `Em transferência`, `Abatida`.
- **Estados de indisponibilidade** (configuráveis pela sede — RF-03). Pré-carregados: `Em manutenção`, `Em preparação/limpeza`, `Imobilizada`, `Sinistrada`. Cada um tem nome, cor e "motivo obrigatório" (sim/não). Podem ser criados outros.

Transições:

```
 [Disponível] ◄──────► [estado de indisponibilidade X] ◄──► [estado de indisponibilidade Y]
      │   ▲                          │
      │   └──── check-in ──── [Alugada]        (gerido por Rentals — fase futura)
      │   └──── recepção ──── [Em transferência] ◄── expedição ── [Disponível]
      └──────────┬───────────────────┘
                 ▼
            [Abatida]  (final; data + motivo; a partir de Disponível ou de indisponibilidade)
```

- Manual (sede / Técnico de Frota / Gestor): Disponível ↔ indisponibilidade, indisponibilidade ↔ indisponibilidade, Disponível/indisponibilidade → Abatida.
- Automático: Alugada (Rentals), Em transferência (este módulo).

**Transferência (D5, D12)**

1. **Sede** pede: viatura (tem de estar "Disponível"), delegação destino, data prevista, observações → `requested`.
2. **Origem** expede: data/hora, km, combustível, motorista (opcional) → `in_transit`; viatura "Em transferência".
3. **Destino** recebe: data/hora, km (≥ saída), combustível → `completed`; viatura muda de delegação e fica "Disponível"; km registado.
4. **Sede** pode cancelar enquanto `requested`.

**Importação (D10, RN-12)** — mecanismo reutilizável em `Shared` para todos os domínios:

1. Utilizador descarrega o modelo (`.xlsx`) com cabeçalhos e instruções.
2. Carrega o ficheiro preenchido (`.xlsx`/`.csv`) → job em fila valida todas as linhas (mesmas regras da secção 10; marcas/modelos/categorias por nome ou código).
3. Se houver erros: nada é importado; relatório por linha (linha, coluna, mensagem) visível no ecrã e descarregável.
4. Se válido: importação em transacção; resumo (N criadas); evento auditado com autor, ficheiro e contagem.
5. Histórico de importações (estado: em validação, falhada, concluída).

## 7. Modelo de dados

| Tabela                      | Colunas principais                                                                                                                                                                                                                                                                                                                                 | Índices                                                                                                                                                                                                                  | Relações                                              |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------- |
| `vehicle_categories`        | id, code (único), name, acriss_code (nullable), description, is_active, datetimes                                                                                                                                                                                                                                                                  | unique(code), (is_active, name)                                                                                                                                                                                          | 1:N vehicles                                          |
| `vehicle_makes`             | id, name (único), is_active, datetimes                                                                                                                                                                                                                                                                                                             | unique(name)                                                                                                                                                                                                             | 1:N vehicle_models                                    |
| `vehicle_models`            | id, make_id, name, is_active, datetimes                                                                                                                                                                                                                                                                                                            | unique(make_id, name)                                                                                                                                                                                                    | N:1 vehicle_makes                                     |
| `vehicle_statuses`          | id, code (único), name, kind (system/unavailable), colour, requires_reason, is_active, sort_order, datetimes                                                                                                                                                                                                                                       | unique(code)                                                                                                                                                                                                             | 1:N vehicles                                          |
| `vehicles`                  | id, **branch_id**, category_id, model_id, status_id, plate, plate_country (ISO 3166-1 alfa-2, default `AO`), plate_normalized, vin, year, colour, fuel_type (enum), transmission (enum), seats, odometer_km (unsigned int), ownership (enum), lessor (nullable), retired_on, notes, datetimes (motivo do abate em `vehicle_status_changes.reason`) | unique(plate_country, plate_normalized), unique(vin), (branch_id, status_id), (category_id, status_id), (model_id)                                                                                                       | N:1 branches (restrict), categories, models, statuses |
| `vehicle_status_changes`    | id, vehicle_id, branch_id (delegação no momento), from_status_id, to_status_id, reason, changed_by, created_at                                                                                                                                                                                                                                     | (vehicle_id, created_at), (branch_id, created_at)                                                                                                                                                                        | N:1 vehicles, branches, statuses, users               |
| `vehicle_odometer_readings` | id, vehicle_id, branch_id (delegação no momento), km, source (manual/transfer/import/rental), recorded_by, created_at                                                                                                                                                                                                                              | (vehicle_id, created_at), (branch_id, created_at)                                                                                                                                                                        | N:1 vehicles, branches, users                         |
| `vehicle_transfers`         | id, vehicle_id, from_branch_id, to_branch_id, status, requested_by/at, expected_on, dispatched_by/at, dispatch_km, dispatch_fuel, driver_name, received_by/at, receive_km, receive_fuel, cancelled_by/at, notes, datetimes                                                                                                                         | (vehicle_id, status), (from_branch_id, requested_at), (to_branch_id, requested_at), (status, requested_at); unique(active_vehicle_id) — coluna gerada, RN-06 na BD; CHECK origem ≠ destino, estado e combustível válidos | N:1 vehicles, branches ×2, users                      |
| `imports` (Shared)          | id, type (ex.: `fleet.vehicles`), status, original_name, path, rows_total, rows_imported, errors (json), user_id, finished_at, datetimes                                                                                                                                                                                                           | (type, created_at), (user_id, created_at)                                                                                                                                                                                | N:1 users                                             |

- Estados de sistema identificados por `code` fixo (`available`, `rented`, `in_transfer`, `retired`); a aplicação nunca os desactiva nem renomeia o código.
- Enums PHP em `Fleet/Domain/Enums`: `FuelType` (gasolina, gasóleo, híbrido, eléctrico, GPL), `Transmission` (manual, automática), `Ownership` (própria, leasing), `TransferStatus`, `FuelLevel` (0, ¼, ½, ¾, cheio).
- `vehicles` usa `BelongsToBranch`. `vehicle_transfers`: scope próprio (origem **ou** destino acessível).
- Ficheiros de importação: guardados em disco local privado (`storage/app/private/imports`), apagados após 30 dias. Não depende do ADR 008.
- Biblioteca de leitura `.xlsx`/`.csv`: `openspout/openspout` (streaming, baixo consumo de memória) — nova dependência, a registar em ADR 009.

## 8. Endpoints / páginas

| Método       | Rota                                        | Descrição                                     | Permissão                                                                    |
| ------------ | ------------------------------------------- | --------------------------------------------- | ---------------------------------------------------------------------------- |
| GET          | `/fleet/vehicles`                           | Listagem com filtros                          | `fleet.vehicles.view`                                                        |
| GET/POST     | `/fleet/vehicles/create`, `/fleet/vehicles` | Registar viatura                              | `fleet.vehicles.create`                                                      |
| GET          | `/fleet/vehicles/{vehicle}`                 | Ficha                                         | `fleet.vehicles.view`                                                        |
| GET/PUT      | `/fleet/vehicles/{vehicle}/edit`            | Editar                                        | `fleet.vehicles.update`                                                      |
| PATCH        | `/fleet/vehicles/{vehicle}/status`          | Mudar estado                                  | `fleet.vehicles.change-status`                                               |
| POST         | `/fleet/vehicles/{vehicle}/odometer`        | Registar km                                   | `fleet.vehicles.update`                                                      |
| GET          | `/fleet/transfers`                          | Listagem                                      | `fleet.transfers.view`                                                       |
| POST         | `/fleet/transfers`                          | Pedir                                         | `fleet.transfers.request`                                                    |
| PATCH        | `/fleet/transfers/{transfer}/dispatch`      | Expedir                                       | `fleet.transfers.dispatch`                                                   |
| PATCH        | `/fleet/transfers/{transfer}/receive`       | Receber                                       | `fleet.transfers.receive`                                                    |
| PATCH        | `/fleet/transfers/{transfer}/cancel`        | Cancelar (só `requested`)                     | `fleet.transfers.request`                                                    |
| GET/POST/PUT | `/fleet/categories…`                        | Categorias                                    | `fleet.categories.manage`                                                    |
| GET/POST/PUT | `/fleet/makes…`                             | Marcas e modelos                              | `fleet.catalog.manage`                                                       |
| GET/POST/PUT | `/fleet/statuses…`                          | Estados configuráveis                         | `fleet.statuses.manage`                                                      |
| GET          | `/imports`, `/imports/{import}`             | Histórico e relatório de importações próprias | permissão de importação do tipo                                              |
| GET          | `/imports/templates/{type}`                 | Modelo `.xlsx`                                | permissão de importação do tipo                                              |
| POST         | `/imports`                                  | Carregar ficheiro (`type`)                    | `fleet.vehicles.import` / `fleet.catalog.manage` / `fleet.categories.manage` |

Todas com `['auth', 'verified', 'mfa']`; Policies verificam também a delegação (`BranchAccess`).

## 9. Permissões

| Permissão                      | Papéis                                                                         | Âmbito                                                |
| ------------------------------ | ------------------------------------------------------------------------------ | ----------------------------------------------------- |
| `fleet.vehicles.view`          | Administrador, Direcção, Financeiro, Auditor, Gestor, Balcão, Técnico de Frota | global / delegação                                    |
| `fleet.vehicles.create`        | Administrador, Direcção, Técnico de Frota                                      | global / delegação (D6)                               |
| `fleet.vehicles.update`        | Administrador, Direcção, Técnico de Frota                                      | global / delegação (D6)                               |
| `fleet.vehicles.change-status` | Administrador, Direcção, Gestor de Delegação, Técnico de Frota                 | global / delegação                                    |
| `fleet.vehicles.import`        | Administrador, Direcção, Técnico de Frota                                      | global / delegação (só as suas delegações nas linhas) |
| `fleet.transfers.view`         | Administrador, Direcção, Auditor, Gestor, Técnico de Frota                     | global / origem ou destino                            |
| `fleet.transfers.request`      | Administrador, Direcção                                                        | global (sede — D5)                                    |
| `fleet.transfers.dispatch`     | Administrador, Direcção, Gestor de Delegação, Técnico de Frota                 | global / delegação de origem                          |
| `fleet.transfers.receive`      | Administrador, Direcção, Gestor de Delegação, Técnico de Frota                 | global / delegação de destino                         |
| `fleet.categories.manage`      | Administrador, Direcção                                                        | global                                                |
| `fleet.catalog.manage`         | Administrador, Direcção                                                        | global                                                |
| `fleet.statuses.manage`        | Administrador, Direcção                                                        | global                                                |

"Sede" = papéis globais Administrador de Sistema e Direcção. Financeiro e Auditor: apenas consulta.

## 10. Validações

| Campo                              | Regras                                                                                                                                                  |
| ---------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| plate                              | obrigatória; 2–15 caracteres; letras, dígitos, espaços e hífens; guardada em maiúsculas; `plate_normalized` sem espaços/hífens para unicidade (D4, D11) |
| plate_country                      | ISO 3166-1 alfa-2; default `AO`                                                                                                                         |
| vin                                | obrigatório; 17 caracteres alfanuméricos sem I/O/Q (ISO 3779); único                                                                                    |
| category_id / model_id / status_id | obrigatórios, existentes e activos                                                                                                                      |
| branch_id                          | obrigatório; delegação activa e acessível (na criação/importação; depois muda só por transferência)                                                     |
| year                               | obrigatório; inteiro 1980 … ano actual + 1                                                                                                              |
| colour                             | obrigatória; texto até 40                                                                                                                               |
| fuel_type / transmission           | obrigatórios; valores do enum                                                                                                                           |
| seats                              | obrigatório; inteiro 1–60                                                                                                                               |
| odometer_km                        | obrigatório; inteiro 0–2.000.000; nunca inferior ao último registo (RN-05)                                                                              |
| ownership / lessor                 | enum; `lessor` obrigatório se leasing                                                                                                                   |
| mudança de estado                  | transição permitida (RN-04); motivo obrigatório se o estado destino o exigir e sempre para "Abatida" (máx. 500)                                         |
| transferência                      | destino activo e ≠ origem; km chegada ≥ km saída; combustível do enum                                                                                   |
| ficheiro de importação             | `.xlsx`/`.csv`, ≤ 5 MB, ≤ 5.000 linhas, cabeçalhos do modelo                                                                                            |

## 11. Tratamento de erros

| Situação                                         | Comportamento / mensagem                                                      |
| ------------------------------------------------ | ----------------------------------------------------------------------------- |
| Matrícula/VIN duplicado                          | 422 "Já existe uma viatura com esta matrícula/VIN."                           |
| Transição de estado inválida                     | 422 "Não é possível passar de «X» para «Y»."                                  |
| Viatura com transferência activa                 | 422 "A viatura já tem uma transferência em curso."                            |
| Km inferior ao anterior                          | 422 "A quilometragem não pode ser inferior a N km."                           |
| Importação com erros                             | Nada importado; relatório "Linha N, coluna X: mensagem"                       |
| Ficheiro inválido / demasiado grande             | 422 com mensagem clara                                                        |
| Viatura/transferência de delegação não acessível | 403 (auditado — spec Administração §11)                                       |
| Alteração concorrente                            | Lock na viatura; o segundo pedido revalida e devolve 422 se já não for válido |

## 12. Critérios de aceitação

- [ ] CA-01 — Dado um utilizador com `fleet.vehicles.create`, quando regista uma viatura válida, então aparece na listagem da sua delegação como "Disponível" e fica auditada.
- [ ] CA-02 — Dada uma matrícula (mesmo país) ou VIN existente, quando se regista outra viatura com o mesmo valor, então é rejeitada; a mesma matrícula de outro país é aceite.
- [ ] CA-03 — Dado um Técnico de Frota, quando lista ou edita viaturas, então só acede às das suas delegações (403 fora).
- [ ] CA-04 — Dada uma viatura "Disponível", quando passa a "Sinistrada" e volta, então o histórico mostra as transições com autor, data e motivo.
- [ ] CA-05 — Dada uma transição proibida (ex.: manual para "Alugada"; sair de "Abatida"), quando é pedida, então é rejeitada.
- [ ] CA-06 — Dado um estado configurável novo criado pela sede, quando um técnico o usa, então a viatura fica indisponível com esse estado.
- [ ] CA-07 — Dado um registo de km inferior ao actual, quando é submetido, então é rejeitado.
- [ ] CA-08 — Dada uma transferência pedida pela sede, quando a origem expede e o destino recebe, então a viatura pertence ao destino, fica "Disponível" e o histórico regista os passos e km.
- [ ] CA-09 — Dado um Gestor de Delegação, quando tenta pedir uma transferência, então recebe 403.
- [ ] CA-10 — Dada uma viatura com transferência activa, quando se pede outra, então é rejeitada.
- [ ] CA-11 — Dada uma transferência em trânsito, o destino vê-a; uma terceira delegação não.
- [ ] CA-12 — Dado um ficheiro de importação com 1 linha inválida em 500, quando é processado, então nada é importado e o relatório indica a linha e o erro.
- [ ] CA-13 — Dado um ficheiro válido de 1.000 viaturas, quando é processado, então todas são criadas, auditadas, e a listagem pagina sem N+1.

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                                    | Resultado esperado                       |
| ---- | ------- | -------------------------------------------------------------------------- | ---------------------------------------- |
| T-01 | feature | Criar viatura válida / duplicada / categoria ou modelo inactivo            | 302 + auditoria / 422 / 422              |
| T-02 | feature | Cada endpoint sem permissão                                                | 403                                      |
| T-03 | feature | Isolamento por delegação (listagem, ficha, edição, importação)             | Só dados acessíveis; 403 / erro de linha |
| T-04 | unit    | Máquina de estados: todas as transições permitidas e proibidas             | Conforme secção 6                        |
| T-05 | feature | Estado configurável com/sem motivo obrigatório                             | Histórico / 422                          |
| T-06 | feature | Km inferior / superior                                                     | 422 / registo                            |
| T-07 | feature | Fluxo completo de transferência                                            | Delegação, estado e km actualizados      |
| T-08 | feature | Pedido por gestor; segunda transferência activa; cancelar em trânsito      | 403 / 422 / 422                          |
| T-09 | feature | Visibilidade de transferências (origem, destino, terceira)                 | Visível / visível / oculta               |
| T-10 | feature | Concorrência: duas mudanças de estado simultâneas                          | Uma vence, a outra revalida              |
| T-11 | feature | Importação: ficheiro válido, com erros, demasiado grande, delegação alheia | Criadas / nada / 422 / erro de linha     |
| T-12 | feature | Matrícula nacional e estrangeira; VIN inválido                             | Aceita / aceita / 422                    |
| T-13 | feature | Listagem com 1.000 viaturas, filtros e ordenação                           | Paginação; sem lazy loading              |
