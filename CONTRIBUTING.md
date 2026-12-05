# Contributing to CanvasCue

Thank you for your interest in contributing to **CanvasCue**! Whether you are fixing a bug, improving documentation, adding tests, or proposing a new feature, your contributions are welcome.

## Getting Started

1. **Fork** the repository and clone your fork locally.
2. **Create a branch** from `main`:
   ```bash
   git checkout -b fix/your-change-name
   ```
3. **Install dependencies** inside `platform/`:
   ```bash
   cd platform
   composer install
   npm install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate
   composer run dev
   ```
   See [docs/LOCAL_DEVELOPMENT.md](docs/LOCAL_DEVELOPMENT.md) for full local setup details (including MySQL 8, Redis 7, and the Playwright renderer service).

## Running Tests

Before opening a Pull Request, please run the relevant test suites:

- **PHP / Laravel tests (Pest):** `composer test` (or `php artisan test`)
- **Frontend tests (Vitest):** `npm run test`
- **End-to-end tests (Playwright):** `npm run test:e2e`

## Pull Request Guidelines

- Keep PRs focused on a single bug fix, improvement, or feature.
- Reference any related GitHub issue (e.g., `Fixes #123`).
- Include clear reproduction steps or screenshots for UI changes.
- Ensure linting, type-checking, and tests pass.

## Reporting Bugs & Requesting Features

Please open a GitHub Issue with clear steps to reproduce (for bugs) or the use case you are trying to solve (for feature requests).

## License

By contributing to CanvasCue, you agree that your contributions will be licensed under the [AGPL-3.0 License](LICENSE).
