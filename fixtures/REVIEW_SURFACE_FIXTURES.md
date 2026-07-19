# Review Surface Fixture Plan

**Status:** Phase 3 planning contract; first local fixture server implemented in `fixtures/review-surface/`.

CanvasCue must prove review-surface behavior against deterministic local targets before embedding arbitrary user websites. These fixtures must contain synthetic content only.

## Required fixtures before direct iframe is enabled

| Fixture | Purpose | Expected review behavior |
|---|---|---|
| `static-basic` | Plain HTML with headings, links, forms, and long scroll content | Browse mode can navigate and scroll; Comment mode overlay can intercept clicks |
| `static-frame-allowed` | Static page without `X-Frame-Options` or restrictive CSP | Direct iframe compatibility can be marked candidate |
| `x-frame-deny` | Page with `X-Frame-Options: DENY` | Direct iframe compatibility must be blocked with a safe diagnostic |
| `x-frame-sameorigin` | Page with `X-Frame-Options: SAMEORIGIN` | Direct iframe compatibility must be blocked when reviewed from CanvasCue origin |
| `csp-frame-deny` | Page with `Content-Security-Policy: frame-ancestors 'none'` | Direct iframe compatibility must be blocked with a CSP diagnostic |
| `csp-frame-other-origin` | Page with `frame-ancestors` excluding CanvasCue origin | Direct iframe compatibility must be blocked |
| `spa-history` | Small SPA using `history.pushState` and nested routes | Browse mode route observation can capture URL/path changes |
| `responsive-layout` | Same content with desktop/tablet/mobile breakpoints | Viewport presets render consistent dimensions |
| `slow-page` | Delayed response | Loading and timeout states are shown without freezing UI |
| `redirect-chain` | Two safe redirects before final HTML | Existing redirect revalidation remains enforced |
| `auth-required` | Login-like page with no credentials | Unsupported/auth-required fallback is shown; no credentials are requested or stored |

## Non-goals for the first fixture pass

- Controlled rewrite proxy.
- Authenticated private-site support.
- Browser extension integration.
- Real target website compatibility claims.

## Acceptance criteria for enabling direct iframe attempt

1. Fixture server starts locally through documented commands.
2. Feature, unit, or browser tests cover allowed, X-Frame-Options blocked, and CSP blocked pages.
3. Review shell displays loading, allowed, blocked, and unsupported states.
4. Comment mode overlay can intercept clicks on fixture content without activating target links.
5. Browse mode lets pointer events reach fixture content.
6. No target body, cookies, credentials, or sensitive query parameters are stored in CanvasCue logs or database records.

## Current implementation status

- Local fixture server exists.
- Pure direct iframe compatibility detector exists.
- Safe header-probe wiring is still pending.
- Browser-level iframe load verification is still pending.
