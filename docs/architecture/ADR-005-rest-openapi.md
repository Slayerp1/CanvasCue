# ADR-005: REST APIs With OpenAPI

**Status:** Accepted  
**Date:** 2026-07-18

## Context

CanvasCue needs a secure, testable API surface for the React app, renderer, browser extension, integrations, and future automation.

## Decision

Use versioned REST JSON APIs under `/api/v1` and document them with OpenAPI 3.1.

## Consequences

- Controllers remain thin and use form requests, policies, resources, and domain actions.
- JSON errors use stable machine-readable codes.
- OpenAPI must be updated when API contracts change.
- GraphQL is deferred until repeated client composition issues justify the added complexity.

