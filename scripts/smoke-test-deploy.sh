#!/bin/bash
# Smoke test LOCAL de deploy.sh, de bout en bout (jamais utilisé en production).
# Lance deploy.sh deux fois sur une stack Docker locale, puis vérifie : site
# joignable, worker et planificateur actifs, comptes admin non dupliqués, formulaire de
# contact réellement traité par la file, mentions légales contrôlées, app injoignable
# depuis sites_network. Nettoie tout à la fin (down -v).
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT" || exit 1

COMPOSE="docker compose -p __PROJET__ -f docker-compose.prod.yml"
CURL_IMAGE="curlimages/curl:8.17.0"
export CURL="docker run --rm --network sites_network $CURL_IMAGE"
FAILS=0
CREATED_NETWORK=0
ENV_BACKUP=""

pass() { echo "  OK   $1"; }
fail() { echo "  FAIL $1"; FAILS=$((FAILS + 1)); }
check() { if [ "$2" = "$3" ]; then pass "$1 ($2)"; else fail "$1 : attendu '$3', obtenu '$2'"; fi; }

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
sed -e "s|^APP_URL=.*|APP_URL=http://__PREFIX___web|" \
    -e "s|^MAIL_MAILER=.*|MAIL_MAILER=log|" \
    -e "s|^SESSION_SECURE_COOKIE=.*|SESSION_SECURE_COOKIE=false|" \
    -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(head -c 24 /dev/urandom | base64 | tr -dc A-Za-z0-9)|" \
    -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$ROOT_PW|" \
    -e "s|^COMPANY_LEGAL_FORM=.*|COMPANY_LEGAL_FORM=SAS|" \
    -e "s|^COMPANY_ADDRESS=.*|COMPANY_ADDRESS=\"1 rue du Test, 75001 Paris\"|" \
    -e "s|^COMPANY_SIRET=.*|COMPANY_SIRET=12345678900011|" \
    -e "s|^COMPANY_RCS=.*|COMPANY_RCS=\"RCS Paris 123 456 789\"|" \
    -e "s|^COMPANY_CAPITAL=.*|COMPANY_CAPITAL=\"1 000 €\"|" \
    -e "s|^COMPANY_PHONE=.*|COMPANY_PHONE=\"01 02 03 04 05\"|" \
    -e "s|^COMPANY_PUBLICATION_DIRECTOR=.*|COMPANY_PUBLICATION_DIRECTOR=\"Jeanne Test\"|" \
    -e "s|^ADMIN_EMAIL=.*|ADMIN_EMAIL=admin@example.com|" \
    -e "s|^ADMIN_PASSWORD=.*|ADMIN_PASSWORD=Smoke-test-admin-42|" \
    -e "s|^CLIENT_EMAIL=.*|CLIENT_EMAIL=client@example.com|" \
    -e "s|^CLIENT_PASSWORD=.*|CLIENT_PASSWORD=Smoke-test-client-42|" \
    .env.production.example > .env
chmod 600 .env

run_deploy() {
    SKIP_GIT_PULL=1 APP_DIR="$ROOT" HEALTH_URL="http://__PREFIX___web/" HEALTH_RESOLVE="" ./deploy.sh > "$1" 2>&1
}
count() { docker exec __PREFIX___db mysql -uroot -p"$ROOT_PW" -N -e "SELECT COUNT(*) FROM __PROJET_DB__.$1" 2>/dev/null; }
http() { $CURL -s -o /dev/null -w '%{http_code}' "$1"; }

LOG_DIR="$(mktemp -d)"

