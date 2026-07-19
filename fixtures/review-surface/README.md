# Review Surface Fixtures

Deterministic local target websites for Phase 3 review-surface and iframe compatibility work.

These fixtures are synthetic. Do not add customer data, real credentials, production screenshots, or private URLs.

## Start server

```bash
node fixtures/review-surface/bin/server.mjs
```

Default URL:

```text
http://127.0.0.1:8787
```

Override host/port:

```bash
HOST=127.0.0.1 PORT=8788 node fixtures/review-surface/bin/server.mjs
```

## Routes

| Route | Headers | Purpose |
|---|---|---|
| `/` | none | Index of available fixtures |
| `/static-basic` | none | Plain long page for Browse/Comment mode checks |
| `/static-frame-allowed` | none | Candidate page for direct iframe compatibility |
| `/x-frame-deny` | `X-Frame-Options: DENY` | Must be detected as blocked |
| `/x-frame-sameorigin` | `X-Frame-Options: SAMEORIGIN` | Must be detected as blocked from CanvasCue origin |
| `/csp-frame-deny` | `Content-Security-Policy: frame-ancestors 'none'` | Must be detected as blocked |
| `/csp-frame-other-origin` | `Content-Security-Policy: frame-ancestors https://example.invalid` | Must be detected as blocked |
| `/redirect-chain` | redirects twice | Must preserve redirect revalidation |
| `/auth-required` | none | Login-like fallback page without real credentials |
| `/slow-page` | delayed HTML | Loading/timeout fixture |

## Validation

```bash
node --check fixtures/review-surface/bin/server.mjs
node fixtures/review-surface/bin/server.mjs --self-test
```

The self-test starts the fixture server on loopback, requests key routes, and verifies expected headers.
