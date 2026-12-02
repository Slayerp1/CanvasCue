# Storage clean-up

`php artisan canvascue:prune-storage` runs **daily at 03:30** (`routes/console.php`). It removes stored files that nothing in CanvasCue uses any more:

- files of **deleted versions**;
- **replaced images** in multi-image canvases;
- **unpacked uploaded sites** whose upload is no longer used;
- files left by **failed or interrupted uploads**;
- duplicate website-thumbnail records.

```bash
# from platform/: see what would go, without deleting anything
php artisan canvascue:prune-storage --dry-run
```

```bash
# remove it, never touching anything newer than 48 hours (the default is 24)
php artisan canvascue:prune-storage --grace-hours=48
```

## What is never removed

- Any file referenced by a canvas, version, canvas image, comment-thread screenshot or comment attachment. Deleted canvases keep their files while they are restorable; `canvascue:purge-deleted` (nightly at 03:00) permanently removes workspaces, projects and canvases deleted more than 30 days ago (`CANVASCUE_DELETED_RETENTION_DAYS`) and erases the text and attachments of comments deleted that long ago, after which this prune removes their files.
- Anything newer than the grace period, at least 1 hour. This protects uploads in progress.
- A file whose path another asset record still uses. Website thumbnails reuse one path for every refresh.
- Anything outside the folders CanvasCue writes to:
  - `workspaces/{id}/canvas-assets`, `canvas-thumbnails`, `comment-screenshots`, `comment-attachments` and `sites/*` on the `local` disk;
  - `thumbnails/` on the `public` disk.

Logs record counts only (`storage.pruned`), never paths or names. Tests: `tests/Feature/StoragePruneTest.php`.
