# ADR-010: Email Canvases (.eml Upload)

**Status:** Accepted (user decision, 2026-11-20: "Email canvases next")
**Date:** 2026-11-20
**Relates to:** `docs/PASTEL_FUNCTIONAL_SPEC.md` §9 Batch F item 4; ADR-009 (asset canvases); AGENTS.md security invariants

## Context

Teams review marketing and transactional emails before sending them. Comparable products accept an email (forwarded to an inbox, or uploaded) and let reviewers pin comments on the rendered message.

Email HTML is **untrusted markup**. It can carry scripts, forms, tracking pixels, remote fonts and CSS tricks.

Receiving mail would need inbound mail infrastructure, which is out of scope. Uploading a saved `.eml` file needs none.

The project rule is to add no new packages without approval. PHP's built-in `dom`, `mbstring` and `iconv` extensions are enough to read MIME and clean HTML.

## Decision

1. **New canvas type `email`.**
   - The uploaded `.eml` is the canvas's source asset (`message/rfc822`, 25 MB limit), stored privately like images and PDFs.
   - The content is sniffed: a file counts as an email only if it parses as an RFC 822 message with a `From`, `Subject`, `Date` or `MIME-Version` header and a body.
   - New versions upload a new `.eml`.
2. **CanvasCue's own MIME reader** (`App\Domain\Canvases\Email\EmlParser`) handles headers (folded lines, RFC 2047 encoded words), multipart/alternative, mixed and related (nested), base64 and quoted-printable, and charsets through mbstring/iconv.
   - It picks the HTML part, or failing that the plain text, which is escaped and shown in `<pre>`.
   - It only keeps the subject, the sender's name and address, and the date. To, Cc and Bcc are never stored, shown or sent to guests.
3. **Inline images (`cid:`) become `data:` URIs**: images only, at most 5 MB each and 15 MB in total. Others are dropped.
   - **Remote resources are never loaded:** no tracking pixels, no reviewer IP addresses leaking to senders. Remote images show as empty boxes, with a notice on the canvas.
4. **Sanitizing** (`EmailHtmlSanitizer`, DOMDocument allow-list):
   - Removes script, style-src URLs, iframe, frame, object, embed, applet, form controls, base, link, meta, svg and math.
   - Removes every `on*` attribute, and `javascript:`, `vbscript:` and non-image `data:` URLs.
   - Keeps inline and `<style>` CSS without `url()` or `@import`.
   - Gives links `target="_blank" rel="noopener noreferrer"`.
5. **Defense in depth when serving.** The rendered HTML is served by the existing asset endpoints with `?view=html`, so the member and guest access rules are unchanged. Headers:
   - `Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox`.
   - `X-Content-Type-Options: nosniff`.
   - **Even if the sanitizer misses something, nothing can run or load.** No script runs: neither the CSP nor the iframe sandbox allows scripts. No network request is possible except `data:`, and forms and top-level navigation are blocked.
   - `allow-same-origin` is granted **without** `allow-scripts`, only so the review page can measure the message's height to place pins. Without scripts the framed document can't use that access.
6. **The rendered HTML is cached** per source asset (checksum + parser version) in the application cache, not stored. Old versions keep rendering from their own `.eml`.
7. **Comments** anchor like image canvases: normalized x/y on the rendered message at a fixed layout width of 760 px, with page key `/`. The frame is never scaled.

## Consequences

- No inbound email, so the "send to a canvas address" workflow is not available. Upload only.
- Emails that depend on remote images will look incomplete. This is intentional for privacy.
- Malformed or unusual MIME may render as plain text. The original `.eml` can still be downloaded.
