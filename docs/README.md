# Documentação

Índice da documentação técnica. Pastas são criadas quando têm conteúdo real — não existem ficheiros vazios.

| Pasta                             | Conteúdo                                                                              |
| --------------------------------- | ------------------------------------------------------------------------------------- |
| `architecture/overview.md`        | Arquitectura geral, módulos, convenções                                               |
| `architecture/decisions/`         | ADRs (Architecture Decision Records)                                                  |
| `architecture/database-design.md` | Modelo de dados (a criar na Fase 0/1)                                                 |
| `requirements/`                   | Requisitos funcionais e não funcionais                                                |
| `specifications/<module>/`        | Especificações por módulo (fonte de verdade). Template: `specifications/_template.md` |
| `api/`                            | Documentação da API `/api/v1`                                                         |
| `security/`                       | Modelo de ameaças, matriz de permissões                                               |
| `testing/`                        | Estratégia de testes                                                                  |
| `deployment/`                     | Ambientes, deploy, backups, DR                                                        |
| `user-guides/`                    | Manuais de utilizador                                                                 |

## ADRs

| #                                                                | Decisão                                       | Estado |
| ---------------------------------------------------------------- | --------------------------------------------- | ------ |
| [001](architecture/decisions/001-modular-monolith.md)            | Monólito modular                              | Aceite |
| [002](architecture/decisions/002-inertia-and-integration-api.md) | Inertia + React; API REST só para integrações | Aceite |
| [003](architecture/decisions/003-mysql.md)                       | MySQL 8.4                                     | Aceite |
| [004](architecture/decisions/004-multi-branch-isolation.md)      | Isolamento multi-delegação                    | Aceite |
| [005](architecture/decisions/005-authentication-and-rbac.md)     | Autenticação, MFA e RBAC                      | Aceite |
| [006](architecture/decisions/006-money-and-currency.md)          | Dinheiro e moeda                              | Aceite |
| [007](architecture/decisions/007-agt-electronic-invoicing.md)    | Facturação electrónica AGT                    | Aceite |
| [008](architecture/decisions/008-on-premise-hosting-angola.md)   | Hosting on-premise em Angola                  | Aceite |
| [009](architecture/decisions/009-data-import.md)                 | Importação de dados (Excel/CSV)               | Aceite |

Novo ADR: copiar o formato de um existente, número sequencial, adicionar à tabela.
