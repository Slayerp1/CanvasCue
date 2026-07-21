# CanvasCue Pastel-Inspired UI Spec for Antigravity

Last updated: 2026-07-20

Purpose: give Antigravity or any AI builder a clear UI target for CanvasCue, inspired by the workflow and visual simplicity of Pastel, while keeping CanvasCue original.

Important legal/product boundary:

- Do not copy Pastel source code, private APIs, screenshots, logo, images, icons, product text, exact CSS, or branded assets.
- Use this document as an interaction/layout reference only.
- CanvasCue must keep its own name, logo, color tuning, copy, and implementation.

## Reference sources observed

- Public Pastel URL `https://usepastel.com/home` redirects unauthenticated users to `https://usepastel.com/login`.
- Visible login page structure: logo, “Log in to Pastel”, divider with “OR”, email/password fields, login button, forgot-password link, sign-up link, SSO login link.
- Authenticated Pastel Home was observed live after the user logged in manually on 2026-07-20.
- Chrome had JavaScript-from-Apple-Events disabled. macOS keyboard automation was later available, so Home, New project, and global search/command palette screens were captured. Direct DOM inspection remained unavailable.
- User-provided screenshots showed:
  - Pastel authenticated Home page.
  - Pastel website review canvas page.
  - CanvasCue current dashboard/review pages for comparison.

## Authenticated Pastel Home observations from live screen

These details were visible after manual login. Use them as interaction/layout reference only.

Viewport context:

- Browser had a right ChatGPT side panel open, so the app content width was narrower than a full-screen browser.
- Pastel still preserved the same left-sidebar plus main-canvas layout.

Left sidebar:

- Fixed left rail around 420px wide in the captured browser content.
- Background is very light warm gray.
- Logo/name at top-left.
- Small collapse icon top-right of sidebar header.
- Main nav stack:
  - Home, active with pale gray rounded background.
  - New activity.
  - Archive.
  - Search.
- Icons are simple outline style, black/gray, about 22-24px.
- Projects block:
  - Label `PROJECTS`.
  - Plus icon aligned right.
  - Empty state centered below:
    - dashed rounded-square placeholder icon.
    - text: no projects found / create using plus.
- Bottom identity block:
  - circular avatar with user initials.
  - name on first line.
  - email on second line.
  - chevron/dropdown at far right.

Main Home content:

- White background.
- Top row:
  - Page title `Home` left.
  - quota message near right: no canvases left + upgrade link.
  - strong blue `+ New canvas` button at far right.
- Canvas section:
  - Uppercase label `CANVASES (1)`.
  - Small down-caret before label.
  - One canvas card centered in the content column, not stretched full width.
- Canvas card:
  - Thumbnail frame is light gray.
  - Thumbnail itself is a screenshot of target website, approximately 430x320 in observed scale.
  - Title below: website/page name.
  - Metadata below title: date, website type, comment icon, comment count.
  - Card has no heavy border around the text area.
- Floating support/chat bubble:
  - Rounded blue button near bottom-right of app content.

CanvasCue implication:

- Dashboard should keep project management secondary.
- Primary Home should be canvas-first.
- Do not make cards fill every column if there is only one canvas; let the single card sit naturally in the content grid.
- Add quota/status text near the New canvas button later, using CanvasCue plan/limits instead of Pastel copy.
- CanvasCue can use its own support/help button later; do not block current build on chat support.

## Authenticated Pastel Project page observations

Observed after keyboard navigation created/opened a new project.

Layout:

```text
Sidebar

Main area:
Home › New project
────────────────────────────────────────
New project                         [Settings] [Share] […] [+ New canvas]
Enter a description for this project.

Viewable to your team.
────────────────────────────────────────

                          dashed empty icon
                      No canvases in this project.
```

Details:

- Breadcrumb appears at top-left of content: home icon, `Home`, chevron, project name.
- Horizontal divider under breadcrumb.
- Project title is plain text, medium weight.
- Description placeholder is visible as secondary text under title.
- Small line with icon communicates visibility: viewable to team.
- Top-right action cluster:
  - Settings button with gear icon.
  - Share button with people icon.
  - More/options button with ellipsis.
  - Primary blue `+ New canvas` button.
- Empty project state is centered in the main area with a dashed rounded-square icon and short text.
- Sidebar project list shows selected project row with folder icon, project name plus canvas count, and an ellipsis action.
- Trial/upgrade progress appears in the lower sidebar.

CanvasCue implication:

- CanvasCue should add a real project detail page instead of keeping all project management only on Dashboard.
- Project detail page should prioritize canvases in that project and show the same action cluster: Settings, Share, More, New canvas.
- Use CanvasCue visibility wording and permissions; do not copy Pastel copy directly.

## Authenticated Pastel global search / command palette observations

Observed after keyboard navigation opened search.

Layout:

```text
Dimmed app backdrop

Centered modal, about 760px wide:
┌──────────────────────────────────────────────┐
│ 🔍  Search canvases and projects...          │
├──────────────────────────────────────────────┤
│ RECENTLY OPENED CANVASES                     │
│ [thumb] Canvas title                         │
│         date · Website · comment count   …   │
│                                              │
├──────────────────────────────────────────────┤
│ ↑↓ navigate   Enter open   shortcut+Enter more actions   Esc close │
└──────────────────────────────────────────────┘
```

Details:

- Search opens as centered command palette, not a full page.
- Backdrop darkens the app behind it.
- Input is top row with large search icon and placeholder.
- Results grouped by uppercase label.
- Result row contains thumbnail, canvas title, metadata, and overflow/more-action affordance.
- Footer shows keyboard hints for navigation, open, more actions, and close.

CanvasCue implication:

- Replace placeholder Search sidebar link with command palette behavior.
- Existing CanvasCue basic search should be presented in this modal style.
- Keyboard behavior is important:
  - `Cmd/Ctrl+K` opens.
  - Up/down changes active result.
  - Enter opens selected result.
  - Escape closes.
  - More actions can come later.

## UI direction

CanvasCue should feel like a clean, light, minimal website-review workspace:

- Mostly white canvas.
- Soft warm-gray left sidebar.
- Large empty space.
- Simple card grid for canvases.
- Minimal black/gray typography.
- Strong blue primary action.
- Review screen dominated by the target website preview.
- Bottom review toolbar instead of a heavy right sidebar.
- Comments are secondary until user switches into Comment mode.

Avoid dark admin-dashboard styling. Avoid dense enterprise tables for primary workflows.

## Global design tokens

Use these as approximate CanvasCue tokens, not exact Pastel values.

```css
:root {
  --cc-bg: #ffffff;
  --cc-sidebar-bg: #f7f6f5;
  --cc-panel-bg: #fbfaf9;
  --cc-border: #dedbd8;
  --cc-border-soft: #ece8e4;
  --cc-text: #262626;
  --cc-text-muted: #6f6964;
  --cc-text-soft: #8c8782;
  --cc-blue: #2563ff;
  --cc-blue-hover: #164ff0;
  --cc-green: #18bd78;
  --cc-danger: #e11d48;
  --cc-card-shadow: 0 12px 30px rgb(0 0 0 / 8%);
}
```

Typography:

- Use a modern sans-serif system font.
- Body: 14-16px.
- Sidebar nav: 15px.
- Page title: 24-28px, medium weight.
- Section labels: 12-13px uppercase, muted.
- Avoid oversized marketing headings inside the product app.

Spacing:

- Sidebar width desktop: about 300px.
- Main content max width home: 1100-1280px.
- Main page padding desktop: 32-40px.
- Cards should breathe; avoid cramped grids.

Radius:

- Sidebar nav active item: 8-10px.
- Buttons: 10-12px.
- Cards: 16-24px.
- Canvas thumbnails: small radius or square, depending on preview.

## App shell

Desktop layout:

```text
┌──────────────────────┬─────────────────────────────────────────────┐
│ Left sidebar          │ Main content                                │
│ 300px                 │ fluid                                       │
│ warm gray             │ white                                       │
└──────────────────────┴─────────────────────────────────────────────┘
```

Sidebar structure:

```text
CanvasCue logo + name                 collapse icon

Home
New activity / Notifications           unread badge if any
Archive
Search

PROJECTS                              +
Project list or empty state

Local alpha / plan progress
User avatar + name/email
```

