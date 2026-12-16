#!/bin/bash
# Sauvegarde nocturne du Longchamp sur le VPS : base MySQL + documents privés (PDF, pièces d'identité).
# Protège d'une erreur de manipulation, PAS d'une perte du VPS (décision du 15/12/2026, risque accepté).
# Complète backup-mysql.sh (2 h 30, base seule, 7 jours) : ici 14 jours, documents compris.
# À installer en /usr/local/bin/backup-longchamp.sh (root:root, 755).
# Cron : /etc/cron.d/backup-longchamp (3 h 20). Journal : $DEST/backup.log (aucune donnée dedans).
set -uo pipefail

DB_CONTAINER="${DB_CONTAINER:-lgc_db}"
APP_CONTAINER="${APP_CONTAINER:-lgc_app}"
VOLUME="${VOLUME:-longchamp_lgc_storage}"
DEST="${DEST:-/var/backups/longchamp}"
JOURS="${JOURS:-14}"
GROUPE="${GROUPE:-mehdi}"
IMAGE="${IMAGE:-alpine:3.25.0}"
LOG="$DEST/backup.log"
DATE="$(date +%Y%m%d-%H%M)"

# Données personnelles : archives réservées à root et au groupe ; seul le journal est lisible par tous
umask 027
mkdir -p "$DEST"
chmod 755 "$DEST"
log() { echo "$(date '+%F %T') $*" >> "$LOG"; chmod 644 "$LOG"; }
echec() { rm -f "$DEST"/*.tmp; log "ÉCHEC $*"; exit 1; }

# 1. Base. Le mot de passe root reste dans le container (variable d'environnement, pas la ligne de commande).
base="$DEST/base-$DATE.sql.gz"
# shellcheck disable=SC2016 # variables développées dans le container
docker exec "$DB_CONTAINER" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --no-tablespaces --routines "$MYSQL_DATABASE"' \
    2>>"$LOG" | gzip > "$base.tmp" || echec "dump de la base ($DB_CONTAINER)"
# mysqldump termine un dump complet par cette ligne
gzip -dc "$base.tmp" | tail -n 1 | grep -q '^-- Dump completed' || echec "dump de la base incomplet"

# 2. Documents privés (disque « local » de Laravel : storage/app/private)
documents="$DEST/documents-$DATE.tar.gz"
docker volume inspect "$VOLUME" >/dev/null 2>&1 || echec "volume $VOLUME introuvable"
docker run --rm -v "$VOLUME:/source:ro" "$IMAGE" tar czf - -C /source/app private \
    > "$documents.tmp" 2>>"$LOG" || echec "archive des documents"
gzip -t "$documents.tmp" 2>>"$LOG" || echec "archive des documents illisible"

# 3. Les deux sont bonnes : mise en place, puis ménage (jamais avant, pour garder les anciennes en cas d'échec)
mv "$base.tmp" "$base" && mv "$documents.tmp" "$documents" || echec "mise en place des archives"
chgrp "$GROUPE" "$base" "$documents" 2>/dev/null
log "OK     base $(du -h "$base" | cut -f1), documents $(du -h "$documents" | cut -f1)"
# L'application vérifie chaque matin qu'une sauvegarde récente a été notée, sinon elle prévient Mehdi
docker exec -u www-data "$APP_CONTAINER" php artisan sauvegarde:noter >/dev/null 2>&1 || log "ATTENTION sauvegarde faite, mais pas notée dans l'application"
find "$DEST" -maxdepth 1 \( -name 'base-*.sql.gz' -o -name 'documents-*.tar.gz' \) -mtime +"$JOURS" -delete
exit 0

# Restauration : voir deploy/README.md, « Restaurer une sauvegarde ».
