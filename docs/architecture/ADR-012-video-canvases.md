# ADR-012: Video Canvases

**Status:** Rejected: not needed (user decision, 2026-11-20: "we dont need video"). This is kept as a record in case video is reconsidered.
**Date:** 2026-11-20
**Relates to:** `docs/PASTEL_FUNCTIONAL_SPEC.md` §9 Batch F item 2; ADR-001 (renderer service); ADR-009/010/011 (asset canvases)

## Context

Teams review product demos, ads and UI animations. Comparable products accept MP4/MOV/WebM. Clicking the video pauses it and pins a comment at that **timestamp** and position; selecting a comment seeks to it. The player has speed, loop, volume and keyboard shortcuts.

Video differs from the other canvas types in three ways:
- **Size:** hundreds of MB, while CanvasCue's current limit is 25 MB.
- **Streaming:** browsers need HTTP **Range** requests to seek. The current asset endpoint (`Storage::response`) doesn't support them.
- **Codecs:** browsers play H.264/AAC MP4 and VP9/AV1 WebM. A `.mov` from an iPhone is often HEVC, which Chrome and Firefox can't play without converting it.

The project rule is no new dependencies without approval. ffmpeg is installed on the development Mac (Homebrew) but is not part of any service, Docker image or setup doc.

## Options

### Option A: No server-side processing (no new dependency)
- Accept only **browser-playable** files: MP4 (H.264/AAC) and WebM.
- The server checks the container from its first bytes: `ftyp` for MP4, EBML for WebM.
- **Before upload**, the browser loads the file into a hidden `<video>`. That confirms it can play, reads the duration and dimensions, and captures a **poster frame** with `<canvas>` (the same approach as PDF thumbnails today).
- Files that can't play get a clear message: "Export as MP4 (H.264) and try again."
- **Upside:** small, no infrastructure change, works today.
- **Downside:** MOV/HEVC and other formats are refused. The poster frame is only as good as the uploader's browser.

### Option B: Transcode in the renderer service with ffmpeg (new dependency)
- Accept MP4, MOV, WebM and MKV.
- A queued job in the **isolated renderer service** (Node, ADR-001) runs `ffprobe`, then `ffmpeg`:
  - an H.264/AAC MP4 with faststart and a capped resolution (1080p);
  - a poster frame;
  - the duration.
- It runs with no network access and with CPU/time limits. The canvas shows "Processing…" until it's ready, and failures are reported.
- **Upside:** any common format works, and output is consistent and smaller.
- **Downside:**
  - ffmpeg becomes a production dependency. It must go into the renderer image/host and setup docs, and it needs a licence review: LGPL/GPL build flags matter, and an H.264 encoder means `libx264`, which is GPL.
  - It needs job orchestration, temporary disk and extra storage per version.

### Recommendation
**Start with A, keep the design open for B.** A delivers the review workflow (timestamped comments, player, guests, versions) without new infrastructure. B can be added later as an "if not playable, transcode" step behind the same data model, once ffmpeg's packaging and licence are approved.

## Common design (both options)

1. **Type `video`.** The source asset is the video file.
   - **Size limit:** 500 MB by default, configurable (`CANVASCUE_VIDEO_MAX_MB`).
   - The server's own upload limits (`upload_max_filesize`, `post_max_size`, nginx `client_max_body_size`) must match; this goes in the setup docs.
   - Uploads over the limit fail early in the browser.
2. **Streaming:** the existing asset endpoints (member and guest, same access rules) serve video with **Range support** (HTTP 206).
   - Locally that's Symfony `BinaryFileResponse`.
   - On S3 it's a **short-lived signed URL** (5 minutes) issued after the normal authorization.
   - Headers: `Accept-Ranges`, nosniff, a restrictive CSP and `Cross-Origin-Resource-Policy: same-origin`.
3. **Comment anchor:** the existing normalized x/y plus `anchor.media.timestampMs`. This is validated (0 to the duration plus 1 s) and stored inside the anchor JSON, so there is no migration for threads. The page key is `/`.
4. **Player (CanvasCue's own component):**
   - Built on the native `<video>`: play/pause, scrubber with **comment markers**, time display, speed (0.5×–2×), loop, volume/mute and fullscreen.
   - **Shortcuts:** Space or K to play/pause, ←/→ to move 5 s, `,`/`.` to step one frame while paused, M to mute, F for fullscreen, L to loop. J/K stay "next/previous comment" while the comment list has focus; this conflict gets resolved in the UI.
   - **Comment mode:** clicking pauses the video and drafts a pin at the current time.
   - Pins show within ±1.5 s of their timestamp, so the frame stays readable. Selecting a comment seeks to it and pauses.
5. **Dashboard:** a poster frame as the card thumbnail, the duration shown on the card, and a "Videos" filter. New versions upload a new file.
6. **Privacy and safety:**
   - Video is never sent to third parties.
   - Guests stream through their own link only.
   - No autoplay with sound.
   - Downloading the original follows the existing guest-download workspace setting.

## Estimated work
- **Option A:** about the size of the email canvas batch. That covers server upload and Range streaming, the anchor and validation, the player with markers and shortcuts, the dashboard, and tests: Pest for Range, authorization, validation and guests, plus a browser test on a tiny fixture video.
- **Option B adds:**
  - the renderer job, ffmpeg packaging, a processing state and retry UI, and a fixture video per format;
  - a licence review entry in `docs/THIRD_PARTY_SOFTWARE.md`.

## Open questions for the user
1. Option A now (MP4/WebM only), or B (ffmpeg transcoding, any format)?
2. Is a 500 MB default upload limit right for your team?
