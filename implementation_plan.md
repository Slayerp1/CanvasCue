# Phase 4 Completion Implementation Plan

## Anchored comment threads, replies, triage, and pin rendering

This is the implementation contract for Antigravity. Follow it with
AGENTS.md, docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md, docs/AI_HANDOFF.md,
docs/REVIEW_TARGET_BRIDGE.md, and accepted ADRs.

Phase 3 is complete and verified. Preserve its review shell, Browse/Comment
toggle, iframe safety checks, bridge validation, viewport presets, and fixture
coverage. Extend the existing comment implementation; do not create a second
comment system.

## Remaining completion work

Do not restart completed comment functionality. Finish only these verified gaps:

1. Replace free-text-only labels with authorized workspace/project label data,
   or document and test the approved simpler label model. Labels must be
   tenant-scoped, validated server-side, shown in the thread panel, and covered
   by cross-tenant negative tests.
2. Recalculate pin positions when bridge scroll, viewport, or iframe resize
   events arrive. Keep pins aligned with the target content across desktop,
   tablet, and mobile presets.
3. Add deterministic anchor resolution for the current route/normalized anchor
   strategy. Mark unresolved threads as orphaned without deleting them, keep
   them in the sidebar, and show a useful diagnostic.
4. Add Phase 4 Playwright coverage for persisted creation, replies, statuses,
   priority, labels, assignees, filters, sorting, orphan pins, and pin
   repositioning. Do not count Phase 3 bridge-only tests as Phase 4 coverage.
5. Run the complete verification matrix, update docs/AI_HANDOFF.md, and leave
   no uncommitted implementation files unless explicitly requested.

Antigravity must report each item as complete, partial, or blocked with exact
file/test evidence. Do not mark Phase 4 complete if any item remains partial.

## Goal

Deliver this authenticated vertical slice:

Open canvas -> click target in Comment mode -> write comment -> persist anchored
thread -> render pin -> reopen thread -> reply -> assign/label/prioritize ->
change status -> filter/sort/deep-link

## Current baseline

Already present and must be inspected before editing:

- CommentThread, Comment, labels, assignments, statuses, policies, and migrations.
- Comment-thread creation, replies, edit/delete, status transitions, triage,
  filtering, sorting, and deep links.
- UI-only draft anchor capture in the Phase 3 review surface.
- Server-side canvas and workspace authorization.
- Direct iframe safety and fixture bridge protocol.
- Comment-related feature tests and review E2E coverage.

Treat existing behavior as a baseline. Fix gaps and add coverage rather than
rewriting working domain logic.

## Scope

### 1. Persist the draft anchor

- Submit the Phase 3 draft anchor with the initial comment body.
- Persist schemaVersion, strategy, normalized coordinates, viewport, route,
  title, scroll position, and safe selection context.
- Validate all anchor fields server-side; never trust client coordinates or IDs.
- Reject empty bodies, malformed anchors, archived canvases, unauthorized
  users, and cross-workspace references.
- Use stable machine-readable validation/authorization errors.
- Keep public IDs opaque and never expose sequential database IDs.

### 2. Thread and comment panel

- Show total comments and per-status counts.
- Open a thread from its pin, sidebar row, or deep link.
- Display initial comment, replies, author, timestamp, status, priority,
  assignee, labels, edited state, and deleted state.
- Add loading, empty, permission-denied, validation-error, and retry states.
- Keep the panel keyboard accessible with visible focus states and correct
  dialog/list semantics.
- Preserve 14px application typography and existing CanvasCue visual language.

### 3. Replies

- Add a reply composer to an existing authorized thread.
- Persist replies in chronological order.
- Enforce thread/canvas/workspace authorization server-side.
- Block replies on archived canvases or deleted/invalid threads.
- Support submit, loading, validation failure, cancel, and retry states.
- Do not expose private workspace data to unauthorized viewers.

### 4. Thread triage

Implement the existing domain contract in the UI:

- Statuses: open, in_progress, in_review, resolved.
- Priority: normal and priority/high state as supported by existing models.
- Assignee selection limited to eligible members of the current workspace/project.
- Labels limited to authorized workspace/project labels.
- Filter by status and sort by latest, oldest, and priority.
- Preserve selected thread and filters in query parameters where routes support it.
- Show optimistic updates only when rollback is implemented; otherwise refresh
  after a successful server response.

### 5. Pin rendering and anchor resolution

- Render one pin per visible thread for the selected canvas version.
- Position pins using normalized coordinates plus viewport/scroll metadata.
- Highlight the selected/deep-linked thread.
- Keep pins usable in Browse and Comment modes without stealing target
  interaction when Browse mode is active.
- Recalculate positions on viewport preset changes, iframe resize, and bridge
  scroll/viewport messages.
- Keep unresolved pins visible in the sidebar and mark them orphaned; never
  silently delete or discard an annotation.
- Do not claim selector/text resolution until it is implemented and tested.

### 6. Anchor robustness

Retain the existing normalized anchor and add the next safe strategies where
the current data model permits:

- route/path;
- viewport and scroll;
- rectangle/normalized coordinates;
- safe text context or DOM fingerprint only if captured without credentials,
  form values, cookies, local storage, or full DOM snapshots.

Resolution must be deterministic in fixture tests. If resolution fails, keep
the thread accessible and display an orphan diagnostic.

### 7. Mentions and activity

- Preserve existing mention validation and notification behavior.
- Ensure comment/thread activity is recorded only after successful persistence.
- Do not broadcast sensitive comment bodies or reviewer data to guests.
- If realtime is unavailable locally, comment persistence must still succeed.

## API and route requirements

Inspect existing routes and use them where correct. Add or adjust only what is
needed for:

- create comment thread;
- reply to thread;
- edit/delete own comment or authorized managed comment;
- update thread status;
- assign/triage thread;
- list/filter/sort/deep-link review data.

For every changed endpoint:

- use Form Requests for validation;
- authorize with policies server-side;
- return stable redirects/JSON errors consistent with existing conventions;
- update docs/openapi.yaml when the endpoint is part of the documented API;
- add a negative cross-tenant test.

## Security requirements

- Workspace A must not read, create, update, reply to, assign, or delete
  Workspace B threads/comments.
- Reviewers may only perform actions allowed by the existing policy.
- Never trust canvas, project, workspace, thread, label, or assignee identifiers
  supplied by the browser.
- Never log raw comment bodies, credentials, cookies, tokens, or sensitive
  target URL parameters.
- Keep direct iframe/bridge/SSRF behavior unchanged.
- Do not enable arbitrary proxying, authenticated browsing, or extension
  fallback as part of Phase 4.

## Tests to add or update

### Backend

- creates a thread with a valid anchor and initial comment;
- rejects malformed/oversized coordinates and missing viewport data;
- rejects unauthorized and cross-workspace thread creation;
- persists and lists replies chronologically;
- rejects replies to archived/unauthorized threads;
- enforces edit/delete ownership and manager permissions;
- validates status transitions, priority, labels, and assignees;
- rejects labels/assignees outside the authorized workspace/project;
- filters and sorts safely;
- preserves orphaned threads when anchor resolution fails;
- verifies activity/notification behavior without leaking sensitive data.

### Frontend

- draft anchor opens the composer with correct coordinates;
- successful submission renders a pin and updates the count;
- validation and server errors are visible and recoverable;
- reply composer works with loading/empty/error states;
- status, priority, label, and assignee controls update the thread;
- filters, sorting, selected pin, and deep links remain synchronized;
- keyboard and screen-reader behavior passes for panel, composer, pins, and menus.

### Playwright

Use deterministic local fixtures only:

- click in Comment mode and persist a thread;
- Browse mode does not create a thread from normal target clicks;
- pin opens the correct thread;
- reply appears after submission;
- status/filter/sort/assignee/label interactions work;
- viewport/scroll changes reposition pins;
- orphaned anchor remains visible in the sidebar;
- unauthorized canvas/thread access is rejected.

## Likely files

- platform/app/Domain/Comments/*
- platform/app/Events/*Comment*
- platform/app/Http/Controllers/Canvases/CanvasController.php
- platform/app/Http/Requests/Comments/*
- platform/app/Policies/*
- platform/app/Models/Comment.php
- platform/app/Models/CommentThread.php
- platform/resources/js/pages/canvases/review.tsx
- platform/resources/js/components/canvases/*
- platform/resources/js/components/comments/*
- platform/tests/Feature/Comments/*
- platform/tests/Feature/Canvases/*
- platform/tests/e2e/laravel-review.spec.ts
- docs/AI_HANDOFF.md
- docs/openapi.yaml when API behavior changes

## Explicit non-scope

Do not implement in Phase 4:

- Reverb/Echo realtime collaboration;
- guest links, guest invitations, passwords, deadlines, or approvals;
- arbitrary external proxying or browser-extension fallback;
- uploads, attachments, drawing tools, versions comparison, billing, or
  production deployment;
- Pastel code/assets or MarkLayer code without documented provenance.

## Verification commands

Run from platform/:

    ./vendor/bin/pint --test
    php artisan test
    npm run format:check
    npx tsc --noEmit
    npm run build
    npx playwright test tests/e2e/laravel-review.spec.ts
    npm run test:e2e:review-fixtures
    git diff --check

If a command cannot run, report the exact command and blocker. Do not claim it
passed. Update docs/AI_HANDOFF.md with files, tests, security behavior,
known limitations, and the next recommended issue before finishing.

## Phase 4 exit criteria

Phase 4 is complete only when:

- an authorized user can persist a valid anchored thread from Comment mode;
- pins render and open the correct persisted thread;
- replies persist and display chronologically;
- statuses, priority, labels, assignees, filtering, and sorting work;
- edit/delete permissions are enforced server-side;
- orphaned anchors remain accessible and are visibly diagnosed;
- cross-workspace negative tests pass for every tenant-owned operation;
- loading, empty, error, permission, keyboard, and accessibility states pass;
- backend, frontend, and Playwright checks pass;
- documentation and handoff are current;
- no Phase 5+ behavior or unrelated generated files are included.

## Required handoff to the user

Outcome:
Active phase/issue:
Files changed:
Migrations added:
API changes:
Security/authorization behavior:
Thread and anchor behavior:
Tests run and results:
Manual checks:
Known limitations:
Next recommended issue:
