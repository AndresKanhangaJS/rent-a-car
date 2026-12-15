# Preços — Tarifários, Épocas, Quilometragem, Extras, Caução, Impostos e Acordos Corporativos

- **Estado:** Aprovada
- **Versão / data:** 1.2, 2026-12-15 (1.0 aprovada pelo product owner; 1.1 e 1.2 registam as decisões de implementação P19 a P25 e a revisão de segurança e de BD)
- **Módulos:** `Pricing` (novo); depende de `Organization` (delegações), `Fleet` (categorias, modelos, viaturas — por ID e Actions públicas), `Customers` (empresas — acordos), `Identity`, `Audit`, `Shared` (importação). Será usado por `Reservations` e `Rentals` (cálculo do preço) e `Billing` (taxa de imposto aplicada).
- **Dúvidas em aberto:**
    - ✅ P1 — **Base do preço:** categoria, modelo **ou** viatura individual (todas as possibilidades) — product owner, 2026-12-15.
    - ✅ P2 — **Unidades:** hora, dia, semana e mês; períodos longos com preço próprio **ou** desconto (todas as possibilidades) — product owner, 2026-12-15.
    - ✅ P3 — **Cada delegação gere os seus preços**; podem ser iguais ou diferentes — product owner, 2026-12-15. Interpretação: tarifários com `branch_id`; função «copiar tarifário para outra delegação» para facilitar preços iguais.
    - ✅ P4 — **Épocas existem e são configuráveis** — product owner, 2026-12-15.
    - ✅ P5 — **Quilometragem configurável** (ilimitada ou limite diário + preço por km a mais) — product owner, 2026-12-15.
    - P6 — **Extras:** o product owner pediu sugestão. Proposta (catálogo configurável por delegação, nenhum fixo no código): motorista, condutor adicional, cadeira de criança/bebé, GPS, redução/isenção de franquia (seguro), entrega e recolha no local, devolução noutra delegação, taxa de aeroporto, lavagem. Cada extra é cobrado **por aluguer, por dia ou por hora**, com tecto máximo opcional. (não bloqueante; aplica-se a proposta)
    - ✅ P7 — **Caução configurável** — product owner, 2026-12-15. Interpretação: valor por item do tarifário (categoria/modelo/viatura), com possível substituição no acordo corporativo.
    - ✅ P8 — **IVA configurável** — product owner, 2026-12-15. Interpretação (ADR 006): taxas com data de vigência geridas pela sede; cada tarifário indica se os preços **incluem ou não** imposto.
    - ✅ P9 — **Preços negociados por empresa** entram nesta fase — product owner, 2026-12-15.
    - ✅ P10 — **Sede e Gestor de Delegação** criam e aprovam preços (o Gestor na sua delegação) — product owner, 2026-12-15. Interpretação: sem circuito de aprovação separado; publicar = activar.
    - ✅ P11 — **Podem existir vários tarifários registados para a mesma viatura, mas só um pode estar activo** — product owner, 2026-12-15. Aplicação: para cada alvo (categoria, modelo ou viatura) e época, só um item activo por delegação num dado momento (activar outro exige desactivar o anterior ou terminar a sua vigência). Entre níveis diferentes mantém-se a ordem proposta e não contestada: (1) acordo corporativo → (2) viatura → (3) modelo → (4) categoria; dentro do nível, época prevalece sobre o preço base; épocas sobrepostas → maior prioridade.
    - ✅ P12 — **Escolha do escalão de duração** (proposta aceite — product owner, 2026-12-15): a duração **total** do aluguer escolhe um único escalão (ex.: 1–2 dias, 3–6 dias, 7–27 dias, 28+ dias), aplicado a todo o período (não progressivo). Nos escalões semana/mês, os dias que sobram cobram-se ao valor diário equivalente (semana ÷ 7, mês ÷ 30).
    - ✅ P13 — **Dia parcial e tolerância** (proposta aceite — product owner, 2026-12-15): o dia conta em blocos de 24 h a partir da hora de levantamento; tolerância configurável por delegação (ex.: 59 min) sem custo; acima da tolerância, horas extra ao preço horário até ao máximo de um dia.
    - ✅ P14 — **Aluguer que atravessa épocas** (proposta aceite — product owner, 2026-12-15): cálculo dia a dia — cada dia usa o preço da época em vigor nesse dia (o escalão continua a ser escolhido pela duração total).
    - ✅ P15 — **Moedas configuráveis: AOA é a moeda padrão; outras podem ser registadas** — product owner, 2026-12-15. Aplicação: tabela de moedas gerida pela sede; cada tarifário/extra/acordo usa uma moeda registada e activa (AOA por defeito). Sem conversão cambial nesta fase: a cotação sai na moeda do tarifário; extras e caução têm de estar na mesma moeda (câmbio, se necessário, em Payments/Billing — ADR 006).
    - P16 — **Descontos manuais no balcão** (com limite por papel) e **códigos promocionais**: fora de âmbito desta fase, a tratar em Reservations. (não bloqueante)
    - P17 — **Isenção de imposto por cliente** (ex.: embaixadas, ONG): fica para Billing (motivos de isenção AGT). (não bloqueante)
    - P18 — **Duração mínima/máxima** de aluguer por tarifário: proposta — campo opcional configurável. (não bloqueante)
    - P19 — **Desconto de acordo e extras**: configurável por acordo (`discount_includes_extras`); por defeito só sobre o aluguer. Com extras de outro código de imposto, o desconto sai numa linha por código. (confirmado pelo product owner)
    - P20 — **Tarifário de um acordo** aplica-se a esse cliente mesmo que esteja inactivo para uso geral (assim não entra em conflito com o tarifário geral, RN-05); conta só a sua vigência. (confirmado pelo product owner)
    - P21 — **Casas decimais de uma moeda** não se alteram depois de criada (os valores gravados estão na unidade mínima dessa moeda).
    - P24 — **Limites técnicos da cotação**: duração até 1100 dias; no simulador, levantamento entre há um ano e daqui a dois anos. Evitam cálculos desproporcionados (revisão de segurança). Os produtos de valores verificam overflow.
    - P25 — **Taxas de imposto**: código, taxa e início não se alteram depois de criada; edita-se só o nome, o fim da vigência e o estado. Para mudar a taxa cria-se uma nova com outra data (ADR 006). **Acordos** têm moeda própria (imutável); o tarifário de um acordo tem de estar nessa moeda e a caução só substitui a do preço na mesma moeda.
    - P22 — **Cache Redis** de tarifários (§4) adiada: medido p95 de 21 ms por cotação (11 consultas) com os dados de demonstração, bem abaixo dos 200 ms. Reavaliar com volume real.
    - P23 — **Importação de preços** inclui a coluna «Delegação (código)», porque o código do tarifário só é único dentro da delegação.

