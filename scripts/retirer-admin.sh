#!/bin/bash
# Retire la brique « comptes / admin » d'un projet issu du squelette (site vitrine sans espace admin).
# À lancer une seule fois, à la racine du projet (dépôt git), juste après la création du projet :
#   bash scripts/retirer-admin.sh
# Refuse de toucher à quoi que ce soit si la brique a été modifiée, si un marqueur manque,
# ou si du code en dehors de la brique l'utilise : le projet n'est jamais laissé à moitié nettoyé.
set -euo pipefail
cd "$(dirname "$0")/.."

# Fichiers exacts de la brique (à tenir à jour quand la brique évolue dans le squelette)
FICHIERS=(
    app/Admin/AdminAccounts.php
    app/Admin/AdminServiceProvider.php
    app/Admin/Console/CheckAdminCommand.php
    app/Admin/Http/Controllers/ContactMessageController.php
    app/Admin/Policies/ContactMessagePolicy.php
    app/Auth/Http/Controllers/LoginController.php
    app/Auth/Http/Requests/LoginRequest.php
    config/admin.php
    database/seeders/AdminUserSeeder.php
    resources/js/layouts/AdminLayout.vue
    resources/js/pages/Admin/Messages/Index.vue
    resources/js/pages/Admin/Messages/Show.vue
    resources/js/pages/Auth/Login.vue
    routes/admin.php
    tests/Feature/Admin/AdminUserSeederTest.php
    tests/Feature/Admin/AnalyticsAdminTest.php
    tests/Feature/Admin/ContactMessagesAdminTest.php
    tests/Feature/Admin/LoginTest.php
    tests/Browser/ConnexionAdminTest.php
)
DOSSIERS=(app/Admin app/Auth resources/js/pages/Admin resources/js/pages/Auth tests/Feature/Admin)
# Fichier marqué → nombre exact de lignes « // @admin »
declare -A MARQUES=([bootstrap/providers.php]=2 [database/seeders/DatabaseSeeder.php]=1)

# 1. Vérifications : rien n'est modifié tant qu'une seule échoue
problemes=()
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || problemes+=("le projet doit être un dépôt git")
for f in "${FICHIERS[@]}"; do [ -f "$f" ] || problemes+=("fichier absent : $f"); done
for d in "${DOSSIERS[@]}"; do
    [ -d "$d" ] || continue
    while IFS= read -r f; do
        printf '%s\n' "${FICHIERS[@]}" | grep -qxF "$f" || problemes+=("fichier ajouté dans la brique : $f")
    done < <(find "$d" -type f | sort)
done
for f in "${!MARQUES[@]}"; do
    n=$(grep -c '// @admin' "$f" 2>/dev/null || true)
    [ "$n" = "${MARQUES[$f]}" ] || problemes+=("$f : ${MARQUES[$f]} ligne(s) // @admin attendue(s), $n trouvée(s)")
done
if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    modifs=$(git status --porcelain -- "${FICHIERS[@]}" "${DOSSIERS[@]}" "${!MARQUES[@]}" 2>/dev/null || true)
    [ -z "$modifs" ] || problemes+=("modifications non commitées dans la brique ou les fichiers marqués (commiter d'abord)")
fi
exclusions=()
for f in "${FICHIERS[@]}"; do exclusions+=(--exclude="$(basename "$f")"); done
exclusions+=(--exclude=retirer-admin.test.sh)
usages=$(grep -rnE 'App\\+(Admin|Auth)\b|AdminUserSeeder|AdminServiceProvider|admin\.messages|route\(.login' \
    app bootstrap config database resources routes tests "${exclusions[@]}" 2>/dev/null | grep -v '// @admin' || true)
[ -z "$usages" ] || problemes+=("la brique est utilisée en dehors d'elle-même :"$'\n'"$usages")

if [ ${#problemes[@]} -gt 0 ]; then
    echo "Retrait annulé, rien n'a été modifié :" >&2
    printf '  - %s\n' "${problemes[@]}" >&2
    exit 1
fi

# 2. Retrait
rm "${FICHIERS[@]}"
for d in "${DOSSIERS[@]}"; do [ -d "$d" ] && find "$d" -depth -type d -empty -delete; done
for f in "${!MARQUES[@]}"; do sed -i '/\/\/ @admin/d' "$f"; done
for f in .env.example .env.production.example; do
    [ -f "$f" ] && sed -i -E '/^# Brique admin/d; /^(ADMIN|CLIENT)_[A-Z_]*=/d' "$f"
done
rm -f tests/scripts/retirer-admin.test.sh
rmdir tests/scripts 2>/dev/null || true
rm -- "$0"

echo "Brique admin retirée. Lancer : docker compose -f docker-compose.dev.yml run --rm --no-deps app composer dump-autoload && make test"
