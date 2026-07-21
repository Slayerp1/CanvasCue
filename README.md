# CanvasCue

CanvasCue is a self-hosted visual website feedback and approval platform inspired by the workflow of Pastel. Teams can create review canvases from website URLs, collect contextual comments, collaborate with guests, track feedback through statuses, and approve review rounds.

## Project status

CanvasCue has completed Phase 0 (foundation and repository setup) and is now transitioning to Phase 1. The Laravel/React application scaffold exists, and infrastructure verifications are complete.

## Documentation

- [AI agent guide](AGENTS.md)
- [Complete product and development plan](docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md)
- [Phase-wise execution plan](docs/PHASE_WISE_DEVELOPMENT_PLAN.md)
- [Open questions](docs/OPEN_QUESTIONS.md)
- [Third-party software manifest](docs/THIRD_PARTY_SOFTWARE.md)
- [Platform setup](platform/README.md)

## Application stack

- Laravel 12 and PHP 8.2+
- React 19, TypeScript, Inertia, Vite, and Tailwind CSS 4
- Radix UI primitives with CanvasCue-owned wrappers
- 14px application base font size
- MySQL 8 and Redis 7
- Laravel Reverb and Echo
- Node.js, TypeScript, and Playwright for rendering
- Pest, Vitest, and Playwright Test

## Prerequisites

- PHP 8.2+
- Node.js 20+
- Composer
- Git
- MySQL 8
- Redis 7
- Mailpit (for local email testing)

## Ports

Ensure the following ports are available on your host machine:
- `8000`: Laravel application server
- `5173`: Vite development server
- `3306`: MySQL database
- `6379`: Redis cache/queue
- `8025` / `1025`: Mailpit web UI / SMTP
- `8080`: Laravel Reverb (WebSockets)

## Environment Variables

Copy `.env.example` to `.env` and ensure the following essential variables are configured:

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=canvascue
DB_USERNAME=root
DB_PASSWORD=

REDIS_HOST=127.0.0.1
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025

REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
```

## Local Development Setup

To start the full stack, you need to run several processes. It is recommended to use separate terminal tabs.

1. **Install dependencies and setup database:**
```bash
cd platform
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

2. **Boot the stack (run these in separate terminals):**
```bash
cd platform

# Tab 1: Application server
php artisan serve

# Tab 2: Frontend assets
npm run dev

# Tab 3: Background jobs
php artisan queue:work

# Tab 4: Real-time WebSockets
php artisan reverb:start
```

## Renderer Worker (Playwright)

For capturing website canvases, the isolated Node.js/Playwright service needs to be installed. The renderer runs securely without database credentials.

```bash
cd services/renderer
npm install
npx playwright install
```

To run the renderer (in a separate terminal tab):

```bash
# Tab 5: Renderer Worker
cd services/renderer
npm run dev
```

To gracefully shut down any of the local processes, use `Ctrl+C` in their respective terminal tabs.

## Known Limitations

- **No Docker Setup:** Currently, local development relies on host services. There is no Dockerized environment provided in Phase 0.
- **Database Bootstrapping:** Initial bootstrapping might default to SQLite if MySQL isn't configured, but MySQL 8 is strictly required for the intended shared development.

See the development plan before implementing features. The plan contains the phase order, security requirements, acceptance criteria, and definition of done.
