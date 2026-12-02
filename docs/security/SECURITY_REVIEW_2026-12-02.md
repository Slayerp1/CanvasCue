# Internal security review, 2026-12-02

Three parallel read-only reviews of the codebase:
1. Authorization, tenant isolation and tokens.
2. Server-side requests, files and integrations.
3. Browser, session, secrets and logging.

Every finding below was re-checked against the code before it was fixed. Each fix has a test, and where noted the test was confirmed to fail on the old code.

This is an internal review. It does **not** replace an external penetration test before launch.

**Overall:** no cross-workspace data leak was found. Every tenant route resolves records by public id and then authorizes with a policy or a scoped query.

## Fixed

| Severity | Finding | Fix (commit) |
| --- | --- | --- |
| Critical | `/_proxy/resource` served third-party SVG/XML on the app origin with no CSP, so a script in the file ran with the viewer's session. Any user could mint the signed link. Two reviewers found it independently. | CSP `sandbox` on every proxied resource; SVG/XML sent as downloads; HTML and XHTML refused; header read case-insensitively. (`3dda949`) |
| High | The legacy `/review/proxy` preview ran the target site's scripts on the app origin when opened directly in a tab. | Its CSP now carries the review iframe's sandbox flags. (`3dda949`) |
| High | The IP check missed IPv4-mapped/compatible IPv6, NAT64, 6to4, carrier-grade NAT (including Alibaba's 100.100.100.200 metadata service), benchmarking, IETF and multicast ranges. | Embedded IPv4 is converted first, then checked against explicit deny lists. (`c030645`) |
| High | The renderer's Chromium followed redirects and loaded frames and resources to any address, so internal pages could be screenshotted. | A local egress proxy is Chromium's only route out. It checks every connection, including each redirect hop, and pins DNS. (`a2c8090`) |
| High | Guest canvas passwords could be brute-forced (no rate limit). | 5 per minute per link and IP, plus 50 per hour per link. (`6f3ab79`) |
| Medium | App pages had no anti-framing or baseline headers, so clickjacking was possible. | `SecurityHeaders` middleware sets frame-ancestors/XFO, nosniff, Referrer-Policy, Permissions-Policy and HSTS. (`6f3ab79`) |
| Medium | No rate limits on registration, invitations (which send email), share links, comments, search or guest identify. | Named limiters for each. (`6f3ab79`) |
| Medium | Revoked guests got a working link back through pending reminders and the nudge button. | Revoking cancels their reminders; no link is issued to a revoked email. (`d7d960c`) |
| Medium | A canvas author kept full control after a restricted project excluded them. | Author shortcuts also require `view`. (`29ebfb0`) |
| Medium | The activity feed showed restricted projects and other people's "Only me" canvases. | Activities are filtered by the viewer's access to their canvas or project. (`29ebfb0`) |
| Medium | CSV export formula injection. | Formula-leading cells are prefixed with `'`. (`1fa9af3`) |
| Low | Guest links ignored "Only me"; a settings request could set link mode on a private canvas. | Both closed. (`29ebfb0`) |
| Low | Comment and thread authors kept edit rights after losing access. | Policies require `view`. (`29ebfb0`) |
| Low | `/_testing/*` (including a passwordless sign-in) was guarded only by `APP_ENV`, and `.env.example` ships `local`. | Second guard: loopback, `*.localhost` and `*.test` hosts only. (`29ebfb0`) |
| Low | Project member lists accepted users outside the workspace. | Lookups are scoped to the workspace. (`29ebfb0`) |
| Low | User-chosen names were rendered as Markdown links in emails. | `MailText::plain` escapes them. (`1fa9af3`) |
| Low | A password change left other sessions signed in. | Other sessions are deleted and `remember_token` rotated. (`1fa9af3`) |
| Low | The renderer logged full target URLs, including query strings. | Logs and returned errors drop query strings. (`a2c8090`) |
| Low | `SESSION_SECURE_COOKIE` was not documented. | Added to `.env.example` and the production runbook. (`1fa9af3`) |

Also found and fixed while testing the retention work: deleting a project that had canvases returned a 500 and left the canvases live. The cause was a missing argument in `Project`'s delete hook. (`32dc70d`)

## Deferred (with reasons)

| Severity | Finding | Why deferred / next step |
| --- | --- | --- |
| Medium | Website thumbnails are on the public disk (`/storage/thumbnails/{ws}/{canvas}.jpg`). They stay reachable after guest access is revoked or a canvas is made private. | The fix moves existing files to the private disk and serves them through the authorized `canvases.thumbnail` route. That needs a data migration, so it is its own change. |
| Low | Moving a canvas needs only `view` on the target project, while creating one needs `update`. | This is a product rule, not a leak (the mover can already see the project). Decide which rule should win. |
| Low | The renderer may set any `disk`, `path` and `mime_type` for thumbnail assets. | Build the asset server-side from the upload. Worth doing together with the thumbnail change. |
| Low | Proxy capability hostnames stay valid for 2–4 hours after a member is removed or a guest is revoked. | Shorten the lifetime, or recheck membership per request on the proxy origin. |
| Low | `auth.user` and `GET /api/user` serialize the user's internal numeric id (their own only). | Needs a frontend audit of `auth.user.id` uses before switching to public ids. |
| Low | The bridge `postMessage`s to its parent with target origin `'*'`. | The parent validates origin and source, and proxy origins set `frame-ancestors`. Optional hardening. |
| — | No full Content-Security-Policy for script sources on app pages. | Vite and Inertia inline scripts need a nonce setup; plan it with the production build. |

## Checked and found sound (summary)

- **Policies:** policy-based authorization on every tenant route.
- **Tokens:** hashed share, invitation and guest tokens, with expiry and revocation.
- **Guest payloads:** strip team-only content and reviewer emails.
- **API tokens:** scoped and revocable (extension, agent, personal).
- **Outbound requests:** webhooks are HTTPS-only, pinned and signed; the link scanner is pinned.
- **Separate-origin proxy:** cookies and credentials isolated; GET and HEAD only.
- **Uploads:** zip and path checks; sandboxed file serving.
- **postMessage:** the parent checks origin and source.
- **Escaping:** Blade output and the PDF export are escaped.
- **Sign-in:** login throttling, Google sign-in state and PKCE, and account deletion confirmation.
- **Logs and secrets:** no secrets tracked in git.

Re-run this review after major changes and before launch, and arrange an external penetration test.
