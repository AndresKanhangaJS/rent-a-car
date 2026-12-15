# Reservas - Disponibilidade, Reservas, Confirmação, Cancelamento e Não Comparência

- **Estado:** Aprovada
- **Versão / data:** 1.2, 2026-12-15 (1.0 aprovada pelo product owner, incluindo as propostas R14 a R18; 1.1 regista os detalhes de implementação R19 a R21; 1.2 regista as correcções das revisões de segurança e de BD, R22 a R24)
- **Módulos:** `Reservations` (novo). Depende de `Organization` (delegações), `Fleet` (categorias, modelos, viaturas e estado operacional, por Actions públicas), `Customers` (clientes, condutores e elegibilidade: `CustomerDirectory`, `CustomerEligibility`), `Pricing` (`QuotePrice`), `Identity`, `Audit`. Será usado por `Rentals` (conversão em contrato), `Payments` (pré-pagamento, penalizações) e `PublicPortal`.
- **Dúvidas em aberto:**
    - ✅ R1 - **O que se reserva:** categoria ou modelo (Frota D1), com opção de o balcão atribuir já uma viatura concreta. Sem viatura atribuída, a escolha faz-se no levantamento (Rentals). Product owner, 2026-12-15.
    - ✅ R2 - **Disponibilidade:** só se aceita a reserva se houver viaturas livres da categoria ou modelo nesse período, na delegação de levantamento. Contam como ocupadas as viaturas com reserva activa, em contrato e fora de serviço. **Sem sobre-reserva.** Product owner, 2026-12-15.
    - ✅ R3 - **Margem entre alugueres** configurável por delegação (ex.: 2 h) para limpeza e inspecção. Product owner, 2026-12-15.
    - ✅ R4 - **Estados:** pendente, confirmada, cancelada, não compareceu, convertida em contrato. A pendente bloqueia disponibilidade durante um prazo configurável (ex.: 24 h) e depois expira sozinha. Product owner, 2026-12-15.
    - ✅ R5 - **Devolução noutra delegação** permitida, com o extra «devolução noutra delegação» de Preços. A viatura passa a contar na delegação de destino depois da devolução (Rentals). Product owner, 2026-12-15.
    - ✅ R6 - **Cancelamento e não comparência:** penalizações configuráveis por delegação (sem custo até X horas antes; depois percentagem ou valor fixo). Aqui regista-se só o valor devido; a cobrança fica para Payments e Billing. Product owner, 2026-12-15.
    - ✅ R7 - **Sem pagamento nesta fase.** Regista-se apenas se a reserva exige pré-pagamento ou garantia; Payments trata disso depois. Product owner, 2026-12-15.
    - ✅ R8 - **Descontos manuais** permitidos, com percentagem máxima por papel (ex.: balcão 5%, gestor 15%), justificação obrigatória e auditoria (Preços P16). Product owner, 2026-12-15.
    - ✅ R9 - **Preço fotografado** na confirmação. Se mudarem datas, alvo ou extras, recalcula-se com os preços em vigor nesse momento. Product owner, 2026-12-15.
    - ✅ R10 - **Canais:** só back-office (balcão e central). Portal público e API ficam para `PublicPortal`. **Email** ao cliente ao confirmar, alterar e cancelar; SMS fica para depois. Product owner, 2026-12-15.
    - ✅ R11 - **Elegibilidade:** o cliente tem de estar elegível (activo, não bloqueado, documento válido) para confirmar. Condutor opcional na reserva, obrigatório só no contrato. Product owner, 2026-12-15.
    - ✅ R12 - **Antecedência** mínima e máxima configurável por delegação (ex.: até 12 meses). Duração mínima e máxima vem do tarifário (`min_hours`/`max_hours`). Product owner, 2026-12-15.
    - ✅ R13 - **Quem faz o quê:** Balcão cria, altera e cancela reservas da sua delegação; Gestor faz o mesmo e aplica descontos maiores; Direcção e Auditor consultam tudo. Product owner, 2026-12-15.
    - ✅ R14 - **Papel «Central de Reservas»** (global, trabalha para todas as delegações): proposta de criar o papel `reservations-agent` com as mesmas permissões do Balcão em todas as delegações (§9). Aprovado com a spec, 2026-12-15.
    - ✅ R15 - **Códigos promocionais:** ficam para uma fase seguinte (provavelmente com `PublicPortal`). (não bloqueante)
    - ✅ R16 - **Viaturas fora de serviço ou alugadas sem data de fim:** enquanto Rentals e a futura manutenção não indicarem uma data prevista de regresso, uma viatura em estado de indisponibilidade ou «Alugada» conta como ocupada sem limite de tempo (interpretação conservadora de R2, evita sobre-reserva). Volta a contar quando passar a «Disponível». (não bloqueante)
    - ✅ R17 - **Isenção de penalização:** não pedida. Proposta: nesta fase não há isenção; se for preciso, o Gestor poderá isentar com justificação numa versão seguinte. (não bloqueante)
    - ✅ R18 - **Transferência de viatura com reserva atribuída:** proposta, a Frota recusa transferir uma viatura com reserva activa atribuída (tem de se retirar a atribuição primeiro). A redução de capacidade da categoria por transferência só gera aviso (aviso adiado: nesta versão implementa-se só a recusa). (não bloqueante)
    - R19 - **Reserva de outra delegação:** fica fora do âmbito do utilizador (BranchScope, ADR 004) e responde 404, como nos outros módulos. Criar numa delegação sem acesso é recusado na validação.
    - R20 - **Concorrência (T-04):** coberta por um teste que prova o bloqueio da linha (delegação, categoria) e por uma corrida real na BD de testes (6 processos × 5 tentativas na última viatura: 1 aceite, 29 recusadas, sem deadlocks).
    - R21 - **Pesquisa de clientes no formulário:** reutiliza `/customers/lookup` com filtro por delegação; a lista de reservas pesquisa pelo início do número e pelo nome ou NIF do cliente.
    - ✅ R22 - **MFA na Central de Reservas:** o papel global `reservations-agent` passa a ter MFA TOTP obrigatório (decisão do product owner, 2026-12-15; ADR 005 actualizada).
    - R23 - **Viatura e Frota (revisão de BD):** uma viatura com transferência pedida ou em curso não pode ser atribuída; a expedição da transferência volta a verificar reservas activas (R18); a Frota recusa mudar a categoria ou o modelo de uma viatura com reserva activa atribuída. Reservas já terminadas (fim do bloqueio no passado) deixam de impedir transferências.
    - R24 - **Limites técnicos:** gravações limitadas a 30 por minuto por utilizador; os emails ao cliente só levam IDs na fila (o email é lido no envio).

## 1. Objectivo

Permitir ao balcão e à central registar reservas de viaturas (por categoria, modelo ou viatura concreta) com garantia de disponibilidade, preço fotografado, confirmação, alteração, cancelamento e registo de não comparência, deixando a reserva pronta a converter em contrato na fase Rentals.

## 2. Contexto de negócio

- +1.000 viaturas em +20 delegações; procura de curta e longa duração; clientes particulares e empresas com acordos (Preços P9).
- A reserva compromete capacidade: duas reservas não podem disputar a última viatura (ADR 003, sem sobre-reserva R2).
- O preço é o de `QuotePrice` no momento da confirmação (Preços RN-11, R9).
- Clientes pertencem a uma delegação (Clientes D1); um cliente bloqueado não pode reservar (Clientes RN-04).
- Pagamentos, cauções e facturação ficam fora desta fase (R6, R7).

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                                                       |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Criar reserva: cliente da delegação, condutor opcional, categoria (obrigatória), modelo opcional, viatura opcional, levantamento (data/hora), devolução (data/hora e delegação), extras, notas. |
| RF-02 | Consultar disponibilidade e cotação antes de gravar (mesmas regras da gravação).                                                                                                                |
| RF-03 | Gravar como **pendente** (bloqueia capacidade até expirar) ou **confirmar** de imediato.                                                                                                        |
| RF-04 | Confirmar uma reserva pendente: verifica elegibilidade e disponibilidade, fotografa o preço e envia email.                                                                                      |
| RF-05 | Alterar uma reserva pendente ou confirmada: datas, delegação de devolução, categoria/modelo/viatura, extras, condutor, desconto, notas. Recalcula preço quando aplicável (R9).                  |
| RF-06 | Atribuir ou retirar viatura concreta.                                                                                                                                                           |
| RF-07 | Cancelar com motivo; calcula e regista a penalização devida (R6).                                                                                                                               |
| RF-08 | Marcar «não compareceu» depois da hora de levantamento mais a tolerância; regista a penalização devida.                                                                                         |
| RF-09 | Expirar automaticamente as pendentes cujo prazo terminou.                                                                                                                                       |
| RF-10 | Desconto manual em percentagem com justificação, limitado pelo máximo do papel (R8).                                                                                                            |
| RF-11 | Listar reservas com pesquisa (número, cliente), filtros (estado, delegação, período, categoria) e paginação; detalhe com histórico.                                                             |
| RF-12 | Mapa de disponibilidade: por delegação, categorias × dias (viaturas na frota, ocupadas, livres).                                                                                                |
| RF-13 | Configuração por delegação: margem, prazo da pendente, antecedência, tolerância de não comparência, penalizações, pré-pagamento exigido por defeito.                                            |
| RF-14 | Limites de desconto por papel (sede).                                                                                                                                                           |
| RF-15 | Emails ao cliente: confirmação, alteração (de confirmada) e cancelamento (R10).                                                                                                                 |
| RF-16 | API pública interna para outros módulos: disponibilidade e dados da reserva para conversão (Rentals).                                                                                           |

## 4. Requisitos não funcionais

- **Concorrência (ADR 003):** criação, confirmação, alteração e atribuição correm numa transacção com bloqueio `SELECT ... FOR UPDATE` sobre a linha (delegação de levantamento, categoria). Testes de concorrência obrigatórios (duas reservas simultâneas para a última viatura: só uma passa).
- **Performance:** verificação de disponibilidade e gravação < 300 ms (p95) com 1.000 viaturas e 50.000 reservas; mapa de disponibilidade de 31 dias < 1 s.
- **Dinheiro:** inteiros na unidade mínima + `currency`; percentagens em pontos base (ADR 006).
- **Datas:** instantes em UTC; apresentação e regras de calendário em `Africa/Luanda`.
- **Auditoria:** `LogsActivity` em reservas e configurações; descontos e penalizações com autor, valor e justificação.
- **Emails** pela fila; falha no envio não desfaz a reserva.
- **Isolamento:** dados com `branch_id` (delegação de levantamento) e `BelongsToBranch`; policies com `BranchAccess`.

## 5. Regras de negócio

| ID    | Regra                                                                                                                                                                                                                                                                                      | Fonte                |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------- |
| RN-01 | A reserva pertence à delegação de levantamento (`branch_id`). O cliente tem de ser dessa delegação.                                                                                                                                                                                        | Clientes D1, ADR 004 |
| RN-02 | Alvo: categoria obrigatória; modelo opcional (viaturas desse modelo dentro da categoria); viatura opcional (da delegação, dessa categoria e, se indicado, desse modelo).                                                                                                                   | R1, Frota D1         |
| RN-03 | Uma reserva activa (pendente não expirada ou confirmada) ocupa o intervalo `[levantamento, devolução + margem)`. A margem é a da delegação de levantamento no momento da gravação.                                                                                                         | R2, R3               |
| RN-04 | Frota disponível de um alvo: viaturas da delegação de levantamento com essa categoria (e modelo), excluindo «Abatida» e «Em transferência». Viaturas «Alugada» ou em estado de indisponibilidade contam como ocupadas em todo o horizonte (R16).                                           | R2, R16              |
| RN-05 | Disponibilidade: em cada instante do intervalo, o número de reservas activas sobrepostas tem de ser inferior à frota disponível, verificado para a categoria e, se houver modelo, também para o modelo. Sem sobre-reserva.                                                                 | R2                   |
| RN-06 | Viatura atribuída: não pode ter outra reserva activa sobreposta nem estar «Abatida», «Em transferência», «Alugada» ou indisponível.                                                                                                                                                        | R1, R2               |
| RN-07 | Estados e transições conforme §6. Pendente expira em `hold_expires_at` (criação + prazo da delegação); expirada passa a «cancelada» com motivo «expirada» e sem penalização.                                                                                                               | R4                   |
| RN-08 | Criar exige cliente activo e não bloqueado (Clientes RN-04). Confirmar exige cliente elegível (`CustomerEligibility`); se houver condutor, também elegível. Avisos (documento a expirar, bloqueio noutra delegação) mostram-se mas não impedem.                                            | R11, Clientes RN-04  |
| RN-09 | Levantamento entre agora + antecedência mínima e agora + antecedência máxima da delegação; devolução posterior ao levantamento. Duração mínima e máxima do tarifário aplicado (validada por `QuotePrice`).                                                                                 | R12                  |
| RN-10 | Preço: `QuotePrice` com alvo mais específico (viatura > modelo > categoria), cliente (acordo corporativo), extras e desconto manual. Na pendente a cotação é indicativa; na confirmação grava-se a fotografia (linhas, totais, caução, km, item de preço e versão).                        | R9, Preços RN-11     |
| RN-11 | Numa reserva confirmada, alterar datas, delegação de devolução, alvo, extras ou desconto recalcula o preço com os preços em vigor no momento da alteração. Condutor e notas não recalculam.                                                                                                | R9                   |
| RN-12 | A delegação de levantamento e o cliente não se alteram (cancela-se e cria-se outra).                                                                                                                                                                                                       | Interpretação        |
| RN-13 | Devolução noutra delegação: permitida para qualquer delegação activa; o balcão deve juntar o extra correspondente de Preços (o sistema avisa se faltar, não o inventa).                                                                                                                    | R5                   |
| RN-14 | Desconto manual: 0 a máximo do papel do utilizador (tabela de limites); justificação obrigatória quando > 0; aplica-se sobre aluguer e extras antes de imposto, uma linha por código de imposto (como Preços P19). Quem altera o desconto tem de ter limite suficiente para o valor final. | R8, P16              |
| RN-15 | Cancelamento de confirmada: sem custo se faltarem mais de `free_cancellation_hours` para o levantamento; caso contrário, penalização da delegação (percentagem do total com imposto, ou valor fixo na moeda configurada). Pendente cancela-se sem penalização.                             | R6                   |
| RN-16 | Não comparência: só confirmadas, só depois de levantamento + `no_show_after_minutes`; penalização da delegação (percentagem ou valor fixo).                                                                                                                                                | R6                   |
| RN-17 | Penalizações ficam gravadas na reserva (valor e moeda) como valor devido; não há cobrança neste módulo.                                                                                                                                                                                    | R6, R7               |
| RN-18 | Pré-pagamento ou garantia: indicador na reserva (valor por defeito da delegação, editável). Não bloqueia a confirmação nesta fase.                                                                                                                                                         | R7                   |
| RN-19 | Número da reserva único: `<código da delegação>-<ano>-<sequência de 6 dígitos>`, sequência por delegação e ano.                                                                                                                                                                            | Proposta técnica     |
| RN-20 | Reservas não se eliminam. Canceladas, não comparência e convertidas são finais e imutáveis (excepto notas internas).                                                                                                                                                                       | Padrão do projecto   |
| RN-21 | Item de preço usado numa reserva não pode ser eliminado (FK restrict), cumprindo Preços RN-12.                                                                                                                                                                                             | Preços RN-12         |
| RN-22 | Emails ao cliente (email do cliente; se for empresa, email de contacto) ao confirmar, ao alterar uma confirmada e ao cancelar uma confirmada. Sem email, regista-se aviso.                                                                                                                 | R10                  |

## 6. Fluxos operacionais

**Estados**

```
            criar (pendente)                 confirmar
 [novo] ──────────────────────► [pendente] ─────────────► [confirmada] ──► [convertida] (Rentals)
   │                                │  │                     │   │
   │ criar e confirmar              │  └─ prazo terminou ──► [cancelada] (motivo «expirada»)
   └────────────────────────────────┼──────────────────────► │   │
                                    └─ cancelar ───────────► [cancelada] ◄── cancelar ──┘   │
                                                                                            └─ não compareceu ──► [não compareceu]
```

- Activas: pendente (até `hold_expires_at`) e confirmada. Finais: cancelada, não compareceu, convertida.
- `convertida` é definida por Rentals através de uma Action pública; não há transição na interface nesta fase.

**Criar reserva (balcão)**

1. Pesquisa o cliente (`/customers/lookup`); vê elegibilidade e avisos.
2. Escolhe categoria (e opcionalmente modelo ou viatura), levantamento, devolução e delegação de devolução, extras, desconto.
3. O ecrã mostra disponibilidade e cotação actualizadas (RF-02).
4. Grava como pendente ou confirma. Na gravação: transacção, bloqueio (delegação, categoria), revalidação da disponibilidade (RN-05/06), cotação, número, gravação, auditoria; email se confirmada.

**Expiração:** tarefa agendada a cada minuto cancela pendentes com `hold_expires_at <= agora`. A disponibilidade já ignora pendentes expiradas mesmo antes da tarefa correr.

**Cancelar / não compareceu:** pede motivo; mostra a penalização calculada antes de confirmar; grava e envia email (só cancelamento de confirmada).

## 7. Modelo de dados

| Tabela                        | Colunas principais                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | Índices                                                                                                                                                                                 | Relações                                                                                                                     |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `reservations`                | id, **branch_id**, number, status (pending/confirmed/cancelled/no_show/converted), customer_id, driver_id?, return_branch_id, category_id, model_id?, vehicle_id?, pickup_at, return_at, buffer_minutes, blocks_until (= return_at + margem), hold_expires_at?, extras (json: extra_id → quantidade), manual_discount_bp, discount_reason?, requires_prepayment, currency, subtotal, tax_total, total, deposit_amount, quote (json: linhas, km, item e versão), rate_plan_item_id?, quoted_at, confirmed_at/by, cancelled_at/by, cancel_reason?, expired (bool), no_show_at/by, penalty_amount?, penalty_currency?, notes, created_by, datetimes | unique(number); (branch_id, category_id, status, pickup_at, blocks_until); (vehicle_id, status, pickup_at); (status, hold_expires_at); (customer_id, pickup_at); (branch_id, pickup_at) | branches ×2, customers, drivers, vehicle_categories, vehicle_models, vehicles, currencies, rate_plan_items (restrict), users |
| `reservation_locks`           | branch_id, category_id (PK composta)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | PK                                                                                                                                                                                      | branches, vehicle_categories                                                                                                 |
| `reservation_sequences`       | branch_id, year, last_number (PK branch_id + year)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | PK                                                                                                                                                                                      | branches                                                                                                                     |
| `branch_reservation_settings` | branch_id (PK), buffer_minutes (def. 120), pending_hold_minutes (def. 1440), min_advance_minutes (def. 0), max_advance_days (def. 365), no_show_after_minutes (def. 120), free_cancellation_hours (def. 24), cancellation_fee_type (none/percent/fixed), cancellation_fee_bp?, cancellation_fee_amount?, no_show_fee_type, no_show_fee_bp?, no_show_fee_amount?, fee_currency, requires_prepayment_default, one_way_extra_id? (extra «devolução noutra delegação», para o aviso de RN-13)                                                                                                                                                        | PK                                                                                                                                                                                      | branches, currencies                                                                                                         |
| `reservation_discount_limits` | role (PK), max_bp                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | PK                                                                                                                                                                                      | -                                                                                                                            |

- CHECK: `return_at > pickup_at`, `blocks_until >= return_at`, estado válido, `manual_discount_bp` 0 a 10000, coerência do tipo de penalização com bp/valor, `max_bp` 0 a 10000.
- Valores por defeito das configurações são só ponto de partida; cada delegação ajusta (R3, R4, R6, R12).
- Integridade entre alvo e frota (viatura da categoria/modelo, modelo com viaturas da categoria) validada na aplicação via Action pública da Frota.
- `reservation_locks`: linha criada com `insert ... on duplicate key update` e depois `SELECT ... FOR UPDATE` (mesmo padrão de `SinglePriceGuard`).

## 8. Endpoints / páginas

| Método   | Rota                                    | Descrição                                       | Permissão                                      |
| -------- | --------------------------------------- | ----------------------------------------------- | ---------------------------------------------- |
| GET      | `/reservations`                         | Lista com filtros e paginação                   | `reservations.view`                            |
| GET/POST | `/reservations/create`, `/reservations` | Formulário / gravar (pendente ou confirmada)    | `reservations.create`                          |
| POST     | `/reservations/check`                   | Disponibilidade + cotação (JSON)                | `reservations.create` ou `reservations.update` |
| GET      | `/reservations/{reservation}`           | Detalhe e histórico                             | `reservations.view`                            |
| GET/PUT  | `/reservations/{reservation}/edit`      | Alterar                                         | `reservations.update`                          |
| POST     | `/reservations/{reservation}/confirm`   | Confirmar pendente                              | `reservations.update`                          |
| PUT      | `/reservations/{reservation}/vehicle`   | Atribuir / retirar viatura                      | `reservations.update`                          |
| POST     | `/reservations/{reservation}/cancel`    | Cancelar com motivo                             | `reservations.cancel`                          |
| POST     | `/reservations/{reservation}/no-show`   | Marcar não compareceu                           | `reservations.cancel`                          |
| GET      | `/reservations/availability`            | Mapa categorias × dias                          | `reservations.view`                            |
| GET/PUT  | `/reservations/settings`                | Configuração da delegação                       | `reservations.settings.manage`                 |
| PUT      | `/reservations/discount-limits`         | Limites de desconto por papel (na mesma página) | `reservations.discount-limits.manage`          |

Também `GET /reservations/customers/{id}` (condutores e elegibilidade para o formulário). Actions públicas: `ReservationAvailability` (disponibilidade por alvo e período), `ReservationForRental` e `MarkReservationConverted` (para Rentals). `Pricing\QuotePrice` passa a aceitar `manual_discount_bp` (alteração compatível).

## 9. Permissões

| Permissão                             | Papéis                                                                                               | Âmbito             |
| ------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------ |
| `reservations.view`                   | Administrador, Direcção, Financeiro, Auditor, Gestor de Delegação, Agente de Balcão (+ Central, R14) | global / delegação |
| `reservations.create`                 | Administrador, Direcção, Gestor de Delegação, Agente de Balcão (+ Central)                           | global / delegação |
| `reservations.update`                 | Administrador, Direcção, Gestor de Delegação, Agente de Balcão (+ Central)                           | global / delegação |
| `reservations.cancel`                 | Administrador, Direcção, Gestor de Delegação, Agente de Balcão (+ Central)                           | global / delegação |
| `reservations.settings.manage`        | Administrador, Direcção, Gestor de Delegação                                                         | global / delegação |
| `reservations.discount-limits.manage` | Administrador, Direcção                                                                              | global             |

Limites de desconto iniciais (editáveis): Agente de Balcão 5%, Central 5%, Gestor de Delegação 15%, Direcção e Administrador 100%, restantes 0% (R8).

## 10. Validações

| Campo                 | Regras                                                                                                                                                                                                      |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| branch_id             | delegação activa a que o utilizador tem acesso                                                                                                                                                              |
| customer_id           | existe, da mesma delegação, activo e não bloqueado (RN-01, RN-08)                                                                                                                                           |
| driver_id             | opcional; condutor activo do cliente                                                                                                                                                                        |
| category_id           | categoria activa                                                                                                                                                                                            |
| model_id              | opcional; modelo activo com viaturas da categoria na delegação                                                                                                                                              |
| vehicle_id            | opcional; viatura da delegação, da categoria (e do modelo), e livre (RN-06)                                                                                                                                 |
| pickup_at / return_at | datas válidas; `return_at > pickup_at`; antecedência (RN-09)                                                                                                                                                |
| return_branch_id      | delegação activa                                                                                                                                                                                            |
| extras                | extras activos da delegação; quantidade 1 até `max_quantity`                                                                                                                                                |
| manual_discount_bp    | 0 a limite do papel; `discount_reason` obrigatório se > 0 (3 a 500 caracteres)                                                                                                                              |
| cancel_reason         | obrigatório, 3 a 500 caracteres                                                                                                                                                                             |
| settings              | minutos e horas inteiros ≥ 0 com máximos razoáveis (margem ≤ 1440, prazo pendente 15 a 10080, antecedência máx. 1 a 730 dias); tipo de penalização coerente com bp (1 a 10000) ou valor (> 0); moeda activa |
| discount limits       | papel existente; 0 a 10000                                                                                                                                                                                  |

## 11. Tratamento de erros

| Situação                                      | Comportamento / mensagem                                                                |
| --------------------------------------------- | --------------------------------------------------------------------------------------- |
| Sem viaturas livres                           | 422 «Não há viaturas disponíveis desta categoria (ou modelo) para o período escolhido.» |
| Viatura atribuída ocupada ou fora de serviço  | 422 «A viatura escolhida não está livre neste período.»                                 |
| Cliente bloqueado ou inactivo                 | 422 com os motivos de `CustomerEligibility`                                             |
| Cliente não elegível ao confirmar             | 422 com os motivos; a reserva continua pendente                                         |
| Sem tarifário ou duração fora dos limites     | 422 com a mensagem de `QuotePrice`                                                      |
| Desconto acima do limite                      | 422 «O desconto máximo para o seu perfil é X%.»                                         |
| Transição inválida (ex.: confirmar cancelada) | 422 «Esta reserva já não pode ser alterada.»                                            |
| Pendente expirada ao confirmar                | 422 «A reserva expirou. Crie uma nova.»                                                 |
| Não compareceu antes da hora permitida        | 422 «Só pode marcar a não comparência a partir de HH:MM.»                               |
| Reserva de outra delegação                    | 404 (fora do âmbito, R19)                                                               |
| Bloqueio de BD (deadlock / timeout)           | repetir a transacção até 3 vezes; depois 503 «Tente novamente.»                         |
| Falha no envio de email                       | reserva mantém-se; falha registada no log (sem dados pessoais) e visível no histórico   |

## 12. Critérios de aceitação

