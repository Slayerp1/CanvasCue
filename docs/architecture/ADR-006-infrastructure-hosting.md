# ADR 006: Infrastructure and Hosting Target

**Status:** Accepted  
**Date:** 2026-07-21  
**Context:**  
Phase 0 requires a decision (OQ-101) on whether the early demo and initial MVP deployments can target GoDaddy shared hosting, or if a VPS (Virtual Private Server) / Cloud instance is mandatory.

**Decision:**  
We will target a VPS or Cloud Server (e.g., DigitalOcean, AWS EC2, or Hetzner) for all shared deployments (demo, staging, and production). We will **not** attempt to support GoDaddy shared hosting or similar cPanel-only restricted shared environments.

**Rationale:**  
CanvasCue requires several long-running background processes and persistent services that are fundamentally incompatible with restrictive shared hosting environments:
- **Redis 7** is required for queuing, caching, and rate limiting.
- **Laravel Reverb** requires a persistent WebSocket server running continually.
- **Queue Workers** must run continuously to handle email sending, webhook dispatch, and thumbnail processing.
- **Playwright / Node.js** is required for the rendering worker to take screenshots and check website compatibility, which requires OS-level dependencies (browsers) not available on shared hosting.

Attempting to run these on a standard shared host would lead to degraded performance, timeouts, and missing functionality (no realtime, no screenshots).

**Consequences:**  
- Deployment documentation and runbooks must assume a VPS with root/sudo access or a containerized environment (Docker/Kubernetes).
- Development environments must mirror this (requiring Redis, Node.js, and background PHP workers).
