# Deploying CanvasCue to staging

Staging runs on a VPS (ADR-006). Deploys come from `.github/workflows/deploy.yml`:

- **Automatic:** every push to `main` runs the full CI suite, then deploys.
- **By hand:** GitHub → Actions → **deploy** → *Run workflow*, with any branch, tag or commit as `ref`. Use this to put a feature branch on staging before merging.

A deploy stops before touching the server if CI fails or a required setting is missing.

---

## 1. Server requirements (one-time)

| Need | Version / notes |
|---|---|
| OS | Ubuntu 22.04/24.04 (any Linux with systemd and supervisor) |
| PHP | 8.2+ with FPM. Extensions: `bcmath ctype curl dom fileinfo gd intl mbstring openssl pdo_mysql redis tokenizer xml zip` |
| Composer | 2.x |
| Node.js | 22 LTS (the same version CI uses), plus `npm` |
| MySQL | 8.0 |
| Redis | 7 |
| Web server | nginx (or Caddy), TLS on every host below |
| Supervisor | for the queue worker, Reverb and the renderer |
| Playwright browsers | `cd services/renderer && npx playwright install --with-deps chromium` |

### DNS and TLS

| Host | Points to | Purpose |
|---|---|---|
| `canvascue-staging.example.com` | the VPS | The app (`APP_URL`) |
| `*.review-proxy.example.net` | the VPS | Live-site review proxy. Every review gets its own subdomain (ADR-007). |

- The proxy needs **wildcard DNS and a wildcard TLS certificate**. With Let's Encrypt, a wildcard needs the DNS-01 challenge (for example the `certbot-dns-cloudflare` plugin).
- Prefer a **separate registrable domain** for the proxy, so the reviewed sites never share cookies with CanvasCue.
- If staging uses a subdomain of the app's domain instead, keep `SESSION_DOMAIN` empty so CanvasCue's session cookie stays on the app host.
- If `CANVASCUE_PROXY_DOMAIN` is empty, live-site reviews fall back to the older same-origin proxy, and uploaded `.zip`/`.html` site canvases are refused.

nginx needs two server blocks, both with `root /var/www/canvascue/platform/public;` and the standard Laravel `try_files` / PHP-FPM config:

- `server_name canvascue-staging.example.com;`
- `server_name ~^(?<sub>[a-z0-9-]+)\.review-proxy\.example\.net$;` with the wildcard certificate

Also proxy WebSocket traffic for Reverb on the app host (`location /app` and `location /apps` → `http://127.0.0.1:8080`, with `Upgrade`/`Connection` headers).

---

## 2. First install on the server

```bash
sudo mkdir -p /var/www/canvascue && sudo chown deploy:www-data /var/www/canvascue
```

```bash
git clone https://github.com/chetan3460/CanvasCue.git /var/www/canvascue
```

```bash
cd /var/www/canvascue/platform && cp .env.example .env && composer install --no-dev --optimize-autoloader && php artisan key:generate
```

Fill in `.env` (section 3), then:

```bash
cd /var/www/canvascue/platform && npm ci && npm run build && php artisan migrate --force && php artisan storage:link
```

```bash
cd /var/www/canvascue/services/renderer && npm ci && npm run build && npx playwright install --with-deps chromium
```

Make `storage/` and `bootstrap/cache/` writable by the PHP-FPM user (`www-data`).

### Background processes

`/etc/supervisor/conf.d/canvascue.conf`:

```ini
[program:canvascue-queue]
command=php /var/www/canvascue/platform/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
user=deploy
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/log/canvascue/queue.log
redirect_stderr=true

[program:canvascue-reverb]
command=php /var/www/canvascue/platform/artisan reverb:start --host=127.0.0.1 --port=8080
user=deploy
autorestart=true
stdout_logfile=/var/log/canvascue/reverb.log
redirect_stderr=true

[program:canvascue-renderer]
command=node /var/www/canvascue/services/renderer/dist/index.js
directory=/var/www/canvascue/services/renderer
user=renderer
autorestart=true
stdout_logfile=/var/log/canvascue/renderer.log
redirect_stderr=true
```

- Run the renderer as its own `renderer` user, with no access to MySQL or other internal hosts (renderer README, security requirements).
- Give the renderer its own `services/renderer/.env`:
  - `RENDERER_API_TOKEN`: the same value as the platform's.
  - `LARAVEL_API_URL=https://canvascue-staging.example.com/api/internal/renderer`

Scheduler (reminders, digests, analytics and storage clean-up), in the `deploy` user's crontab:

```cron
* * * * * cd /var/www/canvascue/platform && php artisan schedule:run >> /dev/null 2>&1
```

Let the deploy user restart the renderer without a password (`sudo visudo -f /etc/sudoers.d/canvascue`):

```text
deploy ALL=(root) NOPASSWD: /usr/bin/supervisorctl restart canvascue-renderer
```

---

## 3. `platform/.env` on staging

These start from `.env.example`. Values in angle brackets are yours to fill in; never commit them.

```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://canvascue-staging.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=canvascue
DB_USERNAME=canvascue
DB_PASSWORD=<db password>

SESSION_DRIVER=redis
SESSION_DOMAIN=
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=<random>
REVERB_APP_KEY=<random>
REVERB_APP_SECRET=<random>
REVERB_HOST=canvascue-staging.example.com
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080

CANVASCUE_PROXY_DOMAIN=review-proxy.example.net
CANVASCUE_PROXY_SCHEME=https
CANVASCUE_PROXY_PORT=
CANVASCUE_PROXY_FRAME_ANCESTORS=https://canvascue-staging.example.com

RENDERER_API_TOKEN=<long random string, also in services/renderer/.env>

MAIL_MAILER=smtp
MAIL_HOST=<smtp host>
MAIL_USERNAME=<smtp user>
MAIL_PASSWORD=<smtp password>
MAIL_FROM_ADDRESS=<no-reply@your domain>

# Optional: Google sign-in (docs/GOOGLE_SIGN_IN.md)
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=https://canvascue-staging.example.com/auth/google/callback
```

- **`APP_KEY`:** keep it stable. Guest share links and short `/l/{code}` links are derived from it, so changing it breaks every copied link.
- **Reverb variables:** the `VITE_REVERB_*` lines in `.env.example` copy the `REVERB_*` values into the frontend build. The build runs on the server, so they come from this file.
- **Dev-only:** `PHP_CLI_SERVER_WORKERS` only matters for `php artisan serve` and is not used with PHP-FPM.

---

## 4. GitHub settings

Settings → Environments → **staging** (create it). Secrets go there or at repository level.

| Kind | Name | Value |
|---|---|---|
| Secret | `SSH_HOST` | Server IP or hostname |
| Secret | `SSH_USER` | `deploy` |
| Secret | `SSH_KEY` | Private key of a key pair used only for deploys. The public key goes in `~deploy/.ssh/authorized_keys`. |
| Secret | `SSH_PORT` | Optional, default `22` |
| Variable | `STAGING_URL` | `https://canvascue-staging.example.com`. Used for the health check. |
| Variable | `DEPLOY_PATH` | Optional, default `/var/www/canvascue` |

The server must be able to `git fetch` the repository. For a private repo, add a read-only deploy key for the `deploy` user.

---

## 5. What a deploy does

1. Runs the CI workflow: Pint, server tests on MySQL 8, Prettier, types, the review browser suite and the build.
2. Over SSH: fetches, resets to the requested ref, and saves the previous commit in `.last-deployed-commit`.
3. Runs `composer install --no-dev` and `npm ci && npm run build`.
4. Turns maintenance mode on only while `migrate --force` runs, and always turns it off again.
5. Rebuilds the config, route, event and view caches.
6. Restarts the queue workers, Reverb and the renderer, after building the renderer.
7. Checks `STAGING_URL/up` for up to a minute.

### Monitoring the running app

- `/up` (Laravel) only says PHP answers. Point uptime monitors at `/health` instead: it checks the database, cache, storage and job queue, and returns `{"status": "ok" | "degraded" | "down"}`, with HTTP 503 only for `down`. `degraded` means queued jobs are waiting longer than `CANVASCUE_HEALTH_QUEUE_BACKLOG_MINUTES` (default 10) or jobs failed within `CANVASCUE_HEALTH_FAILED_JOBS_WINDOW` minutes (default 60), usually a stopped queue worker.
- Set `CANVASCUE_HEALTH_TOKEN` to a long random value and send it as the `X-Health-Token` header (or `?token=`) to get each check's status, message and timing. Without it the endpoint returns only the overall status. Failures are logged as `Health check failed` with the check name.

---

## 6. Checking a release on staging

- Sign in, then open a website canvas. The site should appear within a few seconds and the review bridge should connect.
- **Share → "Anyone with the link" → Copy link:** the link should be a short `/l/…` link. Open it in a private window and switch to Comment: it should ask "Who's leaving feedback?", and the comment should show that name.
- Create a canvas from a URL. Its thumbnail should arrive, which proves the queue and the renderer work.
- Open the same canvas in two browsers. A comment in one should appear live in the other (Reverb).
- `php artisan schedule:list` should show reminders, digests, analytics prune and storage prune.

---

## 7. Rolling back

Re-run the **deploy** workflow by hand with the previous good commit as `ref`. The server keeps it in `/var/www/canvascue/.last-deployed-commit`.

Migrations are not rolled back automatically. If a release's migration has to be undone, run `php artisan migrate:rollback --step=N` on the server **after taking a database backup**, and only for migrations from that release.

---

## Release notes: PR #1 (first deploy of this branch)

- **23 new migrations.** The latest adds `canvas_share_links.short_code_hash` for short `/l/{code}` links. Nearly all add tables or nullable columns. Three change existing columns:
  - `comment_threads.created_by_user_id` and `comments.author_user_id` become nullable, for guest authors.
  - `canvas_reminders.public_id` is added, filled in for every existing row, then made required and unique.
  - None drop data. Take a database backup before the first deploy anyway.
- **New `.env` keys:**
  - `CANVASCUE_PROXY_*`: needs the wildcard DNS and TLS above.
  - `GOOGLE_*`: optional.
  - `CANVASCUE_PRODUCT_ANALYTICS_*`: optional; defaults apply.
- **Background processes:** the scheduler cron, the queue worker, Reverb and the renderer must all be running (section 2).
