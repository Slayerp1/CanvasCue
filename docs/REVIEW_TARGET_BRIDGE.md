# CanvasCue Review Target Bridge

This document defines the first fixture-only browser bridge for the Phase 3 review surface.

The bridge is intentionally limited to deterministic local fixtures for now. It does not enable arbitrary external website iframe loading, proxying, authenticated browsing, comments, or DOM annotation persistence.

## Message channel

Target frames send messages to the review shell with `window.parent.postMessage`.

Every accepted message must include:

```json
{
  "channel": "canvascue.target-bridge",
  "version": 1,
  "type": "target:ready",
  "payload": {}
}
```

The parent must reject messages when:

- `event.origin` does not match the expected fixture origin;
- `channel` is not `canvascue.target-bridge`;
- `version` is not `1`;
- `payload` is missing required fields.

## Phase 3 event types

| Type | Purpose |
| --- | --- |
| `target:ready` | Target frame loaded and can report route, title, viewport, and scroll state. |
| `target:viewport` | Target frame viewport changed. |
| `target:scroll` | Target frame scroll position changed. |

## Injected bridge protocol (proxied pages, `TargetBridgeScript.php`)

The script CanvasCue injects into proxied pages speaks the same channel and version, with these additions
(2026-12-01, see `docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md`):

| Direction | Type | Purpose |
| --- | --- | --- |
| frame → shell | `target:anchors` | `positions: [{id, x, y, resolved}]` in frame-viewport pixels. `full: true` replaces every position; `full: false` lists only pins that moved since the last message. Posted from one `requestAnimationFrame` loop over cached elements, at most once per frame and never when nothing moved. |
| frame → shell | `target:click` | Comment-mode click: point plus element anchor (selector, offset, document point, text). Only trusted (user) clicks; the page's own pointer handlers never see comment-mode input. |
| frame → shell | `target:key` | `key: 'toggle-mode'` (Alt+C) or `'escape'`, pressed while the framed page has focus. |
| frame → shell | `target:viewport` | Also sent after in-page (SPA) navigation and in reply to `mode:change`. The frame no longer posts `target:scroll` for ordinary scrolling (only after `scroll:by`). |
| shell → frame | `anchors:set` | The current page's pins (`id`, `selector`, `offset`, `document`). Answered at once with a full `target:anchors`. |
| shell → frame | `draft:set` | The comment being written (`draft: {selector, offset, document}` or `null`); tracked as pin id `__draft` so the composer follows its element. |
| shell → frame | `anchor:focus`, `mode:change`, `scroll:by`, `suggest:preview`, `suggest:clear`, `bridge:init` | Unchanged. |

The review shell keeps positions outside React state (`PinPositionStore` in `components/review/pin-layer.tsx`) and writes pin moves as `translate3d` transforms, so scrolling the reviewed page does not re-render the review page.

## Phase 3 payload

```json
{
  "href": "http://127.0.0.1:8787/bridge-target",
  "path": "/bridge-target",
  "title": "Bridge Target Fixture",
  "viewport": {
    "width": 1440,
    "height": 900
  },
  "scroll": {
    "x": 0,
    "y": 320
  }
}
```

## Security rules

- The current bridge is fixture-only and must stay limited to `127.0.0.1`/`localhost` fixture ports until fixture coverage proves route, viewport, scroll, and click behavior.
- The parent review shell must not trust bridge payloads for authorization or persistence. Server-side tenant authorization remains mandatory.
- External target bridge support requires a separate threat model for origin validation, sandbox permissions, CSP, click capture, data leakage, and failure modes.
- Bridge messages must not include raw credentials, cookies, local storage, full DOM snapshots, comment bodies, or sensitive URL parameters.

## Next implementation step

The Laravel review shell now includes a parent-side bridge listener for local fixture iframe previews only.

Current Laravel review-shell behavior:

- derives the expected origin from the server-provided local fixture iframe `src`;
- accepts only `http://127.0.0.1:8787`, `http://127.0.0.1:8788`, `http://localhost:8787`, or `http://localhost:8788` origins;
- validates `channel`, `version`, event type, route/title, viewport, and scroll payload fields;
- displays the latest bridge status in the review sidebar;
- captures a UI-only draft anchor in Comment mode for local fixture previews;
- draft anchors store normalized viewport coordinates plus latest bridge route and scroll context;
- does not persist bridge state yet.

## Next implementation step

Add an authenticated Playwright smoke test around the real Laravel review page, covering the local fixture iframe preview, refresh button, target bridge sidebar status, and draft anchor capture.
