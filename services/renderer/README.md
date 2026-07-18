# CanvasCue Renderer Service Contract

**Status:** Phase 0 contract, implementation not started
**Last updated:** 2026-07-18

The renderer is the isolated browser automation service for CanvasCue. It will use Node.js LTS, TypeScript, and Playwright.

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

## Planned Job Contract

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

## Initial Milestones

1. Add TypeScript package scaffold.
2. Add Playwright dependency and locked package manager file.
3. Add URL safety module with tests.
4. Add thumbnail capture command for fixture sites.
5. Add Laravel render-job dispatch contract.
6. Add failed-job and retry behavior.
