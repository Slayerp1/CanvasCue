# Phase 1 Completion and Verification Plan

This plan completes and verifies the remaining Phase 1 identity, workspace, and project requirements for CanvasCue. Implement the work below, then update the handoff and phase status only after the verification commands pass.

## Current status

- Workspace switching, workspace-member invitations, onboarding, and tenant-isolation implementation are present in the working tree.
- The latest verification reported 223 passing PHP tests, but the current working tree contains additional uncommitted Phase 1 changes.
- Laravel Pint currently fails on formatting in the new workspace files and several affected existing files.
- Prettier, TypeScript, and the frontend build pass.

## Design decisions

- Authenticated users may create additional workspaces; the creator becomes the owner.
- Existing users and new users may accept workspace invitations. New users register through the invitation flow, then join the invited workspace.
- Workspace switching is session-only in Phase 1. Do not add a persisted user preference.
- Workspace roles are owner, admin, and member. Reviewer remains project/canvas scoped and is not a workspace invitation role.
- Workspace invitation tokens must be cryptographically random, stored only as hashes, expiring, revocable, and single-use.

## Proposed changes

### 1. Finish workspace switching

- Verify the switch route uses the workspace public identifier.
- Verify active membership server-side before changing `active_workspace_id` in the session.
- Verify revoked or unauthorized memberships cannot switch workspaces.
- Verify dashboard, projects, canvases, activity, notifications, and search use the active authorized workspace.
- Verify the sidebar switcher has accessible loading, empty, and error states.

### 2. Finish workspace-member invitations

- Verify the invitation migration, model, policy, controller, mail, and acceptance flow.
- Verify owner/admin authorization and member/reviewer/outsider denial.
- Verify duplicate pending invitations are handled safely.
- Verify expiry, revocation, resend, acceptance, and single-use behavior.
- Verify existing users can accept invitations.
- Verify unauthenticated users are routed through registration and automatically join the invited workspace after registration.
- Verify raw invitation tokens are never stored or logged.
- Keep workspace-member invitations separate from canvas guest invitations.

### 3. Finish onboarding

- Verify new registration reaches the personal workspace.
- Verify users without an active workspace reach the onboarding page.
- Verify authenticated users can create an additional workspace.
- Verify invitation acceptance selects the invited workspace.
- Verify validation, permission, loading, empty, and server-error states.

### 4. Finish authorization and tenant isolation

- Add or correct negative tests for cross-workspace reads and mutations.
- Test workspace switching, workspace invitations, members, projects, canvases, and dashboard data.
- Confirm all new endpoints use policies or explicit server-side membership checks.
- Confirm public IDs are used and internal sequential IDs are not exposed.
- Confirm invitation emails and responses do not expose raw tokens or private member data.

### 5. Fix formatting and update documentation

- Run Laravel Pint and fix only formatting issues.
- Update `docs/AI_HANDOFF.md`, `docs/openapi.yaml`, `README.md`, and the phase checklist with verified results.
- Do not claim Phase 1 complete until every completion criterion below is demonstrated.

## Explicit non-scope

Do not implement new Phase 2 or later work in this task. Do not expand URL safety, renderer processing, review bridge, comments, realtime collaboration, proxying, browser extension, billing, or production deployment features except to fix a regression discovered by the required tests.

## Verification commands

Run from `platform/`:

```bash
composer install --no-interaction --prefer-dist
npm ci
php artisan migrate
php artisan test
php artisan test --compact tests/Feature/Workspaces tests/Feature/Projects tests/Feature/Auth/RegistrationTest.php
./vendor/bin/pint --test
npm run format:check
npx tsc --noEmit
npm run build
```

Run relevant browser tests if available:

```bash
npm run test:e2e:review-fixtures
```

Run migration fresh/rollback checks where safe and verify Mailpit invitation delivery. Finish with:

```bash
git diff --check
git status --short --branch
git ls-files | rg '(^|/)\.env($|\.)|node_modules|dist|public/build|database/database.sqlite|storage/logs'
```

Do not commit secrets, raw tokens, `node_modules`, build output, or temporary files.

## Phase 1 completion criteria

Mark Phase 1 complete only when:

- workspace switching works securely;
- workspace-member invitations work end to end;
- onboarding works for new, existing, and invited users;
- owner/admin/member permissions pass;
- reviewer remains correctly project/canvas scoped;
- cross-workspace negative tests pass;
- all required checks pass;
- documentation and OpenAPI are current;
- the working tree contains no secrets or unrelated generated files.

## Required final report

Outcome:
Active phase/issue:
Files changed:
Migrations added:
API changes:
Security/authorization behavior:
Workspace switching:
Workspace-member invitations:
Onboarding:
Tenant-isolation tests:
Tests run and results:
Manual checks:
Documentation updates:
Phase 1 status:
Known limitations:
Next recommended issue:
