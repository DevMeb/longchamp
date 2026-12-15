#!/bin/bash
# Test de scripts/retirer-admin.sh sur des copies du dépôt (fichiers suivis par git uniquement).
# Usage : bash tests/scripts/retirer-admin.test.sh   (code 0 = tout OK)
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
    (cd "$t" && bash scripts/retirer-admin.sh > out.log 2>&1); local rc=$?
    rm -f "$t/out.log"
    local apres; apres=$(cd "$t" && git status --porcelain; find . -path ./.git -prune -o -type f -print | sort | md5sum)
    [ "$rc" = 1 ] || fail "$1 : code $rc au lieu de 1"
    [ "$avant" = "$apres" ] || fail "$1 : le projet a été modifié malgré le refus"
}

# 1. Cas nominal
T=$(copie)
(cd "$T" && bash scripts/retirer-admin.sh > "$T.log" 2>&1) || fail "cas nominal : code $? ($(tail -1 "$T.log"))"
for f in config/admin.php app/Auth app/Admin routes/admin.php database/seeders/AdminUserSeeder.php \
         resources/js/layouts/AdminLayout.vue resources/js/pages/Auth resources/js/pages/Admin tests/Feature/Admin \
         tests/Browser/ConnexionAdminTest.php \
         scripts/retirer-admin.sh tests/scripts/retirer-admin.test.sh; do
    [ -e "$T/$f" ] && fail "reste : $f"
done
traces=$(cd "$T" && grep -rnE '@admin|AdminUserSeeder|AdminServiceProvider|App\\(Admin|Auth)' app bootstrap config routes database resources tests 2>/dev/null)
[ -z "$traces" ] || fail "traces : $traces"
grep -hE '^(ADMIN|CLIENT)_' "$T/.env.example" "$T/.env.production.example" && fail "variables ADMIN_/CLIENT_ restantes"
rm -f "$T.log"

# 2. Refus : projet déjà retiré, brique modifiée, marqueur perdu, brique utilisée ailleurs, modifs non commitées
refus "second passage" "bash scripts/retirer-admin.sh >/dev/null && git checkout HEAD -- scripts/retirer-admin.sh"
refus "fichier ajouté dans app/Admin" "echo '<?php' > app/Admin/Rapport.php"
refus "marqueur retiré d'une ligne" "sed -i 's|    AdminServiceProvider::class, // @admin|    AdminServiceProvider::class,|' bootstrap/providers.php"
refus "brique utilisée ailleurs" "echo '// voir App\\\\Admin\\\\AdminAccounts' >> routes/web.php"
t=$(copie); echo "// en cours" >> "$t/app/Admin/AdminAccounts.php"
(cd "$t" && bash scripts/retirer-admin.sh > /dev/null 2>&1); rc=$?
[ "$rc" = 1 ] && [ -f "$t/app/Admin/AdminAccounts.php" ] || fail "modification non commitée dans la brique : code $rc"

[ $ok = 0 ] && echo "retirer-admin : TOUT OK" || echo "retirer-admin : ÉCHEC"
exit $ok
