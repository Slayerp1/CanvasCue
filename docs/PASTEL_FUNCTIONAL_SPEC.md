# Pastel functional spec and CanvasCue status

**Date:** 2026-11-20

**Sources:**
- A read-only walkthrough of a logged-in Pastel account. Nothing was created, sent or changed: no comment was posted, and one opened draft was discarded.
- Pastel's public help centre (help.usepastel.com), its plans page and its API docs.

**Writing rule:** everything here is described in our own words. Implement it CanvasCue's way, and never copy Pastel's code, text or assets (see AGENTS.md).

**Related docs:**
- `docs/PASTEL_GAP_ANALYSIS.md`: the first gap list, now mostly done.
- `docs/PASTEL_PARITY_TEST.md`: the browser parity suite.

**Legend:** ✅ CanvasCue has it · 🟡 partial · ❌ missing · ➖ not applicable (self-hosted) · ⭐ CanvasCue goes further.

---

## 1. Canvas types

| Pastel behaviour | CanvasCue |
|---|---|
| **Website from a URL.** It loads live through Pastel's proxy, so changes on the site show up without re-capturing. | ✅ Separate-origin proxy, falling back to a direct iframe. |
| **Quick create** with a bookmarklet, or by putting a URL prefix (`…/on/<url>`) in front of any address. | ✅ Added 2026-11-20: `/on?url=…` and `/on/<address>` open a confirmation page that offers existing canvases for the address; the bookmarklet is in Settings → Integrations. |
| **Images:** PNG, JPG, animated GIF. One canvas can hold **several images**, which can be added, reordered or replaced; replacing an image keeps its pins. | ✅ Added 2026-11-20 (ADR-009): up to 50 images per canvas, add/rename/reorder/replace/delete, and replacing keeps pins. A new version copies the image list. Images with comments can't be deleted. |
| **PDF:** "Update PDF" swaps the file and keeps comments on pages that still exist. | 🟡 A new version holds the new file; comments stay on the old version. |
| **Video** (MP4/MOV/WEBM, processed after upload). Clicking pauses the video and pins the comment at that **timestamp**; selecting a comment seeks to it. Player has speed, loop, quality and volume, plus keyboard shortcuts (space, arrows, F, M, loop). |⏭️ Not planned (user decision, 2026-11-20). See ADR-012 (rejected). |
| **Email:** forward to a personal address, upload `.eml`, or send a new version to a per-canvas address. Header fields (subject, preview text, from, to) can be commented on. | 🟡 Added 2026-11-20 (ADR-010): `.eml` upload and new versions, rendered sanitized in a sandbox without scripts, with remote images blocked for privacy. The header shows subject, sender and date (recipients are never shown). No inbound addresses. |
| **HTML / static site** uploaded by an AI agent (single file, folder or zip) via CLI or MCP. Redeploying updates the same canvas and keeps the link. | 🟡 Added 2026-11-20 (ADR-011): upload a `.zip` or `.html` in the app; a new version replaces the files and keeps the link. Served only from the isolated proxy origin, with comments anchored like a live site. No CLI/MCP deploy yet. |
| Change a canvas URL (e.g. staging → production); comments follow when only the domain changes. | ✅ |
| Canvases open in a new browser tab from the dashboard. | ➖ Design choice (CanvasCue opens in the same tab). |

## 2. Review screen

### 2.1 Frame and modes
| Pastel behaviour | CanvasCue |
|---|---|
| Browse/Comment toggle in the footer. Comment mode puts a coloured border around the frame and uses its own cursor. | ✅ |
| **Shortcuts:** Alt+C switches mode; J/K go to the previous/next comment; R resolves or unresolves; Esc closes a thread. | ✅ Added 2026-11-20, with a "?" help dialog. |
| Each comment has its own URL. Opening it navigates the site to the comment's page, opens the thread, and dims everything except the anchored element. | ✅ (`?thread=` deep link plus spotlight) |
| A pin whose element is scrolled out of view sticks to the **edge of the frame with an arrow** pointing toward it. | ✅ Added 2026-11-20. |
| Clicking text shows a "Suggest text changes" button above the composer. The change is saved as a before/after comment with "copy edited text", and is never applied to the site. | ✅ |
| Responsive view: phone/tablet toggle, width in px, device list, drag to resize with snapping. | ✅ (matched 2026-11-19) |
| **Selecting a comment resizes the preview to the viewport it was left in.** | ✅ Added 2026-11-20. New comments record their preview mode; older ones switch only when phone-sized. |
| If the anchored element was removed, the comment disappears from the page but stays in the sidebar with its screenshot. If the domain no longer responds, an error shows and comments are kept. | ✅ (orphaned anchors are kept) |
| Login-protected target sites: the reviewer logs in inside the proxy in Browse mode. | ❌ by design (ADR-007: target cookies are never kept). Use the extension instead. |
| Firewalled staging sites: allowlist Pastel's published proxy IPs. | ➖ Self-hosted: the server's own IP. Worth a line in the deployment docs. |

