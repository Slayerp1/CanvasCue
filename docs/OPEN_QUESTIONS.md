# CanvasCue Open Questions

**Status:** Active decision log  
**Last updated:** 2026-07-18

Use this file to track product, legal, hosting, and operational decisions that are not safe to guess before production launch.

## Product and Business

| ID | Question | Current assumption | Needed before |
|---|---|---|---|
| OQ-001 | Is CanvasCue the final product name? | CanvasCue is a working name. | Public beta |
| OQ-002 | Is the first launch internal-only, client-services, SaaS, or licensed self-hosted? | Build as self-hostable MVP. | Phase 6 |
| OQ-003 | What is the target launch date and initial team size? | Small team, 1-5 developers. | Phase 1 planning |
| OQ-004 | Will anonymous guest comments be allowed? | Guest display name is required; guest email is optional unless configured. | Phase 6 |
| OQ-005 | What review retention period is required? | Retain archived canvases until manually deleted. | Phase 9 |
| OQ-006 | What upload size and file-type limits should apply? | MVP starts with conservative image/file limits. | Phase 4 attachments |

## Hosting and Operations

| ID | Question | Current assumption | Needed before |
|---|---|---|---|
| OQ-101 | Will the early demo run on GoDaddy shared hosting or a VPS? | VPS or Cloud Server. Shared hosting does not support long-running workers (Redis, Reverb, Playwright) effectively. | Phase 0 exit |
| OQ-102 | Is Redis available in the selected production environment? | Required for full realtime, queues, cache, and rate limits. | Phase 5 |
| OQ-103 | Where will object storage live? | Local filesystem for development; S3-compatible storage for production. | Phase 4 attachments |
| OQ-104 | Which mail provider will send invitations and notifications? | Mailpit locally; provider TBD for production. | Phase 6 |
| OQ-105 | Who owns backups, restores, monitoring, and incident response? | Product owner to assign before production. | Phase 9 |
| OQ-106 | Will Docker be used for local development/deployment? | No Docker provided in Phase 0; host services are required (MySQL, Redis, etc.). | Phase 9 |

## Legal and Security

| ID | Question | Current assumption | Needed before |
|---|---|---|---|
| OQ-201 | Is proxying customer websites legally approved? | Direct iframe first; controlled proxy disabled until approval and tests. | Phase 8 |
| OQ-202 | What countries or data residency rules apply? | Single primary region. | Phase 9 |
| OQ-203 | Are customer website screenshots allowed to be stored? | Store thumbnails/screenshots only as necessary and controlled by retention rules. | Phase 2 renderer |
| OQ-204 | Will MarkLayer code be copied or only studied? | Study ideas; no code copy until provenance and notices are complete. | Any MarkLayer reuse |
| OQ-205 | What billing, privacy policy, terms, and subprocessors are required? | Not needed for internal alpha; required for commercial beta. | Phase 9 |

