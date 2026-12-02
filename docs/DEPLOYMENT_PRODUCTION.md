# Production deployment and rollback (provider-neutral)

**Status (2026-12-02):** the production host is **not chosen yet**. ADR-006 requires a VPS or cloud server, not shared hosting. This runbook lists what production needs on any provider and reuses the staging steps in `docs/DEPLOYMENT_STAGING.md`. Fill in the **[bracketed]** items once the provider is chosen.

## 1. Infrastructure

| Piece | Requirement |
| --- | --- |
| App server | PHP 8.2+ with PHP-FPM, Nginx, Node 22 for builds, Composer. Staging §1 lists the packages. |
| Database | MySQL 8 (managed or on the server); automated provider snapshots in addition to CanvasCue's own backups |
| Cache, queue | Redis 7 (ADR-006); or `QUEUE_CONNECTION=database` to start |
| Files | S3-compatible object storage for production files (`FILESYSTEM_DISK`); a **separate, encrypted** bucket in another region for backups (`CANVASCUE_BACKUPS_DISK`) |
| Realtime | Laravel Reverb behind Nginx (TLS) |
| Renderer | `services/renderer` as its own OS user or container. Its browser already goes through an egress proxy that blocks internal addresses (renderer README); also restrict its network egress at the firewall |
| Domains | App domain plus a **separate registrable domain** for the review proxy (`CANVASCUE_PROXY_DOMAIN`, ADR-007), e.g. `canvascue.app` and `canvascue-proxy.net`. Never a subdomain of the app's domain. Wildcard TLS for the proxy domain |
| Email | A transactional email provider (SMTP); SPF, DKIM and DMARC set for the sending domain |

## 2. `platform/.env` for production

Start from `platform/.env.example`. These values differ from development and must be set:

```dotenv
APP_ENV=production            # never "local": it would also enable local-only test routes (they are host-guarded too)
APP_DEBUG=false
APP_URL=https://[app domain]
SESSION_SECURE_COOKIE=true    # session cookies over HTTPS only
SESSION_DRIVER=database       # or redis
CANVASCUE_PROXY_DOMAIN=[proxy domain]
CANVASCUE_PROXY_SCHEME=https
CANVASCUE_PROXY_FRAME_ANCESTORS=https://[app domain]

# Operations
OPS_ALERT_EMAIL=[operations owner's address]
CANVASCUE_HEALTH_TOKEN=[long random value]
SENTRY_LARAVEL_DSN=[from the Sentry project]
SENTRY_ENVIRONMENT=production
CANVASCUE_BACKUPS_ENABLED=true
CANVASCUE_BACKUPS_PATH=/var/backups/canvascue   # outside platform/storage/app
CANVASCUE_BACKUPS_DISK=[backup disk name, configured in config/filesystems.php]
CANVASCUE_BACKUPS_RETENTION_DAYS=30
CANVASCUE_DELETED_RETENTION_DAYS=30
```

Keep the file readable only by the app user. Never commit it.

## 3. Processes

Configure the following as in staging §2 "Background processes":
- `php artisan queue:work`, under Supervisor or systemd, with a restart policy;
- `php artisan reverb:start`;
- the renderer;
- one cron entry: `* * * * * php artisan schedule:run`.

The scheduler runs these jobs:

| Time | Job |
| --- | --- |
| 02:30 | Backup: database and files, off-site copy, 30-day retention |
| 03:00 | Purge data deleted more than 30 days ago |
| 03:30 | Prune unreferenced files |
| Every 5 minutes | Health alert: emails `OPS_ALERT_EMAIL` when status changes |
| Ongoing | Reminders, digests, analytics pruning |

## 4. Deploying

Reuse `.github/workflows/deploy.yml` with a separate GitHub Environment named `production`:
- **Approval:** required reviewers, so every production deploy needs a person to approve it.
- **Secrets and variables:** production's own `SSH_KEY`, `DEPLOY_HOST`, `DEPLOY_PATH` and `STAGING_URL` (rename to `APP_URL` for production).
- **Trigger:** deploy production only from `main`, and only after the same commit passed on staging.

The workflow runs CI, then backs up (`php artisan canvascue:backup --reason=pre-deploy`). A failed backup stops the deploy before migrations. It then migrates in maintenance mode, rebuilds, restarts workers and checks `/up`. Afterwards, also check `/health` with the token; it must report `ok`.

## 5. Rolling back

1. **Code:** redeploy the previous commit (the server keeps it in `.last-deployed-commit`; staging §7).
2. **Database:** if a migration must be undone, prefer a forward fix. Otherwise run `php artisan migrate:rollback --step=N` (only for migrations with a safe `down()`). As a last resort, restore the pre-deploy backup into a new database and switch to it (`docs/BACKUP_AND_RESTORE.md`).
3. **Verify:** confirm `/health` is `ok`, sign in, open a canvas and post a comment.

## 6. Launch checklist (sign-off)

The Phase 9 exit criteria require this checklist to be signed off:

- [ ] Production host chosen and this runbook's bracketed items filled in.
- [ ] Restore drill run on staging **and** on production (`scripts/ops/restore-drill.sh`), logged in `docs/BACKUP_AND_RESTORE.md`.
- [ ] Off-site backup bucket created (encrypted, another region), and the first nightly backup verified there.
- [ ] Sentry project created with an alert rule for new issues and error spikes to the operations owner. A test exception was received, with no personal data in it.
- [ ] Uptime monitor on `/health` from an external location, plus the `OPS_ALERT_EMAIL` health emails tested.
- [ ] No unresolved critical or high security issues (`docs/security/SECURITY_REVIEW_2026-12-02.md`); external penetration test done.
- [ ] Privacy policy, terms and subprocessor list reviewed by a lawyer and published (`docs/legal/*_DRAFT.md`).
- [ ] Operational owner and on-call contact named; incident steps agreed. An incident plan is still to be written.
- [ ] Load test against a production-like environment. Not built yet.
