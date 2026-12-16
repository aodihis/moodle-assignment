# 0013. The MCP server uses the official PHP SDK

- Status: Superseded by [0015](./0015-mcp-server-over-stdio.md)
- Date: 2026-12-15
- Affects: `apps/backend/bin/server.php`, `apps/backend/src/modules/Mcp`, `apps/backend/composer.json`

## Context

The brief lists an optional MCP server. The protocol framing, schemas and handshake are not worth
writing by hand.

## Decision

- Use `mcp/sdk`, the official PHP SDK, over its Streamable HTTP transport, at `/mcp` on the API server.
  There is no stdio entry point.
- The transport needs PSR-7, so add `guzzlehttp/psr7`. It also builds the request from PHP's globals.
- The server has no sessions: each call carries all it needs, and state is in the database.
- Tools are registered with `addTool`, so the SDK's discovery (and `symfony/finder`) is not needed.
- `src/modules/Mcp/Router.php` serves the request and `Tools.php` only calls the import `Service`, like the CLI and HTTP API do.
- Two tools, `preview_import` and `apply_import`. They return counts, not every row.
- `preview_import` keeps the preview as the API does and returns a token: the preview id, its revision
  and the SHA-256 of the file. `apply_import` refuses unless the token matches the file it is given,
  then calls `applyPreview`, so the data must also be as previewed. The id is random, so a token
  cannot be made without a preview. A person or agent has to look at the preview first.

## Consequences

- The SDK is pre-1.0, so its API may change; the version is locked.
- This follows [0009](./0009-apply-only-what-was-previewed.md): only what was previewed is applied.
- A refusal is returned to the client as the tool's error text.
- Previews stay in the database, as they do for the API.
