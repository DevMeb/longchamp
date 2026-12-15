#!/bin/bash
# Retire le rendu serveur (SSR) d'un projet issu du squelette : application web dont aucune page
# publique n'a besoin d'être trouvée sur Google (le SSR ne sert qu'au référencement).
# Une application AVEC des pages publiques à référencer garde le SSR : il est déjà limité aux
# pages publiques (admin et connexion exclues dans app/Seo/ServiceSsr.php).
# À lancer une seule fois, à la racine du projet (dépôt git), juste après la création du projet :
#   bash scripts/retirer-ssr.sh
# Refuse de toucher à quoi que ce soit si un fichier du SSR a été modifié sans être commité, si un
# marqueur manque, ou si du code en dehors du SSR l'utilise : le projet n'est jamais laissé à moitié.
set -euo pipefail
cd "$(dirname "$0")/.."

# Fichiers exacts du SSR (à tenir à jour quand le SSR évolue dans le squelette)
FICHIERS=(
    app/Seo/ServiceSsr.php
    resources/js/ssr.ts
    scripts/verifier-prerendu.sh
    tests/Feature/Seo/ServiceSsrTest.php
)
# Fichier → nombre exact de lignes terminées par « @ssr »
declare -A LIGNES=([app/Providers/AppServiceProvider.php]=2 [resources/js/app.ts]=2 [vite.config.js]=1)
# Fichier → nombre exact de blocs « @ssr-debut » … « @ssr-fin »
declare -A BLOCS=([vite.config.js]=1 [docker/php/Dockerfile]=2 [docker-compose.prod.yml]=2 [deploy.sh]=1 [scripts/smoke-test-deploy.sh]=2)
BUILD_SSR='"build": "vite build && vite build --ssr",'

# 1. Vérifications : rien n'est modifié tant qu'une seule échoue
problemes=()
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || problemes+=("le projet doit être un dépôt git")
for f in "${FICHIERS[@]}"; do [ -f "$f" ] || problemes+=("fichier absent : $f"); done
for f in "${!LIGNES[@]}"; do
    n=$(grep -c '@ssr$' "$f" 2>/dev/null || true)
    [ "$n" = "${LIGNES[$f]}" ] || problemes+=("$f : ${LIGNES[$f]} ligne(s) marquée(s) @ssr attendue(s), $n trouvée(s)")
done
for f in "${!BLOCS[@]}"; do
    debut=$(grep -c '@ssr-debut$' "$f" 2>/dev/null || true)
    fin=$(grep -c '@ssr-fin$' "$f" 2>/dev/null || true)
    [ "$debut" = "${BLOCS[$f]}" ] && [ "$fin" = "${BLOCS[$f]}" ] \
        || problemes+=("$f : ${BLOCS[$f]} bloc(s) @ssr-debut/@ssr-fin attendu(s), $debut/$fin trouvé(s)")
done
n=$(grep -v '@ssr$' resources/js/app.ts 2>/dev/null | grep -c 'createSSRApp' || true)
[ "$n" = 2 ] || problemes+=("resources/js/app.ts : 2 createSSRApp attendus, $n trouvé(s)")
grep -qF "$BUILD_SSR" package.json 2>/dev/null || problemes+=("package.json : script build du SSR introuvable ($BUILD_SSR)")
if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    modifs=$(git status --porcelain -- "${FICHIERS[@]}" "${!LIGNES[@]}" "${!BLOCS[@]}" package.json 2>/dev/null || true)
    [ -z "$modifs" ] || problemes+=("modifications non commitées dans les fichiers du SSR (commiter d'abord)")
fi
usages=$(grep -rnE 'ServiceSsr|ssr\.(js|ts)' app bootstrap config resources routes tests \
    --exclude=ServiceSsr.php --exclude=ServiceSsrTest.php --exclude=ssr.ts 2>/dev/null | grep -vE '@ssr$|retirer-ssr' || true)
[ -z "$usages" ] || problemes+=("le SSR est utilisé en dehors de ses fichiers :"$'\n'"$usages")

if [ ${#problemes[@]} -gt 0 ]; then
    echo "Retrait annulé, rien n'a été modifié :" >&2
    printf '  - %s\n' "${problemes[@]}" >&2
    exit 1
fi

# 2. Retrait
rm "${FICHIERS[@]}"
for f in "${!BLOCS[@]}"; do sed -i '/@ssr-debut$/,/@ssr-fin$/d' "$f"; done
for f in "${!LIGNES[@]}"; do sed -i '/@ssr$/d' "$f"; done
sed -i 's/createSSRApp/createApp/g' resources/js/app.ts
sed -i "s/$BUILD_SSR/\"build\": \"vite build\",/" package.json
rm -f tests/scripts/retirer-ssr.test.sh
rmdir tests/scripts 2>/dev/null || true
rm -- "$0"

echo "SSR retiré. Lancer : make test"
