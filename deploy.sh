#!/bin/bash
set -euo pipefail

# shellcheck disable=SC1091
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/deploy-lib.sh"

deploy_ensure_home

LOCK_WAIT_SECONDS=30
LOG_FILE=""
BACKUP_ARCHIVE=""
ROLLBACK_READY=0

die() {
  deploy_die "$1"
}

SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)" || die "Cannot resolve deploy.sh directory."

deploy_load_and_validate_config "$SOURCE_DIR"

for required_var in COMPOSER_BIN LOCK_FILE; do
  if [ -z "${!required_var:-}" ]; then
    die "Missing ${required_var} in $CONFIG_FILE"
  fi
done

if [ "$COMPOSER_BIN" = "TO_VERIFY_ON_SERVER" ]; then
  die "Set COMPOSER_BIN in $CONFIG_FILE before deploying."
fi

mkdir -p "$BACKUP_DIR" "$(dirname "$LOCK_FILE")" || die "Cannot create backup or lock directories."

backup_release() {
  local item
  local -a paths=()
  # Do not archive .env, .htaccess, or storage/. A later restore must not write them.
  for item in \
    "$APP_DIR" \
    "$PUBLIC_DIR/build" \
    "$PUBLIC_DIR/css" \
    "$PUBLIC_DIR/js" \
    "$PUBLIC_DIR/fonts" \
    "$PUBLIC_DIR/images" \
    "$PUBLIC_DIR/favicon_io" \
    "$PUBLIC_DIR/index.php" \
    "$PUBLIC_DIR/bootstrap-path.php" \
    "$PUBLIC_DIR/favicon.ico"
  do
    if [ -e "$item" ]; then
      paths+=("${item#/}")
    fi
  done

  tar -C / -czf "$BACKUP_ARCHIVE" \
    --exclude="${APP_DIR#/}/.env" \
    --exclude="${APP_DIR#/}/.env.*" \
    --exclude="${APP_DIR#/}/public/.htaccess" \
    --exclude="${APP_DIR#/}/node_modules" \
    --exclude="${APP_DIR#/}/storage" \
    --exclude="${APP_DIR#/}/storage/*" \
    --exclude="${PUBLIC_DIR#/}/.htaccess" \
    --exclude="${PUBLIC_DIR#/}/uploads" \
    "${paths[@]}"
  ROLLBACK_READY=1
  echo "Backup written: $BACKUP_ARCHIVE"
  deploy_prune_backup_retention
}

rollback() {
  if [ "$ROLLBACK_READY" -ne 1 ] || [ ! -f "$BACKUP_ARCHIVE" ]; then
    echo "No backup available to restore."
    return 1
  fi
  echo "Restoring $BACKUP_ARCHIVE"
  # storage/ is not in the archive. Exclude it on extract as well so a
  # rollback cannot overwrite or restore it.
  tar -C / -xzf "$BACKUP_ARCHIVE" \
    --exclude="${APP_DIR#/}/storage" \
    --exclude="${APP_DIR#/}/storage/*"
  if [ -f "$APP_DIR/artisan" ]; then
    (cd "$APP_DIR" && "$PHP_BIN" artisan optimize:clear) || true
  fi
}

cleanup() {
  local status=$?
  if [ "$status" -ne 0 ]; then
    rollback 2>&1 | tee -a "$LOG_FILE" || true
  fi
  if [ -f "${APP_DIR:-}/artisan" ]; then
    (cd "$APP_DIR" && "$PHP_BIN" artisan up) 2>&1 | tee -a "$LOG_FILE" || true
  fi
  echo "Deploy finished with status $status"
  exit "$status"
}
trap cleanup EXIT

deploy_acquire_flock_lock "$LOCK_FILE" "$LOCK_WAIT_SECONDS" "Deploy lock"

echo "Deploy started: env=$DEPLOY_ENV host=${SITE_HOST:-unknown} commit=$(git -C "$SOURCE_DIR" rev-parse HEAD)"

BACKUP_ARCHIVE="$BACKUP_DIR/release-$(date +%Y%m%d-%H%M%S).tar.gz"

backup_release

cd "$APP_DIR"
if [ -n "${MAINTENANCE_SECRET:-}" ]; then
  "$PHP_BIN" artisan down --retry=60 --secret="$MAINTENANCE_SECRET"
else
  "$PHP_BIN" artisan down --retry=60
fi

# --delete removes stale application files. It does not delete excluded
# paths unless --delete-excluded is added. Do not add --delete-excluded:
# that would remove .env, .htaccess, storage/, uploads, and public/hot.
# Never point --delete at public_html.
# /vendor/ exclude is repo-root Composer only; public/vendor/ (Font Awesome) must sync.
rsync -a --delete \
  --exclude '.env' \
  --exclude '.env.*' \
  --exclude '.git/' \
  --exclude '.htaccess' \
  --exclude 'public/.htaccess' \
  --exclude 'public/hot' \
  --exclude 'public/uploads/' \
  --exclude 'public/robots.txt' \
  --exclude 'storage/' \
  --exclude 'bootstrap/cache/*.php' \
  --exclude 'node_modules/' \
  --exclude '/vendor/' \
  --exclude 'deploy-config.sh' \
  --exclude '.idea/' \
  --exclude '.vscode/' \
  "$SOURCE_DIR/" "$APP_DIR/"

cd "$APP_DIR"
"$PHP_BIN" "$COMPOSER_BIN" install \
  --no-dev \
  --optimize-autoloader \
  --no-interaction \
  --no-scripts

# --no-scripts skips composer.json post-autoload-dump (package:discover and
# filament:upgrade). Discover providers now; filament:upgrade runs after caches clear.
"$PHP_BIN" artisan package:discover --ansi

"$PHP_BIN" "$COMPOSER_BIN" validate --no-check-publish --no-interaction

echo "Copying compiled website files. Uploads and Apache files are left alone."

# --delete is limited to these two build directories, never public_html or uploads.
mkdir -p "$APP_DIR/public/build" "$PUBLIC_DIR/build"
rsync -a --delete "$SOURCE_DIR/public/build/" "$APP_DIR/public/build/"
rsync -a --delete "$SOURCE_DIR/public/build/" "$PUBLIC_DIR/build/"

for dir in css js fonts images favicon_io vendor; do
  if [ -d "$SOURCE_DIR/public/$dir" ]; then
    mkdir -p "$APP_DIR/public/$dir" "$PUBLIC_DIR/$dir"
    rsync -a "$SOURCE_DIR/public/$dir/" "$APP_DIR/public/$dir/"
    rsync -a "$SOURCE_DIR/public/$dir/" "$PUBLIC_DIR/$dir/"
  fi
done

# favicon.ico is code. robots.txt is CMS-owned at runtime.
# Deploying robots.txt would overwrite CMS edits on every release.
for file in favicon.ico; do
  if [ -f "$SOURCE_DIR/public/$file" ]; then
    cp -f "$SOURCE_DIR/public/$file" "$APP_DIR/public/$file"
    cp -f "$SOURCE_DIR/public/$file" "$PUBLIC_DIR/$file"
  fi
done

for file in "$SOURCE_DIR/public"/favicon*; do
  [ -f "$file" ] || continue
  base="$(basename "$file")"
  if [ "$base" = "favicon.ico" ]; then
    continue
  fi
  cp -f "$file" "$APP_DIR/public/$base"
  cp -f "$file" "$PUBLIC_DIR/$base"
done

for file in index.php bootstrap-path.php; do
  if [ -f "$SOURCE_DIR/public/$file" ]; then
    cp -f "$SOURCE_DIR/public/$file" "$APP_DIR/public/$file"
    cp -f "$SOURCE_DIR/public/$file" "$PUBLIC_DIR/$file"
  fi
done

echo "Web assets published to $APP_DIR/public and $PUBLIC_DIR."

publish_static_public() {
  local dir
  for dir in css js fonts images favicon_io vendor; do
    if [ -d "$APP_DIR/public/$dir" ]; then
      mkdir -p "$PUBLIC_DIR/$dir"
      rsync -a "$APP_DIR/public/$dir/" "$PUBLIC_DIR/$dir/"
    fi
  done
}

publish_static_public

cd "$APP_DIR"
# Drop generated caches before Artisan boots. A Windows config.php can
# prevent artisan from starting, so do not rely on optimize:clear alone.
find "$APP_DIR/bootstrap/cache" -type f ! -name '.gitignore' -delete
find "$APP_DIR/storage/framework/views" -type f ! -name '.gitignore' -delete
find "$APP_DIR/storage/framework/cache/data" -type f ! -name '.gitignore' -delete
"$PHP_BIN" artisan optimize:clear
# Cache clear removes bootstrap/cache/packages.php; rediscover before optimize commands.
"$PHP_BIN" artisan package:discover --ansi
"$PHP_BIN" artisan filament:upgrade
publish_static_public
"$PHP_BIN" artisan cms:optimize
"$PHP_BIN" artisan filament:optimize
"$PHP_BIN" artisan queue:restart

# --- Post-deploy integrity check ---
echo "Verifying deployment artifacts and protected paths."

integrity_fail=0

if ! "$PHP_BIN" artisan --version; then
  echo "INTEGRITY FAILURE: artisan --version failed."
  integrity_fail=1
fi

if [ ! -f "$APP_DIR/bootstrap/cache/packages.php" ]; then
  echo "INTEGRITY FAILURE: missing $APP_DIR/bootstrap/cache/packages.php after package discovery."
  integrity_fail=1
fi

if ! deploy_verify_linux_config_cache; then
  integrity_fail=1
fi

if [ ! -f "$PUBLIC_DIR/build/manifest.json" ]; then
  echo "WARNING: $PUBLIC_DIR/build/manifest.json is missing (Vite build may not be deployed)."
fi

for protected in \
  "$APP_DIR/.env" \
  "$APP_DIR/storage" \
  "$APP_DIR/storage/app" \
  "$APP_DIR/storage/logs" \
  "$PUBLIC_DIR/uploads" \
  "$PUBLIC_DIR/.htaccess"
do
  if [ ! -e "$protected" ]; then
    echo "INTEGRITY FAILURE: missing after deploy: $protected"
    integrity_fail=1
  fi
done

if [ -d "$PUBLIC_DIR/uploads" ]; then
  count=$(find "$PUBLIC_DIR/uploads" -mindepth 1 -maxdepth 1 | wc -l)
  if [ "$count" -eq 0 ]; then
    echo "WARNING: $PUBLIC_DIR/uploads is empty after deploy."
  fi
fi

if [ "$integrity_fail" -ne 0 ]; then
  echo "Post-deploy integrity check failed. See log for details."
  exit 1
fi

echo "Protected paths and deployment artifacts verified."

echo "Code deployment complete. Database migrations were not run. Use migrate.sh when approved."