# ADR 008 — Hosting on-premise em Angola

- **Estado:** Aceite · 2026-12-14 (decisão do product owner, revisível)

## Problema

Produção a correr em servidores em Angola (residência de dados, latência local).

## Decisão

- Sem dependência de serviços geridos de cloud. Todos os componentes são self-hosted e containerizados: nginx, php-fpm, workers Horizon, scheduler, MySQL, Redis e armazenamento de objectos S3-compatível.
- Docker Compose por ambiente (dev, staging, produção); migração futura para orquestração só se a escala o exigir.
- Imagens construídas no CI (GitHub Actions) e publicadas num registry; deploy por pull nas máquinas.
- TLS em nginx; segredos fora do repositório (ficheiros `.env` geridos no servidor / Docker secrets).
- Backups: MySQL (dump + binlogs para point-in-time recovery) e armazenamento de objectos, encriptados, com cópia **fora do datacenter principal**; testes de restauro periódicos.
- Observabilidade self-hosted (logs estruturados, métricas, alertas) — a definir em `docs/deployment/`.

## Riscos

- Energia/conectividade: exigir UPS, redundância de link, e monitorização externa.
- Recuperação de desastres sem cloud: definir RPO/RTO e local secundário.
- Envio de email/SMS depende de fornecedores externos.
- **Armazenamento de objectos por decidir:** o MinIO deixou de distribuir imagens comunitárias (Docker Hub). Alternativas self-hosted S3-compatíveis a avaliar antes do primeiro módulo com ficheiros (Fleet/Customers): Garage, SeaweedFS, Ceph RGW, ou licença comercial MinIO. A aplicação usa apenas a API S3 (Flysystem), pelo que a escolha não afecta o código.

## Impacto

Arquitectura portável: a mesma stack corre em cloud se a decisão mudar.
