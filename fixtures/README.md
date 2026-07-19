# CanvasCue Fixtures

This directory will contain deterministic target websites used for review, bridge, anchor, proxy, renderer, and end-to-end tests.

Fixtures must not contain real customer data, credentials, private URLs, or production screenshots.

Planned fixture coverage:

- simple static pages
- SPA navigation
- responsive layouts
- iframe-blocked pages
- CSP-blocked pages
- redirect chains
- slow and oversized responses
- private-IP and metadata endpoint blocking tests
- authenticated-site fallback for the browser extension

See `REVIEW_SURFACE_FIXTURES.md` for the Phase 3 fixture contract required before direct iframe loading is enabled.

The first runnable fixture server lives in `review-surface/`.
