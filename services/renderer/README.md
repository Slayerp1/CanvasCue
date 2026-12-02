# CanvasCue Renderer Service Contract

**Status:** Phase 2 contract and polling Playwright worker implemented
**Last updated:** 2026-07-21

The renderer is the isolated browser automation service for CanvasCue. It uses Node.js LTS, TypeScript, and Playwright.

## Responsibilities

- Validate basic page reachability for website canvases.
- Capture canvas thumbnails.
- Capture optional full-page reference images after MVP.
- Record safe page metadata such as title, final URL, viewport, and timing.
- Return sanitized failure diagnostics.

## Non-Responsibilities

- Do not read or write the CanvasCue database directly.
- Do not hold Laravel application credentials.
- Do not access private infrastructure networks.
- Do not handle user authentication for target websites.
- Do not proxy arbitrary form submissions.

## Security Requirements

Every render request must enforce:

- HTTP/HTTPS schemes only.
- DNS resolution and IP range validation before request.
- Redirect revalidation.
- loopback, private, link-local, multicast, carrier-grade NAT, metadata-service, and reserved range blocking.
- response size limits.
- request timeout limits.
- fresh browser context per job.
- disabled downloads, popups, notifications, camera, microphone, and geolocation.
- sanitized logs with no credentials, raw tokens, cookies, or sensitive query values.

The renderer must eventually run as a separate OS user or container with restricted network egress.

Within the process, `src/egress.ts` already enforces this for the browser: Chromium is launched with a
local egress proxy as its only route out (loopback included). Every connection (the page, each redirect
hop, frames, images, scripts, HTTPS tunnels) is refused when its host resolves to a private, loopback,
link-local, metadata, carrier-grade NAT, reserved or otherwise non-public address (IPv4-mapped and NAT64
forms included), and allowed connections go to the exact address that was checked, so DNS rebinding cannot
swap it. Logs and reported errors drop URL query strings. Network-level isolation is still recommended as a
second layer.

## Laravel Render Job Contract

Laravel stores render requests in `render_jobs`. The worker must not read this table directly in production unless a future ADR explicitly approves restricted database access. The table is the application-side contract and audit trail.

Important columns:

- `public_id`: ULID exposed as `job_id`.
- `workspace_id`: internal workspace owner.
- `canvas_id`: internal canvas owner.
- `type`: currently `thumbnail`.
- `status`: `queued`, `running`, `succeeded`, `failed`, or `cancelled`.
- `target_url`: normalized URL that already passed CanvasCue URL safety validation.
- `payload`: worker input shape.
- `result`: sanitized worker result shape.
- `error_code`: stable failure code.
- `safe_message`: user-safe diagnostic.
- `retryable`: whether retry is allowed.
- `attempts`, `available_at`, `started_at`, `finished_at`.

## Payload Shape

Input shape:

```json
{
  "job_id": "01J00000000000000000000000",
  "workspace_id": "01J00000000000000000000001",
  "canvas_id": "01J00000000000000000000002",
  "type": "thumbnail",
  "url": "https://example.com",
  "viewport": {
    "width": 1440,
    "height": 1200,
    "device_scale_factor": 1
  },
  "timeout_ms": 30000
}
```

Laravel currently writes this payload from `QueueThumbnailRender`.

Success shape:

```json
{
  "job_id": "01J00000000000000000000000",
  "status": "succeeded",
  "final_url": "https://example.com/",
  "title": "Example",
  "asset": {
    "disk": "local",
    "path": "rendered/01J/example.png",
    "mime_type": "image/png",
    "size_bytes": 123456,
    "checksum": "sha256:..."
  },
  "timing_ms": 1200
}
```

Failure shape:

```json
{
  "job_id": "01J00000000000000000000000",
  "status": "failed",
  "error_code": "TARGET_BLOCKED_PRIVATE_IP",
  "safe_message": "The target URL resolves to a blocked network range.",
  "retryable": false
}
```

## Implementation Notes

- Start with a CLI worker or queue-consumer process before introducing a network API.
- Prefer signed storage handoff or restricted storage credentials for generated assets.
- Keep output deterministic enough for tests.
- Add fixture sites before relying on public websites.
- Keep renderer logs separate from Laravel logs and redact aggressively.

## Local operation

```bash
npm ci
npx playwright install chromium
RENDERER_API_TOKEN=local-token \
LARAVEL_API_URL=http://127.0.0.1:8000/api/internal/renderer \
npm run dev
```

The Laravel internal renderer routes must use the same token and a running queue/database. The worker polls for queued jobs, creates a fresh browser context, uploads the bounded JPEG thumbnail, and acknowledges success or failure through the internal API. Do not run it against production without network egress restrictions and a separate service identity.

## Initial Milestones

1. Add TypeScript package scaffold.
2. Add Playwright dependency and locked package manager file.
3. Add URL safety module with tests.
4. Add thumbnail capture command for fixture sites.
5. Laravel render-job dispatch contract. Done in Laravel: `render_jobs`, `RenderJob`, `QueueThumbnailRender`.
6. Laravel render-job lifecycle actions. Done in Laravel: queued -> running, running -> succeeded, queued/running -> failed, invalid transition guards, and sanitized result/error storage.
7. Laravel safe thumbnail probe processor. Done in Laravel: queued jobs can be processed through `TargetHttpClient`, redirect revalidation is reused, and safe page metadata is stored without persisting target body content.
8. Laravel retry scheduling. Done in Laravel: failed retryable jobs can be re-queued with bounded attempts and deterministic backoff; ready queued jobs can be queried with `RenderJob::readyToRun()`.
9. Add worker polling/API handoff behavior.
