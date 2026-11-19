# CanvasCue Local Development

**Status:** Active local setup guide
**Last updated:** 2026-08-09

This guide documents the local development setup chosen for the current machine.

## Chosen Local Layout

Keep source code in the GitHub-synced checkout:

```text
/Users/chetandhargalkar/Desktop/github/CanvasCue
```

Do not move CanvasCue into XAMPP `htdocs`. XAMPP is used only for MySQL during local development.

## Required Local Services

| Service | Current local choice | Status |
|---|---|---|
| PHP/Laravel | Native PHP from terminal | Active |
| Frontend assets | Vite dev server | Active |
| Database | XAMPP MySQL | Active |
| Queue | Laravel database queue | Temporary Phase 0 setup |
| Cache | Laravel database cache | Temporary Phase 0 setup |
| Sessions | Laravel database sessions | Temporary Phase 0 setup |
| Mail | Mailpit on `127.0.0.1:1025` | Required to inspect local notification email delivery |
| Redis | Redis planned on `127.0.0.1:6379` | Not running yet |
| Realtime | Laravel Reverb and Echo | Installed; started by `composer run dev` when configured |
| Renderer | Node.js/Playwright service | Implemented; started by `composer run dev` |

Database queue/cache/session drivers are acceptable only for the earliest local scaffold. Redis is required before realtime collaboration and production-like queue behavior.

## Start Local MySQL

1. Open XAMPP.
2. Start MySQL.
3. Open phpMyAdmin if needed:

```text
http://localhost/phpmyadmin
```

4. Create database:

```text
canvascue
```

Recommended collation:

```text
utf8mb4_unicode_ci
```

## Configure Laravel

Create `platform/.env` if missing:

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
cp .env.example .env
php artisan key:generate
```

Use this database configuration:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=canvascue
DB_USERNAME=root
DB_PASSWORD=
```

Current temporary local drivers:

```env
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
BROADCAST_CONNECTION=reverb
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
```

Use Mailpit when exercising invitation, reminder, immediate-notification, or digest email delivery. If Mailpit is not running, set `MAIL_MAILER=log` to prevent SMTP failures during unrelated local work.

## Install Dependencies

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
composer install
npm install
```

For clean CI-like frontend installs:

```bash
npm ci
```

Do not run `npm audit fix` as a routine step. It can change dependency versions and must be handled as a separate dependency-hardening task.

## Run Migrations

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
php artisan migrate
```

The current local database has already been verified with the initial Laravel tables.

## Start The App

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
composer run dev
```

This starts:

- Laravel app server
- queue listener
- log tail
- Vite dev server
- Laravel Reverb
- renderer worker

The combined development command does not start Laravel's scheduler. In a separate terminal, run:

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
php artisan schedule:work
```

The scheduler dispatches due canvas reminder jobs every minute, due immediate/digest notification work every 30 minutes, and prunes expired product analytics daily. The queue listener started by `composer run dev` performs the queued delivery.

Privacy-safe product analytics is disabled by default. To enable anonymous, self-hosted aggregate events locally, set:

```env
CANVASCUE_PRODUCT_ANALYTICS_ENABLED=true
CANVASCUE_PRODUCT_ANALYTICS_RETENTION_DAYS=30
```

Retention is clamped to 1-365 days. Events contain allowlisted categorical/count fields only and never store search terms, comment bodies, emails, tokens, raw URLs, actor identifiers, IP addresses, user agents, or session identifiers. A workspace can additionally opt out through `settings.privacy.product_analytics_enabled=false`. Run `php artisan canvascue:analytics-prune` to prune expired events manually.

Open:

```text
http://127.0.0.1:8000
```

Do not browse the Vite server directly:

```text
http://localhost:5173
```

That URL only serves frontend development assets.

## Review Proxy (ADR-007)

Reviewed websites load from a separate origin, `{pass}.proxy.localhost:8000`, served by the same `php artisan serve` process. Modern browsers resolve `*.localhost` to `127.0.0.1`, so no DNS or hosts-file setup is needed. Set in `platform/.env`:

```env
CANVASCUE_PROXY_DOMAIN=proxy.localhost
CANVASCUE_PROXY_SCHEME=http
CANVASCUE_PROXY_PORT=8000
CANVASCUE_PROXY_FRAME_ANCESTORS=http://127.0.0.1:8000,http://localhost:8000
```

Leave `CANVASCUE_PROXY_DOMAIN` empty to fall back to the legacy same-origin sandboxed proxy. In production, use a separate registrable domain with wildcard DNS and TLS. See `docs/architecture/ADR-007-separate-origin-review-proxy.md`.

## PHP OPcache (realistic request timing)

XAMPP's PHP CLI ships with OPcache disabled, so `php artisan serve` recompiles Laravel on every request (about 300+ ms each). Realtime refreshes and the `<1 s` realtime E2E check then measure PHP compile time, not the app. To get production-like timing for a single run without changing XAMPP's global `php.ini`, put this in a temporary ini file:

```ini
zend_extension=opcache.so
opcache.enable=1
opcache.enable_cli=1
opcache.validate_timestamps=1
opcache.revalidate_freq=0
```

Then run with `PHP_INI_SCAN_DIR=/path/to/that/dir` prefixed. To make it permanent, enable the same settings in `/Applications/XAMPP/xamppfiles/etc/php.ini`.

## Quality Gate

Run before committing meaningful app changes:

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
./vendor/bin/pint --test
php artisan test
npm run format:check
npx tsc --noEmit
npm run build
```

For documentation-only changes, `git diff --check` is the minimum check.

## Redis, Mailpit, And Reverb

The Phase 5 backend authorizes canvas and workspace presence channels. Presence identities contain only the user's public ULID and display name. Comment and review finish/reopen events are dispatched only after database transactions commit, and a broadcaster outage does not roll back the persisted action. Reverb derives disconnectable user identity from presence membership; when restricted-project access is removed or a workspace is deleted, CanvasCue terminates that user's sockets. Reconnect authorization then permits only resources the user can still access. When an established review socket reconnects, the client reloads authoritative canvas state to recover events missed during the gap.

For local realtime delivery, set non-production local credentials in `platform/.env`:

```env
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=canvascue-local
REVERB_APP_KEY=canvascue-local-key
REVERB_APP_SECRET=canvascue-local-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Restart `composer run dev` after changing these values. The `log` broadcaster is acceptable when realtime delivery is intentionally disabled, but it does not exercise WebSocket behavior.

Run the self-contained two-browser realtime suite with:

```bash
npm run test:e2e:realtime
```

The command builds assets with isolated local Reverb credentials and starts the fixture server, Laravel on port `8765`, and Reverb on port `8080`. MySQL must be available. The suite creates isolated owner/reviewer contexts and removes its temporary records after each test.

Redis remains required for production-like queue, cache, session, rate-limit, and presence behavior.

Future Redis settings:

```env
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

Channel authorization and tenant-isolation tests live under `platform/tests/Feature/Broadcasting/`.

## Renderer Plan

The renderer will live under:

```text
services/renderer
```

It uses Node.js LTS, TypeScript, and Playwright. It must not receive database credentials or unrestricted internal network access.

See:

```text
services/renderer/README.md
```

To run the Phase 2 worker locally:

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/services/renderer
npm ci
npx playwright install chromium
RENDERER_API_TOKEN=local-token \
LARAVEL_API_URL=http://127.0.0.1:8000/api/internal/renderer \
npm run dev
```

The Laravel app must use the matching renderer token. The worker polls `GET /api/internal/renderer/jobs/next`, uploads thumbnails, and acknowledges completion through the internal renderer endpoints. It has no database credentials; production requires isolated egress and resource limits.

## Common Local Issues

If `http://localhost:5173` shows the Laravel Vite screen, this is expected. Use `http://127.0.0.1:8000`.

If MySQL connection fails:

- confirm XAMPP MySQL is running
- confirm database `canvascue` exists
- confirm `.env` uses `127.0.0.1`, not a socket path
- run `php artisan config:clear`

If ports are busy:

- stop the previous `composer run dev` process
- or check whether the existing server is already usable at `http://127.0.0.1:8000`
