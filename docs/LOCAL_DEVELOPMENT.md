# CanvasCue Local Development Setup

This guide explains how to set up the local development environment for CanvasCue.

## Prerequisites

- **PHP 8.2+** and **Composer**
- **Node.js LTS** (v20 or v22) and **npm**
- **MySQL 8** (Required for application data)
- **Redis 7** (Required for cache, queues, Reverb WebSockets, and presence)
- **Mailpit** (For local email testing)

## Environment Setup

1. Copy the example environment file:
   ```bash
   cd platform
   cp .env.example .env
   ```

2. Generate the application key:
   ```bash
   php artisan key:generate
   ```

3. Update your `.env` to point to your local MySQL and Redis instances. The defaults are:
   - `DB_CONNECTION=mysql`
   - `DB_HOST=127.0.0.1`
   - `DB_PORT=3306`
   - `REDIS_HOST=127.0.0.1`
   - `REDIS_PORT=6379`

## Dependency Installation

1. Install PHP dependencies:
   ```bash
   composer install
   ```

2. Install Node.js dependencies:
   ```bash
   npm install
   ```

3. Install Playwright browsers (for the renderer and testing):
   ```bash
   npx playwright install
   ```

## Database Migration

Run the database migrations to set up your tables:
```bash
php artisan migrate
```

## Running the Application

For a complete local setup, you need to run several processes concurrently. Open multiple terminal tabs in the `platform/` directory:

1. **Web Server:**
   ```bash
   php artisan serve
   ```
2. **Frontend Vite Server:**
   ```bash
   npm run dev
   ```
3. **Queue Worker** (handles jobs like emails and thumbnails):
   ```bash
   php artisan queue:work
   ```
4. **Reverb WebSockets** (handles realtime presence and collaboration):
   ```bash
   php artisan reverb:start
   ```

Access the application at `http://127.0.0.1:8000`.

## Testing & Verification

Run these checks to verify your environment is correctly configured:

```bash
# Code formatting
./vendor/bin/pint --test
npm run format:check

# Type checking
npx tsc --noEmit

# Backend and frontend tests
php artisan test
npm run build
```
