# CanvasCue Platform

This directory contains the Laravel 12, React 19, TypeScript, Inertia, Vite, and Tailwind CSS application.

## Local Setup

From the repository root:

```bash
cd platform
composer install
npm install
cp .env.example .env
php artisan key:generate
```

For quick Laravel scaffold testing, SQLite can be used. For real CanvasCue development, use MySQL 8. On the current machine, MySQL is provided by XAMPP and project files remain outside XAMPP.

## MySQL Setup

Create a local MySQL database named `canvascue`, then configure:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=canvascue
DB_USERNAME=root
DB_PASSWORD=
```

Run migrations:

```bash
php artisan migrate
```

## Development Server

```bash
composer run dev
```

This runs Laravel, the queue listener, logs, Vite, Reverb, and the renderer worker together. Configure the Reverb variables in `.env` to exercise realtime delivery. Redis-backed queues, cache, sessions, rate limits, and presence remain required for production-like operation.

Run the isolated two-browser Reverb verification with `npm run test:e2e:realtime`. It uses Laravel on port 8765 and cleans up its temporary database fixtures.

Open `http://127.0.0.1:8000`. `http://localhost:5173` is Vite only and should not be used as the application URL.

## Checks

```bash
./vendor/bin/pint --test
php artisan test
npm run format:check
npx tsc --noEmit
npm run build
```

## Hosting Notes

GoDaddy PHP/MySQL hosting may run an early limited demo if SSH, Composer, cron, PHP 8.2+, and MySQL 8 are available. The full product needs a VPS or cloud host with Redis, queue workers, Reverb/WebSockets, and a Playwright renderer.
