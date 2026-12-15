# Administração — Delegações, Utilizadores, Acessos e Auditoria

- **Estado:** Aprovada
- **Versão / data:** 1.0 · 2026-12-14
- **Módulos:** `Organization` (delegações), `Identity` (utilizadores, papéis, permissões), `Shared/Audit`
- **Dúvidas em aberto:**
    - ✅ D1 — Papéis iniciais confirmados (secção 9) — product owner, 2026-12-14.
    - ✅ D2 — Um colaborador pode trabalhar em várias delegações: sim — product owner, 2026-12-14.
    - ✅ D3 — Um papel por utilizador, válido em todas as suas delegações — product owner, 2026-12-14.
    - ✅ D4 — MFA obrigatório: Administrador de Sistema, Direcção, Financeiro, Gestor de Delegação — product owner, 2026-12-14.
    - ✅ D5 — Interface em português — product owner, 2026-12-14.
    - ✅ D6 — Auditoria retida no mínimo 5 anos; a aplicação nunca elimina registos — product owner, 2026-12-14.
    - ✅ D7 — Sessão expira após 30 min de inactividade — product owner, 2026-12-14.

## 1. Objectivo

Fornecer a base organizacional e de segurança de todo o sistema: delegações (polos), contas de colaboradores, controlo de acessos (RBAC) com isolamento por delegação, e registo de auditoria.

## 2. Contexto de negócio

- **Uma única empresa** (um NIF) com vários polos/delegações (decisão do product owner, 2026-12-14). Não existe multi-empresa nem `company_id`.
- Gestão centralizada (sede) e descentralizada (delegações). Colaboradores de uma delegação só vêem os dados das delegações a que estão afectos; perfis de sede vêem tudo.
- Contas são criadas por administradores — não há registo público no back-office.

## 3. Requisitos funcionais

| ID    | Requisito                                                                                                        |
| ----- | ---------------------------------------------------------------------------------------------------------------- |
| RF-01 | Listar delegações com pesquisa (código, nome, província), filtro por estado, ordenação e paginação               |
| RF-02 | Criar, editar e desactivar/reactivar delegações (sem eliminação)                                                 |
| RF-03 | Listar utilizadores com pesquisa (nome, email), filtros (papel, delegação, estado), ordenação e paginação        |
| RF-04 | Criar utilizador: dados, papel, delegações; o utilizador recebe email de convite para definir password           |
| RF-05 | Editar utilizador, alterar papel e delegações; desactivar/reactivar (sem eliminação)                             |
| RF-06 | Desactivar um utilizador termina imediatamente todas as suas sessões                                             |
| RF-07 | Consultar papéis e as permissões de cada papel (matriz); papéis de sistema não editáveis na Fase 0               |
| RF-08 | Utilizador com várias delegações escolhe a "delegação activa" no cabeçalho; os dados por defeito filtram por ela |
| RF-09 | Registo de auditoria: alterações a delegações, utilizadores, papéis; eventos de autenticação                     |
| RF-10 | Consultar auditoria com filtros (utilizador, tipo de evento, entidade, intervalo de datas) e paginação           |
| RF-11 | MFA obrigatório para papéis configurados: utilizador sem MFA é encaminhado para o configurar antes de aceder     |
| RF-12 | Dashboard inicial (shell) com navegação por módulos conforme permissões                                          |

## 4. Requisitos não funcionais

- Listagens paginadas no servidor (25 por página por defeito, máx. 100).
- Todas as rotas autenticadas; autorização por Policy; isolamento por delegação testado.
- Rate limiting em login (5/min por email+IP), MFA (5/min), convites (reenvio 3/hora).
- Auditoria imutável pela aplicação (sem update/delete). Volume previsto: alto — índices por `created_at`, `causer_id`, `subject_type+subject_id`.
- Interface responsiva (mobile first), acessível (WCAG 2.1 AA: foco visível, labels, contraste), estados loading/empty/error/success.

## 5. Regras de negócio