### 2.2 Composer and threads
| Pastel behaviour | CanvasCue |
|---|---|
| The composer has labels, emoji, a visibility switch ("Seen by: Everyone / Team"), attachments and @mentions. Mentionable people are team members, people the canvas was shared with, and previous commenters. | ✅ |
| Guests give their name and email once, before their first comment. | ✅ (email optional) |
| Each comment captures browser, OS, device, screen size and a screenshot ("Comment left on"). | ✅ |
| Four statuses: Active, In progress, In review, Resolved. The author is notified on status changes. | ✅ |
| Assignee is team members only; guests can be mentioned but not assigned. The assignee gets an email. | ✅ |
| Coloured labels, managed per team. | ✅ |
| **Private comments:** the box turns yellow, the sidebar shows a "private" tag and the pin gets a yellow ring. Replies to a private comment are private. Team members can reply privately on a public comment. Visibility can be changed later from the comment's edit menu. | ✅ Single-thread "Make team-only / Show to everyone" and a yellow pin ring added 2026-11-20. |
| Emoji reactions on comments and replies. | ✅ |
| Thread "…" menu: Copy as prompt, Delete (author only). Edit/delete from each comment's menu. | ✅ |
| Thread header shows "N of M" with previous/next arrows. | ✅ |
| Per-thread activity log. | ✅ |

### 2.3 Sidebar
| Pastel behaviour | CanvasCue |
|---|---|
| Tabs: Comments, New activity (unread) and Next steps (owner only). | ✅ |
| Search by text or commenter; status chips with counts and an unread dot; sort by newest, oldest or page; group by page; "current page only". | ✅ |
| Filters: commenter, labels, **assignee / unassigned**, time. | ✅ Assignee and Unassigned added 2026-11-20. |
| Bulk select: assign, status, visibility, delete (own comments only). | ✅ |
| Broken-link footer: "Found N issues · Fix N broken links". | ✅ (added 2026-11-19) |
| Broken-link scan runs **automatically** when a canvas is created and when a page gets its first comment, and issues are **emailed**. | ✅ Added 2026-11-20. Throttled to once per 30 minutes per canvas; the owner is emailed only about newly broken links; fixed or ignored issues stay handled. |

### 2.4 Next steps (owner)
| Pastel behaviour | CanvasCue |
|---|---|
| One-line status, e.g. "0 of 10 approvals in". | ✅ Added 2026-11-20. |
| Each reviewer, with when they last opened the canvas and their decision. | ✅ |
| Suggested actions: review site issues, nudge reviewers who haven't responded, set a deadline or password. | ✅ Added 2026-11-20. Clickable; the nudge sends a "Leave feedback" email at most once an hour. |
| Canvas activity log with a count. | ✅ |

### 2.5 Footer and menus
| Pastel behaviour | CanvasCue |
|---|---|
| Footer: comments, device toggle, **New version** button, Browse/Comment, Share, avatar menu (Canvas settings, Export feedback, Profile settings, Help, Log out). | ✅ (New version sits in the versions menu) |
| "Waiting on N reviewers" toast linking to Next steps. | ✅ |
| Reviewers get **Finish review**: Approve or Request changes, with an optional note. It still works while commenting is paused. | ✅ |

## 3. Versions
| Pastel behaviour | CanvasCue |
|---|---|
| "New version" with an optional name; file canvases upload a new file. | ✅ |
| A version menu switches between versions. **Old versions take no new comments, but replies still work.** | ✅ Added 2026-11-20: a notice is shown and Comment mode is off; the server rejects new threads (`canvas_version_id` error). |
| Versions can be **renamed or deleted**. | ✅ Added 2026-11-20 (Manage versions). The latest version can't be deleted; deleting asks for confirmation with the comment count. |
| Comments don't carry over to a new version. | ✅ Same. |
| **Approvals are per version and reset on a new version.** | ✅ Added 2026-11-20: a new version reopens a finished review, and Next steps counts only the current round. |
| No side-by-side comparison. | ⭐ CanvasCue has compare. |

## 4. Sharing, guests, deadlines
| Pastel behaviour | CanvasCue |
|---|---|
| **Canvas access:** Only me / Team / Anyone with the link. The default is the link, and only the link level takes a password. | ✅ |
| **Project access:** Team / Public (with an optional password) / Private. Logged-in members skip the password. | ✅ (restricted projects) |
| **Pause commenting:** guests become read-only, team members can still comment, and guests can still finish their review. | ✅ |
| **Deadline:** pauses automatically, with a calendar icon before it and a "paused" badge after. | ✅ |
| **Reminders:** need a deadline and have a date and time. Recipients are reviewers or new emails. The **queue shows sent, pending and cancelled**. **Changing the deadline cancels its reminders.** | ✅ Added 2026-11-20. Reminder emails to outside people now carry a working guest link. |
| Invite by email with a message; copy link; "Previously viewed". | ✅ |
| **Client emails:** the owner can turn all client emails off, and a client can opt back in for one canvas. | 🟡 Account-level switch plus a per-canvas switch (Canvas settings → Notifications), and each client email has a one-click unsubscribe link. A client can't opt back in yet. |

## 5. Notifications
| Pastel behaviour | CanvasCue |
|---|---|
| Email digests at most every 30 minutes, skipping anything already seen. | ✅ |
| Per-canvas setting: all activity, or only replies and activity on my comments. | ✅ |
| Email for mentions, assignment and status changes. | ✅ |

## 6. Dashboard and workspace
| Pastel behaviour | CanvasCue |
|---|---|
| Home with recent projects and canvases; New activity; Archive; ⌘K search. | ✅ |
| ⌘K searches canvas name, URL **and creator**. | ✅ |
| Dashboard sorts by recent or name, and **filters by type and creation date**. | ✅ Type and date filters (kept in the URL). |
| **Bulk canvas actions:** select several, then move, archive or delete; unarchive in Archive. | ✅ |
| Card menu: settings, move, archive, delete, with shortcuts. | ✅ |
| **Canvas settings** has four tabs: Edit (name, URL), Ownership (transfer), Notifications, and Recapture thumbnail. | ✅ |
| Sub-projects inherit visibility and can't be more open than their parent. | ✅ (max depth 3) |
| **Archived canvas:** no new comments or replies, but **status changes and renaming still work**. | ✅ Status changes work (single and bulk); other thread edits stay blocked. |
| **Roles:** admins can do everything except billing, including transferring or editing anyone's canvases. | ✅ |

## 7. Integrations, API and AI
| Pastel behaviour | CanvasCue |
|---|---|
| **Jira, Asana, Trello and Monday:** a manual "export" of all, active, resolved or selected comments. Each issue gets the screenshot, metadata and a backlink. No two-way sync. | ⏭️ Skipped by decision (2026-11-20). Use Send to webhook with Zapier or Make. |
| **ClickUp:** manual and automatic export (task or subtask), with an optional Resolved sync one way. | ⏭️ Skipped by decision (2026-11-20). Use webhooks with Zapier or Make. |
| **Webhook:** a manual export of selected comments as a JSON POST. No signing or retries are documented. | ⭐ Automatic, signed, retried, with a delivery log, plus **Send to webhook** for selected comments (`comments.exported`). |
| **Zapier:** a "new comment" trigger. **Slack:** via Zapier only. | 🟡 Webhooks work with Zapier/Make catch hooks. |
| **MCP** over HTTP with OAuth-style approval and about 19 tools (read, reply, status, assign, create/share canvas, upload assets). | 🟡 Local stdio MCP with 5 tools and a token. |
| **CLI:** login, deploy, canvases, comments, users, labels, projects. | 🟡 List and show only; no login or deploy. |
| **Personal tokens:** one per use (API, MCP or CLI), expiring in 7 days to 1 year, shown once, revocable. | ✅ Use and expiry are chosen at creation; scopes are comments read/write. |
| Copy as prompt. | ✅ |

