# ADR 005 — Autenticação, MFA e RBAC

- **Estado:** Aceite · 2026-12-14 · revisto 2026-12-14 (RBAC sem teams)

## Decisão

- **Back-office:** Laravel Fortify com sessão por cookie (HttpOnly, Secure, SameSite=Lax), regeneração de sessão no login, timeout por inactividade. MFA obrigatório para Administrador de Sistema, Direcção, Financeiro, Gestor de Delegação e Central de Reservas (papel global com acesso a dados de clientes de todas as delegações; decisão do product owner de 2026-12-15, após a revisão de segurança da Fase 4); opcional para os restantes. Para estes papéis o MFA exigido é **TOTP**: o login por password do Fortify só pede segundo factor a quem tem TOTP, pelo que uma passkey sozinha não protege contra password comprometida (as passkeys continuam disponíveis como método de login adicional). Sessão expira após 30 min de inactividade.
- **Portal público:** guard separado para clientes; MFA opcional.
- **API `/api/v1`:** Sanctum tokens com abilities, por integração, com expiração e rotação.
- **RBAC:** `spatie/laravel-permission` **sem teams**. Cada utilizador tem **um papel** (o que pode fazer), válido em todas as delegações a que está afecto (`branch_user` — onde pode fazer). Papéis globais (Administrador, Direcção, Financeiro, Auditor) acedem a todas as delegações. Permissões granulares (`administration.users.update`). Catálogo em código: `App\Modules\Identity\Domain\Enums\{Role,Permission}`; sincronizado na BD por seeder idempotente.
- **Porquê sem teams:** o negócio confirmou um papel por pessoa; teams acrescentariam complexidade (papel por delegação) sem necessidade. Reavaliar se surgir o requisito "papéis diferentes por delegação".
- **Rate limiting:** login, recuperação de password, MFA, API, portal público.
- **Passwords:** Argon2id/bcrypt, política mínima, verificação de passwords comprometidas quando houver conectividade.
- **Auditoria:** login/logout/falhas/MFA/alterações de permissões registados.

## Justificação

Componentes oficiais e maduros do ecossistema Laravel; alinhado com OWASP ASVS V2/V3/V4.

## Riscos

Complexidade de papéis multi-delegação — matriz de permissões documentada antes da implementação.
