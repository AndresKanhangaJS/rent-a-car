# Contratos - Abertura, Check-out, Check-in, Fecho, Prolongamentos e Longa Duração

- **Estado:** Aprovada
- **Versão / data:** 1.2, 2026-12-16 (1.0 aprovada pelo product owner, incluindo todas as propostas C1 a C16; 1.1 regista os detalhes de implementação C17 a C24; 1.2 regista as decisões C25 a C28, aprovadas pelo product owner depois das revisões de segurança e de BD)
- **Módulos:** `Rentals` (novo). Depende de `Organization` (delegações), `Fleet` (viatura, estado «Alugada», km, combustível, por Actions públicas), `Customers` (cliente, condutores, elegibilidade), `Pricing` (`QuotePrice`, tolerância de atraso), `Reservations` (`ReservationForRental`, `MarkReservationConverted`, disponibilidade), `Identity`, `Audit`. Será usado por `Payments` (caução, valores em dívida), `Billing` (factura do contrato), `Maintenance` e `Reporting`.
- **Dúvidas em aberto:** todas as propostas aprovadas pelo product owner em 2026-12-15; o texto das condições gerais (C13) ainda tem de ser fornecido
    - ✅ C1 - **Combustível em falta na devolução:** como se cobra? Proposta: a viatura deve voltar com o nível da saída; cada ¼ de depósito em falta cobra-se a um valor fixo por ¼, configurável por delegação e categoria (inclui o serviço de abastecimento). Sem crédito por combustível a mais.
    - ✅ C2 - **Atraso e devolução antecipada:** proposta para o atraso: aplica-se a regra de Preços P13 (tolerância da delegação; acima dela, horas extra ao preço horário até um dia; depois, dias extra), calculada sobre o período real e com os preços fotografados no contrato. Proposta para a antecipação: cobra-se o período contratado, sem reembolso; o gestor pode reduzir por ajuste manual (C9).
    - ✅ C3 - **Danos:** proposta: no check-out e no check-in regista-se cada dano (zona da viatura, tipo, gravidade, descrição). Os danos novos ficam no contrato com um valor a cobrar introduzido manualmente (pode ficar «por avaliar» e o contrato só fecha depois). Franquia e seguro não entram nesta fase (não há dados de franquia em Preços). Fotos dependem do armazenamento de ficheiros (ADR 008) e ficam fora de âmbito.
    - ✅ C4 - **Prolongamento:** proposta: pedido antes da devolução prevista, sujeito à disponibilidade da viatura no novo período (reservas atribuídas e capacidade da categoria). O preço recalcula-se para o período total com o escalão da nova duração (Preços P12) e os preços em vigor na data do prolongamento; o valor já fotografado do período inicial não muda se o novo cálculo for maior (cobra-se a diferença). Só o Gestor de Delegação aprova prolongamentos que mudem o escalão para baixo de preço.
    - ✅ C5 - **Longa duração:** proposta para esta fase: é um contrato normal com tarifário semanal ou mensal (Preços P2), com devolução prevista até 1100 dias. Ficam fora: facturação periódica (Billing), troca programada de viatura e manutenção durante o contrato (Maintenance). Os km incluídos contam para o período total.
    - ✅ C6 - **Troca de viatura durante o contrato** (avaria, sinistro): entra nesta fase? Proposta: sim, com registo de km e combustível das duas viaturas, a primeira passa a um estado de indisponibilidade escolhido e o preço não muda (mesma categoria ou superior sem custo).
    - ✅ C7 - **Upgrade no levantamento:** se não houver viatura da categoria reservada, pode entregar-se uma de categoria superior sem custo? Proposta: sim, com motivo obrigatório; o preço mantém-se o da reserva.
    - ✅ C8 - **Quem faz o quê:** proposta: Agente de Balcão e Gestor de Delegação abrem, fazem check-out, check-in e prolongamentos na sua delegação; o fecho com danos ou ajustes é do Gestor; a delegação de devolução faz o check-in de contratos que terminam nela; Central de Reservas, Direcção, Financeiro e Auditor só consultam.
    - ✅ C9 - **Ajustes manuais no fecho** (isenção de combustível, redução por devolução antecipada, desconto comercial): proposta: permitidos com motivo, até ao limite de desconto por papel já definido em Reservas (RN-14 de Reservas, a mesma tabela); acima disso só o Gestor ou a Direcção.
    - ✅ C10 - **Caução:** proposta: no check-out regista-se o valor (o da cotação), a forma (numerário, cartão, transferência, cheque) e uma referência; sem movimento financeiro (Payments trata disso depois). O check-out exige a caução registada quando o valor é maior que zero. (não bloqueante)
    - ✅ C11 - **Lista de verificação** no check-out e check-in (pneu sobresselente, macaco, triângulo, colete, documentos da viatura, limpeza): proposta: lista configurável pela sede, cada item marcado presente ou em falta; item em falta no check-in fica como observação, com valor opcional a cobrar. (não bloqueante)
    - ✅ C12 - **Estado da viatura depois do check-in:** proposta: o funcionário escolhe «Disponível» ou um estado de indisponibilidade (por defeito «Em preparação/limpeza»); com danos novos graves, sugere-se «Sinistrada». (não bloqueante)
    - ✅ C13 - **Documento do contrato:** proposta: página para impressão com os dados do contrato e o texto das condições gerais configurado pela sede; assinatura em papel. Assinatura digital fica fora de âmbito. O texto das condições gerais fica configurável e vazio até o product owner o fornecer. (não bloqueante)
    - ✅ C14 - **Numeração:** proposta: `CÓDIGO-DELEGAÇÃO-ANO-000001`, sequencial por delegação e ano, como nas reservas. (não bloqueante)
    - ✅ C15 - **Contratos em atraso:** proposta: lista e indicador de contratos cuja devolução prevista já passou, sem notificação automática ao cliente nesta fase. (não bloqueante)
    - ✅ C16 - **Pré-pagamento e valores já pagos:** sem Payments, o fecho apura o **total do contrato** e não o saldo a pagar. O saldo (total menos pagamentos e caução) fica para Payments. (não bloqueante)
    - ✅ C17 - **Numeração (implementação de C14):** `CÓDIGO-CT-ANO-000001`, com o prefixo `CT` para não se confundir com o número da reserva da mesma delegação.
    - ✅ C18 - **Dados guardados:** valores de combustível por ¼ numa tabela por delegação e categoria (`branch_rental_fuel_rates`); o apuramento fica guardado no contrato como fotografia (linhas e totais), em vez de colunas por tipo de encargo. Uma reserva pode ter mais do que um contrato (por exemplo, um cancelado antes da entrega e outro depois), mas só um aberto ou em curso.
    - ✅ C19 - **Campos acrescentados:** categoria reservada (para o upgrade, C7), delegação real de devolução, e km das viaturas anteriores (troca de viatura, C6), para os km percorridos somarem todas as viaturas do contrato.
    - ✅ C20 - **Permissões:** `rentals.contracts.{view,create,check-out,extend,swap,check-in,close,approve,cancel}`, `rentals.settings.manage` (delegação) e `rentals.catalog.manage` (condições gerais e lista de verificação, sede). A avaliação de danos e os ajustes acima do limite pedem `rentals.contracts.approve` (Gestor de Delegação e Direcção). A troca de viatura é do Gestor.
    - ✅ C21 - **Prolongamento mais barato (C4):** se o novo cálculo for mais baixo, só quem aprova pode prolongar e o contrato mantém o preço anterior.
    - ✅ C22 - **Limite dos ajustes (C9):** as reduções acumuladas no contrato não podem passar a percentagem do papel (tabela de limites de Reservas) sobre o total antes de ajustes; quem aprova não tem limite.
    - ✅ C23 - **Capacidade:** a viatura de um contrato em curso conta como capacidade da categoria e o contrato ocupa-a até à devolução prevista mais a folga da delegação; se estiver atrasado ou terminar noutra delegação, ocupa-a sem fim até ao check-in.
    - ✅ C24 - **Fora desta versão:** a sugestão automática de «Sinistrada» com danos graves (C12) e a notificação de contratos atrasados (C15) não foram implementadas; o funcionário escolhe o estado no check-in.
    - ✅ C25 - **Hora de devolução no check-in:** por defeito é a hora actual. O Balcão pode indicar uma hora anterior até à tolerância de atraso da delegação (Preços). Mais cedo do que isso exige motivo e `rentals.contracts.approve`. A hora indicada, a hora do registo e o motivo ficam no contrato e no histórico.
    - ✅ C26 - **Dados do cliente na delegação de devolução:** a delegação de devolução continua a ver os contactos do cliente (incluindo o email), porque pode ter de o contactar sobre danos ou valores em dívida.
    - ✅ C27 - **Itens em falta (C11):** cada item da lista tem um valor de referência opcional, com moeda, definido pela sede. No check-in, um item em falta cobra o valor de referência por defeito. Um valor até à referência fica aceite. Um valor acima da referência, ou um valor num item sem referência (ou com referência noutra moeda), fica «por avaliar» e só quem aprova o avalia. O contrato não fecha com itens por avaliar.
    - ✅ C28 - **Moeda dos valores de combustível (C1):** cada valor por ¼ guarda a sua moeda. Na configuração, um valor gravado noutra moeda aparece assinalado para revisão; só se cobra quando a moeda do valor é a do contrato.

## 1. Objectivo

Registar o aluguer efectivo de uma viatura, desde a entrega ao cliente até à devolução: abrir o contrato a partir de uma reserva confirmada ou directamente ao balcão, registar o estado da viatura à saída e à chegada, prolongar o contrato, apurar o valor final (aluguer, extras, km, combustível, atraso, danos e ajustes) e deixar o contrato pronto para Payments e Billing.

## 2. Contexto de negócio

- +1.000 viaturas e +20 delegações; curta duração (horas e dias) e longa duração (semanas e meses).
- A reserva garante a disponibilidade e fixa o preço (spec Reservas RN-10); o contrato usa esse preço como base.
- Cliente e condutor têm de estar elegíveis (spec Clientes: activo, não bloqueado, documento válido; condutor com carta válida e 18 anos ou mais). O condutor é opcional na reserva e obrigatório no contrato (Reservas R11).
- A viatura em contrato fica «Alugada» (Frota RN-08) e conta como ocupada nas reservas (Reservas R16).
- A devolução pode ser noutra delegação; a viatura passa a pertencer à delegação de devolução (Reservas R5).
- Sem pagamentos nem facturação nesta fase: a caução fica só registada e o fecho apura o total (Reservas R7, C10, C16).
- Fora de âmbito: pagamentos e reembolsos (Payments), factura e notas de crédito (Billing, AGT), fotos e assinatura digital (ADR 008), franquias e seguros, multas e portagens, portal do cliente.

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                                                   |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Abrir contrato a partir de uma reserva confirmada da delegação: copia cliente, condutor, categoria, modelo, viatura, datas, delegação de devolução, extras e preço fotografado.             |
| RF-02 | Abrir contrato sem reserva (walk-in): cliente, condutor, viatura disponível, devolução prevista, delegação de devolução, extras; cotação com `QuotePrice` e verificação de disponibilidade. |
| RF-03 | Check-out: escolher ou confirmar a viatura, condutor principal e adicionais, km e combustível de saída, danos existentes, lista de verificação, caução registada (C10, C11, C3).            |
| RF-04 | Ao fazer check-out: viatura passa a «Alugada», km registado na Frota, reserva marcada como convertida, contrato «Em curso».                                                                 |
| RF-05 | Prolongar a devolução prevista com verificação de disponibilidade e novo preço (C4).                                                                                                        |
| RF-06 | Trocar a viatura durante o contrato (C6).                                                                                                                                                   |
| RF-07 | Check-in: data e hora real, delegação de devolução, km e combustível de chegada, danos novos, lista de verificação, estado seguinte da viatura (C12).                                       |
| RF-08 | Cálculo final: aluguer do período real (atraso C2), extras, km em excesso (Preços RN-07), combustível em falta (C1), danos (C3), itens em falta, ajustes manuais (C9), impostos.            |
| RF-09 | Fechar o contrato quando não houver danos por avaliar; o total fica fotografado e imutável.                                                                                                 |
| RF-10 | Cancelar um contrato aberto antes do check-out (a reserva volta a confirmada).                                                                                                              |
| RF-11 | Listar contratos com pesquisa (número, cliente, matrícula), filtros (delegação, estado, em atraso, período) e paginação; ficha com histórico.                                               |
| RF-12 | Documento do contrato para impressão (C13).                                                                                                                                                 |
| RF-13 | Configuração por delegação: valor por ¼ de combustível por categoria (C1), estado por defeito depois do check-in (C12). Configuração da sede: lista de verificação, condições gerais.       |
| RF-14 | API pública interna para outros módulos: contrato activo de uma viatura (data prevista de regresso), totais do contrato fechado (Billing), contratos de um cliente.                         |

## 4. Requisitos não funcionais

- **Concorrência (ADR 003):** check-out, prolongamento, troca de viatura e walk-in correm em transacção com o mesmo bloqueio das reservas (`ReservationGuard`: delegação e categoria, depois o contrato, depois a viatura). Teste de concorrência obrigatório: dois check-outs da mesma viatura em simultâneo, só um passa.
- **Disponibilidade:** um contrato em curso ocupa a viatura de `[check-out, devolução prevista + margem)` e, se estiver atrasado, até ao check-in (R16 de Reservas passa a usar a data prevista).
- **Volume:** 20 delegações, ~200 contratos por dia, 100.000 contratos em histórico; listagem paginada com p95 < 300 ms; check-out e check-in p95 < 500 ms.
- **Auditoria:** contratos, danos e configuração com `LogsActivity`; check-out, check-in, prolongamento, troca, ajustes e fecho como eventos `rentals`.
- **Isolamento:** `branch_id` = delegação de levantamento, `BelongsToBranch`, policies com `BranchAccess`; excepção controlada para o check-in pela delegação de devolução (C8).
- **Datas:** UTC na BD, `Africa/Luanda` na apresentação. **Dinheiro:** cêntimos e moeda (ADR 006).

## 5. Regras de negócio

| ID    | Regra                                                                                                                                                                                                                         | Fonte                        |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------- |
| RN-01 | O contrato pertence à delegação de levantamento (`branch_id`); o cliente tem de ser dessa delegação.                                                                                                                          | Clientes D1, ADR 004         |
| RN-02 | Cliente e condutor principal elegíveis no check-out; condutores adicionais também elegíveis.                                                                                                                                  | Clientes RN-04, RN-06, D5    |
| RN-03 | Só se abre contrato de uma reserva **confirmada**, da mesma delegação, antes de esta ser marcada como não comparência. Cada reserva dá no máximo um contrato.                                                                 | Reservas R4, RF-16           |
| RN-04 | A viatura do check-out está «Disponível», na delegação, sem transferência em curso, e é da categoria (e modelo) reservada, salvo upgrade com motivo (C7). Não pode ter outra reserva atribuída que se sobreponha ao contrato. | Frota RN-08, Reservas RN-06  |
| RN-05 | Walk-in: só se aceita se a ocupação da categoria no período (reservas activas e contratos) mais um não exceder a frota disponível, como numa reserva.                                                                         | Reservas R2                  |
| RN-06 | Preço base: com reserva, a fotografia da reserva; walk-in, `QuotePrice` no momento do check-out, fotografado no contrato.                                                                                                     | Reservas RN-10, Preços RN-11 |
| RN-07 | km de saída ≥ último registo da viatura; km de chegada ≥ km de saída; combustível no enum da Frota (0, ¼, ½, ¾, cheio).                                                                                                       | Frota RN-05, D12             |
| RN-08 | Km em excesso = max(0, km percorridos − km incluídos × dias cobrados) × preço por km da fotografia; quilometragem ilimitada não cobra.                                                                                        | Preços RN-07                 |
| RN-09 | Combustível em falta: (nível da saída − nível da chegada) em quartos × valor por ¼ da delegação e categoria.                                                                                                                  | C1                           |
| RN-10 | Atraso: período real recalculado segundo Preços P13 (tolerância, horas extra, dias extra) com os preços fotografados; antecipação cobra o período contratado.                                                                 | C2, Preços P13               |
| RN-11 | Danos novos: valor manual por dano; um dano «por avaliar» impede o fecho.                                                                                                                                                     | C3                           |
| RN-12 | Ajustes manuais com motivo, limitados pela tabela de limites de desconto por papel.                                                                                                                                           | C9, Reservas RN-14           |
| RN-13 | Check-out: viatura «Alugada», km na Frota (origem `rental`), reserva convertida. Check-in: km na Frota, viatura passa para a delegação de devolução (se diferente) e para o estado escolhido.                                 | Frota RN-08, Reservas R5     |
| RN-14 | Prolongamento: só em contratos em curso, antes ou depois da devolução prevista, sujeito à disponibilidade da viatura no novo período; preço segundo C4.                                                                       | C4                           |
| RN-15 | Contratos não se eliminam. Fechados e cancelados são finais e imutáveis (excepto notas internas).                                                                                                                             | Padrão do projecto           |
| RN-16 | Moeda do contrato = moeda da fotografia de preço; todos os valores adicionais na mesma moeda.                                                                                                                                 | Preços P15, ADR 006          |

## 6. Fluxos operacionais

```
 [aberto] ──check-out──► [em curso] ──check-in──► [devolvido] ──fecho──► [fechado]
    │                        │  ▲                       │
    └──cancelar──► [cancelado]  └─ prolongar / trocar ──┘ (danos por avaliar: fica em devolvido)
```

1. **Com reserva:** balcão abre a reserva confirmada, «Abrir contrato» → confirma condutor e viatura → check-out.
2. **Walk-in:** balcão escolhe cliente, condutor, viatura disponível, devolução prevista e extras → vê cotação e disponibilidade → check-out.
3. **Check-out:** km e combustível de saída, danos existentes, lista de verificação, caução → imprime o contrato → viatura «Alugada».
4. **Prolongamento:** em curso → nova devolução prevista → verificação e novo preço → gravado com histórico.
5. **Check-in** (delegação de devolução): km, combustível, danos novos, lista de verificação, estado seguinte → cálculo final em pré-visualização → «devolvido».
6. **Fecho:** valores dos danos e ajustes (Gestor) → total fotografado → «fechado».

## 7. Modelo de dados

| Tabela                      | Colunas principais                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | Índices                                                                                                                                                          | Relações                                                                                       |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| `rental_contracts`          | id, **branch_id**, number, status (open/active/returned/closed/cancelled), reservation_id? (único entre abertos e em curso), return_time_reason? (C25), customer_id, driver_id, return_branch_id, category_id, model_id?, vehicle_id, upgrade_reason?, expected_pickup_at, expected_return_at, checked_out_at/by, checked_in_at/by, out_km, out_fuel, in_km?, in_fuel?, extras (json), currency, quote (json, fotografia), deposit_amount, deposit_method?, deposit_reference?, rental_amount, extras_amount, km_amount, fuel_amount, late_amount, damages_amount, adjustments_amount, subtotal, tax_total, total, closed_at/by, cancelled_at/by, cancel_reason?, notes, created_by, datetimes | unique(number); unique(reservation_id); (branch_id, status, expected_return_at); (vehicle_id, status); (customer_id, checked_out_at); (return_branch_id, status) | branches ×2, reservations, customers, drivers, vehicles, categories, models, currencies, users |
| `rental_additional_drivers` | contract_id, driver_id                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | primary(contract_id, driver_id)                                                                                                                                  | contracts, drivers                                                                             |
| `rental_damages`            | id, contract_id, branch_id, vehicle_id, stage (out/in), zone, type, severity, description, amount?, status (recorded/pending/assessed), assessed_by/at                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | (contract_id, stage); (vehicle_id, created_at)                                                                                                                   | contracts, vehicles, users                                                                     |
| `rental_extensions`         | id, contract_id, previous_return_at, new_return_at, previous_total, new_total, approved_by, created_at                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | (contract_id)                                                                                                                                                    | contracts, users                                                                               |
| `rental_vehicle_swaps`      | id, contract_id, from_vehicle_id, to_vehicle_id, at, from_km, from_fuel, to_km, to_fuel, from_status_id, reason, by                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | (contract_id)                                                                                                                                                    | contracts, vehicles, statuses, users                                                           |
| `rental_adjustments`        | id, contract_id, kind (fuel_waiver/early_return/commercial/other), amount (negativo = redução), reason, by, created_at                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | (contract_id)                                                                                                                                                    | contracts, users                                                                               |
| `rental_checklist_items`    | id, name, sort_order, is_active, reference_amount?, currency? (sede, C27)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | unique(name)                                                                                                                                                     |                                                                                                |
| `rental_checklists`         | contract_id, item_id, stage (out/in), present (bool), note?, amount?, status? (accepted/pending/assessed, C27), assessed_by/at                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 | primary(contract_id, item_id, stage)                                                                                                                             | contracts, items                                                                               |
| `branch_rental_settings`    | branch_id (PK), default_return_status_id, fuel_currency; valores por ¼ em `branch_rental_fuel_rates` (branch_id, category_id, quarter_amount, currency, C28)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | PK                                                                                                                                                               | branches, statuses, currencies                                                                 |
| `rental_settings`           | id (único), terms_text                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |                                                                                                                                                                  |                                                                                                |
| `rental_sequences`          | branch_id, year, last                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          | primary(branch_id, year)                                                                                                                                         | branches                                                                                       |

