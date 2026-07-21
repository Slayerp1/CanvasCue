# Phase 1 Implementation Plan

## Identity, Workspaces, and Projects

This plan defines the remaining Phase 1 work for CanvasCue. It follows the product development plan and is intended for review before implementation begins.

## Current status

- Laravel 12, React 19, Inertia, TypeScript, Tailwind CSS 4, Radix UI, Reverb, and renderer foundations exist.
- Workspace and workspace-member models, roles, policies, projects, and project lifecycle actions exist.
- Canvas, comments, review UI, and related later-phase code are already present on the current branch and must not be expanded in this issue.
- Registration creates a personal workspace.
- Workspace and project policy tests exist.
- The remaining Phase 1 gaps are workspace switching, workspace-member invitations, complete onboarding states, and focused tenant-isolation coverage for the new flows.

## Proposed changes

### 1. Workspace switching

- Add a secure workspace-switch endpoint using the workspace public identifier.
- Verify active membership server-side before changing the selected workspace.
- Store the selected workspace in the authenticated session or documented workspace-context mechanism.
- Add a Radix-based workspace switcher to the shared sidebar.
- Preserve or safely reset the selected workspace when membership is revoked.
- Scope dashboard, project, canvas, activity, notification, and search data to the selected authorized workspace.
- Add loading, empty, invalid-workspace, revoked-membership, and permission-denied states.

Verification:

- User can switch between two authorized workspaces.
- User cannot switch to an unauthorized workspace.
- Invalid or revoked workspace access fails safely.
- Selected workspace controls all tenant-owned dashboard data.

### 2. Workspace-member invitations

- Add a workspace-invitations table and model.
- Store only cryptographic hashes of invitation tokens.
- Add pending, accepted, revoked, and expired states.
- Add expiration timestamps and duplicate-pending-invitation handling.
- Add owner/admin authorization through a workspace invitation policy.
- Add invite, resend, revoke, and accept actions.
- Send invitations through Laravel mail with Mailpit as the local provider.
- Add invitation acceptance for existing users and newly registered users.
- Record appropriate workspace activity without logging raw tokens or private data.

Verification:

- Owner and admin can invite.
- Member, reviewer, and outsider cannot invite.
- Valid invitation can be accepted once.
- Expired, revoked, duplicate, and reused invitations fail safely.
- Invitation tokens are never stored or logged in plaintext.
- Workspace A cannot manage or accept Workspace B invitations.

### 3. Workspace onboarding

- Add an onboarding state for users with no active workspace.
- Show the personal workspace created during registration.
- Provide workspace creation if supported by current product rules.
- Route invited users into invitation acceptance before dashboard access.
- Add clear empty, loading, validation, permission, and server-error states.
- Use Radix UI primitives through CanvasCue-owned wrappers.
- Keep Tailwind `text-sm` as the base typography convention.

Verification:

- New registration reaches an authorized workspace.
- Invited user can accept an invitation and reach the correct workspace.
- User with no active workspace sees a useful recovery state.

### 4. Tenant isolation and authorization audit

- Review every new route, controller, action, request, policy, and query.
- Require explicit workspace membership checks for every tenant-owned operation.
- Use policies rather than UI-only restrictions.
- Ensure public identifiers are used in URLs and responses.
- Add negative tests for cross-workspace reads, mutations, invitation management, and workspace switching.
- Confirm responses do not expose private member emails, invitation tokens, or sequential internal IDs.

## Explicit non-scope

Do not implement or expand in this issue:

- Canvas URL validation or SSRF changes.
- Renderer thumbnail processing.
- Review-surface or bridge changes.
- New comment or realtime features.
- Guest sharing changes beyond avoiding regressions.
- Proxy, browser-extension, billing, or production deployment work.

## Files likely affected

- `platform/app/Models/WorkspaceInvitation.php`
- `platform/app/Policies/WorkspaceInvitationPolicy.php`
- `platform/app/Domain/Workspaces/`
- `platform/app/Http/Controllers/Workspaces/`
- `platform/app/Http/Requests/Workspaces/`
- `platform/app/Mail/`
- `platform/database/migrations/`
- `platform/resources/js/components/app-sidebar.tsx`
- `platform/resources/js/components/`
- `platform/resources/js/pages/`
- `platform/routes/web.php`
- `platform/routes/channels.php` only if required by existing workspace context
- `platform/tests/Feature/Workspaces/`
- `platform/tests/Feature/Auth/`
- `docs/openapi.yaml` if API endpoints are added

## Verification plan

From `platform/`:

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

Additional checks:

- Migration fresh and rollback checks.
- Policy and tenant-isolation negative tests.
- Mailpit invitation delivery check.
- Relevant Playwright onboarding and workspace-switching checks.
- `git diff --check`.
- Secret and generated-file scan.

## Definition of done

Phase 1 is complete only when:

- Users can create or join a workspace.
- Users can switch only between authorized workspaces.
- Owner/admin/member permissions match the role matrix.
- Workspace invitations work with hashed, expiring, revocable tokens.
- Project flows work end to end.
- Workspace A cannot read or mutate Workspace B records.
- Required loading, empty, error, permission, and success states exist.
- Backend, frontend, policy, and tenant-isolation tests pass.
- Documentation and OpenAPI are current.
- No secrets or unrelated generated files are included.

## User review required

Confirm before implementation:

- Whether members may create additional workspaces or only join invited workspaces.
- Whether invitation acceptance requires an existing account or supports registration from the invitation.
- Whether workspace switching should be session-only or persisted as a user preference.
- Whether the reviewer role is part of Phase 1 or remains canvas/project scoped.
