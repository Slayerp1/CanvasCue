# Pastel commenting: how it stays smooth, and why CanvasCue lags

Date: 2026-12-01
Scope: Website canvases, Comment mode: pin tracking while scrolling, hover highlighting, placing a pin, saving a comment.
Method: Watched a live Pastel canvas (the `example-site/our-company/our-leadership` page of the team's staging site) in a browser. Read its page state, the postMessage traffic between its frame and parent, and the public client bundles it loads. Then read the CanvasCue code on the same path.

> Provenance rule (AGENTS.md): this document describes **observed behaviour and architecture only**. No Pastel code, text, or assets may be copied into CanvasCue. Every fix below is to be implemented originally.

---

## 1. How Pastel's commenting pipeline works

### 1.1 Page layout

```text
usepastel.com/link/{code}  (Next.js + Redux, all canvas data server-rendered in one payload)
└── .iframe-border
    ├── .overlay-container  (pointer-events: none, absolutely covers the frame)
    │   ├── .overlay-border
    │   └── .pins            <- pins live in the PARENT, not in the site
    └── <iframe name="PastelTopFrame"
          src="https://{site-slug}.proxy.usepastel.com/_domains/.../_url/https://target/path">
            the proxied site, plus two injected scripts:
            - an inline config object (proxy url / env)
            - feedback bundle  (comment-mode logic, ~180 KB, jQuery-based)
            - proxy bundle     (URL rewriting / runtime patches, ~245 KB)
```

- The proxy runs on a **separate origin per target site** (`{slug}.proxy.usepastel.com`), hosted on Fly.io. A backup proxy host exists, and the parent pings `proxy…/ping` on load so it can fail over.
- The parent page gets **every annotation, reply, user, label, revision and activity item in the first HTML payload** (normalised Redux state keyed by id; about 420 KB for 111 comments). It makes no API call before showing pins.
- Real time: socket.io client in the parent. Presence uses a `last-seen` heartbeat every 30 s.

### 1.2 Message protocol (frame ⇄ parent)

| Direction | Message | Purpose |
|---|---|---|
| frame → parent | `connect.app` (re-sent **every 1 s** until answered) | Handshake: path, full URL, title |
| parent → frame | `initialize.app` | **One message with the full state**: every annotation, the user, mode (`feedback`/`view`), the selected id, read-only flag, device type |
| parent → frame | `update.app` | **Deltas only**: `{annotations:{created,updated,deleted}}`, mode, selectedAnnotationId, user, urlToNavigateTo |
| frame → parent | `annotation.element.positions.update` | `[{id, exists, top, left, bottom, right, width, height}]`: **only the entries that changed since the last frame** |
| frame → parent | `annotation.new` | User clicked in comment mode; carries selector + offset + metadata |
| frame → parent | `annotation.deselected`, `annotation.active/inactive` | Selection changes; target element missing or hidden |
| frame → parent | `path.change` | URL polled every 500 ms (catches SPA routing without patching history) |
| frame → parent | `comment-mode.toggle` | Alt+C inside the frame |

### 1.3 Pin tracking, the core of the "smoothness"

1. **Inside the frame**, a permanent `requestAnimationFrame` loop runs while comment mode is on. Each frame it:
   - takes every annotation on the current path, plus the in-progress draft (`id: "new"`),
   - calls `targetEl.getBoundingClientRect()` on a **cached element reference** (no `querySelector` per frame),
   - compares the result with the last sent rect and **posts only the changed entries**. When nothing moves, nothing is posted.
2. A separate, slower loop (**every 100 ms**) re-checks that each cached target still exists, re-resolves the selector if the element was replaced, and marks pins "Missing element" or "Hidden element" (the "This comment pin is hidden on the page" notice in the sidebar).
3. **In the parent**, the message handler calls `overlay.scheduleUpdate(...)`, which batches into one `requestAnimationFrame`. Each pin component's `update(rect)` method then writes **`style.transform = translate3d(x, y, 0)`** and `display` directly to the DOM node. **React does not re-render on scroll.** Pin x/y = `rect.left + offsetX% × rect.width`, `rect.top + offsetY% × rect.height`.
4. The open-comment popover uses the same imperative path. It flips above or below and left or right when it would overflow the frame.

The frame does no scroll listening, no wheel forwarding and no MutationObserver work for pins. Because the loop runs every frame, pins follow anything that moves an element: native scroll, smooth-scroll libraries, CSS transitions, sticky headers, carousels and late image loads.

### 1.4 Comment-mode input inside the frame

- Capture-phase listeners on `mousedown`, `mouseup` and `click` (plus pointer events while a draft is open). `preventDefault` and `stopImmediatePropagation` stop the site's own handlers from firing (menus, sliders, links).
- It checks that the event is a real user click (non-zero `screenX`/`screenY`), so the site's synthetic clicks don't create comments.
- **Hover highlight = adding a CSS class to the hovered element** (outline from an injected stylesheet). There is no measuring, no selector work and no animated box on mousemove.
- The selector is computed **once, on click**: preference order id → class → attribute → `nth-child`/`nth-of-type`, with a fallback selector also stored.
- Esc closes the draft; Alt+C toggles mode inside the frame.

### 1.5 Anchor model stored per comment

`targetSelector`, `fallbackTargetSelector`, `targetOffsetX/Y` (**percent of the element box**), `path`, `fullUrl`, `proxyUrl`, `metadata` (UA, OS, browser, window size, DPR, scroll offset), `screenshotUrl`, and an optional before/after text for text-edit suggestions. CanvasCue already stores a richer superset (`selector`, offset, document point, normalized point, viewport, scroll, text).

---

## 2. Why CanvasCue lags: root causes, ranked

### R1: Every scroll frame re-renders the whole review page and sidebar (highest impact)
- The bridge posts `target:anchors` (rAF-coalesced) **and** an unthrottled `target:scroll` on every scroll event (`TargetBridgeScript.php:381`, `:391`).
- The parent turns each one into React state: `setAnchorPositions` **and** `setBridgeState({...current, viewport, scroll})` (`review.tsx:621-626`). That always creates a new object, so it always re-renders. `target:scroll` then calls `setBridgeState` again (`review.tsx:659-680`).
- `Review` is a 2,185-line component, and `<ReviewSidebar>` (1,642 lines, `review-sidebar.tsx:152`) is **not memoised** and gets inline callbacks (`review.tsx:999`). Each scroll event therefore reconciles the whole page and every thread card in the sidebar, two or three times.
- Pins are placed with `left/top` **percentages** (`livePinStyle`, `review.tsx:1869`), which forces layout. Pastel uses compositor-only `translate3d`.

### R2: Position updates are event-driven, so pins drift and then snap
- Recalculation only runs on `scroll`, `resize`, `load` and a MutationObserver (`TargetBridgeScript.php:381-385`). CSS transitions or transforms, smooth-scroll libraries that move content with transforms, sticky or animated headers and carousels never fire these. Pins lag behind and jump when the next event arrives.
- Each pass runs `document.querySelector(selector)` for **every** anchor (no cached element) and posts the **full** list, even when nothing changed (`:286-301`).
- The MutationObserver watches the whole document with `attributes:true`. On animated sites it fires continuously, and through R1 each firing re-renders the React page.

### R3: The hover highlight visibly trails the cursor
- Every `mousemove` (not throttled) runs `elementFromPoint`, `generateSelector` (`querySelectorAll` on each ancestor plus a sibling scan), `caretPositionFromPoint`, `getBoundingClientRect`, then writes `top/left/width/height` (`TargetBridgeScript.php:150-212`).
- The highlight box has `transition: all 0.1s ease` (`:28`), so it **animates toward the cursor by design**. That is the visible lag.
- The selector is only needed on click, but it is computed on every mouse move.

### R4: Saving a comment takes three server round trips and two full page rebuilds
- `commentThreadForm.post` → `back()` redirect (`CanvasController::storeCommentThread`) → Inertia re-GETs the review page and rebuilds the **full** `canvas` prop (all threads).
- Broadcasts are not sent `toOthers()` (no `toOthers`/`X-Socket-ID` anywhere), so the author also receives their own `CommentThreadCreated`. That triggers `fetch(thread)` and, **1.5 s later, another full `router.reload({only:['canvas']})`** (`review.tsx:408-446`).
- Nothing is optimistic: the pin and the open thread appear only after the round trips finish.

### R5: The draft pin and composer don't follow the page
- The draft is placed at a fixed percentage of the frame (`review.tsx:1361-1378`). If the reviewer scrolls while typing, the composer stays put and the element moves away. Pastel streams the draft as `id:"new"` in the same position loop, so its composer moves with the element.

### R6: Opening a thread can pull the page back
- The `anchor:focus` effect depends on `liveThreads` and `pageAnchors` (`review.tsx:723-751`), and `focusAnchor` calls `scrollIntoView({behavior:'smooth'})` (`TargetBridgeScript.php:335`). While a thread is open, any realtime thread update re-sends the focus request and **scrolls the reviewer back** to that element.

### R7: Wheel forwarding instead of native scroll
- Pins and the pre-connect comment overlay use `onWheel={forwardTargetWheel}`. That calls `preventDefault` and sends `scroll:by` to the frame, which runs `scrollBy({behavior:'auto'})` (`review.tsx:800-854`). Over a pin, the user loses native momentum and smooth scrolling. Pastel never intercepts wheel events.

### R8: Comment mode does not block the site's own pointer handlers
- Only `click` is captured (`TargetBridgeScript.php:266`). `mousedown`, `mouseup` and `pointerdown` still reach the site, so menus, sliders and drag handlers fire while the reviewer is placing a pin. Synthetic clicks are not filtered out.

---

## 3. Fix plan (original implementation)

The order is by impact divided by effort. Each step is independently shippable and testable.

### Step 1: Imperative pin layer (fixes R1, R7)
- New `components/review/pin-layer.tsx`: React renders the pin **elements** only when the set of pins, a status, the active id or the filter changes. A `ref` map `{threadId → HTMLElement}` takes the positions.
- Bridge messages go into a ref plus one `requestAnimationFrame`. Inside it, write `el.style.transform = translate3d(x,y,0)` and toggle visibility/edge state per pin. Keep the edge-clamping logic, moved out of render.
- Stop putting scroll or viewport into React state on scroll. Keep them in refs, and update `bridgeState` only on `ready`, `path` or `viewport` changes.
- `React.memo(ReviewSidebar)` with stable callbacks (`useCallback`).
- Remove `onWheel` forwarding from pins. The pin wrapper keeps pointer events; the container stays `pointer-events:none`.

### Step 2: Bridge v2 position loop (fixes R2, R5)
- While pins are visible or comment mode is on: run a rAF loop over **cached element refs**, diff against the last sent rects (rounded to 0.5 px) and post **only the changes**. When the page is idle, nothing is posted.
- Re-resolve selectors on a 150 ms timer, or immediately when `el.isConnected === false`. Report `exists:false` and a reason so the sidebar can show "hidden or missing on this page" (the orphan UX already required by AGENTS.md).
- Include the draft (`id:"new"`) in the stream. The composer then follows it with the same imperative transform and flips sides when near an edge.
- Drop the whole-document MutationObserver (the loop already covers it) and the separate `target:scroll` post.
- Version the bridge (`version: 2`) and keep the parent accepting v1 for the fixtures.

### Step 3: Cheap hover and full input capture (fixes R3, R8)
- Hover: one fixed-position highlight box moved with `transform` (no `transition`), or a class plus an injected outline stylesheet, updated at most once per frame.
- Compute the selector, text and editable text **only on click**.
- In comment mode, capture `pointerdown`, `mousedown`, `mouseup`, `click` and `submit`. Ignore events with no trusted user gesture (`event.isTrusted === false`).

### Step 4: Instant save (fixes R4)
- Optimistic draft → pending pin with a temporary id, shown immediately. Replace it with the server thread when the call returns; roll back and show an inline error if it fails.
- Return the created thread as JSON (the API resource already used by `review.comment-threads.show`) instead of redirecting into a full Inertia rebuild. Or keep Inertia, but with `only: []` plus a local upsert.
- Send `X-Socket-ID` (Echo's `socketId()`) and broadcast with `->toOthers()`, so the author does not refetch and reload their own change.
- The screenshot is already queued, so it doesn't block the request. Keep it that way.

### Step 5: Focus only on intent (fixes R6)
- Send `anchor:focus` only when `activeThreadId` changes, or when a page navigation for that thread completes, not on every `liveThreads` change.

### Acceptance criteria and measurements
- Playwright perf spec on the bridge fixture: scroll 3,000 px with the wheel and with a CSS-transform smooth scroller. The **pin stays within 1 px of its element's anchor point** on every sampled frame, and there are **0 long tasks over 50 ms** in the parent during the scroll.
- React Profiler / render counter: `Review` and `ReviewSidebar` render **0 times** during a 2 s scroll that changes no pin set.
- Hover highlight follows the cursor with no animation delay (same frame).
- Comment save: the pin is visible in **under 100 ms** (optimistic) and confirmed after one request. The author sees no follow-up full reload in the network log.
- Existing tenant, guest-privacy and bridge-origin checks are unchanged (bridge messages stay origin- and source-checked; positions carry ids only, never comment content).

---

## 4. Implementation status (2026-12-01)

All five steps are implemented.

| Step | What changed | Where |
|---|---|---|
| 1 | Pins are rendered by a memoised `ReviewPinLayer`. Bridge positions go into a `PinPositionStore` (outside React) and are written as `translate3d` transforms, scaled to the overlay. Edge parking is driven by `data-edge` and CSS. `ReviewSidebar` is memoised, with stable callbacks. | `components/review/pin-layer.tsx`, `pages/canvases/review.tsx`, `components/review/review-sidebar.tsx` |
| 2 | The bridge runs one rAF loop over cached elements and posts only moved pins (`full:false`). Missing elements are re-found every 150 ms, all of them every 1 s. The document-wide MutationObserver and the per-scroll `target:scroll` are gone. SPA navigation is detected per frame or every 500 ms. The draft is tracked as `__draft`, and the composer follows it. | `TargetBridgeScript.php` |
| 3 | The hover box is fixed-position, moved with a transform at most once per frame, with no easing. The selector and text are computed only on click. Comment mode blocks the page's pointerdown, mousedown, mouseup, dblclick, auxclick and submit handlers, ignores untrusted clicks, and forwards Alt+C and Esc from inside the frame. | `TargetBridgeScript.php`, `review.tsx` |
| 4 | Saving is optimistic: a placeholder pin appears at once. The page sends one `fetch` that returns the thread as JSON (201) and carries `X-Socket-ID`. The created event calls `dontBroadcastToCurrentUser()`, so the author's tab neither refetches nor reloads. Inertia posts still redirect. 422, 419, 403 and network errors put the draft back with a message. | `CanvasController::storeCommentThread`, `GuestAccessController::storeThread`, `CreateCommentThread` |
| 5 | `anchor:focus` is sent only when the open comment, its page or the frame changes, not on realtime thread updates. | `review.tsx` |

Departures from the plan:
- The protocol stays at `version: 1`. New messages and the `full` flag are additive, and older bridges (the fixtures) still work through the stored-point fallback.
- R7: wheel forwarding over a pin is kept, so the page still scrolls under a pin. On a live page it no longer causes a React re-render.
- Found while testing: the bridge now answers `mode:change` with `target:viewport`. Without this, a direct-frame canvas stayed "waiting" after a mode switch, because the old bridge had only recovered by posting on every scroll.

Measured (Playwright, `tests/e2e/review-live-pins.spec.ts` against the real review page):
- During a smooth scroll: 0 React commits, 0 long tasks, and the pin is updated on at least 5 frames. It ends on its element.
- The pin appears before the server answers. Saving is one POST, with no page reload and no refetch of the new thread.
- A second viewer gets the comment live, and the author's tab is excluded from its own broadcast.

Not done:
- Pins are still drawn in the parent page, so a cross-process frame can be up to one frame behind the page. Drawing them inside the frame (shadow DOM) would remove that lag; it is a possible follow-up.

## 5. Things Pastel does that CanvasCue already has or should not copy
- Already have: the separate-origin proxy (ADR-007), richer anchors, orphan handling, short links, full-page screenshots, presence.
- Pastel sends `document.cookie` and HTTP credentials from the frame to the parent on connect. **Do not copy this**: it conflicts with the security invariants (credentials must not cross to the review shell).
- Pastel posts with target origin `"*"`. Keep CanvasCue's exact-origin `postMessage`.