CHECKs: km de chegada ≥ saída; coerência estado e campos (em curso com check-out, devolvido com check-in, fechado com `closed_at`, cancelado com motivo); valores ≥ 0 excepto ajustes; combustível 0 a 4.

## 8. Endpoints / páginas

| Método   | Rota                                 | Descrição                               | Permissão                 |
| -------- | ------------------------------------ | --------------------------------------- | ------------------------- |
| GET      | `/rentals`                           | Lista (em curso, em atraso, por fechar) | `rentals.view`            |
| GET/POST | `/rentals/create`, `/rentals`        | Walk-in                                 | `rentals.create`          |
| POST     | `/reservations/{reservation}/rental` | Abrir contrato da reserva               | `rentals.create`          |
| GET      | `/rentals/{contract}`                | Ficha e histórico                       | `rentals.view`            |
| POST     | `/rentals/{contract}/check-out`      | Check-out                               | `rentals.check-out`       |
| POST     | `/rentals/{contract}/extend`         | Prolongar                               | `rentals.extend`          |
| POST     | `/rentals/{contract}/swap`           | Trocar viatura                          | `rentals.swap`            |
| POST     | `/rentals/{contract}/check-in`       | Check-in (inclui pré-visualização JSON) | `rentals.check-in`        |
| POST     | `/rentals/{contract}/close`          | Avaliar danos, ajustes e fechar         | `rentals.close`           |
| POST     | `/rentals/{contract}/cancel`         | Cancelar antes do check-out             | `rentals.cancel`          |
| GET      | `/rentals/{contract}/print`          | Documento para impressão                | `rentals.view`            |
| GET/PUT  | `/rentals/settings`                  | Configuração da delegação e da sede     | `rentals.settings.manage` |

