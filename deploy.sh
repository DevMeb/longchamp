#!/bin/bash
# Déploiement de __NOM_SITE__ sur le VPS (squelette DevMeb/laravel-socle).
# Lancé par le CD (GitHub Actions → SSH) ou à la main : bash /var/www/__PROJET__/deploy.sh
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/__PROJET__}"
COMPOSE="docker compose -p __PROJET__ -f docker-compose.prod.yml"
APP_CONTAINER="__PREFIX___app"
QUEUE_CONTAINER="__PREFIX___queue"
SCHEDULER_CONTAINER="__PREFIX___scheduler"
HEALTH_URL="${HEALTH_URL:-https://__DOMAINE__/}"
# Vide = pas de --resolve (smoke test local) ; par défaut, on passe par le proxy local
HEALTH_RESOLVE="${HEALTH_RESOLVE-__DOMAINE__:443:127.0.0.1}"
SKIP_GIT_PULL="${SKIP_GIT_PULL:-0}"
CURL="${CURL:-curl}"
WWW_DATA_UID=82   # www-data dans php:8.4.27-fpm-alpine

# Un seul déploiement à la fois (CD et lancement manuel)
exec 9>/tmp/__PREFIX__-deploy.lock
if ! flock -n 9; then
    echo "Erreur : un déploiement est déjà en cours." >&2
    exit 1
fi

cd "$APP_DIR"

artisan() { $COMPOSE exec -T app php artisan "$@"; }

# Dépose le .env dans un container (démarré ou non), propriétaire www-data, mode 600.
# Pas de docker exec : fonctionne avant le premier démarrage du worker.
inject_env() {
    tar -C "$APP_DIR" --owner="$WWW_DATA_UID" --group="$WWW_DATA_UID" --mode=600 -cf - .env \
        | docker cp -a - "$1":/var/www/html/
}

# 1. Code + images
if [ "$SKIP_GIT_PULL" != "1" ]; then
    git pull origin main
fi
$COMPOSE build

# 1b. Contrôles de configuration AVANT la mise en ligne : la nouvelle image vérifie le .env
# (mentions légales, et comptes admin s'il y a une brique admin) sans toucher aux containers en service.
check_config() {
    $COMPOSE run --rm --no-deps -T -v "$APP_DIR/.env:/var/www/html/.env:ro" app php artisan "$@"
}
if ! check_config company:check; then
    echo "Erreur : informations légales incomplètes (variables COMPANY_* du .env, voir config/company.php). Rien n'a été mis en ligne." >&2
    exit 1
fi
if [ -f config/admin.php ] && ! check_config admin:check; then
    echo "Erreur : comptes admin invalides (variables ADMIN_* / CLIENT_* du .env). Rien n'a été mis en ligne." >&2
    exit 1
fi

# 2. Containers créés sans démarrer, .env injecté, puis démarrage.
# `app` d'abord et seul : au premier montage du volume storage (vide), Docker y
# recopie le contenu de l'image ; app et queue créés en même temps se
# télescopent ("failed to mkdir … file exists").
$COMPOSE up -d --no-start app
$COMPOSE up -d --no-start
inject_env "$APP_CONTAINER"
inject_env "$QUEUE_CONTAINER"
inject_env "$SCHEDULER_CONTAINER"
$COMPOSE up -d

# 3. Un cache de config précédent peut contenir des valeurs obsolètes
artisan config:clear

# 4. Attente de MySQL (bornée à ~2 min)
for i in $(seq 1 40); do
    if artisan db:show > /dev/null 2>&1; then
        break
    fi
    if [ "$i" -eq 40 ]; then
        echo "Erreur : base de données injoignable après 2 min (vérifier le .env)." >&2
        exit 1
    fi
    echo "Attente de la base de données... ($i/40)"
    sleep 3
done

# 5. Clé Laravel (première fois seulement)
if ! grep -q "^APP_KEY=base64:" .env; then
    APP_KEY=$(artisan key:generate --show)
    sed -i "s|^APP_KEY=.*|APP_KEY=$APP_KEY|" .env
    inject_env "$APP_CONTAINER"
    inject_env "$QUEUE_CONTAINER"
    inject_env "$SCHEDULER_CONTAINER"
    artisan config:clear
