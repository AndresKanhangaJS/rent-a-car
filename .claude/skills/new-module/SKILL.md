---
name: new-module
description: Cria a estrutura base de um novo módulo em app/Modules/<Module> segundo as convenções do projecto (camadas, ServiceProvider, rotas, Policy, testes). Usar ao iniciar a implementação de um módulo com especificação aprovada.
argument-hint: <ModuleName>
---

Criar o módulo `$ARGUMENTS` (PascalCase) seguindo `docs/architecture/overview.md`.

Pré-condição: existe especificação aprovada em `docs/specifications/<module>/`. Se não existir, parar e sugerir `/spec`.

Criar apenas o necessário para a especificação — sem pastas ou classes vazias "para o futuro":

1. `app/Modules/<Module>/<Module>ServiceProvider.php` — regista rotas, Policies e listeners do módulo; adicionar em `bootstrap/providers.php`.
2. `Http/routes.php` com prefixo e middleware (`auth`, `verified`, MFA quando aplicável); rotas API em `Http/api.php` só se a spec as pedir.
3. Para cada entidade da spec: Model em `Domain/Models` (com `BelongsToBranch` se operacional), migration em `database/migrations/` (nome com prefixo do módulo), factory, Policy.
4. Para cada caso de uso: Action em `Application/Actions` (um método `handle`, tipada), FormRequest, Controller fino, Resource.
5. Páginas Inertia em `resources/js/pages/<module>/` reutilizando `resources/js/components/ui`.
6. Testes em `tests/Feature/<Module>/` e `tests/Unit/<Module>/`.
7. Correr `make lint` e `make analyse` e reportar o resultado.