echo "== 1. Premier déploiement"
run_deploy "$LOG_DIR/deploy1.log"; rc=$?
check "deploy.sh (1) code de sortie" "$rc" 0
[ "$rc" = 0 ] || tail -20 "$LOG_DIR/deploy1.log"
check "__PREFIX___queue en marche" "$(docker inspect -f '{{.State.Running}}' __PREFIX___queue 2>/dev/null)" true
check "GET /" "$(http http://__PREFIX___web/)" 200
check "__PREFIX___scheduler en marche" "$(docker inspect -f '{{.State.Running}}' __PREFIX___scheduler 2>/dev/null)" true
check "GET /contact" "$(http http://__PREFIX___web/contact)" 200
check "GET /mentions-legales" "$(http http://__PREFIX___web/mentions-legales)" 200
check "GET /sitemap.xml" "$(http http://__PREFIX___web/sitemap.xml)" 200
# Fichier statique absent : 404 rendu par Laravel (page du site), pas par nginx. Garantit aussi
# qu'une route dont l'adresse finit par .png/.jpg/.css… atteint PHP (voir docker/nginx).
absent=$($CURL -s -w '\n%{http_code}' "http://__PREFIX___web/absent-$$.png")
check "fichier .png absent : 404" "$(tail -1 <<<"$absent")" 404
if grep -q '<center>nginx</center>' <<<"$absent"; then fail "fichier .png absent : page 404 brute de nginx (la requête n'atteint pas Laravel)"; else pass "fichier .png absent : 404 rendu par Laravel"; fi
# lecture complète avant grep : `grep -q` fermerait le tube en cours de transfert (pipefail → faux échec)
home_html=$($CURL -s http://__PREFIX___web/)
if grep -q "__NOM_SITE__" <<<"$home_html"; then pass "accueil contient __NOM_SITE__"; else fail "accueil sans __NOM_SITE__"; fi
# @ssr-debut
# Rendu serveur : le contenu (H1) est dans le HTML envoyé, et les meta ne sont pas doublées
check "__PREFIX___ssr en bonne santé" "$(docker inspect -f '{{.State.Health.Status}}' __PREFIX___ssr 2>/dev/null)" healthy
check "accueil pré-rendu (H1 dans le HTML)" "$(grep -c '<h1' <<<"$home_html")" 1
# @ssr-fin
# Dans le <head> seulement : avec le SSR, les SVG du corps peuvent avoir leur propre <title> d'accessibilité
home_head=$(sed -n '/<head>/,/<\/head>/p' <<<"$home_html")
check "une seule balise title dans le head" "$(grep -o '<title' <<<"$home_head" | wc -l)" 1
check "une seule meta description" "$(grep -o 'name="description"' <<<"$home_head" | wc -l)" 1

# @ssr-debut
echo "== 1c. SSR injoignable juste avant le contrôle de fin de déploiement : pas d'échec à tort"
# Une requête pendant que le container ssr est arrêté pose la pause de 30 s (App\Seo\ServiceSsr) ;
# le service revient aussitôt, mais un contrôle en un seul essai échouerait pendant la pause.
docker stop __PREFIX___ssr >/dev/null
$CURL -s -o /dev/null http://__PREFIX___web/
docker start __PREFIX___ssr >/dev/null
for _ in $(seq 1 30); do [ "$(docker inspect -f '{{.State.Health.Status}}' __PREFIX___ssr)" = healthy ] && break; sleep 2; done
ESSAIS=1 HEALTH_RESOLVE="" scripts/verifier-prerendu.sh http://__PREFIX___web/ >/dev/null 2>&1; rc_unique=$?
check "un seul essai pendant la pause échoue (preuve que la pause est active)" "$rc_unique" 1
HEALTH_RESOLVE="" scripts/verifier-prerendu.sh http://__PREFIX___web/ >/dev/null 2>&1; rc=$?
check "contrôle du pré-rendu avec nouveaux essais : réussit après la pause" "$rc" 0
# @ssr-fin

echo "== 1b. app recréé seul avec une autre IP (déploiement de code PHP seul) : le site doit répondre"
APP_NET=$(docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}' __PREFIX___app)
ip_avant=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' __PREFIX___app)
docker rm -f __PREFIX___app >/dev/null
# Un container de passage prend l'IP libérée : app en reçoit forcément une autre
docker run -d --rm --name __PREFIX___ip-test --network "$APP_NET" "$CURL_IMAGE" sleep 120 >/dev/null
$COMPOSE up -d --no-start --no-deps app >/dev/null 2>&1
tar -C "$ROOT" --owner=82 --group=82 --mode=600 -cf - .env | docker cp -a - __PREFIX___app:/var/www/html/
$COMPOSE start app >/dev/null 2>&1
ip_apres=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' __PREFIX___app)
if [ "$ip_avant" != "$ip_apres" ]; then pass "IP de app changée ($ip_avant → $ip_apres)"; else fail "IP de app inchangée, test non concluant"; fi
code=""; for _ in $(seq 1 10); do code=$(http http://__PREFIX___web/); [ "$code" = 200 ] && break; sleep 2; done
check "GET / après recréation de app seul" "$code" 200
docker rm -f __PREFIX___ip-test >/dev/null 2>&1

# Comptes admin attendus : 2 avec la brique admin (ADMIN + CLIENT), 0 sur un site vitrine
if [ -f config/admin.php ]; then USERS=2; else USERS=0; fi

echo "== 2. Comptes admin créés par le seeder"
check "users" "$(count users)" "$USERS"

echo "== 3. Second déploiement (base conservée, pas de doublon)"
run_deploy "$LOG_DIR/deploy2.log"; rc=$?
check "deploy.sh (2) code de sortie" "$rc" 0
[ "$rc" = 0 ] || tail -20 "$LOG_DIR/deploy2.log"
check "users après redéploiement" "$(count users)" "$USERS"

echo "== 4. Formulaire de contact traité par la file d'attente"
code=$(docker run --rm --network sites_network --entrypoint sh "$CURL_IMAGE" -c '
    j=/tmp/jar
    curl -s -c $j -b $j -o /dev/null http://__PREFIX___web/contact
    t=$(grep XSRF-TOKEN $j | awk "{print \$7}" | sed "s/%3D/=/g")
    curl -s -c $j -b $j -o /dev/null -w "%{http_code}" -X POST http://__PREFIX___web/contact \
      -H "X-XSRF-TOKEN: $t" -H "Referer: http://__PREFIX___web/contact" \
      --data-urlencode "name=Jean Test" --data-urlencode "email=jean.test@example.com" \
      --data-urlencode "message=Smoke test du déploiement"')
check "POST /contact" "$code" 302
check "message enregistré" "$(count contact_messages)" 1
done_seen=0
for _ in $(seq 1 15); do
    if docker logs __PREFIX___queue 2>&1 | grep -q "NewContactMessageMail.*DONE"; then done_seen=1; break; fi
    sleep 2
done
check "mail traité par __PREFIX___queue (DONE)" "$done_seen" 1
check "table jobs vide" "$(count jobs)" 0

echo "== 5. Isolation réseau"
$CURL -s -o /dev/null --max-time 5 http://__PREFIX___app:9000/ >/dev/null 2>&1; rc=$?
if [ "$rc" != 0 ]; then pass "__PREFIX___app injoignable depuis sites_network (curl rc=$rc)"; else fail "__PREFIX___app joignable depuis sites_network"; fi

echo "== 6. Mentions légales incomplètes : le déploiement doit échouer"
sed -i "s|^COMPANY_SIRET=.*|COMPANY_SIRET=|" .env
run_deploy "$LOG_DIR/deploy-legal.log"; rc=$?
if [ "$rc" != 0 ] && grep -q "légales" "$LOG_DIR/deploy-legal.log"; then pass "deploy.sh refuse un SIRET vide (rc=$rc)"; else fail "SIRET vide non détecté (rc=$rc)"; tail -5 "$LOG_DIR/deploy-legal.log"; fi
sed -i "s|^COMPANY_SIRET=.*|COMPANY_SIRET=12345678900011|" .env
check "site toujours en ligne après le refus" "$(http http://__PREFIX___web/)" 200

if [ -f config/admin.php ]; then
    echo "== 6b. Mot de passe admin faible : le déploiement doit échouer avant la mise en ligne"
    sed -i "s|^ADMIN_PASSWORD=.*|ADMIN_PASSWORD=changeme|" .env
    run_deploy "$LOG_DIR/deploy-admin.log"; rc=$?
    if [ "$rc" != 0 ] && grep -q "ADMIN_PASSWORD" "$LOG_DIR/deploy-admin.log"; then pass "deploy.sh refuse ADMIN_PASSWORD=changeme (rc=$rc)"; else fail "mot de passe faible non détecté (rc=$rc)"; tail -5 "$LOG_DIR/deploy-admin.log"; fi
    sed -i "s|^ADMIN_PASSWORD=.*|ADMIN_PASSWORD=Smoke-test-admin-42|" .env
    check "site toujours en ligne après le refus" "$(http http://__PREFIX___web/)" 200
fi

echo "== 7. Worker en échec permanent : le déploiement doit échouer"
sed -i "s|^QUEUE_CONNECTION=.*|QUEUE_CONNECTION=redis|" .env
run_deploy "$LOG_DIR/deploy3.log"; rc=$?
if [ "$rc" != 0 ] && grep -q "worker" "$LOG_DIR/deploy3.log"; then pass "deploy.sh échoue sur worker en boucle (rc=$rc)"; else fail "worker en boucle non détecté (rc=$rc)"; tail -5 "$LOG_DIR/deploy3.log"; fi

rm -rf "$LOG_DIR"
echo "== Résultat : $FAILS échec(s)"
exit "$FAILS"
