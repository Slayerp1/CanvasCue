# CanvasCue browser extension

Leave CanvasCue feedback on pages that cannot be opened inside CanvasCue, such as pages behind a login,
strict-CSP sites, or apps that break in the review proxy. The reviewer uses their own browser session;
CanvasCue never sees the site's cookies or fetches the page.

Manifest V3, plain JavaScript, no runtime dependencies and no build step.

## Install (development)

1. In Chrome, open `chrome://extensions` and turn on **Developer mode**.
2. Choose **Load unpacked** and select this folder (`services/browser-extension`).
3. In CanvasCue, open the user menu → **Browser extension** → **Create connection code**. The code is shown once.
4. Open the extension, enter the CanvasCue address (for example `http://127.0.0.1:8000`) and paste the code.
   Chrome asks for access to that address.
5. Open the website you want to review and open the extension. Pick its canvas, or choose
   **Create a canvas for this site** (sites CanvasCue can't reach, such as intranet pages, become
   *extension-only* canvases that the server never loads). Then choose **Comment on this page**.
   Chrome asks for access to that site so the overlay returns after page loads.
6. Click a pin to read the conversation, reply, or move its status. Pins refresh every 15 seconds.

## How it works

- `src/background.js` (service worker) keeps the connection code in `chrome.storage.local` and is the only
  part that calls the CanvasCue API (`/api/v1/extension/*`, bearer token). It accepts a fixed set of
  messages: popup-only actions (connect, list canvases, start) are checked against the popup's URL, and
  content-script actions only ever use the canvas that tab was started with.
- `src/content.js` draws the toolbar, pins and comment box in a **closed shadow root**. Page and server
  text are inserted with `textContent` only.
- Anchors use the same v2 shape as the review page: click point, viewport, scroll, page path, and the
  clicked element's selector with the click offset inside it. Query strings and element text are **not**
  sent, because logged-in pages often show private data.
- Pins are placed on the live element first, then the stored document point, then the normalized point.

## Security notes

- Connection codes are Sanctum tokens limited to the `extension` ability, stored hashed, expire after
  90 days, and can be revoked from **Settings → Browser extension**. The API rejects other tokens and
  sessions (`extension_token_required`).
- Every API call is authorized per canvas on the server; another workspace's canvases are never listed
  or writable.
- Host access is optional and requested only for the CanvasCue address and the sites you choose to review.

## Tests

```bash
npm test
```

runs the helper tests with Node's built-in test runner. The end-to-end check loads the extension in
Chromium against a cookie-authenticated fixture site; see `docs/AI_HANDOFF.md` for how it was run.

## Packaging and browsers

```bash
npm run package
```

writes `dist/canvascue-extension-<version>.zip` (runtime files only) for the Chrome Web Store or Firefox
Add-ons. The manifest targets Chrome 121+ (service worker) and Firefox 128+ (`background.scripts`,
`browser_specific_settings`). Chrome is covered by the end-to-end test; Firefox is not yet tested.

## Not in the extension

Attachments, reactions, editing and assigning stay in CanvasCue ("Open in CanvasCue" links to the thread).
