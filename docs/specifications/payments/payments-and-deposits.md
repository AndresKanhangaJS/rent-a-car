# Pagamentos - Pagamentos, Cauções, Reembolsos e Valores em Dívida

- **Estado:** Implementada
- **Versão / data:** 1.2, 2026-12-18 (aprovada pelo product owner, incluindo todas as propostas Y1 a Y13; 1.1 acrescenta o modelo de dados da implementação; 1.2 acrescenta RN-13 e RN-14 e a segregação de funções, aprovadas pelo product owner depois das revisões de segurança e de BD)
- **Módulos:** `Payments` (novo). Depende de `Organization` (delegações), `Customers` (cliente, `CustomerDirectory`), `Reservations` (reserva, pré-pagamento, penalizações, por Actions públicas), `Rentals` (contrato, caução registada no check-out, total apurado, por Actions públicas e eventos), `Pricing` (moedas e casas decimais), `Identity`, `Audit`. Será usado por `Billing` (documentos fiscais dos pagamentos) e `Reporting`.
- **Dúvidas em aberto:** todas as propostas aprovadas pelo product owner em 2026-12-18; a menção do comprovativo (Y1) ainda deve ser confirmada com o consultor fiscal antes de entrar em produção
    - ✅ Y1 - **Documento entregue ao cliente:** em Angola, o recibo e a factura-recibo são documentos fiscais que só podem sair de software certificado (ADR 007, skill `agt-invoicing`), e o Billing ainda não existe. Proposta: nesta fase o Payments regista os movimentos e imprime um **comprovativo interno de pagamento**, com a menção «Documento interno. Não serve de recibo nem de factura.»; o documento fiscal fica para o Billing, que lerá os pagamentos registados. A confirmar também com o consultor fiscal.
    - ✅ Y2 - **Caução:** que movimentos existem? Proposta: «recebida» (no check-out, com forma e referência), «devolvida» (total ou parcial) e «utilizada» (parte da caução abate o saldo em dívida do contrato). A pré-autorização de cartão fica registada como forma «cartão (pré-autorização)», sem integração com o banco ou o TPA; a libertação regista-se como devolução.
    - ✅ Y3 - **Acerto no fecho do contrato:** proposta: saldo = total do contrato menos pagamentos já feitos (incluindo o pré-pagamento da reserva). No fecho, o Balcão escolhe: usar a caução para abater o saldo (até ao valor da caução, só na mesma moeda) e devolver o resto, ou receber o saldo e devolver a caução inteira. Se a caução não chegar, fica valor em dívida do cliente. Reter a caução com danos ainda por avaliar fica pendente até à avaliação.
    - ✅ Y4 - **Pré-pagamento da reserva (R7):** proposta: regista-se como pagamento ligado à reserva; passa para o contrato quando a reserva é convertida. A falta de pré-pagamento continua a não bloquear a confirmação, mas a reserva mostra «pré-pagamento em falta». Se a reserva for cancelada, o valor pago fica como crédito do cliente até ser reembolsado ou usado.
    - ✅ Y5 - **Penalizações de reservas (R6, RN-17):** proposta: a penalização gravada passa a valor em dívida do cliente e pode ser paga como qualquer outro; abate primeiro ao pré-pagamento da própria reserva, se existir.
    - ✅ Y6 - **Formas de pagamento:** proposta: numerário, cartão (TPA), cartão (pré-autorização, só caução), transferência bancária, Multicaixa Express e cheque. Lista fixa nesta fase; a referência é obrigatória excepto em numerário.
    - ✅ Y7 - **Moeda:** proposta: nesta fase só se recebe na moeda do documento (contrato, reserva ou penalização). Receber noutra moeda com câmbio registado (ADR 006) fica para uma versão seguinte.
    - ✅ Y8 - **Reembolsos:** proposta: devolver a caução é do Balcão; reembolsar pagamentos (crédito do cliente, valor pago a mais, pré-pagamento de reserva cancelada) exige `payments.refunds.create` (Gestor de Delegação e Financeiro), com motivo.
    - ✅ Y9 - **Correcção de erros:** proposta: um movimento nunca se edita nem se apaga. Um movimento errado anula-se com motivo (`payments.entries.void`, Gestor e Financeiro), no próprio dia; depois disso corrige-se com o movimento contrário (reembolso).
    - ✅ Y10 - **Valores em dívida e bloqueio:** proposta: a ficha do cliente e o check-out mostram o saldo em dívida em todas as delegações; não há bloqueio automático. O gestor pode bloquear o cliente com o motivo «Pagamentos em atraso», que já existe em Clientes.
    - ✅ Y11 - **Clientes empresa a crédito:** proposta: um contrato de empresa pode fechar com saldo em dívida (conta corrente), como qualquer outro. Prazos de pagamento, limites de crédito e extractos ficam para o Billing.
    - ✅ Y12 - **Caixa:** proposta: lista diária de movimentos por delegação, forma e utilizador, com totais (para conferir o numerário e o TPA no fim do dia). Abertura e fecho formal de caixa, com contagem e diferenças, ficam fora desta versão.
    - ✅ Y13 - **Numeração:** proposta: `<código da delegação>-PG-<ano>-<sequência>` por delegação e ano, como contratos e reservas. É uma numeração interna, não fiscal.

## 1. Objectivo

Registar todo o dinheiro que entra e sai por causa de reservas e contratos (pré-pagamentos, pagamentos, cauções, devoluções e reembolsos), conhecer o saldo de cada contrato, reserva e cliente, e deixar os pagamentos prontos para o Billing emitir os documentos fiscais.

## 2. Contexto de negócio

- Hoje a caução fica só registada no contrato (Contratos C10) e o fecho apura o total sem saldo (Contratos C16). As penalizações das reservas são só valores devidos (Reservas R6, RN-17) e o pré-pagamento é só um indicador (Reservas R7, RN-18).
- Operação de balcão em várias delegações, com numerário, TPA e transferências. O mesmo cliente pode ter contratos em várias delegações.
- Sem integração com bancos, TPA ou gateways nesta fase: o funcionário regista o que recebeu ou devolveu, com a referência do comprovativo.
- Sem documentos fiscais nesta fase (ADR 007): só comprovativos internos claramente identificados (Y1).
- Fora de âmbito: facturas, recibos e notas de crédito fiscais (Billing), câmbio (Y7), integração com TPA, bancos e gateways, abertura e fecho formal de caixa (Y12), portal do cliente, cobranças automáticas e lembretes.

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                   |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Registar um pagamento de um contrato, de uma reserva (pré-pagamento) ou de uma penalização: forma, valor, referência, data e hora, observação (Y4, Y5, Y6). |
| RF-02 | Registar a caução recebida no check-out a partir do registo do contrato (evento de Rentals), sem pedir os dados outra vez (C10, Y2).                        |
| RF-03 | Devolver a caução, total ou parcialmente, com forma e referência (Y2).                                                                                      |
| RF-04 | Usar parte ou toda a caução para abater o saldo do contrato (Y3).                                                                                           |
| RF-05 | Acerto no fecho: mostrar total, pagamentos, saldo e caução, e propor usar a caução ou receber o saldo (Y3).                                                 |
| RF-06 | Reembolsar crédito do cliente (valor pago a mais, pré-pagamento de reserva cancelada) com motivo e aprovação (Y8).                                          |
| RF-07 | Anular um movimento errado no próprio dia, com motivo (Y9).                                                                                                 |
| RF-08 | Saldo por contrato, por reserva e por cliente (todas as delegações), com a lista de movimentos (Y10).                                                       |
| RF-09 | Imprimir o comprovativo interno de cada movimento, com a menção de documento não fiscal (Y1).                                                               |
| RF-10 | Lista diária de movimentos por delegação, com filtros (data, forma, utilizador, tipo) e totais por forma e moeda (Y12).                                     |
| RF-11 | Listagem de valores em dívida por delegação (contratos fechados e penalizações com saldo), paginada e ordenável.                                            |
| RF-12 | Actions públicas para outros módulos: saldo de um contrato, de uma reserva e de um cliente; movimentos de um contrato (para o Billing).                     |

## 4. Requisitos não funcionais

- **Volumes:** cerca de 1.000 viaturas e 20+ delegações; centenas de movimentos por dia. Listagens paginadas; saldos por agregação indexada (sem N+1).
- **Integridade:** dinheiro em unidades mínimas + moeda (ADR 006); movimentos imutáveis (Y9); numeração sem repetições em concorrência (ADR 003); saldos calculados a partir dos movimentos, nunca guardados à mão.
- **Concorrência:** dois pagamentos simultâneos do mesmo contrato não podem usar a mesma caução duas vezes nem devolver mais do que foi recebido (bloqueio da linha do contrato ou da caução, ADR 003).
- **Auditoria:** `LogsActivity`; anulações e reembolsos com autor, motivo e valores.
- **Segurança:** isolamento por delegação (ADR 004) com a excepção do saldo do cliente (só o total por delegação, sem detalhes de outras delegações a quem não tem acesso).

## 5. Regras de negócio

| ID    | Regra                                                                                                                                                                                                    | Fonte                                          |
| ----- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------- |
| RN-01 | Cada movimento pertence à delegação onde foi registado e indica o documento a que se refere (contrato, reserva ou penalização de reserva) e o cliente.                                                   | ADR 004                                        |
| RN-02 | Tipos de movimento: pagamento, reembolso, caução recebida, caução devolvida, caução utilizada.                                                                                                           | Y2, Y8                                         |
| RN-03 | Só na moeda do documento; valor > 0.                                                                                                                                                                     | Y7, ADR 006                                    |
| RN-04 | Saldo do contrato = total apurado (ou o total previsto da cotação enquanto não fechou) - pagamentos + reembolsos - caução utilizada - pré-pagamentos transferidos da reserva.                            | Y3, Y4, C16                                    |
| RN-05 | Caução disponível = recebida - devolvida - utilizada; nunca negativa. A caução utilizada não pode passar o saldo do contrato.                                                                            | Y2, Y3                                         |
| RN-06 | Pré-pagamento da reserva passa para o contrato na conversão; em reserva cancelada ou não comparência abate primeiro a penalização e o resto fica como crédito do cliente.                                | Y4, Y5                                         |
| RN-07 | Movimentos são imutáveis; anulação só no próprio dia (hora de Luanda), com motivo e permissão; depois, só o movimento contrário.                                                                         | Y9                                             |
| RN-08 | Reembolsos de pagamentos exigem `payments.refunds.create` e motivo; a devolução da caução não.                                                                                                           | Y8                                             |
| RN-09 | Referência obrigatória excepto em numerário.                                                                                                                                                             | Y6                                             |
| RN-10 | O comprovativo é interno e diz-o expressamente; não substitui recibo nem factura.                                                                                                                        | Y1, ADR 007                                    |
| RN-11 | Valores em dívida não bloqueiam automaticamente reservas nem contratos; são mostrados como aviso.                                                                                                        | Y10                                            |
| RN-12 | Numeração `<delegação>-PG-<ano>-<sequência>` por delegação e ano.                                                                                                                                        | Y13                                            |
| RN-13 | O total pago de um documento (pagamentos menos reembolsos) nunca fica negativo: reembolsa-se no máximo o crédito e o que foi pago; um pagamento já reembolsado só se anula depois de anular o reembolso. | Revisão de segurança, product owner 2026-12-18 |
| RN-14 | A caução recebida no check-out não se anula; corrige-se com uma devolução de caução.                                                                                                                     | Revisão de segurança, product owner 2026-12-18 |

## 6. Fluxos operacionais

1. **Pré-pagamento:** na reserva confirmada, «Registar pagamento» → forma, valor, referência → movimento + comprovativo. A reserva mostra o pago e o que falta.
2. **Check-out:** o contrato regista a caução (Contratos C10) → Rentals emite o evento → Payments cria o movimento «caução recebida» com a forma e a referência do contrato.
3. **Durante o contrato:** pagamentos adicionais (por exemplo, prolongamento) no painel de pagamentos do contrato.
4. **Fecho:** o contrato fechado mostra total, pagos, saldo e caução disponível → o Balcão usa a caução para abater e devolve o resto, ou recebe o saldo e devolve a caução → comprovativos.
5. **Danos por avaliar:** a caução pode ficar retida (sem devolução) até o gestor avaliar; o fecho do contrato continua a seguir as regras de Contratos.
6. **Cancelamento ou não comparência:** a penalização é valor em dívida; o pré-pagamento abate-a; o resto fica crédito e pode ser reembolsado (Y8).
7. **Fim do dia:** lista diária por forma e utilizador para conferir numerário e TPA.

Estados do movimento: `valid` → `voided` (anulação no próprio dia). Não há outros.

## 7. Modelo de dados

| Tabela              | Colunas principais                                                                                                                                                                                                                                                                           | Índices                                                                                                                                            | Relações                                                               |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `payment_accounts`  | id, **branch_id**, return_branch_id? (contratos: devolução prevista ou real), customer_id, kind (contract/reservation/penalty), contract_id? (único), reservation_id?, number (do documento), currency, amount (valor devido), final, paid, applied, deposit_held, balance, datetimes        | unique(contract_id); unique(kind, reservation_id); (customer_id, final); (branch_id, final, balance); (return_branch_id, final, balance)           | branches ×2, customers, rental_contracts, reservations, currencies     |
| `payment_entries`   | id, **branch_id**, account_id, number, type (payment/refund/deposit_in/deposit_out/deposit_applied), status (valid/voided), customer_id, contract_id?, reservation_id?, method?, amount (> 0), currency, reference?, notes?, received_at, created_by, voided_at/by?, void_reason?, datetimes | unique(number); (contract_id, status); (reservation_id, status); (customer_id, status); (branch_id, received_at); (branch_id, method, received_at) | branches, customers, rental_contracts, reservations, currencies, users |
| `payment_sequences` | branch_id, year, last_number                                                                                                                                                                                                                                                                 | primary(branch_id, year)                                                                                                                           | branches                                                               |

- Uma conta por documento. O valor devido vem dos eventos de Rentals (`RentalAmountDue`: total previsto no check-out e no prolongamento, total apurado no check-in e na avaliação, `final` no fecho) e de Reservations (`ReservationEnded`: penalização). O pré-pagamento abre a conta da reserva; no check-out essa conta passa a ser a do contrato (RN-06), sem copiar movimentos. Uma penalização noutra moeda fica numa conta `penalty` própria (Y7).
- Os totais (`paid`, `applied`, `deposit_held`, `balance`) nunca se escrevem à mão: são recalculados a partir dos movimentos válidos sempre que um muda, com a conta bloqueada (RN-04, RN-05, ADR 003).
- Em `payment_entries` a ligação ao documento é sempre `account_id` (os pré-pagamentos de uma reserva convertida continuam com `contract_id` vazio). `contract_id` e `reservation_id` são cópias para consulta, sem chave estrangeira, para não inverter a ordem de bloqueio do ADR 003. Quem ler os pagamentos de um contrato (Billing) lê-os pela conta.
- CHECK na BD: `balance = amount - paid - applied`, `paid >= 0`, `deposit_held >= 0`.
- A caução recebida vem do evento `RentalCheckedOut`, com a forma e a referência do check-out. As formas de caução do contrato passam a ser as de Y6 e a referência é obrigatória excepto em numerário (RN-09).
- `deposit_applied` abate o contrato e consome a caução, sem dinheiro a entrar.
- Pré-pagamento transferido (RN-06): os movimentos da reserva passam a contar no contrato pela ligação `reservation_id` do contrato (não se duplicam movimentos).
- CHECKs: tipo e estado válidos; `amount > 0`; pelo menos um de `contract_id` ou `reservation_id`; tipos de caução só com `contract_id`; anulado com motivo, autor e data; método obrigatório excepto em `deposit_applied`.

## 8. Endpoints / páginas

| Método | Rota                                            | Descrição                                                   | Permissão                 |
| ------ | ----------------------------------------------- | ----------------------------------------------------------- | ------------------------- |
| GET    | `/payments`                                     | Lista diária e filtros por delegação (RF-10)                | `payments.entries.view`   |
| GET    | `/payments/debts`                               | Valores em dívida (RF-11)                                   | `payments.entries.view`   |
| POST   | `/payments/contracts/{contract}`                | Pagamento, devolução ou utilização da caução de um contrato | `payments.entries.create` |
| POST   | `/payments/reservations/{reservation}`          | Pré-pagamento ou pagamento da penalização                   | `payments.entries.create` |
| POST   | `/payments/{entry}/refund`                      | Reembolso de crédito                                        | `payments.refunds.create` |
| POST   | `/payments/{entry}/void`                        | Anulação no próprio dia                                     | `payments.entries.void`   |
| GET    | `/payments/{entry}/print`                       | Comprovativo interno                                        | `payments.entries.view`   |
| -      | Painéis em contrato, reserva e ficha do cliente | Saldo e movimentos                                          | `payments.entries.view`   |

## 9. Permissões

| Permissão                 | Papéis                                                               | Âmbito                                             |
| ------------------------- | -------------------------------------------------------------------- | -------------------------------------------------- |
| `payments.entries.view`   | Agente de Balcão, Gestor de Delegação, Direcção, Financeiro, Auditor | delegação (Direcção, Financeiro e Auditor: global) |
| `payments.entries.create` | Agente de Balcão, Gestor de Delegação, Financeiro                    | delegação (Financeiro: global)                     |
| `payments.refunds.create` | Gestor de Delegação, Financeiro                                      | delegação (Financeiro: global)                     |
| `payments.entries.void`   | Gestor de Delegação, Financeiro                                      | delegação (Financeiro: global)                     |

A Central de Reservas não regista pagamentos nesta fase (proposta; o pré-pagamento é recebido no balcão).

