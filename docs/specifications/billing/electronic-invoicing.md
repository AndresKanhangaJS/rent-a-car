# Facturação - Facturação Electrónica AGT (Facturas, Recibos, Notas de Crédito e Comunicação à AGT)

- **Estado:** Aprovada; incremento A implementado (B e C por fazer)
- **Versão / data:** 1.0, 2026-12-19 (aprovada pelo product owner com todas as propostas F1 a F16; 1.0 acrescenta as notas da implementação do incremento A e as dúvidas F17 a F20)
- **Módulos:** `Billing` (novo). Depende de `Organization` (delegações), `Customers` (dados fiscais do cliente, `CustomerDirectory`), `Rentals` (totais do contrato fechado, `RentalRecords`, eventos), `Reservations` (penalizações), `Payments` (movimentos por conta, Actions públicas), `Pricing` (taxas de imposto com vigência, moedas), `Identity`, `Audit`. Será usado por `Reporting`.
- **Fontes legais e técnicas** (ADR 007; a skill `agt-invoicing` não é fonte legal):
    - Decreto Presidencial n.º 71/25, de 20 de Março (Regime Jurídico das Facturas): torna obrigatória a facturação electrónica.
    - Decreto Executivo n.º 683/25, de 22 de Agosto: estrutura de dados do software e modelo de facturação electrónica, com integração em JSON com a AGT e código QR na factura.
    - Documentação técnica da AGT «Facturação Electrónica» no Portal do Parceiro e no Quiosque AGT (`portaldoparceiro.minfin.gov.ao/doc-agt/faturacao-electronica/1/`): serviços `registarFactura`, `obterEstado`, `consultarFactura`, `listarFacturas`, `solicitarSerie`, `listarSeries` e `validarDocumento`, todos POST e síncronos; assinaturas RS256 em Base64URL; ambiente de homologação `sifphml.minfin.gov.ao`.
    - O que vem de fontes secundárias ou não foi possível ler no portal oficial está marcado `[validar]`. As páginas técnicas da AGT têm protecção anti-robô e não foi possível lê-las automaticamente (ver F2).
