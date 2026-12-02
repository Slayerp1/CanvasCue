# CanvasCue Third-Party Software Manifest

**Status:** Active manifest
**Last updated:** 2026-11-19

This file records third-party software and source-code reuse decisions for CanvasCue. It is required before copying any non-generated external code into this repository.

## Rules

- Do not copy Pastel code, assets, screenshots, private APIs, branding, or product text.
- MarkLayer may be studied, but no MarkLayer code may be copied until provenance is recorded here.
- Keep Composer and npm dependency lockfiles committed.
- Preserve required copyright, license, patent, trademark, attribution, and notice files.
- Mark materially modified reused files.

## Runtime Dependencies

| Component | Source | License | Current use |
|---|---|---|---|
| Laravel | Composer package `laravel/framework` | MIT | Backend framework |
| Inertia Laravel | Composer package `inertiajs/inertia-laravel` | MIT | Laravel to React bridge |
| React | npm package `react` | MIT | Frontend UI |
| TypeScript | npm package `typescript` | Apache 2.0 | Frontend type system |
| Vite | npm package `vite` | MIT | Frontend bundler |
| Tailwind CSS | npm package `tailwindcss` | MIT | Styling |
| Radix UI packages | npm packages under `@radix-ui/*` | MIT | Accessible UI primitives |
| Lucide React | npm package `lucide-react` | ISC | Icons |
| Pest | Composer package `pestphp/pest` | MIT | PHP tests |
| Playwright | Planned npm package `playwright` | Apache 2.0 | Renderer and browser tests |
| PDF.js | npm package `pdfjs-dist`, pinned exactly to 4.10.38 (Mozilla) | Apache 2.0 | Renders PDF canvases in the review page. Loaded only on PDF canvases (separate chunk); worker served from the app's own build; `isEvalSupported: false`, `enableXfa: false`. Unmodified; its license and notices ship inside the package. Approved by the user on 2026-11-19. |

## Optional Reference: MarkLayer

| Field | Value |
|---|---|
| Repository | `https://github.com/thevrus/MarkLayer` |
| Status | Reference only; no code copied |
| License note | Top-level license observed as Apache 2.0; README license claim conflicts and must be resolved before code reuse |
| Allowed now | Study product ideas and algorithms, then implement clean-room CanvasCue code |
| Blocked until manifest update | Copying files, assets, icons, exact implementations, or bundled code |

Before any MarkLayer code reuse, add:

- exact upstream commit SHA
- copied file list
- destination file list
- license and notice obligations
- modification notes
- legal review status if commercial distribution is planned