## 1. Objectivo

Permitir que cada delegação configure os seus preços (por categoria, modelo ou viatura; por hora, dia, semana ou mês), épocas, quilometragem, extras, cauções e acordos com empresas, e oferecer um **motor de cotação** único que devolve um preço detalhado e reproduzível para Reservas e Contratos.

## 2. Contexto de negócio

- +20 delegações com mercados diferentes (Luanda, Benguela, Lubango…): preços próprios por delegação (P3).
- Curta duração (horas/dias) e longa duração (semanas/meses) (contexto do projecto, P2).
- Procura sazonal e feriados (P4).
- Empresas com condições negociadas (P9).
- O preço calculado é **fotografado** na reserva/contrato: alterar um tarifário não altera reservas já feitas.
- Imposto parametrizado e com data de vigência (ADR 006); regras de arredondamento fiscais a confirmar em Billing (ADR 007).

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                                                   |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Gerir tarifários por delegação: nome, código, moeda, preços com/sem imposto, taxa de imposto, vigência (de/até), activo.                                                                    |
| RF-02 | Em cada tarifário, definir itens de preço por alvo — categoria, modelo ou viatura (P1) — com escalões de duração e unidade (hora/dia/semana/mês).                                           |
| RF-03 | Em cada item: quilometragem (ilimitada ou km/dia incluídos + preço por km extra) (P5) e caução (P7).                                                                                        |
| RF-04 | Gerir épocas por delegação: nome, datas, repetição anual, prioridade, e ajuste em percentagem **ou** preços próprios (itens com época) (P4).                                                |
| RF-05 | Gerir catálogo de extras por delegação: unidade de cobrança (aluguer/dia/hora), valor, tecto opcional, quantidade máxima, imposto (P6).                                                     |
| RF-06 | Gerir taxas de imposto (sede): código, nome, taxa, vigência (P8).                                                                                                                           |
| RF-07 | Gerir acordos corporativos por cliente empresa: vigência, desconto % **ou** tarifário próprio, caução e quilometragem substitutas (P9).                                                     |
| RF-08 | Copiar um tarifário (com itens) para outra delegação ou como nova versão (P3).                                                                                                              |
| RF-09 | Configuração de preços por delegação: tolerância de atraso (P13).                                                                                                                           |
| RF-10 | **Cotação** (Action pública `QuotePrice` + simulador): dado delegação, alvo, levantamento, devolução, extras e cliente → linhas detalhadas, subtotal, imposto, total, caução, km incluídos. |
| RF-11 | Importar itens de preço de um tarifário por Excel/CSV (ADR 009).                                                                                                                            |
| RF-12 | Histórico auditado de todas as alterações de preços.                                                                                                                                        |

