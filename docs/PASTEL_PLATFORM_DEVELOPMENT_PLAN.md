# Pastel-Style Visual Website Feedback Platform

## AI-Executable Product, Architecture, and Development Plan

**Document status:** Approved implementation baseline

**Last updated:** 2026-07-18

**Target readers:** AI coding agents, software architects, product managers, designers, developers, QA engineers, DevOps engineers, and security reviewers

**Reference product:** Pastel (`usepastel.com`)

**Open-source reference:** MarkLayer (`thevrus/MarkLayer`)
**Preferred local checkout:** `/Users/chetandhargalkar/Desktop/github/CanvasCue`

---

## 1. Purpose

This document defines everything required to design, implement, test, deploy, and operate a self-hosted, Pastel-style visual feedback platform. The product lets teams create a review canvas from a website URL, share it with clients or collaborators, browse the live website, pin comments directly to page elements, manage feedback through a status workflow, and approve completed reviews.

This is an implementation specification, not a marketing brief. An AI coding agent must use it as the source of truth unless a later ADR or explicit user instruction overrides it.

The product working name is **CanvasCue**. Treat it as provisional until naming and trademark review is complete.

---

## 2. Critical Workspace Rule

This standalone CanvasCue repository is the only workspace authorized for implementation. Do not read from, copy into, or modify the unrelated WordPress project at `/Applications/XAMPP/xamppfiles/htdocs/cyientdlm`.

Create the product with this intended layout:

```text
CanvasCue/
├── docs/
│   └── PASTEL_PLATFORM_DEVELOPMENT_PLAN.md
├── platform/                    # Laravel application
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── public/
│   ├── resources/
│   ├── routes/
│   ├── storage/
│   └── tests/
├── services/
│   ├── renderer/                # Playwright thumbnail/rendering worker
│   └── browser-extension/       # Later: authenticated/restricted-site support
```

Application code must remain under `platform/` or `services/` unless an ADR explicitly changes the repository structure.

---

## 3. Product Vision

CanvasCue enables agencies, internal product teams, developers, designers, and clients to review websites in context without exchanging screenshots, spreadsheets, or disconnected messages.

A typical workflow is:

1. A registered user creates a workspace.
2. The user creates a project for a client or internal product.
3. The user enters a public or staging website URL.
4. The system creates a website canvas and thumbnail.
5. The owner shares a guest link or sends email invitations.
6. Reviewers switch between Browse and Comment modes.
7. Reviewers click page locations or elements and leave comments.
8. Team members reply, assign, prioritize, and change statuses.
9. Reviewers finish or approve the review.
10. The canvas remains as a searchable audit trail or is archived.

---

## 4. Goals and Non-Goals

### 4.1 MVP goals

- Provide secure email/password authentication.
- Support workspaces, members, projects, and website canvases.
- Load compatible live websites inside a review surface.
- Offer Browse and Comment modes.
- Anchor comments to DOM elements with coordinate fallback.
- Support comment threads and lifecycle statuses.
- Provide public guest links with optional password protection.
- Synchronize new comments and status changes in real time.
- Support desktop, tablet, and mobile viewport presets.
- Provide invitations, notifications, search, archive, and activity history.
- Run locally and in production with documented setup procedures.
- Keep tenant data isolated.

### 4.2 Post-MVP goals

- Image, PDF, and email-design canvases.
- Website version snapshots and visual comparison.
- Browser extension for authenticated and iframe-blocked websites.
- Jira, GitHub, Slack, Trello, Asana, and webhook integrations.
- White-label client portals.
- Billing, trials, quotas, coupons, and plan management.
- Enterprise SSO, SCIM, audit export, and retention policies.

### 4.3 Explicit non-goals for MVP

- Full Figma-style visual design editor.
- Editing the customer website from inside the canvas.
- Perfect proxy compatibility with every website.
- Native mobile applications.
- Video recording or session replay.
- Microservices for every domain.
- Event sourcing or CQRS.
- AI-generated code fixes before the core review workflow is stable.

---

## 5. Assumptions and Revalidation Questions

The initial architecture assumes:

- A small team of one to five developers.
- MVP delivery before enterprise-scale optimization.
- Fewer than 1,000 organizations and 10,000 monthly active users initially.
- A single primary region.
- Laravel and PHP are preferred because the workspace uses XAMPP.
- MySQL is available locally; production may use managed MySQL.
- Redis is available in production for queues, cache, rate limiting, and real-time broadcasting.
- The first release is a modular monolith plus one isolated renderer worker.
- English is the first language, but all UI strings must be localization-ready.

Before production implementation, the product owner must confirm:

- Expected launch date and team size.
- Initial hosting provider and monthly budget.
- Whether this is internal-only, SaaS, or licensed/self-hosted software.
- Required countries and data residency.
- Required billing provider.
- Whether anonymous guest comments are allowed.
- Maximum canvas retention and upload limits.
- Whether proxying customer websites is legally approved.
- Whether MarkLayer code will be reused after its license discrepancy is resolved.

An AI agent may scaffold the MVP with these assumptions, but must record unresolved business decisions in `docs/OPEN_QUESTIONS.md` before production launch.

---

## 6. Product Roles and Permission Model

### 6.1 Roles

| Role | Scope | Capabilities |
|---|---|---|
| Platform Admin | Entire installation | Manage tenants, plans, abuse, system status, and support access |
| Workspace Owner | Workspace | Billing, deletion, security, members, all projects and canvases |
| Workspace Admin | Workspace | Members, projects, canvases, integrations, settings; no ownership transfer |
| Member | Workspace/project | Create and manage authorized projects/canvases, comment, reply, update status |
| Reviewer | Project/canvas | View, comment, reply, and finish review according to invitation settings |
| Guest | Shared canvas | View and comment through a signed link; no dashboard access |

### 6.2 Authorization rules

- Every tenant-owned record must include `workspace_id` directly or through an enforced parent relation.
- A user can belong to multiple workspaces.
- Workspace membership does not automatically grant project access if the workspace enables restricted projects.
- Owners and admins can access all non-restricted workspace content.
- Guests access only a specific canvas through a signed share token.
- Guest tokens must be revocable and must never expose sequential database IDs.
- Authorization must be enforced server-side with Laravel policies; hiding UI controls is insufficient.
- Platform-admin support impersonation must be disabled for MVP or audited and time-limited if added later.

---

## 7. Core Functional Requirements

### 7.1 Authentication

Implement:

- Registration with name, email, and password.
- Email verification.
- Login and logout.
- Password reset.
- Remember-me sessions.
- Session revocation from account settings.
- Rate limiting and progressive delay on authentication endpoints.
- Optional two-factor authentication in Phase 2.
- Optional OAuth and SSO after MVP.

Acceptance criteria:

- Unverified users cannot invite guests or create public canvases.
- Password reset tokens are single-use and expire.
- Logout invalidates the active server session.
- Authentication errors do not reveal whether an email exists.

### 7.2 Workspaces

Implement:

- Create workspace during onboarding.
- Switch workspace.
- Rename workspace.
- Upload workspace logo.
- Configure default guest permissions.
- Configure default comment statuses.
- Invite, resend, revoke, and remove members.
- Change member roles.
- Transfer workspace ownership.
- Soft-delete workspace with delayed permanent deletion.

### 7.3 Projects

Implement:

- Create, rename, describe, archive, restore, and delete projects.
- Project color or icon.
- Add/remove project members.
- Move canvases between projects.
- Filter dashboard by project.
- Restricted project visibility.

### 7.4 Canvases

MVP canvas type: `website`.

Implement:

- Create from normalized HTTP/HTTPS URL.
- Validate URL and block unsafe network destinations.
- Optional title; derive from page title when omitted.
- Generate thumbnail asynchronously.
- Display creation date, owner, type, URL, and comment count.
- Rename, duplicate, move, archive, restore, and delete.
- Canvas settings and access policy.
- Public share link.
- Optional password.
- Pause guest commenting.
- Feedback deadline and reminders.
- Finish review and reopen review.
- Canvas-level activity timeline.

Canvas states:

```text
draft -> active -> review_finished -> archived -> deleted
                  \-> active (reopen)
archived -> active (restore)
```

### 7.5 Review surface

Implement:

- Headerless review surface maximizing the website viewport.
- Website frame with a safe proxy/iframe strategy.
- Browse mode: pointer events reach the target site.
- Comment mode: overlay intercepts clicks for annotations.
- Current URL/route tracking.
- Desktop, tablet, and mobile viewport presets.
- Custom viewport dimensions after MVP.
- Comment panel with total and per-status counts.
- Collapsible comment panel.
- Loading, timeout, unsupported-site, and proxy-error screens.
- Clear option to use the browser extension when a site cannot be embedded.

### 7.6 Annotation anchoring

Each annotation must store multiple anchor strategies:

1. Stable CSS selector when available.
2. DOM ancestry fingerprint.
3. Element text excerpt and nearby context.
4. Bounding rectangle relative to document.
5. Normalized X/Y coordinates relative to viewport/document.
6. Page URL and normalized route.
7. Viewport dimensions and scroll position at creation.

Resolution order:

1. Exact selector match.
2. Fingerprint similarity match.
3. Text-context match.
4. Coordinate fallback.
5. Mark as orphaned if no safe match exists.

Never silently discard an orphaned annotation. Display it in the sidebar and allow manual re-anchoring later.

### 7.7 Comments

Implement:

- Create pinned comment.
- Reply in a thread.
- Edit own message within configured rules.
- Soft-delete own message; retain audit event.
- Mention workspace members.
- Attach images and files within limits.
- Assign a comment to a member.
- Set priority.
- Change status.
- Resolve/reopen.
- Filter and sort.
- Deep-link to a comment.
- Navigate to the annotated page and position.
- Guest display name and optional guest email.

Statuses:

```text
active
in_progress
in_review
resolved
```

Default transitions:

```text
active -> in_progress -> in_review -> resolved
resolved -> active
any non-resolved status -> resolved
```

Priority values:

```text
low, normal, high, urgent
```

### 7.8 Sharing and invitations

Implement:

- Copy canvas link.
- Invite one or more emails.
- Optional invitation message.
- Invitation expiration.
- Revoke invitation.
- Anyone-with-link mode.
- Invited-users-only mode.
- Optional canvas password.
- Guest commenting on/off.
- Guest identity cookie scoped to the canvas.
- Deadline with timezone.
- Reminder schedule.

Invitation emails must contain a signed, revocable token and must not reveal private project information beyond the invitation context.

### 7.9 Activity and notifications

Activity types include:

- Canvas created, renamed, moved, archived, restored, deleted.
- Invitation sent, accepted, revoked.
- Comment created, edited, assigned, status changed, resolved, reopened.
- Reply created.
- Deadline created/changed.
- Review finished/reopened.
- Access settings changed.

Notification channels:

- In-app notifications for MVP.
- Email notifications for invitations, mentions, assignments, replies, deadlines, and review completion.
- Browser push after MVP.

Users must configure immediate, daily digest, or muted notification preferences.

### 7.10 Search

Search across:

- Projects.
- Canvas titles and URLs.
- Comment text and replies.
- Member names.

MVP may use MySQL full-text indexes. Revisit a dedicated search engine only when relevance or scale proves insufficient.

### 7.11 Usage limits

Model limits independently:

- Active canvases.
- Workspace members.
- Storage bytes.
- Monthly guest reviewers.
- Thumbnail/rendering jobs.
- Retention period.

Enforce limits server-side and return machine-readable error codes. Never delete content automatically merely because a plan is downgraded; restrict new creation and provide archive/export options.

---

## 8. User Experience Specification

### 8.1 Dashboard information architecture

```text
Sidebar
├── Home
├── New activity
├── Archive
├── Search
├── Projects
│   ├── Project A
│   └── Project B
├── New project
└── User/workspace menu

Main content
├── Page title and usage warning
├── New canvas
├── Filter/sort controls
└── Canvas cards/grid
```

### 8.2 Canvas card actions

- Open canvas.
- Copy share link.
- Open sharing panel.
- Open overflow menu.
- Settings.
- Move.
- Duplicate.
- Archive.
- Delete.

### 8.3 Review layout

```text
┌────────────────────────────────────────────────────────────┐
│ Optional comment/status panel                              │
├────────────────────────────────────────────────────────────┤
│                                                            │
│               Embedded/proxied live website                │
│               + annotation overlay                         │
│                                                            │
├────────────────────────────────────────────────────────────┤
│ comments | viewport | Browse [toggle] Comment | Finish     │
└────────────────────────────────────────────────────────────┘
```

### 8.4 Required empty/error states

- No projects.
- No canvases.
- No comments.
- No search results.
- Canvas quota reached.
- Website unreachable.
- Website blocks framing.
- Authentication required by target website.
- Proxy rewrite failed.
- Thumbnail pending/failed.
- Guest link expired/revoked.
- Comment became orphaned.
- Offline/reconnecting real-time connection.

### 8.5 Accessibility

- Meet WCAG 2.2 AA for the platform UI.
- Full keyboard operation for dashboard and comment panel.
- Visible focus states.
- Semantic labels for icon-only buttons.
- Status must not rely on color alone.
- Screen-reader announcements for real-time comment updates.
- Reduced-motion support.
- Minimum target size of 24x24 CSS pixels, preferably 44x44 for primary actions.
- Annotation pins must be reachable from the comment list even if the target website is inaccessible.

---

## 9. Architecture

### 9.1 Selected architecture

Use a **modular Laravel monolith** for the core product and a separate **Playwright renderer worker** for browser automation.

```text
Browser / React SPA
        |
        v
Laravel application
├── Authentication
├── Workspaces & authorization
├── Projects & canvases
├── Comments & activity
├── Sharing & invitations
├── Notifications
├── Billing/limits (later)
├── REST API
├── WebSocket broadcasting
└── Queue producers/consumers
        |
        +--> MySQL
        +--> Redis
        +--> Object storage
        +--> SMTP provider
        +--> Renderer worker (Playwright)
```

### 9.2 Technology choices

| Concern | Selection | Notes |
|---|---|---|
| Backend | Current stable Laravel version | Use PHP version supported by that release |
| Frontend | React + TypeScript + Vite | Laravel can serve the SPA or use Inertia if selected by ADR |
| Styling | Tailwind CSS | Central design tokens required; global base font size is 14px |
| Database | MySQL 8+ | UUID/ULID public identifiers |
| Cache/queue | Redis | Database queue allowed only for earliest local setup |
| Real time | Laravel Reverb/Echo | Private and presence channels |
| Renderer | Node.js + Playwright | Separate process/container |
| Storage | Laravel filesystem | Local in development, S3-compatible in production |
| Email | Laravel mail/notifications | Provider selected per environment |
| Testing | Pest/PHPUnit + Vitest + Playwright | Contract and security tests included |
| API | Versioned REST JSON | OpenAPI document required |

### 9.3 Module boundaries

```text
app/Domain/
├── Identity/
├── Workspaces/
├── Projects/
├── Canvases/
├── Reviews/
├── Sharing/
├── Activity/
├── Notifications/
├── Usage/
└── Integrations/
```

Keep controllers thin. Business rules belong in actions/services inside the relevant domain. Use Eloquent directly where CRUD is simple. Introduce repositories only for queries that genuinely need abstraction or complex testing.

### 9.4 Why not microservices

- Team and expected initial scale do not justify distributed operational complexity.
- Most transactions cross workspace, canvas, comment, activity, and notification boundaries.
- A modular monolith ships faster and preserves transactional consistency.
- The renderer is separate because browser automation has different resource and security requirements.

Revisit service extraction when a module requires independent scaling, deployments, or ownership by a dedicated team.

---

## 10. Data Model

Use ULIDs for externally exposed identifiers. Internal auto-increment IDs are acceptable only if never exposed and if the team explicitly prefers them. All timestamps are UTC.

### 10.1 Primary tables

#### `users`

- `id`
- `name`
- `email` unique, normalized
- `email_verified_at`
- `password`
- `avatar_path`
- `timezone`
- `locale`
- `last_seen_at`
- timestamps
- soft deletes

#### `workspaces`

- `id`
- `owner_user_id`
- `name`
- `slug`
- `logo_path`
- `default_timezone`
- `settings_json`
- `plan_code`
- timestamps
- soft deletes

#### `workspace_members`

- `workspace_id`
- `user_id`
- `role`
- `joined_at`
- unique `(workspace_id, user_id)`

#### `workspace_invitations`

- `id`
- `workspace_id`
- `email`
- `role`
- `token_hash`
- `invited_by_user_id`
- `expires_at`
- `accepted_at`
- `revoked_at`
- timestamps

#### `projects`

- `id`
- `workspace_id`
- `name`
- `description`
- `color`
- `visibility` (`workspace`, `restricted`)
- `created_by_user_id`
- `archived_at`
- timestamps
- soft deletes

#### `project_members`

- `project_id`
- `user_id`
- `role`
- unique `(project_id, user_id)`

#### `canvases`

- `id`
- `workspace_id`
- `project_id` nullable
- `type` (`website`, later `image`, `pdf`, `email`)
- `title`
- `source_url`
- `normalized_url`
- `status`
- `created_by_user_id`
- `thumbnail_asset_id` nullable
- `guest_access_mode`
- `guest_commenting_enabled`
- `password_hash` nullable
- `feedback_deadline_at` nullable
- `review_finished_at` nullable
- `archived_at` nullable
- `settings_json`
- timestamps
- soft deletes

#### `canvas_share_links`

- `id`
- `canvas_id`
- `token_hash`
- `created_by_user_id`
- `expires_at` nullable
- `revoked_at` nullable
- `last_used_at` nullable
- timestamps

#### `canvas_invitations`

- `id`
- `canvas_id`
- `email`
- `token_hash`
- `message` nullable
- `invited_by_user_id`
- `expires_at`
- `accepted_at` nullable
- `revoked_at` nullable
- timestamps

#### `review_pages`

- `id`
- `canvas_id`
- `normalized_path`
- `observed_url`
- `title` nullable
- `first_seen_at`
- `last_seen_at`
- unique `(canvas_id, normalized_path)`

#### `comment_threads`

- `id`
- `workspace_id`
- `canvas_id`
- `review_page_id`
- `created_by_user_id` nullable
- `guest_identity_id` nullable
- `assigned_to_user_id` nullable
- `visibility` (`public`, `team`)
- `status`
- `priority`
- `anchor_json`
- `viewport_json`
- `resolved_at` nullable
- `resolved_by_user_id` nullable
- timestamps
- soft deletes

#### `comments`

- `id`
- `thread_id`
- `author_user_id` nullable
- `guest_identity_id` nullable
- `visibility` (`public`, `team`)
- `body`
- `edited_at` nullable
- timestamps
- soft deletes

#### `guest_identities`

- `id`
- `canvas_id`
- `display_name`
- `email` nullable
- `browser_token_hash`
- `last_seen_at`
- timestamps

#### `assets`

- `id`
- `workspace_id`
- `uploaded_by_user_id` nullable
- `disk`
- `path`
- `original_name`
- `mime_type`
- `size_bytes`
- `checksum`
- `metadata_json`
- timestamps
- soft deletes

#### `comment_attachments`

- `comment_id`
- `asset_id`
- unique `(comment_id, asset_id)`

#### `activities`

- `id`
- `workspace_id`
- `actor_user_id` nullable
- `guest_identity_id` nullable
- `subject_type`
- `subject_id`
- `event_type`
- `properties_json`
- `created_at`

Activities are append-only application records. They are not event sourcing.

#### `notifications`

Use Laravel's notification table plus preference tables.

#### `usage_counters`

- `workspace_id`
- `metric`
- `period_start`
- `period_end`
- `quantity`
- unique `(workspace_id, metric, period_start)`

#### `render_jobs`

- `id`
- `workspace_id`
- `canvas_id`
- `job_type`
- `requested_url`
- `status`
- `attempts`
- `error_code` nullable
- `error_details` nullable, redacted
- `started_at` nullable
- `completed_at` nullable
- timestamps

### 10.2 Required indexes

- Every tenant query path begins with an index on `workspace_id`.
- Canvas indexes on `(workspace_id, status)`, `(project_id, archived_at)`, and normalized URL.
- Thread indexes on `(canvas_id, status)`, `(review_page_id, status)`, assignee, and creation time.
- Comment full-text index on body if MySQL support is adequate.
- Activity index on `(workspace_id, created_at)` and subject.
- Invitation/share token hashes must be indexed and unique.

### 10.3 Data integrity

- Use foreign keys unless a measured operational constraint prevents them.
- Denormalized counts are cache values, never the sole source of truth.
- Never store raw share, invitation, password-reset, or browser identity tokens; store cryptographic hashes.
- Validate status values with PHP enums and database constraints where supported.

---

## 11. API Specification

Base path: `/api/v1`.

All authenticated endpoints use session authentication for first-party web clients. If token APIs are added, use scoped, revocable tokens. JSON errors follow one envelope:

```json
{
  "error": {
    "code": "CANVAS_LIMIT_REACHED",
    "message": "The workspace has reached its active canvas limit.",
    "details": {},
    "request_id": "01J..."
  }
}
```

### 11.1 Auth and current user

- `GET /me`
- `PATCH /me`
- `GET /me/sessions`
- `DELETE /me/sessions/{session}`
- Laravel auth routes for login, logout, registration, verification, and reset

### 11.2 Workspaces

- `GET /workspaces`
- `POST /workspaces`
- `GET /workspaces/{workspace}`
- `PATCH /workspaces/{workspace}`
- `DELETE /workspaces/{workspace}`
- `GET /workspaces/{workspace}/members`
- `POST /workspaces/{workspace}/invitations`
- `DELETE /workspaces/{workspace}/invitations/{invitation}`
- `PATCH /workspaces/{workspace}/members/{member}`
- `DELETE /workspaces/{workspace}/members/{member}`

### 11.3 Projects

- `GET /workspaces/{workspace}/projects`
- `POST /workspaces/{workspace}/projects`
- `GET /projects/{project}`
- `PATCH /projects/{project}`
- `POST /projects/{project}/archive`
- `POST /projects/{project}/restore`
- `DELETE /projects/{project}`
- Member endpoints as required

### 11.4 Canvases

- `GET /workspaces/{workspace}/canvases`
- `POST /workspaces/{workspace}/canvases`
- `GET /canvases/{canvas}`
- `PATCH /canvases/{canvas}`
- `POST /canvases/{canvas}/duplicate`
- `POST /canvases/{canvas}/move`
- `POST /canvases/{canvas}/archive`
- `POST /canvases/{canvas}/restore`
- `DELETE /canvases/{canvas}`
- `POST /canvases/{canvas}/finish-review`
- `POST /canvases/{canvas}/reopen-review`
- `POST /canvases/{canvas}/thumbnail/refresh`

### 11.5 Sharing

- `GET /canvases/{canvas}/sharing`
- `PATCH /canvases/{canvas}/sharing`
- `POST /canvases/{canvas}/share-links`
- `DELETE /canvases/{canvas}/share-links/{link}`
- `POST /canvases/{canvas}/invitations`
- `DELETE /canvases/{canvas}/invitations/{invitation}`
- `POST /guest/canvases/{token}/unlock`

### 11.6 Review pages and comments

- `GET /canvases/{canvas}/pages`
- `POST /canvases/{canvas}/pages/observe`
- `GET /canvases/{canvas}/threads`
- `POST /canvases/{canvas}/threads`
- `GET /threads/{thread}`
- `PATCH /threads/{thread}`
- `DELETE /threads/{thread}`
- `POST /threads/{thread}/comments`
- `PATCH /comments/{comment}`
- `DELETE /comments/{comment}`
- `POST /threads/{thread}/resolve`
- `POST /threads/{thread}/reopen`

### 11.7 Activity and search

- `GET /workspaces/{workspace}/activities`
- `GET /workspaces/{workspace}/notifications`
- `POST /notifications/{notification}/read`
- `GET /workspaces/{workspace}/search?q=...`

### 11.8 API requirements

- Publish `docs/openapi.yaml`.
- Validate requests with form request classes.
- Use API resources/serializers.
- Paginate lists with stable cursor pagination where activity volume is high.
- Return ETags or version fields for conflict-sensitive updates.
- Apply idempotency keys to invitation sends and billing writes.
- Never expose password hashes, token hashes, internal storage paths, or renderer diagnostics containing secrets.

---

## 12. Real-Time Collaboration

Use private WebSocket channels:

```text
private-workspace.{workspaceId}
private-canvas.{canvasId}
presence-canvas.{canvasId}
```

Events:

- `ThreadCreated`
- `ThreadUpdated`
- `ThreadDeleted`
- `CommentCreated`
- `CommentUpdated`
- `CommentDeleted`
- `CanvasUpdated`
- `ReviewFinished`
- `ReviewerJoined`
- `ReviewerLeft`
- `CursorMoved` (ephemeral, throttled)

Rules:

- Authorize every channel server-side.
- Do not broadcast private email addresses to guests.
- Persist comments through HTTP first, then broadcast committed records.
- Cursor and presence events are ephemeral and must not enter MySQL.
- Throttle cursor updates to a reasonable rate such as 10-20 per second.
- Reconnect with exponential backoff.
- Refresh state after reconnect to avoid missed events.
- Use optimistic UI only when rollback behavior exists.

---

## 13. Website Loading and Proxy Strategy

This is the highest-risk technical area.

### 13.1 Three-level compatibility approach

#### Level 1: Direct iframe

- Fastest and safest operationally.
- Works only when target headers permit framing.
- Detect `X-Frame-Options` and CSP `frame-ancestors` failures.

#### Level 2: Controlled rewriting proxy

- Fetch target HTML server-side.
- Rewrite relative URLs, navigation, forms, CSS resources, and selected headers.
- Inject the bridge script used by the annotation overlay.
- Route navigation through the canvas URL.
- Apply strict network and content controls.

#### Level 3: Browser extension

- Required for logged-in sites, strict CSP sites, intranets, and applications that cannot be safely proxied.
- Extension overlays annotations on the page in the user's own browser session.
- Synchronizes through the same canvas API.

### 13.2 SSRF protections

Before fetching any user-supplied URL:

- Permit only HTTP and HTTPS.
- Resolve DNS and block loopback, link-local, multicast, private, carrier-grade NAT, metadata-service, and reserved ranges.
- Revalidate the resolved address on every redirect.
- Limit redirects.
- Block nonstandard ports by default.
- Apply connection, response, and total timeouts.
- Limit response size.
- Do not forward platform cookies or authorization headers.
- Use a dedicated egress-restricted renderer/proxy network.
- Protect against DNS rebinding.
- Log safe destination metadata without credentials or query secrets.

### 13.3 Proxy limitations

- Do not claim universal compatibility.
- Surface a diagnostic reason and extension fallback.
- Do not weaken the platform's own CSP globally to accommodate target sites.
- Do not execute renderer jobs with access to database or cloud metadata networks.
- Proxy form submissions only after a specific security design; disable for MVP if uncertain.
- Clearly distinguish browsing a review copy from interacting with production systems.

### 13.4 Target-page bridge

The injected bridge communicates with the parent review shell through `postMessage` using strict origin and message-schema validation.

Bridge responsibilities:

- Report navigation and title changes.
- Report scroll position and viewport.
- Identify clicked DOM element and generate anchor candidates.
- Resolve incoming anchors.
- Highlight selected elements.
- Never expose password values, auth tokens, or sensitive form contents.

---

## 14. Renderer Worker

The renderer is a small Node.js service or queue worker using Playwright.

Responsibilities:

- Capture canvas thumbnails.
- Validate basic page reachability.
- Optionally capture full-page reference images.
- Record page title and viewport metadata.
- Produce sanitized diagnostics.

Requirements:

- Run in a separate container/user.
- No direct database credentials; consume signed jobs or a restricted queue.
- Strict CPU, memory, concurrency, and execution time limits.
- Fresh isolated browser context per job.
- Block downloads, popups, notifications, camera, microphone, and geolocation.
- Disable or restrict service workers when appropriate.
- Redact URL credentials and sensitive query values from logs.
- Store resulting assets through signed upload URLs or a restricted storage credential.
- Retry transient errors with capped exponential backoff.
- Move permanent failures to a dead-letter/failed-jobs view.

---

## 15. Security and Privacy Requirements

### 15.1 Application security

- Follow OWASP ASVS Level 2 as the baseline.
- Use CSRF protection for session-authenticated writes.
- Escape user-generated content and sanitize any supported rich text.
- Use parameterized ORM/database queries.
- Apply content security policy to the platform shell.
- Use secure, HTTP-only, same-site cookies.
- Encrypt sensitive configuration and selected data at rest.
- Rotate application secrets without invalidating unrelated data where possible.
- Enforce authorization in every controller/action and broadcast channel.
- Rate-limit guest comments, login, invitations, unlock attempts, exports, and rendering.
- Scan uploaded files or restrict MVP uploads to safe image types.
- Validate actual file signatures, not only extensions or client MIME values.
- Prevent SVG script execution; sanitize or rasterize SVG uploads.

### 15.2 Tenant isolation tests

For every tenant-owned endpoint, write a negative test proving that a member of Workspace A cannot read or mutate Workspace B records even if they know the ULID.

### 15.3 Guest privacy

- Guest email is optional unless the owner requires it.
- Explain what identity data is collected.
- Do not expose other reviewer emails.
- Provide configurable retention and deletion.
- Do not track target-site behavior beyond what is needed for review functionality.

### 15.4 Secrets

- Never commit credentials, API keys, target-site logins, or production URLs containing secrets.
- Provide `.env.example` with placeholders only.
- Use a production secret manager.
- Redact secrets from error reporting and renderer logs.

### 15.5 Credential incident note

Credentials used during product research were shared in chat. They must not be copied into this repository, fixtures, screenshots, logs, or documentation. The account password should be rotated by its owner.

---

## 16. Notifications and Scheduled Work

Queue jobs:

- Send invitation.
- Send mention/reply/assignment email.
- Generate thumbnail.
- Generate export.
- Send deadline reminder.
- Recalculate usage.
- Permanently purge expired soft-deleted data.
- Retry webhooks.

Scheduler tasks:

- Dispatch due reminders every minute or five minutes.
- Expire invitations and share links.
- Purge temporary renderer data.
- Produce daily notification digests.
- Reconcile usage counters daily.
- Monitor stuck render jobs.

All jobs must be idempotent or protected by unique job locks.

---

## 17. Observability

Implement:

- Structured JSON logs in production.
- Request/correlation ID propagated to queue jobs and renderer calls.
- Error tracking with source maps.
- Metrics for request rate, latency, error rate, active WebSocket connections, queue depth, render duration, render failure reason, email failure, and storage usage.
- Health endpoints for application, database, Redis, queue, WebSocket, storage, and renderer.
- Audit-safe activity history for user-facing changes.
- Alerts for elevated 5xx rate, queue backlog, WebSocket failures, renderer failure spikes, and disk/storage thresholds.

Never log comment bodies, passwords, full invitation tokens, canvas passwords, or sensitive target URLs by default.

---

## 18. Testing Strategy

### 18.1 Backend tests

- Unit tests for URL normalization, status transitions, usage limits, token hashing, anchor serialization, and permission decisions.
- Feature tests for every API endpoint.
- Policy tests for every role.
- Tenant-isolation negative tests.
- Notification and queue tests.
- Database constraint tests for critical uniqueness and relationships.

### 18.2 Frontend tests

- Component tests for forms, canvas cards, comment panel, filters, modals, and status controls.
- State tests for real-time updates, optimistic operations, reconnects, and errors.
- Accessibility tests using automated tooling plus keyboard scenarios.
- Visual regression tests for key responsive layouts.

### 18.3 End-to-end tests

Required Playwright journeys:

1. Register, verify, create workspace.
2. Create project and website canvas.
3. Open canvas and switch Browse/Comment modes.
4. Add pinned comment and reply.
5. Move comment through all statuses.
6. Invite a guest and review without login.
7. Password-protect a canvas and unlock it.
8. Pause guest comments and verify team comments still work.
9. Finish and reopen review.
10. Archive and restore canvas.
11. Confirm unauthorized cross-workspace access fails.
12. Confirm a revoked share link fails.
13. Confirm quota enforcement does not destroy existing content.

### 18.4 Proxy and renderer tests

Maintain deterministic local fixture sites covering:

- Relative and absolute assets.
- SPA navigation and history API.
- Nested routes and query strings.
- Responsive layouts.
- X-Frame-Options denial.
- CSP frame denial.
- Redirect chains.
- Slow and oversized responses.
- Private-IP and metadata endpoint blocking.
- Auth-required page fallback.
- Element movement and annotation re-anchoring.

Never depend only on third-party public websites for CI tests.

### 18.5 Performance targets for MVP

- Dashboard API p95 under 500 ms for normal workspace sizes.
- Comment creation acknowledged under 500 ms excluding network extremes.
- Real-time update visible to peers within 1 second under normal conditions.
- Initial platform shell usable within 3 seconds on a typical broadband connection.
- Thumbnail job p95 under 30 seconds for reachable sites.
- Pagination required before lists exceed 50-100 records.

---

## 19. Development Environments

### 19.1 Local development

Recommended services:

```text
Laravel app
MySQL
Redis
Mailpit
MinIO (optional; local filesystem acceptable initially)
Reverb WebSocket server
Renderer worker
```

XAMPP may host PHP/MySQL locally, but Docker Compose is preferred for reproducibility once the renderer, Redis, and WebSockets are included.

Required files:

- `platform/.env.example`
- `platform/README.md`
- root or platform `compose.yaml`
- deterministic seeders
- demo fixture website
- documented one-command setup where practical

### 19.2 Environments

- Local
- Test/CI
- Staging
- Production

Staging must resemble production architecture and use non-production credentials. Do not use production customer canvases for testing.

---

## 20. Deployment Architecture

Initial production topology:

```text
CDN/WAF
   |
Load balancer / reverse proxy
   |
Laravel web containers -------- Reverb container
   |                                   |
   +----------- Redis ----------------+
   |
   +----------- Managed MySQL
   |
   +----------- Object storage
   |
Queue workers
   |
Renderer worker pool in restricted network
```

Production requirements:

- TLS everywhere.
- Automated database backups and restore drills.
- Object-storage versioning/lifecycle policy.
- Zero- or low-downtime deploy process.
- Backward-compatible database migrations.
- Queue workers restarted after deployment.
- Health check before traffic cutover.
- Rollback procedure for app and migrations.
- Separate renderer security group/network policy.
- No public MySQL or Redis ports.

---

## 21. CI/CD Pipeline

On every pull request:

1. Install locked dependencies.
2. Check formatting.
3. Run static analysis.
4. Run backend unit/feature tests.
5. Run frontend type check and tests.
6. Build frontend production assets.
7. Validate OpenAPI specification.
8. Run dependency and secret scans.
9. Run selected Playwright journeys.
10. Build containers without pushing on untrusted branches.

On merge to main:

1. Repeat required checks.
2. Build immutable versioned artifacts.
3. Generate SBOM.
4. Push signed container images.
5. Deploy to staging.
6. Run smoke and migration checks.
7. Require approval or configured automated gate for production.
8. Deploy production.
9. Run post-deploy smoke tests.
10. Monitor error and latency metrics.

---

## 22. Architecture Decision Records

Create separate ADR files under `docs/architecture/` as implementation begins.

### ADR-001: Modular monolith plus renderer worker

**Status:** Accepted for MVP

**Context:** Small team, connected business domains, real-time collaboration, and dangerous/resource-heavy browser automation.

**Decision:** Implement business functionality in a modular Laravel monolith; isolate Playwright rendering.

**Trade-offs:** Core modules scale together and deployments remain coupled. This is acceptable until measured scale or organizational ownership demands extraction.

**Revisit trigger:** More than ten developers with stable domain ownership, or a module requires independent scaling/deployment.

### ADR-002: Laravel + React

**Status:** Accepted provisionally

**Context:** PHP/XAMPP environment and need for a rich annotation UI.

**Decision:** Laravel for backend/API and React/TypeScript for the interactive frontend.

**Trade-offs:** Two-language stack and frontend build tooling. Accepted because the review surface needs sophisticated client state.

**Revisit trigger:** Team lacks React expertise or selects Inertia/Vue before scaffolding.

### ADR-003: MySQL as system of record

**Status:** Accepted for MVP

**Decision:** Use relational modeling and MySQL transactions.

**Trade-offs:** Flexible anchor/settings data resides in JSON columns. This avoids forcing naturally variable browser metadata into excessive tables.

**Revisit trigger:** Search or analytics workloads materially degrade transactional performance.

### ADR-004: Layered website compatibility

**Status:** Accepted

**Decision:** Direct iframe first, controlled proxy second, browser extension fallback.

**Trade-offs:** Three compatibility paths increase testing. A single proxy path cannot safely or reliably support every site.

**Revisit trigger:** Measured compatibility data demonstrates one path can be removed or a hosted browser approach is required.

### ADR-005: REST before GraphQL

**Status:** Accepted for MVP

**Decision:** Versioned REST APIs with OpenAPI.

**Trade-offs:** Some screens may require multiple requests. REST is simpler to secure, document, cache, and test for the initial team.

**Revisit trigger:** Repeated client composition problems remain after endpoint design improvements.

---

## 23. Implementation Phases and Work Breakdown

Each phase must end with running code, tests, updated documentation, and a demoable vertical slice.

### Phase 0: Product and repository foundation

Tasks:

- Confirm assumptions and open questions.
- Resolve product name and legal review.
- Verify MarkLayer license before copying any code.
- Create `platform/` Laravel application.
- Configure React/TypeScript frontend.
- Configure formatter, static analysis, test frameworks, and CI.
- Add Docker/local service configuration.
- Add `.env.example` and setup README.
- Create initial ADR files.
- Establish UI design tokens and component conventions.

Exit criteria:

- A new developer or AI agent can start the stack from documentation.
- Default application renders and all CI checks pass.
- All generated application files remain inside the CanvasCue workspace and follow the documented repository layout.

### Phase 1: Identity, workspaces, and projects

Tasks:

- Authentication and email verification.
- Workspace onboarding and switching.
- Membership roles and policies.
- Workspace invitations.
- Project CRUD, membership, archive, and restore.
- Sidebar and dashboard shell.
- Tenant-isolation test suite.

Exit criteria:

- Two workspaces cannot access each other's records.
- Owner/admin/member permissions match the role matrix.
- Project flows work end to end.

### Phase 2: Canvas dashboard and creation

Tasks:

- Canvas schema and policies.
- URL validation and normalization.
- Canvas creation API/UI.
- Canvas cards, filters, project grouping.
- Rename, move, archive, restore, delete.
- Usage limits.
- Queue and renderer job model.
- Initial thumbnail worker.

Exit criteria:

- A valid URL creates an active canvas and asynchronous thumbnail.
- Unsafe/private destinations are rejected.
- Quotas block new creation without deleting content.

### Phase 3: Review surface and page bridge

Tasks:

- Review shell and bottom toolbar.
- Direct iframe compatibility detection.
- Browse/comment mode toggle.
- Viewport presets.
- Current route observation.
- Bridge message protocol and schema validation.
- Unsupported-site fallback UX.
- Local target-site fixtures.

Exit criteria:

- Compatible public fixture site can be navigated in Browse mode.
- Comment mode intercepts clicks without activating the target.
- Route and viewport are captured reliably.

### Phase 4: Anchored comments

Tasks:

- Anchor generation and resolution library.
- Threads, comments, replies, and policies.
- Comment sidebar and pins.
- Status, priority, assignment, sorting, filtering.
- Orphan detection and fallback display.
- Attachments and mentions if schedule permits.
- Deep links.

Exit criteria:

- Two users can comment and reply on multiple routes.
- Comments survive common layout/text changes in fixture tests.
- Orphaned comments remain accessible.

### Phase 5: Real-time collaboration

Tasks:

- Reverb/Echo setup.
- Private/presence channel authorization.
- Broadcast committed thread/comment changes.
- Presence and optional cursor updates.
- Reconnect and missed-event recovery.
- Optimistic UI rollback behavior.

Exit criteria:

- Two browser sessions receive updates within the target latency.
- Unauthorized clients cannot subscribe to another canvas.
- Reconnection restores a consistent state.

### Phase 6: Sharing and guest review

Tasks:

- Hashed share tokens.
- Public/invited access policies.
- Guest identity.
- Canvas password.
- Email invitations and optional message.
- Pause guest commenting.
- Deadline and reminder scheduling.
- Finish/reopen review.
- Revocation and expiry.

Exit criteria:

- Guest can review without account when allowed.
- Revoked, expired, or incorrect-password access fails safely.
- Paused guest commenting does not block authorized members.

### Phase 7: Activity, notifications, search, and polish

Tasks:

- Activity feed.
- In-app notification center.
- Email notification preferences and digest.
- Workspace search.
- Keyboard shortcuts.
- Accessibility audit and fixes.
- Responsive dashboard.
- Loading/error/empty states.
- Product analytics that respect privacy.

Exit criteria:

- Critical actions create appropriate activity.
- Search finds projects, canvases, and comments.
- WCAG 2.2 AA audit has no unresolved critical issues.

### Phase 8: Proxy hardening and extension fallback

Tasks:

- Implement controlled rewrite proxy only after threat model approval.
- SSRF/DNS-rebinding protections.
- Resource and navigation rewriting.
- Compatibility telemetry without sensitive content.
- Build minimal Chrome extension.
- Extension authentication and canvas selection.
- Share common anchor/bridge package.

Exit criteria:

- Security tests block internal and metadata networks.
- Documented fixture compatibility matrix passes.
- Extension handles authenticated fixture site.

### Phase 9: Production readiness

Tasks:

- Backup and restore test.
- Retention and deletion workflows.
- Monitoring and alerts.
- Load tests.
- Security review and penetration test.
- Privacy policy, terms, subprocessors, and abuse workflow.
- Production deployment and rollback runbooks.
- Support/admin tools.
- Incident response plan.

Exit criteria:

- Production readiness checklist signed off.
- Restore drill succeeds.
- No unresolved critical/high security issues.
- Operational ownership and alert routing are defined.

### Phase 10: Commercial and advanced features

- Billing and subscriptions.
- Image/PDF/email canvases.
- Version comparison.
- White labeling.
- Integrations and webhooks.
- SSO/SCIM.
- Export and reporting.
- AI-ready issue summaries and optional code-agent integration.

---

## 24. Suggested Issue/Epic Structure

Create one epic per implementation phase. Every issue must contain:

- User story or technical objective.
- Scope and explicit non-scope.
- Dependencies.
- API/data changes.
- Security and authorization considerations.
- UI states.
- Acceptance criteria.
- Required tests.
- Documentation updates.
- Rollout/rollback notes where relevant.

Issue labels:

```text
area:identity
area:workspace
area:canvas
area:review
area:proxy
area:realtime
area:security
area:renderer
area:devops
type:feature
type:bug
type:chore
priority:p0..p3
phase:0..10
```

---

## 25. AI Coding Agent Operating Instructions

Any AI agent implementing this plan must follow these rules.

### 25.1 Before coding

1. Read this entire document.
2. Read repository `AGENTS.md` files if present.
3. Inspect current git status and preserve unrelated changes.
4. Identify the active phase and issue.
5. Read relevant ADRs, schema, API spec, and tests.
6. State assumptions in the issue or implementation notes.
7. Do not copy Pastel proprietary code, assets, text, or branding.
8. Do not copy MarkLayer code until its repository license is unambiguous and recorded.

### 25.2 During implementation

- Work only within the issue scope.
- Keep tenant authorization explicit.
- Add migrations, policies, validation, tests, and documentation together.
- Prefer simple concrete code over speculative abstraction.
- Do not introduce microservices, CQRS, event sourcing, or repositories without an ADR.
- Never hardcode secrets.
- Never weaken SSRF, CSRF, CSP, authentication, or authorization controls to make a test pass.
- Use feature flags for incomplete externally visible capabilities.
- Keep API response formats consistent.
- Update OpenAPI when endpoints change.
- Keep frontend types synchronized with API contracts.
- Use database transactions for multi-record business operations.
- Broadcast only after successful commit.
- Add audit/activity records for material user actions.

### 25.3 Before declaring completion

Run and report:

- Formatter/linter.
- Static analysis.
- Backend tests.
- Frontend tests and type check.
- Relevant end-to-end tests.
- Build.
- Migration fresh/rollback check when migrations changed.
- Authorization and tenant-isolation tests.
- Manual verification of error/empty/loading states.

Update:

- Changelog or implementation notes.
- OpenAPI.
- ADR if architecture changed.
- Setup/deployment instructions if environment changed.
- This plan's progress checklist if the project uses it as live tracking.

### 25.4 Agent handoff format

Every handoff must state:

```text
Outcome:
Files changed:
Migrations added:
API changes:
Security/authorization behavior:
Tests run and results:
Manual checks:
Known limitations:
Next recommended issue:
```

### 25.5 Stop conditions

An agent must stop and request direction when:

- A requested action risks overwriting unrelated user changes or writing outside the CanvasCue workspace.
- The product license or third-party code license is unclear.
- A database migration would destructively remove production data.
- Required credentials or infrastructure authority are missing.
- The implementation would materially change the architecture without an ADR.
- Legal approval is required for proxying, recording, privacy, billing, or customer data.

---

## 26. Definition of Done

A feature is done only when:

- Acceptance criteria pass.
- Server-side authorization exists and has negative tests.
- Tenant isolation is verified.
- Validation and stable error codes exist.
- UI includes loading, success, empty, and failure states.
- Accessibility is considered and keyboard operation works.
- Relevant automated tests pass.
- Logs and metrics are sufficient without exposing sensitive data.
- API and user/developer documentation are updated.
- No secrets or credentials are committed.
- Deployment and rollback impact is understood.
- Code review feedback is resolved.

An epic/phase is done only when its exit criteria are demonstrated in a staging-like environment.

---

## 27. Release Strategy

### Alpha

- Internal team only.
- Direct iframe and controlled fixture sites.
- Core projects, canvases, comments, sharing.
- Manual support and monitoring.

### Private beta

- Selected agencies and clients.
- Compatibility feedback and renderer metrics.
- Guest access, notifications, deadlines.
- Strict usage caps.

### Public beta

- Billing if commercial.
- Documented compatibility expectations.
- Abuse controls, backups, status page, and support process.
- Proxy/extension fallback ready.

### General availability

- Security assessment complete.
- Retention/deletion controls.
- Mature monitoring and on-call ownership.
- SLA/support terms defined if offered.

Use feature flags and gradual rollout. Do not promise universal website compatibility.

---

## 28. Risks and Mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Target sites block iframe/proxy | Core workflow fails | Layered iframe/proxy/extension strategy and compatibility messaging |
| SSRF through URL fetch | Critical infrastructure exposure | DNS/IP validation, redirect revalidation, isolated egress network |
| Annotation drifts after layout changes | Feedback loses context | Multi-strategy anchors and orphan workflow |
| Cross-tenant access | Critical privacy breach | Workspace scoping, policies, negative isolation tests |
| Guest link leakage | Unauthorized review access | Revocation, expiration, passwords, token hashing, access modes |
| Renderer compromise | Infrastructure exposure | Isolated container/network, no DB access, strict resource limits |
| Real-time inconsistency | Confusing collaboration | Persist first, broadcast after commit, resync after reconnect |
| Email/reminder duplication | Poor UX | Idempotent jobs and unique locks |
| Licensing conflict | Legal/commercial blockage | Resolve MarkLayer license; avoid proprietary Pastel code/assets |
| Scope expansion | Delayed MVP | Phase gates and explicit non-goals |
| Workspace boundary violation | Unrelated project or user data is changed | Restrict all implementation work to the CanvasCue workspace and verify paths before writes |

---

## 29. Initial Backlog: First 20 Implementable Tickets

1. Create ADR directory and convert provisional decisions into ADR files.
2. Scaffold isolated Laravel application under `platform/`.
3. Configure React, TypeScript, Tailwind, Vitest, and Playwright.
4. Configure local MySQL, Redis, Mailpit, Reverb, and renderer services.
5. Implement authentication and email verification.
6. Implement workspace model, onboarding, and workspace switcher.
7. Implement workspace membership roles and authorization policies.
8. Implement tenant-isolation test helpers and baseline negative suite.
9. Implement projects CRUD, archive, restore, and sidebar UI.
10. Implement canvas schema, enums, policy, and URL normalization.
11. Implement SSRF-safe URL validator with comprehensive tests.
12. Implement canvas creation API and dashboard card UI.
13. Implement canvas quota service and limit error UX.
14. Implement render job queue contract and Playwright thumbnail worker.
15. Implement review shell with Browse/Comment modes.
16. Implement target bridge message schema and local fixture website.
17. Implement review pages and route observation.
18. Implement anchor generation/resolution library with fixture tests.
19. Implement comment threads, replies, statuses, and comment sidebar.
20. Implement private real-time canvas updates and reconnect resync.

Tickets 21 onward should cover guest links, invitations, passwords, deadlines, notifications, search, accessibility, proxy hardening, extension, and production readiness in the phase order above.

---

## 30. Progress Checklist

- [ ] Assumptions confirmed
- [ ] Product name/legal review complete
- [ ] MarkLayer license resolved
- [x] Phase 0 complete
- [x] Phase 1 complete
- [ ] Phase 2 complete
- [ ] Phase 3 complete
- [ ] Phase 4 complete
- [x] Phase 5 complete
- [ ] Phase 6 complete
- [ ] Phase 7 complete
- [ ] Phase 8 complete
- [ ] Phase 9 complete
- [ ] Private beta launched
- [ ] Public beta launched
- [ ] General availability launched

---

## 31. Final Product Acceptance Scenario

The platform is functionally ready for its first serious customer when this scenario passes:

1. An agency owner registers and verifies their email.
2. They create a workspace and invite a developer.
3. They create a restricted client project.
4. They create a canvas from a staging URL.
5. The thumbnail is generated without exposing internal services.
6. They invite a client using a password-protected guest link.
7. The client opens the canvas without creating an account.
8. The client navigates between pages in Browse mode.
9. The client switches to Comment mode and pins feedback.
10. The developer sees the comment in real time, replies, and moves it to In Progress.
11. After implementation, the developer moves it to In Review.
12. The client resolves the item and finishes the review.
13. All actions appear in activity history and relevant notifications.
14. An unrelated workspace cannot access any URL, WebSocket channel, asset, comment, or identifier from the client workspace.
15. The owner archives and restores the canvas without data loss.
16. Backup restoration reproduces the canvas, comments, and assets.

If any part fails, the related feature or operational capability is not done.

---

## 32. Locked Technology Stack

This section is the implementation baseline. Dependency patch versions must be locked in package lockfiles; major-version changes require an ADR.

### 32.1 Core application

| Layer | Selection | Baseline | Purpose |
|---|---|---:|---|
| Runtime | PHP | 8.2+ for Laravel 12; upgrade to PHP 8.3 before Laravel 13 | Application runtime |
| Backend | Laravel | 12.x | Modular monolith, REST API, queues, mail, policies, scheduler |
| Frontend bridge | Inertia.js | 2.x | React screens with Laravel routing and session authentication |
| Frontend | React | 19.x | Dashboard, review shell, comments, and real-time state |
| Language | TypeScript | 5.x, strict mode | Typed browser application and shared annotation contracts |
| Bundler | Vite | Current version supported by the starter kit | Development server and production assets |
| Styling | Tailwind CSS | 4.x | Token-based responsive design system |
| UI primitives | Radix UI with CanvasCue-owned wrappers | Required foundation for all product UI; wrappers remain source-owned | Accessible dialogs, menus, forms, popovers, and overlays |
| Icons | Lucide React | Locked package version | Consistent accessible icon set |

Use Laravel's first-party React starter as the foundation. Keep authentication session-based for the first-party web application. Do not split the frontend into a separate deployment until a measured need justifies the added CSRF, CORS, deployment, and contract complexity.

### 32.2 Data and infrastructure

| Concern | Development | Production |
|---|---|---|
| Relational database | MySQL 8.0+; SQLite permitted only for isolated unit tests | Managed MySQL 8.0+ |
| Cache and queues | Redis 7+ | Managed Redis 7+ with persistence appropriate to workload |
| Real time | Laravel Reverb + Echo | Dedicated Reverb processes behind TLS-aware proxy |
| Files | Local filesystem or MinIO | S3-compatible object storage with signed URLs |
| Mail | Mailpit | Transactional SMTP/API provider through Laravel mail |
| Search | MySQL full-text | MySQL full-text until measured need for Meilisearch/OpenSearch |
| Scheduler | Local artisan process | One leader scheduler process |
| Web server | `php artisan serve` or local PHP server | Nginx/Caddy plus PHP-FPM or managed container runtime |

### 32.3 Browser automation and annotation packages

| Package/service | Technology | Responsibility |
|---|---|---|
| Renderer | Node.js 22 LTS + TypeScript + Playwright | Thumbnails, compatibility checks, screenshots, sanitized metadata |
| Target bridge | Framework-free TypeScript | DOM inspection, route/scroll reporting, anchor creation and resolution |
| Anchor core | Shared TypeScript package | Selectors, fingerprints, text context, coordinates, serialization |
| Browser extension | WXT + React/Preact, Manifest V3 | Authenticated, private, and non-proxy-compatible websites |
| Fixture websites | Static HTML plus small React SPA | Deterministic proxy, navigation, anchoring, and security tests |

The renderer and proxy must run without database credentials and without access to private infrastructure networks. Browser contexts are disposable and subject to CPU, memory, response-size, and execution-time limits.

### 32.4 Quality, security, and operations

| Area | Tooling |
|---|---|
| PHP tests | Pest on PHPUnit |
| PHP formatting | Laravel Pint |
| PHP static analysis | Larastan/PHPStan |
| Frontend unit/component tests | Vitest + React Testing Library |
| End-to-end tests | Playwright Test |
| Accessibility | axe-core automation plus keyboard/manual checks |
| Type checking | TypeScript compiler in strict mode |
| JavaScript lint/format | ESLint + Prettier as generated by the starter kit |
| API contract | OpenAPI 3.1 validated in CI |
| Dependency security | Composer audit, npm audit, Dependabot/Renovate |
| Secret scanning | Gitleaks or equivalent CI scanner |
| Containers | Docker Compose locally when available; OCI images in production |
| Observability | Structured logs, OpenTelemetry-compatible traces/metrics, Sentry-compatible errors |

### 32.5 Version policy

