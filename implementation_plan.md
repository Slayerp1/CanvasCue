# Phase 3 Implementation Plan

## Review surface, Browse/Comment modes, and target bridge

This is the implementation contract for Antigravity. Follow it together with `AGENTS.md`, `docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md`, `docs/PHASE_WISE_DEVELOPMENT_PLAN.md`, `docs/REVIEW_TARGET_BRIDGE.md`, and the accepted ADRs. Preserve the completed Phase 1 and Phase 2 behavior.

## Current status

- Phase 1 and Phase 2 are complete and pushed to `main`.
- Canvas creation, URL safety, quotas, render jobs, dashboard data, and renderer API tests already exist.
- A partial review shell and fixture bridge already exist. Inspect and extend them; do not create parallel review implementations.
- The bridge is intentionally fixture-only for this phase. Do not enable arbitrary external bridge messaging, authenticated browsing, or production proxying.

## Goal and vertical slice

Deliver this authenticated flow:

`Open authorized canvas -> review shell loads -> select viewport -> Browse target fixture -> switch to Comment -> click target -> capture UI-only draft anchor -> navigate/scroll -> parent displays route/title/viewport/scroll state -> unsupported target shows safe fallback`

## Scope

### 1. Review shell

- Keep server-side `CanvasPolicy` authorization on every review/show route.
- Render the target area, sidebar/status area, and bottom toolbar using existing CanvasCue-owned Radix wrappers.
- Preserve 14px application typography and keyboard navigation.
- Show loading, empty, target-blocked, renderer-failed, permission-denied, and retry/refresh states.
- Do not persist comments or anchors in Phase 3; draft anchors are UI-only until Phase 4.
- Do not expose internal IDs, credentials, cookies, local storage, comment bodies, or sensitive query parameters.

### 2. Browse and Comment modes

- Browse mode allows normal target interaction and navigation.
- Comment mode intercepts eligible target clicks for draft-anchor capture without submitting or persisting a comment.
- Switching modes must be visible, keyboard accessible, and reflected in the target frame/bridge message.
- Prevent accidental navigation or form submission only where required for fixture-safe click capture; do not claim universal target compatibility.
- Clearly explain when Comment mode is unavailable for a blocked or unsupported target.

### 3. Viewport presets

Implement deterministic presets:

- Desktop: 1440×900
- Tablet: 768×1024
- Mobile: 390×844

Requirements:

- Resize the review viewport without leaking state between canvases.
- Recalculate normalized coordinates when viewport changes.
- Report viewport changes to the target bridge.
- Provide accessible labels, selected state, and keyboard operation.
- Cover responsive layout and overflow behavior in fixture tests.

### 4. Direct iframe compatibility

- Use the existing compatibility probe/state where possible.
- Load a direct iframe only when the stored/probed headers permit it.
- Revalidate target URLs through the existing safety service; do not bypass SSRF checks.
- For blocked `X-Frame-Options`/CSP or failed targets, show a diagnostic with the supported fallback state.
- Do not enable arbitrary rewriting proxy behavior or authenticated-site support in this phase.

### 5. Target bridge protocol

Use `docs/REVIEW_TARGET_BRIDGE.md` as the protocol authority.

Every accepted message must have:

```json
{
  "channel": "canvascue.target-bridge",
  "version": 1,
  "type": "target:ready|target:viewport|target:scroll",
  "payload": {}
}
```

Parent requirements:

- Derive the expected origin from the server-provided fixture iframe source.
- Accept only approved fixture origins/ports: `127.0.0.1` or `localhost`, ports `8787` and `8788`.
- Reject wrong origins, channels, versions, event types, missing fields, invalid URLs, non-finite numbers, oversized values, and messages from another frame.
- Validate payloads at runtime; TypeScript types alone are insufficient.
- Check `event.source === iframe.contentWindow` before accepting target messages.
- Never trust bridge data for authorization or persistence.
- Do not log raw message payloads.

Target responsibilities:

- Send `target:ready` after load.
- Report route/path, title, viewport, and scroll state.
- Send viewport and scroll updates with throttling/debouncing.
- Use strict parent origin when posting messages.
- Never include credentials, cookies, local storage, full DOM snapshots, form values, or sensitive query parameters.

### 6. Draft anchor capture

