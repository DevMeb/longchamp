#!/bin/bash
# Smoke test LOCAL de deploy.sh, de bout en bout (jamais utilisé en production).
# Lance deploy.sh deux fois sur une stack Docker locale, puis vérifie : site
# joignable, worker et planificateur actifs, file d'attente réellement traitée, compte du patron
# conservé d'un déploiement à l'autre, seeders refusés, sauvegarde et restauration, app injoignable
# depuis sites_network. Nettoie tout à la fin (down -v).
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT" || exit 1

COMPOSE="docker compose -p longchamp -f docker-compose.prod.yml"
CURL_IMAGE="curlimages/curl:8.17.0"
export CURL="docker run --rm --network sites_network $CURL_IMAGE"
FAILS=0
CREATED_NETWORK=0
ENV_BACKUP=""

pass() { echo "  OK   $1"; }
fail() { echo "  FAIL $1"; FAILS=$((FAILS + 1)); }
check() { if [ "$2" = "$3" ]; then pass "$1 ($2)"; else fail "$1 : attendu '$3', obtenu '$2'"; fi; }

# Le nettoyage supprime les volumes du projet « longchamp », le même nom qu'en production : refuser
# de démarrer sur le serveur, ou si une pile existe déjà.
if [[ "$ROOT" == /var/www/* ]] || docker container inspect lgc_db >/dev/null 2>&1 \
    || docker volume inspect longchamp_lgc_db_data >/dev/null 2>&1; then
    echo "STOP : essai LOCAL uniquement (dossier /var/www, ou pile lgc_* déjà présente). Rien n'a été fait." >&2
    exit 1
fi

# shellcheck disable=SC2329 # appelée par trap EXIT
cleanup() {
    echo "== Nettoyage"
    $COMPOSE down -v --remove-orphans >/dev/null 2>&1
    [ "$CREATED_NETWORK" = 1 ] && docker network rm sites_network >/dev/null 2>&1
    rm -f .env
    if [ -n "$ENV_BACKUP" ]; then mv "$ENV_BACKUP" .env; fi
}
trap cleanup EXIT

# Réseau externe attendu par le compose (existe sur le VPS)
if ! docker network inspect sites_network >/dev/null 2>&1; then
    docker network create sites_network >/dev/null
    CREATED_NETWORK=1
fi

# .env de test (le .env de développement local est mis de côté puis restauré)
if [ -f .env ]; then
    ENV_BACKUP="$(mktemp "$ROOT/.env.smoke-backup.XXXXXX")"
    mv .env "$ENV_BACKUP"
fi
ROOT_PW="$(head -c 24 /dev/urandom | base64 | tr -dc A-Za-z0-9)"
sed -e "s|^APP_URL=.*|APP_URL=http://lgc_web|" \
    -e "s|^MAIL_MAILER=.*|MAIL_MAILER=log|" \
    -e "s|^TECH_ALERT_EMAIL=.*|TECH_ALERT_EMAIL=technique@example.test|" \
    -e "s|^MAIL_FROM_ADDRESS=.*|MAIL_FROM_ADDRESS=hotel@example.test|" \
    -e "s|^LOG_LEVEL=.*|LOG_LEVEL=debug|" \
    -e "s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=false|" \
    -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(head -c 24 /dev/urandom | base64 | tr -dc A-Za-z0-9)|" \
    -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$ROOT_PW|" \
    .env.production.example > .env
chmod 600 .env

run_deploy() {
    SKIP_GIT_PULL=1 APP_DIR="$ROOT" COPIES_DIR="$LOG_DIR/copies" HEALTH_URL="http://lgc_web/login" HEALTH_RESOLVE="" ./deploy.sh > "$1" 2>&1
}
count() { docker exec lgc_db mysql -uroot -p"$ROOT_PW" -N -e "SELECT COUNT(*) FROM longchamp.$1" 2>/dev/null; }
http() { $CURL -s -o /dev/null -w '%{http_code}' "$1"; }

LOG_DIR="$(mktemp -d)"

echo "== 1. Premier déploiement"
run_deploy "$LOG_DIR/deploy1.log"; rc=$?
check "deploy.sh (1) code de sortie" "$rc" 0
[ "$rc" = 0 ] || tail -20 "$LOG_DIR/deploy1.log"
check "lgc_queue en marche" "$(docker inspect -f '{{.State.Running}}' lgc_queue 2>/dev/null)" true
check "GET / (non connecté) : redirection" "$(http http://lgc_web/)" 302
check "GET /login" "$(http http://lgc_web/login)" 200
check "GET /hotel (non connecté) : redirection" "$(http http://lgc_web/hotel)" 302
check "lgc_scheduler en marche" "$(docker inspect -f '{{.State.Running}}' lgc_scheduler 2>/dev/null)" true
# Fichier statique absent : 404 rendu par Laravel (page du site), pas par nginx. Garantit aussi
# qu'une route dont l'adresse finit par .png/.jpg/.css… atteint PHP (voir docker/nginx).
absent=$($CURL -s -w '\n%{http_code}' "http://lgc_web/absent-$$.png")
check "fichier .png absent : 404" "$(tail -1 <<<"$absent")" 404
if grep -q '<center>nginx</center>' <<<"$absent"; then fail "fichier .png absent : page 404 brute de nginx (la requête n'atteint pas Laravel)"; else pass "fichier .png absent : 404 rendu par Laravel"; fi
# lecture complète avant grep : `grep -q` fermerait le tube en cours de transfert (pipefail → faux échec)
home_html=$($CURL -s http://lgc_web/login)
if grep -q "Le Longchamp" <<<"$home_html"; then pass "connexion contient Le Longchamp"; else fail "connexion sans Le Longchamp"; fi
# Service worker et manifeste : jamais en cache long (un téléphone garderait une vieille version)
sw=$($CURL -sI http://lgc_web/sw.js); manifeste=$($CURL -sI http://lgc_web/manifest.webmanifest)
check "sw.js sans cache" "$(grep -ci 'cache-control: no-cache' <<<"$sw")" 1
check "type du manifeste" "$(grep -ci 'content-type: application/manifest+json' <<<"$manifeste")" 1

echo "== 1b. app recréé seul avec une autre IP (déploiement de code PHP seul) : le site doit répondre"
APP_NET=$(docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}' lgc_app)
ip_avant=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' lgc_app)
docker rm -f lgc_app >/dev/null
# Un container de passage prend l'IP libérée : app en reçoit forcément une autre
docker run -d --rm --name lgc_ip-test --network "$APP_NET" "$CURL_IMAGE" sleep 120 >/dev/null
$COMPOSE up -d --no-start --no-deps app >/dev/null 2>&1
tar -C "$ROOT" --owner=82 --group=82 --mode=600 -cf - .env | docker cp -a - lgc_app:/var/www/html/
$COMPOSE start app >/dev/null 2>&1
ip_apres=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' lgc_app)
if [ "$ip_avant" != "$ip_apres" ]; then pass "IP de app changée ($ip_avant → $ip_apres)"; else fail "IP de app inchangée, test non concluant"; fi
code=""; for _ in $(seq 1 10); do code=$(http http://lgc_web/login); [ "$code" = 200 ] && break; sleep 2; done
check "GET /login après recréation de app seul" "$code" 200
docker rm -f lgc_ip-test >/dev/null 2>&1

echo "== 2. Aucun compte créé par le déploiement ; seeders refusés en production"
check "users" "$(count users)" 0
check "rôles" "$(count roles)" 1
docker exec lgc_app php artisan db:seed --force >/dev/null 2>&1; rc=$?
check "db:seed --force refusé" "$rc" 1
check "users après db:seed" "$(count users)" 0

echo "== 3. Compte du patron créé à la main, conservé par un second déploiement"
docker exec -i lgc_app php artisan compte:definir patron@example.test --nom="Patron Fictif" --role=patron \
    < <(printf 'Essai-De-Deploiement-42\nEssai-De-Deploiement-42\n') > "$LOG_DIR/compte.log" 2>&1; rc=$?
check "compte:definir code de sortie" "$rc" 0
[ "$rc" = 0 ] || tail -5 "$LOG_DIR/compte.log"
run_deploy "$LOG_DIR/deploy2.log"; rc=$?
check "deploy.sh (2) code de sortie" "$rc" 0
[ "$rc" = 0 ] || tail -20 "$LOG_DIR/deploy2.log"
check "users après redéploiement" "$(count users)" 1
code=$(docker run --rm --network sites_network --entrypoint sh "$CURL_IMAGE" -c '
    j=/tmp/jar
    curl -s -c $j -b $j -o /dev/null http://lgc_web/login
    t=$(grep XSRF-TOKEN $j | awk "{print \$7}" | sed "s/%3D/=/g")
    curl -s -c $j -b $j -o /dev/null -X POST http://lgc_web/login -H "X-XSRF-TOKEN: $t" \
      --data-urlencode "email=patron@example.test" --data-urlencode "password=Essai-De-Deploiement-42"
    curl -s -b $j -o /dev/null -w "%{http_code}" http://lgc_web/hotel')
check "connexion du patron puis GET /hotel" "$code" 200

echo "== 4. Tâche traitée par la file d'attente"
docker exec lgc_app php artisan tinker --execute 'Illuminate\Support\Facades\Artisan::queue("about");' >/dev/null 2>&1
done_seen=0
for _ in $(seq 1 15); do
    if docker logs lgc_queue 2>&1 | grep -qE "about .*DONE"; then done_seen=1; break; fi
    sleep 2
done
check "tâche traitée par lgc_queue (DONE)" "$done_seen" 1
check "table jobs vide" "$(count jobs)" 0

echo "== 4a. PDF : polices de la charte lisibles et dossier accessible à PHP"
pdf=$(docker exec -u www-data lgc_app php artisan tinker --execute '$e = App\Settings\Models\Establishment::current(); $e->iban = "FICTIF"; echo substr_count(Barryvdh\DomPDF\Facade\Pdf::loadView("pdf.recu", ["etablissement" => $e, "signature" => null, "cachet" => null, "numero" => "X", "locataire" => "X", "montant" => "X", "en_lettres" => "X", "date" => "X", "factures" => [], "avance" => null, "caution" => null])->output(), "Atkinson") > 0 ? "oui" : "non";' 2>&1 | tail -n 1)
check "police de la charte dans un PDF" "$pdf" oui

echo "== 4b. Sauvegarde (base + documents), puis restauration"
docker exec -u www-data lgc_app sh -c 'mkdir -p storage/app/private && echo essai > storage/app/private/essai.txt'
DEST="$LOG_DIR/sauvegarde" GROUPE="$(id -gn)" bash deploy/sauvegarde/backup-longchamp.sh; rc=$?
check "backup-longchamp.sh code de sortie" "$rc" 0
[ "$rc" = 0 ] || cat "$LOG_DIR/sauvegarde/backup.log"
check "document dans l'archive" "$(tar xzOf "$LOG_DIR"/sauvegarde/documents-*.tar.gz private/essai.txt 2>/dev/null)" essai
docker exec lgc_db mysql -uroot -p"$ROOT_PW" -e "CREATE DATABASE essai_restauration" 2>/dev/null
gzip -dc "$LOG_DIR"/sauvegarde/base-*.sql.gz | docker exec -i lgc_db mysql -uroot -p"$ROOT_PW" essai_restauration 2>/dev/null
check "compte retrouvé dans la base restaurée" "$(docker exec lgc_db mysql -uroot -p"$ROOT_PW" -N -e "SELECT email FROM essai_restauration.users" 2>/dev/null)" patron@example.test
docker exec lgc_app php artisan sauvegarde:verifier >/dev/null 2>&1; check "sauvegarde notée dans l'application" "$?" 0
DB_CONTAINER=absent DEST="$LOG_DIR/sauvegarde-ko" bash deploy/sauvegarde/backup-longchamp.sh; rc=$?
check "sauvegarde impossible : échec signalé" "$rc" 1

echo "== 4c. Bloc de restauration du guide (deploy/README.md), exécuté tel quel"
Q=$(basename "$(find "$LOG_DIR/sauvegarde" -name 'base-*.sql.gz' | head -1)" .sql.gz); Q=${Q#base-}
docker exec lgc_db mysql -uroot -p"$ROOT_PW" -e "DELETE FROM longchamp.model_has_roles; DELETE FROM longchamp.users" 2>/dev/null
docker exec -u www-data lgc_app sh -c 'echo abime > storage/app/private/essai.txt'
sed -n '/^restaurer() {/,/^}; restaurer/p' deploy/README.md | sed -e "s|D=/var/backups/longchamp|D=$LOG_DIR/sauvegarde|" -e "s|AAAAMMJJ-HHMM|$Q|" > "$LOG_DIR/restaurer.sh"
check "bloc trouvé dans le guide" "$(grep -c 'OK restauration' "$LOG_DIR/restaurer.sh")" 1
bash "$LOG_DIR/restaurer.sh" > "$LOG_DIR/restaurer.log" 2>&1
check "bloc de restauration terminé" "$(tail -n 1 "$LOG_DIR/restaurer.log")" "OK restauration"
check "compte revenu" "$(count users)" 1
check "document revenu" "$(docker exec lgc_app cat storage/app/private/essai.txt)" essai
check "site après restauration" "$(http http://lgc_web/login)" 200

echo "== 4d. Migration ratée : base copiée avant, retour arrière du guide"
check "aucune copie sans migration en attente" "$(find "$LOG_DIR/copies" -name 'base-*' 2>/dev/null | wc -l | tr -d ' ')" 0
# Dernière migration « oubliée » : la relancer échoue, ses tables existent déjà
docker exec lgc_db mysql -uroot -p"$ROOT_PW" -e "DELETE FROM longchamp.migrations ORDER BY id DESC LIMIT 1" 2>/dev/null
run_deploy "$LOG_DIR/deploy-migration.log"; rc=$?
check "deploy.sh s'arrête sur la migration" "$(grep -c '^Base de départ : ' "$LOG_DIR/deploy-migration.log")-$rc" "1-1"
copie=$(find "$LOG_DIR/copies" -name 'base-*.sql.gz' | head -1)
check "copie réservée au compte de déploiement" "$(stat -c %a "$copie" 2>/dev/null)" 600
sed -n '/^retour() {/,/^}; retour/p' deploy/README.md | sed -e "s|F=FICHIER; C=COMMIT|F=$copie; C=HEAD|" -e "s|cd /var/www/longchamp|cd $ROOT|" -e '/git checkout --detach/d' -e '/SKIP_GIT_PULL=1/d' > "$LOG_DIR/retour.sh"
bash "$LOG_DIR/retour.sh" > "$LOG_DIR/retour.log" 2>&1; rc=$?
check "base d'avant restaurée" "$rc-$(count users)" "0-1"
# Remet la ligne retirée plus haut, puis déploie : c'est ce que fait la version d'avant
derniere=$(find database/migrations -name '*.php' -exec basename {} .php \; | sort | tail -1)
docker exec lgc_db mysql -uroot -p"$ROOT_PW" -e "INSERT INTO longchamp.migrations (migration, batch) VALUES ('$derniere', 1)" 2>/dev/null
run_deploy "$LOG_DIR/deploy-retour.log"; rc=$?
check "redéploiement après retour arrière" "$rc" 0
[ "$rc" = 0 ] || tail -20 "$LOG_DIR/deploy-retour.log"

echo "== 5. Isolation réseau"
$CURL -s -o /dev/null --max-time 5 http://lgc_app:9000/ >/dev/null 2>&1; rc=$?
if [ "$rc" != 0 ]; then pass "lgc_app injoignable depuis sites_network (curl rc=$rc)"; else fail "lgc_app joignable depuis sites_network"; fi

echo "== 5b. Base arrêtée : le planificateur s'arrête aussi, mais Mehdi est prévenu (une seule fois)"
docker stop lgc_db >/dev/null
docker exec lgc_scheduler php artisan schedule:run > "$LOG_DIR/panne.log" 2>&1
docker exec lgc_scheduler php artisan schedule:run >> "$LOG_DIR/panne.log" 2>&1
docker logs lgc_scheduler >> "$LOG_DIR/panne.log" 2>&1
docker logs lgc_queue >> "$LOG_DIR/panne.log" 2>&1
check "e-mail technique, base injoignable" "$(grep -c 'Problème sur Le Longchamp : base de données injoignable' "$LOG_DIR/panne.log")" 1
docker start lgc_db >/dev/null
for _ in $(seq 1 30); do [ "$(docker inspect -f '{{.State.Health.Status}}' lgc_db)" = healthy ] && break; sleep 2; done
check "site de retour avec la base" "$(http http://lgc_web/login)" 200

echo "== 6. Mode debug laissé actif : le déploiement doit échouer avant la mise en ligne"
sed -i "s|^APP_DEBUG=.*|APP_DEBUG=true|" .env
run_deploy "$LOG_DIR/deploy-debug.log"; rc=$?
if [ "$rc" != 0 ] && grep -q "APP_DEBUG=false" "$LOG_DIR/deploy-debug.log"; then pass "deploy.sh refuse APP_DEBUG=true (rc=$rc)"; else fail "APP_DEBUG=true non détecté (rc=$rc)"; tail -5 "$LOG_DIR/deploy-debug.log"; fi
sed -i "s|^APP_DEBUG=.*|APP_DEBUG=false|" .env
check "site toujours en ligne après le refus" "$(http http://lgc_web/login)" 200

echo "== 7. Worker en échec permanent : le déploiement doit échouer"
sed -i "s|^QUEUE_CONNECTION=.*|QUEUE_CONNECTION=redis|" .env
run_deploy "$LOG_DIR/deploy3.log"; rc=$?
if [ "$rc" != 0 ] && grep -q "worker" "$LOG_DIR/deploy3.log"; then pass "deploy.sh échoue sur worker en boucle (rc=$rc)"; else fail "worker en boucle non détecté (rc=$rc)"; tail -5 "$LOG_DIR/deploy3.log"; fi

rm -rf "$LOG_DIR"
echo "== Résultat : $FAILS échec(s)"
exit "$FAILS"
