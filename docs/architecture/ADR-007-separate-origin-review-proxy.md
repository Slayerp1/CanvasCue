# ADR-007: Separate-Origin Review Proxy

**Status:** Accepted (user decision, 2026-11-19)
**Date:** 2026-11-19
**Refines:** ADR-004 (layer 2, controlled rewriting proxy)

## Context

The first proxy (`/canvases/{canvas}/review/proxy`) serves the target page from the application's own origin. That forces a sandboxed iframe without `allow-same-origin` (otherwise target scripts could read the app's cookies and DOM). The result breaks real websites:

- target scripts cannot use `localStorage`/`sessionStorage`/cookies and throw;
- `window.location` is the proxy endpoint, so client-side routers (Medium, Next.js, React Router) render their own 404;
- relative navigation and asset paths resolve against the wrong origin, so a `<base>` tag and URL rewriting are required, and still miss dynamic imports.

Comparable products load each reviewed site from a dedicated proxy origin, where the page path equals the real page path.

## Decision

Serve proxied review pages from a separate origin under a configurable proxy domain (`CANVASCUE_PROXY_DOMAIN`, e.g. `proxy.localhost` locally, a separate registrable domain in production).

- **Capability hostnames.** Each review session gets a host label `{canvas-ulid}-{kind}{expiry-base36}-{hmac}`. The label is minted only by review controllers after their normal authorization (member policy, or guest token plus password unlock). The HMAC (SHA-256, app key, 96-bit truncation) covers canvas, viewer kind (`m` member / `g` guest) and expiry. Expiry uses rolling 2-hour windows, so a pass lasts at most 4 hours and the iframe URL stays stable across reloads.
- **No cookies on the proxy origin.** Authorization comes only from the hostname, which avoids third-party-cookie blocking and keeps app cookies away: they are host-only on the app origin and never sent to the proxy domain.
- **Path mirroring.** `GET {proxy-host}/{path}?{query}` fetches `{canvas origin}/{path}?{query}`, so the frame's `window.location.pathname` is the real path. Absolute links to the canvas origin are rewritten to relative paths. Cross-origin assets load directly from their own hosts.
- **Iframe policy.** Sandbox `allow-scripts allow-same-origin allow-forms allow-popups`. `allow-same-origin` is safe because the origin is not the app's. No `allow-top-navigation`.
- **Response policy.** Upstream `Set-Cookie`, CSP, `X-Frame-Options`, HSTS and CORS headers are dropped. Responses send `Content-Security-Policy: frame-ancestors {app origins}`, `Referrer-Policy: no-referrer` (keeps the capability host out of third-party Referer headers), `X-Content-Type-Options: nosniff`, and `Cache-Control: no-store` for HTML.
- **Methods.** Only GET/HEAD are proxied. Other methods return 405, because plan §13.3 says forms are proxied only after a dedicated security design.
- **Same Laravel process, separate route file.** `routes/proxy.php` is domain-bound, loaded before `web.php`, and excludes the `web` middleware group, so there is no session, CSRF or Inertia on the proxy origin.
- **Fallback.** If `CANVASCUE_PROXY_DOMAIN` is unset, the existing same-origin sandboxed proxy remains.

## Threat model

| Threat | Control |
|---|---|
| SSRF to internal, loopback, link-local, metadata or private ranges | Every upstream request goes through `TargetHttpClient`, which validates DNS and IP on the initial URL and on every redirect (≤5) and allows standard ports only. |
| DNS rebinding between validation and connect | The connection is pinned to the validated IP with `CURLOPT_RESOLVE`. |
| Resource exhaustion | Connect timeout 5 s, total timeout 10 s, response cap 15 MB (aborted mid-download), throttled routes. |
| Target script reading app session or DOM | Different origin. App cookies are host-only, `frame-ancestors` is restricted, and the bridge uses validated `postMessage` with an exact origin on both sides. |
| Pass leakage | Pass is short-lived (≤4 h), sent with `Referrer-Policy: no-referrer`, and scoped to one canvas. Guest passes stop working when guest access is disabled. |
| Open proxy abuse | A pass is bound to a single canvas origin and cannot fetch other hosts; cross-origin resources are not proxied. |
| Cookie tossing onto the app domain | Production must use a proxy domain that is not a subdomain of the app's registrable domain. |
| Phishing through proxied pages | Pages render only inside the review frame (`frame-ancestors`) and are not indexable. |
| Writes against production systems | POST, PUT, PATCH and DELETE are refused. Upstream cookies are never stored or forwarded. |

## Consequences

- JavaScript-built sites route correctly, and site storage works within a pass's lifetime.
- Login-only, intranet and VPN sites still need the extension (ADR-004 layer 3). Sites whose JavaScript calls absolute same-site API URLs cross-origin may still lose interactive features.
- A revoked member keeps a working pass until it expires (≤4 h). This is accepted for now; tighten it with a server-side denylist if needed.
- Production needs wildcard DNS and a TLS certificate for the proxy domain, and should run the proxy on egress-restricted infrastructure (plan §13.2).