- **Dúvidas em aberto:** F1 a F16 aprovadas pelo product owner em 2026-12-19 (✅). F2 e F3 continuam a depender de entregas do product owner (documentação oficial, registo e credenciais) e bloqueiam o incremento B. F4, F6 a F10, F12 e F14 ainda devem ser confirmadas com o consultor fiscal antes da produção. F17 a F20 são novas, da implementação; ⛔ = bloqueia a parte indicada.
    - ✅ F1 - **Emitente:** a empresa é uma só pessoa colectiva (um NIF) para todas as delegações? Proposta: sim. Os dados fiscais do emitente (NIF, firma, morada da sede, regime de IVA, capital social e conservatória, se aplicável) são configurados pela sede no Billing, com auditoria. Cada documento mostra também a delegação que o emitiu. _Bloqueia tudo._
    - ✅ F2 - **Documentação técnica oficial:** preciso da versão em vigor da especificação dos serviços de facturação electrónica (o documento técnico da AGT, referido como DS-120 em fontes secundárias) e do texto do Decreto Executivo n.º 683/25. Pedido: descarregar do Portal do Parceiro e colocar em `docs/specifications/billing/sources/` (PDF ou HTML guardado no browser). As fontes secundárias mostram exemplos inconsistentes (versões de schema 1.2 e 2.0, tamanho de assinatura fixo e variável). _Bloqueia o incremento B (comunicação à AGT); não bloqueia o incremento A._
    - ✅ F3 - **Registo do software e chaves:** a AGT pede o registo do software de facturação, com a chave pública do produtor (a chave privada do software é nossa e assina `softwareInfoDetail`), e disponibiliza ao emitente, no Portal do Contribuinte, a chave para assinar documentos e pedidos. Quem trata do registo como produtor de software e do acesso ao ambiente de homologação (credenciais do emitente de teste)? Proposta: o product owner trata do registo e entrega as credenciais de homologação; eu preparo o par de chaves do software e o procedimento de instalação (ficheiros fora do repositório e da BD). _Bloqueia os testes em homologação do incremento B._
    - ✅ F4 - **Que documento emitir em cada momento** (a confirmar com o consultor fiscal). Proposta:
        - No fecho do contrato: **Factura (FT)** com as linhas do apuramento (aluguer, extras, km, combustível, atraso, danos, ajustes).
        - Penalização de reserva (cancelamento, não comparência): **Factura (FT)** da penalização.
        - Cada pagamento recebido para um documento já facturado: **Recibo (RC)** que liquida a factura.
        - Pagamentos recebidos antes da factura (pré-pagamento da reserva, pagamentos durante o aluguer): ficam como adiantamento e, quando a factura é emitida no fecho, emite-se o recibo desses valores. O tratamento fiscal dos adiantamentos (factura de adiantamento ou factura-recibo no momento do pagamento) tem de ser confirmado pelo consultor; até lá não se emite documento fiscal no momento do adiantamento.
        - Venda paga de uma só vez ao balcão (sem contrato), se existir: **Factura-Recibo (FR)**. Hoje não existe esse fluxo, por isso fica fora.
        - A caução não é facturada (é garantia). Quando é **utilizada** para abater o saldo, passa a pagamento e gera recibo.
        - _Bloqueia a geração automática de documentos no incremento A._
    - ✅ F5 - **Correcções:** proposta: documento emitido nunca se altera. Erro de valor ou devolução de valor facturado faz-se por **Nota de Crédito (NC)** que referencia a factura e as linhas, com motivo. Valor a mais faz-se por **Nota de Débito (ND)**, só se o consultor a aceitar; senão nova factura. Permissão própria (F11).
    - ✅ F6 - **Anulação:** proposta: anular um documento (estado «anulado», com motivo) só antes de ser comunicado à AGT ou dentro do prazo e das regras que a especificação técnica definir `[validar operação de anulação, prazos e efeito na AGT]`. Depois disso, só por nota de crédito.
    - ✅ F7 - **Séries:** proposta: uma série por delegação, tipo de documento e ano (ex.: `LDA2027` para a delegação LDA, tipo FT, ano 2027), pedida à AGT pelo serviço `solicitarSerie` e só utilizável depois de aprovada. O formato do número do documento segue o SAF-T (AO), `<tipo> <série>/<número>` (ex.: `FT LDA2027/1`), com 8 a 60 caracteres `[validar formato exacto e regras do código de série]`.
    - ✅ F8 - **Contingência (AGT indisponível):** proposta: o documento é emitido e assinado localmente, entregue ao cliente com o código QR, e fica em fila para envio com tentativas automáticas. A AGT marca como «válido com penalização» (indicador P) o documento enviado com mais de 24 horas de atraso sem contingência aprovada; por isso há alerta para a Direcção Financeira a partir de 12 horas de atraso `[validar regra das 24 horas e o procedimento formal de contingência]`.
    - ✅ F9 - **Isenções de IVA:** proposta: tabela de motivos de isenção (código AGT e texto legal) com vigência, gerida pela sede. Isenção por cliente (embaixadas, ONG, Preços P17) marcada na ficha do cliente com o motivo, e aplicada às linhas no momento da emissão. A lista de códigos em vigor vem da documentação oficial `[validar]`.
    - ✅ F10 - **Arredondamento:** proposta: manter o cálculo por linha, half-up, já usado em Preços (RN de Preços, ADR 006), e somar as linhas. `[validar com a especificação técnica se o imposto se arredonda por linha ou por taxa no total]`.
    - ✅ F11 - **Permissões:** proposta na secção 9. Emissão automática (fecho, penalização, recibos) não pede permissão própria além da acção que a provoca; notas de crédito e anulações são do Gestor de Delegação e do Financeiro; séries, emitente e SAF-T são do Financeiro.
    - ✅ F12 - **Moeda:** proposta: documentos fiscais só em AOA nesta fase. Contratos noutra moeda (Preços P15) não são facturados automaticamente e ficam numa lista «a facturar manualmente» até haver regra de câmbio aprovada (ADR 006) `[validar se a AGT aceita documentos em moeda estrangeira e com que campos]`.
    - ✅ F13 - **Ambiente:** proposta: configuração `billing.agt_environment` = `homologation` ou `production`, e `billing.agt_enabled` (desligada por defeito, ADR 007). Em homologação os documentos levam a menção «Documento emitido em ambiente de testes. Sem validade fiscal.». Produção só com aprovação explícita e depois da certificação.
    - ✅ F14 - **Enquadramento e prazos:** a empresa é Grande Contribuinte? As fontes indicam obrigatoriedade desde 1 de Janeiro de 2026 para Grandes Contribuintes e fornecedores do Estado, e a partir de 1 de Janeiro de 2027 para todos os sujeitos passivos dos regimes Geral e Simplificado de IVA (comunicado AGT de 2 de Outubro de 2026, segundo fonte secundária) `[validar]`. Não bloqueia a implementação, mas define a data limite.
    - ✅ F15 - **SAF-T (AO):** a exportação do ficheiro SAF-T de facturação por período continua a ser exigida na certificação? Proposta: sim, no incremento C, conforme o schema oficial `[validar versão do schema]`.
    - ✅ F16 - **Contratos de longa duração (Contratos C5):** proposta: nesta fase factura-se só no fecho. Facturação periódica (mensal) fica para uma versão seguinte.
    - F17 - **Imposto das penalizações de reserva:** a penalização (cancelamento, não comparência) é sujeita a IVA ou é indemnização fora do âmbito? Sem resposta não se emite a factura com um imposto presumido: as penalizações ficam em «a facturar manualmente» (RF-04). A confirmar com o consultor fiscal.
    - F18 - **Descontos e linhas negativas:** o apuramento pode ter ajustes negativos (descontos). Proposta: a factura leva o desconto na linha (campo próprio do SAF-T) em vez de uma linha negativa, conforme a especificação técnica `[validar]`. Até lá estes contratos ficam em «a facturar manualmente».
    - F19 - **Nota de crédito e saldo em Pagamentos:** a NC reduz o valor por liquidar da factura no Billing, mas o valor em dívida em Pagamentos continua a vir do total do contrato. Proposta: Pagamentos ouve um evento `CreditNoteIssued` do Billing e reduz o valor devido da conta (nova coluna `credited`, nova migration). Alteração estrutural em Pagamentos: aguarda aprovação.
    - F20 - **Isenção por cliente (F9):** aplicar a isenção só na factura deixaria o contrato e a conta com o imposto. Proposta: a isenção do cliente entra no cálculo do preço (Preços P17), para o contrato já sair sem imposto; o Billing só copia o motivo. Nesta versão só há isenções por código de imposto de taxa 0.

