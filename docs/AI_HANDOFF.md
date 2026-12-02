# CanvasCue AI Handoff

**Last updated:** 2026-12-02 Asia/Kolkata
**Repository:** `/Users/chetandhargalkar/Desktop/github/CanvasCue`
**Branch:** `main` at `7eee4f5`. PRs chetan3460/CanvasCue#1–#7 are merged; no open PRs. Untracked local leftovers: `.claude/launch.json` (local preview settings), `platform/Oops.rej`, `platform/add_reminders_logic.patch`.

## Outcome

**2026-12-02: Phase 9 operations, internal security review and fixes** (chetan3460/CanvasCue#7, merged as `7eee4f5`; CI's first run failed only on CI setup: an empty Sentry DSN and no browser for the renderer egress test, both fixed). User decisions: hosting not decided yet; Sentry; nightly backups kept 30 days; deleted data purged after 30 days; alerts by email to one owner; legal texts drafted for a lawyer; internal security review (no load tests or incident plan yet).
- Operations: Sentry (off until `SENTRY_LARAVEL_DSN`, personal data stripped by `App\Support\SentryScrubber`); `canvascue:health-alert` emails `OPS_ALERT_EMAIL` when `/health` changes; `canvascue:backup` nightly 02:30 and before each deploy (deploy.yml), off-site copy, 30-day retention; `canvascue:purge-deleted` 03:00 (workspaces, projects, canvases deleted 30+ days ago; deleted comments lose text and attachments; files go in prune-storage). Docs: `docs/BACKUP_AND_RESTORE.md`, `docs/DEPLOYMENT_PRODUCTION.md` (provider-neutral, launch checklist).
- Security review (`docs/security/SECURITY_REVIEW_2026-12-02.md`): no cross-workspace leak. Fixed: critical stored XSS through `/_proxy/resource` (SVG/XML on the app origin); legacy proxy preview unsandboxed; IP filter gaps (IPv4-mapped IPv6, NAT64, 6to4, CGNAT incl. 100.100.100.200); renderer browser could reach internal addresses (now an egress proxy with DNS pinning); no rate limit on guest passwords and other endpoints; no anti-framing headers; revoked guests re-invited by reminders; authors keeping control after losing access; activity feed leaking restricted/private items; guest links ignoring "Only me"; `/_testing` guarded only by APP_ENV; CSV formula injection; Markdown links via names in emails; sessions surviving a password change; renderer logging query strings. Deferred with reasons in the review doc (public thumbnails, move-vs-create rule, renderer-set asset fields, proxy host lifetime, internal user id in `auth.user`, full script CSP).
- Bug found by the new tests: deleting a project that had canvases returned a 500 and left them live (`Project` delete hook called `DeleteCanvas` without its actor). Fixed.
- Legal: `docs/legal/{PRIVACY_POLICY,TERMS_OF_SERVICE,SUBPROCESSORS}_DRAFT.md`, marked DRAFT - NOT LEGAL ADVICE, not published.
- Checks: Pest 707; Pint, Prettier, ESLint, tsc, build; composer and npm audits 0; renderer 46; Playwright fixtures+matrix 11, bridge/workspace 6, a11y 7, realtime suites 15, laravel-review + pastel-parity 32 (3 skipped), extension e2e 21/21.

**2026-12-02: Colour contrast and compatibility telemetry** (chetan3460/CanvasCue#5, merged as `5a741fe`). CI's first run failed on the new telemetry tests only: MySQL reorders stored JSON keys, so they now compare contents (`toEqual`); run database-sensitive tests on MySQL before pushing.
- An axe colour-contrast scan of 17 pages plus the comment, share and new-canvas dialogs found failing text: `#8a847e` / `#8c8782` greys (3.2-3.7:1; 58 uses in 17 files now `#6b6661`) and 7 of 8 comment-avatar colours with white initials (palette darkened to 4.6-6.3:1). Decorative homepage mock-ups (aria-hidden pictures) are exempt and unchanged. `tests/e2e/color-contrast.spec.ts` requires zero failures; it fails on the old colours.
- Phase 8 compatibility telemetry: each direct-iframe check made for a member records `review_compatibility_checked` with only state, a fixed reason code and scope (no URL, host, headers, body or error text), under the existing product-analytics rules. `tests/Feature/Analytics/ReviewCompatibilityTelemetryTest.php` (7); documented in `fixtures/REVIEW_SURFACE_FIXTURES.md`.
- Checks: Pest 651; Pint, Prettier, ESLint, tsc, build; Playwright fixtures 11, bridge/workspace 6, accessibility 7, realtime suites incl. contrast 15, laravel-review + pastel-parity 32 (3 skipped).

**2026-12-02: Review polish, lint, CI and production-readiness groundwork** (branch `feat/review-polish-and-hardening`).
- Guests on a share link no longer see comment, reply or reaction controls while guest commenting is paused, past its deadline or the review is closed; the notice says why and Finish review stays (`GuestReviewAccess::guestCommentBlockReason`, payload `commentBlockReason`).
- Phase 7 polish from a 375/768px scan of 12 pages: project-page cards always showed 0 comments (fixed); the Integrations webhook card was cut off at tablet width (fixed, plus contrast); leftover development text on the canvas details page replaced; the search palette said "No results found." when search failed (now an error, cancels stale requests, asks for 2+ characters).
- ESLint 106 errors / 6 warnings to 0 / 0, about 430 lines of dead code removed (including an unused reminders fetch on the project page), `any` replaced by real types; CI now runs `npm run lint:check` and a `services` job (renderer build + tests, MCP, extension).
- Phase 9: `GET /health` readiness check (database, cache, storage, queue backlog/failures; details only with `CANVASCUE_HEALTH_TOKEN`); backup/restore/restore-drill scripts in `scripts/ops/` with `docs/BACKUP_AND_RESTORE.md` (drill passed locally: 43 tables, 6,276 rows, 94 files).
- Phase 8: `fixtures/REVIEW_SURFACE_FIXTURES.md` is now a compatibility matrix, asserted server side and in a real browser (`FixtureCompatibilityMatrixTest`, `fixture-compatibility-matrix.spec.ts`, in CI).
- New tests: guest comment rule payload (5 states), e2e paused-commenting guest, team-only switching, card counts, search palette, responsive layout (no sideways scroll, nothing cut off, no console errors), health (7), matrix (8 + 8). `laravel-review` and `pastel-parity` honour `CANVASCUE_APP_URL`.
- Measured, not changed: comment pins trail the page by one frame (~16.6 ms at 60 fps) during smooth scrolling, the same design as Pastel; drawing pins inside customer pages was judged not worth the risk.
- Checks: Pest 644; Pint, Prettier, ESLint, tsc, build; Playwright fixtures 11, bridge/workspace 6, accessibility 7, realtime suites 14, laravel-review + pastel-parity 32 (3 skipped).

**2026-12-02: Homepage, auth pages and comment-sidebar work committed.** The work described in the 2026-12-01 homepage entries and the 2026-11-23 single-comment sidebar entry below (plus the triage label colours, popover wrapper, compare-page preview icon and their tests) was uncommitted until now; it is on `feat/homepage-and-comment-sidebar`. Fixed while committing: the login footer text (`layouts/auth/auth-simple-layout.tsx`) failed WCAG AA contrast (3.54:1 on `#fafaf9`); it is now `#6b6661` (5.44:1). Checks on the branch: Pest 624; Pint, Prettier, tsc, ESLint on the changed files; npm audit 0; Playwright accessibility 7/7, fixtures 9/9, realtime + live-pin + view-only 9/9 (`--workers=1`), `laravel-review` + `pastel-parity` 32 passed / 3 skipped. A burst of macOS background CPU load once made the two live-delivery tests miss their 1 s budget; they passed on rerun, as did the same tests on `chore/dependency-security`. Left out on purpose: `.claude/launch.json` (local preview settings) and the stray `platform/Oops.rej` / `platform/add_reminders_logic.patch`.

**2026-12-02: Dependency security pass.** Before: npm (platform, production) 16 findings incl. 2 critical; Composer 44 advisories across 11 packages incl. a critical one in `laravel/framework`; renderer 1 high (`zod`) plus dev-only findings from `vitest` 1. After: all audits report 0.
- `platform/`: `npm audit fix` (lock file only, no `package.json` range changes, no majors). `composer update` of the affected packages with `-W` inside existing constraints: Laravel 12.64 → 12.75, Guzzle 7.15 → 7.17, Symfony 7.4.x patches, CommonMark 2.8 → 2.10, Flysystem, dompdf 3.1.6, Monolog, Carbon and their dependencies.
- `services/renderer/`: `zod` 3 → 4 (only `src/config.ts` uses it: `z.url()`, `z.treeifyError()`; checked that valid settings parse and bad ones are rejected); dev `vitest` 1 → 5 with `vite` 7 and `@types/node` 22 (CI runs Node 22); new `vitest.config.mts` limits tests to `src/` (vitest 5 no longer skips the untracked `dist/` build output) and gives them a dummy `RENDERER_API_TOKEN`, so `npm test` no longer needs a local `.env` (it failed without one on `main` too; CI does not run the renderer tests).
- Checks: Pest 624 passed; Pint, Prettier, tsc and the production build clean; Playwright bridge + review-fixtures 9/9, realtime + live-pin + view-only 9/9 (`--workers=1`); renderer tsc, build and 15/15 tests, with and without a `.env`; a fresh `composer install` + `npm ci` of the committed files passes the CI steps. Accessibility suite 6/7: the one failure is a colour-contrast violation in the login page footer (`text-[#8a847e]` in `layouts/auth/auth-simple-layout.tsx`), which comes from the user's uncommitted auth-layout edit, not from these updates.

**2026-12-02: Public-project visitors without a guest link get a view-only review.** Anyone opening a canvas in a public project without a guest link (anonymous, or signed in without membership) used to get comment, reply, reaction and Finish review controls that all posted to members-only routes and failed, and screenshot/attachment/activity links that failed too. The user chose view-only (not a public guest identity):
- Server: `CanvasController::review` sends `review.guest = {name: null, needsName: false, canComment: false, viewOnly: true}` for these visitors and strips `hasScreenshot`, `screenshotVersion` and comment `attachments` from their thread payload; `GuestAccessController` sends `viewOnly: false` for guest-link guests. All write routes were already rejecting them server-side; that is unchanged.
- UI: `components/review/view-only.tsx` (`ViewOnlyContext`) is set in `pages/canvases/review.tsx`; the Browse/Comment toggle is replaced by a "View only · Ask the canvas owner for a review link to comment" note, Alt+C and Finish review are disabled/hidden, image canvases take no pins, the sidebar hides the reply box (`review-sidebar.tsx`) and reactions are read-only (`thread-parts.tsx`).
- Tests: 3 new in `tests/Feature/Canvases/GuestReviewPrivacyTest.php` (anonymous and outsider are view-only without file links; members and guest-link guests are not; an outsider's direct POST is still 403); `tests/e2e/public-view-only.spec.ts` (realtime config; `_testing/setup-realtime-canvas` accepts `project_visibility=public`). Pest 624 passed; Playwright realtime + live-pin + bridge + view-only 15/15 (`--workers=1`); Pint, Prettier, tsc clean.
- Not covered: guest-link guests on canvases with guest commenting turned off still see the composer (`review.guest.canComment` is still unused by the page); the server rejects their posts.

**2026-12-01: Marketing homepage styled like usepastel.com.** `pages/welcome.tsx` follows Pastel's homepage section by section and copies its type scale and layout (Figtree, 46px/45px headings at weight 400, 21px body, white and #f5f5f4 sections, grey cards with 8-15px radius, 10px-radius buttons, pill eyebrows): announcement bar, nav, hero, "Review websites, files and designs" strip, platforms list, product preview, Problem + before/after, How it works (two tall cards + three small), 6 feature cards, integrations, inbox zero, "Why teams choose CanvasCue", final CTA, four-column footer. Brand, copy and drawings are CanvasCue's own (`components/marketing/mockups.tsx`, no image assets); teal replaces Pastel's blue. Pastel's customer quotes, logos and testimonial wall were replaced with factual statements, because we have no real ones. The page is light-only like Pastel's. Figtree was added to the Bunny Fonts link in `app.blade.php`. Checked at 1024px and 375px with no console errors; Prettier, ESLint, tsc and the build pass.

**2026-12-01: Homepage type and spacing taken from Pastel's stylesheet.** The user saved usepastel.com locally; its stylesheet was read for values only, re-implemented in Tailwind in `welcome.tsx` (no Pastel CSS, images, logos or customer photos copied). Figtree; h1 42/48/54px then 4.5vw capped at 60px, line-height 1.1, tracking -0.8px; h2 24/28/38/45px, line-height 1.25, tracking -0.72px, #222; card titles up to 35px; copy 18/21px at 1.5; buttons 16px/500, 11×22px padding, 10px radius; outlined Log in and #454745 Sign up in the nav; pill #f4f4f4 / #505050; cards 9px (large), 8px (features, min 540px tall), 15px (small); footer 16px/32px. Container is up to 1400px of content with 30px (phone) to 70px (desktop) margins; inner blocks are 80% wide. Measured in the browser at 1440px: computed values match. The homepage keeps the CanvasCue green (#0F766E) accent, by user choice (blue was tried and rejected).

**2026-12-01: Homepage layout pass.** `welcome.tsx` now uses one layout system: `Container` (max 1200px, 20/32/48px side padding), two content widths (full container, or `Narrow` at 1000px), `Section` spacing of 80/96/112px, and a shared `SectionHeading` with a 48/64px gap to content. Before this, sections used five widths and mixed padding. Header and footer align with every section; the header no longer wraps at tablet width (nav shows from 1024px). Each "Why" card has its own icon. Checked at 1440, 768 and 375px: edges line up, no sideways scroll, no console errors.

**2026-12-01: Local dev runs on port 8001.** Port 8000 is used by another local project (screenroot-erp), so the local, git-ignored env files were moved to 8001: `platform/.env` has `SERVER_PORT=8001`, `CANVASCUE_PROXY_PORT=8001` and frame ancestors on 8001; `services/renderer/.env` points `LARAVEL_API_URL` at `127.0.0.1:8001`; `.claude/launch.json` uses 8001. Open the app at http://localhost:8001. Vite falls back to 5174 when 5173 is taken.

**2026-11-23: Single-comment sidebar view rebuilt to match Pastel.**
- Layout: grey panel, white rounded card, Back + "N of M" with left/right chevrons; number badge overlapping the author's initials avatar; time ("4:06 PM" today, "Oct 28" otherwise); replies shown inside the card with their own ⋯ (Edit / Delete).
- ⋯ More actions on the comment: Edit, Copy link, Copy as prompt, Make team-only / Show to everyone, Delete (members archive the whole thread through the bulk endpoint; guests delete their own comment). Copy link and Copy as prompt moved here from the header and the "Comment left on" block.
- Status / Assignee: Radix dropdown buttons with dots / avatars instead of native selects. All four statuses are listed; ones the plan's transition rules don't allow yet are disabled with a tooltip (Pastel allows any jump; our plan section 7.7 does not, so the backend rule is unchanged).
- Labels: "+" opens a popover (search, toggle labels with colour dots, "Create a new label" with name + 12 swatches). New `label_colors` field on the triage endpoint, validated against `UpdateCommentThreadTriage::LABEL_COLORS`; existing labels keep their colour. `labels.*` max lowered 50 → 40 to match the column.
- Composer: card with "Seen by: Everyone | Team", emoji insert, attach; Enter sends, Shift+Enter new line; @mention list appears while typing "@…". Activity rows have avatars.
- Added `@radix-ui/react-popover` with a CanvasCue wrapper `components/ui/popover.tsx`; new pieces in `components/review/thread-detail-parts.tsx`.
- Footer responsive-preview button shows a desktop icon while the phone/tablet preview is on (review and compare pages).
- Fixed the "keyboard shortcuts … R resolves" e2e failure (it failed before this work too): after Escape the shortcuts dialog can stay in the page in `data-state="closed"` while still holding focus, and the comment panel ignored keys from inside any dialog. It now ignores keys only from *open* dialogs.
- Tests: Pest 614 passed; Playwright pastel-parity 30 passed, 3 skipped; the shortcut test passed 10 of 10 repeats (one earlier run with debug logging added failed once at the R step).

**2026-11-23: Sidebar, Archive and Integrations closer to Pastel.**
- Sidebar: "New activity (16)" with a pink bell instead of a teal pill; the placeholder "Local alpha / Phase 9+" bar is removed; the account button's chevron points up while its menu is open.
- Archive (`dashboard?canvas_filter=archived`): no type/date filters and no New canvas button; the server ignores type/date filters there; empty state "Nothing archived".
- Card meta row: 14px icons centred on the line, evenly spaced separators.
- Integrations (`settings/integrations.tsx`): two-column rows (title left, contents right). AI agents list with Connect; Claude offers Claude.ai, Claude Desktop and Claude Code. Connect dialog has CLI (Recommended) and MCP tabs, a "With personal access token" switch that adds a one-click token, an info note and Help (MCP README). Claude.ai explains it needs an internet-hosted MCP server and offers Desktop/Code. "New personal token" opens Pastel's form (Name, Access, Used for, Expires in; Create token / Cancel). Webhooks, Quick create and Browser extension are rows too. Layout checked at 1000, 820 and 390px (Quick create used to overflow).
- Not built (user chose UI only): hosted HTTP MCP endpoint, `canvascue login` CLI sign-in, export integrations (Jira, Asana, ClickUp, Monday, Trello, Zapier).

**2026-11-23: Dashboard cards like Pastel's ("Home - Cyient DLM · Sep 18 · Website · 104 · 141").**
- Comment counts were always 0: `dashboard.tsx` hardcoded `commentsCount: 0`, and project canvases sent no count. `DashboardController` now counts threads and threads per status in the same query (`cardCountQueries`) and sends `commentsCount`, `statuses` (card tooltip) and `unreadCount` (the viewer's own unread notifications for that canvas, from `data.canvas_public_id`). The card shows the unread count with a pink bell, like Pastel.
- Titles: website canvases were created with the domain as title, and the renderer's page title only replaced a title equal to the full URL. `MarkRenderJobSucceeded` now also replaces the domain; migration `2026_11_23_100000_use_page_titles_for_default_canvas_titles` backfills existing default titles from the latest successful thumbnail (down() is a no-op). Names people typed are kept.
- Tests: dashboard counts/unread (other users' notifications excluded) and the title rule. Not checked in the browser (needs the user's sign-in).
- Fixed the long-standing parallel-only failures: `RefreshPublicIframeCompatibilityTest` called `createVisibleCanvas()`, which was defined inside `CanvasShowTest.php` and missing in workers that never loaded that file. The helper now lives in `tests/Pest.php`. `php artisan test --parallel`: 612 passed, 0 failed.

**2026-11-21: Full-window comment screenshots, like Pastel.**
- The renderer now captures the whole viewport the comment was left in (`commentScreenshotFrame` defaults its clip to the viewport) instead of a 720×480 crop around the pin. Screenshots taken before this stay cropped.
- Clicking the screenshot in a thread opens `components/review/screenshot-viewer.tsx`, a Radix dialog that fills the window. Back closes it; the arrows and ←/→ step through the sidebar's comments without closing it; "Open image" still opens the raw file.
- Checked in the browser as a guest through a short link: open, step 6 → 7 of 8, Back, no console errors. The local renderer (`ts-node`) has to be restarted for new captures to use the full viewport.
- Known limitation: the captured viewport is the review frame's size, not the reviewer's whole browser window.
- The viewer is laid out like Pastel's: controls float over the dimmed review and the image fills the window with a small margin.
- Compared with Pastel (comment 12666454 on the Cyient link):
  - "Comment left on" card now matches: small thumbnail on the left with an expand icon on hover, then path, browser · OS, device · size.
  - Escape in the viewer closes only the viewer; before, the thread's own Escape handler also closed the comment. Thread keys now ignore events from inside any dialog.
  - Per-comment links (added): `/l/{code}/comment/{thread}#/page` (`CanvasShortLinkController::comment`) redirects to `/l/{code}?thread=…`; members are sent on to the review with `?thread=` kept. The thread id is only a hint: `BuildReviewSurfaceState::highlightedThreadId` already ignores threads the viewer may not see (team-only for guests). The review page keeps `?thread=` in step with the open comment (also after Inertia form posts), and the comment header has a Copy link button: the short-link form for managers and guests on a short link, the page's own `?thread=` address otherwise. Tests: 3 new in `GuestShareLinkTest`; checked in the browser as a guest (open by link, J moves and updates the URL, Back clears it, copied link correct).
  - Fix found while adding test comments: changing the "#/page" fires popstate and Inertia restored its last visit's URL (still with `?thread=`) after the comment was closed; `review.tsx` now re-applies the open comment after popstate. Checked: edit-save, Back, change page → no `?thread=`.
  - Posting a new comment no longer rebuilds the review: `commentThreadForm.post` uses `preserveState: true` (without it the site frame went back to the home page and the sidebar closed). The server flashes `created_thread_id` (shared as `flash.createdThreadId`) and the page opens that comment in the sidebar, like Pastel. Checked as a guest: frame not reloaded, same page, new comment opened.
  - The "Comment left on" card keeps its title on one line; "Copy as prompt" moved under the details.
  - Local test data: 4 "[Test]" comments by guest "Test Reviewer" on the Cyient canvas (home, Hyderabad, cable harness, technical expertise), each with a 1428×828 screenshot. The 4 earlier Pastel-replica test comments (green placeholder image) were deleted at the user's request.
  - Still different: Pastel records the reviewer's whole window size (1520×672) and captures at it; we record and capture the review frame. Pastel draws no pin in the screenshot; we do (kept).
- `php artisan canvascue:recapture-comment-screenshots {canvas public id}` (or `--all`) retakes existing screenshots; it skips threads that already have a job waiting. Used locally on the Cyient canvas: 8 retaken at the full 1428×600 viewport.
- Screenshot URLs carry `?v=` (`screenshotVersion` in the review payload, an HMAC of the asset id so the id isn't exposed) because responses are cached for up to an hour; without it a retaken screenshot showed the old crop.
- Tests: `CommentScreenshotTest` adds 2 command tests; full suite 603 passed, 4 `RefreshPublicIframeCompatibilityTest` failures only under `--parallel` (pass alone, seen before this change).

**2026-11-21: Pastel-style short links (`/l/{code}#/page/path`).**
- **Short code:** 10 base62 characters, derived like the guest token (`GenerateCanvasShareLink::shortCodeFor`, HMAC with APP_KEY). Only its SHA-256 hash is stored, in `canvas_share_links.short_code_hash` (new migration). Links made before this get a code the next time someone copies.
- **`/l/{code}`** (`CanvasShortLinkController`, `throttle:60,1`):
  - Signed-in people who can view the canvas → redirect to the team review.
  - "Anyone with the link" → the guest view, rendered at `/l/{code}`, where the guest API calls use the code as their token.
  - Otherwise → login; signed-in outsiders get 403.
  - Revoked, expired, unknown or malformed codes → 404.
- **Copy link** (`share-links/current`) now always returns the short link plus `guestAccess`, for any access mode, and the share dialog adds the current `#/page`. People who can't manage sharing get the plain review URL.
- **Guest identity cookie** path is now `/`, so `/l/` pages see the guest's name.
- **Review page:** `#/path` opens the site on that page (validated: same origin, no `//`, no backslashes or control characters), and the hash follows the page shown via `history.replaceState`. Editing the hash by hand navigates the frame.
- **Tests:** `GuestShareLinkTest` (9). Full server suite 605 passed. Pint, Prettier, tsc and the build all pass. The migration rolls back and re-applies on scratch SQLite.
- **Browser-checked:**
  - Owner: `#/…hyderabad/` opened that page; clicking Home updated the address to `#/cyientdlm/`; Copy link gave `/l/XHU1sqcq20#/cyientdlm/`; opening the short link signed in redirected to the team review on the same page.
  - Logged-out client: same link → guest view at `/l/…` on the Hyderabad page, no Share button, name prompt. The page was kept through naming, commenting and reloading.
- **Fixed during that check:**
  - Inertia drops the `#` after form submits and fires `finish`, not `navigate`, so the hash is restored on `router.on('finish')`.
  - Bridge paths can carry `canvascue_parent_origin`, so `canvascue_*` query parameters are stripped from the hash.
  - The parity test now accepts `review#/…`. Parity, review and laravel-review browser suites: 35 passed, 3 skipped.

**2026-11-21: Staging deploy prepared (not yet deployed).**
- `.github/workflows/deploy.yml` now targets staging:
  - Triggers: push to `main`, or a manual run with any `ref`.
  - Runs `ci.yml` first (CI gained `workflow_call`), fails early when `SSH_HOST`/`SSH_USER`/`SSH_KEY`/`STAGING_URL` are missing, and keeps one deploy at a time.
  - On the server: maintenance mode only around migrations, cache rebuild, queue and Reverb restart, renderer build and restart (passwordless `supervisorctl`), then an `/up` health check.
- **Runbook:** `docs/DEPLOYMENT_STAGING.md` covers server requirements, wildcard DNS/TLS for `CANVASCUE_PROXY_DOMAIN`, supervisor and cron, the staging `.env`, GitHub settings, release checks, rollback, and release notes for PR #1.
- **Blockers (need the user):**
  - The repo has **no Actions secrets**; every deploy run in August failed.
  - The staging host, domain and proxy domain aren't known yet.
  - PR #1 (50 commits) isn't merged into `main`.
- **Checks:** migrate, rollback and migrate on a scratch SQLite database passed. `route:cache`, `event:cache`, `view:cache` and `config:cache` all succeed. Renderer `tsc` passes and vitest passes (14).

**2026-11-20: Client sharing fixed (found by repeating a Pastel client review on CanvasCue).**
- **Copy link** in the Share dialog used to copy the team URL even with "Anyone with the link", which sent clients to the login page. It now calls `POST canvases/{canvas}/share-links/current` (`canvases.share-links.current`, members who can update the canvas, `throttle:30,1`). That returns `{url}` for `/guest/c/{token}`, or 422 `share_link_unavailable` when access isn't "Anyone with the link". Other modes still copy the team URL. The dialog explains who can open the link.
- **Share-link tokens** are now `HMAC-SHA256(APP_KEY, 'canvas-share-link|'.public_id)`, base64url (`GenerateCanvasShareLink::tokenFor`). Only the SHA-256 hash is stored, so the same link can be copied again. `current()` reuses the newest active link that has more than a day left, or creates one. Older random-token links still work but can't be shown again. Rotating APP_KEY invalidates links.
- **Guest names:** `GuestAccessController::show` no longer creates a "Guest reviewer" identity on every visit, so anonymous visits stop counting as reviewers. Invited guests are still recorded by email. The payload `review.guest` = `{name, needsName, canComment}`.
  - `GuestReviewAccess::needsName()`: a missing or placeholder (`PLACEHOLDER_NAME`) name now gets 403 on comment, reply, reaction and finish.
  - UI: `components/review/guest-name-gate.tsx` (context plus a Radix dialog) asks "Who's leaving feedback?" (name required, email optional) before Comment mode, reply, reaction or Finish review. The name and email are remembered in the guest's own localStorage.
- **Tests:** `GuestShareLinkTest` (7). Full server suite 603 passed. Parity, review and laravel-review browser suites: 34 passed, 3 skipped. "Only me keeps a canvas private" failed once in the full run and then passed 5 times in a row (looks like a timing race in the test).
- **Manual:** a scripted client (Edge/Windows UA, 1520×672) opened the copied link, was asked for a name, then left comments with an attachment on the home and Hyderabad pages and a reply. All comments show "Srujan".
- **Still open from that comparison:** canvas title uses the domain, not the page title. New canvases default to "Only my team" with guest commenting paused. The Browse/Comment toggle doesn't expose its on/off state (needs `role="switch"`/`aria-checked`). The recorded screen size is the review frame, not the client's window.

**2026-11-20: Faster live-site loading in review (local dev).**
- **Cause:** `php artisan serve` ignores `PHP_CLI_SERVER_WORKERS` unless it runs with `--no-reload`, so the dev server handled one request at a time. A proxied site with about 120 assets queued for a minute or more. Measured: 16 proxied images in parallel took 7.7 s on 1 worker and 2.1 s on 8 workers.
- `composer dev` now runs `php artisan serve --no-reload`, and `.env.example` sets `PHP_CLI_SERVER_WORKERS=8`. Restart `composer dev` after changing `.env`.
- The review page's "Loading …" overlay now clears 8 s after the bridge connects (2.5 s was too short: Cyient DLM showed a blank page), or on the frame's `load` event if that comes first. Before, it waited for every image and tracker.
- The "Waiting on N reviewers" toast already exists (`review.tsx`). It appears only when the canvas has invited reviewers who haven't commented or decided, and once per tab session.

**2026-11-20: Website previews fixed.**
- **Renderer** (`services/renderer`):
  - It no longer screenshots 1.5 s after the HTML arrives. It now waits for load (≤10 s), a quiet network (≤4 s) and web fonts, uses `reducedMotion: 'reduce'`, and identifies as normal desktop Chrome rather than "HeadlessChrome" (medium.com used to get HTTP 403).
  - New `capture.ts` (`looksBlank`, `desktopUserAgent`, with vitest): a screenshot that is a flat colour is retried up to 4 times. A page that stays blank fails as `BLANK_PAGE` (not retryable), so no white thumbnail is saved.
  - The browser context is now always closed, including on failures.
- **Server:**
  - `Canvas::latestThumbnailJob()` uses `ofMany` with the type filter inside the subquery, so comment-screenshot jobs can't hide it.
  - `previewFailed()` feeds a `previewFailed` flag into the dashboard, project page and project API payloads. Cards say "Preview unavailable" instead of "Preview on its way", and the dashboard stops polling for them.
- **Fixed:** the project page and the project-canvases API loaded canvases with a reduced column list (same bug as the dashboard had), so they now load full rows.
- **Local data:** fresh captures for staging.screenroot.com (it was a blank white image), medium.com (blocked before) and one salakhov-design.ru canvas that never had a preview. All succeeded.
- **Tests:** `PreviewStatusTest` (3), renderer vitest 14. Full server suite 596 passed.

**2026-11-20: Storage clean-up job.**
- `App\Domain\Storage\PruneOrphanedStorage` plus `canvascue:prune-storage {--dry-run} {--grace-hours=24}`, scheduled daily at 03:30. See `docs/STORAGE_CLEANUP.md`.
- **What it removes:**
  - asset rows (and their files and site folders) referenced by no canvas (deleted ones included), version, canvas image, thread screenshot or comment attachment;
  - stray files in CanvasCue's own folders that have no asset row;
  - unpacked site folders with no asset.
- **Never removed:**
  - anything newer than the grace period;
  - a file whose path another asset row still uses (website thumbnails share one path);
  - anything outside the known folders.
- **Deleted canvases keep their files:** a purge or retention period needs a user decision.
- **Dry run on local dev data:** 47 stray files (3.7 MB). Of these, 35 are thumbnails of canvases that no longer exist (hard-deleted e2e fixtures) and 12 are files in test workspaces. Not deleted.
- **Tests:** `StoragePruneTest` (7). Full server suite 593 passed.
- **Note:** `Number::fileSize` needs ext-intl, which isn't installed locally, so the command formats sizes itself.

**2026-11-20: Project pages create every canvas type.**
- The project page's website-only `NewCanvasModal` is replaced by the shared `NewCanvasDialog` with a new `project` prop. Its website and file uploads post to `projects.canvases.store` / `projects.canvases.upload`.
- PDF / Images and Email (.eml) are enabled in the project's New canvas menu, and the dialog's file tab is now called "Files".
- Both project routes now redirect back to the project page instead of Home; four tests were updated for that.
- New test: a project upload lands in the project, and another workspace's project returns 403.
- Full server suite 586 passed; review, parity and workspace-flow browser suites 32 passed, 4 skipped.

**2026-11-20: Video canvases are not planned** (user decision). ADR-012 records the options considered (A: MP4/WebM without processing; B: ffmpeg transcoding) and is marked rejected. The disabled "Videos" item was removed from the New canvas menu. Batch F is now complete: multi-image, email, uploaded sites and quick create.

**2026-11-20: Batch F item 3, uploaded site canvases (ADR-011, accepted, with threat model).**
- **Type `site`:** `.zip` or `.html` through the normal upload endpoint (`AssetCanvasController` routes these to `CreateSiteCanvas`).
  - `StoreSiteBundle` keeps the original upload as an asset and unpacks it with `SiteBundleImporter` into `workspaces/{id}/sites/{ulid}/`. The root, entry, files and skipped counts go on `asset.metadata.site`.
  - **Importer limits:** 500 files, 100 MB total and 25 MB per file, counted while streaming. It rejects zip slip, absolute paths, backslashes and NUL, and skips symlinks, dot-files, `__MACOSX` and non-web extensions. A single top folder is flattened. The entry is `index.html`, else the only root HTML, else the first HTML.
  - Uploading is refused unless `CANVASCUE_PROXY_DOMAIN` is set; there is never a fallback to the app origin.
- **Serving:** `ReviewProxySiteController` hands `site` canvases to `SiteFileServer` on the capability proxy origin.
  - `/` serves the entry; `dir/` serves `index.html`; `/x` falls back to `x.html`; extension-less iframe navigations fall back to the entry (SPA).
  - Content-Type comes from the extension, with nosniff. HTML gets the bridge plus `frame-ancestors …; worker-src 'none'`.
  - **`Sec-Fetch-Dest: document` gets a 403**, so pages can't be opened outside the review frame.
  - `BuildReviewSurfaceState` returns proxy reason `uploaded_site`.
- **New version** with a `.zip`/`.html` replaces the files; the proxy serves the current version.
- **Tests:** `UploadedSiteCanvasTest` (8). Full server suite 585 passed; review and parity browser suites 32 passed, 3 skipped.
  - Test gotcha: after a request to a proxy host, `route()` and relative test URLs resolve on that host, so use `config('app.url')`.
- **Browser check:** the site rendered with its CSS/JS from the proxy origin and the bridge connected. The pane can't click inside the scaled frame, so pin placement relies on the existing website e2e coverage.
- **Known limitations:**
  - Old versions show the current files.
  - No comment screenshots for sites.
  - No CLI/MCP deploy.
  - Unpacked files aren't cleaned up when canvases are deleted.

**2026-11-20: Batch F item 4, email canvases (ADR-010, accepted).**
- **Type `email`:** the `.eml` is the source asset (`message/rfc822`). `StoreCanvasSourceFile` sniffs content with `EmlParser::looksLikeEmail`, because `.eml` often sniffs as text/plain. The title comes from the subject. New versions take a new `.eml`.
- **`App\Domain\Canvases\Email`:**
  - `EmlParser`: own MIME reader covering nested multipart, base64/QP, charsets and RFC 2047 headers. It returns only subject, sender name/address, date, the HTML or text body and inline cid images. Never To/Cc/Bcc.
  - `EmailHtmlSanitizer`: DOM allow-list. It drops script/iframe/form/svg/meta/base and the like, `on*` attributes, `javascript:`/`data:` links and URL attributes. In CSS it decodes escapes first, then removes `url()`, `image-set()`, `@import`, `@font-face`, `expression` and `behavior`. Remote `<img>` get `data-blocked`; `cid:` images become `data:` URIs.
  - `EmailRenderer`: builds a fixed 760 px document, cached per checksum (`VERSION` constant).
- **Serving:** `CanvasAssetResponse` serves the rendered HTML for email canvases unless `download=1`, which returns the raw `.eml`.
  - CSP: `default-src 'none'; img-src data:; …; sandbox allow-same-origin allow-popups…`, with no scripts allowed.
  - The payload `asset.email` gives subject, fromName, fromAddress, date, blockedImages, plainText and width.
- **UI:**
  - `EmailPage` in `asset-review-surface.tsx`: a header card and an iframe with `sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"`. The height is measured on load, and a click layer appears in Comment mode. Pins use path `/`.
  - Dashboard: Email menu item enabled, an Emails filter and an envelope card.
- **Fixed:** canvas cards always said "Website"; they now show Image, PDF or Email.
- **Tests:** `EmailCanvasTest` (8), including a sanitizer battery of attack vectors. Full server suite 577 passed; review and parity browser suites 32 passed, 3 skipped.
- **Not built:** inbound email addresses (needs mail infrastructure); commenting on individual header fields.

**2026-11-20: Batch F item 5, quick create.**
- **`QuickCreateController`:**
  - `GET /on?url=…` and `GET /on/{target}` only render `canvases/quick-create`. They never create anything, so a link on another site can't make canvases.
  - The page validates the address with `WebsiteUrlSafety`, which also adds `https://` to bare hosts, repairs `https:/` and treats only `scheme://` as a scheme.
  - It lists up to 5 existing canvases for the same normalized URL in the current workspace that the user may view.
  - `POST /on` (CSRF) creates the canvas, optionally in a project of the same workspace (archived or foreign projects return a 422), and redirects to its review page.
  - Unsafe or private addresses show the reason and point to the browser extension.
- **`UnsafeWebsiteUrlException::userMessage()`** now holds the user-facing messages; `CanvasController` delegates to it.
- **The bookmarklet** (Settings → Integrations → Quick create) opens `/on?url=<current page>` in a new tab. Its `javascript:` href is set through a ref, because React blocks `javascript:` URLs in JSX.
- **Dev-server note:** PHP's built-in server returns its own 404 for `/on/` paths whose segment has both a dot and a colon (e.g. `example.com:443`). Nginx and Apache don't, and the `?url=` form (used by the bookmarklet) always works.
- **Tests:** `QuickCreateTest` (10). Full server suite 569 passed.

**2026-11-20: Batch F item 1, multi-image canvases (ADR-009, accepted).**
- **Data:**
  - `canvas_images` holds one row per image per version, with a stable `anchor_path`: `/` for a canvas's original first image, `/image/{ulid}` for later ones. Comments keep using `anchor.route.path`.
  - Migration `2026_11_20_140000_create_canvas_images_table` backfills one `/` row for every version of every existing image canvas. A test covers it.
  - `ManageCanvasImages` handles seed, add, replace, rename, reorder and delete. `CreateCanvasVersion` copies the list into each new version; a "New version" file replaces the first image. `CreateAssetCanvas` takes `more_images[]`.
- **Endpoints** (`update` on the canvas, latest version only):
  - `canvases.images.store` (files[] up to 10 per request, 50 per canvas), `.replace`, `.update` (rename), `.reorder` and `.destroy`.
  - Deleting fails with a 422 on an image with comments, or the last image. A website canvas returns 404.
  - Files are served through the existing `canvases.asset` / `guest.canvases.asset` with `?image=`, so the access rules are unchanged; an id from another canvas returns 404.
  - The payload `asset.images[]` gives id, name, path, url (a timestamp busts the cache, never an internal id), downloadUrl and width/height.
- **UI:**
  - `components/review/image-strip.tsx`: thumbnails, previous/next, "1 / 3", comment counts. Editors get Add images and a per-image menu: Rename (`window.prompt`), Replace, Move left/right, Delete.
  - Selecting a comment opens its image.
  - The sidebar shows the image name rather than `/image/…`, and "Page N" for PDF groups.
  - New canvas → PDF / Images accepts several images.
- **Tests:** `MultiImageCanvasTest` (9). Full server suite 559 passed.
  - Browser: review and parity suites 31 passed and 3 skipped, run before the new parity e2e test "multi-image canvas" was added. That test passes on its own. a11y 7/7.
- **Known limitations:**
  - Rename uses a browser prompt.
  - Replaced files stay in storage.
  - "Show comments on current page only" doesn't yet follow the current image.

**2026-11-20: Pastel parity, batch E (export and integrations).** Native Jira/Asana/Trello/Monday/ClickUp export was skipped by user decision; webhooks plus Zapier/Make cover it. The parity e2e `GAP` fixme for it stays as a reminder of the difference.
- **Export picker:** the review Export menu opens "Export feedback…" (`components/review/export-dialog.tsx`): all comments, by status, or the selected comments, as CSV or PDF.
  - The server parses `status=a,b` and `threads=id,id` (at most 200) in `ExportThreadFilter`. Unknown statuses give a 422, and thread ids are matched inside the exported canvas only.
  - The file name says what's inside, e.g. `title-resolved.csv` or `title-selected.pdf`.
- **Send to webhook:** the comment bulk panel has "Export…" and "Send to webhook".
  - `canvases.webhook-targets.index` lists the workspace's active webhooks by host only, since the full URL can hold a secret.
  - `canvases.review.comment-threads.send-to-webhook` queues a `comments.exported` delivery (`SendWebhook` with the `manual` argument, payload from `WebhookPayload::forThreads`). It is signed, retried and logged.
  - Team-only comments and replies are left out unless the webhook includes them.
  - Any member who can view the canvas may send, throttled to 10 per minute. Another workspace's webhook or an inactive one returns 404 `webhook_not_found`. Nothing sendable returns 422 `nothing_to_send`.
- **Tokens:** choose a use (API, MCP server or CLI; stored as a `use:*` ability) and an expiry (7/30/60/90/180/365 days, default 90). Tokens made before this show as API.
- **Tests:** `ExportAndIntegrationsBatchETest` (4). `AgentApiTest` now expects the `use:api` ability. Full server suite 550 passed.
  - Browser: the parity footer test now drives the export dialog. Review and parity suites 30 passed and 3 skipped in the full run. The share-dialog test failed once in that run and passed on rerun, so it is flaky; nothing in this batch touches it.
- **Docs:** `docs/WEBHOOKS.md` documents `comments.exported`.

**2026-11-20: Pastel parity, batch D (dashboard and workspace).**
- **Bulk canvas actions:** `workspaces.canvases.bulk` (POST JSON `{action: move|archive|restore|delete, canvas_ids[], project_id?}`, at most 100 ids).
  - Logic in `BulkUpdateCanvases`. Each canvas is authorized with the same ability as the single action, and refused ones are counted in `skipped`/`notAllowed`.
  - Ids from other workspaces are never loaded. Moving into another workspace's project returns 404 `project_not_found`; into an archived project, 422 `project_archived`.
  - UI: a checkbox on each dashboard card, `canvas-bulk-bar.tsx`, and bulk mode in `MoveCanvasDialog`. Delete needs confirmation.
- **Archive view** now also lists archived canvases inside projects ("Archived in projects"), so they can be unarchived.
- **Dashboard filters:** `canvas_type` (website/image/pdf) and `created` (7d/30d/90d) query parameters, applied on the server.
  - **Fixed:** the dashboard used to load canvases with a reduced column list. `type` was always missing, and the permission flags were worked out without `is_private`/`created_by_user_id`. It now loads full rows.
- **⌘K** matches canvases by the creator's name and shows "by Name".
- **Archived canvases:** a new `CommentThreadPolicy::changeStatus` lets status changes through (single and bulk) on archived canvases. Replies and other edits stay blocked.
- **Client emails:**
  - Per-canvas switch `settings.client_emails_enabled` (default on), edited in Canvas settings → Notifications and recorded as `canvas.client_emails_changed` activity.
  - Reminders and nudges to people outside the workspace carry a signed unsubscribe link (`canvases.unsubscribe`, plus the `List-Unsubscribe` / `List-Unsubscribe-Post` headers). The link holds a hash of the address, never the address.
  - GET only shows a confirmation, because mail scanners follow links. POST records the opt-out; this route is exempt from CSRF so RFC 8058 one-click works.
  - The reminder job cancels with `client_emails_disabled` or `recipient_unsubscribed`, and nudge skips those people.
  - Migration: `2026_11_20_130000_create_canvas_email_opt_outs_table`, which stores only a SHA-256 of the address.
- **Tests:** `DashboardBatchDTest` (10). Full server suite 546 passed; the review and parity browser suites 31 passed, 3 skipped.
- **Known limitations:**
  - Bulk selection exists on the dashboard only, not the project page.
  - A client who unsubscribed can't opt back in themselves.

**2026-11-20: Pastel parity, batch C (Next steps, reminders, link scans).**
- **Working reminder links for outside reviewers.** Reminder emails used to point to the member-only review page, which guests can't open.
  - `GuestReminderLink` rotates a dedicated `canvas_invitations.reminder_token_hash`, creating an invitation for a new address if needed. The original invitation link keeps working.
  - Invitation links now also open link-shared canvases.
  - With guest access off, a reminder to an outside person is cancelled (`guest_access_disabled`).
  - Migration: `2026_11_20_120000_add_reminder_token_hash_to_canvas_invitations`.
- **Nudge:** `canvases.review.nudge` emails every reviewer who hasn't responded. At most once an hour per canvas (429 `nudge_cooldown`), and each send is logged in the reminder queue.
- **Reminder queue:** shows Sent, Pending or Cancelled. Changing or removing the deadline cancels pending reminders.
- **Next steps:**
  - An approval count (`approvals.approved`/`total`).
  - Suggestions carry an `action` (share, links or nudge). The UI opens Share through a `canvascue:open-share` window event, or opens the broken-link dialog.
- **Automatic link scans** (`QueueAutomaticLinkScan`):
  - Run on website canvas creation and on the first comment on a page, throttled to once per 30 minutes.
  - Config `canvascue.link_scanner.auto`; off in `phpunit.xml`.
  - The owner gets `LinkIssuesFoundMail` for newly broken links only, and handled issues carry over between scans.
- **Removed:** a hardcoded personal name used as a fallback in the reminder queue.
- **Tests:** `NextStepsActionsTest` (7). `SendCanvasReminderJobTest` now needs guest access for outside recipients. The parity suite now has 29 passing.

**2026-11-20: Pastel parity, batch B (versions and approvals).**
- **Older versions are replies-only.** `CreateCommentThread` rejects new threads on any version except the latest, with a `canvas_version_id` validation error. This covers the member, guest and extension routes.
  - The review payload has `currentVersion.isLatest`.
  - The UI shows a notice and disables Comment mode.
- **Manage versions dialog:**
  - Rename: `canvases.versions.update`.
  - Delete older versions: `canvases.versions.destroy`. The version's threads and decisions are deleted with it, the activity records the count, and the latest version can never be deleted.
  - `versions[].threadCount` is in the payload.
- **Per-round approvals:** `CreateCanvasVersion` reopens a finished canvas, and `BuildNextSteps` reads only the current version's decisions.
- **Tests:** `VersionRoundsTest` (5). The parity suite now has 28 passing.
- **Known limitation:** files from a deleted version (screenshots, attachments, the source file) stay in storage. No cleanup job yet.

**2026-11-20: Pastel parity, batch A** (`docs/PASTEL_FUNCTIONAL_SPEC.md` §9).
- **Review shortcuts:**
  - Alt+C switches mode; J/K step through the listed comments (opening the sidebar if it is closed); R resolves or reopens; Esc closes the thread.
  - "?" opens a help dialog (`components/review/keyboard-shortcuts.tsx`).
  - Shortcuts are ignored while typing or when a modifier key is held. This also fixes ⌘K stepping to the previous comment.
- **Assignee filter:** the sidebar can filter by assignee and Unassigned.
- **Preview follows the comment:**
  - New anchors store `viewport.mode` (desktop/tablet/mobile). It is validated and the server drops unknown values.
  - Selecting a thread restores that mode at the exact width. Older comments switch only when they are under 768px.
- **Edge pins:** pins scrolled out of view stay on the frame edge with an arrow (`data-edge`).
- **Single-thread visibility:**
  - Route `review.comment-threads.visibility.update` (members with `update` on the thread).
  - The thread detail has "Make team-only / Show to everyone".
  - Team-only pins get a yellow ring.
- **Tests:** `ReviewParityBatchATest` (3). The parity suite now has 27 passing.

**2026-11-20: Live-site test (www.cyient.com, which blocks iframes, so it runs through the separate-origin proxy).**
- **Fixed:**
  - **Fetched HTML fragments got the comment bridge.** The proxy injected the bridge into fetched fragments (e.g. `nav.plain.html`), which replaced the site's logo and header. Now only documents get it (`Sec-Fetch-Dest` document/iframe; otherwise, markup with document structure).
  - **Videos returned 502 through the proxy.** Video and audio now redirect to the canvas's own origin; CanvasCue never fetches them.
  - **The bridge went offline on live sites.** The site's own `postMessage` traffic (analytics, cookie banners) marked the bridge "invalid", so comments lost their element anchor and screenshot. Messages that aren't on the bridge channel are now ignored, and a rejected message no longer disconnects a connected bridge.
  - **Element selectors were ambiguous.** First-of-type steps had no index. Now every step with same-tag siblings gets `:nth-of-type`, and ids are escaped and used only when unique. Verified unique for all 1,611 elements on the live page.
  - **Bare domains were rejected.** "www.cyient.com" was silently blocked by `type=url`; the field now adds `https://` and shows errors.
  - **The dashboard polled forever.** It requested `/dashboard` every 2 s while any canvas lacked a thumbnail. Now only canvases created in the last 10 minutes, every 4 s, at most 45 times.
  - **Review footer.** Items overlapped between 640 and 1280px (now two rows below `xl`). The label now reads "1 comment".
  - **Review frame.** Added a loading state.
  - **Device ruler** no longer overflows the stage horizontally.
- **Verified live:**
  - Canvas creation and thumbnail.
  - Proxy rendering, including header, fonts and the cookie banner.
  - A comment with an element anchor and a successful live screenshot.
  - Broken-link scan: 45 links, 0 broken, which an independent curl check confirmed.
  - iPhone X responsive preview.
- **Not reachable:** cyientdlm.com timed out from this machine (curl and browser).

**2026-11-19: Google sign-in** (`docs/GOOGLE_SIGN_IN.md`).
- **Flow:** own OAuth 2.0 + PKCE in `Domain/Auth/GoogleOAuth` and `Auth/GoogleAuthController` (routes `auth.google`, `auth.google.callback`). No new package.
- **Accounts:**
  - Migration `2026_11_20_110000_add_google_sub_to_users_table` (nullable unique, hidden from serialization).
  - Accounts are linked by verified email. Linking an unverified account resets its password and ends its sessions.
  - Each user's "Sign in with Google" profile toggle is now real.
  - Optional allowed domains and closed registration.
- **Refactor:** the invitation-after-signup logic moved to `AcceptPendingWorkspaceInvitation`.
- **Tests:** `GoogleSignInTest` (12) passes.
- **Not done:** not tried against real Google; needs the user's OAuth credentials.
- **Parity suite:** 24 passed, 3 pending.

**2026-11-19: Webhooks and the broken-link scanner** (reference: `docs/WEBHOOKS.md`).
- **Webhooks** (Settings → Integrations; owners/admins only):
  - HTTPS-only, SSRF-checked endpoints with an encrypted signing secret shown once.
  - `X-CanvasCue-Signature: t=..,v1=HMAC-SHA256(t.body)`.
  - Six events, fired from `RecordActivity` after commit; team-only comments are opt-in.
  - Retries after 10/60/300 s; the webhook pauses itself after 20 consecutive failures.
  - Log of the last 50 deliveries (no payloads stored); "Send test".
  - Files: `Webhook`, `WebhookDelivery`, `Domain/Webhooks/*`, `Jobs/SendWebhook`, `Settings/WebhookController`, `components/settings/webhooks-section.tsx`.
- **Broken-link scanner** (review sidebar footer; members only):
  - `Jobs/ScanCanvasLinks` scans the canvas page and the pages that have comments (up to 10 pages and 150 links) through `TargetHttpClient::linkStatus`.
    - HEAD, falling back to GET; streamed, so no body is downloaded.
    - Private links are skipped.
  - Reports 404/410/5xx/unreachable links.
  - `LinkScanController`: show, store (409 while a scan runs; limiter `link-scan` 20/h), fix (creates a "Broken link" comment pinned to the link's selector, with the suggested URL) and dismiss.
  - UI: `components/review/link-scan.tsx`.
- **Parity suite:** 23 passed, 4 pending (native PM-tool exports, Google sign-in, plan limits, billing).

**2026-11-19: Pastel parity pass.**
- **Parity suite:** `platform/tests/e2e/pastel-parity.spec.ts` with report `docs/PASTEL_PARITY_TEST.md`: 21 passing, 5 pending (broken-link scanner, export integrations, Google sign-in, plus plan limits and billing, which don't apply to self-hosting).
- **Added in this pass:**
  - **Refresh preview** in canvas settings (`canvases.thumbnail.refresh`): re-captures websites; for PDFs, clears the thumbnail so it is rebuilt; never fetches extension-only canvases.
  - **Version naming:** a `NewVersionDialog` with an optional name (`canvas_versions.name`) and the replacement file for image/PDF canvases; names show in the versions menu.
  - **Reviewer nudge:** a "Waiting on N reviewers" toast for managers, once per session, whose View opens the Next steps tab (`ReviewSidebar.tabRequest`).
  - **Real "Only me":** `canvases.is_private` set from the share menu.
    - Visible only to the canvas author and workspace owners/admins (`Canvas::privateVisibleTo`, `scopeVisibleTo`).
    - Enforced in every `CanvasPolicy` ability, every listing (dashboard, project page, project API, search, counts) and the public-project shortcuts; guest access is forced off.
    - Canvas authors may now manage their own canvases (needed to make them private).
- **Fixed while doing this:** the review page's share dialog never received the canvas's access settings (it always showed "Anyone with the link").

**2026-11-19: comment cursor and responsive preview (Pastel parity).**
- **Comment cursor:** comment mode uses CanvasCue's own cursor, a teal speech bubble with a plus whose tail tip is the hotspot (`resources/js/lib/comment-cursor.ts`). It applies inside the reviewed page (bridge `setCommentCursor`, injected only in comment mode), on image/PDF canvases, in the fallback overlay, and in the browser extension. Pastel's cursor could not be read (its proxy blocks direct access) and is not copied.
- **Responsive preview:** the footer device button toggles phone/tablet mode, returning to the last responsive size used. A grey stage holds the frame. The `ResponsiveToolbar` offers Phone/Tablet toggles, an exact width input (240–1600 px) and device presets (`DEVICE_PRESETS`). A `ResizeHandle` on the frame edge resizes by drag (pointer capture) or by arrow keys (10 px, Shift 50 px). The page inside gets exactly the chosen width (the frame adds its 12 px border).
- **Tests:** browser probe 11/11 (exact widths 393/768/500/600/590, the page's `innerWidth` matches, cursor applied in comment mode and removed in browse mode). Accessibility 7/7, realtime 5/5, review 2/2, 485 server tests.

**2026-11-19: per-thread activity history.** `GET review/comment-threads/{thread}/activity` (`BuildThreadActivity`, members only, oldest first, max 100) turns thread and comment activities into sentences: created, replied, edited, deleted a reply, status moves, assignee changes, visibility. The thread view shows a collapsible Activity section (`ThreadActivity`) that reloads when the thread changes. Tests: `ThreadActivityTest` (2). Browser probe 4/4.

**2026-11-19: AI agent access (ADR-008).**
- **Personal access tokens:** Settings → Integrations (`IntegrationsController`, page `settings/integrations`, user menu "Integrations"). Sanctum tokens named `personal-access:<label>`, scopes `comments:read` (+ `comments:write`), hashed, 90 days, revocable, opaque ids.
- **Agent API** `/api/v1` (`AgentController`, `EnsurePersonalToken:<scope>`, limiters `agent-read` 300/min and `agent-write` 60/min). Personal tokens only; extension tokens and sessions get 403, and vice versa.
  - Reads: `GET /canvases`, `/canvases/{id}/comments?status=&page=`, `/comments/{id}`, `/comments/{id}/screenshot`, `/attachments/{id}`.
  - Writes: `POST /comments/{id}/replies`, `PATCH /comments/{id}/status` (normal transitions).
  - Payload: `App\Domain\Agents\AgentThreadPayload` (page URL, element, viewport, client, conversation, suggestion, screenshot/attachment URLs).
- **MCP server and CLI:** `services/mcp/canvascue-mcp.mjs`, Node built-ins only.
  - Tools: `list_canvases`, `list_comments`, `get_comment` (screenshot as image content), `reply_to_comment`, `set_comment_status`.
  - Comment text is quoted and labelled as data. The token is only sent to `CANVASCUE_URL`.
- **"Copy as prompt"** button in the thread's "Comment left on" card (members).

**2026-11-19: bulk comment actions.**
- **UI:** a "Select comments" button in the sidebar turns cards into checkboxes (`BulkSelectionContext`). `BulkActionsPanel` offers select all/clear, change status, assign, visibility (Everyone/Team only), and Delete with a confirmation.
- **Endpoint:** `POST canvases/{canvas}/review/comment-threads/bulk` (`BulkUpdateCommentThreads`, max 200 ids). Each thread is authorized with the `update` policy, and only threads of that canvas are touched. It returns `{updated, skipped, notAllowed, invalidTransition}`.
- **Status changes** reuse `UpdateCommentThreadStatus`; moves that aren't allowed directly are skipped and reported, not forced.
- **New actions:**
  - `UpdateCommentThreadVisibility`: the first comment follows; replies keep their own visibility, so a team reply never becomes public.
  - `ArchiveCommentThread`: "Delete" sets `archived_at`.
- **Archived threads:** a new `CommentThread` global scope `SCOPE_ACTIVE` hides them from every query and route binding. Comment numbering ignores the scope, so deleting never renumbers the rest.

**2026-11-19: half-built features fixed** (see `docs/PASTEL_GAP_ANALYSIS.md` §4):
- **Text suggestions:** bridge `editableText`, `suggest:preview` and `suggest:clear`; comment `metadata.suggestion`; `TextSuggestion` in thread parts.
- **Sub-projects:** migration `2026_11_19_170000_add_parent_project_to_projects`; `Project::parent/children/depth`, `MAX_DEPTH = 3`; `StoreProjectRequest` parent validation; sidebar tree and project-page breadcrumbs/children.
- **Previously viewed:** migration `2026_11_19_160000_create_canvas_views_table`; `RecordCanvasView`; `canvases.viewers`.
- **Asset downloads:** `Workspace::guestAssetDownloadsEnabled()`, guest `?download=1` returns 403 when off, `downloadUrl` in the asset payload, settings limited to owners/admins.
- **Google toggle:** hidden.
- **Dashboard fixes:** a 500 for restricted projects with members (`members.user` eager load), and restricted projects now filtered by the view policy.

**2026-11-19: brand colour is now teal.** This matches the teal-and-lime logo. Buttons, links, focus rings, the review frame, the CSS `--primary`/`--ring`/`--sidebar-primary` variables, `.btn-primary` and the extension popup and overlay all use `#0F766E` (white text 5.5:1, WCAG AA), with hover `#115E59`, tint `#ECFDF8` and input border `#9FCFC8`. Tailwind `blue-*` classes became `teal-*`; small blue text became `teal-700`. **The Active comment status stays blue (`#2563ff`)** so pins and chips remain distinct from Resolved green. That covers `STATUS_META`, the card legend dot, extension pins and renderer screenshot pins. The avatar palette is unchanged. Also fixed: the dashboard card placeholder text (`text-slate-400`, 11px) failed axe colour-contrast and is now `text-slate-500`.

**2026-11-19: new logo (user-chosen option A, "layered canvases").** This is an original mark in a flat, overlapping-shapes style: two rounded squares, lime (#B8E62E) behind teal (#0EA5A0), green (#16C784) where they overlap, and a white pin dot. The colours were chosen by the user (teal & lime). It is used in `public/canvascue-logo.svg` (wordmark), `public/favicon.svg`/`.png`, `AppLogoIcon` (sign-in pages, review footer, home), and the extension icons. It replaces the earlier frame-and-pin mark.

**2026-11-19: third-party screenshot fallback removed.** Dashboard canvas cards and the project-settings canvas list used to load `api.microlink.io?url=<canvas URL>` whenever a canvas had no thumbnail, which sent every canvas address to a third party. Both now use only CanvasCue's own thumbnails, and otherwise show a local placeholder (domain + "Preview on its way"). A browser check of the dashboard found no screenshot-service requests; the only outside requests are font files from cdn.jsdelivr.net.

**2026-11-19: remaining items completed.**
- **Branding.** No Pastel branding remains. `public/canvascue-logo.svg` and the favicon (`favicon.svg`/`.png`) are an original CanvasCue mark built from `AppLogoIcon`, and the share-modal text reads "Team CanvasCue".
- **PDF thumbnails.** The upload dialog renders page 1 with PDF.js and sends it as `thumbnail`, waiting at most 5 s. When a manager opens a PDF with no thumbnail, the review page backfills one via `POST canvases/{canvas}/thumbnail` (update policy, sniffed JPEG/PNG ≤ 2 MB, private; `StoreCanvasThumbnail`). Private thumbnails are served by `GET canvases/{canvas}/thumbnail`, and `Canvas::thumbnailUrl()` now points there.
- **PDF page cap removed.** All pages are laid out at page 1's size at once, sizes are corrected in batches, and pages draw lazily.
- **Versions with replacement files.** `canvas_versions.source_asset_id` was added and backfilled. **New version (upload image/PDF)** sends `file` to `canvases.versions.store`. The file must match the canvas kind, via `StoreCanvasSourceFile`, now shared with `CreateAssetCanvas`. The canvas's current file and thumbnail move to the new version; an old PDF thumbnail is removed and regenerated. The asset URL takes `?version=N`. Compare versions shows each version's file with its pins.
- **Extension canvas creation.** `POST /api/v1/extension/canvases` (`CreateExtensionCanvas`) stores only the site root. Safe sites become normal website canvases. Any other http(s) site (intranet/private) becomes an **extension-only** canvas (`settings.extension_only`), as the user approved. `Canvas::serverMayFetch()` is false for these and guards the proxy origin, the legacy proxy preview, iframe checks, the review-page probe and comment screenshots. The review page shows a "Review this site with the browser extension" panel; the dashboard card shows a placeholder and never sends the URL to microlink.io. Canvas settings don't require a URL for them.
- **Extension overlay.** It now shows the conversation, replies (`POST /threads/{id}/replies`), changes status with the review page's allowed transitions (`PATCH /threads/{id}/status`), and refreshes every 15 s while visible. The popup creates canvases. The background only lets a tab act on threads of its own canvas. Icons, `npm run package` (zip) and a Firefox-compatible manifest were added.
- **Rate limits.** Extension routes use named limiters `extension-read`, `extension-write` and `extension-create-canvas`. Plain `throttle:N,1` shares one counter per user across routes and counted stacked limits twice.
- **Renderer.** `jobs/next` claims atomically (row lock) from `readyToRun()`, honouring retry delays, website checks first and then oldest first.

**2026-11-19: PDF viewer.** After the user approved it, `pdfjs-dist@4.10.38` (Apache-2.0, pinned exactly, recorded in `docs/THIRD_PARTY_SOFTWARE.md`) renders PDF canvases in `AssetReviewSurface`. Every page is laid out at its real aspect ratio and drawn into a canvas when it scrolls near the viewport. Pins anchor to normalized points on their page (`route.path` `/page/N`, viewport = page size in points). The sidebar labels them "Page N". PDF.js is a separate chunk loaded only on PDF canvases, with eval and XFA disabled. The "Open the PDF" placeholder is gone.

**2026-11-19: Chrome extension (Phase 8 fallback).** `services/browser-extension` is a dependency-free Manifest V3 extension with no build step. Reviewers comment on pages in their own logged-in browser; CanvasCue never fetches the page.

- **Connection.** User menu → **Browser extension** (`/settings/browser-extension`, `Settings\BrowserExtensionController`) creates connection codes. They are Sanctum tokens named `browser-extension` with only the `extension` ability, stored hashed, expiring after 90 days, revocable, and listed by HMAC-derived opaque ids (no sequential ids). `User` now uses `HasApiTokens`.
- **API.** `/api/v1/extension/*` (`Api\V1\ExtensionController`, `auth:sanctum`, `EnsureExtensionToken`, throttled) offers: `session`; `canvases?url=` (website canvases in the user's workspaces with the same scheme, host and port, each Gate-checked); and `canvases/{id}/threads` GET/POST. POST reuses `StoreCommentThreadRequest` rules and authorization, minus attachments, and calls `CreateCommentThread`.
- **Extension.** The service worker holds the token and accepts only whitelisted messages; content-script actions are bound to the canvas their tab was started with. The overlay lives in a closed shadow root and inserts text via `textContent` only. Anchors use v2 (selector + offset, document point, normalized point, viewport, scroll, page path) but send no query strings or element text. The overlay re-injects after navigation on the canvas origin.
- **Docs.** README and OpenAPI are updated.


**2026-11-19: image and PDF canvases.** "New canvas → PDF / Images" (dashboard menu, or the dialog's "Image or PDF" tab) uploads a file to `workspaces.canvases.upload` or `projects.canvases.upload` (`AssetCanvasController`, `StoreAssetCanvasRequest`, `CreateAssetCanvas`). The canvas type comes from the sniffed MIME type, never the extension: PNG, JPEG, GIF and WebP become `image`; PDF becomes `pdf`; SVG and anything else are rejected. The 25 MB limit is `Canvas::ASSET_MAX_KILOBYTES`. Files are stored on the private `local` disk under `workspaces/{id}/canvas-assets/` and linked via the new `canvases.source_asset_id`. Website URL columns stay `''`. Images double as the dashboard thumbnail through `Canvas::thumbnailUrl()`, which every canvas listing now uses. Files are served only through `canvases.asset` (thread `view` policy, or a public project) and `guest.canvases.asset` (the link's own canvas), with `nosniff`, a sandbox CSP and CORP same-origin (`CanvasAssetResponse`).

The review page gets `canvas.type` and `canvas.asset`. For images, `AssetReviewSurface` replaces the iframe: comments anchor to normalized coordinates on the image (`route.path` `/`, viewport = the image's natural size), so pins hold at any window size. Sidebar, statuses, sharing, approvals and realtime are unchanged. PDF canvases can be created and served, but the review page shows an "Open the PDF" placeholder: the in-app PDF viewer needs the `pdfjs-dist` package, whose install was not approved in this session. Website-only paths skip asset canvases (iframe probe, comment screenshots), and canvas settings no longer require a URL for them. Dashboard and project pages use `canvasDomain()` (`resources/js/lib/canvas-type.ts`) instead of `new URL(...)`, which would throw on an empty URL.


**2026-11-19: comment screenshots ("Comment left on").** When a member or guest creates a thread whose anchor has a document point, `App\Domain\Comments\Actions\QueueCommentScreenshot` queues a `comment_screenshot` render job. It is queued only when `services.renderer.token` is configured and the canvas origin plus the comment's page path passes `WebsiteUrlSafety`; local fixtures and private hosts are skipped. The renderer (`services/renderer/src/index.ts`, `src/clip.ts`) scrolls the point to mid-viewport, draws a pin, and uploads a 720×480 JPEG clip. `RendererJobController::uploadAsset` stores comment screenshots through `StoreCommentScreenshot` on the private `local` disk at a server-chosen path, links them via `comment_threads.screenshot_asset_id`, and replaces any earlier capture. `MarkRenderJobSucceeded` now applies assets and titles only for thumbnail jobs, so a screenshot job can never overwrite the canvas thumbnail or title. `Canvas::renderJobs()` returns thumbnail jobs only, keeping the website-check status unaffected. The sidebar's "Comment left on" card shows the image when `hasScreenshot` is true.


The user lifted the earlier "no visual UI change" constraint on 2026-11-18. UI work may now change presentation, while keeping the security invariants and Radix-based wrappers.

First UI slice after the freeze, built on backend work that already existed:

- **Finish review dialog** (`resources/js/components/finish-review-dialog.tsx`): Approve or Request changes, with an optional note of up to 2000 characters, for both members and guests. A finished canvas shows a decision badge on wide screens. Guests see a static "Review finished" state instead of the member-only Reopen control. Finish is disabled unless the canvas status is `active`.
- **Team-only comments**: members can mark a new thread or a reply as team-only (eye toggle in the composer, switch next to "Save reply"). `StoreCommentThreadRequest` and `StoreCommentReplyRequest` accept `visibility` (`public|team`). `CreateCommentThread` and `CreateCommentReply` force guests to `public` and force replies on team threads to `team`. Thread and comment payloads now include `visibility`, and team items show a "Team only" badge. Guests can never join the canvas presence channel (its `join` requires the `view` policy), so team-only broadcasts stay member-only.
- **Command palette** now renders the `members` results already returned by workspace search, in a "People" group.
- **Home page** (`resources/js/pages/welcome.tsx`): the Laravel starter page is replaced with original CanvasCue copy and illustration. No Pastel text or assets.
- **Presence indicators** (`resources/js/components/presence-avatars.tsx`): the review page reads `here`, `joining` and `leaving` from the existing `canvas.{public_id}` presence channel and shows other members currently viewing (up to 3 avatars plus an overflow count, each with a tooltip; the group has an aria-label summary). The current user is excluded by public ULID. The list is cleared on `offline` and when the page unmounts. The toolbar's hardcoded "CA" badge now shows the signed-in user's initials. Presence carries only the public ULID and display name.
- `tests/e2e/realtime-collaboration.spec.ts` now finishes reviews through the dialog (`approveReview` helper) and has a presence join/leave test. `npm run test:e2e:realtime` passes 5/5 (2026-11-18).
- Local `platform/.env` now uses `BROADCAST_CONNECTION=reverb` so realtime and presence work with `composer run dev`.
- **Guest edit/delete of their own comments**: `PATCH|DELETE /guest/c/{token}/comments/{comment}` (`guest.canvases.comments.update|destroy`, throttle 20/min). `GuestReviewAccess::assertCanComment` applies the same rules as guest commenting (unlocked, commenting not paused, deadline not passed, canvas active), and `GuestReviewAccess::ownedComment` scopes the comment to this canvas and to public threads and comments, returning 404 otherwise; it returns 403 unless the comment's `guest_identity_id` matches the guest's cookie identity. `UpdateComment` and `DeleteComment` accept `User|GuestIdentity`, and guest deletes record `deleted_by_guest_identity_id`. In the guest payload `canUpdate`/`canDelete` are true only on the guest's own public comments, and only while `acceptsGuestComments()` holds. Deleting a comment, for members too, now asks for confirmation through `ConfirmationDialog`. Tests: `tests/Feature/Canvases/GuestCommentEditDeleteTest.php` (8 tests, covering cross-guest, cross-canvas, member, team, paused and validation cases).
- **Member-only controls hidden from guests** (`isGuest`): Canvas details/Dashboard links, the version menu (guests see a static "Version N"), Export, Share, Move status and the triage form. For token guests, the filter, sort and Deep link links use `guest.canvases.show`. The member version links now pass `version` (version number), which the controller reads; they previously passed an ignored `version_id`. The Playwright guest journey asserts the hidden controls, but it has **not been re-run** since this change (running it needs the dev stack stopped).
- **Fix: canvases without a project crashed** the review, details and compare pages (`project_id` is nullable by design). Controllers use `project?->visibility` and send `project: null`, `CommentPolicy`/`CommentThreadPolicy` use `project?->archived_at`, and the frontend types and pages handle a null project. Tests: `tests/Feature/Canvases/ProjectlessCanvasReviewTest.php` (5).
- **Fix: Comment mode broke on JavaScript-built sites (e.g. Medium).** Inside the proxy, `window.location` was the proxy endpoint, so the site's client-side router rendered its own 404 and comments recorded `/canvases/{id}/review/proxy` as their page. `ProxyPreviewRenderer::originalLocationScript()` now injects `history.replaceState(…, originalPath)` before `<base>` and before any site script (the path is JSON-encoded with HEX flags, so it cannot break out of the script tag). Verified with Playwright against a real Medium article: the page stays rendered, the bridge reports the real path, and the comment saves. Tests added in `ProxyPreviewTest.php`. The 5 local threads that stored the old proxy path were repaired on 2026-11-18 to their canvas URL path; the original anchors were backed up to the session scratchpad first.
- **Separate-origin review proxy (ADR-007, 2026-11-19).** Websites load from `{canvas-ulid}-{m|g}{expiry36}-{hmac24}.{CANVASCUE_PROXY_DOMAIN}`, and the path mirrors the real page path. The hostname is the only authorization: it is minted in `BuildReviewSurfaceState::proxyState` after the controllers' normal authorization, and verified by `ReviewProxyOrigin`. `routes/proxy.php` is loaded before `web.php` and excludes the `web` middleware group, so there are no sessions or cookies on the proxy origin. `ReviewProxySite` handles the requests: GET/HEAD only, upstream cookie, CSP and XFO headers dropped, `frame-ancestors` set to the app origins, `Referrer-Policy: no-referrer`, same-origin redirects reflected, absolute target-origin URLs made relative. `TargetHttpClient` now pins connections to the validated IP (`CURLOPT_RESOLVE`), caps responses at 15 MB, and forwards only `Accept`/`Accept-Language`. The bridge script moved to `TargetBridgeScript`. Frontend: when `proxy.preferred` is set, the proxy serves both Browse and Comment mode, guests included, and postMessage checks use the exact `proxy.origin`. Tests: `SeparateOriginProxyTest.php` (13). Playwright-verified on a real Medium article: renders, real path, storage works, comment saves. Known limits: POST/forms refused (by design); cross-origin API calls that sites make with JavaScript can fail CORS; a member's pass survives revocation for up to 4 h; local fixtures (127.0.0.1) keep the direct iframe because the SSRF checks rightly block loopback.
- **Fix: comment pins drifted off their content (2026-11-19).** There were three causes. The server discarded the clicked element. Pins snapped to the centre of the hovered word instead of the click point. Pins were drawn from stored viewport math, and in Browse mode with the creation-time scroll, so they froze on screen. A mode switch also reset the bridge to "waiting", which made the fallback overlay capture clicks without page path or element. Now: (1) the bridge reports the exact click point plus `{selector, offset within element, document point, text}` (no form values); (2) anchors are stored as schema v2, `strategy: element_offset`, keeping element, document, normalized, route, viewport and scroll; legacy threads get a derived document point; (3) the review shell sends the current page's anchors to the bridge (`anchors:set`), and the bridge reports live positions (`target:anchors`) on scroll, resize, load and DOM mutation; pins on other pages or scrolled out of view are hidden; (4) mode switches keep the same proxied frame connected. Playwright-verified on Medium: the pin lands at the click, follows a 150 px scroll exactly, and stays on the title when the page reflows at 900 px. Tests: `ElementAnchorTest.php` (6).
- **Pastel-style review sidebar (2026-11-19).** `resources/js/components/review/review-sidebar.tsx` replaces the floating panel and pin popover with a docked 300 px sidebar. **List view:** search; multi-select status chips with counts (default Active, In Progress, In Review); Sort (newest, oldest, by page); Filter (authors, labels); "current page only"; collapsible page groups; cards with permanent number, author, date, device, 3-line excerpt and reply count. **Detail view:** Back, "N of M" with ↑/↓ (J/K, Esc), Status dropdown (allowed transitions only) and Assignee dropdown for members (read-only for guests), "Comment left on" (page, browser/OS, device, viewport), labels, the comment thread, and a reply composer. Shared pieces moved to `components/review/thread-parts.tsx`. Pins are status-coloured, use permanent numbers, show a hover preview, and opening one opens the detail view. Opening a comment navigates the proxied frame to its page if needed, then the bridge scrolls to the element and spotlights it (`anchor:focus`). Server: per-canvas permanent `number` (creation order among threads the audience can see, so guests see no gaps), `replyCount`, `updatedAt`, and `anchor.client` (browser/OS/device, validated). The thread list limit was raised from 20 to 500. Placing a draft no longer auto-opens the sidebar. Tests: `ElementAnchorTest` (8). E2E realtime: 4/5 pass. The "second browser" test's <1 s delivery check is flaky (712–1,150 ms measured) because every realtime event triggers a full `router.reload` of canvas props (~430–730 ms server time on the dev server). The fix is to apply event payloads client-side instead of reloading.
- **Realtime: faster delivery and no content leak (2026-11-19).** Comment broadcasts now carry **IDs only** (`thread_id`, plus `comment_id` for comment events). Previously full thread and comment payloads, including comment bodies, went to every socket subscriber, including a reviewer whose access had been revoked, because socket termination is not reliable. On an event the review page fetches the one thread from `GET review/comment-threads/{thread}` (`review.comment-threads.show`, which runs the `view` policy on every request, is throttled at 240/min and sends `no-store`), applies it to local state, and runs a debounced full sync 1.5 s after events go quiet. A 403/404 drops the thread and reloads. Review finished/reopened events update status locally. Thread payloads now include `number` (via `threadNumber()` for single-thread payloads). Tests: `CommentThreadShowTest` (5, covering cross-tenant, revoked-member and signed-out access and content-free broadcasts); routing tests updated. Realtime E2E 5/5 pass, including the revoked-reviewer test, which caught the leak. Measured delivery with OPcache: 321–542 ms typical (one outlier at 991 ms). Without OPcache (XAMPP default) each PHP request costs about 300+ ms extra, so the `<1 s` check is flaky locally; see LOCAL_DEVELOPMENT.md. CI does not run the realtime suite.
- **Full test pass (2026-11-19).** Pest 398/398; Pint, Prettier, `tsc` and build clean. Playwright: review-fixtures + laravel-review 5/5; accessibility 7/7; realtime 5/5 with OPcache (without OPcache only the `<1 s` timing check fails, see LOCAL_DEVELOPMENT.md); workspace-flow skipped (needs Mailpit and queue). A scripted 18-step Pastel-workflow walkthrough on a live proxied site passes: create canvas, proxied render, click-to-comment, permanent pin number, sidebar chips/search/filter, detail with spotlight and client context, status → In Progress (orange pin), assign, label, reply, team-only reply, responsive toggle, share, request changes, reopen. Bugs found and fixed during the pass: pins hidden for bridges that don't report live positions; nested scrollbar when the frame is taller than the area (frame now capped at 100% height); Mobile preview button had no handler (now toggles mobile/desktop); the Finish review dialog reopened by itself after Reopen; sending a reply could wipe the next reply being typed; the footer comment count is now live; pin previews render only on hover/focus (were duplicated hidden DOM per pin); the accessibility test placeholder was updated.
- **Pastel-parity features (2026-11-19, one commit each on PR #1):**
  - **Unread tracking:** `comment_thread_reads` table; New activity tab, red dots, Unread/Read filter, Mark all as read; `review.comment-threads.read` and `canvases.review.read-all`.
  - **Timeframe and mention filters:** `mentionedUserIds` is sent to members only.
  - **Emoji reactions:** `comment_reactions` table, fixed set of six; members and guests toggle; counts never reveal who reacted.
  - **Comment attachments:** `comment_attachments` table linked to Assets on the private disk; content-sniffed allowlist; at most 5 files of 10 MB each; authorized downloads with nosniff and a sandbox CSP; guests limited to public comments on their canvas.
  - **Next steps tab:** `canvases.review.next-steps`, update policy; summary, reviewer progress, suggestions, activity. `ActivityLabels` is shared with the Activity page.
  - **Still open:** comment screenshots (renderer capture), image/PDF canvases, the browser extension.
- **Branding issue found (since fixed):** `platform/public/canvascue-logo.svg` drew Pastel's wordmark and logo mark, and `share-modal.tsx` showed "Team Pastel". Fixed in `6d5624f` (original CanvasCue mark, later `e8ae970`/`c393926`); see the 2026-11-19 logo entry.

## Active phase/issue

Phase 7 — Activity, notifications, search, and polish is in progress. Material activity, notification delivery, secure reminders, tenant-scoped search, and privacy-safe server-side product analytics are implemented. Automated accessibility/keyboard verification plus responsive and loading-state visual polish remain. Phase 6 backend, persistence, authorization, guest security, realtime behavior, and version-specific approval history are covered; its visible request-changes/note control remains intentionally deferred under the user's no-visual-UI-change constraint. Phase 5 remains complete.

## Files changed

- `platform/app/Broadcasting/CanvasChannel.php`
- `platform/app/Broadcasting/WorkspaceChannel.php`
- `platform/app/Domain/Realtime/Contracts/TerminatesRealtimeConnections.php`
- `platform/app/Domain/Realtime/Services/ReverbConnectionTerminator.php`
- `platform/app/Providers/AppServiceProvider.php`
- `platform/app/Domain/Projects/Actions/UpdateProject.php`
- `platform/app/Http/Controllers/Workspaces/WorkspaceController.php`
- `platform/routes/channels.php`
- `platform/resources/js/lib/echo.ts` — typed Reverb connection only; no visual component or style change.
- `platform/resources/js/pages/canvases/review.tsx` — event subscriptions and reconnect reload only; no JSX layout or style change.
- Seven existing comment event classes under `platform/app/Events/`
- `platform/app/Events/ReviewFinished.php`
- `platform/app/Events/ReviewReopened.php`
- `platform/app/Domain/Canvases/Actions/FinishCanvasReview.php`
- `platform/app/Domain/Canvases/Actions/ReopenCanvasReview.php`
- Six comment actions under `platform/app/Domain/Comments/Actions/`
- `platform/tests/Feature/Broadcasting/RealtimeChannelAuthorizationTest.php`
- `platform/tests/Feature/Broadcasting/CommentBroadcastRoutingTest.php`
- `platform/tests/Feature/Broadcasting/RealtimeMembershipRevocationTest.php`
- `platform/tests/Unit/Events/CommentBroadcastEventTest.php`
- `platform/tests/Unit/Events/CanvasReviewBroadcastEventTest.php`
- `platform/tests/Feature/Canvases/CanvasReviewLifecycleTest.php`
- `platform/tests/Integration/Broadcasting/CanvasReviewLifecycleBroadcastTest.php`
- `platform/tests/e2e/realtime-collaboration.spec.ts`
- `platform/playwright.config.ts`
- `platform/package.json`
- `platform/routes/web.php` — local/testing-only realtime fixture endpoints.
- `docs/LOCAL_DEVELOPMENT.md`
- `platform/app/Domain/Canvases/Actions/CreateWebsiteCanvas.php` — post-commit anonymous canvas-type analytics.
- `platform/app/Domain/Comments/Actions/CreateCommentThread.php` — post-commit member/guest actor category analytics.
- `platform/app/Domain/Comments/Actions/CreateCommentReply.php` — post-commit member/guest actor category analytics.
- `platform/app/Domain/Canvases/Actions/FinishCanvasReview.php` — post-commit actor category and allowlisted outcome analytics.
- `platform/app/Domain/Analytics/Actions/RecordProductAnalyticsEvent.php` — guest tenant validation and centralized safe best-effort recording.
- `platform/tests/Feature/ProductAnalyticsInstrumentationTest.php`
- `platform/README.md`
- `docs/AI_HANDOFF.md`
- `platform/app/Domain/Canvases/Enums/ReviewAudience.php`
- `platform/app/Domain/Canvases/Actions/BuildReviewSurfaceState.php` — guest-aware query and serialization boundary.
- `platform/app/Http/Controllers/Canvases/GuestAccessController.php` — explicitly selects guest audience.
- `platform/app/Http/Controllers/Canvases/CanvasController.php` — classifies public-project outsiders as guests for review and compare responses.
- `platform/app/Models/CommentThread.php`
- `platform/app/Models/Comment.php`
- `platform/database/migrations/2026_08_08_120000_add_visibility_to_comments_and_threads.php`
- `platform/tests/Feature/Canvases/GuestReviewPrivacyTest.php`
- `platform/app/Models/GuestIdentity.php`
- `platform/app/Domain/Canvases/Services/GuestReviewAccess.php`
- `platform/app/Http/Requests/Comments/StoreGuestCommentThreadRequest.php`
- `platform/app/Http/Requests/Comments/StoreGuestCommentReplyRequest.php`
- `platform/database/migrations/2026_08_08_130000_create_guest_identities_and_guest_authorship.php`
- `platform/tests/Feature/Canvases/GuestCommentPersistenceTest.php`
- `platform/app/Domain/Canvases/Actions/InviteGuestToCanvas.php` — atomic privacy-safe invitation-sent activity.
- `platform/app/Domain/Canvases/Actions/RevokeCanvasInvitation.php` — locked, idempotent invitation-revoked activity.
- `platform/app/Domain/Canvases/Services/GuestReviewAccess.php` — locked, idempotent invitation-accepted activity.
- `platform/app/Domain/Canvases/Actions/UpdateCanvasAccessSettings.php` — atomic settings/deadline activities.
- `platform/app/Domain/Canvases/Actions/ScheduleCanvasReminders.php`
- `platform/app/Domain/Canvases/Actions/DeleteCanvasReminder.php`
- `platform/app/Domain/Canvases/Actions/CreateCanvasVersion.php`
- `platform/app/Http/Controllers/Canvases/CanvasVersionController.php`
- `platform/app/Domain/Notifications/Services/NotificationDeliveryTelemetry.php`
- `platform/app/Jobs/SendUserNotificationDigestJob.php`
- `platform/app/Jobs/SendCanvasReminderJob.php`
- `platform/app/Http/Controllers/ActivityController.php`
- `platform/tests/Feature/Canvases/CanvasVersionActivityTest.php`
- `platform/tests/Feature/Canvases/GuestInvitationApprovalTest.php`
- `platform/tests/Feature/Canvases/CanvasReminderTest.php`
- `platform/tests/Feature/NotificationDeliverySchedulingTest.php`
- `platform/app/Domain/Canvases/Actions/UpdateCanvasDetails.php`
- `platform/app/Domain/Canvases/Actions/MoveCanvas.php`
- `platform/app/Http/Controllers/Canvases/CanvasSettingsDetailsController.php`
- `platform/app/Http/Controllers/Canvases/CanvasController.php` — move endpoint delegates to an atomic action and no longer logs sequential user/canvas IDs; no visual response change.
- `platform/tests/Feature/Canvases/CanvasSettingsDetailsTest.php`
- `platform/app/Domain/Search/Actions/SearchWorkspace.php`
- `platform/app/Http/Requests/SearchWorkspaceRequest.php`
- `platform/app/Http/Controllers/WorkspaceSearchController.php`
- `platform/tests/Feature/Workspaces/WorkspaceSearchTest.php`
- `platform/app/Domain/Analytics/Enums/ProductAnalyticsEventName.php`
- `platform/app/Domain/Analytics/Actions/RecordProductAnalyticsEvent.php`
- `platform/app/Domain/Analytics/Actions/PruneProductAnalyticsEvents.php`
- `platform/app/Models/ProductAnalyticsEvent.php`
- `platform/app/Console/Commands/PruneProductAnalyticsCommand.php`
- `platform/database/migrations/2026_08_09_120000_create_product_analytics_events_table.php`
- `platform/config/canvascue.php`
- `platform/.env.example`
- `platform/routes/console.php`
- `platform/app/Domain/Search/Actions/SearchWorkspace.php`
- `platform/app/Models/Workspace.php`
- `platform/tests/Feature/ProductAnalyticsPrivacyTest.php`
- `docs/LOCAL_DEVELOPMENT.md`
- `platform/app/Domain/Notifications/Enums/EmailDeliveryMode.php`
- `platform/app/Domain/Notifications/Services/ResolveEmailDeliveryPreference.php`
- `platform/app/Jobs/SendUserNotificationDigestJob.php`
- `platform/app/Console/Commands/SendDailyDigests.php`
- `platform/app/Jobs/SendCanvasReminderJob.php`
- `platform/app/Console/Commands/SendDueRemindersCommand.php`
- `platform/app/Notifications/CanvasDeadlineReminderNotification.php`
- `platform/app/Notifications/CanvasReviewDecisionNotification.php`
- `platform/app/Notifications/CanvasReviewReopenedNotification.php`
- `platform/app/Notifications/CommentThreadActivityNotification.php`
- `platform/app/Models/User.php`
- `platform/app/Models/CanvasReminder.php`
- `platform/app/Http/Controllers/Canvases/CanvasReminderController.php`
- `platform/app/Http/Controllers/NotificationsController.php`
- `platform/database/migrations/2026_08_09_090000_add_notification_delivery_state.php`
- `platform/resources/views/emails/canvas_reminder.blade.php`
- `platform/routes/console.php`
- `platform/tests/Feature/NotificationDeliverySchedulingTest.php`
- `platform/tests/Feature/SendCanvasReminderJobTest.php`
- `platform/tests/Feature/Canvases/CanvasReminderTest.php`
- `docs/LOCAL_DEVELOPMENT.md`
- `platform/resources/js/pages/canvases/review.tsx` — guest route selection only; no visual structure or styles changed.
- `platform/app/Mail/CanvasInvitationMail.php`
- `platform/resources/views/emails/canvases/invitation.blade.php`
- `platform/app/Domain/Canvases/Actions/InviteGuestToCanvas.php`
- `platform/tests/Feature/Canvases/GuestInvitationApprovalTest.php`
- `platform/routes/web.php` — guest finish route plus local/testing guest-journey fixtures.
- `platform/tests/e2e/realtime-collaboration.spec.ts` — invited guest journey added to the existing suite.
- `platform/app/Domain/Canvases/Enums/ReviewDecisionOutcome.php`
- `platform/app/Models/CanvasReviewDecision.php`
- `platform/app/Http/Requests/Canvases/StoreReviewDecisionRequest.php`
- `platform/database/migrations/2026_08_08_140000_create_canvas_review_decisions_table.php`
- `platform/tests/Feature/Canvases/ReviewDecisionHistoryTest.php`
- `platform/app/Domain/Canvases/Actions/FinishCanvasReview.php` — atomic version and decision completion.
- `platform/app/Domain/Canvases/Actions/ReopenCanvasReview.php` — reactivates the latest version while retaining history.
- `platform/app/Domain/Canvases/Actions/BuildReviewSurfaceState.php` — selected-version decision serialization.
- `platform/resources/js/types/index.ts` — decision payload typing only.
- `platform/app/Domain/Activity/Actions/RecordActivity.php` — accepts either a registered member or durable guest identity.
- `platform/app/Models/Activity.php` — adds retained guest attribution.
- `platform/app/Domain/Notifications/Actions/NotifyCanvasReviewDecisionOwner.php`
- `platform/app/Notifications/CanvasReviewDecisionNotification.php`
- `platform/app/Http/Controllers/ActivityController.php` — serializes guest display names and allowlisted review outcomes.
- `platform/app/Http/Controllers/NotificationsController.php` — allowlists review outcome/version notification properties.
- `platform/database/migrations/2026_08_08_150000_add_guest_identity_to_activities_table.php`
- `platform/tests/Feature/ActivityTest.php`
- `platform/tests/Feature/Canvases/ReviewDecisionHistoryTest.php`
- `platform/resources/js/types/index.ts` — makes the unused activity actor email field nullable for guest activity; no rendered UI change.
- `platform/app/Domain/Canvases/Actions/ReopenCanvasReview.php` — atomic reopen activity and post-commit notification boundary.
- `platform/app/Domain/Comments/Actions/CreateCommentThread.php` — guest activity, identity/version binding, and safe owner notification.
- `platform/app/Domain/Comments/Actions/CreateCommentReply.php` — atomic reply/activity persistence for member and guest authors.
- `platform/app/Domain/Notifications/Actions/NotifyCommentThreadParticipants.php` — guest actors, current-policy recipient checks, and canvas notification preferences.
- `platform/app/Notifications/CommentThreadActivityNotification.php` — guest-safe actor serialization and new-thread event label.
- `platform/app/Domain/Notifications/Actions/NotifyCanvasReviewReopenedOwner.php`
- `platform/app/Notifications/CanvasReviewReopenedNotification.php`
- `platform/app/Http/Controllers/ActivityController.php` — review reopen label.
- `platform/tests/Feature/Canvases/CanvasReviewLifecycleTest.php`
- `platform/tests/Feature/Canvases/GuestCommentPersistenceTest.php`

No JSX structure, CSS, layout, or visual presentation was changed by this implementation.

## Migrations added

- `2026_11_20_090000_create_webhooks_tables.php` (`webhooks`, `webhook_deliveries`) and `2026_11_20_100000_create_link_scans_tables.php` (`link_scans`, `link_issues`). Additive; applied to local MySQL.
`2026_11_19_140000_add_source_asset_to_canvases.php` adds nullable `canvases.source_asset_id` (null on asset delete). Additive; applied to local MySQL.


`2026_11_19_130000_add_screenshot_to_comment_threads.php` adds nullable `comment_threads.screenshot_asset_id` (null on asset delete) and nullable `render_jobs.comment_thread_id` (cascade). Additive; applied to local MySQL.


`2026_08_08_120000_add_visibility_to_comments_and_threads.php` adds indexed, non-null `visibility` columns to `comment_threads` and `comments`. Existing and new records default to `public`; `team` is available for server-side private discussion. The migration is additive and its rollback was verified on an isolated SQLite database. It was applied to the local development database.

`2026_08_08_130000_create_guest_identities_and_guest_authorship.php` creates `guest_identities`, adds nullable guest authorship to threads/comments, and makes registered-user authorship nullable. Its down migration refuses to discard guest-authored feedback. Fresh migration, empty-data rollback, and reapply passed; it was applied locally.

`2026_08_08_140000_create_canvas_review_decisions_table.php` creates the append-only, workspace-indexed review decision history with canvas/version ownership, nullable retained member/guest attribution, allowlisted outcomes, and optional notes. Fresh migration, rollback, and reapply passed on isolated SQLite; it was applied to local MySQL.

`2026_08_08_150000_add_guest_identity_to_activities_table.php` adds nullable guest attribution to existing activity records with a foreign key that nulls attribution rather than deleting audit history when a guest identity is removed. Fresh migration, rollback, and reapply passed on isolated SQLite; it was applied to local MySQL.

`2026_08_09_090000_add_notification_delivery_state.php` adds the user's last successful digest checkpoint, reminder cancellation state, and a backfilled unique reminder public ULID. Fresh migration, rollback, and reapply passed on isolated SQLite; it was applied to local MySQL as batch 6.

`2026_08_09_120000_create_product_analytics_events_table.php` creates anonymous workspace-level event storage with public ULID, allowlisted event name/properties, occurrence/expiry datetimes, tenant/event/time indexes, expiry index, and cascade deletion with the workspace. It intentionally has no actor, guest, email, IP, user-agent, session, URL, or target entity columns. Fresh migration, rollback, and reapply passed on isolated SQLite; the final `DATETIME` form applied to local MySQL as batch 7.

## API changes

- Session routes: `webhooks.store|update|destroy|test|deliveries` (under `settings/`), `canvases.link-scan.show|store`, `link-issues.fix|dismiss`. Not part of `/api/v1`.
- `GET /api/v1/extension/session`, `GET /api/v1/extension/canvases?url=`, `GET|POST /api/v1/extension/canvases/{canvas}/threads` (bearer connection code only). Settings: `GET settings/browser-extension`, `POST settings/browser-extension/connections`, `DELETE settings/browser-extension/connections/{opaque-id}`. Documented in `docs/openapi.yaml` (`ExtensionToken` scheme).


- `POST workspaces/{workspace}/canvases/upload` and `POST projects/{project}/canvases/upload` (multipart `file`, optional `title`; throttled 20/min; same authorization as website canvas creation).
- `GET canvases/{canvas}/asset` (`canvases.asset`) and `GET guest/c/{token}/asset` (`guest.canvases.asset`).
- Canvas listings add `canvasType`; the review page props add `canvas.type` and `canvas.asset {kind,url,name,width,height}`.
- `POST canvases/{canvas}/settings-details`: `source_url` is optional for image and PDF canvases.


- `GET review/comment-threads/{thread}/screenshot` (`review.comment-threads.screenshot`): thread `view` policy; JPEG with `nosniff` and a sandbox CSP.
- `GET guest/c/{token}/threads/{thread}/screenshot` (`guest.canvases.threads.screenshot`): public threads of the link's canvas only; otherwise 404.
- Renderer `upload-asset` now accepts JPEG only, and returns 409 for comment-screenshot jobs that are not running.


No production REST or web endpoint changed in the Phase 7 slice. Existing activity and notification Inertia responses can now include review-decision events. The activity actor email contract is nullable for guest actors; no visual component structure or styling changed.

The second Phase 7 slice also changes no endpoint or request contract. Existing activity/notification responses can now contain `review.reopened`, `comment_thread.created`, and `comment.created` records produced by guest/reopen flows.

The third Phase 7 slice changes no endpoint or request input. Reminder list/delete responses now use the reminder and canvas public ULIDs in the existing `id` and `canvas_id` fields; sequential database IDs are no longer exposed. Notification responses allowlist the deadline timestamp.

The fourth Phase 7 slice changes no endpoint or request contract. Existing invitation, access-settings, reminder, and version actions now write additional audit events. Existing activity responses expose only allowlisted deadline/count/version metadata; invitation/reminder public IDs remain internal context and recipient addresses are never serialized.

The fifth Phase 7 slice extends the existing workspace search response with `members` and `meta`, and accepts optional bounded `page` and `per_page` query parameters. Existing `projects`, `canvases`, and `comment_threads` arrays are unchanged, so the current command palette remains compatible. No endpoint or route changed.

The sixth Phase 7 slice adds no HTTP endpoint or response field. Search behavior is unchanged; when analytics is explicitly enabled, the server records only aggregate result count, page, page size, and whether another page exists.

The seventh Phase 7 slice changes no endpoint, request, or response contract. Existing successful product actions optionally emit anonymous server-side analytics after their core transactions commit.

## Security/authorization behavior

- Workspace channels require current workspace membership.
- Canvas channels use `CanvasPolicy::view`, including restricted-project membership and global/projectless canvas behavior.
- Unknown identifiers and unrelated tenants are denied.
- Presence authorization does not expose email addresses or sequential database IDs.
- Event channel names are derived from persisted model relationships, preventing a caller from routing one canvas payload to another canvas channel.
- Comment and review lifecycle broadcasts implement `ShouldDispatchAfterCommit` and `ShouldRescue`.
- Canvas broadcasts use the authorized presence channel, allowing Reverb to associate the public user ULID with the connection for server-side termination.
- Project membership changes calculate access before and after the committed transaction and disconnect only users who lost access.
- Workspace deletion disconnects all former members after the deletion transaction commits.
- The review client reloads authoritative state after a previously connected socket reconnects, covering events missed during the gap without introducing a visual state.
- Reverb termination failures are reported but do not restore revoked database permissions; reconnect authorization remains authoritative.
- Guest access is selected explicitly instead of being inferred from a nullable viewer alone.
- Anonymous token guests, anonymous public-project viewers, and authenticated outsiders on public projects receive the same least-privilege payload.
- Guest thread queries, counts, deep links, first-comment previews, and replies are all filtered by persisted visibility.
- Guest payloads omit assignee public IDs/names, member roles, workspace label directories, and email-derived mention aliases.
- Team members continue to receive team-only threads/comments and internal collaboration metadata.
- Guest browser tokens are 64 random characters, carried only in an encrypted HttpOnly, Secure-when-HTTPS, SameSite=Strict cookie scoped to `/guest/c/`; only SHA-256 hashes are persisted.
- Cookie names and identity lookups are canvas-scoped, and cross-canvas thread replies return 404.
- Share links, invitation tokens, password unlock state, comment pause, elapsed deadlines, active review state, and identity are revalidated on every write.
- Guest routes are throttled to 10 requests per minute and accept the same bounded body/anchor validation as member routes.
- Guest-created records are explicitly public and retain the guest identity even though registered-user author columns are null.
- Invitation email delivery is queued after database commit; the raw token appears only in the outbound link and is never stored.
- Invitation acceptance occurs only after the token, expiry, revocation state, invited access mode, and optional canvas password have passed validation.
- Opening an invitation records `accepted_at` idempotently and associates the normalized invitation email with the durable guest identity.
- Guest finish-review requests revalidate token access, password unlock, durable identity, active status, and archive state on every request.
- Guests do not attempt to subscribe to the private/presence canvas channel; guest-created events still broadcast to authorized team sessions.
- Revoked invitation links return 404 immediately, including after an established guest browser session.
- Member decision requests authorize before validation, preventing unauthorized callers from using validation behavior as a tenant oracle.
- Guest decisions revalidate the share/invitation token, password state, canvas-scoped identity, active canvas, archive state, and selected version.
- Only the latest active version can receive a decision; stale and cross-canvas version identifiers fail safely.
- Decision persistence, canvas completion, version completion, and broadcast dispatch share one locked transaction.
- Duplicate finish submissions return conflict and cannot append duplicate decisions.
- Decision history is append-only across reopen cycles and serializes names without member/guest email addresses.
- Review activity is persisted atomically with the decision and canvas/version completion; an activity failure rolls the entire review completion back.
- Review activity stores exactly one registered-user or guest-identity actor and uses only public canvas/version/decision identifiers plus the allowlisted outcome.
- Decision notes, guest emails, member emails, and internal sequential identifiers are excluded from review activity and notification payloads.
- Owner notification is attempted only after the decision transaction returns successfully, so a failed decision cannot emit a notification and a notification transport failure cannot undo a committed decision.
- Self-decisions do not notify the acting owner, and a canvas-level `replies` preference suppresses review-decision notifications.
- Notification recipients are reauthorized against the current canvas policy and tenant relationships are revalidated before delivery, preventing removed or cross-tenant users from receiving review details.
- Guest comment identities and selected versions are rebound to the target canvas inside the domain action; cross-canvas identity, version, thread, and notification relationships fail closed.
- Guest thread/reply activity stores the guest identity and public canvas/thread/comment identifiers but never the comment body or guest email.
- Guest new-thread notifications go to the currently authorized canvas owner only when their canvas preference is `all`; `replies` receives reply events but suppresses new-thread events.
- Thread creators, assignees, mentioned users, and owners are deduplicated and reauthorized through the current canvas policy before notification, including restricted-project membership.
- Comment/reply persistence and activity share a transaction. Audit failure rolls back the feedback; notification or broadcast failure is reported without deleting committed feedback.
- Reopen requires an authorized manager and a currently finished, non-archived canvas/version. Duplicate reopen returns conflict and cannot append duplicate activity.
- Reopen activity is atomic with canvas/version state, while owner notification occurs only afterward and excludes email addresses and internal identifiers.
- Unknown or disabled email preference values fail closed to muted; `instantly` maps to immediate, while `every_30_minutes` and `once_per_day` map to digest using the existing profile settings.
- Digest jobs are unique per user, overlap-protected, checkpoint only after successful processing, and include at most 100 unread labels created before a fixed cutoff.
- Digest generation reauthorizes every canvas/workspace notification at send time and discards bodies, properties, email fields, unauthorized tenants, and label-less records.
- Review/comment notification mail is delivered before best-effort broadcast, preventing a realtime outage from suppressing an immediate email.
- Deadline reminder jobs are unique and overlap-protected, re-fetch current data, and cancel when the creator lost access, the canvas is archived/finished, the deadline elapsed, or the relevant email preference is muted.
- Registered authorized deadline recipients receive in-app plus preference-aware email/digest delivery. External scheduled recipients receive the explicit one-off reminder only when the creator's client-email setting is enabled.
- Reminder command output no longer logs recipient email addresses. Reminder emails link to the public canvas ULID and no longer expose sequential canvas identifiers.
- Invitation send/revoke/accept state and its activity record share a transaction; acceptance and revocation are locked and idempotent.
- Invitation activity contains public canvas/invitation ULIDs only and excludes the recipient email, personal message, raw token, and token hash.
- Reminder creation/deletion and access/deadline updates share transactions with their audit records. Reminder activities contain counts or public ULIDs but never recipient addresses.
- Added canvas-version numbering is serialized under a canvas-row lock and its audit activity contains only public identifiers and the version number; initial canvas creation avoids a duplicate version-created event.
- Notification delivery telemetry has a fixed field allowlist and never accepts recipient addresses, notification bodies, tokens, arbitrary exception messages, or sequential database identifiers.
- Failed-job telemetry records only the exception class, enabling failure-rate alerts without leaking transport or customer data.
- Canvas rename, source, owner, and project-move changes now create metadata-only audit events atomically. Cross-workspace moves are rejected in both the controller authorization boundary and domain action.
- The canvas-move denial path no longer writes sequential user/canvas IDs to application logs.
- Search validates a trimmed query up to 100 characters, pages from 1-100, and per-category page sizes from 1-20 before querying.
- User-supplied `%`, `_`, and escape characters are treated literally in parameterized `LIKE` expressions rather than becoming uncontrolled wildcard operators.
- Restricted projects, their canvases, and their comment matches are excluded at the database-query boundary unless the current user has explicit project membership, matching `ProjectPolicy` behavior.
- Search remains explicitly workspace-scoped and soft-deleted records remain excluded through model scopes.
- Member matches expose only public user ULID, display name, type, and a workspace-settings URL; email, role, membership IDs, and sequential user/workspace IDs are omitted.
- Canvas normalized URLs are searchable but are never serialized in search results, preventing sensitive URL parameters from appearing in the response.
- Product analytics is globally disabled by default and can be enabled only through server configuration. A workspace-level privacy setting can independently disable recording.
- The recording boundary rechecks current workspace membership and rejects cross-tenant callers even when global analytics is disabled.
- Event names are a closed enum and every event has an exact property schema. Unknown keys and invalid categorical/count values are rejected before persistence.
- Analytics properties cannot contain comment bodies, emails, raw/share tokens, raw URLs, public or sequential target identifiers, IP addresses, user agents, session IDs, or arbitrary strings.
- Persisted events are anonymous aggregates: the internal tenant foreign key is hidden from serialization and no actor or request fingerprint columns exist.
- Retention is configurable from 1-365 days, expiry is indexed, workspace deletion cascades its analytics, and a daily overlap-protected command prunes expired rows.
- Analytics database failures are reported with public workspace ULID, event enum, and exception class only; sensitive values and exception messages are not logged, and the product request continues.
- Guest analytics authorization derives the current workspace from the persisted guest identity's canvas and rejects cross-canvas/cross-tenant guest identities.
- Canvas/comment/reply/review analytics runs only after the core transaction returns successfully; transaction rollback prevents the analytics call entirely.
- Centralized `recordBestEffort` catches authorization, validation, coding, and storage failures and logs only workspace public ULID, allowlisted event name, and exception class.
- Canvas events store only `canvas_type`; comment and reply events store only `actor_type`; review events store only `actor_type` and the allowlisted outcome. Titles, URLs, anchors, routes, bodies, notes, identities, and entity identifiers never reach analytics properties.

## Tests run and results

- 2026-12-02 full re-run after the commenting work (working tree, including the user's uncommitted edits):
  - `php artisan test --parallel`: 621 passed. Pint, Prettier (`npm run format:check`) and `npx tsc --noEmit` pass.
  - Playwright, `--workers=1`: `target-bridge-live` 6/6, `review-live-pins` 3/3, `realtime-collaboration` 5/5 (realtime configuration, Reverb on 8080), `laravel-review` + `pastel-parity` 32 passed and 3 skipped (the `GAP:` fixmes; app on 8000).
  - Fixed tests, not app code (`7657a69`): the guest journey now fills the "Who's leaving feedback?" name prompt and expects the sidebar to open on the new comment; the live-pin test measures after the scroll to the new comment settles.
  - `npx eslint resources/js`: 106 errors, 6 warnings, all in files outside the commenting work.

- 2026-11-19 AI agent access:
  - `tests/Feature/Agents/AgentApiTest.php` (5): token scopes, hashing, expiry and opaque ids; unresolved comments with page, element, viewport and client; read-only cannot write; status rules; other token kinds and sessions refused; revocation; cross-workspace and archived comments.
  - `services/mcp` `npm test` (4): real stdio server against a fake API.
  - End-to-end against the dev server (11/11): token created on the Integrations page, then the real MCP server lists, reads, replies to and resolves a real comment, the reply appears in the review sidebar, and Copy as prompt fills the clipboard.
  - `php artisan test`: 483 passed. Suites: review 2/2, accessibility 7/7, realtime 5/5.
  - Fixed during testing: the Claude Code setup snippet now quotes values (tokens contain `|`).

- 2026-11-19 bulk actions:
  - `BulkCommentActionsTest` (7): each action, skipped transitions, per-thread permission, cross-workspace 403 and foreign ids ignored, delete archives and keeps numbers, team-only hides from guests, validation.
  - `php artisan test`: 478 passed. Prettier, `tsc` and build pass.
  - Browser: select 2 → resolve ("2 updated"), then delete 1 with confirmation; no errors. Suites: review 2/2, accessibility 7/7, realtime 5/5.

- 2026-11-19 half-built fixes:
  - `php artisan test`: 471 passed. New: `CanvasViewersTest` (3), `SubProjectTest` (5, incl. the dashboard access fix), `TextSuggestionTest` (3), and 2 download tests in `AssetCanvasTest`.
  - Pint, Prettier, `tsc` and build pass.
  - Browser:
    - Text suggestion on the proxied example.com canvas 7/7: button on a paragraph, prefilled editor, live in-page preview, cancel restores, send restores, old/new shown in the thread, no errors. The test thread was removed afterwards.
    - Sub-projects and Previously viewed 6/6.
  - Suites: review 2/2, accessibility 7/7, realtime 5/5.

- 2026-11-19 teal theme: `php artisan test` 458 passed. Accessibility suite 7/7 (axe found the placeholder contrast issue, now fixed), realtime 5/5, `laravel-review.spec.ts` 2/2, extension helper tests 8/8. Prettier, `tsc` and build pass. Dashboard and review pages checked by screenshot.

- 2026-11-19 completion pass. Full `php artisan test`: 458 passed. New coverage:
  - `AssetCanvasTest` (18): PDF thumbnails at upload and later, disguised thumbnails rejected, website 404, versions with replacement files, kind mismatch, editors only.
  - `ExtensionApiTest` (12): workspaces in session; public vs extension-only creation; no server fetch for extension-only (proxy/iframe 404, no screenshot jobs, URL-less rename); URL scheme and credential rejection with cross-workspace 403; replies and status with cross-workspace 403.
  - `RendererJobOrderingTest`: priority, oldest-first, delayed retries skipped.
- Extension helper tests: 8 passed. Pint, Prettier, `tsc` and build pass.
- Browser checks (Playwright, real dev server):
  - Image canvas 9/9.
  - PDF canvas 10/10: page-1 thumbnail on the card, rendering, page pins, new version via the menu with a replacement PDF, version 1 keeping its pin.
  - Extension end-to-end 21/21 (`services/browser-extension/test/e2e/authenticated-site.e2e.mjs`): extension-only canvas created for the cookie-login fixture, comment, reply, status change, live refresh of a reply posted in CanvasCue, review-page panel, dashboard placeholder, revocation, cleanup.
  - Suites: `laravel-review.spec.ts` 2/2, `test:e2e:a11y` 7/7, `test:e2e:realtime` 5/5.

- 2026-11-19 PDF viewer browser probe (Playwright, dev server, 3-page PDF uploaded via the dashboard), all 8 checks passed: dashboard card, 3 pages laid out, page 2 painted by PDF.js, comment pinned on page 2 at the click point (0.300, 0.599), pin unchanged at a narrower window, after reload the pin opens the thread labelled "Page 2", no page or console errors. Full `php artisan test`: 447 passed; Pint, Prettier, `tsc` and build pass; `npm audit` reports nothing for pdfjs-dist.

- 2026-11-19 extension: `tests/Feature/Extension/ExtensionApiTest.php` (7 tests: hashed, scoped, expiring codes with opaque ids; missing, foreign-ability and revoked tokens rejected; no cross-user revoke; origin matching with lookalike/scheme/`javascript:` rejection and cross-workspace exclusion; read/create limited to own canvases, with 403 cross-workspace; validation; image canvases 404). Extension helper tests: `npm test` in `services/browser-extension`, 7 passed. End-to-end: `node services/browser-extension/test/e2e/authenticated-site.e2e.mjs`, run with the dev server up, loads the extension into Chromium against a cookie-login fixture on 127.0.0.1:8789. It passed 14 of 14 checks: code creation, bad-code refusal, connect, canvas lookup, overlay start, pin at the click point, anchor saved with path and selector but no text, pin follows scroll, overlay returns after reload, link back to CanvasCue, per-page filtering, and a revoked code returning 401. Its test copy pre-grants host access and opens the shadow root, because automation cannot click Chrome's permission prompt or see inside a closed shadow root. Full `php artisan test`: 447 passed; Pint, Prettier, `tsc` and build pass.


- 2026-11-19 image/PDF canvases: `tests/Feature/Canvases/AssetCanvasTest.php` (13 tests: image and PDF creation, sniffed-type rejection of HTML-as-PNG, SVG, text-as-PDF and oversize files, cross-workspace upload 403, project uploads, member serving and outsider 403, website 404, review props, comments queue no website jobs, guest link scoping, dashboard thumbnail and URL-less rename). Full `php artisan test`: 440 passed; Pint, Prettier, `tsc` and build pass. Browser probe (Playwright, real dev server): upload from the dashboard menu, card thumbnail, image in review, pin at exactly the click point (0.250, 0.250), pin unchanged at a narrower window, pin opens the thread, no page errors.


- 2026-11-19 comment screenshots: `tests/Feature/Comments/CommentScreenshotTest.php` (8 tests: queueing, unsafe-host skip, private server-side storage, thumbnail/title not hijacked, replacement, 409 when not running, cross-workspace 403, guest public-only and other-canvas 404). Full `php artisan test` serially: 427 passed. `--parallel` shows 4 pre-existing failures in `RefreshPublicIframeCompatibilityTest`, which calls a helper defined only in `CanvasShareTest`/`CanvasShowTest`. Renderer `vitest`: 8 passed (`clip.test.ts`). Pint, Prettier, `tsc` and `npm run build` pass. Manual: a real renderer run captured example.com with the pin, and the sidebar showed the 720×480 image. Medium returns HTTP 403 to headless Chromium, so its job failed safely with a recorded message.


- Initial TDD run of the new tests — failed as expected: 13 failures because channel classes and after-commit contracts did not exist.
- `php artisan test tests/Feature/Broadcasting tests/Unit/Events tests/Feature/Comments` — passed: 55 tests, 407 assertions.
- Targeted Laravel Pint formatting — completed on only the Phase 5 files changed in this slice.
- Focused review lifecycle and broadcast tests — passed: 12 tests, 53 assertions.
- `npm run test:e2e:realtime` — passed: 3 Chromium tests using two isolated contexts, a real Laravel server, and a real Reverb server; comment and review lifecycle delivery each met the `< 1 second` target, and fixtures self-clean after each test.
- `php artisan test` — passed: 279 tests, 1,388 assertions.
- `npm run format:check` — passed.
- `npx tsc --noEmit` — passed.
- `npm run build` — passed.
- Targeted `./vendor/bin/pint --test` for this slice — passed.
- Full `./vendor/bin/pint --test` — failed only on the pre-existing dirty `CanvasController.php` formatting.
- `npx eslint .` — failed with 109 existing errors and 5 warnings across unrelated frontend files; the Phase 5 subscription code introduces no ESLint error.
- `git diff --check` — failed on pre-existing trailing whitespace in dirty `CanvasController.php:128`; files changed by this slice pass targeted formatting.
- `php artisan test tests/Feature/Canvases/GuestReviewPrivacyTest.php` — passed: 4 tests, 130 assertions.
- Guest privacy plus comment and broadcasting regression group — passed: 56 tests, 500 assertions before the authenticated-outsider case was added; the final privacy file then passed independently.
- `php artisan test` — passed after the privacy implementation: 283 tests, 1,518 assertions.
- Isolated migration fresh, rollback, and reapply — passed.
- `npm run test:e2e:realtime` — passed after applying the additive migration locally: 3 Chromium tests.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed.
- Targeted Phase 6 Pint — passed.
- PHPStan was unavailable because `vendor/bin/phpstan` is not installed.
- `php artisan test tests/Feature/Canvases/GuestCommentPersistenceTest.php` — passed: 7 tests, 56 assertions.
- Guest/comment focused regression — passed: 45 tests, 517 assertions before the final password/revocation case was added.
- `php artisan test` — passed after guest persistence: 290 tests, 1,574 assertions.
- Guest-authorship migration fresh, rollback, and reapply — passed on an isolated SQLite database.
- Local `php artisan migrate --force` — applied guest-authorship migration successfully.
- `npm run test:e2e:realtime` — passed: 3 Chromium tests after the migration.
- `npm run format:check`, `npx tsc --noEmit`, `npm run build`, and targeted Pint — passed.
- `php artisan test tests/Feature/Canvases/GuestInvitationApprovalTest.php` — passed: 3 tests, 14 assertions.
- Guest invitation, privacy, and persistence regression group — passed: 14 tests, 200 assertions.
- `php artisan test` — passed after invitation/guest finish implementation: 293 tests, 1,588 assertions.
- `npm run test:e2e:realtime` — passed: 4 Chromium tests; the new two-context guest journey covers password unlock, comment persistence, owner realtime delivery, finish review, and revocation.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed.
- Targeted Pint for the Phase 6 files — passed. Full `./vendor/bin/pint --test` still fails only on pre-existing user formatting in `CanvasController.php`.
- `php artisan migrate:status` — both Phase 6 migrations are applied locally.
- `php artisan migrate:rollback --pretend --step=1` — passed and printed the guarded guest-authorship rollback SQL without changing data.
- Initial review-decision TDD run — failed as expected because the decision enum/model and validation did not yet exist.
- `php artisan test tests/Feature/Canvases/ReviewDecisionHistoryTest.php` — passed: 7 tests, 76 assertions.
- Review lifecycle, guest, broadcast, and privacy regression group — passed: 12 tests, 176 assertions.
- `php artisan test` — passed after decision persistence: 300 tests, 1,664 assertions.
- Decision migration fresh, rollback, and reapply — passed on isolated SQLite; local MySQL migration passed.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed.
- `npm run test:e2e:realtime` — passed: 4 Chromium tests after decision persistence was enabled.
- Targeted Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved user formatting in `CanvasController.php`.
- Phase 7 focused activity, notification, and review-decision regression — passed: 21 tests, 234 assertions; the final review-decision file passed with 13 tests, 137 assertions after the atomic rollback case was added.
- `php artisan test` — passed after Phase 7 review activity/notification work: 307 tests, 1,747 assertions.
- Phase 7 activity migration fresh, rollback, and reapply — passed on isolated SQLite; local MySQL migration applied successfully and reports batch 5.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed.
- `npm run test:e2e:realtime` — passed: 4 Chromium tests after the activity migration and owner notification integration.
- Targeted Phase 7 Pint and targeted `git diff --check` passed. Full `./vendor/bin/pint --test` still fails only on preserved pre-existing formatting in `platform/app/Http/Controllers/Canvases/CanvasController.php`.
- Second Phase 7 focused guest/reopen activity and notification suite — passed: 16 tests, 127 assertions.
- `php artisan test` — passed after guest comment and reopen activity/notification integration: 314 tests, 1,808 assertions.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed; no visual frontend source was changed in this slice.
- `npm run test:e2e:realtime` — passed: 4 Chromium tests covering comments, review lifecycle including reopen, reconnect, revocation, and the invited guest journey.
- Targeted Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved pre-existing `CanvasController.php` formatting.
- Fourth Phase 7 focused activity/telemetry suite — passed: 20 tests, 147 assertions including the cross-workspace domain-action case.
- `php artisan test` — passed after the fourth Phase 7 slice: 326 tests, 1,915 assertions.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed; no visual frontend source changed.
- `npm run test:e2e:realtime` — passed: 4 Chromium tests.
- Targeted Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved pre-existing formatting in `platform/app/Http/Controllers/Canvases/CanvasController.php`.
- Fifth Phase 7 workspace-search suite — passed: 11 tests, 59 assertions.
- `php artisan test` — passed after search hardening: 331 tests, 1,952 assertions.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed; no frontend source changed.
- Targeted search Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved pre-existing formatting in `platform/app/Http/Controllers/Canvases/CanvasController.php`.
- Sixth Phase 7 analytics/search focused suite — passed: 25 tests, 122 assertions.
- `php artisan test` — passed after privacy-safe analytics: 345 tests, 2,017 assertions.
- Analytics migration fresh, rollback, and reapply passed on isolated SQLite. The first local MySQL attempt exposed incompatible dual `TIMESTAMP` behavior; changing both retention fields to portable `DATETIME` passed SQLite again and applied locally as batch 7.
- `php artisan schedule:list` — passed and lists daily `canvascue:analytics-prune` alongside reminder and digest schedules.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed; no frontend source changed.
- Targeted analytics Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved pre-existing formatting in `platform/app/Http/Controllers/Canvases/CanvasController.php`.
- Seventh Phase 7 analytics instrumentation and related regression suite — passed: 59 tests, 439 assertions.
- `php artisan test` — passed after full analytics instrumentation: 349 tests, 2,088 assertions.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed; no frontend source changed.
- Targeted instrumentation Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved pre-existing formatting in `platform/app/Http/Controllers/Canvases/CanvasController.php`.
- Eighth Phase 7 accessibility baseline: `npm run test:e2e:a11y` built successfully; the keyboard workflow passed, while the axe compliance gate failed as designed with 3 critical profile-settings occurrences and 28 serious contrast occurrences across dashboard, activity, notifications, profile settings, and review. Login had no critical or serious finding.
- The accessibility run covers WCAG 2.2 AA tags and attaches per-page axe JSON. The deterministic cross-origin target iframe is excluded; CanvasCue-owned review chrome remains audited.
- Post-harness regression: `php artisan test` passed with 349 tests and 2,088 assertions; targeted Prettier, `npm run format:check`, `npx tsc --noEmit`, targeted `git diff --check`, and `npm run test:e2e:realtime` all passed. The realtime suite passed all 4 Chromium journeys after the shared Playwright configuration change.
- `npm audit --omit=dev --audit-level=high` reports 14 unresolved dependency findings (2 critical, 7 high, 4 moderate, 1 low) in the existing dependency graph. No automatic dependency upgrades were applied because that would exceed the accessibility-test scope.
- Ninth Phase 7 accessibility remediation: the profile avatar input is associated with its existing visible label, and the two notification switches and two frequency selectors now have distinct programmatic names. The change is semantic only and does not alter rendered layout, styling, color, or visible content.
- Post-remediation axe run reports zero critical findings. The compliance gate remains intentionally red for 28 serious contrast occurrences; keyboard verification still passes.
- Final `npm run test:e2e:a11y` after adding the semantic regression case: 2 tests passed (keyboard workflow and named profile controls); the aggregate axe test failed only for the 28 known serious contrast occurrences. `npm run format:check`, targeted Prettier, `npx tsc --noEmit`, `npm run build`, and targeted `git diff --check` passed.
- Tenth Phase 7 accessibility remediation: all 28 serious contrast occurrences were cleared by darkening shared muted text, generated avatar backgrounds, dashboard/card metadata, activity/notification text, empty-state copy, inactive review-mode text, and the green Finish review action. Layout, spacing, controls, and behavior are unchanged.
- Final rebuilt `npm run test:e2e:a11y` passed all 3 Chromium tests: zero critical/serious axe findings across login, dashboard, activity, notifications, profile settings, and review; command-palette/review keyboard behavior passed; profile-control names passed.
- Post-contrast regression: targeted Prettier, `npm run format:check`, `npx tsc --noEmit`, production Vite build, targeted `git diff --check`, and `npm run test:e2e:realtime` passed. The realtime suite retained all 4 comment, reconnect, revocation, and guest approval journeys.
- Eleventh Phase 7 accessibility verification/remediation: added browser checks for 320px reflow, 200% text resizing, visible focus, and reduced-motion. Initial checks correctly exposed an 8px mobile review overflow, a missing review-toggle focus indicator, and unbounded interface transitions; 200% text resizing already passed.
- The review comments panel is now viewport-bounded, the review footer becomes a compact two-row layout below the `sm` breakpoint, the mode toggle has a focus-visible ring, and reduced-motion preference globally suppresses nonessential animation/transition duration. Desktop review structure and behavior are unchanged.
- Final rebuilt `npm run test:e2e:a11y` passed all 7 Chromium checks. A 320x800 screenshot inspection confirmed the review footer shows Browse/Comment, comments, and Finish review without clipping or horizontal overflow.
- Post-reflow regression: targeted Prettier, `npm run format:check`, `npx tsc --noEmit`, production build, targeted `git diff --check`, and `npm run test:e2e:realtime` passed; all 4 realtime journeys remain green.
- Browser-automation audit of the Phase 3-6 commenting chain: authenticated owner reproduction on existing canvas `annual-update-26` confirmed the comment overlay is visible but computes to `pointer-events: none`; the iframe is returned by `elementFromPoint`, clicking creates no draft form, and no comment was persisted.
- The Phase 3 overlay event defect was repaired without altering markup or visible styling: the Comment-mode layer now accepts pointer events, while Browse mode continues to expose the iframe directly.
- The deterministic Laravel review browser test now clicks the overlay, opens the existing composer, submits an anchored comment through the production route, and observes the comment counter update; 2 Chromium tests passed.
- The realtime member journey no longer uses the hidden testing API for comment creation. It now toggles Comment mode, clicks the overlay, fills/submits the existing composer, and verifies delivery in the second reviewer browser. The guest journey uses the same overlay interaction.
- Final `npm run test:e2e:realtime` passed all 4 Chromium journeys: member UI comment delivery plus finish/reopen, reconnect/resync, membership revocation, and guest unlock/comment/approval/revocation.
- Final `npm run test:e2e:a11y` rebuilt production assets and passed all 7 Chromium checks. `npm run format:check`, `npx tsc --noEmit`, production build, and targeted `git diff --check` passed.
- Comment-mode scrolling was repaired without a visual change. Cooperative targets continue receiving `scroll:by`; non-cooperative cross-origin targets briefly receive native wheel/trackpad input directly, after which the comment overlay automatically reactivates.
- Post-scroll regression passed: targeted Prettier, `npm run format:check`, `npx tsc --noEmit`, and both Laravel review Chromium tests.
- The temporary member wheel-pass-through was superseded for checked public websites by the existing controlled proxy/bridge path. Browse mode retains the direct target iframe; Comment mode uses the sandboxed proxy, lets the proxied document scroll natively, and receives element/word click anchors from the injected bridge.
- The proxy iframe is remounted when the compatibility layer changes so the direct iframe's `allow-same-origin` sandbox capability cannot carry into the proxy navigation. Manual Chromium verified the proxy sandbox is `allow-scripts allow-forms allow-popups` and its message origin is opaque (`null`).
- Proxy bridge initialization now has an explicit request/ready handshake, preventing a load/listener race. Connected bridge frames receive pointer input directly, while the existing parent composer explicitly remains interactive.
- Proxy/Canvas feature regression: 15 tests passed with 169 assertions. Laravel review E2E: 2 passed. Realtime member/guest E2E: 4 passed. Accessibility E2E: 7 passed. Targeted Pint, Prettier, TypeScript, standard production build, and targeted diff checks passed.
- Follow-up proxy asset repair: the opaque proxy iframe could not carry the workspace session, so rewritten CSS/image/script requests redirected to login and rendered unstyled HTML. Rewritten resources now use one-hour signed URLs on a signed, rate-limited route outside session authentication. Unsigned requests remain forbidden and every fetch still passes URL/redirect/IP validation.
- Final proxy/resource regression: 20 tests passed with 178 assertions; targeted Pint and diff checks passed.
- No migration was added in this slice; all migrations through `2026_08_08_150000_add_guest_identity_to_activities_table` remain applied locally.
- Third Phase 7 notification scheduling suite — passed: 12 focused tests, 59 assertions; the dedicated scheduling file has 6 tests covering mode normalization, secure unknown-value defaults, daily/30-minute due selection, privacy, authorization, checkpoints, deadline delivery, and cancellation.
- `php artisan test` — passed after notification scheduling: 320 tests, 1,844 assertions.
- Notification delivery migration fresh, rollback, and reapply — passed on isolated SQLite; local MySQL migration applied successfully as batch 6.
- `php artisan schedule:list` — passed and lists reminders every minute plus digests every 30 minutes.
- `npm run format:check`, `npx tsc --noEmit`, and `npm run build` — passed; no visual frontend source changed.
- `npm run test:e2e:realtime` — passed: 4 Chromium tests.
- Targeted Pint and targeted `git diff --check` passed. Full Pint still reports only the preserved pre-existing `CanvasController.php` formatting.

## Manual checks

- Read the full development plan, all accepted ADRs, the existing handoff, channel registration, comment actions/events, policies, models, and current tests.
- Confirmed the review-page edit is limited to event subscriptions and connection-state handling; no JSX layout, CSS, or visible presentation changed.
- Confirmed the channel handlers use public identifiers and existing server-side policies.
- Confirmed all event dispatch call sites use the new model-derived routing contract.
- Confirmed Reverb 1.10.2 does not implement the Pusher `pusher:signin` event; CanvasCue now uses Reverb-supported presence membership rather than the unsupported global sign-in flow.
- Confirmed project and workspace revocation paths call Reverb's user-connection termination API with public ULIDs.
- Confirmed the realtime E2E suite leaves zero `Realtime E2E` workspaces or users after completion.
- Confirmed the guest response body does not contain team-only thread/reply text, internal label names, or email-derived aliases.
- Confirmed authenticated outsiders cannot gain the member serializer merely by logging in before opening a public project.
- Confirmed the migration preserves existing data through a `public` default and rolls back cleanly.
- Confirmed raw guest browser tokens are not written to the database or server session.
- Confirmed guest author names serialize correctly for threads and replies.
- Confirmed a second canvas token/identity cannot reply to the first canvas thread.
- Confirmed password-locked and revoked links fail before persistence.
- Confirmed paused, expired-deadline, and finished reviews reject guest writes while member writes remain on member authorization rules.
- Confirmed queued invitation content contains the raw guest URL while the database stores only its SHA-256 token hash.
- Confirmed acceptance is recorded only after password unlock and the invitation email is bound to the guest identity.
- Confirmed the guest serializer now supplies version data required by the shared review page without exposing team directories.
- Confirmed the four-test Playwright suite self-cleans its realtime workspaces, users, invitations, guest identities, comments, and canvases.
- Confirmed approve/request-changes outcomes are version-scoped and selected-version payloads cannot mix history from another review round.
- Confirmed notes are trimmed, bounded, and rendered as ordinary escaped JSON/React text rather than rich HTML.
- Confirmed removed member/guest actors can become null without deleting the historical decision.
- Confirmed no email address is present in guest decision history.
- Confirmed member and guest review decisions display the correct actor name in existing activity data without exposing guest email or the decision note.
- Confirmed a different authorized reviewer notifies the canvas owner, while self-decisions and the existing `replies` preference suppress that notification.
- Confirmed notification transport failure leaves the committed decision, activity, and finished state intact; activity persistence failure rolls all three back.
- Confirmed no JSX structure, CSS, layout, or visible control changed in this Phase 7 slice.
- Confirmed guest-created threads and replies generate two guest-attributed activity records and two safe owner notifications without comment bodies or guest email.
- Confirmed `replies` preference suppresses guest new-thread notification but accepts the subsequent guest reply notification.
- Confirmed removed owners and another canvas's owner receive no guest feedback notification or activity.
- Confirmed audit storage failure rolls back guest feedback and review reopen, while notification failure leaves committed feedback and activity intact.
- Confirmed duplicate reopen does not append duplicate activity and all recipient checks use current canvas authorization.
- Confirmed this second Phase 7 slice changed no React component, JSX, CSS, layout, control, or frontend type.
- Confirmed real digest content is derived only from safe labels and excludes comment bodies, guest emails, and notifications from canvases the user can no longer view.
- Confirmed immediate review completion adds mail, muted review completion retains database delivery without mail, and due digest users are the only users queued.
- Confirmed successful digest delivery advances its cutoff and a second run does not resend the same notifications.
- Confirmed removed reminder creators and muted registered recipients cause terminal cancellation without email.
- Confirmed reminder response/link identifiers are public ULIDs and scheduler output contains no recipient email.
- Confirmed this third Phase 7 slice changed no React component, JSX, CSS, layout, control, or frontend type.
- Confirmed invitation audit payloads omit recipient email, invitation message, raw token, and token hash; repeated acceptance/revocation does not append duplicate activity.
- Confirmed reminder audit payloads contain counts/public ULIDs only and omit all recipient addresses.
- Confirmed delivery failure telemetry contains public ULIDs and exception class only, excluding exception messages, emails, bodies, internal IDs, and arbitrary context.
- Confirmed canvas detail/version/deadline/move activities are metadata-only and their mutations are atomic with audit persistence.
- Confirmed this fourth Phase 7 slice changed no React component, JSX, CSS, layout, visual control, or frontend type.
- Confirmed a workspace owner without explicit restricted-project membership cannot discover the restricted project, its canvas title, or matching comment text; all three appear only after current project membership is granted.
- Confirmed exact-name matches precede prefixes, prefixes precede substring matches, and page ordering remains deterministic.
- Confirmed `%`, `_`, and the escape character do not expand the result set, and overlong queries/pages are rejected before database work.
- Confirmed member search responses omit email, role, internal user/workspace/membership IDs, and normalized canvas URLs.
- Confirmed this fifth Phase 7 slice changed no React component, JSX, CSS, layout, visual control, or frontend type.
- Confirmed analytics remains empty under default configuration and the workspace privacy override suppresses recording even when globally enabled.
- Confirmed search analytics persists only result count, page, page size, and a boolean continuation flag; the searched phrase, matching record identifiers, user identity, and workspace public ULID are absent from serialized event data.
- Confirmed eight sensitive/identifying property classes are rejected: body, email, token, raw URL, sequential ID, public target ID, IP address, and user agent.
- Confirmed cross-tenant recording is rejected, retention values above 365 days are clamped, and pruning leaves future events intact.
- Confirmed the database schema omits actor, guest, email, IP, user-agent, session, and URL columns, while internal tenant IDs are hidden from model serialization.
- Confirmed this sixth Phase 7 slice changed no React component, JSX, CSS, layout, visual control, or frontend type.
- Confirmed canvas creation analytics excludes the title, source URL, normalized URL, project/canvas identifiers, and creator identity.
- Confirmed member and guest thread/reply analytics contains exactly `actor_type`, excluding anchors, route/title data, bodies, emails, browser token hashes, and public identifiers.
- Confirmed member and guest review analytics contains exactly `actor_type` plus approved/changes-requested outcome, excluding the decision note and all decision/canvas/version/actor identifiers.
- Confirmed forced analytics exceptions leave committed canvases, threads, replies, and review decisions intact and safe failure logs exclude exception messages and embedded email addresses.
- Confirmed activity-induced transaction rollback leaves no thread, comment, review decision, or analytics event behind.
- Confirmed a guest identity belonging to another workspace cannot record an event through the strict analytics boundary.
- Confirmed this seventh Phase 7 slice changed no React component, JSX, CSS, layout, visual control, or frontend type.
- Confirmed command-palette keyboard open/focus/Escape behavior and review-mode Enter/Space activation pass in Chromium.
- Confirmed the accessibility slice changed only the Playwright harness, test dependency metadata, E2E test, and documentation; no UI component, JSX, CSS, layout, color, or visible control was changed.
- Recorded the unresolved findings and remediation order in `docs/ACCESSIBILITY_AUDIT.md` instead of modifying the user's presentation.
- Confirmed the three original critical profile-settings occurrences no longer appear in axe and added focused browser assertions for the upload, switch, and frequency-control names.
- Confirmed the final production build contains the contrast changes and the complete WCAG 2.2 AA automated gate passes after rebuilding, eliminating stale-asset risk.
- Confirmed dashboard, activity, notifications, profile settings, and review have no document-level horizontal scrolling at 320 CSS pixels, and dashboard/profile retain content and controls at 200% text size.
- Confirmed reduced-motion emulation yields effectively immediate interface transitions and that primary dashboard/review controls expose visible focus indicators.
- Confirmed the current local interactive app is not running Reverb on port 8080 (browser connection refused), while the dedicated realtime test command starts Reverb and passes; local runtime startup and product UI coverage are separate gaps.
- Confirmed Comment mode captures overlay clicks and persists anchored comments through the real Inertia form, with no layout, color, spacing, typography, or visible-control change.
- Confirmed member and guest browsers both use the visible overlay/composer path in the realtime suite and the second reviewer receives the saved comment live.
- Confirmed the real `annual-update-26` Vercel iframe scrolls in Comment mode from `scrollY=0` to `scrollY=999`, then the overlay returns to `pointer-events: auto` and opens the existing anchor composer. The draft was discarded without persisting a comment.
- Confirmed the final proxy-backed `annual-update-26` flow switches from the direct Vercel URL in Browse mode to the canvas-scoped proxy in Comment mode, scrolls natively from `scrollY=0` to `scrollY=900`, reports bridge scroll state, and opens the existing composer after a proxied-page click. No comment was persisted during this check.
- Confirmed the signed-resource build on the real `annual-update-26` canvas has zero failed HTTP responses, restores the `Oswald` site font and images, and still scrolls natively from `scrollY=0` to `scrollY=800`. Visual screenshot inspection matches the styled target rather than the unstyled HTML fallback.
- Follow-up layout/loading repair: the injected proxy bridge now announces readiness immediately and again at DOM/load milestones, and the parent reapplies Comment mode whenever a ready event arrives. This avoids waiting indefinitely for third-party analytics/assets and removes the race where the proxy remained in Browse behavior.
- Bridge selection rectangles now subtract the proxied document's scroll offset before normalization. The unchanged composer automatically flips left/up near viewport edges and uses a viewport-bounded width, preventing the bottom/right clipping visible in the 17:02 screenshot.
- Exact 2048x1152 Chromium verification after a native 800px scroll placed the 338x228 composer fully inside the viewport with zero failed asset responses. The verification opened a draft only and did not submit it.
- Proxy stylesheet rewriting now resolves and signs relative `url(...)` and quoted `@import` references, while the narrowly scoped signed asset response supplies the cross-origin headers required by the opaque sandbox for fonts. The canvas HTML/API remain credentialed and do not receive wildcard CORS.
- Proxy HTML resource parsing now preserves quoted asset URLs containing spaces instead of truncating them at the first space.
- Final 2048x1152 Chromium verification on the real `annual-update-26` canvas reports `Oswald` and `BlowBrush` loaded, the body using `Oswald, sans-serif`, all 37 document images loaded, zero broken images, and a 10,400px scrollable document. Visual inspection confirms the original typography and hero artwork render in Comment mode.
- A fresh-context Browse-versus-Comment comparison measured the first 25 visible headings, paragraphs, spans, and links. Both modes produced the same 1428x888 iframe viewport, 1428x10400 document, and identical font family, size, weight, line-height, letter-spacing, and text-transform values for every sampled element (including `Oswald` and `BlowBrush`).
- Anchored-pin scroll repair: Comment mode now positions saved pins from the live bridge scroll state instead of incorrectly substituting each pin's saved scroll as the current scroll. The duplicate pin-rendering layer was removed without changing the surviving pin visuals.
- Real `annual-update-26` Chromium verification scrolled the proxy document from 999px to 1500px; each of the three pins moved exactly -501px with its page content, and only one button per thread remained in the DOM. The Laravel review Playwright regression now verifies a saved pin moves when the target fixture scrolls.
- Pin-scroll verification passed: TypeScript, production build, formatting, targeted diff check, and both Laravel review Chromium tests.
- Comment-mode wheel repair: the controlled proxy bridge now accepts bounded `scroll:by` commands, and the parent forwards wheel/trackpad deltas while the bridge is connecting instead of swallowing them behind the draft overlay. Pending deltas are retained until the proxy confirms application.
- Real `annual-update-26` Chromium verification after the target loaded applied a 700px wheel gesture as exactly 700px of document scroll; the first saved pin moved -699.98px with the target content. Proxy feature tests (6 tests, 51 assertions), TypeScript, production build, formatting, Pint, diff checks, and both Laravel review Chromium tests passed.
- Open-comment wheel repair: saved pin/thread popovers live outside the draft overlay, so their wheel events previously stopped at the pin layer. The review now holds an explicit target-frame reference and forwards wheel events from the existing saved-thread wrapper through the same bridge. On the real canvas, wheeling over the visible saved-comment article moved the proxy document from 0px to 688px. The Laravel review browser regression now covers scrolling while a saved thread card is open; both Chromium tests, TypeScript, production build, formatting, and diff checks passed.
- Final focused proxy regression passed: 12 tests, 67 assertions. Targeted Pint and `git diff --check` passed.

## Known limitations

- Extension: attachments, reactions, edits and assignment stay in CanvasCue. The Firefox manifest is untested. Web Store publishing (listing and review) is not done; only the zip is built. Live updates are 15 s polling, not Reverb. Canvas cards no longer call microlink.io (removed 2026-11-19); without a CanvasCue thumbnail they show the domain and "Preview on its way".


- On first use after installing packages, the Vite dev server optimises `pdfjs-dist` and reloads the page once. A PDF thumbnail is created at upload or the first time a manager opens the canvas. Encrypted PDFs get none and show the "PDF document" placeholder.


- Comment screenshots need a reachable public page. Sites that block headless browsers (for example Medium, HTTP 403) and login-only pages produce no screenshot. The capture is of the live page at processing time, not the reviewer's exact DOM state. `jobs/next` has no ordering or fairness between thumbnail and screenshot jobs.


- New 2026-11-18 UI: the finish-review dialog is now driven by Playwright (`realtime-collaboration.spec.ts`, `pastel-parity.spec.ts`), and `pastel-parity.spec.ts` checks the "Team only" label; toggling a thread's visibility in the browser is still only feature-tested (`tests/Feature/Comments/TeamCommentVisibilityTest.php`). A thread's visibility can be changed after creation (`review.comment-threads.visibility.update`, "Make team-only / Show to everyone" in the comment's ⋯ menu).
- Live cursors and a visible reconnect-state indicator are not implemented (optional Phase 5 enhancements). Guests do not appear in presence because they cannot join the member-only canvas channel.
- General canvas changes other than finish/reopen do not yet broadcast Phase 5 events.
- The repository still contains pre-existing uncommitted Antigravity changes and patch/reject artifacts.
- Canvases finished before this migration are not backfilled with synthetic approvals because their historical outcome and actor cannot be inferred safely.
- The guest Playwright journey covers unlock, acceptance, comment, finish, and revocation. Pause and expiry remain feature-tested rather than repeated in the browser suite.
- External client `every_30_minutes` and `once_per_day` settings currently govern whether client email is enabled but do not aggregate separate external-recipient reminders into one digest; registered users have full digest aggregation.
- Search currently uses bounded indexed-scope plus parameterized substring queries. MySQL full-text indexes remain deferred until production-like measurements justify their relevance/storage tradeoffs.
- Phase 7 automated accessibility and tested keyboard workflows now have zero critical or serious axe findings on the covered pages.
- A real VoiceOver/Safari or NVDA/Firefox assistive-technology session remains necessary before claiming WCAG conformance; automated semantics checks are only a proxy.
- Dependency audits are clean as of 2026-12-02 (see Outcome): `npm audit` in `platform/` and `services/renderer/` and `composer audit` in `platform/` all report 0. `services/mcp` and `services/browser-extension` have no dependencies. Re-run the audits before each release.
- Guest review still uses the direct/bridge-compatible target path because the current controlled proxy endpoint requires an authenticated workspace member. Guest-safe proxy authorization requires a canvas-bound, revocable guest capability rather than exposing the authenticated proxy route.
- Complex sites can still exceed the proxy MVP's URL rewriting coverage (for example dynamically imported assets or navigation). The browser-extension compatibility layer remains the required fallback rather than weakening sandbox or SSRF controls.

## Next recommended issue

Commenting smoothness (2026-12-01, implemented): all five steps from `docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md` are in place (see its §4):
- an imperative pin layer (`components/review/pin-layer.tsx`);
- a per-frame diffed bridge (`TargetBridgeScript.php`; protocol in `docs/REVIEW_TARGET_BRIDGE.md`);
- comment-mode input capture;
- an optimistic one-request save (JSON 201 + `X-Socket-ID` / `dontBroadcastToCurrentUser`);
- focus only on intent.

Tests:
- `tests/Feature/Comments/InstantCommentThreadCreateTest.php`;
- `tests/e2e/target-bridge-live.spec.ts`, which needs only the fixture server;
- `tests/e2e/review-live-pins.spec.ts`, which needs an app server: `CANVASCUE_APP_URL=http://127.0.0.1:8001` or the realtime E2E configuration.

The fixture server serves `/live-bridge-target` (real bridge) and `/live-bridge-shell`.

Running the browser suites here (all passed 2026-12-02, see Tests run and results):
- `laravel-review.spec.ts` and `pastel-parity.spec.ts` hard-code `http://127.0.0.1:8000`, which normally belongs to another local project (screenroot-erp). Run them only while 8000 is free, with CanvasCue started there temporarily (`php artisan serve --port=8000`), and stop it afterwards. They write fixtures into the dev MySQL database.
- `npm run test:e2e:realtime` needs port 8080 free (stop the dev Reverb first). Run the realtime and live-pin specs with `--workers=1`: parallel workers share one `php artisan serve` process and miss the 1 s delivery budget. The realtime build replaces `public/build`, so run `npm run build` afterwards for the dev app.

State of the plans:
- `docs/PASTEL_FUNCTIONAL_SPEC.md` §9 is finished: batches A–E done (E3 native Jira/Asana/etc. exports skipped by decision; webhooks with Zapier/Make cover them), F1/F3/F4/F5 done (ADR-009/010/011), F2 video not planned (ADR-012).
- The four items that were "next" on the `docs/PASTEL_GAP_ANALYSIS.md` list are built: outgoing webhooks (`app/Domain/Webhooks`, Settings → Integrations, "Send to webhook"), per-thread activity history (`review.comment-threads/{id}/activity`), "Only me" canvases (`is_private`), and the broken-link scanner (`app/Domain/LinkScanner`, `canvases.link-scan.*`). Check that document for anything still open before choosing new Pastel work.

Recommended next, in order:
1. ~~Review and merge the `feat/ops-readiness` PR~~ Merged 2026-12-02 (#7).
2. Before launch, work through the sign-off checklist in `docs/DEPLOYMENT_PRODUCTION.md` §6: choose hosting, create the Sentry project and off-site backup bucket, set `OPS_ALERT_EMAIL`, run the restore drill on staging and production, have a lawyer finish `docs/legal/*`, arrange an external penetration test, name the on-call owner.
3. Deferred security items in `docs/security/SECURITY_REVIEW_2026-12-02.md`: move website thumbnails off the public disk (needs a data migration), decide the move-vs-create rule, build renderer thumbnail assets server-side, shorten proxy host lifetime, stop exposing the internal user id, add a nonce-based script CSP.
4. Not started by user choice: load tests and an incident response plan.
5. Optional: shared anchor/bridge package for the app and extension.

Waiting on the user: Google sign-in is built and needs the user's Google OAuth credentials. Native Jira/Asana/ClickUp/Monday/Trello exports were skipped by decision; revisit only if a team asks for one.

## Required handoff format

Future updates must preserve this structure and report exact commands and results. Do not mark a phase complete without its acceptance criteria, authorization tests, documentation, and required checks.
