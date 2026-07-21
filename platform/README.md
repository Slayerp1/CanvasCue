# CanvasCue Platform

This directory contains the Laravel 12, React 19, TypeScript, Inertia, Vite, Tailwind CSS, and Radix UI application. Product UI components must use Radix primitives through CanvasCue-owned wrappers. The global application base font size is 14px.

## Local Setup

From the repository root:

```bash
cd platform
composer install
npm install
cp .env.example .env
php artisan key:generate
```

For quick Laravel scaffold testing, SQLite can be used. For real CanvasCue development, use MySQL 8.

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

This runs Laravel and Vite. Reverb and Redis-backed queues should be run in separate terminal tabs (e.g., `php artisan queue:work`, `php artisan reverb:start`).

Note: The Playwright renderer worker is an external service located in `../services/renderer`. Do NOT grant the renderer service direct database access.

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
