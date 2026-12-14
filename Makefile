# Comandos de desenvolvimento. Tudo corre em Docker.
DC  := docker compose
APP := $(DC) exec app
NODE := $(APP)

.PHONY: up down workers sh logs install migrate fresh test test-js lint lint-fix analyse build types ci

up:            ## Arranca o ambiente (app, nginx, vite, mysql, redis, mailpit)
	$(DC) up -d
workers:       ## Arranca Horizon e scheduler
	$(DC) --profile workers up -d horizon scheduler
down:
	$(DC) --profile workers down
sh:
	$(APP) bash
logs:
	$(DC) logs -f --tail=100
install:       ## Instala dependências PHP e JS
	$(DC) run --rm app sh -c 'composer install && npm ci'
migrate:
	$(APP) php artisan migrate
fresh:         ## Recria a BD de dev com dados de demonstração
	$(APP) php artisan migrate:fresh --seed
test:          ## Pest (BD rentacar_testing)
	$(APP) php artisan test --parallel
test-js:
	$(NODE) npm run test
lint:          ## Verifica estilo/lint (Pint + Vite+ check: format, lint, tipos)
	$(APP) vendor/bin/pint --parallel --test
	$(NODE) npm run check
lint-fix:
	$(APP) vendor/bin/pint --parallel
	$(NODE) npm run check:fix
analyse:       ## Larastan
	$(APP) vendor/bin/phpstan analyse --memory-limit=1G
types:
	$(NODE) npm run types:check
build:
	$(NODE) npm run build
ci: lint analyse types test test-js build
