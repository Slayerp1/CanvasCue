# CanvasCue AI Agent Guide

## Project mission

CanvasCue is an original, self-hosted visual website feedback and approval platform inspired by the workflow of Pastel. Users create a canvas from a website URL, share it with team members or guests, browse the website, pin contextual comments, manage feedback through statuses, and approve review rounds.

Reproduce product outcomes through original implementation. Do not copy Pastel source code, private APIs, branding, assets, screenshots, or product text.

## Source of truth

Before making implementation changes, read the entire file:

`docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md`

That document defines product scope, architecture, security, data model, APIs, testing, deployment, phases, acceptance criteria, the technology stack, Pastel parity, and MarkLayer reuse rules. A later explicit user instruction or accepted ADR may override it.

Also read and maintain:

`docs/AI_HANDOFF.md`

That file is the durable continuation point for future AI agents. Update it before ending meaningful work, before long-running tasks, and whenever the active phase, local environment, verification status, or next task changes.

When instructions conflict, use this order:

1. Current user instruction.
2. Accepted ADR in `docs/architecture/`.
3. `docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md`.
4. This guide.
5. Existing implementation conventions.

## Workspace boundary

The preferred local checkout for this repository is:

`/Users/chetandhargalkar/Desktop/github/CanvasCue`

Treat the current repository root as the authorized workspace when this repo is cloned elsewhere.

Do not modify the unrelated WordPress project at `/Applications/XAMPP/xamppfiles/htdocs/cyientdlm`.

Preserve unrelated user changes. Inspect `git status` before editing. Never discard or overwrite changes merely to obtain a clean worktree.

## Current state

- The complete development plan exists under `docs/`.
- The Laravel React starter is scaffolded under `platform/`.
- The scaffold currently uses Laravel 12, React 19, TypeScript, Inertia, Vite, and Tailwind CSS 4.
- Product-domain features have not yet been implemented.
- Phase 0 is in progress, not complete.
- Docker is not currently installed on the development machine.
- The starter scaffold may use SQLite for initial bootstrapping; MySQL 8 is the intended shared development and production database.

Do not mark Phase 0 complete until its exit criteria in the development plan have been demonstrated.

## Intended repository layout

```text
CanvasCue/
├── AGENTS.md
├── docs/
│   ├── PASTEL_PLATFORM_DEVELOPMENT_PLAN.md
│   ├── AI_HANDOFF.md
│   ├── OPEN_QUESTIONS.md
│   ├── THIRD_PARTY_SOFTWARE.md
│   ├── openapi.yaml
│   └── architecture/
├── platform/                  Laravel modular monolith + React/Inertia UI
├── services/
│   ├── renderer/              Node.js/Playwright isolated worker
│   └── browser-extension/     Later authenticated-site fallback
└── fixtures/                  Deterministic target websites for tests
```

Create missing directories only when required by the active phase or issue.

## Locked architecture

- Backend: PHP 8.2+ and Laravel 12 modular monolith.
- Frontend: React 19, TypeScript strict mode, Inertia 2, Vite, Tailwind CSS 4.
- UI components: use Radix UI primitives throughout the product through CanvasCue-owned wrappers; do not introduce a second primitive library.
- Typography: the global application base font size is 14px.
- Database: MySQL 8 as system of record.
- Cache and queues: Redis 7.
- Real time: Laravel Reverb and Echo using private/presence channels.
- Storage: Laravel filesystem; S3-compatible object storage in production.
- Renderer: isolated Node.js LTS, TypeScript, and Playwright service.
- API: versioned REST JSON under `/api/v1`, documented with OpenAPI 3.1.
- Tests: Pest, Vitest/React Testing Library, and Playwright Test.

Do not introduce microservices, GraphQL, CQRS, event sourcing, or a different primary framework without an ADR and user approval.

## Product flow

```text
Register/login
  -> create or join workspace
  -> create project
  -> create website canvas from URL
  -> validate destination and queue thumbnail
  -> share canvas or invite reviewers
  -> browse target website
  -> switch to Comment mode
  -> create anchored thread
  -> reply, assign, label, and change status
  -> submit approval or request changes
  -> create another version if needed
  -> archive canvas while retaining audit history
```

The first serious-customer acceptance scenario is defined in Section 31 of the development plan.

## Core domain flow

```text
User
  -> WorkspaceMembership
  -> Workspace
  -> Project
  -> Canvas
  -> CanvasVersion
  -> ReviewPage
  -> CommentThread
  -> Comment/Reply
  -> Activity + Notification + Broadcast
```

Every tenant-owned operation must be authorized server-side. A workspace identifier in a request is never sufficient proof of access.

## Implementation phase order

Work in the phase order established by Section 23 of the development plan:

0. Foundation and repository tooling.
1. Identity, workspaces, and projects.
2. Canvas dashboard, URL safety, quotas, and renderer jobs.
3. Review surface, Browse/Comment modes, and target bridge.
4. Anchored threads, replies, statuses, labels, and assignments.
5. Real-time collaboration.
6. Guest sharing, deadlines, passwords, and approvals.
7. Activity, notifications, search, accessibility, and polish.
8. Hardened proxy and browser-extension fallback.
9. Production readiness.
10. Advanced assets, versions, integrations, exports, and drawing tools.

