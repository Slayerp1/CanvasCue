#!/usr/bin/env bash
# Restore a backup made by backup.sh into a database (and optionally storage).
#
#   scripts/ops/restore.sh <backup-folder> --database <target_db> [--env-file platform/.env]
#                          [--storage-to <dir>] [--force]
#
# Verifies every file against MANIFEST.txt first. Refuses to restore over the database named in the env
# file (the live one) unless --force is given, and refuses a non-empty target database unless --force.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"; repo="$(cd "$here/../.." && pwd)"
source "$here/lib.sh"

[[ $# -ge 1 ]] || { echo "usage: restore.sh <backup-folder> --database <target_db> [--storage-to <dir>] [--force]" >&2; exit 2; }
backup="$1"; shift
env_file="$repo/platform/.env"; target=""; storage_to=""; force=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --database) target="$2"; shift 2 ;;
        --env-file) env_file="$2"; shift 2 ;;
        --storage-to) storage_to="$2"; shift 2 ;;
        --force) force=1; shift ;;
        *) echo "unknown option: $1" >&2; exit 2 ;;
    esac
done
[[ -n "$target" ]] || { echo "--database is required" >&2; exit 2; }
[[ "$target" =~ ^[A-Za-z0-9_]+$ ]] || { echo "invalid database name: $target" >&2; exit 2; }
load_db_settings "$env_file"

# 1. Integrity: every listed file must match its recorded size and checksum.
[[ -f "$backup/MANIFEST.txt" ]] || { echo "no MANIFEST.txt in $backup" >&2; exit 1; }
while read -r _ name size sum; do
    [[ -f "$backup/$name" ]] || { echo "missing $name" >&2; exit 1; }
    [[ "$(wc -c < "$backup/$name" | tr -d ' ')" == "$size" ]] || { echo "size mismatch: $name" >&2; exit 1; }
    [[ "$(sha256 "$backup/$name")" == "$sum" ]] || { echo "checksum mismatch: $name" >&2; exit 1; }
done < <(grep '^file: ' "$backup/MANIFEST.txt")
echo "Checksums verified."

# 2. Safety: never overwrite the live database or a non-empty one by accident.
if [[ "$target" == "$DB_DATABASE" && $force -ne 1 ]]; then
    echo "refusing to restore over the live database '$target' (use --force)" >&2; exit 1
fi
# shellcheck disable=SC2046
tables="$(mysql $(mysql_args) -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$target'")"
if [[ "$tables" != "0" && $force -ne 1 ]]; then
    echo "target database '$target' already has $tables tables (use --force)" >&2; exit 1
fi

# 3. Restore.
# shellcheck disable=SC2046
mysql $(mysql_args) -e "CREATE DATABASE IF NOT EXISTS \`$target\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
# shellcheck disable=SC2046
gunzip -c "$backup/database.sql.gz" | mysql $(mysql_args) "$target"
echo "Database restored into '$target'."

if [[ -n "$storage_to" ]]; then
    [[ -f "$backup/storage.tar.gz" ]] || { echo "this backup has no storage.tar.gz" >&2; exit 1; }
    mkdir -p "$storage_to"
    tar -xzf "$backup/storage.tar.gz" -C "$storage_to"
    echo "Storage restored into '$storage_to'."
fi
