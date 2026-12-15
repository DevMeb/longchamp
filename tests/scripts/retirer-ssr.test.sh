#!/bin/bash
# Test de scripts/retirer-ssr.sh sur des copies du dépôt (fichiers suivis par git uniquement).
# Usage : bash tests/scripts/retirer-ssr.test.sh   (code 0 = tout OK)
set -u
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
ok=0
fail() { echo "ÉCHEC $*"; ok=1; }
TMPS=()
trap 'rm -rf "${TMPS[@]}"' EXIT

# Copie propre du dépôt dans un dossier git neuf ; affiche son chemin
copie() {
    local t; t=$(mktemp -d); TMPS+=("$t")
    (cd "$ROOT" && git ls-files -z | xargs -0 -I{} cp --parents {} "$t/")
    (cd "$t" && git init -q && git add -A && git -c user.name=t -c user.email=t@t commit -qm base)
    echo "$t"
}

# Le script doit refuser (code 1) sans rien modifier ; $1 = description, $2 = modification préalable
refus() {
    local t; t=$(copie)
    (cd "$t" && eval "$2" && git add -A && git -c user.name=t -c user.email=t@t commit -qm modif) >/dev/null 2>&1
    local avant; avant=$(cd "$t" && git status --porcelain; find . -path ./.git -prune -o -type f -print | sort | md5sum)
    (cd "$t" && bash scripts/retirer-ssr.sh > out.log 2>&1); local rc=$?
    rm -f "$t/out.log"
    local apres; apres=$(cd "$t" && git status --porcelain; find . -path ./.git -prune -o -type f -print | sort | md5sum)
    [ "$rc" = 1 ] || fail "$1 : code $rc au lieu de 1"
    [ "$avant" = "$apres" ] || fail "$1 : le projet a été modifié malgré le refus"
}

# 1. Cas nominal
T=$(copie)
(cd "$T" && bash scripts/retirer-ssr.sh > "$T.log" 2>&1) || fail "cas nominal : code $? ($(tail -1 "$T.log"))"
for f in app/Seo/ServiceSsr.php resources/js/ssr.ts tests/Feature/Seo/ServiceSsrTest.php \
         scripts/retirer-ssr.sh tests/scripts/retirer-ssr.test.sh; do
    [ -e "$T/$f" ] && fail "reste : $f"
done
traces=$(cd "$T" && grep -rnE '@ssr|ServiceSsr|createSSRApp|ssr\.(js|ts)|--ssr|target: ssr|AS ssr|_ssr\b|INERTIA_SSR_URL' \
    app bootstrap routes resources tests scripts deploy.sh docker docker-compose.prod.yml vite.config.js package.json 2>/dev/null)
[ -z "$traces" ] || fail "traces : $traces"
grep -q '"build": "vite build",' "$T/package.json" || fail "script build non rétabli"
grep -q "import { createApp, h, type DefineComponent } from 'vue';" "$T/resources/js/app.ts" || fail "createApp non rétabli"
# Le reste du déploiement est intact
grep -q 'Déploiement terminé avec succès' "$T/deploy.sh" || fail "fin de deploy.sh perdue"
grep -q '__PREFIX___web' "$T/docker-compose.prod.yml" || fail "service web perdu"
grep -q 'AS nginx' "$T/docker/php/Dockerfile" || fail "stage nginx perdu"
rm -f "$T.log"

# 2. Refus : second passage, marqueur perdu, bloc incomplet, SSR utilisé ailleurs, modifs non commitées
refus "second passage" "bash scripts/retirer-ssr.sh >/dev/null && git checkout HEAD -- scripts/retirer-ssr.sh"
refus "marqueur retiré d'une ligne" "sed -i 's|ServiceSsr::configurer(); // @ssr|ServiceSsr::configurer();|' app/Providers/AppServiceProvider.php"
refus "fin de bloc perdue" "sed -i '0,/# @ssr-fin/{/# @ssr-fin/d}' deploy.sh"
refus "SSR utilisé ailleurs" "echo '// voir App\\\\Seo\\\\ServiceSsr' >> routes/web.php"
t=$(copie); echo "// en cours" >> "$t/resources/js/ssr.ts"
(cd "$t" && bash scripts/retirer-ssr.sh > /dev/null 2>&1); rc=$?
[ "$rc" = 1 ] && [ -f "$t/resources/js/ssr.ts" ] || fail "modification non commitée : code $rc"

[ $ok = 0 ] && echo "retirer-ssr : TOUT OK" || echo "retirer-ssr : ÉCHEC"
exit $ok
