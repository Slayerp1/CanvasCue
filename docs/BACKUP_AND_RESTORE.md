# Backup and restore

Scripts in `scripts/ops/` back up and restore the CanvasCue database (MySQL/MariaDB) and the files on
the local storage disk. They read only the `DB_*` and `FILESYSTEM_DISK` values from an env file
(default `platform/.env`) and pass the database password through the environment (`MYSQL_PWD`), never
on the command line. `mysqldump`, `mysql`, `gzip` and `tar` must be on `PATH`.

## Back up

```bash
scripts/ops/backup.sh --env-file platform/.env --out /var/backups/canvascue
```

This writes `<out>/<database>-<UTC timestamp>/` containing:

- `database.sql.gz`: `mysqldump --single-transaction` (consistent for InnoDB without locking tables),
  including routines and triggers;
- `storage.tar.gz`: `platform/storage/app`, when the local disk is used. With S3-compatible storage
  (production), protect the bucket with versioning or replication instead; the manifest says which;
- `MANIFEST.txt`: the database name, time, and each file's size and SHA-256.

The default output folder, `backups/` at the repository root, is git-ignored. Backups contain customer
data: store them encrypted, off the application server, with restricted access.

## Restore

```bash
scripts/ops/restore.sh /var/backups/canvascue/canvascue-20261202T080102Z --database canvascue_restored \
    [--storage-to /tmp/restored-storage] [--force]
```

- Every file is checked against the manifest first; a changed or truncated file stops the restore.
- It refuses to restore over the database named in the env file (the live one), or into a database that
  already has tables, unless `--force` is given.

To bring production back from a backup: put the app in maintenance mode (`php artisan down`), restore
into a new database, point `DB_DATABASE` at it, run `php artisan migrate --force` (a no-op unless the
backup predates migrations), restore storage, then `php artisan up`. Restoring into a new database and
switching keeps the damaged one available for investigation.

## Restore drill

```bash
scripts/ops/restore-drill.sh --env-file platform/.env
```

The drill backs up, restores into a throwaway database (`<database>_restore_drill_<time>`), compares
every table's row count with the source, checks the number of restored storage files, then drops the
throwaway database. It exits non-zero on any difference. Writes happening during the drill can cause a
count mismatch; rerun when the app is quiet.

### Drill log

| Date | Environment | Result |
| --- | --- | --- |
| 2026-12-02 | Local development (MariaDB via XAMPP, local disk) | PASS: 43 tables, 6,276 rows, 94 storage files. Restoring over the live database and a tampered backup were both refused. |

Run the drill on staging after every backup-related change and at least monthly in production, and add
a row here each time.

## Schedule and retention (decided 2026-12-02)

- `php artisan canvascue:backup` runs `backup.sh`, copies the backup to the off-site disk when
  `CANVASCUE_BACKUPS_DISK` names one (an encrypted object-storage bucket in another region), and deletes
  backups older than `CANVASCUE_BACKUPS_RETENTION_DAYS` (30) locally and off-site.
- It runs nightly at 02:30 and before every deploy (the deploy stops if it fails). Both do nothing unless
  `CANVASCUE_BACKUPS_ENABLED=true`, so development machines are not backed up on a schedule.
- `CANVASCUE_BACKUPS_PATH` must be outside `platform/storage/app` (that folder is part of the backup);
  the default is `backups/` at the repository root.
- A failed backup emails `OPS_ALERT_EMAIL`. Run the restore drill monthly on staging and log it above.

## Still to decide (owner needed)

- The off-site bucket itself (provider, region, encryption key) once production hosting is chosen.
- Recovery targets (RPO/RTO). Nightly backups mean up to a day of data can be lost; tighten the
  schedule if that is too much.
