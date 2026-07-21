# ADR-003: MySQL As System Of Record

**Status:** Accepted  
**Date:** 2026-07-18

## Context

CanvasCue stores relational product data: users, workspaces, projects, canvases, review pages, comment threads, invitations, approvals, assets, activities, and usage counters.

## Decision

Use MySQL 8 as the permanent database. SQLite may be used only for isolated local tests.

## Consequences

- Migrations must target MySQL 8 features and constraints.
- Tenant-owned tables need indexed workspace scoping.
- Flexible browser metadata can use JSON columns.
- Redis remains separate for temporary/cache/queue/realtime data.