| ID    | Regra                                                                                                                                                                                                 | Fonte                                                                                                                                                                                          |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RN-01 | Existe uma única empresa; todas as delegações lhe pertencem                                                                                                                                           | Product owner, 2026-12-14                                                                                                                                                                      |
| RN-02 | Código da delegação único, imutável após criação (referenciado em documentos e relatórios)                                                                                                            | Proposta técnica                                                                                                                                                                               |
| RN-03 | Exactamente uma delegação marcada como sede                                                                                                                                                           | Proposta — confirmar                                                                                                                                                                           |
| RN-04 | Delegações e utilizadores nunca são eliminados, apenas desactivados (integridade histórica e auditoria)                                                                                               | Proposta técnica (já aplicado: sem auto-eliminação de conta)                                                                                                                                   |
| RN-05 | Não é possível desactivar uma delegação com utilizadores activos cuja única delegação seja essa                                                                                                       | Proposta — confirmar                                                                                                                                                                           |
| RN-06 | Um utilizador pode estar afecto a uma ou mais delegações; papéis globais acedem a todas                                                                                                               | Product owner, 2026-12-14                                                                                                                                                                      |
| RN-07 | Cada utilizador tem um papel; o papel define **o que** pode fazer, as delegações definem **onde**                                                                                                     | Product owner, 2026-12-14                                                                                                                                                                      |
| RN-08 | Um utilizador não pode alterar o próprio papel, delegações nem desactivar-se                                                                                                                          | Proposta técnica                                                                                                                                                                               |
| RN-09 | Tem de existir sempre pelo menos um Administrador de Sistema activo                                                                                                                                   | Proposta técnica                                                                                                                                                                               |
| RN-10 | Email único (case-insensitive) e usado como login                                                                                                                                                     | Já implementado                                                                                                                                                                                |
| RN-11 | Utilizador desactivado não consegue autenticar-se; mensagem genérica (não revelar estado da conta)                                                                                                    | Proposta técnica (OWASP)                                                                                                                                                                       |
| RN-12 | A configuração inicial do MFA exige prova de posse do email (convite aceite ou link de 30 min enviado por email); a password sozinha não basta. Papéis com MFA obrigatório não podem desactivar o 2FA | Proposta técnica aprovada — product owner, 2026-12-15. **Prova de email suspensa** (2026-12-15) enquanto os emails são fictícios: `MFA_ENROLMENT_EMAIL_PROOF=false`; activar antes de produção |

## 6. Fluxos operacionais

**Criação de utilizador**

1. Administrador preenche nome, email, papel, delegações.
2. Sistema cria conta sem password utilizável, estado `active`, e envia email de convite (link assinado, validade 72 h).
3. Utilizador define password (política ADR 005) → email marcado como verificado.
4. Se o papel exige MFA, no primeiro login é obrigado a configurar TOTP (passkey sozinha não conta — ADR 005). Após aceitar o convite, a configuração é permitida na mesma sessão do browser durante 30 min; fora disso (ex.: administrador criado por consola, ou sessão nova), o sistema envia um link de configuração para o email (RN-12 — prova de email actualmente suspensa: o utilizador é encaminhado directamente para configurar o TOTP).

**Desactivação**: Administrador desactiva → sessões do utilizador invalidadas → tentativas de login falham com mensagem genérica → evento auditado.

**Delegação activa**: após login, delegação activa = última usada (ou a primeira). Troca via selector no cabeçalho; guardada na sessão; validada no servidor a cada pedido.

## 7. Modelo de dados

| Tabela                    | Colunas principais                                                                                                 | Índices                                                                                         | Relações                                |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------- | --------------------------------------- |
| `branches`                | id, code (varchar 10), name, is_headquarters, province, municipality, address, phone, email, is_active, timestamps | unique(code); index(is_active, name)                                                            | —                                       |
| `users` (alterar)         | + is_active, + last_login_at, + invited_at                                                                         | index(is_active)                                                                                | —                                       |
| `branch_user`             | branch_id, user_id, timestamps                                                                                     | PK(user_id, branch_id); index(branch_id)                                                        | FK branches (restrict), users (cascade) |
| `roles`, `permissions`, … | tabelas spatie (**sem teams**, ver nota)                                                                           | —                                                                                               | —                                       |
| `activity_log`            | tabela spatie + `event`, `properties` (JSON), ip, user_agent                                                       | index(created_at), (causer_type, causer_id), (subject_type, subject_id), (log_name, created_at) | —                                       |