## 9. Permissões

| Permissão                 | Papéis (C8)                                                              | Âmbito                                                                        |
| ------------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------------------------------- |
| `rentals.view`            | Admin, Direcção, Financeiro, Auditor, Central, Gestor, Balcão            | Global (Admin, Direcção, Financeiro, Auditor, Central); delegação (restantes) |
| `rentals.create`          | Admin, Direcção, Gestor, Balcão                                          | Delegação de levantamento                                                     |
| `rentals.check-out`       | Admin, Direcção, Gestor, Balcão                                          | Delegação de levantamento                                                     |
| `rentals.extend`          | Admin, Direcção, Gestor, Balcão                                          | Delegação de levantamento                                                     |
| `rentals.swap`            | Admin, Direcção, Gestor                                                  | Delegação de levantamento                                                     |
| `rentals.check-in`        | Admin, Direcção, Gestor, Balcão                                          | Delegação de levantamento ou de devolução                                     |
| `rentals.close`           | Admin, Direcção, Gestor; Balcão só sem danos nem ajustes acima do limite | Delegação de levantamento ou de devolução                                     |
| `rentals.cancel`          | Admin, Direcção, Gestor, Balcão                                          | Delegação de levantamento                                                     |
| `rentals.settings.manage` | Admin, Direcção (sede); Gestor (só a sua delegação)                      | Global / delegação                                                            |