Do not skip a phase dependency just because a UI can be mocked. Each phase ends with running code, automated tests, documentation, and a demonstrable vertical slice.

## Required workflow for every issue

### Before coding

1. Read this guide and the full development plan.
2. Read all applicable ADRs and nested `AGENTS.md` files.
3. Inspect `git status` and the relevant existing code/tests.
4. Identify the active phase, issue scope, dependencies, and explicit non-scope.
5. Record material assumptions or unresolved decisions.
6. Determine authorization, validation, tenant isolation, failure states, and tests before implementing.

### During coding

- Keep controllers thin and place business rules in the relevant `app/Domain/*` module.
- Scope tenant records explicitly and enforce access with Laravel policies.
- Use form requests for validation and API resources for serialized responses.
- Use database transactions for multi-record business operations.
- Persist changes before broadcasting them.
- Use stable machine-readable API error codes.
- Update migrations, policies, tests, OpenAPI, and documentation together.
- Include loading, empty, success, permission, and failure states in UI work.
- Prefer simple concrete code over speculative abstractions.
- Never weaken authentication, authorization, CSRF, CSP, upload validation, or SSRF controls to make functionality work.

### Before completion

Run checks proportional to the change. For a full application change, run from `platform/`:

```bash
./vendor/bin/pint --test
php artisan test
npm run format:check
npx tsc --noEmit
npm run build
```

Also run relevant Playwright tests, migration fresh/rollback checks, policy tests, and tenant-isolation tests when applicable. If a command cannot run, report the exact blocker; do not claim it passed.

## Security invariants

- Never expose sequential internal identifiers; use ULIDs for public identifiers.
- Never store raw invitation, share, reset, or guest browser tokens; store cryptographic hashes.
- Never trust a target URL without DNS/IP validation and redirect revalidation.
- Block loopback, private, link-local, metadata-service, reserved, and unsafe destination ranges.
- Never give the renderer database credentials or unrestricted internal network access.
- Never expose one workspace's records, assets, broadcasts, or identifiers to another workspace.
- Never broadcast private comments or reviewer email addresses to guests.
- Never log passwords, comment bodies, raw tokens, credentials, or sensitive target URL parameters.
- Keep guest links revocable and optionally expiring/password-protected.

Every tenant-owned endpoint requires a negative test proving Workspace A cannot read or mutate Workspace B data.

## Website compatibility strategy

Use the compatibility layers in this order:

1. Direct iframe where target headers permit it.
2. Controlled rewriting proxy only after the SSRF threat model and fixture suite pass.
3. Browser extension for authenticated, private, intranet, or incompatible websites.

Do not claim universal compatibility. Unsupported sites must show a useful diagnostic and safe fallback.

Annotations must retain multiple anchor strategies: selector, DOM fingerprint, text context, rectangle, normalized coordinates, route, viewport, and scroll position. Never discard an unresolved annotation; mark it orphaned and keep it accessible in the sidebar.

## MarkLayer policy

MarkLayer may be studied for drawing tools, DOM inspection, measurement, text selection, live cursors, draft recovery, and extension patterns.

Its top-level `LICENSE` is Apache 2.0 while its README currently claims MIT. Treat Apache 2.0 as controlling. Do not copy MarkLayer code until the exact upstream commit and file provenance are recorded in `docs/THIRD_PARTY_SOFTWARE.md`, required notices are retained, modified files are marked, and the reuse satisfies Section 34 of the development plan.

Prefer original implementation when code reuse provides little material benefit. Never copy Pastel code or assets.

## Definition of done

A feature is not done merely because the happy path works. It is done when:

- Acceptance criteria and all required UI states pass.
- Server-side authorization and cross-tenant negative tests pass.
- Validation and stable errors exist.
- Relevant unit, feature, frontend, and end-to-end tests pass.
- Accessibility and keyboard behavior are verified.
- Logs and metrics are useful without leaking sensitive data.
- API and setup documentation are current.
- Migration and rollback effects are understood.
- No secrets or unrelated changes are included.

## Agent handoff format

Use this exact structure when handing work to another agent or the user:

```text
Outcome:
Active phase/issue:
Files changed:
Migrations added:
API changes:
Security/authorization behavior:
Tests run and results:
Manual checks:
Known limitations:
Next recommended issue:
```

## Stop and request direction when

- Work would modify files outside the CanvasCue workspace.
- A destructive migration could remove production data.
- Architecture must materially change without an accepted ADR.
- Third-party license or code provenance is unclear.
- Required infrastructure authority or secrets are unavailable.
- Legal approval is needed for proxying, privacy, customer data, billing, or recording.
- User-owned changes cannot be safely preserved.

Do not stop for ordinary implementation uncertainty when a safe, reversible, in-scope solution is available.