## 1. Objectivo

Emitir os documentos fiscais do negócio (facturas, recibos e notas de crédito) a partir dos contratos, penalizações e pagamentos já registados, com numeração por série, assinatura e encadeamento, código QR e comunicação electrónica à AGT, preparado desde já para o ambiente de homologação da AGT e para a certificação do software (ADR 007).

## 2. Contexto de negócio

- O fecho do contrato apura o total com linhas e imposto (Contratos C16, `RentalRecords`). Os pagamentos, cauções e penalizações estão registados em Payments, com comprovativos internos não fiscais (Pagamentos Y1).
- Em Angola os documentos fiscais só podem sair de software certificado e, no regime de facturação electrónica, têm de ser comunicados à AGT em JSON, assinados, com código QR na representação impressa (DP 71/25, DE 683/25).
- O sistema tem 20+ delegações e o mesmo cliente pode ter documentos em várias. O emitente é a empresa (F1).
- Entrega em três incrementos, cada um com testes e revisão próprios:
    - **A - Núcleo fiscal:** emitente, séries, numeração, documentos imutáveis com snapshot, cálculo de impostos, assinatura e encadeamento, notas de crédito, anulação, impressão com QR, emissão a partir de contratos, penalizações e pagamentos.
    - **B - Comunicação AGT (homologação):** pedido de séries, envio de documentos, consulta de estado, contingência, registo de pedidos e respostas.
    - **C - SAF-T (AO) e certificação:** exportação SAF-T, relatórios de controlo e dossier de certificação.