Províncias: lista fixa das 21 províncias de Angola (enum/tabela de referência). **Nota:** confirmar lista oficial actualizada (divisão político-administrativa de 2024).

**Nota técnica (ADR 005 revisto):** com D3 confirmado, os _teams_ do spatie/permission estão desactivados — o âmbito por delegação é dado por `branch_user` + papel global/local.

## 8. Endpoints / páginas

| Método   | Rota                                                        | Descrição                  | Permissão                                |
| -------- | ----------------------------------------------------------- | -------------------------- | ---------------------------------------- |
| GET      | `/admin/branches`                                           | Lista                      | `administration.branches.view`           |
| GET/POST | `/admin/branches/create`, `/admin/branches`                 | Criar                      | `administration.branches.create`         |
| GET/PUT  | `/admin/branches/{branch}/edit`, `/admin/branches/{branch}` | Editar                     | `administration.branches.update`         |
| PATCH    | `/admin/branches/{branch}/status`                           | Activar/desactivar         | `administration.branches.update`         |
| GET      | `/admin/users`                                              | Lista                      | `administration.users.view`              |
| GET/POST | `/admin/users/create`, `/admin/users`                       | Criar + convite            | `administration.users.create`            |
| GET/PUT  | `/admin/users/{user}/edit`, `/admin/users/{user}`           | Editar, papel, delegações  | `administration.users.update`            |
| PATCH    | `/admin/users/{user}/status`                                | Activar/desactivar         | `administration.users.update`            |
| POST     | `/admin/users/{user}/invitation`                            | Reenviar convite           | `administration.users.update`            |
| GET      | `/admin/roles`                                              | Matriz papéis × permissões | `administration.roles.view`              |
| GET      | `/admin/audit`                                              | Registo de auditoria       | `administration.audit.view`              |
| PUT      | `/active-branch`                                            | Trocar delegação activa    | autenticado (validada contra afectações) |
| GET      | `/horizon`                                                  | Monitor de filas           | `system.horizon.view`                    |

## 9. Permissões

Papéis (confirmados, D1):

| Papel                    | Âmbito             | Resumo                                                                  |
| ------------------------ | ------------------ | ----------------------------------------------------------------------- |
| Administrador de Sistema | Global             | Tudo em Administração; acesso técnico (Horizon)                         |
| Direcção                 | Global             | Leitura transversal, relatórios, aprovações (módulos futuros)           |
| Financeiro               | Global             | Pagamentos, facturação, cauções (módulos futuros)                       |
| Auditor                  | Global             | Só leitura, incluindo auditoria                                         |
| Gestor de Delegação      | Delegações afectas | Operação da delegação, utilizadores da delegação (só leitura na Fase 0) |
| Agente de Balcão         | Delegações afectas | Reservas, contratos, clientes (módulos futuros)                         |
| Técnico de Frota         | Delegações afectas | Viaturas, manutenção (módulos futuros)                                  |

| Permissão                                    | Papéis (Fase 0)                                       |
| -------------------------------------------- | ----------------------------------------------------- |
| `administration.branches.view`               | Administrador, Direcção, Auditor, Gestor de Delegação |
| `administration.branches.create` / `.update` | Administrador                                         |
| `administration.users.view`                  | Administrador, Auditor, Gestor de Delegação           |
| `administration.users.create` / `.update`    | Administrador                                         |
| `administration.roles.view`                  | Administrador, Auditor                                |
| `administration.audit.view`                  | Administrador, Auditor                                |
| `system.horizon.view`                        | Administrador                                         |

## 10. Validações

| Campo                | Regras                                                                    |
| -------------------- | ------------------------------------------------------------------------- |
| branch.code          | obrigatório, `^[A-Z0-9-]{2,10}$`, único, imutável                         |
| branch.name          | obrigatório, ≤ 120                                                        |
| branch.province      | obrigatório, valor da lista de províncias                                 |
| branch.email / phone | opcional; email válido; telefone formato angolano `+244 9XX XXX XXX`      |
| user.name            | obrigatório, ≤ 120                                                        |
| user.email           | obrigatório, email válido (RFC + DNS em produção), único case-insensitive |
| user.role            | obrigatório, papel existente                                              |
| user.branches        | obrigatório ≥ 1 se papel não global; ids de delegações activas            |

