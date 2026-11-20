# ADR-009: Multi-Image Canvases

**Status:** Accepted (user decision, 2026-11-20: "Multi-image canvases")
**Date:** 2026-11-20
**Relates to:** `docs/PASTEL_FUNCTIONAL_SPEC.md` §9 Batch F item 1; ADR-003 (MySQL system of record)

## Context

An image canvas holds exactly one file (`canvases.source_asset_id`, with a per-version copy in `canvas_versions.source_asset_id`). Design teams review sets of screens: a flow, several breakpoints or a set of mock-ups. They want them in one canvas with one share link, one review state and one comment list.

Comments on image canvases are anchored by normalized x/y plus a page key in `anchor.route.path`, and image canvases use `/`. PDF canvases already use the same mechanism per page (`/page/N`).

Comparable products also let you **replace** one image, for example with a fixed mock-up, and keep the comments pinned where they were.

## Decision

1. **Table `canvas_images`.** Columns: `id`, `public_id` (ULID), `workspace_id`, `canvas_id`, `canvas_version_id`, `position`, `name`, `source_asset_id`, `anchor_path`, timestamps.
   - Images belong to a **version**. A new version copies the previous version's rows, keeping each row's `anchor_path`. An optional replacement file in the "New version" dialog replaces the first image.
   - Older versions keep their own list, so comparing versions and old-version review keep showing what was reviewed.
2. **Stable anchor key per image.**
   - `anchor_path` is stored, not derived. A canvas's original first image uses `/`, so all existing single-image canvases and their comments keep working unchanged. Images added later use `/image/{public_id}`.
   - Paths never change. Reordering moves positions only, so after a reorder the image at position 0 may have an `/image/…` path, and `/` may sit elsewhere.
   - Comment threads keep using `anchor.route.path`. No change to the comment schema or the anchor validation.
3. **Replace keeps pins.** Replacing an image swaps only `source_asset_id` on its row. `anchor_path` and position stay, so comments stay on the same image at the same relative position.
   - The old file stays in storage, because earlier versions may still reference it.
   - Replacing the first image also updates `canvases.source_asset_id` and the thumbnail.
4. **Editing is limited to the latest version** and to people with `update` on the canvas: add (up to 10 files per request, 50 images per canvas), rename, reorder, replace and delete.
   - **An image with comments cannot be deleted** (422 validation error on `image`). Per AGENTS.md, annotations are never silently discarded; resolve and delete the comments first. The last image can't be deleted either.
5. **Files are served through the existing asset endpoints** (`canvases.asset`, `guest.canvases.asset`) with `?image={public_id}`. The access rules, CSP and headers are unchanged. An image id from another canvas returns 404.
6. **A backfill migration** creates one row (`anchor_path` `/`) for every version of every existing image canvas. Rollback drops the table and loses nothing else, because `canvases.source_asset_id` stays authoritative for the first image.

## Consequences

- Single-image canvases look and behave exactly as before. The image strip only appears for managers, or once a canvas has two or more images.
- The review surface shows one image at a time with a strip of thumbnails. Selecting a comment opens its image.
- PDFs are unchanged. Mixing PDFs and images in one canvas is out of scope.
- Replaced files stay while any version uses them. Since 2026-11-20 the daily `canvascue:prune-storage` job removes them once nothing does.