- Fora de âmbito: facturação periódica de longa duração (F16), câmbio (F12), vendas avulsas ao balcão (F4), portal do cliente e envio automático por email, integração bancária, contabilidade.

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                     |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Configurar os dados fiscais do emitente e do software (número de certificação, versão), com auditoria (F1).                                                   |
| RF-02 | Gerir séries por delegação, tipo de documento e ano: pedir, ver o estado (pedida, activa, esgotada, encerrada) e o último número (F7).                        |
| RF-03 | Emitir Factura (FT) no fecho do contrato, a partir das linhas do apuramento, sem pedir dados outra vez (F4).                                                  |
| RF-04 | Emitir Factura (FT) de penalização de reserva (F4).                                                                                                           |
| RF-05 | Emitir Recibo (RC) por cada pagamento que liquida uma factura, e no momento da factura para os adiantamentos já recebidos (F4).                               |
| RF-06 | Emitir Nota de Crédito (NC) total ou parcial sobre uma factura, com motivo e linhas de origem (F5).                                                           |
| RF-07 | Anular um documento dentro das regras (F6), com motivo.                                                                                                       |
| RF-08 | Imprimir o documento e a segunda via, com as menções obrigatórias, o código QR e a indicação de via (original, duplicado, segunda via).                       |
| RF-09 | Assinar cada documento e encadeá-lo com o anterior da mesma série; verificar a cadeia de uma série a pedido.                                                  |
| RF-10 | Comunicar cada documento à AGT em fila, com tentativas, e mostrar o estado (por enviar, enviado, válido, válido com penalização, rejeitado) (F8).             |
| RF-11 | Listar documentos por delegação com filtros (tipo, série, data, cliente, estado AGT) e paginação; ficha do documento com linhas, pagamentos e histórico AGT.  |
| RF-12 | Painel de comunicação AGT: documentos por enviar, rejeitados e atrasados (mais de 12 horas), com reenvio manual.                                              |
| RF-13 | Gerir taxas de imposto (já em Preços) e motivos de isenção com vigência; isenção por cliente (F9).                                                            |
| RF-14 | Exportar SAF-T (AO) de facturação por período (incremento C, F15).                                                                                            |
| RF-15 | Actions públicas: documentos de um contrato, de um cliente e de uma conta de pagamento (para Rentals, Customers, Payments e Reporting).                       |
| RF-16 | Lista «a facturar manualmente» com os contratos que não podem ser facturados automaticamente (moeda, dados fiscais em falta, série inexistente), com a causa. |

## 4. Requisitos não funcionais

- **Volumes:** cerca de 1.000 viaturas e 20+ delegações; algumas centenas de documentos por dia. Listagens paginadas e indexadas.
- **Imutabilidade:** documento emitido e as suas linhas nunca são alterados nem apagados (sem `update` de campos fiscais, sem `delete`, sem soft delete). Só mudam os campos de estado AGT e de anulação, por caminhos próprios e auditados. Garantido no modelo e testado.
- **Numeração:** sequencial e sem saltos por série, atribuída dentro da transacção com bloqueio da linha da série (ADR 003); testada com concorrência.
- **Data e hora:** do servidor, em UTC, monotónica por série: a emissão falha se a hora for anterior à do último documento da série.
- **Comunicação AGT:** sempre fora da transacção da emissão (job em fila `afterCommit`), idempotente, com tentativas e registo de cada pedido e resposta. Indisponibilidade da AGT nunca impede a emissão (F8).
- **Segredos:** chaves privadas (software e emitente) em ficheiros do servidor fora do repositório e da BD, caminhos por variável de ambiente; nunca em logs. Pedidos registados sem credenciais.
- **Auditoria:** emissão, impressão e segunda via, anulação, nota de crédito, pedidos de série, alterações ao emitente e às isenções, exportação SAF-T (`activity('billing')`).
- **Disponibilidade:** a emissão não depende da internet (servidores on-premise, ADR 008); só o envio depende.

## 5. Regras de negócio

