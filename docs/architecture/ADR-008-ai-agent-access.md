# ADR-008: AI Agent Access (Personal Tokens, Agent API, Local MCP Server)

**Status:** Accepted (user decision, 2026-11-19: "Yes, start it")
**Date:** 2026-11-19
**Relates to:** ADR-005 (REST + OpenAPI), `docs/PASTEL_GAP_ANALYSIS.md` gap #5, #6 and #9

## Context

Feedback in CanvasCue usually ends up as code changes. Developers increasingly make those changes with AI coding agents (Claude Code, Cursor, Codex and others). Comparable products let an agent:

1. read a canvas's open comments, including the page, the pinned element and any screenshot;
2. make the change in the developer's code;
3. reply and mark the comment resolved.

The agent acts only when the developer runs it.

CanvasCue has no general API token today. Only the browser extension has a token, limited to its own API.

## Decision

1. **Personal access tokens.**
   - Sanctum tokens named `personal-access`, created under **Settings → Integrations**.
   - Scopes: `comments:read`, optionally plus `comments:write`.
   - Stored hashed, shown once, 90-day expiry, revocable.
   - Listed by HMAC-derived opaque ids (no sequential ids).
   - Separate from browser-extension tokens: each kind is accepted only by its own API.
2. **Agent API under `/api/v1`** (bearer personal token only, never a session).
   - Reads (`comments:read`): list canvases, list a canvas's comments (default: unresolved), get one comment, its screenshot, and its image attachments.
   - Writes (`comments:write`): reply, change status.
   - Every request is authorized per canvas or thread with the existing policies, so tokens never widen a user's access.
   - Status changes follow the normal transition rules.
   - Team-only content is visible only because the token's user is a member, the same as in the app.
   - Archived (deleted) comments are never returned.
3. **Local MCP server** (`services/mcp/canvascue-mcp.mjs`).
   - Plain Node ≥ 18 with no dependencies, speaking MCP over stdio (JSON-RPC 2.0).
   - It runs on the developer's machine, launched by their agent, with `CANVASCUE_URL` and `CANVASCUE_TOKEN` set.
   - It is a client of the public API, not a platform service: it holds no database access and runs nothing server-side.
   - The same file is also a small CLI (`list-canvases`, `comments`, `show`).
4. **"Copy as prompt"** in each thread's menu: a client-side Markdown summary (page, element, viewport, comment and replies) for pasting into any agent.

## Consequences and controls

| Risk | Control |
|---|---|
| Token theft | Hashed at rest; shown once; 90-day expiry; revocation; read-only scope available; tokens only work on agent API routes. |
| Privilege escalation | Same policies as the UI; tokens carry no extra rights; cross-workspace negative tests. |
| Agent changing things without the user | The API cannot change code. Writes are limited to replies and status, require `comments:write`, are recorded in activity under the token's user, and the server's tool descriptions tell agents to act only on the user's request. |
| Prompt injection via comment text | Comment text is returned as data. The MCP server labels it as reviewer feedback, not instructions, and the tool descriptions say so. |
| Rate abuse | Named limiters per user: reads 300/min, writes 60/min. |
| Supply chain | No new packages: the MCP server and CLI use only Node built-ins. |

This is not a microservice. The MCP server is a local client tool, distributed in the repository like the browser extension.