fi

# 6. Lien de stockage public
artisan storage:link 2>/dev/null || true

# 7. Migrations + seeders (idempotents : firstOrCreate / updateOrCreate sur slug)
artisan migrate --force
artisan db:seed --force


# 8. Purge du cache applicatif (entrées d'un déploiement précédent)
artisan cache:clear

# 9. Caches Laravel (après le .env complet et les migrations)
artisan config:cache
artisan route:cache
artisan view:cache

# 10. Permissions storage (les commandes artisan tournent en root)
$COMPOSE exec -T app chown -R www-data:www-data storage bootstrap/cache

# 11. Worker : relance avec le nouveau code et le nouveau .env
# (queue:restart avant le restart, sinon le worker neuf s'arrêterait une fois de plus)
artisan queue:restart
QUEUE_STARTED_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
$COMPOSE restart queue
# Planificateur (purge des messages de contact, tâches planifiées du projet)
$COMPOSE restart scheduler

# 12. Contrôle de santé (site + worker)
resolve_args=()
if [ -n "$HEALTH_RESOLVE" ]; then
    resolve_args=(--resolve "$HEALTH_RESOLVE")
fi
code=""
for _ in $(seq 1 10); do
    # shellcheck disable=SC2086 # CURL peut être une commande composée (smoke test)
    code=$($CURL -s -o /dev/null -w '%{http_code}' "${resolve_args[@]}" "$HEALTH_URL" || true)
    if [ "$code" = "200" ]; then
        break
    fi
    sleep 3
done
if [ "$code" != "200" ]; then
    echo "Erreur : $HEALTH_URL répond '$code' au lieu de 200." >&2
    exit 1
fi
# Le worker doit tourner, rester stable ET ne pas journaliser d'erreur : un worker
# mal configuré (base, file, SMTP) reste souvent "running" en réessayant sans fin.
restarts_before=$(docker inspect -f '{{.RestartCount}}' "$QUEUE_CONTAINER")
sleep 10
worker_errors=$(docker logs --since "$QUEUE_STARTED_AT" "$QUEUE_CONTAINER" 2>&1 | grep -c -E "\.(ERROR|CRITICAL|ALERT|EMERGENCY):|Exception" || true)
if [ "$(docker inspect -f '{{.State.Running}}' "$QUEUE_CONTAINER")" != "true" ] \
    || [ "$(docker inspect -f '{{.RestartCount}}' "$QUEUE_CONTAINER")" != "$restarts_before" ] \
    || [ "$worker_errors" != "0" ]; then
    echo "Erreur : le worker $QUEUE_CONTAINER est arrêté, redémarre en boucle ou journalise des erreurs (emails et tâches en file bloqués)." >&2
    docker logs --tail 20 "$QUEUE_CONTAINER" >&2 || true
    exit 1
fi

if [ "$(docker inspect -f '{{.State.Running}}' "$SCHEDULER_CONTAINER")" != "true" ]; then
    echo "Erreur : le planificateur $SCHEDULER_CONTAINER est arrêté (tâches planifiées non exécutées)." >&2
    docker logs --tail 20 "$SCHEDULER_CONTAINER" >&2 || true
    exit 1
fi

# @ssr-debut
# Rendu serveur (SSR), contrôlé en dernier (une panne du worker passe avant) : le site marche
# sans, mais le contenu disparaît du HTML pour les robots. On vérifie un vrai rendu (H1 dans
# le HTML de l'accueil), pas seulement que le service répond.
# Plusieurs essais sur 45 s (pause du SSR après un instant d'indisponibilité) : voir le script.
if ! CURL="$CURL" HEALTH_RESOLVE="$HEALTH_RESOLVE" "$APP_DIR/scripts/verifier-prerendu.sh" "$HEALTH_URL"; then
    echo "Erreur : l'accueil n'est pas pré-rendu (service SSR en panne ou rendu en échec). Le site est en ligne, rendu par le navigateur (voir docker logs du container ssr et de app)." >&2
    exit 1
fi
# @ssr-fin

echo "Déploiement terminé avec succès."
