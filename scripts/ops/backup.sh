#!/usr/bin/env bash
# Back up the CanvasCue database and local storage files into a timestamped folder with checksums.
#
#   scripts/ops/backup.sh [--env-file platform/.env] [--out backups/]
#
# Writes <out>/<database>-<UTC timestamp>/ containing database.sql.gz (mysqldump --single-transaction,
# consistent without locking InnoDB tables), storage.tar.gz (platform/storage/app, when the local disk is
# used) and MANIFEST.txt (sizes and SHA-256). With S3 storage, rely on bucket versioning instead; the
# manifest says so. Prints the backup folder path on the last line.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"; repo="$(cd "$here/../.." && pwd)"
source "$here/lib.sh"

env_file="$repo/platform/.env"; out="$repo/backups"
while [[ $# -gt 0 ]]; do
    case "$1" in
        --env-file) env_file="$2"; shift 2 ;;
        --out) out="$2"; shift 2 ;;
        *) echo "unknown option: $1" >&2; exit 2 ;;
    esac
done
load_db_settings "$env_file"

stamp="$(date -u +%Y%m%dT%H%M%SZ)"
dir="$out/${DB_DATABASE}-${stamp}"
mkdir -p "$dir"
umask 077

# shellcheck disable=SC2046
mysqldump $(mysql_args) --single-transaction --quick --routines --triggers --no-tablespaces \
    --set-gtid-purged=OFF "$DB_DATABASE" 2>/dev/null | gzip -9 > "$dir/database.sql.gz" \
    || mysqldump $(mysql_args) --single-transaction --quick --routines --triggers --no-tablespaces \
    "$DB_DATABASE" | gzip -9 > "$dir/database.sql.gz"
gzip -t "$dir/database.sql.gz"

storage_note="storage: not included (FILESYSTEM_DISK=${FILESYSTEM_DISK:-local})"
if [[ "${FILESYSTEM_DISK:-local}" == "local" || "${FILESYSTEM_DISK:-local}" == "public" ]]; then
    tar -czf "$dir/storage.tar.gz" -C "$repo/platform/storage" app
    storage_note="storage: storage.tar.gz (platform/storage/app)"
else
    storage_note="storage: object storage (${FILESYSTEM_DISK}); back it up with bucket versioning/replication"
fi

{
    echo "database: $DB_DATABASE"
    echo "created_utc: $stamp"
    echo "$storage_note"
    for f in database.sql.gz storage.tar.gz; do
        [[ -f "$dir/$f" ]] && echo "file: $f $(wc -c < "$dir/$f" | tr -d ' ') $(sha256 "$dir/$f")"
    done
} > "$dir/MANIFEST.txt"

echo "Backup written to $dir"
echo "$dir"