- Production uses supported LTS/current releases only.
- The current machine has PHP 8.2, so Laravel 12 is the newest compatible Laravel baseline. Laravel 13 requires PHP 8.3.
- Node production services use an LTS release even if a newer local Node version is installed.
- `composer.lock` and `package-lock.json` are committed.
- Automated dependency updates may update patch/minor versions after CI passes; major updates require review and an ADR when architecture or runtime requirements change.

---

## 33. Pastel Feature-Parity Roadmap

CanvasCue will reproduce the user outcomes of Pastel through original implementation. It must not copy Pastel source code, branding, UI assets, product text, or private APIs.

### 33.1 MVP parity: required for private beta

| Capability | CanvasCue behavior | Planned phase |
|---|---|---:|
| Website canvas | Create one review canvas from an HTTP/HTTPS URL | 2 |
| Multi-page review | Navigate routes inside one canvas; retain page-specific comments | 3-4 |
| Browse/Comment modes | Browse interacts with the target; Comment intercepts clicks | 3 |
| Responsive review | Desktop, tablet, and mobile viewport presets | 3 |
| Visual pins | Attach a thread to an element with coordinate fallback | 4 |
| Context capture | URL, route, viewport, scroll, browser, selector/fingerprint, screenshot | 4 |
| Threads and replies | Public threaded discussion with edit/delete rules | 4 |
| Workflow | Active, In Progress, In Review, Resolved | 4 |
| Assignment and priority | Assign members and prioritize work | 4 |
| Real-time updates | Committed comments/statuses broadcast to authorized sessions | 5 |
| Guest review | Share link; guest identity without account creation | 6 |
| Access controls | Expiry, revocation, optional password, commenting on/off | 6 |
| Feedback deadline | Automatically stop new guest comments at configured time | 6 |
| Finish review | Approve or request changes with optional note | 6 |
| Projects/dashboard | Organize, filter, search, archive, and restore canvases | 1-2, 7 |
| Notifications/activity | In-app and email events with audit history | 7 |

### 33.2 Strong parity: required for public beta

- Canvas versions representing separate review rounds.
- Version-specific approval decisions and approval history.
- Older versions remain readable but reject new top-level comments.
- Custom colored labels and label filters.
- Private team comments and private replies hidden from guests.
- Mentions, attachments, bulk selection, and unread filters.
- Suggested copy replacement attached to an annotation.
- CSV and PDF exports.
- Project-management exports with comment text, metadata, screenshot, and deep link.
- Nested projects, shareable project views, visibility controls, and ownership transfer.
- Image and PDF canvases.
- Deadline reminders and notification digests.
- Chrome extension fallback for authenticated and restricted sites.

### 33.3 Differentiators after parity

- Fully self-hosted distribution with documented backups and upgrades.
- Data-retention controls and optional zero-email guest identities.
- Drawing, arrows, highlights, and measurement tools.
- AI-ready DOM/context snapshot for developers and coding agents.
- Webhook-first integration API.
- Visual comparison between canvas versions.
- Optional AI summaries, duplicate-feedback clustering, and implementation briefs; no automatic target-site changes without explicit approval.

### 33.4 Asset-type order

1. Live public websites.
2. Website extension mode for authenticated/private sites.
3. Images.
4. PDFs.
5. Marketing emails.
6. Video.

Website feedback remains the product's primary workflow; additional canvas types must reuse the same sharing, comment, approval, activity, and notification domains.

---

## 34. MarkLayer Reuse Policy and Candidate Features

MarkLayer is an optional upstream reference, not CanvasCue's application foundation. Its Cloudflare/Hono/Durable Objects architecture does not replace the selected Laravel modular monolith.

### 34.1 License status

As verified on 2026-07-18, the repository's top-level `LICENSE` contains Apache License 2.0, while its README claims MIT. Because those statements conflict, CanvasCue must treat Apache 2.0 as the controlling repository license and complete a file-level provenance audit before copying code.

Before reuse:

1. Record the exact upstream repository URL and commit SHA in `docs/THIRD_PARTY_SOFTWARE.md`.
2. Confirm the reused files exist at that commit and contain no incompatible vendored code.
3. Preserve copyright, patent, trademark, and attribution notices.
4. Include the Apache 2.0 license and any upstream `NOTICE` obligations in distributions.
5. Mark materially modified reused files.
6. Keep a manifest mapping each reused CanvasCue file to its upstream origin.
7. Obtain legal review before commercial distribution if the license inconsistency remains unresolved.

Feature ideas and independently written implementations do not require copying MarkLayer code. Prefer clean-room implementation when the reuse benefit is small.

### 34.2 Candidate features worth evaluating

| MarkLayer capability | CanvasCue decision | Target |
|---|---|---:|
| Stable element selector and DOM snapshot | Study algorithms; implement behind CanvasCue anchor interface | Phase 4 |
| Draw, highlight, arrows, shapes, text | Post-MVP annotation toolkit | Phase 10 |
| Element measurement and spacing | Valuable developer mode | Phase 10 |
| Text-selection annotation | Add after core point pins stabilize | Phase 10 |
| Live cursors and drawings | Reuse protocol ideas; CanvasCue uses Reverb authorization | Phase 5/10 |
| Chrome extension | Evaluate WXT structure and isolated content-script patterns | Phase 8 |
| Local draft autosave | Implement independently for comment/drawing recovery | Phase 4/10 |
| PNG export | Add to exports after deterministic rendering exists | Phase 10 |
| WebRTC voice/video | Defer; not required for Pastel parity | Future |

### 34.3 Components not to transplant directly

- Cloudflare Worker persistence and Durable Object room state.
- D1/R2 data model.
- Anonymous 30-day expiry semantics.
- MarkLayer branding, icons, screenshots, copy, or hosted service identifiers.
- Any code whose provenance or license cannot be established.

---

## 35. Delivery Plan, Dependencies, and Demonstrations

The following estimates are planning ranges for a focused team of two experienced full-stack developers plus part-time product/design/QA support. They are not commitments; proxy compatibility and extension work have the highest uncertainty.

| Milestone | Phases | Indicative duration | Demonstration |
|---|---:|---:|---|
| Foundation | 0 | 1-2 weeks | Reproducible stack, auth shell, CI green |
| Tenant dashboard | 1-2 | 3-5 weeks | Workspaces, projects, URL canvas creation, thumbnail |
| Core review | 3-4 | 4-7 weeks | Browse/comment modes and anchored threaded feedback |
| Collaboration | 5-6 | 3-5 weeks | Real-time team and secure guest approval workflow |
| Private beta | 7 plus hardening | 2-4 weeks | Search, notifications, accessibility, operational pilot |
| Compatibility expansion | 8 | 4-8 weeks | Hardened proxy fixtures and Chrome extension fallback |
| Production readiness | 9 | 2-4 weeks | Restore drill, security review, alerts, runbooks |
| Advanced parity | 10 | Iterative | More asset types, exports, versions, integrations, drawing |

Critical dependency chain:

```text
tenant authorization
  -> canvas ownership/access
  -> review-page observation
  -> anchor persistence
  -> comments and activity
  -> real-time broadcasting
  -> guest sharing and approvals
  -> integrations and advanced canvas types
```

Parallel work is safe only where contracts are already defined. The renderer may be developed alongside dashboard work after the render-job contract is frozen. Design-system work may proceed alongside backend tenancy. The extension must wait until authentication, canvas APIs, and anchor contracts are stable.

### 35.1 First release boundary

The first usable alpha includes Phases 0-6 with direct iframe and deterministic fixture support. It does not promise compatibility with every public website. Controlled proxy access is enabled only after SSRF threat-model review and passing security fixtures.

### 35.2 Go/no-go gates

- Do not begin guest sharing until tenant-isolation tests pass.
- Do not enable arbitrary URL fetching until SSRF and redirect tests pass.
- Do not enable public uploads until MIME/signature validation and storage authorization pass.
- Do not enable proxy mode in production until renderer/proxy network isolation is verified.
- Do not distribute reused MarkLayer code until the third-party manifest and notices are complete.