- [ ] CA-01 - Dado uma categoria com 2 viaturas disponíveis e 2 reservas confirmadas sobrepostas, quando crio uma terceira no mesmo período, então é recusada.
- [ ] CA-02 - Dado a margem de 2 h, quando uma reserva termina às 10:00 e outra para a mesma última viatura começa às 11:00, então a segunda é recusada; às 12:00 é aceite.
- [ ] CA-03 - Dado duas reservas simultâneas para a última viatura, quando gravadas em paralelo, então só uma é aceite.
- [ ] CA-04 - Dado uma pendente com prazo de 24 h, quando o prazo passa, então deixa de ocupar disponibilidade e a tarefa marca-a cancelada (expirada) sem penalização.
- [ ] CA-05 - Dado uma reserva por modelo, quando todas as viaturas desse modelo estão ocupadas mas há outras da categoria, então a reserva por modelo é recusada e a por categoria aceite.
- [ ] CA-06 - Dado uma viatura em manutenção ou abatida, então não conta na frota disponível.
- [ ] CA-07 - Dado um cliente bloqueado, quando tento criar uma reserva, então é recusada com o motivo.
- [ ] CA-08 - Dado um cliente com documento expirado, quando confirmo, então é recusado e a reserva fica pendente.
- [ ] CA-09 - Dado uma confirmação, então a reserva guarda linhas, totais, caução e item de preço; alterar o tarifário depois não muda a reserva.
- [ ] CA-10 - Dado uma confirmada, quando altero as datas, então o preço é recalculado com os preços actuais; quando altero só as notas, não.
- [ ] CA-11 - Dado o Agente de Balcão com limite de 5%, quando aplica 10%, então é recusado; com 5% e justificação é aceite e auditado.
- [ ] CA-12 - Dado cancelamento grátis até 24 h antes e 20% depois, quando cancelo a 10 h do levantamento, então a penalização é 20% do total; a 48 h é 0.
- [ ] CA-13 - Dado uma confirmada, quando marco não compareceu antes de levantamento + tolerância, então é recusado; depois é aceite com a penalização configurada.
- [ ] CA-14 - Dado um Agente de Balcão da delegação A, quando acede a uma reserva da delegação B, então a reserva não lhe é visível (404, R19).
- [ ] CA-15 - Dado uma reserva confirmada, então o cliente recebe email de confirmação; ao cancelar, email de cancelamento.
- [ ] CA-16 - Dado antecedência máxima de 365 dias, quando reservo para daqui a 400 dias, então é recusado.
- [ ] CA-17 - Dado devolução noutra delegação sem o extra correspondente, então o sistema avisa mas permite gravar.

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                            | Resultado esperado                              |
| ---- | ------- | ------------------------------------------------------------------ | ----------------------------------------------- |
| T-01 | unit    | Cálculo de ocupação máxima por varrimento de intervalos            | Pico correcto, limites abertos/fechados         |
| T-02 | feature | Disponibilidade por categoria e por modelo (CA-01, CA-05, CA-06)   | Aceita / recusa                                 |
| T-03 | feature | Margem entre alugueres (CA-02)                                     | Recusa às 11:00, aceita às 12:00                |
| T-04 | feature | Concorrência: processos paralelos na última viatura (CA-03)        | Exactamente 1 aceite                            |
| T-05 | feature | Expiração de pendentes (CA-04)                                     | Cancelada, expirada, sem penalização            |
| T-06 | feature | Elegibilidade na criação e na confirmação (CA-07, CA-08)           | 422 com motivos                                 |
| T-07 | feature | Fotografia do preço e recálculo (CA-09, CA-10)                     | Snapshot estável; recálculo só quando aplicável |
| T-08 | feature | Limites de desconto por papel (CA-11)                              | 422 / aceite e auditado                         |
| T-09 | feature | Penalizações de cancelamento e não comparência (CA-12, CA-13)      | Valores correctos                               |
| T-10 | feature | Isolamento por delegação e permissões (CA-14)                      | 403                                             |
| T-11 | feature | Emails em fila (CA-15)                                             | `Mail::assertQueued`                            |
| T-12 | feature | Antecedência e duração (CA-16)                                     | 422                                             |
| T-13 | feature | Viatura atribuída: sobreposição e estado (RN-06)                   | 422                                             |
| T-14 | feature | Transições inválidas e finais imutáveis (RN-20)                    | 422                                             |
| T-15 | feature | Numeração única por delegação e ano (RN-19)                        | Sequência sem repetidos                         |
| T-16 | arch    | Reservations só usa Actions públicas de Fleet, Customers e Pricing | Sem imports de Domain alheio                    |
