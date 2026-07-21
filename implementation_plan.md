# Phase 2 Implementation Plan

## Canvas dashboard, safe URL creation, quotas, and renderer jobs

This plan is the implementation contract for Phase 2 of CanvasCue. It follows `docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md`, `docs/PHASE_WISE_DEVELOPMENT_PLAN.md`, and ADR-001 through ADR-006. An implementation agent must preserve Phase 1 behavior and must not mark Phase 2 complete until the exit criteria and verification checks below pass.

## Current status

- Phase 1 is complete: identity, workspaces, invitations, projects, onboarding, switching, and tenant isolation are implemented and verified.
- The active repository is `/Users/chetandhargalkar/Documents/CanvasCue`.
- The Laravel application is under `platform/`; the isolated renderer belongs under `services/renderer/`.
- Phase 2 is not complete.
- Docker is unavailable locally; use the documented native MySQL/Redis/Mailpit/queue setup when required.
- Direct iframe compatibility, the review surface, the target bridge, comments, guest sharing, and controlled proxying are later phases and must not be expanded here.

## Goal and vertical slice

Deliver this end-to-end flow for an authorized workspace user:

`Dashboard -> choose project -> enter public HTTP(S) URL -> validate and normalize -> create canvas transactionally -> enqueue thumbnail render -> show pending state -> receive successful thumbnail or safe failure state -> manage canvas lifecycle`

## Design decisions and invariants

- Canvas public identifiers must be ULIDs/UUIDs; sequential database IDs must not appear in routes, JSON, logs, or UI.
- A canvas belongs to exactly one workspace and may optionally belong to a project. Every read and mutation must be authorized through the active workspace and policies.
- MVP accepts only `http` and `https` URLs and blocks nonstandard ports by default.
- URL normalization must preserve meaningful path/query semantics while removing fragments and canonicalizing scheme/host/port consistently. The stored normalized URL is used for deduplication and rendering; do not silently alter user-visible source data without documenting it.
- URL validation is defense in depth: syntax validation, DNS resolution, IP-range blocking, redirect revalidation, timeout/response-size limits, and renderer network isolation are all required.
- Never forward platform cookies, authorization headers, credentials, or private request headers to target sites.
- Quotas prevent new canvas creation when the workspace limit is reached. They must never delete or corrupt existing canvases.
- Thumbnail generation is asynchronous and idempotent. A failed render leaves the canvas usable with a diagnostic status and retry path.
- The renderer receives no database credentials and must not access private infrastructure, loopback, link-local, metadata, or cloud control-plane networks.
- Store sanitized renderer diagnostics only; never store raw credentials, sensitive query values, response bodies, or secrets.
- Use database transactions for canvas creation plus quota reservation plus render-job creation. Persist before dispatching work.

## Work breakdown

### 1. Canvas domain model and schema

Implement or reconcile the `canvases` table/model with the master plan:

- `workspace_id`, nullable `project_id`, `type`, `title`, `source_url`, `normalized_url`, `status`, `created_by_user_id`;
- nullable `thumbnail_asset_id`;
- guest/access fields needed by the existing schema without implementing guest sharing;
- nullable `feedback_deadline_at`, `review_finished_at`, `archived_at`, `settings_json`, timestamps, and soft deletes.

Add enums/value objects for canvas type and lifecycle/render status. Define safe defaults and indexed workspace/project/status fields. Add `render_jobs` and the minimum asset metadata needed for thumbnails, including public ID, storage key, MIME type, byte size, dimensions, and ownership scope. Add `usage_counters` only to the extent needed for the Phase 2 quota contract.

Before modifying existing later-phase tables, inspect current migrations and preserve compatible fields and data. Do not create destructive migrations or silently reset existing records.

### 2. Authorization and tenant isolation

- Add `CanvasPolicy` and policies for every canvas lifecycle action.
- Scope dashboard queries by the authenticated user’s active authorized workspace.
- Enforce restricted-project visibility and project membership using existing Phase 1 rules.
- Permit only authorized owner/admin/member/project users to create or manage canvases; preserve the documented reviewer scope.
- Ensure moving a canvas validates both source and destination project/workspace access in one transaction.
- Add negative tests proving Workspace A cannot read, mutate, archive, restore, duplicate, delete, refresh, or move Workspace B canvases, render jobs, assets, or quota records.

### 3. URL normalization and SSRF-safe validation

Create a domain service, form request, and stable error codes for URL validation. The service must:

- accept only absolute HTTP(S) URLs;
- reject malformed URLs, embedded credentials, unsupported ports, unsafe schemes, empty hosts, and invalid hostnames;
- resolve every hostname and reject loopback, private, link-local, multicast, carrier-grade NAT, metadata-service, reserved, and other unsafe ranges for IPv4 and IPv6;
- handle multi-address DNS results and DNS rebinding defensively;
- follow only a bounded number of redirects, re-resolving and re-validating every destination;
- apply connect, read, total-job, response-size, and redirect limits;
- return safe machine-readable reasons such as `invalid_url`, `unsupported_scheme`, `unsafe_destination`, `unsafe_redirect`, `timeout`, and `unreachable`;
- log only redacted destination metadata and a correlation ID.

Do not implement a general-purpose application proxy in this phase. The validator may perform a bounded reachability check only through the approved isolated renderer/egress path.

Required fixtures include public success, localhost, loopback IPv4/IPv6, private ranges, link-local, metadata address, blocked port, credentials, redirect-to-private, redirect chain overflow, DNS multi-address, timeout, and oversized response cases.

### 4. Canvas creation API and UI

Add the authenticated web/API flow using thin controllers, form requests, policies, resources, and domain actions:

- `GET /workspaces/{workspace}/canvases`;
- `POST /workspaces/{workspace}/canvases`;
- `GET /canvases/{canvas}`;
- `PATCH /canvases/{canvas}`;
- lifecycle endpoints for duplicate, move, archive, restore, delete, and thumbnail refresh as specified in the OpenAPI contract.

Creation must normalize and validate the URL, check quota, create the canvas in `active`/pending-render state, reserve usage, create an idempotent render job, commit, then dispatch. Return stable errors for authorization, validation, quota exhaustion, and duplicate/idempotency conflicts.

Build the dashboard with Radix-backed CanvasCue wrappers and 14px global typography. Include:

- active and archived views;
- project grouping/filtering and search/filter controls that are safe for the current phase;
- cards showing title, URL, status, owner, creation date, thumbnail, and comment count (zero until comments exist);
- create modal/page with validation, submitting, success, quota, permission, and server-error states;
- card actions for rename, move, archive, restore, duplicate, delete, and refresh thumbnail;
- pending, ready, failed, empty, loading, and inaccessible states;
- keyboard-accessible menus, dialogs, focus handling, and destructive-action confirmation.

### 5. Quotas and usage accounting

Implement a small `QuotaService` with configuration-driven workspace limits. Define the initial limit in configuration/documentation rather than scattering a magic number through controllers. Reservation and release behavior must be explicit:

- reserve before creating a canvas, atomically with the canvas transaction;
- release only for the approved deletion policy, never for archive;
- make retries/idempotent requests safe against double counting;
- expose current usage and limit to authorized dashboard users without leaking other workspaces;
- return a stable `quota_exceeded` error and actionable UI;
- test concurrent creation attempts and rollback when job creation fails.

Do not implement billing, plans, coupons, metering for comments/assets, or destructive automatic cleanup.

### 6. Render-job contract and worker

Freeze a versioned internal contract before wiring the worker. At minimum, a job contains:

- job ID and correlation ID;
- canvas public ID and workspace public ID only as needed;
- normalized target URL;
- requested viewport preset/dimensions;
- callback or restricted result-upload information;
- attempt number, timeout, and expiry metadata.

The result must contain a success/failure outcome, sanitized diagnostic code, title, final safe URL, viewport metadata, asset metadata/storage reference, and renderer version. It must not contain database credentials, cookies, auth headers, raw page content, or unredacted URLs with secrets.

Implement the Laravel queued job, retry/backoff policy, idempotency lock, status transitions, stale-job handling, and failed-job visibility. Implement the Node.js/TypeScript/Playwright worker under `services/renderer/` with a fresh browser context per job, blocked downloads/popups/permissions, strict time/resource/concurrency limits, safe logging, and controlled storage upload. Keep local execution reproducible without Docker.

Thumbnail behavior:

- capture a bounded viewport thumbnail only;
- record page title and final URL after safe redirect validation;
- store the asset through Laravel filesystem locally and the documented S3-compatible abstraction in production;
- replace or version thumbnails safely on refresh;
- make repeated delivery harmless;
- expose a useful failed state and allow an authorized refresh.

### 7. Documentation and API contract