O Administrador de Sistema só vê pagamentos (segregação de funções, product owner 2026-12-18). A Direcção não regista pagamentos, mas a caução do check-out que fizer fica registada, porque faz parte do check-out (Contratos C10).

## 10. Validações

| Campo       | Regras                                                                                                            |
| ----------- | ----------------------------------------------------------------------------------------------------------------- |
| type        | do enum; coerente com o documento (caução só em contrato em curso, devolvido ou fechado)                          |
| method      | da lista (Y6); obrigatório excepto em caução utilizada                                                            |
| amount      | inteiro > 0 em unidades mínimas, até `Amount::MAX`; caução devolvida ou utilizada ≤ disponível; utilizada ≤ saldo |
| currency    | igual à do documento (Y7)                                                                                         |
| reference   | obrigatória excepto em numerário; até 100 caracteres                                                              |
| received_at | entre o início do dia e agora (hora de Luanda); sem datas futuras                                                 |
| void_reason | obrigatório, até 500; só no próprio dia                                                                           |
| documento   | da delegação do utilizador; contrato ou reserva acessível pela Policy                                             |

## 11. Tratamento de erros

| Situação                                      | Comportamento / mensagem                                               |
| --------------------------------------------- | ---------------------------------------------------------------------- |
| Devolver mais caução do que a disponível      | 422 «A caução disponível é X.»                                         |
| Utilizar caução acima do saldo                | 422 «O saldo do contrato é X.»                                         |
| Moeda diferente da do documento               | 422 «Este documento é em X.»                                           |
| Anular movimento de outro dia                 | 422 «Só se anulam movimentos do próprio dia. Registe um reembolso.»    |
| Documento de outra delegação                  | 404 (Policy e global scope)                                            |
| Dois pedidos simultâneos sobre a mesma caução | o segundo vê o saldo actualizado (bloqueio) e é recusado se não chegar |

## 12. Critérios de aceitação

- [x] CA-01 - Dado um contrato fechado com total 100.000 e pré-pagamento de 30.000 na reserva, quando se abre o contrato, então o saldo é 70.000.
- [x] CA-02 - Dado um check-out com caução de 50.000 em cartão, então existe o movimento «caução recebida» de 50.000 com a referência do contrato.
- [x] CA-03 - Dado saldo 70.000 e caução 50.000, quando se usa a caução, então o saldo fica 20.000 e a caução disponível 0; usar mais do que o saldo ou do que a caução é recusado.
- [x] CA-04 - Dado saldo 20.000 e caução 50.000, quando se usa 20.000 e se devolve 30.000, então saldo 0 e caução disponível 0.
- [x] CA-05 - Dados dois pedidos simultâneos a devolver 50.000 da mesma caução, então só um passa.
- [x] CA-06 - Dado um Agente de Balcão, quando tenta reembolsar ou anular, então é recusado; o gestor consegue com motivo.
- [x] CA-07 - Dado um movimento de ontem, quando se tenta anular, então é recusado.
- [x] CA-08 - Dada uma reserva cancelada com penalização 10.000 e pré-pagamento 30.000, então a dívida da penalização é 0 e o crédito do cliente é 20.000.
- [x] CA-09 - Dado um cliente com dívida noutra delegação, quando se faz o check-out, então aparece o aviso com o total, sem detalhes da outra delegação.
- [x] CA-10 - Dado um Agente de Balcão da delegação A, quando abre um movimento da delegação B, então recebe 404.
- [x] CA-11 - O comprovativo impresso tem a menção de documento interno e não fiscal.
- [x] CA-12 - Dada a lista diária, então os totais por forma e moeda batem com a soma dos movimentos válidos.

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                                        | Resultado esperado         |
| ---- | ------- | ------------------------------------------------------------------------------ | -------------------------- |
| T-01 | unit    | Cálculo de saldos (contrato, reserva, cliente) e caução                        | CA-01, CA-03, CA-04, CA-08 |
| T-02 | feature | Evento de check-out cria a caução recebida                                     | CA-02                      |
| T-03 | feature | Concorrência na devolução da caução (conta bloqueada; segundo pedido recusado) | CA-05                      |
| T-04 | feature | Permissões e isolamento por delegação                                          | CA-06, CA-10               |
| T-05 | feature | Anulação no próprio dia e noutro dia                                           | CA-07                      |
| T-06 | feature | Aviso de dívida no check-out                                                   | CA-09                      |
| T-07 | feature | Comprovativo e lista diária                                                    | CA-11, CA-12               |
