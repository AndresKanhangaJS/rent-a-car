# Enterprise Rent-a-Car Management System

Sistema empresarial de gestão de Rent-a-Car (Angola) — frota, reservas, contratos, facturação electrónica AGT, manutenção, delegações e portal público.

## Arranque (desenvolvimento)

Requisitos: Docker + Docker Compose, `make`.

```bash
cp .env.example .env
docker compose build
make install
docker compose run --rm app php artisan key:generate
make up
make migrate
```

- Aplicação: http://localhost:8080
- Mailpit: http://localhost:8025

## Documentação

- Arquitectura: [docs/architecture/overview.md](docs/architecture/overview.md)
- Índice: [docs/README.md](docs/README.md)
- Contexto para Claude Code: [CLAUDE.md](CLAUDE.md)
