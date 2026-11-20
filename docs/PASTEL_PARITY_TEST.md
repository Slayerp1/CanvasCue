# Pastel parity test

**Date:** 2026-11-19
**How:** Pastel was walked through read-only in a logged-in account. Each behaviour is a browser test in `platform/tests/e2e/pastel-parity.spec.ts`; features CanvasCue lacks are `test.fixme` ("GAP:"), so the report lists them.

```bash
# from platform/, with the dev server on http://127.0.0.1:8000
npx playwright test tests/e2e/pastel-parity.spec.ts --reporter=list
```

**Result:** 30 passed, 3 pending (gaps below), as of 2026-11-20. See also `docs/PASTEL_GAP_ANALYSIS.md`.

## Dashboard

| Pastel behaviour | CanvasCue | Test |
|---|---|---|
| Home with recent projects and canvases; New canvas → Website or PDF / Images | ✅ | passes |
| Card hover actions: copy link, share, more (settings, move, archive, delete, with keyboard shortcuts) | ✅ | passes |
| Sidebar: Home, New activity, Archive, Search (⌘K), projects with sort, add and sub-projects | ✅ | passes |
| Canvas settings: name, URL (comments follow), ownership, notifications | ✅ | passes |
| Multi-image canvas: upload several images, flip between them, add more | ✅ | passes |
| Refresh the preview from canvas settings | ✅ (added 2026-11-19) | passes |
| Plan-limit dialog with upgrade | ➖ Not applicable: self-hosted, no plans | pending |

## Sharing

| Pastel behaviour | CanvasCue | Test |
|---|---|---|
| Invite by email with a personal message, copy link, "Previously viewed" | ✅ | passes |
| Access: Only me / Only my team / Anyone with the link; password; pause commenting; deadline and reminders | ✅ ("Only me" made real 2026-11-19) | passes |
| Guests open the link and comment | ✅ | passes |

## Review screen

| Pastel behaviour | CanvasCue | Test |
|---|---|---|
| Footer: comments, device preview, versions, Browse/Comment, share, export (CSV/PDF) | ✅ | passes |
| Responsive preview: phone/tablet, exact width, Pastel's device list (iPhone 5 … iPad Pro 11"), drag to resize with a device label, ruler and snapping | ✅ (added 2026-11-19; matched 2026-11-19) | passes |
| Comment-mode cursor; composer with labels, emoji, visibility, attachments | ✅ (own cursor design) | passes |
| Status-coloured pins; sidebar search, status chips, sort, filter, current page only, page groups | ✅ | passes |
| Sidebar tabs: comments, new activity, next steps | ✅ | passes |
| Thread: N of M, status, assignee, "Comment left on" with screenshot, labels, activity, copy as prompt, replies | ✅ | passes |
| Bulk actions: status, assign, visibility, delete | ✅ | passes |
| New version with confirmation and optional name; versions menu; compare | ✅ (naming added 2026-11-19) | passes |
| Older versions are replies-only; rename and delete versions; approvals reset per round | ✅ (added 2026-11-20) | passes |
| "Waiting on N reviewers" reminder linking to Next steps | ✅ (added 2026-11-19) | passes |
| Next steps: approval count, clickable suggestions (site issues, nudge, deadline/password via Share) | ✅ (added 2026-11-20) | passes |
| Suggest text changes in place on the page | ✅ | covered by `TextSuggestionTest` and a browser probe |
| Keyboard shortcuts (Alt+C, J/K, R, Esc, ?); filter by assignee or Unassigned; preview follows the selected comment's viewport | ✅ (added 2026-11-20) | passes |
| Broken-link scanner ("Found N issues · Fix broken links") | ✅ (added 2026-11-19; server-side, SSRF-safe) | passes; detail in `LinkScanTest` |

## Settings and integrations

| Pastel behaviour | CanvasCue | Test |
|---|---|---|
| Profile: avatar, name, email, password, notifications | ✅ | passes |
| Team: members, invites, asset-download setting | ✅ | passes |
| Integrations: AI agents (Claude, Cursor, Codex, other), access tokens | ✅ | passes |
| Webhooks (signed, retried, delivery log; Zapier/Make via catch hooks) | ✅ (added 2026-11-19) | passes; detail in `WebhookTest` |
| Native export to Jira, Asana, ClickUp, Monday, Trello | ❌ Gap (needs each service's OAuth app) | pending |
| Sign in with Google | ✅ (added 2026-11-19; active once `GOOGLE_CLIENT_ID/SECRET` are set) | passes; flow in `GoogleSignInTest` |
| Billing (plans, card, invoices) | ➖ Not applicable: self-hosted | pending |