Sidebar behavior:

- Home links to `/dashboard`.
- New activity should preferably link to `/notifications`, because that is actionable and has unread count.
- Archive can link to `/dashboard?canvas_filter=archived`.
- Search can remain placeholder until search exists.
- Project rows link to anchors on dashboard for now.

Mobile:

- Sidebar should collapse into top nav or drawer later.
- Do not block desktop work on mobile shell perfection yet.

## Login page

Target feel:

- Very minimal.
- Centered login form.
- Logo above title.
- Lots of whitespace.
- No heavy dashboard chrome.

Layout:

```text
Full white page

                  [CanvasCue logo]

                  Log in to CanvasCue
          Enter your email and password below

                  ───── OR ─────

                  Email
                  [ input ]

                  Password          Forgot password?
                  [ input ]

                  [ Log in ]

                  Don't have an account? Sign up

                  Log in with SSO  (future placeholder)
```

Implementation notes:

- Keep Laravel auth behavior.
- Use CanvasCue logo/name, not Pastel branding.
- If SSO is not implemented, either hide it or mark as disabled/future; do not create fake working SSO.
- Error text should appear under relevant field in red.

Acceptance checks:

- `/login` looks intentionally branded, not default Laravel starter.
- Form remains centered at desktop width.
- Keyboard tab order is email → password → forgot/link/button.
- Login errors are visible and accessible.

## Home / Dashboard page

Primary goal: help user create/open website review canvases fast.

Desktop layout:

```text
┌ Sidebar ──────────────┬ Main content ──────────────────────────────┐
│ CanvasCue             │ Home                         [+ New canvas] │
│                       │ Workspace name · N projects · N canvases   │
│ Home                  │                                             │
│ New activity          │ ▾ CANVASES (N)                              │
│ Archive               │                                             │
│ Search                │ ┌ thumbnail card ┐ ┌ thumbnail card ┐      │
│                       │ │ website image  │ │ website image  │      │
│ PROJECTS +            │ └─────────────── ┘ └─────────────── ┘      │
│ project list          │ Title                                      │
│                       │ time · Website · comments count            │
│ bottom user area      │                                             │
└───────────────────────┴─────────────────────────────────────────────┘
```

Dashboard priorities:

1. Header with page title and primary “New canvas” button.
2. Canvas grid.
3. Project management lower on page or side panel.
4. Empty state that clearly instructs user to create a project/canvas.

Canvas card:

- Preview thumbnail area with light gray frame.
- Title under preview.
- Metadata row: project/site type/comment count.
- Archive/restore action should be visually secondary.
- Clicking the card opens review page, not details page.

New canvas flow:

- Primary action should be easy to find.
- If there is no project, prompt user to create project first.
- If there is one project, allow quick canvas creation for that project.
- Later: modal similar to “New canvas” with URL and project selector.

Empty state:

```text
No canvases yet
Create a website canvas from any safe public URL.
[New canvas]
```

Acceptance checks:

- Dashboard is light themed.
- Sidebar nav is visible.
- New activity badge appears when unread notifications exist.
- Canvas cards open `/canvases/{id}/review`.
- Project creation/editing still works but does not dominate page.

## Notifications / New activity page

Purpose:

- Pastel has a “New activity” sidebar item. CanvasCue should use this as the action center for unread notifications.

Layout:

```text
Sidebar

Notifications
Workspace name · X unread

Latest notifications
┌ unread notification row ┐
│ Avatar initials          actor + label + time
│ Detail text              chips
│ [Open thread]            [Mark read]
└─────────────────────────┘
```

Behavior:

- Unread rows have subtle blue-tinted background.
- Read rows are plain white.
- Mark read updates `read_at`.
- Open thread links to `/canvases/{canvasId}/review?thread={threadId}` when possible.
- Do not expose comment body text in notification metadata.

Acceptance checks:

- User sees only their own notifications.
- User cannot mark another user’s notification as read.
- Badge count decreases after mark read.

## Activity history page

Purpose:

- Durable audit/feed of workspace events.
- This is different from notifications: activity is workspace history; notifications are user-specific action items.

Layout:

```text
Activity
Workspace name · N recorded events

Latest workspace activity
┌ row ┐
│ actor initials  actor name + event label + time
│ status/priority detail
│ safe metadata chips
└─────┘
```

Behavior:

- Read-only for now.
- Scoped to current workspace only.
- Do not display comment body text.

## Review canvas page

This is the most important product screen.

Target feel:

- The website preview is the hero.
- Toolbar is fixed at bottom.
- Browse/Comment toggle is central.
- Comments are accessible without permanently stealing space.

Desktop layout:

```text
┌────────────────────────────────────────────────────────────────────┐
│ Blue outline around target preview                                 │
│                                                                    │
│   Rendered website / fixture / safe fallback                        │
│                                                                    │
└────────────────────────────────────────────────────────────────────┘
┌ Bottom toolbar ────────────────────────────────────────────────────┐
│ logo | comments | mobile | new version | Browse ○ Comment |        │
│                                      Check preview | Finish | Share │
└────────────────────────────────────────────────────────────────────┘
```

Bottom toolbar components:

- CanvasCue logo icon at far left.
- Comments button with count.
- Device/viewport button.
- New version placeholder.
- Browse/Comment toggle in center.
- Check preview button if preview not loaded.
- Finish review green button.
- Share button.
- User avatar at far right.

Preview area states:

1. Direct iframe candidate:
   - Show website in iframe.
   - Blue outline stays visible.
2. Direct iframe blocked:
   - Show clean diagnostic.
   - Offer controlled proxy preview if available.
   - Offer open target in new tab.
3. Proxy preview available:
   - Render proxied HTML in sandboxed iframe.
   - Keep security note available in diagnostics.
4. Unsupported:
   - Show clear message: preview not available yet.
   - Still allow opening target externally.

Comment mode:

- Toggle should switch from Browse to Comment.
- On renderable preview, click creates anchor/draft marker.
- Draft sidebar/panel should show comment text input.
- Save creates thread.
- Existing threads should be accessible from comments panel.

Comments panel:

- Initially hidden or drawer-style.
- Opens when user clicks comments button or deep-linked thread.
- Shows saved threads.
- Supports status, priority, assignee, replies, edit/delete.

Acceptance checks:

- Review page should visually resemble a canvas-review tool, not a backend admin page.
- Bottom toolbar remains visible.
- Browse/Comment toggle is obvious.
- Existing backend actions still work:
  - create thread
  - reply
  - edit/delete
  - status update
  - priority/assignment
  - deep link
  - notifications

## Mention UX target

Current backend supports mention parsing, but UI needs autocomplete.

Expected interaction:

```text
User types: @
Dropdown opens:
  CA  Chetan Admin      chetan@example.com
  MR  Mentioned Reviewer mentioned.reviewer@example.com

User selects row.
Textarea inserts @mentioned.reviewer
```

Implementation requirements:

- Use only current workspace member list.
- Do not expose internal numeric user IDs.
- Insert a token that backend can resolve.
- Keep plain textarea fallback working.
- Keyboard support:
  - Arrow up/down
  - Enter to select
  - Escape to close

## Originality rules for Antigravity

When implementing:

- Use CanvasCue logo/name.
- Use CanvasCue text/copy.
- Use similar product structure, not copied pixels.
- Recreate UI with Tailwind/React components already in this repo.
- Do not use scraped Pastel HTML/CSS.
- Do not use Pastel images/screenshots as assets.

## Immediate implementation checklist

Recommended next build sequence:

1. Polish login page branding.
2. Extract duplicated dashboard/activity/notifications sidebar into a shared React component.
3. Improve dashboard canvas grid and new-canvas modal.
4. Improve review bottom toolbar and comments drawer.
5. Add mention autocomplete/member picker.
6. Add responsive sidebar/drawer behavior.
7. Add Playwright visual smoke checks for login, dashboard, notifications, review shell.

## Done criteria

Before marking UI polish done:

- `npm run format:check`
- `npx tsc --noEmit`
- `npm run build`
- `php artisan test`
- Relevant Playwright tests
- Manual browser check at:
  - `/login`
  - `/dashboard`
  - `/notifications`
  - `/activity`
  - `/canvases/{id}/review`
