# CanvasCue vs Pastel: gap analysis

**Date:** 2026-11-19
**Method:** Read-only walkthrough of Pastel (usepastel.com) in a logged-in Free-plan account, compared with the CanvasCue code on `feat/review-ux-guest-access-separate-origin-proxy`. Nothing was created, sent or changed in Pastel. Pastel behaviour is described in our own words; per `AGENTS.md`, nothing here is a licence to copy Pastel's code, text, branding or assets.

**Priority key**
- **P1:** visible gap or broken promise in the current UI; do next.
- **P2:** important for parity.
- **P3:** polish, or depends on a business decision.

---

## 1. Summary

| # | Gap | Pastel | CanvasCue today | Priority |
|---|---|---|---|---|
| 1 | In-place text suggestions | Edit the page's text directly; save as a suggestion | ✅ Done 2026-11-19 (live preview on the page; old/new text in the thread) | — |
| 2 | Bulk actions on comments | Select many, then change status / assign / visibility / delete | ✅ Done 2026-11-19 | — |
| 3 | "Previously viewed" in Share | Lists who opened the canvas and when | ✅ Done 2026-11-19 | — |
| 4 | Asset-download permission | Team setting controls whether guests can download files | ✅ Done 2026-11-19 (enforced; Download original button) | — |
| 5 | AI agent connections (MCP/CLI) | Claude, ChatGPT/Codex, Cursor and other agents read comments and resolve them | ✅ Done 2026-11-19 (ADR-008; `services/mcp`) | — |
| 6 | Personal access tokens + public API | Tokens for API, MCP and CLI, revocable in settings | ✅ Done 2026-11-19 (Settings → Integrations; `/api/v1`) | — |
| 7 | Export integrations | Asana, ClickUp, Jira, Monday, Trello, Webhook, Zapier | ✅ Webhooks done 2026-11-19 (signed, retried, delivery log; works with Zapier/Make). Native Jira/Asana/ClickUp/Monday/Trello not built | P2 |
| 8 | Per-thread activity history | Thread shows who created it and every status/assignment change | ✅ Done 2026-11-19 | — |
| 9 | "Copy as prompt" | Copies a comment with page and element context for AI coding tools | ✅ Done 2026-11-19 | — |
| 10 | Broken-link scanner | Scans the site, lists links returning 404 with their location, and lets you suggest the correct URL | ✅ Done 2026-11-19 (sidebar footer, fix creates a pinned comment; see `docs/WEBHOOKS.md`) | — |
| 11 | Sub-projects | Nested projects ("Add sub-project") | ✅ Done 2026-11-19 (max 3 levels) | — |
| 12 | "Only me" canvas access | Only me / Only my team / Anyone with the link | ✅ Done 2026-11-19 | — |
| 13 | Proactive reviewer nudge | Toast on the review page: waiting on N reviewers, with a link to Next Steps | ✅ Done 2026-11-19 | — |
| 14 | Sign in with Google | Real Google sign-in | ✅ Done 2026-11-19 (own OAuth + PKCE, no package; needs `GOOGLE_CLIENT_ID/SECRET`; see `docs/GOOGLE_SIGN_IN.md`) | — |
| 15 | Version naming + confirm | "New version" asks to confirm and takes an optional name | Creates an unnamed version immediately | P3 |
| 16 | Plan limits, upgrade, billing | Limit dialog listing active canvases; plans, card, invoices, coupons | Quota enforced with a plain validation error; no billing | P3 (decision) |
| 17 | Card menu keyboard shortcuts | S settings, M move, A archive, ⌘⌫ delete | Menu without shortcuts | P3 |
| 18 | Refresh thumbnail | Refresh button on the thumbnail in Canvas settings | Thumbnail only made at creation | P3 |

---

## 2. Already at parity (no action needed)

- **Dashboard:** recent projects, canvas cards with copy-link, share and more menu, project sidebar with sort, Archive, New activity, ⌘K search.
- **Canvas settings:** name, URL (comments follow a URL change), owner, notifications.
- **Share dialog:** email invites with a personal message, copy link, link access, password, pause commenting, deadline and reminders.
- **Review screen:**
  - Browse/Comment toggle, device toggle, versions, Share.
  - Comment composer with labels, emoji, visibility (Everyone/Team) and attachments.
  - Element highlight while commenting; pins with status colours.
  - Sidebar with search, status chips, sort, filter, current-page toggle, grouping by page.
  - Thread detail with status, assignee, "Comment left on" with screenshot, browser/OS/viewport, labels and replies.
  - New activity and Next steps tabs.
- **Export:** CSV and PDF.
- **Profile:** avatar, name, email, password, your own and client email notifications.
- **Team:** members, invites, roles.
- **Beyond Pastel:** self-hosted; image and PDF canvases; Chrome extension with extension-only intranet canvases; realtime collaboration (Reverb); separate-origin review proxy.

---

## 3. Detail and suggested approach

### 3.1 In-place text suggestions (P1)

**Pastel:**
- Clicking a text element in Comment mode highlights it and offers "Suggest text changes".
- The element becomes editable directly on the page.
- A small floating bar offers Save suggested changes / Cancel and the visibility (Everyone / Team).

**CanvasCue:** the composer's "Suggest text changes" button is just a second submit button. This is misleading, so it should be fixed or hidden now.

**Approach:**
- **Bridge:** add `suggest:start` and `suggest:commit` messages. The bridge makes only the clicked element `contenteditable`, plain text only, and returns the before and after text.
- **Model:** store a `suggestion` on the comment (`original_text`, `suggested_text`, element selector).
- **Sidebar:** render it as a diff, with "Copy new text".
- **Security:** never inject HTML, and limit the length.

### 3.2 Bulk actions (P1)

**Pastel:** a selection mode in the sidebar lets you pick comments, then change status, assign someone, set visibility, or delete.

**Approach:**
- Add a checkbox mode to `review-sidebar.tsx`.
- Add `POST canvases/{canvas}/comment-threads/bulk` with an `action` and a list of thread ids, at most 200.
- Authorize each thread individually and run it in one transaction.
- Record activity and broadcast IDs only.
- Add a cross-workspace negative test.

### 3.3 "Previously viewed" (P1)

**CanvasCue today:** `share-modal.tsx` renders a viewers list, but `DashboardController` always passes `'viewers' => []`.

**Approach:**
- Add a `canvas_views` table: canvas, user or guest identity, `last_viewed_at`.
- Upsert it when the review page loads, throttled to once per 5 minutes per viewer.
- Show it to people who can manage the canvas.
- Never show guest emails to guests.

### 3.4 Asset-download permission (P1)

**CanvasCue today:** `AccountController` saves `asset_downloads_enabled`, but nothing checks it.

**Approach:** enforce it in `GuestAccessController::downloadAttachment` and the guest image/PDF asset route, which should return 403 when disabled. Add tests.

### 3.5 AI agent connections (P1) and personal access tokens (P2)

**Pastel:**
- Lets you connect Claude, ChatGPT/Codex, Cursor or another agent through a CLI or MCP server.
- The agent can list open comments, see the pinned element and attached images, make the code change, and mark the comment resolved.
- It acts only when you run it.
- Agents use access tokens, which you can revoke in Integrations settings.

**Approach:**
- **Tokens:** generalise the extension tokens into personal access tokens with scopes, e.g. `comments:read`, `comments:write`, `canvases:read`. Keep hashing, expiry and revocation, and add a Settings → Integrations page.
- **MCP server:** a small one in `services/mcp` (Node/TS) wrapping `/api/v1`, with tools like:
  - `list_canvases`
  - `list_open_comments`
  - `get_comment` (anchor, selector, screenshot URL)
  - `reply`
  - `set_status`
- **Docs:** add the API to `docs/openapi.yaml`.
- **Process:** needs an ADR (new service).

### 3.6 Export integrations (P2)

**Pastel:** Asana, ClickUp, Jira, Monday, Trello, Webhook and Zapier, on paid plans.

**Approach:** build **outgoing webhooks** first, since every other integration builds on them:
- Signed HMAC payload with retries.
- Events: thread created, status changed, approved.

Then add Zapier, then one-click "Create Jira/Asana issue" from a thread. Each issue should carry the comment text, page, screenshot and a deep link. Store integration secrets encrypted.

### 3.7 Per-thread activity history (P2)

**Pastel:** a collapsible Activity section in the thread lists events with relative times.

**Approach:** activities already record thread events. Add `GET review/comment-threads/{thread}/activity`, authorized like the thread, and a collapsible section in `ThreadDetail`.

### 3.8 "Copy as prompt" (P2)

**Pastel:** the thread "…" menu copies the comment as a ready-made prompt for an AI coding tool.

**Approach:** client-side only. Build markdown with the page path, selector, viewport, comment and replies, and screenshot link, then copy it to the clipboard.

### 3.9 Broken-link scanner (P2)

**Pastel:**
- The sidebar footer shows "Found N issues · Fix N broken links".
- The dialog lists each broken link with its text and status (e.g. 404), shows where it is on a screenshot, and offers Visit link and a field for the correct URL.

**Built 2026-11-19:** server-side instead of a renderer job (`ScanCanvasLinks`, `ExtractPageLinks`): links are read from the server-fetched HTML. See `docs/WEBHOOKS.md`.

**Original approach:**
- Add a renderer job type `link_check`.
- The renderer collects `<a href>` values on the canvas's pages, and the server checks them with `TargetHttpClient`. That keeps the SSRF rules, uses HEAD then GET, rate-limits, and checks same-site links only by default.
- Results go into a `link_issues` table.
- "Fix" creates a comment with a suggested URL.
- Never fetch extension-only canvases.

### 3.10 Sub-projects (P2)

**CanvasCue today:** "New sub-project" in `projects/show.tsx` has an empty handler, and the sidebar has an "Add sub-project" button.

**Approach:**
- Add a nullable `projects.parent_project_id`, same workspace only, with a maximum depth of 3 and no cycles.
- Show it as a tree in the sidebar and breadcrumbs.
- Policies inherit from the parent.
- Until this is built, **hide the stub buttons**.

### 3.11 "Only me" access (P2)

**Pastel:** canvas access can be Only me, Only my team, or Anyone with the link.

**Approach:** add a canvas-level `private` flag, visible to its owner and workspace admins only. Enforce it in `CanvasPolicy::view`, search, the dashboard and the extension API. Add negative tests.

### 3.12 Reviewer nudge (P2)

**Pastel:** on opening the review page, a dismissible toast says how many reviewers haven't left feedback, with a link to Next Steps.

**Approach:** use the existing `BuildNextSteps` data. Show the toast to managers only, at most once per session per canvas.

### 3.13 Sign in with Google (P2)

**CanvasCue today:** a profile toggle (`google_sign_in_enabled`) with no OAuth behind it.

**Approach:** Laravel Socialite, a new Composer package that needs approval. Link accounts by verified email. Otherwise **hide the toggle**.

### 3.14 Smaller items (P3)

- **Version name and confirm:** add an optional `canvas_versions.name`, and a confirm dialog that says older versions stay available.
- **Card menu shortcuts:** S, M, A, ⌘⌫ while a card is focused or hovered.
- **Refresh thumbnail:** a button in Canvas settings that re-queues the thumbnail job.
- **Plan limits and billing:** CanvasCue is self-hosted. Decide whether to offer plans at all. If yes, add a limit dialog listing active canvases with Archive/Upgrade, then a billing provider (Stripe) and invoices.

---

## 4. Half-built items found in CanvasCue (fixed 2026-11-19)

These showed UI that didn't work. All five are now resolved:

1. **"Suggest text changes": built (P1 gap #1 closed).**
   - On plain text elements the composer offers "Suggest text changes". The editor is prefilled with the element's full text (bridge `editableText`, ≤ 2,000 characters).
   - While you type, the page shows the new text in place via bridge `suggest:preview`. It is plain text only, outlined, and restored on cancel or send.
   - The comment stores `metadata.suggestion {original, suggested}`, and the note is optional.
   - The thread shows old text struck through, new text highlighted, and "Copy new text". Members and guests can both suggest.
2. **Sub-projects: built (gap #11 closed).**
   - `projects.parent_project_id`, same workspace, max 3 levels. New sub-projects inherit the parent's visibility and restricted members.
   - The sidebar shows a tree, the project page has breadcrumbs and a "Sub-projects" list, and both "Add sub-project" entry points work.
3. **"Sign in with Google": toggle hidden** until real Google OAuth exists (gap #14 still open; needs Socialite and the user's Google OAuth credentials).
4. **Asset downloads: enforced (P1 gap #4 closed).**
   - Image/PDF canvases have "Download original": in the export menu for members, and as a footer button for guests when allowed.
   - The guest download URL returns 403 when the workspace setting is off. Viewing still works.
   - Only owners and admins can change the setting (previously any member could).
5. **"Previously viewed": built (P1 gap #3 closed).** `canvas_views` records member and guest visits to the review page (at most every 5 minutes). The Share dialog loads the list from `GET canvases/{canvas}/viewers`, managers only, with public ids only.

Also fixed while doing this:
- **Dashboard 500:** the dashboard crashed for workspaces with a restricted project that had members (wrong eager load).
- **Restricted projects shown to everyone:** the dashboard listed restricted projects, and their canvases, to every workspace member. It now checks project access.

## 5. Recommended order

1. ~~Fix or hide the half-built items (§4)~~ (done 2026-11-19).
2. ~~Bulk actions~~ (done 2026-11-19).
3. **In-place text suggestions.**
4. **Per-thread activity and "Copy as prompt".**
5. **Outgoing webhooks**, then personal access tokens and the MCP server for AI agents (needs an ADR).
6. **Sub-projects and "Only me" access.**
7. **Broken-link scanner.**
8. **Jira/Asana/Zapier integrations.**
9. **P3 polish; billing only after a business decision.**
