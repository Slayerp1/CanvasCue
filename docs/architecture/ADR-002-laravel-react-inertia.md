# ADR-002: Laravel, React, and Inertia

**Status:** Accepted  
**Date:** 2026-07-18

## Context

CanvasCue needs Laravel-grade backend productivity and a rich frontend for the review surface, comment panel, annotation overlay, and realtime state.

## Decision

Use Laravel 12 with PHP 8.2+, React 19, TypeScript, Inertia 2, Vite, and Tailwind CSS 4.

## Consequences

- First-party web authentication can remain session-based.
- The React review UI can evolve without a separate frontend deployment.
- API endpoints still use versioned REST JSON where external or asynchronous clients need contracts.
- Major framework changes require a new ADR.

