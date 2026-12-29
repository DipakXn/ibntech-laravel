#!/bin/bash
set -euo pipefail

# Approved database migrations only. Never invoked from .cpanel.yml or deploy.sh.
#
# Staging:    ./migrate.sh --approve
# Production: ./migrate.sh --approve --production

# shellcheck disable=SC1091
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/deploy-lib.sh"

deploy_ensure_home

LOG_FILE=""
LOCK_WAIT_SECONDS=30
APPROVE=0
PRODUCTION_FLAG=0

usage() {
  cat <<'EOF'
Usage:
  migrate.sh --approve                 Run pending migrations on staging (DEPLOY_ENV=staging)
  migrate.sh --approve --production  Run pending migrations on production (DEPLOY_ENV=production)

Database migrations are not part of deploy.sh. Back up the database before running this script.
EOF
}

die() {
  deploy_die "$1"
}

while [ $# -gt 0 ]; do
  case "$1" in
    --approve)
      APPROVE=1
      ;;
    --production)
      PRODUCTION_FLAG=1
      ;;
    -h | --help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown option: $1" >&2
      usage
      exit 2
      ;;
  esac
  shift
done

if [ "$APPROVE" -ne 1 ]; then
  echo "Refusing to run migrations without explicit approval." >&2
  usage
  exit 2
fi

DEPLOY_LOG_PREFIX=migrate
deploy_load_and_validate_config

if [ "$DEPLOY_ENV" = "production" ]; then
  if [ "$PRODUCTION_FLAG" -ne 1 ]; then
    die "Production migrations require --approve --production (DEPLOY_ENV=production)."
  fi
elif [ "$PRODUCTION_FLAG" -eq 1 ]; then
  die "Flag --production is only valid when DEPLOY_ENV=production (this host is $DEPLOY_ENV)."
fi

deploy_resolve_migrate_lock_file
deploy_acquire_flock_lock "$MIGRATE_LOCK_FILE" "$LOCK_WAIT_SECONDS" "Migrate lock"

echo "Migration run started: env=$DEPLOY_ENV host=${SITE_HOST:-unknown} app=$APP_DIR"

cd "$APP_DIR"

echo "=== migrate:status (before) ==="
"$PHP_BIN" artisan migrate:status

echo "=== migrate --force ==="
"$PHP_BIN" artisan migrate --force

echo "=== migrate:status (after) ==="
"$PHP_BIN" artisan migrate:status

echo "Rebuilding caches after migration."
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan cms:optimize

echo "Migration complete. Verify the application, then check $LOG_FILE."
echo "deploy.sh does not run migrations; remove any one-time cron used for migrations."