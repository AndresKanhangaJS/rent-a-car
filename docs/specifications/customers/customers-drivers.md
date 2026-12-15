# Clientes — Particulares, Empresas, Condutores e Documentos

- **Estado:** Aprovada
- **Versão / data:** 1.1 · 2026-12-15 (aprovada pelo product owner; 1.1: permissão `customers.update-fiscal`, índice §7, rota fiscal)
- **Módulos:** `Customers` (novo); depende de `Organization` (delegações), `Identity` (permissões), `Audit`, `Shared` (importação). Será usado por `Reservations`, `Rentals`, `Pricing` (acordos corporativos) e `Billing` (dados fiscais).
- **Dúvidas em aberto:**
    - ✅ D1 — **Cada delegação tem os seus clientes** (`branch_id` + isolamento, ADR 004) — product owner, 2026-12-15.
    - ✅ D1a — A mesma pessoa pode ter um registo em cada delegação onde aluga — product owner, 2026-12-15.
    - ✅ D2 — Campos obrigatórios propostos aceites para começar; outros serão indicados mais tarde — product owner, 2026-12-15. **Particular:** nome completo, tipo e número do documento (BI, passaporte ou cartão de residente), nacionalidade, data de nascimento, telefone, morada; email e NIF opcionais. **Empresa:** denominação, NIF, morada da sede, telefone, email, pessoa de contacto.
    - ✅ D3 — Documento de identificação (tipo + número + país) e NIF **não se podem repetir** — product owner, 2026-12-15.
    - ✅ D3a — A unicidade de documento e NIF é **dentro da delegação** — product owner, 2026-12-15.
    - D4 — **Condutores:** proposta — condutor é uma pessoa com carta de condução, ligada a um cliente. Um particular é, por defeito, o seu próprio condutor e pode ter condutores adicionais; uma empresa tem uma lista de condutores autorizados. (não bloqueante; aplica-se a proposta)
    - ✅ D5 — **Idade mínima do condutor: 18 anos** — product owner, 2026-12-15. Antiguidade mínima da carta: não definida → não se valida.
    - ✅ D6 — Cartas estrangeiras aceites, com país emissor — product owner, 2026-12-15.
    - ✅ D7 — **Bloqueio existe**; a sede e o Gestor de Delegação podem bloquear e desbloquear; os motivos vêm de uma **lista configurável** ("listas de regras") — product owner, 2026-12-15. Interpretação técnica: lista de motivos de bloqueio gerida pela sede, mais uma observação livre.
    - ✅ D7a — Bloqueio noutra delegação: **aviso sem impedir** («Bloqueado noutra delegação: motivo») ao registar ou usar a mesma pessoa (mesmo documento/NIF) — product owner, 2026-12-15.
    - D8 — **Clientes empresariais:** nesta fase só os dados da empresa e dos condutores. Condições comerciais (descontos, limite de crédito, facturação mensal) ficam em `Pricing`/`Payments`. (não bloqueante; aplica-se a proposta)
    - ✅ D9 — **Registar o consentimento** (marketing: sim/não + data) — product owner, 2026-12-15. Prazo de conservação e anonimização: por definir → clientes não se eliminam, desactivam-se (RN-07).
    - D10 — **Cópias digitalizadas de documentos** (BI, carta) dependem do armazenamento de ficheiros (ADR 008, por decidir) → fora de âmbito; registam-se apenas número, emissor, emissão e validade.
    - D11 — **Formato do NIF / BI angolano:** sem regra oficial confirmada → validação genérica (secção 10). Indicar se houver um formato a impor.
    - D12 — **Importação** de clientes existentes (Excel/CSV), conforme D10 da Frota: particulares e empresas; condutores numa segunda fase, se necessário.
    - ✅ D13 — Criam e editam: Balcão, Gestor de Delegação e sede; Financeiro consulta e edita dados fiscais; Auditor só consulta; Técnico de Frota sem acesso — product owner, 2026-12-15.

## 1. Objectivo