## 11. Tratamento de erros

| Situação                        | Comportamento                                                           |
| ------------------------------- | ----------------------------------------------------------------------- |
| Sem permissão                   | 403 com página de erro consistente; evento auditado                     |
| Recurso de outra delegação      | 404 (não revelar existência)                                            |
| Desactivar último administrador | Erro de validação: "Tem de existir pelo menos um administrador activo." |
| Convite expirado                | Página com indicação para contactar o administrador                     |
| Login com conta desactivada     | Mensagem genérica de credenciais inválidas                              |

## 12. Critérios de aceitação

- [ ] CA-01 — Dado um administrador, quando cria uma delegação com código existente, então recebe erro de validação.
- [ ] CA-02 — Dado um administrador, quando cria um utilizador, então o utilizador recebe convite e só acede após definir password.
- [ ] CA-03 — Dado um utilizador desactivado com sessão aberta, quando faz qualquer pedido, então a sessão é terminada.
- [ ] CA-04 — Dado um Agente de Balcão da delegação A, quando acede a dados da delegação B, então recebe 404.
- [ ] CA-05 — Dado um papel com MFA obrigatório, quando o utilizador sem MFA faz login, então é encaminhado para configurar MFA e não acede a mais nada.
- [ ] CA-06 — Dado qualquer alteração a delegação/utilizador/papel ou evento de autenticação, então fica registado na auditoria com autor, data, IP e valores antes/depois.
- [ ] CA-07 — Dado o último administrador activo, quando se tenta desactivá-lo, então a operação é recusada.
- [ ] CA-08 — Dado um utilizador, quando tenta alterar o próprio papel ou desactivar-se, então recebe 403.
- [ ] CA-09 — Listagens paginadas, pesquisáveis e ordenáveis, sem N+1 (verificado por teste com `shouldBeStrict`).
- [ ] CA-10 — Navegação mostra apenas módulos permitidos ao utilizador.
- [ ] CA-11 — Dado um papel com MFA obrigatório sem MFA, quando faz login apenas com password (sem ter aceite o convite nessa sessão), então não consegue configurar o MFA sem abrir o link enviado por email.

## 13. Casos de teste

| ID   | Tipo    | Cenário                                                                                     | Resultado esperado                            |
| ---- | ------- | ------------------------------------------------------------------------------------------- | --------------------------------------------- |
| T-01 | feature | CRUD delegação como administrador                                                           | 200/302, dados persistidos, auditoria criada  |
| T-02 | feature | Cada endpoint sem permissão                                                                 | 403                                           |
| T-03 | feature | Utilizador de A acede a recurso de B                                                        | 404                                           |
| T-04 | feature | Criar utilizador → convite enviado (Notification fake) → definir password                   | Login com sucesso                             |
| T-05 | feature | Desactivar utilizador com sessão activa                                                     | Próximo pedido redirecciona para login        |
| T-06 | feature | Desactivar último administrador                                                             | Erro de validação                             |
| T-07 | feature | Auto-alteração de papel/estado                                                              | 403                                           |
| T-08 | feature | MFA obrigatório sem MFA configurado                                                         | Redirect para configuração de MFA             |
| T-09 | feature | Troca de delegação activa para delegação não afecta                                         | 403                                           |
| T-10 | feature | Login falhado/sucesso, MFA activado                                                         | Eventos na auditoria                          |
| T-11 | unit    | Scope `BelongsToBranch` para papel global vs local                                          | Query correcta                                |
| T-12 | arch    | Models operacionais usam `BelongsToBranch`                                                  | Regra Pest arch                               |
| T-13 | e2e     | Fluxo convite → primeiro login → MFA                                                        | Concluído (Playwright, se aprovado na Fase 0) |
| T-14 | feature | Configuração de MFA sem prova de email; link assinado; desactivar 2FA em papel privilegiado | Bloqueado / permitido / 403                   |