| ID    | Regra                                                                                                                                                                       | Fonte                                     |
| ----- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- |
| RN-01 | Documento emitido é imutável. Correcção por nota de crédito ou anulação, com motivo.                                                                                        | ADR 007, skill `agt-invoicing`, F5, F6    |
| RN-02 | O número é atribuído na emissão, na série activa da delegação, tipo e ano, sem saltos; série não aprovada pela AGT não emite em modo fiscal.                                | F7, serviço `solicitarSerie`              |
| RN-03 | Cada documento guarda cópia dos dados do emitente, do cliente, das linhas, das taxas e das isenções no momento da emissão.                                                  | skill `agt-invoicing`                     |
| RN-04 | A taxa de imposto é a que estava em vigor na data relevante (data de levantamento do contrato, como em Preços RN-09) e é lida da tabela de taxas; isenção exige motivo.     | Preços RN-09, ADR 006, F9                 |
| RN-05 | Cada documento é assinado (RS256) e encadeado com o hash do anterior da mesma série; a cadeia é verificável.                                                                | Documentação AGT, skill `agt-invoicing`   |
| RN-06 | A nota de crédito referencia a factura de origem; o total creditado por linha nunca excede o facturado menos o já creditado.                                                | F5                                        |
| RN-07 | Factura do contrato: uma por contrato fechado; não se emite segunda factura para o mesmo contrato enquanto a primeira não estiver anulada.                                  | F4                                        |
| RN-08 | Recibo: valor igual ao do pagamento; nunca liquida mais do que o saldo da factura; o anulamento do pagamento em Payments (mesmo dia) anula o recibo.                        | F4, Pagamentos Y9                         |
| RN-09 | Cliente sem NIF é «Consumidor final» só se o documento o permitir pelas regras da AGT `[validar limites]`; cliente empresa sem NIF não é facturado automaticamente (RF-16). | F4 `[validar]`                            |
| RN-10 | Documento em homologação leva menção de teste e nunca é tratado como fiscal; produção exige `billing.agt_enabled` e ambiente `production`.                                  | ADR 007, F13                              |
| RN-11 | Documento enviado à AGT fica com o estado da última resposta; rejeitado exige correcção por nota de crédito e nova emissão, nunca alteração.                                | F8, F5 `[validar tratamento da rejeição]` |
| RN-12 | Documentos fiscais só em AOA nesta fase.                                                                                                                                    | F12                                       |

## 6. Fluxos operacionais

**Fecho do contrato (automático):**

1. Rentals fecha o contrato e publica `RentalAmountDue` com `final = true` (evento já existente).
2. Payments actualiza a conta; depois Billing, dentro da mesma transacção (o `BillingServiceProvider` regista-se a seguir ao de Payments), verifica moeda, dados fiscais e série; se faltar algo, regista em «a facturar manualmente» (RF-16) e não falha o fecho.
3. Emite a FT: bloqueia a série, atribui o número, grava snapshot e linhas, calcula hash e assinatura, guarda a referência ao contrato.
4. Emite os recibos dos adiantamentos já recebidos na conta do contrato (F4).
5. Depois do commit, o job de envio comunica os documentos à AGT.

**Pagamento recebido (Payments):** Payments publica `PaymentEntryRecorded` (novo); se a conta tem factura emitida, Billing emite o RC (pagamentos e caução utilizada). Anulação do pagamento no próprio dia publica `PaymentEntryVoided` e Billing anula o RC (RN-08). Reembolsos e cauções recebidas ou devolvidas não geram documento.

**Estados do documento:** `issued` → `cancelled` (anulação, F6). Estado AGT, independente: `not_sent` → `sent` → `valid` | `valid_with_penalty` | `rejected`; `not_applicable` se a AGT estiver desligada.

**Séries:** `requested` → `active` (aprovada pela AGT) → `exhausted` ou `closed` (fim do ano). Sem AGT ligada, a série fica activa em modo de teste.

## 7. Modelo de dados

