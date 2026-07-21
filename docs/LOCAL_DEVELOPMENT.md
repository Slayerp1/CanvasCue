# CanvasCue Local Development

**Status:** Active local setup guide
**Last updated:** 2026-07-18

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
| Mail | Mailpit planned on `127.0.0.1:1025` | Not running yet |
| Redis | Redis planned on `127.0.0.1:6379` | Not running yet |
| Realtime | Laravel Reverb planned | Not enabled yet |
| Renderer | Node.js/Playwright service planned | Contract documented only |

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
BROADCAST_CONNECTION=log
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
```

Mailpit is not required until email flows are implemented. If Mailpit is not running, avoid triggering real mail features.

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

Open:

```text
http://127.0.0.1:8000
```

Do not browse the Vite server directly:

```text
http://localhost:5173
```

That URL only serves frontend development assets.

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

## Redis, Mailpit, And Reverb Plan

Do not enable Redis/Reverb-dependent product behavior until the services are installed and documented.

Future Redis settings:

```env
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

Future Reverb settings will be added when Phase 5 realtime work starts. Broadcast channel authorization and tenant-isolation tests are required before using private/presence channels.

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
cd /Users/chetandhargalkar/Documents/CanvasCue/services/renderer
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