## 10. Validações

| Campo                       | Regras                                                                                                                                       |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| customer_id, driver_id      | da delegação; elegíveis (RN-02); condutor do cliente                                                                                         |
| additional_drivers          | lista de condutores activos do cliente, sem repetir o principal, até 5                                                                       |
| vehicle_id                  | RN-04; upgrade exige `upgrade_reason` (até 500)                                                                                              |
| expected_return_at          | posterior ao check-out; até 1100 dias (Preços P24)                                                                                           |
| out_km, in_km               | inteiro 0 a 2.000.000; RN-07                                                                                                                 |
| out_fuel, in_fuel           | enum da Frota                                                                                                                                |
| deposit_method, reference   | obrigatório se caução > 0; método do enum (formas de Pagamentos Y6); referência até 100, obrigatória excepto em numerário (Pagamentos RN-09) |
| danos                       | zona e tipo de listas fixas; gravidade (ligeira, média, grave); descrição até 500; valor ≥ 0                                                 |
| ajustes                     | motivo obrigatório (até 500); valor dentro do limite do papel (RN-12)                                                                        |
| return_branch_id (check-in) | delegação activa; se diferente da prevista, aviso                                                                                            |

## 11. Tratamento de erros

| Situação                                   | Comportamento / mensagem                                                    |
| ------------------------------------------ | --------------------------------------------------------------------------- |
| Reserva não confirmada ou já convertida    | 422 «Esta reserva não pode dar origem a um contrato.»                       |
| Viatura indisponível ou com outra reserva  | 422 «A viatura escolhida não está livre para este período.»                 |
| Sem capacidade no walk-in ou prolongamento | 422 «Não há viaturas disponíveis desta categoria para o período escolhido.» |
| Cliente ou condutor não elegível           | 422 com os motivos da elegibilidade                                         |
| km inferior ao último registo              | 422 «O km não pode ser inferior ao último registo (X km).»                  |
| Fecho com danos por avaliar                | 422 «Há danos por avaliar.»                                                 |
| Ajuste acima do limite do papel            | 422 «O ajuste máximo para o seu perfil é X%.»                               |
| Contrato de outra delegação                | 404 (fora do âmbito, como em Reservas R19)                                  |
| Corrida perdida (outro check-out)          | 422 com a mensagem de indisponibilidade; sem erro 500                       |

## 12. Critérios de aceitação

