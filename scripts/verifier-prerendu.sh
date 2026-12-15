#!/bin/bash
# Vérifie que la page est pré-rendue par le serveur (SSR) : un <h1> dans le HTML reçu.
# Usage : scripts/verifier-prerendu.sh <url>   (appelé par deploy.sh en fin de déploiement)
# Application sans pages à référencer : scripts/retirer-ssr.sh supprime ce script.
# Variables : CURL (commande curl, éventuellement composée), HEALTH_RESOLVE (domaine:443:ip),
# ESSAIS (10 par défaut, toutes les 5 s). Plusieurs essais sur 45 s : si le service SSR a été
# injoignable un instant (démarrage lent), Laravel suspend le SSR 30 s (App\Seo\ServiceSsr) ;
# un seul essai échouerait à tort alors que tout est revenu.
set -uo pipefail
URL="$1"
CURL="${CURL:-curl}"
ESSAIS="${ESSAIS:-10}"
resolve_args=()
[ -n "${HEALTH_RESOLVE:-}" ] && resolve_args=(--resolve "$HEALTH_RESOLVE")
for i in $(seq 1 "$ESSAIS"); do
    # shellcheck disable=SC2086 # CURL peut être une commande composée (smoke test)
    page=$($CURL -s "${resolve_args[@]}" "$URL" || true)
    grep -q '<h1' <<<"$page" && exit 0
    [ "$i" -lt "$ESSAIS" ] && sleep 5
done
exit 1
