# CanvasCue AI Handoff

**Last updated:** 2026-07-18 19:05 Asia/Kolkata
**Repository:** `/Users/chetandhargalkar/Desktop/github/CanvasCue`
**GitHub:** `https://github.com/chetan3460/CanvasCue`
**Current branch:** `main`
**Latest pushed commit:** run `git log -1 --oneline` for the current value.

This file is the durable continuation point for any AI agent or developer. Update it before ending meaningful work, before long-running tasks, and whenever implementation direction changes.

## Current Outcome

CanvasCue is a Laravel 12, React 19, TypeScript, Inertia, Vite, Tailwind CSS 4 application scaffold with product planning and Phase 0 foundation documentation in place.

The app runs locally from:

```text
/Users/chetandhargalkar/Desktop/github/CanvasCue/platform
```

The user chose to keep the project in the GitHub-synced Desktop folder, not inside XAMPP `htdocs`. XAMPP is used only for MySQL during local development.

## Workspace Rules

- Active repo: `/Users/chetandhargalkar/Desktop/github/CanvasCue`
- Do not continue work in old copy: `/Users/chetandhargalkar/Documents/CanvasCue`
- Do not modify unrelated WordPress/XAMPP project: `/Applications/XAMPP/xamppfiles/htdocs/cyientdlm`
- Do not copy Pastel code, assets, branding, private APIs, screenshots, or product text.
- Do not copy MarkLayer code unless `docs/THIRD_PARTY_SOFTWARE.md` is updated with exact provenance and license obligations.

## Local Environment

Current local database configuration:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=canvascue
DB_USERNAME=root
DB_PASSWORD=
```

Verified:

- XAMPP MySQL reachable on `127.0.0.1:3306`
- Database `canvascue` exists
- Laravel migrations completed
- App opened successfully at `http://127.0.0.1:8000`
- User reached `/dashboard`

Current dev command:

```bash
cd /Users/chetandhargalkar/Desktop/github/CanvasCue/platform
composer run dev
```

This starts:

- Laravel app: `http://127.0.0.1:8000`
- Vite assets: `http://localhost:5173`
- queue listener
- Laravel log tail

Open the Laravel URL, not the Vite URL.

## Completed Work

- Created private GitHub repo and pushed the project.
- Added full product and architecture plan.
- Added phase-wise development plan with diagrams.
- Added `AGENTS.md`.
- Added Phase 0 docs:
  - `docs/LOCAL_DEVELOPMENT.md`
  - `docs/OPEN_QUESTIONS.md`
  - `docs/THIRD_PARTY_SOFTWARE.md`
  - `docs/openapi.yaml`
  - `docs/architecture/*.md`
  - `platform/README.md`
  - `fixtures/README.md`
  - `services/README.md`
  - `.github/workflows/ci.yml`
- Updated `.env.example` for CanvasCue/MySQL/Mailpit defaults.
- Documented chosen local setup: Desktop GitHub checkout plus XAMPP MySQL.
- Added renderer service contract in `services/renderer/README.md`.
- Fixed Laravel starter quality gate:
  - Pint formatting
  - `withoutVite()` in base test case
  - Inertia form TypeScript index signatures
  - invalid CSS `mixBlendMode` value

## Verification Last Run

From `platform/`:

```bash
./vendor/bin/pint --test
php artisan test
npm run format:check
npx tsc --noEmit
npm run build
```

Result:

- Pint passed
- 27 PHP tests passed, 64 assertions
- Prettier check passed
- TypeScript check passed
- Vite production build passed

Note: `npm ci` reported starter dependency audit issues: 20 vulnerabilities. Do not run `npm audit fix` casually; handle dependency hardening as a separate task.

## Active Phase

Phase 0 is still in progress.

Do not mark Phase 0 complete yet because supporting services are not fully installed/enabled:

- MySQL is configured through XAMPP.
- Redis is not configured/running for CanvasCue yet.
- Mailpit is not configured/running yet.
- Reverb is not configured yet.
- Renderer service has only placeholder folders/docs.

## Next Recommended Task

Next recommended task:

1. Start Phase 1 identity/tenancy implementation.
2. Add CanvasCue branding to the starter shell.
3. Add workspace and workspace membership models/migrations.
4. Automatically create a personal workspace after registration.
5. Add baseline workspace policy and tenant-isolation tests.
6. Add project model/migration after workspace ownership is stable.

After that, begin Phase 1:

- CanvasCue branding
- workspace model
- workspace membership model
- automatic workspace creation after registration
- workspace switcher/dashboard shell
- projects model and basic project creation flow
- tenant-isolation tests

## Known Limitations

- Current UI is still the default Laravel starter UI.
- No CanvasCue domain features are implemented yet.
- Existing login/register/dashboard are starter-kit behavior.
- No workspaces/projects/canvases/comments exist yet.
- The dev server process may still be running in the current Codex session; if ports are busy, stop the old process or use the existing browser at `http://127.0.0.1:8000`.

## Required Handoff Update Rule

Before any future AI agent stops work, update this file with:

- latest commit hash
- active phase
- files changed
- tests run
- local environment changes
- known limitations
- next recommended task
