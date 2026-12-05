# CanvasCue

CanvasCue is a self-hosted visual website feedback and approval platform inspired by the workflow of Pastel. Teams can create review canvases from website URLs, collect contextual comments, collaborate with guests, track feedback through statuses, and approve review rounds.

## Project status

CanvasCue is in Phase 2: Canvas dashboard, URL safety, quotas, and renderer jobs. Phase 1 is complete. Phase 2 is next.

## Documentation

- [AI agent guide](AGENTS.md)
- [Complete product and development plan](docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md)
- [Phase-wise execution plan](docs/PHASE_WISE_DEVELOPMENT_PLAN.md)
- [Local development guide](docs/LOCAL_DEVELOPMENT.md)
- [Open questions](docs/OPEN_QUESTIONS.md)
- [Third-party software manifest](docs/THIRD_PARTY_SOFTWARE.md)
- [Platform setup](platform/README.md)

## Application stack

- Laravel 12 and PHP 8.2+
- React 19, TypeScript, Inertia, Vite, and Tailwind CSS 4
- MySQL 8 and Redis 7
- Laravel Reverb and Echo
- Node.js, TypeScript, and Playwright for rendering
- Pest, Vitest, and Playwright Test

## Local scaffold

Start MySQL 8, Redis 7, and Mailpit (local email inbox at `http://127.0.0.1:8025`) with Docker Compose:

```bash
docker compose up -d
```

Then install dependencies and start the Laravel + Vite dev servers:

```bash
cd platform
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer run dev
```

Open `http://127.0.0.1:8000`. Do not browse `http://localhost:5173` directly; that is only the Vite asset server.

See the development plan before implementing features. The plan contains the phase order, security requirements, acceptance criteria, and definition of done.

## Contributing

Contributions are welcome! Please read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a Pull Request or issue.

## License

CanvasCue is open-source software licensed under the [GNU Affero General Public License v3.0 (AGPL-3.0)](LICENSE).