Ter um registo único e fiável dos clientes (particulares e empresas) e dos seus condutores, com documentos de identificação e cartas de condução, para que as reservas e os contratos usem dados verificados. Detectar documentos expirados, impedir duplicados e permitir bloquear clientes problemáticos.

## 2. Contexto de negócio

- Clientes particulares e empresariais, curta e longa duração (contexto do projecto).
- O balcão regista o cliente no momento da reserva ou do aluguer; os dados têm de ser rápidos de pesquisar (por nome, documento, NIF ou telefone).
- Clientes de vários países (turismo e negócios): documentos e cartas estrangeiras.
- Os dados pessoais estão sujeitos à Lei n.º 22/11 (Protecção de Dados Pessoais): acesso restrito e auditado.

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                                                                      |
| ----- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RF-01 | Registar, consultar e editar clientes particulares (D2).                                                                                                       |
| RF-02 | Registar, consultar e editar clientes empresariais (D2, D8).                                                                                                   |
| RF-03 | Listar e pesquisar os clientes da(s) delegação(ões) acessível(eis) por nome, n.º de documento, NIF, telefone ou email, com filtros (tipo, estado) e paginação. |
| RF-04 | Gerir os condutores de um cliente: adicionar, editar e desactivar, com os dados da carta de condução (D4, D6).                                                 |
| RF-05 | Registar os documentos de identificação (tipo, número, país emissor, validade) e indicar os expirados ou a expirar em 30 dias.                                 |
| RF-06 | Bloquear e desbloquear um cliente, com motivo escolhido de uma lista configurável, observação e histórico (D7).                                                |
| RF-07 | Ficha do cliente: dados, condutores, documentos, histórico de bloqueios e auditoria. Reservas e contratos entram quando esses módulos existirem.               |
| RF-08 | Importar clientes de ficheiro (mecanismo `Shared`, ADR 009) (D12).                                                                                             |
| RF-09 | Detectar duplicados no registo (mesmo documento ou NIF — D3, âmbito D3a) e sugerir o cliente existente.                                                        |
| RF-10 | Expor Actions públicas para outros módulos: `FindCustomer`, `CustomerEligibility` (activo, não bloqueado, documentos válidos).                                 |
| RF-11 | Gerir a lista de motivos de bloqueio (sede) (D7).                                                                                                              |

## 4. Requisitos não funcionais

- Volume: dezenas de milhares de clientes; pesquisa < 500 ms com índices (sem `LIKE '%…%'` em colunas sem índice; pesquisa por prefixo e campos normalizados).
- Dados pessoais: acesso só a papéis autorizados; consultas à ficha e exportações auditadas; nada de dados pessoais em logs.
- Auditoria de todas as alterações (`LogsActivity`, com valores antigos e novos).
- Datas em UTC; datas de documentos sem hora.

## 5. Regras de negócio

| ID    | Regra                                                                                                                                | Fonte               |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------ | ------------------- |
| RN-01 | Um cliente é particular ou empresa; o tipo não muda depois de criado.                                                                | Proposta técnica    |
| RN-02 | Documento de identificação (tipo + número + país) e NIF não se repetem dentro da mesma delegação (D3a).                              | D3 — product owner  |
| RN-03 | Um particular é automaticamente o seu condutor principal (se tiver carta registada).                                                 | D4 (proposta)       |
| RN-04 | Um cliente bloqueado não pode ser usado em reservas nem contratos (verificado por `CustomerEligibility`).                            | D7 — product owner  |
| RN-05 | Bloqueio e desbloqueio exigem um motivo da lista configurável (+ observação opcional) e ficam no histórico.                          | D7 — product owner  |
| RN-06 | Documento ou carta expirados não impedem o registo, mas tornam o cliente/condutor "não elegível" até serem actualizados.             | Proposta técnica    |
| RN-07 | Clientes não se eliminam (histórico, obrigações fiscais); desactivam-se.                                                             | D9 — product owner  |
| RN-08 | A importação usa as mesmas regras de validação do formulário; tudo-ou-nada.                                                          | ADR 009             |
| RN-09 | Cada cliente pertence a uma delegação (`branch_id`); só é visível e editável por quem tem acesso a essa delegação (ou papel global). | D1 — product owner  |
| RN-10 | Condutor com menos de 18 anos não pode ser registado.                                                                                | D5 — product owner  |
| RN-11 | A sede e o Gestor de Delegação podem bloquear e desbloquear (o Gestor só clientes da sua delegação).                                 | D7 — product owner  |
| RN-12 | O consentimento de marketing é registado (sim/não) com a data da última alteração.                                                   | D9 — product owner  |
| RN-13 | Ao registar ou usar uma pessoa bloqueada noutra delegação (mesmo documento/NIF), mostra-se um aviso com o motivo, sem impedir.       | D7a — product owner |

