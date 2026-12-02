# Review Surface Fixtures and Compatibility Matrix

**Status (2026-12-02):** the fixture server (`fixtures/review-surface/`) and the compatibility matrix
below are in place and tested in CI. Fixtures contain synthetic content only.

CanvasCue proves review-surface behaviour against these deterministic local pages before claiming it for
real websites. It never claims universal compatibility: a site that cannot be framed is reviewed through
the separate-origin proxy (ADR-007), and a private or logged-in site through the browser extension.

Start the fixture server with `node fixtures/review-surface/bin/server.mjs` (port 8787); Playwright
starts it automatically.

## Compatibility matrix

"Direct iframe" is the server-side check (`DirectIframeCompatibility`); "Real browser" is Chromium
framing the page from another origin. The two must agree. Both columns are asserted by
`tests/Unit/Canvases/FixtureCompatibilityMatrixTest.php` and
`tests/e2e/fixture-compatibility-matrix.spec.ts`, which also checks the headers the fixture really sends.

| Fixture | Frame headers | Direct iframe | Real browser | Through the proxy | Other coverage |
| --- | --- | --- | --- | --- | --- |
| `static-basic` | none | candidate | framed | framed | page used by the responsive and search e2e shells |
| `static-frame-allowed` | none | candidate | framed | framed | `ProbeDirectIframeCompatibilityTest`, `CanvasShowTest`, `RefreshLocalFixtureIframeCompatibilityTest` |
| `slow-page` | none (answers after 1.2 s) | candidate | framed (waits) | framed | matrix e2e waits up to 10 s |
| `auth-required` | none | candidate | framed (shows a sign-in page) | framed, signed out | logged-in sites use the extension (below) |
| `x-frame-deny` | `X-Frame-Options: DENY` | blocked | refused | framed: the proxy sends its own `frame-ancestors` | `review-fixtures.spec.ts`, `ProbeDirectIframeCompatibilityTest` |
| `x-frame-sameorigin` | `X-Frame-Options: SAMEORIGIN` | blocked | refused | framed | matrix tests |
| `csp-frame-deny` | `frame-ancestors 'none'` | blocked | refused | framed | `review-fixtures.spec.ts`, `ProbeDirectIframeCompatibilityTest` |
| `csp-frame-other-origin` | `frame-ancestors https://example.invalid` | blocked | refused | framed | matrix tests |
| `bridge-target`, `live-bridge-target` | none | candidate | framed | framed, with the injected bridge | `target-bridge-live.spec.ts`, `review-live-pins.spec.ts`, realtime suites |
| `/redirect-chain` → `/redirect-step-two` → `/static-frame-allowed` | n/a | redirects revalidated | n/a | same-origin redirects passed to the frame | `TargetHttpClientTest`, `SeparateOriginProxyTest` |

Proxy behaviour is covered by `tests/Feature/Canvases/SeparateOriginProxyTest.php`,
`ProxyPreviewTest.php` and `ResourceProxyControllerTest.php`: it serves pages with CanvasCue's own
`frame-ancestors`, refuses form submissions and other writes, and never fetches private, loopback,
link-local or metadata (169.254.169.254) addresses, including through redirects.

**Logged-in and private sites:** the browser extension, tested end to end against a cookie-login fixture
site by `services/browser-extension/test/e2e/authenticated-site.e2e.mjs` (21 checks, headless Chromium
with the extension loaded, against a running app). CI runs it after the build, along with the unit tests.

## Acceptance criteria for direct iframe attempts

1. Fixture server starts locally through documented commands. **Met.**
2. Tests cover allowed, `X-Frame-Options` blocked and CSP blocked pages, in the server-side check and in
   a real browser. **Met** (matrix tests).
3. Review shell displays loading, allowed, blocked and unsupported states. **Met** (`review-fixtures.spec.ts`).
4. Comment mode intercepts clicks on fixture content without activating target links. **Met**
   (`target-bridge-live.spec.ts`).
5. Browse mode lets pointer events reach fixture content. **Met** (`target-bridge-live.spec.ts`).
6. No target body, cookies, credentials or sensitive query parameters are stored in CanvasCue logs or
   records. **Covered** by the proxy and privacy tests; re-check when adding telemetry.

## Not covered yet

- `spa-history` and `responsive-layout` fixture pages do not exist; SPA route changes are covered on the
  live bridge fixture, and responsive presets by the review page e2e tests.
- Complex real sites (dynamically imported assets, client-side navigation the proxy cannot rewrite) can
  still fall outside the proxy; the extension is the fallback.

## Compatibility telemetry

Each compatibility check made for a member records a `review_compatibility_checked` product analytics
event with only `state` (`candidate`, `blocked`, `unreachable`), a fixed `reason` code
(`headers_allow_direct_iframe_candidate`, `x_frame_options_deny`, `x_frame_options_sameorigin`,
`csp_frame_ancestors`, `target_http_status`, `unsafe_url`, `probe_failed`) and `scope` (`public_url`,
`local_fixture`). Never the URL, host, headers or page content. Like all product analytics it is off unless
`CANVASCUE_PRODUCT_ANALYTICS_ENABLED=true`, respects a workspace's opt-out and expires after the retention
period. Tests: `tests/Feature/Analytics/ReviewCompatibilityTelemetryTest.php`.
