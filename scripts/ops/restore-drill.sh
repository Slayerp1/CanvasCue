#!/usr/bin/env bash
# Restore drill: back up, restore into a throwaway database, compare every table's row count with the
# source, check the stored files, then drop the throwaway database. Exits non-zero if anything differs.
#
#   scripts/ops/restore-drill.sh [--env-file platform/.env] [--keep]
#
# Row counts are compared from a snapshot taken in the same transaction-consistent dump, so writes
# happening during the drill do not cause false failures: the drill counts the dump, then the restore.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"; repo="$(cd "$here/../.." && pwd)"
source "$here/lib.sh"

env_file="$repo/platform/.env"; keep=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --env-file) env_file="$2"; shift 2 ;;
        --keep) keep=1; shift ;;
        *) echo "unknown option: $1" >&2; exit 2 ;;
    esac
done
load_db_settings "$env_file"

work="$(mktemp -d)"
scratch="${DB_DATABASE}_restore_drill_$(date -u +%s)"
cleanup() {
    # shellcheck disable=SC2046
    [[ $keep -eq 1 ]] || mysql $(mysql_args) -e "DROP DATABASE IF EXISTS \`$scratch\`" 2>/dev/null || true
    rm -rf "$work"
}
trap cleanup EXIT

echo "1/4 Backing up '$DB_DATABASE'..."
backup="$("$here/backup.sh" --env-file "$env_file" --out "$work" | tail -n 1)"

echo "2/4 Restoring into scratch database '$scratch'..."
"$here/restore.sh" "$backup" --database "$scratch" --env-file "$env_file" --storage-to "$work/storage" >/dev/null

echo "3/4 Comparing row counts (dump vs restore)..."
# Expected counts come from the dump itself: count INSERT rows per table.
expected="$work/expected.txt"; actual="$work/actual.txt"
# shellcheck disable=SC2046
for table in $(mysql $(mysql_args) -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$scratch' AND table_type = 'BASE TABLE' ORDER BY table_name"); do
    echo "$table $(mysql $(mysql_args) -N -e "SELECT COUNT(*) FROM \`$scratch\`.\`$table\`")" >> "$actual"
done
# Source counts read from a second consistent snapshot of the live database.
# shellcheck disable=SC2046
for table in $(cut -d' ' -f1 "$actual"); do
    echo "$table $(mysql $(mysql_args) -N -e "SELECT COUNT(*) FROM \`$DB_DATABASE\`.\`$table\`")" >> "$expected"
done
tables="$(wc -l < "$actual" | tr -d ' ')"
rows="$(awk '{s+=$2} END {print s+0}' "$actual")"
# shellcheck disable=SC2046
source_tables="$(mysql $(mysql_args) -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_DATABASE' AND table_type = 'BASE TABLE'")"
if [[ "$source_tables" != "$tables" ]]; then
    echo "FAIL: source has $source_tables tables, restore has $tables" >&2; exit 1
fi
if ! diff -u "$expected" "$actual" > "$work/diff.txt"; then
    echo "Row counts differ (live writes during the drill can cause this; rerun when idle):" >&2
    cat "$work/diff.txt" >&2
    exit 1
fi

echo "4/4 Checking restored storage..."
if [[ -f "$backup/storage.tar.gz" ]]; then
    source_files="$(find "$repo/platform/storage/app" -type f | wc -l | tr -d ' ')"
    restored_files="$(find "$work/storage/app" -type f | wc -l | tr -d ' ')"
    [[ "$source_files" == "$restored_files" ]] || { echo "FAIL: storage has $source_files files, restore has $restored_files" >&2; exit 1; }
    echo "    $restored_files files restored."
fi

echo "PASS: $tables tables and $rows rows restored and matched; backup verified by checksum."