## 6. Fluxos operacionais

**Registo ao balcão**

1. Pesquisa por documento, NIF ou telefone → se existir, abre a ficha (RF-09).
2. Senão, cria o cliente (particular ou empresa) com os campos obrigatórios (D2).
3. Particular: regista a carta de condução → passa a condutor principal (RN-03).
4. Empresa: adiciona os condutores autorizados.

**Estados do cliente**

```
[Activo] ──bloquear (motivo)──► [Bloqueado] ──desbloquear (motivo)──► [Activo]
   │
   └──desactivar──► [Inactivo] ──reactivar──► [Activo]
```

**Elegibilidade** (usada por Reservations/Rentals): cliente activo, não bloqueado, documento de identificação válido; o condutor tem carta válida e 18 anos ou mais (D5).

## 7. Modelo de dados

| Tabela                   | Colunas principais                                                                                                                                                                                                                             | Índices                                                                                                                             | Relações                                        |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| `customers`              | id, branch_id, type (individual/company), status (active/blocked/inactive), name, nif (nullable), nif_normalized, email, phone, phone_normalized, address, city, province, country, marketing_consent, marketing_consent_at, notes, timestamps | unique(branch_id, nif_normalized) (D3a); index(branch_id, name), index(branch_id, phone_normalized), index(branch_id, status, type) | branch → branches                               |
| `customer_individuals`   | customer_id (PK), branch_id, birth_date, nationality, id_document_type, id_document_number, id_document_number_normalized, id_document_country, id_document_expires_on                                                                         | unique(branch_id, id_document_type, id_document_country, id_document_number_normalized)                                             | 1-1 customers                                   |
| `customer_companies`     | customer_id (PK), trade_name, contact_name, contact_phone, contact_email                                                                                                                                                                       | —                                                                                                                                   | 1-1 customers                                   |
| `drivers`                | id, customer_id, full_name, birth_date, licence_number, licence_country, licence_issued_on, licence_expires_on, licence_categories, is_primary, is_active                                                                                      | index(customer_id); unique(licence_country, licence_number, customer_id)                                                            | customer → customers                            |
| `customer_blocks`        | id, customer_id, action (block/unblock), reason_id, notes, user_id, created_at (imutável)                                                                                                                                                      | index(customer_id)                                                                                                                  | customer, reason → customer_block_reasons, user |
| `customer_block_reasons` | id, name, is_active, sort_order                                                                                                                                                                                                                | unique(name)                                                                                                                        | —                                               |

Notas:

- `customers` usa `BelongsToBranch` (ADR 004, D1); as tabelas dependentes herdam o âmbito através do cliente.
- Unicidade de documento/NIF por delegação (D3a): `customer_individuals` guarda também `branch_id` para o índice único `(branch_id, id_document_type, id_document_country, id_document_number_normalized)`.
- Aviso de bloqueio noutra delegação (D7a): consulta por documento/NIF normalizado em todas as delegações, devolvendo só "bloqueado" + motivo (sem outros dados pessoais da outra delegação).
- Pesquisa por nome: índice normal + pesquisa por prefixo; avaliar FULLTEXT se o volume o justificar.

## 8. Endpoints / páginas

| Método       | Rota                                    | Descrição                            | Permissão                        |
| ------------ | --------------------------------------- | ------------------------------------ | -------------------------------- |
| GET          | `/customers`                            | Listagem e pesquisa                  | `customers.view`                 |
| GET/POST     | `/customers/create`, `/customers`       | Criar particular/empresa             | `customers.create`               |
| GET          | `/customers/{customer}`                 | Ficha                                | `customers.view`                 |
| GET/PUT      | `/customers/{customer}/edit`            | Editar                               | `customers.update`               |
| POST/PUT     | `/customers/{customer}/drivers[/{id}]`  | Gerir condutores                     | `customers.update`               |
| PATCH        | `/customers/{customer}/block`/`unblock` | Bloquear / desbloquear               | `customers.block`                |
| PATCH        | `/customers/{customer}/status`          | Desactivar / reactivar               | `customers.update`               |
| PUT          | `/customers/{customer}/fiscal`          | Editar dados fiscais                 | `customers.update-fiscal`        |
| GET          | `/customers/lookup?q=`                  | Pesquisa rápida (JSON) para reservas | `customers.view`                 |
| GET/POST/PUT | `/customers/block-reasons`              | Lista de motivos de bloqueio         | `customers.block-reasons.manage` |
| —            | Importação `customers.customers`        | Via `/imports` (ADR 009)             | `customers.import`               |

## 9. Permissões

Conforme D13 e D7 (product owner). Técnico de Frota sem acesso.

| Permissão                        | Papéis                                                                                          | Âmbito                  |
| -------------------------------- | ----------------------------------------------------------------------------------------------- | ----------------------- |
| `customers.view`                 | Administrador, Direcção, Financeiro, Auditor, Gestor, Balcão                                    | global / delegação (D1) |
| `customers.create`               | Administrador, Direcção, Gestor, Balcão                                                         | global / delegação      |
| `customers.update`               | Administrador, Direcção, Gestor, Balcão                                                         | global / delegação      |
| `customers.update-fiscal`        | Administrador, Direcção, Gestor, Balcão, Financeiro (só NIF, morada, denominação)               | global / delegação      |
| `customers.block`                | Administrador, Direcção, Gestor                                                                 | global / delegação (D7) |
| `customers.import`               | Administrador, Direcção                                                                         | global                  |
| `customers.block-reasons.manage` | Administrador, Direcção                                                                         | global                  |

## 10. Validações

| Campo                                             | Regras                                                                                    |
| ------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| type                                              | obrigatório; `individual` / `company`; imutável                                           |
| name                                              | obrigatório; 2–150                                                                        |
| nif                                               | obrigatório para empresa; opcional para particular; 6–20 alfanuméricos; único (D3, D11)   |
| email                                             | email válido; até 150                                                                     |
| phone                                             | obrigatório; 6–20 dígitos (aceita `+` e espaços); normalizado para pesquisa               |
| birth_date                                        | obrigatória (particular e condutor); no passado; condutor com 18 anos ou mais (D5, RN-10) |
| id_document_type                                  | BI / passaporte / cartão de residente / outro                                             |
| id_document_number                                | obrigatório (particular); 4–30 alfanuméricos; único com tipo + país (D3)                  |
| id_document_country, nationality, licence_country | ISO 3166-1 alfa-2                                                                         |
| id_document_expires_on, licence_expires_on        | data; pode estar no passado (RN-06), aviso na UI                                          |
| licence_number                                    | obrigatório para condutor; 4–30                                                           |
| licence_issued_on                                 | obrigatória; ≤ hoje; < validade                                                           |
| motivo de bloqueio                                | obrigatório; da lista activa (RN-05); observação até 500                                  |

## 11. Tratamento de erros

| Situação                         | Comportamento / mensagem                                                              |
| -------------------------------- | ------------------------------------------------------------------------------------- |
| Documento ou NIF duplicado       | 422 "Já existe um cliente com este documento/NIF." + ligação para o cliente existente |
| Bloquear um cliente já bloqueado | 422 "O cliente já está bloqueado."                                                    |
| Sem permissão                    | 403 (auditado)                                                                        |
| Importação com erros             | Nada importado; relatório por linha (ADR 009)                                         |
| Edição concorrente               | Última gravação vence; auditoria regista ambas (sem lock — dados não críticos)        |

## 12. Critérios de aceitação

- [ ] CA-01 — Dado um utilizador do Balcão, quando regista um particular com dados válidos, então o cliente fica activo, auditado e pesquisável por nome, documento e telefone.
- [ ] CA-02 — Dado um cliente com o documento X, quando se tenta registar outro com o mesmo documento (tipo + país + número normalizado), então é recusado com uma ligação para o existente.
- [ ] CA-03 — Dado uma empresa, quando se gravam sem NIF, então é recusada; com NIF repetido, também.
- [ ] CA-04 — Dado um particular com carta, então é o condutor principal; dada uma empresa, então pode ter vários condutores activos e inactivos.
- [ ] CA-05 — Dado um cliente bloqueado, quando `CustomerEligibility` é consultado, então devolve "não elegível" com o motivo.
- [ ] CA-06 — Dado um documento expirado ou a expirar em 30 dias, então a listagem e a ficha assinalam-no.
- [ ] CA-07 — Dado um utilizador do Balcão (sem `customers.block`), quando tenta bloquear, então recebe 403; dado um Gestor, quando bloqueia um cliente da sua delegação com um motivo da lista, então o cliente fica bloqueado e o histórico regista autor e motivo.
- [ ] CA-08 — Dado um ficheiro com uma linha inválida, quando é importado, então nada é criado e o relatório indica a linha e a coluna.
- [ ] CA-09 — Dado 50.000 clientes, quando se pesquisa por prefixo do nome ou pelo documento, então a resposta é paginada e sem N+1.
- [ ] CA-10 — Dado o Técnico de Frota, quando acede a `/customers`, então recebe 403.
- [ ] CA-11 — Dado um condutor com 17 anos, quando é registado, então é recusado com "O condutor tem de ter pelo menos 18 anos."
- [ ] CA-12 — Dado um Balcão da delegação A, quando lista ou abre clientes da delegação B, então não os vê (404).
- [ ] CA-13 — Dado um cliente bloqueado na delegação A, quando a delegação B regista a mesma pessoa, então o registo é aceite e aparece o aviso «Bloqueado noutra delegação» com o motivo.

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                                                | Resultado esperado             |
| ---- | ------- | -------------------------------------------------------------------------------------- | ------------------------------ |
| T-01 | feature | Criar particular / empresa válidos                                                     | 302 + auditoria                |
| T-02 | feature | Documento ou NIF duplicado (com variações de espaços e maiúsculas)                     | 422                            |
| T-03 | feature | Cada endpoint sem permissão                                                            | 403                            |
| T-04 | feature | Condutores: principal automático, adicionais, desactivação                             | Conforme RN-03                 |
| T-05 | feature | Bloquear / desbloquear com e sem motivo; histórico                                     | 302 / 422; histórico imutável  |
| T-06 | unit    | `CustomerEligibility`: activo, bloqueado, inactivo, documento expirado, carta expirada | Elegível / motivos             |
| T-07 | feature | Pesquisa por nome, documento, NIF e telefone normalizado                               | Resultados correctos           |
| T-08 | feature | Importação válida, com erros, duplicados no ficheiro                                   | Criados / nada / erro de linha |
| T-09 | feature | Listagem com 50.000 clientes                                                           | Paginação; sem lazy loading    |
| T-10 | feature | Tipo de cliente imutável na edição                                                     | 422                            |
| T-11 | feature | Condutor com 17 / 18 anos                                                              | 422 / criado                   |
| T-12 | feature | Isolamento por delegação (listagem, ficha, edição, bloqueio, importação)               | Só dados acessíveis            |
| T-13 | feature | Motivos de bloqueio: criar, desactivar; motivo inactivo recusado                       | 302 / 422                      |
| T-14 | feature | Mesma pessoa em duas delegações; bloqueio em A visto em B                              | Ambos criados; aviso em B      |
