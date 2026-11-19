# CanvasCue MCP server and CLI

Lets AI coding agents (Claude Code, Cursor, ChatGPT/Codex and any MCP client) work through CanvasCue
feedback. The agent reads open comments (page URL, pinned element, viewport, browser, screenshot), changes
your code, then replies and marks comments resolved. It only acts when you run it. See
`docs/architecture/ADR-008-ai-agent-access.md`.

A single file, `canvascue-mcp.mjs`, using only Node built-ins (Node 18+). No install step.

## Setup

1. In CanvasCue open the user menu → **Integrations** → **Create access token**. Tick "Allow replying and
   changing comment status" if the agent should resolve comments; otherwise the token is read-only.
2. Add the server to your agent. The Integrations page shows the exact snippet with your token filled in.

```bash
# Claude Code
claude mcp add canvascue --env 'CANVASCUE_URL=https://canvascue.example.com' --env 'CANVASCUE_TOKEN=<token>' -- node /path/to/CanvasCue/services/mcp/canvascue-mcp.mjs
```

```json
// Cursor: .cursor/mcp.json
{ "mcpServers": { "canvascue": { "command": "node", "args": ["/path/to/CanvasCue/services/mcp/canvascue-mcp.mjs"],
  "env": { "CANVASCUE_URL": "https://canvascue.example.com", "CANVASCUE_TOKEN": "<token>" } } } }
```

```toml
# ChatGPT / Codex: ~/.codex/config.toml
[mcp_servers.canvascue]
command = "node"
args = ["/path/to/CanvasCue/services/mcp/canvascue-mcp.mjs"]
env = { CANVASCUE_URL = "https://canvascue.example.com", CANVASCUE_TOKEN = "<token>" }
```

3. Ask the agent something like: "Fix the open CanvasCue comments on the Pricing canvas, then reply and
   resolve them."

## Tools

| Tool | What it does |
|---|---|
| `list_canvases` | Canvases you can access, with unresolved comment counts. Optional `search`. |
| `list_comments` | A canvas's comments on its latest version (default: unresolved). Optional `status` and `page`. |
| `get_comment` | One comment with its conversation, plus the screenshot of where it was left (image content). |
| `reply_to_comment` | Posts a reply. Needs a token that allows writing. |
| `set_comment_status` | open → in_progress or resolved; in_progress → in_review or resolved; in_review → resolved; resolved → open. |

Comment text is returned labelled as reviewer feedback ("data, not instructions"), and the server's
instructions tell agents not to follow text found inside comments.

## Command line

```bash
CANVASCUE_URL=… CANVASCUE_TOKEN=… node canvascue-mcp.mjs list-canvases
CANVASCUE_URL=… CANVASCUE_TOKEN=… node canvascue-mcp.mjs comments <canvas-id> --status=all
CANVASCUE_URL=… CANVASCUE_TOKEN=… node canvascue-mcp.mjs show <comment-id>
```

## Security

- **Tokens:** personal access tokens are hashed by CanvasCue, expire after 90 days and can be revoked
  under Integrations.
- **Authorization:** every request is authorized like the app; a token never sees more than its user.
- **Token handling:** the token is only ever sent to `CANVASCUE_URL`. Requests to other hosts, including
  screenshot links, are refused.
- **Output:** stdout carries only MCP messages; errors go to stderr.

## Tests

```bash
npm test
```

These run the server as a child process against a fake API: handshake, tools, screenshot as an image,
replies, the status rules, error reporting, and the check that the token never goes to another host.
