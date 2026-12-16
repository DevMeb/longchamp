#!/bin/bash
# Déploiement de Le Longchamp sur le VPS (squelette DevMeb/laravel-socle).
# Lancé par le CD (GitHub Actions → SSH) ou à la main : bash /var/www/longchamp/deploy.sh
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/longchamp}"
COMPOSE="docker compose -p longchamp -f docker-compose.prod.yml"
APP_CONTAINER="lgc_app"
QUEUE_CONTAINER="lgc_queue"
SCHEDULER_CONTAINER="lgc_scheduler"
HEALTH_URL="${HEALTH_URL:-https://longchamp.devmeb.com/login}"
# Vide = pas de --resolve (smoke test local) ; par défaut, on passe par le proxy local
HEALTH_RESOLVE="${HEALTH_RESOLVE-longchamp.devmeb.com:443:127.0.0.1}"
SKIP_GIT_PULL="${SKIP_GIT_PULL:-0}"
CURL="${CURL:-curl}"
# Copies de la base faites avant une migration (hors du dépôt, lisibles par le seul compte de déploiement)
COPIES_DIR="${COPIES_DIR:-$HOME/longchamp-avant-migration}"
COPIES_GARDEES=5
WWW_DATA_UID=82   # www-data dans php:8.4.27-fpm-alpine

# Un seul déploiement à la fois (CD et lancement manuel)
exec 9>/tmp/lgc-deploy.lock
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

# Copie la base si elle a déjà des données et qu'une migration attend. Sans copie complète, pas de migration.
copier_base_avant_migration() {
    local tables statut copie
    tables=$($COMPOSE exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = \"$MYSQL_DATABASE\" AND table_name = \"migrations\""')
    if [ "$tables" = 0 ]; then
        echo "Base neuve : pas de copie avant migration."
        return 0
    fi
    # --pending : code de sortie 1 s'il y a des migrations en attente
    statut=0
    artisan migrate:status --pending=1 > /dev/null 2>&1 || statut=$?
    if [ "$statut" = 0 ]; then
        return 0
    fi

    mkdir -p "$COPIES_DIR" && chmod 700 "$COPIES_DIR"
    copie="$COPIES_DIR/base-$(date +%Y%m%d-%H%M%S).sql.gz"
    if ! (umask 077; $COMPOSE exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces "$MYSQL_DATABASE"' | gzip > "$copie.tmp") \
        || ! gzip -dc "$copie.tmp" | tail -n 1 | grep -q '^-- Dump completed'; then
        rm -f "$copie.tmp"
        echo "Erreur : copie de la base impossible. Aucune migration n'a été lancée." >&2
        return 1
    fi
    mv "$copie.tmp" "$copie"
    echo "Copie avant migration : $copie"
    # Les plus anciennes contiennent des données personnelles : seules les dernières restent
    find "$COPIES_DIR" -maxdepth 1 -name 'base-*.sql.gz' | sort -r | tail -n +$((COPIES_GARDEES + 1)) | xargs -r rm -f
    DERNIERE_COPIE="$copie"
}

# 0. Réglages indispensables du .env, AVANT de construire : un échec laisse l'ancienne version en ligne
for ligne in APP_ENV=production APP_DEBUG=false; do
    if ! grep -qx "$ligne" .env; then
        echo "Erreur : le .env doit contenir la ligne $ligne. Rien n'a été mis en ligne." >&2
        exit 1
    fi
done

if grep -q '^APP_URL=https://' .env && ! grep -qx 'SESSION_SECURE_COOKIE=true' .env; then
    echo "Erreur : le .env doit contenir la ligne SESSION_SECURE_COOKIE=true. Rien n'a été mis en ligne." >&2
    exit 1
fi

# 1. Code + images
if [ "$SKIP_GIT_PULL" != "1" ]; then
    git pull origin main
fi
$COMPOSE build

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

# 7. Migrations, puis rôles et permissions de config/roles.php.
# JAMAIS de seeder ici (règle du projet) : l'ancienne application recréait des locataires à chaque
# déploiement. Le compte du patron se crée à la main : php artisan compte:definir (deploy/README.md).
DERNIERE_COPIE=""
copier_base_avant_migration
if ! artisan migrate --force; then
    echo "Erreur : migration en échec." >&2
    if [ -n "$DERNIERE_COPIE" ]; then
        echo "Base de départ : $DERNIERE_COPIE (retour arrière : deploy/README.md, § 5 ter)." >&2
    fi
    exit 1
fi
artisan roles:synchroniser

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
# Planificateur (tâches de nuit, routes/console.php)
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


echo "Déploiement terminé avec succès."
