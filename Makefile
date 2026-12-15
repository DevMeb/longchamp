# Environnement de développement : PHP, MySQL, Mailpit et Vite dans docker-compose.dev.yml.
# `make` ou `make help` liste les commandes.
#
# Les mêmes cibles tournent en CI sans Docker, en vidant les préfixes :
#   make lint PHP= NPM=npm
#   make test PHP= NPM=npm
#   make browser NAV= NPM=npm
#
# PHP : commandes ponctuelles (tests, Pint, Composer) dans un conteneur jetable, sans la base,
#       donc utilisables même si `make dev` n'est pas lancé.
# APP : commandes qui ont besoin de la stack démarrée (base MySQL de dev).

COMPOSE := docker compose -f docker-compose.dev.yml
PHP     ?= $(COMPOSE) run --rm --no-deps app
NPM     ?= $(COMPOSE) run --rm --no-deps vite npm
# Tests navigateur : image navigateur (PHP + Node + Chromium) ; vide en CI, où le runner a tout
NAV     ?= $(COMPOSE) run --rm --no-deps -T navigateur
# PHP relié au MySQL jetable (make test-mysql) ; en CI (PHP vide), le service MySQL du job
MYSQL_TEST = $(if $(PHP),$(COMPOSE) run --rm --no-deps -e DB_HOST=db-test app,)
APP     := $(COMPOSE) exec app

# Fichiers créés dans le dépôt monté : à l'utilisateur de l'hôte, pas à root
export UID := $(shell id -u)
export GID := $(shell id -g)

.DEFAULT_GOAL := help
.PHONY: help dev stop logs shell mysql fresh test test-mysql lint fix mcp boost browser mcp-navigateur

help: ## Liste des commandes
	@grep -hE '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "} {printf "  make %-15s %s\n", $$1, $$2}'

dev: ## Démarre l'environnement (installe et prépare au premier lancement)
	@test -f .env || { cp .env.example .env && echo "→ .env créé depuis .env.example"; }
	@test -d vendor || $(PHP) composer install
	@test -d node_modules || $(NPM) ci
	$(COMPOSE) up -d --build --wait
	# Redémarrage après la génération : le serveur de dev garde la clé (vide) lue à son démarrage
	@grep -q '^APP_KEY=base64:' .env || { $(APP) php artisan key:generate && $(COMPOSE) restart app && $(COMPOSE) up -d --wait; }
	$(APP) php artisan migrate
	@echo ""
	@echo "  Site    : http://localhost:$${DEV_PORT_APP:-8000}"
	@echo "  Mailpit : http://localhost:$${DEV_PORT_MAIL:-8025}"
	@echo "  Vite    : rechargement à chaud actif (port $${DEV_PORT_VITE:-5173})"

stop: ## Arrête l'environnement (la base de dev est conservée)
	$(COMPOSE) down

logs: ## Suit les journaux de tous les services
	$(COMPOSE) logs -f

shell: ## Ouvre un shell dans le conteneur PHP
	$(APP) sh

mysql: ## Ouvre la console MySQL de la base de dev
	$(COMPOSE) exec db mysql -uapp -papp app

fresh: ## Recrée la base de dev et lance les seeders (compte fictif, affiché à la fin)
	$(APP) php artisan migrate:fresh --seed

test: ## Build Vite, tests front (Vitest) puis tests PHP (SQLite en mémoire, jamais la base de dev)
	$(NPM) run build
	$(NPM) run test:front
	$(PHP) php artisan config:clear
	$(PHP) php artisan test

test-mysql: ## Tests du module Hôtel sur un MySQL 8.4 jetable (contraintes, verrous)
	@[ -z "$(PHP)" ] || $(COMPOSE) --profile test up -d --wait db-test
	$(MYSQL_TEST) php artisan config:clear
	$(MYSQL_TEST) vendor/bin/pest -c phpunit.mysql.xml; rc=$$?; \
	[ -z "$(PHP)" ] || $(COMPOSE) --profile test rm -sf db-test >/dev/null 2>&1; exit $$rc

browser: ## Tests navigateur (Pest browser, Chromium ; ordinateur et mobile) dans l'image navigateur
	$(NPM) run build
	@[ -z "$(NAV)" ] || { attendu=$$(node -p "require('./package.json').devDependencies.playwright"); \
	image=$$($(NAV) sh -c 'echo $$PLAYWRIGHT_VERSION' 2>/dev/null | tail -1); \
	[ "$$attendu" = "$$image" ] || { echo "Playwright : package.json demande $$attendu, l'image navigateur a $$image. Aligner PLAYWRIGHT_VERSION (docker/navigateur/Dockerfile) puis : $(COMPOSE) build navigateur" >&2; exit 1; }; }
	$(NAV) php artisan config:clear
	$(NAV) vendor/bin/pest tests/Browser

lint: ## Vérifie sans rien modifier : Pint, Larastan (niveau 6), Rector, TypeScript (vue-tsc)
	$(PHP) vendor/bin/pint --test
	$(PHP) vendor/bin/phpstan analyse --no-progress --memory-limit=1G
	$(PHP) vendor/bin/rector process --dry-run --no-progress-bar
	$(NPM) run typecheck

fix: ## Applique Rector puis Pint (relire le diff avant de commiter)
	$(PHP) vendor/bin/rector process --no-progress-bar
	$(PHP) vendor/bin/pint

mcp: ## Serveur MCP Laravel Boost (lancé par .mcp.json ; stack démarrée par make dev)
	@$(COMPOSE) ps --status running --services 2>/dev/null | grep -qx app \
		|| { echo "Boost : le conteneur app ne tourne pas, lancer d'abord : make dev" >&2; exit 1; }
	@$(COMPOSE) exec -T app php artisan boost:mcp

mcp-navigateur: ## Serveur MCP Playwright : navigateur piloté par Claude (lancé par .mcp.json ; make dev d'abord)
	@$(COMPOSE) ps --status running --services 2>/dev/null | grep -qx app \
		|| { echo "Navigateur : le site ne tourne pas, lancer d'abord : make dev" >&2; exit 1; }
	@mkdir -p .playwright-mcp
	@$(COMPOSE) run --rm --no-deps -T navigateur-mcp

boost: ## Met à jour les consignes et skills de Laravel Boost (CLAUDE.md, .claude/skills)
	$(PHP) php artisan boost:update --no-discover
