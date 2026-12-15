# 0010. Imports run inside the request

- Status: Accepted
- Date: 2026-12-14
- Affects: `apps/backend`, `apps/frontend`, `packages/db`

## Context

Nothing says whether an import runs in the request or in the background.

## Decision

It runs in the request, with no queue. A web preview keeps its rows in PostgreSQL, under a random
import id.

## Consequences

- A job queue is the next step if large files prove too slow.
- Nothing deletes kept previews yet.