## 4. Requisitos não funcionais

- Cotação em < 200 ms (p95) com 1.000 viaturas e 20 delegações; tarifários em cache Redis, invalidada por Event ao alterar (overview).
- Cálculo determinístico: mesma entrada + mesma data de cálculo → mesmo resultado. A resposta inclui os IDs/versões usados.
- Dinheiro em inteiros (cêntimos) + `currency`; percentagens em pontos base (1 % = 100); arredondamento half-up por linha (provisório até Billing, ADR 006/007).
- Datas: limites de época/vigência no calendário de `Africa/Luanda`; instantes em UTC.
- Auditoria (`LogsActivity`) em tarifários, itens, épocas, extras, taxas, acordos.

## 5. Regras de negócio

| ID    | Regra                                                                                                                                                                  | Fonte                  |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| RN-01 | Tarifários, épocas, extras, acordos e configuração pertencem a uma delegação (`branch_id`). Taxas de imposto são globais.                                              | P3, P8                 |
| RN-02 | O Gestor de Delegação gere tudo isto na sua delegação; a sede (Administrador, Direcção) em todas.                                                                      | P10                    |
| RN-03 | Um item de preço tem exactamente um alvo: categoria, modelo ou viatura; a viatura/modelo/categoria tem de pertencer ao catálogo da Frota (viatura da mesma delegação). | P1                     |
| RN-04 | Escalões de um item (por época) não se sobrepõem e cobrem a duração a partir de 0 sem buracos; o último pode ser aberto.                                               | P12 (proposta)         |
| RN-05 | Só um item activo por alvo + época + delegação; prioridade entre níveis conforme P11.                                                                                  | P11                    |
| RN-15 | Moedas: AOA padrão (não desactivável); outras registáveis pela sede; cotação numa só moeda, sem conversão.                                                             | P15                    |
| RN-06 | Escalão, dia parcial e épocas atravessadas conforme P12–P14.                                                                                                           | P12–P14                |
| RN-07 | Quilometragem: `km_included_per_day` nulo = ilimitada; caso contrário, km incluídos = km/dia × dias cobrados; excesso × preço por km (cobrado em Rentals).             | P5                     |
| RN-08 | Caução: do item aplicado; o acordo corporativo pode substituí-la (incluindo 0).                                                                                        | P7, P9                 |
| RN-09 | Imposto: taxa em vigor **na data de levantamento**; se o tarifário inclui imposto, o valor sem imposto é extraído; caso contrário é acrescentado.                      | P8, ADR 006            |
| RN-10 | Acordo corporativo só para clientes do tipo empresa, activos e da mesma delegação; aplica-se apenas dentro da vigência.                                                | P9, Customers D1       |
| RN-11 | Alterar preços não afecta cotações já gravadas (a cotação é uma fotografia).                                                                                           | Contexto               |
| RN-12 | Itens/tarifários usados não se eliminam: desactivam-se ou terminam vigência.                                                                                           | Padrão Fleet/Customers |
| RN-13 | Sem tarifário aplicável → a cotação falha com mensagem clara (nunca preço 0 implícito).                                                                                | Proposta               |
| RN-14 | Importação: mesmas regras do formulário, tudo-ou-nada.                                                                                                                 | ADR 009                |

