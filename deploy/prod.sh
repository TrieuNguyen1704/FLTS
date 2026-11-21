#!/usr/bin/env bash
# Every production command goes through here, so it always uses the production file and env:
#   deploy/prod.sh up -d --build      deploy/prod.sh ps      deploy/prod.sh logs -f api
set -euo pipefail
cd "$(dirname "$0")/.."
# FLTS_ENV_FILES=".env .env.trial" runs the laptop trial; later files override earlier ones.
ENV_ARGS=()
for file in ${FLTS_ENV_FILES:-.env.production}; do
  [ -f "$file" ] || { echo "Missing $file (copy deploy/production.env.example to .env.production)" >&2; exit 1; }
  ENV_ARGS+=(--env-file "$file")
done
for arg in "$@"; do
  # Deleting volumes would erase the database, uploads and vectors.
  case "$arg" in -v|--volumes) echo "Refusing to remove volumes. Use deploy/restore.sh or do it by hand." >&2; exit 1;; esac
done
exec docker compose "${ENV_ARGS[@]}" -f docker-compose.prod.yml "$@"