## 8. Plans and enterprise
| Pastel behaviour | CanvasCue |
|---|---|
| Plans: Free, Pro, Team, Enterprise; canvas and user limits; 14-day trial; read-only Free account afterwards. | ➖ Self-hosted, no plans. |
| SAML SSO (Okta, Azure AD, Google Workspace) on Enterprise. | ❌ Google sign-in exists; SAML doesn't. |
| Video storage quotas per plan. | ➖ |

---

## 9. Build plan (recommended order)

Each batch is a self-contained change with tests, in AGENTS.md order.

**Batch A: review-screen parity (small; no new dependencies)** ✅ Done 2026-11-20
1. Shortcuts that work anywhere on the review screen: Alt+C, J/K, R, Esc. They don't fire inside text fields, and a help popover lists them.
2. Sidebar filter by assignee and "Unassigned".
3. Selecting a thread switches the preview to the thread's recorded viewport (desktop, tablet or phone width), with a way to get back.
4. Edge indicators with an arrow for pins scrolled out of view; clicking one scrolls to the pin.
5. Change visibility on a single thread from its menu, with a yellow ring on team-only pins.

**Batch B: versions and approvals** ✅ Done 2026-11-20
1. Old versions: new threads are blocked (403 with code `version_closed`); replies are allowed.
2. Rename and delete a version. The latest version can't be deleted, and deleting needs confirmation and a policy check.
3. Approvals per version: a new version resets the canvas review state. Next steps and the dashboard count only the current version.

**Batch C: Next steps, reminders and the link scanner** ✅ Done 2026-11-20
1. An approval tally ("X of N approvals in").
2. Clickable suggested actions: open broken links, nudge reviewers (an email with a "Leave feedback" link, rate-limited), and set a deadline or password (opens Share).
3. Reminder queue with sent, pending and cancelled states; changing the deadline cancels pending reminders.
4. Automatic link scans when a canvas is created and when a page gets its first comment (throttled), plus an issues email for the owner.

**Batch D: dashboard and workspace** ✅ Done 2026-11-20
1. Bulk select canvases: move, archive or delete; unarchive in Archive.
2. Dashboard filters by type and creation date; ⌘K also matches the creator's name.
3. Archived canvases allow status changes (policy fix with tests).
4. Per-canvas client-email setting, plus an unsubscribe link in guest emails.

**Batch E: export and integrations** ✅ Done 2026-11-20 (item 3 skipped by decision)
1. Export picker for CSV/PDF: all, by status, or selected threads.
2. "Send to webhook" for the selected comments.
3. ~~Native Jira / Asana / Trello / Monday / ClickUp export.~~ Skipped (2026-11-20): webhooks with Zapier or Make cover these tools. Revisit only if a team asks for a specific native integration.
4. Tokens: choose the use (API, MCP or CLI) and the expiry (7 days to 1 year). CLI `login` and `deploy` arrive with item F3.

**Batch F: new canvas types (larger; each needs an ADR)**
1. **Multi-image canvases**, with pins kept per image when an image is replaced. ✅ Done 2026-11-20 (ADR-009).
2. ~~**Video canvases:**~~ Not planned (user decision, 2026-11-20); the options are recorded in ADR-012.
   - Needs transcoding (ffmpeg in the renderer service: a new dependency and an ADR).
   - Comments get a `timestamp_ms` anchor; the player has shortcuts.
3. **Static HTML/zip upload:** ✅ Done 2026-11-20 (ADR-011).
   - Serve the files from an isolated origin, like the review proxy, with strict CSP and no app cookies.
   - Size and file-count limits.
   - Needs a security review.
4. **Email canvases:** start with `.eml` upload, rendered sanitised in a sandboxed frame. Inbound email needs mail infrastructure, so it comes later. ✅ `.eml` upload done 2026-11-20 (ADR-010).
5. **Quick create:** an `/on/<url>` route for members, plus a bookmarklet. ✅ Done 2026-11-20.

**Not planned:**
- Logging in to target sites inside the proxy: ADR-007 says use the extension.
- Plans and billing.
- SAML SSO: on request.

## 10. Easy-to-miss details
- Guests can't be assigned comments, and can't see private comments or private replies.
- Pausing affects guests only. Team members keep commenting, and guests can still approve.
- Archiving blocks comments, but triage (status) and renaming continue.
- Reminders belong to a deadline; moving the deadline cancels them.
- A new version starts with no comments and no approvals.
- Pastel's own docs disagree on two points: whether deleting a project deletes its canvases, and what the bulk-actions plan is called. Don't treat either as a requirement.