- [x] CA-01 - Dada uma reserva confirmada, quando o balcão abre o contrato e faz check-out, então o contrato fica «em curso», a viatura «Alugada», o km registado na Frota e a reserva «convertida».
- [x] CA-02 - Dada uma reserva pendente, cancelada ou já convertida, quando se tenta abrir contrato, então é recusado.
- [x] CA-03 - Dado um condutor com carta expirada ou um cliente bloqueado, quando se faz check-out, então é recusado com o motivo.
- [x] CA-04 - Dada uma viatura com outra reserva atribuída no período, quando é escolhida no check-out, então é recusada.
- [x] CA-05 - Dado um walk-in numa categoria sem capacidade no período, quando se faz check-out, então é recusado.
- [x] CA-06 - Dados dois check-outs simultâneos da mesma viatura, então só um passa.
- [x] CA-07 - Dado km 200/dia, 3 dias e 800 km percorridos, quando se faz check-in, então cobram-se 200 km ao preço fotografado.
- [x] CA-08 - Dada saída com depósito cheio e chegada com ½, então cobram-se 2 × valor por ¼ da categoria.
- [x] CA-09 - Dada tolerância de 59 min, quando a devolução é 50 min depois do previsto, então não há atraso; 3 h depois, cobram-se 3 horas extra.
- [x] CA-10 - Dado um dano novo «por avaliar», quando se tenta fechar, então é recusado; avaliado, o contrato fecha com o valor do dano no total.
- [x] CA-11 - Dada devolução noutra delegação, quando se faz check-in, então a viatura passa para essa delegação e para o estado escolhido.
- [x] CA-12 - Dado um prolongamento sem conflito, então a devolução prevista e o preço mudam e fica histórico; com conflito, é recusado.
- [x] CA-13 - Dado um Agente de Balcão da delegação A, quando abre um contrato da delegação B que não termina em A, então recebe 404.
- [x] CA-14 - Dado um contrato fechado, quando se tenta alterar, então é recusado.
- [x] CA-15 - Dada uma viatura em contrato atrasado, então as reservas tratam-na como ocupada até ao check-in.
- [x] CA-16 - Dado um check-in com hora de devolução anterior a agora menos a tolerância, quando o Balcão regista sem aprovação, então é recusado; o gestor regista com motivo e fica no histórico (C25).
- [x] CA-17 - Dado um item em falta com referência de 5.000, quando o Balcão regista 5.000 ou menos, então é cobrado; com 8.000, fica «por avaliar» e o contrato só fecha depois de o gestor o avaliar (C27).
- [x] CA-18 - Dado um valor de combustível noutra moeda que não a do contrato, então não é cobrado e há aviso (C28).

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                       | Resultado esperado  |
| ---- | ------- | ------------------------------------------------------------- | ------------------- |
| T-01 | feature | Reserva → contrato → check-out → check-in → fecho             | CA-01, CA-11        |
| T-02 | feature | Reservas inválidas para contrato                              | CA-02               |
| T-03 | feature | Elegibilidade no check-out                                    | CA-03               |
| T-04 | feature | Viatura com reserva atribuída, em transferência, indisponível | CA-04               |
| T-05 | feature | Walk-in com e sem capacidade                                  | CA-05               |
| T-06 | feature | Concorrência no check-out (bloqueio e corrida real)           | CA-06               |
| T-07 | unit    | Cálculo de km, combustível, atraso e ajustes                  | CA-07, CA-08, CA-09 |
| T-08 | feature | Danos por avaliar e fecho                                     | CA-10               |
| T-09 | feature | Prolongamento com e sem conflito                              | CA-12               |
| T-10 | feature | Isolamento por delegação e permissões                         | CA-13               |
| T-11 | feature | Imutabilidade de fechados e cancelados                        | CA-14               |
| T-12 | feature | Disponibilidade com contrato atrasado                         | CA-15               |
| T-13 | feature | Troca de viatura e upgrade (se aprovados)                     | C6, C7              |
| T-14 | feature | Hora de devolução recuada                                     | CA-16               |
| T-15 | feature | Itens em falta com referência e avaliação                     | CA-17               |
| T-16 | feature | Combustível com moeda diferente                               | CA-18               |
