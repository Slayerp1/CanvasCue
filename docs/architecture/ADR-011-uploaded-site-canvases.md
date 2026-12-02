# ADR-011: Uploaded Site Canvases (HTML / ZIP)

**Status:** Accepted (user decision, 2026-11-20: "HTML/zip upload next")
**Date:** 2026-11-20
**Builds on:** ADR-007 (separate-origin review proxy). **Relates to:** `docs/PASTEL_FUNCTIONAL_SPEC.md` §9 Batch F item 3

## Context

Designers and developers often have a site that is not online yet: a static export, a prototype or a build folder. They want to review it like a live website, with working links, CSS and JavaScript, and comments pinned to elements.

Uploaded files are **attacker-controllable code**. They must never run on the app's origin, reach app cookies, or be usable for phishing on a CanvasCue domain.

## Decision

1. **New canvas type `site`.** The upload is a `.zip` (or a single `.html`/`.htm` file), at most 25 MB. It is stored privately as the canvas's source asset.
   - On upload it is unpacked into a private directory per asset: `workspaces/{id}/sites/{key}/`.
   - The bundle details are kept on the asset's metadata: root, entry file and file count.
   - A new version uploads a new bundle. The proxy always serves the **current** version's files.
2. **Unpacking rules** (`SiteBundleImporter`):
   - **Limits:** at most 500 files, at most 100 MB unpacked in total and 25 MB per file. Sizes are counted while copying each entry, not taken from the zip headers, which can lie (zip bombs).
   - **Paths:** no absolute paths, no `..`, no backslashes, no NUL bytes, no symlinks, and at most 255 characters. `__MACOSX` and dot-files are skipped. A single top-level folder is flattened.
   - **File types:** an allow-list of web file types (HTML, CSS, JS, JSON, images, fonts, audio and video, text and source maps). Anything else, such as `.php` or `.exe`, is skipped and counted.
   - **Entry page:** a root `index.html`, else the only root HTML file, else the first HTML file. There must be at least one HTML file.
3. **Served only from the proxy origin** (ADR-007), never the app origin:
   - The same capability hostnames: per canvas and viewer kind, HMAC-signed, expiring in at most 4 hours, and checked for guest access on every request. No cookies, no session.
   - Path mirroring: `/` serves the entry file, a `dir/` path serves `dir/index.html`, and `/about` falls back to `/about.html`. An unknown path that a page asks for as a document falls back to the entry file, so single-page-app routing works. Everything else returns 404.
   - The Content-Type comes from the file extension, never from sniffing, and `nosniff` is sent.
   - HTML documents get the comment bridge, like proxied sites.
   - **HTML headers:** `Content-Security-Policy: frame-ancestors {app origins}; worker-src 'none'`. No service workers, so a bundle can't persist past its pass.
   - **Top-level navigation is refused.** A request whose `Sec-Fetch-Dest` is `document` gets an "open it in CanvasCue" page, so uploaded pages can't be used as standalone phishing pages on the proxy domain. Inside the review frame the destination is `iframe`.
4. **Iframe sandbox** stays the proxy's: `allow-scripts allow-same-origin allow-forms allow-popups`. Same-origin here means the **proxy** origin, not the app's. Forms can't submit anywhere useful, because the proxy refuses anything but GET and HEAD.
5. **No server-side fetches:** link scans, the website thumbnail renderer and iframe checks never run for `site` canvases. `serverMayFetch()` stays false.
6. **Requires the proxy domain** (`CANVASCUE_PROXY_DOMAIN`). Without it, uploading a site is refused with a clear message. There is no fallback to the app origin.

## Threat model (additions to ADR-007)

| Threat | Control |
|---|---|
| Zip bomb / disk exhaustion | File-count, per-file and total byte caps, enforced while streaming. The upload is capped at 25 MB. |
| Path traversal / zip slip | Every entry name is normalized and rejected if absolute or containing `..`, backslashes or NUL. Files are written under a fresh random directory, and symlinks are skipped. |
| Executable server code | Files are only ever served as static bytes with an extension-mapped type; nothing is interpreted. Non-web types are skipped. |
| Script reaching the app | Served only on the proxy origin, which has no app cookies and is framed only by the app (`frame-ancestors`). The bridge uses validated `postMessage`. |
| Phishing with uploaded pages | Top-level document requests are refused. Passes are short-lived and unguessable. `noindex`. |
| Persistence on the proxy origin | `worker-src 'none'`. Host labels rotate every two hours. |
| MIME confusion | Extension-mapped Content-Type with `nosniff`. |

## Consequences

- Static sites, exported prototypes and SPAs with relative assets work, and comments anchor like a live website.
- Sites calling their own backend APIs fail, because there is no backend. That is expected for an upload.
- Old versions show the current bundle in the frame. Their comments remain, but they don't re-render the old files (known limitation).
- Unpacked files use disk space per version. Since 2026-11-20 the daily `canvascue:prune-storage` job removes them once no version or canvas uses the upload.
