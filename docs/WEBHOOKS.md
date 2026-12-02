# Webhooks and the broken-link scanner

## Outgoing webhooks

**Where:** Settings → Integrations → Webhooks. Only workspace owners and admins can manage webhooks; there are at most 10 per workspace.

### Endpoint rules
- The URL must use HTTPS, contain no username or password, and resolve to a public address. The same SSRF checks as canvas URLs apply (`WebsiteUrlSafety`).
- Requests are pinned to the validated IP, and redirects are **not** followed.

### Events

| Event | When |
|---|---|
| `comment.created` | A new comment thread |
| `comment.replied` | A reply in a thread |
| `comment.status_changed` | A thread's status changes |
| `review.approved` | A reviewer approves a version |
| `review.changes_requested` | A reviewer requests changes |
| `canvas.created` | A canvas is created |
| `comments.exported` | Someone chose **Send to webhook** for selected comments (sent on demand; no subscription needed) |

- Team-only comments are left out unless the webhook has **Include team-only comments** turned on.
- Guest email addresses are never sent.

### Request
`POST` with a JSON body: `{ event, createdAt, actor: { name, guest }, ... }`, plus the event's objects:
- `canvas` (id, name, URL and a link into CanvasCue);
- for comment events, `thread` (number, status, page path) and `comment` or `reply` with its text;
- for review events, the decision and version;
- for `comments.exported`, a `comments` list: each comment's id, status, page, element, link, body, author, `createdAt` and `replies` (id, body, author, `createdAt`).

Guest email addresses are never included.

Headers:

```
Content-Type: application/json
User-Agent: CanvasCue-Webhooks/1.0
X-CanvasCue-Event: comment.created
X-CanvasCue-Delivery: <delivery id>
X-CanvasCue-Signature: t=<unix seconds>,v1=<hex hmac>
```

### Verify the signature

`v1 = HMAC-SHA256(secret, t + "." + raw_body)`. The secret (`whsec_…`) is shown once, when the webhook is created, and is stored encrypted. Reject requests whose `t` is more than 5 minutes old.

```js
const [t, v1] = header.split(',').map((part) => part.split('=')[1]);
const expected = crypto.createHmac('sha256', secret).update(`${t}.${rawBody}`).digest('hex');
const valid = crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(v1)) && Date.now() / 1000 - Number(t) < 300;
```

### Delivery, retries and the log
- Any 2xx response counts as delivered.
- Other responses and network errors are retried after 10 s, 60 s and 300 s (4 attempts in total).
- A webhook pauses itself after 20 consecutive failed deliveries; **Resume** turns it back on.
- **Send test** posts a `webhook.test` event straight away (no retries) and shows the result.
- **Send to webhook** (review sidebar → Select comments) lets any workspace member who can see the canvas post up to 100 selected comments to an active webhook of that workspace. It is signed, retried and logged like any other delivery. Members see only the webhook's host, never its full URL.
- **Deliveries** shows the last 50 attempts: status, HTTP code, error and time. Payloads are not stored.

Zapier and Make can consume these webhooks through their "Catch hook" triggers. Native Jira, Asana, ClickUp, Monday and Trello exports are not planned (decided 2026-11-20); send comments to those tools through a webhook and Zapier or Make instead.

## Broken-link scanner

**Where:** review screen → comments sidebar footer. Workspace members only, on website canvases the server is allowed to load. Extension-only (intranet) canvases are not scanned.

### What a scan does
1. **Check links** (or **Rescan**) starts a scan.
   - Scans the canvas page, plus every page that has comments, up to 10 pages.
   - Checks up to 150 unique links.
2. All requests use `TargetHttpClient`, with the same rules as page fetches:
   - Links are DNS/IP-validated and IP-pinned, and redirects are re-validated.
   - HEAD is sent first; GET is used only when HEAD is refused. The response body is never downloaded.
   - Links to private or unsafe addresses are skipped, not requested.
3. A link is reported as broken on a 404 or 410, a 5xx, a connection failure or too many redirects.
   - 401, 403 and 429 are not reported, because they usually mean the site blocks automated checks.

### Fixing and ignoring
- The footer shows **Found N issues · Fix N broken links**.
- The dialog lists each link with its text, URL, page and status, and offers three actions:
  - **Add comment** creates a comment pinned to the link's element, labelled "Broken link". It includes the corrected URL if one was entered.
  - **Visit link** opens the link in a new tab.
  - **Ignore** hides the issue.

### Automatic scans
- Run on website canvas creation and when a page gets its first comment: at most once per 30 minutes per canvas (`CANVASCUE_LINK_SCAN_AUTO`, `CANVASCUE_LINK_SCAN_COOLDOWN`). Switched off in tests.
- The canvas owner gets one email listing how many links are **newly** broken. Fixed or ignored issues stay handled in later scans.

### Limits
- One scan per canvas at a time.
- 20 scans per user per hour (rate limiter `link-scan`).
- The last 5 scans per canvas are kept.
- Links are read from the server-rendered HTML, so links that only appear after JavaScript runs are not checked.
