# Shared bootstrap for deploy.sh and migrate.sh. Source from the repo root; do not execute directly.

deploy_ensure_home() {
  if [ -n "${HOME:-}" ]; then
    return 0
  fi
  if ! HOME="$(cd ~ && pwd)"; then
    printf '%s\n' "Refusing to run: HOME is unset and ~ could not be resolved." >&2
    exit 1
  fi
  export HOME
}

deploy_die() {
  local msg="$1"
  if [ -n "${LOG_FILE:-}" ]; then
    printf '%s\n' "$msg" >> "$LOG_FILE" || true
  fi
  printf '%s\n' "$msg" >&2
  exit 1
}

deploy_open_log() {
  local dir="${1%/}"
  local prefix="${2:-deploy}"
  mkdir -p "$dir" || deploy_die "Cannot create log directory $dir"
  LOG_FILE="$dir/${prefix}-$(date +%Y%m%d-%H%M%S).log"
  : > "$LOG_FILE" || deploy_die "Cannot write $LOG_FILE"
  exec > >(tee -a "$LOG_FILE") 2>&1
  echo "Logging to $LOG_FILE"
}

deploy_resolve_config_file() {
  case "${HOME:-}" in
    /home/devtech)
      CONFIG_FILE="/home/devtech/deploy-configs/staging/deploy-config.sh"
      ;;
    /home/ibntech)
      CONFIG_FILE="/home/ibntech/deploy-configs/production/deploy-config.sh"
      ;;
    *)
      if [ -n "${HOME:-}" ] && mkdir -p "${HOME}/deploy-logs" 2>/dev/null; then
        deploy_open_log "${HOME}/deploy-logs" "${DEPLOY_LOG_PREFIX:-deploy}"
      fi
      deploy_die "Refusing to run: unknown HOME '${HOME:-}'."
      ;;
  esac
}

# $1 = directory of the Git clone (deploy.sh only); omit for migrate.sh.
deploy_load_and_validate_config() {
  local git_clone_dir="${1:-}"

  deploy_resolve_config_file
  deploy_open_log "${HOME}/deploy-logs" "${DEPLOY_LOG_PREFIX:-deploy}"

  if [ ! -r "$CONFIG_FILE" ]; then
    deploy_die "Cannot read $CONFIG_FILE (permissions?)"
  fi

  if [ -w "$CONFIG_FILE" ]; then
    if ! /bin/sed -i 's/\r$//' "$CONFIG_FILE"; then
      echo "WARNING: could not strip CRLF from $CONFIG_FILE (sed failed). Continuing anyway."
    fi
  else
    echo "WARNING: $CONFIG_FILE is not writable; CRLF stripping skipped."
  fi

  # shellcheck disable=SC1090
  source "$CONFIG_FILE" || deploy_die "Failed to read $CONFIG_FILE"

  for required_var in DEPLOY_ENV APP_DIR PUBLIC_DIR PHP_BIN BACKUP_DIR LOG_DIR; do
    if [ -z "${!required_var:-}" ]; then
      deploy_die "Missing ${required_var} in $CONFIG_FILE"
    fi
  done

  if [ "${LOG_DIR%/}" != "${HOME}/deploy-logs" ]; then
    echo "LOG_DIR is ${LOG_DIR%/}; switching to that log directory."
    deploy_open_log "$LOG_DIR" "${DEPLOY_LOG_PREFIX:-deploy}"
  fi

  if [ "$PHP_BIN" = "TO_VERIFY_ON_SERVER" ]; then
    deploy_die "Set PHP_BIN in $CONFIG_FILE before running."
  fi

  if [ "$HOME" = "/home/devtech" ] && [ "$APP_DIR" != "/home/devtech/ibntech-core" ]; then
    deploy_die "Staging config APP_DIR is not /home/devtech/ibntech-core"
  fi

  if [ "$HOME" = "/home/ibntech" ] && [ "$APP_DIR" != "/home/ibntech/ibntech-core" ]; then
    deploy_die "Production config APP_DIR is not /home/ibntech/ibntech-core"
  fi

  if [ "$HOME" = "/home/devtech" ] && [ "$PUBLIC_DIR" != "/home/devtech/public_html" ]; then
    deploy_die "Staging config PUBLIC_DIR is not /home/devtech/public_html"
  fi

  if [ "$HOME" = "/home/ibntech" ] && [ "$PUBLIC_DIR" != "/home/ibntech/public_html" ]; then
    deploy_die "Production config PUBLIC_DIR is not /home/ibntech/public_html"
  fi

  if [ -n "$git_clone_dir" ]; then
    if [ "$APP_DIR" = "$PUBLIC_DIR" ] || [ "$APP_DIR" = "$git_clone_dir" ]; then
      deploy_die "APP_DIR must be separate from PUBLIC_DIR and from the Git clone."
    fi
  elif [ "$APP_DIR" = "$PUBLIC_DIR" ]; then
    deploy_die "APP_DIR must be separate from PUBLIC_DIR."
  fi

  if [[ "$APP_DIR" == *public_html* ]] || [[ "$PUBLIC_DIR" == *ibntech-core* ]]; then
    deploy_die "Refusing to swap the core directory and the document root."
  fi

  for required in "$APP_DIR/artisan" "$APP_DIR/.env" "$PUBLIC_DIR/index.php" "$PUBLIC_DIR/uploads"; do
    if [ ! -e "$required" ]; then
      deploy_die "Missing required path: $required"
    fi
  done

  if [ ! -x "$PHP_BIN" ]; then
    deploy_die "PHP_BIN is not executable: $PHP_BIN"
  fi
}

deploy_resolve_migrate_lock_file() {
  if [ -n "${MIGRATE_LOCK_FILE:-}" ]; then
    return 0
  fi
  case "${HOME:-}" in
    /home/devtech)
      MIGRATE_LOCK_FILE="/home/devtech/deploy-configs/staging/migrate.lock"
      ;;
    /home/ibntech)
      MIGRATE_LOCK_FILE="/home/ibntech/deploy-configs/production/migrate.lock"
      ;;
    *)
      deploy_die "Cannot resolve migrate lock: unknown HOME."
      ;;
  esac
}

# $1 = lock file path; $2 = wait seconds; $3 = label for log messages
deploy_acquire_flock_lock() {
  local lock_file="$1"
  local wait_seconds="$2"
  local label="${3:-Lock}"
  local lock_pid="" kill_msg="" kill_rc=0

  mkdir -p "$(dirname "$lock_file")" || deploy_die "Cannot create lock directory for $lock_file"

  if [ -f "$lock_file" ]; then
    lock_pid="$(head -n 1 "$lock_file" 2>/dev/null || true)"
    lock_pid="${lock_pid//$'\r'/}"
    lock_pid="${lock_pid#"${lock_pid%%[![:space:]]*}"}"
    lock_pid="${lock_pid%"${lock_pid##*[![:space:]]}"}"

    if [ -z "$lock_pid" ]; then
      echo "$label file $lock_file has no PID. Refusing to delete it."
    elif [[ ! "$lock_pid" =~ ^[0-9]+$ ]]; then
      echo "$label file $lock_file PID is not numeric. Refusing to delete it."
    else
      set +e
      kill_msg="$(kill -0 "$lock_pid" 2>&1)"
      kill_rc=$?
      set -e
      if [ "$kill_rc" -eq 0 ]; then
        echo "$label PID $lock_pid is still running. Not deleting $lock_file."
      elif printf '%s\n' "$kill_msg" | grep -qi 'no such process'; then
        echo "WARNING: stale $label. PID $lock_pid is not running. Removing $lock_file"
        rm -f -- "$lock_file" || deploy_die "Could not remove stale lock $lock_file"
      else
        echo "WARNING: PID check for $lock_pid was uncertain (${kill_msg:-exit $kill_rc}). Refusing to delete $lock_file."
      fi
    fi
  fi

  touch "$lock_file" || deploy_die "Cannot create $lock_file"
  exec 9<>"$lock_file" || deploy_die "Cannot open $lock_file"

  echo "Waiting up to ${wait_seconds}s for $lock_file"
  if ! flock -w "$wait_seconds" 9; then
    deploy_die "Another process still holds $lock_file after ${wait_seconds}s. Exiting."
  fi

  printf '%s\n' "$$" > "$lock_file" || deploy_die "Could not record PID in $lock_file"
  echo "$label acquired by PID $$ on $lock_file"
}

deploy_prune_backup_retention() {
  local retention="${BACKUP_RETENTION:-}"
  local -a archives=()
  local archive
  local remove_count=0

  if [ -z "$retention" ] || ! [[ "$retention" =~ ^[0-9]+$ ]] || [ "$retention" -lt 1 ]; then
    return 0
  fi

  while IFS= read -r archive; do
    archives+=("$archive")
  done < <(ls -1t "$BACKUP_DIR"/release-*.tar.gz 2>/dev/null || true)
  if [ "${#archives[@]}" -le "$retention" ]; then
    return 0
  fi

  remove_count=$((${#archives[@]} - retention))
  for ((i = retention; i < ${#archives[@]}; i++)); do
    archive="${archives[$i]}"
    if rm -f -- "$archive"; then
      echo "Pruned old backup: $archive"
    else
      echo "WARNING: could not prune $archive"
    fi
  done
  echo "Backup retention: kept ${retention} newest release archive(s), removed ${remove_count}."
}

deploy_verify_linux_config_cache() {
  local config_cache="$APP_DIR/bootstrap/cache/config.php"

  if [ ! -f "$config_cache" ]; then
    return 0
  fi
  if grep -q 'C:\\' "$config_cache" 2>/dev/null || grep -q 'C:/' "$config_cache" 2>/dev/null; then
    echo "INTEGRITY FAILURE: $config_cache contains Windows paths."
    return 1
  fi
  return 0
}