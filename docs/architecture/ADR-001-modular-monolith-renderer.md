# ADR-001: Modular Monolith Plus Renderer Worker

**Status:** Accepted  
**Date:** 2026-07-18

## Context

CanvasCue needs connected workspace, project, canvas, comment, sharing, activity, and notification workflows. These domains need strong transaction boundaries and tenant isolation. Browser automation is resource-heavy and security-sensitive.

## Decision

Build the core product as a Laravel modular monolith under `platform/`. Isolate browser automation in a separate renderer service under `services/renderer/`.

## Consequences

- Core product development stays simple and transactional.
- Renderer work can be sandboxed, scaled, and secured separately.
- The renderer must not receive database credentials or unrestricted internal network access.
- Service extraction is deferred until real scale or team ownership justifies it.