## 6. Fluxos operacionais

1. **Configurar delegação:** Gestor cria tarifário (ou copia de outra delegação) → adiciona itens por categoria (e, se quiser, por modelo/viatura) com escalões → define km e caução → activa.
2. **Épocas:** cria época (ex.: «Natal», 15/12–05/01, anual, prioridade 10) com +20 % **ou** com itens próprios.
3. **Extras:** cria «Cadeira de criança — 2.500 AOA/dia, máx. 15.000».
4. **Acordo corporativo:** escolhe empresa → vigência → desconto 10 % ou tarifário próprio → caução 0.
5. **Cotação:** Reservations chama `QuotePrice` → obtém linhas e totais → grava a fotografia.

Estados do tarifário/acordo: **Activo** ↔ **Inactivo**; vigência determina aplicabilidade.

## 7. Modelo de dados

| Tabela                    | Colunas principais                                                                                                                                                                                                  | Índices                                                     | Relações                        |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- | ------------------------------- |
| `currencies`              | code CHAR(3) (PK, ISO 4217), name, symbol, decimals, is_default, is_active                                                                                                                                          | único `is_default`                                          | —                               |
| `tax_rates`               | id, code, name, rate_bp, valid_from, valid_to?, is_active                                                                                                                                                           | unique(code, valid_from)                                    | —                               |
| `branch_pricing_settings` | branch_id (PK), grace_minutes                                                                                                                                                                                       | —                                                           | branches, rate_plans            |
| `rate_plans`              | id, branch_id, code, name, currency, prices_include_tax, tax_rate_id, valid_from, valid_to?, min_hours?, max_hours?, is_active, notes                                                                               | unique(branch_id, code); (branch_id, is_active, valid_from) | branches, tax_rates             |
| `rate_plan_items`         | id, rate_plan_id, branch_id, target_type (category/model/vehicle), target_id, season_id?, km_included_per_day?, extra_km_amount, deposit_amount                                                                     | unique(rate_plan_id, target_type, target_id, season_id)     | rate_plans, seasons             |
| `rate_plan_bands`         | id, rate_plan_item_id, unit (hour/day/week/month), from_hours, to_hours?, amount                                                                                                                                    | (rate_plan_item_id, from_hours)                             | rate_plan_items                 |
| `seasons`                 | id, branch_id, name, starts_on, ends_on, recurs_yearly, priority, mode (percent/own_prices), adjustment_bp?, is_active                                                                                              | (branch_id, starts_on)                                      | branches                        |
| `extras`                  | id, branch_id, code, name, charge_unit (rental/day/hour), amount, max_amount?, max_quantity, tax_rate_id?, is_active                                                                                                | unique(branch_id, code)                                     | branches, tax_rates             |
| `corporate_agreements`    | id, branch_id, customer_id, code, valid_from, valid_to?, mode (discount/rate_plan), currency, discount_bp?, discount_includes_extras, rate_plan_id?, deposit_amount?, km_included_per_day?, unlimited_km, is_active | unique(branch_id, code); (customer_id, valid_from)          | branches, customers, rate_plans |

Valores monetários em BIGINT (unidade mínima da moeda); `currency` CHAR(3) FK → `currencies` em tarifários, extras e acordos (AOA por defeito). `target_id` sem FK polimórfica — validado na aplicação contra a Frota (RN-03).

## 8. Endpoints / páginas