Update `docs/openapi.yaml` for all Phase 2 endpoints, request/response schemas, public identifiers, pagination/filter parameters, and stable errors. Document the renderer contract and local setup in `docs/LOCAL_DEVELOPMENT.md` or a Phase 2-specific companion document. Record unresolved thumbnail-retention or screenshot policy questions in `docs/OPEN_QUESTIONS.md` rather than guessing production policy.

## Explicit non-scope

Do not implement or expand:

- direct iframe/review shell, Browse/Comment modes, target bridge, page observation, or anchors;
- comments, replies, statuses, labels, assignments, realtime, notifications, activity, or search beyond dashboard-safe existing fields;
- guest links, guest invitations, passwords, deadlines, approvals, or client portals;
- arbitrary proxying, form submission through a proxy, browser extension, or authenticated-site support;
- billing, plans, production deployment, or broad infrastructure changes;
- MarkLayer or Pastel code/assets.

## Files likely affected

- `platform/app/Models/Canvas.php`, `CanvasVersion.php`, `RenderJob.php`, `Asset.php`, `UsageCounter.php`;
- `platform/app/Enums/` and `platform/app/Domain/Canvases/`;
- `platform/app/Policies/CanvasPolicy.php`;
- `platform/app/Http/Controllers/Canvases/`, `Http/Requests/Canvases/`, and `Http/Resources/`;
- `platform/app/Jobs/` and queue configuration;
- `platform/database/migrations/` and factories;
- `platform/resources/js/pages/`, `components/`, and shared UI wrappers;
- `platform/routes/web.php`, `routes/api.php`, and `docs/openapi.yaml`;
- `platform/tests/Feature/Canvases/`, `tests/Unit/`, and frontend tests;
- `services/renderer/` and its package/config/test files;
- `docs/LOCAL_DEVELOPMENT.md`, `docs/OPEN_QUESTIONS.md`, and `docs/AI_HANDOFF.md`.

Do not edit `/Applications/XAMPP/xamppfiles/htdocs/cyientdlm` or unrelated files.

## Verification plan

From `platform/`:

```bash
composer install --no-interaction --prefer-dist
npm ci
php artisan migrate:fresh --seed
php artisan test
php artisan test --compact tests/Feature/Canvases tests/Unit
./vendor/bin/pint --test
npm run format:check
npx tsc --noEmit
npm run build
```

Also run, when present:

```bash
npm run test:e2e:review-fixtures
```

Additional required checks:

- migration up/rollback/fresh checks against MySQL 8;
- policy and cross-workspace negative tests;
- SSRF/security fixture suite, including redirect and DNS-rebinding cases;
- quota concurrency and transaction rollback tests;
- queue dispatch, retry, idempotency, stale-job, and failure-state tests;
- renderer unit/integration tests with deterministic fixture websites;
- thumbnail storage and cleanup checks;
- keyboard/accessibility checks for dashboard dialogs and menus;
- `git diff --check`;
- secret/generated-file scan and `git status --short --branch`.

If a check cannot run, report the exact command and blocker. Do not claim it passed.

## Definition of done / Phase 2 exit criteria

Phase 2 is complete only when:

- an authorized user can create a safe public website canvas from the dashboard;
- unsafe/private destinations and unsafe redirects are rejected before fetch/render;
- normalized URLs and public identifiers are persisted correctly;
- canvas cards, project grouping/filtering, and active/archived states work;
- rename, move, duplicate, archive, restore, delete, and thumbnail refresh are authorized and tested;
- quota exhaustion blocks new creation without deleting existing content;
- a valid creation enqueues an idempotent renderer job and produces a thumbnail asynchronously;
- renderer failures are sanitized, visible, retryable, and do not expose internal services;
- renderer isolation, limits, and absence of database credentials are documented and tested;
- Workspace A cannot access Workspace B canvases, jobs, assets, or quota data;
- loading, empty, success, permission, validation, quota, and failure UI states are accessible;
- OpenAPI, local setup, security notes, and AI handoff are current;
- all required backend, frontend, security, migration, and renderer checks pass;
- no secrets, unrelated changes, or generated artifacts are included.

## Required final report

Outcome:
Active phase/issue:
Files changed:
Migrations added:
API changes:
Security/authorization behavior:
URL validation and SSRF tests:
Quota behavior:
Renderer/job behavior:
Tests run and results:
Manual checks:
Documentation updates:
Phase 2 status:
Known limitations:
Next recommended issue:
