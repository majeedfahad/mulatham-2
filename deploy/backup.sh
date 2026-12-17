#!/usr/bin/env bash
# /srv/apps/mulatham/backup.sh — daily gzip mysqldump + uploads to /srv/backups/mulatham, keep 14 days. Root cron.
set -euo pipefail
cd /srv/apps/mulatham
DEST=/srv/backups/mulatham; mkdir -p "$DEST"; chmod 700 "$DEST"
F="$DEST/mulatham-$(date +%F-%H%M).sql.gz"
docker compose exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --no-tablespaces "$MYSQL_DATABASE"' | gzip > "$F.tmp" && mv "$F.tmp" "$F"
tar -czf "$DEST/storage-$(date +%F).tar.gz" -C /srv/apps/mulatham storage/app
find "$DEST" -type f -mtime +14 -delete