| Método        | Rota                                        | Descrição                               | Permissão                                    |
| ------------- | ------------------------------------------- | --------------------------------------- | -------------------------------------------- |
| GET/POST      | `/pricing/rate-plans`                       | Listar / criar tarifários               | `pricing.view` / `pricing.manage`            |
| GET/PUT       | `/pricing/rate-plans/{plan}`                | Detalhe (itens, escalões) / editar      | `pricing.view` / `pricing.manage`            |
| POST          | `/pricing/rate-plans/{plan}/copy`           | Copiar para delegação / nova versão     | `pricing.manage`                             |
| POST/PUT/DEL* | `/pricing/rate-plans/{plan}/items[/{item}]` | Itens e escalões (*DEL só se não usado) | `pricing.manage`                             |
| GET/POST/PUT  | `/pricing/seasons`                          | Épocas                                  | `pricing.view` / `pricing.manage`            |
| GET/POST/PUT  | `/pricing/extras`                           | Extras                                  | `pricing.view` / `pricing.manage`            |
| GET/POST/PUT  | `/pricing/agreements`                       | Acordos corporativos                    | `pricing.view` / `pricing.agreements.manage` |
| GET/POST/PUT  | `/pricing/currencies`                       | Moedas                                  | `pricing.view` / `pricing.currencies.manage` |
| GET/POST/PUT  | `/pricing/tax-rates`                        | Taxas de imposto                        | `pricing.view` / `pricing.taxes.manage`      |
| PUT           | `/pricing/settings`                         | Configuração da delegação               | `pricing.manage`                             |
| GET/POST      | `/pricing/quote`                            | Simulador de cotação (JSON + página)    | `pricing.view`                               |
| —             | Importação `pricing.rate-plan-items`        | Itens de um tarifário                   | `pricing.import`                             |

## 9. Permissões

| Permissão                   | Papéis                                                       | Âmbito             |
| --------------------------- | ------------------------------------------------------------ | ------------------ |
| `pricing.view`              | Administrador, Direcção, Financeiro, Auditor, Gestor, Balcão | global / delegação |
| `pricing.manage`            | Administrador, Direcção, Gestor                              | global / delegação |
| `pricing.agreements.manage` | Administrador, Direcção, Gestor                              | global / delegação |
| `pricing.taxes.manage`      | Administrador, Direcção                                      | global             |
| `pricing.currencies.manage` | Administrador, Direcção                                      | global             |
| `pricing.import`            | Administrador, Direcção, Gestor                              | global / delegação |

Técnico de Frota: sem acesso. (Proposta derivada de P10 e D13 de Clientes — confirmar na aprovação.)

## 10. Validações

| Campo                                 | Regras                                                                                                   |
| ------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| code                                  | obrigatório, A–Z 0–9 `-`, ≤ 20, único por delegação                                                      |
| name                                  | obrigatório, ≤ 120                                                                                       |
| amount / *_amount                     | inteiro ≥ 0 em cêntimos (formulário aceita «12 500,00»); ≤ 10^11 (evita overflow no cálculo)             |
| rate_bp / adjustment_bp / discount_bp | inteiro; taxa 0–10000; ajuste −10000…+100000; desconto 0–10000                                           |
| valid_from / valid_to                 | datas; `valid_to` ≥ `valid_from`                                                                         |
| bands                                 | ≥ 1; `from_hours` crescente; sem sobreposição nem buracos (RN-04); unidade válida                        |
| target                                | existe na Frota; viatura da mesma delegação; único por tarifário+época                                   |
| season dates                          | `ends_on` ≥ `starts_on` (anual pode atravessar o ano: 15/12–05/01)                                       |
| agreement customer                    | empresa, activa, mesma delegação (RN-10); `mode` coerente com `discount_bp`/`rate_plan_id`               |
| currency                              | registada e activa; código ISO 4217 (3 letras); AOA não pode ser desactivada                             |
| quote                                 | devolução > levantamento; extras na moeda do tarifário; extras activos da delegação; quantidade ≤ máximo |

## 11. Tratamento de erros

| Situação                                    | Comportamento / mensagem                                                                              |
| ------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Sem tarifário/preço aplicável               | 422 «Não existe preço configurado para esta viatura nas datas indicadas.»                             |
| Sem taxa de imposto em vigor                | 422 «Não existe taxa de imposto em vigor para a data de levantamento.»                                |
| Segundo item activo para o mesmo alvo/época | 422 «Já existe um preço activo para esta viatura/modelo/categoria nesta época. Desactive-o primeiro.» |
| Escalões com sobreposição/buraco            | 422 no campo `bands` com o escalão em causa                                                           |
| Código duplicado (corrida)                  | Violação única → 422, nunca 500                                                                       |
| Outra delegação                             | 404 (BelongsToBranch)                                                                                 |

## 12. Critérios de aceitação

- [ ] CA-01 — Dado um Gestor da delegação A, quando cria um tarifário com itens por categoria, então só é visível e aplicável em A.
- [ ] CA-02 — Dado item de categoria e item da viatura X, quando se cota a viatura X, então usa-se o preço da viatura (P11).
- [ ] CA-03 — Dados escalões 1–2 d = 20.000 e 3–6 d = 18.000/dia, quando se cotam 4 dias, então o aluguer custa 72.000 (P12).
- [ ] CA-04 — Dada tolerância 59 min, quando a devolução é 50 min após 24 h, então cobra-se 1 dia; 2 h depois, 1 dia + 2 h (P13).
- [ ] CA-05 — Dada época +20 % de 20/12 a 05/01, quando se cota de 18/12 a 22/12, então só os dias 20–21 têm acréscimo (P14).
- [ ] CA-06 — Dado km 200/dia e 3 dias, então a cotação indica 600 km incluídos e o preço por km extra.
- [ ] CA-07 — Dado extra por dia de 2.500 com tecto 15.000, quando se cotam 10 dias, então o extra custa 15.000.
- [ ] CA-08 — Dado tarifário com imposto incluído e taxa 14 %, quando o total é 114.000, então base 100.000 e imposto 14.000.
- [ ] CA-09 — Dado acordo de 10 % válido para a empresa E, quando se cota para E, então aplica-se o desconto; após a vigência, não.
- [ ] CA-10 — Dado tarifário copiado para a delegação B, então B tem itens iguais e independentes.
- [ ] CA-11 — Dado um Balcão, quando tenta alterar preços, então 403; consegue cotar.
- [ ] CA-12 — Sem preço aplicável, a cotação devolve erro claro, nunca 0.
- [ ] CA-13 — Dado um preço activo para a viatura X, quando se activa outro tarifário com preço para X na mesma época, então é recusado até o anterior ser desactivado (P11).
- [ ] CA-14 — Dada a moeda USD registada, quando se cria um tarifário em USD, então a cotação sai em USD; extras em AOA não são aceites nesse tarifário (P15).

## 13. Casos de teste

| ID   | Tipo    | Cenário                                    | Resultado esperado |
| ---- | ------- | ------------------------------------------ | ------------------ |
| T-01 | unit    | Prioridade viatura > modelo > categoria    | CA-02              |
| T-02 | unit    | Escalões e duração total                   | CA-03              |
| T-03 | unit    | Tolerância e horas extra                   | CA-04              |
| T-04 | unit    | Época atravessada (anual, viragem de ano)  | CA-05              |
| T-05 | unit    | Quilometragem, extras com tecto            | CA-06, CA-07       |
| T-06 | unit    | Imposto incluído/excluído, arredondamento  | CA-08              |
| T-07 | feature | Acordo corporativo dentro/fora da vigência | CA-09              |
| T-08 | feature | Copiar tarifário                           | CA-10              |
| T-09 | feature | Permissões e isolamento por delegação      | CA-01, CA-11       |
| T-10 | feature | Validação de escalões e alvos              | §10                |
| T-11 | feature | Sem preço / sem taxa                       | CA-12, §11         |
| T-12 | feature | Importação de itens tudo-ou-nada           | RN-14              |
| T-14 | feature | Um só preço activo por alvo; moedas        | CA-13, CA-14       |
| T-13 | perf    | Cotação p95 < 200 ms com cache             | §4                 |