- In Comment mode, capture a UI-only draft anchor from fixture clicks.
- Store normalized `x`/`y`, route/path, viewport dimensions, scroll position, and a safe target descriptor.
- Do not persist it or create a comment thread in this phase.
- Render a temporary pin/highlight with a clear cancel/reset action.
- Add a Phase 4 handoff note describing the payload needed for selector/fingerprint/text anchors.

### 7. Fixtures and end-to-end coverage

Use deterministic local fixtures only. Cover:

- compatible iframe target;
- iframe blocked by `X-Frame-Options`;
- iframe blocked by CSP frame ancestors;
- bridge ready/viewport/scroll messages;
- wrong origin/source/channel/version/type/payload rejection;
- Browse navigation and scroll;
- Comment-mode click capture;
- viewport preset switching;
- unsupported/failed target diagnostic;
- tenant authorization denial for another workspace’s canvas.

## Likely files

- `platform/app/Http/Controllers/Canvases/CanvasController.php`
- `platform/app/Domain/Canvases/Actions/BuildReviewSurfaceState.php`
- `platform/app/Domain/Canvases/Services/DirectIframeCompatibility.php`
- `platform/resources/js/pages/canvases/review.tsx`
- `platform/resources/js/components/review/*`
- `platform/resources/js/lib/*bridge*` or a CanvasCue-owned bridge schema module
- `fixtures/` target fixture pages and bridge script
- `platform/tests/Feature/Canvases/*Review*`
- `platform/tests/Unit/Canvases/*Bridge*`
- `platform/tests/e2e/review-fixtures.spec.ts`
- `docs/REVIEW_TARGET_BRIDGE.md`, `docs/openapi.yaml`, and `docs/AI_HANDOFF.md`

Inspect existing routes, review pages, bridge code, fixture servers, and tests before editing. Keep controllers thin and keep message validation in a testable frontend/domain module.

## Explicit non-scope

Do not implement:

- persisted comments, replies, statuses, labels, assignments, pins, or anchor resolution;
- realtime collaboration or Reverb/Echo changes;
- guest links, guest invitations, passwords, deadlines, or approvals;
- arbitrary external iframe bridge support;
- general-purpose proxying, form submission proxying, or browser-extension fallback;
- uploads, attachments, drawing tools, versions comparison, billing, or production deployment;
- Pastel code/assets or MarkLayer code without documented provenance.

## Verification commands

From `platform/`:

```bash
php artisan test
./vendor/bin/pint --test
npm run format:check
npx tsc --noEmit
npm run build
npm run test:e2e:review-fixtures
git diff --check
```

Additional checks:

- Run focused review/bridge tests and all fixture tests.
- Run MySQL migration checks only if schema changes are introduced.
- Verify keyboard-only operation for mode toggle, viewport presets, sidebar, dialogs, and draft-anchor reset.
- Verify screen-reader names/roles/states and visible focus indicators.
- Confirm no raw bridge payloads, credentials, cookies, or sensitive URLs appear in logs or page props.
- Confirm Workspace A cannot view Workspace B review surfaces or fixture state.

If a command cannot run, report the exact command and blocker. Do not claim it passed.

## Phase 3 exit criteria

Phase 3 is complete only when:

- an authorized user can open a review surface for an active canvas;
- compatible local fixtures load through the direct iframe path;
- Browse mode permits normal fixture navigation and scrolling;
- Comment mode captures a UI-only draft anchor without persisting a comment;
- Desktop, tablet, and mobile presets work and report correct viewport metadata;
- route, title, viewport, and scroll bridge messages are validated and displayed;
- invalid bridge messages are rejected by origin, source, schema, and value checks;
- blocked iframe and failed target states show clear safe diagnostics;
- keyboard and accessibility checks pass;
- tenant-isolation negative tests pass;
- all required backend, frontend, and Playwright checks pass;
- documentation and `docs/AI_HANDOFF.md` are current;
- no Phase 4+ behavior or unrelated generated files are included.

## Required final report

Outcome:
Active phase/issue:
Files changed:
Migrations added:
API changes:
Security/authorization behavior:
Bridge protocol behavior:
Browse/Comment behavior:
Viewport behavior:
Fixture and accessibility checks:
Tests run and results:
Manual checks:
Documentation updates:
Phase 3 status:
Known limitations:
Next recommended issue:
