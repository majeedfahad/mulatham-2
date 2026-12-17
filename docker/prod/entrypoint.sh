#!/bin/sh
set -e
# storage/ is a mounted volume: make sure the tree exists and is writable.
mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
if [ "$1" = "supervisord" ]; then
  setpriv --reuid=www-data --regid=www-data --init-groups php artisan optimize || true
  exec "$@"
fi
# queue / scheduler / one-off commands: run as www-data, exec so SIGTERM reaches PHP (graceful worker stop).
exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
