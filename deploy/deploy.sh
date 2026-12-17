#!/usr/bin/env bash
# /srv/apps/mulatham/deploy.sh — update src/ (git branch or rsync'd build context), build, up, migrate.
set -euo pipefail
cd "$(dirname "$0")"
BRANCH="${BRANCH:-apps-1-migration}"
if [ -d src/.git ]; then
  git -C src fetch --quiet origin "$BRANCH"
  git -C src checkout --quiet -B "$BRANCH" "origin/$BRANCH"
  echo "Deploying $(git -C src log -1 --format='%h %s')"
else
  echo "src/ is not a git checkout (rsync'd build context); building as-is"
fi
# VITE_* build args come from .env (read by compose for interpolation)
docker compose build app
docker compose up -d --remove-orphans
docker compose exec -T --user www-data app php artisan migrate --force
docker compose exec -T --user www-data app php artisan optimize
docker compose restart reverb scheduler
docker image prune -f >/dev/null
docker compose ps
