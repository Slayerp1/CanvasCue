# CanvasCue Phase-Wise Development Plan

**Status:** Active execution guide  
**Last updated:** 2026-07-18  
**Preferred local checkout:** `/Users/chetandhargalkar/Desktop/github/CanvasCue`  
**Master specification:** `docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md`

CanvasCue is a self-hosted, Pastel-style website feedback and approval platform. It lets teams create a canvas from a website URL, share it with clients or guests, browse the website, pin comments directly on the page, discuss feedback, track status, and approve review rounds.

This file is the practical phase-by-phase build plan. The full product, security, API, architecture, and testing rules remain in `docs/PASTEL_PLATFORM_DEVELOPMENT_PLAN.md`. Any AI or developer must read the master plan before implementing.

## 1. Build Principles

- Build an original product inspired by Pastel workflows. Do not copy Pastel code, branding, screenshots, private APIs, or product text.
- Keep the main app inside `platform/`.
- Use MySQL as the permanent database.
- Use Redis for queues, cache, sessions, rate limits, and realtime presence when those features are added.
- Use Laravel policies for every tenant-owned operation.
- Use ULIDs or UUIDs for public identifiers. Do not expose sequential internal database IDs.
- Treat website loading and proxying as high-risk. Do not enable arbitrary proxy mode until SSRF protections and fixture tests exist.
- Do not modify the unrelated XAMPP WordPress project at `/Applications/XAMPP/xamppfiles/htdocs/cyientdlm`.

## 2. Locked Tech Stack

| Layer | Technology | Purpose |
|---|---|---|
| Backend | PHP 8.2+ and Laravel 12 | Core app, APIs, auth, policies, queues, mail |
| Frontend | React 19, TypeScript, Inertia 2 | Dashboard, review UI, comment panel |
| Styling | Tailwind CSS 4 | Product UI and design system |
| Database | MySQL 8 | Permanent product data |
| Cache/queues | Redis 7 | Background jobs, cache, rate limits, realtime presence |
| Realtime | Laravel Reverb and Echo | Live comments, presence, cursors |
| Renderer | Node.js LTS, TypeScript, Playwright | Thumbnails, screenshots, compatibility checks |
| Storage | Laravel filesystem locally, S3-compatible storage in production | Uploads, thumbnails, exports |
| Email | Mailpit locally, transactional SMTP/API in production | Invitations, mentions, reminders |
| API docs | OpenAPI 3.1 | External and internal API contract |
| Testing | Pest/PHPUnit, Vitest, Playwright | Backend, frontend, and browser journeys |

## 3. System Architecture Diagram

```mermaid
flowchart LR
    reviewer["Reviewer or Client Browser"]
    owner["Workspace Owner Browser"]
    app["Laravel 12 App<br/>Auth, API, policies, Inertia"]
    react["React Review UI<br/>Dashboard, canvas, comments"]
    mysql[("MySQL 8<br/>Permanent product data")]
    redis[("Redis 7<br/>Cache, queues, rate limits, presence")]
    reverb["Laravel Reverb<br/>WebSockets"]
    worker["Queue Workers<br/>Mail, reminders, thumbnails"]
    renderer["Playwright Renderer<br/>Screenshots and compatibility checks"]
    storage[("File/Object Storage<br/>Uploads, thumbnails, exports")]
    mail["Mail Provider<br/>Invites and notifications"]
    target["Customer Website<br/>iframe, proxy, or extension"]

    reviewer --> react
    owner --> react
    react --> app
    react <--> reverb
    react --> target
    app --> mysql
    app --> redis
    app --> storage
    app --> mail
    app --> reverb
    app --> worker
    worker --> redis
    worker --> renderer
    renderer --> target
    renderer --> storage
```

## 4. Product Workflow Diagram

```mermaid
flowchart TD
    register["Register / login"]
    workspace["Create or join workspace"]
    project["Create project"]
    canvas["Create website canvas from URL"]
    validate["Validate URL and create render job"]
    share["Share link or invite reviewers"]
    browse["Browse target website"]
    comment_mode["Switch to Comment mode"]
    pin["Pin comment on page"]
    discuss["Reply, assign, label, set priority"]
    status["Move status: Active -> In Progress -> In Review -> Resolved"]
    approve["Finish review or request changes"]
    archive["Archive canvas with audit history"]

    register --> workspace
    workspace --> project
    project --> canvas
    canvas --> validate
    validate --> share
    share --> browse
    browse --> comment_mode
    comment_mode --> pin
    pin --> discuss
    discuss --> status
    status --> approve
    approve --> archive
```

## 5. Core Data Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ WORKSPACE_MEMBERS : belongs_to
    WORKSPACES ||--o{ WORKSPACE_MEMBERS : has
    WORKSPACES ||--o{ PROJECTS : owns
    WORKSPACES ||--o{ CANVASES : owns
    PROJECTS ||--o{ CANVASES : contains
    CANVASES ||--o{ CANVAS_VERSIONS : has
    CANVASES ||--o{ REVIEW_PAGES : observes
    CANVASES ||--o{ CANVAS_SHARE_LINKS : shares
    CANVASES ||--o{ CANVAS_INVITATIONS : invites
    CANVASES ||--o{ GUEST_IDENTITIES : identifies
    REVIEW_PAGES ||--o{ COMMENT_THREADS : anchors
    COMMENT_THREADS ||--o{ COMMENTS : contains
    COMMENT_THREADS }o--o| USERS : assigned_to
    COMMENTS }o--o| USERS : author
    COMMENTS }o--o| GUEST_IDENTITIES : guest_author
    COMMENTS ||--o{ COMMENT_ATTACHMENTS : has
    ASSETS ||--o{ COMMENT_ATTACHMENTS : attached
    WORKSPACES ||--o{ ACTIVITIES : records
    WORKSPACES ||--o{ USAGE_COUNTERS : tracks
    CANVASES ||--o{ RENDER_JOBS : renders
```

## 6. Phase Dependency Diagram

```mermaid
flowchart TD
    p0["Phase 0<br/>Foundation"]
    p1["Phase 1<br/>Identity, workspaces, projects"]
    p2["Phase 2<br/>Canvas dashboard and URL creation"]
    p3["Phase 3<br/>Review surface and website bridge"]
    p4["Phase 4<br/>Anchored comments"]
    p5["Phase 5<br/>Realtime collaboration"]
    p6["Phase 6<br/>Guest sharing and approval"]
    p7["Phase 7<br/>Activity, notifications, search, polish"]
    p8["Phase 8<br/>Proxy hardening and extension"]
    p9["Phase 9<br/>Production readiness"]
    p10["Phase 10<br/>Advanced parity and differentiators"]

    p0 --> p1
    p1 --> p2
    p2 --> p3
    p3 --> p4
    p4 --> p5
    p5 --> p6
    p6 --> p7
    p7 --> p8
    p8 --> p9
    p9 --> p10
```

## 7. Database Requirement

CanvasCue needs MySQL 8 as the main database.

Required database capabilities:

- Create tables, indexes, foreign keys, and JSON columns.
- Use transactions for multi-record business operations.
- Support full-text indexes for MVP search.
- Store workspace, project, canvas, comment, approval, invitation, activity, and audit data.
- Run migrations safely during deployment.

Core tables planned:

- `users`
- `workspaces`
- `workspace_members`
- `workspace_invitations`
- `projects`
- `project_members`
- `canvases`
- `canvas_versions`
- `canvas_share_links`
- `canvas_invitations`
- `review_pages`
- `comment_threads`
- `comments`
- `guest_identities`
- `assets`
- `comment_attachments`
- `activities`
- `notifications`
- `usage_counters`
- `render_jobs`

SQLite is allowed only for quick isolated local tests. Real development and production should use MySQL 8.

## 8. Hosting Guidance

GoDaddy PHP and MySQL hosting may work for an early limited version if it supports PHP 8.2+, MySQL 8, SSH, Composer, cron jobs, and writable Laravel storage.

GoDaddy shared hosting is not enough for the full product because CanvasCue needs long-running services:

- Redis
- queue workers
- Laravel Reverb WebSocket server
- Playwright renderer worker
- scheduled background jobs
- object storage or enough durable file storage

Recommended hosting path:

| Stage | Hosting |
|---|---|
| Local development | Native PHP/Node/MySQL or Docker Compose |
| Early demo | GoDaddy only if SSH, Composer, cron, and MySQL 8 are available |
| Serious MVP | VPS or cloud server with MySQL, Redis, queue worker, Reverb, and renderer |
| Production | Managed MySQL, managed Redis, object storage, isolated renderer, backups, monitoring |

XAMPP is optional for local PHP/MySQL only. It is not required for the project.

## 9. Phase 0: Foundation

Goal: make the repository reproducible and safe for future implementation.

Deliverables:

- Laravel/React scaffold under `platform/`.
- Root README and AI agent guide.
- `.env.example` with safe placeholders.
- Local setup documentation.
- ADR folder and initial architecture decision records.
- Formatter, linting, type checking, backend tests, and build checks.
- Local service plan for MySQL, Redis, Mailpit, Reverb, and renderer.
- Third-party software manifest for any MarkLayer reuse.

Acceptance criteria:

- A new developer or AI agent can understand the project flow from docs.
- `php artisan test` passes.
- frontend production build passes.
- No application files are created outside the CanvasCue workspace.
- Phase 1 is not started until foundation assumptions are documented.

## 10. Phase 1: Identity, Workspaces, and Projects

Goal: create the multi-tenant product base.

Deliverables:

- Registration, login, logout, email verification, password reset.
- Workspace creation during onboarding.
- Workspace switcher.
- Workspace roles: owner, admin, member.
- Workspace invitations.
- Project create, update, archive, restore, delete.
- Project membership and restricted project visibility.
- Dashboard shell with sidebar.
- Tenant-isolation test helpers.

Acceptance criteria:

- Users can create and switch workspaces.
- Workspace A cannot read or mutate Workspace B records.
- Owner/admin/member permissions match the role matrix.
- Projects are manageable from the dashboard.

## 11. Phase 2: Canvas Dashboard and URL Creation

Goal: let users create website review canvases.

Deliverables:

- Canvas database schema.
- Canvas policy and workspace scoping.
- URL normalization.
- SSRF-safe URL validator.
- Canvas creation API and UI.
- Canvas cards with title, URL, status, owner, and comment count.
- Rename, move, archive, restore, duplicate, and delete actions.
- Usage quota service.
- Render job model.
- Initial thumbnail job contract.

Acceptance criteria:

- A safe public URL creates a canvas.
- Unsafe destinations are blocked.
- Quotas block new creation without deleting existing content.
- Dashboard shows active and archived canvases.

## 12. Phase 3: Review Surface and Website Bridge

Goal: build the Pastel-style website review screen.

Deliverables:

- Review shell with maximum website viewport.
- Bottom toolbar.
- Browse and Comment mode toggle.
- Desktop, tablet, and mobile viewport presets.
- Direct iframe loading path.
- Iframe-blocked diagnostic state.
- Target bridge message schema using `postMessage`.
- Route, title, scroll, and viewport observation.
- Local fixture website for deterministic tests.

Acceptance criteria:

- Compatible fixture site loads in the review surface.
- Browse mode allows normal site interaction.
- Comment mode intercepts clicks for annotation.
- Route and viewport metadata are captured.
- Unsupported sites show a clear fallback state.

## 13. Phase 4: Anchored Comments

Goal: make visual feedback useful and durable.

Deliverables:

- Comment thread schema.
- Reply schema.
- Anchor JSON schema.
- Anchor generation using selector, DOM fingerprint, text context, rectangle, coordinates, route, viewport, and scroll.
- Pin overlay.
- Comment sidebar.
- Status workflow: active, in_progress, in_review, resolved.
- Priority values: low, normal, high, urgent.
- Assignment.
- Filtering and sorting.
- Deep links.
- Orphaned comment handling.

Acceptance criteria:

- Users can pin comments to page locations.
- Users can reply in threads.
- Threads can move through all statuses.
- Comments remain accessible if the anchor cannot be resolved.
- Cross-workspace comment access is denied by tests.

## 14. Phase 5: Realtime Collaboration

Goal: synchronize review activity across active users.

Deliverables:

- Laravel Reverb setup.
- Echo frontend client.
- Private canvas channels.
- Presence channels.
- Channel authorization.
- Broadcast events for threads, comments, status changes, and review state.
- Reconnect and resync behavior.
- Optional cursor movement after stable comments.

Acceptance criteria:

- Two browser sessions see new comments and status changes within one second under normal local conditions.
- Unauthorized users cannot subscribe to another workspace or canvas.
- Reconnect restores a consistent state.

## 15. Phase 6: Guest Sharing and Approval

Goal: let clients review without creating full accounts.

Deliverables:

- Hashed share tokens.
- Share settings panel.
- Anyone-with-link and invited-only access modes.
- Guest identity cookie scoped to the canvas.
- Optional guest email.
- Optional canvas password.
- Invitation emails.
- Invitation expiration and revocation.
- Pause guest commenting.
- Feedback deadline.
- Deadline reminders.
- Finish review and reopen review.
- Approval/request-changes record.

Acceptance criteria:

- Guest can open and comment when allowed.
- Revoked or expired links fail safely.
- Wrong password fails without leaking data.
- Paused guest comments do not block logged-in workspace members.
- Review completion is recorded in activity history.

## 16. Phase 7: Activity, Notifications, Search, and Polish

Goal: make the MVP usable for real teams.

Deliverables:

- Activity timeline.
- In-app notifications.
- Email notifications for invitations, mentions, replies, assignments, deadlines, and review completion.
- Notification preferences.
- Daily digest option.
- Workspace search using MySQL full-text.
- Dashboard filters.
- Empty, loading, error, and permission states.
- Keyboard navigation.
- Accessibility audit and fixes.

Acceptance criteria:

- Important actions create activity records.
- Users can find projects, canvases, and comments.
- Notification preferences are respected.
- Critical accessibility issues are resolved.

## 17. Phase 8: Proxy Hardening and Browser Extension

Goal: support more websites safely.

Deliverables:

- SSRF threat model.
- DNS/IP validation and redirect revalidation.
- Private, loopback, link-local, metadata-service, and reserved IP blocking.
- Controlled rewrite proxy.
- Proxy compatibility fixture suite.
- Browser extension for authenticated/private sites.
- Shared anchor and bridge package.
- Compatibility diagnostics.

Acceptance criteria:

- Security tests block internal network access.
- Proxy works against deterministic fixture sites.
- Extension can annotate an authenticated fixture site.
- Renderer/proxy has no database credentials and no unrestricted internal network access.

## 18. Phase 9: Production Readiness

Goal: prepare for real customer data.

Deliverables:

- Production deployment runbook.
- Backup and restore process.
- Restore drill.
- Queue worker and scheduler process documentation.
- Monitoring and alerting.
- Structured logs.
- Error tracking.
- Security scan.
- Dependency scan.
- Secret scan.
- Load test.
- Privacy, terms, data retention, and abuse handling documents.

Acceptance criteria:

- Backups can be restored.
- No critical or high security issues remain unresolved.
- Health checks cover app, database, Redis, queues, WebSockets, storage, and renderer.
- Rollback path is documented.

## 19. Phase 10: Advanced Pastel Parity and Differentiators

Goal: expand beyond the first serious MVP.

Deliverables:

- Canvas versions and review rounds.
- Version-specific approvals.
- Image canvases.
- PDF canvases.
- Email design canvases.
- Private team comments.
- Labels.
- Attachments.
- CSV/PDF exports.
- GitHub, Jira, Slack, Trello, Asana, and webhook integrations.
- White-label portals.
- Billing and subscriptions.
- SSO/SCIM.
- Drawing tools: arrows, shapes, highlights, freehand, text notes.
- Optional clean-room MarkLayer-inspired measurement and drawing features.
- AI-ready comment summaries and developer handoff briefs.

Acceptance criteria:

- Advanced features reuse the same workspace, sharing, comment, activity, and approval domains.
- Any copied open-source code has license, commit, provenance, and notices recorded.
- Feature flags protect incomplete advanced features.

## 20. Phase Dependency Order

```text
Foundation
  -> Identity and tenancy
  -> Projects
  -> Canvas creation
  -> Review surface
  -> Anchored comments
  -> Realtime
  -> Guest sharing and approval
  -> Notifications and search
  -> Proxy and extension
  -> Production readiness
  -> Advanced features
```

Do not skip tenant isolation, URL safety, or authorization work to make the UI appear complete sooner.

## 21. First Serious Customer Acceptance Scenario

CanvasCue is ready for a first serious customer only when this full workflow passes:

1. Agency owner registers and verifies email.
2. Owner creates a workspace.
3. Owner invites a developer.
4. Owner creates a restricted client project.
5. Owner creates a canvas from a staging URL.
6. Thumbnail is generated safely.
7. Owner invites a client using a password-protected guest link.
8. Client opens the canvas without an account.
9. Client navigates the site in Browse mode.
10. Client switches to Comment mode and pins feedback.
11. Developer sees the comment in realtime.
12. Developer replies and moves the thread to In Progress.
13. Developer moves the thread to In Review.
14. Client resolves the thread and finishes the review.
15. Activity history shows the full audit trail.
16. Another workspace cannot access any canvas, comment, asset, URL, or WebSocket channel.
17. Owner archives and restores the canvas without data loss.
18. Backup restoration reproduces the canvas, comments, and assets.

## 22. Immediate Next Tasks

1. Finish Phase 0 docs and ADRs.
2. Add local development setup for MySQL, Redis, Mailpit, Reverb, and renderer.
3. Decide whether early demo deployment will target GoDaddy shared hosting or a VPS.
4. Create `docs/OPEN_QUESTIONS.md`.
5. Create `docs/THIRD_PARTY_SOFTWARE.md`.
6. Add initial CI checks.
7. Start Phase 1 only after Phase 0 exit criteria are demonstrable.