| Tabela                      | Colunas principais                                                                                                                                                                                                                                                                                                                                                                                                      | Índices                                                                                                                                  | Relações                                    |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| `billing_issuer`            | uma linha: nif, name, address, city, country, vat_regime, software_name, software_version, certificate_number, updated_by                                                                                                                                                                                                                                                                                               |                                                                                                                                          |                                             |
| `billing_series`            | branch_id, document_type, code, year, status, first_number, last_number, last_hash, last_issued_at, environment, agt_reference, requested_at, approved_at                                                                                                                                                                                                                                                               | unique (document_type, code, year, environment); (branch_id, document_type, year, status)                                                | branches                                    |
| `billing_documents`         | branch_id, series_id, document_type, number, document_no, issued_at, document_date, status, issuer snapshot (json), customer_id, customer_nif, customer_name, customer_address, currency, net_total, tax_total, gross_total, hash, previous_hash, signature, source_type, source_id, related_document_id, environment, agt_status, agt_request_id, agt_checked_at, cancel_reason, cancelled_at, cancelled_by, issued_by | unique (series_id, number); unique document_no; (branch_id, issued_at); (customer_id); (source_type, source_id); (agt_status, issued_at) | billing_series, branches, related (NC → FT) |
| `billing_document_lines`    | document_id, line_no, description, quantity, unit_price, net, tax_code, tax_rate_bp, tax_amount, gross, exemption_code, exemption_reason, origin_line_id (NC)                                                                                                                                                                                                                                                           | unique (document_id, line_no)                                                                                                            | billing_documents                           |
| `billing_receipt_items`     | receipt_id, invoice_id, payment_entry_id, amount                                                                                                                                                                                                                                                                                                                                                                        | (invoice_id); unique (payment_entry_id, receipt_id)                                                                                      | billing_documents (ambos)                   |
| `billing_tax_exemptions`    | code, description, legal_basis, valid_from, valid_to, is_active                                                                                                                                                                                                                                                                                                                                                         | (code, valid_from)                                                                                                                       |                                             |
| `billing_pending_documents` | source_type, source_id, branch_id, reason, created_at, resolved_at                                                                                                                                                                                                                                                                                                                                                      | unique (source_type, source_id); (branch_id, resolved_at)                                                                                | branches                                    |

- Dinheiro em unidades mínimas + `currency` (ADR 006); percentagens em pontos base.
- `billing_agt_requests` (registo de cada pedido e resposta da AGT) chega com o incremento B. A isenção por cliente fica para F20.
- CHECKs: totais não negativos; `gross_total = net_total + tax_total`; NC com `related_document_id`.
- Ordem de bloqueio (ADR 003): conta de pagamento → factura → série. A série é o último recurso bloqueado, a seguir à `payment_sequences`; procura-se sem bloquear e bloqueia-se pela chave (sem gap locks).

**Implementação do incremento A (2026-12-19):**

- Assinatura: RSA SHA-256 sobre `data;data e hora de emissão;número;total;hash anterior`; o resultado em Base64 é o hash do documento. Formato provisório até F2. A chave privada fica num ficheiro (`BILLING_SIGNING_KEY_PATH`, por defeito `storage/app/private/billing/`, fora do Git); em desenvolvimento `php artisan billing:generate-key`.
- Código QR e menções impressas provisórios até F2 (`QrCode`, página `billing/print`); o excerto do hash usa os caracteres 1, 11, 21 e 31.
- Recibos: imposto proporcional ao da factura; um recibo por pagamento, nunca acima do valor por liquidar; um pagamento nunca tem dois recibos válidos.
- Por fazer neste módulo: comunicação AGT e `billing_agt_requests` (incremento B), SAF-T (C), painel AGT (RF-12), Actions públicas para outros módulos e painéis de documentos no contrato e no cliente (RF-15).

## 8. Endpoints / páginas

| Método   | Rota                                         | Descrição                          | Permissão                     |
| -------- | -------------------------------------------- | ---------------------------------- | ----------------------------- |
| GET      | `/billing/documents`                         | Lista de documentos                | `billing.documents.view`      |
| GET      | `/billing/documents/{document}`              | Ficha do documento                 | `billing.documents.view`      |
| GET      | `/billing/documents/{document}/print`        | Impressão e segunda via            | `billing.documents.view`      |
| POST     | `/billing/documents/{document}/credit-notes` | Nota de crédito                    | `billing.credit_notes.create` |
| POST     | `/billing/documents/{document}/cancel`       | Anulação                           | `billing.documents.cancel`    |
| POST     | `/billing/documents/{document}/resend`       | Reenvio à AGT                      | `billing.agt.manage`          |
| GET      | `/billing/pending`                           | A facturar manualmente             | `billing.documents.view`      |
| POST     | `/billing/pending/{pending}/issue`           | Emitir depois de corrigida a causa | `billing.documents.issue`     |
| GET      | `/billing/agt`                               | Painel de comunicação AGT          | `billing.agt.manage`          |
| GET/POST | `/billing/series`                            | Séries e pedido de série           | `billing.series.manage`       |
| GET/PUT  | `/billing/settings`                          | Emitente e isenções                | `billing.settings.manage`     |
| GET      | `/billing/saft`                              | Exportação SAF-T (incremento C)    | `billing.saft.export`         |
| GET      | `/billing/chain/{series}`                    | Verificar a cadeia de uma série    | `billing.series.manage`       |

## 9. Permissões

| Permissão                     | Papéis (proposta F11)                                                          | Âmbito                                             |
| ----------------------------- | ------------------------------------------------------------------------------ | -------------------------------------------------- |
| `billing.documents.view`      | Balcão, Gestor de Delegação, Financeiro, Direcção, Auditor, Agente de Reservas | Delegação (Financeiro, Direcção e Auditor: global) |
| `billing.documents.issue`     | Balcão, Gestor de Delegação, Financeiro                                        | Delegação                                          |
| `billing.credit_notes.create` | Gestor de Delegação, Financeiro                                                | Delegação                                          |
| `billing.documents.cancel`    | Gestor de Delegação, Financeiro                                                | Delegação                                          |
| `billing.agt.manage`          | Financeiro                                                                     | Global                                             |
| `billing.series.manage`       | Financeiro                                                                     | Global                                             |
| `billing.settings.manage`     | Financeiro                                                                     | Global                                             |
| `billing.saft.export`         | Financeiro, Auditor                                                            | Global                                             |

O Administrador de Sistema não emite nem corrige documentos (segregação de funções, como em Pagamentos).

## 10. Validações

| Campo                 | Regras                                                                                         |
| --------------------- | ---------------------------------------------------------------------------------------------- |
| NIF do emitente       | obrigatório; formato de NIF angolano `[validar regra]`                                         |
| NIF do cliente        | obrigatório para cliente empresa; particular sem NIF segue RN-09                               |
| Motivo (NC, anulação) | obrigatório, 10 a 500 caracteres                                                               |
| Linhas da NC          | pelo menos uma; quantidade e valor maiores que zero e não acima do disponível (RN-06)          |
| Código de série       | letras e números, tamanho e formato conforme a AGT `[validar]`; único por tipo, ano e ambiente |
| Isenção               | código existente e em vigor na data do documento; obrigatória quando a taxa é 0                |

## 11. Tratamento de erros

| Situação                                      | Comportamento / mensagem                                                                                                |
| --------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Sem série activa                              | Fecho continua; contrato vai para «a facturar manualmente» com «Não existe série activa para FT nesta delegação.»       |
| Dados fiscais do cliente em falta             | Idem, com «O cliente não tem NIF.»                                                                                      |
| Contrato noutra moeda                         | Idem, com «Documentos fiscais só em AOA nesta fase.»                                                                    |
| Hora do servidor anterior ao último documento | Emissão recusada, alerta técnico: «A data do sistema é anterior à do último documento da série.»                        |
| AGT indisponível ou erro temporário           | Documento fica «por enviar»; novas tentativas com espera crescente; alerta a partir de 12 horas (F8)                    |
| AGT rejeita o documento                       | Estado «rejeitado» com os erros devolvidos; aparece no painel AGT para correcção (RN-11)                                |
| NC acima do disponível                        | «O valor a creditar excede o valor ainda disponível nesta linha.»                                                       |
| Tentativa de alterar ou apagar documento      | Excepção de domínio; nunca chega à BD                                                                                   |
| Chave privada em falta ou ilegível            | Emissão recusada em modo fiscal; mensagem genérica ao utilizador e alerta técnico sem o caminho nem o conteúdo da chave |

## 12. Critérios de aceitação

