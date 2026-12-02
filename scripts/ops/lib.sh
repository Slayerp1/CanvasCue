#!/usr/bin/env bash
# Shared helpers for backup.sh, restore.sh and restore-drill.sh. Sourced, not run.
set -euo pipefail

# Read one KEY=value from an env file without sourcing it (values may contain ${...} or spaces).
env_value() {
    local file="$1" key="$2" line value
    line="$(grep -E "^${key}=" "$file" | tail -n 1 || true)"
    value="${line#*=}"
    value="${value%\"}"; value="${value#\"}"
    value="${value%\'}"; value="${value#\'}"
    printf '%s' "$value"
}

# Load the database settings from an env file into DB_* variables (existing environment wins).
load_db_settings() {
    local file="$1"
    [[ -f "$file" ]] || { echo "env file not found: $file" >&2; exit 2; }
    DB_CONNECTION="${DB_CONNECTION:-$(env_value "$file" DB_CONNECTION)}"
    DB_HOST="${DB_HOST:-$(env_value "$file" DB_HOST)}"
    DB_PORT="${DB_PORT:-$(env_value "$file" DB_PORT)}"
    DB_DATABASE="${DB_DATABASE:-$(env_value "$file" DB_DATABASE)}"
    DB_USERNAME="${DB_USERNAME:-$(env_value "$file" DB_USERNAME)}"
    DB_PASSWORD="${DB_PASSWORD:-$(env_value "$file" DB_PASSWORD)}"
    FILESYSTEM_DISK="${FILESYSTEM_DISK:-$(env_value "$file" FILESYSTEM_DISK)}"
    DB_HOST="${DB_HOST:-127.0.0.1}"; DB_PORT="${DB_PORT:-3306}"
    [[ "$DB_CONNECTION" == "mysql" || "$DB_CONNECTION" == "mariadb" ]] || {
        echo "only MySQL/MariaDB is supported (DB_CONNECTION=$DB_CONNECTION)" >&2; exit 2; }
    # The password travels in the environment, never on a command line where `ps` would show it.
    export MYSQL_PWD="$DB_PASSWORD"
}

mysql_args() { printf -- '--host=%s --port=%s --user=%s' "$DB_HOST" "$DB_PORT" "$DB_USERNAME"; }

sha256() { if command -v sha256sum >/dev/null; then sha256sum "$1" | cut -d' ' -f1; else shasum -a 256 "$1" | cut -d' ' -f1; fi; }
