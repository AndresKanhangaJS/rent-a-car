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
- Implementação (Fase 4, `ReservationGuard`): linha `reservation_locks` por (delegação, categoria), sempre pela ordem categoria, reserva, viatura, sequência. Confirmar e atribuir viatura relêem a categoria da reserva sob bloqueio e repetem se mudou. A leitura de ocupação é bloqueante (`LOCK IN SHARE MODE`), por isso continua correcta mesmo dentro de uma transacção exterior. Espera máxima por bloqueio: 10 s nestas transacções.
- Contratos (Fase 5, `RentalLocking`): a ordem passa a ser categoria, contrato, reserva, viatura, sequência. Check-out, prolongamento e troca relêem as categorias sob bloqueio e repetem se mudaram. A leitura dos contratos em curso também é bloqueante. A espera de 10 s volta ao valor global no fim de cada transacção (commit ou rollback). Na BD, índices únicos funcionais garantem no máximo um contrato aberto ou em curso por reserva e uma viatura em no máximo um contrato em curso.
- Pagamentos (Fase 6, `Ledger`): a conta de pagamento (`payment_accounts`) entra depois do contrato e da reserva: categoria, contrato, reserva, viatura, conta, sequência. Os eventos de Rentals e Reservations são tratados na mesma transacção, com o documento já bloqueado. Os totais da conta (pago, caução disponível, saldo) recalculam-se a partir dos movimentos com a conta bloqueada, por isso dois pedidos simultâneos nunca usam a mesma caução duas vezes.
- Facturação (Fase 7): depois da conta de pagamento vêm a factura (ao emitir recibos e notas de crédito) e, por último, a série de documentos (`billing_series`), procurada sem bloqueio e bloqueada pela chave. A emissão corre na transacção do fecho ou do pagamento; a comunicação à AGT fica sempre fora dela.
- Risco aceite: uma mudança de estado da viatura na Frota (ex.: Disponível para manutenção) em paralelo com uma gravação de reserva não passa pelo bloqueio da categoria, por isso pode haver uma sobre-reserva pontual. Evitá-la obrigaria a Frota a tomar os bloqueios das reservas; a situação fica visível no mapa de disponibilidade.
- Chaves estrangeiras obrigatórias; índices compostos começando por `branch_id` nas tabelas operacionais.
- JSON apenas para dados sem necessidade de pesquisa/integridade.

## Riscos

Contenção de locks em picos de reservas — monitorizar e, se necessário, granularidade por categoria/dia.