- [ ] CA-01 - Dado um contrato em AOA de um cliente com NIF e série FT activa, quando o contrato fecha, então é emitida uma FT com as linhas do apuramento, número seguinte da série, hash encadeado e assinatura, e a conta do contrato fica ligada à factura.
- [ ] CA-02 - Dado um contrato com pré-pagamento, quando é emitida a FT, então é emitido um RC desse valor ligado à factura.
- [ ] CA-03 - Dada uma FT com saldo, quando o Balcão regista um pagamento em Payments, então é emitido um RC desse valor; se o pagamento for anulado no mesmo dia, o RC fica anulado.
- [ ] CA-04 - Dado um contrato sem série activa ou noutra moeda, quando fecha, então o fecho conclui e o contrato aparece em «a facturar manualmente» com a causa.
- [ ] CA-05 - Dados dois fechos simultâneos na mesma delegação, então as duas FT têm números consecutivos, sem repetição nem salto, e a cadeia da série é válida.
- [ ] CA-06 - Dado um documento emitido, quando se tenta alterar um campo fiscal ou apagá-lo (modelo ou rota), então a operação é recusada.
- [ ] CA-07 - Dada uma FT, quando o Gestor emite uma NC parcial com motivo, então a NC referencia a FT e as linhas, e uma segunda NC acima do disponível é recusada.
- [ ] CA-08 - Dado o Balcão, quando tenta emitir NC ou anular, então recebe 403.
- [ ] CA-09 - Dado um documento emitido com a AGT indisponível, então fica «por enviar» e é enviado na tentativa seguinte, sem alterar número, hash ou assinatura.
- [ ] CA-10 - Dada uma resposta da AGT de validação com penalização, então o documento fica «válido com penalização» e aparece no painel.
- [ ] CA-11 - Dado o ambiente de homologação, então a impressão mostra a menção de teste e o código QR; com `billing.agt_enabled` desligada nenhum pedido sai para a AGT.
- [ ] CA-12 - Dado um utilizador de outra delegação, quando abre um documento que não é da sua delegação, então recebe 404.
- [ ] CA-13 - Dada uma série, quando se verifica a cadeia, então todos os hashes e assinaturas conferem; se um documento for adulterado directamente na BD, a verificação indica o primeiro documento inválido.
- [ ] CA-14 - Dada uma taxa de imposto alterada depois do levantamento, então a FT usa a taxa em vigor na data de levantamento.
- [ ] CA-15 - Dado um cliente isento, então as linhas saem com taxa 0 e o motivo de isenção.

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                                                                         | Resultado esperado                             |
| ---- | ------- | --------------------------------------------------------------------------------------------------------------- | ---------------------------------------------- |
| T-01 | feature | Fecho de contrato com tudo válido                                                                               | FT emitida (CA-01)                             |
| T-02 | feature | Pré-pagamento e pagamentos depois da FT                                                                         | RC correctos (CA-02, CA-03)                    |
| T-03 | feature | Contrato sem série, sem NIF, em USD                                                                             | Pendente com causa (CA-04)                     |
| T-04 | feature | Concorrência na mesma série (processos paralelos)                                                               | Números consecutivos, cadeia válida (CA-05)    |
| T-05 | unit    | Guarda de imutabilidade no modelo                                                                               | Excepção (CA-06)                               |
| T-06 | feature | NC parcial e excesso                                                                                            | Aceite e recusada (CA-07)                      |
| T-07 | feature | Permissões por papel                                                                                            | 403 onde devido (CA-08)                        |
| T-08 | feature | Cliente HTTP da AGT falso: indisponível, válido, P, rejeitado                                                   | Estados correctos, idempotência (CA-09, CA-10) |
| T-09 | feature | Flag desligada                                                                                                  | Nenhum pedido HTTP (CA-11)                     |
| T-10 | feature | Isolamento por delegação                                                                                        | 404 (CA-12)                                    |
| T-11 | unit    | Hash, assinatura e verificação da cadeia com chave de teste gerada no teste                                     | Confere; adulteração detectada (CA-13)         |
| T-12 | feature | Vigência da taxa e isenção                                                                                      | CA-14, CA-15                                   |
| T-13 | arch    | Billing só usa Actions públicas e eventos de outros módulos; nenhum outro módulo escreve em tabelas `billing_*` | Passa                                          |
