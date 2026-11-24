#!/usr/bin/env bash
# Daily backup of the production stack: MySQL dump plus the upload, avatar, vector and cache volumes.
# Read-only for the running stack. Keeps the newest $KEEP backups in $BACKUP_DIR.
#   deploy/backup.sh                 (cron: 0 3 * * * /home/deploy/FLTS/deploy/backup.sh >> /home/deploy/backup.log 2>&1)
set -euo pipefail
cd "$(dirname "$0")/.."
BACKUP_DIR="${BACKUP_DIR:-$HOME/flts-backups}"
KEEP="${KEEP:-7}"
PROJECT=flts-prod
STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"
mkdir -p "$TARGET"

# The dump runs inside the MySQL container with its own root password, so no secret appears in this script.
deploy/prod.sh exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --databases "$MYSQL_DATABASE"' \
  | gzip > "$TARGET/mysql.sql.gz"

for volume in document_storage avatar_storage chroma_data ai_cache; do
  docker run --rm -v "${PROJECT}_${volume}:/source:ro" -v "$TARGET:/backup" alpine:3.20 \
    tar czf "/backup/${volume}.tar.gz" -C /source .
done

# A dump smaller than 1 KB means MySQL returned an error, not data.
[ "$(stat -c %s "$TARGET/mysql.sql.gz")" -gt 1024 ] || { echo "Backup $STAMP: MySQL dump looks empty" >&2; exit 1; }
ls -1d "$BACKUP_DIR"/*/ | sort | head -n -"$KEEP" | xargs -r rm -rf
echo "Backup $STAMP done: $(du -sh "$TARGET" | cut -f1)"
