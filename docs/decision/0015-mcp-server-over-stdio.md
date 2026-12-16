# 0015. The MCP server runs over stdio

- Status: Accepted
- Date: 2026-12-16
- Affects: `apps/backend/bin/mcp`, `apps/backend/bin/server.php`, `apps/backend/src/modules/Mcp`, `apps/backend/composer.json`
- Supersedes: [0013](./0013-mcp-server-uses-the-official-sdk.md)

## Context

The brief asks for the optional MCP server over stdio. [0013](./0013-mcp-server-uses-the-official-sdk.md)
served it over Streamable HTTP instead, which departed from the brief.

## Decision

- Keep the official PHP SDK (`mcp/sdk`) and the two tools, `preview_import` and `apply_import`, with
  the token rule of 0013. Only the transport changes.
- Serve them over stdio with `php -c /usr/local/etc/api.ini bin/mcp`, using the SDK's `StdioTransport`. Remove `/mcp` from the API
  server and the `guzzlehttp/psr7` dependency that only the HTTP transport needed.
- Logs go to standard error, and the server runs with `api.ini` (`php -c`), whose `display_errors = 0`
  keeps PHP errors off standard output, so it carries only the protocol.

## Consequences

- A client starts the server itself, in the `api` container, so `path` is read inside the container.
- The server has no port and no network exposure.
- Previews stay in the database, as they do for the API.
